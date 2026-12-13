<?php

namespace App\Services;

use App\Services\Jackpot\StudioSequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class SiteMerch
{
    public static function available(int $artist)
    {
        return DB::table('merch_products as m')
            ->join('releases as r', 'r.id', '=', 'm.release_id')
            ->join('release_hubs as h', 'r.id', '=', 'h.release_id')
            ->where('m.artist_id', $artist)->where('r.artist_id', $artist)->where('r.published', true)
            ->select(['m.*', 'h.public_token', 'h.site_token', 'r.title'])->orderByDesc('m.id');
    }

    public static function products(int $artist, ?array $ids = null, ?string $token = null): array
    {
        return self::available($artist)->when($ids !== null, fn ($q) => $q->whereIn('m.id', $ids))
            ->get()->filter(fn ($p) => self::current($p))->map(function ($p) use ($token) {
                $recipe = json_decode($p->site_recipe ?? '{}', true);
                $image = $token ? "/artists/$token/merch/$p->id" : "/api/v1/merch/$p->id/mockup";

                return ['id' => $p->id, 'image' => $image, 'title' => $p->title, 'kind' => $p->product_type,
                    'price' => (float) $p->price_eur, 'pickup' => (bool) $p->allow_concert_pickup, 'ppi' => $recipe['ppi'] ?? null];
            })->values()->all();
    }

    public static function current(object $product): bool
    {
        $recipe = json_decode($product->site_recipe ?? '{}', true);

        if ($product->site_sku && ($recipe['hub'] ?? null) !== ($product->site_token ?? $product->public_token)) {
            return false;
        }

        return Storage::disk(config('media.disk'))->exists($product->mockup_url);
    }

    // The final shot is already approved for public playback. Never read private album uploads.
    private static function frame(object $hub): \GdImage
    {
        $export = DB::table('media_exports as e')->join('render_jobs as j', 'e.render_job_id', '=', 'j.id')
            ->join('jackpot_timelines as t', 'j.timeline_id', '=', 't.id')->join('jackpot_projects as p', 't.project_id', '=', 'p.id')
            ->where('j.id', $hub->render_job_id)->where('p.release_id', $hub->release_id)
            ->where('j.status', 'completed')->where('e.duration_ms', 15000)->first(['e.export_url', 't.timeline_data']);
        abort_unless($export && StudioSequence::canPublish($hub->release_id, $export->timeline_data)
            && str_starts_with($export->export_url, 'exports/') && Storage::disk('local')->exists($export->export_url), 422, 'The public preview is unavailable.');
        $command = new Process([config('media.ffmpeg'), '-nostdin', '-v', 'error', '-threads', '1', '-protocol_whitelist', 'file',
            '-ss', '12.4', '-f', 'mov', '-i', Storage::disk('local')->path($export->export_url),
            '-frames:v', '1', '-an', '-vf', 'crop=min(iw\,ih):min(iw\,ih),scale=min(1800\,iw):-1', '-f', 'image2pipe', '-vcodec', 'png', '-']);
        $command->setTimeout(12);
        $frame = $command->run() === 0 ? @imagecreatefromstring($command->getOutput()) : false;
        abort_unless($frame && imagesx($frame) >= 450, 422, 'The print needs a preview at least 450 pixels wide. Choose a higher-resolution export.');

        return $frame;
    }

    public static function generate(object $hub, array $policy, array $selected): array
    {
        $ids = [];
        $frame = null;
        $offers = DB::table('merch_products')->where('artist_id', $hub->artist_id)
            ->where('release_id', $hub->release_id)->whereIn('id', $selected)->whereNotNull('site_sku')
            ->pluck('site_recipe', 'id')->map(fn ($json) => json_decode($json, true));
        foreach (['shirt', 'poster'] as $kind) {
            if (! $policy[$kind]) {
                continue;
            }
            $price = (int) $policy[$kind.'Price'];
            $recipe = ['hub' => $hub->site_token ?? $hub->public_token, 'kind' => $kind, 'price' => $price, 'pickup' => (bool) $policy['pickup'],
                'garment' => $kind === 'shirt' ? $policy['garment'] : 'paper', 'placement' => $kind === 'shirt' ? $policy['placement'] : 'center'];
            $sku = hash('sha256', json_encode($recipe));
            // Keep historical offers intact. Only replace the selected price/pickup for this artwork.
            $matching = $offers->filter(fn ($offer) => $offer['hub'] === $recipe['hub'] && $offer['kind'] === $kind
                && $offer['garment'] === $recipe['garment'] && $offer['placement'] === $recipe['placement']);
            $selected = array_diff($selected, $matching->keys()->all());
            $disk = Storage::disk(config('media.disk'));
            $existing = DB::table('merch_products')->where('site_sku', $sku)->first();
            if ($existing && $disk->exists($existing->mockup_url) && $disk->exists($existing->print_artwork_url)) {
                $ids[] = $existing->id;

                continue;
            }
            $frame ??= self::frame($hub);
            $art = self::render($frame, $recipe, $hub->title);
            $prefix = 'merch/'.$hub->release_id.'/'.$sku;
            $print = $existing?->print_artwork_url ?? $prefix.'_print.png';
            $mockup = $existing?->mockup_url ?? $prefix.'_mockup.png';
            $missing = array_values(array_filter([$print, $mockup], fn ($path) => ! $disk->exists($path)));
            if ($missing) {
                DB::afterRollBack(fn () => $disk->delete($missing));
            }
            foreach ($missing as $path) {
                abort_unless($disk->put($path, $art[$path === $print ? 'print' : 'mockup'], 'private'), 503, 'Unable to save artwork.');
            }
            if ($existing) {
                $ids[] = $existing->id;

                continue;
            }
            $ids[] = DB::table('merch_products')->insertGetId([
                'site_sku' => $sku, 'site_recipe' => json_encode([...$recipe, 'ppi' => $art['ppi'], 'width_mm' => $art['width']]),
                'artist_id' => $hub->artist_id, 'release_id' => $hub->release_id, 'product_type' => $kind,
                'price_eur' => $price, 'allow_concert_pickup' => $recipe['pickup'], 'print_artwork_url' => $print,
                'mockup_url' => $mockup, 'dpi_verified' => $art['ppi'] >= 300, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return [...$ids, ...$selected];
    }

    private static function render(\GdImage $frame, array $recipe, string $title): array
    {
        $shirt = $recipe['kind'] === 'shirt';
        $chest = $recipe['placement'] === 'chest';
        $black = $recipe['garment'] === 'black';
        $print = imagecreatetruecolor(2480, 3508);
        imagesavealpha($print, true);
        imagefill($print, 0, 0, $shirt ? imagecolorallocatealpha($print, 0, 0, 0, 127) : 0xF6F3EA);
        $ink = $black ? 0xFFFFFF : 0x141519;
        $width = min(imagesx($frame), $chest ? 680 : 1800);
        $x = $chest ? 1620 : (int) ((2480 - $width) / 2);
        $y = $shirt ? 200 : 1450 - (int) ($width / 2);
        imagecopyresampled($print, $frame, $x, $y, 0, 0, $width, $width, imagesx($frame), imagesy($frame));
        $font = collect([resource_path('fonts/DejaVuSans.ttf'), '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
            '/usr/share/fonts/dejavu-sans-fonts/DejaVuSans.ttf'])->first(fn ($path) => is_readable($path));
        abort_unless($font, 503, 'Merch requires a TrueType font.');
        $size = $chest ? 44 : 112;
        do {
            $bounds = imagettfbbox($size, 0, $font, $title);
            $length = $bounds[2] - $bounds[0];
            if ($length <= ($chest ? 780 : 2150)) {
                break;
            }
            $size -= 2;
        } while ($size > 10);
        abort_if($size <= 10, 422, 'The release title is too long for this layout.');
        $center = $x + $width / 2;
        imagettftext($print, $size, 0, (int) ($center - $length / 2), $shirt ? $y + $width + 2 * $size : 2820, $ink, $font, $title);
        imageresolution($print, 300, 300);
        $preview = imagecreatetruecolor(900, 900);
        imagefill($preview, 0, 0, 0xE6E6E3);
        if ($shirt) {
            $cloth = $black ? 0x222324 : 0xFDFDFD;
            imagefilledpolygon($preview, [250, 100, 365, 68, 535, 68, 650, 100, 840, 310, 707, 430, 649, 380, 660, 820, 240, 820, 251, 380, 193, 430, 60, 310], $cloth);
            imagefilledellipse($preview, 450, 68, 170, 95, 0xE6E6E3);
            imagearc($preview, 450, 68, 192, 120, 0, 180, 0x888888);
            imageline($preview, 240, 802, 660, 802, 0x888888);
            imagecopyresampled($preview, $print, 296, 193, 0, 0, 308, 436, 2480, 3508);
        } else {
            imagefilledrectangle($preview, 178, 65, 722, 835, 0x222324);
            imagecopyresampled($preview, $print, 186, 76, 0, 0, 528, 748, 2480, 3508);
        }
        $mm = $width * 25.4 / 300;

        return ['print' => self::png($print), 'mockup' => self::png($preview), 'width' => round($mm, 1),
            'ppi' => (int) round($width * 25.4 / $mm)];
    }

    private static function png(\GdImage $image): string
    {
        ob_start();
        imagepng($image, null, 4);

        return ob_get_clean();
    }
}
