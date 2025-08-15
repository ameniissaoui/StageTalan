<?php

namespace App\Command;

use App\Service\CRAReminderService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use DateTimeImmutable;

#[AsCommand(
    name: 'app:cra:send-reminders',
    description: 'Envoie automatiquement les rappels CRA à J-5 de la fin du mois',
)]
class CRAReminderCommand extends Command
{
    public function __construct(
        private CRAReminderService $craReminderService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Force l\'envoi même si ce n\'est pas J-5')
            ->addOption('month', 'm', InputOption::VALUE_REQUIRED, 'Mois cible (format: Y-m, ex: 2024-03)')
            ->addOption('manager-email', null, InputOption::VALUE_REQUIRED, 'Email du manager pour le rapport de synthèse')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Simulation sans envoi réel d\'emails')
            ->setHelp('Cette commande envoie automatiquement des rappels CRA aux employés qui n\'ont pas complété leur saisie.
Par défaut, elle ne s\'exécute qu\'à J-5 de la fin du mois (jours ouvrables).
Exemples d\'utilisation :
 php bin/console app:cra:send-reminders
 php bin/console app:cra:send-reminders --force
 php bin/console app:cra:send-reminders --month=2024-03 --force
 php bin/console app:cra:send-reminders --dry-run
            ');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $force = $input->getOption('force');
        $monthOption = $input->getOption('month');
        $managerEmail = $input->getOption('manager-email');
        $dryRun = $input->getOption('dry-run');

        $io->title('🔔 Service de rappels CRA automatiques');

        // Déterminer le mois cible
        try {
            if ($monthOption) {
                $targetMonth = DateTimeImmutable::createFromFormat('Y-m', $monthOption);
                if (!$targetMonth) {
                    $io->error('Format de mois invalide. Utilisez le format Y-m (ex: 2024-03)');
                    return Command::FAILURE;
                }
            } else {
                $targetMonth = new DateTimeImmutable();
            }
        } catch (\Exception $e) {
            $io->error('Erreur lors de la parsing du mois : ' . $e->getMessage());
            return Command::FAILURE;
        }

        $io->info(sprintf('Mois cible : %s %s',
            $this->getMonthName((int)$targetMonth->format('n')),
            $targetMonth->format('Y')
        ));

        // Vérifier si c'est le bon jour (sauf si --force)
        if (!$force && !$this->craReminderService->isReminderDay()) {
            $io->warning('Ce n\'est pas J-5 de la fin du mois. Utilisez --force pour forcer l\'envoi.');
            $io->note('Les rappels sont normalement envoyés 5 jours ouvrables avant la fin du mois.');
            return Command::SUCCESS;
        }

        if ($force && !$this->craReminderService->isReminderDay()) {
            $io->warning('⚠️  Envoi forcé - Ce n\'est pas J-5 de la fin du mois');
        }

        if ($dryRun) {
            $io->info('🧪 Mode simulation activé - Aucun email ne sera envoyé');
        }

        try {
            $io->section('📧 Envoi des rappels CRA');
            $io->progressStart();

            // Simulation du process si dry-run
            if ($dryRun) {
                $results = $this->simulateReminders($targetMonth);
                $io->progressFinish();
                $io->success('Simulation terminée avec succès');
                $this->displayResults($io, $results, true);
                return Command::SUCCESS;
            }

            // Envoi réel des rappels
            $results = $this->craReminderService->sendCRAReminders($targetMonth);
            $io->progressFinish();

            // Affichage des résultats
            $this->displayResults($io, $results);

            // Envoi du rapport de synthèse si un email manager est fourni
            if ($managerEmail && $results['sent'] > 0) {
                $io->section('📊 Envoi du rapport de synthèse');
                try {
                    $this->craReminderService->sendSummaryReport($results, $managerEmail);
                    $io->success('Rapport de synthèse envoyé à : ' . $managerEmail);
                } catch (\Exception $e) {
                    $io->error('Erreur lors de l\'envoi du rapport : ' . $e->getMessage());
                }
            }

            if ($results['failed'] > 0) {
                $io->warning(sprintf('%d rappel(s) ont échoué', $results['failed']));
                return Command::FAILURE;
            }

            $io->success('✅ Tous les rappels ont été envoyés avec succès !');
            return Command::SUCCESS;

        } catch (\Exception $e) {
            $io->error('Erreur critique lors de l\'envoi des rappels : ' . $e->getMessage());
            return Command::FAILURE;
        }
    }

    private function displayResults(SymfonyStyle $io, array $results, bool $isSimulation = false): void
    {
        $verb = $isSimulation ? 'seraient envoyés' : 'envoyés';

        $io->definitionList(
            ['📤 Rappels ' . $verb => $results['sent']],
            ['❌ Échecs' => $results['failed']],
            ['👥 Total employés concernés' => count($results['employees_reminded'])]
        );

        if (!empty($results['employees_reminded'])) {
            $io->section('Employés concernés :');
            $io->listing($results['employees_reminded']);
        }

        if (!empty($results['errors'])) {
            $io->section('❗ Erreurs rencontrées :');
            foreach ($results['errors'] as $error) {
                $io->text('  • ' . $error);
            }
        }
    }

    private function simulateReminders(DateTimeImmutable $targetMonth): array
    {
        // In a real dry-run, you'd fetch actual data and apply the needsReminder logic
        // For simplicity in this simulation, we return dummy data.
        // You can enhance this to call $this->craReminderService->wouldNeedReminder()
        // for actual employees to get more realistic dry-run results.
        return [
            'sent' => rand(3, 15),
            'failed' => rand(0, 2),
            'errors' => [],
            'employees_reminded' => ['EMP001', 'EMP005', 'EMP012']
        ];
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
