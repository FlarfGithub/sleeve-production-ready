# Sleeve — provider decisions and integration checklist

> Product and provider research, not a list of released features. Model names, costs and proposed routes are not runtime configuration. See the [current feature and integration guide](../docs/integrations.md) and [setup](../QUICK_START.md).

Reviewed 12 December 2026 against the linked official documentation. The recommendations are concrete; no credentials have been provisioned, paid API calls made, onboarding contracts signed or provider SLA/quality independently validated. Model IDs, quota and rates may change. USD prices exclude tax, data transfer, storage and retries.

## Start here — only three external keys for the Hackstage AI pipeline

| Feature | Use | Get access / official docs | Pricing / fallback |
| --- | --- | --- | --- |
| Creative director, video/shot understanding, hook selection, natural-language edit, growth and pitch copy | Google Gemini 3.5 Flash-Lite, `gemini-3.5-flash-lite` | [Google AI Studio API keys](https://aistudio.google.com/apikey), [pricing](https://ai.google.dev/gemini-api/docs/pricing), [video understanding](https://ai.google.dev/gemini-api/docs/video-understanding), [structured output](https://ai.google.dev/gemini-api/docs/structured-output) | $0.30/M input, $2.50/M output including thinking. Use paid tier with authorized media; offline recipe rules and sample analysis. |
| Voice-note transcription and caption word times | Groq `whisper-large-v3-turbo` | [Keys](https://console.groq.com/keys), [quickstart](https://console.groq.com/docs/quickstart), [STT](https://console.groq.com/docs/speech-to-text) | $0.04/audio hour; minimum billed 10 seconds/request. Fallback: Groq `whisper-large-v3` $0.111/h, faster-whisper local or artist-provided timestamps. |
| Cover concepts and background inpainting | fal FLUX.1 Schnell and FLUX.1 Pro Fill | [Key setup](https://fal.ai/docs/documentation/setting-up/authentication), [Schnell](https://fal.ai/models/fal-ai/flux/schnell/api), [Fill](https://fal.ai/models/fal-ai/flux-pro/v1/fill/api), [queue](https://fal.ai/docs/documentation/model-apis/inference/queue) | $0.003/MP draft, $0.05/MP Fill rounded up; optional [Nano Banana 2.1 Edit](https://fal.ai/models/google/nano-banana-2.1/edit) ~ $0.044 example 1K edit. Offline layered templates. |
| Master, media ingest, cut detection, audio mixing, captions, vertical video and thumbnail export | FFmpeg/ffprobe (native), Laravel workers, WaveSurfer.js, vue-konva planned | [FFmpeg filters](https://ffmpeg.org/ffmpeg-filters.html), [WaveSurfer](https://wavesurfer.xyz/), [Konva](https://konvajs.org/docs/vue/index.html), [Laravel queues](https://laravel.com/docs/13.x/queues) | No external inference fee. Two synthetic 15s 1080p clips rendered locally in 3.76/3.77s; real footage still needs testing. |

Use one Gemini key for both creative editing and marketing copy. Do not buy separate agent subscriptions or provider plans for features that deterministic local code handles. AI coding subscriptions are independent of product runtime inference. No provider should ever directly modify a protected source, invent actual artist lyrics, fabricate campaign performance or publish without authorization.

### Credential mapping (backend only, proposed)

    GEMINI_API_KEY=
    GEMINI_MODEL=gemini-3.5-flash-lite
    GROQ_API_KEY=
    GROQ_STT_MODEL=whisper-large-v3-turbo
    FAL_KEY=
    FAL_DRAFT_MODEL=fal-ai/flux/schnell
    FAL_INPAINT_MODEL=fal-ai/flux-pro/v1/fill
    SLEEVE_AI_MODE=mock
    SLEEVE_JACKPOT_AI_BUDGET_USD=0.10
    SLEEVE_COVER_AI_BUDGET_USD=0.50

Names are a proposed contract for the Laravel implementation, not currently wired environment variables. Keep them in backend/.env or a secret manager, never in Vue or shared fixtures. Retain the current mock workflow. A developer with authorization to spend may select live mode only after checking credentials, budget, regional availability and media rights. Use one low-cost canary per provider on a synthetic test asset before enabling them in the demo; record HTTP status, returned model, elapsed time, cost/usage, output validity and fallback result. Do not put keys in URLs or screenshots.

### HTTP integration reference

- Gemini: POST the GenerateContent method for the selected model at the [Gemini API REST reference](https://ai.google.dev/api/generate-content); header x-goog-api-key; JSON response schema for candidate shot IDs, hook, evidence and editor operation. Validate every timecode/asset ID server-side. For larger approved media use the documented [Files API](https://ai.google.dev/gemini-api/docs/files) and remove uploaded provider files according to the agreed retention policy.
- Groq: POST https://api.groq.com/openai/v1/audio/transcriptions; Authorization Bearer; multipart file, model, response_format=verbose_json, timestamp_granularities[]=word and timestamp_granularities[]=segment. Do not transcribe entire mixed songs as a substitute for artist-approved sung lyrics; request speech snippets and marked song cues.
- fal: POST https://queue.fal.run/fal-ai/flux/schnell with JSON prompt, square image_size and num_images (small batch); Fill POST https://queue.fal.run/fal-ai/flux-pro/v1/fill with authorized image/mask URLs and prompt; Authorization: Key. Follow the returned status/result URLs, validate their origin and output, preserve the original and restore protected pixels locally. Schnell accepts image_size (square or explicit width/height). Fill derives dimensions from image_url and mask_url, which must match exactly; use output_format=png and verify actual billed dimensions. Do not send an unsupported image_size field to Fill.
- Queue and object storage: Laravel HTTP client with timeout, retry only on retryable failures, provider job IDs, rate limits, per-release cost caps and private local storage objects. Provider callbacks/status URLs are allowlisted. Never expose private storage paths or assume an external API can access localhost.

Detailed contracts, recipe registry and engineering validation are in [Jackpot](jackpot-engine.md) and [Cover AI](cover-ai.md).

## Full ecosystem integration matrix

| Product area | Hackstage choice | Production provider or path | Access/cost constraints |
| --- | --- | --- | --- |
| Audio mastering | Native two-pass loudness measurement/preview with deterministic presets | FFmpeg, later specialist DSP or mastering vendor benchmark | No API fee. Normalization is not equivalent to professional mastering; preserve original and measured values. |
| Album art | fal + protected local compositor | Same providers behind adapter; premium alternative GPT Image or Nano Banana on selected requests | Cost per image/MP/tokens; test references, lock integrity and commercial terms. |
| Jackpot | Gemini + Groq + local FFmpeg | Same portable timeline; optional [Shotstack](https://shotstack.io/pricing/) $0.20/min PAYG; [Creatomate](https://creatomate.com/docs/api/render-script/json-structure) alternative | No cloud rendering key needed for MVP. Full video generation is optional and expensive relative to editing real assets. |
| Release distribution | Local mock receipt, immutable release manifest, per-store simulated status | [LabelGrid Engine API](https://labelgrid.com/features/music-distribution-api/) ([docs](https://api.labelgrid.com/docs/api), [pricing](https://labelgrid.com/pricing/)); [Revelator API](https://api-docs.revelator.com/v2/en/getting-started/) alternative | LabelGrid Starter API advertised $1,668/year billed yearly in advance on 2-year commitment; sandbox included. Revelator requires partner onboarding and commercial quote. No direct delivery via public Spotify Web API or MusicKit. Verify licensing/rights, metadata review, KYC, royalties and onboarding. |
| Streaming / playlist pitching | Artist-provided destination links, pitch drafts and fictional curator directory | [Spotify for Artists](https://artists.spotify.com/playlisting) for manual editorial pitch before release; [Apple Music for Artists](https://artists.apple.com/release); independent curator outreach with artist approval | Spotify delivers through a distributor; official pitch is handled in the artist tool. No guaranteed placement, automated submissions, scraped curator database or fake streams. |
| Social and marketing | Manual export of MP4/caption/tagged link, local events, optional manually supplied platform statistics; Gemini generates copy | [TikTok Content Posting API](https://developers.tiktok.com/docs/en/content-posting-api-get-started), [Display API](https://developers.tiktok.com/docs/en/display-api-overview), [Meta Insights](https://developers.facebook.com/docs/insights/overview) and approved professional-account integrations | OAuth, scope/permissions, app review; unaudited TikTok direct posts are private. Public Display API video counts do not supply a 3s/chorus retention curve. Never infer watch-time from views. |
| Paid ads | A/B creative and simulated spend, same audience/budget/body and CTA | Official TikTok/Meta advertising accounts and approved ad API integration after review | Ad spend and platform restrictions are real; no launch/spend during hackathon. Test must have actual comparable metrics before claiming uplift. |
| Artist hub / web | Vue + Laravel public published projection; QR/tagged internal links; CSS templates | Managed app host + CDN/object storage chosen when traffic/regions known | No SaaS website builder needed. Tenant isolation, access controls, and independent public approved asset routes. |
| Merch | Local editable shirt/poster mockup with price and concert pickup; no real orders | [Printful API](https://developers.printful.com/docs/) mockups, catalog and fulfillment; local concert pickup can be artist-managed | Product, printing, shipping, tax and payment vary; never create orders by default. Keep print proof distinct from product preview. |
| Tickets / payouts | Local simulated reservations, QR demo pass, transaction, capacity and cost math | [Stripe Connect](https://stripe.com/connect), [availability](https://stripe.com/global), [Connect documentation](https://docs.stripe.com/connect), webhook-backed PaymentIntent/Checkout and marketplace payouts | Romania supported by Stripe; exact Connect capabilities, underwriting/KYC, refunds, settlement timing, VAT and event-cancellation obligations require confirmation. Do not call a long authorization an escrow or take real money in demo. |
| Notifications | Local event/email log and in-app QR; no unsolicited messages | [Resend Laravel](https://resend.com/laravel), [pricing](https://resend.com/pricing) | Verified sending domain, consent/unsubscribe where applicable; current plan limits apply. |
| Storage / database / media | PostgreSQL 17 + local filesystem storage, native workers, SQLite fallback | Cloud storage and managed Postgres once validated | Budget infra/egress/backups. Pin licensed components and replace local demo credentials in production. |

## Budget and procurement

- Estimated per release (illustrative workload): Jackpot ~$0.013 + cover ~$0.109 = ~$0.122 in external AI inference. This excludes final high-res edits, retries, traffic, storage, ad spend, commercial distribution, payments and operational cost. Actual bill depends on token and per-request rounding. A third 15s Shotstack clip in a three-clip cloud campaign brings total rendering to ~$0.15; use local rendering by default.
- Immediately needed: Gemini, Groq and fal access only. A conservative engineering budget of $5–10 total available credit across the three (subject to vendor minimum deposits) covers many small test requests, but is not a guaranteed spend or an instruction to subscribe. Set caps and stop after failed paid calls until the cause is understood. No sign-ups or payments were performed.
- Deferred procurement: distribution partner contract, payment onboarding, social platform app approvals, merch fulfillment and notification provider. These are identified pathways, not confirmed accounts. Price comparison and commercial rights need real quotes before production.
- Verify rights, data retention and processing regions before sending any external media. For the hackathon use only permitted assets and data; use synthetic/fictitious examples for provider canaries. Keep provenance and AI labels. See the [event compliance checklist](hackstage.md).
