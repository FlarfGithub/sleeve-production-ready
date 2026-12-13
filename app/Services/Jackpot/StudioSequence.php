<?php

namespace App\Services\Jackpot;

use App\Services\Media\StoredAssetIntegrity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Bounded edit operations shared by drafts, preview and the private render queue. */
final class StudioSequence
{
    public const SIZES = ['vertical'=>[1080,1920], 'feed'=>[1080,1350], 'square'=>[1080,1080], 'wide'=>[1920,1080], 'canvas'=>[576,1024]];
    public const VIDEO = ['phone_clip', 'music_video', 'bts', 'ai_insert'];
    public const INTRO = ['voice_note', 'early_demo'];
    private const SHOT = 'array:slot,assetId,sourceInMs,fit,focus';

    public static function rules(): array
    {
        $text = ['required', 'string', 'max:42', 'not_regex:/[{}\\\\\x00-\x1f]/u'];
        return [
            'sequence' => 'sometimes|required|array:shots,intro,captions,cta,style,position,batch,revision,pins,placement,copy,burn,turns,profile,posterMs',
            'sequence.pins' => 'sometimes|array|list|max:5',
            'sequence.pins.*' => 'required|string|distinct|in:a,b,one,two,three',
            'sequence.placement' => 'sometimes|in:Reels,Shorts,TikTok,Feed,YouTube,Canvas',
            'sequence.profile' => 'sometimes|in:'.implode(',',array_keys(self::SIZES)),
            'sequence.posterMs' => 'sometimes|integer:strict|between:0,14950',
            'sequence.copy' => 'sometimes|nullable|string|max:500',
            'sequence.burn' => 'sometimes|boolean:strict',
            'sequence.turns' => 'sometimes|array|list|max:8',
            'sequence.turns.*' => 'array:brief,scope,reason,provider',
            'sequence.turns.*.brief' => 'required|string|max:800',
            'sequence.turns.*.reason' => 'required|string|max:300',
            'sequence.turns.*.scope' => 'required|in:all,ending,opening,music,style',
            'sequence.turns.*.provider' => 'required|in:local,gemini',
            'sequence.shots' => 'sometimes|array|list|max:5',
            'sequence.shots.*' => self::SHOT,
            'sequence.shots.*.slot' => 'required|distinct:strict|in:a,b,one,two,three',
            'sequence.shots.*.assetId' => 'required|integer:strict|min:1',
            'sequence.shots.*.sourceInMs' => 'required|integer:strict|between:0,3600000',
            'sequence.shots.*.fit' => 'required|in:contain,cover',
            'sequence.shots.*.focus' => 'required|integer:strict|between:0,100',
            'sequence.intro' => 'sometimes|array:assetId,sourceInMs,level',
            'sequence.intro.assetId' => 'required_with:sequence.intro|integer:strict|min:1',
            'sequence.intro.sourceInMs' => 'required_with:sequence.intro|integer:strict|between:0,3600000',
            'sequence.intro.level' => 'required_with:sequence.intro|integer:strict|between:10,100',
            'sequence.captions' => 'sometimes|array|list|max:16',
            'sequence.captions.*' => 'array:text,startMs,endMs',
            'sequence.captions.*.text' => $text,
            'sequence.captions.*.startMs' => 'required|integer:strict|between:0,11800',
            'sequence.captions.*.endMs' => 'required|integer:strict|between:200,12000',
            'sequence.cta' => ['sometimes', 'nullable', 'string', 'max:30', $text[3]],
            'sequence.style' => 'required_with:sequence|in:clean,pulse,type,words',
            'sequence.position' => 'required_with:sequence|in:top,middle,bottom',
            'sequence.batch' => 'sometimes|boolean:strict',
            'sequence.revision' => 'sometimes|integer:strict|min:1',
        ];
    }

    public static function checkPins(array $previous, array $next): void
    {
        $before = collect($previous['shots'] ?? [])->keyBy('slot');
        $after = collect($next['shots'] ?? [])->keyBy('slot');
        foreach (array_intersect($previous['pins'] ?? [], $next['pins'] ?? []) as $slot) {
            if ($before->get($slot) != $after->get($slot)) {
                throw ValidationException::withMessages(['sequence.pins' => 'Unpin the shot before replacing it.']);
            }
        }
    }

    public static function validate(int $release, int $artist, array $data): ?array
    {
        $seq = $data['sequence'] ?? null;
        if ($seq === null) return null;
        if (isset($data['asset_selections']['phone_clip']) || !isset($data['design'])) {
            throw ValidationException::withMessages(['sequence' => 'Choose a design and assign footage on the timeline.']);
        }
        $end = 0;
        foreach ($seq['captions'] ?? [] as $caption) {
            if ($caption['startMs'] < $end || $caption['endMs'] - $caption['startMs'] < 200) {
                throw ValidationException::withMessages(['sequence' => 'Keep captions in order, at least 0.2s long, without overlaps.']);
            }
            $end = $caption['endMs'];
        }
        $assets = [];
        foreach ($data['asset_selections'] as $role => $ref) {
            $assets[$ref['id']] = self::asset($release, $artist, $ref['id'], $role === 'master' ? ['master','mastered'] : ['cover']);
        }
        $clips = $seq['shots'] ?? [];
        if (isset($seq['intro'])) $clips[] = $seq['intro'];
        foreach ($clips as $clip) {
            $id = $clip['assetId'];
            $roles = isset($clip['slot']) ? self::VIDEO : self::INTRO;
            $media = $assets[$id] ??= self::asset($release, $artist, $id, $roles);
            if (!in_array($media->role, $roles, true) || $clip['sourceInMs'] + 3000 > $media->duration_ms) {
                throw ValidationException::withMessages(['sequence' => 'Select three full seconds from the matching media type.']);
            }
        }
        $snapshot = null;
        if (isset($seq['revision'])) {
            $snapshot = ApprovedReleaseInput::latest($release, $artist);
            if (!$snapshot || $snapshot['number'] !== $seq['revision']
                || $snapshot['assets']['master']['id'] !== $data['asset_selections']['master']['id']
                || $snapshot['assets']['cover']['id'] !== $data['asset_selections']['cover']['id']) {
                throw ValidationException::withMessages(['sequence' => 'The approved package changed. Reload the approved sources.']);
            }
        }
        return ['snapshot' => $snapshot, 'sources' => array_map(fn ($a) => ['role'=>$a->role, 'sha256'=>$a->sha256], $assets)];
    }

    public static function asset(int $release, int $artist, int $id, array $roles): object
    {
        $asset = DB::table('media_assets')->where('release_id', $release)->where('artist_id', $artist)
            ->where('rights_consent', true)->whereIn('role', $roles)->find($id);
        if (!$asset || !str_starts_with($asset->object_key, 'assets/') || !StoredAssetIntegrity::matches($asset, Storage::disk('local'))) {
            throw ValidationException::withMessages(['sequence' => 'Selected source is unavailable. Check the release and usage rights.']);
        }
        return $asset;
    }

    public static function apply(array $timeline, array $data, array $verified): array
    {
        $seq = $data['sequence'];
        $profile = $seq['profile'] ?? 'vertical';
        [$width,$height] = self::SIZES[$profile];
        $timeline['canvas'] = ['width'=>$width,'height'=>$height,'fps'=>30,'profile'=>$profile];
        $timeline['sources'] = $verified['sources'];
        $timeline['edit'] = array_intersect_key($data, array_flip(['design','asset_selections','music_cues','sequence']));
        // The private conversation stays on the draft, outside the render manifest.
        unset($timeline['edit']['sequence']['turns']);
        if ($profile === 'canvas') {
            $cover = $data['asset_selections']['cover']['id'];
            $timeline['durationMs'] = 6000;
            $timeline['design'] = ['zoom'=>100,'layout'=>'inset','palette'=>$data['design']['palette']];
            $timeline['variants'] = [['id'=>'A','opening'=>[
                'startMs'=>0,'durationMs'=>6000,'assetId'=>$cover,'fit'=>'contain','sourceInMs'=>0,'effect'=>'loop',
            ]]];
            $timeline['sharedBody'] = ['segments'=>[],'cta'=>['text'=>'']];
            $timeline['captions'] = [];
            $timeline['audio']['muted'] = true;
            return $timeline;
        }
        $timeline['captions'] = $seq['captions'] ?? [];
        $timeline['sharedBody']['cta']['text'] = $seq['cta'] ?? '';
        if (isset($seq['intro'])) {
            $intro = $seq['intro'];
            $timeline['audio']['intro'] = $intro + ['role' => $verified['sources'][$intro['assetId']]['role']];
        }
        $shots = collect($seq['shots'] ?? [])->keyBy('slot');
        foreach (['a','b'] as $i => $slot) {
            if ($shot = $shots->get($slot)) {
                $timeline['variants'][$i]['opening'] = $shot + ['startMs'=>0,'durationMs'=>3000];
                if ($i === 1) $timeline['variants'][$i]['opening']['effect'] = 'border';
            }
        }
        if ($seq['batch'] ?? false) {
            $timeline['variants'][] = ['id'=>'C','opening'=>['effect'=>'framed','startMs'=>0,'durationMs'=>3000,
                'assetId'=>$data['asset_selections']['cover']['id'], 'fit'=>'contain','sourceInMs'=>0]];
        }
        if ($shots->hasAny(['one','two','three'])) {
            [$base, $outro] = $timeline['sharedBody']['segments'];
            $segments = [];
            foreach (['one','two','three'] as $i=>$slot) {
                $segments[] = ['startMs'=>3000*($i+1),'durationMs'=>3000] + ($shots->get($slot) ?? $base);
            }
            $timeline['sharedBody']['segments'] = [...$segments, $outro];
        }
        return $timeline;
    }
}
