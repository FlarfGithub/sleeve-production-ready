<?php

namespace App\Http\Controllers;

use App\Services\Ai\WorkspaceAi;
use App\Services\Jackpot\ApprovedReleaseInput;
use App\Services\Jackpot\SceneDetectionService;
use App\Services\Jackpot\StudioPlanner;
use App\Services\Jackpot\StudioPreview;
use App\Services\Jackpot\StudioSequence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class JackpotStudioController extends Controller
{
    public function __construct(private StudioPlanner $planner, private WorkspaceAi $ai) {}

    private function artist(int $release): int
    {
        return DB::table('releases')->where('id',$release)->value('artist_id');
    }

    private function enabled(string $action): bool
    {
        $options = $this->ai->options();
        return $options['mode'] === 'live' && $options['actions'][$action];
    }

    public function sources(int $releaseId)
    {
        $snapshot = ApprovedReleaseInput::latest($releaseId,$this->artist($releaseId));
        return response()->json([
            'approved'=>$snapshot ? ['revision'=>$snapshot['number'],'master'=>$snapshot['assets']['master']['id'],'cover'=>$snapshot['assets']['cover']['id']] : null,
            'planner'=>$this->enabled('brief'),'speech'=>$this->enabled('transcribe'),
        ])->header('Cache-Control','private, no-store');
    }

    public function preview(Request $request, int $releaseId, StudioPreview $preview)
    {
        $input = $request->validate([
            'asset'=>'required|integer|min:1', 'ms'=>'required|integer|between:0,3600000',
            'kind'=>'sometimes|in:frame,clip',
        ]);
        $frame = ($input['kind'] ?? 'frame') === 'frame';
        $asset = StudioSequence::asset($releaseId, $this->artist($releaseId), $input['asset'], StudioSequence::VIDEO);
        $ms = (int) $input['ms'];
        abort_if($ms + 3000 > $asset->duration_ms, 422);
        if ($frame) {
            $scenes = app(SceneDetectionService::class)->detectScenes($asset->id);
            abort_unless(in_array($ms, array_slice(array_column($scenes, 'time_ms'), 0, 32), true), 422);
        }
        try {
            $path = $preview->path($asset, $ms, $frame);
        } catch (\Throwable) {
            abort(503, 'Preview unavailable.');
        }
        return response()->file($path, [
            'Content-Type'=>$frame ? 'image/jpeg' : 'video/mp4',
            'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff',
        ])->setPrivate();
    }

    public function direction(Request $request, int $releaseId)
    {
        $live = $request->isMethod('post');
        $input = $request->validate([
            'master'=>'required|integer|min:1','video'=>'sometimes|integer|min:1',
            'brief'=>'nullable|string|max:800', 'scope'=>($live?'required':'sometimes').'|in:all,ending,opening,music,style',
            'current'=>'sometimes|array:layout,palette,style',
            'current.layout'=>'sometimes|in:inset,fit,fill','current.palette'=>'sometimes|in:ink,ice,mint,rose',
            'current.style'=>'sometimes|in:clean,type,pulse,words',
        ]);
        if ($live) abort_unless($this->enabled('brief'),503);
        $artist = $this->artist($releaseId);
        $master = StudioSequence::asset($releaseId,$artist,$input['master'],['master','mastered']);
        $clip = isset($input['video']) ? StudioSequence::asset($releaseId,$artist,$input['video'],StudioSequence::VIDEO) : null;
        try {
            $data = $this->planner->energy($master);
            $data['shots'] = [];
            if ($clip) {
                foreach (app(SceneDetectionService::class)->detectScenes($clip->id) as $scene) {
                    if ($scene['time_ms']+3000 <= $clip->duration_ms) $data['shots'][] = $scene['time_ms'];
                    if (count($data['shots']) >= 32) break;
                }
            }
            if ($live) {
                $data['sourceKey'] = [$releaseId, $master->sha256, $clip?->sha256];
                $data = $this->planner->propose($artist,$data,$input);
            }
            return response()->json($data)->header('Cache-Control','private, no-store');
        } catch (\Throwable) {
            abort(502, $live ? 'No valid direction received.' : 'Media analysis unavailable.');
        }
    }

    public function speech(Request $request, int $releaseId)
    {
        abort_unless($this->enabled('transcribe'),503);
        $data = $request->validate(['assetId'=>'required|integer:strict|min:1','sourceInMs'=>'required|integer:strict|min:0']);
        $asset = StudioSequence::asset($releaseId,$this->artist($releaseId),$data['assetId'],['voice_note']);
        if ($data['sourceInMs']+3000 > $asset->duration_ms) throw ValidationException::withMessages(['sourceInMs'=>'Insufficient audio.']);
        try {
            return response()->json($this->planner->transcript($asset,$data['sourceInMs']))->header('Cache-Control','private, no-store');
        } catch (\Throwable) {
            abort(502,'No usable transcript.');
        }
    }
}
