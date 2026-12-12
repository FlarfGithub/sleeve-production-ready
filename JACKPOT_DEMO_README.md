# Jackpot Engine standalone demo

Local/testing only. `/api/demo/v1` is limited to the seeded Mira Vale release, not the authenticated workspace under `/api/v1`. Keep the demo on a trusted machine. The private disk issues 15-minute signed playback and download links; refresh status to renew them. No public storage link or cloud service is needed.

## Run

Use an existing configured Laravel backend with a valid app key, migrated disposable database and a seeded release. Install FFmpeg and ffprobe on the web and worker PATH, including libx264, AAC and zoompan. The web process and worker must share the private local disk. Check PHP and server upload limits for large files.

From `backend/` start `php artisan serve`. For asynchronous queues also run `php artisan queue:work`. Set queue retry_after above the 600-second job timeout (for database queues, `DB_QUEUE_RETRY_AFTER=660`). With the sync driver, generation waits for both encodes.

Open http://127.0.0.1:8000/jackpot-demo. Select a master (MP3 or WAV, at least 15 seconds) and a cover (PNG or JPEG), optionally a music video (MP4 or MOV). Confirm usage rights, upload, then choose Moving Sleeve or Music Video A/B. Leave the cue blank for automatic timing: 38 seconds if it fits all required media, otherwise zero. Explicit invalid cues return 422. `frontend/src/demo.mp3` is 24 seconds, so use zero or leave blank.

## Contract

- `POST /api/demo/v1/releases/{id}/assets`: multipart `file`, `role`, `rights_consent=1`. A duplicate in the same role and release returns 200 instead of 201. Duplicate detection is scoped to the release and role. List with `GET /api/demo/v1/releases/{id}/assets`.
- `POST /api/demo/v1/releases/{id}/jackpot`: send JSON with `Accept: application/json`. Substitute the returned IDs:

```json
{
  "recipe_type": "music_video_ab",
  "asset_selections": {"master":{"id":1}, "cover":{"id":2}, "music_video":{"id":3}},
  "music_cues": {"chorus_start_ms":0}
}
```

For `moving_sleeve`, omit `music_video`. For `music_video_ab` the API also accepts video without a cover. Allow 12 seconds of video from the cue with cover, 15 without. B starts seven seconds later and uses a zoom and border; both use the same master audio. After the first three seconds both show the same footage or artwork, then the cover at 12 seconds (continued video without a cover). Check source synchronization manually.

- Generation returns 202 and project, timeline and job IDs. Repeating the same inputs reuses the project. `GET /api/demo/v1/jackpot/{projectId}` reports `analyzing`, then `ready` or `failed`. `GET /api/demo/v1/jobs/{jobId}` gives per-job progress. `POST /api/demo/v1/jackpot/{projectId}/variants/{A|B}/render` requeues failed jobs in place and reuses active or completed jobs. Check worker logs for failures.
- Outputs are 15-second 1080x1920 30 fps H.264/AAC MP4 files. The renderer probes both streams before publishing. Captions and CTA text are not burned in. The other registry concepts, external AI, mastering and campaign attribution are not part of these two demo flows.

## Verify

From `backend/`, with no cached production configuration, run `DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= QUEUE_CONNECTION=sync vendor/bin/phpunit --do-not-cache-result --filter JackpotTest`. Tests use temporary media storage. Install both binaries to run the real media checks: stream durations, codec, dimensions, frame count, different decoded openings, matching decoded body and audio, and failure on truncated audio.
