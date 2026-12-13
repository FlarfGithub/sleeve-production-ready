<?php

namespace App\Jobs;

use App\Services\Jackpot\StudioGeneration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReconcileJackpotInsert implements ShouldQueue
{
    use Queueable;

    public int $tries = 7;
    public int $timeout = 200;
    public array $backoff = [15,30,60,120,240,480];

    public function __construct(public int $attempt) {}

    public static function schedule(int $attempt, int $seconds=0): void
    {
        if (in_array(config('queue.default'),['sync','null'],true)) return;
        dispatch((new self($attempt))->delay(now()->addSeconds($seconds)))->afterCommit();
    }

    public function handle(StudioGeneration $generation): void
    {
        if (config('sleeve-ai.mode')!=='fal' || !in_array('fal',config('sleeve-ai.workspace_providers'),true)) return;
        $row = DB::table('jackpot_requests as q')->join('releases as r','r.id','=','q.release_id')
            ->where('q.id',$this->attempt)->where('q.state','pending')->where('q.operation','insert')
            ->first(['q.release_id','r.artist_id']);
        if (!$row) return;
        try {
            $result = $generation->reconcile($row->release_id,$row->artist_id,$this->attempt);
        } catch (ValidationException) {
            DB::table('jackpot_requests')->where('id',$this->attempt)->where('state','pending')
                ->update(['state'=>'stale','updated_at'=>now()]);
            return;
        }
        if ($result['state']==='pending' && $this->attempts()<$this->tries) {
            $this->release($this->backoff[max(0,$this->attempts()-1)]);
        }
    }
}
