<?php

namespace App\Command;

use App\Entity\MonthlyActivity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:update-calculations',
    description: 'Update calculated values for all monthly activities'
)]
class UpdateCalculationsCommand extends Command
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        parent::__construct();
        $this->entityManager = $entityManager;
    }

    protected function configure(): void
    {
        $this
            ->addOption('batch-size', 'b', InputOption::VALUE_OPTIONAL, 'Batch size for processing', 100)
            ->addOption('force-update', 'f', InputOption::VALUE_NONE, 'Force update even if calculated values exist')
            ->addOption('employee-id', null, InputOption::VALUE_OPTIONAL, 'Update only activities for specific employee ID')
            ->addOption('month', 'm', InputOption::VALUE_OPTIONAL, 'Update only activities for specific month')
            ->addOption('dry-run', 'd', InputOption::VALUE_NONE, 'Show what would be updated without making changes');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        
        $batchSize = (int) $input->getOption('batch-size');
        $forceUpdate = $input->getOption('force-update');
        $employeeId = $input->getOption('employee-id');
        $month = $input->getOption('month');
        $dryRun = $input->getOption('dry-run');
        
        if ($dryRun) {
            $io->note('DRY RUN MODE: No changes will be made to the database');
        }
        
        // Build query with filters
        $queryBuilder = $this->entityManager->getRepository(MonthlyActivity::class)
            ->createQueryBuilder('ma')
            ->join('ma.employee', 'e'); // Ensure employee exists
        
        if ($employeeId) {
            $queryBuilder->andWhere('e.id = :employeeId')
                ->setParameter('employeeId', $employeeId);
        }
        
        if ($month) {
            $queryBuilder->andWhere('ma.monthName LIKE :month')
                ->setParameter('month', '%' . $month . '%');
        }
        
        // If not forcing update, only get activities with null calculated values
        if (!$forceUpdate) {
            $queryBuilder->andWhere('ma.pm IS NULL OR ma.ca IS NULL OR ma.cost IS NULL OR ma.gain IS NULL OR ma.bonus IS NULL');
        }
        
        $monthlyActivities = $queryBuilder->getQuery()->getResult();
        
        $totalCount = count($monthlyActivities);
        
        if ($totalCount === 0) {
            $io->success('No monthly activities found to update.');
            return Command::SUCCESS;
        }
        
        $io->text("Found {$totalCount} monthly activities to update.");
        
        if ($employeeId) {
            $io->text("Filtering by employee ID: {$employeeId}");
        }
        
        if ($month) {
            $io->text("Filtering by month: {$month}");
        }
        
        $io->progressStart($totalCount);
        
        $updatedCount = 0;
        $errorCount = 0;
        $skippedCount = 0;
        $errors = [];
        
        foreach ($monthlyActivities as $index => $activity) {
            try {
                // Double-check employee exists (should not happen due to join, but safety first)
                if (!$activity->getEmployee()) {
                    $io->warning('Activity ID ' . $activity->getId() . ' has no employee assigned. Skipping...');
                    $skippedCount++;
                    continue;
                }
                
                // Store old values for comparison
                $oldValues = [
                    'pm' => $activity->getPm(),
                    'ca' => $activity->getCa(),
                    'cost' => $activity->getCost(),
                    'gain' => $activity->getGain(),
                    'bonus' => $activity->getBonus()
                ];
                
                // Update calculated values
                $activity->updateCalculatedValues();
                
                // Get new values for logging
                $newValues = [
                    'pm' => $activity->getPm(),
                    'ca' => $activity->getCa(),
                    'cost' => $activity->getCost(),
                    'gain' => $activity->getGain(),
                    'bonus' => $activity->getBonus()
                ];
                
                // Log significant changes in verbose mode
                if ($output->isVerbose()) {
                    $hasChanges = false;
                    foreach ($oldValues as $key => $oldValue) {
                        if ($oldValue !== $newValues[$key]) {
                            $hasChanges = true;
                            break;
                        }
                    }
                    
                    if ($hasChanges) {
                        $io->text("Activity ID {$activity->getId()}: Updated calculated values");
                        if ($output->isVeryVerbose()) {
                            foreach ($oldValues as $key => $oldValue) {
                                if ($oldValue !== $newValues[$key]) {
                                    $io->text("  {$key}: {$oldValue} -> {$newValues[$key]}");
                                }
                            }
                        }
                    }
                }
                
                if (!$dryRun) {
                    $this->entityManager->persist($activity);
                }
                
                $updatedCount++;
                
                // Flush every N records to avoid memory issues
                if (!$dryRun && $updatedCount % $batchSize === 0) {
                    $this->entityManager->flush();
                    // Note: We don't clear the entity manager here to avoid detached entity issues
                    // If memory becomes an issue, consider processing in smaller batches
                    // or using a different approach like processing by ID ranges
                }
                
            } catch (\Exception $e) {
                $errorMessage = 'Error updating activity ID ' . $activity->getId() . ': ' . $e->getMessage();
                $errors[] = $errorMessage;
                
                if ($output->isVerbose()) {
                    $io->error($errorMessage);
                }
                
                $errorCount++;
            }
            
            $io->progressAdvance();
        }
        
        // Final flush
        if (!$dryRun && $updatedCount > 0) {
            $this->entityManager->flush();
        }
        
        $io->progressFinish();
        
        // Summary
        if ($dryRun) {
            $io->success("DRY RUN: Would update calculated values for {$updatedCount} monthly activities.");
        } else {
            $io->success("Successfully updated calculated values for {$updatedCount} monthly activities.");
        }
        
        if ($skippedCount > 0) {
            $io->warning("{$skippedCount} activities were skipped (missing employee).");
        }
        
        if ($errorCount > 0) {
            $io->warning("{$errorCount} activities had errors and were skipped.");
            
            if (!$output->isVerbose() && count($errors) > 0) {
                $io->note('Run with -v flag to see detailed error messages.');
            }
        }
        
        // Show memory usage
        if ($output->isVerbose()) {
            $memoryUsage = memory_get_peak_usage(true);
            $io->text('Peak memory usage: ' . $this->formatBytes($memoryUsage));
        }
        
        return Command::SUCCESS;
    }
    
    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= (1 << (10 * $pow));
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }
}