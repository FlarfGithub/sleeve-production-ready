# Sleeve — product and implementation scope

> Product and provider research, not a list of released features. Model names, costs and proposed routes are not runtime configuration. See the [current feature and integration guide](../docs/integrations.md) and [setup](../QUICK_START.md).

The current Hackstage master plan (Laravel, Inertia, Vue 3, SQLite, local storage, FFmpeg) governs the build. The earlier Studio plan supplies product detail where compatible. Both apps share the artist identity and approved release; they have distinct workflows for artists and fans.

## Product map

| App | Workspace | Required product experience |
| --- | --- | --- |
| Studio | Release & Cover | Upload tracks, compare original and automatic master at matched loudness, approve and export audio. Upload finished cover unchanged or create one with coded templates, blank canvas, prompts, references, editable typography and AI-assisted background changes. Protect the face, logo and other artist-locked layers. Support singles, EPs and albums, credits, dates, destinations, package validation and per-store distribution status. |
| Studio | Jackpot & Promotion | Turn the approved song, cover, lyrics, artist voice notes, early recordings, music video and selected phone/BTS footage into editable TikToks, Reels and ads. Produce two playable vertical variants with different openings (first 3 seconds), shared body/music/CTA, safe-area and muted previews, tagged links and an evidence-based A/B diagnosis. Support chat/timeline editing, real MP4 export, release-week social plans, marketing insights and personalized playlist pitches. |
| Studio | Artist Hub & Merch | Generate a responsive artist site from the approved release. Configure player, bio, streaming destinations, primary CTA, theme and section order. Support shirt front/back and poster designs, editable prices, print proof/resolution, mockups and concert pickup. Public visitors can request their city, listen, browse merch and discover shows. |
| Tickets | Event dashboard & buyer checkout | Artists review city demand, create confirmed or crowdfunded concerts, manage early bird/GA/VIP tiers, sale windows, sections, perks, capacity, deadlines, order limits and transparent costs/fees/payout. Buyers see all-in pricing, availability, event status and a reservation/pass. Proposed shows become confirmed when the configured funding target is reached. Link reservations to the originating Jackpot variant. |

## Master-plan stack and shared domain

- **Frontend:** Vue 3 + TypeScript + Tailwind, Vite, Inertia; WaveSurfer.js for audio and planned vue-konva for layered artwork/merch. A fixture-backed demo and Laravel API adapter use one shared contract. No server dependency for the standalone frontend.
- **Backend:** Laravel and Inertia, SQLite, private local media, FFmpeg/ffprobe and queue workers. Docker Compose is optional for email tests with Mailpit.
- **AI adapters:** text/hooks, audio transcription (e.g. Whisper), and mask-aware image editing. Provider credentials stay server-side; use local fixtures/cached results when offline. Protect source media and approved revisions; render candidates without replacing originals.
- **Domain records:** `artists`, `releases`, `tracks`, `cover_designs`, `website_configs`, `merch_products`, `jackpot_videos`, `playlist_pitches`, `show_demands`, `events`, `ticket_tiers`, `tickets`. Extend with versioned release manifests, delivery histories, editable render timelines/jobs, attributed campaign events and reservation idempotency as features mature. `contracts/demo.json` is the current shared prototype fixture, not the complete production schema.
- **Boundaries:** Studio owns release/media/campaign/site/merch workflows. Tickets owns event inventory, reservations and payouts. Artist and release identifiers, published assets, event availability and campaign attribution connect them. Private uploads, drafts, credentials and budgets must never leak into public routes. Keep validated public projections separate from private artist data as the API grows.

## Hackstage priorities

The [official rubric and jury-facing demo strategy](hackstage.md) govern competition priorities. Keep Jackpot and measurable fan action central (impact and functionality total 55%). Use the [provider integration decisions](providers.md) for runtime APIs, budget and production approvals.

| Priority | Demonstration milestone |
| --- | --- |
| P0 | Four screens (Studio, Jackpot, Hub, Tickets); matched-volume audio preview and direct/assisted cover routes; simulated publication; two playable 9:16 A/B clips with first-three-second variants and source-labeled diagnostics; one real post-edit FFmpeg export; mobile Hub and merch; last VIP reservation changes event state from Proposed to Confirmed and displays net payout. |
| P1 | Third distinct Reel from the older plan (voice memo to final master, behind-the-song or moving sleeve according to available assets); per-store distribution simulation/correction; music-video shot selection and commentary Reels; marketing plan, curator pitching, richer cover templates, site revision controls and merch print proof; ticket deadlines, shared perk capacity and safe retries. |
| Production | Real authorized distributor/store integrations, posting and ad platforms, curator submissions, payment/settlement, fulfillment, authentication/authorization, per-artist data isolation, observability and durable object storage. Validate financial and rights/compliance requirements before live use. |

Preserve the two-variant A/B demonstration from the current master; a third independent creative draft enriches the older plan without making it a blocker. A/B variants must keep music/body/CTA and campaign settings consistent. Show retention, visits and reservations as distinct measures, label simulated/imported metrics, and report insufficient data instead of asserting causality. For the seeded demo, prepared outputs can appear immediately; real live rendering is an acceptance goal, not a feature already completed.

### Ticket funding semantics

[Sleeve Tickets](tickets.md) applies the net contribution formula from pages 29 and 30. The local `/tickets/demo` example adds 110 RON after deductions to 900 RON in prior contributions against 1,000 RON in costs. The historical `/demo` fixture is a separate EUR scenario.

## Two-developer workflow and acceptance

| Developer | Owns | Independent acceptance |
| --- | --- | --- |
| Frontend | `frontend/` | Four screens open in mock mode offline; use representative data, playable local sample media, loading/error states and a responsive fan journey. Build a static preview with no Laravel/SQLite dependency. |
| Backend | `backend/`, `compose.yaml` | Validate API and persistence via HTTP/feature tests with no Vue build. Manage storage, media jobs, AI adapters, release revisions, attribution, event inventory and transactions. Use SQLite and local storage. |
| Shared | `contracts/` | Agree field names, IDs, money semantics, status transitions and errors before implementing changes. Extend fixture, frontend adapter and backend tests together. Never silently change a field's meaning. |

Integration checkpoint: approve both cover routes → publish demo release → show playable A/B clips → change an opening and export MP4 → follow a tagged link to the public Hub → request a city or reserve the final VIP place → verify attribution, capacity, fees, confirmed status and persistence after refresh. Test failed render recovery, repeated publish/reservation and concurrent checkout; frontend mock should match actual API behavior for completed features.

Use sample or licensed media. The PDF distinguishes preparation from the competition's permitted implementation window; verify the event's actual rules before treating any existing scaffold as eligible submission code.
