<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PdfController extends Controller
{
    /**
     * Show the PDF management page
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        // Check private storage first, fallback to active PDF service data path
        $privatePath = storage_path('app/private/books/input_pdf.pdf');
        $serviceDataPath = base_path('pdf_service/data/input_pdf.pdf');

        $pdfPath = File::exists($privatePath) ? $privatePath : $serviceDataPath;
        $pdfExists = File::exists($pdfPath);
        $pdfSize = $pdfExists ? round(File::size($pdfPath) / 1024 / 1024, 2).' MB' : 'Not found';
        $pdfModified = $pdfExists ? date('Y-m-d H:i:s', File::lastModified($pdfPath)) : 'N/A';

        $book = Book::where('is_active', true)->latest()->first();
        $documentId = $book?->document_id ?? 'Not Assigned';

        return view('admin.pdf.index', compact('pdfExists', 'pdfSize', 'pdfModified', 'documentId', 'book'));
    }

    /**
     * Upload and process a new PDF
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function upload(Request $request)
    {
        try {
            $request->validate([
                'file' => 'required|mimes:pdf|max:20480', // 20MB max
            ]);

            $file = $request->file('file');
            $fileName = 'input_pdf.pdf';

            // 1. Save to secure private storage
            $privateStorageDir = storage_path('app/private/books');
            if (! File::exists($privateStorageDir)) {
                File::makeDirectory($privateStorageDir, 0755, true);
            }

            $privatePdfPath = $privateStorageDir.DIRECTORY_SEPARATOR.$fileName;
            $file->move($privateStorageDir, $fileName);

            $fileSize = File::size($privatePdfPath);

            // 2. Update or create Book record in database
            $book = Book::where('is_active', true)->latest()->first();
            if (! $book) {
                $book = Book::create([
                    'title' => 'Banking Co-efficient Guide',
                    'document_id' => Book::generateDocumentId(),
                    'file_path' => $privatePdfPath,
                    'file_size' => $fileSize,
                    'is_active' => true,
                ]);
            } else {
                $book->file_path = $privatePdfPath;
                $book->file_size = $fileSize;
                $book->save();
            }

            // 3. Sync to Python AI microservice directory
            $aiDataPath = base_path('pdf_service/data');
            if (! File::exists($aiDataPath)) {
                File::makeDirectory($aiDataPath, 0755, true);
            }
            $aiPdfPath = $aiDataPath.DIRECTORY_SEPARATOR.$fileName;
            File::copy($privatePdfPath, $aiPdfPath);

            // 4. Run process_all.py for vector embedding index
            $pythonExe = base_path('pdf_service/venv/Scripts/python.exe');
            if (strtoupper(substr(PHP_OS, 0, 3)) !== 'WIN') {
                $pythonExe = base_path('pdf_service/venv/bin/python');
            }
            $scriptPath = base_path('pdf_service/scripts/process_all.py');

            putenv('PYTHONUTF8=1');

            $output = [];
            $returnVar = 0;
            if (File::exists($pythonExe) && File::exists($scriptPath)) {
                $command = escapeshellarg($pythonExe).' '.escapeshellarg($scriptPath).' '.escapeshellarg($aiPdfPath);
                exec($command.' 2>&1', $output, $returnVar);

                if ($returnVar !== 0) {
                    Log::error('PDF Processing Error', ['command' => $command, 'output' => $output]);
                }
            }

            // 5. Call Python service health endpoint
            $pythonServiceUrl = config('services.pdf_service.base_url', 'http://127.0.0.1:8001');
            $baseUrl = rtrim($pythonServiceUrl, '/');
            $headers = [];
            if ($secret = config('services.pdf_service.secret')) {
                $headers['X-Service-Token'] = $secret;
            }

            try {
                $response = Http::timeout(10)->withHeaders($headers)->get($baseUrl.'/health');
                $reloadSuccess = $response->successful();
                $reloadResponse = $reloadSuccess ? ['status' => 'ok'] : ['status' => 'unhealthy'];
            } catch (\Exception $reqException) {
                $reloadSuccess = false;
                $reloadResponse = ['error' => 'Service health check failed.'];
            }

            return response()->json([
                'success' => true,
                'message' => 'PDF uploaded, secured in private storage, and processed successfully',
                'document_id' => $book->document_id,
                'reloaded' => $reloadSuccess,
                'reload_details' => $reloadResponse,
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('PDF Upload Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred during upload',
            ], 500);
        }
    }
}
