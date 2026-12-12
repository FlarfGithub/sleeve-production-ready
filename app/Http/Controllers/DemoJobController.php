<?php

namespace App\Http\Controllers;

use App\Services\Media\PrivateMediaUrl;
use Illuminate\Support\Facades\DB;

class DemoJobController extends Controller
{
    /**
     * Get job status and progress
     */
    public function status(int $jobId)
    {
        $job = DB::table('render_jobs')->where('id', $jobId)->first();

        if (!$job) {
            abort(404, 'Job not found');
        }

        $response = [
            'job_id' => $job->id,
            'timeline_id' => $job->timeline_id,
            'variant_id' => $job->variant_id,
            'status' => $job->status,
            'progress_percent' => $job->progress_percent,
            'started_at' => $job->started_at,
            'completed_at' => $job->completed_at,
        ];

        if ($job->error_message) {
            $response['error_message'] = $job->error_message;
        }

        // If completed, include export info
        if ($job->status === 'completed') {
            $export = DB::table('media_exports')
                ->where('render_job_id', $job->id)
                ->first();

            if ($export) {
                $response['export'] = [
                    'url' => PrivateMediaUrl::forPath($export->export_url),
                    'poster_url' => $export->poster_url ? PrivateMediaUrl::forPath($export->poster_url) : null,
                    'duration_ms' => $export->duration_ms,
                    'file_size_bytes' => $export->file_size_bytes,
                ];
            }
        }

        return response()->json($response);
    }
}
