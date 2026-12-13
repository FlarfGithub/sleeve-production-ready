<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DistributionAllowance;
use App\Services\MockSubscription;
use App\Services\SubscriptionPlans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Middleware;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const PAGE = '/workspace/subscription';
    private const ENDPOINT = '/api/workspace/subscription/checkout';
    private const CHECKOUT = ['plan' => 'Studio', 'revision' => 0, 'outcome' => 'approved', 'confirm' => true];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        config(['sleeve-ai.mode' => 'mock']);
    }

    private function page(string $url = self::PAGE)
    {
        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(Middleware::class)->version(request())]);
    }

    public function test_public_catalog_and_private_account(): void
    {
        $this->page('/pricing')->assertOk()->assertJsonCount(4, 'props.catalog.plans')
            ->assertJsonMissingPath('props.history')
            ->assertJsonMissingPath('props.subscription')->assertJsonMissingPath('props.catalog.plans.0.overhead');
        $this->get(self::PAGE)->assertRedirect('/login');
        $this->postJson(self::ENDPOINT, self::CHECKOUT)->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())->postJson(self::ENDPOINT, self::CHECKOUT)->assertForbidden();
        $this->actingAs(User::factory()->create());
        $this->page()->assertOk()->assertJsonPath('props.subscription.plan', 'Free')
            ->assertJsonPath('props.subscription.remaining', 30);
    }

    public function test_history_contains_only_the_owners_confirmed_changes_and_recorded_usage(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 11, 20)->setTime(12, 0));
        $owner = User::factory()->create();
        $meter = app(MockSubscription::class);
        $this->actingAs($owner);
        $meter->reserve($owner->id, 'cover-design', false);
        $meter->reserve($owner->id, 'brief', true);
        $this->postJson(self::ENDPOINT, ['outcome' => 'declined'] + self::CHECKOUT)->assertOk();
        $revision = $this->postJson(self::ENDPOINT, self::CHECKOUT)->assertOk()
            ->assertJsonCount(1, 'history.changes')
            ->assertJsonPath('history.changes.0.price', 1200)
            ->assertJsonPath('history.changes.0.date', '2026-11-20T12:00:00+00:00')
            ->assertJsonMissingPath('history.changes.0.user_id')->json('subscription.revision');
        $this->travel(1)->month();
        $meter->reserve($owner->id, 'insert', false);
        $this->postJson(self::ENDPOINT, ['plan' => 'Free', 'revision' => $revision] + self::CHECKOUT)
            ->assertJsonPath('history.changes.0.price', 0)->assertJsonPath('history.changes.1.id', $revision);
        $this->page()->assertJsonCount(2, 'props.history.changes')->assertJsonCount(2, 'props.history.usage')
            ->assertJsonPath('props.history.usage.0', ['month' => '2026-12-01', 'used' => 30, 'liveUsed' => 0])
            ->assertJsonPath('props.history.usage.1', ['month' => '2026-11-01', 'used' => 3, 'liveUsed' => 1]);
        $this->actingAs(User::factory()->create());
        $this->page()->assertJsonCount(0, 'props.history.changes')->assertJsonCount(0, 'props.history.usage');
        Http::assertNothingSent();
    }

    public function test_mock_checkout_uses_the_catalog_and_rejects_replays_and_extra_fields(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        foreach ([['confirm' => false], ['price' => 1], ['plan' => 'Unlimited'], ['user_id' => 999], ['card' => 'ignored']] as $bad) {
            $this->postJson(self::ENDPOINT, $bad + self::CHECKOUT)->assertUnprocessable();
        }
        $this->postJson(self::ENDPOINT, ['outcome' => 'declined'] + self::CHECKOUT)
            ->assertOk()->assertJsonPath('status', 'declined')->assertJsonPath('subscription.plan', 'Free');
        $this->assertDatabaseCount('mock_subscription_changes', 0);
        $this->postJson(self::ENDPOINT, self::CHECKOUT)->assertOk()->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('subscription.remaining', 240);
        $this->postJson(self::ENDPOINT, self::CHECKOUT)->assertConflict();
        $this->assertDatabaseCount('mock_subscription_changes', 1);
        $this->assertDatabaseHas('mock_subscription_changes', ['user_id' => $owner->id, 'plan' => 'Studio', 'price_cents' => 1200]);
        $this->actingAs(User::factory()->create());
        $this->page()->assertJsonPath('props.subscription.plan', 'Free');
        $this->actingAs($owner);
        $this->page()->assertJsonPath('props.subscription.plan', 'Studio');
        Http::assertNothingSent();
    }

    public function test_checkout_refreshes_distribution_usage_after_a_release_in_another_tab(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $this->page()->assertJsonPath('props.distribution.used', 0);
        app(DistributionAllowance::class)->reserve($owner->id, null, 42);
        $this->postJson(self::ENDPOINT, ['outcome' => 'declined'] + self::CHECKOUT)
            ->assertOk()->assertJsonPath('distributionUsed', 1)->assertJsonPath('subscription.plan', 'Free');
        $this->postJson(self::ENDPOINT, self::CHECKOUT)
            ->assertOk()->assertJsonPath('distributionUsed', 1)->assertJsonPath('subscription.plan', 'Studio');
        $this->travel(1)->month();
        $this->page()->assertJsonPath('props.distribution.used', 0);
        Http::assertNothingSent();
    }

    public function test_monthly_limit_is_shared_across_projects_and_plan_changes_until_utc_reset(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(23, 59));
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $album = $this->postJson('/api/workspace/albums', ['title' => 'Test', 'artist' => 'Artist'])->assertCreated()->json('id');
        $release = $this->postJson('/api/v1/releases', ['title' => 'New', 'release_type' => 'ep'])->assertCreated()->json('id');
        $cover = "/api/workspace/albums/$album/ai/cover-design";
        $brief = "/api/v1/releases/$release/ai/brief";
        $data = ['prompt' => 'Blue'];
        $meter = app(MockSubscription::class);
        for ($i = 0; $i < 14; $i++) {
            $meter->reserve($owner->id, 'ideas', false);
        }
        $this->postJson($cover, [])->assertUnprocessable();
        $this->postJson($brief, $data)->assertOk();
        $this->postJson($cover, $data)->assertStatus(429)->assertJsonValidationErrors('credits');
        $this->postJson($brief, $data)->assertOk();
        $this->postJson($brief, $data)->assertStatus(429);
        $this->page()->assertJsonPath('props.subscription.used', 30)->assertJsonPath('props.subscription.resets', '2027-01-01');
        $revision = $this->postJson(self::ENDPOINT, self::CHECKOUT)->assertJsonPath('subscription.remaining', 210)->json('subscription.revision');
        $this->postJson($cover, $data)->assertOk();
        $this->postJson(self::ENDPOINT, ['plan' => 'Free', 'revision' => $revision] + self::CHECKOUT)
            ->assertJsonPath('subscription.used', 32)->assertJsonPath('subscription.remaining', 0);
        $this->postJson($brief, $data)->assertStatus(429);
        $this->actingAs(User::factory()->create());
        $this->postJson($cover, $data)->assertNotFound();
        $this->page()->assertJsonPath('props.subscription.used', 0);
        // Also clear the independent six-requests-per-ten-minutes throttle.
        $this->travel(11)->minutes();
        $this->actingAs($owner);
        $this->postJson($brief, $data)->assertOk();
        $this->page()->assertJsonPath('props.subscription.remaining', 29);
        Http::assertNothingSent();
    }

    public function test_fake_upgrade_cannot_unlock_more_provider_spend(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $release = $this->postJson('/api/v1/releases', ['title' => 'Song', 'release_type' => 'single'])->assertCreated()->json('id');
        config(['sleeve-ai.mode' => 'fal', 'sleeve-ai.workspace_providers' => ['fal'], 'sleeve-ai.fal.key' => 'test-only']);
        app(MockSubscription::class)->reserve($user->id, 'insert', true);
        $this->postJson(self::ENDPOINT, ['plan' => 'Label'] + self::CHECKOUT)->assertJsonPath('subscription.remaining', 1770);
        $this->postJson("/api/v1/releases/$release/ai/cover-draft", ['prompt' => 'Blue', 'consent' => true])
            ->assertStatus(429)->assertJsonValidationErrors('credits');
        Http::assertNothingSent();
    }

    public function test_all_paid_plans_keep_at_least_half_the_price_at_full_budget(): void
    {
        foreach (SubscriptionPlans::PLANS as $name => $plan) {
            $cost = SubscriptionPlans::economics($name);
            $this->assertSame($cost['average'] * 2, $plan['credits']);
            if ($plan['price']) {
                $this->assertGreaterThanOrEqual($plan['price'] / 2, $cost['atLimit']);
                $this->assertGreaterThan($cost['atLimit'], $cost['contribution']);
            }
        }
    }
}
