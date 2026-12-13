<?php

namespace Tests\Feature;

use App\Jobs\RefreshArtistSite;
use App\Models\User;
use App\Services\CampaignAnalytics;
use App\Services\SiteAutomation;
use App\Services\SiteRevisions;
use App\Services\SiteUpdates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Middleware;
use Tests\TestCase;

final class SiteBuilderTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/artist/site';

    private int $artist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->putJson('/api/v1/artist', ['name' => 'Artist', 'bio' => 'Bio'])->assertOk();
        $this->artist = DB::table('artists')->where('user_id', auth()->id())->value('id');
        Storage::fake('local');
        Http::preventStrayRequests();
    }

    private function draft(): array
    {
        return array_intersect_key($this->getJson(self::API)->assertOk()->json(), array_flip(['blocks', 'layout', 'policy', 'version']));
    }

    private function save(array $data, bool $publish = true): ?string
    {
        $version = $this->postJson(self::API, $data)->assertOk()->json('version');
        if (! $publish) {
            return null;
        }

        return $this->postJson(self::API.'/publish', ['publication_consent' => true, 'automation_consent' => true, 'version' => $version])->assertOk()->json('url');
    }

    private function page(string $url)
    {
        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(Middleware::class)->version(request())])->assertOk();
    }

    private function hub(string $title, bool $video = false, int $width = 600): string
    {
        $id = DB::table('releases')->insertGetId(['artist_id' => $this->artist, 'title' => $title, 'release_type' => 'album', 'published' => true]);
        $project = DB::table('jackpot_projects')->insertGetId(['release_id' => $id, 'revision_id' => 'test-'.$id, 'status' => 'ready']);
        $timeline = DB::table('jackpot_timelines')->insertGetId(['project_id' => $project, 'recipe_type' => 'moving_sleeve',
            'timeline_data' => '{}', 'timeline_hash' => hash('sha256', $title)]);
        $job = DB::table('render_jobs')->insertGetId(['timeline_id' => $timeline, 'variant_id' => 'A', 'status' => 'completed']);
        if ($video) {
            $disk = Storage::disk('local');
            config(['media.disk' => 'local']);
            $disk->makeDirectory('exports');
            $key = "exports/site-$id.mp4";
            Process::run(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', "color=red:s={$width}x800:r=2:d=15", '-threads', '1', $disk->path($key)])->throw();
            DB::table('media_exports')->insert(['timeline_id' => $timeline, 'render_job_id' => $job, 'export_url' => $key,
                'duration_ms' => 15000, 'file_size_bytes' => 100, 'variant_id' => 'A']);
            $url = $this->postJson("/api/v1/releases/$id/hub", ['job_id' => $job, 'publication_consent' => true])->assertOk()->json('hub.url');

            return basename($url);
        }
        $token = Str::random(32);
        DB::table('release_hubs')->insert(['release_id' => $id, 'render_job_id' => $job, 'public_token' => $token, 'published_at' => now(),
            'visual_identity' => json_encode(['accent' => '#ff5500', 'energy' => 10])]);

        return $token;
    }

    public function test_manual_edits_are_private_until_approved_and_can_be_restored(): void
    {
        $data = $this->draft();
        $data['blocks'][0]['text'] = 'First';
        $url = $this->save($data);
        $this->postJson(self::API, $data)->assertStatus(409);
        $manual = $this->hub('Private to site');
        SiteAutomation::onPublication($this->artist, $manual, 1);
        $this->page($url)->assertJsonCount(0, 'props.releases');
        $data = $this->draft();
        $data['blocks'][0]['text'] = 'Second';
        $this->save($data, false);
        $this->page($url)->assertJsonPath('props.blocks.0.text', 'First')->assertJsonMissingPath('props.policy');
        $this->page('/workspace/site/preview')->assertJsonPath('props.blocks.0.text', 'Second');
        $this->postJson(self::API.'/publish', ['version' => 2])->assertUnprocessable();
        $first = $this->getJson(self::API.'?revision=1')->json();
        $this->assertSame($url, $this->save($first));
        $this->assertSame('First', $this->draft()['blocks'][0]['text']);
        $invalid = $this->draft();
        $invalid['blocks'][0]['html'] = '<script>';
        $invalid['layout']['featured'] = '/hub/'.Str::random(32);
        $this->postJson(self::API, $invalid)->assertJsonValidationErrors(['blocks.0', 'layout.featured']);
        $this->actingAs(User::factory()->create());
        $this->getJson(self::API.'?revision=1')->assertNotFound();
        $this->postJson(self::API.'/publish', ['publication_consent' => true, 'version' => 3])->assertNotFound();
    }

    public function test_full_refresh_respects_locks_and_catalog_and_banner_are_independent(): void
    {
        $original = $this->hub('Start');
        $data = $this->draft();
        $data['policy']['preset'] = 'banner';
        $data['policy']['automatic'] = true;
        $data['layout']['accent'] = '#3355ff';
        $data['layout']['sponsor'] = 'Sample';
        $url = $this->save($data);
        $this->postJson(self::API.'/publish', ['publication_consent' => true, 'version' => 1])->assertJsonValidationErrors('automation_consent');
        $next = $this->hub('New');
        SiteAutomation::onPublication($this->artist, $next, 1);
        SiteAutomation::onPublication($this->artist, $next, 1);
        $this->assertDatabaseCount('website_configs', 2);
        $this->page($url)->assertJsonPath('props.layout.banner', '/hub/'.$next)->assertJsonPath('props.layout.accent', '#3355ff')
            ->assertJsonPath('props.layout.featured', '/hub/'.$original)->assertJsonCount(1, 'props.layout.catalog');
        $data = $this->draft();
        $data['layout']['expires'] = now()->addDays(30)->toISOString();
        $data['policy']['preset'] = 'catalog';
        $this->save($data);
        $this->travel(15)->days();
        $this->page($url)->assertJsonPath('props.layout.banner', '/hub/'.$next);
        $this->travel(16)->days();
        $this->page($url)->assertJsonPath('props.layout.banner', null);
        $catalog = $this->hub('Catalog');
        SiteAutomation::onPublication($this->artist, $catalog, 3);
        $data = $this->draft();
        $this->assertSame(['/hub/'.$catalog, '/hub/'.$original], $data['layout']['catalog']);
        $data['policy']['preset'] = 'full';
        $data['policy']['influence'] = 100;
        $data['blocks'][0]['locked'] = true;
        $data['blocks'][3]['locked'] = true;
        $this->save($data);
        $last = $this->hub('Refresh');
        SiteAutomation::onPublication($this->artist, $last, 5);
        $this->page($url)->assertJsonPath('props.blocks.3.locked', true)->assertJsonPath('props.layout.accent', '#ff5500')
            ->assertJsonPath('props.layout.featured', '/hub/'.$original)->assertJsonCount(3, 'props.layout.catalog');
    }

    public function test_approved_shop_rule_builds_one_product_and_public_mockup_only(): void
    {
        $data = $this->draft();
        $data['policy']['preset'] = 'shop';
        $data['policy']['automatic'] = true;
        $url = $this->save($data);
        $new = $this->hub('Red', true);
        $this->assertDatabaseCount('merch_products', 1);
        SiteAutomation::onPublication($this->artist, $new, 1);
        $this->postJson(self::API.'/propose', [...$this->draft(), 'release' => '/hub/'.$new])->assertOk();
        $this->assertDatabaseCount('merch_products', 1);
        $public = $this->page($url)->assertJsonPath('props.layout.accent', $data['layout']['accent'])
            ->assertJsonPath('props.layout.featured', null)->assertJsonCount(0, 'props.layout.catalog')
            ->assertJsonCount(1, 'props.products')->assertDontSee('_print.png')->assertDontSee('/api/v1/merch');
        $image = $public->json('props.products.0.image');
        $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/png');
        $item = DB::table('merch_products')->first();
        $this->assertTrue((bool) $item->dpi_verified);
        $this->assertSame([2480, 3508], array_slice(getimagesize(Storage::disk('local')->path($item->print_artwork_url)), 0, 2));
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/merch/'.$item->id.'/print')->assertNotFound();
        DB::table('release_hubs')->where('public_token', $new)->delete();
        $this->get($image)->assertNotFound();
        $this->page($url)->assertJsonCount(0, 'props.products');
    }

    public function test_scheduled_revision_requires_live_site_and_no_superseding_edit(): void
    {
        $url = $this->save($this->draft());
        $change = $this->draft();
        $change['blocks'][0]['text'] = 'Scheduled';
        $this->save($change, false);
        $publish = ['publication_consent' => true, 'version' => 2, 'publish_at' => now()->addHour()->toISOString()];
        $this->postJson(self::API.'/publish', $publish)->assertOk();
        $this->assertSame(0, SiteRevisions::publishDue());
        $this->travel(61)->minutes();
        $this->assertSame(1, SiteRevisions::publishDue());
        $this->page($url)->assertJsonPath('props.blocks.0.text', 'Scheduled');
        $this->save($this->draft(), false);
        $this->postJson(self::API.'/publish', ['version' => 3, 'publish_at' => now()->addHour()->toISOString(), 'publication_consent' => true])->assertOk();
        $this->save($this->draft(), false);
        $this->travel(61)->minutes();
        $this->assertSame(0, SiteRevisions::publishDue());
    }

    public function test_city_is_deduplicated_and_ai_requires_explicit_permission(): void
    {
        $hub = $this->hub('City');
        $data = $this->draft();
        $data['blocks'][5]['hidden'] = false;
        $url = $this->save($data);
        $vote = ['city' => 'Cluj', 'email' => 'fan@example.test'];
        $this->postJson($url.'/city', $vote)->assertOk();
        $this->postJson($url.'/city', $vote)->assertOk();
        $this->assertSame(1, DB::table('show_demands')->where('artist_id', $this->artist)->count());
        $this->getJson(self::API)->assertJsonPath('cities.0.votes', 1)->assertDontSee($vote['email']);
        $input = ['release' => '/hub/'.$hub, 'accent' => '#000000', 'influence' => 100];
        $this->postJson(self::API.'/direction', $input)->assertJsonValidationErrors('consent');
        $this->hub('Another release');
        DB::table('release_hubs')->where('public_token', $hub)->update([
            'visual_identity' => json_encode(['accent' => '#ff5500', 'opening' => '#0088ff', 'energy' => 30]),
        ]);
        $this->postJson(self::API.'/direction', ['release' => '/hub/missing','consent' => true] + $input)->assertUnprocessable();
        $input['frame'] = 'opening';
        $data['policy']['preset'] = 'custom';
        $data['policy']['theme'] = true;
        $data['policy']['influence'] = 100;
        $this->postJson(self::API.'/propose', $data + $input)->assertOk()->assertJsonPath('layout.accent', '#0088ff');
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.workspace_providers' => ['gemini'], 'services.gemini.api_key' => 'fake']);
        $choice = ['accent' => '#abcdef', 'template' => 'vinyl', 'font' => 'mono'];
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($choice)]]]]]])]);
        $this->postJson(self::API.'/direction', $input + ['consent' => true])->assertOk()->assertExactJson($choice);
        Http::assertSent(fn ($req) => str_contains($req->body(), '#0088ff') && !str_contains($req->body(), $hub));
        Http::assertSentCount(1);
    }

    public function test_delayed_album_keeps_its_products_without_replacing_the_latest_promotion(): void
    {
        Queue::fake();
        $data = $this->draft();
        $data['policy'] = ['preset' => 'full', 'shop' => true, 'poster' => true, 'automatic' => true, 'banner' => true] + $data['policy'];
        $site = $this->save($data);
        $first = $this->hub('First', true);
        $second = $this->hub('Second', true);
        Queue::assertPushed(RefreshArtistSite::class, 2);
        $jobs = Queue::pushed(RefreshArtistSite::class);
        $jobs[1]->handle();
        $jobs[0]->handle();
        $jobs[1]->handle();
        $this->assertDatabaseCount('merch_products', 4);
        $this->assertDatabaseCount('website_configs', 3);
        $this->page($site)->assertJsonPath('props.layout.featured', '/hub/'.$second)
            ->assertJsonPath('props.layout.banner', '/hub/'.$second)
            ->assertJsonPath('props.layout.catalog', ['/hub/'.$second, '/hub/'.$first])->assertJsonCount(4, 'props.products');
        $this->getJson(self::API)->assertJsonPath('updates.0.status', 'published')->assertJsonPath('updates.1.status', 'published');
    }

    public function test_merch_failure_is_isolated_and_retry_does_not_restart_a_promotion(): void
    {
        $data = $this->draft();
        $data['policy'] = ['preset' => 'full', 'shop' => true, 'automatic' => true, 'banner' => true] + $data['policy'];
        $site = $this->save($data);
        $hub = $this->hub('Low resolution', true, 320);
        $page = $this->page($site)->assertJsonPath('props.layout.banner', '/hub/'.$hub)->assertJsonCount(0, 'props.products');
        $expires = $page->json('props.layout.expires');
        $update = $this->getJson(self::API)->assertJsonPath('updates.0.status', 'partial')->json('updates.0.id');
        $artist = auth()->user();
        $this->actingAs(User::factory()->create())->postJson(self::API."/updates/$update/retry")->assertNotFound();
        $this->actingAs($artist);
        $key = DB::table('media_exports')->where('render_job_id', DB::table('release_hubs')->where('public_token', $hub)->value('render_job_id'))->value('export_url');
        Process::run(['ffmpeg', '-y', '-v', 'error', '-f', 'lavfi', '-i', 'color=red:s=720x900:r=2:d=15', '-threads', '1', Storage::disk('local')->path($key)])->throw();
        $this->travel(1)->day();
        $this->postJson(self::API."/updates/$update/retry")->assertOk();
        $this->page($site)->assertJsonPath('props.layout.expires', $expires)->assertJsonCount(1, 'props.products');
        $this->postJson(self::API."/updates/$update/retry")->assertConflict();
        $this->assertDatabaseCount('merch_products', 1);
    }

    public function test_missing_mockup_is_repaired_without_a_second_sku(): void
    {
        $data = $this->draft();
        $data['policy']['preset'] = 'shop';
        $this->save($data);
        $hub = $this->hub('Merch', true);
        $product = DB::table('merch_products')->first();
        Storage::disk('local')->delete($product->mockup_url);
        $this->getJson(self::API)->assertJsonCount(0, 'products');
        $this->postJson(self::API.'/propose', [...$this->draft(), 'release' => '/hub/'.$hub])
            ->assertOk()->assertJsonCount(1, 'products')->assertJsonPath('products.0.id', $product->id);
        Storage::disk('local')->assertExists($product->mockup_url);
        $this->assertDatabaseCount('merch_products', 1);
    }

    public function test_queued_work_preserves_edits_and_skips_withdrawn_hubs(): void
    {
        Queue::fake();
        $data = $this->draft();
        $data['policy'] = ['preset' => 'full', 'automatic' => true] + $data['policy'];
        $site = $this->save($data);
        $hub = $this->hub('Later', true);
        $draft = $this->draft();
        $draft['blocks'][0]['text'] = 'Hand edited';
        $draft['layout']['themeLocked'] = true;
        $this->save($draft, false);
        $this->travel(4)->minutes();
        SiteUpdates::recover();
        Queue::assertPushed(RefreshArtistSite::class, 2);
        Queue::pushed(RefreshArtistSite::class)->last()->handle();
        $this->page($site)->assertJsonPath('props.layout.featured', null);
        $this->page('/workspace/site/preview')->assertJsonPath('props.blocks.0.text', 'Hand edited')
            ->assertJsonPath('props.layout.featured', '/hub/'.$hub)->assertJsonPath('props.layout.accent', $data['layout']['accent']);
        $removed = $this->hub('Withdraw', true);
        $release = DB::table('release_hubs')->where('public_token', $removed)->value('release_id');
        $this->deleteJson("/api/v1/releases/$release/hub")->assertOk();
        Queue::pushed(RefreshArtistSite::class)->last()->handle();
        $this->getJson(self::API)->assertJsonPath('updates.0.status', 'withdrawn')->assertJsonPath('updates.1.status', 'draft');
    }

    public function test_reapplying_release_is_stable_and_expired_promotions_cannot_be_clicked(): void
    {
        $data = $this->draft();
        $data['policy'] = ['preset' => 'full', 'automatic' => true, 'banner' => true, 'influence' => 40] + $data['policy'];
        $site = $this->save($data);
        $hub = $this->hub('Repeat');
        SiteAutomation::onPublication($this->artist, $hub, 1);
        $draft = $this->draft();
        $this->travel(2)->days();
        $this->postJson(self::API.'/propose', [...$draft, 'release' => '/hub/'.$hub])->assertOk()
            ->assertJsonPath('layout.accent', $draft['layout']['accent'])->assertJsonPath('layout.expires', $draft['layout']['expires']);
        $this->travel(13)->days();
        $this->get("$site/go/banner/$hub")->assertNotFound();
        $this->page($site)->assertJsonPath('props.layout.banner', null);
    }

    public function test_site_clicks_link_to_ticket_reservations_separately_from_jackpot(): void
    {
        $owner = auth()->user();
        $data = $this->draft();
        $data['policy'] = ['preset' => 'full', 'automatic' => true, 'banner' => true] + $data['policy'];
        $data['layout']['popup'] = true;
        $site = $this->save($data);
        $token = $this->hub('Promotion');
        SiteAutomation::onPublication($this->artist, $token, 1);
        $release = DB::table('release_hubs')->where('public_token', $token)->value('release_id');
        $event = $this->postJson('/api/v1/events', ['title' => 'Album show', 'city' => 'Cluj', 'venue' => 'Hall',
            'date' => now()->addWeek()->toDateString(), 'capacity' => 10])->assertCreated()->json('id');
        $eventUrl = $this->postJson("/api/v1/events/$event/publish", ['publication_consent' => true])->assertOk()->json('url');
        $this->actingAs(User::factory()->create());
        $this->head("$site/go/banner/$token")->assertRedirect('/hub/'.$token);
        $this->assertDatabaseCount('campaign_events', 0);
        foreach (['hero', 'popup', 'banner'] as $slot) {
            $location = $this->get("$site/go/$slot/$token")->assertRedirect()->headers->get('Location');
            parse_str(parse_url($location, PHP_URL_QUERY), $query);
            $this->page('/hub/'.$token.'?via='.$query['via'])->assertJsonPath('props.eventUrl', $eventUrl.'?via='.$query['via']);
        }
        $this->postJson('/api/v1/event-reservations/'.basename($eventUrl), $query)->assertOk();
        $this->postJson('/api/v1/event-reservations/'.basename($eventUrl), $query)->assertOk();
        $report = $this->actingAs($owner)->getJson(self::API)->assertJsonCount(3, 'promotions')->json('promotions');
        $this->assertSame(3, array_sum(array_column($report, 'clicks')));
        $comparison = CampaignAnalytics::adTestResults($release, 'A', 'B');
        $this->assertSame(0, $comparison['variant_a']['visits']);
        $this->assertSame(1, collect($report)->firstWhere('slot', 'banner')['reservations']);
        $this->getJson("/api/v1/releases/$release/hub")->assertJsonCount(0, 'links');
        $this->deleteJson("/api/v1/releases/$release/hub")->assertOk();
        $this->get("$site/go/hero/$token")->assertNotFound();
        $this->get("$site/go/banner/$token")->assertNotFound();
    }

    public function test_withdrawal_removes_promotion_and_theme_but_keeps_locked_artist_copy_private(): void
    {
        $data = $this->draft();
        $data['blocks'][2]['hidden'] = true;
        $data['blocks'][2]['text'] = 'Not for fans';
        $data['policy'] = ['preset' => 'full', 'banner' => true, 'automatic' => true, 'influence' => 100] + $data['policy'];
        $site = $this->save($data);
        $hub = $this->hub('Release');
        SiteAutomation::onPublication($this->artist, $hub, 1);
        $this->page($site)->assertJsonPath('props.layout.accent', '#ff5500')
            ->assertJsonPath('props.layout.font', 'serif')->assertDontSee('Not for fans')->assertJsonMissingPath('props.layout.themeFrom');
        $id = DB::table('release_hubs')->where('public_token', $hub)->value('release_id');
        $this->deleteJson("/api/v1/releases/$id/hub")->assertOk();
        $this->page($site)->assertJsonPath('props.layout.accent', $data['layout']['baseAccent'])
            ->assertJsonPath('props.layout.font',$data['layout']['baseFont'])->assertJsonPath('props.layout.banner',null)
            ->assertJsonPath('props.layout.featured',null)->assertDontSee($hub);
        $this->assertSame('Not for fans',$this->draft()['blocks'][2]['text']);
    }

    private function automaticSite(array $policy = []): string
    {
        $data = $this->draft();
        $data['policy'] = $policy + ['preset' => 'full', 'automatic' => true, 'shop' => true, 'banner' => true] + $data['policy'];

        return $this->save($data);
    }

    private function changeStreaming(string $token, string $track): string
    {
        $old = DB::table('release_hubs')->where('public_token', $token)->first();
        $url = $this->postJson("/api/v1/releases/$old->release_id/hub", ['job_id' => $old->render_job_id, 'publication_consent' => true,
            'streaming_links' => ['spotify' => 'https://open.spotify.com/album/'.str_repeat($track, 22)]])->assertOk()->json('hub.url');
        $this->get('/hub/'.$token)->assertNotFound();

        return $url;
    }

    public function test_link_edits_rotate_public_urls_without_relaunching_old_collections(): void
    {
        $site = $this->automaticSite();
        $a = $this->hub('Album A', true);
        $this->travel(1)->hour();
        $b = $this->hub('Album B', true);
        $before = $this->draft()['layout'];
        $this->travel(1)->day();
        $url = $this->changeStreaming($a, 'A');
        $this->page($site)->assertJsonPath('props.layout.featured', '/hub/'.$b)
            ->assertJsonPath('props.layout.banner', '/hub/'.$b)->assertJsonPath('props.layout.expires', $before['expires'])
            ->assertJsonPath('props.layout.catalog', ['/hub/'.$b, $url])->assertJsonCount(2, 'props.products')->assertDontSee($a);
        $draft = $this->draft();
        $this->assertSame($before['products'], $draft['layout']['products']);
        $this->assertSame('/hub/'.$b, $draft['layout']['themeFrom']);
        $this->postJson(self::API.'/propose', $draft + ['release' => $url])->assertOk()->assertJsonCount(2, 'products');
        $this->save($draft, false);
        $this->postJson(self::API.'/publish', ['version' => 4, 'publication_consent' => true, 'automation_consent' => true,
            'publish_at' => now()->addHour()->toISOString()])->assertOk();
        $second = $this->changeStreaming(basename($url), 'B');
        $this->getJson(self::API.'?revision=2')->assertJsonPath('layout.featured', $second);
        $this->travel(61)->minutes();
        $this->assertSame(1, SiteRevisions::publishDue());
        $this->page($site)->assertJsonPath('props.layout.catalog', ['/hub/'.$b, $second])->assertJsonCount(2, 'props.products');
        $this->assertDatabaseCount('site_release_updates', 2);
        $this->assertDatabaseCount('merch_products', 2);
    }

    public function test_pending_job_resolves_rotated_link_and_new_merch_settings_in_draft(): void
    {
        Queue::fake();
        $site = $this->automaticSite();
        $first = $this->hub('Pending', true);
        $url = $this->changeStreaming($first, 'C');
        $draft = $this->draft();
        $draft['policy']['shirt'] = false;
        $draft['policy']['poster'] = true;
        $this->save($draft, false);
        Queue::assertPushed(RefreshArtistSite::class, 1);
        Queue::pushed(RefreshArtistSite::class)->first()->handle();
        $this->getJson(self::API)->assertJsonPath('updates.0.status', 'draft')->assertJsonPath('layout.banner', $url)
            ->assertJsonPath('products.0.kind', 'poster')->assertJsonCount(1, 'products');
        $this->page($site)->assertJsonCount(0, 'props.products');
    }

    public function test_scheduled_new_banner_runs_from_publication_and_existing_deadline_is_preserved(): void
    {
        $site = $this->automaticSite(['preset' => 'banner', 'automatic' => false, 'bannerDays' => 1]);
        $token = $this->hub('Scheduled', true);
        $draft = $this->draft();
        $draft['blocks'][0]['text'] = 'Scheduled message';
        $this->save($draft, false);
        $start = now()->addDays(2)->startOfMinute();
        $this->postJson(self::API.'/publish', ['publication_consent' => true, 'version' => 3,
            'publish_at' => $start->toISOString()])->assertOk();
        $this->travelTo($start->copy()->addHour());
        $this->assertSame(1, SiteRevisions::publishDue());
        $this->page($site)->assertJsonPath('props.blocks.0.text', 'Scheduled message')->assertJsonPath('props.layout.banner', '/hub/'.$token)
            ->assertJsonPath('props.layout.expires', $start->copy()->addDay()->toISOString());
        $this->save($this->draft(), false);
        $this->postJson(self::API.'/publish', ['publication_consent' => true, 'version' => 4,
            'publish_at' => now()->addDays(2)->toISOString()])->assertOk();
        $this->travel(3)->days();
        $this->assertSame(1, SiteRevisions::publishDue());
        $this->page($site)->assertJsonPath('props.layout.banner', null);
    }

    public function test_withdrawal_during_schedule_leaves_an_explanation_in_history(): void
    {
        $this->automaticSite(['preset' => 'banner', 'automatic' => false]);
        $token = $this->hub('Withdrawal', true);
        $this->postJson(self::API.'/publish', ['publication_consent' => true, 'version' => 2,
            'publish_at' => now()->addHour()->toISOString()])->assertOk();
        $id = DB::table('release_hubs')->where('public_token', $token)->value('release_id');
        $this->deleteJson("/api/v1/releases/$id/hub")->assertOk();
        $this->travel(61)->minutes();
        $this->assertSame(0, SiteRevisions::publishDue());
        $this->getJson(self::API)->assertJsonPath('history.0.issue', 'banner')->assertJsonPath('published', 1);
    }

    public function test_new_price_replaces_only_matching_offer_and_preserves_previous_revision(): void
    {
        $site = $this->automaticSite(['preset' => 'shop', 'placement' => 'chest']);
        $hub = $this->hub('Same print', true, 1080);
        $draft = $this->draft();
        $draft['policy']['shirtPrice'] = 35;
        $draft['policy']['pickup'] = true;
        $draft['layout'] = $this->postJson(self::API.'/propose', $draft + ['release' => '/hub/'.$hub])->assertOk()->json('layout');
        $this->save($draft, false);
        $this->page($site)->assertJsonCount(1, 'props.products')->assertJsonPath('props.products.0.price', 29);
        $this->save($this->draft());
        $this->page($site)->assertJsonCount(1, 'props.products')->assertJsonPath('props.products.0.price', 35)
            ->assertJsonPath('props.products.0.pickup', true)->assertJsonPath('props.products.0.ppi', 300);
        $this->getJson(self::API.'?revision=2')->assertJsonPath('layout.products.0', DB::table('merch_products')->min('id'));
        $draft = $this->draft();
        $draft['policy']['garment'] = 'white';
        $this->postJson(self::API.'/propose', $draft + ['release' => '/hub/'.$hub])->assertOk()->assertJsonCount(2, 'layout.products');
    }

    public function test_transient_failure_is_retried_and_final_failure_is_scoped_to_unfinished_work(): void
    {
        Queue::fake();
        $site = $this->automaticSite();
        $hub = $this->hub('Interrupted', true);
        $job = Queue::pushed(RefreshArtistSite::class)->first();
        DB::statement("CREATE TEMP TRIGGER interrupt_site BEFORE INSERT ON website_configs BEGIN SELECT RAISE(ABORT,'temporary failure'); END");
        try {
            $job->handle();
            $this->fail('Expected transient exception');
        } catch (\Illuminate\Database\QueryException $error) {
            $this->assertStringContainsString('temporary failure', $error->getMessage());
        } finally {
            DB::statement('DROP TRIGGER interrupt_site');
        }
        $this->getJson(self::API)->assertJsonPath('updates.0.status', 'queued');
        $this->assertCount(0, Storage::disk('local')->allFiles('merch'));
        $job->handle();
        $job->failed(new \RuntimeException);
        $this->page($site)->assertJsonPath('props.layout.banner', '/hub/'.$hub)->assertJsonCount(1, 'props.products');
        $this->assertDatabaseCount('website_configs', 2);
        $this->hub('Failed', true);
        Queue::pushed(RefreshArtistSite::class)->last()->failed(new \RuntimeException);
        $this->getJson(self::API)->assertJsonPath('updates.0.status', 'failed')->assertJsonPath('updates.1.status', 'published');
    }

    public function test_poster_failure_rolls_back_only_new_files(): void
    {
        $site = $this->automaticSite(['poster' => true]);
        Storage::disk('local')->put('merch/keep.png', 'existing');
        DB::statement("CREATE TEMP TRIGGER interrupt_poster BEFORE INSERT ON merch_products WHEN NEW.product_type='poster' BEGIN SELECT RAISE(ABORT,'temporary failure'); END");
        try {
            $hub = $this->hub('Partial', true);
        } finally {
            DB::statement('DROP TRIGGER interrupt_poster');
        }
        $this->assertDatabaseCount('merch_products', 0);
        $this->assertSame(['merch/keep.png'], Storage::disk('local')->allFiles('merch'));
        $this->getJson(self::API)->assertJsonPath('updates.0.status', 'partial');
        $this->page($site)->assertJsonPath('props.layout.banner', '/hub/'.$hub)->assertJsonCount(0, 'props.products');
    }

    public function test_banner_duration_edits_and_sponsor_reuse_are_explicit(): void
    {
        $draft = $this->draft();
        $draft['policy'] = ['preset' => 'banner', 'automatic' => true] + $draft['policy'];
        $draft['layout']['sponsor'] = 'Single campaign';
        $site = $this->save($draft);
        $first = $this->hub('First campaign', true);
        $this->page($site)->assertJsonPath('props.layout.sponsor', 'Single campaign');
        $draft = $this->draft();
        $draft['policy']['bannerDays'] = 1;
        $draft['layout'] = $this->postJson(self::API.'/propose', $draft + ['release' => '/hub/'.$first])->assertOk()->json('layout');
        $this->save($draft);
        $this->travel(2)->days();
        $this->page($site)->assertJsonPath('props.layout.banner', null);
        $next = $this->hub('Second campaign', true);
        $this->page($site)->assertJsonPath('props.layout.banner', '/hub/'.$next)->assertJsonPath('props.layout.sponsor', null);
        $draft = $this->draft();
        $draft['layout']['sponsor'] = 'Recurring partner';
        $draft['policy']['repeatSponsor'] = true;
        $this->save($draft);
        $this->travel(2)->days();
        $this->hub('Third campaign', true);
        $this->page($site)->assertJsonPath('props.layout.sponsor', 'Recurring partner');
    }

    public function test_ai_assistant_returns_a_private_proposal_and_excludes_locked_content(): void
    {
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.workspace_providers' => ['gemini'], 'services.gemini.api_key' => 'test-key']);
        $draft = $this->draft();
        foreach ($draft['blocks'] as &$block) {
            if ($block['kind'] === 'city') {
                $block['text'] = 'HIDDEN-SECTION-SENTINEL';
                $block['hidden'] = true;
            }
            if ($block['kind'] === 'events') {
                $block['text'] = 'LOCKED-SECTION-SENTINEL';
                $block['locked'] = true;
            }
            if ($block['kind'] === 'cta') {
                $block['hidden'] = false;
                $block['locked'] = true;
            }
        }
        unset($block);
        $draft['layout']['themeLocked'] = true;
        $draft['layout']['template'] = 'vinyl';
        $draft['layout']['accent'] = '#123456';
        $draft['layout']['font'] = 'serif';
        $choice = [
            'copy' => [
                ['kind' => 'hero', 'text' => 'A clearer artist introduction'],
                ['kind' => 'bio', 'text' => 'A concise artist biography'],
                ['kind' => 'cta', 'text' => 'Listen to the latest release'],
            ],
            'template' => 'minimal', 'accent' => '#abcdef', 'font' => 'mono', 'action' => 'merch',
            'rationale' => 'Make the artist introduction easier to understand.',
        ];
        Http::fake(['*' => Http::response(['candidates' => [[
            'finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($choice)]]],
        ]]])]);

        $this->postJson(self::API.'/assist', [...$draft, 'instruction' => 'Make this website easier to explore', 'consent' => true])
            ->assertOk()->assertJsonPath('version', 0)->assertJsonCount(2, 'copy')
            ->assertJsonPath('copy.0.text', 'A clearer artist introduction')
            ->assertJsonPath('template', 'vinyl')->assertJsonPath('accent', '#123456')->assertJsonPath('font', 'serif')
            ->assertJsonPath('action', 'listen');

        Http::assertSent(fn ($request) => ! str_contains($request->body(), 'HIDDEN-SECTION-SENTINEL')
            && ! str_contains($request->body(), 'LOCKED-SECTION-SENTINEL'));
        $this->assertDatabaseCount('website_configs', 0);
        $this->assertDatabaseHas('monthly_ai_usage', ['user_id' => auth()->id(), 'used' => 1, 'live_used' => 1]);
    }

    public function test_ai_assistant_requires_consent_and_rejects_stale_drafts(): void
    {
        $draft = $this->draft();
        $payload = [...$draft, 'instruction' => 'Make this website easier to explore'];
        $this->postJson(self::API.'/assist', $payload)->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->assertDatabaseCount('monthly_ai_usage', 0);

        $this->save($draft, false);
        $this->postJson(self::API.'/assist', [...$payload, 'consent' => true])->assertStatus(409);
        $this->assertDatabaseCount('monthly_ai_usage', 0);
        $this->assertDatabaseCount('website_configs', 1);
    }

    public function test_ai_assistant_accepts_a_theme_proposal_without_copy(): void
    {
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.workspace_providers' => ['gemini'], 'services.gemini.api_key' => 'test-key']);
        $choice = ['copy' => [], 'template' => 'minimal', 'accent' => '#abcdef', 'font' => 'mono',
            'action' => 'listen', 'rationale' => 'Use a lighter accent.'];
        Http::fake(['*' => Http::response(['candidates' => [[
            'finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($choice)]]],
        ]]])]);

        $this->postJson(self::API.'/assist', [...$this->draft(), 'instruction' => 'Use a lighter accent', 'consent' => true])
            ->assertOk()->assertJsonPath('copy', [])->assertJsonPath('accent', '#abcdef');
        $this->assertDatabaseCount('website_configs', 0);
    }

    public function test_ai_assistant_provider_failure_does_not_change_the_site(): void
    {
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.workspace_providers' => ['gemini'], 'services.gemini.api_key' => 'test-key']);
        Http::fake(['*' => Http::response(['error' => 'Unavailable'], 503)]);
        $draft = $this->draft();

        $this->postJson(self::API.'/assist', [...$draft, 'instruction' => 'Make this website easier to explore', 'consent' => true])
            ->assertStatus(502);
        $this->assertDatabaseCount('website_configs', 0);
        $this->assertDatabaseHas('monthly_ai_usage', ['user_id' => auth()->id(), 'used' => 1, 'live_used' => 1]);
    }
}
