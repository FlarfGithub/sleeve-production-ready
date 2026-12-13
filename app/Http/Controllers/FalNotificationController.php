<?php

namespace App\Http\Controllers;

use App\Jobs\ReconcileJackpotInsert;
use App\Services\Jackpot\FalNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class FalNotificationController extends Controller
{
    public function __invoke(Request $request,int $attempt,string $proof)
    {
        abort_unless(config('sleeve-ai.mode')==='fal',404);
        [$id,$status] = FalNotification::verify($request,$attempt,$proof);
        DB::transaction(function () use ($id,$status,$attempt) {
            $record = DB::table('jackpot_requests')->where('id',$attempt)->where('operation','insert')
                ->lockForUpdate()->first();
            abort_unless($record,404);
            abort_if($record->remote_id && $record->remote_id!==$id,409);
            if (!in_array($record->state,['submitting','uncertain','pending'],true)) return;
            $state = $status==='ERROR' ? 'failed' : 'pending';
            if ($record->state==='pending' && $record->remote_id===$id && $state==='pending') return;
            // Use the signed receipt only to recover an ID. Always fetch the media from the provider.
            DB::table('jackpot_requests')->where('id',$attempt)->update([
                'remote_id'=>$id,'state'=>$state,'updated_at'=>now(),
            ]);
            if ($state==='pending') ReconcileJackpotInsert::schedule($attempt);
        });
        return response()->noContent();
    }
}
