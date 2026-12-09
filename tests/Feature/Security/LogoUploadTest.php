<?php

namespace Tests\Feature\Security;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Security review: the company logo is written to a storage disk that may be
 * exposed by the web server, so the stored file name must never come from the
 * client and its extension must reflect the detected image type.
 */
class LogoUploadTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            AppSetting::KEY_COD_NUMBER_PATTERN => 'COD-{YYYY}-{SEQ:4}',
            AppSetting::KEY_DEFAULT_THEME => 'modern',
            AppSetting::KEY_DEPARTMENT_LINK_TTL_DAYS => 28,
        ], $overrides);
    }

    public function test_the_stored_logo_extension_comes_from_the_detected_mime_type(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        // Valid PNG bytes with a client file name that is not an image
        // extension. Laravel's `mimes` rule inspects the bytes, so validation
        // passes; the stored name must still be `logo.png`.
        $path = tempnam(sys_get_temp_dir(), 'hse-logo-');
        imagepng(imagecreatetruecolor(20, 20), $path);
        $file = new UploadedFile($path, 'logo.html', 'image/png', null, true);

        try {
            $this->actingAs($admin)
                ->put(route('admin.settings.update'), $this->payload(['company_logo' => $file]))
                ->assertSessionHasNoErrors();
        } finally {
            @unlink($path);
        }

        $stored = array_map(
            static fn (string $path): string => basename($path),
            Storage::disk('public')->allFiles('company'),
        );

        $this->assertContains('logo.png', $stored);
        $this->assertNotContains('logo.html', $stored);
        $this->assertSame('company/logo.png', AppSetting::getValue(AppSetting::KEY_COMPANY_LOGO_PATH));
    }

    public function test_a_non_image_file_is_rejected_and_nothing_is_stored(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $file = UploadedFile::fake()->create('shell.php', 8, 'application/x-php');

        $this->actingAs($admin)
            ->from(route('admin.settings.index'))
            ->put(route('admin.settings.update'), $this->payload(['company_logo' => $file]))
            ->assertRedirect(route('admin.settings.index'))
            ->assertSessionHasErrors('company_logo');

        $this->assertSame([], Storage::disk('public')->allFiles('company'));
    }
}
