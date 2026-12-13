<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class ArtistPage
{
    public static function content(?object $artist, string $name = ''): array
    {
        if (! $artist) {
            return ['design' => ArtistDesign::read(null, []), 'profile' => ['name' => $name, 'bio' => null], 'releases' => [], 'events' => []];
        }

        // Only link through the current public pages, never through workspace assets or exports.
        $releases = DB::table('releases as r')->join('release_hubs as h', 'r.id', '=', 'h.release_id')
            ->where('r.artist_id', $artist->id)->where('r.published', true)
            ->orderByDesc('h.published_at')->orderByDesc('h.id')
            ->get(['r.title', 'r.release_type', 'h.visual_identity', 'h.public_token', 'h.site_token']);
        $links = [];
        foreach ($releases as $row) {
            if ($row->site_token) {
                $links['/hub/'.$row->site_token] = '/hub/'.$row->public_token;
            }
        }
        $releases = $releases->map(fn ($row) => ['title' => $row->title, 'type' => $row->release_type,
                'identity' => json_decode($row->visual_identity ?? 'null', true), 'url' => '/hub/'.$row->public_token]);

        // Match TicketController::page, including the free tier requirement.
        $events = DB::table('events')->where('artist_id', $artist->id)
            ->where('event_date', '>=', now()->toDateString())
            ->where('status', 'published')->whereNotNull('public_token')->where('is_crowdfunded', false)->where('kind', 'free')
            ->whereExists(fn ($tier) => $tier->select('id')->from('ticket_tiers')
                ->whereColumn('event_id', 'events.id')->where('price_eur', 0))
            ->orderBy('event_date')->orderBy('id')
            ->get(['title', 'event_date', 'city', 'venue_name', 'public_token'])
            ->map(fn ($row) => [
                'title' => $row->title, 'date' => $row->event_date, 'city' => $row->city,
                'venue' => $row->venue_name, 'url' => '/events/'.$row->public_token,
            ]);

        $paid = Shows::upcoming()->where('artist_id', $artist->id)->whereIn('kind', ['confirmed', 'proposed'])
            ->get(['title', 'event_date', 'city', 'venue_name', 'public_token'])
            ->map(fn ($e) => ['title' => $e->title, 'date' => $e->event_date, 'city' => $e->city,
                'venue' => $e->venue_name, 'url' => '/shows/'.$e->public_token]);

        return ['design' => ArtistDesign::read($artist->website_design, $releases->pluck('url')->all(), $links),
            'profile' => ['name' => $artist->name, 'bio' => $artist->bio], 'releases' => $releases->all(),
            'events' => $events->concat($paid)->sortBy('date')->values()->all()];
    }

    public static function render(object $artist, bool $draft = false): array
    {
        $page = self::content($artist);
        $revision = SiteRevisions::latest($artist->id, ! $draft);
        $blocks = json_decode($revision?->theme_config ?? 'null', true);
        $page['blocks'] = is_array($blocks) && array_is_list($blocks) ? $blocks : null;
        if (! $revision?->site_options) {
            return $page;
        }

        if (! $draft) {
            $page['blocks'] = array_map(static fn ($block) => ($block['hidden'] ?? false)
                ? ['kind' => $block['kind'], 'order' => $block['order'], 'hidden' => true] : $block, $page['blocks'] ?? []);
            if (! self::visible($revision, 'bio')) {
                $page['profile']['bio'] = null;
            }
            if (! self::visible($revision, 'merch')) {
                $page['design']['shop'] = null;
            }
        }
        $options = SiteRevisions::options($revision, $page);
        $layout = $options['layout'];
        $allowed = array_filter([...$layout['catalog'], $layout['featured'], $layout['banner']]);
        $page['releases'] = array_values(array_filter($page['releases'], fn ($r) => in_array($r['url'], $allowed, true)));
        $page['design']['featured'] = $layout['featured'];
        $page['layout'] = $layout;
        if (! $draft && $artist->website_token) {
            $page['layout']['promotionBase'] = '/artists/'.$artist->website_token.'/go';
        }
        $page['products'] = self::visible($revision, 'merch')
            ? SiteMerch::products($artist->id, $layout['products'], $draft ? null : $artist->website_token)
            : [];
        unset($page['layout']['products'], $page['layout']['baseAccent'], $page['layout']['baseFont'], $page['layout']['themeFrom'], $page['layout']['bannerDuration']);
        if (! $layout['banner']) {
            $page['layout']['sponsor'] = null;
        }
        $page['cityUrl'] = ! $draft && self::visible($revision, 'city') ? '/artists/'.$artist->website_token.'/city' : null;

        return $page;
    }

    public static function visible(?object $revision, string $kind): bool
    {
        if (! $revision?->site_options) {
            return false;
        }
        $block = collect(json_decode($revision->theme_config, true))->firstWhere('kind', $kind);

        return $block && ! ($block['hidden'] ?? false);
    }
}
