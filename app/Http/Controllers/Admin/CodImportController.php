<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CodImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CodImportController extends Controller
{
    public function index(Request $request): View
    {
        $preview = $request->session()->get(CodImportService::SESSION_KEY);
        $valid = is_array($preview)
            && isset($preview['token'], $preview['expires_at'])
            && now()->timestamp <= (int) $preview['expires_at']
            && isset($preview['stored_path'])
            && Storage::disk('local')->exists((string) $preview['stored_path']);

        if (! $valid) {
            $preview = null;
            $request->session()->forget(CodImportService::SESSION_KEY);
        }

        return view('admin.cod-import.index', [
            'preview' => $preview,
        ]);
    }

    public function preview(Request $request, CodImportService $importer): View|RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);

        $file = $validated['file'];
        $storedPath = $file->store('cod-imports', 'local');
        $absolutePath = $importer->absolutePreviewPath($storedPath);

        try {
            $result = $importer->parseAndValidate($absolutePath);
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($storedPath);

            return back()->withErrors(['file' => __('cod_import.errors.unreadable_file')]);
        }

        $this->forgetPreview($request);

        $token = bin2hex(random_bytes(16));
        $preview = [
            'token' => $token,
            'stored_path' => $storedPath,
            'original_name' => $file->getClientOriginalName(),
            'expires_at' => now()->addMinutes(30)->timestamp,
            'rows' => $result['rows'],
            'errors' => $result['errors'],
            'error_count' => $result['error_count'],
            'total_rows' => $result['total_rows'],
            'headers' => $result['headers'],
        ];

        $request->session()->put(CodImportService::SESSION_KEY, $preview);

        return view('admin.cod-import.index', [
            'preview' => $preview,
        ]);
    }

    public function confirm(Request $request, CodImportService $importer): RedirectResponse
    {
        $preview = $request->session()->get(CodImportService::SESSION_KEY);

        if (! is_array($preview) || ! isset($preview['token'], $preview['stored_path'], $preview['expires_at'])) {
            return redirect()->route('admin.cod-import.index')->withErrors(['file' => __('cod_import.errors.preview_missing')]);
        }

        if (now()->timestamp > (int) $preview['expires_at']) {
            $this->forgetPreview($request);

            return redirect()->route('admin.cod-import.index')->withErrors(['file' => __('cod_import.errors.preview_expired')]);
        }

        $storedPath = (string) $preview['stored_path'];
        if (! Storage::disk('local')->exists($storedPath)) {
            $this->forgetPreview($request);

            return redirect()->route('admin.cod-import.index')->withErrors(['file' => __('cod_import.errors.preview_missing')]);
        }

        $absolutePath = $importer->absolutePreviewPath($storedPath);

        try {
            $result = $importer->parseAndValidate($absolutePath);
        } catch (\Throwable $e) {
            $this->forgetPreview($request);

            return redirect()->route('admin.cod-import.index')->withErrors(['file' => __('cod_import.errors.unreadable_file')]);
        }

        if (($result['error_count'] ?? 0) > 0 || ($result['errors'] ?? []) !== []) {
            $preview['rows'] = $result['rows'];
            $preview['errors'] = $result['errors'];
            $preview['error_count'] = $result['error_count'];
            $preview['total_rows'] = $result['total_rows'];
            $preview['headers'] = $result['headers'];
            $request->session()->put(CodImportService::SESSION_KEY, $preview);

            return redirect()->route('admin.cod-import.index')->withErrors(['file' => __('cod_import.errors.has_errors')]);
        }

        try {
            $imported = $importer->importValidatedResult($result, (string) ($preview['original_name'] ?? 'import.xlsx'), $request);
        } catch (\Throwable $e) {
            $this->forgetPreview($request);

            return redirect()->route('admin.cod-import.index')->withErrors(['file' => __('cod_import.errors.import_failed')]);
        }

        $this->forgetPreview($request);

        return redirect()
            ->route('admin.cod-import.index')
            ->with('success', __('cod_import.messages.imported', ['count' => $imported['imported']]));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->forgetPreview($request);

        return redirect()->route('admin.cod-import.index');
    }

    public function template(): BinaryFileResponse
    {
        $path = $this->buildTemplatePath();

        return response()->download($path, 'cod-import-template.xlsx')->deleteFileAfterSend(true);
    }

    private function forgetPreview(Request $request): void
    {
        $preview = $request->session()->get(CodImportService::SESSION_KEY);
        if (is_array($preview) && isset($preview['stored_path'])) {
            Storage::disk('local')->delete((string) $preview['stored_path']);
        }
        $request->session()->forget(CodImportService::SESSION_KEY);
    }

    private function buildTemplatePath(): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('COD');

        $headers = [
            __('cod.fields.number', [], 'fr'),
            __('cod.fields.type', [], 'fr'),
            __('cod.fields.status', [], 'fr'),
            __('cod.fields.site', [], 'fr'),
            __('cod.fields.location', [], 'fr'),
            __('cod.fields.observed_date', [], 'fr'),
            __('cod.fields.observed_time', [], 'fr'),
            __('cod.fields.observation', [], 'fr'),
            __('cod.fields.immediate_corrective_actions', [], 'fr'),
            __('cod.fields.hse_informed', [], 'fr'),
            __('cod.fields.improvement_proposal', [], 'fr'),
            __('cod.fields.observer_name', [], 'fr'),
            __('cod.fields.observer_department', [], 'fr'),
            __('cod.fields.observer_service', [], 'fr'),
            __('cod.fields.responsible_department', [], 'fr'),
            __('cod.fields.preventive_curative_actions', [], 'fr'),
            __('cod.fields.potential_risk_gte3', [], 'fr'),
            __('cod.fields.reveil_report_number', [], 'fr'),
            __('cod.fields.created_at', [], 'fr'),
            __('cod.fields.closed_at', [], 'fr'),
        ];

        foreach ($headers as $index => $header) {
            $sheet->setCellValueExplicit([$index + 1, 1], $header, DataType::TYPE_STRING);
        }
        $sheet->getStyle([1, 1, count($headers), 1])->getFont()->setBold(true);
        $sheet->freezePane('A2');

        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setWidth(22);
        }

        $path = tempnam(sys_get_temp_dir(), 'cod-import-template-').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }
}
