<?php

namespace Database\Factories;

use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\CodType;
use App\Models\Department;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Relies on the seeded reference data (sites, locations, types, statuses).
 *
 * @extends Factory<Cod>
 */
class CodFactory extends Factory
{
    protected $model = Cod::class;

    private static int $sequence = 0;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $location = Location::query()->where('code', 'TFT_USINE')->firstOrFail();

        return [
            'cod_type_id' => CodType::query()->where('code', 'anomalie')->value('id'),
            'status_id' => CodStatus::query()->where('code', CodStatus::CODE_LANCE)->value('id'),
            'site_id' => $location->site_id,
            'location_id' => $location->getKey(),
            'observed_date' => now()->toDateString(),
            'observed_time' => '10:30',
            'observation' => fake()->sentence(),
            'hse_informed' => true,
            'observer_name' => fake()->name(),
            'observer_department_id' => Department::query()->where('code', 'HSE')->value('id'),
            'initiator_id' => User::factory(),
            'is_anonymous' => false,
        ];
    }

    /**
     * Numbering columns are guarded, so they are forced here.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (Cod $cod): void {
            if ($cod->number === null) {
                $seq = 9000 + (++self::$sequence);
                $year = (int) ($cod->created_at?->year ?? now()->year);

                $cod->forceFill([
                    'number' => sprintf('COD-%d-T%05d', $year, $seq),
                    'number_year' => $year,
                    'number_seq' => $seq,
                ]);
            }
        });
    }

    public function anonymous(): static
    {
        return $this->state(fn (): array => [
            'initiator_id' => null,
            'is_anonymous' => true,
            'observer_name' => null,
            'observer_department_id' => null,
        ]);
    }

    public function status(string $code): static
    {
        return $this->state(fn (): array => [
            'status_id' => CodStatus::query()->where('code', $code)->value('id'),
        ]);
    }

    public function site(string $code): static
    {
        return $this->state(function () use ($code): array {
            $site = Site::query()->where('code', $code)->firstOrFail();

            return [
                'site_id' => $site->getKey(),
                'location_id' => Location::query()->where('site_id', $site->getKey())->value('id'),
            ];
        });
    }
}
