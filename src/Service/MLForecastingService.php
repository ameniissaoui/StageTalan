<?php

namespace App\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Psr\Log\LoggerInterface;

class MLForecastingService
{
    private HttpClientInterface $httpClient;
    private LoggerInterface $logger;
    private string $apiBaseUrl;

    public function __construct(
        HttpClientInterface $httpClient,
        LoggerInterface $logger,
        string $mlApiBaseUrl = 'http://127.0.0.1:8000'
    ) {
        $this->httpClient = $httpClient;
        $this->logger = $logger;
        $this->apiBaseUrl = $mlApiBaseUrl;
    }

    /**
     * Upload monthly CSV data for ML training
     */
    public function uploadMonthlyData(string $csvContent, string $filename = 'monthly_data.csv'): array
    {
        try {
            // Create a temporary file to upload
            $tempFile = tmpfile();
            fwrite($tempFile, $csvContent);
            $tempFilePath = stream_get_meta_data($tempFile)['uri'];
            
            // Create multipart boundary
            $boundary = '----FormBoundary' . uniqid();
            
            // Build multipart body
            $body = "--{$boundary}\r\n";
            $body .= "Content-Disposition: form-data; name=\"file\"; filename=\"{$filename}\"\r\n";
            $body .= "Content-Type: text/csv\r\n\r\n";
            $body .= $csvContent;
            $body .= "\r\n--{$boundary}--\r\n";
            
            $response = $this->httpClient->request('POST', $this->apiBaseUrl . '/upload/monthly-data', [
                'headers' => [
                    'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
                ],
                'body' => $body
            ]);
            
            fclose($tempFile);

            $data = $response->toArray();
            $this->logger->info('Monthly data uploaded successfully', ['filename' => $filename]);
            
            return $data;
        } catch (TransportExceptionInterface | ClientExceptionInterface | ServerExceptionInterface | RedirectionExceptionInterface $e) {
            $this->logger->error('Error uploading monthly data', ['error' => $e->getMessage()]);
            throw new \Exception('Failed to upload monthly data: ' . $e->getMessage());
        }
    }

    /**
     * Get employee forecast
     */
    public function getEmployeeForecast(string $employeeId, int $months = 6): array
    {
        try {
            $response = $this->httpClient->request('GET', $this->apiBaseUrl . '/employee/' . $employeeId . '/forecast', [
                'query' => ['months' => $months]
            ]);

            $data = $response->toArray();
            return $data['forecast'] ?? $data;
        } catch (TransportExceptionInterface | ClientExceptionInterface | ServerExceptionInterface | RedirectionExceptionInterface $e) {
            $this->logger->error('Error getting employee forecast', [
                'employee' => $employeeId,
                'error' => $e->getMessage()
            ]);
            throw new \Exception('Failed to get employee forecast: ' . $e->getMessage());
        }
    }

    /**
     * Get company forecast
     */
    public function getCompanyForecast(int $months = 6): array
    {
        try {
            $response = $this->httpClient->request('GET', $this->apiBaseUrl . '/company/forecast', [
                'query' => ['months' => $months]
            ]);

            $data = $response->toArray();
            return $data['forecast'] ?? $data;
        } catch (TransportExceptionInterface | ClientExceptionInterface | ServerExceptionInterface | RedirectionExceptionInterface $e) {
            $this->logger->error('Error getting company forecast', ['error' => $e->getMessage()]);
            throw new \Exception('Failed to get company forecast: ' . $e->getMessage());
        }
    }

    /**
     * Get model statistics
     */
    public function getModelStats(): array
    {
        try {
            $response = $this->httpClient->request('GET', $this->apiBaseUrl . '/model/stats');
            $data = $response->toArray();
            return $data['model_stats'] ?? $data;
        } catch (TransportExceptionInterface | ClientExceptionInterface | ServerExceptionInterface | RedirectionExceptionInterface $e) {
            $this->logger->error('Error getting model stats', ['error' => $e->getMessage()]);
            throw new \Exception('Failed to get model stats: ' . $e->getMessage());
        }
    }

    /**
     * Get all employees
     */
    public function getAllEmployees(): array
    {
        try {
            $response = $this->httpClient->request('GET', $this->apiBaseUrl . '/employees');
            $data = $response->toArray();
            return $data['employees'] ?? $data;
        } catch (TransportExceptionInterface | ClientExceptionInterface | ServerExceptionInterface | RedirectionExceptionInterface $e) {
            $this->logger->error('Error getting employees', ['error' => $e->getMessage()]);
            throw new \Exception('Failed to get employees: ' . $e->getMessage());
        }
    }

    /**
     * Get system health
     */
    public function getSystemHealth(): array
    {
        try {
            $response = $this->httpClient->request('GET', $this->apiBaseUrl . '/health');
            return $response->toArray();
        } catch (TransportExceptionInterface | ClientExceptionInterface | ServerExceptionInterface | RedirectionExceptionInterface $e) {
            $this->logger->error('Error getting system health', ['error' => $e->getMessage()]);
            throw new \Exception('Failed to get system health: ' . $e->getMessage());
        }
    }

    /**
     * Check if API is available
     */
    public function isApiAvailable(): bool
    {
        try {
            $response = $this->httpClient->request('GET', $this->apiBaseUrl . '/health', [
                'timeout' => 5
            ]);
            $data = $response->toArray();
            return $data['status'] === 'healthy' || $data['status'] === 'initializing';
        } catch (\Exception $e) {
            $this->logger->warning('ML API not available', ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Get bonus prediction for employee
     */
    public function getBonusPrediction(string $employeeId, int $months = 12): array
    {
        try {
            // Get employee forecast which includes bonus predictions
            $forecast = $this->getEmployeeForecast($employeeId, $months);
            
            // Extract bonus-related data from forecast
            $bonusData = [
                'employee_id' => $employeeId,
                'prediction_months' => $months,
                'current_bonus' => $forecast['current_bonus'] ?? 0,
                'predicted_bonus' => $forecast['predicted_bonus'] ?? 0,
                'bonus_trend' => $forecast['bonus_trend'] ?? 'stable',
                'bonus_confidence' => $forecast['bonus_confidence'] ?? 0,
                'monthly_bonus_forecast' => $forecast['monthly_bonus_forecast'] ?? [],
                'bonus_factors' => $forecast['bonus_factors'] ?? []
            ];
            
            return $bonusData;
        } catch (\Exception $e) {
            $this->logger->error('Error getting bonus prediction', [
                'employee_id' => $employeeId,
                'error' => $e->getMessage()
            ]);
            throw new \Exception('Failed to get bonus prediction: ' . $e->getMessage());
        }
    }

    /**
     * Get revenue forecast
     */
    public function getRevenueForecast(int $months = 6, ?string $department = null): array
    {
        try {
            $query = ['months' => $months];
            if ($department) {
                $query['department'] = $department;
            }
            
            $response = $this->httpClient->request('GET', $this->apiBaseUrl . '/company/forecast', [
                'query' => $query
            ]);

            $data = $response->toArray();
            $forecast = $data['forecast'] ?? $data;
            
            // Extract revenue-specific data
            $revenueData = [
                'forecast_months' => $months,
                'department' => $department,
                'total_current_revenue' => $forecast['total_current_revenue'] ?? 0,
                'total_predicted_revenue' => $forecast['total_predicted_revenue'] ?? 0,
                'revenue_growth_rate' => $forecast['revenue_growth_rate'] ?? 0,
                'monthly_revenue_forecast' => $forecast['monthly_revenue_forecast'] ?? [],
                'revenue_confidence' => $forecast['revenue_confidence'] ?? 0,
                'revenue_trend' => $forecast['revenue_trend'] ?? 'stable'
            ];
            
            return $revenueData;
        } catch (TransportExceptionInterface | ClientExceptionInterface | ServerExceptionInterface | RedirectionExceptionInterface $e) {
            $this->logger->error('Error getting revenue forecast', ['error' => $e->getMessage()]);
            throw new \Exception('Failed to get revenue forecast: ' . $e->getMessage());
        }
    }

    /**
     * Get forecast summary for dashboard
     */
    public function getForecastSummary(): array
    {
        try {
            $response = $this->httpClient->request('GET', $this->apiBaseUrl . '/dashboard/data');
            $data = $response->toArray();
            
            $dashboardData = $data['dashboard_data'] ?? $data;
            $summary = $dashboardData['summary'] ?? [];
            
            return [
                'total_employees' => $summary['total_employees'] ?? 0,
                'active_employees' => $summary['active_employees'] ?? 0,
                'model_accuracy' => $dashboardData['model_stats']['overall_accuracy'] ?? 0,
                'system_status' => $dashboardData['system_health']['status'] ?? 'unknown',
                'last_updated' => date('Y-m-d H:i:s'),
                'sample_forecasts' => $summary['sample_forecasts'] ?? []
            ];
        } catch (\Exception $e) {
            $this->logger->error('Error getting forecast summary', ['error' => $e->getMessage()]);
            return [
                'total_employees' => 0,
                'active_employees' => 0,
                'model_accuracy' => 0,
                'system_status' => 'error',
                'last_updated' => date('Y-m-d H:i:s'),
                'sample_forecasts' => []
            ];
        }
    }

    /**
     * Get performance metrics
     */
    public function getPerformanceMetrics(): array
    {
        try {
            // Get model stats which include performance metrics
            $modelStats = $this->getModelStats();
            
            return [
                'model_accuracy' => $modelStats['overall_accuracy'] ?? 0,
                'prediction_count' => $modelStats['total_predictions'] ?? 0,
                'model_count' => $modelStats['total_models'] ?? 0,
                'last_training' => $modelStats['last_training_date'] ?? 'Unknown',
                'training_status' => $modelStats['training_status'] ?? 'Unknown'
            ];
        } catch (\Exception $e) {
            $this->logger->error('Error getting performance metrics', ['error' => $e->getMessage()]);
            return [
                'model_accuracy' => 0,
                'prediction_count' => 0,
                'model_count' => 0,
                'last_training' => 'Unknown',
                'training_status' => 'Error'
            ];
        }
    }

    /**
     * Get analytics data
     */
    public function getAnalyticsData(): array
    {
        try {
            $employees = $this->getAllEmployees();
            $modelStats = $this->getModelStats();
            $systemHealth = $this->getSystemHealth();
            
            return [
                'employees' => $employees,
                'model_stats' => $modelStats,
                'system_health' => $systemHealth,
                'analytics_timestamp' => date('Y-m-d H:i:s')
            ];
        } catch (\Exception $e) {
            $this->logger->error('Error getting analytics data', ['error' => $e->getMessage()]);
            return [
                'employees' => [],
                'model_stats' => [],
                'system_health' => ['status' => 'error'],
                'analytics_timestamp' => date('Y-m-d H:i:s')
            ];
        }
    }

    /**
     * Retrain models
     */
    public function retrainModels(): array
    {
        try {
            $response = $this->httpClient->request('POST', $this->apiBaseUrl . '/model/retrain');
            $data = $response->toArray();
            return $data['result'] ?? $data;
        } catch (TransportExceptionInterface | ClientExceptionInterface | ServerExceptionInterface | RedirectionExceptionInterface $e) {
            $this->logger->error('Error retraining models', ['error' => $e->getMessage()]);
            throw new \Exception('Failed to retrain models: ' . $e->getMessage());
        }
    }
}
