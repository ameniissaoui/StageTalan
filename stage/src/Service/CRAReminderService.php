<?php

namespace App\Service;

use App\Entity\Employee;
use App\Repository\EmployeeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use DateTimeInterface;

class CRAReminderService
{
    public function __construct(
        private EmployeeRepository $employeeRepository,
        private CRAComplianceService $craComplianceService,
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        private EntityManagerInterface $entityManager,
        private string $fromEmail = 'chronoserena@gmail.com',
        private string $companyName = 'Talan'
    ) {}

    /**
     * Vérifie si nous sommes à J-5 de la fin du mois (5 jours ouvrables avant la fin du mois)
     */
    public function isReminderDay(?DateTimeImmutable $date = null): bool
    {
        $date = $date ?? new DateTimeImmutable();
        $endOfMonth = $date->modify('last day of this month');
        $reminderDate = $this->calculateBusinessDaysBefore($endOfMonth, 5);
        return $date->format('Y-m-d') === $reminderDate->format('Y-m-d');
    }

    /**
     * Calcule une date X jours ouvrables avant une date donnée
     */
    private function calculateBusinessDaysBefore(DateTimeImmutable $date, int $businessDays): DateTimeImmutable
    {
        $current = $date;
        while ($businessDays > 0) {
            $current = $current->modify('-1 day');
            $dayOfWeek = (int)$current->format('N'); // 1 = Monday, 7 = Sunday
            if ($dayOfWeek < 6) { // If it's not a weekend
                $businessDays--;
            }
        }
        return $current;
    }

    /**
     * Envoie les rappels CRA pour le mois en cours
     */
    public function sendCRAReminders(?DateTimeImmutable $targetMonth = null): array
    {
        $targetMonth = $targetMonth ?? new DateTimeImmutable();
        $results = [
            'sent' => 0,
            'failed' => 0,
            'errors' => [],
            'employees_reminded' => []
        ];

        try {
            $allEmployees = $this->employeeRepository->createQueryBuilder('e')
                ->where('e.email IS NOT NULL')
                ->andWhere('e.email != :empty')
                ->setParameter('empty', '')
                ->getQuery()
                ->getResult();

            foreach ($allEmployees as $employee) {
                try {
                    $monthlyCompliance = $this->craComplianceService->getEmployeeMonthlyCompliance($employee, $targetMonth);

                    if ($this->needsReminder($monthlyCompliance, new DateTimeImmutable())) {
                        $this->sendReminderEmail($employee, $targetMonth, $monthlyCompliance, new DateTimeImmutable());
                        $results['sent']++;
                        $results['employees_reminded'][] = $employee->getEmployeeCode();
                        $this->logger->info('CRA reminder sent', [
                            'employee_code' => $employee->getEmployeeCode(),
                            'month' => $targetMonth->format('Y-m')
                        ]);
                    }
                } catch (\Exception $e) {
                    $results['failed']++;
                    $results['errors'][] = sprintf(
                        'Erreur pour %s: %s',
                        $employee->getEmployeeCode(),
                        $e->getMessage()
                    );
                    $this->logger->error('Failed to send CRA reminder', [
                        'employee_code' => $employee->getEmployeeCode(),
                        'error' => $e->getMessage()
                    ]);
                }
            }
        } catch (\Exception $e) {
            $this->logger->error('Critical error in CRA reminder service', ['error' => $e->getMessage()]);
            throw $e;
        }

        return $results;
    }

    /**
     * Détermine si un employé a besoin d'un rappel en tenant compte des jours restants
     */
    private function needsReminder(array $monthlyCompliance, DateTimeImmutable $currentDate): bool
    {
        $month = $monthlyCompliance['month'];
        $totalWorkingDays = $monthlyCompliance['totalWorkingDays'];
        $daysSubmitted = $monthlyCompliance['daysSubmitted'] + $monthlyCompliance['daysVerified'] + $monthlyCompliance['daysNonVerified'];

        $workingDaysElapsed = $this->getWorkingDaysElapsedInMonth($month, $currentDate);

        if ($totalWorkingDays === 0 || $workingDaysElapsed === 0) {
            return false;
        }

        $expectedCompletionRate = $workingDaysElapsed / $totalWorkingDays;
        $actualCompletionRate = $daysSubmitted / $totalWorkingDays;

        $daysLeftInMonth = $this->getDaysLeftInMonth($month);

        $requiredCompletionRate = 0;

        if ($daysLeftInMonth <= 5) {
            $requiredCompletionRate = 0.70;
        } elseif ($daysLeftInMonth <= 10) {
            $requiredCompletionRate = 0.50;
        } else {
            $requiredCompletionRate = $expectedCompletionRate * 0.8;
        }

        return $actualCompletionRate < $requiredCompletionRate;
    }

    /**
     * Envoie un email de rappel à un employé
     */
    private function sendReminderEmail(Employee $employee, DateTimeImmutable $month, array $compliance, DateTimeImmutable $currentDate): void
    {
        $daysLeft = $this->getDaysLeftInMonth($month);
        $urgencyLevel = $this->getUrgencyLevel($daysLeft);

        // Calculate CRA Due Date (last day of the target month)
        $craDueDate = $month->modify('last day of this month');

        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($this->getEmployeeEmail($employee))
            ->subject(sprintf('%s CRA - %s %s',
                $urgencyLevel['emoji'],
                $this->getMonthName($month->format('n')),
                $month->format('Y')
            ))
            ->htmlTemplate('back/cra_reminder.html.twig')
            ->context([
                'employee' => $employee,
                'employeeName' => $employee->getEmployeeCode(),
                'month' => $month,
                'monthName' => $this->getMonthName($month->format('n')),
                'year' => $month->format('Y'),
                'compliance' => $compliance,
                'companyName' => $this->companyName,
                'daysLeft' => $daysLeft,
                'urgencyLevel' => $urgencyLevel,
                'submissionUrl' => $this->generateSubmissionUrl($employee, $month),
                'currentDate' => $currentDate,
                'craDueDate' => $craDueDate, // <-- NEW: Pass craDueDate to the template
            ]);
        $this->mailer->send($email);
    }

    /**
     * Détermine le niveau d'urgence selon les jours restants
     */
    private function getUrgencyLevel(int $daysLeft): array
    {
        if ($daysLeft <= 2) {
            return [
                'level' => 'critical',
                'emoji' => '🚨',
                'message' => 'URGENT',
                'color' => '#dc3545'
            ];
        } elseif ($daysLeft <= 5) {
            return [
                'level' => 'high',
                'emoji' => '⚠️',
                'message' => 'Important',
                'color' => '#fd7e14'
            ];
        } elseif ($daysLeft <= 10) {
            return [
                'level' => 'medium',
                'emoji' => '🔔',
                'message' => 'Rappel',
                'color' => '#ffc107'
            ];
        } else {
            return [
                'level' => 'low',
                'emoji' => '📝',
                'message' => 'Rappel',
                'color' => '#17a2b8'
            ];
        }
    }

    /**
     * Récupère l'email de l'employé
     */
    private function getEmployeeEmail(Employee $employee): string
    {
        $email = $employee->getEmail();
        if (!$email) {
            throw new \InvalidArgumentException(
                sprintf('L\'employé %s n\'a pas d\'adresse email configurée', $employee->getEmployeeCode())
            );
        }
        return $email;
    }

    /**
     * Génère l'URL de soumission CRA
     */
    private function generateSubmissionUrl(Employee $employee, DateTimeImmutable $month): string
    {
        return sprintf('/cra/submit?employee=%d&month=%s',
            $employee->getId(),
            $month->format('Y-m')
        );
    }

    /**
     * Calcule le nombre de jours restants dans le mois
     */
    private function getDaysLeftInMonth(DateTimeImmutable $month): int
    {
        $today = new DateTimeImmutable();
        $endOfMonth = $month->modify('last day of this month');
        if ($today > $endOfMonth) {
            return 0;
        }
        $diff = $today->diff($endOfMonth);
        return $diff->days;
    }

    /**
     * Calcule le nombre de jours ouvrables écoulés dans le mois jusqu'à une date donnée
     */
    private function getWorkingDaysElapsedInMonth(DateTimeImmutable $month, DateTimeImmutable $currentDate): int
    {
        $year = (int) $month->format('Y');
        $monthNum = (int) $month->format('m');
        $currentDay = min((int) $currentDate->format('d'), (int) $month->format('t'));
        $workingDays = 0;
        for ($day = 1; $day <= $currentDay; $day++) {
            $date = DateTimeImmutable::createFromFormat('Y-m-d', sprintf('%04d-%02d-%02d', $year, $monthNum, $day));
            if ($date->format('N') < 6) {
                $workingDays++;
            }
        }
        return $workingDays;
    }

    /**
     * Retourne le nom du mois en français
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

    /**
     * Envoie un rapport de synthèse aux managers/RH
     */
    public function sendSummaryReport(array $reminderResults, string $managerEmail): void
    {
        $email = (new TemplatedEmail())
            ->from($this->fromEmail)
            ->to($managerEmail)
            ->subject('Rapport de rappels CRA - ' . (new DateTimeImmutable())->format('d/m/Y'))
            ->htmlTemplate('emails/cra_reminder_summary.html.twig')
            ->context([
                'results' => $reminderResults,
                'companyName' => $this->companyName,
                'date' => new DateTimeImmutable()
            ]);
        $this->mailer->send($email);
    }

    public function getEmployeeRepository(): EmployeeRepository
    {
        return $this->employeeRepository;
    }

    public function getCraComplianceService(): CRAComplianceService
    {
        return $this->craComplianceService;
    }

    public function wouldNeedReminder(array $monthlyCompliance, DateTimeImmutable $currentDate): bool
    {
        return $this->needsReminder($monthlyCompliance, $currentDate);
    }
}
