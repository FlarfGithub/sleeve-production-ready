<?php

namespace App\Http\Controllers;

use App\Services\Jackpot\ProjectStatusService;
use App\Services\DistributionWorkflow;
use App\Services\SimulatedDistribution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

final class WorkspaceController extends Controller
{
    public function page(Request $request)
    {
        return Inertia::render('Workspace', ['name' => $request->user()->name]);
    }

    public function index(Request $request)
    {
        return ['releases' => DB::table('releases as r')->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->where('a.user_id', $request->user()->id)->orderByDesc('r.id')
            ->get(['r.id', 'r.title', 'r.release_type', 'r.created_at', 'r.demo_distributed_at', 'r.release_date'])
            ->map(fn ($release) => [
                'id' => $release->id, 'title' => $release->title, 'release_type' => $release->release_type,
                'created_at' => $release->created_at, 'release_date' => $release->release_date,
                'distribution' => DistributionWorkflow::receipt($release->demo_distributed_at, $release->id),
            ])];
    }

    public function create(Request $request)
    {
        $data = $request->validate(['title' => 'required|string|max:180', 'release_type' => 'required|in:single,ep,album']);
        $user = $request->user();
        $id = DB::transaction(function () use ($user, $data) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
            $artist = DB::table('artists')->where('user_id', $user->id)->first();
            $artistId = $artist?->id ?? DB::table('artists')->insertGetId([
                'user_id' => $user->id, 'name' => $user->name,
                'slug' => Str::slug($user->name).'-'.Str::lower(Str::random(12)), 'created_at' => now(), 'updated_at' => now(),
            ]);
            abort_if(DB::table('releases')->where('artist_id', $artistId)->count() >= 100, 422, 'Limita de lansări a fost atinsă.');
            return DB::table('releases')->insertGetId([
                'artist_id' => $artistId, 'title' => $data['title'], 'release_type' => $data['release_type'],
                'demo_distributed_at' => null, 'published' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return response()->json(['id' => $id, 'distribution' => DistributionWorkflow::receipt(null, $id)], 201);
    }

    public function projects(int $releaseId)
    {
        $projects = DB::table('jackpot_projects')->where('release_id', $releaseId)->orderByDesc('id')->limit(30)
            ->get(['id', 'release_id', 'created_at']);
        $states = app(ProjectStatusService::class)->summarize($projects);
        return ['projects' => $states->map(fn ($state, $i) => ['id' => $projects[$i]->id,
            'created_at' => $projects[$i]->created_at, ...$state])];
    }

    public function export(int $jobId)
    {
        $export = DB::table('media_exports')->where('render_job_id', $jobId)->first();
        abort_unless($export && str_starts_with($export->export_url, 'exports/') && Storage::disk('local')->exists($export->export_url), 404);
        return response()->file(Storage::disk('local')->path($export->export_url), [
            'Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
