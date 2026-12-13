<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ReleaseCampaign
{
    public static function activeLink(string $token): Builder
    {
        return DB::table('campaign_links as l')->join('release_hubs as h', function ($join) {
            $join->on('h.release_id', '=', 'l.destination_id')->on('h.public_token', '=', 'l.publication_token');
        })->join('releases as r', 'r.id', '=', 'h.release_id')->where('r.published', true)
            ->whereIn('l.destination_type', ['release_hub', 'site_banner', 'site_hero', 'site_popup'])->where('l.opaque_id', $token);
    }

    public static function token(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A[A-Za-z0-9]{32}\z/', $value) === 1 ? $value : null;
    }
}
