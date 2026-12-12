<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TicketAtlas
{
    public function concerts(): array
    {
        $events = DB::table('events as e')
            ->join('artists as a', 'a.id', '=', 'e.artist_id')
            ->join('ticket_tiers as t', 't.event_id', '=', 'e.id')
            ->where('e.status', 'published')->whereNotNull('e.public_token')
            ->where('e.is_crowdfunded', false)->where('t.price_eur', 0)
            ->where('e.event_date', '>=', today()->toDateString())
            ->orderBy('e.event_date')->orderBy('e.id')
            ->get(['e.title', 'e.city', 'e.venue_name', 'e.event_date', 'e.public_token',
                'a.name as artist', 't.total_capacity', 't.sold_count']);

        if ($events->isEmpty()) return [];

        // City centres only. A free-text venue is never treated as an exact address.
        $cities = json_decode(file_get_contents(resource_path('data/ticket-cities.json')), true, flags: JSON_THROW_ON_ERROR);
        return $events->map(function ($event) use ($cities) {
            $key = Str::slug($event->city);
            return [
                'title' => $event->title, 'artist' => $event->artist,
                'city' => $event->city, 'venue' => $event->venue_name,
                'date' => $event->event_date, 'point' => $cities[$key] ?? null,
                'available' => max(0, $event->total_capacity - $event->sold_count),
                'url' => '/events/'.$event->public_token,
            ];
        })->all();
    }
}
