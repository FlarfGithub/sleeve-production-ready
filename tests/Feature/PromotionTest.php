<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Middleware;
use Tests\TestCase;

final class PromotionTest extends TestCase
{
    use RefreshDatabase;

    private function page(string $path)
    {
        return $this->get($path, [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(Middleware::class)->version(request()),
        ])->assertOk()->assertJsonPath('component', 'Promotion');
    }

    public function test_guest_demos_never_select_a_private_release(): void
    {
        Http::preventStrayRequests();
        foreach (['pitch', 'marketing'] as $tool) {
            $this->get('/workspace/'.$tool)->assertRedirect('/login');
            $this->page('/demo/'.$tool.'?release=1')->assertJsonPath('props.tool', $tool)
                ->assertJsonPath('props.userId', null)->assertJsonPath('props.releases', [])
                ->assertJsonPath('props.tracks', [])->assertJsonCount(8, 'props.directory');
        }
    }

    public function test_artist_can_only_select_their_own_release_on_either_page(): void
    {
        Http::preventStrayRequests();
        $owner = User::factory()->create();
        $id = $this->actingAs($owner)->postJson('/api/v1/releases', [
            'title' => 'Private song', 'release_type' => 'single',
        ])->assertCreated()->json('id');
        foreach (['pitch', 'marketing'] as $tool) {
            $url = '/workspace/'.$tool;
            $this->actingAs($owner);
            $this->page($url.'?release='.$id)->assertJsonPath('props.releaseId', $id)
                ->assertJsonPath('props.releases.0.title', 'Private song');
            $this->page('/demo/'.$tool)->assertJsonPath('props.releases', []);
            $this->actingAs(User::factory()->create());
            $this->get($url.'?release='.$id)->assertNotFound();
            $this->page($url)->assertJsonPath('props.releases', []);
        }
        $this->assertDatabaseCount('curator_pitches', 0);
    }
}
