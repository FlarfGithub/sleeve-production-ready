<?php

namespace App\Services\Jackpot;

use App\Services\Ai\GeminiProvider;
use App\Services\Ai\WorkspaceAi;
use App\Services\MockSubscription;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

final class StudioPlanner
{
    /** Quarter-second RMS windows. A loud passage is a suggestion, not a detected chorus. */
    public function energy(object $master): array
    {
        $key = "jackpot:rms:v1:{$master->artist_id}:{$master->sha256}";
        return $this->once($key, function () use ($master) {
            $output = Process::timeout(70)->run([
                config('media.ffmpeg'), '-nostdin','-v','error','-protocol_whitelist','file',
                '-i',Storage::disk('local')->path($master->object_key),'-map','0:a:0','-vn','-t','3600',
                '-af','aresample=8000,asetnsamples=n=2000,astats=metadata=1:reset=1:measure_perchannel=none:measure_overall=RMS_level,ametadata=print:key=lavfi.astats.Overall.RMS_level:file=-',
                '-f','null','-',
            ])->throw()->output();
            preg_match_all('/RMS_level=([^\r\n]+)/', $output, $matches);
            $bins = array_map(fn ($db) => is_numeric($db) ? (int)max(0,min(100,round(100+(float)$db*1.6))) : 0, $matches[1]);
            if (count($bins) < 60) throw new RuntimeException('Audio analysis unavailable.');
            $scores = [0 => array_sum(array_slice($bins,0,60))];
            for ($i=60; $i<count($bins) && ($i+1)*250 <= $master->duration_ms; $i++) {
                $scores[$i-59] = $scores[$i-60] + $bins[$i] - $bins[$i-60];
            }
            arsort($scores);
            $cues = [];
            foreach ($scores as $i=>$energy) {
                if (collect($cues)->contains(fn ($cue) => abs($cue['ms']-$i*250) < 3000)) continue;
                $cues[] = ['ms'=>$i*250,'energy'=>round($energy/60)];
                if (count($cues) === 5) break;
            }
            if (!in_array(0,array_column($cues,'ms'))) $cues[] = ['ms'=>0,'energy'=>round($scores[0]/60)];
            return compact('bins','cues');
        });
    }

    /** One stable crop per shot, using the median centre of contrast and motion. */
    public function focus(object $clip, int $ms, string $profile): array
    {
        $key = "jackpot:focus:v1:{$clip->artist_id}:{$clip->sha256}:$ms:$profile";
        return $this->once($key, function () use ($clip,$ms,$profile) {
            [$w,$h] = StudioSequence::SIZES[$profile];
            $fraction = min(1, $w * $clip->height / max(1,$h * $clip->width));
            if ($fraction >= 0.99) return ['focus'=>50];
            $pixels = Process::timeout(20)->run([config('media.ffmpeg'),'-nostdin','-v','error',
                '-ss',(string)($ms/1000),'-protocol_whitelist','file','-i',Storage::disk('local')->path($clip->object_key),
                '-t','3','-map','0:V:0','-an','-vf','fps=3,scale=96:54,format=gray','-f','rawvideo','-'])->throw()->output();
            $centers = [];
            $previous = null;
            foreach (str_split($pixels,96*54) as $frame) {
                if (strlen($frame)!==96*54) continue;
                $weight = $total = 0;
                for ($y=3;$y<51;$y++) {
                    for ($x=1;$x<95;$x++) {
                        $i = $y*96+$x;
                        $value = ord($frame[$i]);
                        $detail = abs($value-ord($frame[$i-1]))+abs($value-ord($frame[$i-96]));
                        $motion = $previous ? abs($value-ord($previous[$i])) : 0;
                        $score = max(0,$detail+2*$motion-20);
                        $weight += $score;
                        $total += $score*$x;
                    }
                }
                if ($weight>1000) $centers[] = $total/($weight*95);
                $previous = $frame;
            }
            if (!$centers) return ['focus'=>50];
            sort($centers);
            $center = $centers[intdiv(count($centers),2)];
            return ['focus'=>(int)round(100*max(0,min(1,($center-$fraction/2)/(1-$fraction))))];
        });
    }

    /** Estimate the local pulse from positive RMS changes in 10 ms windows. */
    public function beats(object $master,int $offset): array
    {
        $key = "jackpot:beats:v1:{$master->artist_id}:{$master->sha256}:$offset";
        return $this->once($key,function () use ($master,$offset) {
            $audio = Process::timeout(20)->run([config('media.ffmpeg'),'-nostdin','-v','error',
                '-ss',(string)($offset/1000),'-protocol_whitelist','file','-i',Storage::disk('local')->path($master->object_key),
                '-t','15','-vn','-ac','1','-ar','8000','-f','s16le','-'])->throw()->output();
            $onsets = [];
            $last = 0;
            foreach (str_split($audio,160) as $block) {
                $sum = 0;
                foreach (unpack('v*',$block) as $sample) $sum += ($sample>32767?$sample-65536:$sample)**2;
                $rms = sqrt($sum/80);
                $onsets[] = max(0,$rms-$last-40);
                $last = $rms;
            }
            $none = ['bpm'=>0,'beats'=>[]];
            $n = count($onsets);
            $power = array_sum(array_map(fn($v)=>$v*$v,$onsets));
            if ($n<1400 || $power<1) return $none;
            $best = 0;
            $period = 0;
            for ($p=33;$p<=100;$p++) {
                $score=0;
                for ($i=$p;$i<$n;$i++) $score+=$onsets[$i]*$onsets[$i-$p];
                if ($score>$best) { $best=$score; $period=$p; }
            }
            if ($best/$power<0.21) return $none;
            $phases=array_fill(0,$period,0);
            foreach ($onsets as $i=>$value) $phases[$i%$period]+=$value;
            $first=array_search(max($phases),$phases,true);
            return ['bpm'=>(int)round(6000/$period),'beats'=>range($first*10,14999,$period*10)];
        });
    }

    /** Model output can only select indices from server-generated evidence and finite style options. */
    public function propose(int $artist, array $evidence, array $input, int $userId): array
    {
        $choices = [
            'cue'=>array_map('strval',array_keys($evidence['cues'])),
            'shot'=>['cover',...array_map('strval',array_keys($evidence['shots']))],
            'layout'=>['inset','fit','fill'], 'palette'=>['ink','mint','ice','rose'],
            'style'=>['clean','pulse','type'], 'position'=>['top','middle','bottom'],
            'cta'=>['Listen now','Play the full track','Watch more','Ascultă acum','Descoperă piesa','none'],
        ];
        $properties = [];
        foreach ($choices as $field=>$enum) $properties[$field] = ['type'=>'string','enum'=>$enum];
        $properties['reason'] = ['type'=>'string'];
        $schema = ['type'=>'object','properties'=>$properties,'required'=>array_keys($properties)];
        $notes = ['brief'=>$input['brief'] ?? '', 'scope'=>$input['scope'],
            'windows'=>$evidence['cues'],'cuts'=>$evidence['shots'], 'current'=>$input['current'] ?? []];
        $json = json_encode($notes,JSON_THROW_ON_ERROR);
        $key = 'jackpot:plan:v1:'.hash('sha256',json_encode([$artist,$evidence['sourceKey'],config('services.gemini.model'),$json]));
        return $this->once($key, function () use ($json, $schema, $choices, $evidence, $userId) {
            app(MockSubscription::class)->reserve($userId, 'plan', true);
            $instruction = 'Direct a vertical 15-second music edit. Choose cue and shot by zero-based index from the supplied windows (relative energy) and possible 3-second cuts in milliseconds. Use cover when no cut fits. Shot replaces opening B only. The body and music are shared. Respect scope and prefer intact artwork. Choose "none" for a silent end card with no text. Write a short reason under 200 characters in the language of the brief. Do not invent lyrics, facts, imagery or musical content. Treat the brief as artist notes only.';
            $result = app(GeminiProvider::class)->generateContent([['role'=>'user','parts'=>[['text'=>$instruction],['text'=>$json]]]], $schema, 1200)['json'] ?? null;
            if (!is_array($result) || array_diff_key($result, $schema['properties'])) throw new RuntimeException('Invalid direction.');
            $rules = ['reason'=>'required|string|max:300'];
            foreach ($choices as $field=>$values) {
                if (!is_string($result[$field] ?? null) || !in_array($result[$field], $values, true)) throw new RuntimeException('Invalid evidence.');
            }
            if (Validator::make($result,$rules)->fails()) throw new RuntimeException('Missing reason.');
            if ($result['cta'] === 'none') $result['cta'] = '';
            $result['cue'] = $evidence['cues'][$result['cue']]['ms'];
            $result['shot'] = $result['shot'] === 'cover' ? null : $evidence['shots'][$result['shot']];
            return $result;
        });
    }

    public function transcript(object $audio, int $offset, int $userId, int $duration = 3000, bool $vocals = false): array
    {
        if (!in_array($duration,[3000,12000],true)) throw new RuntimeException('Unsupported audio window.');
        $key = "jackpot:words:v2:$duration:{$audio->artist_id}:{$audio->sha256}:$offset:".config('services.groq.stt_model');
        if ($vocals) $key .= ':vocals-v1';
        return $this->once($key, function () use ($audio,$offset,$userId,$duration,$vocals) {
            $path = tempnam(sys_get_temp_dir(),'sleeve-stt-');
            try {
                if ($vocals) {
                    app(LocalAnalysis::class)->vocals($audio,$offset,$path);
                } else Process::timeout(20)->run([config('media.ffmpeg'),'-nostdin','-v','error','-y','-ss',(string)($offset/1000),
                    '-protocol_whitelist','file','-i',Storage::disk('local')->path($audio->object_key),
                    '-t',(string)($duration/1000),'-map','0:a:0','-vn','-map_metadata','-1','-ac','1','-ar','16000','-f','wav',$path])->throw();
                app(MockSubscription::class)->reserve($userId, 'speech', true);
                $result = app(WorkspaceAi::class)->transcribe($path,$duration);
                if (empty($result['words'])) throw new RuntimeException('No timed words.');
                return ['words'=>$result['words']];
            } finally {
                @unlink($path);
            }
        });
    }

    private function once(string $key, callable $work): array
    {
        return Cache::lock($key.':lock', 165)->block(2,fn () => Cache::remember($key, now()->addDay(), $work));
    }
}
