# Sleeve: context de lucru

Branch activ: `main`. Verifică `git status -sb` și `git log -1 --oneline` la reluare. Vezi `QUICK_START.md` și `docs/integrations.md` pentru comportamentul actual.

## Direcție și limite

- Interfața Laravel + Inertia: `/` pentru site, `/workspace` pentru artiști, `/demo` pentru date fictive. Autentificarea web folosește `/api/auth`; tokenurile folosesc `/api/token/auth`. Separă logica de domeniu de Blade și Vue.
- Album Engine și Jackpot Engine sunt module distincte. `docs/album-engine.md` explică modurile local (IndexedDB) și API (Sanctum, fișiere private). `ready` reprezintă aprobarea privată, nu distribuție sau publicare. În API, albumele sunt separate de `releases` din demo. Importul în Jackpot este explicit; editarea copertei în workspace oferă preseturi offline, export PNG și candidați fal opționali.
- Fără MinIO. Discul `local` e privat, FFmpeg și FFprobe sunt necesare; SQLite în `database/database.sqlite`, PHPUnit cu SQLite în memorie și test de concurență cu un fișier SQLite temporar. Compose este opțional pentru Mailpit. Nu expune API-urile demo sau Jackpot pe internet. Distribuția și plățile sunt simulate.

## Aplicație

- `resources/js/main.ts`, `inertia.ts` → `App.vue` (Vue 3, TypeScript, Vite). `pnpm dev` este offline cu `contracts/demo.json`. `pnpm dev:api` folosește proxy. `pnpm build` produce manifestul Inertia în `public/build` (vezi `docs/laravel-cloud.md`). În Studio conectat există meniu de cont, editor album și export A/B; tabul Jackpot Vue încă prezintă date demonstrative.
- `routes/api.php` încarcă `routes/auth.php` și `routes/albums.php`. Login, verificare email, resetare parolă, 2FA, Sanctum. Sesiunea temporară are prioritate față de cea persistentă. Nu afișa chei sau tokenuri. Pentru hCaptcha sunt necesare `HCAPTCHA_SITE_KEY`, `HCAPTCHA_SECRET` și un hostname acceptat. Configurează `FRONTEND_URL`, SMTP și workerul înainte de a testa emailurile reale.
- `/album-demo` este editorul standalone; `/api/v1/albums` este API-ul privat. `/jackpot-demo` folosește `/api/demo/v1/releases/{releaseId}/assets` și `/jackpot` sub aceeași lansare. `TimelineCompilerService` → `RenderVariantJob` → `VideoRenderService` → `media_exports`. Vezi `JACKPOT_DEMO_README.md` pentru rețetele efectiv acceptate. Joburi și stare: `/api/demo/v1/jobs/{jobId}`, `/api/demo/v1/jackpot/{projectId}`.
- `POST /api/demo/v1/campaign/links` → `/r/{opaqueId}` → `/fan/{opaqueId}`. `/api/r/` rămâne compatibil. `campaignId` în rezervare leagă evenimentul de bilet în aceeași tranzacție. Nu confunda cu `sourceVideoId` din demo, care indică `jackpot_videos`.
- `AiController` și `FalGateway` sunt separate de randarea locală. Nu trimite materiale sau cereri plătite fără acord.

- Sleeve Tickets folosește `/tickets` pentru hartă, `/tickets/artist` pentru organizatori cu profil Sleeve și `/tickets/demo` doar local. Vezi `docs/tickets.md`. Rulează `php scripts/test-ticket-concurrency.php` pentru ultimul VIP.

## Verificare și pornire

- Backend existent: `php artisan migrate` (nu `migrate:fresh`), `composer dev:media` pe 127.0.0.1:8010 pentru fișiere mari, `php artisan queue:work --timeout=600` în terminal separat pentru coadă asincronă. `APP_URL` trebuie să corespundă originii. Nu regenera cheia aplicației.
- Teste: `vendor/bin/phpunit --do-not-cache-result` cu SQLite `:memory:`, HTTP și email simulate. Verificarea video folosește FFprobe, inclusiv 450 cadre la 30 fps, audio, diferența A/B și corpul comun. În rădăcină: `pnpm test`, `pnpm build`, `pnpm build:inertia`. Rezultatele testelor nu certifică integrarea cu provideri live.
