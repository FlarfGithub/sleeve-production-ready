<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SitePromotion
{
    public static function visit(string $site, string $slot, string $token, bool $record): string
    {
        return DB::transaction(function () use ($site, $slot, $token, $record) {
            $artist = DB::table('artists')->whereNotNull('user_id')->where('website_token', $site)->lockForUpdate()->firstOrFail();
            $revision = SiteRevisions::latest($artist->id, true);
            abort_unless($revision?->site_options, 404);
            $layout = SiteRevisions::options($revision, ArtistPage::content($artist))['layout'];
            $url = '/hub/'.$token;
            $enabled = match ($slot) {
                'banner' => $layout['banner'] === $url,
                'hero', 'popup' => $layout['featured'] === $url && ArtistPage::visible($revision, 'hero')
                    && ($slot === 'popup' ? $layout['popup'] : $layout['action'] !== 'watch'),
                default => false,
            };
            abort_unless($enabled, 404);
            if (! $record) {
                return $url;
            }
            $hub = SiteAutomation::hub($artist->id, $url);
            $variant = DB::table('render_jobs as j')->join('jackpot_timelines as t', 't.id', '=', 'j.timeline_id')
                ->join('jackpot_projects as p', 'p.id', '=', 't.project_id')
                ->where('p.release_id', $hub->release_id)->where('j.id', $hub->render_job_id)->where('j.status', 'completed')
                ->first(['j.variant_id', 'p.id as project_id']);
            if (! $variant) {
                return $url;
            }
            $identity = ['destination_type' => 'site_'.$slot, 'destination_id' => $hub->release_id, 'publication_token' => $token];
            $link = DB::table('campaign_links')->where($identity)->first();
            if (! $link) {
                $id = DB::table('campaign_links')->insertGetId([...$identity, 'project_id' => $variant->project_id,
                    'variant_id' => $variant->variant_id, 'opaque_id' => Str::random(32), 'created_at' => now(), 'updated_at' => now()]);
                $link = DB::table('campaign_links')->find($id);
            }
            DB::table('campaign_events')->insert(['campaign_link_id' => $link->id, 'event_type' => 'visit',
                'event_id' => (string) Str::uuid(), 'event_time' => now(), 'created_at' => now(), 'updated_at' => now()]);

            return $url.'?via='.$link->opaque_id;
        }, 3);
    }

    public static function report(int $artist): array
    {
        return DB::table('campaign_links as l')->join('releases as r', 'r.id', '=', 'l.destination_id')
            ->leftJoin('campaign_events as e', 'e.campaign_link_id', '=', 'l.id')->where('r.artist_id', $artist)
            ->whereIn('l.destination_type', ['site_banner', 'site_hero', 'site_popup'])
            ->groupBy('r.id', 'r.title', 'l.destination_type')->orderByDesc(DB::raw('max(e.event_time)'))->limit(24)
            ->select(['r.title', 'l.destination_type'])
            ->selectRaw("count(case when e.event_type = 'visit' then 1 end) as clicks")
            ->selectRaw("count(case when e.event_type = 'reservation' then 1 end) as reservations")
            ->get()->map(fn ($row) => ['title' => $row->title, 'slot' => substr($row->destination_type, 5),
                'clicks' => (int) $row->clicks, 'reservations' => (int) $row->reservations])->all();
    }
}
