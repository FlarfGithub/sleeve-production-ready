<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DistributionAllowance
{
    public function __construct(private MockSubscription $subscriptions) {}

    public function terms(int $userId, ?int $albumId = null, ?int $releaseId = null): array
    {
        $account = $this->subscriptions->summary($userId);
        $plan = SubscriptionPlans::PLANS[$account['plan']];
        $slots = DB::table('mock_distribution_slots')->where('user_id', $userId);
        $used = (clone $slots)->where('month', $account['month'])->count();
        $existing = ($albumId || $releaseId) ? $slots->where(function ($query) use ($albumId, $releaseId) {
            if ($albumId) $query->where('album_id', $albumId);
            if ($releaseId) $query->orWhere('release_id', $releaseId);
        })->value('id') : null;

        return [
            'plan' => $account['plan'], 'month' => $account['month'], 'resets' => $account['resets'],
            'used' => $used, 'limit' => $plan['releases'], 'commissionBps' => $plan['commissionBps'],
            'slot' => $existing, 'allowed' => $existing !== null || $used < $plan['releases'],
        ];
    }

    // Called inside the same transaction as the initial submission.
    public function reserve(int $userId, ?int $albumId, ?int $releaseId): void
    {
        $this->subscriptions->lockAccount($userId);
        $terms = $this->terms($userId, $albumId, $releaseId);
        if ($terms['slot']) {
            if ($releaseId) {
                DB::table('mock_distribution_slots')->where('id', $terms['slot'])->whereNull('release_id')
                    ->update(['release_id' => $releaseId]);
            }
            return;
        }
        if (!$terms['allowed']) {
            throw ValidationException::withMessages([
                'distribution_limit' => "Monthly distribution limit reached. Reset on {$terms['resets']} UTC.",
            ]);
        }
        DB::table('mock_distribution_slots')->insert([
            'user_id' => $userId, 'album_id' => $albumId, 'release_id' => $releaseId, 'month' => $terms['month'],
        ]);
    }
}
