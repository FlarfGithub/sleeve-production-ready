<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoAttributionController extends Controller
{
    /**
     * Create campaign link for a variant
     */
    public function createLink(Request $request)
    {
        $data = $request->validate([
            'project_id' => 'required|integer|exists:jackpot_projects,id',
            'variant_id' => 'required|string|max:32',
            'destination_type' => 'required|string|in:release_hub,ticket_page,artist_site',
            'destination_id' => 'nullable|integer',
        ]);

        $release = DB::table('releases')->join('jackpot_projects', 'releases.id', '=', 'jackpot_projects.release_id')
            ->where('jackpot_projects.id', $data['project_id'])->select('releases.*')->firstOrFail();
        $target = match ($data['destination_type']) {
            'release_hub' => $release->id,
            'artist_site' => $release->artist_id,
            'ticket_page' => DB::table('events')->where('artist_id', $release->artist_id)
                ->when(isset($data['destination_id']), fn ($q) => $q->where('id', $data['destination_id']))
                ->orderBy('id')->value('id'),
        };
        abort_if(!$target || (isset($data['destination_id']) && (int) $data['destination_id'] !== $target),
            422, 'Destinația nu aparține acestei lansări.');
        $opaqueId = Str::random(16);

        $linkId = DB::table('campaign_links')->insertGetId([
            'project_id' => $data['project_id'],
            'variant_id' => $data['variant_id'],
            'opaque_id' => $opaqueId,
            'destination_type' => $data['destination_type'],
            'destination_id' => $target,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'link_id' => $linkId,
            'short_url' => route('campaign.redirect', $opaqueId),
            'opaque_id' => $opaqueId,
        ], 201);
    }

    /**
     * Redirect through attribution tracking
     */
    public function redirect(Request $request, string $opaqueId)
    {
        $link = DB::table('campaign_links')
            ->where('opaque_id', $opaqueId)
            ->first();

        if (!$link) {
            abort(404, 'Link not found');
        }

        DB::table('campaign_events')->insert([
            'campaign_link_id' => $link->id,
            'event_type' => 'visit',
            'event_id' => (string) Str::uuid(),
            'event_time' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('campaign.landing', $opaqueId);
    }

    public function landing(string $opaqueId)
    {
        $link = DB::table('campaign_links as l')
            ->join('jackpot_projects as p', 'p.id', '=', 'l.project_id')
            ->join('releases as r', 'r.id', '=', 'p.release_id')
            ->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->select('l.*', 'r.title', 'r.artist_id', 'a.name', 'a.bio')
            ->where('l.opaque_id', $opaqueId)->firstOrFail();
        $event = DB::table('events')->where('artist_id', $link->artist_id)
            ->when($link->destination_type === 'ticket_page' && $link->destination_id,
                fn ($q) => $q->where('id', $link->destination_id))
            ->orderBy('id')->first();
        $tiers = $event ? DB::table('ticket_tiers')->where('event_id', $event->id)->orderBy('id')->get() : [];

        return response()->view('campaign', compact('link', 'event', 'tiers'))->header('Cache-Control', 'no-store');
    }

    /**
     * Record campaign event (play_start, play_3s, click_cta, etc.)
     */
    public function trackEvent(Request $request)
    {
        $data = $request->validate([
            'opaque_id' => 'required|string|size:16',
            'event_type' => 'required|string|in:play_start,play_3s,play_chorus,click_cta',
            'event_data' => 'array',
        ]);

        $link = DB::table('campaign_links')
            ->where('opaque_id', $data['opaque_id'])
            ->first();

        if (!$link) {
            return response()->json(['error' => 'Link not found'], 404);
        }

        $eventId = Str::uuid();

        DB::table('campaign_events')->insert([
            'campaign_link_id' => $link->id,
            'event_type' => $data['event_type'],
            'event_id' => $eventId,
            'event_data' => json_encode($data['event_data'] ?? []),
            'event_time' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['tracked' => true]);
    }

    /**
     * Get analytics for a project
     */
    public function analytics(int $projectId)
    {
        $links = DB::table('campaign_links')
            ->where('project_id', $projectId)
            ->get();

        $variantStats = [];

        foreach ($links as $link) {
            if (!isset($variantStats[$link->variant_id])) {
                $variantStats[$link->variant_id] = [
                    'variant_id' => $link->variant_id,
                    'visits' => 0,
                    'play_starts' => 0,
                    'retained_3s' => 0,
                    'click_cta' => 0,
                    'reservations' => 0,
                ];
            }

            $events = DB::table('campaign_events')
                ->where('campaign_link_id', $link->id)
                ->select('event_type', DB::raw('count(*) as count'))
                ->groupBy('event_type')
                ->pluck('count', 'event_type');

            $variantStats[$link->variant_id]['visits'] += $events['visit'] ?? 0;
            $variantStats[$link->variant_id]['play_starts'] += $events['play_start'] ?? 0;
            $variantStats[$link->variant_id]['retained_3s'] += $events['play_3s'] ?? 0;
            $variantStats[$link->variant_id]['click_cta'] += $events['click_cta'] ?? 0;
            $variantStats[$link->variant_id]['reservations'] += $events['reservation'] ?? 0;
        }

        return response()->json([
            'project_id' => $projectId,
            'variants' => array_values($variantStats),
        ]);
    }
}
