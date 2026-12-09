<?php

namespace App\Services;

use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\CodType;
use App\Models\Department;
use App\Models\Location;
use App\Models\Site;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use RuntimeException;

class CodImportService
{
    public const SESSION_KEY = 'cod_import.preview';

    public const MAX_ROWS = 5000;

    public const MAX_ERRORS = 500;

    /**
     * @var list<string>
     */
    private const REQUIRED_FIELDS = [
        'number',
        'type',
        'status',
        'site',
        'observed_date',
        'observed_time',
        'observation',
        'hse_informed',
    ];

    /**
     * @var list<string>
     */
    private const OPTIONAL_FIELDS = [
        'location',
        'immediate_corrective_actions',
        'improvement_proposal',
        'observer_name',
        'observer_department',
        'observer_service',
        'responsible_department',
        'preventive_curative_actions',
        'potential_risk_gte3',
        'reveil_report_number',
        'created_at',
        'closed_at',
    ];

    /**
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     errors: list<array{row: int, message: string}>,
     *     error_count: int,
     *     total_rows: int,
     *     headers: list<string>
     * }
     */
    public function parseAndValidate(string $absolutePath): array
    {
        $sheet = $this->loadSheet($absolutePath);
        $highestRow = (int) $sheet->getHighestDataRow();
        $highestColumn = (string) $sheet->getHighestDataColumn();
        $highestColumnIndex = Coordinate::columnIndexFromString($highestColumn);

        $headerMap = [];
        $headers = [];
        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $value = $this->cellString($sheet->getCell([$col, 1])->getValue());
            $headers[] = $value;
            $field = $this->matchHeader($value);
            if ($field !== null && ! isset($headerMap[$field])) {
                $headerMap[$field] = $col;
            }
        }

        $errors = [];
        $errorCount = 0;
        $addError = function (int $row, string $message) use (&$errors, &$errorCount): void {
            $errorCount++;
            if (count($errors) < self::MAX_ERRORS) {
                $errors[] = ['row' => $row, 'message' => $message];
            }
        };

        $missing = [];
        foreach (self::REQUIRED_FIELDS as $field) {
            if (! isset($headerMap[$field])) {
                $missing[] = $field;
            }
        }
        if ($missing !== []) {
            foreach ($missing as $field) {
                $addError(1, __('cod_import.errors.missing_column', ['column' => $field]));
            }

            return [
                'rows' => [],
                'errors' => $errors,
                'error_count' => $errorCount,
                'total_rows' => 0,
                'headers' => $headers,
            ];
        }

        $dataRowCount = max(0, $highestRow - 1);
        if ($dataRowCount > self::MAX_ROWS) {
            $addError(1, __('cod_import.errors.too_many_rows', ['max' => self::MAX_ROWS, 'count' => $dataRowCount]));

            return [
                'rows' => [],
                'errors' => $errors,
                'error_count' => $errorCount,
                'total_rows' => $dataRowCount,
                'headers' => $headers,
            ];
        }

        $references = $this->loadReferences();
        $numberPattern = app(CodNumberGenerator::class)->pattern();
        $rows = [];
        $seenNumbers = [];

        for ($excelRow = 2; $excelRow <= $highestRow; $excelRow++) {
            $raw = [];
            foreach (array_merge(self::REQUIRED_FIELDS, self::OPTIONAL_FIELDS) as $field) {
                $col = $headerMap[$field] ?? null;
                $raw[$field] = $col === null ? null : $this->cellString($sheet->getCell([$col, $excelRow])->getValue());
            }

            if ($this->isEmptyRow($raw)) {
                continue;
            }

            $rowErrors = [];
            $normalized = [];

            $number = trim((string) ($raw['number'] ?? ''));
            if ($number === '') {
                $rowErrors[] = __('cod_import.errors.required', ['field' => 'number']);
            } else {
                $parsed = $this->parseNumber($number, $numberPattern);
                if ($parsed === null) {
                    $rowErrors[] = __('cod_import.errors.invalid_number', ['value' => $number]);
                } else {
                    $normalized['number'] = $number;
                    $normalized['number_year'] = $parsed['year'];
                    $normalized['number_seq'] = $parsed['seq'];
                    $numberKey = $parsed['year'].'-'.$parsed['seq'];
                    if (isset($seenNumbers[$numberKey])) {
                        $rowErrors[] = __('cod_import.errors.duplicate_in_file', ['number' => $number, 'other_row' => $seenNumbers[$numberKey]]);
                    } else {
                        $seenNumbers[$numberKey] = $excelRow;
                    }
                    if (isset($references['existing_numbers'][$numberKey])) {
                        $rowErrors[] = __('cod_import.errors.already_exists', ['number' => $number]);
                    }
                }
            }

            $normalized['cod_type_id'] = $this->resolveReference($raw['type'] ?? null, $references['types'], 'type', $rowErrors, true);
            $normalized['status_id'] = $this->resolveReference($raw['status'] ?? null, $references['statuses'], 'status', $rowErrors, true);
            $normalized['site_id'] = $this->resolveReference($raw['site'] ?? null, $references['sites'], 'site', $rowErrors, true);

            $locationValue = trim((string) ($raw['location'] ?? ''));
            $normalized['location_id'] = null;
            $normalized['location_free_text'] = null;
            if ($locationValue !== '') {
                $locationId = $this->resolveReferenceOptional($locationValue, $references['locations']);
                if ($locationId !== null) {
                    $normalized['location_id'] = $locationId;
                } elseif (mb_strlen($locationValue) > 150) {
                    $rowErrors[] = __('cod_import.errors.location_too_long', ['max' => 150]);
                } else {
                    $normalized['location_free_text'] = $locationValue;
                }
            }

            $normalized['observed_date'] = $this->parseDate($raw['observed_date'] ?? null, 'observed_date', $rowErrors, true);
            $normalized['observed_time'] = $this->parseTime($raw['observed_time'] ?? null, 'observed_time', $rowErrors, true);

            $observation = trim((string) ($raw['observation'] ?? ''));
            if ($observation === '') {
                $rowErrors[] = __('cod_import.errors.required', ['field' => 'observation']);
            } elseif (mb_strlen($observation) > 5000) {
                $rowErrors[] = __('cod_import.errors.too_long', ['field' => 'observation', 'max' => 5000]);
            }
            $normalized['observation'] = $observation;

            $normalized['immediate_corrective_actions'] = $this->nullableText($raw['immediate_corrective_actions'] ?? null, 5000, 'immediate_corrective_actions', $rowErrors);
            $normalized['improvement_proposal'] = $this->nullableText($raw['improvement_proposal'] ?? null, 5000, 'improvement_proposal', $rowErrors);
            $normalized['preventive_curative_actions'] = $this->nullableText($raw['preventive_curative_actions'] ?? null, 5000, 'preventive_curative_actions', $rowErrors);
            $normalized['observer_service'] = $this->nullableText($raw['observer_service'] ?? null, 150, 'observer_service', $rowErrors);
            $normalized['reveil_report_number'] = $this->nullableText($raw['reveil_report_number'] ?? null, 150, 'reveil_report_number', $rowErrors);

            $hseInformed = $this->parseBoolean($raw['hse_informed'] ?? null, true);
            if ($hseInformed === null) {
                $rowErrors[] = __('cod_import.errors.invalid_boolean', ['field' => 'hse_informed', 'value' => trim((string) ($raw['hse_informed'] ?? ''))]);
            }
            $normalized['hse_informed'] = $hseInformed ?? false;

            $potential = $this->parseBoolean($raw['potential_risk_gte3'] ?? null, false);
            if ($potential === false && trim((string) ($raw['potential_risk_gte3'] ?? '')) !== '' && $this->parseBoolean($raw['potential_risk_gte3'] ?? null, true) === null) {
                // explicit invalid value
                $rowErrors[] = __('cod_import.errors.invalid_boolean', ['field' => 'potential_risk_gte3', 'value' => trim((string) ($raw['potential_risk_gte3'] ?? ''))]);
                $normalized['potential_risk_gte3'] = null;
            } else {
                $normalized['potential_risk_gte3'] = $potential === null ? null : $potential;
            }

            $observerName = trim((string) ($raw['observer_name'] ?? ''));
            if ($this->isAnonymousLabel($observerName)) {
                $normalized['is_anonymous'] = true;
                $normalized['observer_name'] = null;
            } else {
                $normalized['is_anonymous'] = false;
                $normalized['observer_name'] = $observerName !== '' ? $observerName : null;
                if ($normalized['observer_name'] !== null && mb_strlen($normalized['observer_name']) > 150) {
                    $rowErrors[] = __('cod_import.errors.too_long', ['field' => 'observer_name', 'max' => 150]);
                }
            }

            $normalized['observer_department_id'] = $this->resolveReference($raw['observer_department'] ?? null, $references['departments'], 'observer_department', $rowErrors, false);
            $normalized['responsible_department_id'] = $this->resolveReference($raw['responsible_department'] ?? null, $references['departments'], 'responsible_department', $rowErrors, false);

            // App stores timestamps in app.timezone; export writes them in cod.display_timezone, so preserve the same wall clock on round trip.
            $createdAt = $this->parseDateTime($raw['created_at'] ?? null, 'created_at', $rowErrors, false);
            $normalized['created_at'] = $createdAt ? $createdAt->setTimezone((string) config('app.timezone')) : now();
            $normalized['updated_at'] = $normalized['created_at'];

            $closedAt = $this->parseDateTime($raw['closed_at'] ?? null, 'closed_at', $rowErrors, false);
            $normalized['closed_at'] = $closedAt ? $closedAt->setTimezone((string) config('app.timezone')) : null;

            foreach ($rowErrors as $message) {
                $addError($excelRow, $message);
            }

            $rows[] = [
                'excel_row' => $excelRow,
                'number' => $normalized['number'] ?? $number,
                'type' => trim((string) ($raw['type'] ?? '')),
                'status' => trim((string) ($raw['status'] ?? '')),
                'site' => trim((string) ($raw['site'] ?? '')),
                'observed_date' => trim((string) ($raw['observed_date'] ?? '')),
                'errors' => $rowErrors,
                'attributes' => $normalized,
            ];
        }

        if ($rows === [] && $errorCount === 0) {
            $addError(1, __('cod_import.errors.empty_file'));
        }

        return [
            'rows' => $rows,
            'errors' => $errors,
            'error_count' => $errorCount,
            'total_rows' => count($rows),
            'headers' => $headers,
        ];
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, errors: list<array{row:int,message:string}>, error_count: int}  $result
     * @return array{imported:int, years:list<int>}
     */
    public function importValidatedResult(array $result, string $originalName, Request $request): array
    {
        if (($result['error_count'] ?? 0) > 0 || ($result['errors'] ?? []) !== []) {
            throw new RuntimeException('Cannot import a file with validation errors.');
        }

        $rows = $result['rows'] ?? [];
        if ($rows === []) {
            throw new RuntimeException('Cannot import an empty file.');
        }

        $years = [];

        DB::transaction(function () use ($rows, $originalName, $request, &$years): void {
            $now = now();
            foreach ($rows as $row) {
                $attributes = $row['attributes'];
                $attributes['created_at'] = $attributes['created_at'] ?? $now;
                $attributes['updated_at'] = $attributes['updated_at'] ?? $attributes['created_at'];

                $year = (int) $attributes['number_year'];
                $seq = (int) $attributes['number_seq'];
                $years[$year] = max($years[$year] ?? 0, $seq);

                Cod::unguarded(static function () use ($attributes): void {
                    Cod::query()->create($attributes);
                });
            }

            foreach ($years as $year => $seq) {
                CodNumberGenerator::raiseFloor($year, $seq);
            }

            app(AuditLogger::class)->log(
                'cod.imported',
                null,
                $request->user(),
                null,
                ['rows' => count($rows), 'file' => $originalName],
                $request,
            );
        });

        return [
            'imported' => count($rows),
            'years' => array_keys($years),
        ];
    }

    public function absolutePreviewPath(string $storedPath): string
    {
        return Storage::disk('local')->path($storedPath);
    }

    private function loadSheet(string $absolutePath)
    {
        $reader = $this->makeReader($absolutePath);
        $spreadsheet = $reader->load($absolutePath);

        return $spreadsheet->getSheet(0);
    }

    private function makeReader(string $absolutePath): IReader
    {
        $reader = IOFactory::createReaderForFile($absolutePath);
        $reader->setReadDataOnly(true);

        return $reader;
    }

    private function cellString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            if (is_float($value) && floor($value) === $value) {
                return (string) (int) $value;
            }

            return (string) $value;
        }

        return trim((string) $value);
    }

    private function normalizeLabel(string $value): string
    {
        $value = Str::of($value)->ascii()->lower()->value();
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private function matchHeader(string $header): ?string
    {
        $normalized = $this->normalizeLabel($header);
        if ($normalized === '') {
            return null;
        }

        static $map = null;
        if ($map === null) {
            $map = [];
            $fields = array_merge(self::REQUIRED_FIELDS, self::OPTIONAL_FIELDS);
            foreach (['fr', 'en', 'ar'] as $locale) {
                foreach ($fields as $field) {
                    $label = $this->normalizeLabel((string) __("cod.fields.$field", [], $locale));
                    if ($label !== '') {
                        $map[$label] = $field;
                    }
                }
            }
        }

        return $map[$normalized] ?? null;
    }

    /**
     * @return array{
     *     types: array<string, int>,
     *     statuses: array<string, int>,
     *     sites: array<string, int>,
     *     locations: array<string, int>,
     *     departments: array<string, int>,
     *     existing_numbers: array<string, bool>
     * }
     */
    private function loadReferences(): array
    {
        return [
            'types' => $this->referenceMap(CodType::query()->get()),
            'statuses' => $this->referenceMap(CodStatus::query()->get()),
            'sites' => $this->referenceMap(Site::query()->get()),
            'locations' => $this->referenceMap(Location::query()->get()),
            'departments' => $this->referenceMap(Department::query()->get()),
            'existing_numbers' => Cod::query()
                ->whereNotNull('number_year')
                ->whereNotNull('number_seq')
                ->get(['number_year', 'number_seq'])
                ->mapWithKeys(static fn (Cod $cod): array => [$cod->number_year.'-'.$cod->number_seq => true])
                ->all(),
        ];
    }

    /**
     * @param  iterable<int, mixed>  $models
     * @return array<string, int|array{ambiguous: true}>
     */
    private function referenceMap(iterable $models): array
    {
        $map = [];
        foreach ($models as $model) {
            $candidates = [];
            $code = trim((string) ($model->code ?? ''));
            if ($code !== '') {
                $candidates[] = $code;
            }
            foreach (['fr', 'en', 'ar'] as $locale) {
                $name = trim((string) $model->getAttribute('name_'.$locale));
                if ($name !== '') {
                    $candidates[] = $name;
                }
            }

            $id = (int) $model->getKey();
            foreach ($candidates as $candidate) {
                $key = $this->normalizeLabel($candidate);
                if ($key === '') {
                    continue;
                }
                if (! array_key_exists($key, $map)) {
                    $map[$key] = $id;

                    continue;
                }
                if ($map[$key] !== $id) {
                    $map[$key] = ['ambiguous' => true];
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<string, int|array{ambiguous: true}>  $map
     * @param  list<string>  $rowErrors
     */
    private function resolveReference(mixed $value, array $map, string $field, array &$rowErrors, bool $required): ?int
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            if ($required) {
                $rowErrors[] = __('cod_import.errors.required', ['field' => $field]);
            }

            return null;
        }

        $key = $this->normalizeLabel($text);
        if ($key === '' || ! array_key_exists($key, $map)) {
            $rowErrors[] = __('cod_import.errors.unknown_reference', ['field' => $field, 'value' => $text]);

            return null;
        }

        $resolved = $map[$key];
        if (is_array($resolved)) {
            $rowErrors[] = __('cod_import.errors.ambiguous_reference', ['field' => $field, 'value' => $text]);

            return null;
        }

        return $resolved;
    }

    /**
     * @param  array<string, int|array{ambiguous: true}>  $map
     */
    private function resolveReferenceOptional(string $value, array $map): ?int
    {
        $key = $this->normalizeLabel($value);
        if ($key === '' || ! array_key_exists($key, $map)) {
            return null;
        }

        $resolved = $map[$key];

        return is_array($resolved) ? null : $resolved;
    }

    /**
     * @return array{year:int,seq:int}|null
     */
    private function parseNumber(string $number, string $pattern): ?array
    {
        $regex = $this->patternToRegex($pattern);

        if ($regex !== null && preg_match($regex, $number, $matches) === 1) {
            $year = (int) $matches['year'];
            $seq = (int) $matches['seq'];
            if ($year >= 1900 && $year <= 9999 && $seq >= 0) {
                return ['year' => $year, 'seq' => $seq];
            }
        }

        if (preg_match('/(\d{4})\D+(\d+)/u', $number, $matches) === 1) {
            $year = (int) $matches[1];
            $seq = (int) $matches[2];
            if ($year >= 1900 && $year <= 9999) {
                return ['year' => $year, 'seq' => $seq];
            }
        }

        return null;
    }

    private function patternToRegex(string $pattern): ?string
    {
        if (! str_contains($pattern, '{YYYY}') || ! str_contains($pattern, '{SEQ:')) {
            return null;
        }

        $quoted = preg_quote($pattern, '/');
        // preg_quote() escapes the ":" of {SEQ:4}, which would stop the
        // placeholder expansion below. Unescape it before replacing.
        $quoted = str_replace('\\:', ':', $quoted);
        $quoted = str_replace('\\{YYYY\\}', '(?P<year>\d{4})', $quoted);
        $quoted = preg_replace('/\\\\\{SEQ:(\d+)\\\\\}/', '(?P<seq>\d+)', $quoted) ?? $quoted;

        return '/^'.$quoted.'$/u';
    }

    /**
     * @param  list<string>  $rowErrors
     */
    private function parseDate(mixed $value, string $field, array &$rowErrors, bool $required): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            if ($required) {
                $rowErrors[] = __('cod_import.errors.required', ['field' => $field]);
            }

            return null;
        }

        $date = $this->parseDateValue($text, ['d/m/Y', 'Y-m-d']);
        if ($date === null) {
            $rowErrors[] = __('cod_import.errors.invalid_date', ['field' => $field, 'value' => $text]);

            return null;
        }

        return $date->format('Y-m-d');
    }

    /**
     * @param  list<string>  $rowErrors
     */
    private function parseTime(mixed $value, string $field, array &$rowErrors, bool $required): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            if ($required) {
                $rowErrors[] = __('cod_import.errors.required', ['field' => $field]);
            }

            return null;
        }

        $text = str_replace('h', ':', $text);
        if (! preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $text, $matches)) {
            $rowErrors[] = __('cod_import.errors.invalid_time', ['field' => $field, 'value' => $text]);

            return null;
        }

        $hour = (int) $matches[1];
        $minute = (int) $matches[2];
        $second = isset($matches[3]) ? (int) $matches[3] : 0;
        if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59 || $second < 0 || $second > 59) {
            $rowErrors[] = __('cod_import.errors.invalid_time', ['field' => $field, 'value' => $text]);

            return null;
        }

        return sprintf('%02d:%02d:%02d', $hour, $minute, $second);
    }

    /**
     * @param  list<string>  $rowErrors
     */
    private function parseDateTime(mixed $value, string $field, array &$rowErrors, bool $required): ?CarbonInterface
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            if ($required) {
                $rowErrors[] = __('cod_import.errors.required', ['field' => $field]);
            }

            return null;
        }

        $timezone = (string) config('cod.display_timezone', 'Africa/Algiers');
        $date = $this->parseDateValue($text, ['d/m/Y H:i', 'd/m/Y H:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'], $timezone);
        if ($date !== null) {
            return $date;
        }

        $dateOnly = $this->parseDateValue($text, ['d/m/Y', 'Y-m-d'], $timezone);
        if ($dateOnly !== null) {
            return $dateOnly->startOfDay();
        }

        $rowErrors[] = __('cod_import.errors.invalid_datetime', ['field' => $field, 'value' => $text]);

        return null;
    }

    /**
     * @param  list<string>  $formats
     */
    private function parseDateValue(string $value, array $formats, string $timezone = 'UTC'): ?CarbonImmutable
    {
        foreach ($formats as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value, $timezone);
            } catch (\Throwable) {
                $date = false;
            }
            if ($date === false) {
                try {
                    $date = CarbonImmutable::createFromFormat($format, $value, $timezone);
                } catch (\Throwable) {
                    $date = false;
                }
            }
            if ($date instanceof CarbonImmutable && $date->format($format) === $value) {
                return $date;
            }
        }

        // Allow Excel numeric date values if encountered.
        if (is_numeric($value)) {
            try {
                $dt = ExcelDate::excelToDateTimeObject((float) $value);

                return CarbonImmutable::instance($dt)->setTimezone($timezone);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function parseBoolean(mixed $value, bool $required): ?bool
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return $required ? null : null;
        }

        $normalized = $this->normalizeLabel($text);
        $truthy = ['1', 'true', 'yes', 'y', 'o', 'oui', 'vrai', 'نعم', 'naam'];
        $falsy = ['0', 'false', 'no', 'n', 'non', 'faux', 'لا', 'la'];

        if (in_array($normalized, $truthy, true)) {
            return true;
        }
        if (in_array($normalized, $falsy, true)) {
            return false;
        }

        return null;
    }

    private function isAnonymousLabel(string $value): bool
    {
        $normalized = $this->normalizeLabel($value);
        if ($normalized === '') {
            return false;
        }

        $labels = [
            $this->normalizeLabel((string) __('cod.list.anonymous', [], 'fr')),
            $this->normalizeLabel((string) __('cod.list.anonymous', [], 'en')),
            $this->normalizeLabel((string) __('cod.list.anonymous', [], 'ar')),
        ];

        return in_array($normalized, $labels, true);
    }

    /**
     * @param  list<string>  $rowErrors
     */
    private function nullableText(mixed $value, int $max, string $field, array &$rowErrors): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $max) {
            $rowErrors[] = __('cod_import.errors.too_long', ['field' => $field, 'max' => $max]);
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function isEmptyRow(array $raw): bool
    {
        foreach ($raw as $value) {
            if (trim((string) ($value ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }
}
