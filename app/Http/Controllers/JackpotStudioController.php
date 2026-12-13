<?php

namespace App\Http\Controllers;

use App\Services\Ai\WorkspaceAi;
use App\Services\Jackpot\ApprovedReleaseInput;
use App\Services\Jackpot\SceneDetectionService;
use App\Services\Jackpot\StudioPlanner;
use App\Services\Jackpot\StudioGeneration;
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
            'inserts'=>$this->enabled('cover-draft'),
            'planner'=>$this->enabled('brief'),'speech'=>$this->enabled('transcribe'),
        ])->header('Cache-Control','private, no-store');
    }

    public function requests(int $releaseId, StudioGeneration $generation)
    {
        return response()->json([
            'items'=>$generation->history($releaseId),
            'reserved'=>$generation->reserved($releaseId),
            'limit'=>StudioGeneration::LIMIT, 'cost'=>StudioGeneration::COST,
        ])->header('Cache-Control','private, no-store');
    }

    public function generate(Request $request, int $releaseId, StudioGeneration $generation)
    {
        $input = $request->validate([
            'operation'=>'required|in:ideas,insert',
            'version'=>'required|integer:strict|min:1',
            'video'=>'sometimes|integer:strict|min:1|prohibited_if:operation,insert',
            'frames'=>'sometimes|boolean:strict|prohibited_if:operation,insert',
            'consent'=>'required|accepted',
            'brief'=>'required_if:operation,insert|nullable|string|max:800',
            'language'=>'required|in:ro,en,es,fr',
            'estimate'=>'required|integer:strict|min:1',
        ]);
        $type = $input['operation'];
        abort_unless($this->enabled($type==='ideas'?'brief':'cover-draft'),503);
        abort_unless($input['estimate']===StudioGeneration::COST[$type],409,'Check the current estimate.');
        abort_if(!empty($input['frames']) && empty($input['video']),422);
        $head = JackpotDraftController::revisions($releaseId)[0] ?? null;
        abort_unless($head && $head['version']===$input['version'],409,'Reload the latest draft.');
        $receipt = $generation->create($releaseId,$this->artist($releaseId),$head['draft'],$input);
        return response()->json($receipt)->header('Cache-Control','private, no-store');
    }

    public function reconcile(int $releaseId, int $attempt, StudioGeneration $generation)
    {
        abort_unless($this->enabled('cover-draft'),503);
        return response()->json($generation->reconcile($releaseId,$this->artist($releaseId),$attempt))
            ->header('Cache-Control','private, no-store');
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

    public function beats(Request $request,int $releaseId)
    {
        $input = $request->validate(['master'=>'required|integer|min:1','ms'=>'required|integer|min:0|max:3600000']);
        $asset = StudioSequence::asset($releaseId,$this->artist($releaseId),$input['master'],['master','mastered']);
        abort_if($input['ms']+15000 > $asset->duration_ms,422);
        return response()->json($this->planner->beats($asset,(int)$input['ms']))->header('Cache-Control','private, no-store');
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
