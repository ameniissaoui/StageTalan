<?php

namespace App\Service;

use App\Entity\CRAEntry;
use App\Entity\Employee;
use App\Repository\CRAEntryRepository;
use App\Repository\EmployeeRepository;
use DateTimeImmutable;
use DateTimeInterface;

class CRAComplianceService
{
    public function __construct(
        private CRAEntryRepository $craEntryRepository,
        private EmployeeRepository $employeeRepository
    ) {}

    public function getEmployeeRepository(): EmployeeRepository
    {
        return $this->employeeRepository;
    }

    public function getCRAEntryRepository(): CRAEntryRepository
    {
        return $this->craEntryRepository;
    }

    /**
     * Calculates the number of working days in a given month.
     * Excludes weekends (Saturday and Sunday).
     */
    public function getWorkingDaysInMonth(DateTimeInterface $month): int
    {
        $year = (int) $month->format('Y');
        $monthNum = (int) $month->format('m');
        $daysInMonth = (int) $month->format('t'); // Number of days in the month
        $workingDays = 0;

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = DateTimeImmutable::createFromFormat('Y-m-d', sprintf('%04d-%02d-%02d', $year, $monthNum, $day));
            if ($date->format('N') < 6) { // 1 (for Monday) through 7 (for Sunday)
                $workingDays++;
            }
        }

        return $workingDays;
    }

    /**
     * Get daily CRA entries for a specific employee and month.
     * Returns an array of dates with their submission status.
     */
    public function getDailyCRAEntries(Employee $employee, DateTimeInterface $month): array
    {
        $year = (int) $month->format('Y');
        $monthNum = (int) $month->format('m');
        $daysInMonth = (int) $month->format('t');

        // Convert DateTimeInterface to DateTimeImmutable if needed
        if (!$month instanceof DateTimeImmutable) {
            $month = DateTimeImmutable::createFromInterface($month);
        }

        // Fix: Use the correct method name from the repository
        $entries = $this->craEntryRepository->findEntriesForEmployeeAndMonth($employee, $month);

        $entryMap = [];
        foreach ($entries as $entry) {
            $entryMap[$entry->getEntryDate()->format('Y-m-d')] = [
                'status' => $entry->getStatus(),
                'submittedAt' => $entry->getSubmittedAt(), // Include submittedAt
            ];
        }

        $dailyStatus = [];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $currentDate = DateTimeImmutable::createFromFormat('Y-m-d', sprintf('%04d-%02d-%02d', $year, $monthNum, $day));
            $statusData = $entryMap[$currentDate->format('Y-m-d')] ?? ['status' => CRAEntry::STATUS_NOT_SUBMITTED, 'submittedAt' => null];
            $isWorkingDay = $currentDate->format('N') < 6;

            $dailyStatus[] = [
                'date' => $currentDate,
                'isWorkingDay' => $isWorkingDay,
                'status' => $statusData['status'],
                'submittedAt' => $statusData['submittedAt'], // Pass submittedAt
            ];
        }

        return $dailyStatus;
    }

    /**
     * Calculates monthly CRA compliance for a single employee.
     * Returns an array with detailed status counts and percentages.
     */
    public function getEmployeeMonthlyCompliance(Employee $employee, DateTimeImmutable $month): array
    {
        $totalWorkingDays = $this->getWorkingDaysInMonth($month);
        $dailyEntries = $this->getDailyCRAEntries($employee, $month);

        $submittedCount = 0;
        $verifiedCount = 0;
        $nonVerifiedCount = 0;
        $notSubmittedCount = 0;
        $submittedOnTimeCount = 0; // New counter for gamification

        $monthEndDate = $month->modify('last day of this month')->setTime(23, 59, 59);

        foreach ($dailyEntries as $entry) {
            if (!$entry['isWorkingDay']) {
                continue; // Only count working days
            }

            switch ($entry['status']) {
                case CRAEntry::STATUS_SUBMITTED:
                    $submittedCount++;
                    break;
                case CRAEntry::STATUS_VERIFIED:
                    $verifiedCount++;
                    break;
                case CRAEntry::STATUS_NON_VERIFIED:
                    $nonVerifiedCount++;
                    break;
                case CRAEntry::STATUS_NOT_SUBMITTED:
                    $notSubmittedCount++;
                    break;
            }

            // Check for on-time submission for gamification
            if (in_array($entry['status'], [CRAEntry::STATUS_SUBMITTED, CRAEntry::STATUS_VERIFIED, CRAEntry::STATUS_NON_VERIFIED])) {
                if ($entry['submittedAt'] instanceof DateTimeImmutable && $entry['submittedAt'] <= $monthEndDate) {
                    $submittedOnTimeCount++;
                }
            }
        }

        $daysSubmittedOrVerified = $submittedCount + $verifiedCount + $nonVerifiedCount; // Include non-verified as submitted
        
        $submissionPercentage = $totalWorkingDays > 0 ? ($daysSubmittedOrVerified / $totalWorkingDays) * 100 : 0;
        $verificationPercentage = $daysSubmittedOrVerified > 0 ? ($verifiedCount / $daysSubmittedOrVerified) * 100 : 0;
        $onTimeSubmissionPercentage = $totalWorkingDays > 0 ? ($submittedOnTimeCount / $totalWorkingDays) * 100 : 0; // New percentage

        $overallSubmissionStatus = 'Not Submitted';
        if ($daysSubmittedOrVerified === $totalWorkingDays && $totalWorkingDays > 0) {
            $overallSubmissionStatus = 'Fully Submitted';
        } elseif ($daysSubmittedOrVerified > 0) {
            $overallSubmissionStatus = 'Partially Submitted';
        }

        return [
            'employee' => $employee,
            'month' => $month,
            'overallSubmissionStatus' => $overallSubmissionStatus,
            'daysSubmitted' => $submittedCount,
            'daysVerified' => $verifiedCount,
            'daysNonVerified' => $nonVerifiedCount,
            'daysNotSubmitted' => $notSubmittedCount,
            'totalWorkingDays' => $totalWorkingDays,
            'submissionPercentage' => round($submissionPercentage, 2),
            'verificationPercentage' => round($verificationPercentage, 2),
            'submittedOnTimeCount' => $submittedOnTimeCount, // New return value
            'onTimeSubmissionPercentage' => round($onTimeSubmissionPercentage, 2), // New return value
        ];
    }

    /**
     * Calculates monthly CRA compliance for all employees.
     * Returns an array of compliance data for each employee.
     */
    public function getAllEmployeesMonthlyCompliance(DateTimeInterface $month): array
    {
        $employees = $this->employeeRepository->findAll();
        $allComplianceData = [];

        // Convert DateTimeInterface to DateTimeImmutable if needed
        if (!$month instanceof DateTimeImmutable) {
            $month = DateTimeImmutable::createFromInterface($month);
        }

        foreach ($employees as $employee) {
            $allComplianceData[] = $this->getEmployeeMonthlyCompliance($employee, $month);
        }

        return $allComplianceData;
    }

    /**
     * Check if an employee has compliance issues in the previous month.
     * Returns an array with issue details if found, null otherwise.
     */
    public function checkPreviousMonthComplianceIssues(Employee $employee, DateTimeInterface $currentMonth): ?array
    {
        // Calculate previous month
        $previousMonth = DateTimeImmutable::createFromFormat('Y-m', $currentMonth->format('Y-m'))
            ->modify('-1 month');

        $dailyEntries = $this->getDailyCRAEntries($employee, $previousMonth);
        
        $issuesFound = [];
        $notSubmittedDays = 0;
        $notVerifiedDays = 0;

        foreach ($dailyEntries as $entry) {
            if (!$entry['isWorkingDay']) {
                continue; // Only check working days
            }

            $status = $entry['status'];
            
            // Count days that are not submitted
            if ($status === CRAEntry::STATUS_NOT_SUBMITTED) {
                $notSubmittedDays++;
                $issuesFound[] = [
                    'date' => $entry['date']->format('Y-m-d'),
                    'issue' => 'not_submitted'
                ];
            }
            // Count days that are submitted but not verified (including non_verified)
            elseif ($status === CRAEntry::STATUS_SUBMITTED || $status === CRAEntry::STATUS_NON_VERIFIED) {
                $notVerifiedDays++;
                $issuesFound[] = [
                    'date' => $entry['date']->format('Y-m-d'),
                    'issue' => 'not_verified'
                ];
            }
        }

        // If there are any issues, return the details
        if (!empty($issuesFound)) {
            return [
                'previousMonth' => $previousMonth,
                'previousMonthName' => $previousMonth->format('F Y'),
                'notSubmittedDays' => $notSubmittedDays,
                'notVerifiedDays' => $notVerifiedDays,
                'totalIssues' => count($issuesFound),
                'issues' => $issuesFound,
                'message' => $this->generateComplianceMessage($notSubmittedDays, $notVerifiedDays, $previousMonth)
            ];
        }

        return null;
    }

    /**
     * Generate a compliance message based on the issues found.
     */
    private function generateComplianceMessage(int $notSubmittedDays, int $notVerifiedDays, DateTimeInterface $previousMonth): string
    {
        $monthName = $previousMonth->format('F Y');
        $messages = [];

        if ($notSubmittedDays > 0) {
            $dayText = $notSubmittedDays === 1 ? 'jour' : 'jours';
            $messages[] = "{$notSubmittedDays} {$dayText} non soumis";
        }

        if ($notVerifiedDays > 0) {
            $dayText = $notVerifiedDays === 1 ? 'jour' : 'jours';
            $messages[] = "{$notVerifiedDays} {$dayText} non vérifié(s)";
        }

        $issueText = implode(' et ', $messages);
        
        return "⚠️ CRA {$monthName}: {$issueText}. Veuillez régulariser votre situation.";
    }

    /**
     * Get all employees with previous month compliance issues.
     * Returns an array of employees with their compliance issues.
     */
    public function getEmployeesWithPreviousMonthIssues(DateTimeInterface $currentMonth): array
    {
        $employees = $this->employeeRepository->findAll();
        $employeesWithIssues = [];

        foreach ($employees as $employee) {
            $issues = $this->checkPreviousMonthComplianceIssues($employee, $currentMonth);
            if ($issues !== null) {
                $employeesWithIssues[] = [
                    'employee' => $employee,
                    'issues' => $issues
                ];
            }
        }

        return $employeesWithIssues;
    }
}
