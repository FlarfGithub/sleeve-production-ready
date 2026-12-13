<?php

namespace App\Http\Controllers;

use App\Services\ReleaseCampaign;
use App\Services\NextHubEvent;
use App\Services\Jackpot\StudioSequence;
use App\Services\ReleaseIdentity;
use App\Services\SiteUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class HubController extends Controller
{
    // Require canonical HTTPS media URLs. No shorteners, arbitrary redirects or server-side fetching.
    private const STREAMING_PATTERNS = [
        'spotify' => '#\Ahttps://open\.spotify\.com/(?:album|track)/[A-Za-z0-9]{22}\z#D',
        'apple_music' => '#\Ahttps://music\.apple\.com/[a-z]{2}/album/[A-Za-z0-9%._~-]+/[0-9]{1,20}(?:\?i=[0-9]{1,20})?\z#D',
        'youtube_music' => '#\Ahttps://music\.youtube\.com/watch\?v=[A-Za-z0-9_-]{11}\z#D',
    ];

    private function streamingLinks(?string $json): array
    {
        $stored = json_decode($json ?? '{}', true);
        $safe = [];
        foreach (self::STREAMING_PATTERNS as $platform => $pattern) {
            $url = $stored[$platform] ?? null;
            if (is_string($url) && preg_match($pattern, $url) === 1) $safe[$platform] = $url;
        }
        return $safe;
    }

    private function completedExports()
    {
        return DB::table('media_exports as e')
            ->join('render_jobs as j', 'j.id', '=', 'e.render_job_id')
            ->join('jackpot_timelines as t', 't.id', '=', 'j.timeline_id')
            ->join('jackpot_projects as p', 'p.id', '=', 't.project_id')
            ->where('j.status', 'completed')->where('e.duration_ms', 15000);
    }

    public function highlights()
    {
        $rows = $this->completedExports()
            ->join('release_hubs as h', 'h.render_job_id', '=', 'j.id')
            ->join('releases as r', 'r.id', '=', 'h.release_id')
            ->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->whereColumn('p.release_id', 'h.release_id')
            ->where('r.published', true)->where('h.listed', true)
            ->orderByDesc('h.published_at')->orderByDesc('h.id')->limit(12)
            ->get(['h.public_token', 'r.title', 'a.name', 'e.export_url']);

        // Playback goes through preview() so revocation and source integrity still apply.
        $items = $rows->filter(fn ($row) => $this->available($row->export_url))
            ->map(fn ($row) => [
                'title' => $row->title, 'artist' => $row->name, 'url' => '/hub/'.$row->public_token,
            ])->values();

        return response()->json(['items' => $items])->header('Cache-Control', 'no-store');
    }

    public function status(int $releaseId)
    {
        $hub = DB::table('release_hubs')->where('release_id', $releaseId)->first();
        $previews = $this->completedExports()->where('p.release_id', $releaseId)
            ->orderByDesc('j.id')->limit(60)->get(['j.id as job_id', 'p.id as project_id', 'j.variant_id']);
        $links = $hub ? DB::table('campaign_links as l')->leftJoin('campaign_events as e', 'e.campaign_link_id', '=', 'l.id')
            ->where('l.destination_type', 'release_hub')->where('l.destination_id', $releaseId)
            ->where('l.publication_token', $hub->public_token)
            ->groupBy('l.id', 'l.project_id', 'l.variant_id', 'l.opaque_id')
            ->select('l.project_id', 'l.variant_id', 'l.opaque_id')
            ->selectRaw("count(case when e.event_type = 'visit' then 1 end) as visits")
            ->selectRaw("count(case when e.event_type = 'reservation' then 1 end) as reservations")->get()
            ->map(fn ($l) => ['project_id' => $l->project_id, 'variant_id' => $l->variant_id,
                'url' => '/r/'.$l->opaque_id, 'visits' => (int) $l->visits, 'reservations' => (int) $l->reservations]) : [];
        return ['hub' => $hub ? ['url' => '/hub/'.$hub->public_token, 'job_id' => $hub->render_job_id,
            'listed' => (bool) $hub->listed, 'streaming_links' => (object) $this->streamingLinks($hub->streaming_links)] : null,
            'previews' => $previews, 'links' => $links];
    }

    public function publish(Request $request, int $releaseId)
    {
        $data = $request->validate([
            'job_id' => 'required|integer', 'publication_consent' => 'required|accepted',
            'listed' => 'sometimes|boolean',
            'streaming_links' => 'sometimes|array:spotify,apple_music,youtube_music',
            'streaming_links.*' => 'nullable|string|max:500',
        ]);
        if (array_key_exists('streaming_links', $data)) {
            $links = [];
            foreach (self::STREAMING_PATTERNS as $platform => $pattern) {
                $url = $data['streaming_links'][$platform] ?? null;
                if ($url === null || $url === '') continue;
                if (preg_match($pattern, $url) !== 1) {
                    throw ValidationException::withMessages(['streaming_links.'.$platform => 'Use a direct HTTPS release or track link from this platform, without sharing or tracking parameters.']);
                }
                $links[$platform] = $url;
            }
            $data['streaming_links'] = $links;
        }
        $candidate = $this->completedExports()->where('p.release_id', $releaseId)
            ->where('j.id', $data['job_id'])->value('e.export_url');
        abort_unless($candidate && $this->available($candidate), 422, 'Choose an available completed preview from this release.');
        $cached = DB::table('release_hubs')->where('release_id', $releaseId)
            ->where('render_job_id', $data['job_id'])->value('visual_identity');
        $identity = $cached ?? app(ReleaseIdentity::class)->extract($candidate);
        DB::transaction(function () use ($releaseId, $data, $identity, $candidate) {
            $artist = DB::table('releases')->where('id', $releaseId)->lockForUpdate()->value('artist_id');
            DB::table('artists')->where('id', $artist)->lockForUpdate()->firstOrFail();
            $export = $this->completedExports()->where('p.release_id', $releaseId)->where('j.id', $data['job_id'])->first(['e.export_url','t.timeline_data']);
            abort_unless($export && StudioSequence::canPublish($releaseId,$export->timeline_data) && $candidate === $export->export_url && $this->available($export->export_url), 422, 'Choose an available completed preview from this release.');
            $old = DB::table('release_hubs')->where('release_id', $releaseId)->first();
            $oldLinks = $this->streamingLinks($old?->streaming_links);
            $links = $data['streaming_links'] ?? $oldLinks;
            $listed = (bool) ($data['listed'] ?? $old?->listed ?? false);
            if ($old && (int) $old->render_job_id === (int) $data['job_id'] && $links === $oldLinks) {
                if ((bool) $old->listed !== $listed || (!$old->visual_identity && $identity)) {
                    DB::table('release_hubs')->where('id', $old->id)->update([
                        'visual_identity' => $identity, 'listed' => $listed, 'updated_at' => now(),
                    ]);
                }
                return;
            }
            $linksOnly = $old && (int) $old->render_job_id === (int) $data['job_id'];
            $values = ['visual_identity' => $identity, 'render_job_id' => $data['job_id'], 'public_token' => Str::random(32),
                'listed' => $listed, 'site_token' => $linksOnly ? ($old->site_token ?? $old->public_token) : null,
                'published_at' => $linksOnly ? $old->published_at : now(),
                'streaming_links' => json_encode((object) $links, JSON_THROW_ON_ERROR), 'updated_at' => now()];
            if ($old) DB::table('release_hubs')->where('id', $old->id)->update($values);
            else DB::table('release_hubs')->insert(['release_id' => $releaseId, 'created_at' => now(), ...$values]);
            DB::table('releases')->where('id', $releaseId)->update(['published' => true, 'updated_at' => now()]);
            if (! $linksOnly) {
                SiteUpdates::record($artist, $releaseId, $values['public_token']);
            }
        });
        return $this->status($releaseId);
    }

    public function unpublish(int $releaseId)
    {
        DB::transaction(function () use ($releaseId) {
            DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            DB::table('release_hubs')->where('release_id', $releaseId)->delete();
            DB::table('releases')->where('id', $releaseId)->update(['published' => false, 'updated_at' => now()]);
        });
        return $this->status($releaseId);
    }

    private function publicHub(string $token)
    {
        $hub = DB::table('release_hubs as h')->join('releases as r', 'r.id', '=', 'h.release_id')
            ->join('artists as a', 'a.id', '=', 'r.artist_id')->where('h.public_token', $token)
            ->where('r.published', true)->first(['r.id as release_id', 'r.artist_id', 'r.title', 'r.release_type', 'a.name as artist', 'a.website_token', 'h.visual_identity', 'h.render_job_id', 'h.streaming_links']);
        abort_unless($hub, 404);
        return $hub;
    }

    public function page(Request $request, string $token)
    {
        $hub = $this->publicHub($token);
        $event = NextHubEvent::forArtist($hub->artist_id);
        $via = ReleaseCampaign::token($request->query('via'));
        if ($via && !ReleaseCampaign::activeLink($via)->where('h.public_token', $token)->exists()) {
            $via = null;
        }
        return Inertia::render('Hub', ['title' => $hub->title, 'artist' => $hub->artist,
            'identity' => json_decode($hub->visual_identity ?? 'null', true),
            'artistUrl' => $hub->website_token ? route('artist.page', $hub->website_token, false) : null,
            'eventUrl' => $event ? ($event->kind === 'free' ? '/events/' : '/shows/').$event->public_token.($via ? '?via='.$via : '') : null,
            'eventKind' => $event ? ($event->kind === 'free' ? 'free' : 'ticketed') : null,
            'releaseType' => $hub->release_type, 'previewUrl' => '/hub/'.$token.'/preview',
            'streamingLinks' => (object) $this->streamingLinks($hub->streaming_links)])
            ->toResponse(request())->header('Cache-Control', 'private, no-store');
    }

    public function preview(string $token)
    {
        $hub = $this->publicHub($token);
        $export = $this->completedExports()->where('p.release_id', $hub->release_id)->where('j.id', $hub->render_job_id)->first(['e.export_url','t.timeline_data']);
        abort_unless($export && StudioSequence::canPublish($hub->release_id,$export->timeline_data) && $this->available($export->export_url), 404);
        return response()->file(Storage::disk('local')->path($export->export_url), [
            'Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function available(string $key): bool
    {
        return str_starts_with($key, 'exports/') && Storage::disk('local')->exists($key);
    }
}
