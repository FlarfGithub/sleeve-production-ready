<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class JackpotDraftTest extends TestCase
{
    use RefreshDatabase;

    private function release(): int
    {
        return $this->postJson('/api/v1/releases', ['title' => 'Draft', 'release_type' => 'single'])
            ->assertCreated()->json('id');
    }

    private function draft(int $release): array
    {
        $artist = DB::table('releases')->find($release)->artist_id;
        $assets = [];
        foreach (['master' => 'audio/wav', 'cover' => 'image/png'] as $role => $mime) {
            $assets[$role] = ['id' => DB::table('media_assets')->insertGetId([
                'release_id' => $release, 'artist_id' => $artist, 'role' => $role, 'mime_type' => $mime,
                'duration_ms' => $role === 'master' ? 17000 : null, 'rights_consent' => true,
                'sha256' => hash('sha256', $release.$role), 'object_key' => "assets/$release/$role",
            ])];
        }

        return [
            'variant' => 'B', 'design' => ['layout' => 'fit', 'zoom' => 125, 'palette' => 'mint'],
            'music_cues' => ['chorus_start_ms' => 2000], 'asset_selections' => $assets,
        ];
    }

    public function test_only_verified_owner_can_read_or_write(): void
    {
        $url = '/api/v1/releases/1/jackpot/draft';
        $this->getJson($url)->assertUnauthorized();
        $this->putJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $release = $this->release();
        $url = "/api/v1/releases/$release/jackpot/draft";
        $draft = $this->draft($release);
        $this->putJson($url, $draft)->assertOk();
        $this->actingAs(User::factory()->unverified()->create());
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, $draft)->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->getJson($url)->assertNotFound();
        $this->putJson($url, $draft)->assertNotFound();
    }

    public function test_bad_edits_cannot_replace_the_draft_and_revoked_assets_cannot_be_restored(): void
    {
        $this->actingAs(User::factory()->create());
        $release = $this->release();
        $url = "/api/v1/releases/$release/jackpot/draft";
        $draft = $this->draft($release);
        $other = $this->draft($this->release());
        $this->putJson($url, $draft)->assertOk();
        foreach ([
            ['variant' => 'C'], ['design' => ['layout' => 'fit']], ['design' => ['zoom' => 141] + $draft['design']],
            ['design' => ['filter' => 'crop'] + $draft['design']], ['music_cues' => ['chorus_start_ms' => 2001]],
            ['music_cues' => ['chorus_start_ms' => -1]], ['asset_selections' => $other['asset_selections']],
            ['asset_selections' => ['cover' => $draft['asset_selections']['master']] + $draft['asset_selections']],
        ] as $change) {
            $this->putJson($url, $change + $draft)->assertUnprocessable();
        }
        $this->getJson($url)->assertExactJson(['draft' => $draft]);
        DB::table('media_assets')->where('id', $draft['asset_selections']['master']['id'])->update(['rights_consent' => false]);
        $this->putJson($url, $draft)->assertUnprocessable();
        $this->getJson($url)->assertUnprocessable();
    }

    public function test_owner_reopens_and_replaces_a_single_draft_per_release_without_rendering(): void
    {
        Queue::fake();
        $this->actingAs($owner = User::factory()->create());
        $release = $this->release();
        $url = "/api/v1/releases/$release/jackpot/draft";
        $draft = $this->draft($release);
        $this->getJson($url)->assertOk()->assertExactJson(['draft' => null]);
        $this->putJson($url, $draft)->assertOk();
        $this->flushSession();
        $this->actingAs($owner->fresh());
        $response = $this->getJson($url)->assertOk()->assertExactJson(['draft' => $draft]);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $other = $this->release();
        $this->getJson("/api/v1/releases/$other/jackpot/draft")->assertExactJson(['draft' => null]);
        $draft['variant'] = 'A';
        $draft['design']['zoom'] = 110;
        $this->putJson($url, $draft)->assertOk();
        $this->getJson($url)->assertExactJson(['draft' => $draft]);
        $this->assertDatabaseCount('jackpot_drafts', 1);
        $this->assertDatabaseCount('jackpot_projects', 0);
        Queue::assertNothingPushed();
    }
}
