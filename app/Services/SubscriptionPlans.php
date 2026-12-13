<?php

namespace App\Services;

final class SubscriptionPlans
{
    // EUR cents, excluding VAT. One credit budgets one cent of AI costs.
    public const PLANS = [
        'Free' => ['price' => 0, 'credits' => 30, 'overhead' => 20, 'releases' => 1, 'commissionBps' => 2000,
            'sample' => ['simple' => 7, 'design' => 3, 'ideas' => 1, 'insert' => 0]],
        'Studio' => ['price' => 1200, 'credits' => 240, 'overhead' => 200, 'releases' => 4, 'commissionBps' => 1000,
            'sample' => ['simple' => 20, 'design' => 10, 'ideas' => 10, 'insert' => 2]],
        'Pro' => ['price' => 2900, 'credits' => 600, 'overhead' => 650, 'releases' => 12, 'commissionBps' => 500,
            'sample' => ['simple' => 40, 'design' => 25, 'ideas' => 15, 'insert' => 6]],
        'Label' => ['price' => 7900, 'credits' => 1800, 'overhead' => 1800, 'releases' => 40, 'commissionBps' => 200,
            'sample' => ['simple' => 120, 'design' => 75, 'ideas' => 45, 'insert' => 18]],
    ];

    public const COST = ['simple' => 1, 'design' => 2, 'ideas' => 2, 'insert' => 30];

    public static function cost(string $action): int
    {
        return self::COST[match ($action) {
            'brief', 'cover-draft', 'transcribe', 'plan', 'speech' => 'simple',
            'cover-design' => 'design',
            'ideas', 'insert' => $action,
        }];
    }

    public static function catalog(): array
    {
        $plans = [];
        foreach (self::PLANS as $name => $plan) {
            $plans[] = ['name' => $name, ...\Illuminate\Support\Arr::only($plan, [
                'price', 'credits', 'sample', 'releases', 'commissionBps',
            ])];
        }

        return ['plans' => $plans, 'costs' => self::COST];
    }

    public static function economics(string $name): array
    {
        $plan = self::PLANS[$name];
        $fee = $plan['price'] ? 35 + (int) ceil($plan['price'] * 3 / 100) : 0;
        $average = 0;
        foreach ($plan['sample'] as $operation => $count) {
            $average += self::COST[$operation] * $count;
        }
        $beforeAi = $plan['price'] - $fee - $plan['overhead'];

        return [
            'fee' => $fee, 'average' => $average,
            'contribution' => $beforeAi - $average, 'atLimit' => $beforeAi - $plan['credits'],
        ];
    }
}
