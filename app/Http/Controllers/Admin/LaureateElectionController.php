<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Controllers\Controller;
use App\Models\Cod;
use App\Models\Laureate;
use App\Models\LaureatePeriod;
use App\Services\AuditLogger;
use App\Services\CodNotifier;
use App\Services\LaureateElectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laureate election endpoints (architecture §5.1). Every mutation is audited;
 * JSON callers receive the §5.3 envelope, plain forms are redirected back.
 */
class LaureateElectionController extends Controller
{
    use RespondsWithJson;

    public function eligible(Request $request, LaureatePeriod $period, LaureateElectionService $election): JsonResponse
    {
        $filters = $election->normalizeFilters($request->query());
        $page = $election->eligible($period, $filters, (int) $request->query('page', 1));

        $ranks = $period->laureates()->pluck('rank', 'cod_id');

        $rows = $page->getCollection()->map(fn (Cod $cod): array => [
            'id' => $cod->getKey(),
            'number' => $cod->number,
            'type' => $cod->type?->displayName(),
            'site' => $cod->site?->displayName(),
            'department' => $cod->responsibleDepartment?->displayName() ?? $cod->observerDepartment?->displayName(),
            'observed_date' => $cod->observed_date?->format('d/m/Y'),
            'closed_at' => $cod->closed_at?->timezone((string) config('cod.display_timezone'))->format('d/m/Y'),
            'rank' => $ranks[$cod->getKey()] ?? null,
        ])->values()->all();

        return $this->ok($rows, [
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'last_page' => $page->lastPage(),
        ]);
    }

    public function add(Request $request, LaureatePeriod $period, LaureateElectionService $election, AuditLogger $audit): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'cod_id' => ['required', 'integer', 'exists:cods,id'],
        ]);

        $cod = Cod::query()->findOrFail($validated['cod_id']);

        $laureate = DB::transaction(function () use ($period, $cod, $request, $election, $audit): Laureate {
            $laureate = $election->addWinner($period, $cod, $request->user());

            $audit->log(
                'admin.laureates.winner.added',
                $period,
                $request->user(),
                null,
                ['cod_id' => $cod->getKey(), 'laureate_id' => $laureate->getKey(), 'rank' => $laureate->rank],
                $request,
            );

            return $laureate;
        });

        return $request->expectsJson()
            ? $this->ok($this->winnerPayload($laureate))
            : back()->with('success', __('laureates.messages.winner_added'));
    }

    public function remove(Request $request, LaureatePeriod $period, Laureate $laureate, LaureateElectionService $election, AuditLogger $audit): JsonResponse|RedirectResponse
    {
        abort_unless((int) $laureate->laureate_period_id === (int) $period->getKey(), 404);

        DB::transaction(function () use ($period, $laureate, $request, $election, $audit): void {
            $snapshot = ['cod_id' => $laureate->cod_id, 'rank' => $laureate->rank];

            $election->removeWinner($period, $laureate);

            $audit->log(
                'admin.laureates.winner.removed',
                $period,
                $request->user(),
                $snapshot,
                null,
                $request,
            );
        });

        return $request->expectsJson()
            ? $this->ok(['removed' => (int) $laureate->getKey()])
            : back()->with('success', __('laureates.messages.winner_removed'));
    }

    public function save(Request $request, LaureatePeriod $period, LaureateElectionService $election, AuditLogger $audit): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'winners' => ['array'],
            'winners.*' => ['integer'],
        ]);

        $winnerIds = $validated['winners'] ?? [];

        DB::transaction(function () use ($period, $winnerIds, $request, $election, $audit): void {
            $old = $period->laureates()->pluck('rank', 'id')->all();

            $election->save($period, $winnerIds);

            $audit->log(
                'admin.laureates.winners.saved',
                $period,
                $request->user(),
                ['ranks' => $old],
                ['ranks' => $period->laureates()->pluck('rank', 'id')->all()],
                $request,
            );
        });

        return $request->expectsJson()
            ? $this->ok(['winners' => $period->laureates()->with('cod')->get()->map(fn (Laureate $laureate) => $this->winnerPayload($laureate))])
            : back()->with('success', __('laureates.messages.saved'));
    }

    public function close(Request $request, LaureatePeriod $period, LaureateElectionService $election, AuditLogger $audit): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($period, $request, $election, $audit): void {
            $election->closePeriod($period);

            $audit->log('admin.laureates.period.closed', $period, $request->user(), null, ['closed_at' => now()->toIso8601String()], $request);
        });

        // Thank-you mails to the winners' initiators: queued and fully
        // contained in CodNotifier, so a mail failure never fails the close.
        app(CodNotifier::class)->periodClosed($period);

        return $request->expectsJson()
            ? $this->ok(['is_closed' => true])
            : back()->with('success', __('laureates.messages.closed'));
    }

    public function destroy(Request $request, LaureatePeriod $period, LaureateElectionService $election, AuditLogger $audit): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($period, $request, $election, $audit): void {
            $snapshot = [
                'id' => $period->getKey(),
                'year' => $period->year,
                'label' => $period->label,
                'start_date' => $period->start_date?->toDateString(),
                'end_date' => $period->end_date?->toDateString(),
                'winners_count' => $period->laureates()->count(),
            ];

            // Audited before the delete (subject id retained), inside the
            // same transaction: a refused delete rolls the audit row back.
            $audit->log('admin.laureates.period.deleted', $period, $request->user(), $snapshot, null, $request);

            $election->deletePeriod($period);
        });

        return $request->expectsJson()
            ? $this->ok([])
            : redirect()->route('admin.laureates.index')->with('success', __('laureates.messages.period_deleted'));
    }

    public function reopen(Request $request, LaureatePeriod $period, LaureateElectionService $election, AuditLogger $audit): JsonResponse|RedirectResponse
    {
        DB::transaction(function () use ($period, $request, $election, $audit): void {
            $election->reopenPeriod($period);

            $audit->log('admin.laureates.period.reopened', $period, $request->user(), ['is_closed' => true], ['is_closed' => false], $request);
        });

        return $request->expectsJson()
            ? $this->ok(['is_closed' => false])
            : back()->with('success', __('laureates.messages.reopened'));
    }

    /**
     * Excel export of the period's eligible COD list, with the elected rank
     * when a COD is already a winner (spec §7.3 left panel).
     */
    public function export(Request $request, LaureatePeriod $period, LaureateElectionService $election, AuditLogger $audit): StreamedResponse
    {
        $ranks = $period->laureates()->pluck('rank', 'cod_id');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Lauréats');
        $sheet->setRightToLeft(app()->getLocale() === 'ar');

        $headers = [
            __('laureates.fields.rank'),
            __('cod.fields.number'),
            __('cod.fields.type'),
            __('cod.fields.site'),
            __('cod.fields.responsible_department'),
            __('cod.fields.observation'),
            __('cod.fields.observed_date'),
        ];

        $this->writeRow($sheet, 1, $headers);
        $sheet->getStyle([1, 1, count($headers), 1])->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $line = 1;

        foreach ($election->eligibleQuery($period)->lazy(500) as $cod) {
            /** @var Cod $cod */
            $this->writeRow($sheet, ++$line, [
                $ranks[$cod->getKey()] ?? '',
                $cod->number,
                $cod->type?->displayName(),
                $cod->site?->displayName(),
                $cod->responsibleDepartment?->displayName() ?? $cod->observerDepartment?->displayName(),
                $cod->observation,
                $cod->observed_date?->format('d/m/Y'),
            ]);
        }

        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimensionByColumn($column)->setWidth($column === 6 ? 50 : 20);
        }

        $audit->log('admin.laureates.exported', $period, $request->user(), null, ['rows' => $line - 1], $request);

        $filename = 'laureats-'.$period->year.'-'.$period->getKey().'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet): void {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function winnerPayload(Laureate $laureate): array
    {
        $laureate->loadMissing('cod.type', 'cod.site', 'cod.responsibleDepartment', 'cod.observerDepartment');

        return [
            'id' => $laureate->getKey(),
            'rank' => $laureate->rank,
            'cod_id' => $laureate->cod_id,
            'number' => $laureate->cod?->number,
            'type' => $laureate->cod?->type?->displayName(),
            'site' => $laureate->cod?->site?->displayName(),
            'department' => $laureate->cod?->responsibleDepartment?->displayName() ?? $laureate->cod?->observerDepartment?->displayName(),
        ];
    }

    /**
     * @param  array<int, string|null>  $values
     */
    private function writeRow($sheet, int $row, array $values): void
    {
        foreach (array_values($values) as $index => $value) {
            $sheet->setCellValueExplicit([$index + 1, $row], (string) ($value ?? ''), DataType::TYPE_STRING);
        }
    }
}
