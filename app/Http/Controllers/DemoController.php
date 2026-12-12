<?php

namespace App\Http\Controllers;

use App\Services\Ai\DemoAiVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoController extends Controller
{
    private function demoArtistId(): int
    {
        return (int) DB::table('artists')->whereNull('user_id')->where('slug', 'mira-vale')->firstOrFail(['id'])->id;
    }

    private function demoRelease()
    {
        return DB::table('releases')->where('artist_id', $this->demoArtistId())->orderBy('id')->firstOrFail();
    }

    public function state(): array
    {
        $release = $this->demoRelease();
        $event = DB::table('events')->where('artist_id', $release->artist_id)->orderBy('id')->firstOrFail();
        $tiers = DB::table('ticket_tiers')
            ->where('event_id', $event->id)
            ->orderBy('id')
            ->get();

        return [
            'artist' => DB::table('artists')
                ->where('id', $release->artist_id)
                ->value('name'),
            'title' => $release->title,
            'published' => (bool) $release->published,
            'variants' => DB::table('jackpot_videos')
                ->where('release_id', $release->id)
                ->orderBy('id')
                ->get([
                    'id',
                    'ab_test_group as label',
                    'hook_description as hook',
                    'retained_3s as retained',
                    'chorus_retained as chorus',
                    'release_page_clicks as clicks',
                ])
                ->all(),
            'aiVideos' => app(DemoAiVideo::class)->catalog(),
            'event' => [
                'city' => $event->city,
                'venue' => $event->venue_name,
                'date' => $event->event_date,
                'target' => $event->target_budget_eur,
                'funded' => $event->current_funded_eur,
                'fees' => $tiers->sum(
                    fn ($t) => $t->sold_count * $t->platform_fee_cents,
                ) / 100,
                'status' => $event->status,
            ],
            'tiers' => $tiers
                ->map(
                    fn ($t) => [
                        'id' => $t->id,
                        'name' => $t->name,
                        'price' => $t->price_eur,
                        'capacity' => $t->total_capacity,
                        'sold' => $t->sold_count,
                    ],
                )
                ->all(),
            'demands' => DB::table('show_demands')
                ->where('artist_id', $release->artist_id)
                ->groupBy('city')
                ->orderByDesc('total')
                ->selectRaw('city,count(*) as total')
                ->pluck('total', 'city')
                ->all(),
        ];
    }

    public function publish(): array
    {
        DB::table('releases')
            ->where('id', $this->demoRelease()->id)
            ->update(['published' => true]);

        return $this->state();
    }

    public function demand(Request $request): array
    {
        $data = $request->validate([
            'city' => 'required|string|max:80',
            'email' => 'required|email|max:254',
        ]);
        DB::table('show_demands')->insertOrIgnore([
            'artist_id' => $this->demoArtistId(),
            'city' => Str::title($data['city']),
            'fan_email' => Str::lower($data['email']),
        ]);

        return $this->state();
    }

    public function reserve(Request $request): array
    {
        $data = $request->validate([
            'tierId' => 'required|integer|exists:ticket_tiers,id',
            'sourceVideoId' => 'nullable|integer|exists:jackpot_videos,id|prohibits:campaignId',
            'campaignId' => 'nullable|string|size:16|exists:campaign_links,opaque_id',
        ]);
        DB::transaction(function () use ($data) {
            $release = $this->demoRelease();
            if (isset($data['sourceVideoId'])) abort_unless(DB::table('jackpot_videos')->where('release_id', $release->id)->where('id', $data['sourceVideoId'])->exists(), 404);
            $link = null;
            $events = DB::table('events')->where('artist_id', $release->artist_id);
            if (isset($data['campaignId'])) {
                $link = DB::table('campaign_links as l')
                    ->join('jackpot_projects as p', 'p.id', '=', 'l.project_id')
                    ->join('releases as r', 'r.id', '=', 'p.release_id')
                    ->where('r.id', $release->id)->where('l.opaque_id', $data['campaignId'])->select('l.*', 'r.artist_id')->firstOrFail();
                $events->where('artist_id', $link->artist_id);
                if ($link->destination_type === 'ticket_page' && $link->destination_id) {
                    $events->where('id', $link->destination_id);
                }
            }
            $event = $events->orderBy('id')
                ->lockForUpdate()
                ->firstOrFail();
            abort_if($event->status === 'cancelled', 409, 'Concert anulat.');
            $query = DB::table('ticket_tiers')
                ->where('event_id', $event->id)
                ->where('id', $data['tierId']);
            $tier = $query->firstOrFail();
            abort_unless(
                $query
                    ->whereColumn('sold_count', '<', 'total_capacity')
                    ->increment('sold_count'),
                409,
                'Categoria este epuizată.',
            );
            $ticketId = DB::table('tickets')->insertGetId([
                'ticket_tier_id' => $tier->id,
                'source_video_id' => $data['sourceVideoId'] ?? null,
                'qr_hash' => Str::random(64),
                'created_at' => now(),
            ]);
            if ($link) {
                DB::table('campaign_events')->insert([
                    'campaign_link_id' => $link->id,
                    'event_type' => 'reservation',
                    'event_id' => 'ticket:'.$ticketId,
                    'event_data' => json_encode(['ticket_id' => $ticketId]),
                    'event_time' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $funded = $event->current_funded_eur + $tier->price_eur;
            $feeCents = (int) DB::table('ticket_tiers')->where('event_id', $event->id)
                ->selectRaw('coalesce(sum(sold_count * platform_fee_cents), 0) as total')->value('total');
            DB::table('events')
                ->where('id', $event->id)
                ->update([
                    'current_funded_eur' => $funded,
                    'status' => $funded * 100 - $feeCents >= $event->target_budget_eur * 100
                            ? 'confirmed'
                            : $event->status,
                ]);
        });

        return $this->state();
    }
}
