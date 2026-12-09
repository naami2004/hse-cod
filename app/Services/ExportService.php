<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Cod;
use App\Support\Branding;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF and Word rendering of the paper card (spec §5.3).
 *
 * mPDF is used for the PDF because it shapes Arabic correctly; dompdf is kept
 * installed but unused (documented in the build report). Word files are built
 * with PhpWord and rely on Word's own Arabic shaping.
 */
final class ExportService
{
    /**
     * Paper card checkboxes, in paper order (spec §5.2).
     */
    private const CHECKBOXES = [
        'anomalie' => 'cod.type.anomalie',
        'situation_a_risque' => 'cod.type.situation_a_risque',
        'fuite_pollution' => 'cod.type.fuite_pollution',
        'comportement_positif' => 'cod.type.comportement_positif',
    ];

    public function codPdf(Cod $cod): Response
    {
        $data = $this->viewData($cod);
        $html = view('exports.cod-pdf', $data)->render();

        $tempDir = storage_path('app/mpdf');
        File::ensureDirectoryExists($tempDir);

        if (! is_writable($tempDir)) {
            $tempDir = sys_get_temp_dir();
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'directionality' => $data['rtl'] ? 'rtl' : 'ltr',
            'default_font' => $data['rtl'] ? 'xbriyaz' : 'dejavusans',
            'default_font_size' => 10,
            'tempDir' => $tempDir,
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 10,
            'margin_bottom' => 18,
            'margin_footer' => 6,
        ]);

        $mpdf->SetTitle((string) $cod->number);
        $mpdf->SetAuthor(Branding::company());
        $mpdf->WriteHTML($html);

        return response($mpdf->Output($this->filename($cod, 'pdf'), Destination::STRING_RETURN), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($cod, 'pdf').'"',
        ]);
    }

    public function codWord(Cod $cod): Response
    {
        $data = $this->viewData($cod);
        $rtl = $data['rtl'];
        $font = $this->font($rtl);
        $paragraph = $this->paragraph($rtl);

        $phpWord = new PhpWord;
        $section = $phpWord->addSection([
            'orientation' => 'portrait',
            'pageSize' => 'A4',
            'marginLeft' => 700,
            'marginRight' => 700,
            'marginTop' => 600,
            'marginBottom' => 600,
        ]);

        $section->addText(
            __('cod.show.card_title'),
            $this->font($rtl, ['size' => 16, 'bold' => true, 'color' => '333333']),
            $this->paragraph($rtl, ['alignment' => 'center']),
        );
        $section->addText(
            __('cod.fields.number').' : '.$cod->number,
            $this->font($rtl, ['size' => 11, 'bold' => true]),
            $this->paragraph($rtl, ['alignment' => 'center', 'spaceAfter' => 200]),
        );

        // Paper checkbox band: the selected type is the bold, filled cell.
        $band = $section->addTable(['unit' => 'pct', 'width' => 100, 'borderSize' => 0]);
        $band->addRow(360);
        foreach (self::CHECKBOXES as $code => $label) {
            $selected = $data['type_code'] === $code;
            $cell = $band->addCell(2500, ['bgColor' => $selected ? '1A8FD1' : 'FFFFFF', 'borderColor' => '1A8FD1', 'borderSize' => 6]);
            $cell->addText(
                ($selected ? '■ ' : '□ ').__($label),
                $this->font($rtl, ['size' => 9, 'bold' => $selected, 'color' => $selected ? 'FFFFFF' : '1A8FD1']),
                $this->paragraph($rtl, ['alignment' => 'center']),
            );
        }

        $section->addTextBreak(1);
        $section->addText(
            __('cod.fields.type').' : '.($cod->type?->displayName() ?? '-'),
            $this->font($rtl, ['size' => 10, 'bold' => true]),
            $paragraph,
        );

        $this->wordTable($section, $data['identity'], $rtl);
        $section->addText(__('cod.show.data_title'), $this->font($rtl, ['size' => 11, 'bold' => true]), $this->paragraph($rtl, ['spaceBefore' => 160]));
        $this->wordTable($section, $data['observation'], $rtl);

        $section->addText(__('cod.export.hse_block'), $this->font($rtl, ['size' => 11, 'bold' => true, 'color' => '333333']), $this->paragraph($rtl, ['spaceBefore' => 160]));
        $this->wordTable($section, $data['hse'], $rtl, 'E4E4E4');

        $section->addText(__('cod.show.section_closure'), $this->font($rtl, ['size' => 11, 'bold' => true]), $this->paragraph($rtl, ['spaceBefore' => 160]));
        $this->wordTable($section, $data['closure'], $rtl);

        $footer = $section->addFooter();
        $footer->addText(
            __('auth.login.slogan'),
            $this->font($rtl, ['size' => 8, 'italic' => true, 'color' => '666666']),
            $this->paragraph($rtl, ['alignment' => 'center']),
        );
        $footer->addText(
            __('cod.export.generated_at', ['date' => $data['generated_at']]),
            $this->font($rtl, ['size' => 8, 'color' => '666666']),
            $this->paragraph($rtl, ['alignment' => 'center']),
        );

        $writer = IOFactory::createWriter($phpWord, 'Word2007');
        ob_start();
        $writer->save('php://output');
        $content = (string) ob_get_clean();

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => 'attachment; filename="'.$this->filename($cod, 'docx').'"',
        ]);
    }

    /**
     * Shared data for both renderers.
     *
     * @return array<string, mixed>
     */
    private function viewData(Cod $cod): array
    {
        $cod->loadMissing([
            'type', 'status', 'site', 'location', 'observerDepartment', 'responsibleDepartment',
            'closedBy', 'signature', 'attachments',
        ]);

        $timezone = (string) config('cod.display_timezone');
        $locale = (string) app()->getLocale();
        $rtl = $locale === 'ar';
        $yes = __('ui.common.yes');
        $no = __('ui.common.no');
        $notSet = __('cod.show.not_set');
        $date = fn ($value) => $value === null ? null : $value->copy()->timezone($timezone)->format('d/m/Y');
        $dateTime = fn ($value) => $value === null ? null : $value->copy()->timezone($timezone)->format('d/m/Y H:i');
        $boolean = fn (?bool $value) => $value === null ? $notSet : ($value ? $yes : $no);

        $signature = $cod->signature;
        $signatureLabel = $signature === null
            ? __('cod.show.not_signed')
            : __('cod.show.signed_by', [
                'name' => $signature->signer_name,
                'date' => $dateTime($signature->signed_at),
            ]);

        $photos = $cod->attachments
            ->map(fn ($attachment) => [
                'name' => $attachment->original_name,
                'path' => $this->attachmentPath($attachment),
            ])
            ->filter(fn (array $photo) => $photo['path'] !== null)
            ->values()
            ->all();

        return [
            'cod' => $cod,
            'locale' => $locale,
            'rtl' => $rtl,
            'type_code' => (string) $cod->type?->code,
            'checkboxes' => self::CHECKBOXES,
            'generated_at' => now($timezone)->format('d/m/Y H:i'),
            'logo' => $this->logo(),
            'identity' => [
                [__('cod.fields.number'), $cod->number],
                [__('cod.fields.type'), $cod->type?->displayName()],
                [__('cod.fields.status'), $cod->status?->displayName()],
                [__('cod.fields.observed_date'), $date($cod->observed_date)],
                [__('cod.fields.observed_time'), substr((string) $cod->observed_time, 0, 5)],
                [__('cod.fields.localisation'), trim(($cod->site?->displayName() ?? '').' — '.($cod->location?->displayName() ?? $cod->location_free_text ?? ''), ' —')],
                [__('cod.fields.observer_name'), $cod->is_anonymous ? __('cod.show.anonymous_observer') : $cod->observer_name],
                [__('cod.fields.observer_department'), $cod->observerDepartment?->displayName()],
                [__('cod.fields.observer_service'), $cod->observer_service],
                [__('cod.fields.hse_informed'), $boolean($cod->hse_informed)],
                [__('cod.fields.created_at'), $dateTime($cod->created_at)],
            ],
            'observation' => [
                [__('cod.fields.observation'), $cod->observation],
                [__('cod.fields.immediate_corrective_actions'), $cod->immediate_corrective_actions],
                [__('cod.fields.improvement_proposal'), $cod->improvement_proposal],
            ],
            'hse' => [
                [__('cod.fields.preventive_curative_actions'), $cod->preventive_curative_actions],
                [__('cod.fields.responsible_department'), $cod->responsibleDepartment?->displayName()],
                [__('cod.fields.potential_risk_gte3'), $boolean($cod->potential_risk_gte3)],
                [__('cod.fields.reveil_report_number'), $cod->reveil_report_number],
                [__('cod.fields.other_case'), $boolean($cod->other_case)],
                [__('cod.fields.other_case_details'), $cod->other_case_details],
            ],
            'closure' => [
                [__('cod.fields.closure_name'), $cod->closure_name],
                [__('cod.fields.closed_at'), $dateTime($cod->closed_at)],
                [__('cod.fields.signature'), $signatureLabel],
            ],
            'photos' => $photos,
        ];
    }

    /**
     * Millimetre display box for a logo of the given pixel dimensions.
     *
     * The longest side is scaled to $boxMm and the aspect ratio is preserved.
     * The strings are produced here, not in CSS, because mPDF sizes images from
     * the file when it cannot resolve the element's width/height.
     *
     * @return array{width: string, height: string}|null
     */
    public static function logoBox(int $widthPx, int $heightPx, float $boxMm = 20.0): ?array
    {
        if ($widthPx < 1 || $heightPx < 1) {
            return null;
        }

        if ($widthPx >= $heightPx) {
            $width = $boxMm;
            $height = $boxMm * $heightPx / $widthPx;
        } else {
            $height = $boxMm;
            $width = $boxMm * $widthPx / $heightPx;
        }

        return [
            'width' => number_format($width, 2, '.', ''),
            'height' => number_format($height, 2, '.', ''),
        ];
    }

    /**
     * @param  array<int, array{0: string, 1: string|null}>  $rows
     */
    private function wordTable($section, array $rows, bool $rtl, ?string $labelBackground = null): void
    {
        $table = $section->addTable(['unit' => 'pct', 'width' => 100, 'borderSize' => 4, 'borderColor' => 'BFBFBF']);

        foreach ($rows as [$label, $value]) {
            $table->addRow();
            $table->addCell(2400, ['bgColor' => $labelBackground ?? 'F2F2F2'])->addText(
                $label,
                $this->font($rtl, ['size' => 9, 'bold' => true]),
                $this->paragraph($rtl),
            );
            $table->addCell(7400)->addText(
                $this->blank($value),
                $this->font($rtl, ['size' => 9]),
                $this->paragraph($rtl),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function font(bool $rtl, array $extra = []): array
    {
        return array_merge([
            'name' => $rtl ? 'Arial' : 'Calibri',
            'size' => 10,
            'rtl' => $rtl,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function paragraph(bool $rtl, array $extra = []): array
    {
        return array_merge([
            'bidi' => $rtl,
            'alignment' => $rtl ? 'right' : 'left',
        ], $extra);
    }

    private function blank(?string $value): string
    {
        return $value === null || trim($value) === '' ? '—' : $value;
    }

    private function filename(Cod $cod, string $extension): string
    {
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $cod->number) ?: 'cod';

        return trim($base, '-').'.'.$extension;
    }

    /**
     * Absolute path of a stored photo, or null when the file is gone.
     */
    private function attachmentPath($attachment): ?string
    {
        $disk = Storage::disk((string) $attachment->disk);

        return $disk->exists((string) $attachment->path) ? $disk->path((string) $attachment->path) : null;
    }

    /**
     * Uploaded company logo for the PDF header: absolute path plus its
     * millimetre display size, or null when no readable logo is stored.
     *
     * @return array{src: string, width: string, height: string}|null
     */
    private function logo(): ?array
    {
        $path = (string) AppSetting::getValue(AppSetting::KEY_COMPANY_LOGO_PATH, '');

        if ($path === '') {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            return null;
        }

        $file = $disk->path($path);
        $size = @getimagesize($file);

        if ($size === false) {
            return null;
        }

        $box = self::logoBox((int) $size[0], (int) $size[1]);

        if ($box === null) {
            return null;
        }

        return ['src' => $file] + $box;
    }
}
