<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ArtistSiteController extends Controller
{
    public function site(Request $request)
    {
        $user = $request->user();
        $artist = DB::table('artists')->where('user_id', $user->id)->first();
        $config = $artist ? DB::table('website_configs')->where('artist_id', $artist->id)
            ->orderByDesc('version_number')->first() : null;

        return [
            'version' => $config?->version_number ?? 0,
            'url' => $artist?->website_token ? '/artists/'.$artist->website_token : null,
            'blocks' => $config ? json_decode($config->theme_config ?? '[]', true) : [
                ['kind' => 'hero', 'order' => 0],
                ['kind' => 'bio', 'order' => 1, 'text' => $artist?->bio ?? ''],
                ['kind' => 'events', 'order' => 2],
                ['kind' => 'merch', 'order' => 3],
                ['kind' => 'cta', 'order' => 4, 'text' => 'Follow'],
            ],
        ];
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'version' => 'required|integer|min:0',
            'blocks' => 'required|array|min:1|max:5',
            'blocks.*.kind' => 'required|distinct|in:hero,bio,events,merch,cta',
            'blocks.*.order' => 'required|integer|min:0',
            'blocks.*.text' => 'nullable|string|max:200',
            'blocks.*.color' => 'nullable|regex:/^#[0-9a-f]{6}$/i',
            'blocks.*.hidden' => 'nullable|boolean',
        ]);

        $user = $request->user();
        return DB::transaction(function () use ($user, $data) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->firstOrFail();
            $artist = DB::table('artists')->where('user_id', $user->id)->lockForUpdate()->first();
            $artistId = $artist?->id ?? DB::table('artists')->insertGetId([
                'user_id' => $user->id, 'name' => $user->name,
                'slug' => Str::slug($user->name).'-'.Str::lower(Str::random(12)),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $previous = (int) (DB::table('website_configs')->where('artist_id', $artistId)->max('version_number') ?? 0);
            abort_unless($previous === $data['version'], 409, 'The site changed. Reload before saving.');
            $version = $previous + 1;
            $blocks = collect($data['blocks'])->sortBy('order')->values()->map(fn ($b, $i) => [...$b, 'order' => $i])->all();
            DB::table('website_configs')->insert([
            'artist_id' => $artistId,
            'version_number' => $version,
            'update_mode' => 'draft',
            'primary_cta' => $data['blocks'][count($data['blocks']) - 1]['text'] ?? 'Follow',
            'theme_config' => json_encode($blocks),
            'protected_blocks' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

            return ['version' => $version];
        });
    }

    public function publish(Request $request)
    {
        $data = $request->validate(['version' => 'required|integer|min:1', 'publication_consent' => 'required|accepted']);
        return DB::transaction(function () use ($request, $data) {
            $artist = DB::table('artists')->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $config = DB::table('website_configs')->where('artist_id', $artist->id)->orderByDesc('version_number')->firstOrFail();
            abort_unless((int) $config->version_number === $data['version'], 409, 'The site changed. Reload before publishing.');
            DB::table('website_configs')->where('id', $config->id)->update(['update_mode' => 'published', 'updated_at' => now()]);
            $token = $artist->website_token ?: Str::random(32);
            DB::table('artists')->where('id', $artist->id)->update(['website_token' => $token, 'updated_at' => now()]);
            return ['url' => '/artists/'.$token];
        });
    }
}
