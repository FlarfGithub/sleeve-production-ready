<?php

namespace App\Http\Controllers;

use App\Services\CuratorOutreach;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class PromotionController extends Controller
{
    public function demo(string $tool)
    {
        return $this->render($tool, null, [], null, []);
    }

    public function page(Request $request, string $tool)
    {
        $userId = $request->user()->id;
        $releases = DB::table('releases as r')->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->where('a.user_id', $userId)->orderByDesc('r.id')
            ->get(['r.id', 'r.title', 'r.release_date as date', 'a.name as artist']);
        $release = $request->has('release')
            ? $releases->firstWhere('id', $request->integer('release'))
            : $releases->first();
        abort_if($request->has('release') && !$release, 404);

        $tracks = $release ? DB::table('release_tracklist')->where('release_id', $release->id)
            ->orderBy('position')->get(['source_asset_id as id', 'title', 'language', 'primary_artist as artist'])->all() : [];

        return $this->render($tool, $userId, $releases->all(), $release?->id, $tracks);
    }

    private function render(string $tool, ?int $userId, array $releases, ?int $releaseId, array $tracks)
    {
        return Inertia::render('Promotion', [
            ...compact('tool', 'userId', 'releases', 'releaseId', 'tracks'),
            'directory' => CuratorOutreach::directory(),
            'today' => now('Europe/Bucharest')->toDateString(),
        ])->toResponse(request())->header('Cache-Control', 'private, no-store');
    }
}
