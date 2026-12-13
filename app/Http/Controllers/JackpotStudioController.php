<?php

namespace App\Http\Controllers;

use App\Services\Ai\WorkspaceAi;
use App\Services\Jackpot\ApprovedReleaseInput;
use App\Services\Jackpot\InstantStory;
use App\Services\Jackpot\SceneDetectionService;
use App\Services\Jackpot\MusicVideoSync;
use App\Services\Jackpot\LocalAnalysis;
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

    public function story(Request $request, int $releaseId, InstantStory $story)
    {
        $data = $request->validate([
            'master' => 'required|integer:strict|min:1',
            'cover' => 'required|integer:strict|min:1',
            'ms' => 'required|integer:strict|min:0|max:3600000',
        ]);
        $result = $story->render($releaseId, $data['master'], $data['cover'], $data['ms']);

        return response()->file($result['path'], [
            'Content-Type' => 'video/mp4',
            'X-Sleeve-Color' => $result['hex'],
            'Cache-Control' => 'private, no-store',
        ])->setPrivate();
    }

    public function sources(int $releaseId)
    {
        $snapshot = ApprovedReleaseInput::latest($releaseId,$this->artist($releaseId));
        return response()->json([
            'approved'=>$snapshot ? ['revision'=>$snapshot['number'],'master'=>$snapshot['assets']['master']['id'],'cover'=>$snapshot['assets']['cover']['id']] : null,
            'event'=>StudioSequence::event($this->artist($releaseId)),
            'products'=>DB::table('merch_products')->where('release_id',$releaseId)->where('artist_id',$this->artist($releaseId))
                ->whereNotNull('mockup_url')->orderByDesc('id')->limit(12)->get(['id','product_type']),
            'analysis'=>LocalAnalysis::installed(),
            'planner'=>$this->enabled('brief'),'speech'=>$this->enabled('transcribe'),
        ])->header('Cache-Control','private, no-store');
    }

    public function mockup(Request $request, int $releaseId)
    {
        $input = $request->validate(['product'=>'required|integer:strict|min:1','consent'=>'required|accepted']);
        $artist = $this->artist($releaseId);
        $product = DB::table('merch_products')->where('release_id',$releaseId)->where('artist_id',$artist)->find($input['product']);
        abort_unless($product && str_starts_with($product->mockup_url??'', "merch/$releaseId/"),404);
        $disk = \Illuminate\Support\Facades\Storage::disk(config('media.disk'));
        abort_unless($disk->exists($product->mockup_url),404);
        $path = tempnam(sys_get_temp_dir(),'jp-product-');
        try {
            file_put_contents($path,$disk->get($product->mockup_url));
            $upload = new \Illuminate\Http\UploadedFile($path,'preview.png',null,null,true);
            $id=DB::transaction(function () use ($upload,$artist,$releaseId) {
                DB::table('artists')->where('id',$artist)->lockForUpdate()->first();
                return app(\App\Services\Media\AssetIngestService::class)->ingest($upload,$artist,$releaseId,'mockup',true,100)['asset_id'];
            });
            return ['id'=>$id];
        } finally {
            if (is_file($path)) unlink($path);
        }
    }

    public function requests(Request $request, int $releaseId, StudioGeneration $generation)
    {
        return response()->json([
            'items'=>$generation->history($releaseId),
            'credits'=>app(\App\Services\MockSubscription::class)->summary($request->user()->id),
            'creditCosts'=>\App\Services\SubscriptionPlans::COST,
            'reserved'=>$generation->reserved($releaseId),
            'limit'=>StudioGeneration::LIMIT, 'cost'=>StudioGeneration::COST,
        ])->header('Cache-Control','private, no-store');
    }

    public function generate(Request $request, int $releaseId, StudioGeneration $generation)
    {
        $input = $request->validate([
            'operation'=>'required|in:ideas,director',
            'shareVideo'=>'required_if:operation,director|prohibited_unless:operation,director|boolean:strict',
            'version'=>'required|integer:strict|min:1',
            'video'=>'required_if:operation,director|integer:strict|min:1|prohibits:videos',
            'videos'=>'sometimes|array|list|min:1|max:4|prohibited_if:operation,director',
            'videos.*'=>'required|integer:strict|distinct:strict|min:1',
            'shareLines'=>'sometimes|boolean:strict|prohibited_if:operation,director',
            'frames'=>'sometimes|boolean:strict|prohibited_if:operation,director',
            'consent'=>'required|accepted',
            'brief'=>'prohibited_if:operation,director|nullable|string|max:800',
            'language'=>'required|in:ro,en,es,fr',
            'estimate'=>'required|integer:strict|min:1',
        ]);
        $type = $input['operation'];
        abort_unless($this->enabled('brief'),503);
        abort_unless($input['estimate']===StudioGeneration::COST[$type],409,'Check the current estimate.');
        abort_if(!empty($input['frames']) && empty($input['video']) && empty($input['videos']),422);
        $head = JackpotDraftController::revisions($releaseId)[0] ?? null;
        abort_unless($head && $head['version']===$input['version'],409,'Reload the latest draft.');
        $receipt = $generation->create($releaseId,$this->artist($releaseId),$head['draft'],$input,$request->user()->id);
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
            abort_unless(in_array($ms, SceneDetectionService::storyboard($scenes, $asset->duration_ms), true), 422);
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
            if (!$live && LocalAnalysis::installed()) {
                try {
                    $data['repeats'] = app(LocalAnalysis::class)->repeats($master);
                } catch (\Throwable) {
                    $data['repeats'] = [];
                }
            }
            if ($clip) {
                $scenes = app(SceneDetectionService::class)->detectScenes($clip->id);
                if (!$live && $clip->role==='music_video') {
                    $data['priorHook'] = \App\Services\Jackpot\VideoDirection::priorHook($releaseId,$clip->id);
                }
                $data['shots'] = SceneDetectionService::storyboard($scenes, $clip->duration_ms);
            }
            if ($live) {
                $data['sourceKey'] = [$releaseId, $master->sha256, $clip?->sha256];
                $data = $this->planner->propose($artist,$data,$input,$request->user()->id);
            }
            return response()->json($data)->header('Cache-Control','private, no-store');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            abort(502, $live ? 'No valid direction received.' : 'Media analysis unavailable.');
        }
    }

    public function focus(Request $request, int $releaseId)
    {
        $input = $request->validate(['asset'=>'required|integer|min:1','ms'=>'required|integer|between:0,3600000',
            'profile'=>'required|in:'.implode(',',array_keys(StudioSequence::SIZES))]);
        $clip = StudioSequence::asset($releaseId,$this->artist($releaseId),$input['asset'],StudioSequence::VIDEO);
        abort_if($input['ms']+3000>$clip->duration_ms,422);
        return response()->json($this->planner->focus($clip,(int)$input['ms'],$input['profile']))
            ->header('Cache-Control','private, no-store');
    }

    public function beats(Request $request,int $releaseId)
    {
        $input = $request->validate(['master'=>'required|integer|min:1','ms'=>'required|integer|min:0|max:3600000']);
        $asset = StudioSequence::asset($releaseId,$this->artist($releaseId),$input['master'],['master','mastered']);
        abort_if($input['ms']+15000 > $asset->duration_ms,422);
        return response()->json($this->planner->beats($asset,(int)$input['ms']))->header('Cache-Control','private, no-store');
    }

    public function tracking(Request $request, int $releaseId, LocalAnalysis $analysis)
    {
        $input = $request->validate([
            'video'=>'required|integer:strict|min:1',
            'times'=>'required|array|list|min:1|max:5',
            'times.*'=>'required|integer:strict|distinct:strict|between:0,3600000',
        ]);
        $clip = StudioSequence::asset($releaseId,$this->artist($releaseId),$input['video'],StudioSequence::VIDEO);
        abort_if(max($input['times'])+3000>$clip->duration_ms,422);
        try {
            $data = array_map(fn($ms)=>['ms'=>$ms]+$analysis->track($clip,$ms),$input['times']);
        } catch (\Throwable) {
            abort(503,'Tracking unavailable. Use manual framing.');
        }
        return response()->json(['tracks'=>$data])->header('Cache-Control','private, no-store');
    }

    public function videoSync(Request $request, int $releaseId, MusicVideoSync $sync)
    {
        $input = $request->validate([
            'master'=>'required|integer|min:1', 'video'=>'required|integer|min:1',
            'ms'=>'required|integer|between:0,3600000',
        ]);
        $artist = $this->artist($releaseId);
        $master = StudioSequence::asset($releaseId,$artist,$input['master'],['master','mastered']);
        $video = StudioSequence::asset($releaseId,$artist,$input['video'],['music_video']);
        abort_if($master->duration_ms<15000 || $input['ms']+12000>$video->duration_ms,422);
        try {
            $result = $sync->suggest($video,$master,(int)$input['ms']);
        } catch (\Throwable) {
            abort(503,'Audio comparison unavailable.');
        }
        return response()->json($result)->header('Cache-Control','private, no-store');
    }

    public function lyricTiming(Request $request, int $releaseId)
    {
        abort_unless($this->enabled('transcribe'),503);
        $input = $request->validate([
            'version'=>'required|integer:strict|min:1','consent'=>'required|accepted',
            'vocals'=>'sometimes|boolean:strict',
            'master'=>'required_without:video|prohibits:video|integer:strict|min:1',
            'video'=>'required_without:master|integer:strict|min:1',
            'ms'=>'required|integer:strict|between:0,3600000',
        ]);
        $head = JackpotDraftController::revisions($releaseId)[0] ?? null;
        $draft = $head['draft'] ?? [];
        abort_unless(($head['version'] ?? null)===$input['version']
            && ($draft['sequence']['profile'] ?? '')!=='canvas',409,'Save and review the selected excerpt.');
        $artist = $this->artist($releaseId);
        if (isset($input['video'])) {
            $source = StudioSequence::asset($releaseId,$artist,$input['video'],['music_video']);
            $shots = collect($draft['sequence']['shots'] ?? [])->keyBy('slot');
            abort_if(isset($draft['sequence']['cuts']) || isset($draft['sequence']['intro']),409);
            foreach (['a','one','two','three'] as $i => $slot) {
                $shot = $shots->get($slot);
                abort_unless(($shot['assetId'] ?? null)===$source->id
                    && ($shot['sourceInMs'] ?? null)===$input['ms']+$i*3000,409,'Check the selected scene.');
            }
            abort_if($input['ms']+12000>$source->duration_ms,422);
        } else {
            abort_unless(($draft['asset_selections']['master']['id'] ?? null)===$input['master']
                && ($draft['music_cues']['chorus_start_ms'] ?? null)===$input['ms'],409,'Review the saved master.');
            $source = StudioSequence::asset($releaseId,$artist,$input['master'],['master','mastered']);
            abort_if($input['ms']+15000>$source->duration_ms,422);
        }
        try {
            $result = $this->planner->transcript($source,$input['ms'],$request->user()->id,12000,$input['vocals']??false);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            abort(502,'No usable word timings. Use LRC or manual timing.');
        }
        abort_unless((JackpotDraftController::revisions($releaseId)[0]['version'] ?? null)===$input['version']
            && StudioSequence::asset($releaseId,$artist,$source->id,[$source->role])->sha256===$source->sha256,409);
        return response()->json($result)->header('Cache-Control','private, no-store');
    }

    public function speech(Request $request, int $releaseId)
    {
        abort_unless($this->enabled('transcribe'),503);
        $data = $request->validate(['assetId'=>'required|integer:strict|min:1','sourceInMs'=>'required|integer:strict|min:0']);
        $asset = StudioSequence::asset($releaseId,$this->artist($releaseId),$data['assetId'],['voice_note']);
        if ($data['sourceInMs']+3000 > $asset->duration_ms) throw ValidationException::withMessages(['sourceInMs'=>'Insufficient audio.']);
        try {
            return response()->json($this->planner->transcript($asset,$data['sourceInMs'],$request->user()->id))->header('Cache-Control','private, no-store');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            abort(502,'No usable transcript.');
        }
    }
}
