<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Server-side fallback for COD photo processing (see config `cod.images`).
 *
 * The browser compresses first; every stored attachment still passes through
 * here: EXIF orientation is applied and EXIF metadata is dropped by the
 * re-encode, the long side is capped, and JPEG quality is lowered in steps
 * (never below the configured floor) until the target size is met. Output is
 * JPEG — except when the source needs transparency, where PNG is kept —
 * so exports (mPDF) always receive a format they can embed. HEIC/HEIF files
 * GD cannot decode (no Imagick on the server) are stored as uploaded; the
 * client-side step converts them where the browser supports it.
 */
final class CodImageProcessor
{
    /** @var array<string, string> */
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'image/heif' => 'heic',
    ];

    /**
     * @return array{contents: string, mime: string, extension: string, width: int, height: int, processed: bool}
     */
    public function process(UploadedFile $photo): array
    {
        $config = (array) config('cod.images', []);
        $path = $photo->getRealPath();
        $contents = $path ? (string) file_get_contents($path) : '';
        $mime = (string) $photo->getMimeType();

        if ($contents === '') {
            throw new RuntimeException('Unable to read the uploaded photo.');
        }

        $image = @imagecreatefromstring($contents);

        if ($image === false) {
            // GD cannot decode HEIC/HEIF here: keep the client's file as-is.
            if (in_array($mime, ['image/heic', 'image/heif'], true) && isset(self::EXTENSIONS[$mime])) {
                return [
                    'contents' => $contents,
                    'mime' => $mime,
                    'extension' => self::EXTENSIONS[$mime],
                    'width' => 0,
                    'height' => 0,
                    'processed' => false,
                ];
            }

            throw new RuntimeException('Unable to process the uploaded photo.');
        }

        try {
            $image = $this->applyOrientation($image, $path);

            if (! imageistruecolor($image)) {
                imagepalettetotruecolor($image);
            }

            $width = imagesx($image);
            $height = imagesy($image);
            $keepPng = $this->hasTransparency($image, $width, $height);
            [$targetW, $targetH, $needsResize] = $this->targetDimensions(
                $width,
                $height,
                strlen($contents),
                $config
            );

            if ($needsResize) {
                $resized = $this->resize($image, $targetW, $targetH, $keepPng);
                imagedestroy($image);
                $image = $resized;
                $width = $targetW;
                $height = $targetH;
            }

            if ($keepPng) {
                $encoded = $this->encodePng($image);

                return [
                    'contents' => $encoded,
                    'mime' => 'image/png',
                    'extension' => 'png',
                    'width' => $width,
                    'height' => $height,
                    'processed' => true,
                ];
            }

            $encoded = $this->encodeJpegWithinTarget($image, $config);

            // Never let processing grow a file that needed no resize/format
            // change: keep the original bytes (still EXIF-rotated if needed,
            // because then the re-encode above is the rotated one).
            $mustReencode = $needsResize
                || $mime !== 'image/jpeg'
                || $this->orientationOf($path) !== 1;

            if (! $mustReencode && strlen($encoded) >= strlen($contents)) {
                return [
                    'contents' => $contents,
                    'mime' => 'image/jpeg',
                    'extension' => 'jpg',
                    'width' => $width,
                    'height' => $height,
                    'processed' => false,
                ];
            }

            return [
                'contents' => $encoded,
                'mime' => 'image/jpeg',
                'extension' => 'jpg',
                'width' => $width,
                'height' => $height,
                'processed' => true,
            ];
        } finally {
            imagedestroy($image);
        }
    }

    /**
     * @return array{0: int, 1: int, 2: bool} target width, height, resize needed
     */
    private function targetDimensions(int $width, int $height, int $bytes, array $config): array
    {
        $maxLong = (int) ($config['max_long_side'] ?? 1600);
        $long = max($width, $height);
        $overBytes = (int) ($config['resize_if_over_bytes'] ?? 2 * 1024 * 1024);

        if ($long <= $maxLong && $bytes <= $overBytes) {
            return [$width, $height, false];
        }

        $scale = $maxLong / $long;

        // Resolution floor: never shrink below 800x600 (600x800 in portrait).
        $minLong = (int) ($config['min_long_side'] ?? 800);
        $minShort = (int) ($config['min_short_side'] ?? 600);
        $floor = $width >= $height
            ? max($minLong / $width, $minShort / $height)
            : max($minShort / $width, $minLong / $height);
        $scale = max($scale, min(1.0, $floor));

        return [
            max(1, (int) round($width * $scale)),
            max(1, (int) round($height * $scale)),
            true,
        ];
    }

    private function resize(object $image, int $width, int $height, bool $keepAlpha): object
    {
        $canvas = imagecreatetruecolor($width, $height);

        if ($keepAlpha) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
        } else {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
        }

        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        return $canvas;
    }

    private function encodeJpegWithinTarget(object $image, array $config): string
    {
        $target = (int) ($config['target_bytes'] ?? 300 * 1024);
        $quality = (int) ($config['quality'] ?? 80);
        $step = max(1, (int) ($config['quality_step'] ?? 5));
        $floor = (int) ($config['min_quality'] ?? 70);

        $encoded = '';
        while (true) {
            $encoded = $this->encodeJpeg($image, $quality);

            if (strlen($encoded) <= $target || $quality <= $floor) {
                break;
            }

            $quality = max($floor, $quality - $step);
        }

        return $encoded;
    }

    private function encodeJpeg(object $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    private function encodePng(object $image): string
    {
        ob_start();
        imagepng($image, null, 6);

        return (string) ob_get_clean();
    }

    private function hasTransparency(object $image, int $width, int $height): bool
    {
        // Sample at most ~200x200 points: enough to detect real transparency
        // without scanning a 12-megapixel buffer pixel by pixel.
        $stepX = max(1, intdiv($width, 200));
        $stepY = max(1, intdiv($height, 200));

        for ($y = 0; $y < $height; $y += $stepY) {
            for ($x = 0; $x < $width; $x += $stepX) {
                $alpha = (imagecolorat($image, $x, $y) >> 24) & 0x7F;

                if ($alpha > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    private function orientationOf(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        $exif = @exif_read_data($path);

        return is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    }

    private function applyOrientation(object $image, string $path): object
    {
        $orientation = $this->orientationOf($path);

        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if ($rotated !== $image) {
            imagedestroy($image);
            $image = $rotated;
        }

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return $image;
    }
}
