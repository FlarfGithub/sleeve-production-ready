# Development and integration

## One repository, two independent development flows

**flarf (flarf0039) administers the `main` branch** and owns all application UI and UX.

| Developer | Role | Ownership |
| --- | --- | --- |
| flarf (flarf0039) | Lead Frontend Developer & UI/UX | `main`, `frontend/`, all five Vue views, media previews, design system and Inertia adapter |
| flofy | Backend Developer | `backend/`, API, database, business rules, media workers and infrastructure including `compose.yaml` |
| flarf + flofy | Shared development | `contracts/`, [demo fixture](../contracts/demo.json), integration and end-to-end checks |

Each developer clones the entire repository and installs only their own dependencies. Use separate feature branches, agree shared contract changes first and merge via the independent frontend/backend CI checks. The frontend mock and API use the same `Store` interface in `frontend/src/data.ts`.

## Frontend — standalone demo

Node 24 and pnpm 12 (tested versions).

```sh
cd frontend
pnpm install --frozen-lockfile
pnpm dev
```

Open [localhost:5173](http://localhost:5173). No PHP, Docker, database or API is required. The fixture-backed state is in memory. Reload or select **Resetează demo** to reset. Included sample audio and fonts work offline after installation.

```sh
pnpm test
pnpm build
pnpm preview
```

The static build lives in `frontend/dist/` and can be served independently.

### Frontend smoke test

| URL fragment | Check |
| --- | --- |
| `#overview` | Use the desktop rail or the mobile menu. Start the player and verify that it pauses on navigation. |
| `#studio` | Try dropping audio, switching Original / Mastered, editing a cover and toggling a destination. Publish the demo. |
| `#jackpot` | Select B, edit the opening, generate a simulated preview and check the JSON export. Follow the artist button. |
| `#hub` and `#artist` | Check workspace and standalone fan layouts. Submit the same fictional email and city twice. The count should increase only once. |
| `#tickets` | From a fresh fixture, reserve the last VIP place. Expect €1,000 gross, €50 fees, €950 net, −€50 after the venue budget, confirmed status and disabled VIP checkout. |

The Studio draft, selected media and Jackpot edits are browser-only. No upload is sent to Laravel. The public layout is a preview in the same app. Reloading discards local edits. When testing with Laravel, the publication flag, city requests and reservations persist. For a reservation made through the variant B button, check that `tickets.source_video_id` matches the B identifier from the API.

The 9:16 preview uses the track for timing, with a different three-second opening per variant. Demo analytics stay fixed during editing. Export creates a JSON plan, without rendering a video. The streaming buttons search for the artist and track. No purchase, distribution, mastering service or AI provider is invoked.

## Backend — standalone API

The setup script is for a new environment only. It generates a new application key. For existing installations use the [upgrade instructions](../QUICK_START.md).

PHP 8.3+ (CI uses 8.5), Composer 2 and PDO SQLite for local tests; PDO pgsql, FFmpeg/ffprobe and Docker Compose for the integration stack.

```sh
cd backend
composer setup
composer test
php artisan serve
```

Open [the demo API](http://127.0.0.1:8000/api/demo). No Node or Vue build is required. Setup seeds a local SQLite database. For later updates use `composer install` and `php artisan migrate`.

| Method | Route | Example body |
| --- | --- | --- |
| GET | `/api/demo` | — |
| POST | `/api/demo/publish` | `{}` |
| POST | `/api/demo/demands` | `{"city":"Iași","email":"fan@example.test"}` |
| POST | `/api/demo/reservations` | `{"tierId":3,"sourceVideoId":1}` |

Successful calls return the full current demo state. Read IDs from GET; `sourceVideoId` is optional. Invalid input returns 422; sold-out tiers return 409.

```sh
curl -H 'Accept: application/json' --json '{"tierId":3,"sourceVideoId":1}' http://127.0.0.1:8000/api/demo/reservations
```

## Integration — master-plan stack

1. Start Laravel. To connect a second laptop on a trusted LAN use `php artisan serve --host=0.0.0.0` on the backend laptop.
2. In `frontend/`, run `pnpm dev:api` or `SLEEVE_API=http://IP_LAPTOP_BACKEND:8000 pnpm dev:api`. Vite proxies `/api`; API failures remain visible.
3. For the integrated Laravel + Inertia app run `pnpm build:inertia` in `frontend/` on the backend laptop, then open [localhost:8000](http://127.0.0.1:8000). Rebuild after frontend changes.

For PostgreSQL 17, run `docker compose up -d` from the root. Configure `backend/.env` with these local development values, then run `php artisan migrate --seed` in `backend/`.

Set `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432` and the database name, username and password for your local PostgreSQL instance. Leave `FILESYSTEM_DISK=local`. See [integration checks](integrations.md) for optional Mailpit, hCaptcha and mock AI.

The current verified media ingest/render/export path explicitly uses the private local disk, so setting `FILESYSTEM_DISK=s3` alone does not move it to MinIO. Run `php artisan queue:work --timeout=600` for asynchronous media jobs and provision a shared private volume for web and worker processes. Keep AI credentials in local backend environment settings and out of Git. Moving Sleeve A/B rendering is implemented with FFmpeg; other recipes and authorized provider integrations remain in progress.


## Reset and limits

The local fixtures are scoped to the seeded Mira Vale artist. Use fictional data. Never reset an existing database. The [artist workspace](live-implementation.md) uses authenticated, email-verified routes.
