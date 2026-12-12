<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;
use Tests\TestCase;

class DemoTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_interactive_demo_always_uses_the_offline_fixture(): void
    {
        $this->postJson('/api/demo/publish')->assertOk()->assertJsonPath('published', true);

        $this->get('/demo-interactiv', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(Middleware::class)->version(request()),
        ])->assertOk()
            ->assertJsonPath('component', 'Sleeve')
            ->assertJsonPath('props.offline', true)
            ->assertJsonPath('props.initial', json_decode(file_get_contents(base_path('contracts/demo.json')), true));
    }

    public function test_contract_and_publication(): void
    {
        $this->getJson('/api/demo')->assertExactJson(
            json_decode(
                file_get_contents(base_path('contracts/demo.json')),
                true,
            ),
        );
        $this->postJson('/api/demo/publish')->assertJsonPath('published', true);
        $this->get('/demo', [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(
                Middleware::class,
            )->version(request()),
        ])->assertJsonPath('props.initial.published', true);
    }

    public function test_last_vip_confirms_once(): void
    {
        $input = ['tierId' => 3, 'sourceVideoId' => 1];
        $this->postJson('/api/demo/reservations', $input)
            ->assertOk()
            ->assertJsonPath('event.status', 'confirmed')
            ->assertJsonPath('event.funded', 1000)
            ->assertJsonPath('event.target', 940)
            ->assertJsonPath('event.fees', 50);
        $this->postJson('/api/demo/reservations', $input)->assertConflict();
        $this->assertDatabaseCount('tickets', 45)->assertDatabaseHas(
            'tickets',
            ['source_video_id' => 1, 'ticket_tier_id' => 3],
        );
    }

    public function test_gross_revenue_does_not_confirm_underfunded_concert(): void
    {
        DB::table('events')->where('city', 'București')->update(['target_budget_eur' => 980]);

        $this->postJson('/api/demo/reservations', ['tierId' => 3])
            ->assertOk()
            ->assertJsonPath('event.funded', 1000)
            ->assertJsonPath('event.fees', 50)
            ->assertJsonPath('event.status', 'proposed');
    }

    public function test_validation_and_duplicate_demands(): void
    {
        $this->postJson('/api/demo/reservations', [
            'tierId' => 99,
        ])->assertUnprocessable();
        foreach (['Fan@demo.test', 'fan@demo.test'] as $email) {
            $this->postJson('/api/demo/demands', [
                'city' => 'iași',
                'email' => $email,
            ])->assertJsonPath('demands.Iași', 5);
        }
    }
}
