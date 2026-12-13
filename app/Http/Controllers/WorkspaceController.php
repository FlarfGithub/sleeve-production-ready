<?php

namespace App\Http\Controllers;

use App\Models\Album;
use App\Services\Jackpot\ProjectStatusService;
use App\Services\DistributionWorkflow;
use App\Services\SimulatedDistribution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class WorkspaceController extends Controller
{
    public function page(Request $request)
    {
        return Inertia::render('Workspace', [
            'name' => $request->user()->name,
            'artistName' => DB::table('artists')->where('user_id', $request->user()->id)->value('name') ?: $request->user()->name,
            'userId' => $request->user()->id,
            'uploadMaxBytes' => min(AssetController::MAX_UPLOAD_KIB * 1024, UploadedFile::getMaxFilesize()),
        ]);
    }

    public function index(Request $request)
    {
        $releases = DB::table('releases as r')->join('artists as a', 'a.id', '=', 'r.artist_id')
            ->leftJoin('release_hubs as h', 'h.release_id', '=', 'r.id')
            ->where('a.user_id', $request->user()->id)->orderByDesc('r.id')
            ->get(['r.id', 'r.title', 'r.release_type', 'r.created_at', 'r.demo_distributed_at', 'r.release_date', 'r.draft_version', 'r.source_album_id', 'r.published', 'h.published_at', 'h.render_job_id']);
        $receipts = DistributionWorkflow::receipts($releases->pluck('demo_distributed_at', 'id')->all());
        return ['releases' => $releases->map(fn ($release) => [
                'id' => $release->id, 'title' => $release->title, 'release_type' => $release->release_type,
                'created_at' => $release->created_at, 'release_date' => $release->release_date,
                'draft_version' => $release->draft_version,
                'source_album_id' => $release->source_album_id,
                'published_at' => $release->published ? $release->published_at : null,
                'preview_job_id' => $release->published ? $release->render_job_id : null,
                'distribution' => $receipts[$release->id],
            ])];
    }

    public function update(Request $request, int $releaseId)
    {
        $data = $request->validate([
            'title' => 'required|string|max:180',
            'release_type' => 'required|in:single,ep,album',
            'release_date' => 'nullable|date_format:Y-m-d',
            'draft_version' => 'required|integer|min:1',
        ]);
        $release = DB::transaction(function () use ($releaseId, $data) {
            $item = DB::table('releases')->where('id', $releaseId)->lockForUpdate()->first();
            abort_unless($item, 404);
            abort_if((int) $item->draft_version !== $data['draft_version'], 409,
                'Ciorna a fost modificată în altă filă. Reîncarcă lansarea înainte să salvezi.');
            // Distribution revisions are immutable; edits here affect the current draft only.
            DB::table('releases')->where('id', $releaseId)->update([
                'title' => $data['title'], 'release_type' => $data['release_type'],
                'release_date' => $data['release_date'] ?? null,
                'draft_version' => $item->draft_version + 1, 'updated_at' => now(),
            ]);
            return ['id' => $releaseId, 'title' => $data['title'], 'release_type' => $data['release_type'],
                'release_date' => $data['release_date'] ?? null, 'draft_version' => $item->draft_version + 1];
        });
        return response()->json(['release' => $release]);
    }

    public function fromAlbum(Request $request, int $album)
    {
        $user = $request->user();
        return DB::transaction(function () use ($user, $album) {
            $artistId = $this->artistId($user);
            $source = Album::where('user_id', $user->id)->lockForUpdate()->findOrFail($album);
            $releases = DB::table('releases')->where('artist_id', $artistId);
            $existing = (clone $releases)->where('source_album_id', $source->id)->value('id');
            if ($existing) {
                return response()->json(['id' => $existing]);
            }
            abort_unless($source->preview()['status'] === 'ready', 422, 'Albumul trebuie aprobat înainte de import.');
            abort_if($releases->count() >= 100, 422, 'Limita de lansări a fost atinsă.');
            $id = DB::table('releases')->insertGetId([
                'artist_id' => $artistId, 'source_album_id' => $source->id,
                'title' => $source->title, 'release_type' => $source->release_type,
                'release_date' => $source->release_date, 'published' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return response()->json(['id' => $id], 201);
        });
    }

    private function artistId(\App\Models\User $user): int
    {
        DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
        return DB::table('artists')->where('user_id', $user->id)->value('id') ?? DB::table('artists')->insertGetId([
            'user_id' => $user->id, 'name' => $user->name,
            'slug' => Str::slug($user->name).'-'.Str::lower(Str::random(12)), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:180',
            'release_type' => 'required|in:single,ep,album',
            'request_id' => 'sometimes|required|uuid',
        ]);
        $user = $request->user();
        $requestId = isset($data['request_id']) ? Str::lower($data['request_id']) : null;
        $fingerprint = $requestId ? hash('sha256', json_encode([$data['title'], $data['release_type']], JSON_THROW_ON_ERROR)) : null;
        $release = DB::transaction(function () use ($user, $data, $requestId, $fingerprint) {
            $artistId = $this->artistId($user);
            $existing = $requestId ? DB::table('releases')->where('artist_id', $artistId)
                ->where('creation_request_id', $requestId)->first(['id', 'creation_fingerprint', 'demo_distributed_at']) : null;
            if ($existing) {
                abort_if($existing->creation_fingerprint !== $fingerprint, 409, 'This request belongs to a different release draft.');
                return ['id' => $existing->id, 'status' => 200, 'distributed_at' => $existing->demo_distributed_at];
            }
            abort_if(DB::table('releases')->where('artist_id', $artistId)->count() >= 100, 422, 'Limita de lansări a fost atinsă.');
            $id = DB::table('releases')->insertGetId([
                'artist_id' => $artistId, 'title' => $data['title'], 'release_type' => $data['release_type'],
                'creation_request_id' => $requestId, 'creation_fingerprint' => $fingerprint,
                'demo_distributed_at' => null, 'published' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
            return ['id' => $id, 'status' => 201, 'distributed_at' => null];
        });
        return response()->json(['id' => $release['id'],
            'distribution' => DistributionWorkflow::receipt($release['distributed_at'], $release['id'])], $release['status']);
    }

    public function projects(int $releaseId)
    {
        $projects = DB::table('jackpot_projects')->where('release_id', $releaseId)->orderByDesc('id')->limit(30)
            ->get(['id', 'release_id', 'created_at']);
        $states = app(ProjectStatusService::class)->summarize($projects);
        return ['projects' => $states->map(fn ($state, $i) => ['id' => $projects[$i]->id,
            'created_at' => $projects[$i]->created_at, ...$state])];
    }

    public function export(\Illuminate\Http\Request $request, int $jobId)
    {
        $export = DB::table('media_exports')->where('render_job_id', $jobId)->first();
        abort_unless($export && str_starts_with($export->export_url, 'exports/') && Storage::disk('local')->exists($export->export_url), 404);
        $format = $request->query('format','mp4');
        $timeline = DB::table('jackpot_timelines')->find($export->timeline_id);
        $data = json_decode($timeline->timeline_data, true);
        $sources = $data['sources'] ?? [];
        if ($sources) {
            $valid = DB::table('media_assets')->whereIn('id', array_keys($sources))->where('rights_consent',true)->pluck('sha256','id');
            foreach ($sources as $id=>$ref) abort_unless($valid->get($id) === $ref['sha256'], 404);
        }
        if ($format === 'poster') {
            abort_unless($export->poster_url && str_starts_with($export->poster_url,'exports/') && Storage::disk('local')->exists($export->poster_url),404);
            return response()->file(Storage::disk('local')->path($export->poster_url), [
                'Content-Type'=>'image/jpeg', 'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff',
            ]);
        }
        if (in_array($format, ['srt','vtt'], true)) {
            abort_unless(isset($data['edit']['sequence']),404);
            $text = \App\Services\Jackpot\StudioCaptions::subtitles($data, $format);
            abort_if(trim($text) === '' || trim($text) === 'WEBVTT', 404);
            return response($text,200,[
                'Content-Disposition'=>"attachment; filename=jackpot-$jobId.$format",
                'Content-Type'=>($format === 'vtt' ? 'text/vtt' : 'application/x-subrip').'; charset=utf-8',
                'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff',
            ]);
        }
        abort_unless($format === 'mp4',404);
        return response()->file(Storage::disk('local')->path($export->export_url), [
            'Content-Type' => 'video/mp4', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
