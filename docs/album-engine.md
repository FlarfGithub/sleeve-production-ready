# Album Engine

## Verified web workspace

Open `/workspace/albums` with a verified web session. `/api/workspace/albums` uses the same controller and actions as the Sanctum API below, but requires web authentication, verification and CSRF on mutations. Both use private account storage, not IndexedDB. The standalone editor still uses its own token client.

In `/workspace/albums`, drag the handle to a different track or use the arrow buttons to save the new order. An interrupted audio batch keeps the first unconfirmed file and the remaining files in memory. **Retry** resends whole files with their original upload IDs. Canceling the queue or leaving the page discards these pending files, not the tracks already saved. This is not a resumable byte stream. Use a new ID for every different file.

A date, a square cover, at least two available audio tracks and explicit consent are required for approval. `POST /{album}/distribution` records a local simulation for a ready album. Replaying it preserves the timestamp. Editing clears both approval and the simulated receipt. No platform receives media.

From a selected release in `/workspace`, choose **Import from Album Engine**. `POST /api/v1/releases/{releaseId}/album-track` accepts `album_id`, `track_id`, and `rights_consent`. It copies the approved track and cover into private release assets and returns `master_id` and `cover_id`. Both resources must belong to the current user. The master must be MP3 or WAV, at least 15 seconds and at most 100 MiB. FLAC is supported in the album only. Existing copies are reused. Deleting the album does not delete imported release assets. Nothing is rendered, published or distributed by this action.

## Artwork in the connected workspace

The cover studio now offers 100 modern genre templates (10 genres × 10 art directions), in addition to the four classic layouts. Templates can be filtered and searched; each is rendered offline and can be customized before PNG export. The AI art director combines the selected template, mood, artist concept, and color palette into an editable text brief locally. Sending that brief to fal still requires the existing explicit consent and live provider configuration. These template recommendations are deterministic, not a remote inference service. The production progress strip covers album details, artwork, audio, and private approval.

Each genre preset now selects a distinct font family and layout. The custom cover inspector supports a font picker, text alignment and scale, numeric positions and dimensions for title, artist and image, plus pointer and keyboard movement on the cover canvas (arrows: 1%, Shift+arrows: 5%). The preview and PNG use the same normalized positions. **Save template** retains up to 30 personal layouts in this browser's localStorage for reuse; these templates are browser-local and available to anyone using that browser profile, while **Save as album cover** persists the selected design in the album's private API record. Fonts use local/browser font stacks with fallback faces; appearance can vary by operating system. The shared Sleeve header offers a saved Light/Dark toggle, with the system preference as the initial default.

UX reference points: [Canva element positioning](https://www.canva.com/en_in/help/moving-elements/), [Canva template customization](https://www.canva.com/design-school/resources/using-and-customizing-templates/), and [Figma typography properties](https://help.figma.com/hc/en-us/articles/360039956634-Explore-text-properties). These are interaction references; the cover editor implements its own canvas renderer.

For an existing install, apply `php artisan migrate` from `backend/` before opening the editor. The new migration adds a nullable layout document without rewriting existing covers.

Save album details first. **Upload finished cover** stores the original JPG/PNG bytes and shows the full cover and a 64 px proof; approval is still a separate step. **Make it with Sleeve** gives three coded compositions and a blank canvas. Try another typography, move the title, change ink and grain, or adjust the image crop. An optional original logo is composited last, at a fixed placement and aspect ratio, independently of grain and typography. The editor flags a title that does not fit and low-resolution imagery. Download or explicitly save the 1600 × 1600 PNG. Saving replaces the private cover and resets readiness. Saving also records the versioned layout and original photo/logo bytes in private storage. Reopen **Make it with Sleeve** after refresh to resume the saved design. Unsaved edits are temporary; replacing the cover with a finished file discards the prior editable design.

The optional **AI background · fal** sends only the entered text brief after explicit consent. Set `SLEEVE_AI_MODE=fal`, include `fal` in `SLEEVE_AI_WORKSPACE_PROVIDERS`, and configure `FAL_KEY` server-side. The latest job ID is scoped to the album and owner, and can be checked for up to one hour. A result is a candidate: choose **Use background** and then **Save as album cover**. The browser must be able to load the fal image with CORS to draw it on an exportable canvas. If this fails or the provider is disabled, use a local image or the presets. In `mock`, no remote image is generated. Neither a photo nor a logo is sent to fal. References, masks and historical approved revisions are not part of this demo implementation.

## Standalone editor

`GET /album-demo` opens the standalone editor. It does not need Vue, Vite, a worker or an object store. **Ready** records a private approval, not a public release or a distribution job. Albums and their ordered tracks are separate from the public demo's ownerless releases and Jackpot assets.

## Try it locally

With Composer dependencies installed and a working Laravel app key, run from `backend/`:

```sh
DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= SESSION_DRIVER=array CACHE_STORE=array php -S 127.0.0.1:8097 -t public public/index.php
```

Open http://127.0.0.1:8097/album-demo on localhost or use HTTPS with your existing server. This command is for browser-local mode only; no migrations or account required.

1. Enter a title, artist and release date. Select **Create album**.
2. Choose a square JPG/PNG (300-5000 pixels, up to 10 MiB). Add two or more MP3, WAV or FLAC files. The picker accepts multiple files; each successful addition is saved independently.
3. Rename, reorder with the arrows, or remove tracks. Play a track to listen in sequence. Use **Save details** after editing album fields. The selector reopens saved albums.
4. Check the preview and running time. Confirm rights and select **Mark ready to publish**. Editing resets approval.

Local albums and files stay in IndexedDB in this browser profile on this origin, not in an account. Anyone sharing the profile can see them. Browser quota and codec support apply. Delete albums in the editor or clear site data. Switching modes does not copy albums.

## Live API

Sign in via the account menu at `/demo` on the same origin (`/api/token/auth`). The web workspace session alone does not populate the editor token. See [account setup](integrations.md).

Use a configured Laravel instance with the Sanctum token and album migrations applied to the intended environment. The editor's **Connect API** uses the existing same-origin Sleeve login (`auth_token`), never a user selector or demo identity. A client can instead use `Authorization: Bearer <Sanctum token>` and `Accept: application/json` directly. There is no anonymous album endpoint. Use HTTPS outside localhost.

`backend/routes/albums.php` is included from `routes/api.php`. All routes below are relative to `/api/v1/albums` and use `auth:sanctum`. JSON unless marked multipart. Owner and status are server-controlled. Unauthenticated requests return 401, missing or foreign resources 404, invalid inputs 422 with `errors`.

| Method | Path | Contract |
| --- | --- | --- |
| GET | `/` | Owner's summaries under `data`, most recently edited first |
| POST | `/` | `title`, `artist` (1-160 characters), optional `release_date` (`YYYY-MM-DD`); 201 |
| GET, PATCH, DELETE | `/{album}` | Preview, partial metadata update, or delete with files (204) |
| POST, GET | `/{album}/cover` | Multipart `cover` replaces artwork. Assisted saves add JSON `design` (schema version 1) and optional `photo`/`logo`. GET returns the private square export. |
| GET | `/{album}/cover/layers/{layer}` | Private original `photo` or `logo` from the current saved design. |
| POST | `/{album}/tracks` | Multipart `title`, `audio`, optional UUID `upload_id`. Appends one track (201). Replaying the same ID on the same album while the track exists returns the current album (200) without changing approval or track order. |
| PATCH, DELETE | `/{album}/tracks/{track}` | Rename with `title`, or delete and compact positions |
| PUT | `/{album}/tracks/order` | `{"track_ids":[3,1,2]}`: every current integer track ID exactly once |
| GET | `/{album}/tracks/{track}/audio` | Private audio, supports byte ranges |
| GET | `/{album}/preview` | Fresh ordered preview and validation issues |
| POST | `/{album}/ready` | `{"rights_consent":true}`; rechecks release date, cover, at least two tracks and file presence |

Detail and successful writes other than album deletion return `id`, `title`, `artist`, `release_date`, `status` (`draft` or `ready`), `has_cover`, `duration_ms`, `issues` and `tracks` (ID, title, one-based `position`, `duration_ms`). An empty `issues` means the content checks passed; approval still needs consent. Request media separately with the bearer header, not URL parameters. The editor uses temporary blob URLs.

Live uploads use PHP fileinfo and GD plus `ffprobe` on PATH. Audio: at most 50 tracks, 200 MiB and one hour each. PHP `upload_max_filesize`, `post_max_size` and reverse proxy body limits can be lower. Use Laravel's private `local` disk; never expose `storage/app/private` via a web symlink. No MinIO or external inference.

## Isolated verification

From `backend/` with no cached production configuration:

```sh
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= SESSION_DRIVER=array CACHE_STORE=array QUEUE_CONNECTION=sync vendor/bin/phpunit --do-not-cache-result tests/Feature/AlbumEngineTest.php
```

The suite uses a fake local disk, generated WAV and image files, an in-memory database, the real route registration and a Sanctum token. No seeding of a developer database is required.
