<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

final class NextHubEvent
{
    public static function forArtist(int $artist): ?object
    {
        return DB::table('events')->where('artist_id', $artist)
            ->where('status', 'published')->whereNotNull('public_token')
            ->where('event_date', '>=', today()->toDateString())
            ->where(function ($query) {
                $query->where(fn ($q) => $q->where('kind', 'free')->where('is_crowdfunded', false))
                    ->orWhere('kind', 'confirmed')
                    ->orWhere(function ($q) {
                        $q->where('kind', 'proposed')->where(function ($active) {
                            $active->where('funding_status', 'confirmed')
                                ->orWhere(fn ($pending) => $pending->where('funding_status', 'proposed')
                                    ->where('reservation_deadline', '>=', today()->toDateString()));
                        });
                    });
            })->orderBy('event_date')->orderBy('id')->first(['id','city','venue_name','event_date','public_token','kind','funding_status']);
    }
}
