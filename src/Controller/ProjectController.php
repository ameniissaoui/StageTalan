<?php

namespace App\Controller;

use App\Entity\Project;
use App\Entity\ProjectTimePeriod;
use App\Entity\Employee;
use App\Repository\ProjectRepository;
use App\Repository\EmployeeRepository;
use App\Service\ProjectImportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use App\Service\ProjectBudgetService;

#[Route('/import')]
class ProjectController extends AbstractController
{
    public function __construct(
        private ProjectImportService $excelImportService,
        private ValidatorInterface $validator,
        private ProjectRepository $projectRepository,
        private EmployeeRepository $employeeRepository,
        private EntityManagerInterface $entityManager,
        private ProjectBudgetService $budgetService
    ) {
    }

    /**
     * Render the main import/display page
     */
    #[Route('/', name: 'import_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('project/import.html.twig');
    }

    /**
     * Import project-employee data from Excel
     */
    #[Route('/project-employees', name: 'import_project_employees', methods: ['POST'])]
    public function importProjectEmployees(Request $request): JsonResponse
    {
        /** @var UploadedFile|null $file */
        $file = $request->files->get('excel_file');
        if (!$file) {
            return $this->json([
                'success' => false,
                'message' => 'No file uploaded'
            ], Response::HTTP_BAD_REQUEST);
        }

        // Validate file
        $violations = $this->validator->validate($file, [
            new Assert\NotBlank(),
            new Assert\File([
                'maxSize' => '10M',
                'mimeTypes' => [
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'application/excel',
                    'application/x-excel',
                    'application/x-msexcel'
                ],
                'mimeTypesMessage' => 'Please upload a valid Excel file (.xls or .xlsx)'
            ])
        ]);

        if (count($violations) > 0) {
            return $this->json([
                'success' => false,
                'message' => 'File validation failed',
                'errors' => array_map(fn($v) => $v->getMessage(), iterator_to_array($violations))
            ], Response::HTTP_BAD_REQUEST);
        }

        // Validate Excel structure
        $structureValidation = $this->excelImportService->validateExcelStructure($file);
        if (!$structureValidation['valid']) {
            return $this->json([
                'success' => false,
                'message' => 'Excel file structure is invalid',
                'errors' => $structureValidation['errors']
            ], Response::HTTP_BAD_REQUEST);
        }

        // Process import
        try {
            $results = $this->excelImportService->importProjectEmployeeData($file);
            if ($results['success']) {
                return $this->json([
                    'success' => true,
                    'message' => 'Import completed successfully',
                    'data' => [
                        'projects_created' => $results['projects_created'],
                        'relationships_created' => $results['relationships_created'],
                        'skipped_rows' => $results['skipped'],
                        'errors' => $results['errors']
                    ]
                ]);
            } else {
                return $this->json([
                    'success' => false,
                    'message' => 'Import failed',
                    'errors' => $results['errors']
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Import failed with exception: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Validate Excel file structure
     */
    #[Route('/validate-excel', name: 'validate_excel_structure', methods: ['POST'])]
    public function validateExcelStructure(Request $request): JsonResponse
    {
        /** @var UploadedFile|null $file */
        $file = $request->files->get('excel_file');
        if (!$file) {
            return $this->json([
                'success' => false,
                'message' => 'No file uploaded'
            ], Response::HTTP_BAD_REQUEST);
        }

        // Validate file format first
        $violations = $this->validator->validate($file, [
            new Assert\File([
                'maxSize' => '10M',
                'mimeTypes' => [
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'application/excel',
                    'application/x-excel',
                    'application/x-msexcel'
                ],
                'mimeTypesMessage' => 'Please upload a valid Excel file (.xls or .xlsx)'
            ])
        ]);

        if (count($violations) > 0) {
            return $this->json([
                'success' => false,
                'message' => 'File validation failed',
                'errors' => array_map(fn($v) => $v->getMessage(), iterator_to_array($violations))
            ], Response::HTTP_BAD_REQUEST);
        }

        // Validate structure
        $validation = $this->excelImportService->validateExcelStructure($file);
        return $this->json([
            'success' => $validation['valid'],
            'message' => $validation['valid'] ? 'Excel structure is valid' : 'Excel structure validation failed',
            'errors' => $validation['errors'],
            'warnings' => $validation['warnings'] ?? []
        ]);
    }

    /**
     * Get all projects with their employees
     */
    #[Route('/projects', name: 'get_projects', methods: ['GET'])]
    public function getProjects(Request $request): JsonResponse
    {
        try {
            $search = $request->query->get('search', '');
            $filter = $request->query->get('filter', '');
            $limit = $request->query->getInt('limit', 100);
            $offset = $request->query->getInt('offset', 0);

            // Build query with time periods
            $queryBuilder = $this->projectRepository->createQueryBuilder('p')
                ->leftJoin('p.timePeriods', 'tp')
                ->leftJoin('tp.employees', 'e')
                ->addSelect('tp', 'e')
                ->setFirstResult($offset)
                ->setMaxResults($limit);

            // Apply search filter
            if (!empty($search)) {
                $queryBuilder
                    ->andWhere('p.name LIKE :search OR p.code LIKE :search OR e.employeeCode LIKE :search')
                    ->setParameter('search', '%' . $search . '%');
            }

            // Apply additional filters
            switch ($filter) {
                case 'recent':
                    $thirtyDaysAgo = new \DateTime('-30 days');
                    $queryBuilder
                        ->andWhere('tp.timePeriod >= :date')
                        ->setParameter('date', $thirtyDaysAgo);
                    break;
                case 'has_employees':
                    $queryBuilder->andWhere('SIZE(tp.employees) > 0');
                    break;
                case 'no_employees':
                    $queryBuilder->andWhere('SIZE(p.timePeriods) = 0');
                    break;
            }

            $projects = $queryBuilder->getQuery()->getResult();

            // Format projects data with time periods
            $projectsData = array_map(function (Project $project) {
                return [
                    'id' => $project->getId(),
                    'code' => $project->getCode(),
                    'name' => $project->getName(),
                    'legacy_date' => $project->getProjectDate() ? $project->getProjectDate()->format('Y-m-d') : null,
                    'time_periods' => array_map(function ($timePeriod) {
                        return [
                            'id' => $timePeriod->getId(),
                            'time_period' => $timePeriod->getFormattedTimePeriod(),
                            'date' => $timePeriod->getTimePeriod()->format('Y-m-d'),
                            'employees' => array_map(function (Employee $employee) {
                                return [
                                    'id' => $employee->getId(),
                                    'code' => $employee->getEmployeeCode(),
                                    'email' => $employee->getEmail(),
                                    'seniority' => $employee->getSeniority(),
                                    'salary' => $employee->getSalary()
                                ];
                            }, $timePeriod->getEmployees()->toArray())
                        ];
                    }, $project->getTimePeriods()->toArray()),
                    'total_employees' => $project->getAllEmployees()->count(),
                    'status' => $this->determineProjectStatus($project)
                ];
            }, $projects);

            return $this->json([
                'success' => true,
                'data' => $projectsData,
                'total' => count($projectsData)
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to fetch projects: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }


    /**
     * Get project statistics
     */
    #[Route('/statistics', name: 'get_statistics', methods: ['GET'])]
    public function getStatistics(): JsonResponse
    {
        try {
            $totalProjects = $this->projectRepository->count([]);
            $totalEmployees = $this->employeeRepository->count([]);

            // Count total time periods
            $qb = $this->entityManager->createQueryBuilder();
            $totalTimePeriods = $qb
                ->select('COUNT(tp.id)')
                ->from(ProjectTimePeriod::class, 'tp')
                ->getQuery()
                ->getSingleScalarResult();

            // Count total relationships (employee assignments to time periods)
            $totalRelationships = $qb
                ->select('COUNT(tp.id)')
                ->from(ProjectTimePeriod::class, 'tp')
                ->join('tp.employees', 'e')
                ->getQuery()
                ->getSingleScalarResult();

            // Count recent time periods (last 30 days)
            $thirtyDaysAgo = new \DateTime('-30 days');
            $recentTimePeriods = $qb
                ->select('COUNT(tp.id)')
                ->from(ProjectTimePeriod::class, 'tp')
                ->where('tp.timePeriod >= :date')
                ->setParameter('date', $thirtyDaysAgo)
                ->getQuery()
                ->getSingleScalarResult();

            return $this->json([
                'success' => true,
                'data' => [
                    'total_projects' => (int) $totalProjects,
                    'total_employees' => (int) $totalEmployees,
                    'total_time_periods' => (int) $totalTimePeriods,
                    'total_relationships' => (int) $totalRelationships,
                    'recent_time_periods' => (int) $recentTimePeriods
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to fetch statistics: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Get a single project by ID
     */
    #[Route('/projects/{id}', name: 'get_project', methods: ['GET'])]
    public function getProject(int $id): JsonResponse
    {
        try {
            $project = $this->projectRepository->createQueryBuilder('p')
                ->leftJoin('p.timePeriods', 'tp')
                ->leftJoin('tp.employees', 'e')
                ->addSelect('tp', 'e')
                ->where('p.id = :id')
                ->setParameter('id', $id)
                ->getQuery()
                ->getOneOrNullResult();

            if (!$project) {
                return $this->json([
                    'success' => false,
                    'message' => 'Project not found'
                ], Response::HTTP_NOT_FOUND);
            }

            return $this->json([
                'success' => true,
                'data' => [
                    'id' => $project->getId(),
                    'code' => $project->getCode(),
                    'name' => $project->getName(),
                    'legacy_date' => $project->getProjectDate() ? $project->getProjectDate()->format('Y-m-d') : null,
                    'time_periods' => array_map(function ($timePeriod) {
                        return [
                            'id' => $timePeriod->getId(),
                            'time_period' => $timePeriod->getFormattedTimePeriod(),
                            'date' => $timePeriod->getTimePeriod()->format('Y-m-d'),
                            'employees' => array_map(function (Employee $employee) {
                                return [
                                    'id' => $employee->getId(),
                                    'code' => $employee->getEmployeeCode(),
                                    'email' => $employee->getEmail(),
                                    'seniority' => $employee->getSeniority(),
                                    'salary' => $employee->getSalary()
                                ];
                            }, $timePeriod->getEmployees()->toArray())
                        ];
                    }, $project->getTimePeriods()->toArray()),
                    'total_employees' => $project->getAllEmployees()->count(),
                    'time_period_summary' => $project->getTimePeriodSummary(),
                    'status' => $this->determineProjectStatus($project)
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to fetch project: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Update a project
     */
    #[Route('/projects/{id}', name: 'update_project', methods: ['PUT', 'PATCH'])]
    public function updateProject(int $id, Request $request): JsonResponse
    {
        try {
            $project = $this->projectRepository->find($id);
            if (!$project) {
                return $this->json([
                    'success' => false,
                    'message' => 'Project not found'
                ], Response::HTTP_NOT_FOUND);
            }

            $data = json_decode($request->getContent(), true);

            // Update project fields that exist in your entity
            if (isset($data['name'])) {
                $project->setName($data['name']);
            }
            if (isset($data['code'])) {
                $project->setCode($data['code']);
            }
            if (isset($data['date'])) {
                $project->setProjectDate(new \DateTime($data['date']));
            }

            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'message' => 'Project updated successfully'
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to update project: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Delete a project
     */
    #[Route('/projects/{id}', name: 'delete_project', methods: ['DELETE'])]
    public function deleteProject(int $id): JsonResponse
    {
        try {
            $project = $this->projectRepository->find($id);
            if (!$project) {
                return $this->json([
                    'success' => false,
                    'message' => 'Project not found'
                ], Response::HTTP_NOT_FOUND);
            }

            $this->entityManager->remove($project);
            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'message' => 'Project deleted successfully'
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to delete project: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Create test data for development/testing
     */
    #[Route('/create-test-data', name: 'create_test_data', methods: ['POST'])]
    public function createTestData(): JsonResponse
    {
        try {
            // Create test employees if they don't exist
            $testEmployees = [
                ['code' => 'EMP001', 'email' => 'emp001@company.com', 'seniority' => 'senior', 'salary' => '5000.00'],
                ['code' => 'EMP002', 'email' => 'emp002@company.com', 'seniority' => 'junior', 'salary' => '3000.00'],
                ['code' => 'EMP003', 'email' => 'emp003@company.com', 'seniority' => 'senior', 'salary' => '4500.00'],
                ['code' => 'EMP004', 'email' => 'emp004@company.com', 'seniority' => 'junior', 'salary' => '2800.00'],
                ['code' => 'EMP005', 'email' => 'emp005@company.com', 'seniority' => 'senior', 'salary' => '5200.00'],
            ];
            $employees = [];
            $employeesCreated = 0;
            foreach ($testEmployees as $empData) {
                $employee = $this->employeeRepository->findOneBy(['employeeCode' => $empData['code']]);
                if (!$employee) {
                    $employee = new Employee();
                    $employee->setEmployeeCode($empData['code']);
                    $employee->setEmail($empData['email']);
                    $employee->setSeniority($empData['seniority']);
                    $employee->setSalary($empData['salary']);
                    $this->entityManager->persist($employee);
                    $employeesCreated++;
                }
                $employees[] = $employee;
            }

            // Create test projects
            $testProjects = [
                [
                    'name' => 'Website Redesign',
                    'code' => '202401-WEB-001-0001',
                    'date' => new \DateTime('2024-01-15'),
                    'employees' => [$employees[0], $employees[1], $employees[2]]
                ],
                [
                    'name' => 'Mobile App Development',
                    'code' => '202402-MOB-002-0001',
                    'date' => new \DateTime('2024-02-01'),
                    'employees' => [$employees[1], $employees[3]]
                ],
                [
                    'name' => 'Database Migration',
                    'code' => '202401-DB-003-0001',
                    'date' => new \DateTime('2024-01-30'),
                    'employees' => [$employees[0], $employees[4]]
                ],
                [
                    'name' => 'API Integration',
                    'code' => '202403-API-004-0001',
                    'date' => new \DateTime('2024-03-01'),
                    'employees' => [$employees[2], $employees[3], $employees[4]]
                ],
                [
                    'name' => 'Security Audit',
                    'code' => '202404-SEC-005-0001',
                    'date' => null,
                    'employees' => [$employees[4]]
                ]
            ];
            $projectsCreated = 0;
            foreach ($testProjects as $projectData) {
                $existingProject = $this->projectRepository->findOneBy(['code' => $projectData['code']]);
                if (!$existingProject) {
                    $project = new Project();
                    $project->setName($projectData['name']);
                    $project->setCode($projectData['code']);
                    if ($projectData['date']) {
                        $project->setProjectDate($projectData['date']);
                    }
                    foreach ($projectData['employees'] as $employee) {
                        $project->addEmployee($employee);
                    }
                    $this->entityManager->persist($project);
                    $projectsCreated++;
                }
            }

            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'message' => 'Test data created successfully',
                'data' => [
                    'employees_created' => $employeesCreated,
                    'projects_created' => $projectsCreated
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to create test data: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Clear all project data (for testing)
     */
    #[Route('/clear-data', name: 'clear_data', methods: ['DELETE'])]
    public function clearData(): JsonResponse
    {
        try {
            // Remove all projects (this will also remove relationships due to cascade)
            $projects = $this->projectRepository->findAll();
            foreach ($projects as $project) {
                $this->entityManager->remove($project);
            }
            // Optionally remove employees too
            $employees = $this->employeeRepository->findAll();
            foreach ($employees as $employee) {
                $this->entityManager->remove($employee);
            }
            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'message' => 'All data cleared successfully'
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to clear data: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Determine project status based on date and other factors
     */
    private function determineProjectStatus(Project $project): string
    {
        $projectDate = $project->getProjectDate();

        if (!$projectDate) {
            return 'Planning';
        }
        $now = new \DateTime();
        $daysDiff = $now->diff($projectDate)->days;

        if ($projectDate > $now) {
            return 'Scheduled';
        } elseif ($daysDiff <= 30) {
            return 'Active';
        } else {
            return 'Completed';
        }
    }

    /**
     * Calculate budget for a specific project
     */
    #[Route('/projects/{id}/budget', name: 'calculate_project_budget', methods: ['POST'])]
    public function calculateProjectBudget(int $id, Request $request): JsonResponse
    {
        try {
            $project = $this->projectRepository->find($id);
            if (!$project) {
                return $this->json([
                    'success' => false,
                    'message' => 'Project not found'
                ], Response::HTTP_NOT_FOUND);
            }

            $data = json_decode($request->getContent(), true) ?? [];
            $pipeCommercial = (float) ($data['pipe_commercial'] ?? 0.0);

            $budgetResult = $this->budgetService->calculateProjectBudget($project, $pipeCommercial);

            return $this->json($budgetResult);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to calculate project budget: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Calculate budgets for all projects
     */
    #[Route('/budgets/calculate-all', name: 'calculate_all_budgets', methods: ['POST'])]
    public function calculateAllBudgets(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true) ?? [];
            $pipeCommercialData = $data['pipe_commercial_by_project'] ?? [];

            // Validate pipe commercial data
            $validation = $this->budgetService->validatePipeCommercialData($pipeCommercialData);

            if (!$validation['success']) {
                return $this->json([
                    'success' => false,
                    'message' => 'Invalid pipe commercial data',
                    'errors' => $validation['errors']
                ], Response::HTTP_BAD_REQUEST);
            }

            $budgetResults = $this->budgetService->calculateAllProjectsBudgets($validation['validated_data']);

            return $this->json($budgetResults);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to calculate budgets: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Calculate budgets for a specific year
     */
    #[Route('/budgets/year/{year}', name: 'calculate_year_budget', methods: ['POST'])]
    public function calculateYearBudget(int $year, Request $request): JsonResponse
    {
        try {
            if ($year < 2020 || $year > 2030) {
                return $this->json([
                    'success' => false,
                    'message' => 'Invalid year. Please provide a year between 2020 and 2030.'
                ], Response::HTTP_BAD_REQUEST);
            }

            $data = json_decode($request->getContent(), true) ?? [];
            $pipeCommercialData = $data['pipe_commercial_by_project'] ?? [];

            // Validate pipe commercial data
            $validation = $this->budgetService->validatePipeCommercialData($pipeCommercialData);

            if (!$validation['success']) {
                return $this->json([
                    'success' => false,
                    'message' => 'Invalid pipe commercial data',
                    'errors' => $validation['errors']
                ], Response::HTTP_BAD_REQUEST);
            }

            $budgetResults = $this->budgetService->calculateBudgetForYear($year, $validation['validated_data']);

            return $this->json($budgetResults);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to calculate year budget: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Get budget summary by month for a specific year
     */
    #[Route('/budgets/year/{year}/monthly-summary', name: 'get_monthly_budget_summary', methods: ['POST'])]
    public function getMonthlyBudgetSummary(int $year, Request $request): JsonResponse
    {
        try {
            if ($year < 2020 || $year > 2030) {
                return $this->json([
                    'success' => false,
                    'message' => 'Invalid year. Please provide a year between 2020 and 2030.'
                ], Response::HTTP_BAD_REQUEST);
            }

            $data = json_decode($request->getContent(), true) ?? [];
            $pipeCommercialData = $data['pipe_commercial_by_project'] ?? [];

            // Validate pipe commercial data
            $validation = $this->budgetService->validatePipeCommercialData($pipeCommercialData);

            if (!$validation['success']) {
                return $this->json([
                    'success' => false,
                    'message' => 'Invalid pipe commercial data',
                    'errors' => $validation['errors']
                ], Response::HTTP_BAD_REQUEST);
            }

            $monthlyBudgets = $this->budgetService->getBudgetSummaryByMonth($year, $validation['validated_data']);

            return $this->json($monthlyBudgets);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to get monthly budget summary: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Calculate budget for selected projects
     */
    #[Route('/budgets/calculate-selected', name: 'calculate_selected_budgets', methods: ['POST'])]
    public function calculateSelectedBudgets(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);
            $projectIds = $data['project_ids'] ?? [];
            $globalPipeCommercial = (float) ($data['global_pipe_commercial'] ?? 0.0);

            if (empty($projectIds)) {
                return $this->json([
                    'success' => false,
                    'message' => 'No projects selected for calculation.'
                ], Response::HTTP_BAD_REQUEST);
            }

            $budgetResult = $this->budgetService->calculateProjectsByIdsBudget($projectIds, $globalPipeCommercial);

            return $this->json($budgetResult);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to calculate selected projects budget: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Get budget dashboard data
     */
    #[Route('/budgets/dashboard', name: 'get_budget_dashboard', methods: ['GET'])]
    public function getBudgetDashboard(Request $request): JsonResponse
    {
        try {
            $year = $request->query->getInt('year', (int) date('Y'));

            if ($year < 2020 || $year > 2030) {
                return $this->json([
                    'success' => false,
                    'message' => 'Invalid year. Please provide a year between 2020 and 2030.'
                ], Response::HTTP_BAD_REQUEST);
            }

            // Get basic budget data without pipe commercial (set to 0 for dashboard)
            $yearBudget = $this->budgetService->calculateBudgetForYear($year, []);
            $monthlyBudgets = $this->budgetService->getBudgetSummaryByMonth($year, []);

            // Calculate some additional statistics
            $totalProjects = count($yearBudget['projects_budgets']);
            $activeProjects = array_filter($yearBudget['projects_budgets'], fn($p) => $p['success']);
            $totalEmployeesCA = array_sum(array_map(
                fn($p) => $p['success'] ? $p['details']['employees_ca_total'] : 0,
                $yearBudget['projects_budgets']
            ));

            return $this->json([
                'success' => true,
                'year' => $year,
                'summary' => [
                    'total_budget' => $yearBudget['total_budget'],
                    'total_employees_ca' => $totalEmployeesCA,
                    'total_projects' => $totalProjects,
                    'active_projects' => count($activeProjects),
                    'average_project_budget' => $totalProjects > 0 ? $yearBudget['total_budget'] / $totalProjects : 0
                ],
                'monthly_breakdown' => $monthlyBudgets['monthly_budgets'],
                'top_projects' => array_slice(
                    array_filter($yearBudget['projects_budgets'], fn($p) => $p['success']),
                    0,
                    10
                )
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to get budget dashboard: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }
    /**
     * Add employee to project time period
     */
    #[Route('/projects/{projectId}/time-periods/{timePeriodId}/employees/{employeeId}', name: 'add_employee_to_time_period', methods: ['POST'])]
    public function addEmployeeToTimePeriod(int $projectId, int $timePeriodId, int $employeeId): JsonResponse
    {
        try {
            $project = $this->projectRepository->find($projectId);
            if (!$project) {
                return $this->json([
                    'success' => false,
                    'message' => 'Project not found'
                ], Response::HTTP_NOT_FOUND);
            }

            $timePeriod = $this->entityManager->find(ProjectTimePeriod::class, $timePeriodId);
            if (!$timePeriod || $timePeriod->getProject() !== $project) {
                return $this->json([
                    'success' => false,
                    'message' => 'Time period not found for this project'
                ], Response::HTTP_NOT_FOUND);
            }

            $employee = $this->employeeRepository->find($employeeId);
            if (!$employee) {
                return $this->json([
                    'success' => false,
                    'message' => 'Employee not found'
                ], Response::HTTP_NOT_FOUND);
            }

            if (!$timePeriod->hasEmployee($employee)) {
                $timePeriod->addEmployee($employee);
                $this->entityManager->flush();
            }

            return $this->json([
                'success' => true,
                'message' => 'Employee added to time period successfully'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to add employee to time period: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Remove employee from project time period
     */
    #[Route('/projects/{projectId}/time-periods/{timePeriodId}/employees/{employeeId}', name: 'remove_employee_from_time_period', methods: ['DELETE'])]
    public function removeEmployeeFromTimePeriod(int $projectId, int $timePeriodId, int $employeeId): JsonResponse
    {
        try {
            $project = $this->projectRepository->find($projectId);
            if (!$project) {
                return $this->json([
                    'success' => false,
                    'message' => 'Project not found'
                ], Response::HTTP_NOT_FOUND);
            }

            $timePeriod = $this->entityManager->find(ProjectTimePeriod::class, $timePeriodId);
            if (!$timePeriod || $timePeriod->getProject() !== $project) {
                return $this->json([
                    'success' => false,
                    'message' => 'Time period not found for this project'
                ], Response::HTTP_NOT_FOUND);
            }

            $employee = $this->employeeRepository->find($employeeId);
            if (!$employee) {
                return $this->json([
                    'success' => false,
                    'message' => 'Employee not found'
                ], Response::HTTP_NOT_FOUND);
            }

            $timePeriod->removeEmployee($employee);
            $this->entityManager->flush();

            return $this->json([
                'success' => true,
                'message' => 'Employee removed from time period successfully'
            ]);

        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'message' => 'Failed to remove employee from time period: ' . $e->getMessage()
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

}
