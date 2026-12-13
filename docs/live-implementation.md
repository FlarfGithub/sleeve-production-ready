# Live workspace implementation

## Supported flows

- [Album Engine](album-engine.md) supports verified web sessions at `/workspace/albums`. Importing an approved track and cover into an owned release is explicit. The editor in `/workspace` applies layout, palette, zoom and cue to local A/B renders.
- `/workspace/artist` manages the dedicated public artist page. `/artists/{token}` only links public releases and published events. An artist site is separate from a single Hub publication and from simulated distribution.

- **Demo distribution** is deliberately local and simulated. A release begins as a draft. In `/workspace`, Studio accepts private, rights-approved audio and cover artwork; `/workspace/distribution` requires a selected, explicitly approved cover and one approved mastering candidate per original audio track. The artist chooses among the [40 supported mock destinations](../contracts/platforms.json). Submission records an immutable numbered package, per-store states and history in SQLite. Spotify starts *Scheduled (demo)* and Apple Music starts *Needs correction (demo)* when selected. The artist can advance states or resubmit corrections for one store, keeping the others' receipts intact. No distributor API, external delivery, credentials or real platform identifier is involved.
- Studio compares a level-matched reference with two real FFmpeg WAV mastering presets (warm and clear) at −14 LUFS and −1 dBTP; approval is explicit and private. This is automatic signal processing, not a guarantee of professional mastering quality. Approved 24-bit WAVs can feed the Jackpot A/B preview renders. The Hub and public artist site remain separate from simulated distribution; the latter does not publish raw audio, invent streaming metrics or generate external streaming URLs.
- [Jackpot Studio](jackpot-studio.md) offers three local starting points, an editable timeline and a scoped chat. The artist reviews a private revision and exports a selected 15-second MP4 or a controlled set of openings with a common body and soundtrack. The workspace includes posters, captions and variant-specific Hub links.
- Hub publishes one explicitly approved completed preview via a random share token. An artist can optionally publish direct Spotify, Apple Music and YouTube Music URLs alongside the video. Only canonical HTTPS media URLs on the three fixed platform hosts are accepted. The server does not fetch these URLs, validate the release on the provider, or use any distribution API. Changing the preview or streaming links or unpublishing revokes old public URLs and campaign links. The public page exposes the artist, release title, type and preview URL, never the source master or private export key. An already downloaded copy cannot be revoked.
- Campaign links are bound to an owner-scoped release, completed variant and specific publication. Analytics count GET requests (including repeats and bots), with no raw IP, user agent or referrer stored in the campaign event record. HEAD requests are not counted. Old link records remain in the database; production retention and log redaction are still required.
- [Sleeve Tickets](tickets.md) connects the public globe to free admission and tiered shows. A Sleeve artist profile is required to organise events. Simulated reservations support cost thresholds, deadlines, individual QR passes and first check-in timestamps.
- A fan arriving from an event page can sign in or register, verify email, and return to that event. A strictly validated same-origin event path is stored in the session; arbitrary return URLs are rejected.

## Demo distribution API

- `POST /api/v1/releases` creates a draft. `GET /api/v1/releases/{releaseId}/mastering` lists processing runs, candidates and approvals. `POST /mastering` queues three local WAV renders for an original mix or reuses the imported [Album Engine](album-engine.md) automatic candidate. `POST /mastering/approve` records the selected warm, clear or automatic version for each track.
- `POST /api/v1/releases/{releaseId}/distribution` requires a cover asset, explicit approval and selected `platforms[]`, and rejects incomplete mastering. A successful response contains the same receipt returned by `GET /distribution`, with `revisions[]` and `events[]`.
- `POST /distribution/{platform}/advance`, `/correction` and `/resubmit` update only that destination and record each transition. Resubmission creates a new immutable package revision. `distribution.status` aggregates the states as `draft`, `queued`, `needs_correction` or `distributed`; `demo_distributed_at` is set once all selected destinations are live. All routes require authentication, email verification, CSRF and release ownership.
- `GET /api/v1/releases` includes per-platform simulation status and revision. Public Hub publishing and optional artist-supplied streaming URLs remain separate.

## Run locally

From the repository root, install project dependencies, run `php artisan migrate` on the existing database and `pnpm build:inertia`, then start the Laravel server. For asynchronous mastering (three full length WAV files) run `php artisan queue:work --timeout=2400` in a separate terminal; configure the queue `retry_after` above the worker timeout. FFmpeg and ffprobe must be available. The application uses the existing session and CSRF middleware. Do not reset existing live data or regenerate `APP_KEY`.

The local bypass `HCAPTCHA_ALLOW_LOCAL_BYPASS=true` applies only when `APP_ENV=local` and no hCaptcha secret is configured. This is for development only. The default example mail driver logs messages locally. A real verification email requires a mail transport, a valid sender, and an externally reachable configured `APP_URL`.

## Production deployment checklist

- Configure `APP_ENV=production`, `APP_DEBUG=false`, a unique protected `APP_KEY`, HTTPS `APP_URL`, secure host-only session cookies (`SESSION_SECURE_COOKIE=true`), database sessions and a persistent shared cache such as Redis. Configure trusted proxies explicitly for the deployment. Set up TLS at the edge and enforce HTTPS.
- Configure real `HCAPTCHA_SITE_KEY` and `HCAPTCHA_SECRET`, disable local bypass, configure SMTP or a supported transactional mail provider and verify sender/domain DNS. Test registration, verification, reset, delivery failures and MFA enrollment/recovery using production-like configuration. Protect credentials and never use the local mail log in production.
- Deploy web and render workers with private shared media storage, quotas, resource limits, access logging that redacts reset links and public tokens, backups and restore drills. Set `queue retry_after` longer than the worker timeout. Durable object storage integration is still needed before distributed deployment.
- Application responses set `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` and no-store for sensitive routes. HSTS is sent when production sees a secure request. Configure proxy/CDN behavior so that neither private nor revocable public content is cached. An enforced Content Security Policy requires browser testing of Vite/Vue and hCaptcha's documented script, frame, style and connect origins. Do not copy a blanket allowlist into production without verification.
- Verify capacity and render concurrency on SQLite under load. Run dependency and infrastructure scanning, security review, authorization testing and browser accessibility testing before launch. The local automated suite validates SQLite behavior, not a penetration test or production certification.
- Define privacy notice, retention and deletion policies for account data, reservation references, campaign records and infrastructure logs. Add abuse detection and operational monitoring before making public endpoints widely available.

## References used for this implementation

- [OWASP Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html) — default deny, authorization per request and resource-level checks.
- [OWASP Secure HTTP Headers](https://cheatsheetseries.owasp.org/cheatsheets/HTTP_Headers_Cheat_Sheet.html) — response headers and cache policy.
- [Laravel 13 rate limiting](https://laravel.com/php/docs/13.x/rate-limiting) and [database transactions](https://laravel.com/php/docs/13.x/database) — throttling and transactional writes.
- [hCaptcha developer guide](https://docs.hcaptcha.com/) — server-side verification, site/secret configuration and CSP requirements.
- [OWASP Unvalidated Redirects and Forwards](https://cheatsheetseries.owasp.org/cheatsheets/Unvalidated_Redirects_and_Forwards_Cheat_Sheet.html) — explicit external URL allowlist.
- [Amuse Promote](https://support.amuse.io/en/articles/767481-promote) — share-link and artist-page product inspiration; no Amuse API integration or affiliation is implied.
