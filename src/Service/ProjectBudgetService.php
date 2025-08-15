<?php

namespace App\Service;

use App\Entity\Project;
use App\Entity\Employee;
use App\Entity\MonthlyActivity;
use App\Repository\ProjectRepository;
use App\Repository\MonthlyActivityRepository;
use Doctrine\ORM\EntityManagerInterface;

class ProjectBudgetService
{
    private const MONTH_NAMES = [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
        5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
        9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
    ];

    private const MONTH_NAMES_FR = [
        1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
        5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
        9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ProjectRepository $projectRepository,
        private MonthlyActivityRepository $monthlyActivityRepository
    ) {
    }

    /**
     * Calculate budget for a specific project
     *
     * @param Project $project
     * @param float $pipeCommercial Commercial pipeline amount
     * @return array Budget calculation details
     */
    public function calculateProjectBudget(Project $project, float $pipeCommercial = 0.0): array
    {
        $projectDate = $project->getProjectDate();
        if (!$projectDate) {
            return [
                'success' => false,
                'message' => 'Project has no date defined',
                'budget' => 0.0,
                'details' => []
            ];
        }

        // Get the month name for the project
        $projectMonth = $this->getMonthName($projectDate);
        $projectYear = (int) $projectDate->format('Y');

        // Get all employees assigned to this project
        $employees = $project->getEmployees();

        if ($employees->isEmpty()) {
            return [
                'success' => false,
                'message' => 'Project has no employees assigned',
                'budget' => $pipeCommercial,
                'details' => [
                    'project_month' => $projectMonth,
                    'project_year' => $projectYear,
                    'employees_ca_total' => 0.0,
                    'pipe_commercial' => $pipeCommercial,
                    'employees_details' => []
                ]
            ];
        }

        $totalEmployeesCA = 0.0;
        $employeesDetails = [];

        foreach ($employees as $employee) {
            $employeeCA = $this->getEmployeeCAForMonth($employee, $projectMonth, $projectYear);
            $totalEmployeesCA += $employeeCA;

            $employeesDetails[] = [
                'employee_id' => $employee->getId(),
                'employee_code' => $employee->getEmployeeCode(),
                'employee_email' => $employee->getEmail(),
                'seniority' => $employee->getSeniority(),
                'ca_for_project_month' => $employeeCA,
                'debug_info' => $this->getDebugInfoForEmployee($employee, $projectMonth, $projectYear)
            ];
        }

        $totalBudget = $totalEmployeesCA + $pipeCommercial;

        return [
            'success' => true,
            'message' => 'Budget calculated successfully',
            'budget' => $totalBudget,
            'details' => [
                'project_id' => $project->getId(),
                'project_code' => $project->getCode(),
                'project_name' => $project->getName(),
                'project_month' => $projectMonth,
                'project_year' => $projectYear,
                'employees_ca_total' => $totalEmployeesCA,
                'pipe_commercial' => $pipeCommercial,
                'total_budget' => $totalBudget,
                'employees_count' => count($employeesDetails),
                'employees_details' => $employeesDetails
            ]
        ];
    }

    /**
     * Get employee CA for a specific month and year with improved logic
     */
    private function getEmployeeCAForMonth(Employee $employee, string $monthName, int $year): float
    {
        error_log("DEBUG: Looking for CA for Employee: " . $employee->getEmployeeCode() . ", Month: " . $monthName . ", Year: " . $year);

        // First, try to find MonthlyActivity for this employee and exact month name
        $monthlyActivity = $this->monthlyActivityRepository->findOneBy([
            'employee' => $employee,
            'monthName' => $monthName
        ]);

        error_log("DEBUG: Found activity with exact month name '" . $monthName . "': " . ($monthlyActivity ? 'YES' : 'NO'));
        // If not found, try French month name
        if (!$monthlyActivity) {
            $frenchMonthName = $this->getFrenchMonthName($monthName);
            if ($frenchMonthName !== $monthName) {
                $monthlyActivity = $this->monthlyActivityRepository->findOneBy([
                    'employee' => $employee,
                    'monthName' => $frenchMonthName
                ]);
                error_log("DEBUG: Found activity with French month name '" . $frenchMonthName . "': " . ($monthlyActivity ? 'YES' : 'NO'));
            }
        }

        // If still not found, try a more flexible search (case-insensitive, partial match)
        if (!$monthlyActivity) {
            $monthlyActivity = $this->findMonthlyActivityFlexible($employee, $monthName);
            error_log("DEBUG: Found activity with flexible search: " . ($monthlyActivity ? 'YES' : 'NO'));
        }

        if (!$monthlyActivity) {
            error_log("DEBUG: No MonthlyActivity found for employee " . $employee->getEmployeeCode() . " in month " . $monthName);

            // Debug: List all available monthly activities for this employee
            $allActivities = $this->monthlyActivityRepository->findBy(['employee' => $employee]);
            error_log("DEBUG: Available activities for this employee:");
            foreach ($allActivities as $activity) {
                error_log("DEBUG: - Month: '" . $activity->getMonthName() . "', CA: " . $activity->calculateCA());
            }

            return 0.0;
        }

        // Calculate and return CA
        $ca = $monthlyActivity->calculateCA();
        error_log("DEBUG: Calculated CA for " . $employee->getEmployeeCode() . ": " . $ca);
        return $ca;
    }

    /**
     * Try to find MonthlyActivity with flexible matching
     */
    private function findMonthlyActivityFlexible(Employee $employee, string $monthName): ?MonthlyActivity
    {
        $allActivities = $this->monthlyActivityRepository->findBy(['employee' => $employee]);

        foreach ($allActivities as $activity) {
            $activityMonth = $activity->getMonthName();

            // Case-insensitive comparison
            if (strcasecmp($activityMonth, $monthName) === 0) {
                return $activity;
            }

            // Check if either contains the other (partial match)
            if (stripos($activityMonth, $monthName) !== false || stripos($monthName, $activityMonth) !== false) {
                return $activity;
            }
        }

        return null;
    }

    /**
     * Get debug information for an employee
     */
    private function getDebugInfoForEmployee(Employee $employee, string $monthName, int $year): array
    {
        $allActivities = $this->monthlyActivityRepository->findBy(['employee' => $employee]);
        $availableMonths = [];

        foreach ($allActivities as $activity) {
            $availableMonths[] = [
                'month_name' => $activity->getMonthName(),
                'ca' => $activity->calculateCA(),
                'actual_internal_revenue' => $activity->getActualInternalRevenue()
            ];
        }

        return [
            'searched_month' => $monthName,
            'searched_year' => $year,
            'available_activities_count' => count($allActivities),
            'available_months' => $availableMonths
        ];
    }

    /**
     * Calculate budgets for all projects
     *
     * @param array $pipeCommercialByProject Array with project_id => pipe_commercial_amount
     * @return array
     */
    public function calculateAllProjectsBudgets(array $pipeCommercialByProject = []): array
    {
        $projects = $this->projectRepository->findAll();
        $results = [];
        $totalBudget = 0.0;

        foreach ($projects as $project) {
            $pipeCommercial = $pipeCommercialByProject[$project->getId()] ?? 0.0;
            $budgetResult = $this->calculateProjectBudget($project, $pipeCommercial);

            $results[] = $budgetResult;
            if ($budgetResult['success']) {
                $totalBudget += $budgetResult['budget'];
            }
        }

        return [
            'success' => true,
            'total_budget' => $totalBudget,
            'projects_count' => count($results),
            'projects_budgets' => $results
        ];
    }

    /**
     * Calculate budget for projects in a specific year
     *
     * @param int $year
     * @param array $pipeCommercialByProject
     * @return array
     */
    public function calculateBudgetForYear(int $year, array $pipeCommercialByProject = []): array
    {
        $qb = $this->projectRepository->createQueryBuilder('p')
            ->where('YEAR(p.projectDate) = :year')
            ->setParameter('year', $year)
            ->orderBy('p.projectDate', 'ASC');
        $projects = $qb->getQuery()->getResult();
        $results = [];
        $totalBudget = 0.0;

        foreach ($projects as $project) {
            $pipeCommercial = $pipeCommercialByProject[$project->getId()] ?? 0.0;
            $budgetResult = $this->calculateProjectBudget($project, $pipeCommercial);

            $results[] = $budgetResult;
            if ($budgetResult['success']) {
                $totalBudget += $budgetResult['budget'];
            }
        }

        return [
            'success' => true,
            'year' => $year,
            'total_budget' => $totalBudget,
            'projects_count' => count($results),
            'projects_budgets' => $results
        ];
    }

    /**
     * Get month name from DateTime
     */
    private function getMonthName(\DateTimeInterface $date): string
    {
        $monthNumber = (int) $date->format('n');
        return self::MONTH_NAMES[$monthNumber];
    }

    /**
     * Get French month name from English month name
     */
    private function getFrenchMonthName(string $englishMonthName): string
    {
        $monthNumber = array_search($englishMonthName, self::MONTH_NAMES);
        if ($monthNumber !== false) {
            return self::MONTH_NAMES_FR[$monthNumber];
        }
        return $englishMonthName;
    }

    /**
     * Get budget summary by month for a specific year
     */
    public function getBudgetSummaryByMonth(int $year, array $pipeCommercialByProject = []): array
    {
        $monthlyBudgets = [];

        // Initialize all months with 0
        for ($month = 1; $month <= 12; $month++) {
            $monthName = self::MONTH_NAMES[$month];
            $monthlyBudgets[$monthName] = [
                'month_name' => $monthName,
                'month_number' => $month,
                'total_budget' => 0.0,
                'total_employees_ca' => 0.0,
                'total_pipe_commercial' => 0.0,
                'projects_count' => 0,
                'projects' => []
            ];
        }

        // Get projects for the year
        $budgetData = $this->calculateBudgetForYear($year, $pipeCommercialByProject);

        foreach ($budgetData['projects_budgets'] as $projectBudget) {
            if (!$projectBudget['success']) continue;

            $details = $projectBudget['details'];
            $monthName = $details['project_month'];

            if (isset($monthlyBudgets[$monthName])) {
                $monthlyBudgets[$monthName]['total_budget'] += $projectBudget['budget'];
                $monthlyBudgets[$monthName]['total_employees_ca'] += $details['employees_ca_total'];
                $monthlyBudgets[$monthName]['total_pipe_commercial'] += $details['pipe_commercial'];
                $monthlyBudgets[$monthName]['projects_count']++;
                $monthlyBudgets[$monthName]['projects'][] = [
                    'project_id' => $details['project_id'],
                    'project_code' => $details['project_code'],
                    'project_name' => $details['project_name'],
                    'budget' => $projectBudget['budget']
                ];
            }
        }

        return [
            'success' => true,
            'year' => $year,
            'total_annual_budget' => $budgetData['total_budget'],
            'monthly_budgets' => array_values($monthlyBudgets)
        ];
    }

    /**
     * Validate and format pipe commercial input
     */
    public function validatePipeCommercialData(array $pipeData): array
    {
        $validated = [];
        $errors = [];
        foreach ($pipeData as $projectId => $amount) {
            if (!is_numeric($projectId)) {
                $errors[] = "Invalid project ID: $projectId";
                continue;
            }
            $projectId = (int) $projectId;
            $project = $this->projectRepository->find($projectId);

            if (!$project) {
                $errors[] = "Project with ID $projectId not found";
                continue;
            }
            if (!is_numeric($amount) || $amount < 0) {
                $errors[] = "Invalid pipe commercial amount for project $projectId: $amount";
                continue;
            }
            $validated[$projectId] = (float) $amount;
        }
        return [
            'success' => empty($errors),
            'validated_data' => $validated,
            'errors' => $errors
        ];
    }

    /**
     * Calculate total budget for a list of selected projects, adding a global pipe commercial amount once.
     *
     * @param array $projectIds Array of project IDs.
     * @param float $globalPipeCommercial Global commercial pipeline amount to add to the total.
     * @return array
     */
    public function calculateProjectsByIdsBudget(array $projectIds, float $globalPipeCommercial): array
    {
        $totalEmployeesCA = 0.0;
        $successfulProjectsCount = 0;
        $errors = [];

        foreach ($projectIds as $projectId) {
            $project = $this->projectRepository->find($projectId);
            if (!$project) {
                $errors[] = "Project with ID {$projectId} not found.";
                continue;
            }

            // Calculate individual project budget with 0 pipe_commercial, as global will be added later
            $budgetResult = $this->calculateProjectBudget($project, 0.0);

            if ($budgetResult['success']) {
                $totalEmployeesCA += $budgetResult['details']['employees_ca_total'];
                $successfulProjectsCount++;
            } else {
                $errors[] = "Could not calculate budget for project {$project->getId()} ({$project->getName()}): {$budgetResult['message']}";
            }
        }

        $finalTotalBudget = $totalEmployeesCA + $globalPipeCommercial;

        return [
            'success' => empty($errors),
            'total_budget' => $finalTotalBudget,
            'total_employees_ca' => $totalEmployeesCA,
            'global_pipe_commercial_applied' => $globalPipeCommercial,
            'selected_projects_count' => count($projectIds),
            'successful_calculations_count' => $successfulProjectsCount,
            'errors' => $errors
        ];
    }

    /**
     * Debug method to check data availability
     */
    public function debugEmployeeActivities(Employee $employee): array
    {
        $activities = $this->monthlyActivityRepository->findBy(['employee' => $employee]);
        $debug = [
            'employee_id' => $employee->getId(),
            'employee_code' => $employee->getEmployeeCode(),
            'total_activities' => count($activities),
            'activities' => []
        ];
        foreach ($activities as $activity) {
            $debug['activities'][] = [
                'id' => $activity->getId(),
                'month_name' => $activity->getMonthName(),
                'actual_resource_usage' => $activity->getActualResourceUsage(),
                'actual_internal_revenue' => $activity->getActualInternalRevenue(),
                'calculated_ca' => $activity->calculateCA(),
                'calculated_values' => $activity->getCalculatedValues()
            ];
        }
        return $debug;
    }
}
