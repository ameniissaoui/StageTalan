<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Form\RegistrationFormType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use App\Entity\Employee;
use App\Entity\MonthlyActivity;
use Doctrine\ORM\EntityManagerInterface;

final class BackController extends AbstractController
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    #[Route('/dashboard', name: 'app_back')]
    public function index(): Response
    {
        return $this->render('back/index.html.twig', [
            'controller_name' => 'BackController',
        ]);
    }

    #[Route('/tables', name: 'app_tables')]
    public function tables(): Response
    {
        return $this->render('back/tables.html.twig', [
            'controller_name' => 'BackController',
        ]);
    }

    #[Route('/charts', name: 'app_charts')]
    public function charts(): Response
    {
        return $this->render('back/charts.html.twig', [
            'controller_name' => 'BackController',
        ]);
    }

    #[Route('/profile', name: 'app_profile')]
    public function profile(): Response
    {
        return $this->render('back/profile.html.twig', [
            'controller_name' => 'BackController',
        ]);
    }

    #[Route('/register', name: 'app_register')]
    public function register(Request $request): Response
    {
        $form = $this->createForm(RegistrationFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formData = $form->getData();
            // Handle registration logic here, e.g., saving user to database
            // For now, just redirect
            return $this->redirectToRoute('app_login');
        }

        return $this->render('back/register.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        $error = $authenticationUtils->getLastAuthenticationError();
        $lastUsername = $authenticationUtils->getLastUsername();

        return $this->render('back/login.html.twig', [
            'last_username' => $lastUsername,
            'error' => $error,
        ]);
    }

    #[Route('/employee-data', name: 'employee_data_table', methods: ['GET', 'POST'])]
    public function showEmployeeData(Request $request): Response
    {
        // Define default parameters (from Employee entity constants)
        $defaultParamX = 0.218; // Assuming Employee::DEFAULT_PARAM_X
        $defaultExchangeRate = 0.18; // Assuming Employee::DEFAULT_EXCHANGE_RATE

        // Get calculation parameters from form (POST) or query (GET)
        $paramX = $request->request->get('param_x');
        $exchangeRate = $request->request->get('exchange_rate');
        $recalculate = $request->request->get('recalculate', false);

        // If not from POST, try to get from session
        if ($paramX === null) {
            $paramX = $request->getSession()->get('param_x', $defaultParamX);
        }
        if ($exchangeRate === null) {
            $exchangeRate = $request->getSession()->get('exchange_rate', $defaultExchangeRate);
        }

        // Convert to float and validate
        $paramX = floatval($paramX);
        $exchangeRate = floatval($exchangeRate);

        if ($paramX <= 0) $paramX = $defaultParamX;
        if ($exchangeRate <= 0) $exchangeRate = $defaultExchangeRate;

        // If new parameters were submitted via POST, save them to session and recalculate
        if ($request->isMethod('POST') && ($request->request->has('param_x') || $request->request->has('exchange_rate'))) {
            $request->getSession()->set('param_x', $paramX);
            $request->getSession()->set('exchange_rate', $exchangeRate);
            $recalculate = true; // Force recalculation if parameters were updated
            $this->addFlash('success', 'Calculation parameters updated and values recalculated!');
        }

        $page = max(1, $request->query->getInt('page', 1));
        $limit = 50;
        $offset = ($page - 1) * $limit;
        $search = $request->query->get('search', '');
        $monthFilter = $request->query->get('month', '');
        $sortBy = $request->query->get('sort', 'employee_code');
        $sortDirection = $request->query->get('direction', 'ASC');

        $queryBuilder = $this->entityManager->createQueryBuilder();
        $queryBuilder
            ->select('e.id as employee_id', 'e.employeeCode', 'e.seniority', 'e.salary', 'ma.id as activity_id',
                     'ma.monthName', 'ma.actualResourceUsage', 'ma.actualInternalRevenue',
                     'ma.pm', 'ma.ca', 'ma.cost', 'ma.gain', 'ma.bonus')
            ->from(Employee::class, 'e')
            ->leftJoin('e.monthlyActivities', 'ma')
            ->where('1=1');

        if (!empty($search)) {
            $queryBuilder
                ->andWhere('e.employeeCode LIKE :search OR ma.monthName LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        if (!empty($monthFilter)) {
            $queryBuilder
                ->andWhere('ma.monthName LIKE :month')
                ->setParameter('month', '%' . $monthFilter . '%');
        }

        switch ($sortBy) {
            case 'employee_code':
                $queryBuilder->orderBy('e.employeeCode', $sortDirection);
                break;
            case 'month':
                $queryBuilder->orderBy('ma.monthName', $sortDirection);
                break;
            case 'resource_usage':
                $queryBuilder->orderBy('ma.actualResourceUsage', $sortDirection);
                break;
            case 'internal_revenue':
                $queryBuilder->orderBy('ma.actualInternalRevenue', $sortDirection);
                break;
            case 'seniority':
                $queryBuilder->orderBy('e.seniority', $sortDirection);
                break;
            case 'pm':
                $queryBuilder->orderBy('ma.pm', $sortDirection);
                break;
            case 'ca':
                $queryBuilder->orderBy('ma.ca', $sortDirection);
                break;
            case 'cost':
                $queryBuilder->orderBy('ma.cost', $sortDirection);
                break;
            case 'gain':
                $queryBuilder->orderBy('ma.gain', $sortDirection);
                break;
            case 'bonus':
                $queryBuilder->orderBy('ma.bonus', $sortDirection);
                break;
            default:
                $queryBuilder->orderBy('e.employeeCode', 'ASC');
        }

        $countQuery = clone $queryBuilder;
        $countQuery->select('COUNT(DISTINCT CONCAT(e.id, \'-\', ma.id))');
        $totalRecords = $countQuery->getQuery()->getSingleScalarResult();

        $results = $queryBuilder
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        // Transform results and recalculate if needed
        $enrichedResults = [];
        foreach ($results as $result) {
            if ($result['activity_id']) {
                $monthlyActivity = $this->entityManager->getRepository(MonthlyActivity::class)->find($result['activity_id']);

                if ($monthlyActivity) {
                    // If recalculate is requested, recalculate with current parameters
                    if ($recalculate) {
                        $monthlyActivity->updateCalculatedValuesWithParams($paramX, $exchangeRate);
                        $this->entityManager->persist($monthlyActivity);
                    }

                    // Update the result array with the values from the entity (either saved or newly calculated)
                    $result['pm'] = $monthlyActivity->getPm();
                    $result['ca'] = $monthlyActivity->getCa();
                    $result['cost'] = $monthlyActivity->getCost();
                    $result['gain'] = $monthlyActivity->getGain();
                    $result['bonus'] = $monthlyActivity->getBonus();

                    // Get calculated values including inactivity days (using current parameters for display)
                    $calculatedValues = $monthlyActivity->getCalculatedValuesWithParams($paramX, $exchangeRate);
                    $result['calculations'] = $calculatedValues;
                    $result['inactivity_days'] = $calculatedValues['inactivity_days'];
                }
            }
            $enrichedResults[] = $result;
        }

        // Flush all changes if recalculation was performed
        if ($recalculate) {
            $this->entityManager->flush();
        }

        $totalPages = ceil($totalRecords / $limit);
        $stats = $this->getStatistics();
        $months = $this->getAvailableMonths();

        return $this->render('back/tables.html.twig', [
            'results' => $enrichedResults,
            'stats' => $stats,
            'months' => $months,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'totalRecords' => $totalRecords,
            'search' => $search,
            'monthFilter' => $monthFilter,
            'sortBy' => $sortBy,
            'sortDirection' => $sortDirection,
            'limit' => $limit,
            'paramX' => $paramX, // Pass current paramX to template
            'exchangeRate' => $exchangeRate, // Pass current exchangeRate to template
            'currentMultiplier' => $exchangeRate != 0 ? $paramX / $exchangeRate : 0 // Avoid division by zero
        ]);
    }

    #[Route('/admin/employee-data/export', name: 'employee_data_export', methods: ['GET'])]
    public function exportEmployeeData(Request $request): Response
    {
        $search = $request->query->get('search', '');
        $monthFilter = $request->query->get('month', '');

        // Get current parameters from session for export calculations
        $paramX = $request->getSession()->get('param_x', 0.218);
        $exchangeRate = $request->getSession()->get('exchange_rate', 0.18);

        $queryBuilder = $this->entityManager->createQueryBuilder();
        $queryBuilder
            ->select('e.employeeCode', 'e.seniority', 'e.salary', 'ma.monthName', 'ma.actualResourceUsage',
                     'ma.actualInternalRevenue', 'ma.pm', 'ma.ca', 'ma.cost', 'ma.gain', 'ma.bonus', 'ma.id as activity_id')
            ->from(Employee::class, 'e')
            ->leftJoin('e.monthlyActivities', 'ma')
            ->where('ma.id IS NOT NULL')
            ->orderBy('e.employeeCode', 'ASC')
            ->addOrderBy('ma.monthName', 'ASC');

        if (!empty($search)) {
            $queryBuilder
                ->andWhere('e.employeeCode LIKE :search OR ma.monthName LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        if (!empty($monthFilter)) {
            $queryBuilder
                ->andWhere('ma.monthName LIKE :month')
                ->setParameter('month', '%' . $monthFilter . '%');
        }

        $results = $queryBuilder->getQuery()->getResult();

        $output = fopen('php://temp', 'r+');
        fputcsv($output, [
            'Employee Code', 'Seniority', 'Salary', 'Month', 'Resource Usage', 'Internal Revenue',
            'PM (Point Mort)', 'CA (Chiffre Affaires)', 'Cost', 'Gain', 'Bonus', 'Inactivity Days'
        ]);

        foreach ($results as $row) {
            $monthlyActivity = $this->entityManager->getRepository(MonthlyActivity::class)->find($row['activity_id'] ?? null);
            if ($monthlyActivity) {
                // Ensure calculations are up-to-date for export based on current session parameters
                $monthlyActivity->updateCalculatedValuesWithParams($paramX, $exchangeRate);
                $this->entityManager->persist($monthlyActivity); // Persist changes before flushing
                $this->entityManager->flush(); // Flush inside loop for immediate update, or outside for batch

                $row['pm'] = $monthlyActivity->getPm();
                $row['ca'] = $monthlyActivity->getCa();
                $row['cost'] = $monthlyActivity->getCost();
                $row['gain'] = $monthlyActivity->getGain();
                $row['bonus'] = $monthlyActivity->getBonus();
            }

            $inactivityDays = 0;
            if ($monthlyActivity) {
                $calculatedValues = $monthlyActivity->getCalculatedValuesWithParams($paramX, $exchangeRate); // Use params for consistency
                $inactivityDays = $calculatedValues['inactivity_days'];
            }

            fputcsv($output, [
                $row['employeeCode'],
                $row['seniority'],
                $row['salary'],
                $row['monthName'],
                $row['actualResourceUsage'],
                $row['actualInternalRevenue'],
                $row['pm'] ?? 0,
                $row['ca'] ?? 0,
                $row['cost'] ?? 0,
                $row['gain'] ?? 0,
                $row['bonus'] ?? 0,
                $inactivityDays
            ]);
        }

        rewind($output);
        $csvContent = stream_get_contents($output);
        fclose($output);

        $response = new Response($csvContent);
        $response->headers->set('Content-Type', 'text/csv');
        $response->headers->set('Content-Disposition', 'attachment; filename="employee_data_with_calculations_' . date('Y-m-d') . '.csv"');

        return $response;
    }

    private function getStatistics(): array
    {
        $employeeCount = $this->entityManager
            ->getRepository(Employee::class)
            ->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $monthlyRecordCount = $this->entityManager
            ->getRepository(MonthlyActivity::class)
            ->createQueryBuilder('ma')
            ->select('COUNT(ma.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $totalResourceUsage = $this->entityManager
            ->getRepository(MonthlyActivity::class)
            ->createQueryBuilder('ma')
            ->select('SUM(ma.actualResourceUsage)')
            ->getQuery()
            ->getSingleScalarResult() ?? 0;

        $totalInternalRevenue = $this->entityManager
            ->getRepository(MonthlyActivity::class)
            ->createQueryBuilder('ma')
            ->select('SUM(ma.actualInternalRevenue)')
            ->getQuery()
            ->getSingleScalarResult() ?? 0;

        $totalBonus = $this->entityManager
            ->getRepository(MonthlyActivity::class)
            ->createQueryBuilder('ma')
            ->select('SUM(ma.bonus)')
            ->getQuery()
            ->getSingleScalarResult() ?? 0;

        $totalGain = $this->entityManager
            ->getRepository(MonthlyActivity::class)
            ->createQueryBuilder('ma')
            ->select('SUM(ma.gain)')
            ->getQuery()
            ->getSingleScalarResult() ?? 0;

        return [
            'employee_count' => $employeeCount,
            'monthly_record_count' => $monthlyRecordCount,
            'total_resource_usage' => $totalResourceUsage,
            'total_internal_revenue' => $totalInternalRevenue,
            'total_bonus' => $totalBonus,
            'total_gain' => $totalGain
        ];
    }

    private function getAvailableMonths(): array
    {
        $months = $this->entityManager
            ->getRepository(MonthlyActivity::class)
            ->createQueryBuilder('ma')
            ->select('DISTINCT ma.monthName')
            ->orderBy('ma.monthName', 'ASC')
            ->getQuery()
            ->getResult();

        return array_column($months, 'monthName');
    }
}
