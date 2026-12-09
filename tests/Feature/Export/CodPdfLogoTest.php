<?php

namespace Tests\Feature\Export;

use App\Models\AppSetting;
use App\Models\Cod;
use App\Services\ExportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Logo sizing for the exported COD card (root cause: mPDF ignored the CSS
 * descendant selector and printed the uploaded PNG at its intrinsic size).
 */
class CodPdfLogoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Store a real PNG on the public disk and point the setting at it.
     */
    private function storeLogo(int $width = 802, int $height = 753): void
    {
        Storage::fake('public');

        $png = imagecreatetruecolor($width, $height);
        imagefill($png, 0, 0, imagecolorallocate($png, 26, 143, 209));
        ob_start();
        imagepng($png);
        $bytes = (string) ob_get_clean();
        imagedestroy($png);

        Storage::disk('public')->put('branding/logo.png', $bytes);

        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_COMPANY_LOGO_PATH],
            ['value' => 'branding/logo.png', 'type' => 'file'],
        );
    }

    /**
     * Render the card template through the real ExportService view data.
     */
    private function renderCard(): string
    {
        $service = app(ExportService::class);
        $viewData = new ReflectionMethod($service, 'viewData');
        $viewData->setAccessible(true);

        $cod = Cod::factory()->create();

        return view('exports.cod-pdf', $viewData->invoke($service, $cod))->render();
    }

    public function test_a_landscape_logo_is_scaled_to_a_twenty_millimetre_longest_side(): void
    {
        $this->assertSame(
            ['width' => '20.00', 'height' => '18.78'],
            ExportService::logoBox(802, 753),
        );
    }

    public function test_a_wide_logo_keeps_its_ratio(): void
    {
        $this->assertSame(
            ['width' => '20.00', 'height' => '5.00'],
            ExportService::logoBox(400, 100),
        );
    }

    public function test_a_tall_logo_keeps_its_ratio(): void
    {
        $this->assertSame(
            ['width' => '5.00', 'height' => '20.00'],
            ExportService::logoBox(100, 400),
        );
    }

    public function test_a_square_logo_fills_the_box(): void
    {
        $this->assertSame(
            ['width' => '20.00', 'height' => '20.00'],
            ExportService::logoBox(1, 1),
        );
    }

    public function test_a_zero_dimension_returns_null(): void
    {
        $this->assertNull(ExportService::logoBox(0, 100));
    }

    public function test_the_rendered_card_sizes_the_uploaded_logo_to_twenty_millimetres_at_the_top_left(): void
    {
        $this->storeLogo(802, 753);

        $html = $this->renderCard();

        // The header is forced LTR in every locale so the logo stays top-left.
        $this->assertStringContainsString('<table class="header" dir="ltr">', $html);
        // Explicit mm attributes, because mPDF sizes images from the file
        // when it cannot resolve a CSS width/height.
        $this->assertStringContainsString('width="20.00mm"', $html);
        $this->assertStringContainsString('height="18.78mm"', $html);
        $this->assertStringContainsString('style="width: 20.00mm; height: 18.78mm;"', $html);
    }

    public function test_the_header_stays_left_to_right_in_an_arabic_export(): void
    {
        app()->setLocale('ar');
        $this->storeLogo(802, 753);

        $html = $this->renderCard();

        $this->assertStringContainsString('<html lang="ar" dir="rtl">', $html);
        $this->assertStringContainsString('<table class="header" dir="ltr">', $html);
        $this->assertStringContainsString('width="20.00mm"', $html);
    }

    public function test_no_logo_is_rendered_when_the_stored_file_is_missing(): void
    {
        Storage::fake('public');
        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_COMPANY_LOGO_PATH],
            ['value' => 'branding/missing.png', 'type' => 'file'],
        );

        $html = $this->renderCard();

        $this->assertStringNotContainsString('<img', $html);
    }
}
