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

    public static function summary(object $product): array
    {
        return [
            'id' => $product->id,
            'kind' => $product->product_type,
            'price' => $product->price_eur,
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
        $artwork->text($text, $x, $y, function ($txt) use ($font, $size, $position, $printWidth) {
            $txt->file($font)->size($size)->color('#ffffff')->wrap($printWidth - 320)
                ->align(match ($position) {
                    'top-left' => 'left',
                    'top-right' => 'right',
                    default => 'center',
                }, $position === 'center' ? 'center' : 'top');
        });

        $artworkData = (string) $artwork->encode(new PngEncoder());

        $mockup = $manager->createImage(1200, 800)->fill('#f5f5f5');
        $mockupArtwork = $manager->decodeBinary($artworkData)->scaleDown(400, 500);
        $mockup->insert($mockupArtwork, alignment: 'center');
        $mockupData = (string) $mockup->encode(new PngEncoder());

        return [
            'artwork' => $artworkData,
            'mockup' => $mockupData,
            'print' => $artworkData,
        ];
    }
}
