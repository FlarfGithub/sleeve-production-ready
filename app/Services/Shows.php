<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

// Tiered show economics. Payments are simulated: amounts are recorded, never charged.
final class Shows
{
    public const SCHEDULE = ['basis_points' => 500, 'fixed_minor' => 30, 'cap_minor' => 500];

    public static function write(\Closure $operation): mixed
    {
        return DB::transaction(function () use ($operation) {
            // SQLite has no row locks. Take the writer slot before the first read,
            // without modifying any rows, including on PHP 8.3 (deferred BEGIN).
            if (DB::getDriverName() === 'sqlite') {
                DB::statement('UPDATE events SET id = id WHERE 0');
            }

            return $operation();
        }, 3);
    }

    public static function fee(int $price): int
    {
        $rule = self::SCHEDULE;

        return $price > 0 ? min($rule['cap_minor'], intdiv($price * $rule['basis_points'] + 5000, 10000) + $rule['fixed_minor']) : 0;
    }

    public static function price(object $tier): int
    {
        return $tier->price_minor ?? $tier->price_eur * 100;
    }

    public static function contribution(object $tier): int
    {
        return self::price($tier) - $tier->platform_fee_cents - $tier->perk_cost_cents - $tier->processing_cents;
    }

    public static function onSale(object $tier): bool
    {
        $now = now()->toDateTimeString();

        return (! $tier->sale_starts_at || $tier->sale_starts_at <= $now)
            && (! $tier->sale_ends_at || $tier->sale_ends_at > $now);
    }

    public static function closed(object $event): bool
    {
        if ($event->funding_status === 'expired') {
            return true;
        }
        if ($event->closes_at ? now()->gte($event->closes_at) : $event->event_date < today()->toDateString()) {
            return true;
        }

        return $event->funding_status === 'proposed' && ($event->funding_ends_at
            ? now()->gte($event->funding_ends_at) : $event->reservation_deadline < today()->toDateString());
    }

    public static function upcoming(): Builder
    {
        $today = today()->toDateString();

        return DB::table('events')->where('status', 'published')->whereNotNull('public_token')
            ->where(fn ($q) => $q->where('closes_at', '>', now())
                ->orWhere(fn ($old) => $old->whereNull('closes_at')->where('event_date', '>=', $today)))
            ->where(fn ($q) => $q->where(fn ($free) => $free->where('kind', 'free')->where('is_crowdfunded', false))
                ->orWhere('kind', 'confirmed')->orWhere('funding_status', 'confirmed')
                ->orWhere(fn ($p) => $p->where('funding_status', 'proposed')
                    ->where(fn ($end) => $end->where('funding_ends_at', '>', now())
                        ->orWhere(fn ($old) => $old->whereNull('funding_ends_at')->where('reservation_deadline', '>=', $today)))));
    }

    // Each shared benefit can only be allocated once across all of its tiers.
    public static function inventory($tiers, $perks, bool $potential = false): int
    {
        $limits = $perks->map(fn ($perk) => max(0, $perk->capacity - $perk->used))->all();
        $sum = 0;
        foreach ($tiers->sortByDesc(fn ($tier) => self::contribution($tier)) as $tier) {
            if (! $potential && ! self::onSale($tier)) {
                continue;
            }
            if ($potential && $tier->sale_ends_at && now()->gte($tier->sale_ends_at)) {
                continue;
            }
            $count = max(0, $tier->total_capacity - $tier->sold_count);
            if ($id = $tier->shared_perk_id) {
                $count = min($count, $limits[$id] ?? 0);
                $limits[$id] = ($limits[$id] ?? 0) - $count;
            }
            $sum += $count * ($potential ? max(0, self::contribution($tier)) : 1);
        }

        return $sum;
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
        $eligible = $tiers->filter(fn ($t) => ! $event->funding_ends_at || $event->funding_status !== 'proposed'
            || ! $t->sale_starts_at || $t->sale_starts_at < $event->funding_ends_at);
        $closed = self::closed($event);
        $potential = $event->contribution_cents + ($closed ? 0 : self::inventory($eligible, $perks, true));
        $totals = [];
        foreach (['gross' => fn ($t) => self::price($t), 'fees' => fn ($t) => $t->platform_fee_cents,
            'processing' => fn ($t) => $t->processing_cents, 'perks' => fn ($t) => $t->perk_cost_cents] as $key => $unit) {
            $totals[$key] = $tiers->sum(fn ($t) => $t->sold_count * $unit($t));
        }

        return [
            'id' => $event->id, 'title' => $event->title, 'city' => $event->city, 'venue' => $event->venue_name,
            'date' => $event->event_date, 'timezone' => $event->timezone, 'currency' => $event->currency,
            'closed' => $closed, 'artwork' => $event->artwork, 'totals' => $totals, 'crew_cents' => $event->crew_cents, 'kind' => $event->kind, 'funding' => $event->funding_status,
            'deadline' => $event->reservation_deadline, 'funding_ends_at' => $event->funding_ends_at, 'status' => $event->status,
            'url' => $event->public_token ? '/shows/'.$event->public_token : null,
            'fixed_costs_cents' => $event->fixed_costs_cents, 'raised_cents' => $event->contribution_cents,
            'progress' => $event->fixed_costs_cents ? min(100, (int) floor($event->contribution_cents * 100 / $event->fixed_costs_cents)) : 100,
            'break_even' => [
                'remaining_cents' => $remaining,
                'viable' => $potential >= $event->fixed_costs_cents,
            ],
            'perks' => $perks->map(fn ($p) => ['name' => $p->name, 'capacity' => $p->capacity, 'used' => $p->used])->values(),
            'tiers' => $tiers->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'section' => $t->section, 'price' => self::price($t) / 100,
                'price_minor' => self::price($t), 'processing_cents' => $t->processing_cents, 'perk_cost_cents' => $t->perk_cost_cents,
                'pickup' => $t->pickup, 'sale_starts_at' => $t->sale_starts_at, 'on_sale' => ! $closed && self::onSale($t),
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
        return (new Writer(new ImageRenderer(new RendererStyle(240, 4), new SvgImageBackEnd)))->writeString($text);
    }

    public static function publicSummary(object $event): array
    {
        $show = self::summary($event);
        $show['tiers'] = $show['tiers']->map(fn ($t) => array_intersect_key($t, array_flip([
            'id', 'name', 'section', 'price', 'price_minor', 'fee_cents', 'available', 'max_per_order',
            'sale_ends_at', 'sale_starts_at', 'on_sale', 'perk', 'pickup', 'includes',
        ])));

        return array_intersect_key($show, array_flip(['title', 'city', 'venue', 'date', 'timezone', 'kind', 'currency',
            'closed', 'artwork', 'funding', 'deadline', 'funding_ends_at', 'progress', 'tiers']));
    }

    // Proposed shows that miss their deadline release every pledge. Nothing was charged.
    public static function expire(): int
    {
        return self::write(function () {
            $ids = DB::table('events')->where('kind', 'proposed')->where('funding_status', 'proposed')
                ->where(fn ($q) => $q->where('funding_ends_at', '<=', now())
                    ->orWhere(fn ($old) => $old->whereNull('funding_ends_at')->where('reservation_deadline', '<', today()->toDateString())))->orderBy('id')->pluck('id');
            if ($ids->isEmpty()) {
                return 0;
            }
            foreach ($ids as $eventId) {
                $tiers = DB::table('ticket_tiers')->where('event_id', $eventId)->orderBy('id')->get();
                DB::table('show_perks')->where('event_id', $eventId)->orderBy('id')->get();
                foreach ($tiers as $tier) {
                    $quantity = (int) DB::table('reservations')->where('event_id', $eventId)->where('ticket_tier_id', $tier->id)->where('status', 'reserved')->sum('quantity');
                    DB::table('ticket_tiers')->where('id', $tier->id)->update(['sold_count' => max(0, $tier->sold_count - $quantity), 'updated_at' => now()]);
                    if ($tier->shared_perk_id) {
                        $perk = DB::table('show_perks')->where('id', $tier->shared_perk_id)->first();
                        DB::table('show_perks')->where('id', $perk->id)->update(['used' => max(0, $perk->used - $quantity), 'updated_at' => now()]);
                    }
                }
            }
            DB::table('events')->whereIn('id', $ids)->update(['funding_status' => 'expired', 'contribution_cents' => 0, 'updated_at' => now()]);
            DB::table('reservations')->whereIn('event_id', $ids)->where('status', 'reserved')->update(['status' => 'cancelled', 'updated_at' => now()]);

            return $ids->count();
        });
    }
}
