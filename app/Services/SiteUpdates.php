<?php

namespace App\Services;

use App\Jobs\RefreshArtistSite;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class SiteUpdates
{
    // Persist the intent in the same transaction as the Hub. Queue delivery can be retried.
    public static function record(int $artist, int $release, string $token): void
    {
        $base = SiteRevisions::latest($artist);
        if (! $base?->site_options) {
            return;
        }
        $manual = json_decode($base->site_options, true)['policy']['preset'] === 'manual';
        if ($manual) {
            $live = SiteRevisions::latest($artist, true);
            if (! $live?->site_options || json_decode($live->site_options, true)['policy']['preset'] === 'manual') {
                return;
            }
        }
        DB::table('site_release_updates')->insert([
            'artist_id' => $artist, 'release_id' => $release, 'hub' => $token, 'base_version' => $base->version_number,
            'status' => $manual ? 'skipped' : 'queued', 'issue' => $manual ? 'manual' : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! $manual) {
            DB::afterCommit(fn () => self::dispatch($artist, $token, $base->version_number));
        }
    }

    private static function dispatch(int $artist, string $token, int $version): void
    {
        try {
            RefreshArtistSite::dispatch($artist, $token, $version);
        } catch (Throwable $error) {
            report($error);
        }
    }

    public static function recover(): void
    {
        $pending = DB::table('site_release_updates')->whereIn('status', ['queued', 'scheduled'])
            ->where('updated_at', '<=', now()->subMinutes(3))->orderBy('updated_at')->limit(50)->get();
        foreach ($pending as $row) {
            if ($row->status === 'scheduled' && SiteRevisions::latest($row->artist_id)?->publish_at) {
                DB::table('site_release_updates')->where('id', $row->id)->where('status', 'scheduled')->update(['updated_at' => now()]);

                continue;
            }
            if (DB::table('site_release_updates')->where('id', $row->id)->where('updated_at', $row->updated_at)
                ->where('status', $row->status)->update(['updated_at' => now()])) {
                self::dispatch($row->artist_id, $row->hub, $row->base_version);
            }
        }
    }

    public static function retry(int $artist, int $id): void
    {
        DB::transaction(function () use ($artist, $id) {
            $row = DB::table('site_release_updates')->where('artist_id', $artist)->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($row->status, ['failed', 'queued', 'partial']), 409, 'This update is no longer pending.');
            DB::table('site_release_updates')->where('id', $id)->update(['status' => 'queued', 'updated_at' => now()]);
            DB::afterCommit(fn () => self::dispatch($artist, $row->hub, $row->base_version));
        });
    }

    public static function recent(int $artist): array
    {
        return DB::table('site_release_updates as s')->join('releases as r', 's.release_id', '=', 'r.id')
            ->where('s.artist_id', $artist)->where('r.artist_id', $artist)->orderByDesc('s.id')->limit(12)
            ->get(['s.id', 'r.title', 's.status', 's.issue', 's.result_version as version'])->all();
    }

    private static function finish(string $token, string $status, ?int $version = null, ?string $issue = null): void
    {
        DB::table('site_release_updates')->where('hub', $token)->update([
            'status' => $status, 'issue' => $issue, 'result_version' => $version, 'updated_at' => now(),
        ]);
    }

    public static function process(int $artistId, string $token, int $version): void
    {
        DB::transaction(function () use ($artistId, $token, $version) {
            $artist = DB::table('artists')->where('id', $artistId)->lockForUpdate()->first();
            $row = DB::table('site_release_updates')->where('artist_id', $artistId)->where('hub', $token)->lockForUpdate()->first();
            if (! $artist || ($row && ! in_array($row->status, ['queued', 'scheduled']))) {
                return;
            }
            $base = SiteRevisions::latest($artistId);
            $page = ArtistPage::content($artist);
            $url = SiteRevisions::links($artistId)['/hub/'.$token] ?? '/hub/'.$token;
            if (! $base?->site_options || ! in_array($url, array_column($page['releases'], 'url'), true)) {
                self::finish($token, 'withdrawn');

                return;
            }
            if ($base->publish_at) {
                self::finish($token, 'scheduled');

                return;
            }
            $previous = DB::table('website_configs')->where('artist_id', $artistId)->where('version_number', $version)->first();
            $original = SiteRevisions::options($previous, $page)['policy'];
            $options = SiteRevisions::options($base, $page);
            $policy = $options['policy'];
            $enabled = array_intersect(SiteAutomation::actions($original), SiteAutomation::actions($policy));
            $latest = $page['releases'][0]['url'] === $url;
            // An older album may still enter the catalog and receive its merch.
            if (! $latest) {
                $enabled = array_intersect($enabled, ['shop', 'catalog']);
            }
            if ($row?->issue === 'merch') {
                $enabled = array_intersect($enabled, ['shop']);
            }
            $done = DB::table('website_configs')->where('source_hub', $token)->exists();
            if (! $enabled || ($done && $row?->issue !== 'merch')) {
                self::finish($token, 'skipped', null, $policy['preset'] === 'manual' ? 'manual' : null);

                return;
            }
            $blocks = SiteRevisions::blocks($base);
            $hub = SiteAutomation::hub($artistId, $url);
            $policy['preset'] = 'custom';
            foreach (['promote', 'theme', 'catalog', 'shop', 'banner'] as $key) {
                $policy[$key] = in_array($key, $enabled, true);
            }
            $issue = null;
            $shop = $policy['shop'];
            $policy['shop'] = false;
            $layout = SiteAutomation::propose($hub, $blocks, $options['layout'], $policy);
            if ($layout['products']) {
                $layout['products'] = array_values(array_intersect($layout['products'], array_column(SiteMerch::products($artistId, $layout['products']), 'id')));
            }
            if (! $latest) {
                $layout['catalog'] = array_values(array_intersect(array_column($page['releases'], 'url'), $layout['catalog']));
            }
            if ($shop) {
                try {
                    $layout = DB::transaction(fn () => SiteAutomation::propose($hub, $blocks, $layout, ['preset' => 'shop'] + $policy));
                } catch (Throwable $e) {
                    if (! $e instanceof HttpExceptionInterface || $e->getStatusCode() !== 422) {
                        report($e);
                    }
                    $issue = 'merch';
                }
            }
            if ($layout === $options['layout']) {
                self::finish($token, $issue ? 'failed' : 'skipped', null, $issue);

                return;
            }
            // Only intervening automatic revisions can be rebased without another approval.
            $manual = DB::table('website_configs')->where('artist_id', $artistId)->where('version_number', '>', $version)
                ->whereNull('source_hub')->exists();
            $live = $original['automatic'] && $policy['automatic'] && $artist->website_token
                && $previous?->update_mode === 'published' && $base->update_mode === 'published' && ! $manual;
            $options['layout'] = $layout;
            $number = SiteRevisions::append($artistId, $base->version_number, $blocks, $options, $live, $done ? null : $token);
            self::finish($token, $issue ? 'partial' : ($live ? 'published' : 'draft'), $number, $issue);
        }, 3);
    }

    // Queue workers call failed() only after all attempts are exhausted.
    public static function failed(int $artist, string $token): void
    {
        DB::table('site_release_updates')->where('artist_id', $artist)->where('hub', $token)
            ->whereIn('status', ['queued', 'scheduled'])->update(['status' => 'failed', 'updated_at' => now()]);
    }
}
