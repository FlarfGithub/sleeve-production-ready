<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Middleware;
use Tests\TestCase;

final class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_jackpot_stays_private_while_artists_can_return_from_legal_pages(): void
    {
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(Middleware::class)->version(request())];
        $this->get('/workspace/jackpot?release=42')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        foreach (['terms', 'privacy'] as $page) {
            $this->get("/$page", $headers)->assertOk()
                ->assertJsonPath('props.workspaceUrl', '/workspace')
                ->assertJsonMissingPath('props.releases');
        }
        $this->get('/workspace/jackpot', $headers)->assertOk()->assertJsonPath('component', 'Workspace');
    }

    public function test_public_legal_pages_show_only_the_configured_public_contact(): void
    {
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(Middleware::class)->version(request())];
        config(['app.legal_operator' => 'Sleeve Test', 'app.legal_contact' => 'contact@example.test']);

        foreach (['terms', 'privacy'] as $page) {
            $this->get("/$page", $headers)->assertOk()
                ->assertJsonPath('component', 'Marketing')
                ->assertJsonPath('props.section', $page)
                ->assertJsonPath('props.workspaceUrl', null)
                ->assertJsonPath('props.operator', 'Sleeve Test')
                ->assertJsonPath('props.contact', 'contact@example.test');
        }

        config(['app.legal_contact' => 'invalid']);
        $this->get('/privacy', $headers)->assertJsonPath('props.contact', null);
    }
}
