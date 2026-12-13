<?php

namespace Tests\Feature;

use App\Models\Album;
use App\Models\User;
use App\Services\DistributionAllowance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class RoyaltyTest extends TestCase
{
    use RefreshDatabase;

    private const REPORT = '/api/workspace/royalties/reports';
    private const PAYOUT = '/api/workspace/royalties/payouts';
    private const EXPORT = '/api/workspace/royalties/export';
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 12, 15)->startOfDay());
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake();
        $this->actingAs($this->owner = User::factory()->create());
    }

    private function album(string $title = 'City lights'): string
    {
        $album = new Album(['title' => $title, 'artist' => 'Muse', 'release_type' => 'single', 'release_date' => '2026-12-01']);
        $album->user_id = $this->owner->id;
        $folder = (string) \Illuminate\Support\Str::uuid();
        $album->cover_path = "$folder/art.png";
        $album->ready_at = now();
        $album->save();
        Storage::disk('local')->put("$folder/art.png", 'test');
        Storage::disk('local')->put("$folder/song.wav", 'test');
        DB::table('album_tracks')->insert([
            'album_id' => $album->id, 'title' => 'Track', 'position' => 1, 'audio_path' => "$folder/song.wav",
            'duration_ms' => 12000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return "/api/workspace/albums/$album->id";
    }

    private function plan(string $name, int $revision = 0): int
    {
        return $this->postJson('/api/workspace/subscription/checkout', [
            'plan' => $name, 'revision' => $revision, 'outcome' => 'approved', 'confirm' => true,
        ])->assertOk()->json('subscription.revision');
    }

    private function report(int $slot, int $cents = 10000): array
    {
        return ['slot' => $slot, 'platform' => 'spotify', 'grossCents' => $cents,
            'month' => '2026-12-01', 'plan' => 'Free', 'confirm' => true];
    }

    public function test_monthly_quota_counts_once_across_engines_deletion_downgrade_and_reset(): void
    {
        $one = $this->album();
        $two = $this->album('New');
        $slot = $this->postJson("$one/distribution")->assertOk()->assertJsonPath('terms.used', 1)->json('terms.slot');
        $this->postJson("$one/distribution")->assertOk()->assertJsonPath('terms.used', 1);
        $this->postJson("$two/distribution")->assertUnprocessable()->assertJsonValidationErrors('distribution_limit');
        $this->getJson($two)->assertJsonPath('distribution.status', 'draft')->assertJsonPath('terms.allowed', false);
        $albumId = (int) basename($one);
        $linked = $this->postJson("/api/v1/releases/from-album/$albumId")->assertCreated()->json('id');
        $this->getJson("/api/v1/releases/$linked/distribution")->assertJsonPath('terms.slot', $slot);
        DB::transaction(fn () => app(DistributionAllowance::class)->reserve($this->owner->id, $albumId, $linked));
        $this->assertDatabaseCount('mock_distribution_slots', 1);
        $this->deleteJson($one)->assertNoContent();
        $this->postJson("$two/distribution")->assertUnprocessable();
        $revision = $this->plan('Studio');
        $this->postJson("$two/distribution")->assertOk()->assertJsonPath('terms.used', 2);
        $this->plan('Free', $revision);
        $three = $this->album('Next');
        $this->postJson("$three/distribution")->assertUnprocessable();
        $this->travel(1)->month();
        $this->postJson("$three/distribution")->assertOk()->assertJsonPath('terms.used', 1);
        Http::assertNothingSent();
    }

    public function test_commission_is_rounded_on_each_report_and_frozen_between_plans(): void
    {
        $slot = $this->postJson($this->album().'/distribution')->assertOk()->json('terms.slot');
        $data = $this->report($slot);
        foreach ([['grossCents' => 0], ['grossCents' => 0.5], ['commission' => 0], ['feeCents' => 0], ['confirm' => false]] as $bad) {
            $this->postJson(self::REPORT, $bad + $data)->assertUnprocessable();
        }
        $this->postJson(self::REPORT, ['month' => '2026-11-01'] + $data)->assertConflict();
        $this->postJson(self::REPORT, ['plan' => 'Label'] + $data)->assertConflict();
        $this->postJson(self::REPORT, $data)->assertCreated()->assertJsonPath('balance.available', 8000);
        $this->postJson(self::REPORT, $data)->assertConflict();
        $rev = $this->plan('Studio');
        $this->postJson(self::REPORT, ['platform' => 'deezer', 'plan' => 'Studio', 'grossCents' => 105] + $data)
            ->assertCreated()->assertJsonPath('lines.0.fee_cents', 11);
        $rev = $this->plan('Pro', $rev);
        $this->postJson(self::REPORT, ['platform' => 'apple_music', 'plan' => 'Pro'] + $data)
            ->assertCreated()->assertJsonPath('lines.0.fee_cents', 500);
        $this->plan('Label', $rev);
        $this->postJson(self::REPORT, ['platform' => 'tidal', 'plan' => 'Label'] + $data)->assertCreated()
            ->assertJsonPath('lines.0.fee_cents', 200)->assertJsonPath('lines.3.fee_cents', 2000)
            ->assertJsonPath('balance.fees', 2711)->assertJsonPath('balance.available', 27394);
        $this->travel(1)->month();
        $this->postJson(self::REPORT, ['month' => '2027-01-01', 'plan' => 'Label'] + $data)->assertCreated();
        Http::assertNothingSent();
    }

    public function test_payout_threshold_stale_balance_and_private_statement(): void
    {
        $slot = $this->postJson($this->album('=Original').'/distribution')->assertOk()->json('terms.slot');
        $report = $this->report($slot, 3124);
        $rev = $this->postJson(self::REPORT, $report)->assertCreated()->assertJsonPath('balance.available', 2499)->json('balance.revision');
        $payout = ['expectedCents' => 2499, 'revision' => $rev, 'confirm' => true];
        $this->postJson(self::PAYOUT, $payout)->assertUnprocessable();
        $rev = $this->postJson(self::REPORT, ['grossCents' => 1, 'platform' => 'tidal'] + $report)
            ->assertCreated()->json('balance.revision');
        $this->postJson(self::PAYOUT, $payout)->assertConflict();
        $payout = ['expectedCents' => 2500, 'revision' => $rev, 'confirm' => true];
        $this->postJson(self::PAYOUT, $payout)->assertOk()->assertJsonPath('balance.available', 0)
            ->assertJsonPath('payouts.0.amount_cents', 2500);
        $this->postJson(self::PAYOUT, $payout)->assertConflict();
        $this->assertDatabaseCount('mock_royalty_payouts', 1);
        $csv = $this->get(self::EXPORT)->assertOk()->streamedContent();
        $this->assertStringContainsString("'=Original", $csv);
        $this->actingAs(User::factory()->create());
        $this->postJson(self::REPORT, $report)->assertNotFound();
        $this->postJson(self::PAYOUT, $payout)->assertConflict();
        $this->assertStringNotContainsString('Original', $this->get(self::EXPORT)->streamedContent());
        $this->actingAs(User::factory()->unverified()->create())->postJson(self::REPORT, $report)->assertForbidden();
        Http::assertNothingSent();
    }
}
