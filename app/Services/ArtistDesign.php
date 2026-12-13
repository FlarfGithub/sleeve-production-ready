<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ArtistDesign
{
    private const DEFAULTS = [
        'featured' => null, 'font' => 'auto', 'palette' => 'auto', 'popup' => true,
        'layout' => 'music', 'shop' => null,
    ];
    private const STORE = '~\Ahttps://[a-z0-9][a-z0-9-]{0,62}\.(?:bandcamp\.com/merch|myshopify\.com/(?:products|collections)/[a-z0-9-]+|bigcartel\.com/product/[a-z0-9-]+)/?\z~D';

    public static function read(?string $json, array $published, array $links = []): array
    {
        $values = array_intersect_key(json_decode($json ?? '{}', true) ?: [], self::DEFAULTS) + self::DEFAULTS;
        $values['featured'] = $links[$values['featured']] ?? $values['featured'];
        if (!in_array($values['featured'], $published, true)) $values['featured'] = null;
        if (!preg_match(self::STORE, $values['shop'] ?? '')) $values['shop'] = null;
        return $values;
    }

    public static function validate(Request $request, ?int $artistId): string
    {
        $design = $request->validate([
            'design' => 'required|array:featured,font,palette,popup,layout,shop',
            'design.featured' => ['present', 'nullable', 'string', 'regex:~\A/hub/[A-Za-z0-9]{32}\z~D'],
            'design.font' => 'required|in:auto,serif,display,mono',
            'design.palette' => 'required|in:auto,scarlet,coast,mint,ink',
            'design.popup' => 'required|boolean',
            'design.layout' => 'required|in:music,tour,bio',
            'design.shop' => ['present', 'nullable', 'string', 'max:300', 'regex:'.self::STORE],
        ])['design'];
        if ($design['featured'] && (!$artistId || !DB::table('release_hubs as h')
            ->join('releases as r', 'r.id', '=', 'h.release_id')
            ->where('r.artist_id', $artistId)->where('r.published', true)
            ->where('h.public_token', substr($design['featured'], 5))->exists())) {
            throw ValidationException::withMessages(['design.featured' => 'Choose one of your published releases.']);
        }
        if ($design['featured']) {
            $design['featured'] = array_flip(SiteRevisions::links($artistId))[$design['featured']] ?? $design['featured'];
        }
        $design['popup'] = (bool) $design['popup'];
        return json_encode($design, JSON_THROW_ON_ERROR);
    }
}
