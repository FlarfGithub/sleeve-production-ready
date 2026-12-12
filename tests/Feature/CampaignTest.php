<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CampaignTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_short_link_converts_only_on_successful_reservation(): void
    {
        $project = DB::table('jackpot_projects')->insertGetId([
            'release_id' => 1, 'revision_id' => 'test1', 'status' => 'ready',
        ]);
        $payload = ['project_id' => $project, 'variant_id' => 'A'];
        foreach (['release_hub', 'ticket_page', 'artist_site'] as $type) {
            $link = $this->postJson('/api/demo/v1/campaign/links', $payload + ['destination_type' => $type])
                ->assertCreated()->json();
            $id = $link['opaque_id'];
            $this->get($link['short_url'])->assertRedirect(route('campaign.landing', $id));
            $this->get(route('campaign.landing', $id))->assertOk()->assertSee('Club Atlas');
        }
        $this->postJson('/api/demo/v1/campaign/track', ['opaque_id' => $id, 'event_type' => 'reservation'])
            ->assertUnprocessable();
        $this->postJson('/api/demo/reservations', ['tierId' => 3, 'campaignId' => str_repeat('z', 16)])
            ->assertUnprocessable();
        $booking = ['tierId' => 3, 'campaignId' => $id];
        $this->postJson('/api/demo/reservations', $booking)->assertOk();
        $this->postJson('/api/demo/reservations', $booking)->assertConflict();
        $this->getJson('/api/demo/v1/campaign/analytics/'.$project)
            ->assertJsonPath('variants.0.visits', 3)->assertJsonPath('variants.0.reservations', 1);
        $this->get('/api/r/'.$id)->assertRedirect(route('campaign.landing', $id));
        $this->get('/r/unknown')->assertNotFound();
    }
}
