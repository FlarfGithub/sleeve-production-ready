<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class DistributionSimulationTest extends TestCase
{
    use RefreshDatabase;

    public function test_release_creation_stays_private_until_distribution_has_an_approved_package(): void
    {
        Http::fake();
        Http::preventStrayRequests();
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $data = ['title' => 'Midnight Coast', 'release_type' => 'single', 'simulate_distribution' => true];
        $this->postJson('/api/v1/releases', $data)->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())->postJson('/api/v1/releases', $data)->assertForbidden();
        $this->actingAs($owner);
        $created = $this->postJson('/api/v1/releases', $data)->assertCreated()
            ->assertJsonPath('distribution.mode', 'simulated')
            ->assertJsonPath('distribution.status', 'draft')
            ->assertJsonPath('distribution.distributed_at', null)
            ->assertJsonCount(40, 'distribution.platforms')->json();
        $id = $created['id'];
        $platforms = $created['distribution']['platforms'];
        $this->assertSame(['spotify', 'apple_music', 'youtube_music', 'deezer'], array_slice(array_column($platforms, 'platform'), 0, 4));
        $this->assertCount(40, array_unique(array_column($platforms, 'platform')));
        $this->assertCount(40, array_unique(array_column($platforms, 'label')));
        $this->assertSame(['draft'], array_unique(array_column($platforms, 'status')));
        $this->assertDatabaseHas('releases', ['id' => $id, 'published' => false, 'platform_status' => null, 'release_date' => null, 'demo_distributed_at' => null]);
        $this->assertDatabaseCount('release_hubs', 0);
        $this->assertDatabaseCount('render_jobs', 0);
        $this->getJson('/api/v1/releases')->assertOk()->assertJsonPath('releases.0.distribution', $created['distribution']);
        $base = '/api/v1/releases/'.$id;
        $this->getJson($base.'/assets')->assertOk()->assertExactJson(['assets' => []]);
        $this->getJson($base.'/projects')->assertOk()->assertExactJson(['projects' => []]);
        $this->getJson($base.'/hub')->assertOk()->assertJsonPath('hub', null);
        $this->postJson($base.'/distribution', [
            'cover_asset_id' => 999,
            'artwork_approved' => true,
            'platforms' => ['spotify'],
        ])->assertUnprocessable();
        $this->actingAs($other)->postJson($base.'/distribution')->assertNotFound();
        $this->getJson('/api/v1/releases')->assertOk()->assertExactJson(['releases' => []]);
        $this->actingAs(User::factory()->unverified()->create())->postJson($base.'/distribution')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_distribution_rejects_missing_assets_without_overwriting_release_metadata(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $draft = $this->postJson('/api/v1/releases', ['title' => 'First', 'release_type' => 'album'])->assertCreated()
            ->assertJsonPath('distribution.status', 'draft')->assertJsonPath('distribution.distributed_at', null)->json('id');
        $platformMetadata = json_encode(['spotify' => 'existing']);
        DB::table('releases')->where('id', $draft)->update(['platform_status' => $platformMetadata, 'release_date' => '2026-12-01', 'published' => true]);
        $this->actingAs(User::factory()->create())->postJson('/api/v1/releases/'.$draft.'/distribution')->assertNotFound();
        $this->actingAs($owner)->postJson('/api/v1/releases/'.$draft.'/distribution', [
            'cover_asset_id' => 999,
            'artwork_approved' => true,
            'platforms' => ['spotify'],
        ])->assertUnprocessable();
        $this->assertDatabaseHas('releases', ['id' => $draft, 'platform_status' => $platformMetadata, 'release_date' => '2026-12-01', 'published' => true]);
        $this->assertDatabaseCount('distribution_revisions', 0);
        $this->assertDatabaseCount('distribution_destinations', 0);
        $this->getJson('/api/v1/releases')->assertOk()->assertJsonPath('releases.0.distribution.mode', 'simulated')
            ->assertJsonPath('releases.0.distribution.status', 'draft');
    }
}
