<?php

namespace Tests\Feature\I18n;

use Illuminate\Support\Arr;
use PHPUnit\Framework\TestCase;

/**
 * French is the reference: English and Arabic must expose exactly the same keys.
 */
class TranslationParityTest extends TestCase
{
    public function test_every_locale_has_the_same_files_and_keys_as_french(): void
    {
        $base = dirname(__DIR__, 3).'/lang';
        $reference = $this->keys($base.'/fr');

        $this->assertNotEmpty($reference);

        foreach (['en', 'ar'] as $locale) {
            $keys = $this->keys($base.'/'.$locale);

            $this->assertSame([], array_values(array_diff($reference, $keys)), "Missing keys in [{$locale}]");
            $this->assertSame([], array_values(array_diff($keys, $reference)), "Extra keys in [{$locale}]");
        }
    }

    public function test_no_translation_is_empty(): void
    {
        $base = dirname(__DIR__, 3).'/lang';

        foreach (['fr', 'en', 'ar'] as $locale) {
            foreach (glob($base.'/'.$locale.'/*.php') as $file) {
                foreach (Arr::dot(require $file) as $key => $value) {
                    $this->assertNotSame('', trim((string) $value), basename($file).":{$key} is empty in [{$locale}]");
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private function keys(string $directory): array
    {
        $keys = [];

        foreach (glob($directory.'/*.php') as $file) {
            foreach (array_keys(Arr::dot(require $file)) as $key) {
                $keys[] = basename($file, '.php').'.'.$key;
            }
        }

        sort($keys);

        return $keys;
    }
}
