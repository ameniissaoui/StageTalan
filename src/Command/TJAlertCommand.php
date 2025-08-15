<?php

namespace App\Command;

use App\Service\TJAlertService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:check-tj-alerts',
    description: 'Check for TJ increases, automatically award bonuses, and send Gmail alerts'
)]
class TJAlertCommand extends Command
{
    private TJAlertService $tjAlertService;

    public function __construct(TJAlertService $tjAlertService)
    {
        $this->tjAlertService = $tjAlertService;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('test', 't', InputOption::VALUE_NONE, 'Test Gmail connection')
            ->addOption('dry-run', 'd', InputOption::VALUE_NONE, 'Show what would be sent without actually sending')
            ->addOption('config', 'c', InputOption::VALUE_NONE, 'Show current bonus configuration');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        // Show configuration if requested
        if ($input->getOption('config')) {
            $config = $this->tjAlertService->getBonusConfiguration();
            $io->title('⚙️ Configuration Bonus Automatique');
            $io->definitionList(
                ['Seuil minimum TJ', number_format($config['threshold'], 2) . ' € d\'augmentation'],
                ['Taux de bonus', ($config['rate'] * 100) . '% de l\'augmentation TJ'],
                ['Plafond mensuel', number_format($config['max_bonus'], 2) . ' € maximum']
            );
            $io->note('Ces paramètres déterminent quand et combien de bonus est automatiquement accordé.');
            return Command::SUCCESS;
        }

        // Test Gmail connection if requested
        if ($input->getOption('test')) {
            $io->title('🧪 Test de Connexion Gmail');
            
            if ($this->tjAlertService->testGmailConnection()) {
                $io->success('✅ Connexion Gmail réussie! Un email de test a été envoyé.');
                return Command::SUCCESS;
            } else {
                $io->error('❌ Échec de la connexion Gmail. Vérifiez votre configuration.');
                return Command::FAILURE;
            }
        }

        $io->title('📈 Vérification TJ + Attribution Bonus Automatique');

        try {
            if ($input->getOption('dry-run')) {
                $io->note('Mode DRY-RUN: Aucun email ne sera envoyé et aucun bonus ne sera accordé');
            }

            $alerts = $this->tjAlertService->checkAllEmployeesForIncreases();

            if (empty($alerts)) {
                $io->success('✅ Aucune augmentation TJ détectée.');
                return Command::SUCCESS;
            }

            $io->section('📊 Augmentations TJ et Bonus Automatiques:');

            $totalAlerts = 0;
            $bonusesAwarded = 0;
            $totalBonusAmount = 0;

            foreach ($alerts as $employeeCode => $employeeAlerts) {
                $io->text("👤 Employé: <info>$employeeCode</info>");
                
                foreach ($employeeAlerts as $alert) {
                    $totalAlerts++;
                    
                    if ($alert['type'] === 'TJ_INCREASE_WITH_BONUS') {
                        $io->text(sprintf(
                            '  📈 <fg=yellow>TJ:</fg=yellow> %.2f € → <fg=red>%.2f €</fg=red> (<fg=red>+%.2f €, +%.1f%%</fg=red>)',
                            $alert['previous_tj'],
                            $alert['current_tj'],
                            $alert['tj_increase_amount'],
                            $alert['tj_increase_percentage']
                        ));

                        if ($alert['bonus_triggered']) {
                            $bonusesAwarded++;
                            $totalBonusAmount += $alert['tj_triggered_bonus'];
                            $io->text(sprintf(
                                '  💰 <fg=green>Bonus Auto:</fg=green> %.2f € → <fg=green>%.2f €</fg=green> (<fg=green>+%.2f € accordé automatiquement</fg=green>)',
                                $alert['original_bonus'],
                                $alert['new_total_bonus'],
                                $alert['tj_triggered_bonus']
                            ));
                        } else {
                            $io->text(sprintf(
                                '  ⚠️  <fg=yellow>Bonus:</fg=yellow> Non déclenché (augmentation %.2f € < seuil %.0f €)',
                                $alert['tj_increase_amount'],
                                $this->tjAlertService->getBonusConfiguration()['threshold']
                            ));
                        }
                    }
                }
                $io->newLine();
            }

            // Summary
            $io->section('📈 Résumé');
            $io->definitionList(
                ['Total des alertes TJ', $totalAlerts],
                ['Bonus automatiques accordés', $bonusesAwarded],
                ['Montant total des bonus', number_format($totalBonusAmount, 2) . ' €']
            );


            if (!$input->getOption('dry-run')) {
                $io->success("📧 $totalAlerts alerte(s) TJ envoyée(s) par Gmail au manager.");
                if ($bonusesAwarded > 0) {
                    $io->success("💰 $bonusesAwarded bonus automatique(s) accordé(s) pour un total de " . number_format($totalBonusAmount, 2) . " €.");
                }
                $io->note('Un email de résumé a également été envoyé.');
            } else {
                $io->info("📧 $totalAlerts alerte(s) auraient été envoyées par Gmail.");
                if ($bonusesAwarded > 0) {
                    $io->info("💰 $bonusesAwarded bonus automatique(s) auraient été accordés.");
                }
            }

        } catch (\Exception $e) {
            $io->error('❌ Erreur lors du traitement: ' . $e->getMessage());
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}