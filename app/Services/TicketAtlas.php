<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TicketAtlas
{
    public function concerts(): array
    {
        $events = Shows::upcoming()->join('artists as a', 'a.id', '=', 'events.artist_id')
            ->whereNotNull('a.user_id')->orderBy('event_date')->orderBy('events.id')
            ->get(['events.id', 'events.title', 'events.city', 'venue_name', 'event_date', 'public_token',
                'a.name as artist', 'kind', 'funding_status', 'currency']);
        if ($events->isEmpty()) return [];
        $ids = $events->pluck('id');
        $tiers = DB::table('ticket_tiers')->whereIn('event_id', $ids)->get()->groupBy('event_id');
        $perks = DB::table('show_perks')->whereIn('event_id', $ids)->get()->groupBy('event_id');

        // City centres only. A free-text venue is never treated as an exact address.
        $cities = json_decode(file_get_contents(resource_path('data/ticket-cities.json')), true, flags: JSON_THROW_ON_ERROR);
        return $events->map(function ($event) use ($cities, $tiers, $perks) {
            $free = $event->kind === 'free';
            $items = $tiers->get($event->id, collect())->filter(fn ($t) => !$free || !Shows::price($t));
            if ($items->isEmpty()) return null;
            $limits = $perks->get($event->id, collect())->keyBy('id');
            $open = $items->filter(fn ($t) => Shows::onSale($t) && Shows::available($t, $limits));
            $key = Str::slug($event->city);
            return [
                'title' => $event->title, 'artist' => $event->artist,
                'city' => $event->city, 'venue' => $event->venue_name,
                'date' => $event->event_date, 'point' => $cities[$key] ?? null,
                'available' => Shows::inventory($items, $limits), 'currency' => $event->currency,
                'from_minor' => $open->map(fn ($t) => Shows::price($t))->min(),
                'proposed' => $event->funding_status === 'proposed',
                'free' => $free, 'url' => ($free ? '/events/' : '/shows/').$event->public_token,
            ];
        })->filter()->values()->all();
    }
}
