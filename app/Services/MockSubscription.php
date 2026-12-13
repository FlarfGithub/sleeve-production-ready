<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MockSubscription
{
    // A simulated payment must never increase the budget for external calls.
    private const LIVE_CEILING = SubscriptionPlans::PLANS['Free']['credits'];

    public function history(int $userId): array
    {
        $changes = DB::table('mock_subscription_changes')->where('user_id', $userId)
            ->latest('id')->limit(12)->get(['id', 'plan', 'price_cents', 'created_at'])
            ->map(fn ($row) => [
                'id' => (int) $row->id, 'plan' => $row->plan, 'price' => (int) $row->price_cents,
                'date' => Carbon::parse($row->created_at)->utc()->toIso8601String(),
            ])->all();
        $usage = DB::table('monthly_ai_usage')->where('user_id', $userId)
            ->latest('month')->limit(6)->get(['month', 'used', 'live_used'])
            ->map(fn ($row) => [
                'month' => $row->month, 'used' => (int) $row->used, 'liveUsed' => (int) $row->live_used,
            ])->all();

        return compact('changes', 'usage');
    }

    public function summary(int $userId): array
    {
        $month = now('UTC')->startOfMonth();
        $change = DB::table('mock_subscription_changes')->where('user_id', $userId)->latest('id')->first();
        $usage = DB::table('monthly_ai_usage')->where('user_id', $userId)->where('month', $month->toDateString())->first();
        $plan = $change->plan ?? 'Free';
        $limit = SubscriptionPlans::PLANS[$plan]['credits'];
        $used = (int) ($usage->used ?? 0);

        return [
            'plan' => $plan, 'revision' => $change->id ?? 0,
            'month' => $month->toDateString(), 'resets' => $month->addMonth()->toDateString(),
            'limit' => $limit, 'used' => $used, 'remaining' => max(0, $limit - $used),
            'liveUsed' => (int) ($usage->live_used ?? 0), 'liveLimit' => self::LIVE_CEILING,
            'liveMode' => config('sleeve-ai.mode') === 'fal',
        ];
    }

    private function lockAccount(int $userId): void
    {
        // Serialize plan changes and the first reservation of a month on the same row.
        DB::table('users')->where('id', $userId)->lockForUpdate()->firstOrFail();
    }

    public function change(int $userId, string $plan, int $revision, string $outcome): array
    {
        return DB::transaction(function () use ($userId, $plan, $revision, $outcome) {
            $this->lockAccount($userId);
            $current = $this->summary($userId);
            abort_if($revision !== $current['revision'] || $plan === $current['plan'], 409, 'Reload the current subscription.');

            if ($outcome === 'declined') {
                return ['status' => 'declined', 'subscription' => $current];
            }
            DB::table('mock_subscription_changes')->insert([
                'user_id' => $userId, 'plan' => $plan, 'price_cents' => SubscriptionPlans::PLANS[$plan]['price'],
                'created_at' => now(),
            ]);

            return [
                'status' => 'confirmed', 'subscription' => $this->summary($userId),
                'history' => $this->history($userId),
            ];
        }, 3);
    }

    public function reserve(int $userId, string $action, bool $live): void
    {
        $cost = SubscriptionPlans::cost($action);
        DB::transaction(function () use ($userId, $cost, $live) {
            $this->lockAccount($userId);
            $account = $this->summary($userId);
            if ($cost > $account['remaining'] || ($live && $account['liveUsed'] + $cost > self::LIVE_CEILING)) {
                throw ValidationException::withMessages([
                    'credits' => "Insufficient monthly AI credits. Check your subscription. Reset on {$account['resets']} UTC.",
                ])->status(429);
            }

            DB::table('monthly_ai_usage')->updateOrInsert(
                ['user_id' => $userId, 'month' => $account['month']],
                ['used' => $account['used'] + $cost, 'live_used' => $account['liveUsed'] + ($live ? $cost : 0)]
            );
        }, 3);
    }
}
