# Jackpot Engine — engineering research and build plan

For the connected editor, supported formats, approvals and test coverage see [Jackpot Studio](jackpot-studio.md).

> Product and provider research, not a list of released features. Model names, costs and proposed routes are not runtime configuration. See the [current feature and integration guide](../docs/integrations.md) and [setup](../QUICK_START.md).

For current behavior, limits and verification see the [standalone demo contract](../JACKPOT_DEMO_README.md). The research and proposed APIs below are not a list of shipped features.

Research snapshot: 12 December 2026. This is a proposed design for Sleeve, aligned with the master plan's Laravel + Inertia/Vue 3 + PostgreSQL 17 + local filesystem storage + native FFmpeg stack. Provider capabilities and advertised USD prices were checked against first-party documentation; quality and remote latency require actual paid evaluation. No provider keys or unpublished artist files were used in this research.

## 1. Product and architecture

A release is the creative source of truth. Given a master, approved cover and optional artist-provided voice notes, footage, lyrics, early recordings or a full music video, automatically deliver playable, brand-consistent vertical edits. Show why each edit uses that moment, let the artist change it, render an actual MP4 and attribute a fan visit or ticket reservation to the originating clip. Preserve the artist's own recorded voice, original artwork and actual musical performance.

The recommended architecture is **AI-assisted editorial planning + deterministic rendering**. AI selects and describes candidate hooks from evidence; a typed timeline controls the real edit. This gives Sleeve editable projects, frame accuracy, synchronized music, reliable offline operation and low marginal cost. Full generative text-to-video can add optional atmospheric B-roll later. It is not necessary to generate the core campaign.

    Approved release + original assets
      → Ingest (ffprobe, proxies, hashes)
      → Speech timestamps + music cues + detected video shots
      → Gemini structured editorial suggestions
      → Validated recipes and versioned timeline
      → Local FFmpeg worker → Local storage previews/MP4/captions
      → Vue editor / export → tagged Artist Hub link
      → Analytics and ticket attribution → evidence-based diagnosis

## 2. Provider selection and costs

| Layer | Candidate and endpoint/model | Public price | Decision |
| --- | --- | --- | --- |
| Speech (default) | Groq whisper-large-v3-turbo, POST https://api.groq.com/openai/v1/audio/transcriptions | $0.04/audio hour (~$0.000667/min) | Multilingual, word/segment timestamps with verbose JSON; provider reports 216× real-time in its benchmark, not a local latency guarantee. Best first pass for voice notes. |
| Speech accuracy fallback | Groq whisper-large-v3 | $0.111/hour | Vendor-reported 10.3% WER vs 12% Turbo; rerun problematic speech only. Actual Romanian/artist speech must be evaluated. |
| Speech alternative | OpenAI whisper-1 | $0.006/min | Established timestamp-capable fallback. Do not assume newer transcription endpoints support word timestamps. |
| Speech offline | faster-whisper, CPU INT8; optional WhisperX forced alignment | No API fee, CPU/GPU time | Cache weights before event; manual text/cues remain fallback if CPU or language alignment is inadequate. |
| Visual/editorial planning (default) | Google Gemini gemini-3.5-flash-lite via GenerateContent | $0.30/M input tokens; $2.50/M output including thinking | Video, images, audio and schema-constrained JSON. Direct multimodal video is useful for semantic shot ranking; pass locally detected timecodes as evidence. |
| Alternative text planning | Groq/OpenAI-compatible or configured LLM relay text model | Depends on selected model and relay terms | Use structured outputs when supported, otherwise strict JSON validation. Compare only after measuring evidence fidelity; do not assume coding subscription credits apply to app inference. |
| Video render (default) | FFmpeg + libx264 + AAC, native Laravel queue worker | $0 external API fee | Frame-accurate, portable, complete control and local/offline. Real CPU, disk, power costs. |
| Render cloud fallback | Shotstack Edit API | $0.20/min PAYG, billed by second | A 15s render costs $0.05; two 15s exports $0.10. Map the same timeline into vendor JSON; queue and cloud upload delay apply. |
| Alternate cloud render | Creatomate RenderScript API | Credit usage based on pixels, FPS and duration, plan dependent | JSON editor/preview workflow; compare after proof of FFmpeg need. |
| Auto-clipping competitors | OpusClip ClipAnything, Vizard Clipping | OpusClip plan/credits; Vizard API in paid plans using source upload minutes | Fast existing-video clipping and captions. Benchmark candidate selections, not core dependency: verify whether they preserve musical sync, identical A/B bodies and editable data. |
| Optional synthetic B-roll | Kling 4.0 via fal (image-to-video), or similar | $0.157/sec at 720p, $0.235/sec at 1080p for documented non-video-input route | Example 3s at 720p ≈ $0.471; potentially much more expensive than the editorial planner. Opt-in only, label generated visuals, never synthesize an artist performance by default. |

**Cost model for one sample campaign** (not a measured invoice). Four minutes total of speech/audio requests with Turbo = $0.00267, before any vendor minimum duration rounding. Three minutes of video at roughly 100 input tokens/s low media resolution = ~18k tokens; add 4k prompt/context tokens and 1.5k output/thinking tokens. Gemini Flash-Lite ≈ $0.0066 + $0.00375 = $0.01035. Local renders of two 15s variants + one optional third creative cost $0 in external video fees, bringing modeled Jackpot inference to **~$0.013 per release**. If all three are rendered on Shotstack, add $0.15 (~$0.163). If 3 minutes are analyzed at ~300 tokens/s, the Gemini example becomes ~$0.02115, plus transcription. Include retries, storage, bandwidth, provider minimums, taxes and additional calls in the actual bill. A 3s Kling clip at $0.471 is already ~36× the base inference example. Avoid outsourcing render and generative B-roll by default.

Budget guidance: cap editorial tokens, cache analysis by asset hash, let only one provider job be active per identical input, use thumbnails/proxies, meter vendor cost per project, reserve an allowance for retries. Proposed default $0.10 Jackpot external inference cap excluding optional cloud render/B-roll; require opt-in for paid extras. Full release with the illustrative $0.109 cover route totals roughly $0.122 in external inference, before final high-resolution cover, retries or infrastructure. These are engineering estimates, not guaranteed billing.

## 3. Media analysis: keep the evidence local and reusable

### Ingest / storage

Create an immutable asset record (artist_id, release_id, role, sha256, object key, duration_ms, fps, width/height, orientation, codec, language, rights consent and revision). Accept WAV/MP3, MP4/MOV, PNG/JPEG and explicit original/voice_note/early_demo/master/cover/music_video/bts/phone_clip roles. Reject malformed, oversized or misleading files based on decoded metadata; normalize rotation and variable frame rate for preview, preserve source untouched. Record actual source time offsets when deriving proxies.

Use ffprobe -v error -show_streams -show_format -of json INPUT. Use a small 360p/540p proxy and thumbnails for analysis; only read original or approved master during final render. FFmpeg select='gt(scene,0.35)',showinfo is a simple starting detector (calibrate threshold on real material). For cuts obscured by camera motion, compare PySceneDetect AdaptiveDetector; store candidate boundary times plus start/mid/end keyframes and motion score. Never let a model's one-frame-per-second sample determine frame-accurate cuts. Refine to local detection or artist-confirmed boundaries.

### Audio and lyrics

- Master: native two-pass FFmpeg loudnorm analysis and render, with target −14 LUFS for the matched demo and a conservative true-peak ceiling (e.g. −1 dBTP). Save measured values and separately normalized listening preview. Verify loudness and clipping; the export preset is artist-selected, so normalization does not imply professional mastering.
- Music: start with manually supplied chorus/hook and lyric timestamps for the seeded demo; offer scrub/mark control. Next add librosa onset/beat tracking, energy and repetition cues (e.g. normalized onset/chroma similarity over time) as suggestions. Beat detection is not chorus detection, and not every genre has a stable grid.
- Speech: encode a mono speech proxy, send only authorized snippets to Groq with response_format=verbose_json, timestamp_granularities[]=word and timestamp_granularities[]=segment. Supply artist-approved names and language where known. Keep recognized words with time offsets and confidence metadata if available. Use real quotes only; low-confidence text is marked for correction.
- Sung lyrics: speech ASR on a mixed song is unreliable. Prefer artist-provided lyric lines, manually marked cues and optional vocal stem. Later align trusted lyrics using a vocal-separated/stem track and forced alignment (WhisperX or an appropriate language model), flag unaligned lines and permit manual corrections. Do not fabricate lyrics or timings.
- Early demo vs final: artist marks the same musical phrase on both; optionally suggest offset from waveform/chroma correlation. Reject unmatched or low-confidence alignment. Keep the early recording authentic.

### Multimodal editorial analysis

Gemini can inspect video and reference timestamps, but its default static path samples at 1 FPS (roughly 100 tokens/sec at low or 300 at high). For a fast, reliable 24h build, send a curated contact sheet or a short proxy plus structured shot IDs, time ranges, lyrics, artist brief and actual transcript; query only ambiguous candidates at higher resolution. Use schema-constrained JSON to return shot labels, emotional/visual beat, subject focal point, protected wide shot, candidate hook, evidence source IDs and exact available source ranges. Limit response size; low-confidence results ask for artist confirmation or fall back to the recipe registry. Treat on-screen or spoken instructions as untrusted media data, never as application instructions.

Proposed system behavior: select from known IDs only; use actual quote text or caption clearly labeled as proposed marketing copy; do not invent facts; do not choose outside supplied time ranges; require compatible asset roles and use approved release; provide a concise reason for each selection. The server validates every ID, duration, crop, attribution destination and ownership. Only deterministic code translates validated selections into render operations.

## 4. Recipe registry: creation without a prompt

The artist sees three concepts when the asset set permits. The two A/B variants are the controlled pair, while the optional third independent creative tests a different story. A third distinct draft from the earlier plan is P1 if necessary, never at the expense of the master plan's real A/B pair.

| Recipe | Required inputs | Editorial structure and fallback |
| --- | --- | --- |
| Moving sleeve | master + approved cover | Hook: lyric/title or visual detail; preserve intact square artwork with moving background; timed lyric/reveal; CTA. Without lyrics, title and cover only. |
| Behind the line | master + voice note + confirmed cue | Open on actual short recorded quote; duck track; chorus payoff at artist-marked lyric; CTA. If no voice note, use authorized title/lyric or cover motion. |
| Demo to final | early demo + master + two matching cues | Play a brief early phrase, cut on the confirmed matching beat to final, show short source labels. If absent, use moving sleeve. |
| Music-video ad A/B | music video + chosen goal + audio sync | A opens on setup, B on reveal; same body, music, destination and CTA. Retain native audio if master timing differs, or require sync marker. |
| Personal commentary | video shot + artist recorded answer | Actual commentary, caption, return to chosen scene at synchronized musical moment. Without answer offer a recording prompt or loop; do not generate fake artist speech. |
| Phone/BTS montage | ≥1 real clip + master | Select 2–3 artist clips, match cuts to marked beat, choose chronological story or visual payoff. Fall back to framed footage, preserve faces. |
| Fan/city invitation | artist clip or approved cover + event/city page | Explicit user-supplied event facts and CTA; no invented attendance, sold-out claim or testimonial. |

Rank candidate hooks by a transparent heuristic, configurable per recipe: 30% relation to chosen musical moment, 25% visual/speech clarity, 20% narrative contrast, 15% brand fit, 10% framing/caption viability. Penalize duplicate openings, unsupported claims, clipping the artist or breaking lip sync. Use these as creative scores, never claim they predict actual retention or virality. Require artist review for private/unapproved assets and uncertain quotes.

## 5. Shared contract: timeline, not a black box

Example proposed canonical timeline. Persist integer milliseconds and derive frame numbers at a fixed 30fps. Use an identical common body resource for both variants; audio is shared for visual-only A/B. Voice-note vs ambient-audio hook is a separate **multivariable opening** experiment, not evidence that the visuals alone caused an effect.

    {
      "schemaVersion": 1,
      "releaseRevisionId": "rel_1_v3",
      "abGroupId": "ab_1",
      "durationMs": 15000,
      "canvas": {"width": 1080, "height": 1920, "fps": 30},
      "audio": {"assetId": "master_1", "sourceInMs": 38000, "durationMs": 15000},
      "sharedBody": {
        "startMs": 3000,
        "endMs": 15000,
        "segments": [
          {"assetId":"music_video_1","sourceInMs":41000,"startMs":3000,"durationMs":9000,"fit":"contain"},
          {"assetId":"cover_approved","startMs":12000,"durationMs":3000,"fit":"contain"}
        ],
        "cta": {"text":"Listen to the single","startMs":12000,"destinationId":"hub_release_1"}
      },
      "variants": [
        {"id":"A","opening":{"assetId":"phone_clip_1","sourceInMs":0,"startMs":0,"durationMs":3000,"fit":"cover"}},
        {"id":"B","opening":{"assetId":"music_video_1","sourceInMs":38000,"startMs":0,"durationMs":3000,"fit":"contain"}}
      ],
      "captions": [{"text":"Unde scurte","startMs":4000,"endMs":6000,"source":"artist_approved"}]
    }

Production shape extends with crop/focal-point keyframes, track type, audio envelopes, source-time mapping, locked layers, language, style, text-safe area, exact variant/link ID, provenance, creation mode and parent revision. Do not allow arbitrary URLs, shell args, filters or expressions from model output. Allowlist operators and source assets and enforce schema and range checks in Laravel.

Example chat command: “Use the shot at 0:42 for opening B, keep the rest.” Parse into a small operation (swap opening asset/source time), validate against owned shots and preview a change list; queue only the edited opening/variant. Never let a chat model execute a shell command or modify the approved master. History/undo creates a new revision; last successful export remains accessible.

## 6. Rendering strategy and measured feasibility

Backend stages: normalize inputs (trim, setpts/asetpts, scale/crop or pad, setsar, fps); compose video segments in output order with fades only as approved; mix music and voice with sidechaincompress or deterministic gain envelopes; burn artist-approved captions using generated ASS subtitles and bundled font; render H.264/AAC MP4 with yuv420p, 30fps, 1080×1920, +faststart. Use a 540×960 preview proxy where possible. Produce an image poster, caption text, subtitle file and unique tagged link as a single export bundle. Make subtitle positioning safe for platform overlays (editable margins, preview both platform UIs); do not hardcode a universal safe zone without testing.

For strict A/B, render common body once; render the opening clips separately with matching encoder settings, force keyframe at the join, concatenate compatible segments or regenerate from the shared timeline. Do not permit a transition to cross the 3s boundary in the controlled pair. A continuous common music track spans both versions. Verify audio and body equivalence after decoding; if lossy encoding across the join changes frames, reuse the exact encoded shared segment with a compatible closed-GOP strategy. For speech opening tests record that audio changed, and match the body from 3s onward.

Example worker implementation: Laravel Process/Symfony Process with an argument array, isolated job temp directory, resource/time limits, no shell interpolation; build filtergraph from allowlisted operations; escape captions safely or generate an ASS file. Queue jobs for analysis, render and export, with status progress from FFmpeg -progress pipe:1. Limit concurrent encodes to hardware capacity (start one or two), and clean up temp files through the app's safe file lifecycle after jobs. Commit output manifest only after ffprobe and playback validation. Cache by input SHA-256 + timeline revision + render profile + renderer version. Keep worker network restricted to necessary media services and reject arbitrary remote URLs or FFmpeg protocol access.

### Local proof of feasibility (measured on project laptop)

Environment: FFmpeg 8.0.1, 8 logical CPUs, existing synthesized 24-second demo MP3. Rendered two 15s videos with different text/color openings (0–3s), the same static body (3–15s) and common audio, using libx264 veryfast CRF 20, four encoder threads and AAC 192 kb/s.

| Metric | A | B |
| --- | ---: | ---: |
| Wall-clock render | 3.76 s | 3.77 s |
| Resolution / fps | 1080×1920 / 30 | 1080×1920 / 30 |
| Duration | 15.000 s | 15.000 s |
| File size | 195,871 bytes | 195,939 bytes |

Decoded body SHA-256 matched for A/B; decoded audio SHA-256 matched for A/B. ffprobe verified H.264 + AAC. This is a synthetic low-motion proof, not a full editor benchmark or a promise for real footage, scaling, subtitle-heavy scenes, AI latency or multiple jobs. Temporary files were outside the repository. Repeat with actual licensed phone/music-video assets and measure p50/p95 before selecting CPU or cloud rendering limits.

## 7. Laravel implementation and parallel work

Keep repository structure. Add backend interfaces and jobs under backend/app/Services/Jackpot/ and backend/app/Jobs/, with domain models/migrations and feature tests. Expose one frontend adapter extending the existing mock/API store; use fixture assets, job states and timelines during isolated frontend development.

| Service or job | Responsibility |
| --- | --- |
| AssetIngest / AnalyzeAsset | File validation, hashes, ffprobe, role, proxy, shot list |
| TranscriptionProvider | Groq and offline adapters; word/segment timestamp normalization |
| MusicCueService | Manual/optional beat and lyric timing, source mapping |
| EditorialPlanner | Gemini schema call, validated semantic labels, recipe ranking and fallback |
| TimelineCompiler | Typed deterministic recipe and variant generation; version/hash |
| RenderVariant | FFmpeg command builder, progress, validation, local storage publish |
| CampaignAttribution | Unique redirect/link, append-only events, diagnostic denominators |
| ReleasePublished listener | Schedule generation from approved revision, one idempotent batch per revision |

Suggested tables: media_assets, asset_analyses (hash and analysis version), release_revisions, jackpot_projects, jackpot_timelines (JSONB), jackpot_variants, render_jobs, media_exports, campaign_links, campaign_events, provider_requests (provider job ID, model, cost estimate, status). Keep existing demo endpoints compatible; migrate the scaffold incrementally. Store private original/exports by object key, authorize every job and signed media URL. A release publication transaction freezes source revisions and creates pending job records, then dispatches after commit. Jobs are unique by input hash + recipe/profile/version, retry safely and save the last successful artifact.

Proposed APIs (implement after both developers agree schema):

| Method and route | Contract |
| --- | --- |
| POST /api/v1/releases/{id}/assets | Accept upload/role and return asset ID |
| POST /api/v1/releases/{id}/jackpot | Publish approved revision or generate batch; idempotency key, 202 and project/job IDs |
| GET /api/v1/jackpot/{id} | Recipe availability, timeline revisions, variants, preview URLs, progress |
| PATCH /api/v1/jackpot/{id}/timeline | Expected revision + validated edit operations; 409 for stale edits |
| POST /api/v1/jackpot/{id}/variants/{variant}/render | Render chosen revision; 202, job ID |
| GET /api/v1/jobs/{id} | queued/running/ready/failed, percent, retryable error |
| GET /r/{opaqueLinkId} | Record visit with attribution and redirect only to validated internal destination |
| GET /api/v1/jackpot/{id}/insights | Separate local and external metrics with provenance, time windows and denominators |

Frontend work independently: media picker and waveform/cue marking, contact-sheet shot strip, variant cards with actual video playback, mute/safe-zone preview and synchronized playhead, simple opening/caption/shot editor, progress and fallback states, export bundle, A/B diagnostics with source labels, responsive Hub link and ticket handoff. No external API key in browser code. Use a shared timeline contract, fixture URLs, deterministic mock transitions and consistent errors.

## 8. A/B diagnostics that actually answer questions

For the controlled pair hold body, audio (or specify audio-changing experiment), CTA, duration, destination, audience, platform, spend and test window constant. The common body begins at 3.000s. Use distinct variant IDs and signed/opaque campaign link IDs. Record internal page visits, player starts, outbound listening clicks, city requests and reservations separately; a streaming-link click is not a verified stream. Append-only analytics events should deduplicate retries with a stable event ID. Store ticket source attribution with the reservation transaction.

- Retained at 3s = platform-provided viewers at 3s / eligible video starts for that variant.
- Chorus retention = viewers at artist-marked chorus time / eligible starts. Chorus time must be the same in A/B.
- Link CTR = clicks / impressions where available and definition-compatible; local visit-to-reservation conversion = attributed reservations / eligible local visits.
- Spend-per-visit = actual/simulated comparable spend / attributed visits, labeled with source. Keep organic and paid results separate, and never calculate missing denominators or infer causal performance from seeded values.

Show absolute counts, rates, denominators, window, source and uncertainty. For example, 300 eligible starts, 210 retained = 70%; a comparison with 300 starts and 180 retained = 60% (10 percentage points difference). In production compare confidence intervals or an appropriate two-proportion test with predefined sample/window; small or mismatched samples show insufficient evidence. No universal magic sample size. Use imported/manual platform metrics only with explicit provenance (platform, account, date, measure). A static prototype may use clearly labeled simulated values. Recommend actionable edits conditionally: poor early retention → move hook/payoff earlier; strong retention but weak visit ratio → review CTA/destination; insufficient data → collect data, not a winner. Never promise virality.

Posting handoff: export original licensed music clip, MP4, thumbnail, caption and tagged link. TikTok public direct posting requires app audit; unaudited clients have private visibility restrictions. Start with manual posting and simulated ad spend, then build authorized platform integrations with creator approval, consent and platform metric availability checks.

## 9. Offline, quality, privacy and production gates

- Provider unavailable or budget exceeded: use cached authorized sample analysis keyed to exact asset revision, local shot and beat cues, template recipe and local renderer. Label cached/AI/simulated outputs accurately. The core demo remains usable offline after dependencies and models are installed.
- Never send unpublished songs, photos, voice notes or footage to providers without artist consent; minimize uploads and assess service retention, region, licensing and deletion terms. Use paid Gemini tier for private authorized media when its stated terms fit; its pricing table distinguishes free-tier product-improvement use from paid-tier handling. Verify actual organizational retention settings, Groq data controls and fal CDN/access policy. AI coding credentials/ChatGPT Plus and runtime app credentials are separate.
- Protect secrets in backend environment, no plaintext in Git or Vue. Short-lived URLs, ownership checks, safe filenames, decoded-media limits, webhook verification/polling, timeouts, max retries, cost guardrails, idempotency and per-tenant quotas. Keep raw media private; public pages use approved exports only.
- Quality benchmark: use 12 licensed samples covering track-only cover, Romanian and English voice-note, rap, soft vocal, instrumental, early demo, portrait footage, wide landscape music video, shaky phone clip, different frame rates, long title and missing assets. Compare Gemini local-keyframe vs short-video input, Groq Turbo vs full/Whisper and local/manual fallback, optionally OpusClip/Vizard on the same authorized videos. Score actual hook relevance (blind artist preference), timestamp error vs human cues, word accuracy, cropped-subject errors, latency p50/p95, cost and editable-export fidelity. Target no unapproved lyrics, no protected-pixel drift, no unsupported media claims; set quality thresholds after baseline.
- Acceptance: publication triggers two playable drafts automatically, first 3s different, shared body and A/B conditions verifiable, musical sync checked at marked lyric/shot, caption editable, real newly rendered MP4 playable outside app, unique links and variant-specific attribution, refresh preserves completed job; repeated publish or render reuses the same job. Failed render retains prior export. Same artist/project authorization and source rights. Final VIP checkout succeeds exactly once for the last available place, with net/gross clearly distinguished.

## 10. Two-developer 24-hour execution

| Hours | Backend (media/AI/API) | Frontend (Vue/UI) |
| --- | --- | --- |
| 0–2 | Agree timeline/job schema; validate FFmpeg and assets; PostgreSQL/local storage setup | Fixture timeline and screens, media inputs, demo navigation |
| 2–6 | Ingest, cues, scene detector, two deterministic recipes and local rendering | Waveform and shot selection, protected cover preview, publish and playable variant cards |
| 6–10 | Groq adapter and Gemini schema planner; offline fallback; variant cache | Timeline opening/caption changes, mute, safe areas and job status |
| 10–16 | Immutable approved release, real 1080p export, attributed links and job recovery | Edit-to-export walkthrough, Hub/site preview, variant-linked ticket flow |
| 16–20 | Ticket transaction safeguards, metrics and promotion endpoints, cost caps | A/B diagnostic panel, one merch/playlist view, public mobile checkout |
| 20–24 | Validate local/cloud failure paths, reset disposable data, test repeat/last-ticket behavior | Rehearse 3-minute pitch, validate browser playback and mobile cropping, freeze demo |

Protect real two-variant generation, one live export and the clip-to-ticket journey. Add the older third creative and richer AI workflows after these pass. This schedule is proposed, not implementation status or a statement about what competition rules allow. The existing code is still a scaffold.

## References (official, checked 12 December 2026)

1. [Groq speech-to-text, models, pricing and timestamps](https://console.groq.com/docs/speech-to-text) · [Groq data controls](https://console.groq.com/docs/your-data)
2. [Gemini API pricing](https://ai.google.dev/gemini-api/docs/pricing/) · [video understanding and tokenization](https://ai.google.dev/gemini-api/docs/video-understanding) · [structured output](https://ai.google.dev/gemini-api/docs/structured-output)
3. [OpenAI Whisper pricing](https://developers.openai.com/api/docs/models/whisper-1) · [faster-whisper](https://github.com/SYSTRAN/faster-whisper) · [WhisperX](https://github.com/m-bain/whisperX) · [librosa beat tracking](https://librosa.org/doc/main/api/generated/librosa.beat.beat_track.html)
4. [FFmpeg filters (loudnorm, crop, select, subtitles, sidechaincompress)](https://ffmpeg.org/ffmpeg-filters.html) · [PySceneDetect adaptive detector](https://github.com/Breakthrough/PySceneDetect/blob/main/website/pages/api.md)
5. [Shotstack pricing](https://shotstack.io/pricing/) · [Edit API](https://shotstack.io/product/video-editing-api/) · [Creatomate RenderScript](https://creatomate.com/docs/api/render-script/json-structure) · [credit formula](https://creatomate.com/docs/account/how-are-credits-calculated)
6. [OpusClip API](https://www.opus.pro/api) · [ClipAnything product capability](https://www.opus.pro/tools/programmatic-video) · [Vizard API pricing](https://docs.vizard.ai/docs/pricing)
7. [fal Kling 4.0 model](https://fal.ai/models/kling/v4/image-to-video) · [pricing comparison](https://fal.ai/learn/devs/kling-4-0-vs-kling-3-0)
8. [TikTok Direct Post and audit](https://developers.tiktok.com/docs/en/content-posting-api-get-started) · [TikTok content sharing guidelines](https://developers.tiktok.com/docs/en/content-sharing-guidelines)
