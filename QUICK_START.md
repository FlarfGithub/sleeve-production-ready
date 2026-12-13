# Sleeve: pornire pe main

Pentru o instalare existentă, păstrează `.env` și `APP_KEY`. Nu rula `composer setup` pe o instalare existentă: generează altă cheie. Comenzile de mai jos pornesc din rădăcina proiectului.

## 1. Pregătire

Ai nevoie de PHP 8.3+, Composer, PDO SQLite, GD, fileinfo, Node 24+, pnpm 12, FFmpeg și FFprobe. Pentru un checkout nou fără `.env`, folosește `composer setup` o singură dată pentru SQLite și datele demo.

```sh
composer install
pnpm install --frozen-lockfile
pnpm build:inertia
php artisan migrate:status
php artisan migrate --pretend
```

Verifică baza selectată și fă backup înainte de modificări. Folosește `DB_CONNECTION=sqlite` cu fișierul implicit `database/database.sqlite`. După verificare, aplică migrările cu `php artisan migrate`. Pe o bază locală destinată demonstrației, `php artisan db:seed` adaugă datele Mira Vale. Nu reseta o bază existentă.

## 2. Pornire

```sh
php artisan serve --host=127.0.0.1 --port=8000
```

Serverul local acceptă fișiere de până la 200 MiB pentru Jackpot în workspace. Pentru fișiere mai mari în alte module folosește în locul comenzii de mai sus `composer dev:media` pe portul 8010. În ambele cazuri, folosește aceeași origine pentru browser, `APP_URL` și `FRONTEND_URL`. Cu `QUEUE_CONNECTION=database`, pornește în alt terminal `php artisan queue:work --timeout=2400`. Repornește workerul după schimbări de configurare.

## 3. Ce deschizi

| Scop | Adresă pe serverul Laravel |
| --- | --- |
| Site și cont web | `/`, `/register`, `/login`, `/workspace` |
| [Abonamente simulate](docs/subscriptions.md), calculator AI și plată de test | `/pricing`, apoi `/workspace/subscription` |
| Venituri muzicale, comisioane, extras CSV și retrageri simulate | `/workspace/royalties` |
| [Sleeve Tickets](docs/tickets.md) cu glob 3D și concerte publicate | `/tickets` |
| Concerte, buget, categorii de bilete și check-in | `/tickets/artist` |
| Demo local cu Mira Vale, clipuri A/B și ultimul VIP | `/tickets/demo` |
| Prezentare distribuție simulată | `/distribution`, apoi `/workspace/distribution` pentru utilizatorul conectat |
| Evenimente gratuite | `/tickets/artist/free` |
| Test local cu API și date fictive | `/demo` |
| Album privat în cont | `/workspace/albums` |
| [Site builder și merch](docs/site-builder.md) | `/workspace/site`, `/workspace/merch` |
| [Playlist Pitcher și Sleeve Marketing AI](docs/promotion.md) | `/workspace/pitch`, `/workspace/marketing` |
| Demo de promovare cu Mira Vale, fără cont, local | `/demo/pitch`, `/demo/marketing` |
| Profil artist și retragere site | `/workspace/artist` |
| Album în browser | `/album-demo` |
| [Jackpot Studio](docs/jackpot-studio.md) cu montaj și export privat | `/workspace/jackpot` pentru editor, `/workspace/albums#release-ads` pentru coperta animată A/B, montajele AI și Story instant |
| Două MP4 private din terminal | `php artisan sleeve:jackpot-pair demo-assets/mastering-reference.mp3 demo-assets/mira.png --start=2` |
| Două clipuri MP4 montate local | `/jackpot-demo` |
| Reclame cu filmări generate prin API fal, dacă au fost importate | `/demo` → Jackpot (vezi `docs/demo-ai-video.md`) |

În producție, [contul de prezentare](docs/demo-account.md) se creează automat prin `sh scripts/deploy.sh`. Pentru Cloud, setează secretul `SLEEVE_DEMO_PASSWORD` înainte de primul deploy. Autentificarea se face la `/login` cu `demo@sleeve.test`.

Paginile `/demo`, `/album-demo` și `/jackpot-demo` sunt pentru mediul local sau de test. Separat, `pnpm dev` pornește numai interfața demonstrativă cu date în memorie, nu workspace-ul Laravel.

Vezi [integrările și verificarea funcțiilor](docs/integrations.md) pentru email, hCaptcha, AI, fișiere și teste. [Ghidul de dezvoltare](docs/development.md) explică modurile frontend și contractul demonstrativ.

Pentru expirarea automată a rezervărilor pornește `php artisan schedule:work` într-un terminal separat. Comanda `php artisan sleeve:shows-expire` face o singură verificare.

Pe `/tickets`, trage de hartă sau selectează harta și folosește săgețile ori WASD. Pentru zoom folosește rotița, două degete, o apăsare dublă sau tastele + și −. O apăsare scurtă mută roboțelul. `Home` recentrează harta. Din stânga jos poți extinde harta și reveni la listă.

Caută un artist, un oraș sau o sală. Enter deschide primul oraș găsit. Butonul cu bilet păstrează pe hartă și în listă doar rezultatele cu locuri disponibile. Notele aurii indică orașe cu concerte. Alege titlul concertului pentru rezervare. Pozițiile indică centrele orașelor.

Alege Glob, 2D, Regiune sau Oraș din dreapta sus. Harta 2D funcționează local, inclusiv fără WebGL. În 2D, selectarea unui oraș apropie harta. Pentru clădiri alege apoi Oraș. Detaliile regionale și urbane necesită conexiune la OpenFreeMap și AWS Terrain Tiles. Busola reorientează harta spre nord. Săgeata din stânga sus revine la poziția și zoomul anterioare. Cu harta selectată, `Esc` închide întâi vederea extinsă, apoi detaliile.

## Sleeve Studio pe desktop și telefon

Pe pagina principală, `/#downloads` prezintă pachetele de prototip disponibile. Rutele `/downloads/android`, `/downloads/linux`, `/downloads/windows`, `/downloads/linux-deb` și `/downloads/linux-rpm` trimit fișierele complete cu suport pentru reluare. Aplicațiile instalate deschid site-ul de producție și ascund aceste butoane.

Buildurile sunt artefacte separate de Git. Pentru publicarea pe alt server, transferă fișierele din `storage/app/downloads` în același director sau într-un volum persistent indicat prin `SLEEVE_DOWNLOAD_DIRECTORY`. Păstrează versiunea și numele din `config/downloads.php`. Pentru a pregăti local versiunea 0.2.1 din buildurile finalizate, rulează în rădăcina proiectului următoarele comenzi.

```sh
install -d storage/app/downloads
install -m 0644 mobile/android/app/build/outputs/apk/prototype/app-prototype.apk storage/app/downloads/Sleeve-Studio-0.2.1-android.apk
install -m 0755 "release-desktop/Sleeve Studio-0.2.1.AppImage" storage/app/downloads/Sleeve-Studio-0.2.1-linux-x64.AppImage
install -m 0644 release-desktop/sleeve-ui_0.2.1_amd64.deb storage/app/downloads/Sleeve-Studio-0.2.1-linux-x64.deb
install -m 0644 release-desktop/sleeve-ui-0.2.1.x86_64.rpm storage/app/downloads/Sleeve-Studio-0.2.1-linux-x64.rpm
install -m 0644 "release-desktop/Sleeve Studio Setup 0.2.1.exe" storage/app/downloads/Sleeve-Studio-0.2.1-windows-x64-setup.exe
```

Pe Linux, marchează AppImage ca executabil înainte de lansare. Installerul Windows al prototipului este nesemnat. APK-ul Android 8+ folosește cheia de test locală. Actualizarea în loc a APK-ului necesită aceeași cheie la compilare.

Cu Node 24 și pnpm 12, rulează `pnpm install --frozen-lockfile`, apoi `pnpm desktop`. Aplicația Electron deschide [Sleeve în producție](https://sleeve-production-fwm9xb.laravel.cloud/). **Sleeve → Offline Demo** deschide demo-ul cu date fictive fără conexiune. Aplicația folosește o sesiune separată de browser.

Pentru dezvoltare cu Laravel local, pornește serverul ca în secțiunea 2 și selectează **Sleeve → Local Workspace (8000)**. Pentru serverul media (`composer dev:media`), selectează **Local Workspace (8010)**.

`pnpm desktop:package --x64` creează pachetele în `release-desktop/`: **Setup.exe** pe Windows și **AppImage**, **.deb** (Debian/Ubuntu) și **.rpm** (Fedora și distribuții compatibile) pe Linux. Pentru compilarea RPM ai nevoie de `rpmbuild` (pachetul `rpm` pe Ubuntu). Pe macOS, `pnpm desktop:package` creează un DMG. Workflow-ul GitHub Actions **Desktop packages** generează pachetele Windows și Linux x64 ca artefacte.

După deploy-ul acestor modificări, deschide aceeași adresă de producție pe telefon:

- **Android (Chrome):** meniul ⋮ → **Add to Home screen → Install**.
- **iOS (Safari):** **Share → Add to Home Screen**; activează **Open as Web App** dacă apare opțiunea.

Versiunea mobilă se instalează din browser și folosește conexiunea la Sleeve pentru cont și workspace.

Pentru APK Android și build-ul nativ iOS, vezi [instrucțiunile de compilare](mobile/README.md).
