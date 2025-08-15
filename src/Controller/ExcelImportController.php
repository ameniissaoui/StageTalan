<?php

namespace App\Controller;

use App\Service\ExcelImportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\JsonResponse;

class ExcelImportController extends AbstractController
{
    private ExcelImportService $excelImportService;

    public function __construct(ExcelImportService $excelImportService)
    {
        $this->excelImportService = $excelImportService;
    }

    #[Route('/admin/excel/import', name: 'excel_import_form', methods: ['GET'])]
    public function importForm(): Response
    {
        return $this->render('back/excel_import.html.twig');
    }

    #[Route('/admin/excel/import', name: 'excel_import_process', methods: ['POST'])]
    public function processImport(Request $request): Response
    {
        /** @var UploadedFile $uploadedFile */
        $uploadedFile = $request->files->get('excel_file');
        
        if (!$uploadedFile) {
            $this->addFlash('error', 'Please select an Excel file to upload.');
            return $this->redirectToRoute('excel_import_form');
        }

        // Validate file type
        $allowedMimeTypes = [
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-excel.sheet.macroEnabled.12'
        ];

        if (!in_array($uploadedFile->getMimeType(), $allowedMimeTypes)) {
            $this->addFlash('error', 'Please upload a valid Excel file (.xls or .xlsx).');
            return $this->redirectToRoute('excel_import_form');
        }

        try {
            // Move uploaded file to a temporary location
            $uploadsDirectory = $this->getParameter('kernel.project_dir') . '/var/uploads';
            if (!is_dir($uploadsDirectory)) {
                mkdir($uploadsDirectory, 0755, true);
            }
            
            $filename = uniqid() . '.' . $uploadedFile->guessExtension();
            $uploadedFile->move($uploadsDirectory, $filename);
            $filePath = $uploadsDirectory . '/' . $filename;

            // Validate the Excel file structure
            $validation = $this->excelImportService->validateExcelFile($filePath);
            
            if (!$validation['valid']) {
                $this->addFlash('error', 'Excel file validation failed: ' . implode(', ', $validation['errors']));
                unlink($filePath);
                return $this->redirectToRoute('excel_import_form');
            }

            if (!empty($validation['warnings'])) {
                foreach ($validation['warnings'] as $warning) {
                    $this->addFlash('warning', $warning);
                }
            }

            // Process the import
            $stats = $this->excelImportService->importEmployeeData($filePath);

            // Clean up the uploaded file
            unlink($filePath);

            // Show results
            $this->addFlash('success', sprintf(
                'Import completed successfully! Processed %d employees, created %d monthly records, updated %d records.',
                $stats['employees_processed'],
                $stats['monthly_records_created'],
                $stats['monthly_records_updated']
            ));

            if (!empty($stats['errors'])) {
                foreach ($stats['errors'] as $error) {
                    $this->addFlash('warning', $error);
                }
            }

            return $this->redirectToRoute('employee_data_table'); 

        } catch (\Exception $e) {
            $this->addFlash('error', 'An error occurred during import: ' . $e->getMessage());
            
            // Clean up file if it exists
            if (isset($filePath) && file_exists($filePath)) {
                unlink($filePath);
            }
            
            return $this->redirectToRoute('excel_import_form');
        }
    }

    #[Route('/api/excel/validate', name: 'excel_validate_api', methods: ['POST'])]
    public function validateExcelApi(Request $request): JsonResponse
    {
        /** @var UploadedFile $uploadedFile */
        $uploadedFile = $request->files->get('excel_file');
        
        if (!$uploadedFile) {
            return new JsonResponse(['valid' => false, 'error' => 'No file uploaded'], 400);
        }

        try {
            $uploadsDirectory = $this->getParameter('kernel.project_dir') . '/var/uploads';
            if (!is_dir($uploadsDirectory)) {
                mkdir($uploadsDirectory, 0755, true);
            }
            
            $filename = uniqid() . '.' . $uploadedFile->guessExtension();
            $uploadedFile->move($uploadsDirectory, $filename);
            $filePath = $uploadsDirectory . '/' . $filename;

            $validation = $this->excelImportService->validateExcelFile($filePath);
            
            unlink($filePath);
            
            return new JsonResponse($validation);

        } catch (\Exception $e) {
            if (isset($filePath) && file_exists($filePath)) {
                unlink($filePath);
            }
            
            return new JsonResponse([
                'valid' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }
}