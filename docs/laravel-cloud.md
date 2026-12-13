# Laravel Cloud

Repo-ul are structura clasică Laravel + Inertia: aplicația în rădăcină, Vue în `resources/js`, build-ul în `public/build`.

## Environment

- **Build add-ons:** FFmpeg (planul Growth). Alternativ, descarcă binare statice în `bin/` din build command; `config/media.php` le detectează automat (`bin/ffmpeg`, `bin/ffprobe`) sau folosește `FFMPEG_BINARY` / `FFPROBE_BINARY`.
- **PHP extensions:** `gd` (merch, mockup-uri), `pdo_sqlite`. Merch necesită un font TrueType: `resources/fonts/DejaVuSans.ttf` sau DejaVu Sans instalat în imaginea runtime.
- **Database:** SQLite necesită un fișier persistent accesibil aplicației și workerului pe aceeași gazdă. Verifică `DB_CONNECTION=sqlite`, `DB_DATABASE` și persistența înainte de deploy. Pe discul efemer al serviciului se pot pierde date la redeploy.
- **Queue:** worker `php artisan queue:work --timeout=600` pe același cluster cu aplicația.
- **Storage:** discul `local` este efemer. Același cluster nu garantează că procesele web și workerul văd aceleași fișiere. Merch acceptă `MEDIA_DISK=s3` și un bucket privat configurat prin `AWS_*`. Album Engine și rendererul Jackpot încă folosesc căi locale: înaintea unui deployment public cu upload-uri persistente, trebuie adaptate pentru bucket și fișiere temporare locale. Doar schimbarea `FILESYSTEM_DISK` nu rezolvă acest lucru.
- **Scheduler:** activează schedulerul Laravel pentru comanda programată la fiecare minut `sleeve:shows-expire`.

## Build command

```sh
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm install --global pnpm@12.29.0
pnpm install --frozen-lockfile
pnpm build
```

## Deploy command

```sh
sh scripts/deploy.sh
```

Configurează comanda în **Deploy command** pe mediul conectat la baza aplicației. Scriptul aplică migrările, verifică existența coloanei `albums.release_type` și rulează optimizarea numai dacă verificarea trece.

Dacă Album Creator întoarce 500 la creare, verifică `php artisan migrate:status`. Dacă `2026_12_13_000000_add_release_type_to_albums` apare ca `Pending`, verifică baza și backupul, apoi aplică migrarea cu `php artisan migrate --force --path=database/migrations/2026_12_13_000000_add_release_type_to_albums.php`. Albumele existente primesc tipul `album`. Confirmă cu `php artisan sleeve:check-albums`.

## Variabile

`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL`, `FRONTEND_URL` (aceeași origine HTTPS), `SESSION_SECURE_COOKIE=true`, `MAIL_*`, `EMAIL_VERIFICATION_REQUIRED=false` (temporar; setează `true` pentru a reactiva verificarea), `HCAPTCHA_SITE_KEY`, `HCAPTCHA_SECRET`, `HCAPTCHA_ALLOW_LOCAL_BYPASS=false`. Autorizează hostname-ul Cloud și domeniul final în hCaptcha. Păstrează cheia `APP_KEY` existentă la redeploy; pentru un mediu nou generează una proprie și salveaz-o în environment. Nu utiliza cheia sau tokenul publicate anterior în exemplul din repository.

AI: `SLEEVE_AI_MODE=fal`, `FAL_KEY`, `SLEEVE_AI_ACCESS_TOKEN` privat și aleator, `SLEEVE_AI_FALLBACK=error`. `GEMINI_API_KEY` și `GROQ_API_KEY` activează furnizorii respectivi. Configurarea cheilor nu verifică disponibilitatea modelelor sau quota; operațiile plătite necesită acord explicit în interfață. `php artisan config:clear` reîncarcă variabilele local; Cloud regenerează cache-ul în deploy command.

Buildul de producție publică manifestul Inertia și fișierele aplicației. La primul deploy după retragerea prezentării, verifică răspunsul 404 pentru `/prezentare`, `/demo-interactiv` și `/build/demo-player.html`. Dacă distribuția anterioară a folosit cache la marginea rețelei, invalidează playerul și fișierele sub `/build/presentation/`.

Rutele cu API demo (`/demo`, `/album-demo`, `/jackpot-demo`) apar doar cu `APP_ENV=local`/`testing` și nu trebuie expuse public. Distribuția, plățile și trimiterea către curatori rămân simulate sau nesendate.

În producție, deploy-ul pregătește implicit [contul de prezentare](demo-account.md) `demo@sleeve.test`. Configurează `SLEEVE_DEMO_PASSWORD` ca secret Cloud înainte de primul deploy și asigură acces persistent la `FILESYSTEM_LOCAL_ROOT` pentru deploy, aplicație și worker. Fără secret, parola generată se găsește numai pe discul privat al instanței de deploy. `SLEEVE_DEMO_ENABLED=false` oprește crearea contului. Conturile existente rămân intacte. Comanda `sleeve:demo-account` și credențialele `TEST_*` rămân pentru dezvoltare locală.

## Documente publice

Paginile `/terms` și `/privacy` folosesc `SLEEVE_LEGAL_OPERATOR` pentru numele public al operatorului și `SLEEVE_LEGAL_CONTACT` pentru adresa publică de contact. Configurează-le înainte de lansarea publică. În lipsa adresei, prototipul indică organizatorul prezentării. Verifică temeiurile prelucrării, transferurile internaționale, perioadele de păstrare și furnizorii utilizați efectiv înainte de aprobarea textelor.
