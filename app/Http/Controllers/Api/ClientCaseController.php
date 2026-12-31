<?php

namespace App\Http\Controllers\Api;

use App\Classes\Api\ClientCaseCls;
use App\General\General;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ClientCaseController extends Controller
{
    protected $clientCaseCls;

    public function __construct(ClientCaseCls $clientCaseCls)
    {
        $this->clientCaseCls = $clientCaseCls;
    }

    public function store(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->clientCaseCls->CreateCase($postData);

        return get_response($request, $data);
    }

    public function index(Request $request)
    {
        $search = $request->query('search');
        $rating = $request->query('rating');
        $clientId = $request->query('client_id');

        $date = $request->query('date');
        if ($date === 'null' || $date === 'undefined') {
            $date = null;
        }

        $filters = [
            'date' => $date,
            'rating_from' => $request->query('rating_from') ?? $request->query('from_rating') ?? $request->query('min_rating'),
            'rating_to' => $request->query('rating_to') ?? $request->query('to_rating') ?? $request->query('max_rating'),
            'from_date' => $request->query('from_date') ?? $request->query('date_from') ?? $request->query('start_date'),
            'to_date' => $request->query('to_date') ?? $request->query('date_to') ?? $request->query('end_date'),
        ];

        if ($filters['from_date'] === 'null' || $filters['from_date'] === 'undefined') {
            $filters['from_date'] = null;
        }
        if ($filters['to_date'] === 'null' || $filters['to_date'] === 'undefined') {
            $filters['to_date'] = null;
        }

        $data = $this->clientCaseCls->GetCases($search, $rating, $clientId, $filters);

        return get_response($request, $data);
    }

    public function clients(Request $request)
    {
        $search = $request->query('search');
        $date = $request->query('date');
        $data = $this->clientCaseCls->GetClientsDropdown($search, $date);

        return get_response($request, $data);
    }

    public function getClientsList(Request $request)
    {
        $search = $request->query('search');
        $perPage = (int) ($request->query('per_page', 10));

        $date = $request->query('date');
        if ($date === 'null' || $date === 'undefined') {
            $date = null;
        }

        $filters = [
            'date' => $date,
            'from_date' => $request->query('from_date') ?? $request->query('date_from') ?? $request->query('start_date'),
            'to_date' => $request->query('to_date') ?? $request->query('date_to') ?? $request->query('end_date'),
        ];

        if ($filters['from_date'] === 'null' || $filters['from_date'] === 'undefined') {
            $filters['from_date'] = null;
        }
        if ($filters['to_date'] === 'null' || $filters['to_date'] === 'undefined') {
            $filters['to_date'] = null;
        }

        $data = $this->clientCaseCls->GetPaginatedClientsList($search, $perPage, $filters);

        return get_response($request, $data);
    }

    public function saveClient(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->clientCaseCls->SaveClient($postData);

        return get_response($request, $data);
    }

    public function deleteClient($id = null, ?Request $request = null)
    {
        $request = $request ?? request();
        $clientId = $id ?? ($request->input('client_id') ?? $request->input('id'));
        $data = $this->clientCaseCls->DeleteClient($clientId);

        return get_response($request, $data);
    }

    public function checkClientId(Request $request)
    {
        $clientId = $request->input('client_id') ?? $request->query('client_id');
        $data = $this->clientCaseCls->CheckClientId($clientId);

        return get_response($request, $data);
    }

    public function show($id, Request $request)
    {
        $data = $this->clientCaseCls->GetCaseDetails($id);

        return get_response($request, $data);
    }

    public function destroy($id, Request $request)
    {
        $data = $this->clientCaseCls->DeleteCase($id);

        return get_response($request, $data);
    }

    public function caseStudySections(Request $request)
    {
        $locale = $request->query('lang', $request->header('Accept-Language', 'en'));

        if (str_starts_with($locale, 'fr')) {
            $locale = 'fr';
        } else {
            $locale = 'en';
        }

        $businessId = $request->user()?->business_id;
        if (! $businessId) {
            $businessCode = $request->header('business_code') ?? $request->header('business-code') ?? $request->query('business_code');
            if ($businessCode) {
                $business = \App\Models\Business::where('business_code', $businessCode)
                    ->where('status', 1)
                    ->first();
                $businessId = $business?->id;
            }
        }
        $data = $this->clientCaseCls->GetCaseStudySections($locale, $businessId);

        return get_response($request, $data);
    }

    public function analyzeCase(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->clientCaseCls->AnalyzeCase($postData);

        return get_response($request, $data);
    }

    public function generatePlan(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->clientCaseCls->GeneratePlan($postData);

        return get_response($request, $data);
    }

    public function getAiJobStatus($jobId, Request $request)
    {
        $data = $this->clientCaseCls->GetAiJobStatus($jobId);

        return get_response($request, $data);
    }

    public function summarizeClientCases(Request $request)
    {
        $params = General::stripRequest($request->all());
        if ($request->isMethod('get')) {
            $params = array_merge($request->query(), $params);
        }

        // Check if user requested PDF format (e.g. ?pdf=true, ?export_pdf=1, format=pdf)
        $wantsPdf = filter_var($params['pdf'] ?? $params['export_pdf'] ?? false, FILTER_VALIDATE_BOOLEAN)
            || strtolower($params['format'] ?? '') === 'pdf'
            || strtolower($params['export'] ?? '') === 'pdf';

        if ($wantsPdf) {
            return $this->exportSummaryPdf($request);
        }

        $data = $this->clientCaseCls->SummarizeClientCases($params);

        return get_response($request, $data);
    }

    /**
     * Export the client cases strategic summary as a PDF document.
     */
    public function exportSummaryPdf(Request $request)
    {
        $user = Auth::user();
        if ($user && ! $user->canExportSummaryPdf()) {
            $resp = General::setResponse('VALIDATION_ERROR', 'Strategic client summary PDF export is available for Free Trial, Pro subscribers, and active organization accounts. Please subscribe to export PDFs.');
            $resp['code'] = 403;
            $resp['error_code'] = 'FEATURE_LOCKED';

            return get_response($request, $resp);
        }

        $params = General::stripRequest($request->all());
        if ($request->isMethod('get')) {
            $params = array_merge($request->query(), $params);
        }

        $result = $this->clientCaseCls->GetClientSummaryForExport($params);
        if (! isset($result['code']) || $result['code'] !== 200 || empty($result['data'])) {
            return get_response($request, $result);
        }

        $summaryData = $result['data']['summary'];
        $clientAlias = $result['data']['client_alias'] ?? 'Client';
        $clientId = $result['data']['client_id'] ?? null;
        $totalCases = $result['data']['total_cases'] ?? 0;

        app()->setLocale($this->resolvePdfLocale($request, is_array($summaryData) ? $summaryData : []));

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.client-summary', [
            'summary' => $summaryData,
            'clientAlias' => $clientAlias,
            'clientId' => $clientId,
            'totalCases' => $totalCases,
            'generatedAt' => now(),
        ])->setOption('isRemoteEnabled', false);

        $cleanAlias = preg_replace('/[^A-Za-z0-9_\-]/', '_', $clientAlias);
        $fileName = 'Client_Summary_'.$cleanAlias.'.pdf';

        // If direct file download requested (?download=1 or ?download=true)
        $isDownload = filter_var($params['download'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($isDownload) {
            return $pdf->download($fileName);
        }

        $pdfContent = $pdf->output();
        $base64Pdf = base64_encode($pdfContent);

        $apiResponse = General::setResponse('SUCCESS', 'Client summary PDF generated successfully.');
        $apiResponse['data'] = [
            'client_id' => $clientId,
            'client_alias' => $clientAlias,
            'file_name' => $fileName,
            'pdf_base64' => $base64Pdf,
            'summary' => $summaryData,
        ];

        return get_response($request, $apiResponse);
    }

    /**
     * Export the generated AI plan as a PDF document.
     */
    public function exportPlan($id, Request $request)
    {
        $response = $this->clientCaseCls->GetCasePlanForExport($id);

        if (! isset($response['code']) || $response['code'] !== 200 || ! isset($response['data'])) {
            return get_response($request, $response);
        }

        $case = $response['data'];

        $user = Auth::user();
        // if ($user && ! $user->canExportCasePdf($case)) {
        //     $resp = General::setResponse('VALIDATION_ERROR', 'PDF export is not available on the free tier. Please upgrade to Negomaster Pro or purchase a Single Analysis to export your negotiation plan.');
        //     $resp['code'] = 403;
        //     $resp['error_code'] = 'FEATURE_LOCKED';
        //     return get_response($request, $resp);
        // }

        $plan = $case->action_plan;

        if (is_string($plan)) {
            $plan = json_decode($plan, true);
        }

        if (! is_array($plan)) {
            $plan = [];
        }

        $caseDetails = $case->case_details;
        if (is_string($caseDetails)) {
            $decodedCaseDetails = json_decode($caseDetails, true);
            $caseDetails = is_array($decodedCaseDetails) ? $decodedCaseDetails : [];
        }

        if (! is_array($caseDetails)) {
            $caseDetails = [];
        }

        app()->setLocale($this->resolvePdfLocale($request, $plan));

        $caseImages = array_merge(
            $this->extractCaseImages($caseDetails, __('pdf.case_details')),
            $this->extractCaseImages($plan, __('pdf.action_plan'))
        );
        $caseImages = $this->dedupeCaseImages($caseImages);

        // Clean up image URLs/references from the text of case details and action plan
        $caseDetails = $this->cleanImageReferences($caseDetails);
        $plan = $this->cleanImageReferences($plan);
        $case->case_details = $caseDetails;
        if ($case->context_overview) {
            $case->context_overview = $this->cleanImageReferences($case->context_overview);
        }

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.action-plan', [
            'case' => $case,
            'plan' => $plan,
            'caseImages' => $caseImages,
        ])->setOption('isRemoteEnabled', false);

        $pdfContent = $pdf->output();
        $base64Pdf = base64_encode($pdfContent);

        $apiResponse = \App\General\General::setResponse('SUCCESS', 'PDF generated successfully.');
        $apiResponse['data'] = [
            'pdf_base64' => $base64Pdf,
            'file_name' => 'Action_Plan_'.($case->client_alias ?? 'Case').'.pdf',
        ];

        return get_response($request, $apiResponse);
    }

    /**
     * Resolve the PDF language: stored generation language, then detected content language, then request language.
     *
     * @param  array<string, mixed>  $content
     */
    private function resolvePdfLocale(Request $request, array $content): string
    {
        $locale = $content['lang']
            ?? $this->detectContentLocale($content)
            ?? $request->input('lang', $request->header('Accept-Language', 'en'));

        return str_starts_with(strtolower((string) $locale), 'fr') ? 'fr' : 'en';
    }

    /**
     * Guess whether generated content is French or English by counting common stop words.
     *
     * @param  array<string, mixed>  $content
     */
    private function detectContentLocale(array $content): ?string
    {
        $text = collect(\Illuminate\Support\Arr::flatten($content))
            ->filter(fn ($value) => is_string($value) && ! preg_match('/^(data:|https?:\/\/)/i', $value))
            ->implode(' ');
        $text = mb_strtolower(mb_substr($text, 0, 5000));

        $frenchHits = preg_match_all('/\b(le|la|les|des|du|une|est|et|pour|avec|dans|que|qui|sur|aux|pas|vous|nous)\b/u', $text);
        $englishHits = preg_match_all('/\b(the|and|is|for|with|to|of|that|are|be|this|not|which|you|your|will)\b/u', $text);

        if ($frenchHits + $englishHits < 5) {
            return null;
        }

        return $frenchHits > $englishHits ? 'fr' : 'en';
    }

    /**
     * Recursively extract image URLs from a payload.
     */
    private function extractCaseImages(mixed $value, string $fieldName = '', bool $forceImageGroup = false): array
    {
        $images = [];
        $seen = [];

        $walk = function (mixed $node, string $label, bool $imageGroup) use (&$walk, &$images, &$seen): void {
            if (is_string($node)) {
                // If it is directly an image source
                if ($this->isImageSource($node, $imageGroup)) {
                    $src = $this->normalizeImageSource($node);
                    if ($src && ! isset($seen[$src]) && ! $this->isCoverOrPageOneImage($src)) {
                        $seen[$src] = true;
                        $images[] = [
                            'label' => $label !== '' ? $label : 'Image',
                            'src' => $src,
                        ];
                    }

                    return;
                }

                // If not, scan for embedded image URLs in the string (e.g. Image: http://... or Images: http://...)
                if (preg_match_all('/(https?:\/\/[^\s\)\],"\';<]+?\.(?:png|jpe?g|gif|webp|bmp|svg)(?:\?.*)?)/i', $node, $matches)) {
                    foreach ($matches[1] as $embeddedUrl) {
                        $src = $this->normalizeImageSource($embeddedUrl);
                        if ($src && ! isset($seen[$src]) && ! $this->isCoverOrPageOneImage($src)) {
                            $seen[$src] = true;
                            $images[] = [
                                'label' => $label !== '' ? $label : 'Image',
                                'src' => $src,
                            ];
                        }
                    }
                }

                return;
            }

            if (! is_array($node)) {
                return;
            }

            $isList = array_is_list($node);
            foreach ($node as $key => $child) {
                $childLabel = $label;
                if ($isList) {
                    $childLabel = trim($label.' '.((int) $key + 1));
                } else {
                    $prettyKey = $this->humanizeFieldName((string) $key);
                    $childLabel = $label !== '' ? ($label.' - '.$prettyKey) : $prettyKey;
                }

                $childImageGroup = $imageGroup || $this->isImageFieldName((string) $key);
                $walk($child, $childLabel, $childImageGroup);
            }
        };

        $initialLabel = $this->humanizeFieldName($fieldName);
        $walk($value, $initialLabel, $forceImageGroup || $this->isImageFieldName($fieldName));

        return $images;
    }

    private function isImageFieldName(string $fieldName): bool
    {
        return (bool) preg_match('/(?:image|images|img|photo|photos|picture|pictures|screenshot|screenshots|attachment|attachments|url|urls)/i', $fieldName);
    }

    private function isImageSource(string $value, bool $forceImageGroup = false): bool
    {
        if (preg_match('/^data:image\//i', $value)) {
            return true;
        }

        if ($forceImageGroup) {
            return true;
        }

        if (! preg_match('/^(https?:\/\/|\/|storage\/|[A-Za-z]:\\\\)/i', $value)) {
            return false;
        }

        return (bool) preg_match('/\.(?:png|jpe?g|gif|webp|bmp|svg)(?:\?.*)?$/i', $value);
    }

    private function normalizeImageSource(string $value): string
    {
        if (preg_match('/^data:image\/(?:png|jpe?g|gif|webp);base64,[A-Za-z0-9+\/=\r\n]+$/i', $value)) {
            return $value;
        }

        if (preg_match('/^data:/i', $value)) {
            return '';
        }

        $publicBase = realpath(storage_path('app/public'));
        $assetsBase = realpath(public_path('assets'));

        $resolveLocalSafe = function (string $relativePath) use ($publicBase, $assetsBase): ?string {
            $cleanPath = ltrim(str_replace('\\', '/', $relativePath), '/');
            if ($cleanPath === '' || str_contains($cleanPath, '..')) {
                return null;
            }

            if (str_starts_with($cleanPath, 'storage/') && $publicBase) {
                $candidate = realpath(storage_path('app/public/'.substr($cleanPath, 8)));
                if ($candidate && str_starts_with($candidate, $publicBase.DIRECTORY_SEPARATOR) && is_file($candidate)) {
                    return $candidate;
                }
            }

            if (str_starts_with($cleanPath, 'assets/') && $assetsBase) {
                $candidate = realpath(public_path($cleanPath));
                if ($candidate && str_starts_with($candidate, $assetsBase.DIRECTORY_SEPARATOR) && is_file($candidate)) {
                    return $candidate;
                }
            }

            return null;
        };

        $parsedPath = parse_url($value, PHP_URL_PATH);
        if (! preg_match('/^https?:\/\//i', $value)) {
            $localFile = $resolveLocalSafe($parsedPath ?? $value);

            return $localFile ? $this->base64EncodeImage($localFile) : '';
        }

        $appUrl = rtrim((string) config('app.url'), '/');
        if ($appUrl && str_starts_with($value, $appUrl.'/')) {
            $relativeUrl = substr($value, strlen($appUrl));
            $localFile = $resolveLocalSafe((string) (parse_url($relativeUrl, PHP_URL_PATH) ?? $relativeUrl));
            if ($localFile) {
                return $this->base64EncodeImage($localFile);
            }
        }

        // Only permit external fetches from the explicitly configured AI image base URL or app host (no SSRF)
        $parts = parse_url($value);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';

        $allowedHosts = array_filter([
            strtolower((string) parse_url((string) config('services.pdf_service.image_base_url'), PHP_URL_HOST)),
            strtolower((string) parse_url((string) config('services.pdf_service.base_url'), PHP_URL_HOST)),
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
        ]);

        if (! in_array($host, $allowedHosts, true) || ! str_contains($path, '/images/')) {
            return '';
        }

        $resolvedIps = @gethostbynamel($host) ?: [];
        $internalDockerHosts = ['pdf-service', 'banking-pdf-service'];
        if (! in_array($host, $internalDockerHosts, true)) {
            if ($scheme !== 'https' && app()->isProduction()) {
                return '';
            }
            foreach ($resolvedIps as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return '';
                }
            }
        }

        try {
            $ctx = stream_context_create([
                'ssl' => [
                    'verify_peer' => true,
                    'verify_peer_name' => true,
                ],
                'http' => [
                    'timeout' => 5,
                    'follow_location' => 0,
                    'header' => "User-Agent: NegoMasterPDF/1.0\r\n",
                ],
            ]);
            $data = @file_get_contents($value, false, $ctx);
            if ($data !== false) {
                $compressed = $this->compressImage($data);
                if ($compressed !== null) {
                    return 'data:image/jpeg;base64,'.base64_encode($compressed);
                }

                $type = 'png';
                if (preg_match('/\.(jpe?g|gif|webp|bmp)/i', $value, $matches)) {
                    $type = strtolower($matches[1]);
                    if ($type === 'jpg') {
                        $type = 'jpeg';
                    }
                }

                return 'data:image/'.$type.';base64,'.base64_encode($data);
            }
        } catch (\Exception $e) {
            // Ignore remote fetch failure
        }

        return '';
    }

    private function base64EncodeImage(string $path): string
    {
        try {
            $data = file_get_contents($path);
            if ($data !== false) {
                $compressed = $this->compressImage($data);
                if ($compressed !== null) {
                    return 'data:image/jpeg;base64,'.base64_encode($compressed);
                }

                $type = pathinfo($path, PATHINFO_EXTENSION);
                if (strtolower($type) === 'jpg') {
                    $type = 'jpeg';
                }

                return 'data:image/'.strtolower($type).';base64,'.base64_encode($data);
            }
        } catch (\Exception $e) {
            // Fallback
        }

        return url(str_replace(public_path(), '', $path));
    }

    /**
     * Compress and downscale an image to reduce PDF file size and API payload size.
     */
    private function compressImage(string $imageData): ?string
    {
        try {
            if (! extension_loaded('gd') && ! function_exists('imagecreatefromstring')) {
                return null;
            }

            $image = @imagecreatefromstring($imageData);
            if (! $image) {
                return null;
            }

            $width = imagesx($image);
            $height = imagesy($image);

            // Maximum target width (perfect for the 260px wide display container in the PDF)
            $maxWidth = 500;
            if ($width > $maxWidth) {
                $newWidth = $maxWidth;
                $newHeight = (int) ($height * ($maxWidth / $width));
            } else {
                $newWidth = $width;
                $newHeight = $height;
            }

            $resizedImage = imagecreatetruecolor($newWidth, $newHeight);

            // Fill background with white (handles transparency conversion to JPEG beautifully)
            $white = imagecolorallocate($resizedImage, 255, 255, 255);
            imagefill($resizedImage, 0, 0, $white);

            imagecopyresampled($resizedImage, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

            ob_start();
            imagejpeg($resizedImage, null, 70); // Output as JPEG with 70% quality (excellent ratio)
            $compressedData = ob_get_clean();

            imagedestroy($resizedImage);
            imagedestroy($image);

            return $compressedData;
        } catch (\Exception $e) {
            return null;
        }
    }

    private function humanizeFieldName(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        $value = str_replace(['_', '-'], ' ', $value);

        return ucwords($value);
    }

    private function dedupeCaseImages(array $images): array
    {
        $seen = [];
        $result = [];

        foreach ($images as $image) {
            $src = $image['src'] ?? null;
            if (! $src || isset($seen[$src])) {
                continue;
            }

            $seen[$src] = true;
            $result[] = $image;
        }

        return $result;
    }

    /**
     * Recursively clean image URL references from case details or action plan text.
     */
    private function cleanImageReferences(mixed $value): mixed
    {
        if (is_string($value)) {
            // Remove: (Image: http://...) or (Images: http://...)
            $value = preg_replace('/\s*\(Images?:\s*https?:\/\/[^\s\)]+?\.(?:png|jpe?g|gif|webp|bmp|svg)(?:\?.*)?\)/i', '', $value);

            // Remove: [Images: http://...] or [Image: http://...]
            $value = preg_replace('/\s*\[Images?:\s*https?:\/\/[^\s\]]+?\.(?:png|jpe?g|gif|webp|bmp|svg)(?:\?.*)?\]/i', '', $value);

            // Clean up: | Images: http://... inside [Source Page: 1 | Images: http://...]
            $value = preg_replace('/\s*\|\s*Images?:\s*https?:\/\/[^\s\]]+?\.(?:png|jpe?g|gif|webp|bmp|svg)(?:\?.*)?/i', '', $value);

            // Clean up: (Image: None) or [Images: None] or | Images: None
            $value = preg_replace('/\s*\(Images?:\s*None\)/i', '', $value);
            $value = preg_replace('/\s*\[Images?:\s*None\]/i', '', $value);
            $value = preg_replace('/\s*\|\s*Images?:\s*None/i', '', $value);

            // Clean up fake cover/page 1 citations: e.g. [Page: 1] or (Page: 1) or [Source Page: 1]
            $value = preg_replace('/\s*\[(?:Source\s+)?Page:\s*[12]\]/i', '', $value);
            $value = preg_replace('/\s*\((?:Source\s+)?Page:\s*[12]\)/i', '', $value);

            return trim($value);
        }

        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $value[$key] = $this->cleanImageReferences($child);
            }
        }

        return $value;
    }

    private function isCoverOrPageOneImage(string $url): bool
    {
        $lower = strtolower($url);

        return str_contains($lower, 'page_1_')
            || str_contains($lower, 'page_2_')
            || str_contains($lower, 'page_1.')
            || str_contains($lower, 'page_2.')
            || str_contains($lower, 'cover')
            || str_contains($lower, 'snapshot');
    }

    public function ratePlan(Request $request)
    {
        $postData = General::stripRequest($request->all());
        $data = $this->clientCaseCls->RatePlan($postData);

        return get_response($request, $data);
    }
}
