# Album Engine

## Verified web workspace

Approved albums appear in **Your releases** in the workspace. **Open release in Studio** and the dashboard entry both open the same private release draft. The first open copies the title, format and date and links the draft by album ID. Later opens preserve edits in Studio. Select a track and confirm rights to import private media copies. Deleting the source album removes the link and keeps the release and its imported files.

**Jackpot → Source library** accepts multiple files of one type per upload. The editor updates its available ideas from the current release. Unused supplementary files can be previewed and deleted. Saved Jackpot versions and rendered timelines protect their sources. Mastering, distribution and Hub publication remain separate actions.

Open `/workspace/albums` with a verified web session. `/api/workspace/albums` uses the same controller and actions as the Sanctum API below, but requires web authentication, verification and CSRF on mutations. Both use private account storage, not IndexedDB. The standalone editor still uses its own token client.

In `/workspace/albums`, drag the handle to a different track or use the arrow buttons to save the new order. An interrupted audio batch keeps the first unconfirmed file and the remaining files in memory. **Retry** resends whole files with their original upload IDs. Canceling the queue or leaving the page discards these pending files, not the tracks already saved. This is not a resumable byte stream. Use a new ID for every different file.

Choose a release type when creating or editing an album: **Single** accepts exactly one track, **EP** accepts 2–6 tracks, and **Album** accepts 2–50 tracks. Existing albums and new albums without a supplied type default to Album. A date, a square cover, the required number of available audio tracks and explicit consent are required for approval. `POST /{album}/distribution` records a local simulation for a ready album. Replaying it preserves the timestamp. Editing clears both approval and the simulated receipt. No platform receives media.

From a selected release in `/workspace`, choose **Import from Album Engine**. `POST /api/v1/releases/{releaseId}/album-track` accepts `album_id`, `track_id`, and `rights_consent`. It copies the approved track and cover into private release assets and returns `master_id` and `cover_id`. Both resources must belong to the current user. The master must be MP3 or WAV, at least 15 seconds and at most 200 MiB. FLAC is supported in the album only. Existing copies are reused. Deleting the album does not delete imported release assets. Nothing is rendered, published or distributed by this action.

Use **Credits** on a track to edit the title, primary artist, featured artists, credits, language, territories, explicit flag and ISRC. Generated ISRCs are for demos only. The first Studio import copies these fields. Later imports of the same audio preserve Studio edits.

## Artwork in the connected workspace

In a draft, **Upload** records private approval. With **Create with Sleeve** visible, Upload renders and saves the current design first if the album has no cover or the design has changed. A failed export or save stops approval. In file upload mode, only the saved artwork counts.

### Automatic mastering

Enable **Automatically master songs** before selecting files in the connected editor. The switch starts off when opening an album. Each new track in that batch queues a private render after commit. Retries keep the original choice and upload ID. The multipart flag is `auto_master=1` and the binary PUT header is `X-Auto-Master: 1`.

The worker measures the stereo signal, aims for −14 LUFS with a ceiling of −1 dBTP, limits gain on very quiet material and only engages a 4× oversampled limiter when needed. Dynamic mixes can finish quieter. It checks the rendered 24-bit stereo 48 kHz WAV for peak level and duration. Silence or a failed render keeps the original available. Use a database queue with a running worker and a retry interval above the 2400-second job timeout.

Compare Original and Master at the same playback position. Optional loudness matching affects playback only. A completed master is selected by default. Switching the saved version resets private approval. The audio and waveform endpoints use that selection by default and accept `?version=original` or `?version=master`. Send `action` to `POST /{album}/tracks/{track}/mastering` to select `master`, choose `original` (also cancels pending work), or `retry` a failure. Approval waits for completion or an explicit choice of original.

Explicit Studio import copies the selected audio. A selected automatic WAV, including one rendered from FLAC, becomes an existing Studio candidate for separate approval without another render. The 200 MiB release limit applies to the rendered WAV. For original audio the existing Studio presets remain available.

Save the album details first. **Upload cover** keeps a finished JPG or PNG as supplied. **Create with Sleeve** opens the layered canvas. Saving an edited design replaces the private cover and resets approval. Neither path publishes anything.

### Editing a cover

- **Templates** shows 110 genre designs and four classic layouts. Search by genre, direction or typeface. The thumbnails use the album title and the same renderer as the canvas. Genre artwork is procedural and works offline. An uploaded photo replaces the illustration. Removing it brings the illustration back.
- **Text** changes the cover title or artist without editing record metadata. **Browse 36 typefaces** previews your own text. Each layer has its own font, size, letter spacing, uppercase switch and choice of shadow, outline or glow with an adjustable color. Heavy Metal includes Pirata One, Metal Mania, UnifrakturMaguntia and Nosifer. Experimental includes Rubik Glitch, Syncopate, Monoton and Orbitron. The 26 bundled Fontsource families and their licenses live in `resources/fonts/covers`. The ten legacy font stacks can vary by device.
- Select a layer, drag it or resize from its lower right corner. Arrow keys move it by 1%, Shift + arrow by 5%. The inspector accepts exact percentages. Guides and canvas zoom are view controls only.
- **Photo** offers crop zoom, focal position, brightness, contrast and saturation. **Style** controls colors, tint and grain. The optional logo sits above the other layers at a fixed size and position. Undo and redo include image changes. Unsaved history is temporary.
- **Saved** stores up to 30 reusable layouts in localStorage. They are shared by the browser profile and exclude source files and custom cover text.
- Check the 64 px proof and any resolution warning. Download the 1600 × 1600 PNG or choose **Save as album cover**. The private album record retains the layout and original photo and logo for later editing. Reopen **Create with Sleeve** after a refresh. Uploading a finished cover discards the editable design.

### Making a cover from a prompt

Open **Create from a prompt** and describe a scene, mood and genre. For example, try “Heavy metal, a ruined cathedral beneath a red eclipse, woodcut shadows”. **Match template locally** uses keywords and renders a preset without calling a provider. Mock mode never generates a remote image.

For live use configure `SLEEVE_AI_MODE=fal`, `SLEEVE_AI_WORKSPACE_PROVIDERS=gemini,fal`, `GEMINI_API_KEY`, a supported `GEMINI_MODEL` and `FAL_KEY` on the server. Keep existing provider allowlists in mind when enabling features. The two modes are:

- **Auto · Gemini + fal** sends only the entered text and the template selection instructions to Gemini. Its [structured output](https://ai.google.dev/gemini-api/docs/structured-output) must match the genre and direction in [the catalog](../contracts/cover-catalog.json). The server validates the selection before sending the visual brief to [fal FLUX Schnell](https://fal.ai/models/fal-ai/flux/schnell/api) for one 1000 × 1000 PNG. Both providers may charge. Title and artist are drawn locally.
- **Keep layout · fal** sends the visible background brief with the selected style and palette. This also works when only fal is enabled. No photo, logo or automatic album metadata goes to either provider.

Choose **Generate cover** or **Generate background** once. Ctrl + Enter or Cmd + Enter also submits. The editor displays the provider and a cost notice beside the prompt. Generation starts only on submission. The moving frame shows progress and respects reduced motion. Once the image loads, the editor applies the selected template and photo together, or just the background for **Keep layout**. Custom title and artist text stay editable. **Undo** restores the previous design. If edits were made while waiting, **Create** shows a preview to apply manually. Saving to the private album remains a separate action.

The session, ownership, CSRF and rate checks apply to `/api/workspace/albums/{id}/ai`. Album requests send `prompt` to `/cover-design` or `/cover-draft`. The editor checks `POST /cover-draft/{requestId}` automatically without sending the prompt again. It loads the completed image through the private proxy at `GET /cover-draft/{requestId}/image`. After 36 checks or three consecutive check errors, use **Resume request**. **Pause updates** stops checking locally while the provider can still finish.

The latest request ID, status and template are cached per owner and album for up to one hour. Reopening the editor resumes a pending job. A finished job is available through **Preview last result** without overwriting a saved cover. A new job replaces the previous lookup. If submission times out before a request ID is returned, reload and check provider history before retrying. Release assistant and standalone album routes remain separate.

The catalog indices are persisted in layout version 1. Append entries without reordering and update the album layout validator when expanding the allowed range. For an existing installation missing the cover design migration, run `php artisan migrate` from the repository root.

## Standalone editor

`GET /album-demo` opens the standalone editor. It does not need Vue, Vite, a worker or an object store. **Ready** records a private approval, not a public release or a distribution job. Albums and their ordered tracks are separate from the public demo's ownerless releases and Jackpot assets.

## Try it locally

With Composer dependencies installed and a working Laravel app key, run from the repository root:

```sh
DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= SESSION_DRIVER=array CACHE_STORE=array php -S 127.0.0.1:8097 -t public public/index.php
```

Open http://127.0.0.1:8097/album-demo on localhost or use HTTPS with your existing server. This command is for browser-local mode only; no migrations or account required.

1. Enter a title and artist, choose **Single**, **EP** or **Album**, and set a release date. Select **Create album**.
2. Choose a square JPG/PNG (300-5000 pixels, up to 10 MiB). Add the required number of MP3, WAV or FLAC files: one for a Single, 2–6 for an EP, or 2–50 for an Album. The picker accepts multiple files for EPs and Albums; each successful addition is saved independently.
3. Rename, reorder with the arrows, or remove tracks. Play a track to listen in sequence. Use **Save details** after editing album fields. The selector reopens saved albums.
4. Check the preview and running time. Confirm rights and select **Mark ready to publish**. Editing resets approval.

Local albums and files stay in IndexedDB in this browser profile on this origin, not in an account. Anyone sharing the profile can see them. Browser quota and codec support apply. Delete albums in the editor or clear site data. Switching modes does not copy albums.

## Live API

Sign in via the account menu at `/demo` on the same origin (`/api/token/auth`). The web workspace session alone does not populate the editor token. See [account setup](integrations.md).

Use a configured Laravel instance with the Sanctum token and album migrations applied to the intended environment. The editor's **Connect API** uses the existing same-origin Sleeve login (`auth_token`), never a user selector or demo identity. A client can instead use `Authorization: Bearer <Sanctum token>` and `Accept: application/json` directly. There is no anonymous album endpoint. Use HTTPS outside localhost.

`routes/albums.php` is included from `routes/api.php`. All routes below are relative to `/api/v1/albums` and use `auth:sanctum`. JSON unless marked multipart. Owner and status are server-controlled. Unauthenticated requests return 401, missing or foreign resources 404, invalid inputs 422 with `errors`.

| Method | Path | Contract |
| --- | --- | --- |
| GET | `/` | Owner's summaries under `data`, most recently edited first |
| POST | `/` | `title`, `artist` (1-160 characters), optional `release_date` (`YYYY-MM-DD`) and `release_type` (`single`, `ep`, `album`; defaults to `album`); 201 |
| GET, PATCH, DELETE | `/{album}` | Preview, partial metadata update (including `release_type`), or delete with files (204) |
| POST, GET | `/{album}/cover` | Multipart `cover` replaces artwork. Assisted saves add JSON `design` (schema version 1) and optional `photo`/`logo`. GET returns the private square export. |
| GET | `/{album}/cover/layers/{layer}` | Private original `photo` or `logo` from the current saved design. |
| POST | `/{album}/tracks` | Multipart `title`, `audio`, optional UUID `upload_id`. Appends one track (201). Replaying the same ID on the same album while the track exists returns the current album (200) without changing approval or track order. |
| PUT | `/{album}/tracks` | Both connected editors send the audio bytes as `application/octet-stream` with `X-Track-Title` (percent-encoded UTF-8) and `X-Upload-Id` (UUID). Same validation and retry behavior as multipart POST. |
| PATCH, DELETE | `/{album}/tracks/{track}` | Rename with `title`, or delete and compact positions |
| PUT | `/{album}/tracks/order` | `{"track_ids":[3,1,2]}`: every current integer track ID exactly once |
| GET | `/{album}/tracks/{track}/audio` | Private audio, supports byte ranges |
| GET | `/{album}/preview` | Fresh ordered preview and validation issues |
| POST | `/{album}/ready` | `{"rights_consent":true}`; rechecks release date, cover, release-type track count and file presence |

Detail and successful writes other than album deletion return `id`, `title`, `artist`, `release_date`, `release_type`, `status` (`draft` or `ready`), `has_cover`, `duration_ms`, `issues` and `tracks` (ID, title, one-based `position`, `duration_ms`). An empty `issues` means the content checks passed; approval still needs consent. Request media separately with the bearer header, not URL parameters. The editor uses temporary blob URLs.

Live uploads use PHP fileinfo and GD plus `ffprobe` on PATH. Singles support one track, EPs six tracks and Albums 50 tracks; each track can be up to 200 MiB and one hour. Changing a release type is rejected when the existing track count exceeds its limit. The binary PUT streams to a temporary file with a 200 MiB cap. PHP `upload_max_filesize` and `post_max_size` still apply to multipart POST requests, including covers. Reverse proxy body limits apply to both methods. Use Laravel's private `local` disk and keep `storage/app/private` outside the public web root.

## Isolated verification

From the repository root with no cached production configuration:

```sh
APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= SESSION_DRIVER=array CACHE_STORE=array QUEUE_CONNECTION=sync vendor/bin/phpunit --do-not-cache-result tests/Feature/AlbumEngineTest.php
```

The suite uses a fake local disk, generated WAV and image files, an in-memory database, the real route registration and a Sanctum token. No seeding of a developer database is required.
