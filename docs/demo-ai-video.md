# Demo video ads: real fal generation

The Sleeve demo at `/demo` shows local reference stills until real model output exists. These are never labeled as generated video. The editor exports a JSON concept until the real MP4 versions have been produced and imported.

The source portrait and sea artwork were generated with imagegen. The three 1080 × 1920 reference frames are local compositions of that artwork, provided in `resources/js/assets/ai-ref-intro-a.webp`, `ai-ref-intro-b.webp` and `ai-ref-body.webp`. This keeps video inputs consistent with the fictional release Mira Vale / Unde scurte.

## Create the real videos

Configure `FAL_KEY` privately in the root `.env` and set `SLEEVE_AI_MODE=fal`. Keep the credentials out of Git. fal charges for model generation; each `--live` explicitly submits one paid request using the chosen frame. Do not send images without permission to use them.

Run these commands from the repository root:

```sh
php artisan config:clear
php artisan sleeve:demo-video submit --slot=A --live --prompt="Three second cinematic portrait opener. A fictional indie singer in profile, dark wavy hair blowing in the evening sea breeze. Slow push toward her face, natural hair and light movement, moody cobalt and peach dusk, film grain, uninterrupted shot, no speech, no text or logos."
php artisan sleeve:demo-video submit --slot=B --live --prompt="Three second cinematic alternate opener. The same fictional indie singer against deep blue ocean at dusk. Slow sideways camera move, subtle head motion, wind in hair and shifting water reflections, natural analogue look, no speech, no text or logos."
php artisan sleeve:demo-video submit --slot=body --live --prompt="Twelve second cinematic blue hour music visual of real ocean waves breaking in slow smooth rolling motion. Gently tracking camera, deep blue and soft peach dusk, photoreal analogue 35mm film, a single evolving ocean scene, no people, no speech, no text or logos."
```

The backend sends each image to `fal-ai/kling-video/v3/standard/image-to-video`, stores the queue request ID, and retains the returned MP4 privately. The body is generated once and reused for **both** A/B edits.

After the requests complete (check status via the fal queue or run `sync` again later):

```sh
php artisan sleeve:demo-video sync --slot=A
php artisan sleeve:demo-video sync --slot=B
php artisan sleeve:demo-video sync --slot=body
php artisan sleeve:demo-video render
php artisan sleeve:demo-video status
```

`render` uses FFmpeg to assemble two 15-second 1080 × 1920 MP4 ads with different real AI openings, one identical real AI body and the demo audio track. Their file paths and fal request IDs persist in `demo_ai_videos`. In `/demo` → Jackpot the MP4 players and download buttons appear only after this sequence succeeds. `--replace` is needed to resubmit an already occupied slot; replacing the body invalidates earlier A/B exports.

No live AI video was generated during local mock setup without `FAL_KEY`; generated stills and FFmpeg compositions must not be presented as live model video output.
