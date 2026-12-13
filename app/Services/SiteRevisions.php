<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SiteRevisions
{
    public const KINDS = ['hero', 'music', 'bio', 'events', 'merch', 'city', 'cta'];

    public const POLICY = [
        'preset' => 'manual', 'automatic' => false, 'promote' => false, 'catalog' => false,
        'theme' => false, 'banner' => false, 'shop' => false, 'shirt' => true, 'poster' => false, 'shirtPrice' => 29,
        'posterPrice' => 15, 'pickup' => false, 'garment' => 'black', 'placement' => 'center',
        'bannerDays' => 14, 'repeatSponsor' => false, 'influence' => 80,
    ];

    public static function latest(?int $artist, bool $published = false): ?object
    {
        return DB::table('website_configs')->where('artist_id', $artist)
            ->when($published, fn ($q) => $q->where('update_mode', 'published'))
            ->orderByDesc('version_number')->first();
    }

    public static function blocks(?object $revision): array
    {
        $blocks = json_decode($revision?->theme_config ?? 'null', true);
        if (! is_array($blocks) || ! array_is_list($blocks)) {
            $blocks = [];
        }
        foreach (self::KINDS as $kind) {
            if (! in_array($kind, array_column($blocks, 'kind'))) {
                $blocks[] = ['kind' => $kind, 'order' => count($blocks),
                    'hidden' => $revision ? $kind !== 'music' : in_array($kind, ['city', 'cta'])];
            }
        }

        return $blocks;
    }

    // Only private site state uses the original reference. Public routes always require the current URL.
    public static function links(int $artist): array
    {
        $links = [];
        $rows = DB::table('release_hubs as h')->join('releases as r', 'r.id', '=', 'h.release_id')
            ->where('r.artist_id', $artist)->where('r.published', true)->whereNotNull('h.site_token')
            ->get(['h.site_token', 'h.public_token']);
        foreach ($rows as $row) {
            $links['/hub/'.$row->site_token] = '/hub/'.$row->public_token;
        }

        return $links;
    }

    private static function mapLayout(array $layout, array $links): array
    {
        foreach (['featured', 'banner', 'themeFrom'] as $field) {
            if (isset($layout[$field])) {
                $layout[$field] = $links[$layout[$field]] ?? $layout[$field];
            }
        }
        $layout['catalog'] = array_map(fn ($url) => $links[$url] ?? $url, $layout['catalog']);

        return $layout;
    }

    public static function options(?object $revision, array $page): array
    {
        $current = json_decode($revision?->site_options ?? 'null', true);
        $urls = array_column($page['releases'], 'url');
        $design = $page['design'];
        $featured = $design['featured'] ?? $urls[0] ?? null;
        $identity = collect($page['releases'])->firstWhere('url', $featured)['identity'] ?? [];
        $palette = ['scarlet' => '#ff3535', 'coast' => '#8dcaff', 'mint' => '#8cebc0', 'ink' => '#ededee'];
        $layout = $current['layout'] ?? [
            'template' => 'stage', 'accent' => $palette[$design['palette']] ?? $identity['accent'] ?? '#9bdebe',
            'font' => $design['font'] === 'auto' ? (($identity['energy'] ?? 50) < 24 ? 'serif' : 'display') : $design['font'],
            'action' => 'listen', 'featured' => $featured, 'catalog' => $urls, 'banner' => null, 'expires' => null,
            'sponsor' => null, 'products' => [], 'themeLocked' => $design['palette'] !== 'auto' || $design['font'] !== 'auto',
            'popup' => $design['popup'] && $revision !== null,
        ];
        if ($current) {
            $layout = self::mapLayout($layout, self::links($revision->artist_id));
        }
        $layout['baseAccent'] ??= $layout['accent'];
        $layout['baseFont'] ??= $layout['font'];
        if (isset($layout['themeFrom']) && ! in_array($layout['themeFrom'], $urls, true)) {
            if (! $layout['themeLocked']) {
                $layout['accent'] = $layout['baseAccent'];
                $layout['font'] = $layout['baseFont'];
            }
            unset($layout['themeFrom']);
        }
        $hadBanner = (bool) $layout['banner'];
        $layout['catalog'] = array_values(array_intersect($layout['catalog'], $urls));
        foreach (['featured', 'banner'] as $key) {
            if (! in_array($layout[$key], $urls, true)) {
                $layout[$key] = null;
            }
        }
        if ($layout['expires'] && Carbon::parse($layout['expires'])->isPast()) {
            $layout['banner'] = null;
        }
        if (! $layout['banner']) {
            $layout['expires'] = null;
            unset($layout['bannerDuration']);
            if ($hadBanner && empty($current['policy']['repeatSponsor'])) {
                $layout['sponsor'] = null;
            }
        }

        return ['layout' => $layout, 'policy' => ($current['policy'] ?? []) + self::POLICY];
    }

    // The caller holds the artist row lock. Old published versions remain available for rollback.
    public static function append(int $artist, int $version, array $blocks, array $options, bool $live = false, ?string $hub = null): int
    {
        $options['layout'] = self::mapLayout($options['layout'], array_flip(self::links($artist)));
        DB::table('website_configs')->where('artist_id', $artist)->whereNotNull('publish_at')->update(['publish_at' => null]);
        DB::table('website_configs')->insert([
            'artist_id' => $artist, 'version_number' => ++$version, 'update_mode' => $live ? 'published' : 'draft',
            'theme_config' => json_encode($blocks, JSON_THROW_ON_ERROR),
            'protected_blocks' => json_encode(array_column(array_filter($blocks, fn ($b) => $b['locked'] ?? false), 'kind')),
            'primary_cta' => $options['layout']['action'], 'site_options' => json_encode($options, JSON_THROW_ON_ERROR),
            'source_hub' => $hub, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $version;
    }

    public static function forPublication(object $draft, ?Carbon $scheduled): ?string
    {
        $options = json_decode($draft->site_options ?? 'null', true);
        if (! $options || ! $options['layout']['banner'] || $draft->update_mode === 'published') {
            return $draft->site_options;
        }
        $layout = $options['layout'];
        $live = self::latest($draft->artist_id, true);
        $current = json_decode($live?->site_options ?? 'null', true)['layout'] ?? [];
        $sameCampaign = ($current['banner'] ?? null) === $layout['banner'] && ($current['expires'] ?? null) === $layout['expires'];
        if (! $sameCampaign && isset($layout['bannerDuration'])) {
            $options['layout']['expires'] = ($scheduled ?? now())->copy()->addDays($layout['bannerDuration'])->toISOString();
        } elseif ($scheduled && $layout['expires'] && Carbon::parse($layout['expires'])->lte($scheduled)) {
            if (! $sameCampaign) {
                throw \Illuminate\Validation\ValidationException::withMessages(['publish_at' => 'The banner expires before the scheduled publication.']);
            }
            // A previous campaign may end before an unrelated scheduled site change.
            $options['layout']['banner'] = $options['layout']['expires'] = null;
            unset($options['layout']['bannerDuration']);
            if (empty($options['policy']['repeatSponsor'])) {
                $options['layout']['sponsor'] = null;
            }
        }

        return json_encode($options, JSON_THROW_ON_ERROR);
    }

    public static function publishDue(): int
    {
        $count = 0;
        foreach (DB::table('website_configs')->where('publish_at', '<=', now())->pluck('artist_id') as $id) {
            $count += DB::transaction(function () use ($id) {
                $artist = DB::table('artists')->where('id', $id)->lockForUpdate()->first();
                $row = self::latest($id);
                if (! $artist?->website_token || ! $row?->publish_at || Carbon::parse($row->publish_at)->isFuture()) {
                    return 0;
                }
                $options = self::options($row, ArtistPage::content($artist));
                $original = self::mapLayout(json_decode($row->site_options, true)['layout'], self::links($id));
                $issue = match (true) {
                    $original['featured'] !== $options['layout']['featured'],
                    $original['catalog'] !== $options['layout']['catalog'] => 'release',
                    $original['banner'] !== $options['layout']['banner'] => 'banner',
                    count($original['products']) !== count(SiteMerch::products($id, $original['products'])) => 'merch',
                    default => null,
                };
                DB::table('website_configs')->where('id', $row->id)->update([
                    'publish_at' => null, 'publish_issue' => $issue, 'update_mode' => $issue ? 'draft' : 'published', 'updated_at' => now(),
                ]);

                return (int) ($issue === null);
            });
        }

        return $count;
    }
}
