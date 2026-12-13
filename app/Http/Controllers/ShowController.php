<?php

namespace App\Http\Controllers;

use App\Services\ReleaseCampaign;
use App\Services\ShowBooking;
use App\Services\Shows;
use Carbon\CarbonImmutable;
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

    public function workspace(Request $request)
    {
        $artist = DB::table('artists')->where('user_id', $request->user()->id)->first();
        if (! $artist) {
            return redirect('/workspace/artist');
        }

        return Inertia::render('ShowsWorkspace', ['artist' => $artist->name, 'demo' => app()->environment(['local', 'testing']),
            'cities' => DB::table('show_demands')->where('artist_id', $artist->id)->groupBy('city')
                ->selectRaw('city, count(*) as requests')->orderByDesc('requests')->orderBy('city')->get(),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request)
    {
        abort_unless(DB::table('artists')->where('user_id', $request->user()->id)->exists(), 403);

        return ['shows' => $this->owned($request)->orderByDesc('e.id')->get()->map(fn ($e) => Shows::summary($e))];
    }

    public function create(Request $request)
    {
        $money = 'numeric|decimal:0,2|min:0|max:5000';
        $data = $request->validate([
            'currency' => 'sometimes|in:RON,EUR', 'timezone' => 'sometimes|timezone|max:64',
            'artwork' => 'sometimes|in:concert,coast,actions',
            'crew' => 'nullable|numeric|decimal:0,2|min:0|max:1000000',
            'title' => 'required|string|max:180', 'city' => 'required|string|max:100', 'venue' => 'required|string|max:180',
            'date' => 'required|date_format:Y-m-d', 'kind' => 'required|in:confirmed,proposed',
            'fixed_costs' => 'required|numeric|decimal:0,2|min:0|max:1000000',
            'deadline' => 'nullable|required_if:kind,proposed|date_format:Y-m-d,Y-m-d\TH:i',
            'perks' => 'array|list|max:4', 'perks.*.name' => 'required|string|max:120', 'perks.*.capacity' => 'required|integer|min:1|max:10000',
            'tiers' => 'required|array|list|min:1|max:6', 'tiers.*.name' => 'required|string|max:80', 'tiers.*.section' => 'nullable|string|max:60',
            'tiers.*.price' => 'required|numeric|decimal:0,2|min:0.01|max:5000', 'tiers.*.capacity' => 'required|integer|min:1|max:10000',
            'tiers.*.max_per_order' => 'nullable|integer|min:1|max:10', 'tiers.*.perk_cost' => 'nullable|'.$money,
            'tiers.*.perk' => 'nullable|integer|min:0|max:3', 'tiers.*.includes' => 'array|max:6', 'tiers.*.includes.*' => 'string|max:80',
            'tiers.*.processing' => 'nullable|'.$money, 'tiers.*.pickup' => 'nullable|string|max:255',
            'tiers.*.sale_starts_at' => 'nullable|date_format:Y-m-d\TH:i',
            'tiers.*.sale_ends_at' => 'nullable|date_format:Y-m-d\TH:i',
        ]);
        $zone = $data['timezone'] ?? 'UTC';
        $toUtc = function (string $input) use ($zone) {
            $local = CarbonImmutable::parse($input, $zone);
            abort_if(strlen($input) > 10 && $local->format('Y-m-d\TH:i') !== $input, 422, 'Invalid local time.');
            if (strlen($input) === 10) {
                $local = $local->addDay()->startOfDay();
            }

            return $local->utc();
        };
        $closes = $toUtc($data['date']);
        $deadline = $data['kind'] === 'proposed' ? $toUtc($data['deadline']) : null;
        abort_if($closes->isPast() || ($deadline && ($deadline->isPast() || $deadline > $closes)), 422, 'Choose an upcoming date and deadline.');
        $fixed = self::minor($data['fixed_costs']);
        $crew = self::minor($data['crew'] ?? 0);
        abort_if($crew > $fixed || ($deadline && ! $fixed), 422, 'Check the venue and crew budget.');
        $user = $request->user();
        $id = Shows::write(function () use ($data, $user, $toUtc, $zone, $closes, $deadline, $fixed, $crew) {
            $now = now();
            $artistId = DB::table('artists')->where('user_id', $user->id)->value('id');
            abort_unless($artistId, 403, 'Create a Sleeve artist profile first.');
            abort_if(DB::table('events')->where('artist_id', $artistId)->count() >= 50, 422, 'Event limit reached.');
            $proposed = $data['kind'] === 'proposed';
            $id = DB::table('events')->insertGetId(['artist_id' => $artistId, 'title' => $data['title'], 'city' => $data['city'],
                'venue_name' => $data['venue'], 'event_date' => $data['date'], 'is_crowdfunded' => $proposed, 'target_budget_eur' => 0,
                'currency' => $data['currency'] ?? 'EUR', 'timezone' => $zone, 'closes_at' => $closes,
                'funding_ends_at' => $deadline, 'crew_cents' => $crew, 'artwork' => $data['artwork'] ?? 'concert',
                'current_funded_eur' => 0, 'status' => 'draft', 'kind' => $data['kind'], 'funding_status' => $proposed ? 'proposed' : null,
                'fixed_costs_cents' => $fixed, 'reservation_deadline' => $proposed ? substr($data['deadline'], 0, 10) : null,
                'created_at' => $now, 'updated_at' => $now]);
            $perkIds = [];
            foreach ($data['perks'] ?? [] as $perk) {
                $perkIds[] = DB::table('show_perks')->insertGetId(['event_id' => $id, 'name' => $perk['name'], 'capacity' => $perk['capacity'], 'created_at' => $now, 'updated_at' => $now]);
            }
            $maxGross = 0;
            foreach ($data['tiers'] as $i => $tier) {
                $perk = $tier['perk'] ?? null;
                abort_if($perk !== null && ! isset($perkIds[$perk]), 422, 'Unknown perk.');
                $start = isset($tier['sale_starts_at']) ? $toUtc($tier['sale_starts_at']) : null;
                $end = isset($tier['sale_ends_at']) ? $toUtc($tier['sale_ends_at']) : $closes;
                abort_if($end > $closes || $end->isPast() || ($start && $start >= $end), 422, 'Check the sale window.');
                $price = self::minor($tier['price']);
                $fee = Shows::fee($price);
                $processing = self::minor($tier['processing'] ?? 0);
                $cost = self::minor($tier['perk_cost'] ?? 0);
                abort_if($price < $fee + $processing + $cost, 422, 'The price must cover per-ticket costs.');
                $maxGross += $price * $tier['capacity'];
                abort_if($maxGross > 2147483647, 422, 'Total exceeds the event limit.');
                DB::table('ticket_tiers')->insert(['event_id' => $id, 'name' => $tier['name'], 'section' => $tier['section'] ?? null,
                    'price_eur' => ($data['currency'] ?? 'EUR') === 'EUR' ? intdiv($price, 100) : 0,
                    'price_minor' => $price, 'platform_fee_cents' => $fee, 'perk_cost_cents' => $cost,
                    'processing_cents' => $processing, 'pickup' => $tier['pickup'] ?? null, 'sale_starts_at' => $start,
                    'total_capacity' => $tier['capacity'], 'sold_count' => 0, 'max_per_order' => $tier['max_per_order'] ?? 4,
                    'sale_ends_at' => $end, 'perks' => json_encode(array_values($tier['includes'] ?? [])),
                    'shared_perk_id' => $perk !== null ? $perkIds[$perk] : null, 'position' => $i, 'created_at' => $now, 'updated_at' => $now]);
            }

            return $id;
        });

        return response()->json(['id' => $id], 201);
    }

    private static function minor(string $value): int
    {
        [$units, $fraction] = array_pad(explode('.', $value), 2, '');

        return (int) $units * 100 + (int) str_pad($fraction, 2, '0');
    }

    public function publish(Request $request, int $id)
    {
        $request->validate(['publication_consent' => 'required|accepted']);

        return Shows::write(function () use ($request, $id) {
            abort_unless($this->owned($request)->where('e.id', $id)->exists(), 404);
            $event = DB::table('events')->where('id', $id)->first();
            abort_if(Shows::closed($event), 422, 'Reservations are closed.');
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

        return ShowBooking::checkIn($id, $data['pass']);
    }

    private function publicShow(string $token): object
    {
        $query = DB::table('events')->where('public_token', $token)->where('status', 'published')->whereIn('kind', ['confirmed', 'proposed']);

        return $query->first() ?? abort(404);
    }

    public function page(Request $request, string $token)
    {
        $event = $this->publicShow($token);
        $user = $request->user();
        $show = Shows::publicSummary($event);

        return Inertia::render('PublicShow', ['show' => $show, 'artist' => DB::table('artists')->where('id', $event->artist_id)->value('name'),
            'token' => $token, 'via' => ReleaseCampaign::token($request->query('via')), 'verified' => (bool) $user?->emailVerificationSatisfied(),
            'signedIn' => (bool) $user, 'passes' => ShowBooking::passes($event->id, $user?->emailVerificationSatisfied() ? $user->id : null)])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function access(Request $request, string $token)
    {
        $this->publicShow($token);
        $via = ReleaseCampaign::token($request->query('via'));
        $destination = '/shows/'.$token.($via ? '?via='.$via : '');
        if ($request->user()?->emailVerificationSatisfied()) {
            return redirect($destination);
        }
        $request->session()->put('ticket.return', $destination);

        return redirect($request->user() ? '/verify-email' : '/login');
    }

    public function reserve(Request $request, string $token)
    {
        $data = $request->validate(['tier' => 'required|integer', 'quantity' => 'required|integer|min:1|max:10',
            'request_key' => 'nullable|uuid', 'total_minor' => 'nullable|integer|min:1', 'via' => 'nullable|string|max:64']);
        $user = $request->user();
        $id = ShowBooking::reserve($token, $user, $data);

        return ['passes' => ShowBooking::passes($id, $user->id), 'show' => Shows::publicSummary($this->publicShow($token))];
    }
}
