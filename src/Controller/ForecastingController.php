<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Psr\Log\LoggerInterface;

/**
 * @class ForecastingController
 *
 * This controller serves as the primary interface for the ML Forecasting dashboard.
 * It's responsible for communicating with the external FastAPI ML service.
 * The use of Symfony's HttpClient provides a robust and secure way to handle
 * API requests, moving away from potentially insecure shell commands.
 */
#[Route('/ml-forecasting', name: 'forecasting_')]
class ForecastingController extends AbstractController
{
    private LoggerInterface $logger;
    private HttpClientInterface $httpClient;
    private string $fastApiUrl;

    /**
     * @param LoggerInterface $logger The logger service for logging events and errors.
     * @param HttpClientInterface $httpClient The HTTP client service for making API requests.
     * @param string $fastApiUrl The base URL of the FastAPI service, defaulting to http://localhost:8000.
     */
    public function __construct(LoggerInterface $logger, HttpClientInterface $httpClient)
    {
        $this->logger = $logger;
        $this->httpClient = $httpClient;
        $this->fastApiUrl = $_ENV['ML_API_URL'] ?? 'http://localhost:8080';
    }

    /**
     * Main dashboard route - proxies data from FastAPI.
     *
     * This route fetches all necessary dashboard data from the FastAPI service and passes it
     * to the Twig template for rendering. It now handles different types of API errors
     * more gracefully, including connection issues and 404 errors.
     */
    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function dashboard(): Response
    {
        // First, check the overall health of the FastAPI service
        $systemHealth = $this->getSystemHealth();

        // If the service is not healthy, try to use static data as fallback
        if (!$systemHealth['success']) {
            $staticData = $this->loadStaticDashboardData();
            if ($staticData) {
                $this->logger->info('API unavailable, using static dashboard data');
                return $this->render('ml-forecasting/dashboard.html.twig', [
                    'system_health' => $systemHealth,
                    'api_available' => false,
                    'error' => 'Using offline data. ' . $systemHealth['message'],
                    'data' => $staticData,
                    'employees' => $staticData['employees'] ?? [],
                    'forecast_summary' => $staticData['summary'] ?? null,
                    'model_stats' => $staticData['model_statistics'] ?? null
                ]);
            }
            
            return $this->render('ml-forecasting/dashboard.html.twig', [
                'system_health' => $systemHealth,
                'api_available' => false,
                'error' => $systemHealth['message'],
                'data' => null,
                'employees' => [],
                'forecast_summary' => null,
                'model_stats' => null
            ]);
        }
        
        try {
            $this->logger->info('Loading forecasting dashboard...');
            
            // Attempt to fetch dashboard data from the FastAPI service
            $response = $this->httpClient->request('GET', "{$this->fastApiUrl}/ml-forecasting/dashboard");
            
            // Check for a 200 OK status code.
            if ($response->getStatusCode() !== 200) {
                $this->logger->error('FastAPI returned a non-200 status code', ['status' => $response->getStatusCode()]);
                
                // Return a detailed error response to the twig template
                return $this->render('ml-forecasting/dashboard.html.twig', [
                    'system_health' => $systemHealth,
                    'api_available' => false,
                    'error' => "FastAPI service returned error status: {$response->getStatusCode()}",
                    'data' => null,
                    'employees' => [],
                    'forecast_summary' => null,
                    'model_stats' => null,
                    'debug' => ['status_code' => $response->getStatusCode()]
                ]);
            }
            
            $responseData = $response->toArray();
            
            // Extract the main data from the FastAPI response
            $dashboardData = $responseData['data'] ?? null;
            
            // Use the dashboard data directly from the original FastAPI system
            $dashboardData = $dashboardData ?: $responseData;
            
            return $this->render('ml-forecasting/dashboard.html.twig', [
                'system_health' => $systemHealth,
                'api_available' => true,
                'data' => $dashboardData,
                'employees' => $dashboardData['employees'] ?? [],
                'forecast_summary' => $dashboardData['summary'] ?? null,
                'model_stats' => $dashboardData['model_statistics'] ?? null,
                'error' => null
            ]);
            
        } catch (ExceptionInterface $e) {
            $this->logger->error('Error connecting to or fetching data from FastAPI: ' . $e->getMessage());

            // Try to load static fallback data
            $staticData = $this->loadStaticDashboardData();
            if ($staticData) {
                $this->logger->info('Using static fallback data for dashboard');
                return $this->render('ml-forecasting/dashboard.html.twig', [
                    'system_health' => $systemHealth,
                    'api_available' => false,
                    'error' => 'Using offline data. FastAPI service is unavailable.',
                    'data' => $staticData,
                    'employees' => $staticData['employees'] ?? [],
                    'forecast_summary' => $staticData['summary'] ?? null,
                    'model_stats' => $staticData['model_statistics'] ?? null,
                    'debug' => ['exception' => $e->getMessage(), 'using_static' => true]
                ]);
            }

            // Handle connection failures and other HTTP client exceptions
            return $this->render('ml-forecasting/dashboard.html.twig', [
                'system_health' => $systemHealth,
                'api_available' => false,
                'error' => 'Failed to connect to ML Forecasting Service. Please ensure it is running.',
                'data' => null,
                'employees' => [],
                'forecast_summary' => null,
                'model_stats' => null,
                'debug' => ['exception' => $e->getMessage()]
            ]);
        }
    }

    /**
     * Upload monthly data (CSV or Excel) and forward to FastAPI for processing.
     */
    #[Route('/upload-monthly-data', name: 'upload', methods: ['POST'])]
    public function uploadMonthlyData(Request $request): JsonResponse
    {
        try {
            $file = $request->files->get('file') ?? $request->files->get('monthly_data');
            if (!$file) {
                return new JsonResponse(['success' => false, 'error' => 'No file provided (expected field name: file or monthly_data)'], 400);
            }

            $this->logger->info('Forwarding monthly data to FastAPI', [
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'mime' => $file->getClientMimeType(),
            ]);

            $response = $this->httpClient->request('POST', sprintf('%s/upload/monthly-data', $this->fastApiUrl), [
                'timeout' => 60,
                'headers' => [ 'Accept' => 'application/json' ],
                'body' => [ 'process_immediately' => 'true' ],
                'extra' => [
                    'files' => [
                        [
                            'name' => 'file',
                            'contents' => fopen($file->getPathname(), 'r'),
                            'filename' => $file->getClientOriginalName(),
                            'headers' => [ 'Content-Type' => $file->getClientMimeType() ?: 'application/octet-stream' ],
                        ]
                    ]
                ],
            ]);

            $status = $response->getStatusCode();
            $data = $response->toArray(false);
            if ($status !== 200 || !($data['success'] ?? false)) {
                return new JsonResponse([
                    'success' => false,
                    'error' => $data['error'] ?? ('FastAPI error (status '.$status.')')
                ], 500);
            }

            return new JsonResponse([
                'success' => true,
                'message' => $data['message'] ?? 'File processed successfully',
                'result' => $data,
            ]);
        } catch (ExceptionInterface $e) {
            $this->logger->error('Upload forwarding failed', ['error' => $e->getMessage()]);
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    /**
     * Trigger model retraining on FastAPI.
     */
    #[Route('/retrain', name: 'retrain', methods: ['POST'])]
    public function retrain(): JsonResponse
    {
        try {
            $response = $this->httpClient->request('POST', sprintf('%s/model/retrain', $this->fastApiUrl), [
                'timeout' => 600,
                'headers' => [ 'Accept' => 'application/json' ],
            ]);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
            if ($status !== 200 || !($data['success'] ?? false)) {
                return new JsonResponse([
                    'success' => false,
                    'error' => $data['detail'] ?? $data['error'] ?? ('FastAPI error (status '.$status.')')
                ], 500);
            }
            return new JsonResponse(['success' => true, 'message' => 'Retraining initiated', 'result' => $data]);
        } catch (ExceptionInterface $e) {
            $this->logger->error('Retrain request failed', ['error' => $e->getMessage()]);
            return new JsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
        }
    }

    #[Route('/employee/{id}', name: 'employee', methods: ['GET'])]
    public function employee(string $id, Request $request): Response
    {
        $startMonth = (int) ($request->query->get('start_month', 4));
        if ($startMonth < 1 || $startMonth > 12) {
            $startMonth = 4;
        }

        try {
            $this->logger->info('Loading employee forecast...', ['id' => $id, 'start_month' => $startMonth]);

            $response = $this->httpClient->request('GET', sprintf('%s/employee/%s/forecast', $this->fastApiUrl, $id), [
                'query' => [
                    'include_bonus' => 'true',
                    'start_month' => (string) $startMonth,
                    'months' => '12',
                ],
                'timeout' => 10,
            ]);

            if ($response->getStatusCode() !== 200) {
                return $this->render('ml-forecasting/employee_forecast.html.twig', [
                    'success' => false,
                    'error' => 'FastAPI service returned error status: '.$response->getStatusCode(),
                    'employee_id' => $id,
                ]);
            }

            $data = $response->toArray(false);

            return $this->render('ml-forecasting/employee_forecast.html.twig', [
                'success' => $data['success'] ?? false,
                'employee_id' => $data['employee_id'] ?? $id,
                'forecast' => $data['forecast'] ?? null,
                'bonus' => $data['bonus_calculation'] ?? null,
                'generated_at' => $data['generated_at'] ?? null,
                'start_month' => $startMonth,
            ]);
        } catch (ExceptionInterface $e) {
            $this->logger->error('Error fetching employee forecast: '.$e->getMessage());
            return $this->render('ml-forecasting/employee_forecast.html.twig', [
                'success' => false,
                'error' => 'Failed to connect to ML Forecasting Service: '.$e->getMessage(),
                'employee_id' => $id,
            ]);
        }
    }

    /**
     * Helper function to check FastAPI health.
     *
     * @return array An array containing health status, diagnostics, and a message.
     */
    private function getSystemHealth(): array
    {
        try {
            // Send a GET request to the /health endpoint with a 5-second timeout
            $response = $this->httpClient->request('GET', "{$this->fastApiUrl}/health", ['timeout' => 5]);
            $statusCode = $response->getStatusCode();
            $isHealthy = $statusCode === 200;

            $status = $isHealthy ? 'healthy' : 'issues_detected';
            $message = $isHealthy ? 'System is healthy' : 'FastAPI service is down or unhealthy';
            $diagnostics = ['api_connection' => $isHealthy];
            
            // If the service is healthy, get the full health data
            if ($isHealthy) {
                try {
                    $healthData = $response->toArray();
                    $diagnostics = array_merge($diagnostics, $healthData);
                    $status = $healthData['status'] ?? $status;
                    $message = $healthData['message'] ?? $message;
                } catch (\Exception $e) {
                    $this->logger->error('Failed to decode FastAPI health response: ' . $e->getMessage());
                    $status = 'issues_detected';
                    $message = 'FastAPI health endpoint returned invalid data.';
                }
            }

            return [
                'success' => $isHealthy,
                'diagnostics' => $diagnostics,
                'status' => $status,
                'message' => $message,
                'timestamp' => date('c'),
            ];
        } catch (ExceptionInterface $e) {
            $this->logger->error('Failed to connect to FastAPI health endpoint: ' . $e->getMessage());
            return [
                'success' => false,
                'diagnostics' => ['api_connection' => false],
                'status' => 'issues_detected',
                'message' => 'Failed to connect to FastAPI service.',
                'timestamp' => date('c'),
            ];
        }
    }

    /**
     * Load static dashboard data when API is unavailable.
     * Uses the correct business formulas from the original system.
     */
    private function loadStaticDashboardData(): ?array
    {
        try {
            $staticFile = $this->getParameter('kernel.project_dir') . '/data/dashboard_results/dashboard_data.json';
            
            if (!file_exists($staticFile)) {
                $this->logger->warning('Static dashboard data file not found: ' . $staticFile);
                return null;
            }
            
            $jsonContent = file_get_contents($staticFile);
            $data = json_decode($jsonContent, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                $this->logger->error('Failed to parse static dashboard data: ' . json_last_error_msg());
                return null;
            }
            
            // Transform the static data structure to match what the template expects
            $transformedData = [
                'employees' => [],
                'summary' => $data['summary_metrics'] ?? [],
                'model_statistics' => [
                    'average_accuracy' => ($data['summary_metrics']['model_accuracy'] ?? 0) . '%',
                    'training_data_points' => $data['summary_metrics']['total_employees'] ?? 0,
                    'last_training' => date('Y-m-d')
                ]
            ];
            
            // Transform employee forecasts to match template expectations
            if (isset($data['employee_forecasts'])) {
                foreach ($data['employee_forecasts'] as $employee) {
                    // Calculate trend based on monthly forecasts (M1 vs M3)
                    $trend = 'stable';
                    if (isset($employee['monthly_forecasts'])) {
                        $m1 = $employee['monthly_forecasts']['M1'] ?? 0;
                        $m3 = $employee['monthly_forecasts']['M3'] ?? 0;
                        if ($m1 > 0) {
                            $changePercentage = (($m3 - $m1) / $m1) * 100;
                            if ($changePercentage > 5) $trend = 'increasing';
                            elseif ($changePercentage < -5) $trend = 'decreasing';
                        }
                    }
                    
                    // CORRECT business calculations based on original system logic
                    $avgRevenue = $employee['avg_revenue'] ?? 0;
                    $totalRevenue = $employee['total_revenue'] ?? 0;
                    $accuracy = ($employee['model_performance']['accuracy'] ?? 0) / 100;
                    
                    // PM (Cost) calculation: Default is 40% of current revenue if no baseline
                    // This matches the logic from the original system (line 745 in server.py)
                    $cost = $avgRevenue * 0.4;
                    
                    // Bonus calculation: Standard 60% rate of gain (revenue - cost)
                    // This matches lines 775, 1138, 1157 in the original system
                    $gain = max(0, $avgRevenue - $cost);
                    $bonus = $gain * 0.6; // Standard 60% bonus rate
                    
                    $transformedEmployee = [
                        'id' => $employee['parent_id'] ?? '', // Map parent_id to id
                        'name' => 'Employee ' . ($employee['parent_id'] ?? ''),
                        'department' => $employee['parent_category'] ?? 'Unknown',
                        'trend' => $trend,
                        'current_revenue' => $avgRevenue,
                        'revenue_forecast' => $totalRevenue,
                        'cost' => $cost,
                        'bonus' => $bonus,
                        'confidence_score' => $accuracy
                    ];
                    
                    $transformedData['employees'][] = $transformedEmployee;
                }
            }
            
            return $transformedData;
            
        } catch (\Exception $e) {
            $this->logger->error('Error loading static dashboard data: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Transform API data if it has the wrong structure (e.g., parent_id instead of id).
     * Uses the correct business formulas from the original system.
     */
    private function transformApiDataIfNeeded(?array $apiData): ?array
    {
        if (!$apiData) {
            return null;
        }
        
        // Check if we have employees data that needs transformation
        if (isset($apiData['employees']) && is_array($apiData['employees'])) {
            $firstEmployee = reset($apiData['employees']);
            
            // If the first employee has parent_id instead of id, transform all employees
            if ($firstEmployee && isset($firstEmployee['parent_id']) && !isset($firstEmployee['id'])) {
                $this->logger->info('Transforming API data structure from parent_id to id format');
                
                $transformedEmployees = [];
                foreach ($apiData['employees'] as $employee) {
                    // Calculate trend based on monthly forecasts (M1 vs M3)
                    $trend = 'stable';
                    if (isset($employee['monthly_forecasts'])) {
                        $m1 = $employee['monthly_forecasts']['M1'] ?? 0;
                        $m3 = $employee['monthly_forecasts']['M3'] ?? 0;
                        if ($m1 > 0) {
                            $changePercentage = (($m3 - $m1) / $m1) * 100;
                            if ($changePercentage > 5) $trend = 'increasing';
                            elseif ($changePercentage < -5) $trend = 'decreasing';
                        }
                    }
                    
                    // CORRECT business calculations based on original system logic
                    $avgRevenue = $employee['avg_revenue'] ?? 0;
                    $totalRevenue = $employee['total_revenue'] ?? 0;
                    $accuracy = ($employee['model_performance']['accuracy'] ?? 0) / 100;
                    
                    // PM (Cost) calculation: Default is 40% of current revenue if no baseline
                    // This matches the logic from the original system (line 745 in server.py)
                    $cost = $avgRevenue * 0.4;
                    
                    // Bonus calculation: Standard 60% rate of gain (revenue - cost)
                    // This matches lines 775, 1138, 1157 in the original system
                    $gain = max(0, $avgRevenue - $cost);
                    $bonus = $gain * 0.6; // Standard 60% bonus rate
                    
                    $transformedEmployee = [
                        'id' => $employee['parent_id'] ?? '', // Map parent_id to id
                        'name' => 'Employee ' . ($employee['parent_id'] ?? ''),
                        'department' => $employee['parent_category'] ?? 'Unknown',
                        'trend' => $trend,
                        'current_revenue' => $avgRevenue,
                        'revenue_forecast' => $totalRevenue,
                        'cost' => $cost,
                        'bonus' => $bonus,
                        'confidence_score' => $accuracy
                    ];
                    
                    $transformedEmployees[] = $transformedEmployee;
                }
                
                $apiData['employees'] = $transformedEmployees;
            }
        }
        
        return $apiData;
    }

    /**
     * Lightweight health endpoint for the dashboard buttons (client-side fetch).
     */
    #[Route('/ml-forecasting/api/health', name: 'forecasting_api_health', methods: ['GET'])]
    public function apiHealth(): JsonResponse
    {
        $health = $this->getSystemHealth();
        return new JsonResponse($health, $health['success'] ? 200 : 503);
    }
}
