<?php

namespace App\Service;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExcelTemplateService
{
    /**
     * Generate Excel template for the new 3-column format
     */
    public function generateImportTemplate(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Project Import Template');

        // Set headers
        $headers = ['Time Period', 'Projet', 'Employee'];
        $sheet->fromArray($headers, null, 'A1');

        // Style headers
        $headerStyle = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF']
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '4472C4']
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN
                ]
            ]
        ];
        $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);

        // Add sample data
        $sampleData = [
            ['2024-01', 'COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)', 'EMP001'],
            ['2024-01', 'COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)', 'EMP002'],
            ['2024-02', 'COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)', 'EMP001'],
            ['2024-02', 'COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)', 'EMP003'],
            ['2024-01', 'Mobile App Development (202401-MOB-012345-0001)', 'EMP002'],
            ['2024-01', 'Mobile App Development (202401-MOB-012345-0001)', 'EMP004'],
            ['2024-03', 'Mobile App Development (202401-MOB-012345-0001)', 'EMP002'],
            ['2024-03', 'Database Migration Project (202403-DB-067890-0001)', 'EMP005'],
            ['Jan 2024', 'API Integration (202401-API-098765-0001)', 'EMP001'],
            ['February 2024', 'Security Audit (202402-SEC-054321-0001)', 'EMP003'],
        ];

        $sheet->fromArray($sampleData, null, 'A2');

        // Auto-size columns
        foreach (range('A', 'C') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        // Add data validation and notes
        $this->addDataValidationAndNotes($sheet);

        // Create response
        $response = new StreamedResponse();
        $response->setCallback(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="project_import_template.xlsx"');
        $response->headers->set('Cache-Control', 'max-age=0');

        return $response;
    }

    /**
     * Generate Excel template with instructions
     */
    public function generateDetailedTemplate(): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        
        // Create Instructions sheet
        $instructionsSheet = $spreadsheet->createSheet(0);
        $instructionsSheet->setTitle('Instructions');
        $this->addInstructions($instructionsSheet);

        // Create Data sheet
        $dataSheet = $spreadsheet->createSheet(1);
        $dataSheet->setTitle('Data');
        $this->addDataSheet($dataSheet);

        // Create Examples sheet
        $examplesSheet = $spreadsheet->createSheet(2);
        $examplesSheet->setTitle('Examples');
        $this->addExamplesSheet($examplesSheet);

        // Set Data sheet as active
        $spreadsheet->setActiveSheetIndex(1);

        $response = new StreamedResponse();
        $response->setCallback(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        });

        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->headers->set('Content-Disposition', 'attachment; filename="project_import_template_detailed.xlsx"');
        $response->headers->set('Cache-Control', 'max-age=0');

        return $response;
    }

    private function addInstructions($sheet): void
    {
        $instructions = [
            ['Project Import Template - Instructions'],
            [''],
            ['This template is for importing project data with the new 3-column format:'],
            ['Time Period | Projet | Employee'],
            [''],
            ['Column Descriptions:'],
            [''],
            ['1. Time Period:'],
            ['   - Format: YYYY-MM (e.g., "2024-01")'],
            ['   - Alternative formats: "Jan 2024", "January 2024", "202401"'],
            ['   - Represents the month when the employee worked on the project'],
            [''],
            ['2. Projet:'],
            ['   - Format: "Project Name (Project-Code)"'],
            ['   - Example: "COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)"'],
            ['   - The project code should be unique for each project'],
            [''],
            ['3. Employee:'],
            ['   - Employee code (must exist in the system)'],
            ['   - Example: "EMP001"'],
            [''],
            ['Important Notes:'],
            ['- Each row represents one employee assignment to a project for a specific time period'],
            ['- The same project can have multiple time periods'],
            ['- The same employee can work on multiple projects in the same time period'],
            ['- Make sure employee codes exist in the system before importing'],
            [''],
            ['Example Scenarios:'],
            ['1. Employee EMP001 works on Project A in January and March:'],
            ['   2024-01 | Project A (CODE-001) | EMP001'],
            ['   2024-03 | Project A (CODE-001) | EMP001'],
            [''],
            ['2. Project B has multiple employees in February:'],
            ['   2024-02 | Project B (CODE-002) | EMP001'],
            ['   2024-02 | Project B (CODE-002) | EMP002'],
            ['   2024-02 | Project B (CODE-002) | EMP003'],
        ];

        $sheet->fromArray($instructions, null, 'A1');

        // Style the title
        $sheet->getStyle('A1')->applyFromArray([
            'font' => [
                'bold' => true,
                'size' => 16,
                'color' => ['rgb' => '2F4F4F']
            ]
        ]);

        // Style section headers
        foreach ([6, 8, 13, 19, 23, 25] as $row) {
            $sheet->getStyle("A{$row}")->applyFromArray([
                'font' => ['bold' => true]
            ]);
        }

        $sheet->getColumnDimension('A')->setWidth(80);
    }

    private function addDataSheet($sheet): void
    {
        // Set headers
        $headers = ['Time Period', 'Projet', 'Employee'];
        $sheet->fromArray($headers, null, 'A1');

        // Style headers
        $headerStyle = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF']
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '4472C4']
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN
                ]
            ]
        ];
        $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);

        // Auto-size columns
        foreach (range('A', 'C') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $this->addDataValidationAndNotes($sheet);
    }

    private function addExamplesSheet($sheet): void
    {
        $sheet->fromArray(['Time Period', 'Projet', 'Employee'], null, 'A1');

        // Style headers
        $headerStyle = [
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF']
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '70AD47']
            ]
        ];
        $sheet->getStyle('A1:C1')->applyFromArray($headerStyle);

        // Add comprehensive examples
        $examples = [
            ['2024-01', 'COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)', 'EMP001'],
            ['2024-01', 'COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)', 'EMP002'],
            ['2024-02', 'COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)', 'EMP001'],
            ['2024-02', 'COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)', 'EMP003'],
            ['Jan 2024', 'Mobile App Development (202401-MOB-012345-0001)', 'EMP002'],
            ['January 2024', 'Mobile App Development (202401-MOB-012345-0001)', 'EMP004'],
            ['2024-03', 'Mobile App Development (202401-MOB-012345-0001)', 'EMP002'],
            ['202403', 'Database Migration Project (202403-DB-067890-0001)', 'EMP005'],
            ['Mar 2024', 'API Integration Project (202403-API-098765-0001)', 'EMP001'],
            ['March 2024', 'Security Audit Project (202403-SEC-054321-0001)', 'EMP003'],
            ['2024-04', 'Website Redesign (202404-WEB-111222-0001)', 'EMP001'],
            ['2024-04', 'Website Redesign (202404-WEB-111222-0001)', 'EMP002'],
            ['2024-04', 'Website Redesign (202404-WEB-111222-0001)', 'EMP004'],
            ['Apr 2024', 'Cloud Migration (202404-CLOUD-333444-0001)', 'EMP005'],
            ['2024-05', 'Cloud Migration (202404-CLOUD-333444-0001)', 'EMP005'],
        ];

        $sheet->fromArray($examples, null, 'A2');

        // Auto-size columns
        foreach (range('A', 'C') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
    }

    private function addDataValidationAndNotes($sheet): void
    {
        // Add comments to headers
        $sheet->getComment('A1')->getText()->createTextRun(
            "Time Period formats:\n• YYYY-MM (e.g., 2024-01)\n• Jan 2024\n• January 2024\n• YYYYMM (e.g., 202401)"
        );
        
        $sheet->getComment('B1')->getText()->createTextRun(
            "Project format:\n\"Project Name (Project-Code)\"\n\nExample:\n\"COEXYA-Audit Testing ODYCARE (202401-CDS-011545-0001)\""
        );
        
        $sheet->getComment('C1')->getText()->createTextRun(
            "Employee Code:\n• Must exist in the system\n• Examples: EMP001, EMP002, etc."
        );

        // Set column widths for better visibility
        $sheet->getColumnDimension('A')->setWidth(15);
        $sheet->getColumnDimension('B')->setWidth(50);
        $sheet->getColumnDimension('C')->setWidth(12);
    }
}