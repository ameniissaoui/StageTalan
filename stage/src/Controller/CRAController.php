<?php

namespace App\Controller;

use App\Service\CRAComplianceService;
use App\Service\CRAGamificationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use DateTimeImmutable;
use Dompdf\Dompdf;
use Dompdf\Options;
class CRAController extends AbstractController
{
    public function __construct(
        private CRAComplianceService $craComplianceService,
        private CRAGamificationService $craGamificationService
    ) {}

    #[Route('/cra', name: 'app_cra_dashboard')]
    public function index(Request $request): Response
    {
        $selectedMonthStr = $request->query->get('month', (new DateTimeImmutable())->format('Y-m'));
        try {
            $selectedMonth = DateTimeImmutable::createFromFormat('Y-m', $selectedMonthStr);
            if (!$selectedMonth) {
                throw new \Exception("Invalid month format.");
            }
        } catch (\Exception $e) {
            $this->addFlash('error', 'Invalid month selected. Displaying current month.');
            $selectedMonth = new DateTimeImmutable();
        }

        $monthlyComplianceData = $this->craComplianceService->getAllEmployeesMonthlyCompliance($selectedMonth);

        // Get employees with previous month compliance issues
        $employeesWithPreviousMonthIssues = $this->craComplianceService->getEmployeesWithPreviousMonthIssues($selectedMonth);

        // Create a lookup array for quick access to previous month issues
        $previousMonthIssuesLookup = [];
        foreach ($employeesWithPreviousMonthIssues as $employeeWithIssues) {
            $previousMonthIssuesLookup[$employeeWithIssues['employee']->getId()] = $employeeWithIssues['issues'];
        }

        // Add previous month issues to the monthly compliance data
        foreach ($monthlyComplianceData as &$data) {
            $employeeId = $data['employee']->getId();
            $data['previousMonthIssues'] = $previousMonthIssuesLookup[$employeeId] ?? null;
        }

        // Calculate overall statistics for the summary cards
        $totalEmployees = count($monthlyComplianceData);
        $fullySubmitted = 0;
        $partiallySubmitted = 0;
        $notSubmitted = 0;
        $totalSubmissionPercentage = 0;
        foreach ($monthlyComplianceData as $data) {
            switch ($data['overallSubmissionStatus']) {
                case 'Fully Submitted':
                    $fullySubmitted++;
                    break;
                case 'Partially Submitted':
                    $partiallySubmitted++;
                    break;
                case 'Not Submitted':
                    $notSubmitted++;
                    break;
            }
            $totalSubmissionPercentage += $data['submissionPercentage'];
        }
        $averageSubmission = $totalEmployees > 0 ? round($totalSubmissionPercentage / $totalEmployees, 2) : 0;

        // Generate months for the select dropdown
        $months = [];
        $currentMonth = new DateTimeImmutable();
        for ($i = 0; $i < 12; $i++) { // Last 12 months
            $month = $currentMonth->modify("-$i month");
            $months[] = [
                'value' => $month->format('Y-m'),
                'label' => $month->format('F Y'),
            ];
        }
        // Sort months in ascending order for display
        usort($months, function($a, $b) {
            return strtotime($a['value']) - strtotime($b['value']);
        });

        return $this->render('back/monthly_summary.html.twig', [
            'monthlyComplianceData' => $monthlyComplianceData,
            'selectedMonth' => $selectedMonth->format('Y-m'),
            'months' => $months,
            'stats' => [
                'totalEmployees' => $totalEmployees,
                'fullySubmitted' => $fullySubmitted,
                'partiallySubmitted' => $partiallySubmitted,
                'notSubmitted' => $notSubmitted,
                'averageSubmission' => $averageSubmission,
            ],
            'employeesWithPreviousMonthIssues' => count($employeesWithPreviousMonthIssues),
        ]);
    }

    #[Route('/cra/export/{format}', name: 'app_cra_export', methods: ['GET'])]
    public function export(string $format, Request $request): Response
    {
        $selectedMonthStr = $request->query->get('month', (new DateTimeImmutable())->format('Y-m'));
        
        try {
            $selectedMonth = DateTimeImmutable::createFromFormat('Y-m', $selectedMonthStr);
            if (!$selectedMonth) {
                throw new \Exception("Invalid month format.");
            }
        } catch (\Exception $e) {
            $this->addFlash('error', 'Invalid month format for export.');
            return $this->redirectToRoute('app_cra_dashboard');
        }

        $monthlyComplianceData = $this->craComplianceService->getAllEmployeesMonthlyCompliance($selectedMonth);
        
        // Get employees with previous month issues
        $employeesWithPreviousMonthIssues = $this->craComplianceService->getEmployeesWithPreviousMonthIssues($selectedMonth);
        $previousMonthIssuesLookup = [];
        foreach ($employeesWithPreviousMonthIssues as $employeeWithIssues) {
            $previousMonthIssuesLookup[$employeeWithIssues['employee']->getId()] = $employeeWithIssues['issues'];
        }

        // Add previous month issues to the data
        foreach ($monthlyComplianceData as &$data) {
            $employeeId = $data['employee']->getId();
            $data['previousMonthIssues'] = $previousMonthIssuesLookup[$employeeId] ?? null;
        }

        $filename = 'cra_compliance_report_' . $selectedMonth->format('Y_m');

        return match($format) {
            'csv' => $this->exportToCsv($monthlyComplianceData, $selectedMonth, $filename),
            'excel' => $this->exportToExcel($monthlyComplianceData, $selectedMonth, $filename),
            'pdf' => $this->exportToPdf($monthlyComplianceData, $selectedMonth, $filename),
            'json' => $this->exportToJson($monthlyComplianceData, $selectedMonth, $filename),
            default => throw $this->createNotFoundException('Export format not supported')
        };
    }

    private function exportToCsv(array $data, DateTimeImmutable $selectedMonth, string $filename): StreamedResponse
    {
        $response = new StreamedResponse();
        $response->headers->set('Content-Type', 'text/csv');
        $response->headers->set('Content-Disposition', "attachment; filename=\"{$filename}.csv\"");

        $response->setCallback(function() use ($data, $selectedMonth) {
            $output = fopen('php://output', 'w');
            
            // Add BOM for UTF-8
            fwrite($output, "\xEF\xBB\xBF");
            
            // Write header
            fputcsv($output, [
                'Report Period',
                'Employee Code',
                'Status',
                'Total Working Days',
                'Days Submitted',
                'Days Verified',
                'Days Pending',
                'Days Not Submitted',
                'Submission Percentage',
                'Verification Percentage',
                'Previous Month Issues',
                'Previous Month Not Submitted',
                'Previous Month Not Verified'
            ]);
            
            foreach ($data as $row) {
                $previousMonthSummary = '';
                $prevNotSubmitted = 0;
                $prevNotVerified = 0;
                
                if ($row['previousMonthIssues']) {
                    $issues = $row['previousMonthIssues'];
                    $previousMonthSummary = $issues['previousMonthName'] ?? '';
                    $prevNotSubmitted = $issues['notSubmittedDays'] ?? 0;
                    $prevNotVerified = $issues['notVerifiedDays'] ?? 0;
                }
                
                $status = 'Non-Compliant';
                if ($row['verificationPercentage'] == 100) {
                    $status = 'Compliant';
                } elseif ($row['submissionPercentage'] == 100) {
                    $status = 'Pending Verification';
                }
                
                fputcsv($output, [
                    $selectedMonth->format('F Y'),
                    $row['employee']->getEmployeeCode(),
                    $status,
                    $row['totalWorkingDays'],
                    $row['daysSubmitted'] + $row['daysVerified'],
                    $row['daysVerified'],
                    $row['daysNonVerified'],
                    $row['totalWorkingDays'] - ($row['daysSubmitted'] + $row['daysVerified']),
                    round($row['submissionPercentage'], 2) . '%',
                    round($row['verificationPercentage'], 2) . '%',
                    $previousMonthSummary,
                    $prevNotSubmitted,
                    $prevNotVerified
                ]);
            }
            
            fclose($output);
        });

        return $response;
    }

    private function exportToExcel(array $data, DateTimeImmutable $selectedMonth, string $filename): Response
    {
        // Generate HTML table that Excel can open directly
        $html = $this->generateExcelHtml($data, $selectedMonth);

        $response = new Response($html);
        $response->headers->set('Content-Type', 'application/vnd.ms-excel');
        $response->headers->set('Content-Disposition', "attachment; filename=\"{$filename}.xls\"");
        $response->headers->set('Cache-Control', 'max-age=0');
        
        return $response;
    }

private function exportToPdf(array $data, DateTimeImmutable $selectedMonth, string $filename): Response
{
    // Generate HTML
    $html = $this->generatePdfHtml($data, $selectedMonth);

    // Configure Dompdf
    $options = new Options();
    $options->set('isRemoteEnabled', true);
    $options->set('isHtml5ParserEnabled', true);
    
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->render();

    // Create the response
    $response = new Response($dompdf->output());
    $response->headers->set('Content-Type', 'application/pdf');
    $response->headers->set('Content-Disposition', 'attachment; filename="' . $filename . '.pdf"');
    
    return $response;
}

    private function generateExcelHtml(array $data, DateTimeImmutable $selectedMonth): string
    {
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>CRA Compliance Report - ' . $selectedMonth->format('F Y') . '</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .header { text-align: center; margin-bottom: 30px; }
        .header h1 { color: #2d3748; margin: 0; font-size: 24px; }
        .header p { color: #718096; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
        th, td { border: 1px solid #e2e8f0; padding: 8px; text-align: left; }
        th { background-color: #f8fafc; font-weight: bold; color: #4a5568; }
        .compliant { color: #38a169; font-weight: bold; }
        .pending { color: #dd6b20; font-weight: bold; }
        .non-compliant { color: #e53e3e; font-weight: bold; }
        .summary { margin-top: 30px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>CRA Compliance Report</h1>
        <p>Reporting Period: ' . $selectedMonth->format('F Y') . '</p>
        <p>Generated on: ' . (new DateTimeImmutable())->format('Y-m-d H:i:s') . '</p>
    </div>
    
    <table>
        <thead>
            <tr>
                <th>Employee Code</th>
                <th>Status</th>
                <th>Total Working Days</th>
                <th>Days Submitted</th>
                <th>Days Verified</th>
                <th>Days Pending</th>
                <th>Days Not Submitted</th>
                <th>Submission %</th>
                <th>Verification %</th>
                <th>Previous Month Issues</th>
            </tr>
        </thead>
        <tbody>';

        foreach ($data as $row) {
            $status = 'Non-Compliant';
            $statusClass = 'non-compliant';
            if ($row['verificationPercentage'] == 100) {
                $status = 'Compliant';
                $statusClass = 'compliant';
            } elseif ($row['submissionPercentage'] == 100) {
                $status = 'Pending Verification';
                $statusClass = 'pending';
            }

            $previousMonthSummary = 'No issues';
            if ($row['previousMonthIssues']) {
                $issues = $row['previousMonthIssues'];
                $notSubmitted = $issues['notSubmittedDays'] ?? 0;
                $notVerified = $issues['notVerifiedDays'] ?? 0;
                $monthName = $issues['previousMonthName'] ?? '';
                $previousMonthSummary = "{$monthName}: {$notSubmitted} not submitted, {$notVerified} not verified";
            }

            $html .= '<tr>
                <td>' . htmlspecialchars($row['employee']->getEmployeeCode()) . '</td>
                <td class="' . $statusClass . '">' . $status . '</td>
                <td>' . $row['totalWorkingDays'] . '</td>
                <td>' . ($row['daysSubmitted'] + $row['daysVerified']) . '</td>
                <td>' . $row['daysVerified'] . '</td>
                <td>' . $row['daysNonVerified'] . '</td>
                <td>' . ($row['totalWorkingDays'] - ($row['daysSubmitted'] + $row['daysVerified'])) . '</td>
                <td>' . round($row['submissionPercentage'], 2) . '%</td>
                <td>' . round($row['verificationPercentage'], 2) . '%</td>
                <td>' . htmlspecialchars($previousMonthSummary) . '</td>
            </tr>';
        }

        $html .= '</tbody>
    </table>
    
    <div class="summary">
        <h3>Summary</h3>
        <p>Total Employees: ' . count($data) . '</p>
        <p>Report generated automatically by CRA Compliance System</p>
    </div>
</body>
</html>';

        return $html;
    }

    private function generatePdfHtml(array $data, DateTimeImmutable $selectedMonth): string
    {
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>CRA Compliance Report - ' . $selectedMonth->format('F Y') . '</title>
    <style>
        @media print {
            body { margin: 0; font-size: 12px; }
            .no-print { display: none; }
        }
        
        body { 
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif; 
            margin: 20px; 
            line-height: 1.4;
            color: #333;
        }
        
        .header { 
            text-align: center; 
            margin-bottom: 30px; 
            padding: 20px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 10px;
        }
        
        .header h1 { 
            margin: 0; 
            font-size: 28px; 
            font-weight: 600;
        }
        
        .header p { 
            margin: 10px 0; 
            opacity: 0.9;
            font-size: 16px;
        }
        
        .print-btn {
            background: #4CAF50;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            margin: 20px 0;
        }
        
        .print-btn:hover {
            background: #45a049;
        }
        
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin: 20px 0; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-radius: 10px;
            overflow: hidden;
        }
        
        th, td { 
            border: 1px solid #e2e8f0; 
            padding: 12px 8px; 
            text-align: left; 
            vertical-align: middle;
        }
        
        th { 
            background: linear-gradient(135deg, #f8fafc, #e2e8f0);
            font-weight: bold; 
            color: #4a5568; 
            font-size: 14px;
        }
        
        tr:nth-child(even) {
            background-color: #f8f9fa;
        }
        
        tr:hover {
            background-color: #e8f4fd;
        }
        
        .compliant { color: #38a169; font-weight: bold; }
        .pending { color: #dd6b20; font-weight: bold; }
        .non-compliant { color: #e53e3e; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <h1>CRA Compliance Report</h1>
        <p>Reporting Period: ' . $selectedMonth->format('F Y') . '</p>
        <p>Generated on: ' . (new DateTimeImmutable())->format('Y-m-d H:i:s') . '</p>
    </div>    
    <table>
        <thead>
            <tr>
                <th>Employee Code</th>
                <th>Status</th>
                <th>Total Working Days</th>
                <th>Days Submitted</th>
                <th>Days Verified</th>
                <th>Days Pending</th>
                <th>Days Not Submitted</th>
                <th>Submission %</th>
                <th>Verification %</th>
                <th>Previous Month Issues</th>
            </tr>
        </thead>
        <tbody>';

        foreach ($data as $row) {
            $status = 'Non-Compliant';
            $statusClass = 'non-compliant';
            if ($row['verificationPercentage'] == 100) {
                $status = 'Compliant';
                $statusClass = 'compliant';
            } elseif ($row['submissionPercentage'] == 100) {
                $status = 'Pending Verification';
                $statusClass = 'pending';
            }

            $previousMonthSummary = 'No issues';
            if ($row['previousMonthIssues']) {
                $issues = $row['previousMonthIssues'];
                $notSubmitted = $issues['notSubmittedDays'] ?? 0;
                $notVerified = $issues['notVerifiedDays'] ?? 0;
                $monthName = $issues['previousMonthName'] ?? '';
                $previousMonthSummary = "{$monthName}: {$notSubmitted} not submitted, {$notVerified} not verified";
            }

            $html .= '<tr>
                <td>' . htmlspecialchars($row['employee']->getEmployeeCode()) . '</td>
                <td class="' . $statusClass . '">' . $status . '</td>
                <td>' . $row['totalWorkingDays'] . '</td>
                <td>' . ($row['daysSubmitted'] + $row['daysVerified']) . '</td>
                <td>' . $row['daysVerified'] . '</td>
                <td>' . $row['daysNonVerified'] . '</td>
                <td>' . ($row['totalWorkingDays'] - ($row['daysSubmitted'] + $row['daysVerified'])) . '</td>
                <td>' . round($row['submissionPercentage'], 2) . '%</td>
                <td>' . round($row['verificationPercentage'], 2) . '%</td>
                <td>' . htmlspecialchars($previousMonthSummary) . '</td>
            </tr>';
        }

        $html .= '</tbody>
    </table>
    
    <div class="summary">
        <h3>Summary</h3>
        <p>Total Employees: ' . count($data) . '</p>
        <p>Report generated automatically by CRA Compliance System</p>
    </div>
</body>
</html>';

        return $html;
    }

    private function exportToJson(array $data, DateTimeImmutable $selectedMonth, string $filename): Response
    {
        $exportData = [
            'reportMetadata' => [
                'period' => $selectedMonth->format('F Y'),
                'generatedAt' => (new DateTimeImmutable())->format('Y-m-d H:i:s'),
                'totalEmployees' => count($data)
            ],
            'employees' => []
        ];

        foreach ($data as $row) {
            $status = 'non-compliant';
            if ($row['verificationPercentage'] == 100) {
                $status = 'compliant';
            } elseif ($row['submissionPercentage'] == 100) {
                $status = 'pending-verification';
            }

            $previousMonthIssues = null;
            if ($row['previousMonthIssues']) {
                $issues = $row['previousMonthIssues'];
                $previousMonthIssues = [
                    'month' => $issues['previousMonthName'] ?? null,
                    'notSubmittedDays' => $issues['notSubmittedDays'] ?? 0,
                    'notVerifiedDays' => $issues['notVerifiedDays'] ?? 0,
                    'totalIssues' => count($issues['issues'] ?? [])
                ];
            }

            $exportData['employees'][] = [
                'employeeCode' => $row['employee']->getEmployeeCode(),
                'status' => $status,
                'workingDays' => [
                    'total' => $row['totalWorkingDays'],
                    'submitted' => $row['daysSubmitted'] + $row['daysVerified'],
                    'verified' => $row['daysVerified'],
                    'pending' => $row['daysNonVerified'],
                    'notSubmitted' => $row['totalWorkingDays'] - ($row['daysSubmitted'] + $row['daysVerified'])
                ],
                'percentages' => [
                    'submission' => round($row['submissionPercentage'], 2),
                    'verification' => round($row['verificationPercentage'], 2)
                ],
                'previousMonthIssues' => $previousMonthIssues
            ];
        }

        $response = new Response(json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $response->headers->set('Content-Type', 'application/json');
        $response->headers->set('Content-Disposition', "attachment; filename=\"{$filename}.json\"");
        
        return $response;
    }

    #[Route('/cra/daily-details/{employeeId}/{month}', name: 'app_cra_daily_details')]
    public function dailyDetails(int $employeeId, string $month, Request $request): Response
    {
        $employee = $this->craComplianceService->getEmployeeRepository()->find($employeeId);
        if (!$employee) {
            throw $this->createNotFoundException('Employee not found.');
        }

        try {
            $selectedMonth = DateTimeImmutable::createFromFormat('Y-m', $month);
            if (!$selectedMonth) {
                throw new \Exception("Invalid month format.");
            }
        } catch (\Exception $e) {
            $this->addFlash('error', 'Invalid month format for daily details.');
            return $this->redirectToRoute('app_cra_dashboard');
        }

        $dailyEntries = $this->craComplianceService->getDailyCRAEntries($employee, $selectedMonth);
        $monthlyCompliance = $this->craComplianceService->getEmployeeMonthlyCompliance($employee, $selectedMonth);

        // Check for previous month issues for this specific employee
        $previousMonthIssues = $this->craComplianceService->checkPreviousMonthComplianceIssues($employee, $selectedMonth);

        return $this->render('back/daily_details.html.twig', [
            'employee' => $employee,
            'selectedMonth' => $selectedMonth,
            'dailyEntries' => $dailyEntries,
            'monthlyCompliance' => $monthlyCompliance,
            'previousMonthIssues' => $previousMonthIssues,
        ]);
    }

    #[Route('/cra/gamification', name: 'app_cra_gamification')]
    public function gamification(Request $request): Response
    {
        $selectedYear = (int) $request->query->get('year', (new DateTimeImmutable())->format('Y'));
        $selectedMonthStr = $request->query->get('month', (new DateTimeImmutable())->format('Y-m'));

        try {
            $selectedMonth = DateTimeImmutable::createFromFormat('Y-m', $selectedMonthStr);
            if (!$selectedMonth) {
                throw new \Exception("Invalid month format.");
            }
        } catch (\Exception $e) {
            $this->addFlash('error', 'Invalid month selected for gamification. Displaying current month.');
            $selectedMonth = new DateTimeImmutable();
        }

        $monthlyBestInClass = $this->craGamificationService->getMonthlyBestInClass($selectedMonth);
        $yearlyRanking = $this->craGamificationService->getYearlyRanking($selectedYear);

        // Generate years for dropdown
        $years = [];
        $currentYear = (int)(new DateTimeImmutable())->format('Y');
        for ($i = 0; $i < 5; $i++) { // Last 5 years
            $years[] = $currentYear - $i;
        }
        rsort($years);

        // Generate months for dropdown
        $months = [];
        $tempMonth = new DateTimeImmutable();
        for ($i = 0; $i < 12; $i++) {
            $month = $tempMonth->modify("-$i month");
            $months[] = [
                'value' => $month->format('Y-m'),
                'label' => $month->format('F Y'),
            ];
        }
        usort($months, function($a, $b) {
            return strtotime($a['value']) - strtotime($b['value']);
        });

        return $this->render('back/gamification_dashboard.html.twig', [
            'monthlyBestInClass' => $monthlyBestInClass,
            'yearlyRanking' => $yearlyRanking,
            'selectedYear' => $selectedYear,
            'selectedMonth' => $selectedMonth->format('Y-m'),
            'years' => $years,
            'months' => $months,
        ]);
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