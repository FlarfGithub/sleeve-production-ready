<?php

namespace App\Services;

final class NextHubEvent
{
    public static function forArtist(int $artist): ?object
    {
        return Shows::upcoming()->where('artist_id', $artist)->orderBy('event_date')->orderBy('id')->first(['id','currency','city','venue_name','event_date','public_token','kind','funding_status']);
    }
}
