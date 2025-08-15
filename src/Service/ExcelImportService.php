<?php

namespace App\Service;

use App\Entity\Employee;
use App\Entity\MonthlyActivity;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ExcelImportService
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        $this->entityManager = $entityManager;
    }

    public function importEmployeeData(string $filePath): array
    {
        $spreadsheet = IOFactory::load($filePath);
        $worksheet = $spreadsheet->getActiveSheet();
        $rows = $worksheet->toArray();
        
        $stats = [
            'employees_processed' => 0,
            'monthly_records_created' => 0,
            'monthly_records_updated' => 0,
            'errors' => []
        ];
        
        $currentEmployee = null;
        $headerRowFound = false;
        $resourceUsageColumnIndex = null;
        $internalRevenueColumnIndex = null;
        
        foreach ($rows as $rowIndex => $row) {
            try {
                // Skip empty rows
                if (empty(array_filter($row))) {
                    continue;
                }
                
                $firstCell = trim($row[0] ?? '');
                
                // Check if this is a header row
                if ($this->isHeaderRow($row)) {
                    $headerRowFound = true;
                    $columnMapping = $this->mapColumns($row);
                    $resourceUsageColumnIndex = $columnMapping['resource_usage'];
                    $internalRevenueColumnIndex = $columnMapping['internal_revenue'];
                    continue;
                }
                
                // Check if this is an employee code
                if ($this->isEmployeeCode($firstCell)) {
                    $currentEmployee = $this->findOrCreateEmployee($firstCell);
                    $stats['employees_processed']++;
                    continue;
                }
                
                // Check if this is a month row for the current employee
                if ($currentEmployee && $this->isMonthRow($firstCell) && $headerRowFound) {
                    $monthResult = $this->processMonthlyData(
                        $currentEmployee,
                        $firstCell,
                        $row,
                        $resourceUsageColumnIndex,
                        $internalRevenueColumnIndex
                    );
                    
                    if ($monthResult['created']) {
                        $stats['monthly_records_created']++;
                    } else {
                        $stats['monthly_records_updated']++;
                    }
                }
                
            } catch (\Exception $e) {
                $stats['errors'][] = "Row " . ($rowIndex + 1) . ": " . $e->getMessage();
            }
        }
        
        $this->entityManager->flush();
        
        return $stats;
    }
    
    private function isEmployeeCode(string $value): bool
    {
        // Employee codes are alphanumeric and typically longer than 5 characters
        // Adjust this pattern based on your specific employee code format
        return preg_match('/^[A-Z0-9]{6,}$/i', $value) === 1;
    }
    
    private function isMonthRow(string $value): bool
    {
        // Check if the value contains month names or date patterns
        $monthPatterns = [
            '/^(January|February|March|April|May|June|July|August|September|October|November|December)\s*\d{4}$/i',
            '/^(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)\s*\d{4}$/i',
            '/^\d{1,2}\/\d{4}$/', // MM/YYYY format
            '/^\d{4}-\d{1,2}$/' // YYYY-MM format
        ];
        
        foreach ($monthPatterns as $pattern) {
            if (preg_match($pattern, $value)) {
                return true;
            }
        }
        
        return false;
    }
    
    private function isHeaderRow(array $row): bool
    {
        $rowText = strtolower(implode(' ', $row));
        return (
            strpos($rowText, 'actual resource usage') !== false ||
            strpos($rowText, 'actual internal revenue') !== false ||
            strpos($rowText, 'delivery') !== false
        );
    }
    
    private function mapColumns(array $headerRow): array
    {
        $mapping = [
            'resource_usage' => null,
            'internal_revenue' => null
        ];
        
        foreach ($headerRow as $index => $header) {
            $headerLower = strtolower(trim($header));
            
            if (strpos($headerLower, 'actual resource usage') !== false || 
                strpos($headerLower, 'delivery') !== false) {
                $mapping['resource_usage'] = $index;
            }
            
            if (strpos($headerLower, 'actual internal revenue') !== false || 
                strpos($headerLower, 'converti') !== false) {
                $mapping['internal_revenue'] = $index;
            }
        }
        
        return $mapping;
    }
    
    private function findOrCreateEmployee(string $employeeCode): Employee
    {
        $employee = $this->entityManager
            ->getRepository(Employee::class)
            ->findOneBy(['employeeCode' => $employeeCode]);
            
        if (!$employee) {
            $employee = new Employee();
            $employee->setEmployeeCode($employeeCode);
            $this->entityManager->persist($employee);
        }
        
        return $employee;
    }
    
    private function processMonthlyData(
        Employee $employee,
        string $monthString,
        array $row,
        ?int $resourceUsageIndex,
        ?int $internalRevenueIndex
    ): array {
        $monthName = $this->normalizeMonthName($monthString);
        
        // Find existing record or create new one
        $monthlyActivity = $this->entityManager
            ->getRepository(MonthlyActivity::class)
            ->findOneBy([
                'employee' => $employee,
                'monthName' => $monthName
            ]);
            
        $isNew = false;
        if (!$monthlyActivity) {
            $monthlyActivity = new MonthlyActivity();
            $monthlyActivity->setEmployee($employee);
            $monthlyActivity->setMonthName($monthName);
            $isNew = true;
        }
        
        // Set the values from the appropriate columns
        if ($resourceUsageIndex !== null && isset($row[$resourceUsageIndex])) {
            $resourceUsage = $this->parseNumericValue($row[$resourceUsageIndex]);
            $monthlyActivity->setActualResourceUsage($resourceUsage);
        }
        
        if ($internalRevenueIndex !== null && isset($row[$internalRevenueIndex])) {
            $internalRevenue = $this->parseNumericValue($row[$internalRevenueIndex]);
            $monthlyActivity->setActualInternalRevenue($internalRevenue);
        }
        
        $this->entityManager->persist($monthlyActivity);
        
        return ['created' => $isNew];
    }
    
    private function normalizeMonthName(string $monthString): string
    {
        // Convert various month formats to a standard format
        $monthString = trim($monthString);
        
        // Handle "Month YYYY" format
        if (preg_match('/^(\w+)\s*(\d{4})$/', $monthString, $matches)) {
            return $matches[1] . ' ' . $matches[2];
        }
        
        // Handle other formats as needed
        return $monthString;
    }
    
    private function parseNumericValue($value): float
    {
        if (empty($value)) {
            return 0.0;
        }
        
        // Remove any non-numeric characters except decimal point and minus sign
        $cleaned = preg_replace('/[^\d.,-]/', '', (string)$value);
        
        // Handle different decimal separators
        $cleaned = str_replace(',', '.', $cleaned);
        
        return (float)$cleaned;
    }
    
    public function validateExcelFile(string $filePath): array
    {
        $validation = [
            'valid' => false,
            'errors' => [],
            'warnings' => []
        ];
        
        try {
            $spreadsheet = IOFactory::load($filePath);
            $worksheet = $spreadsheet->getActiveSheet();
            $rows = $worksheet->toArray();
            
            $hasEmployeeCodes = false;
            $hasMonthData = false;
            $hasResourceUsage = false;
            $hasInternalRevenue = false;
            
            foreach ($rows as $row) {
                $rowText = strtolower(implode(' ', $row));
                
                if ($this->isEmployeeCode($row[0] ?? '')) {
                    $hasEmployeeCodes = true;
                }
                
                if ($this->isMonthRow($row[0] ?? '')) {
                    $hasMonthData = true;
                }
                
                if (strpos($rowText, 'actual resource usage') !== false) {
                    $hasResourceUsage = true;
                }
                
                if (strpos($rowText, 'actual internal revenue') !== false) {
                    $hasInternalRevenue = true;
                }
            }
            
            if (!$hasEmployeeCodes) {
                $validation['errors'][] = 'No employee codes found in the Excel file';
            }
            
            if (!$hasMonthData) {
                $validation['errors'][] = 'No month data found in the Excel file';
            }
            
            if (!$hasResourceUsage) {
                $validation['warnings'][] = 'Actual Resource Usage column not found';
            }
            
            if (!$hasInternalRevenue) {
                $validation['warnings'][] = 'Actual Internal Revenue column not found';
            }
            
            $validation['valid'] = empty($validation['errors']);
            
        } catch (\Exception $e) {
            $validation['errors'][] = 'Error reading Excel file: ' . $e->getMessage();
        }
        
        return $validation;
    }
}