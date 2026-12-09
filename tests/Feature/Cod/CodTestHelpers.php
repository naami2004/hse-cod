<?php

namespace Tests\Feature\Cod;

use App\Models\CodType;
use App\Models\Department;
use App\Models\Location;
use App\Services\AnonymousCaptcha;

trait CodTestHelpers
{
    /**
     * A valid identified COD payload built from the seeded reference data.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function validPayload(array $overrides = []): array
    {
        $location = Location::query()->where('code', 'TFT_USINE')->firstOrFail();

        return array_merge([
            'cod_type_id' => CodType::query()->where('code', 'anomalie')->value('id'),
            'site_id' => $location->site_id,
            'location_id' => $location->getKey(),
            'observed_date' => now()->toDateString(),
            'observed_time' => '09:15',
            'observation' => 'Flaque d\'huile devant la pompe P-101.',
            'immediate_corrective_actions' => 'Zone balisée.',
            'hse_informed' => '1',
            'improvement_proposal' => 'Installer un bac de rétention.',
            'observer_name' => 'Jean Observateur',
            'observer_department_id' => Department::query()->where('code', 'MN')->value('id'),
            'observer_service' => 'Mécanique',
        ], $overrides);
    }

    /**
     * Anonymous payload plus the session holding the expected captcha answer.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function anonymousPayload(array $overrides = []): array
    {
        $this->withSession([AnonymousCaptcha::SESSION_KEY => 7]);

        return $this->validPayload(array_merge([
            'observer_name' => 'Should Not Be Stored',
            'captcha' => '7',
            'website' => '',
        ], $overrides));
    }
}
