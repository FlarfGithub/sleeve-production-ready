<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Middleware;
use Tests\TestCase;

final class ArtistWebsiteTest extends TestCase
{
    use RefreshDatabase;

    private const PROFILE = ['name' => 'Night Train', 'bio' => 'Two voices from Cluj.'];
    private const CONSENT = ['publication_consent' => true];

    private function page(string $path): TestResponse
    {
        return $this->get($path, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(Middleware::class)->version(request()),
        ])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_merch_workspace_generates_a_mockup_and_keeps_print_files_private(): void
    {
        Storage::fake('local');
        $this->get('/workspace/merch')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->putJson('/api/v1/artist', self::PROFILE)->assertOk();
        $this->get('/workspace/merch', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(Middleware::class)->version(request()),
        ])->assertOk()->assertJsonPath('component', 'MerchWorkspace');
        $release = DB::table('releases')->insertGetId([
            'artist_id' => DB::table('artists')->where('user_id', auth()->id())->value('id'),
            'title' => 'Train at midnight', 'release_type' => 'single', 'published' => false,
        ]);
        $result = $this->postJson('/api/v1/merch', [
            'release_id' => $release, 'kind' => 'shirt', 'title' => 'Train',
            'design' => ['text' => 'Train', 'color' => '#153861'], 'price_eur' => 25, 'allow_pickup' => true,
        ])->assertCreated()->assertJsonPath('product.release_title', 'Train at midnight')
            ->assertJsonPath('product.pickup', true);
        $id = $result->json('id');
        $this->getJson('/api/v1/merch')->assertOk()->assertJsonPath('products.0', $result->json('product'));
        $this->get("/api/v1/merch/$id/mockup")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get("/api/v1/merch/$id/print")->assertOk()->assertDownload();
        $this->actingAs(User::factory()->create())->get("/api/v1/merch/$id/print")->assertNotFound();
    }

    public function test_profile_is_private_until_explicit_publication_and_revoked_urls_stay_dead(): void
    {
        $this->get('/workspace/artist')->assertRedirect('/login');
        $this->get('/workspace/site')->assertRedirect('/login');
        $this->putJson('/api/v1/artist', self::PROFILE)->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())
            ->postJson('/api/v1/artist/publish', self::CONSENT)->assertForbidden();

        $owner = User::factory()->create();
        $this->actingAs($owner);
        $this->get('/workspace/site', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(Middleware::class)->version(request()),
        ])->assertOk()->assertJsonPath('component', 'SiteBuilder');
        $this->page('/workspace/artist')->assertJsonPath('component', 'ArtistSettings')
            ->assertJsonPath('props.url', null)->assertJsonPath('props.releases', []);
        $this->postJson('/api/v1/artist/publish', self::CONSENT)->assertNotFound();
        $this->putJson('/api/v1/artist', ['name' => ' ', 'bio' => str_repeat('x', 1201)])
            ->assertJsonValidationErrors(['name', 'bio']);
        $this->putJson('/api/v1/artist', self::PROFILE + ['website_token' => Str::random(32)])
            ->assertOk()->assertJsonPath('url', null);
        $this->postJson('/api/v1/artist/publish')->assertJsonValidationErrors('publication_consent');
        $this->page('/workspace/artist')->assertJsonPath('props.profile', self::PROFILE)->assertJsonPath('props.url', null);
        $url = $this->postJson('/api/v1/artist/publish', self::CONSENT)->assertOk()->json('url');
        $this->assertMatchesRegularExpression('#^/artists/[A-Za-z0-9]{32}$#', $url);
        $this->postJson('/api/v1/artist/publish', self::CONSENT)->assertJsonPath('url', $url);
        $this->app['auth']->guard()->logout();
        $this->page($url)->assertJsonPath('component', 'Artist')->assertJsonPath('props.profile', self::PROFILE)
            ->assertJsonMissingPath('props.user_id')->assertJsonMissingPath('props.profile.id')->assertDontSee($owner->email);

        $this->actingAs(User::factory()->create());
        $this->putJson('/api/v1/artist', ['user_id' => $owner->id, 'name' => 'Other', 'bio' => null])->assertOk();
        $this->deleteJson('/api/v1/artist/publish', ['user_id' => $owner->id])->assertOk();
        $this->page($url)->assertJsonPath('props.profile', self::PROFILE);
        $this->actingAs($owner)->deleteJson('/api/v1/artist/publish')->assertOk()->assertJsonPath('url', null);
        $this->get($url)->assertNotFound();
        $this->postJson('/api/v1/artist/publish', self::CONSENT)->assertOk();
        $this->get($url)->assertNotFound();
    }

    public function test_preview_and_site_follow_only_this_artists_current_public_pages(): void
    {
        $this->actingAs(User::factory()->create());
        $this->hub('Other artist');
        $this->event('Other event');
        $this->actingAs(User::factory()->create());
        $this->putJson('/api/v1/artist', self::PROFILE)->assertOk();
        [$release, $hub] = $this->hub('First light');
        $this->page($hub)->assertJsonPath('props.artistUrl', null);
        $site = $this->postJson('/api/v1/artist/publish', self::CONSENT)->assertOk()->json('url');
        $this->page($hub)->assertJsonPath('props.artistUrl', $site);
        [$event, $show] = $this->event('Launch night');
        $this->postJson('/api/v1/releases', ['title' => 'Private', 'release_type' => 'ep', 'simulate_distribution' => true])->assertCreated();
        [$hidden] = $this->hub('Stale Hub');
        DB::table('releases')->where('id', $hidden)->update(['published' => false]);
        [$draft] = $this->event('Private show');
        DB::table('events')->where('id', $draft)->update(['status' => 'draft']);
        [$crowdfunded] = $this->event('Not a public ticket page');
        DB::table('events')->where('id', $crowdfunded)->update(['is_crowdfunded' => true]);

        foreach (['/workspace/artist', $site] as $path) {
            $this->page($path)->assertJsonCount(1, 'props.releases')->assertJsonCount(1, 'props.events')
                ->assertJsonPath('props.releases.0.url', $hub)->assertJsonPath('props.events.0.url', $show)
                ->assertJsonMissingPath('props.releases.0.render_job_id')->assertJsonMissingPath('props.events.0.id');
        }
        $this->deleteJson('/api/v1/events/'.$event.'/publish')->assertOk();
        $this->page($site)->assertJsonPath('props.events', []);
        $this->deleteJson('/api/v1/artist/publish')->assertOk();
        $this->page($hub)->assertJsonPath('props.artistUrl', null);
        $site = $this->postJson('/api/v1/artist/publish', self::CONSENT)->assertOk()->json('url');
        $this->deleteJson('/api/v1/releases/'.$release.'/hub')->assertOk();
        $this->page($site)->assertJsonPath('props.releases', []);
    }

    public function test_site_builder_follows_publications_and_rejects_invalid_options(): void
    {
        $this->actingAs(User::factory()->create());
        [, $other] = $this->hub('Another artist');
        $this->actingAs(User::factory()->create());
        $this->putJson('/api/v1/artist', self::PROFILE)->assertOk();
        [$first, $original] = $this->hub('Red');
        $url = $this->postJson('/api/v1/artist/publish', self::CONSENT)->json('url');
        $this->page($url)->assertJsonPath('props.design.featured', null)
            ->assertJsonPath('props.releases.0.url', $original);
        $this->travel(1)->minute();
        [, $recent] = $this->hub('Blue');
        $this->page($url)->assertJsonPath('props.releases.0.url', $recent);
        $design = ['featured' => $original, 'palette' => 'auto', 'font' => 'serif', 'popup' => false,
            'layout' => 'tour', 'shop' => 'https://nighttrain.bandcamp.com/merch'];
        foreach (['featured' => $other, 'shop' => 'https://not-a-shop.example/merch', 'font' => 'missing', 'palette' => 'invalid'] as $key => $value) {
            $this->putJson('/api/v1/artist', self::PROFILE + ['design' => [$key => $value] + $design])
                ->assertJsonValidationErrors('design.'.$key);
        }
        $this->putJson('/api/v1/artist', self::PROFILE + ['design' => $design])->assertOk();
        foreach ([$url, '/workspace/artist'] as $page) {
            $this->page($page)->assertJsonPath('props.design.featured', $original)
                ->assertJsonPath('props.design.shop', $design['shop'])->assertJsonPath('props.design.popup', false);
        }
        $this->deleteJson('/api/v1/releases/'.$first.'/hub')->assertOk();
        $this->page($url)->assertJsonPath('props.design.featured', null)->assertDontSee(basename($original));
    }

    public function test_public_identity_uses_published_video_and_audio_not_private_uploads(): void
    {
        $this->actingAs(User::factory()->create());
        [$release, $hub] = $this->hub('Crimson');
        $job = DB::table('release_hubs')->where('release_id', $release)->value('render_job_id');
        $this->deleteJson("/api/v1/releases/$release/hub")->assertOk();
        $disk = \Illuminate\Support\Facades\Storage::fake('local');
        $disk->makeDirectory('exports');
        $key = 'exports/test.mp4';
        \Illuminate\Support\Facades\Process::run(['ffmpeg','-v','error','-f','lavfi','-i',
            'color=black:s=96x160:r=5:d=15,drawbox=x=24:y=40:w=48:h=80:color=red:t=fill',
            '-f','lavfi','-i','sine=frequency=220:duration=15','-threads','1',$disk->path($key)])->throw();
        DB::table('media_exports')->insert(['timeline_id'=>DB::table('render_jobs')->where('id',$job)->value('timeline_id'), 'file_size_bytes'=>123, 'render_job_id'=>$job, 'export_url'=>$key, 'variant_id'=>'A', 'duration_ms'=>15000]);
        $hub = $this->postJson("/api/v1/releases/$release/hub", self::CONSENT + ['job_id'=>$job])->assertOk()->json('hub.url');
        $site = $this->postJson('/api/v1/artist/publish', self::CONSENT)->json('url');
        $identity = $this->page($site)->assertDontSee('exports/test.mp4')->json('props.releases.0.identity');
        $this->assertMatchesRegularExpression('/^#f[0-9a-f]0[0-9a-f]0[0-9a-f]$/', $identity['accent'] ?? '');
        $this->assertGreaterThan(0, $identity['energy']);
        $this->assertMatchesRegularExpression('/^#[0-9a-f]{6}$/', $identity['opening']);
        $this->assertSame($identity, $this->page($hub)->json('props.identity'));
    }

    public function test_hub_to_vip_reservation_keeps_campaign_and_confirms_the_show_once(): void
    {
        $owner = User::factory()->create();
        $fan = User::factory()->create();
        $this->actingAs($owner);
        [$release, $hub] = $this->hub('VIP release');
        $job = DB::table('release_hubs')->where('release_id', $release)->value('render_job_id');
        $timeline = DB::table('render_jobs')->where('id', $job)->value('timeline_id');
        DB::table('media_exports')->insert(['timeline_id' => $timeline, 'render_job_id' => $job,
            'variant_id' => 'A', 'export_url' => 'exports/fixture.mp4', 'duration_ms' => 15000, 'file_size_bytes' => 123]);
        $campaign = $this->postJson('/api/v1/releases/'.$release.'/campaign-links', ['job_id' => $job])->assertOk()->json('url');
        $via = basename($campaign);
        $id = $this->postJson('/api/v1/shows', ['title' => 'VIP night', 'city' => 'Cluj', 'venue' => 'Hall',
            'date' => now()->addWeek()->toDateString(), 'kind' => 'proposed', 'fixed_costs' => 100,
            'deadline' => now()->addDays(3)->toDateString(),
            'perks' => [['name' => 'Soundcheck', 'capacity' => 1]],
            'tiers' => [['name' => 'VIP', 'price' => 150, 'capacity' => 1, 'perk_cost' => 10,
                'perk' => 0, 'includes' => ['Soundcheck']]]])->assertCreated()->json('id');
        $show = $this->postJson('/api/v1/shows/'.$id.'/publish', self::CONSENT)->assertOk()->json('url');
        $this->page($hub)->assertJsonPath('props.eventUrl', $show)->assertJsonPath('props.eventKind', 'ticketed');
        $this->app['auth']->guard()->logout();
        $this->get($campaign)->assertRedirect($hub.'?via='.$via);
        $this->page($hub.'?via='.$via)->assertJsonPath('props.eventUrl', $show.'?via='.$via);
        $this->page($show.'?via='.$via)->assertJsonPath('props.via', $via)
            ->assertJsonPath('props.show.tiers.0.available', 1)->assertJsonPath('props.show.funding', 'proposed');
        $this->get($show.'/access?via='.$via)->assertRedirect('/login')
            ->assertSessionHas('ticket.return', $show.'?via='.$via);
        $reservation = '/api/v1/show-reservations/'.basename($show);
        $booking = ['tier' => DB::table('ticket_tiers')->where('event_id', $id)->value('id'), 'quantity' => 1, 'via' => $via];
        $this->postJson($reservation, $booking)->assertUnauthorized();
        $this->actingAs($fan)->postJson($reservation, $booking)->assertOk()
            ->assertJsonPath('passes.0.tier', 'VIP')->assertJsonPath('passes.0.status', 'confirmed');
        $this->postJson($reservation, $booking)->assertOk()->assertJsonCount(1, 'passes');
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseHas('events', ['id' => $id, 'funding_status' => 'confirmed', 'contribution_cents' => 13500]);
        $this->assertDatabaseHas('ticket_tiers', ['event_id' => $id, 'sold_count' => 1]);
        $this->assertDatabaseHas('show_perks', ['event_id' => $id, 'used' => 1]);
        $this->page($show.'?via='.$via)->assertJsonPath('props.show.funding', 'confirmed')
            ->assertJsonPath('props.passes.0.status', 'confirmed');
        $this->assertSame(1, DB::table('campaign_events')->where('event_type', 'reservation')->count());
        $this->actingAs($owner)->getJson('/api/v1/releases/'.$release.'/hub')->assertOk()
            ->assertJsonPath('links.0.visits', 1)->assertJsonPath('links.0.reservations', 1);
    }

    private function event(string $title): array
    {
        $id = $this->postJson('/api/v1/events', ['title' => $title, 'city' => 'Cluj', 'venue' => 'Hall',
            'date' => now()->addWeek()->toDateString(), 'capacity' => 10])->assertCreated()->json('id');
        return [$id, $this->postJson('/api/v1/events/'.$id.'/publish', self::CONSENT)->assertOk()->json('url')];
    }

    private function hub(string $title): array
    {
        $id = $this->postJson('/api/v1/releases', ['title' => $title, 'release_type' => 'single'])->assertCreated()->json('id');
        $project = DB::table('jackpot_projects')->insertGetId(['release_id' => $id, 'revision_id' => 'test-'.$id, 'status' => 'ready']);
        $timeline = DB::table('jackpot_timelines')->insertGetId(['project_id' => $project, 'recipe_type' => 'moving_sleeve',
            'timeline_data' => '{}', 'timeline_hash' => hash('sha256', $title)]);
        $job = DB::table('render_jobs')->insertGetId(['timeline_id' => $timeline, 'variant_id' => 'A', 'status' => 'completed']);
        $token = Str::random(32);
        DB::table('release_hubs')->insert(['release_id' => $id, 'render_job_id' => $job, 'public_token' => $token, 'published_at' => now()]);
        DB::table('releases')->where('id', $id)->update(['published' => true]);
        return [$id, '/hub/'.$token];
    }
}
