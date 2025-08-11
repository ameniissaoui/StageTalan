<?php

namespace App\Command;

use App\Entity\MonthlyActivity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:debug-calculations',
    description: 'Debug calculated values for monthly activities'
)]
class DebugCalculationsCommand extends Command
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        parent::__construct();
        $this->entityManager = $entityManager;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Get first 5 records to debug
        // Consider removing the limit or using --employee-id option if the problem is with specific records
        $monthlyActivities = $this->entityManager->getRepository(MonthlyActivity::class)
            ->findBy([], [], 5);

        $io->title('Debugging Monthly Activity Calculations');

        if (empty($monthlyActivities)) {
            $io->note('No monthly activities found to debug.');
            return Command::SUCCESS;
        }

        foreach ($monthlyActivities as $activity) {
            $io->section('Activity ID: ' . $activity->getId() . ' (Employee: ' . ($activity->getEmployee() ? $activity->getEmployee()->getEmployeeCode() : 'N/A') . ')');

            // Calculate inactivity days using the private method logic
            $inactivityDays = $this->calculateInactivityDaysForDebug($activity);

            $io->table(
                ['Field', 'Current DB Value', 'Calculated Value'],
                [
                    ['Employee Code', $activity->getEmployee() ? $activity->getEmployee()->getEmployeeCode() : 'NULL', ''],
                    ['Employee Salary', $activity->getEmployee() ? $activity->getEmployee()->getSalary() : 'NULL', ''],
                    ['Employee Seniority', $activity->getEmployee() ? $activity->getEmployee()->getSeniority() : 'NULL', ''],
                    ['Month', $activity->getMonthName(), ''],
                    ['Actual Resource Usage', $activity->getActualResourceUsage(), ''],
                    ['Actual Internal Revenue', $activity->getActualInternalRevenue(), ''],
                    ['Calculated Inactivity Days', '', $inactivityDays],
                    ['---', '---', '---'],
                    ['PM (DB)', $activity->getPm() ?? 'NULL', number_format($activity->calculatePM(), 2)],
                    ['CA (DB)', $activity->getCa() ?? 'NULL', number_format($activity->calculateCA(), 2)],
                    ['Cost (DB)', $activity->getCost() ?? 'NULL', number_format($activity->calculateCost(), 2)],
                    ['Gain (DB)', $activity->getGain() ?? 'NULL', number_format($activity->calculateGain(), 2)],
                    ['Bonus (DB)', $activity->getBonus() ?? 'NULL', number_format($activity->calculateBonus(), 2)],
                ]
            );

            // Show detailed calculation breakdown
            $io->text('Detailed Calculation Breakdown:');
            $this->showCalculationBreakdown($io, $activity);

            // Try to update this record
            $io->text('Attempting to update calculations for this record...');
            try {
                $activity->updateCalculatedValues();
                $this->entityManager->persist($activity);
                $this->entityManager->flush();
                $io->text('Update successful for this record.');
            } catch (\Exception $e) {
                $io->error('Error during update for this record: ' . $e->getMessage());
            }


            $io->text('After update (values from entity, not re-fetched from DB):');
            $io->table(
                ['Field', 'Updated DB Value (in memory)'],
                [
                    ['PM', $activity->getPm() ?? 'STILL NULL'],
                    ['CA', $activity->getCa() ?? 'STILL NULL'],
                    ['Cost', $activity->getCost() ?? 'STILL NULL'],
                    ['Gain', $activity->getGain() ?? 'STILL NULL'],
                    ['Bonus', $activity->getBonus() ?? 'STILL NULL'],
                ]
            );
            $io->newLine(); // Add a newline for better separation between activities
        }

        return Command::SUCCESS;
    }

    private function calculateInactivityDaysForDebug(MonthlyActivity $activity): int
    {
        if (!$activity->getMonthName() || !$activity->getActualResourceUsage()) {
            return 0;
        }

        $monthName = ucfirst(strtolower(trim($activity->getMonthName())));

        // Days in each month for inactivity calculation
        $daysInMonth = [
            'January' => 31, 'February' => 28, 'March' => 31, 'April' => 30,
            'May' => 31, 'June' => 30, 'July' => 31, 'August' => 31,
            'September' => 30, 'October' => 31, 'November' => 30, 'December' => 31,
            // French month names
            'Janvier' => 31, 'Février' => 28, 'Mars' => 31, 'Avril' => 30,
            'Mai' => 31, 'Juin' => 30, 'Juillet' => 31, 'Août' => 31,
            'Septembre' => 30, 'Octobre' => 31, 'Novembre' => 30, 'Décembre' => 31
        ];

        $monthDays = $daysInMonth[$monthName] ?? 30; // Default to 30 if month not found
        $actualResourceUsage = intval(floatval($activity->getActualResourceUsage()));
        return max(0, $monthDays - $actualResourceUsage);
    }

    private function showCalculationBreakdown(SymfonyStyle $io, MonthlyActivity $activity): void
    {
        $employee = $activity->getEmployee();

        if (!$employee) {
            $io->error('No employee associated with this activity');
            return;
        }
        // PM Calculation
        $pm = $activity->calculatePM();
        $io->text("PM Calculation: {$pm}");

        // CA Calculation
        $actualInternalRevenue = $activity->getActualInternalRevenue();
        $actualResourceUsage = $activity->getActualResourceUsage(); // This is for Cost, not CA
        $ca = $activity->calculateCA();

        $io->text("CA Calculation:");
        $io->text("   - Raw Actual Internal Revenue: '{$actualInternalRevenue}'");
        $io->text("   - CA Result: {$ca}");

        // Cost Calculation
        $cost = $activity->calculateCost();
        $io->text("Cost Calculation: PM ({$pm}) * Actual Resource Usage ({$actualResourceUsage}) = {$cost}");

        // Inactivity Days
        $inactivityDays = $this->calculateInactivityDaysForDebug($activity);
        $io->text("Inactivity Days: {$inactivityDays}");

        // Gain Calculation
        $gain = $activity->calculateGain();
        $inactivityCost = $pm * $inactivityDays;
        $io->text("Gain Calculation: CA ({$ca}) - Cost ({$cost}) - Inactivity Cost ({$inactivityCost}) = {$gain}");

        // Bonus Calculation
        $seniorityCoeff = $employee->getSeniorityCoeff();
        $bonus = $activity->calculateBonus();
        $io->text("Bonus Calculation: Gain ({$gain}) * Seniority Coeff ({$seniorityCoeff}) = {$bonus}");
    }
}
