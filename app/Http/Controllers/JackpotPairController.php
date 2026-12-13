<?php

namespace App\Http\Controllers;

use App\Services\Jackpot\ReleasePair;
use App\Services\Jackpot\StudioSequence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class JackpotPairController extends Controller
{
    public function __construct(private ReleasePair $pairs) {}

    public function create(Request $request, int $releaseId)
    {
        $data = $request->validate(ReleasePair::rules(required: true));
        $id = $this->pairs->start($releaseId, $request->user()->id, $data['jackpot']);

        return response()->json(['id' => $id], 202);
    }

    public function index(Request $request, int $releaseId)
    {
        $query = ReleasePair::attempts($releaseId);
        $row = $request->has('id') ? $query->where('id', $request->integer('id'))->firstOrFail() : $query->latest('id')->first();
        $revision = DB::table('distribution_revisions')->where('release_id', $releaseId)->latest('revision')->first(['revision', 'package']);
        $approved = null;
        if ($revision) {
            $package = json_decode($revision->package, true, flags: JSON_THROW_ON_ERROR);
            $approved = ['master' => $package['tracks'][0]['master_asset_id'], 'cover' => $package['cover']['asset_id']];
        }
        $history = ReleasePair::attempts($releaseId)->where('state', 'ready')->where('draft_version', $revision->revision ?? 0)
            ->latest('id')->limit(12)->get(['id', 'operation'])->map(fn ($item) => ['id' => $item->id, 'mode' => substr($item->operation, 5)]);
        $pair = null;
        if ($row) {
            $result = json_decode($row->result ?? '[]', true);
            $state = $row->state;
            if ((int) ($revision->revision ?? 0) !== (int) $row->draft_version) {
                $state = 'stale';
            }
            if ($state === 'ready' && ! $this->available($row)) {
                $state = 'stale';
            }
            $pair = ['id' => $row->id, 'mode' => substr($row->operation, 5), 'state' => $state,
                'animation' => $result['animation'] ?? null,
                'progress' => $result['progress'] ?? [], 'revision' => $row->draft_version];
            if ($state === 'ready') {
                $pair += ['draft' => $result['draft'], 'prompt' => $result['prompt'] ?? null, 'sync' => $result['sync'] ?? null,
                    'transcription' => $result['transcription'] ?? null, 'reason' => $result['reason'] ?? null,
                    'sources' => array_map(fn ($source) => $source['role'], $result['sources'])];
            }
        }

        return response()->json(compact('pair', 'history', 'approved') + ['modes' => $this->pairs->modes($releaseId, $request->user()->id)])
            ->header('Cache-Control', 'private, no-store');
    }

    private function available(object $row): bool
    {
        $params = json_decode($row->inputs, true);
        $result = json_decode($row->result, true);
        $refs = $params['sources'] + $result['sources'];

        return StudioSequence::canPublish($row->release_id, json_encode(['sources' => $refs], JSON_THROW_ON_ERROR));
    }

    public function media(Request $request, int $releaseId, int $attempt, string $variant)
    {
        $row = ReleasePair::attempts($releaseId)->where('state', 'ready')->where('id', $attempt)->firstOrFail();
        $revision = DB::table('distribution_revisions')->where('release_id', $releaseId)->max('revision');
        abort_unless((int) $revision === (int) $row->draft_version && $this->available($row), 404);
        $poster = $request->boolean('poster');
        $key = json_decode($row->result, true)['files'][$variant][$poster ? 'poster_url' : 'export_url'];
        $disk = Storage::disk('local');
        abort_unless(str_starts_with($key, "jackpot-preview/pairs/$attempt/") && $disk->exists($key), 404);

        return response()->file($disk->path($key), [
            'Content-Type' => $poster ? 'image/jpeg' : 'video/mp4', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ])->setPrivate();
    }
}
