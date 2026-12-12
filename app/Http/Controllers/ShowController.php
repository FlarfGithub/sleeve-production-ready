<?php

namespace App\Http\Controllers;

use App\Services\ReleaseCampaign;
use App\Services\Shows;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

// Tiered shows (early bird / GA / VIP, shared perks, proposed -> confirmed at break-even).
// Free events stay in TicketController; payments are simulated.
final class ShowController extends Controller
{
    private function owned(Request $request)
    {
        return DB::table('events as e')->join('artists as a', 'a.id', '=', 'e.artist_id')
            ->where('a.user_id', $request->user()->id)->whereIn('e.kind', ['confirmed', 'proposed'])->select('e.*');
    }

    public function index(Request $request)
    {
        return ['shows' => $this->owned($request)->orderByDesc('e.id')->get()->map(fn ($e) => Shows::summary($e))];
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:180', 'city' => 'required|string|max:100', 'venue' => 'required|string|max:180',
            'date' => 'required|date_format:Y-m-d|after_or_equal:today', 'kind' => 'required|in:confirmed,proposed',
            'fixed_costs' => 'required|integer|min:0|max:1000000',
            'deadline' => 'nullable|required_if:kind,proposed|date_format:Y-m-d|after_or_equal:today|before_or_equal:date',
            'perks' => 'array|max:4', 'perks.*.name' => 'required|string|max:120', 'perks.*.capacity' => 'required|integer|min:1|max:10000',
            'tiers' => 'required|array|min:1|max:6', 'tiers.*.name' => 'required|string|max:80', 'tiers.*.section' => 'nullable|string|max:60',
            'tiers.*.price' => 'required|integer|min:1|max:5000', 'tiers.*.capacity' => 'required|integer|min:1|max:10000',
            'tiers.*.max_per_order' => 'nullable|integer|min:1|max:10', 'tiers.*.perk_cost' => 'nullable|integer|min:0|max:5000',
            'tiers.*.perk' => 'nullable|integer|min:0|max:3', 'tiers.*.includes' => 'array|max:6', 'tiers.*.includes.*' => 'string|max:80',
            'tiers.*.sale_ends_at' => 'nullable|date',
        ]);
        abort_if($data['kind'] === 'proposed' && $data['fixed_costs'] < 1, 422, 'A proposed show needs its fixed costs.');
        $user = $request->user();
        $id = DB::transaction(function () use ($data, $user) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $now = now();
            $artistId = DB::table('artists')->where('user_id', $user->id)->value('id') ?? DB::table('artists')->insertGetId(['user_id' => $user->id,
                'name' => $user->name, 'slug' => Str::slug($user->name).'-'.Str::lower(Str::random(12)), 'created_at' => $now, 'updated_at' => $now]);
            abort_if(DB::table('events')->where('artist_id', $artistId)->count() >= 50, 422, 'Event limit reached.');
            $proposed = $data['kind'] === 'proposed';
            $id = DB::table('events')->insertGetId(['artist_id' => $artistId, 'title' => $data['title'], 'city' => $data['city'],
                'venue_name' => $data['venue'], 'event_date' => $data['date'], 'is_crowdfunded' => $proposed, 'target_budget_eur' => $data['fixed_costs'],
                'current_funded_eur' => 0, 'status' => 'draft', 'kind' => $data['kind'], 'funding_status' => $proposed ? 'proposed' : null,
                'fixed_costs_cents' => $data['fixed_costs'] * 100, 'reservation_deadline' => $proposed ? $data['deadline'] : null,
                'created_at' => $now, 'updated_at' => $now]);
            $perkIds = [];
            foreach ($data['perks'] ?? [] as $perk) {
                $perkIds[] = DB::table('show_perks')->insertGetId(['event_id' => $id, 'name' => $perk['name'], 'capacity' => $perk['capacity'], 'created_at' => $now, 'updated_at' => $now]);
            }
            foreach ($data['tiers'] as $i => $tier) {
                $perk = $tier['perk'] ?? null;
                abort_if($perk !== null && ! isset($perkIds[$perk]), 422, 'Unknown perk.');
                DB::table('ticket_tiers')->insert(['event_id' => $id, 'name' => $tier['name'], 'section' => $tier['section'] ?? null,
                    'price_eur' => $tier['price'], 'platform_fee_cents' => Shows::fee($tier['price'] * 100), 'perk_cost_cents' => ($tier['perk_cost'] ?? 0) * 100,
                    'total_capacity' => $tier['capacity'], 'sold_count' => 0, 'max_per_order' => $tier['max_per_order'] ?? 4,
                    'sale_ends_at' => $tier['sale_ends_at'] ?? null, 'perks' => json_encode(array_values($tier['includes'] ?? [])),
                    'shared_perk_id' => $perk !== null ? $perkIds[$perk] : null, 'position' => $i, 'created_at' => $now, 'updated_at' => $now]);
            }
            return $id;
        });
        return response()->json(['id' => $id], 201);
    }

    public function publish(Request $request, int $id)
    {
        $request->validate(['publication_consent' => 'required|accepted']);
        return DB::transaction(function () use ($request, $id) {
            abort_unless($this->owned($request)->where('e.id', $id)->exists(), 404);
            $event = DB::table('events')->where('id', $id)->lockForUpdate()->first();
            abort_if($event->event_date < now()->toDateString(), 422, 'Choose an upcoming event.');
            abort_if($event->funding_status === 'expired' || ($event->funding_status === 'proposed' && $event->reservation_deadline < now()->toDateString()), 422, 'Reservations are closed.');
            $token = $event->public_token ?: Str::random(32);
            DB::table('events')->where('id', $id)->update(['status' => 'published', 'public_token' => $token, 'updated_at' => now()]);
            return ['url' => '/shows/'.$token];
        });
    }

    // Door check: the organiser scans the pass QR and gets the holder's tier and quantity.
    public function check(Request $request, int $id)
    {
        $data = $request->validate(['pass' => 'required|string|size:64']);
        abort_unless($this->owned($request)->where('e.id', $id)->exists(), 404);
        $pass = DB::table('reservations as r')->join('ticket_tiers as t', 't.id', '=', 'r.ticket_tier_id')->where('r.event_id', $id)
            ->where('r.pass_hash', $data['pass'])->first(['r.customer_name as name', 'r.quantity', 'r.status', 't.name as tier']);
        abort_unless($pass, 404, 'Pass not found.');
        return (array) $pass;
    }

    private function publicShow(string $token, bool $lock = false): object
    {
        $query = DB::table('events')->where('public_token', $token)->where('status', 'published')->whereIn('kind', ['confirmed', 'proposed']);
        if ($lock) $query->lockForUpdate();
        return $query->first() ?? abort(404);
    }

    private function passes(int $eventId, ?int $userId): array
    {
        if (! $userId) return [];
        return DB::table('reservations as r')->join('ticket_tiers as t', 't.id', '=', 'r.ticket_tier_id')
            ->where('r.event_id', $eventId)->where('r.user_id', $userId)->orderBy('r.id')
            ->get(['t.name as tier', 'r.quantity', 'r.status', 'r.reservation_code as reference', 'r.pass_hash'])
            ->map(fn ($r) => ['tier' => $r->tier, 'quantity' => $r->quantity, 'status' => $r->status, 'reference' => $r->reference, 'qr' => Shows::qr($r->pass_hash)])->all();
    }

    public function page(Request $request, string $token)
    {
        $event = $this->publicShow($token);
        $user = $request->user();
        $show = Shows::summary($event);
        unset($show['fixed_costs_cents'], $show['raised_cents'], $show['break_even']);
        return Inertia::render('PublicShow', ['show' => $show, 'artist' => DB::table('artists')->where('id', $event->artist_id)->value('name'),
            'token' => $token, 'via' => ReleaseCampaign::token($request->query('via')), 'verified' => (bool) $user?->emailVerificationSatisfied(),
            'signedIn' => (bool) $user, 'passes' => $this->passes($event->id, $user?->id)])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function access(Request $request, string $token)
    {
        $this->publicShow($token);
        $via = ReleaseCampaign::token($request->query('via'));
        $destination = '/shows/'.$token.($via ? '?via='.$via : '');
        if ($request->user()?->emailVerificationSatisfied()) return redirect($destination);
        $request->session()->put('ticket.return', $destination);
        return redirect($request->user() ? '/verify-email' : '/login');
    }

    public function reserve(Request $request, string $token)
    {
        $data = $request->validate(['tier' => 'required|integer', 'quantity' => 'required|integer|min:1|max:10', 'via' => 'nullable|string|max:64']);
        $user = $request->user();
        abort_unless($user->emailVerificationSatisfied(), 403, 'Your email address is not verified.');
        return DB::transaction(function () use ($data, $user, $token) {
            $event = $this->publicShow($token, true);
            $tier = DB::table('ticket_tiers')->where('id', $data['tier'])->where('event_id', $event->id)->lockForUpdate()->first() ?? abort(404);
            $today = now()->toDateString();
            if (! DB::table('reservations')->where('ticket_tier_id', $data['tier'])->where('user_id', $user->id)->exists()) {
                abort_if($event->event_date < $today || $event->funding_status === 'expired'
                    || ($event->funding_status === 'proposed' && $event->reservation_deadline < $today), 409, 'Reservations are closed.');
                abort_if($tier->sale_ends_at && now()->greaterThan($tier->sale_ends_at), 409, 'This tier is no longer on sale.');
                $qty = $data['quantity'];
                abort_if($qty > $tier->max_per_order, 422, 'Too many tickets in one order.');
                abort_unless(DB::table('ticket_tiers')->where('id', $tier->id)->whereRaw('sold_count + ? <= total_capacity', [$qty])->increment('sold_count', $qty), 409, 'No places left.');
                if ($tier->shared_perk_id) {
                    abort_unless(DB::table('show_perks')->where('id', $tier->shared_perk_id)->whereRaw('used + ? <= capacity', [$qty])->increment('used', $qty), 409, 'No places left.');
                }
                $via = ReleaseCampaign::token($data['via'] ?? null);
                $campaignId = $via ? ReleaseCampaign::activeLink($via)->where('r.artist_id', $event->artist_id)->value('l.id') : null;
                $contribution = Shows::contribution($tier) * $qty;
                DB::table('reservations')->insert(['event_id' => $event->id, 'ticket_tier_id' => $tier->id, 'user_id' => $user->id,
                    'reservation_code' => Str::random(32), 'customer_name' => $user->name, 'customer_email' => $user->email, 'quantity' => $qty,
                    'total_price' => $tier->price_eur * $qty, 'fee_cents' => $tier->platform_fee_cents * $qty, 'contribution_cents' => $contribution,
                    'status' => $event->funding_status === 'proposed' ? 'pledged' : 'confirmed', 'pass_hash' => bin2hex(random_bytes(32)),
                    'campaign_link_id' => $campaignId, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('events')->where('id', $event->id)->increment('contribution_cents', $contribution);
                if ($campaignId !== null) {
                    DB::table('campaign_events')->insert(['campaign_link_id' => $campaignId, 'event_type' => 'reservation', 'event_id' => (string) Str::uuid(),
                        'event_time' => now(), 'created_at' => now(), 'updated_at' => now()]);
                }
                Shows::settle($event->id);
            }
            return ['passes' => $this->passes($event->id, $user->id)];
        });
    }
}
