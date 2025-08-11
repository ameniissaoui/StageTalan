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
    name: 'app:recalculate-monthly-activity',
    description: 'Recalculates PM, CA, Cost, Gain, and Bonus for all MonthlyActivity records.',
)]
class RecalculateMonthlyActivityCommand extends Command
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

        $monthlyActivities = $this->entityManager->getRepository(MonthlyActivity::class)->findAll();
        $count = count($monthlyActivities);
        $io->progressStart($count);

        foreach ($monthlyActivities as $activity) {
            $activity->updateCalculatedValues();
            $this->entityManager->persist($activity);
            $io->progressAdvance();
        }

        $this->entityManager->flush();
        $io->progressFinish();

        $io->success(sprintf('Successfully recalculated and updated %d MonthlyActivity records.', $count));

        return Command::SUCCESS;
    }
}
