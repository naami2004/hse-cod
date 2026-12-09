<?php

namespace App\Models\Concerns;

/**
 * Trilingual reference labels (`name_fr`, `name_en`, `name_ar`) with a French
 * fallback (architecture §9.3). Never used for free text, only reference data.
 */
trait HasReferenceNames
{
    public function displayName(?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();

        if (! in_array($locale, ['fr', 'en', 'ar'], true)) {
            $locale = 'fr';
        }

        $value = $this->getAttribute('name_'.$locale);

        return filled($value) ? $value : (string) $this->getAttribute('name_fr');
    }
}
