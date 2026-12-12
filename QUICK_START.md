# Sleeve: pornire pe main

Pentru o instalare existentă, păstrează `.env` și `APP_KEY`. Nu rula `composer setup` pe o instalare existentă: generează altă cheie. Comenzile de mai jos pornesc din rădăcina proiectului.

## 1. Pregătire

Ai nevoie de PHP 8.3+, Composer, PDO pentru baza aleasă, GD, fileinfo, Node 24+, pnpm 12, FFmpeg și FFprobe. Pentru un checkout nou fără `.env`, folosește `composer setup` o singură dată pentru SQLite și datele demo. Nu folosi comanda pentru a actualiza PostgreSQL.

```sh
composer install
pnpm install --frozen-lockfile
pnpm build:inertia
php artisan migrate:status
php artisan migrate --pretend
```

Verifică baza selectată și fă backup înainte de modificări. Pentru PostgreSQL local, `docker compose up -d postgres` pornește doar serverul, nu schimbă conexiunea Laravel. După verificare, aplică migrările cu `php artisan migrate`. Pe o bază locală destinată demonstrației, `php artisan db:seed` adaugă datele Mira Vale. Nu reseta o bază existentă.

## 2. Pornire

```sh
php artisan serve --host=127.0.0.1 --port=8000
```

Pentru fișiere mari folosește în locul comenzii de mai sus `composer dev:media` pe portul 8010. În ambele cazuri, folosește aceeași origine pentru browser, `APP_URL` și `FRONTEND_URL`. Cu `QUEUE_CONNECTION=database`, pornește în alt terminal `php artisan queue:work --timeout=600`. Repornește workerul după schimbări de configurare.

## 3. Ce deschizi

| Scop | Adresă pe serverul Laravel |
| --- | --- |
| Site și cont web | `/`, `/register`, `/login`, `/workspace` |
| Prezentare distribuție simulată | `/distribution`, apoi `/workspace/distribution` pentru utilizatorul conectat |
| Evenimente gratuite | `/workspace/tickets` |
| Test local cu API și date fictive | `/demo` |
| Album privat în cont | `/workspace/albums` |
| Site-ul artistului | `/workspace/artist` |
| Album în browser | `/album-demo` |
| Două clipuri MP4 montate local | `/jackpot-demo` |
| Reclame cu filmări generate prin API fal, dacă au fost importate | `/demo` → Jackpot (vezi `docs/demo-ai-video.md`) |

Paginile `/demo`, `/album-demo` și `/jackpot-demo` sunt pentru mediul local sau de test. Separat, `pnpm dev` pornește numai interfața demonstrativă cu date în memorie, nu workspace-ul Laravel.

Vezi [integrările și verificarea funcțiilor](docs/integrations.md) pentru email, hCaptcha, AI, fișiere și teste. [Ghidul de dezvoltare](docs/development.md) explică modurile frontend și contractul demonstrativ.

## Sleeve Studio pe desktop

Cu Node 24 și pnpm 12, rulează `pnpm install --frozen-lockfile`, apoi `pnpm desktop`. Aplicația Electron deschide demo-ul cu date fictive și funcționează fără Laravel.

Pentru conturi, albume private și export A/B, pornește Laravel ca în secțiunea 2 și selectează **Sleeve → Local Workspace (8000)** în aplicație. Pentru serverul media (`composer dev:media`), selectează **Local Workspace (8010)**. Aplicația folosește o sesiune separată de browser.

`pnpm desktop:package` creează pachetul în `release-desktop/`: AppImage pe Linux, DMG pe macOS sau instalator NSIS pe Windows. Pachetul include demo-ul; PHP, baza de date și FFmpeg se configurează separat pentru workspace.
