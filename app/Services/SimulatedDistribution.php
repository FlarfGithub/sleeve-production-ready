<?php

namespace App\Services;

final class SimulatedDistribution
{
    public static function catalog(): array
    {
        static $catalog;
        return $catalog ??= json_decode(file_get_contents(base_path('contracts/platforms.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public static function receipt(?string $at): array
    {
        $status = $at ? 'distributed' : 'draft';

        return [
            'mode' => 'simulated',
            'status' => $status,
            'distributed_at' => $at,
            'platforms' => array_map(fn (array $item) => $item + ['status' => $status], self::catalog()),
        ];
    }
}
