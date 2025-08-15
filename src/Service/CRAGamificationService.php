<?php

namespace App\Service;

use App\Entity\CRAEntry;
use App\Entity\Employee;
use App\Repository\EmployeeRepository;
use DateTimeImmutable;
use DateInterval;

class CRAGamificationService
{
    public function __construct(
        private CRAComplianceService $craComplianceService,
        private EmployeeRepository $employeeRepository
    ) {}

    /**
     * Identifies employees who achieved 100% weekly submission compliance for a given month.
     * An employee gets points for each week where they submitted ALL entries for that week 
     * BEFORE the week ended (by Friday 23:59:59).
     *
     * @return array An array with employee data and their weekly achievements.
     */
    public function getMonthlyBestInClass(DateTimeImmutable $month): array
    {
        $allComplianceData = $this->craComplianceService->getAllEmployeesMonthlyCompliance($month);
        $bestInClassEmployees = [];

        foreach ($allComplianceData as $data) {
            $employee = $data['employee'];
            $weeklyScore = $this->calculateWeeklyScore($employee, $month);
            
            // Only include employees with actual points (avoid division by zero and meaningless entries)
            if ($weeklyScore['totalPossiblePoints'] > 0) {
                $compliancePercentage = ($weeklyScore['earnedPoints'] / $weeklyScore['totalPossiblePoints']) * 100;
                
                // Only include employees who have some compliance
                if ($weeklyScore['earnedPoints'] > 0) {
                    $bestInClassEmployees[] = [
                        'employee' => $employee,
                        'weeklyScore' => $weeklyScore,
                        'compliancePercentage' => round($compliancePercentage, 2)
                    ];
                }
            }
        }

        // Sort by compliance percentage (descending), then by earned points (descending)
        usort($bestInClassEmployees, function($a, $b) {
            $percentageComparison = $b['compliancePercentage'] <=> $a['compliancePercentage'];
            if ($percentageComparison === 0) {
                return $b['weeklyScore']['earnedPoints'] <=> $a['weeklyScore']['earnedPoints'];
            }
            return $percentageComparison;
        });

        return $bestInClassEmployees;
    }

    /**
     * Calculates weekly-based scoring for an employee in a given month.
     * Each week that overlaps with the month is evaluated.
     *
     * @param Employee $employee
     * @param DateTimeImmutable $month
     * @return array Contains earnedPoints, totalPossiblePoints, and weeklyDetails
     */
    public function calculateWeeklyScore(Employee $employee, DateTimeImmutable $month): array
    {
        $weeks = $this->getWeeksInMonth($month);
        $earnedPoints = 0;
        $totalPossiblePoints = 0; // Don't count weeks with no working days
        $weeklyDetails = [];

        foreach ($weeks as $week) {
            $workingDaysInWeek = $this->getWorkingDaysInWeek($week, $month);
            
            // Only count weeks that have working days in the target month
            if (!empty($workingDaysInWeek)) {
                $totalPossiblePoints++;
                $isCompliant = $this->isEmployeeCompliantForWeek($employee, $week, $month);
                
                if ($isCompliant) {
                    $earnedPoints++;
                }
                
                $weeklyDetails[] = [
                    'weekStart' => $week['start'],
                    'weekEnd' => $week['end'],
                    'deadline' => $week['deadline'],
                    'isCompliant' => $isCompliant,
                    'workingDaysInWeek' => $workingDaysInWeek,
                    'submittedBeforeDeadline' => $this->getSubmittedDaysForWeek($employee, $week, $month)
                ];
            }
        }

        return [
            'earnedPoints' => $earnedPoints,
            'totalPossiblePoints' => $totalPossiblePoints,
            'weeklyDetails' => $weeklyDetails
        ];
    }

    /**
     * Checks if an employee is compliant for a specific week.
     * This means ALL working days in that week (that fall within the month) 
     * must be submitted BEFORE the week ends (by Friday 23:59:59).
     * 
     * Special rule: If the month ends mid-week, those days should have been 
     * submitted in the previous week.
     *
     * @param Employee $employee
     * @param array $week Week data with start, end, and deadline
     * @param DateTimeImmutable $month
     * @return bool
     */
    private function isEmployeeCompliantForWeek(Employee $employee, array $week, DateTimeImmutable $month): bool
    {
        $workingDaysInWeek = $this->getWorkingDaysInWeek($week, $month);
        
        // If no working days in this week for this month, consider it compliant
        if (empty($workingDaysInWeek)) {
            return true;
        }

        // Check if month ends mid-week (before Friday)
        $lastDayOfMonth = $month->modify('last day of this month');
        $fridayOfWeek = $this->getFridayOfWeek($week['start']);
        
        if ($lastDayOfMonth < $fridayOfWeek) {
            // Month ends mid-week, these days should have been submitted in previous week
            return $this->wereMonthEndDaysSubmittedInPreviousWeek($employee, $workingDaysInWeek, $week);
        }

        // Normal case: check if all working days were submitted before week deadline (Friday 23:59:59)
        $submittedDays = $this->getSubmittedDaysForWeek($employee, $week, $month);
        
        return count($submittedDays) >= count($workingDaysInWeek);
    }

    /**
     * Checks if month-end days that fall mid-week were submitted in the previous week.
     *
     * @param Employee $employee
     * @param array $workingDaysInWeek
     * @param array $week
     * @return bool
     */
    private function wereMonthEndDaysSubmittedInPreviousWeek(Employee $employee, array $workingDaysInWeek, array $week): bool
    {
        // Get the previous week's deadline (Friday of previous week)
        $previousWeekStart = $week['start']->modify('-7 days');
        $previousWeekDeadline = $this->getFridayOfWeek($previousWeekStart)->setTime(23, 59, 59);
        
        foreach ($workingDaysInWeek as $workingDay) {
            // Get the month for this working day to fetch entries
            $monthOfWorkingDay = $workingDay->modify('first day of this month');
            $craEntry = $this->getCRAEntryForDate($employee, $workingDay, $monthOfWorkingDay);
            
            if (!$craEntry || !$craEntry['submittedAt']) {
                return false; // Not submitted at all
            }
            
            $submittedAt = $craEntry['submittedAt'];
            if (!$submittedAt instanceof DateTimeImmutable) {
                $submittedAt = DateTimeImmutable::createFromMutable($submittedAt);
            }
            
            // Check if it was submitted by previous week's deadline (Friday 23:59:59)
            if ($submittedAt > $previousWeekDeadline) {
                return false; // Submitted too late
            }
        }
        
        return true;
    }

    /**
     * Gets all weeks that overlap with the given month.
     * FIXED: Prevent infinite loops and memory issues
     *
     * @param DateTimeImmutable $month
     * @return array Array of week data with start, end, and deadline dates
     */
    private function getWeeksInMonth(DateTimeImmutable $month): array
    {
        $weeks = [];
        $startOfMonth = $month->modify('first day of this month');
        $endOfMonth = $month->modify('last day of this month');
        
        // Find the Monday of the first week that contains any day of this month
        $current = clone $startOfMonth;
        while ($current->format('N') != 1) { // 1 = Monday
            $current = $current->modify('-1 day');
        }
        
        $loopCounter = 0;
        $maxWeeks = 6; // Maximum possible weeks in a month overlap
        
        // Collect all weeks that overlap with this month
        while ($current <= $endOfMonth && $loopCounter < $maxWeeks) {
            $weekStart = clone $current;
            $weekEnd = (clone $current)->modify('+6 days'); // Sunday
            $weekDeadline = $this->getFridayOfWeek($current);
            
            // Only include weeks that have at least one day in the target month
            if ($weekEnd >= $startOfMonth && $weekStart <= $endOfMonth) {
                $weeks[] = [
                    'start' => $weekStart,
                    'end' => $weekEnd,
                    'deadline' => $weekDeadline
                ];
            }
            
            $current = $current->modify('+7 days');
            $loopCounter++;
        }

        return $weeks;
    }

    /**
     * Gets working days within a specific week that fall within the target month.
     *
     * @param array $week Week data
     * @param DateTimeImmutable $month Target month
     * @return array Array of DateTimeImmutable objects representing working days
     */
    private function getWorkingDaysInWeek(array $week, DateTimeImmutable $month): array
    {
        $startOfMonth = $month->modify('first day of this month');
        $endOfMonth = $month->modify('last day of this month');
        $workingDays = [];
        
        $current = clone $week['start'];
        $loopCounter = 0;
        $maxDays = 7;
        
        while ($current <= $week['end'] && $loopCounter < $maxDays) {
            // Check if it's a weekday (Monday = 1 to Friday = 5) and within the month
            if ($current->format('N') <= 5 && $current >= $startOfMonth && $current <= $endOfMonth) {
                $workingDays[] = clone $current;
            }
            $current = $current->add(new DateInterval('P1D'));
            $loopCounter++;
        }
        
        return $workingDays;
    }

    /**
     * Gets submitted CRA entries for a specific week that were submitted before the deadline.
     *
     * @param Employee $employee
     * @param array $week Week data
     * @param DateTimeImmutable $month
     * @return array Array of submitted CRA entries
     */
    private function getSubmittedDaysForWeek(Employee $employee, array $week, DateTimeImmutable $month): array
    {
        $workingDaysInWeek = $this->getWorkingDaysInWeek($week, $month);
        $submittedDays = [];
        
        // Use a more efficient caching strategy
        static $dailyEntriesCache = [];
        $cacheKey = $employee->getId() . '_' . $month->format('Y-m');
        
        if (!isset($dailyEntriesCache[$cacheKey])) {
            $dailyEntriesCache[$cacheKey] = $this->craComplianceService->getDailyCRAEntries($employee, $month);
        }
        
        $dailyEntries = $dailyEntriesCache[$cacheKey];
        
        foreach ($workingDaysInWeek as $workingDay) {
            $craEntry = $this->getCRAEntryFromCache($dailyEntries, $workingDay);
            
            if ($craEntry && in_array($craEntry['status'], [CRAEntry::STATUS_SUBMITTED, CRAEntry::STATUS_VERIFIED, CRAEntry::STATUS_NON_VERIFIED])) {
                if ($this->wasSubmittedBeforeWeekDeadline($craEntry, $week['deadline'])) {
                    $submittedDays[] = $craEntry;
                }
            }
        }
        
        return $submittedDays;
    }

    /**
     * Gets a CRA entry from cached daily entries instead of calling the service repeatedly.
     *
     * @param array $dailyEntries Cached daily entries
     * @param DateTimeImmutable $date
     * @return array|null CRA entry data or null if not found
     */
    private function getCRAEntryFromCache(array $dailyEntries, DateTimeImmutable $date): ?array
    {
        foreach ($dailyEntries as $entry) {
            if ($entry['date']->format('Y-m-d') === $date->format('Y-m-d')) {
                return $entry;
            }
        }
        
        return null;
    }

    /**
     * Gets a CRA entry for a specific employee and date.
     * Updated to accept month parameter for better performance
     *
     * @param Employee $employee
     * @param DateTimeImmutable $date
     * @param DateTimeImmutable|null $monthContext Optional month context for performance
     * @return array|null CRA entry data or null if not found
     */
    private function getCRAEntryForDate(Employee $employee, DateTimeImmutable $date, ?DateTimeImmutable $monthContext = null): ?array
    {
        $monthOfDate = $monthContext ?: $date->modify('first day of this month');
        $dailyEntries = $this->craComplianceService->getDailyCRAEntries($employee, $monthOfDate);
        
        foreach ($dailyEntries as $entry) {
            if ($entry['date']->format('Y-m-d') === $date->format('Y-m-d')) {
                return $entry;
            }
        }
        
        return null;
    }

    /**
     * Checks if a CRA entry was submitted before the week deadline (Friday 23:59:59).
     *
     * @param array $entry CRA entry data
     * @param DateTimeImmutable $deadline The week deadline (Friday 23:59:59)
     * @return bool
     */
    private function wasSubmittedBeforeWeekDeadline(array $entry, DateTimeImmutable $deadline): bool
    {
        if (!isset($entry['submittedAt']) || !$entry['submittedAt']) {
            return false;
        }
        
        $submittedAt = $entry['submittedAt'];
        if (!$submittedAt instanceof DateTimeImmutable) {
            $submittedAt = DateTimeImmutable::createFromMutable($submittedAt);
        }
        
        return $submittedAt <= $deadline;
    }

    /**
     * Gets the Friday of the week for a given date.
     * FIXED: Properly set time to 23:59:59
     */
    private function getFridayOfWeek(DateTimeImmutable $date): DateTimeImmutable
    {
        $dayOfWeek = (int)$date->format('N'); // 1 = Monday, 7 = Sunday
        $daysUntilFriday = 5 - $dayOfWeek; // 5 = Friday
        
        if ($daysUntilFriday < 0) {
            // If it's weekend, get next Friday
            $daysUntilFriday += 7;
        }
        
        return $date->add(new DateInterval("P{$daysUntilFriday}D"))->setTime(23, 59, 59);
    }

    /**
     * Calculates a yearly ranking of employees based on their weekly compliance scores.
     * FIXED: Better memory management and accurate calculations
     *
     * @param int $year The year for which to calculate the ranking.
     * @return array An associative array with employee ranking data.
     */
    public function getYearlyRanking(int $year): array
    {
        $employeeScores = [];
        $employees = $this->employeeRepository->findAll();
        $now = new DateTimeImmutable();

        // Initialize scores for all employees
        foreach ($employees as $employee) {
            $employeeScores[$employee->getId()] = [
                'employee' => $employee,
                'totalScore' => 0,
                'totalPossiblePoints' => 0,
                'monthlyAchievements' => [],
                'averageCompliance' => 0
            ];
        }

        // Process each month of the year
        for ($monthNum = 1; $monthNum <= 12; $monthNum++) {
            $month = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', sprintf('%04d-%02d-01 00:00:00', $year, $monthNum));
            
            if (!$month) {
                error_log("Failed to create date for year $year, month $monthNum");
                continue;
            }

            // Skip future months
            if ($month > $now) {
                break;
            }

            foreach ($employees as $employee) {
                $weeklyScore = $this->calculateWeeklyScore($employee, $month);
                
                if ($weeklyScore['totalPossiblePoints'] > 0) {
                    $employeeScores[$employee->getId()]['totalScore'] += $weeklyScore['earnedPoints'];
                    $employeeScores[$employee->getId()]['totalPossiblePoints'] += $weeklyScore['totalPossiblePoints'];
                    
                    $monthlyCompliance = round(($weeklyScore['earnedPoints'] / $weeklyScore['totalPossiblePoints']) * 100, 2);
                    $employeeScores[$employee->getId()]['monthlyAchievements'][] = [
                        'month' => $this->getMonthName($monthNum),
                        'score' => $weeklyScore['earnedPoints'],
                        'possiblePoints' => $weeklyScore['totalPossiblePoints'],
                        'compliance' => $monthlyCompliance
                    ];
                }
            }
            
            // Clear memory periodically
            if ($monthNum % 3 === 0) {
                gc_collect_cycles();
            }
        }

        // Calculate average compliance for each employee
        foreach ($employeeScores as &$score) {
            if ($score['totalPossiblePoints'] > 0) {
                $score['averageCompliance'] = round(($score['totalScore'] / $score['totalPossiblePoints']) * 100, 2);
            }
        }

        // Convert to indexed array and sort by average compliance, then by total score
        $ranking = array_values($employeeScores);
        
        // Filter out employees with no data
        $ranking = array_filter($ranking, function($item) {
            return $item['totalPossiblePoints'] > 0;
        });

        // Sort by average compliance (descending), then by total score (descending)
        usort($ranking, function($a, $b) {
            $complianceComparison = $b['averageCompliance'] <=> $a['averageCompliance'];
            if ($complianceComparison === 0) {
                return $b['totalScore'] <=> $a['totalScore'];
            }
            return $complianceComparison;
        });

        return $ranking;
    }

    /**
     * Returns the month name in French.
     */
    private function getMonthName(int $monthNumber): string
    {
        $months = [
            1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
            5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
            9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'
        ];
        return $months[$monthNumber] ?? 'Mois inconnu';
    }
}