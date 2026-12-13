<?php

namespace App\Services;

use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\PngEncoder;

final class Merch
{
    private const DPI = 300;
    private const PRINT_WIDTH_MM = 210;
    private const PRINT_HEIGHT_MM = 297;

    private static function mmToPx(float $mm): int
    {
        return (int) round($mm * self::DPI / 25.4);
    }

    private static function ink(string $background): string
    {
        [$red, $green, $blue] = array_map(static function (string $channel): float {
            $value = hexdec($channel) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($background, 1), 2));
        $luminance = 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;

        return $luminance > 0.179 ? '#000000' : '#ffffff';
    }

    public static function summary(object $product): array
    {
        return [
            'id' => $product->id,
            'kind' => $product->product_type,
            'price' => $product->price_eur,
            'release_title' => $product->release_title,
            'pickup' => (bool) $product->allow_concert_pickup,
            'mockup_url' => $product->mockup_url ? url('/api/v1/merch/'.$product->id.'/mockup') : null,
            'print_url' => $product->print_artwork_url ? url('/api/v1/merch/'.$product->id.'/print') : null,
            'dpi' => json_decode($product->site_recipe ?? '{}', true)['ppi'] ?? null,
            'width' => json_decode($product->site_recipe ?? '{}', true)['width_mm'] ?? null,
        ];
    }

    public static function generate(string $kind, array $design, object $release): array
    {
        $manager = new ImageManager(new Driver());

        $printWidth = self::mmToPx(self::PRINT_WIDTH_MM);
        $printHeight = self::mmToPx(self::PRINT_HEIGHT_MM);
        $artwork = $manager->createImage($printWidth, $printHeight)->fill($design['color']);

        $font = collect([
            resource_path('fonts/DejaVuSans.ttf'),
            '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/dejavu-sans-fonts/DejaVuSans.ttf',
        ])->first(fn ($path) => is_readable($path));
        abort_unless($font, 503, 'A TrueType font is required for merch rendering.');

        $text = $design['text'] ?? $release->title;
        $size = match ($design['size'] ?? 'medium') {
            'small' => 80,
            'large' => 160,
            default => 120,
        };
        $position = $design['position'] ?? 'center';
        $x = match ($position) {
            'top-left' => 160,
            'top-right' => $printWidth - 160,
            default => (int) round($printWidth / 2),
        };
        $y = $position === 'center' ? (int) round($printHeight / 2) : 160;
        $ink = self::ink($design['color']);
        $artwork->text($text, $x, $y, function ($txt) use ($font, $size, $position, $printWidth, $ink) {
            $txt->file($font)->size($size)->color($ink)->wrap($printWidth - 320)
                ->align(match ($position) {
                    'top-left' => 'left',
                    'top-right' => 'right',
                    default => 'center',
                }, $position === 'center' ? 'center' : 'top');
        });

        $print = $artwork->core()->native();
        imageresolution($print, self::DPI, self::DPI);
        $artworkData = (string) $artwork->encode(new PngEncoder());
        $mockupData = self::mockup($print, $kind === 'shirt');

        return [
            'artwork' => $artworkData,
            'mockup' => $mockupData,
            'print' => $artworkData,
        ];
    }

    public static function mockup(\GdImage $print, bool $shirt, bool $black = true): string
    {
        $preview = imagecreatetruecolor(900, 900);
        imagefill($preview, 0, 0, 0xE6E6E3);
        if ($shirt) {
            $cloth = $black ? 0x222324 : 0xFDFDFD;
            imagefilledpolygon($preview, [250, 100, 365, 68, 535, 68, 650, 100, 840, 310, 707, 430, 649, 380, 660, 820, 240, 820, 251, 380, 193, 430, 60, 310], $cloth);
            imagefilledellipse($preview, 450, 68, 170, 95, 0xE6E6E3);
            imagearc($preview, 450, 68, 192, 120, 0, 180, 0x888888);
            imageline($preview, 240, 802, 660, 802, 0x888888);
            imagecopyresampled($preview, $print, 296, 193, 0, 0, 308, 436, imagesx($print), imagesy($print));
        } else {
            imagefilledrectangle($preview, 178, 65, 722, 835, 0x222324);
            imagecopyresampled($preview, $print, 186, 76, 0, 0, 528, 748, imagesx($print), imagesy($print));
        }

        ob_start();
        imagepng($preview, null, 4);

        return ob_get_clean();
    }
}
