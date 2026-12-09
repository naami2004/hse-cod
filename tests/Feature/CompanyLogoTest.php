<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The logo uploaded in Administration > Paramètres must reach the browser even
 * when the `public/storage` symlink is missing, and the app must fall back to
 * the bundled SVG when nothing is stored.
 */
class CompanyLogoTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /**
     * A temp directory: the real `storage/` tree belongs to the web user and is
     * not writable from the account running the tests.
     */
    private string $publicRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->publicRoot = sys_get_temp_dir().'/hse-logo-test-'.bin2hex(random_bytes(6));

        config([
            'filesystems.disks.public.root' => $this->publicRoot,
            'filesystems.disks.public.url' => '/storage',
        ]);
        Storage::forgetDisk('public');
    }

    protected function tearDown(): void
    {
        Storage::forgetDisk('public');
        (new Filesystem)->deleteDirectory($this->publicRoot);

        parent::tearDown();
    }

    private function storeLogo(): void
    {
        Storage::disk('public')->put('company/logo.png', base64_decode(self::PNG));

        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_COMPANY_LOGO_PATH],
            ['value' => 'company/logo.png', 'type' => 'file'],
        );
    }

    public function test_the_logo_route_serves_the_uploaded_file(): void
    {
        $this->storeLogo();

        $this->get(route('brand.logo'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_the_logo_route_is_not_found_without_a_stored_file(): void
    {
        $this->get(route('brand.logo'))->assertNotFound();
    }

    public function test_the_logo_url_is_null_without_a_stored_file(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_COMPANY_LOGO_PATH],
            ['value' => 'company/logo.png', 'type' => 'file'],
        );

        $this->assertNull(AppSetting::companyLogoUrl());
    }

    public function test_the_guest_header_uses_the_uploaded_logo(): void
    {
        $this->storeLogo();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<img src="'.route('brand.logo'), false);
    }
}
