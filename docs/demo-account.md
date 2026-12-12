# Sleeve · cont de jurizare în aplicația principală

Contul se autentifică prin `/login` și deschide `/workspace`. Folosește aceleași permisiuni, editor, API-uri private și coadă de randare ca orice artist. Nu are rol de administrator. Nu folosiți contul pe un sistem care conține materiale reale ale juriului. Persoanele cu aceeași parolă pot modifica aceleași date, inclusiv setările contului.

## Crearea contului

Rulați din rădăcina aplicației, după instalarea dependențelor și migrare. Seederul cere o parolă nouă de 15–72 de octeți în terminal. Pentru automatizare acceptă variabila de proces temporară `SLEEVE_DEMO_PASSWORD`. Nu puneți parola în Git, client, capturi sau fișiere de configurare partajate.

```sh
php backend/artisan db:seed --class=DemoAccountSeeder
```

Adresa implicită este `demo@sleeve.test`. Seederul creează un utilizator verificat cu o adresă fictivă, fără emailuri sau apeluri AI. Dacă adresa există deja, comanda păstrează parola, proprietarul și toate modificările. Seederul standard rămâne independent. Pentru sesiuni de jurizare fără interferențe, puteți crea încă un cont cu date proprii.

```sh
SLEEVE_DEMO_EMAIL=juriu2@sleeve.test php backend/artisan db:seed --class=DemoAccountSeeder
```

- **Workspace** deschide lansarea privată „Unde scurte” a Mirei Vale cu masterul MP3 și coperta deja selectate. Datele provin din `contracts/demo.json`, `frontend/src/demo.mp3` și `frontend/src/assets/mira.webp`. Imaginile de prezentare sunt generate cu AI.
- **Album Engine** conține „Unde scurte · Sessions”, cu originalul și un montaj scurt al aceleiași piese, pregătite pentru import. Copiile albumului sunt independente de fișierele Jackpot.
- **Tickets** conține „Unde scurte Live” la Club Atlas, București, în draft, cu 40 de locuri gratuite.
- **Jackpot** generează cele două MP4-uri la cerere. Pe o instalare nouă, intrați o dată în cont, porniți randarea A/B și așteptați finalizarea ambelor variante înainte de prezentare. Seederul singur nu lansează joburi. Site-ul artistei, Hub și evenimentul rămân nepublicate.

## Instalarea pachetului pe un server

Pachetul este cod privat Laravel + Inertia, cu interfața compilată. Publicați prin HTTPS numai directorul `backend/public`, cu rutare către `index.php`. Nu încărcați arhiva într-un serviciu de fișiere statice. Asigurați PHP 8.3+, Composer, extensiile necesare inclusiv PDO, GD și fileinfo, FFmpeg cu suport MP3/WebP și FFprobe, o bază persistentă și același disc privat persistent pentru aplicație și worker. Directorul `backend/storage` și `backend/bootstrap/cache` trebuie să fie inscriptibile.

1. Instalați dependențele cu `composer --working-dir=backend install --no-dev --optimize-autoloader`. Pentru o instalare complet nouă, porniți de la `backend/.env.example` și configurați o cheie Laravel unică. Păstrați cheia pe durata instalării și la actualizări.
2. Configurați `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` și `FRONTEND_URL` pe aceeași origine HTTPS, `SESSION_SECURE_COOKIE=true`, conexiunea bazei de date, `QUEUE_CONNECTION=database` și `DB_QUEUE_RETRY_AFTER=660`. Pentru SQLite folosiți un fișier persistent în afara rădăcinii publice. Configurați hCaptcha pentru domeniul respectiv prin `HCAPTCHA_SITE_KEY` și `HCAPTCHA_SECRET`. Mențineți `HCAPTCHA_ALLOW_LOCAL_BYPASS=false`. Păstrați `SLEEVE_AI_MODE=mock`.
3. După verificarea bazei și backup, rulați `php backend/artisan migrate --force` și apoi `php backend/artisan db:seed --class=DemoAccountSeeder --force` dintr-un terminal privat. Serverul își creează propriile date și credențiale.
4. Porniți un worker supravegheat cu `php backend/artisan queue:work --sleep=1 --timeout=600`. Reporniți-l la schimbări de cod. Verificați autentificarea, previzualizarea media, exporturile și izolarea conturilor. Pentru o reconstrucție a interfeței folosiți `pnpm --dir frontend install --frozen-lockfile` și `pnpm --dir frontend build:inertia`.
5. Partajați privat datele de acces, numai pentru perioada jurizării. Verificați drepturile de utilizare ale piesei și copertei. Dezactivați accesul după eveniment. Păstrați rutele locale de test și directoarele private inaccesibile publicului.
