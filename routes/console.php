<?php

use App\Services\Ai\FalGateway;
use App\Services\Jackpot\VideoRenderService;
use App\Services\Media\AssetIngestService;
use Illuminate\Support\Facades\Storage;
use App\Services\Ai\DemoAiVideo;
use Illuminate\Support\Facades\DB;
use App\Services\Shows;
use App\Services\SubscriptionPlans;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('sleeve:jackpot-pair {master} {cover} {--start=0 : Start time in seconds}', function (AssetIngestService $media, VideoRenderService $renderer) {
    $master = realpath($this->argument('master'));
    $cover = realpath($this->argument('cover'));
    $start = $this->option('start');
    if (! $master || ! is_file($master) || ! in_array(mime_content_type($master), ['audio/mpeg', 'audio/wav', 'audio/x-wav', 'audio/wave'], true)) {
        $this->error('Choose a local MP3 or WAV master.');

        return 1;
    }
    if (! $cover || ! is_file($cover) || ! in_array(mime_content_type($cover), ['image/png', 'image/jpeg'], true)
        || ! ($size = @getimagesize($cover)) || max($size[0], $size[1]) > 6000) {
        $this->error('Choose local PNG or JPEG artwork up to 6000 px per side.');

        return 1;
    }
    if (! is_numeric($start) || $start < 0 || $start > 3600) {
        $this->error('Use a non-negative start time in seconds, up to 3600.');

        return 1;
    }
    $ms = (int) round((float) $start * 1000);
    $metadata = $media->extractMetadata($master);
    if (empty($metadata['has_audio']) || ($metadata['duration_ms'] ?? 0) < $ms + 15000) {
        $this->error('Choose a start time with at least 15 seconds of audio remaining.');

        return 1;
    }
    $paths = $renderer->coverPair($master, $cover, $ms, fn ($variant) => $this->info("Rendering $variant..."));
    foreach ($paths as $variant => $path) {
        $this->line($variant.'  '.Storage::disk('local')->path($path));
    }

    return 0;
})->purpose('Render two private animated cover MP4s locally from an audio file and artwork');

Artisan::command('sleeve:plans', function () {
    $euro = static fn (int $cents) => number_format($cents / 100, 2);
    $rows = [];
    foreach (SubscriptionPlans::PLANS as $name => $plan) {
        $model = SubscriptionPlans::economics($name);
        $rows[] = [
            $name, $euro($plan['price']), $euro($model['fee']), $euro($plan['overhead']),
            $euro($model['average']), $euro($plan['credits']), $euro($model['contribution']), $euro($model['atLimit']),
            $plan['price'] ? round($model['atLimit'] * 100 / $plan['price'], 1).'%' : '-',
        ];
    }
    $this->info('Monthly simulation per account in EUR, excluding VAT and fixed costs.');
    $this->table(['Plan', 'Price', 'Fees', 'Other costs', 'AI avg', 'AI cap', 'Net avg', 'Net at cap', 'Margin at cap'], $rows);
})->purpose('Estimate subscription contribution at expected and maximum AI usage');

Artisan::command('sleeve:check-albums', function () {
    if (! Schema::hasColumn('albums', 'release_type')) {
        $this->error('Missing albums.release_type. Check the database connection and run php artisan migrate.');

        return 1;
    }

    if (! Schema::hasColumns('album_tracks', ['master_status', 'master_attempt', 'master_path', 'master_metrics', 'use_master'])) {
        $this->error('Missing album mastering columns. Run php artisan migrate.');

        return 1;
    }
    $this->info('Album release types and mastering are available.');

    return 0;
})->purpose('Verify Album Creator release types and mastering columns');

Artisan::command('sleeve:shows-expire', function () {
    $this->info(Shows::expire().' proposed show(s) expired.');
})->purpose('Release pledges of proposed shows that missed their deadline');
Schedule::command('sleeve:shows-expire')->everyMinute();

Artisan::command('sleeve:publish-sites', function () {
    $this->info(\App\Services\SiteRevisions::publishDue().' site revisions published.');
    \App\Services\SiteUpdates::recover();
})->purpose('Publish approved artist site revisions at their scheduled time');
Schedule::command('sleeve:publish-sites')->everyMinute();

Artisan::command('sleeve:provision-demo', function () {
    if (! app()->environment('production') || ! config('demo-account.provision')) {
        $this->info('Production demo provisioning skipped.');

        return 0;
    }

    return $this->call('db:seed', [
        '--class' => \Database\Seeders\DemoAccountSeeder::class,
        '--force' => true,
        '--no-interaction' => true,
    ]);
})->purpose('Prepare the private prototype artist on production deploys');

Artisan::command('sleeve:demo-account {--verify-existing : Verify the configured local demo account}', function () {
    if (! app()->environment('local')) {
        $this->error('The default demo account is only available in the local environment.');
        return 1;
    }
    $email = config('demo-account.email');
    $password = config('demo-account.password');
    if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! is_string($password) || strlen($password) < 12) {
        $this->error('Configure TEST_EMAIL and TEST_PASSWORD (at least 12 characters).');
        return 1;
    }
    $user = \App\Models\User::firstOrCreate(['email' => $email], [
        'name' => 'Test Artist', 'password' => \Illuminate\Support\Facades\Hash::make($password),
    ]);
    if (! $user->wasRecentlyCreated) {
        if ($this->option('verify-existing')) {
            $user->markEmailAsVerified();
            $this->info('Verified the configured local demo account; its password was preserved.');
            return 0;
        }
        $this->info('The account already exists; its password and verification status were preserved.');
        return 0;
    }
    $user->markEmailAsVerified();
    $this->info('Created a verified local artist account. Credentials are configured in TEST_EMAIL / TEST_PASSWORD.');
    return 0;
})->purpose('Create the opt-in local demo account without resetting an existing user');

Artisan::command('sleeve:ai {operation} {action=submit} {--prompt=} {--input=} {--request-id=} {--live : Explicitly authorize a paid submission}', function (FalGateway $gateway) {
    $operation = $this->argument('operation');
    $action = $this->argument('action');
    try {
        if ($action === 'submit') {
            if (config('sleeve-ai.mode') === 'fal' && ! $this->option('live')) {
                $this->error('Live submissions require --live. Use only authorized media.');
                return 1;
            }
            $input = ['prompt' => $this->option('prompt')];
            if ($file = $this->option('input')) {
                if (! is_file($file) || ! is_readable($file) || filesize($file) > 10_000_000) {
                    throw new \RuntimeException('Provide a readable JSON input file under 10 MB.');
                }
                $input = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($input)) {
                    throw new \RuntimeException('Input must be a JSON object.');
                }
            }
            $result = $gateway->submit($operation, $input);
        } elseif ($action === 'status' || $action === 'result') {
            $result = $gateway->{$action}($operation, (string) $this->option('request-id'));
        } else {
            throw new \RuntimeException('Action must be submit, status, or result.');
        }
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return 0;
    } catch (\Throwable $error) {
        $this->error($error instanceof \Illuminate\Validation\ValidationException
            ? implode(' ', $error->validator->errors()->all()) : $error->getMessage());
        return 1;
    }
})->purpose('Submit or inspect a Sleeve AI operation; paid submissions require --live');

Artisan::command('sleeve:demo-video {action=status} {--slot=A} {--prompt=} {--image=} {--audio=} {--live : Authorize one real paid fal generation} {--replace : Replace the selected demo slot}', function (DemoAiVideo $demo) {
    $slot = (string) $this->option('slot');
    $frame = match ($slot) {
        'A' => resource_path('js/assets/ai-ref-intro-a.webp'),
        'B' => resource_path('js/assets/ai-ref-intro-b.webp'),
        'body' => resource_path('js/assets/ai-ref-body.webp'),
        default => resource_path('js/assets/mira.webp'),
    };
    try {
        $result = match ($this->argument('action')) {
            'status' => DB::table('demo_ai_videos')->get(['slot', 'provider', 'model', 'request_id', 'status', 'generated_at', 'ad_path'])->all(),
            'submit' => $this->option('live')
                ? $demo->submit(
                    $slot,
                    (string) $this->option('prompt'),
                    (string) ($this->option('image') ?: $frame),
                    (bool) $this->option('replace'),
                )
                : throw new \RuntimeException('A paid fal request requires --live and authorized source media.'),
            'sync' => $demo->sync($slot),
            'render' => $demo->renderAds($this->option('audio') ?: null),
            default => throw new \RuntimeException('Action must be status, submit, sync or render.'),
        };
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return 0;
    } catch (\Throwable $error) {
        $this->error($error instanceof \Illuminate\Validation\ValidationException
            ? implode(' ', $error->validator->errors()->all()) : $error->getMessage());
        return 1;
    }
})->purpose('Prepare authentic fal-generated AI video intros/body and render the demo A/B ads');
