<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class WorkspaceSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function captcha(): void
    {
        config(['services.hcaptcha.secret' => 'test-secret', 'services.hcaptcha.site_key' => 'test-site']);
        Http::preventStrayRequests();
        Http::fake(['https://api.hcaptcha.com/siteverify' => Http::response(['success' => true])]);
    }

    public function test_registration_captcha_and_signed_email_gate(): void
    {
        $this->captcha();
        Notification::fake();
        $data = ['email' => 'Artist@Example.test', 'name' => 'Artist',
            'password' => 'Long test password 2026!', 'password_confirmation' => 'Long test password 2026!',
            'terms_accepted' => true];
        $this->postJson('/api/auth/register', $data)->assertUnprocessable();
        $this->postJson('/api/auth/register', $data + ['captcha_token' => 'test-response'])
            ->assertOk()->assertJsonPath('redirect', '/verify-email');
        Http::assertSent(fn ($request) => $request->url() === 'https://api.hcaptcha.com/siteverify' && $request['sitekey'] === 'test-site');
        $user = User::where('email', 'artist@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->getJson('/api/v1/releases')->assertForbidden();
        $this->get('/verify-email/'.$user->id.'/'.sha1($user->email))->assertForbidden();
        $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->get($link)->assertRedirect('/workspace');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->getJson('/api/v1/releases')->assertOk()->assertExactJson(['releases' => []]);
    }

    public function test_password_reset_and_mfa_recovery_is_single_use(): void
    {
        $this->captcha();
        Notification::fake();
        $user = User::factory()->create(['email' => 'owner@example.test']);
        $this->postJson('/api/auth/forgot', ['email' => $user->email, 'captcha_token' => 'token'])->assertOk();
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token; return true;
        });
        $password = 'New artist password 2026!';
        $this->postJson('/api/auth/reset', ['email' => $user->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password])
            ->assertOk()->assertJsonPath('redirect', '/login');
        $this->assertTrue(Hash::check($password, $user->fresh()->password));
        $this->postJson('/api/auth/reset', ['email' => $user->email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password, 'captcha_token' => 'token'])->assertOk()->assertJsonPath('redirect', '/workspace');
        $secret = $this->postJson('/api/auth/mfa/begin', ['current_password' => $password])->assertOk()->json('secret');
        $code = app(Google2FA::class)->getCurrentOtp($secret);
        $recovery = $this->postJson('/api/auth/mfa/enable', ['current_password' => $password, 'code' => $code])->assertOk()->json('recovery_codes');
        $this->assertCount(8, $recovery);
        $this->postJson('/api/auth/logout')->assertOk();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password, 'captcha_token' => 'token'])->assertOk()->assertJsonPath('redirect', '/two-factor');
        $this->assertGuest();
        $this->postJson('/api/auth/challenge', ['code' => $code])->assertUnprocessable();
        $this->postJson('/api/auth/challenge', ['code' => $recovery[0]])->assertOk()->assertJsonPath('redirect', '/workspace');
        $this->assertAuthenticatedAs($user);
        $this->postJson('/api/auth/logout')->assertOk();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password, 'captcha_token' => 'token'])->assertOk();
        $this->postJson('/api/auth/challenge', ['code' => $recovery[0]])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_hub_rejects_untrusted_streaming_urls(): void
    {
        $this->actingAs(User::factory()->create());
        $release = $this->postJson('/api/v1/releases', ['title' => 'First', 'release_type' => 'single'])->assertCreated()->json('id');
        $hubApi = '/api/v1/releases/'.$release.'/hub';
        $choice = ['job_id' => 1, 'publication_consent' => true];
        foreach (['javascript:alert(1)', 'http://open.spotify.com/track/0123456789ABCDEFGHIJKL',
            'https://open.spotify.com.evil.example/track/0123456789ABCDEFGHIJKL',
            'https://open.spotify.com@evil.example/track/0123456789ABCDEFGHIJKL',
            'https://open.spotify.com/track/0123456789ABCDEFGHIJKL?redirect=https://evil.example',
            'https://open.spotify.com:443/track/0123456789ABCDEFGHIJKL'] as $unsafe) {
            $this->postJson($hubApi, $choice + ['streaming_links' => ['spotify' => $unsafe]])->assertUnprocessable()->assertJsonValidationErrors('streaming_links.spotify');
        }
        $this->postJson($hubApi, $choice + ['streaming_links' => ['other' => 'https://evil.example']])->assertUnprocessable()->assertJsonValidationErrors('streaming_links');
        $this->assertDatabaseCount('release_hubs', 0);
    }

    public function test_media_is_scoped_and_real_ab_video_exports_are_private(): void
    {
        if (!Process::run(['ffmpeg', '-version'])->successful() || !Process::run(['ffprobe', '-version'])->successful()) $this->markTestSkipped('FFmpeg required');
        // Independent PHPUnit processes must not clean each other's in-flight renders.
        $root = sys_get_temp_dir().'/sleeve-ab-'.bin2hex(random_bytes(12));
        mkdir($root,0700);
        $this->beforeApplicationDestroyed(fn () => \Illuminate\Support\Facades\File::deleteDirectory($root));
        config(['filesystems.disks.local.root'=>$root]);
        Storage::forgetDisk('local');
        $this->getJson('/api/v1/releases')->assertUnauthorized();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $this->actingAs($owner);
        $release = $this->postJson('/api/v1/releases', ['title' => 'First', 'release_type' => 'single'])->assertCreated()->json('id');
        $path = sys_get_temp_dir().'/sleeve-test-'.bin2hex(random_bytes(12));
        mkdir($path, 0700);
        try {
            $audio = $path.'/master.wav'; $cover = $path.'/cover.png';
            $this->assertTrue(Process::run(['ffmpeg','-hide_banner','-loglevel','error','-f','lavfi','-i','sine=frequency=440:duration=16','-y',$audio])->successful());
            $this->assertTrue(Process::run(['ffmpeg','-hide_banner','-loglevel','error','-f','lavfi','-i','color=c=red:s=320x320','-frames:v','1','-threads','1','-y',$cover])->successful());
            $upload = fn (int $release, string $role, string $source, string $filename) => $this->post('/api/v1/releases/'.$release.'/assets', [
                'file' => new UploadedFile($source, $filename, null, null, true), 'role' => $role, 'rights_consent' => '1',
            ], ['Accept' => 'application/json']);
            $master = $upload($release, 'master', $audio, 'master.wav')->assertCreated()->json('asset_id');
            $artwork = $upload($release, 'cover', $cover, 'cover.png')->assertCreated()->json('asset_id');
            $upload($release, 'master', $audio, 'master.wav')->assertOk()->assertJsonPath('asset_id', $master);
            $upload($release, 'cover', $audio, 'cover.png')->assertUnprocessable();
            $this->actingAs($other)->getJson('/api/v1/releases/'.$release.'/assets')->assertNotFound();
            $otherRelease = $this->postJson('/api/v1/releases', ['title' => 'Other', 'release_type' => 'single'])->assertCreated()->json('id');
            $otherCover = $upload($otherRelease, 'cover', $cover, 'cover.png')->assertCreated()->json('asset_id');
            $this->assertNotEquals($otherCover, $artwork);
            $this->actingAs($owner);
            $input = ['recipe_type' => 'moving_sleeve', 'asset_selections' => ['master' => ['id' => $master], 'cover' => ['id' => $otherCover]]];
            $this->postJson('/api/v1/releases/'.$release.'/jackpot', $input)->assertUnprocessable();
            $input['asset_selections']['cover']['id'] = $artwork;
            $this->postJson('/api/v1/releases/'.$release.'/jackpot', $input + ['music_cues' => ['chorus_start_ms' => 5000]])->assertUnprocessable();
            $project = $this->postJson('/api/v1/releases/'.$release.'/jackpot', $input)->assertAccepted()->json('project_id');
            // The sync queue executes the after-commit dispatch in this test.
            $jobs = DB::table('render_jobs')->orderBy('id')->get();
            $this->assertCount(2, $jobs);
            $this->assertSame(['A', 'B'], $jobs->pluck('variant_id')->all());
            $this->assertDatabaseCount('media_exports', 2);
            // A retried completed job must not create another export.
            $job = $jobs->first();
            $this->getJson('/api/demo/v1/releases/'.$release.'/assets')->assertNotFound();
            $this->getJson('/api/demo/v1/jackpot/'.$project)->assertNotFound();
            $this->getJson('/api/demo/v1/jobs/'.$job->id)->assertNotFound();
            $this->postJson('/api/demo/v1/campaign/links', [
                'project_id' => $project, 'variant_id' => 'A', 'destination_type' => 'release_hub',
            ])->assertNotFound();
            (new \App\Jobs\RenderVariantJob($job->id, $job->timeline_id, $job->variant_id))->handle(app(\App\Services\Jackpot\VideoRenderService::class));
            $this->assertDatabaseCount('media_exports', 2);
            $result = $this->getJson('/api/v1/jackpot/'.$project)->assertOk()->assertJsonPath('status', 'completed')->json('variants');
            $this->assertCount(2, $result);
            $batch = '/api/v1/releases/'.$release.'/projects';
            $this->getJson($batch)->assertOk()->assertJsonPath('projects.0.project_id', $project)
                ->assertJsonPath('projects.0.variants', $result)->assertJsonMissingPath('projects.0.variants.0.timeline_id');
            $this->actingAs($other)->getJson($batch)->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
            $this->actingAs($owner);
            $hashes = [];
            $openingFrames = [];
            foreach ($result as $variant) {
                $this->assertSame('/api/v1/jobs/'.$variant['job_id'].'/export', $variant['export_url']);
                $this->get($variant['export_url'])->assertOk()->assertHeader('Content-Type', 'video/mp4');
                $key = DB::table('media_exports')->where('render_job_id', $variant['job_id'])->value('export_url');
                $video = Storage::disk('local')->path($key);
                $probe = Process::run(['ffprobe','-v','error','-show_entries','format=duration:stream=codec_type,width,height','-of','json',$video]);
                $this->assertTrue($probe->successful());
                $metadata = json_decode($probe->output(), true);
                $this->assertEqualsWithDelta(15, (float) $metadata['format']['duration'], 0.1);
                $this->assertSame(1080, $metadata['streams'][0]['width']);
                $this->assertSame(1920, $metadata['streams'][0]['height']);
                $this->assertSame('audio', $metadata['streams'][1]['codec_type']);
                $hashes[] = hash_file('sha256', $video);
                $frame = Process::run(['ffmpeg','-hide_banner','-loglevel','error','-ss','0.5','-i',$video,'-map','0:v:0','-frames:v','1','-f','framemd5','-']);
                $this->assertTrue($frame->successful());
                $openingFrames[] = $frame->output();
                $this->actingAs($other)->get($variant['export_url'])->assertNotFound();
                $this->actingAs($owner);
            }
            $this->assertNotSame($hashes[0], $hashes[1]);
            $this->assertNotSame($openingFrames[0], $openingFrames[1]);
            $hubApi = '/api/v1/releases/'.$release.'/hub';
            $campaignApi = '/api/v1/releases/'.$release.'/campaign-links';
            $choice = ['job_id' => $result[0]['job_id'], 'publication_consent' => true];
            $this->postJson($hubApi, ['job_id' => $result[0]['job_id']])->assertUnprocessable();
            $this->postJson($campaignApi, ['job_id' => $result[0]['job_id']])->assertUnprocessable();
            $this->postJson('/api/v1/releases/'.$otherRelease.'/hub', $choice)->assertNotFound();
            $streaming = ['spotify' => 'https://open.spotify.com/track/0123456789ABCDEFGHIJKL',
                'apple_music' => 'https://music.apple.com/us/album/first/123456789?i=123456790',
                'youtube_music' => 'https://music.youtube.com/watch?v=AbC_123-XyZ'];
            $choice['streaming_links'] = $streaming;
            $hubUrl = $this->postJson($hubApi, $choice)->assertOk()->assertJsonPath('hub.streaming_links', $streaming)->json('hub.url');
            $dashboard = fn () => collect($this->getJson('/api/v1/releases')->assertOk()->json('releases'))->firstWhere('id', $release);
            $published = $dashboard();
            $this->assertNotNull($published['published_at']);
            $this->assertSame($choice['job_id'], $published['preview_job_id']);
            $this->postJson($hubApi, $choice)->assertOk()->assertJsonPath('hub.url', $hubUrl);
            $this->getJson('/highlights')->assertExactJson(['items' => []]);
            $this->postJson($hubApi, $choice + ['listed' => true])->assertOk()->assertJsonPath('hub.url', $hubUrl);
            $this->getJson('/highlights')->assertJsonCount(1, 'items')->assertJsonPath('items.0.url', $hubUrl)
                ->assertJsonMissingPath('items.0.export_url')->assertJsonMissingPath('items.0.job_id');
            $this->postJson($hubApi, $choice + ['listed' => false])->assertOk()->assertJsonPath('hub.url', $hubUrl);
            $this->getJson('/highlights')->assertExactJson(['items' => []]);
            $this->postJson($hubApi, $choice + ['listed' => true])->assertOk();
            $link = $this->postJson($campaignApi, ['job_id' => $result[0]['job_id']])->assertOk()->json('url');
            $this->postJson($campaignApi, ['job_id' => $result[0]['job_id']])->assertOk()->assertJsonPath('url', $link);
            $otherLink = $this->postJson($campaignApi, ['job_id' => $result[1]['job_id']])->assertOk()->json('url');
            $this->assertNotSame($link, $otherLink);
            $show = ['title' => 'Release show', 'city' => 'Bucharest', 'venue' => 'The Stage',
                'date' => now()->addWeek()->toDateString(), 'capacity' => 1];
            $eventId = $this->postJson('/api/v1/events', $show)->assertCreated()->json('id');
            $eventUrl = $this->postJson("/api/v1/events/$eventId/publish", ['publication_consent' => true])->assertOk()->json('url');
            $this->actingAs($other)->getJson($hubApi)->assertNotFound();
            $this->postJson($hubApi, $choice)->assertNotFound();
            $this->deleteJson($hubApi)->assertNotFound();
            $this->postJson($campaignApi, ['job_id' => $result[0]['job_id']])->assertNotFound();
            $this->postJson('/api/v1/releases/'.$otherRelease.'/hub', $choice)->assertUnprocessable();
            $otherEventId = $this->postJson('/api/v1/events', $show)->assertCreated()->json('id');
            $otherEventUrl = $this->postJson("/api/v1/events/$otherEventId/publish", ['publication_consent' => true])->assertOk()->json('url');
            $this->app['auth']->guard()->logout();
            $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\Inertia\Middleware::class)->version(request())];
            $this->get($hubUrl, $inertia)->assertOk()->assertJsonPath('component', 'Hub')
                ->assertJsonPath('props.previewUrl', $hubUrl.'/preview')->assertJsonPath('props.streamingLinks', $streaming)
                ->assertJsonPath('props.eventUrl', $eventUrl)->assertJsonMissingPath('props.release_id');
            $this->get($hubUrl.'/preview')->assertOk()->assertHeader('Content-Type', 'video/mp4');
            $this->getJson($result[0]['export_url'])->assertUnauthorized();
            $firstQuery = '?via='.basename($link);
            $secondQuery = '?via='.basename($otherLink);
            $this->head($link)->assertRedirect($hubUrl.$firstQuery);
            $this->assertDatabaseCount('campaign_events', 0);
            $this->get($link, ['User-Agent' => 'private-test', 'Referer' => 'https://example.test/secret'])->assertRedirect($hubUrl.$firstQuery);
            $this->get($link)->assertRedirect($hubUrl.$firstQuery);
            $this->get($otherLink)->assertRedirect($hubUrl.$secondQuery);
            $this->assertDatabaseCount('campaign_events', 3);
            $this->get($hubUrl.$secondQuery, $inertia)->assertOk()->assertJsonPath('props.eventUrl', $eventUrl.$secondQuery);
            $this->get($eventUrl.$secondQuery, $inertia)->assertOk()->assertJsonPath('props.via', basename($otherLink));
            $this->get($eventUrl.'/access'.$secondQuery)->assertRedirect('/login')->assertSessionHas('ticket.return', $eventUrl.$secondQuery);
            $this->assertSame($eventUrl.$secondQuery, \App\Http\Controllers\Auth\SessionController::verifiedDestination(app('request')));
            $booking = '/api/v1/event-reservations/'.basename($eventUrl);
            $via = ['via' => basename($otherLink)];
            $this->actingAs($other)->postJson('/api/v1/event-reservations/'.basename($otherEventUrl), $via)->assertOk();
            $this->assertDatabaseCount('campaign_events', 3);
            $reference = $this->postJson($booking, $via)->assertOk()->assertJsonPath('available', 0)->json('reference');
            $this->postJson($booking, ['via' => basename($link)])->assertOk()->assertJsonPath('reference', $reference);
            $this->assertDatabaseCount('campaign_events', 4);
            $this->assertSame(0, DB::table('campaign_events')->whereNotNull('event_data')->count());
            $links = collect($this->actingAs($owner)->getJson($hubApi)->assertOk()->json('links'))->keyBy('url');
            $this->assertSame(2, $links[$link]['visits']);
            $this->assertSame(1, $links[$otherLink]['visits']);
            $this->assertSame(0, $links[$link]['reservations']);
            $this->assertSame(1, $links[$otherLink]['reservations']);
            $changed = $choice;
            $changed['streaming_links'] = ['spotify' => $streaming['spotify']];
            $updatedHub = $this->postJson($hubApi, $changed)->assertOk()->assertJsonPath('hub.streaming_links', $changed['streaming_links'])->json('hub.url');
            $this->assertNotSame($hubUrl, $updatedHub);
            $this->getJson('/highlights')->assertJsonPath('items.0.url', $updatedHub);
            $this->get($hubUrl)->assertNotFound();
            $this->get($link)->assertNotFound();
            $this->actingAs($other)->deleteJson($booking)->assertOk();
            $this->postJson($booking, $via)->assertOk();
            $this->assertDatabaseCount('campaign_events', 4);
            $this->actingAs($owner);
            $this->get($updatedHub, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\Inertia\Middleware::class)->version(request())])->assertOk()->assertJsonPath('props.streamingLinks', $changed['streaming_links']);
            $this->deleteJson($hubApi)->assertOk()->assertJsonPath('hub', null);
            $unpublished = $dashboard();
            $this->assertNull($unpublished['published_at']);
            $this->assertNull($unpublished['preview_job_id']);
            $this->getJson('/highlights')->assertExactJson(['items' => []]);
            $this->get($updatedHub)->assertNotFound();
            $this->get($hubUrl)->assertNotFound();
            $this->get($hubUrl.'/preview')->assertNotFound();
            $this->get($link)->assertNotFound();
            $newHub = $this->postJson($hubApi, $choice)->assertOk()->json('hub.url');
            $this->assertNotSame($hubUrl, $newHub);
            $this->get($link)->assertNotFound();
            $this->get($newHub.'/preview')->assertOk();
            $this->actingAs($other)->getJson('/api/v1/jackpot/'.$project)->assertNotFound();
        } finally {
            foreach (glob($path.'/*') as $file) unlink($file);
            rmdir($path);
        }
    }
}
