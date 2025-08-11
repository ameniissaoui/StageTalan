<?php

namespace App\Service;

use App\Entity\Employee;
use App\Entity\MonthlyActivity;
use App\Repository\MonthlyActivityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use Psr\Log\LoggerInterface;

class TJAlertService
{
    private EntityManagerInterface $entityManager;
    private MonthlyActivityRepository $monthlyActivityRepository;
    private MailerInterface $mailer;
    private LoggerInterface $logger;
    private string $managerEmail;
    private string $systemEmail;
    private string $companyName;

    // TJ-Triggered Bonus Configuration
    private float $tjBonusThreshold = 50.0; // Minimum TJ increase in € to trigger bonus
    private float $tjBonusRate = 0.10; // 10% of TJ increase as bonus
    private float $maxTjBonus = 500.0; // Maximum TJ-triggered bonus per month

    public function __construct(
        EntityManagerInterface $entityManager,
        MonthlyActivityRepository $monthlyActivityRepository,
        MailerInterface $mailer,
        LoggerInterface $logger,
        string $managerEmail,
        string $systemEmail,
        string $companyName = 'Votre Entreprise'
    ) {
        $this->entityManager = $entityManager;
        $this->monthlyActivityRepository = $monthlyActivityRepository;
        $this->mailer = $mailer;
        $this->logger = $logger;
        $this->managerEmail = $managerEmail;
        $this->systemEmail = $systemEmail;
        $this->companyName = $companyName;
    }

    /**
     * Check for TJ increases for all employees and automatically award TJ-triggered bonuses
     */
    public function checkAllEmployeesForIncreases(): array
    {
        $alerts = [];
        $employees = $this->entityManager->getRepository(Employee::class)->findAll();

        foreach ($employees as $employee) {
            $employeeAlerts = $this->checkEmployeeForIncreases($employee);
            if (!empty($employeeAlerts)) {
                $alerts[$employee->getEmployeeCode()] = $employeeAlerts;
            }
        }

        // Send summary email if there are alerts
        if (!empty($alerts)) {
            $this->sendSummaryEmail($alerts);
        }

        return $alerts;
    }

    /**
     * Check for TJ increases for a specific employee and automatically award bonuses
     */
    public function checkEmployeeForIncreases(Employee $employee): array
    {
        $alerts = [];
        
        // Get the last two months of activities for comparison, ordered by month
        $recentActivities = $this->monthlyActivityRepository->createQueryBuilder('ma')
            ->where('ma.employee = :employee')
            ->setParameter('employee', $employee)
            ->orderBy('ma.id', 'DESC')
            ->setMaxResults(2)
            ->getQuery()
            ->getResult();

        if (count($recentActivities) < 2) {
            $this->logger->info('Not enough data to compare for employee', [
                'employee_code' => $employee->getEmployeeCode(),
                'activities_count' => count($recentActivities)
            ]);
            return $alerts;
        }

        $currentMonth = $recentActivities[0];  // Most recent
        $previousMonth = $recentActivities[1]; // Previous month

        // Ensure calculated values are up to date
        $currentMonth->updateCalculatedValues();
        $previousMonth->updateCalculatedValues();

        // Calculate TJ for both months
        $currentTJ = $this->calculateTJFromActivity($currentMonth);
        $previousTJ = $this->calculateTJFromActivity($previousMonth);

        $this->logger->info('TJ Comparison', [
            'employee_code' => $employee->getEmployeeCode(),
            'previous_month' => $previousMonth->getMonthName(),
            'previous_tj' => $previousTJ,
            'current_month' => $currentMonth->getMonthName(),
            'current_tj' => $currentTJ
        ]);

        // Check for TJ increase and automatically award bonus
        if ($currentTJ > $previousTJ && $previousTJ > 0) {
            $tjIncreaseAmount = $currentTJ - $previousTJ;
            $tjIncreasePercentage = (($currentTJ - $previousTJ) / $previousTJ) * 100;

            // Calculate and award TJ-triggered bonus
            $originalBonus = floatval($currentMonth->getBonus() ?? 0);
            $tjTriggeredBonus = $this->calculateTjTriggeredBonus($tjIncreaseAmount);
            $newTotalBonus = $originalBonus + $tjTriggeredBonus;

            // Update the current month's bonus with the TJ-triggered bonus
            if ($tjTriggeredBonus > 0) {
                $currentMonth->setBonus($newTotalBonus);
                $this->entityManager->flush();

                $this->logger->info('TJ-Triggered Bonus Awarded', [
                    'employee_code' => $employee->getEmployeeCode(),
                    'tj_increase' => $tjIncreaseAmount,
                    'original_bonus' => $originalBonus,
                    'tj_triggered_bonus' => $tjTriggeredBonus,
                    'new_total_bonus' => $newTotalBonus
                ]);
            }

            // Create combined TJ + Bonus alert
            $combinedAlert = [
                'type' => 'TJ_INCREASE_WITH_BONUS',
                'employee_code' => $employee->getEmployeeCode(),
                'employee_email' => $employee->getEmail(),
                'current_month' => $currentMonth->getMonthName(),
                'previous_month' => $previousMonth->getMonthName(),
                
                // TJ Information
                'previous_tj' => $previousTJ,
                'current_tj' => $currentTJ,
                'tj_increase_amount' => $tjIncreaseAmount,
                'tj_increase_percentage' => $tjIncreasePercentage,
                'current_ca' => floatval($currentMonth->getCa() ?? 0),
                'current_days' => floatval($currentMonth->getActualResourceUsage() ?? 0),
                'previous_ca' => floatval($previousMonth->getCa() ?? 0),
                'previous_days' => floatval($previousMonth->getActualResourceUsage() ?? 0),
                
                // Bonus Information
                'original_bonus' => $originalBonus,
                'tj_triggered_bonus' => $tjTriggeredBonus,
                'new_total_bonus' => $newTotalBonus,
                'bonus_triggered' => $tjTriggeredBonus > 0,
                'bonus_reason' => $tjTriggeredBonus > 0 ? 'TJ increase triggered automatic bonus' : 'TJ increase below bonus threshold'
            ];
            
            $alerts[] = $combinedAlert;
            $this->sendAlert($combinedAlert);
        }

        return $alerts;
    }

    /**
     * Calculate TJ-triggered bonus based on TJ increase
     */
    private function calculateTjTriggeredBonus(float $tjIncreaseAmount): float
    {
        // Only award bonus if TJ increase is above threshold
        if ($tjIncreaseAmount < $this->tjBonusThreshold) {
            return 0;
        }

        // Calculate bonus as percentage of TJ increase
        $calculatedBonus = $tjIncreaseAmount * $this->tjBonusRate;

        // Cap the bonus at maximum amount
        $finalBonus = min($calculatedBonus, $this->maxTjBonus);

        $this->logger->debug('TJ-Triggered Bonus Calculation', [
            'tj_increase' => $tjIncreaseAmount,
            'threshold' => $this->tjBonusThreshold,
            'rate' => $this->tjBonusRate,
            'calculated_bonus' => $calculatedBonus,
            'max_bonus' => $this->maxTjBonus,
            'final_bonus' => $finalBonus
        ]);

        return $finalBonus;
    }

    /**
     * Calculate TJ from MonthlyActivity
     * TJ = CA / actualResourceUsage (days worked)
     */
    private function calculateTJFromActivity(MonthlyActivity $activity): float
    {
        $actualResourceUsage = floatval($activity->getActualResourceUsage() ?? 0); // Days worked
        $ca = floatval($activity->getCa() ?? 0); // Revenue from stored calculation
        
        if ($actualResourceUsage <= 0) {
            return 0;
        }

        $tj = $ca / $actualResourceUsage;
        
        $this->logger->debug('TJ Calculation from Activity', [
            'activity_id' => $activity->getId(),
            'month' => $activity->getMonthName(),
            'ca' => $ca,
            'days_worked' => $actualResourceUsage,
            'calculated_tj' => $tj
        ]);

        return $tj;
    }

    /**
     * Send alert via Gmail
     */
    private function sendAlert(array $alertData): void
    {
        try {
            $subject = $this->getAlertSubject($alertData);
            $htmlContent = $this->generateAlertContent($alertData);
            
            $email = (new Email())
                ->from(new Address($this->systemEmail, $this->companyName . ' - Système d\'Alertes'))
                ->to(new Address($this->managerEmail))
                ->subject($subject)
                ->html($htmlContent)
                ->priority(Email::PRIORITY_HIGH);

            // Add Gmail-specific headers
            $email->getHeaders()
                ->addTextHeader('X-Mailer', 'TJ Alert System v2.0')
                ->addTextHeader('X-Priority', '1')
                ->addTextHeader('Importance', 'high')
                ->addTextHeader('X-Gmail-Labels', 'Alerte-TJ-Bonus,Urgent');

            $this->mailer->send($email);
            
            $this->logger->info('Combined TJ+Bonus alert sent successfully', [
                'type' => $alertData['type'],
                'employee_code' => $alertData['employee_code'],
                'tj_increase_percentage' => $alertData['tj_increase_percentage'],
                'tj_triggered_bonus' => $alertData['tj_triggered_bonus']
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to send alert', [
                'error' => $e->getMessage(),
                'employee_code' => $alertData['employee_code'],
                'alert_type' => $alertData['type']
            ]);
            throw $e;
        }
    }

    /**
     * Get alert subject for combined TJ+Bonus alert
     */
    private function getAlertSubject(array $alertData): string
    {
        $urgencyIcon = $alertData['tj_increase_percentage'] > 50 ? '🚨🚨' : '🚨';
        $employeeCode = $alertData['employee_code'];
        
        if ($alertData['bonus_triggered']) {
            return sprintf(
                "%s ALERTE TJ+BONUS - %s: TJ %.0f€→%.0f€ (+%.1f%%) + Bonus %.0f€",
                $urgencyIcon,
                $employeeCode,
                $alertData['previous_tj'],
                $alertData['current_tj'],
                $alertData['tj_increase_percentage'],
                $alertData['tj_triggered_bonus']
            );
        } else {
            return sprintf(
                "%s ALERTE TJ - %s: %.0f€ → %.0f€ (+%.1f%%) - Bonus non déclenché",
                $urgencyIcon,
                $employeeCode,
                $alertData['previous_tj'],
                $alertData['current_tj'],
                $alertData['tj_increase_percentage']
            );
        }
    }

    /**
     * Generate combined TJ+Bonus alert email content
     */
    private function generateAlertContent(array $data): string
    {
        $isUrgent = $data['tj_increase_percentage'] > 50;
        $urgencyColor = $isUrgent ? '#dc3545' : '#fd7e14';
        $urgencyText = $isUrgent ? 'TRÈS URGENT' : 'URGENT';
        $currentTime = (new \DateTime())->format('d/m/Y à H:i');
        
        $bonusSection = '';
        if ($data['bonus_triggered']) {
            $bonusSection = sprintf('
                <div style="background: linear-gradient(135deg, #d4edda 0%%, #c3e6cb 100%%); padding: 20px; border-radius: 8px; border-left: 5px solid #28a745; margin-top: 20px;">
                    <h3 style="margin: 0 0 15px 0; color: #155724; font-size: 16px;">
                        💰 Bonus Automatique Déclenché
                    </h3>
                    <table style="width: 100%%; border-collapse: collapse; font-size: 14px;">
                        <tr>
                            <td style="padding: 8px 0; font-weight: 600;">Bonus Original:</td>
                            <td style="padding: 8px 0;">%.2f €</td>
                        </tr>
                        <tr>
                            <td style="padding: 8px 0; font-weight: 600;">Bonus TJ-Déclenché:</td>
                            <td style="padding: 8px 0; color: #28a745; font-weight: 700;">+%.2f €</td>
                        </tr>
                        <tr style="border-top: 2px solid #28a745;">
                            <td style="padding: 12px 0; font-weight: 700; font-size: 16px;">Nouveau Total Bonus:</td>
                            <td style="padding: 12px 0; color: #28a745; font-weight: 700; font-size: 16px;">%.2f €</td>
                        </tr>
                    </table>
                    <div style="margin-top: 15px; padding: 12px; background-color: rgba(40, 167, 69, 0.1); border-radius: 4px;">
                        <p style="margin: 0; font-size: 12px; color: #155724;">
                            <strong>Calcul automatique:</strong> Bonus = %.1f%% de l\'augmentation TJ (%.2f € × %.1f%% = %.2f €)
                        </p>
                    </div>
                </div>
            ',
                $data['original_bonus'],
                $data['tj_triggered_bonus'],
                $data['new_total_bonus'],
                $this->tjBonusRate * 100,
                $data['tj_increase_amount'],
                $this->tjBonusRate * 100,
                $data['tj_triggered_bonus']
            );
        } else {
            $bonusSection = sprintf('
                <div style="background-color: #fff3cd; padding: 20px; border-radius: 8px; border-left: 5px solid #856404; margin-top: 20px;">
                    <h3 style="margin: 0 0 10px 0; color: #856404; font-size: 16px;">
                        ⚠️ Bonus Non Déclenché
                    </h3>
                    <p style="margin: 0; color: #856404;">
                        L\'augmentation TJ de %.2f € est inférieure au seuil de %.0f € requis pour déclencher un bonus automatique.
                    </p>
                </div>
            ',
                $data['tj_increase_amount'],
                $this->tjBonusThreshold
            );
        }

        return sprintf('
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Alerte TJ + Bonus</title>
            </head>
            <body style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f8f9fa;">
                <div style="max-width: 600px; margin: 20px auto; background-color: white; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); overflow: hidden;">
                    
                    <!-- Header -->
                    <div style="background: linear-gradient(135deg, %s 0%%, #e74c3c 100%%); color: white; padding: 20px; text-align: center;">
                        <h1 style="margin: 0; font-size: 24px; font-weight: 600;">
                            🚨 ALERTE TJ + BONUS AUTOMATIQUE - %s
                        </h1>
                        <p style="margin: 5px 0 0 0; opacity: 0.9; font-size: 14px;">
                            Détectée le %s
                        </p>
                    </div>
                    
                    <!-- Employee Info -->
                    <div style="padding: 20px; border-bottom: 1px solid #eee;">
                        <h2 style="margin: 0 0 15px 0; color: #2c3e50; font-size: 18px;">
                            👤 Employé Concerné
                        </h2>
                        <div style="background-color: #f8f9fa; padding: 15px; border-radius: 6px; border-left: 4px solid #007bff;">
                            <p style="margin: 0 0 8px 0;"><strong>Code Employé:</strong> <span style="color: #007bff; font-weight: 600;">%s</span></p>
                            <p style="margin: 0;"><strong>Email:</strong> %s</p>
                        </div>
                    </div>
                    
                    <!-- TJ Analysis -->
                    <div style="padding: 20px;">
                        <h2 style="margin: 0 0 15px 0; color: #2c3e50; font-size: 18px;">
                            📈 Évolution du Taux Journalier (TJ)
                        </h2>
                        
                        <div style="background: linear-gradient(135deg, #fff3cd 0%%, #ffeaa7 100%%); padding: 20px; border-radius: 8px; border-left: 5px solid %s; margin-bottom: 20px;">
                            <table style="width: 100%%; border-collapse: collapse; font-size: 16px;">
                                <tr>
                                    <td style="padding: 12px 0; border-bottom: 2px solid rgba(0,0,0,0.1); font-weight: 600;">Période</td>
                                    <td style="padding: 12px 0; border-bottom: 2px solid rgba(0,0,0,0.1); font-weight: 600;">TJ (€/jour)</td>
                                    <td style="padding: 12px 0; border-bottom: 2px solid rgba(0,0,0,0.1); font-weight: 600;">CA (€)</td>
                                    <td style="padding: 12px 0; border-bottom: 2px solid rgba(0,0,0,0.1); font-weight: 600;">Jours</td>
                                </tr>
                                <tr>
                                    <td style="padding: 12px 0; border-bottom: 1px solid rgba(0,0,0,0.05);">%s</td>
                                    <td style="padding: 12px 0; border-bottom: 1px solid rgba(0,0,0,0.05);">%.2f €</td>
                                    <td style="padding: 12px 0; border-bottom: 1px solid rgba(0,0,0,0.05);">%.2f €</td>
                                    <td style="padding: 12px 0; border-bottom: 1px solid rgba(0,0,0,0.05);">%.0f</td>
                                </tr>
                                <tr>
                                    <td style="padding: 12px 0; font-weight: 600;">%s</td>
                                    <td style="padding: 12px 0; color: %s; font-weight: 700; font-size: 18px;">%.2f €</td>
                                    <td style="padding: 12px 0; color: %s; font-weight: 600;">%.2f €</td>
                                    <td style="padding: 12px 0; font-weight: 600;">%.0f</td>
                                </tr>
                            </table>
                            
                            <div style="margin-top: 15px; text-align: center;">
                                <span style="background-color: %s; color: white; padding: 8px 16px; border-radius: 6px; font-weight: 600; font-size: 16px;">
                                    📈 Augmentation TJ: +%.2f € (+%.1f%%)
                                </span>
                            </div>
                        </div>
                        
                        %s
                        
                        <!-- Action Required -->
                        <div style="background-color: #d1ecf1; padding: 20px; border-radius: 8px; border-left: 5px solid #17a2b8; margin-top: 20px;">
                            <h3 style="margin: 0 0 10px 0; color: #0c5460; font-size: 16px;">
                                ⚡ Actions à Vérifier
                            </h3>
                            <ul style="margin: 0; color: #0c5460; line-height: 1.5; padding-left: 20px;">
                                <li>Confirmer la nouvelle mission/tarification</li>
                                <li>Vérifier la saisie des données CA/jours</li>
                                <li>Valider le bonus automatique accordé</li>
                                <li>Informer l\'employé de l\'augmentation</li>
                            </ul>
                        </div>
                    </div>
                    
                    <!-- Footer -->
                    <div style="background-color: #f8f9fa; padding: 15px 20px; border-top: 1px solid #eee; text-align: center;">
                        <p style="margin: 0; font-size: 12px; color: #6c757d;">
                            Email généré automatiquement par le <strong>Système d\'Alerte TJ + Bonus v2.0</strong><br>
                            %s | Ne pas répondre à cet email
                        </p>
                    </div>
                </div>
            </body>
            </html>
        ',
            $urgencyColor, $urgencyText, $currentTime,
            $data['employee_code'], $data['employee_email'],
            $urgencyColor,
            $data['previous_month'], $data['previous_tj'], $data['previous_ca'], $data['previous_days'],
            $data['current_month'], $urgencyColor, $data['current_tj'], $urgencyColor, $data['current_ca'], $data['current_days'],
            $urgencyColor, $data['tj_increase_amount'], $data['tj_increase_percentage'],
            $bonusSection,
            $this->companyName
        );
    }

    /**
     * Send summary email
     */
    private function sendSummaryEmail(array $allAlerts): void
    {
        try {
            $totalAlerts = array_sum(array_map('count', $allAlerts));
            $totalTjBonuses = 0;
            $totalBonusAmount = 0;

            foreach ($allAlerts as $employeeAlerts) {
                foreach ($employeeAlerts as $alert) {
                    if ($alert['type'] === 'TJ_INCREASE_WITH_BONUS' && $alert['bonus_triggered']) {
                        $totalTjBonuses++;
                        $totalBonusAmount += $alert['tj_triggered_bonus'];
                    }
                }
            }

            $email = (new Email())
                ->from(new Address($this->systemEmail, $this->companyName . ' - Résumé Alertes'))
                ->to(new Address($this->managerEmail))
                ->subject("📊 Résumé TJ+Bonus - {$totalAlerts} alerte(s), {$totalTjBonuses} bonus automatique(s)")
                ->html($this->generateSummaryContent($allAlerts, $totalTjBonuses, $totalBonusAmount))
                ->priority(Email::PRIORITY_NORMAL);

            $email->getHeaders()
                ->addTextHeader('X-Gmail-Labels', 'Résumé-TJ-Bonus,Rapport');

            $this->mailer->send($email);

            $this->logger->info('Summary email sent', [
                'total_alerts' => $totalAlerts,
                'tj_bonuses_awarded' => $totalTjBonuses,
                'total_bonus_amount' => $totalBonusAmount
            ]);

        } catch (\Exception $e) {
            $this->logger->error('Failed to send summary email', [
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Generate summary email content
     */
    private function generateSummaryContent(array $allAlerts, int $totalTjBonuses, float $totalBonusAmount): string
    {
        $currentTime = (new \DateTime())->format('d/m/Y à H:i');
        $totalAlerts = array_sum(array_map('count', $allAlerts));
        
        $alertsList = '';
        foreach ($allAlerts as $employeeCode => $employeeAlerts) {
            foreach ($employeeAlerts as $alert) {
                $bonusStatus = $alert['bonus_triggered'] ? 
                    '<span style="color: #28a745; font-weight: 600;">✅ +'.number_format($alert['tj_triggered_bonus'], 2).' €</span>' : 
                    '<span style="color: #ffc107;">⚠️ Non déclenché</span>';
                
                $alertsList .= sprintf(
                    "<tr style='border-bottom: 1px solid #eee;'>
                        <td style='padding: 10px; font-weight: 600;'>%s</td>
                        <td style='padding: 10px;'>%s → %s</td>
                        <td style='padding: 10px; color: #fd7e14; font-weight: 600;'>+%.1f%%</td>
                        <td style='padding: 10px;'>%s</td>
                    </tr>",
                    $employeeCode,
                    number_format($alert['previous_tj'], 2) . ' €',
                    number_format($alert['current_tj'], 2) . ' €',
                    $alert['tj_increase_percentage'],
                    $bonusStatus
                );
            }
        }
        
        return sprintf('
            <!DOCTYPE html>
            <html>
            <head>
                <meta charset="UTF-8">
                <meta name="viewport" content="width=device-width, initial-scale=1.0">
                <title>Résumé TJ + Bonus</title>
            </head>
            <body style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f8f9fa;">
                <div style="max-width: 800px; margin: 20px auto; background-color: white; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); overflow: hidden;">
                    
                    <!-- Header -->
                    <div style="background: linear-gradient(135deg, #007bff 0%%, #0056b3 100%%); color: white; padding: 20px; text-align: center;">
                        <h1 style="margin: 0; font-size: 24px; font-weight: 600;">
                            📊 RÉSUMÉ TJ + BONUS AUTOMATIQUES
                        </h1>
                        <p style="margin: 5px 0 0 0; opacity: 0.9; font-size: 14px;">
                            Rapport généré le %s
                        </p>
                    </div>
                    
                    <!-- Statistics -->
                    <div style="padding: 20px; text-align: center;">
                        <div style="display: inline-block; margin: 0 15px; text-align: center;">
                            <div style="background-color: #007bff; color: white; width: 60px; height: 60px; border-radius: 50%%; display: inline-flex; align-items: center; justify-content: center; font-size: 24px; font-weight: bold; margin-bottom: 8px;">%d</div>
                            <p style="margin: 0; font-weight: 600; color: #007bff;">Total Alertes</p>
                        </div>
                        <div style="display: inline-block; margin: 0 15px; text-align: center;">
                            <div style="background-color: #28a745; color: white; width: 60px; height: 60px; border-radius: 50%%; display: inline-flex; align-items: center; justify-content: center; font-size: 24px; font-weight: bold; margin-bottom: 8px;">%d</div>
                            <p style="margin: 0; font-weight: 600; color: #28a745;">Bonus Accordés</p>
                        </div>
                        <div style="display: inline-block; margin: 0 15px; text-align: center;">
                            <div style="background-color: #fd7e14; color: white; width: 60px; height: 60px; border-radius: 50%%; display: inline-flex; align-items: center; justify-content: center; font-size: 16px; font-weight: bold; margin-bottom: 8px;">%.0f€</div>
                            <p style="margin: 0; font-weight: 600; color: #fd7e14;">Total Bonus</p>
                        </div>
                    </div>
                    
                    <!-- Alerts Table -->
                    <div style="padding: 0 20px 20px 20px;">
                        <h2 style="color: #2c3e50; font-size: 18px; margin-bottom: 15px;">Détail des Alertes TJ + Bonus</h2>
                        <table style="width: 100%%; border-collapse: collapse; border: 1px solid #ddd; border-radius: 6px; overflow: hidden;">
                            <thead>
                                <tr style="background-color: #f8f9fa;">
                                    <th style="padding: 12px; text-align: left; font-weight: 600; border-bottom: 2px solid #ddd;">Employé</th>
                                    <th style="padding: 12px; text-align: left; font-weight: 600; border-bottom: 2px solid #ddd;">Évolution TJ</th>
                                    <th style="padding: 12px; text-align: left; font-weight: 600; border-bottom: 2px solid #ddd;">Augmentation</th>
                                    <th style="padding: 12px; text-align: left; font-weight: 600; border-bottom: 2px solid #ddd;">Bonus Auto</th>
                                </tr>
                            </thead>
                            <tbody>
                                %s
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Configuration Info -->
                    <div style="padding: 0 20px 20px 20px;">
                        <div style="background-color: #e7f3ff; padding: 15px; border-radius: 6px; border-left: 4px solid #007bff;">
                            <h3 style="margin: 0 0 10px 0; color: #0056b3; font-size: 14px;">⚙️ Configuration Bonus Automatique</h3>
                            <p style="margin: 0; font-size: 12px; color: #0056b3;">
                                <strong>Seuil minimum:</strong> %.0f € d\'augmentation TJ • 
                                <strong>Taux:</strong> %.1f%% de l\'augmentation • 
                                <strong>Plafond:</strong> %.0f € par mois
                            </p>
                        </div>
                    </div>
                    
                    <!-- Footer -->
                    <div style="background-color: #f8f9fa; padding: 15px 20px; border-top: 1px solid #eee; text-align: center;">
                        <p style="margin: 0; font-size: 12px; color: #6c757d;">
                            Rapport généré automatiquement par le <strong>Système TJ + Bonus v2.0</strong><br>
                            %s | Ne pas répondre à cet email
                        </p>
                    </div>
                </div>
            </body>
            </html>
        ',
            $currentTime,
            $totalAlerts,
            $totalTjBonuses,
            $totalBonusAmount,
            $alertsList,
            $this->tjBonusThreshold,
            $this->tjBonusRate * 100,
            $this->maxTjBonus,
            $this->companyName
        );
    }

    /**
     * Process new monthly activity and check for alerts
     */
    public function processNewMonthlyActivity(MonthlyActivity $newActivity): array
    {
        // Update calculated values first
        $newActivity->updateCalculatedValues();
        $this->entityManager->flush();

        // Check for increases and automatically award bonuses
        return $this->checkEmployeeForIncreases($newActivity->getEmployee());
    }

    /**
     * Test Gmail connection
     */
    public function testGmailConnection(): bool
    {
        try {
            $testEmail = (new Email())
                ->from(new Address($this->systemEmail, $this->companyName . ' - Test'))
                ->to(new Address($this->managerEmail))
                ->subject('🧪 Test Connexion Gmail - Système TJ + Bonus v2.0')
                ->html('
                    <div style="font-family: Arial, sans-serif; padding: 20px; max-width: 500px;">
                        <h2 style="color: #28a745;">✅ Test de Connexion Réussi</h2>
                        <p>Ce message confirme que la configuration Gmail pour les alertes TJ + Bonus automatiques fonctionne correctement.</p>
                        <div style="background-color: #e7f3ff; padding: 15px; border-radius: 6px; margin: 15px 0;">
                            <h3 style="margin: 0 0 10px 0; color: #0056b3; font-size: 14px;">Configuration Bonus Automatique:</h3>
                            <ul style="margin: 0; padding-left: 20px; font-size: 12px; color: #0056b3;">
                                <li>Seuil minimum: '.number_format($this->tjBonusThreshold, 0).' € d\'augmentation TJ</li>
                                <li>Taux de bonus: '.($this->tjBonusRate * 100).'% de l\'augmentation</li>
                                <li>Plafond mensuel: '.number_format($this->maxTjBonus, 0).' €</li>
                            </ul>
                        </div>
                        <p><strong>Heure du test:</strong> ' . (new \DateTime())->format('d/m/Y à H:i:s') . '</p>
                        <p style="font-size: 12px; color: #6c757d;">Système TJ + Bonus v2.0 - ' . $this->companyName . '</p>
                    </div>
                ');

            $this->mailer->send($testEmail);
            
            $this->logger->info('Gmail connection test successful');
            return true;
            
        } catch (\Exception $e) {
            $this->logger->error('Gmail connection test failed', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Get TJ-triggered bonus configuration
     */
    public function getBonusConfiguration(): array
    {
        return [
            'threshold' => $this->tjBonusThreshold,
            'rate' => $this->tjBonusRate,
            'max_bonus' => $this->maxTjBonus
        ];
    }

    /**
     * Update TJ-triggered bonus configuration
     */
    public function updateBonusConfiguration(float $threshold = null, float $rate = null, float $maxBonus = null): void
    {
        if ($threshold !== null) {
            $this->tjBonusThreshold = $threshold;
        }
        if ($rate !== null) {
            $this->tjBonusRate = $rate;
        }
        if ($maxBonus !== null) {
            $this->maxTjBonus = $maxBonus;
        }

        $this->logger->info('Bonus configuration updated', [
            'threshold' => $this->tjBonusThreshold,
            'rate' => $this->tjBonusRate,
            'max_bonus' => $this->maxTjBonus
        ]);
    }
}