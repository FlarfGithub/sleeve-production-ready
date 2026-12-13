# Sleeve: integrări și funcții pe main

[Pornire](../QUICK_START.md) · [Workspace](live-implementation.md) · [Album Engine](album-engine.md) · [Jackpot demo](../JACKPOT_DEMO_README.md)

## Ce funcționează și ce măsoară testele

| Flux | Comportament implementat | Limită și verificare |
| --- | --- | --- |
| Cont web | `/api/auth` folosește sesiunea Laravel și CSRF. Verificarea emailului deschide workspace-ul. | `WorkspaceSecurityTest`: notificări și hCaptcha simulate. Nu dovedește livrare externă. |
| [Abonamente](subscriptions.md) | `/pricing` compară planurile. `/workspace/subscription` arată soldul și simulează schimbarea planului. | `SubscriptionTest` verifică plata fictivă, limitele lunare și plafonul separat pentru furnizori reali. |
| Distribuție și venituri muzicale | `/workspace/royalties` înregistrează rapoarte simulate pe platformă, calculează comisioane și permite exportul CSV. | `RoyaltyTest` și `ReleaseIntakeTest` acoperă cota comună, rapoartele duplicate, schimbarea de plan și retragerea simulată. |
| Cont API | `/api/token/auth` oferă Sanctum, verificare, resetare și 2FA. Linkurile cu fragment se deschid pe `/`. | `AuthenticationTest`: ciclul tokenului și codurile de recuperare. Sesiunea web nu sincronizează automat editorul de albume. |
| Album | `/album-demo` stochează local în IndexedDB sau folosește `/api/v1/albums` cu tokenul din același browser și aceeași origine. Formatele sunt Single (1 piesă), EP (2–6) și Album (2–50). | `AlbumEngineTest`: ordine, proprietar, previzualizare, drepturi. Schimbarea modului nu copiază albumele; `ready` nu publică și nu importă în Jackpot. |
| Lansare | `/workspace` salvează lansarea și fișierele private. | `DistributionSimulationTest`: distribuția este simulată. Nu se trimit fișiere la Spotify, Apple Music, Deezer sau YouTube. |
| [Jackpot Studio](jackpot-studio.md) | Pereche A/B privată din copertă și master, local și fără transcriere. Generare din galerie, la distribuție cu acord sau din terminal cu `php artisan sleeve:jackpot-pair`. Regie Gemini opțională, Story instant local și progres în dashboard. Editor separat cu Chat, urmărire locală, transcriere Groq, schițe versionate și export privat individual sau A/B/C. MP4 vertical de 15 s, poster, descriere, SRT/VTT și link atribuit după publicarea Hub-ului. | `JackpotEditorTest` verifică exportul FFmpeg, diferența dintre deschideri, corpul comun și schimbarea finalului. `/jackpot-demo` și `/demo` rămân fluxuri separate. |
| Hub și campanii | Publicarea este explicită, linkurile de streaming sunt introduse manual. Hub-ul trimite fanul la următorul concert eligibil publicat al artistului și păstrează varianta de campanie prin login și rezervare. Schimbarea publicării invalidează linkurile anterioare. | Hub-ul numără cererile GET și rezervările create, inclusiv cele anulate ulterior. Un retry al rezervării nu dublează atribuirea. `WorkspaceSecurityTest` verifică traseul conectat, iar `CampaignTest` acoperă rezervarea simulată din `/demo`. |
| [Sleeve Tickets](tickets.md) | Hartă, evenimente gratuite, concerte propuse sau confirmate, rezervări cu categorii și QR individual. | `TicketSecurityTest`, `SleeveTicketsTest`, `ArtistWebsiteTest` și `php scripts/test-ticket-concurrency.php` folosesc SQLite. Plățile sunt simulate. |
| AI | `FalGateway` expune `cover-draft`, `cover-fill`, `transcribe`, `plan`, `analyze-video`, `demo-video`. CLI-ul `sleeve:demo-video` importă separat rezultate reale cu request ID și SHA-256. | Testele simulate nu dovedesc generarea live. Clipurile locale FFmpeg nu sunt declarate AI, iar cererile plătite necesită configurare și `--live`. |

### Workspace integrat

**Flux Hackstage**. În Album Engine, aprobarea păstrează albumul privat. După aprobare, „Află mai multe” explică traseul. Alege o piesă MP3 sau WAV de minimum 15 secunde și „Doar piesa și coperta” sau „Adaugă și materiale”. Ambele acțiuni copiază piesa și grafica în lansarea asociată. „Păstrează privat” permite amânarea. „Deschide lansarea în Studio” deschide lansarea fără copiere. În Studio se pot elimina fișierele suplimentare nefolosite și, cu versiunea curentă a ciornei, originalele și copertele nefolosite. Eliminarea originalului scoate și creditele piesei din ciornă. Istoricul Jackpot, masteringul și reviziile de distribuție protejează fișierele de care depind.

În Jackpot alege o variantă, apoi Export și „Aprobă și randează”. „Verifică și publică” selectează acel export de 15 secunde în Hub. Bucla Canvas de 6 secunde rămâne privată. Confirmarea publicării este separată. Pentru un Hub nou este preselectată includerea în galeria de pe `/` și `/jackpot`. Poți debifa opțiunea înainte de publicare. Migrarea `2026_12_24_000001_add_home_listing_to_release_hubs` păstrează Hub-urile anterioare în afara galeriei. Modificarea exclusivă a vizibilității păstrează URL-ul Hub și linkurile de campanie.

Galeria cere până la 12 lansări recente de la `GET /highlights` la deschidere, la revenirea în filă și o dată pe minut cât este vizibilă fila. Redarea folosește ruta publică a Hub-ului. Retragerea invalidează URL-ul și scoate lansarea din răspunsul următor. Datele deja descărcate pot rămâne la vizitator. Galeria și montajele automate locale funcționează fără cereri AI.

`/workspace/albums` folosește sesiunea web verificată. Aprobarea privată permite simularea celor 40 de destinații și, separat, importul voluntar al unei piese eligibile și al copertei în Jackpot. Din `/workspace`, alege lansarea și **Import from Album Engine**. Exportul și publicarea unui preview în Hub sunt acțiuni ulterioare. Site-ul dedicat se publică din `/workspace/artist`. Editorul de copertă include preseturi și export PNG offline. La apăsarea butonului **Generate cover**, `/api/workspace/albums/{id}/ai/cover-design` folosește Gemini pentru alegerea șablonului și fal pentru imagine. Pentru a păstra compoziția, `/cover-draft` cere numai fundalul de la fal. Editorul verifică automat starea cererii și afișează imaginea prin proxy-ul privat al albumului. Dacă ai editat între timp, rezultatul rămâne în previzualizare. Salvezi separat coperta. Verificarea live a furnizorilor rămâne pe roadmap. Vezi [roadmap](roadmap.md) și [contractul complet](album-engine.md).

## 1. Email local fără livrare externă

Din rădăcina proiectului: `docker compose --profile mail up -d mailpit`. Interfața este la [127.0.0.1:8025](http://127.0.0.1:8025), SMTP pe `127.0.0.1:1025`. Profilul este opțional și nu schimbă baza SQLite. Nu folosi date reale. Pentru Laravel rulat direct pe gazdă, adaptează local `.env`:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_SCHEME=null
MAIL_USERNAME=null
MAIL_PASSWORD=null
MAIL_FROM_ADDRESS=no-reply@sleeve.test
```

Verifică să nu existe un `MAIL_URL` care să selecteze alt server. Folosește aceeași origine pentru linkuri și aplicație. Repornește Laravel și workerul; dacă ai configurarea memorată local, rulează mai întâi `php artisan config:clear`. Solicită un mesaj pentru un cont fictiv și verifică destinatarul și originea linkului în Mailpit. Nu publica conținutul mesajului. Cu `MAIL_MAILER=log` mesajele ajung în jurnal, nu în Mailpit. Oprire: `docker compose --profile mail stop mailpit`. Revino la transportul anterior când oprești serviciul.

Pentru livrare externă sunt necesare un serviciu SMTP, un expeditor validat și URL-uri HTTPS accesibile. Verifică înregistrarea și resetarea separat. Un test local SMTP nu certifică livrarea la destinatar.
Emailurile de verificare sunt trimise sincron; pentru ele nu este necesar un worker de coadă. Configurarea unui mailer de producție și a unui expeditor validat rămâne obligatorie.
Verificarea obligatorie este dezactivată temporar implicit prin `EMAIL_VERIFICATION_REQUIRED=false`; codul, rutele și linkurile rămân disponibile. Setează `EMAIL_VERIFICATION_REQUIRED=true` în environment-ul Production pentru a reactiva cerința și trimiterea emailurilor.

## 2. hCaptcha și conturi

Configurează `HCAPTCHA_SITE_KEY` și `HCAPTCHA_SECRET` în mediul backend pentru un [hostname acceptat](https://docs.hcaptcha.com/#local-development). Nu pune secretul în Vue sau în Git. `GET /api/token/auth/captcha` trebuie să întoarcă 200 cu cheia publică; 503 înseamnă configurare indisponibilă. Nu confunda acest API cu autentificarea web. Pentru modul conectat al editorului folosește meniul de cont din `/demo`, apoi deschide `/album-demo` pe aceeași origine și alege **Connect API**. Modul IndexedDB nu cere autentificare.

## 3. Media și procesare

Testează cu materiale proprii: un MP3 sau WAV de cel puțin 15 secunde și o copertă PNG/JPEG. Confirmă drepturile. Verifică ambele exporturi și redarea sunetului. În workspace publică explicit un singur preview dacă dorești o pagină publică. Nu publica directorul privat. Dacă randarea rămâne în coadă verifică workerul, FFmpeg și FFprobe în PATH și accesul la același disc pentru web și worker. Pentru coada database, `DB_QUEUE_RETRY_AFTER=2460` depășește timpul de 2400 s al joburilor de mastering. La upload verifică limitele PHP și proxy înaintea limitelor aplicației.

## 4. AI fără costuri în modul de test

Din rădăcină, cu configurația Laravel necached și `SLEEVE_AI_MODE=mock`:

```sh
SLEEVE_AI_MODE=mock php artisan sleeve:ai cover-draft --prompt="Abstract blue sleeve"
```

Rezultatul trebuie să indice `provider=mock` și `COMPLETED`. Nu este o imagine generată. În modul fal, `FAL_KEY` aparține backendului, `FAL_EDITORIAL_MODEL` selectează modelul editorial. CLI cere confirmarea explicită `--live` pentru trimitere, iar API-ul local cere un token de operator separat `SLEEVE_AI_ACCESS_TOKEN` și consimțământ pentru cereri live. Nu porni apeluri plătite fără buget, drepturi și acord. Clasele Gemini și Groq nu fac parte din acest traseu de randare. [Lista de furnizori](providers.md) este cercetare, nu o listă de conturi activate.

### Demo-ul video cu material generat efectiv prin fal

`/demo` diferențiază compoziția locală de materialele generate efectiv. Modul `fal` folosește **Kling v3 Standard Image-to-Video**: două introduceri distincte de **3 s** și un corp comun generat de **12 s**, montate local cu aceeași piesă într-un A/B de 15 s, 9:16. Fiecare sursă reală are request ID fal, hash SHA-256 și MP4 privat în `demo_ai_videos`. O generare goală/mock nu poate fi adăugată în galeria AI.

Pentru materialele 9:16, prompturile editoriale, comenzile exacte de generare, import și montaj, vezi [ghidul video AI pentru demo](demo-ai-video.md). Cele trei cadre de referință folosesc portrete fictive și marea din demo; CLI-ul le selectează automat pentru sloturile `A`, `B` și `body`. Nu retrimite un slot aflat deja în coadă la fal.

`sync` se poate relua când cererea este încă în coadă; nu trimite o nouă comandă `submit` pentru aceeași cerere. MP4-urile apar în `/demo` numai după import și randare; ruta media funcționează doar în `local`/`testing`. La tariful afișat de fal pentru generarea fără audio ($0.084/secundă), aceste **18 secunde** au un cost estimat de **$1.51**, înaintea eventualelor taxe sau reluări. Un API key lipsă înseamnă **zero clipuri AI generate**, indiferent câte MP4-uri locale există.

## 5. Repetarea verificărilor

Rulează din rădăcină, fără configurare Laravel de producție memorată. Folosește doar SQLite în memorie pentru testele de mai jos.

```sh
test ! -f bootstrap/cache/config.php && APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync vendor/bin/phpunit --do-not-cache-result
pnpm test
pnpm build
pnpm build:inertia
docker compose --profile mail config --services
```

Verifică explicit dacă există teste media omise. Buildul Inertia generează manifestul Laravel; buildul static nu îl înlocuiește. Pentru instalări existente, verifică separat `php artisan migrate:status`: testele în memorie lasă baza SQLite locală neschimbată.
