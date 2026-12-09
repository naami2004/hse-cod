<?php

namespace App\Http\Controllers;

use App\Models\Cod;
use App\Services\AuditLogger;
use App\Services\CodSearchService;
use App\Services\ExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CodExportController extends Controller
{
    /**
     * PDF of one COD (spec §5.3). The route is limited to inspector/admin and
     * the policy repeats the check so a `user` can never download someone's card.
     */
    public function pdf(Request $request, Cod $cod, ExportService $export, AuditLogger $audit): Response
    {
        Gate::authorize('export', $cod);

        $audit->log('cod.exported.pdf', $cod, $request->user(), null, ['number' => $cod->number], $request);

        return $export->codPdf($cod);
    }

    /**
     * Word version of the same card (spec §5.3).
     */
    public function docx(Request $request, Cod $cod, ExportService $export, AuditLogger $audit): Response
    {
        Gate::authorize('export', $cod);

        $audit->log('cod.exported.docx', $cod, $request->user(), null, ['number' => $cod->number], $request);

        return $export->codWord($cod);
    }

    /**
     * Excel export of the filtered list (spec §8.3, §8.8). Same filters and
     * same role scope as the search; the route is limited to inspector/admin.
     */
    public function xlsx(Request $request, CodSearchService $search, AuditLogger $audit): StreamedResponse
    {
        $filters = $search->normalizeFilters($request->query());
        $timezone = (string) config('cod.display_timezone');
        $yes = __('ui.common.yes');
        $no = __('ui.common.no');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('COD');
        $sheet->setRightToLeft(app()->getLocale() === 'ar');

        $headers = [
            __('cod.fields.number'), __('cod.fields.type'), __('cod.fields.status'), __('cod.fields.site'),
            __('cod.fields.location'), __('cod.fields.observed_date'), __('cod.fields.observed_time'),
            __('cod.fields.observation'), __('cod.fields.immediate_corrective_actions'), __('cod.fields.hse_informed'),
            __('cod.fields.improvement_proposal'), __('cod.fields.observer_name'), __('cod.fields.observer_department'),
            __('cod.fields.observer_service'), __('cod.fields.responsible_department'),
            __('cod.fields.preventive_curative_actions'), __('cod.fields.potential_risk_gte3'),
            __('cod.fields.reveil_report_number'), __('cod.fields.created_at'), __('cod.fields.closed_at'),
        ];

        $this->writeRow($sheet, 1, $headers);
        $sheet->getStyle([1, 1, count($headers), 1])->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $line = 1;

        foreach ($search->query($filters, $request->user())->lazy(500) as $cod) {
            /** @var Cod $cod */
            $this->writeRow($sheet, ++$line, [
                $cod->number,
                $cod->type?->displayName(),
                $cod->status?->displayName(),
                $cod->site?->displayName(),
                $cod->location?->displayName() ?? $cod->location_free_text,
                $cod->observed_date?->format('d/m/Y'),
                substr((string) $cod->observed_time, 0, 5),
                $cod->observation,
                $cod->immediate_corrective_actions,
                $cod->hse_informed ? $yes : $no,
                $cod->improvement_proposal,
                $cod->is_anonymous ? __('cod.list.anonymous') : $cod->observer_name,
                $cod->observerDepartment?->displayName(),
                $cod->observer_service,
                $cod->responsibleDepartment?->displayName(),
                $cod->preventive_curative_actions,
                $cod->potential_risk_gte3 === null ? '' : ($cod->potential_risk_gte3 ? $yes : $no),
                $cod->reveil_report_number,
                $cod->created_at?->timezone($timezone)->format('d/m/Y H:i'),
                $cod->closed_at?->timezone($timezone)->format('d/m/Y H:i'),
            ]);
        }

        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setWidth(in_array($column, [8, 9, 11, 16], true) ? 50 : 20);
        }

        $audit->log('cod.exported.xlsx', null, $request->user(), null, ['rows' => $line - 1, 'filters' => array_filter($filters)], $request);

        $filename = 'cod-liste-'.now($timezone)->format('Ymd-Hi').'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Every cell is written as an explicit string so user text starting with
     * "=", "+", "-" or "@" can never be evaluated as a formula.
     *
     * @param  array<int, string|null>  $values
     */
    private function writeRow($sheet, int $row, array $values): void
    {
        foreach (array_values($values) as $index => $value) {
            $sheet->setCellValueExplicit([$index + 1, $row], (string) ($value ?? ''), DataType::TYPE_STRING);
        }
    }
}
