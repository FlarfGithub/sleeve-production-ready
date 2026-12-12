<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;

// Tiered show economics. Payments are simulated: amounts are recorded, never charged.
final class Shows
{
    public const FEE_RATE = 0.05;
    public const FEE_FIXED_CENTS = 30;

    public static function fee(int $priceCents): int
    {
        return $priceCents > 0 ? min(500, (int) round($priceCents * self::FEE_RATE) + self::FEE_FIXED_CENTS) : 0;
    }

    // What one ticket of this tier contributes towards the show's fixed costs.
    public static function contribution(object $tier): int
    {
        return max(0, $tier->price_eur * 100 - $tier->platform_fee_cents - $tier->perk_cost_cents);
    }

    public static function available(object $tier, $perks): int
    {
        $left = $tier->total_capacity - $tier->sold_count;
        if ($tier->shared_perk_id && isset($perks[$tier->shared_perk_id])) {
            $perk = $perks[$tier->shared_perk_id];
            $left = min($left, $perk->capacity - $perk->used);
        }
        return max(0, $left);
    }

    public static function summary(object $event): array
    {
        $tiers = DB::table('ticket_tiers')->where('event_id', $event->id)->orderBy('position')->get();
        $perks = DB::table('show_perks')->where('event_id', $event->id)->get()->keyBy('id');
        $remaining = max(0, $event->fixed_costs_cents - $event->contribution_cents);
        $cheapest = $tiers->map(fn ($t) => self::contribution($t))->filter()->min();
        $potential = $event->contribution_cents;
        $perkCapacity = $perks->map(fn ($p) => max(0, $p->capacity - $p->used))->all();
        foreach ($tiers->sortByDesc(fn ($t) => self::contribution($t)) as $tier) {
            $count = max(0, $tier->total_capacity - $tier->sold_count);
            if ($tier->shared_perk_id) {
                $count = min($count, $perkCapacity[$tier->shared_perk_id] ?? 0);
                $perkCapacity[$tier->shared_perk_id] -= $count;
            }
            $potential += self::contribution($tier) * $count;
        }

        return [
            'id' => $event->id, 'title' => $event->title, 'city' => $event->city, 'venue' => $event->venue_name,
            'date' => $event->event_date, 'kind' => $event->kind, 'funding' => $event->funding_status,
            'deadline' => $event->reservation_deadline, 'status' => $event->status,
            'url' => $event->public_token ? '/shows/'.$event->public_token : null,
            'fixed_costs_cents' => $event->fixed_costs_cents, 'raised_cents' => $event->contribution_cents,
            'progress' => $event->fixed_costs_cents ? min(100, (int) floor($event->contribution_cents * 100 / $event->fixed_costs_cents)) : 100,
            'break_even' => [
                'remaining_cents' => $remaining,
                // Upper bound: assumes every remaining ticket sells at the lowest-contribution tier.
                'tickets_needed' => $cheapest ? (int) ceil($remaining / $cheapest) : null,
                'viable' => $potential >= $event->fixed_costs_cents,
            ],
            'perks' => $perks->map(fn ($p) => ['name' => $p->name, 'capacity' => $p->capacity, 'used' => $p->used])->values(),
            'tiers' => $tiers->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'section' => $t->section, 'price' => $t->price_eur,
                'fee_cents' => $t->platform_fee_cents, 'capacity' => $t->total_capacity, 'sold' => $t->sold_count,
                'available' => self::available($t, $perks), 'max_per_order' => $t->max_per_order,
                'sale_ends_at' => $t->sale_ends_at, 'contribution_cents' => self::contribution($t),
                'perk' => $t->shared_perk_id ? $perks[$t->shared_perk_id]->name ?? null : null,
                'includes' => json_decode($t->perks ?? '[]', true) ?: [],
            ])->values(),
        ];
    }

    public static function qr(string $text): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd())))->writeString($text);
    }

    // A proposed show becomes confirmed once committed contributions cover its fixed costs.
    public static function settle(int $eventId): void
    {
        $event = DB::table('events')->where('id', $eventId)->lockForUpdate()->first();
        if ($event?->kind !== 'proposed' || $event->funding_status !== 'proposed' || $event->contribution_cents < $event->fixed_costs_cents) {
            return;
        }
        DB::table('events')->where('id', $eventId)->update(['funding_status' => 'confirmed', 'is_crowdfunded' => false, 'updated_at' => now()]);
        DB::table('reservations')->where('event_id', $eventId)->where('status', 'pledged')->update(['status' => 'confirmed', 'updated_at' => now()]);
    }

    // Proposed shows that miss their deadline release every pledge. Nothing was charged.
    public static function expire(): int
    {
        return DB::transaction(function () {
            $ids = DB::table('events')->where('kind', 'proposed')->where('funding_status', 'proposed')
                ->where('reservation_deadline', '<', now()->toDateString())->orderBy('id')->lockForUpdate()->pluck('id');
            if ($ids->isEmpty()) return 0;
            foreach ($ids as $eventId) {
                $tiers = DB::table('ticket_tiers')->where('event_id', $eventId)->orderBy('id')->lockForUpdate()->get();
                DB::table('show_perks')->where('event_id', $eventId)->orderBy('id')->lockForUpdate()->get();
                foreach ($tiers as $tier) {
                    $quantity = (int) DB::table('reservations')->where('event_id', $eventId)->where('ticket_tier_id', $tier->id)->where('status', 'pledged')->sum('quantity');
                    DB::table('ticket_tiers')->where('id', $tier->id)->update(['sold_count' => max(0, $tier->sold_count - $quantity), 'updated_at' => now()]);
                    if ($tier->shared_perk_id) {
                        $perk = DB::table('show_perks')->where('id', $tier->shared_perk_id)->first();
                        DB::table('show_perks')->where('id', $perk->id)->update(['used' => max(0, $perk->used - $quantity), 'updated_at' => now()]);
                    }
                }
            }
            DB::table('events')->whereIn('id', $ids)->update(['funding_status' => 'expired', 'contribution_cents' => 0, 'updated_at' => now()]);
            DB::table('reservations')->whereIn('event_id', $ids)->where('status', 'pledged')->update(['status' => 'released', 'updated_at' => now()]);
            return $ids->count();
        });
    }
}
