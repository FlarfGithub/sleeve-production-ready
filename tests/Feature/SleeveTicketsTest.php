<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Shows;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Middleware;
use Tests\TestCase;

class SleeveTicketsTest extends TestCase
{
    use RefreshDatabase;

    private function page(string $path)
    {
        return $this->get($path, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(Middleware::class)->version(request())]);
    }

    private function show(int $fixed = 100): array
    {
        $artist = User::factory()->create();
        $this->actingAs($artist)->putJson('/api/v1/artist', ['name' => 'Atlas', 'bio' => null])->assertOk();
        $data = [
            'title' => 'Unde scurte', 'city' => 'București', 'venue' => 'Club Atlas', 'kind' => 'proposed',
            'date' => today()->addDays(8)->toDateString(), 'currency' => 'RON', 'timezone' => 'Europe/Bucharest',
            'deadline' => now()->addDays(2)->setTimezone('Europe/Bucharest')->format('Y-m-d\TH:i'),
            'fixed_costs' => $fixed, 'crew' => 20,
            'perks' => [['name' => 'Soundcheck', 'capacity' => 1]],
            'tiers' => [
                ['name' => 'VIP', 'capacity' => 2, 'price' => 150, 'processing' => 5, 'perk_cost' => 30, 'perk' => 0, 'max_per_order' => 1],
                ['name' => 'VIP plus', 'capacity' => 4, 'price' => 200, 'perk' => 0],
                ['name' => 'General', 'capacity' => 4, 'price' => '25.50', 'processing' => '1.20'],
                ['name' => 'Late', 'capacity' => 2, 'price' => 60, 'sale_starts_at' => today()->addDay()->format('Y-m-d\T12:00')],
            ],
        ];
        $id = $this->postJson('/api/v1/shows', $data)->assertCreated()->json('id');
        $this->page('/tickets')->assertJsonCount(0, 'props.concerts');
        $url = $this->postJson("/api/v1/shows/$id/publish", ['publication_consent' => true])->assertOk()->json('url');
        $tiers = DB::table('ticket_tiers')->where('event_id', $id)->orderBy('position')->pluck('id');

        return [$artist, $id, $url, '/api/v1/show-reservations/'.basename($url), $tiers];
    }

    public function test_map_and_organiser_are_separate_and_last_vip_confirms_only_once(): void
    {
        $this->get('/tickets/artist')->assertRedirect('/login');
        [$artist, $id, $url, $checkout, $tiers] = $this->show();
        $this->page('/tickets/artist')->assertOk()->assertJsonPath('props.artist', 'Atlas');
        $this->page('/tickets')->assertJsonCount(1, 'props.concerts')->assertJsonPath('props.concerts.0.available', 5)
            ->assertJsonPath('props.concerts.0.url', $url)->assertJsonPath('props.concerts.0.from_minor', 2550);
        $this->deleteJson("/api/v1/events/$id/publish")->assertNotFound();
        $this->get('/events/'.basename($url))->assertNotFound();
        $this->page($url)->assertJsonMissingPath('props.show.totals')->assertJsonMissingPath('props.show.id')
            ->assertJsonMissingPath('props.show.tiers.0.contribution_cents')->assertJsonPath('props.show.tiers.3.on_sale', false);
        $fan = User::factory()->create();
        $this->actingAs($fan)->get('/tickets/artist')->assertRedirect('/workspace/artist');
        $this->getJson('/api/v1/shows')->assertForbidden();
        $this->postJson("/api/v1/shows/$id/publish", ['publication_consent' => true])->assertNotFound();
        $order = ['tier' => $tiers[0], 'quantity' => 1, 'request_key' => (string) Str::uuid(), 'total_minor' => 15000];
        $this->postJson($checkout, ['total_minor' => 1] + $order)->assertConflict();
        $this->postJson($checkout, ['tier' => $tiers[3], 'total_minor' => 6000] + $order)->assertConflict();
        $this->postJson($checkout, ['quantity' => 2, 'total_minor' => 30000] + $order)->assertUnprocessable();
        $receipt = $this->postJson($checkout, $order)->assertOk()->assertJsonPath('show.funding', 'confirmed')
            ->assertJsonPath('show.tiers.1.available', 0)->json('passes.0');
        $this->assertStringContainsString('<svg', $receipt['qr']);
        $this->postJson($checkout, $order)->assertOk()->assertJsonPath('passes.0.reference', $receipt['reference']);
        $this->postJson($checkout, ['tier' => $tiers[2], 'total_minor' => 2550] + $order)->assertConflict();
        $this->actingAs(User::factory()->create())->postJson($checkout, $order)->assertConflict();
        $this->assertDatabaseCount('show_passes', 1);
        $this->assertDatabaseHas('events', ['id' => $id, 'contribution_cents' => 11000]);
        $this->assertSame(500, json_decode(DB::table('reservations')->value('pricing'), true)['schedule']['cap_minor']);
        $code = ['pass' => DB::table('show_passes')->value('code')];
        $this->postJson("/api/v1/shows/$id/check", $code)->assertNotFound();
        $this->actingAs($artist)->getJson('/api/v1/shows')->assertJsonPath('shows.0.totals.perks', 3000)
            ->assertJsonPath('shows.0.totals.processing', 500)->assertJsonPath('shows.0.totals.fees', 500);
        $first = $this->postJson("/api/v1/shows/$id/check", $code)->assertJsonPath('duplicate', false)->json('checked_in_at');
        $this->travel(2)->minutes();
        $this->postJson("/api/v1/shows/$id/check", $code)->assertJsonPath('duplicate', true)->assertJsonPath('checked_in_at', $first);
    }

    public function test_pledges_expire_with_no_pass_and_inventory_returns(): void
    {
        [, $id, $url, $checkout, $tiers] = $this->show(200);
        $order = ['tier' => $tiers[0], 'quantity' => 1, 'request_key' => (string) Str::uuid(), 'total_minor' => 15000];
        $this->actingAs(User::factory()->create())->postJson($checkout, $order)->assertOk()
            ->assertJsonPath('passes.0.status', 'pledged')->assertJsonPath('passes.0.qr', null);
        $this->travel(2)->days();
        $this->page('/tickets')->assertJsonCount(0, 'props.concerts');
        $this->assertSame(1, Shows::expire());
        $this->assertSame(0, Shows::expire());
        $this->assertDatabaseHas('show_perks', ['event_id' => $id, 'used' => 0]);
        $this->assertDatabaseHas('ticket_tiers', ['id' => $tiers[0], 'sold_count' => 0]);
        $this->assertDatabaseHas('events', ['id' => $id, 'funding_status' => 'expired', 'contribution_cents' => 0]);
        $this->assertDatabaseCount('show_passes', 0);
        $this->page($url)->assertJsonPath('props.passes.0.status', 'released');
    }

    public function test_one_pass_per_seat_including_earlier_orders(): void
    {
        [, , $url, $checkout, $tiers] = $this->show(150);
        $first = User::factory()->create();
        $this->actingAs($first)->postJson($checkout, ['tier' => $tiers[2], 'quantity' => 2,
            'request_key' => (string) Str::uuid(), 'total_minor' => 5100])->assertOk()->assertJsonPath('passes.0.status', 'pledged');
        $this->actingAs(User::factory()->create())->postJson($checkout, ['tier' => $tiers[0], 'quantity' => 1,
            'request_key' => (string) Str::uuid(), 'total_minor' => 15000])->assertOk()->assertJsonPath('passes.0.status', 'confirmed');
        $this->assertDatabaseCount('show_passes', 3);
        $this->actingAs($first);
        $this->page($url)->assertJsonCount(2, 'props.passes')->assertJsonPath('props.passes.1.seat', 2);
    }
}
