<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class SiteAutomation
{
    public static function actions(array $policy): array
    {
        return match ($policy['preset']) {
            'manual' => [],
            'shop' => ['shop'],
            'banner' => ['banner'],
            'catalog' => ['catalog'],
            'full' => ['promote', 'catalog', 'theme', ...($policy['shop'] ? ['shop'] : []), ...($policy['banner'] ? ['banner'] : [])],
            'custom' => array_values(array_filter(['promote', 'catalog', 'theme', 'shop', 'banner'], fn ($key) => $policy[$key])),
        };
    }

    public static function hub(int $artist, string $url): object
    {
        return DB::table('release_hubs as h')->join('releases as r', 'h.release_id', '=', 'r.id')
            ->where('r.artist_id', $artist)->where('r.published', true)->where('h.public_token', basename($url))
            ->firstOrFail(['r.artist_id', 'r.title', 'h.*']);
    }

    public static function blend(string $base, string $accent, int $influence): string
    {
        $result = '#';
        foreach ([1, 3, 5] as $offset) {
            $a = hexdec(substr($base, $offset, 2));
            $b = hexdec(substr($accent, $offset, 2));
            $result .= sprintf('%02x', round($a + ($b - $a) * $influence / 100));
        }

        return $result;
    }

    public static function propose(object $hub, array $blocks, array $layout, array $policy, string $frame = 'accent'): array
    {
        $url = '/hub/'.$hub->public_token;
        $locked = array_column($blocks, 'locked', 'kind');
        $identity = json_decode($hub->visual_identity ?? '{}', true);
        foreach (self::actions($policy) as $action) {
            if ($action === 'promote' && empty($locked['hero'])) {
                $layout['featured'] = $url;
            }
            if ($action === 'catalog' && empty($locked['music'])) {
                $layout['catalog'] = array_values(array_unique([$url, ...$layout['catalog']]));
            }
            if ($action === 'banner') {
                if ($layout['banner'] && $layout['banner'] !== $url && empty($policy['repeatSponsor'])) {
                    $layout['sponsor'] = null;
                }
                if ($layout['banner'] !== $url || ! $layout['expires']
                    || (isset($layout['bannerDuration']) && $layout['bannerDuration'] !== (int) $policy['bannerDays'])) {
                    $layout['bannerDuration'] = (int) $policy['bannerDays'];
                    $layout['expires'] = now()->addDays($policy['bannerDays'])->toISOString();
                }
                $layout['banner'] = $url;
            }
            if ($action === 'theme' && ! $layout['themeLocked'] && isset($identity[$frame])) {
                $layout['themeFrom'] = $url;
                $layout['accent'] = self::blend($layout['baseAccent'] ?? $layout['accent'], $identity[$frame], $policy['influence']);
                $layout['font'] = $policy['influence'] >= 50 ? (($identity['energy'] ?? 50) < 24 ? 'serif' : 'display')
                    : ($layout['baseFont'] ?? $layout['font']);
            }
            if ($action === 'shop' && empty($locked['merch'])) {
                $layout['products'] = SiteMerch::generate($hub, $policy, $layout['products']);
            }
        }

        return $layout;
    }

    public static function onPublication(int $artistId, string $token, int $baseVersion): void
    {
        SiteUpdates::process($artistId, $token, $baseVersion);
    }
}
