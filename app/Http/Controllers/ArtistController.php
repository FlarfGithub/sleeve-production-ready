<?php

namespace App\Http\Controllers;

use App\Services\ArtistDesign;
use App\Services\ArtistPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

final class ArtistController extends Controller
{
    public function page(Request $request, string $token)
    {
        $artist = DB::table('artists')->whereNotNull('user_id')->where('website_token', $token)
            ->firstOrFail(['id', 'name', 'website_design', 'bio','website_token']);

        return Inertia::render('Artist', ArtistPage::render($artist))
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function settings(Request $request)
    {
        $artist = DB::table('artists')->where('user_id', $request->user()->id)
            ->first(['id', 'name', 'website_design', 'bio', 'website_token']);

        return Inertia::render('ArtistSettings', [
            ...ArtistPage::content($artist),
            'site' => $artist && \App\Services\SiteRevisions::latest($artist->id, true)?->site_options
                ? ArtistPage::render($artist) : null,
            'url' => $this->url($artist?->website_token),
        ]);
    }

    public function preview(Request $request)
    {
        $artist = DB::table('artists')->where('user_id', $request->user()->id)->firstOrFail();
        return Inertia::render('Artist', [...ArtistPage::render($artist, true), 'preview' => true])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request): array
    {
        $profile = $request->validate(['name' => 'required|string|max:120', 'bio' => 'present|nullable|string|max:1200']);
        $userId = $request->user()->id;

        return DB::transaction(function () use ($profile, $userId, $request) {
            // Serialize first-time creation with release and ticket creation.
            DB::table('users')->where('id', $userId)->lockForUpdate()->firstOrFail();
            $artist = DB::table('artists')->where('user_id', $userId)->lockForUpdate()->first();
            $values = [...$profile, 'updated_at' => now()];
            if ($request->has('design')) {
                $values['website_design'] = ArtistDesign::validate($request, $artist?->id);
            }
            if ($artist) {
                DB::table('artists')->where('id', $artist->id)->update($values);
            } else {
                DB::table('artists')->insert([
                    ...$values, 'user_id' => $userId, 'created_at' => now(),
                    'slug' => Str::slug($profile['name']).'-'.Str::lower(Str::random(12)),
                ]);
            }

            return ['profile' => $profile, 'url' => $this->url($artist?->website_token)];
        });
    }

    public function publish(Request $request): array
    {
        $request->validate(['publication_consent' => 'required|accepted']);

        return DB::transaction(function () use ($request) {
            $artist = DB::table('artists')->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $token = $artist->website_token ?? Str::random(32);
            if (! $artist->website_token) {
                DB::table('artists')->where('id', $artist->id)->update(['website_token' => $token, 'updated_at' => now()]);
            }

            return ['url' => $this->url($token)];
        });
    }

    public function unpublish(Request $request): array
    {
        DB::transaction(function () use ($request) {
            $id = DB::table('artists')->where('user_id', $request->user()->id)->lockForUpdate()->value('id');
            DB::table('artists')->where('id',$id)->update(['website_token' => null, 'updated_at' => now()]);
            DB::table('website_configs')->where('artist_id',$id)->whereNotNull('publish_at')->update(['publish_at'=>null]);
        });

        return ['url' => null];
    }

    private function url(?string $token): ?string
    {
        return $token ? route('artist.page', $token, false) : null;
    }
}
