<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ShowBooking
{
    public static function reserve(string $token, User $user, array $data): int
    {
        return Shows::write(function () use ($token, $user, $data) {
            $event = DB::table('events')->where('public_token', $token)->where('status', 'published')
                ->whereIn('kind', ['confirmed', 'proposed'])->first() ?? abort(404);
            $tier = DB::table('ticket_tiers')->where('event_id', $event->id)
                ->where('id', $data['tier'])->first() ?? abort(404);
            $qty = (int) $data['quantity'];
            $key = isset($data['request_key']) ? strtolower($data['request_key']) : null;
            $total = $qty * Shows::price($tier);
            if ($tier->price_minor !== null && $event->currency === 'RON') {
                abort_unless($key && isset($data['total_minor']), 422, 'Confirm the price and provide a request key.');
            }
            // The legacy contract also limits each fan to one booking per tier.
            $existing = DB::table('reservations')->where('event_id', $event->id)->where('user_id', $user->id)
                ->where(function ($q) use ($tier, $key) {
                    $q->where('ticket_tier_id', $tier->id);
                    if ($key) {
                        $q->orWhere('request_key', $key);
                    }
                })->first();
            if ($existing) {
                $snapshot = json_decode($existing->pricing ?? 'null', true);
                abort_if($existing->ticket_tier_id !== $tier->id || $qty !== $existing->quantity
                    || ($key && $existing->request_key !== $key)
                    || (isset($data['total_minor']) && (int) $data['total_minor'] !== ($snapshot['total_minor'] ?? $total)),
                    409, 'Check your existing reservation.');

                return $event->id;
            }
            abort_if(isset($data['total_minor']) && (int) $data['total_minor'] !== $total, 409, 'The price has changed.');
            abort_if($qty > $tier->max_per_order, 422, 'Too many tickets in one order.');
            $perk = $tier->shared_perk_id ? DB::table('show_perks')->where('event_id', $event->id)
                ->where('id', $tier->shared_perk_id)->first() : null;
            abort_if(Shows::closed($event) || ! Shows::onSale($tier), 409, 'Reservations are closed.');
            abort_if($tier->sold_count + $qty > $tier->total_capacity
                || ($tier->shared_perk_id && (! $perk || $perk->used + $qty > $perk->capacity)), 409, 'No places left.');

            DB::table('ticket_tiers')->where('id', $tier->id)->increment('sold_count', $qty);
            if ($perk) {
                DB::table('show_perks')->where('id', $perk->id)->increment('used', $qty);
            }

            $via = ReleaseCampaign::token($data['via'] ?? null);
            $campaign = $via ? ReleaseCampaign::activeLink($via)->where('r.artist_id', $event->artist_id)->value('l.id') : null;
            $net = Shows::contribution($tier) * $qty;
            $pending = $event->funding_status === 'proposed';
            $id = DB::table('reservations')->insertGetId([
                'event_id' => $event->id, 'ticket_tier_id' => $tier->id, 'user_id' => $user->id,
                'reservation_code' => Str::random(32), 'customer_name' => $user->name, 'customer_email' => $user->email,
                'quantity' => $qty, 'request_key' => $key, 'total_price' => number_format($total / 100, 2, '.', ''),
                'fee_cents' => $tier->platform_fee_cents * $qty, 'contribution_cents' => $net,
                'pricing' => json_encode(['currency' => $event->currency, 'unit_minor' => Shows::price($tier),
                    'total_minor' => $total, 'schedule' => Shows::SCHEDULE, 'fee_minor' => $tier->platform_fee_cents,
                    'processing_minor' => $tier->processing_cents, 'perk_minor' => $tier->perk_cost_cents]),
                'status' => $pending ? 'reserved' : 'confirmed', 'campaign_link_id' => $campaign,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($campaign !== null) {
                DB::table('campaign_events')->insert(['campaign_link_id' => $campaign, 'event_type' => 'reservation',
                    'event_id' => (string) Str::uuid(), 'event_time' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('events')->where('id', $event->id)->increment('contribution_cents', $net);
            if (! $pending) {
                self::issue($id, $qty);
            } elseif ($event->contribution_cents + $net >= $event->fixed_costs_cents) {
                DB::table('events')->where('id', $event->id)->update([
                    'funding_status' => 'confirmed', 'is_crowdfunded' => false, 'updated_at' => now(),
                ]);
                $orders = DB::table('reservations')->where('event_id', $event->id)->where('status', 'reserved');
                (clone $orders)->eachById(fn ($r) => self::issue($r->id, $r->quantity));
                $orders->update(['status' => 'confirmed', 'updated_at' => now()]);
            }

            return $event->id;
        });
    }

    private static function issue(int $order, int $quantity): void
    {
        $passes = [];
        for ($i = 1; $i <= $quantity; $i++) {
            $passes[] = ['reservation_id' => $order, 'seat' => $i, 'code' => bin2hex(random_bytes(32))];
        }
        DB::table('show_passes')->insert($passes);
    }

    public static function passes(int $event, ?int $user): array
    {
        if (! $user) {
            return [];
        }

        return DB::table('reservations as r')->join('ticket_tiers as t', 't.id', '=', 'r.ticket_tier_id')
            ->leftJoin('show_passes as p', 'p.reservation_id', '=', 'r.id')
            ->where('r.event_id', $event)->where('r.user_id', $user)->orderBy('r.id')->orderBy('p.seat')
            ->get(['t.id as tier_id', 't.name as tier', 'r.quantity', 'r.status', 'r.reservation_code as reference',
                'p.code', 'p.seat', 'p.checked_in_at'])
            ->map(fn ($r) => [
                'tier_id' => $r->tier_id, 'tier' => $r->tier, 'quantity' => $r->quantity,
                'status' => match ($r->status) {
                    'reserved' => 'pledged', 'cancelled' => 'released', default => $r->status
                },
                'reference' => $r->reference, 'seat' => $r->seat, 'checked_in_at' => $r->checked_in_at,
                'qr' => $r->code && $r->status === 'confirmed' ? Shows::qr($r->code) : null,
            ])->all();
    }

    public static function checkIn(int $event, string $code): array
    {
        return Shows::write(function () use ($event, $code) {
            $pass = DB::table('show_passes as p')->join('reservations as r', 'r.id', '=', 'p.reservation_id')
                ->join('ticket_tiers as t', 't.id', '=', 'r.ticket_tier_id')->where('r.event_id', $event)
                ->where('r.status', 'confirmed')->where('p.code', $code)
                ->first(['p.id', 'p.checked_in_at', 'r.customer_name as name', 't.name as tier', 'p.seat'])
                ?? abort(404, 'Pass not found.');
            $time = $pass->checked_in_at ?? now()->toDateTimeString();
            if (! $pass->checked_in_at) {
                DB::table('show_passes')->where('id', $pass->id)->update(['checked_in_at' => $time]);
            }

            return ['name' => $pass->name, 'tier' => $pass->tier, 'seat' => $pass->seat,
                'duplicate' => (bool) $pass->checked_in_at, 'checked_in_at' => $time];
        });
    }
}
