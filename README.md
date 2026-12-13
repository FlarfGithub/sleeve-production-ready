# Sleeve Studio & Tickets

[Roadmap](docs/roadmap.md) · [Research and implementation decisions](docs/github-research.md)

## Workspace and local demo routes

- `/` opens the public site. `/workspace` uses session authentication (`/api/auth`) and the verified artist's `/api/v1/releases` endpoints.
- In local/testing, `/demo` opens Studio, `/jackpot-demo` uses `/api/demo/v1` for the seeded demo release only, and `/album-demo` uses IndexedDB or the private `/api/v1/albums` API. The token client uses `/api/token/auth`.
- After updating an existing installation, run `php artisan migrate` in `backend/` and rebuild with `pnpm --dir frontend build:inertia` from the repository root.

[Quick start](QUICK_START.md) · [Feature status and integrations](docs/integrations.md) · [Workspace behavior](docs/live-implementation.md)

Artists can prepare a release, render two real vertical clips, publish a selected preview and offer free event reservations. Album editing is independent of releases. Distribution is simulated. Paid tickets, automated posting, merch fulfillment and playlist pitching are not live services.

## Hackstage focus

**Tools for Artists & Talents** · [Jackpot: automated UGC-style content for artists](https://hackstage.ai/). Lead with the real release-to-video-to-fan journey. The [official rules](https://hackstage.ai/rules) weight impact 30%, functionality 25%, originality 20%, applicability 15% and presentation 10%. Prove the automatic clips, a real edited export and an attributed fan action before polishing secondary modules. The official live pitch is up to four minutes; submission closes 13 December 2026 at 10:00 Bucharest time.

## Provider research

| Capability | Recommended provider | Access / official source |
| --- | --- | --- |
| Jackpot, shot analysis, hooks, promotion and playlist copy | Gemini 3.5 Flash-Lite | [API key](https://aistudio.google.com/apikey) · [pricing](https://ai.google.dev/gemini-api/docs/pricing) |
| Speech captions and timecodes | Groq Whisper Large V3 Turbo | [API key](https://console.groq.com/keys) · [STT docs](https://console.groq.com/docs/speech-to-text) |
| Album cover drafts and mask edits | fal FLUX Schnell + Pro Fill; Nano Banana 2.1 optional | [keys](https://fal.ai/docs/documentation/setting-up/authentication) · [Schnell](https://fal.ai/models/fal-ai/flux/schnell) · [Fill](https://fal.ai/models/fal-ai/flux-pro/v1/fill) |
| Mastering, real video, local fallback | Native FFmpeg + Laravel worker | [FFmpeg filters](https://ffmpeg.org/ffmpeg-filters.html) |
| Distribution (post-demo) | LabelGrid or Revelator | [LabelGrid API](https://api.labelgrid.com/docs/api) · [Revelator](https://api-docs.revelator.com/v2/en/getting-started/) |
| Posting, metrics (post-demo) | TikTok / Meta approved APIs | [TikTok](https://developers.tiktok.com/docs/en/content-posting-api-get-started) · [Meta](https://developers.facebook.com/docs/insights/overview) |
| Payments and merch (post-demo) | Stripe Connect / Printful | [Connect](https://docs.stripe.com/connect) · [Printful](https://developers.printful.com/docs/) |

The active AI gateway uses mock mode by default and optionally fal. The provider table is research, not a list of required services. Local rendering needs FFmpeg and FFprobe only. See [provider setup](docs/integrations.md).

## Development

Laravel + Inertia, Vue 3/TypeScript + Tailwind, SQLite, private local storage, FFmpeg and optional Mailpit. WaveSurfer powers audio playback. The connected Album Engine offers a Canvas cover editor with local presets, square PNG export and optional fal backgrounds. Saved designs retain editable layers; masked edits and revision history are planned; see the [album guide](docs/album-engine.md).

**flarf (flarf0039) administers the `main` branch.**

| Developer | Role | Ownership |
| --- | --- | --- |
| flarf (flarf0039) | Lead Frontend Developer & UI/UX | `main`, `frontend/`, the entire application frontend |
| flofy | Backend Developer | `backend/`, API, database, infrastructure |
| flarf + flofy | Shared development | `contracts/`, integration |

**Frontend only** (Node 24, pnpm 12):

    cd frontend && pnpm install --frozen-lockfile && pnpm dev

Open [localhost:5173](http://localhost:5173). No backend is needed. Tests: pnpm test. Static build: pnpm build.

**First-time backend setup only** (PHP 8.3+, Composer 2). For an existing environment follow [the upgrade steps](QUICK_START.md) instead:

    cd backend && composer setup && php artisan serve

Open [the demo API](http://127.0.0.1:8000/api/demo). The app uses SQLite and private local storage. See [Sleeve Tickets](docs/tickets.md) for the artist dashboard, map and simulated VIP booking.

**Together:** run pnpm dev:api in the frontend or pnpm build:inertia for the integrated Laravel app. See [development setup](docs/development.md) for Docker, environment and LAN instructions.

## Fixture walkthrough (`/demo`, not `/workspace`)

The five views share one demo release. Start on **Overview**, listen to the sample and follow the release into **Release Studio**. Drop in local audio, compare playback levels, edit a cover and choose distribution settings. **Publică în demo** opens **Jackpot AI**. Pick a visual, compare A/B openings, change the text and play the 9:16 preview. Use **Vezi pagina artistei** to open **Artist Hub** with the selected variant. Request a city or reserve a ticket, then check funding and net proceeds in **Sleeve Tickets**.

Only publication status, city requests and reservations go through the demo store. Laravel can save the source variant on a reservation. The standalone mock resets on reload. Files, artwork edits, metadata, destinations and hooks stay in the current tab. Mastering changes playback volume only. Clip generation, metrics, distribution, merchandise and checkout are simulations. Export saves a JSON plan. Streaming links open searches. The public view is a local preview.

## Design references

[Sleeve’s theme](frontend/src/style.css) combines Manrope, Lucide, Tailwind CSS v4 and Vue components. [Amuse](https://www.amuse.io/) informed the focus on artists, prominent typography and release artwork. The project uses a distinct blue palette and [original demo visuals](docs/demo-visuals.md).

Free resources recommended on the Hackstage.ai Discord informed these choices.

| Resource | Use in Sleeve |
| --- | --- |
| [shadcn-vue](https://www.shadcn-vue.com/) | Vue components for forms, navigation, dialogs, tables and loading states |
| [Watermelon UI](https://ui.watermelon.sh/) | Dashboard layout and compact activity cards |
| [21st.dev](https://21st.dev/) | Media selection and file upload interactions |
| [Magic UI](https://magicui.design/) | Subtle feedback for progress and playback |
| [Refero Styles](https://styles.refero.design/) | Typography, spacing and color hierarchy |
| [Componentry](https://www.componentry.fun/docs) | Hover feedback on interactive artwork |
| [Skiper UI](https://skiper-ui.com/) | Motion references for the record and shortcuts |
| [FreeMockup.video](https://www.freemockup.video/) | Framing reference for vertical previews and demo presentation |

React examples served as visual references. The implementation uses Vue 3 and TypeScript. No paid resources or hosted mockup services are required.

## Product and engineering

The [production plan and gap register](docs/production-plan.md) tracks the work from the current workspace to a production pilot.

| Document | Purpose |
| --- | --- |
| [Hackstage strategy](docs/hackstage.md) | Official rubric, public jury, demo script, sprint gates and compliance |
| [Providers](docs/providers.md) | Model IDs, access, endpoints, budget, external approvals and fallbacks |
| [Product scope](docs/product.md) | Master plan, features, boundaries, priorities and acceptance |
| [Cover AI](docs/cover-ai.md) | API selection, protected layers, costs and implementation |
| [Jackpot Engine](docs/jackpot-engine.md) | AI analysis, timeline recipes, rendering, A/B attribution and delivery plan |
| [Shared demo fixture](contracts/demo.json) | Current frontend/backend agreement |

### Accounts

Set `HCAPTCHA_SITE_KEY` and `HCAPTCHA_SECRET` in the backend environment, use a [development hostname accepted by hCaptcha](https://docs.hcaptcha.com/#local-development), and match `APP_URL` and `FRONTEND_URL` to your deployment. Missing credentials intentionally return HTTP 503. Use a real mail transport for delivery; `log` is for local inspection only. Never commit keys or use test credentials in production. The [album demo](docs/album-engine.md) works in browser-local mode without an account.

### Local media demo

On an **existing checkout** use `php artisan migrate` in `backend/` (do not regenerate the application key). Install FFmpeg and FFprobe. For large local uploads run `composer dev:media` in `backend/` and open http://127.0.0.1:8010. Set `APP_URL` to the matching origin when generating links in background jobs. Run `php artisan queue:work --timeout=600` separately for asynchronous jobs. For the integrated account UI run `pnpm build:inertia` from `frontend/`.

- `/album-demo`: multi-track albums and cover management via authenticated `/api/v1/albums`.
- `/jackpot-demo`: render clips with the local Laravel worker. The Vue Jackpot tab still uses the shared demo fixture.
- `POST /api/demo/v1/campaign/links` takes `project_id`, `variant_id` and `destination_type` (`release_hub`, `ticket_page` or `artist_site`). Open the returned `/r/{opaqueId}` link. Only a successful reservation on the fan page counts as a conversion. `/api/r/{opaqueId}` remains compatible.

Keep these demos local. Distribution and payments are simulated. Verify provider configuration, user permissions and media rights before any deployment.

The demo API is unauthenticated. Keep it on a trusted local network and use fictional data. Follow the official build window and media rights requirements. Disclose AI assistance and actual dependencies at submission.
