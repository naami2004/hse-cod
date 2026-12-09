<?php

namespace Tests\Feature\Cod;

use App\Models\Cod;
use App\Models\User;
use App\Services\CodImageProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CodImageProcessingTest extends TestCase
{
    use CodTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
    }

    public function test_large_phone_photo_is_resized_and_compressed_when_the_cod_is_created(): void
    {
        // Photo-like 3200x2400 source: smooth gradient plus soft shapes, so a
        // quality-70 JPEG can reach the ~300 KB target after the resize.
        $photo = $this->makePhotoJpeg(3200, 2400);
        $originalSize = filesize($photo->getRealPath());
        $this->assertGreaterThan(1024 * 1024, $originalSize, 'fixture should start large');

        $this->actingAs(User::factory()->create())
            ->post(route('cods.store'), $this->validPayload(['photos' => [$photo]]))
            ->assertSessionHasNoErrors();

        $attachment = Cod::query()->sole()->attachments->sole();
        $stored = Storage::disk('private')->path($attachment->path);
        $info = getimagesize($stored);

        // Long side capped at 1600 px, aspect ratio kept, never upscaled.
        $this->assertSame(1600, max($info[0], $info[1]));
        $this->assertEqualsWithDelta(3200 / 2400, $info[0] / $info[1], 0.01);
        // Compressed towards the ~300 KB target and stored as JPEG.
        $this->assertLessThanOrEqual(350 * 1024, filesize($stored));
        $this->assertLessThan($originalSize, filesize($stored));
        $this->assertSame('image/jpeg', $attachment->mime_type);
        $this->assertSame(filesize($stored), $attachment->size_bytes);
    }

    public function test_a_small_png_with_transparency_is_not_upscaled_and_stays_png(): void
    {
        $photo = $this->makeTransparentPng(800, 600);

        $this->actingAs(User::factory()->create())
            ->post(route('cods.store'), $this->validPayload(['photos' => [$photo]]))
            ->assertSessionHasNoErrors();

        $attachment = Cod::query()->sole()->attachments->sole();
        $info = getimagesize(Storage::disk('private')->path($attachment->path));

        $this->assertSame([800, 600], [$info[0], $info[1]]);
        $this->assertSame('image/png', $attachment->mime_type);
    }

    public function test_gif_is_no_longer_accepted(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('cods.store'), $this->validPayload([
                'photos' => [UploadedFile::fake()->image('anim.gif', 40, 40)],
            ]))
            ->assertSessionHasErrors('photos.0');

        $this->assertSame(0, Cod::query()->count());
    }

    public function test_processor_keeps_an_undecodable_heic_as_fallback(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'heic');
        file_put_contents($path, "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00heic");
        $photo = new UploadedFile($path, 'photo.heic', 'image/heic', null, true);

        $result = app(CodImageProcessor::class)->process($photo);

        $this->assertFalse($result['processed']);
        $this->assertSame('image/heic', $result['mime']);
        $this->assertSame('heic', $result['extension']);
        @unlink($path);
    }

    private function makePhotoJpeg(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);

        // Smooth vertical gradient (row by row).
        for ($y = 0; $y < $height; $y++) {
            $ratio = $y / $height;
            $color = imagecolorallocate($image, (int) (70 + 120 * $ratio), (int) (110 + 60 * $ratio), (int) (170 - 80 * $ratio));
            imageline($image, 0, $y, $width, $y, $color);
        }

        // Soft shapes so the JPEG has photographic structure.
        mt_srand(42);
        for ($i = 0; $i < 300; $i++) {
            $color = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
            imagefilledellipse(
                $image,
                mt_rand(0, $width),
                mt_rand(0, $height),
                mt_rand(40, 220),
                mt_rand(40, 220),
                $color
            );
        }

        $path = tempnam(sys_get_temp_dir(), 'cod-photo-').'.jpg';
        imagejpeg($image, $path, 100);
        imagedestroy($image);

        return new UploadedFile($path, 'phone-photo.jpg', 'image/jpeg', null, true);
    }

    private function makeTransparentPng(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $transparent = imagecolorallocatealpha($image, 255, 0, 0, 64);
        imagefill($image, 0, 0, $transparent);
        $opaque = imagecolorallocate($image, 30, 90, 160);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, $opaque);

        $path = tempnam(sys_get_temp_dir(), 'cod-photo-').'.png';
        imagepng($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, 'screen.png', 'image/png', null, true);
    }
}
