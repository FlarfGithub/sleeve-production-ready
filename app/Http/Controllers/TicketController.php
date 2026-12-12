<?php

namespace App\Http\Controllers;

use App\Services\ReleaseCampaign;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

final class TicketController extends Controller
{
    private function owned(Request $request)
    {
        return DB::table('events as e')->join('artists as a', 'a.id', '=', 'e.artist_id')
            ->where('a.user_id', $request->user()->id)->where('e.is_crowdfunded', false)->whereIn('e.status', ['draft', 'published']);
    }

    public function index(Request $request)
    {
        return ['events' => $this->owned($request)->join('ticket_tiers as t', 't.event_id', '=', 'e.id')
            ->where('t.price_eur', 0)->orderByDesc('e.id')->get(['e.id', 'e.title', 'e.city', 'e.venue_name', 'e.event_date',
                'e.status', 'e.public_token', 't.total_capacity', 't.sold_count'])
            ->map(fn ($e) => ['id' => $e->id, 'title' => $e->title, 'city' => $e->city, 'venue' => $e->venue_name,
                'date' => $e->event_date, 'status' => $e->status, 'capacity' => $e->total_capacity, 'reserved' => $e->sold_count,
                'url' => $e->public_token ? '/events/'.$e->public_token : null])];
    }

    public function reservations(Request $request, int $eventId)
    {
        abort_unless($this->owned($request)->where('e.id', $eventId)->exists(), 404);
        return ['reservations' => DB::table('free_ticket_reservations')->where('event_id', $eventId)
            ->orderBy('id')->paginate(100, ['reference', 'created_at'])];
    }

    public function create(Request $request)
    {
        $data = $request->validate(['title' => 'required|string|max:180', 'city' => 'required|string|max:100',
            'venue' => 'required|string|max:180', 'date' => 'required|date_format:Y-m-d|after_or_equal:today', 'capacity' => 'required|integer|min:1|max:10000']);
        $user = $request->user();
        $id = DB::transaction(function () use ($data, $user) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $artist = DB::table('artists')->where('user_id', $user->id)->first();
            $artistId = $artist?->id ?? DB::table('artists')->insertGetId(['user_id' => $user->id, 'name' => $user->name,
                'slug' => Str::slug($user->name).'-'.Str::lower(Str::random(12)), 'created_at' => now(), 'updated_at' => now()]);
            abort_if(DB::table('events')->where('artist_id', $artistId)->count() >= 50, 422, 'Event limit reached.');
            $id = DB::table('events')->insertGetId(['artist_id' => $artistId, 'title' => $data['title'], 'city' => $data['city'],
                'venue_name' => $data['venue'], 'event_date' => $data['date'], 'is_crowdfunded' => false, 'target_budget_eur' => 0,
                'current_funded_eur' => 0, 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ticket_tiers')->insert(['event_id' => $id, 'name' => 'Free admission', 'price_eur' => 0, 'platform_fee_cents' => 0,
                'total_capacity' => $data['capacity'], 'sold_count' => 0, 'created_at' => now(), 'updated_at' => now()]);
            return $id;
        });
        return response()->json(['id' => $id], 201);
    }

    private function ownedEvent(Request $request, int $eventId)
    {
        abort_unless($this->owned($request)->where('e.id', $eventId)->exists(), 404);
        return DB::table('events')->where('id', $eventId)->lockForUpdate()->firstOrFail();
    }

    public function publish(Request $request, int $eventId)
    {
        $request->validate(['publication_consent' => 'required|accepted']);
        return DB::transaction(function () use ($request, $eventId) {
            $event = $this->ownedEvent($request, $eventId);
            abort_if($event->event_date < now()->toDateString(), 422, 'Choose an upcoming event.');
            $token = $event->public_token ?: Str::random(32);
            DB::table('events')->where('id', $eventId)->update(['status' => 'published', 'public_token' => $token, 'updated_at' => now()]);
            return ['url' => '/events/'.$token];
        });
    }

    public function unpublish(Request $request, int $eventId)
    {
        DB::transaction(function () use ($request, $eventId) {
            $this->ownedEvent($request, $eventId);
            abort_if(DB::table('free_ticket_reservations')->where('event_id', $eventId)->exists(), 409, 'Existing reservations must be honored.');
            DB::table('events')->where('id', $eventId)->update(['status' => 'draft', 'public_token' => null, 'updated_at' => now()]);
        });
        return ['url' => null];
    }

    private function publicEvent(string $token, bool $lock = false)
    {
        $query = DB::table('events')->where('public_token', $token)->where('status', 'published')->where('is_crowdfunded', false);
        if ($lock) $query->lockForUpdate();
        $event = $query->first();
        abort_unless($event, 404);
        return $event;
    }

    private function tier(int $eventId)
    {
        return DB::table('ticket_tiers')->where('event_id', $eventId)->where('price_eur', 0)->firstOrFail();
    }

    public function page(Request $request, string $token)
    {
        $event = $this->publicEvent($token);
        $tier = $this->tier($event->id);
        $user = $request->user();
        $reservation = $user?->emailVerificationSatisfied() ? DB::table('free_ticket_reservations')->where('event_id', $event->id)->where('user_id', $user->id)->value('reference') : null;
        return Inertia::render('PublicEvent', ['event' => ['title' => $event->title, 'city' => $event->city, 'venue' => $event->venue_name,
            'date' => $event->event_date, 'artist' => DB::table('artists')->where('id', $event->artist_id)->value('name'),
            'available' => max(0, $tier->total_capacity - $tier->sold_count), 'closed' => $event->event_date < now()->toDateString()],
            'token' => $token, 'via' => ReleaseCampaign::token($request->query('via')),
            'verified' => (bool) $user?->emailVerificationSatisfied(), 'signedIn' => (bool) $user, 'reference' => $reservation])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function access(Request $request, string $token)
    {
        $this->publicEvent($token);
        $via = ReleaseCampaign::token($request->query('via'));
        $destination = '/events/'.$token.($via ? '?via='.$via : '');
        if ($request->user()?->emailVerificationSatisfied()) return redirect($destination);
        $request->session()->put('ticket.return', $destination);
        return redirect($request->user() ? '/verify-email' : '/login');
    }

    public function reserve(Request $request, string $token)
    {
        return DB::transaction(function () use ($request, $token) {
            $event = $this->publicEvent($token, true);
            $tier = $this->tier($event->id);
            $existing = DB::table('free_ticket_reservations')->where('event_id', $event->id)->where('user_id', $request->user()->id)->first();
            if ($existing) return ['reference' => $existing->reference, 'available' => $tier->total_capacity - $tier->sold_count];
            abort_if($event->event_date < now()->toDateString(), 409, 'Reservations are closed.');
            abort_unless(DB::table('ticket_tiers')->where('id', $tier->id)->whereColumn('sold_count', '<', 'total_capacity')->increment('sold_count'), 409, 'No places left.');
            $reference = Str::random(32);
            DB::table('free_ticket_reservations')->insert(['event_id' => $event->id, 'user_id' => $request->user()->id,
                'reference' => $reference, 'created_at' => now(), 'updated_at' => now()]);
            $via = ReleaseCampaign::token($request->input('via'));
            $campaignId = $via ? ReleaseCampaign::activeLink($via)->where('r.artist_id', $event->artist_id)->value('l.id') : null;
            if ($campaignId !== null) {
                DB::table('campaign_events')->insert([
                    'campaign_link_id' => $campaignId, 'event_type' => 'reservation', 'event_id' => (string) Str::uuid(),
                    'event_time' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            return ['reference' => $reference, 'available' => $tier->total_capacity - $tier->sold_count - 1];
        });
    }

    public function cancel(Request $request, string $token)
    {
        return DB::transaction(function () use ($request, $token) {
            $event = $this->publicEvent($token, true);
            abort_if($event->event_date < now()->toDateString(), 409, 'Reservations are closed.');
            $tier = $this->tier($event->id);
            if (DB::table('free_ticket_reservations')->where('event_id', $event->id)->where('user_id', $request->user()->id)->delete()) {
                DB::table('ticket_tiers')->where('id', $tier->id)->where('sold_count', '>', 0)->decrement('sold_count');
            }
            return ['reference' => null, 'available' => max(0, $tier->total_capacity - DB::table('ticket_tiers')->where('id', $tier->id)->value('sold_count'))];
        });
    }
}
