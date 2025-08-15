<?php

namespace App\Service;

use App\Entity\Employee;
use App\Entity\Project;
use App\Entity\ProjectTimePeriod;
use App\Repository\EmployeeRepository;
use App\Repository\ProjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class ProjectImportService
{
    private array $projectCache = []; // Cache to store projects processed during the current import
    private array $timePeriodCache = []; // Cache for project time periods

    public function __construct(
        private EntityManagerInterface $entityManager,
        private EmployeeRepository $employeeRepository,
        private ProjectRepository $projectRepository
    ) {
    }

    /**
     * Import Excel file with project, time period, and employee data
     * Expected columns: Time Period | Projet | Employee
     */
    public function importProjectEmployeeData(UploadedFile $file): array
    {
        $results = [
            'success' => 0,
            'errors' => [],
            'projects_created' => 0,
            'time_periods_created' => 0,
            'relationships_created' => 0,
            'skipped' => 0
        ];

        try {
            $spreadsheet = IOFactory::load($file->getPathname());
            $worksheet = $spreadsheet->getActiveSheet();
            $rows = $worksheet->toArray();

            $this->projectCache = []; // Clear caches for each new import
            $this->timePeriodCache = [];

            // Skip header row if exists
            $hasHeader = $this->hasHeaderRow($rows);
            $startRow = $hasHeader ? 1 : 0;

            for ($i = $startRow; $i < count($rows); $i++) {
                $row = $rows[$i];

                // Check for 3-column format: Time Period | Projet | Employee
                if (count($row) < 3 || empty($row[0]) || empty($row[1]) || empty($row[2])) {
                    $results['skipped']++;
                    continue; // Skip incomplete rows
                }

                $timePeriodString = trim($row[0]); // Column A: Time Period
                $projectString = trim($row[1]);    // Column B: Projet
                $employeeCode = trim($row[2]);     // Column C: Employee

                try {
                    $this->processProjectEmployeeTimePeriodRow(
                        $timePeriodString, 
                        $projectString, 
                        $employeeCode, 
                        $results
                    );
                } catch (\Exception $e) {
                    $results['errors'][] = "Row " . ($i + 1) . ": " . $e->getMessage();
                }
            }

            $this->entityManager->flush();
            $results['success'] = 1;

        } catch (\Exception $e) {
            $results['errors'][] = "File processing error: " . $e->getMessage();
        }

        return $results;
    }

    /**
     * Process a single row with time period, project, and employee data
     */
    private function processProjectEmployeeTimePeriodRow(
        string $timePeriodString, 
        string $projectString, 
        string $employeeCode, 
        array &$results
    ): void {
        // Parse time period
        $timePeriod = ProjectTimePeriod::parseTimePeriod($timePeriodString);
        if (!$timePeriod) {
            throw new \Exception("Invalid time period format: $timePeriodString");
        }

        // Parse project string
        $projectData = Project::parseProjectString($projectString);
        if (!$projectData['name'] || !$projectData['code']) {
            throw new \Exception("Invalid project format: $projectString");
        }

        // Find or create project
        $project = $this->findOrCreateProject($projectData, $results);

        // Find employee
        $employee = $this->employeeRepository->findOneBy(['employeeCode' => $employeeCode]);
        if (!$employee) {
            throw new \Exception("Employee not found with code: $employeeCode");
        }

        // Find or create project time period
        $projectTimePeriod = $this->findOrCreateProjectTimePeriod($project, $timePeriod, $results);

        // Add employee to project time period if not already assigned
        if (!$projectTimePeriod->hasEmployee($employee)) {
            $projectTimePeriod->addEmployee($employee);
            $results['relationships_created']++;
        }
    }

    /**
     * Find or create project with caching
     */
    private function findOrCreateProject(array $projectData, array &$results): Project
    {
        $projectCode = $projectData['code'];
        
        // Check cache first
        if (isset($this->projectCache[$projectCode])) {
            return $this->projectCache[$projectCode];
        }

        // Query database
        $project = $this->projectRepository->findByCode($projectCode);
        
        if (!$project) {
            $project = new Project();
            $project->setName($projectData['name']);
            $project->setCode($projectCode);
            
            $this->entityManager->persist($project);
            $results['projects_created']++;
        }

        // Add to cache
        $this->projectCache[$projectCode] = $project;
        
        return $project;
    }

    /**
     * Find or create project time period with caching
     */
    private function findOrCreateProjectTimePeriod(
        Project $project, 
        \DateTimeInterface $timePeriod, 
        array &$results
    ): ProjectTimePeriod {
        $cacheKey = $project->getCode() . '|' . $timePeriod->format('Y-m');
        
        // Check cache first
        if (isset($this->timePeriodCache[$cacheKey])) {
            return $this->timePeriodCache[$cacheKey];
        }

        // Check if time period already exists for this project
        $projectTimePeriod = null;
        foreach ($project->getTimePeriods() as $existingTimePeriod) {
            if ($existingTimePeriod->getTimePeriod() && 
                $existingTimePeriod->getTimePeriod()->format('Y-m') === $timePeriod->format('Y-m')) {
                $projectTimePeriod = $existingTimePeriod;
                break;
            }
        }

        if (!$projectTimePeriod) {
            $projectTimePeriod = new ProjectTimePeriod();
            $projectTimePeriod->setProject($project);
            $projectTimePeriod->setTimePeriod($timePeriod);
            $project->addTimePeriod($projectTimePeriod);
            
            $this->entityManager->persist($projectTimePeriod);
            $results['time_periods_created']++;
        }

        // Add to cache
        $this->timePeriodCache[$cacheKey] = $projectTimePeriod;
        
        return $projectTimePeriod;
    }

    /**
     * Check if first row contains headers
     */
    private function hasHeaderRow(array $rows): bool
    {
        if (empty($rows)) {
            return false;
        }

        $firstRow = $rows[0];

        // Check if first row contains typical header words
        $headerKeywords = [
            'time period', 'période', 'period', 'date', 
            'projet', 'project', 'employee', 'employé', 'code'
        ];

        foreach ($firstRow as $cell) {
            $cellLower = strtolower(trim($cell ?? ''));
            foreach ($headerKeywords as $keyword) {
                if (strpos($cellLower, $keyword) !== false) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Validate Excel file structure for the new 3-column format
     */
    public function validateExcelStructure(UploadedFile $file): array
    {
        $validation = [
            'valid' => false,
            'errors' => [],
            'warnings' => []
        ];

        try {
            $spreadsheet = IOFactory::load($file->getPathname());
            $worksheet = $spreadsheet->getActiveSheet();
            $rows = $worksheet->toArray();

            if (empty($rows)) {
                $validation['errors'][] = "Excel file is empty";
                return $validation;
            }

            // Check if we have at least 3 columns
            $firstRow = $rows[0];
            if (count($firstRow) < 3) {
                $validation['errors'][] = "Excel file must have at least 3 columns (Time Period, Projet, Employee)";
                return $validation;
            }

            // Validate sample data rows
            $hasHeader = $this->hasHeaderRow($rows);
            $startRow = $hasHeader ? 1 : 0;
            $dataRows = 0;
            $invalidTimePeriods = 0;
            $invalidProjects = 0;
            $emptyEmployees = 0;

            for ($i = $startRow; $i < min(count($rows), $startRow + 10); $i++) { // Check first 10 data rows
                $row = $rows[$i];
                
                if (empty($row[0]) && empty($row[1]) && empty($row[2])) {
                    continue; // Skip completely empty rows
                }

                $dataRows++;

                // Validate time period format
                if (!empty($row[0])) {
                    $timePeriod = ProjectTimePeriod::parseTimePeriod(trim($row[0]));
                    if (!$timePeriod) {
                        $invalidTimePeriods++;
                    }
                }

                // Validate project format
                if (!empty($row[1])) {
                    $projectData = Project::parseProjectString(trim($row[1]));
                    if (!$projectData['name'] || !$projectData['code']) {
                        $invalidProjects++;
                    }
                }

                // Check employee code
                if (empty($row[2])) {
                    $emptyEmployees++;
                }
            }

            if ($dataRows === 0) {
                $validation['errors'][] = "No valid data rows found";
                return $validation;
            }

            // Add warnings for potential issues
            if ($invalidTimePeriods > 0) {
                $validation['warnings'][] = "$invalidTimePeriods rows have invalid time period formats";
            }
            
            if ($invalidProjects > 0) {
                $validation['warnings'][] = "$invalidProjects rows have invalid project formats";
            }
            
            if ($emptyEmployees > 0) {
                $validation['warnings'][] = "$emptyEmployees rows have empty employee codes";
            }

            $validation['valid'] = true;
            $validation['warnings'][] = "Found $dataRows data rows to process (3-column format: Time Period | Projet | Employee)";

        } catch (\Exception $e) {
            $validation['errors'][] = "Error reading Excel file: " . $e->getMessage();
        }

        return $validation;
    }

    /**
     * Legacy method for backward compatibility with 2-column format
     * @deprecated Use importProjectEmployeeData() with 3-column format instead
     */
    public function importLegacyProjectEmployeeData(UploadedFile $file): array
    {
        $results = [
            'success' => 0,
            'errors' => [],
            'projects_created' => 0,
            'relationships_created' => 0,
            'skipped' => 0
        ];

        try {
            $spreadsheet = IOFactory::load($file->getPathname());
            $worksheet = $spreadsheet->getActiveSheet();
            $rows = $worksheet->toArray();

            $this->projectCache = [];

            $hasHeader = $this->hasHeaderRow($rows);
            $startRow = $hasHeader ? 1 : 0;

            for ($i = $startRow; $i < count($rows); $i++) {
                $row = $rows[$i];

                if (empty($row[0]) || empty($row[1])) {
                    $results['skipped']++;
                    continue;
                }

                $projectString = trim($row[0]); // Column A: projet
                $employeeCode = trim($row[1]);  // Column B: employee

                try {
                    $this->processLegacyProjectEmployeeRow($projectString, $employeeCode, $results);
                } catch (\Exception $e) {
                    $results['errors'][] = "Row " . ($i + 1) . ": " . $e->getMessage();
                }
            }

            $this->entityManager->flush();
            $results['success'] = 1;

        } catch (\Exception $e) {
            $results['errors'][] = "File processing error: " . $e->getMessage();
        }

        return $results;
    }

    /**
     * Process legacy 2-column format row
     */
    private function processLegacyProjectEmployeeRow(string $projectString, string $employeeCode, array &$results): void
    {
        $projectData = Project::parseProjectString($projectString);

        if (!$projectData['name'] || !$projectData['code']) {
            throw new \Exception("Invalid project format: $projectString");
        }

        $project = $this->findOrCreateProject($projectData, $results);

        $employee = $this->employeeRepository->findOneBy(['employeeCode' => $employeeCode]);
        if (!$employee) {
            throw new \Exception("Employee not found with code: $employeeCode");
        }

        // Use legacy method for backward compatibility
        if (!$project->getEmployees()->contains($employee)) {
            $project->addEmployee($employee);
            $results['relationships_created']++;
        }
    }
}