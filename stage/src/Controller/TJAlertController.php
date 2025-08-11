<?php

namespace App\Controller;

use App\Service\TJAlertService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/tj-alerts')]
class TJAlertController extends AbstractController
{
    private TJAlertService $tjAlertService;

    public function __construct(TJAlertService $tjAlertService)
    {
        $this->tjAlertService = $tjAlertService;
    }

    #[Route('/test', name: 'api_test_gmail', methods: ['POST'])]
    public function testGmailConnection(): JsonResponse
    {
        try {
            $success = $this->tjAlertService->testGmailConnection();
            
            return $this->json([
                'success' => $success,
                'message' => $success 
                    ? 'Connexion Gmail réussie! Email de test envoyé avec la configuration bonus.' 
                    : 'Échec de la connexion Gmail.',
                'bonus_config' => $this->tjAlertService->getBonusConfiguration()
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    #[Route('/check', name: 'api_check_tj_alerts', methods: ['POST'])]
    public function checkTJAlerts(): JsonResponse
    {
        try {
            $alerts = $this->tjAlertService->checkAllEmployeesForIncreases();
            
            $totalAlerts = array_sum(array_map('count', $alerts));
            $bonusesAwarded = 0;
            $totalBonusAmount = 0;
            
            foreach ($alerts as $employeeAlerts) {
                foreach ($employeeAlerts as $alert) {
                    if ($alert['type'] === 'TJ_INCREASE_WITH_BONUS' && $alert['bonus_triggered']) {
                        $bonusesAwarded++;
                        $totalBonusAmount += $alert['tj_triggered_bonus'];
                    }
                }
            }
            
            return $this->json([
                'success' => true,
                'alerts' => $alerts,
                'summary' => [
                    'total_tj_alerts' => $totalAlerts,
                    'bonuses_awarded' => $bonusesAwarded,
                    'total_bonus_amount' => round($totalBonusAmount, 2)
                ],
                'bonus_config' => $this->tjAlertService->getBonusConfiguration(),
                'message' => $totalAlerts > 0 
                    ? "$totalAlerts augmentation(s) TJ détectée(s), $bonusesAwarded bonus automatique(s) accordé(s)"
                    : "Aucune augmentation TJ détectée"
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    #[Route('/process-activity', name: 'api_process_monthly_activity', methods: ['POST'])]
    public function processNewActivity(Request $request): JsonResponse
    {
        try {
            // This would typically be called when new monthly activity is created
            // For now, it just runs the check for all employees
            $alerts = $this->tjAlertService->checkAllEmployeesForIncreases();
            
            $totalAlerts = array_sum(array_map('count', $alerts));
            $bonusesAwarded = 0;
            $totalBonusAmount = 0;
            
            foreach ($alerts as $employeeAlerts) {
                foreach ($employeeAlerts as $alert) {
                    if ($alert['type'] === 'TJ_INCREASE_WITH_BONUS' && $alert['bonus_triggered']) {
                        $bonusesAwarded++;
                        $totalBonusAmount += $alert['tj_triggered_bonus'];
                    }
                }
            }
            
            return $this->json([
                'success' => true,
                'alerts_triggered' => $totalAlerts,
                'bonuses_awarded' => $bonusesAwarded,
                'total_bonus_amount' => round($totalBonusAmount, 2),
                'message' => $totalAlerts > 0 
                    ? "Nouvelle activité traitée - $totalAlerts TJ alert(e) générée(s), $bonusesAwarded bonus accordé(s)"
                    : "Nouvelle activité traitée - Aucun changement détecté"
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    #[Route('/config', name: 'api_get_bonus_config', methods: ['GET'])]
    public function getBonusConfiguration(): JsonResponse
    {
        try {
            $config = $this->tjAlertService->getBonusConfiguration();
            
            return $this->json([
                'success' => true,
                'config' => [
                    'threshold' => $config['threshold'],
                    'rate' => $config['rate'],
                    'rate_percentage' => $config['rate'] * 100,
                    'max_bonus' => $config['max_bonus']
                ],
                'description' => [
                    'threshold' => 'Augmentation TJ minimum (€) pour déclencher un bonus',
                    'rate' => 'Pourcentage de l\'augmentation TJ accordé en bonus',
                    'max_bonus' => 'Plafond mensuel du bonus automatique (€)'
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    #[Route('/config', name: 'api_update_bonus_config', methods: ['PUT'])]
    public function updateBonusConfiguration(Request $request): JsonResponse
    {
        try {
            $data = json_decode($request->getContent(), true);
            
            $threshold = isset($data['threshold']) ? (float) $data['threshold'] : null;
            $rate = isset($data['rate']) ? (float) $data['rate'] : null;
            $maxBonus = isset($data['max_bonus']) ? (float) $data['max_bonus'] : null;
            
            // Validate inputs
            if ($threshold !== null && $threshold < 0) {
                return $this->json(['success' => false, 'error' => 'Le seuil doit être positif'], 400);
            }
            if ($rate !== null && ($rate < 0 || $rate > 1)) {
                return $this->json(['success' => false, 'error' => 'Le taux doit être entre 0 et 1 (0-100%)'], 400);
            }
            if ($maxBonus !== null && $maxBonus < 0) {
                return $this->json(['success' => false, 'error' => 'Le plafond doit être positif'], 400);
            }
            
            $this->tjAlertService->updateBonusConfiguration($threshold, $rate, $maxBonus);
            $newConfig = $this->tjAlertService->getBonusConfiguration();
            
            return $this->json([
                'success' => true,
                'message' => 'Configuration des bonus automatiques mise à jour',
                'config' => [
                    'threshold' => $newConfig['threshold'],
                    'rate' => $newConfig['rate'],
                    'rate_percentage' => $newConfig['rate'] * 100,
                    'max_bonus' => $newConfig['max_bonus']
                ]
            ]);
        } catch (\Exception $e) {
            return $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }
}