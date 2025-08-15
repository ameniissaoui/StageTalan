<?php

namespace App\Command;

use App\Service\CRAComplianceService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use App\Repository\ManagerRepository;

#[AsCommand(
    name: 'app:cra:director-alert',
    description: 'Envoie une alerte hebdomadaire au directeur sur les CRA non saisis.',
)]
class CRADirectorAlertCommand extends Command
{
    public function __construct(
        private CRAComplianceService $craComplianceService,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        private ManagerRepository $managerRepository, // New dependency
        private string $fromEmail = 'chronoserena@gmail.com',
        private string $companyName = 'Talan'
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Force l\'envoi même si ce n\'est pas vendredi.')
            ->addOption('month', 'm', InputOption::VALUE_REQUIRED, 'Mois cible (format: Y-m, ex: 2024-03). Par défaut, le mois actuel.')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simulation sans envoi réel d\'emails.')
            ->setHelp('Cette commande envoie un rapport hebdomadaire au directeur sur les CRA non saisis. Par défaut, elle ne s\'exécute que le vendredi.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = $input->getOption('force');
        $monthOption = $input->getOption('month');
        $dryRun = $input->getOption('dry-run');

        $io->title('🚨 Alerte hebdomadaire CRA au Directeur');

        $currentDate = new DateTimeImmutable();
        $targetMonth = $currentDate;

        if ($monthOption) {
            try {
                $targetMonth = DateTimeImmutable::createFromFormat('Y-m', $monthOption);
                if (!$targetMonth) {
                    $io->error('Format de mois invalide. Utilisez le format Y-m (ex: 2024-03)');
                    return Command::FAILURE;
                }
            } catch (\Exception $e) {
                $io->error('Erreur lors de la parsing du mois : ' . $e->getMessage());
                return Command::FAILURE;
            }
        }

        // Check if it's Friday (or forced)
        if (!$force && $currentDate->format('N') != 5) { // 5 = Friday
            $io->warning('Ce n\'est pas vendredi. Utilisez --force pour forcer l\'envoi.');
            return Command::SUCCESS;
        }

        if ($dryRun) {
            $io->info('🧪 Mode simulation activé - Aucun email ne sera envoyé');
        }

        try {
            $io->section(sprintf('🔍 Récupération des données de conformité pour %s %s',
                $this->getMonthName((int)$targetMonth->format('n')),
                $targetMonth->format('Y')
            ));

            $allComplianceData = $this->craComplianceService->getAllEmployeesMonthlyCompliance($targetMonth);

            $employeesNeedingAttention = [];
            foreach ($allComplianceData as $data) {
                // Consider employees who are not fully submitted for the current month up to today
                // This means 'Partially Submitted' or 'Not Submitted'
                if ($data['overallSubmissionStatus'] !== 'Fully Submitted') {
                    $employeesNeedingAttention[] = $data;
                }
            }

            if (empty($employeesNeedingAttention)) {
                $io->success('🎉 Tous les CRA sont saisis pour le mois en cours. Pas d\'alerte nécessaire.');
                return Command::SUCCESS;
            }

            // Fetch all manager emails
            $managers = $this->managerRepository->findAll();
            $managerEmails = [];
            foreach ($managers as $manager) {
                if ($manager->getEmail()) {
                    $managerEmails[] = $manager->getEmail();
                }
            }

            if (empty($managerEmails)) {
                $io->warning('Aucun manager trouvé avec une adresse email. Alerte non envoyée.');
                return Command::FAILURE;
            }

            if ($dryRun) {
                $io->info('Simulation: Rapport pour les directeurs contiendrait les employés suivants:');
                foreach ($employeesNeedingAttention as $employeeData) {
                    $io->text(sprintf('- %s: %s (%.2f%% soumis)',
                        $employeeData['employee']->getEmployeeCode(),
                        $employeeData['overallSubmissionStatus'],
                        $employeeData['submissionPercentage']
                    ));
                }
                $io->info('Simulation: Emails seraient envoyés à: ' . implode(', ', $managerEmails));
                $io->success('Simulation terminée avec succès.');
                return Command::SUCCESS;
            }

            $io->section('📧 Envoi de l\'alerte aux Directeurs');
            $this->sendDirectorAlertEmail($employeesNeedingAttention, $targetMonth, $managerEmails); // Pass manager emails
            $io->success('✅ Alerte envoyée aux Directeurs : ' . implode(', ', $managerEmails));

            return Command::SUCCESS;

        } catch (\Exception $e) {
            $io->error('Erreur critique lors de l\'envoi de l\'alerte au directeur : ' . $e->getMessage());
            $this->logger->error('Failed to send director alert', ['error' => $e->getMessage()]);
            return Command::FAILURE;
        }
    }

    private function sendDirectorAlertEmail(array $employeesData, DateTimeImmutable $month, array $recipientEmails): void
    {
        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to(...$recipientEmails) // Use the array of recipient emails
            ->subject(sprintf('🚨 Alerte CRA hebdomadaire - %s %s - %s',
                $this->getMonthName((int)$month->format('n')),
                $month->format('Y'),
                (new DateTimeImmutable())->format('d/m/Y')
            ))
            ->htmlTemplate('emails/director_weekly_alert.html.twig')
            ->context([
                'employeesNeedingAttention' => $employeesData,
                'monthName' => $this->getMonthName((int)$month->format('n')),
                'year' => $month->format('Y'),
                'companyName' => $this->companyName,
                'reportDate' => new DateTimeImmutable(),
            ]);

        $this->mailer->send($email);
    }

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
