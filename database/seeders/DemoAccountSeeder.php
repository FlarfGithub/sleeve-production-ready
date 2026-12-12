<?php

namespace Database\Seeders;

use App\Models\Album;
use App\Models\User;
use App\Services\Media\AlbumMedia;
use App\Services\Media\AssetIngestService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Explicitly seeded artist workspace. Never run as part of DatabaseSeeder. */
final class DemoAccountSeeder extends Seeder
{
    public function run(AssetIngestService $ingest, AlbumMedia $media): void
    {
        $email = strtolower(getenv('SLEEVE_DEMO_EMAIL') ?: 'demo@sleeve.test');
        if (! preg_match('/^[a-z0-9][a-z0-9_-]{0,40}@sleeve\.test$/D', $email)) {
            throw new RuntimeException('Use a fictional address such as demo@sleeve.test.');
        }
        if (User::where('email', $email)->exists()) {
            $this->command?->warn('Account already exists. No data or credentials changed.');

            return;
        }

        $password = getenv('SLEEVE_DEMO_PASSWORD') ?: $this->command?->secret('Demo password (15–72 bytes)');
        if (! is_string($password) || strlen(trim($password)) < 15 || strlen($password) > 72) {
            throw new RuntimeException('Supply a demo password of 15–72 bytes.');
        }
        $sample = json_decode(file_get_contents(base_path('contracts/demo.json')), true, flags: JSON_THROW_ON_ERROR);
        $disk = Storage::disk('local');
        $folder = 'albums/'.Str::uuid();
        $files = [];
        try {
            // The album owns independent copies, so later album edits cannot break Jackpot.
            if (! $disk->put("$folder/master.mp3", file_get_contents(base_path('resources/js/demo.mp3')))) {
                throw new RuntimeException('Could not store the demo track.');
            }
            Process::timeout(30)->run([
                'ffmpeg', '-v', 'error', '-i', base_path('resources/js/assets/mira.webp'),
                '-frames:v', '1', '-threads', '1', $disk->path("$folder/cover.png"),
            ])->throw();
            Process::timeout(30)->run([
                'ffmpeg', '-v', 'error', '-ss', '4', '-i', $disk->path("$folder/master.mp3"),
                '-t', '18', '-af', 'afade=t=in:d=0.4,afade=t=out:st=16:d=2', $disk->path("$folder/edit.mp3"),
            ])->throw();

            $uploads = [];
            foreach (['master.mp3', 'edit.mp3', 'cover.png'] as $name) {
                $uploads[$name] = new UploadedFile($disk->path("$folder/$name"), $name, test: true);
            }
            $duration = $media->duration($uploads['edit.mp3']);

            DB::transaction(function () use ($email, $password, $sample, $folder, $uploads, $duration, $ingest, &$files) {
                $now = now();
                $timestamps = ['created_at' => $now, 'updated_at' => $now];
                $user = User::create(['name' => $sample['artist'], 'email' => $email, 'password' => $password]);
                $user->markEmailAsVerified();
                $artist = DB::table('artists')->insertGetId([
                    'user_id' => $user->id, 'name' => $user->name,
                    'slug' => Str::slug($user->name).'-'.Str::lower(Str::random(12)),
                ] + $timestamps);
                $release = DB::table('releases')->insertGetId([
                    'artist_id' => $artist, 'title' => $sample['title'], 'release_type' => 'single', 'published' => false,
                ] + $timestamps);
                foreach (['master' => 'master.mp3', 'cover' => 'cover.png'] as $role => $name) {
                    $asset = $ingest->ingest($uploads[$name], $artist, $release, $role, true);
                    if (! $asset['existed']) {
                        $files[] = $asset['object_key'];
                    }
                    if ($role === 'master') {
                        $masterDuration = $asset['metadata']['duration_ms'];
                    }
                }

                $album = new Album(['title' => $sample['title'].' · Sessions', 'artist' => $user->name,
                    'release_date' => today()->addDays(14)->toDateString()]);
                $album->user_id = $user->id;
                $album->cover_path = "$folder/cover.png";
                $album->ready_at = $now;
                $album->save();
                $album->tracks()->createMany([
                    ['position' => 1, 'title' => $sample['title'], 'audio_path' => "$folder/master.mp3", 'duration_ms' => $masterDuration],
                    ['position' => 2, 'title' => $sample['title'].' (Short Edit)', 'audio_path' => "$folder/edit.mp3", 'duration_ms' => $duration],
                ]);

                $event = DB::table('events')->insertGetId([
                    'artist_id' => $artist, 'title' => $sample['title'].' Live',
                    'city' => $sample['event']['city'], 'venue_name' => $sample['event']['venue'],
                    'event_date' => max($sample['event']['date'], today()->addDays(30)->toDateString()),
                    'is_crowdfunded' => false, 'target_budget_eur' => 0, 'current_funded_eur' => 0, 'status' => 'draft',
                ] + $timestamps);
                DB::table('ticket_tiers')->insert([
                    'event_id' => $event, 'name' => 'Free admission', 'price_eur' => 0,
                    'platform_fee_cents' => 0, 'total_capacity' => 40, 'sold_count' => 0,
                ] + $timestamps);
            });
        } catch (Throwable $e) {
            $disk->deleteDirectory($folder);
            if ($files) {
                $disk->delete($files);
            }
            throw $e;
        }
        $this->command?->info("Private artist workspace created. Sign in at /login as $email.");
    }
}
