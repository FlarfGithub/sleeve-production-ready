<?php

namespace App\Services\Jackpot;

use App\Services\Media\StoredAssetIntegrity;
use App\Services\NextHubEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Bounded edit operations shared by drafts, preview and the private render queue. */
final class StudioSequence
{
    public const SIZES = ['vertical'=>[1080,1920], 'feed'=>[1080,1350], 'square'=>[1080,1080], 'wide'=>[1920,1080], 'canvas'=>[576,1024]];
    public const VIDEO = ['phone_clip', 'music_video', 'bts', 'ai_insert'];
    public const INTRO = ['voice_note', 'early_demo', 'stem', 'instrumental'];
    public const STILLS = ['cover', 'mockup'];
    private const SHOT = 'array:slot,assetId,sourceInMs,fit,focus,track';

    public static function rules(): array
    {
        $text = ['required', 'string', 'max:42', 'not_regex:/[{}\\\\\x00-\x1f]/u'];
        return [
            'sequence' => 'sometimes|required|array:shots,intro,captions,cta,style,position,batch,revision,pins,placement,copy,burn,turns,profile,posterMs,recipe,eventId,proof,cuts',
            'sequence.cuts' => 'sometimes|array|list|size:2',
            'sequence.cuts.0' => 'required_with:sequence.cuts|integer:strict|between:168,192',
            'sequence.cuts.1' => 'required_with:sequence.cuts|integer:strict|between:258,282',
            'sequence.pins' => 'sometimes|array|list|max:5',
            'sequence.pins.*' => 'required|string|distinct|in:a,b,one,two,three',
            'sequence.placement' => 'sometimes|in:Reels,Shorts,TikTok,Feed,YouTube,Canvas',
            'sequence.recipe'=>'sometimes|integer:strict|between:1,28',
            'sequence.eventId'=>'sometimes|integer:strict|min:1',
            'sequence.proof'=>'sometimes|accepted',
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
            'sequence.shots.*.track' => 'sometimes|array|list|size:7',
            'sequence.shots.*.track.*' => 'required|integer:strict|between:0,100',
            'sequence.shots.*.focus' => 'required|integer:strict|between:0,100',
            'sequence.intro' => 'sometimes|array:assetId,sourceInMs,level',
            'sequence.intro.assetId' => 'required_with:sequence.intro|integer:strict|min:1',
            'sequence.intro.sourceInMs' => 'required_with:sequence.intro|integer:strict|between:0,3600000',
            'sequence.intro.level' => 'required_with:sequence.intro|integer:strict|between:10,100',
            'sequence.captions' => 'sometimes|array|list|max:16',
            'sequence.captions.*' => 'array:text,startMs,endMs,wordOffsetsMs',
            'sequence.captions.*.wordOffsetsMs' => 'sometimes|array|list|min:2|max:21',
            'sequence.captions.*.wordOffsetsMs.*' => 'required|integer:strict|between:0,11999',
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

    /** Same frame bounds as snapCuts in Studio. Keep the 3s hooks and 12s end card locked. */
    public static function beatCuts(array $shots, array $clips, array $beats): ?array
    {
        $media = collect($clips)->keyBy('id');
        $body = collect($shots)->whereIn('slot', ['one', 'two', 'three']);
        if (!$beats || $body->isEmpty() || $body->contains(fn ($shot) => $media->get($shot['assetId'])->role === 'music_video')) {
            return null;
        }
        $cuts = [];
        foreach ([180, 270] as $target) {
            $nearest = $target;
            foreach ($beats as $ms) {
                $frame = (int) round($ms * .03);
                if (abs($frame - $target) <= 12 && ($nearest === $target || abs($frame - $target) < abs($nearest - $target))) {
                    $nearest = $frame;
                    if ($nearest === $target) break;
                }
            }
            $cuts[] = $nearest;
        }
        if ($cuts === [180, 270]) return null;
        $intervals = self::body(['cuts' => $cuts]);
        foreach ($body as $shot) {
            $duration = max(3000, $intervals[$shot['slot']]['durationMs']);
            if ($shot['sourceInMs'] + $duration > $media->get($shot['assetId'])->duration_ms) return null;
        }
        return $cuts;
    }

    /** Common body boundaries in frames. Rounding the endpoints preserves 270 frames. */
    private static function body(array $seq): array
    {
        [$a,$b] = $seq['cuts'] ?? [180,270];
        $start = [3000, (int)round($a*1000/30), (int)round($b*1000/30), 12000];
        $body = [];
        foreach (['one','two','three'] as $i=>$slot) {
            $body[$slot] = ['startMs'=>$start[$i],'durationMs'=>$start[$i+1]-$start[$i]];
        }
        return $body;
    }

    public static function checkPins(array $previous, array $next): void
    {
        $before = collect($previous['shots'] ?? [])->keyBy('slot');
        $after = collect($next['shots'] ?? [])->keyBy('slot');
        foreach (array_intersect($previous['pins'] ?? [], $next['pins'] ?? []) as $slot) {
            if ($before->get($slot) != $after->get($slot)
                || (self::body($previous)[$slot] ?? null) != (self::body($next)[$slot] ?? null)) {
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
            if (isset($caption['wordOffsetsMs'])) {
                $offsets = $caption['wordOffsetsMs'];
                $words = preg_split('/\s+/u', trim($caption['text']));
                if (count($words) !== count($offsets) || $offsets[0] !== 0) {
                    throw ValidationException::withMessages(['sequence'=>'Check the word count and the first timestamp.']);
                }
                $previous = -1;
                foreach ($offsets as $offset) {
                    if ($offset <= $previous || $offset >= $caption['endMs'] - $caption['startMs']) {
                        throw ValidationException::withMessages(['sequence'=>'Keep word timings in order and inside their caption.']);
                    }
                    $previous = $offset;
                }
            }
            $end = $caption['endMs'];
        }
        $assets = [];
        foreach ($data['asset_selections'] as $role => $ref) {
            $assets[$ref['id']] = self::asset($release, $artist, $ref['id'], $role === 'master' ? ['master','mastered'] : ['cover']);
        }
        $body = self::body($seq);
        $clips = $seq['shots'] ?? [];
        if (isset($seq['intro'])) $clips[] = $seq['intro'];
        foreach ($clips as $clip) {
            $id = $clip['assetId'];
            $roles = isset($clip['slot']) ? [...self::VIDEO,...self::STILLS] : self::INTRO;
            $media = $assets[$id] ??= self::asset($release, $artist, $id, $roles);
            if (isset($clip['track']) && ($clip['fit'] !== 'cover' || !in_array($media->role,self::VIDEO,true))) {
                throw ValidationException::withMessages(['sequence'=>'Tracking requires cropped video.']);
            }
            if (!in_array($media->role, $roles, true)
                || (in_array($media->role,self::STILLS,true) ? ($clip['sourceInMs']!==0 || $clip['fit']!=='contain')
                    : $clip['sourceInMs'] + max(3000,$body[$clip['slot']??'']['durationMs'] ?? 0) > $media->duration_ms)) {
                throw ValidationException::withMessages(['sequence' => 'Select three full seconds from the matching media type.']);
            }
        }
        $recipe = $seq['recipe'] ?? null;
        if (in_array($recipe,[6,9,10,12,16,17,18,19,20,21],true) && empty($seq['proof'])) {
            throw ValidationException::withMessages(['sequence.proof'=>'Confirm the source and permission for this use.']);
        }
        self::checkFormat($seq, $assets, $data['asset_selections']['cover']['id']);
        $event = null;
        if (in_array($recipe,[22,23,24],true) || isset($seq['eventId'])) {
            $event = self::event($artist);
            $lines = $event ? [$event['city'].' · '.$event['date'], $event['venue']] : [];
            if ($recipe === 23) $lines = [...$lines, ...($event['comparison'] ?? [])];
            if (!$event || ($seq['eventId']??null)!==$event['id'] || ($recipe===23 && !$event['comparison'])
                || ($recipe===24 && !$event['onSale']) || !in_array($recipe,[22,23,24],true)
                || array_column($seq['captions'] ?? [],'text') !== $lines) {
                throw ValidationException::withMessages(['sequence.eventId'=>'The published event or ticket selection changed.']);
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
        return ['event'=>$event, 'snapshot' => $snapshot, 'sources' => array_map(fn ($a) => ['role'=>$a->role, 'sha256'=>$a->sha256], $assets)];
    }

    private static function checkFormat(array $seq, array $assets, int $cover): void
    {
        $recipe = $seq['recipe'] ?? null;
        if (!$recipe) return;
        $shots = collect($seq['shots'] ?? [])->keyBy('slot');
        $phone = ['phone_clip','bts'];
        $video = [...$phone,'music_video'];
        $requirements = match ($recipe) {
            1,12 => ['a'=>$video],
            2 => ['a'=>$phone,'one'=>$phone,'two'=>$phone],
            4 => ['a'=>$phone,'one'=>['music_video']],
            5 => ['a'=>$video,'one'=>$video],
            8,21 => ['a'=>$phone],
            9 => ['a'=>$phone,'one'=>$phone],
            10,16 => ['one'=>['cover']],
            14 => ['a'=>['music_video'],'b'=>['music_video']],
            19 => ['a'=>['mockup']],
            20 => ['a'=>['mockup'],'one'=>['mockup']],
            28 => ['a'=>$phone,'one'=>$video],
            default => [],
        };
        $intro = match ($recipe) {
            1,3,6 => 'voice_note', 25 => 'instrumental', 27 => 'stem', default => null,
        };
        $minimum = match ($recipe) {
            1,5,6,7,8,9,11,12,13,19,21,25 => 1,
            10,16,17,20,26 => 2, 18 => 3, default => 0,
        };
        $invalid = count($seq['captions'] ?? []) < $minimum
            || ($intro && ($assets[$seq['intro']['assetId'] ?? 0]->role ?? null) !== $intro)
            || ($recipe===15 && ($seq['profile']??null)!=='canvas');
        $ids = [];
        foreach ($requirements as $slot=>$roles) {
            $id = $shots->get($slot)['assetId'] ?? 0;
            if (!in_array($assets[$id]->role ?? null,$roles,true)) $invalid = true;
            if (in_array($recipe,[9,20,28],true) && in_array($id,$ids,true)) $invalid = true;
            if (in_array($recipe,[10,16],true) && ($id===$cover || $shots->has('a'))) $invalid = true;
            $ids[] = $id;
        }
        if ($invalid) throw ValidationException::withMessages([
            'sequence.recipe'=>'Missing or incompatible media or text. Review the format and pinned shots.',
        ]);
    }

    public static function canPublish(int $release, string $timeline): bool
    {
        $data = json_decode($timeline,true);
        if (!is_array($data)) return false;
        $artist = DB::table('releases')->where('id',$release)->value('artist_id');
        if (!$artist || (isset($data['event']) && self::event($artist)!=$data['event'])) return false;
        $refs = $data['sources'] ?? [];
        foreach ($data['approvedRelease']['assets'] ?? [] as $asset) {
            $refs[$asset['id']] ??= $asset;
        }
        if (!$refs) return true;
        $assets = DB::table('media_assets')->where('release_id',$release)->where('artist_id',$artist)
            ->whereIn('id',array_keys($refs))->where('rights_consent',true)->get()->keyBy('id');
        foreach ($refs as $id=>$ref) {
            $asset = $assets->get($id);
            if (!$asset || ($ref['role'] ?? $asset->role)!==$asset->role || $asset->sha256!==$ref['sha256']
                || !StoredAssetIntegrity::matches($asset,Storage::disk('local'))) return false;
        }
        return true;
    }

    public static function event(int $artist): ?array
    {
        $event = NextHubEvent::forArtist($artist);
        if (!$event || ($event->kind==='proposed' && $event->funding_status!=='confirmed')) return null;
        $perks = DB::table('show_perks')->where('event_id', $event->id)->get()->keyBy('id');
        $tiers = DB::table('ticket_tiers')->where('event_id',$event->id)->orderBy('position')->get()
            ->filter(fn ($t) => \App\Services\Shows::onSale($t) && \App\Services\Shows::available($t, $perks));
        $price = fn($tier) => $tier->name.' · '.number_format(\App\Services\Shows::price($tier)/100,2,'.','').' '.$event->currency;
        $vip = $tiers->first(fn($tier)=>str_contains(strtolower($tier->name),'vip'));
        $other = $tiers->first(fn($tier)=>!str_contains(strtolower($tier->name),'vip'));
        return ['id'=>$event->id,'city'=>$event->city,'venue'=>$event->venue_name,'date'=>$event->event_date,
            'onSale'=>$tiers->isNotEmpty() && $event->kind!=='free',
            'comparison'=>$vip && $other && $event->kind!=='free' ? [$price($other),$price($vip)] : null];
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
        if (isset($verified['event'])) $timeline['event'] = $verified['event'];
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
            foreach (self::body($seq) as $slot=>$interval) {
                $segments[] = $interval + ($shots->get($slot) ?? $base);
            }
            $timeline['sharedBody']['segments'] = [...$segments, $outro];
        }
        return $timeline;
    }
}
