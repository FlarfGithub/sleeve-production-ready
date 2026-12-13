<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MockRoyalties
{
    public const MIN_PAYOUT = 2500;

    public function __construct(private MockSubscription $subscriptions, private DistributionAllowance $distribution) {}

    public function lines(int $userId)
    {
        return DB::table('mock_royalty_lines')->where('user_id', $userId);
    }

    private function eligible(int $userId): array
    {
        $rows = DB::table('mock_distribution_slots as s')
            ->leftJoin('albums as a', 'a.id', '=', 's.album_id')
            ->leftJoin('releases as r', 'r.id', '=', 's.release_id')
            ->where('s.user_id', $userId)->latest('s.id')
            ->get(['s.id', 's.release_id', 'a.title as album', 'r.title as studio',
                'a.demo_distributed_at as album_live', 'r.demo_distributed_at as release_live']);
        $destinations = DB::table('distribution_destinations')->whereIn('release_id', $rows->pluck('release_id')->filter())
            ->get(['release_id', 'platform', 'status'])->groupBy('release_id');
        $all = array_column(SimulatedDistribution::catalog(), 'platform');
        $catalog = [];
        foreach ($rows as $row) {
            $stores = $destinations->get($row->release_id, collect());
            $platforms = $row->album_live || ($row->release_live && $stores->isEmpty())
                ? $all : $stores->where('status', 'live')->pluck('platform')->values()->all();
            if ($platforms) {
                $catalog[$row->id] = [
                    'id' => $row->id, 'title' => $row->album_live ? $row->album : $row->studio,
                    'platforms' => $platforms,
                ];
            }
        }
        return $catalog;
    }

    private function balance(int $userId): array
    {
        $totals = $this->lines($userId)->selectRaw('SUM(gross_cents) as gross, SUM(fee_cents) as fees,
            SUM(CASE WHEN payout_id IS NULL THEN gross_cents - fee_cents ELSE 0 END) as available,
            MAX(id) as revision')->first();
        return [
            'gross' => (int) $totals->gross, 'fees' => (int) $totals->fees,
            'available' => (int) $totals->available, 'revision' => (int) $totals->revision,
        ];
    }

    public function overview(int $userId): array
    {
        $terms = $this->distribution->terms($userId);
        $reported = $this->lines($userId)->where('month', $terms['month'])
            ->get(['slot_id', 'platform'])->groupBy('slot_id');
        $catalog = $this->eligible($userId);
        foreach ($catalog as $id => $item) {
            $catalog[$id]['reported'] = $reported->get($id, collect())->pluck('platform')->all();
        }
        return [
            'terms' => $terms, 'catalog' => array_values($catalog), 'minimum' => self::MIN_PAYOUT,
            'platforms' => array_column(SimulatedDistribution::catalog(), 'label', 'platform'),
            'balance' => $this->balance($userId),
            'lines' => $this->lines($userId)->latest('id')->limit(50)->get([
                'id', 'month', 'title', 'platform', 'plan', 'commission_bps', 'gross_cents', 'fee_cents', 'payout_id',
            ]),
            'payouts' => DB::table('mock_royalty_payouts')->where('user_id', $userId)->latest('id')
                ->limit(20)->get(['id', 'amount_cents', 'created_at']),
        ];
    }

    public function report(int $userId, array $data): void
    {
        DB::transaction(function () use ($userId, $data) {
            $this->subscriptions->lockAccount($userId);
            $terms = $this->distribution->terms($userId);
            abort_unless($data['month'] === $terms['month'] && $data['plan'] === $terms['plan'], 409,
                'The plan or reporting period has changed. Reload the statement.');
            $slot = $this->eligible($userId)[$data['slot']] ?? null;
            abort_unless($slot && in_array($data['platform'], $slot['platforms'], true), 404);
            $key = ['slot_id' => $slot['id'], 'platform' => $data['platform'], 'month' => $terms['month']];
            abort_if($this->lines($userId)->where($key)->exists(), 409, 'This monthly report already exists.');
            $gross = $data['grossCents'];
            $rate = $terms['commissionBps'];
            // Round once per platform statement, half up to a whole cent.
            $fee = intdiv($gross * $rate + 5000, 10000);
            DB::table('mock_royalty_lines')->insert($key + [
                'user_id' => $userId, 'title' => $slot['title'], 'gross_cents' => $gross,
                'commission_bps' => $rate, 'fee_cents' => $fee, 'plan' => $terms['plan'], 'created_at' => now(),
            ]);
        }, 3);
    }

    public function withdraw(int $userId, int $expectedCents, int $revision): void
    {
        DB::transaction(function () use ($userId, $expectedCents, $revision) {
            $this->subscriptions->lockAccount($userId);
            $balance = $this->balance($userId);
            abort_if($revision !== $balance['revision'] || $expectedCents !== $balance['available'], 409,
                'The available balance has changed. Reload the statement.');
            if ($balance['available'] < self::MIN_PAYOUT) {
                throw ValidationException::withMessages(['amount' => 'Below the simulated payout threshold.']);
            }
            $id = DB::table('mock_royalty_payouts')->insertGetId([
                'user_id' => $userId, 'amount_cents' => $balance['available'], 'created_at' => now(),
            ]);
            $this->lines($userId)->whereNull('payout_id')->update(['payout_id' => $id]);
        }, 3);
    }
}
