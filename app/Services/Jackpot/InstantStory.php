<?php

namespace App\Services\Jackpot;

use App\Services\ReleaseIdentity;
use App\Services\SiteAutomation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class InstantStory
{
    public function render(int $release, int $masterId, int $coverId, int $ms): array
    {
        $song = DB::table('releases as r')->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->where('r.id', $release)->firstOrFail(['r.artist_id', 'r.title', 'a.name']);
        $master = StudioSequence::asset($release, $song->artist_id, $masterId, ['master', 'mastered']);
        $cover = StudioSequence::asset($release, $song->artist_id, $coverId, ['cover']);
        abort_if($ms < 0 || $ms + 15000 > $master->duration_ms, 422, 'Choose a full 15-second excerpt.');
        $source = $master->role === 'master' ? $masterId : DB::table('mastering_candidates')
            ->where('asset_id', $masterId)->value('source_asset_id');
        $track = DB::table('release_tracklist')->where('release_id', $release)->where('source_asset_id', $source)->first();
        $package = json_decode(DB::table('distribution_revisions')->where('release_id', $release)->latest('revision')->value('package') ?? '{}', true);
        $approved = collect($package['tracks'] ?? [])->firstWhere('master_asset_id', $masterId);
        $title = $approved['title'] ?? $track?->title ?? $song->title;
        $artist = $approved['primary_artist'] ?? $track?->primary_artist ?? $song->name;
        $identity = DB::table('release_hubs')->where('release_id', $release)->value('visual_identity');
        $hex = json_decode($identity ?? '{}', true)['accent'] ?? '';
        if (! is_string($hex) || ! preg_match('/^#[a-f0-9]{6}$/iD', $hex)) {
            $hex = app(ReleaseIdentity::class)->artworkColor($cover->object_key) ?? throw new RuntimeException('Unreadable artwork.');
        }
        $hash = hash('sha256', json_encode([$title, $artist, $hex, $cover->sha256, $master->sha256, $ms], JSON_THROW_ON_ERROR));
        $disk = Storage::disk('local');
        $key = "jackpot-preview/story/v2/$release/$hash.mp4";
        $path = $disk->path($key);
        Cache::lock("story:$release:$hash", 100)->block(30, function () use ($disk, $key, $cover, $master, $title, $artist, $hex, $ms) {
            if ($disk->exists($key)) {
                return;
            }
            $temp = sys_get_temp_dir().'/sleeve-story-'.bin2hex(random_bytes(12));
            File::makeDirectory($temp, 0700);
            try {
                $this->card($disk->path($cover->object_key), $title, $artist, $hex, "$temp/card.png");
                $frames = app(StoryWaveform::class)->frames($disk->path($master->object_key), $ms, self::NAVY);
                $filters = '[0:v]format=yuv420p,loop=loop=-1:size=1:start=0,setpts=N/(30*TB)[background];[2:v]scale=512:144:flags=area,format=yuv420p[strip];'
                    .'[background][strip]overlay=104:858:shortest=1,format=yuv420p[out]';
                Process::input($frames)->timeout(70)->run([config('media.ffmpeg'), '-nostdin', '-v', 'error', '-filter_complex_threads', '2',
                    '-framerate', '30', '-protocol_whitelist', 'file', '-i', "$temp/card.png",
                    '-ss', (string) ($ms / 1000), '-t', '15', '-protocol_whitelist', 'file', '-i', $disk->path($master->object_key),
                    '-f', 'image2pipe', '-framerate', '30', '-c:v', 'png', '-threads', '1', '-i', 'pipe:0',
                    '-filter_complex', $filters, '-map', '[out]', '-map', '1:a:0', '-map_metadata', '-1', '-t', '15',
                    '-c:v', 'libx264', '-preset', 'ultrafast', '-crf', '19', '-threads', '3', '-c:a', 'aac', '-b:a', '192k',
                    '-movflags', '+faststart', "$temp/story.mp4"])->throw();
                app(VideoRenderService::class)->validateExport("$temp/story.mp4", ['width' => 720, 'height' => 1280], false);
                if (! $disk->putFileAs(dirname($key), "$temp/story.mp4", basename($key), 'private')) {
                    throw new RuntimeException('Story save failed.');
                }
            } finally {
                File::deleteDirectory($temp);
            }
        });

        return compact('hex', 'path');
    }

    private const NAVY = 0x101F3E;

    private function card(string $path, string $title, string $artist, string $hex, string $output): void
    {
        $art = imagecreatefromstring(file_get_contents($path));
        if (! $art) {
            throw new RuntimeException('Unreadable cover.');
        }
        $image = imagecreatetruecolor(720, 1280);
        // Diffuse the artwork into a soft backdrop, tinted by the release identity.
        $wash = imagecreatetruecolor(36, 64);
        imagefill($wash, 0, 0, hexdec(substr($hex, 1)));
        imagecopyresampled($wash, $art, 0, 0, 0, 0, 36, 64, imagesx($art), imagesy($art));
        for ($i = 0; $i < 16; $i++) {
            imagefilter($wash, IMG_FILTER_GAUSSIAN_BLUR);
        }
        for ($y = 0; $y < 64; $y++) {
            for ($x = 0; $x < 36; $x++) {
                $sample = sprintf('#%06x', imagecolorat($wash, $x, $y));
                $tint = SiteAutomation::blend($sample, $hex, 55);
                $shade = SiteAutomation::blend($tint, '#071127', (int) round(8 + 79 * ($y / 63) ** 1.65));
                imagesetpixel($wash, $x, $y, hexdec(substr($shade, 1)));
            }
        }
        imagecopy($image, imagescale($wash, 720, 1280, IMG_BICUBIC), 0, 0, 0, 0, 720, 1280);
        for ($i = 32; $i > 0; $i -= 2) {
            $this->rounded($image, 72 - $i, 188 - $i, 576 + 2 * $i, 848 + 2 * $i, 40 + $i, 0x7C071127);
        }
        $this->rounded($image, 72, 180, 576, 848, 40, 0x5BE9F2FF);
        $this->rounded($image, 74, 182, 572, 844, 38, self::NAVY);
        $ratio = 512 / max(imagesx($art), imagesy($art));
        $w = max(1, (int) round(imagesx($art) * $ratio));
        $h = max(1, (int) round(imagesy($art) * $ratio));
        imagecopyresampled($image, $art, 360 - intdiv($w, 2), 468 - intdiv($h, 2), 0, 0, $w, $h, imagesx($art), imagesy($art));
        // Mask the artwork corners without cropping the sleeve.
        for ($i = 0; $i < 20; $i++) {
            $cut = 20 - (int) round(sqrt(400 - (19.5 - $i) ** 2));
            if ($cut === 0) {
                continue;
            }
            foreach ([212 + $i, 723 - $i] as $y) {
                imageline($image, 104, $y, 103 + $cut, $y, self::NAVY);
                imageline($image, 616 - $cut, $y, 615, $y, self::NAVY);
            }
        }
        $this->line($image, $title, 795, 33, 0xFFFFFF, true);
        $this->line($image, $artist, 841, 22, 0xBBD4F2, false);
        $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
        $x = 0;
        $letters = [];
        foreach (str_split('sleeve') as $letter) {
            $letters[$x] = $letter;
            $x += imagettfbbox(33, 0, $font, $letter)[2] - 3;
        }
        $left = 360 - intdiv($x + 16, 2);
        foreach ($letters as $dx => $letter) {
            imagettftext($image, 33, 0, $left + $dx, 1112, 0xFFFFFF, $font, $letter);
        }
        imagefilledellipse($image, $left + $x + 10, 1108, 10, 10, 0x8ACBFC);
        imagepng($image, $output);
    }

    private function rounded(\GdImage $image, int $x, int $y, int $width, int $height, int $radius, int $color): void
    {
        for ($i = 0; $i < $height; $i++) {
            $dy = max(0, $radius - min($i, $height - 1 - $i) - .5);
            $pad = (int) round($radius - sqrt($radius ** 2 - $dy ** 2));
            imageline($image, $x + $pad, $y + $i, $x + $width - $pad - 1, $y + $i, $color);
        }
    }

    private function line(\GdImage $image, string $text, int $y, int $size, int $color, bool $bold): void
    {
        $font = '/usr/share/fonts/truetype/dejavu/DejaVuSans'.($bold ? '-Bold' : '').'.ttf';
        $text = preg_replace('/\s+/u', ' ', trim($text));
        $value = $text;
        while (($width = imagettfbbox($size, 0, $font, $value)[2]) > 510) {
            if ($size > 17) {
                $size--;

                continue;
            }
            $text = mb_substr($text, 0, -1);
            $value = $text.'…';
        }
        imagettftext($image, $size, 0, 104, $y, $color, $font, $value);
    }
}
