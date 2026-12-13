<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CampaignAnalytics
{
    public static function trackVisit(string $link, string $source = 'organic'): void
    {
        $campaign = DB::table('campaign_links')->where('opaque_id', $link)->first();
        if (!$campaign) return;

        DB::table('campaign_events')->insert([
            'campaign_link_id' => $campaign->id,
            'event_type' => 'visit',
            'event_id' => (string) Str::uuid(),
            'event_data' => json_encode(['source' => $source]),
            'event_time' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function trackClick(string $link, string $destination = 'release'): void
    {
        $campaign = DB::table('campaign_links')->where('opaque_id', $link)->first();
        if (!$campaign) return;

        DB::table('campaign_events')->insert([
            'campaign_link_id' => $campaign->id,
            'event_type' => 'click_cta',
            'event_id' => (string) Str::uuid(),
            'event_data' => json_encode(['destination' => $destination]),
            'event_time' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function summary(int $campaignId): array
    {
        return self::summarize([$campaignId]);
    }

    private static function summarize(array $campaignIds): array
    {
        $events = DB::table('campaign_events')->whereIn('campaign_link_id', $campaignIds)->get();
        $visits = $events->where('event_type', 'visit')->count();
        $clicks = $events->whereIn('event_type', ['click', 'click_cta'])->count();
        $reservations = $events->where('event_type', 'reservation')->count();

        return [
            'visits' => $visits,
            'clicks' => $clicks,
            'reservations' => $reservations,
            'ctr' => $visits > 0 ? round($clicks / $visits * 100, 2) : 0,
            'conversion_rate' => $clicks > 0 ? round($reservations / $clicks * 100, 2) : 0,
        ];
    }

    public static function adTestResults(int $releaseId, string $variantA, string $variantB): array
    {
        $links = DB::table('campaign_links as l')->join('jackpot_projects as p', 'p.id', '=', 'l.project_id')
            ->where('p.release_id', $releaseId)->whereNotIn('l.destination_type',['site_hero','site_banner','site_popup'])->get(['l.id', 'l.variant_id']);
        $summaryA = self::summarize($links->where('variant_id', $variantA)->pluck('id')->all());
        $summaryB = self::summarize($links->where('variant_id', $variantB)->pluck('id')->all());
        $conclusive = $variantA !== $variantB && min($summaryA['visits'], $summaryB['visits']) >= 100
            && $summaryA['ctr'] !== $summaryB['ctr'];

        return [
            'variant_a' => array_merge(['variant' => $variantA], $summaryA),
            'variant_b' => array_merge(['variant' => $variantB], $summaryB),
            'winner' => $conclusive ? ($summaryA['ctr'] > $summaryB['ctr'] ? 'A' : 'B') : null,
            'confidence' => $conclusive ? 'descriptive_only' : 'inconclusive',
        ];
    }
}
