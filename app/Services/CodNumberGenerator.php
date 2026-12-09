<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\Cod;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sequential COD number generation (architecture §3).
 *
 * The pattern comes from `app_settings.cod_number_pattern`, the sequence is
 * per year, and the `cods.number` unique index is the final safety net: the
 * caller retries when a collision happens.
 */
final class CodNumberGenerator
{
    /**
     * Reserve the next sequence for the year inside the caller transaction.
     *
     * The sequence never goes backwards: it is the highest of the numbers still
     * present and the floor left by a purge (`raiseFloor`).
     *
     * @return array{number: string, year: int, seq: int}
     */
    public function next(?int $year = null): array
    {
        $year ??= (int) now()->year;

        $lastSeq = DB::table('cods')
            ->where('number_year', $year)
            ->orderByDesc('number_seq')
            ->lockForUpdate()
            ->value('number_seq');

        $seq = max((int) $lastSeq, self::floor($year)) + 1;

        return [
            'number' => $this->format($this->pattern(), $year, $seq),
            'year' => $year,
            'seq' => $seq,
        ];
    }

    public static function floorKeyPrefix(): string
    {
        return 'cod_number_seq_floor_';
    }

    /**
     * Setting key holding the last used sequence of a year.
     */
    public static function floorKey(int $year): string
    {
        return self::floorKeyPrefix().$year;
    }

    public static function floor(int $year): int
    {
        return (int) AppSetting::getValue(self::floorKey($year), 0);
    }

    /**
     * Keep the numbering ahead of deleted rows: a purge raises the floor to the
     * highest sequence it removed, so a number is never reused.
     */
    public static function raiseFloor(int $year, int $sequence): void
    {
        if ($sequence <= self::floor($year)) {
            return;
        }

        AppSetting::query()->updateOrCreate(
            ['key' => self::floorKey($year)],
            ['value' => (string) $sequence, 'type' => 'int'],
        );
    }

    public function format(string $pattern, int $year, int $seq): string
    {
        $number = str_replace('{YYYY}', (string) $year, $pattern);

        return (string) preg_replace_callback(
            '/\{SEQ:(\d+)\}/',
            static fn (array $matches): string => str_pad((string) $seq, (int) $matches[1], '0', STR_PAD_LEFT),
            $number
        );
    }

    public function pattern(): string
    {
        $stored = AppSetting::getValue(AppSetting::KEY_COD_NUMBER_PATTERN);

        return filled($stored) ? (string) $stored : (string) config('cod.number.pattern');
    }

    /**
     * Persist a COD with a freshly generated number, retrying on collision.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createCod(array $attributes): Cod
    {
        $attempts = max(1, (int) config('cod.number.max_attempts', 3));
        $lastError = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                return DB::transaction(function () use ($attributes): Cod {
                    $reserved = $this->next();

                    // Numbering columns are guarded on the model, so they are
                    // set explicitly instead of being mass assigned.
                    $cod = new Cod($attributes);
                    $cod->forceFill([
                        'number' => $reserved['number'],
                        'number_year' => $reserved['year'],
                        'number_seq' => $reserved['seq'],
                    ]);
                    $cod->save();

                    return $cod;
                });
            } catch (QueryException $exception) {
                $lastError = $exception;

                if (! $this->isDuplicateNumber($exception)) {
                    throw $exception;
                }
            }
        }

        throw new RuntimeException('Unable to generate a unique COD number.', 0, $lastError);
    }

    private function isDuplicateNumber(QueryException $exception): bool
    {
        return $exception->getCode() === '23000'
            && str_contains(strtolower($exception->getMessage()), 'number');
    }
}
