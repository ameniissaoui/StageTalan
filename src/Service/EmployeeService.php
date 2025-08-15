<?php

namespace App\Service;

use Psr\Log\LoggerInterface;

class EmployeeService
{
    private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger = null)
    {
        $this->logger = $logger;
    }

    /**
     * Get all employees from the system
     * This is a mock implementation for demonstration
     */
    public function getAllEmployees(): array
    {
        // Mock employee data - in a real application, this would come from a database
        return [
            [
                'id' => 'EMP001',
                'name' => 'John Doe',
                'email' => 'john.doe@company.com',
                'department' => 'Engineering',
                'monthlyActivities' => [
                    [
                        'month' => '2024-01',
                        'internalRevenue' => 26500,
                        'resourceUsage' => 85.5,
                        'performanceScore' => 92.3
                    ],
                    [
                        'month' => '2024-02',
                        'internalRevenue' => 24000,
                        'resourceUsage' => 78.2,
                        'performanceScore' => 88.1
                    ],
                    // Add more months as needed
                ]
            ],
            [
                'id' => 'EMP002',
                'name' => 'Jane Smith',
                'email' => 'jane.smith@company.com',
                'department' => 'Sales',
                'monthlyActivities' => [
                    [
                        'month' => '2024-01',
                        'internalRevenue' => 28000,
                        'resourceUsage' => 92.1,
                        'performanceScore' => 95.7
                    ],
                    [
                        'month' => '2024-02',
                        'internalRevenue' => 29500,
                        'resourceUsage' => 89.3,
                        'performanceScore' => 94.2
                    ],
                ]
            ],
            [
                'id' => 'EMP003',
                'name' => 'Mike Johnson',
                'email' => 'mike.johnson@company.com',
                'department' => 'Marketing',
                'monthlyActivities' => [
                    [
                        'month' => '2024-01',
                        'internalRevenue' => 22000,
                        'resourceUsage' => 72.8,
                        'performanceScore' => 82.5
                    ],
                    [
                        'month' => '2024-02',
                        'internalRevenue' => 23500,
                        'resourceUsage' => 75.4,
                        'performanceScore' => 84.1
                    ],
                ]
            ],
            [
                'id' => 'EMP004',
                'name' => 'Sarah Wilson',
                'email' => 'sarah.wilson@company.com',
                'department' => 'Operations',
                'monthlyActivities' => [
                    [
                        'month' => '2024-01',
                        'internalRevenue' => 32000,
                        'resourceUsage' => 96.2,
                        'performanceScore' => 97.8
                    ],
                    [
                        'month' => '2024-02',
                        'internalRevenue' => 30000,
                        'resourceUsage' => 94.5,
                        'performanceScore' => 96.3
                    ],
                ]
            ],
            [
                'id' => 'EMP005',
                'name' => 'David Brown',
                'email' => 'david.brown@company.com',
                'department' => 'IT',
                'monthlyActivities' => [
                    [
                        'month' => '2024-01',
                        'internalRevenue' => 25000,
                        'resourceUsage' => 81.7,
                        'performanceScore' => 89.4
                    ],
                    [
                        'month' => '2024-02',
                        'internalRevenue' => 26200,
                        'resourceUsage' => 83.1,
                        'performanceScore' => 90.7
                    ],
                ]
            ]
        ];
    }

    /**
     * Get employee by ID
     */
    public function getEmployeeById(string $employeeId): ?array
    {
        $employees = $this->getAllEmployees();
        
        foreach ($employees as $employee) {
            if ($employee['id'] === $employeeId) {
                return $employee;
            }
        }
        
        return null;
    }

    /**
     * Get employees by department
     */
    public function getEmployeesByDepartment(string $department): array
    {
        $employees = $this->getAllEmployees();
        
        return array_filter($employees, function($employee) use ($department) {
            return $employee['department'] === $department;
        });
    }

    /**
     * Calculate average performance for all employees
     */
    public function getAveragePerformance(): array
    {
        $employees = $this->getAllEmployees();
        $totalRevenue = 0;
        $totalPerformance = 0;
        $totalResourceUsage = 0;
        $employeeCount = count($employees);
        $monthCount = 0;

        foreach ($employees as $employee) {
            foreach ($employee['monthlyActivities'] as $activity) {
                $totalRevenue += $activity['internalRevenue'];
                $totalPerformance += $activity['performanceScore'];
                $totalResourceUsage += $activity['resourceUsage'];
                $monthCount++;
            }
        }

        return [
            'avg_revenue' => $monthCount > 0 ? $totalRevenue / $monthCount : 0,
            'avg_performance' => $monthCount > 0 ? $totalPerformance / $monthCount : 0,
            'avg_resource_usage' => $monthCount > 0 ? $totalResourceUsage / $monthCount : 0,
            'total_employees' => $employeeCount,
            'data_points' => $monthCount
        ];
    }
}
