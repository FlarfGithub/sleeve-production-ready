# Asistentul AI pentru lansări

În `/workspace`, selectează o lansare și deschide **Asistent de lansare** între Media și Jackpot. Este necesar contul verificat al proprietarului. Deschiderea citește doar opțiunile de pe serverul Sleeve. Nu trimite nici titlul, nici datele contului, nici fișierele lansării la vreun furnizor.

## Configurare pe server

Implicit, `SLEEVE_AI_MODE=mock`: butonul „Testează local” trimite textul sau fragmentul ales către backendul Sleeve pentru validare. Nu contactează furnizorii, nu generează imagini sau texte și nu transcrie. Acest mod are prioritate chiar dacă există chei.

Pentru utilizare reală, numai după aprobarea politicilor de date și a bugetului, configurează în mediul **backend**:

1. Alege doar furnizorii aprobați în `SLEEVE_AI_WORKSPACE_PROVIDERS` (de exemplu `gemini` sau `gemini,groq,fal`). Lista implicită este goală. Configurează cheile separat în secret manager, nu în Git, Vue sau variabile `VITE_*`.
2. Setează `SLEEVE_AI_MODE=fal`. Acesta este numele modului extern existent, inclusiv când folosești numai Gemini sau Groq. Afectează și gateway-ul fal pentru operatori: păstrează protecțiile CLI/API existente. Workspace nu folosește tokenul de operator. Lipsa cheii sau excluderea din listă dezactivează acțiunea, fără rutare alternativă.
3. Actualizează cache-ul configurației Laravel conform procedurii de deploy și repornește procesele persistente. Folosește HTTPS, `APP_DEBUG=false`, limite de cost la furnizori și cache partajat persistent între cereri. Verifică marcajul LIVE și disponibilitatea acțiunilor fără a trimite nimic. Revenire: `SLEEVE_AI_MODE=mock`, reaplică configurația și reîncarcă pagina.

| Furnizor | Acces și model | Ce ajunge la furnizor |
| --- | --- | --- |
| Gemini | [AI Studio](https://aistudio.google.com/apikey) → `GEMINI_API_KEY`; alege un `GEMINI_MODEL` disponibil pentru `generateContent` în proiect (implicit `gemini-3.5-flash-lite`). | Doar notele tastate, maximum 2.000 de caractere, și instrucțiunea de brief, slogan și două texte în limba notelor. Maximum 1.500 de tokenuri de ieșire. |
| Groq | [Groq Console](https://console.groq.com/keys) → `GROQ_API_KEY`; `GROQ_STT_MODEL=whisper-large-v3-turbo`, cu `verbose_json` și marcaje temporale. Instalează FFprobe în PATH și PHP fileinfo. | Un fișier MP3/WAV selectat separat, maximum 60 s și 2.929 KiB. Se transmite conținutul original, inclusiv eventualele metadate audio, cu nume generic. Verifică limitele PHP și proxy pentru multipart. Cu timpi valizi, asistentul afișează o ciornă editabilă de subtitrări și descarcă SRT generat în browser. |
| fal | [Cheie fal](https://fal.ai/docs/documentation/setting-up/authentication) → `FAL_KEY`, nu `FAL_API_KEY`. Este necesar accesul la `fal-ai/flux/schnell`. | Doar descrierea tastată, maximum 2.000 de caractere. O schiță PNG de 1.000 × 1.000, nu o copertă aprobată. `FAL_EDITORIAL_MODEL` nu se folosește pentru imagine. |

## Album Engine

În [editorul de copertă](album-engine.md#making-a-cover-from-a-prompt), **Generate cover** și **Generate background** trimit direct promptul. Nu există o bifă suplimentară. Furnizorii LIVE pot taxa generarea. Verificarea și încărcarea imaginii sunt automate. O cerere aflată în lucru se reia după reîncărcarea paginii pe baza ID-ului salvat. Aprobarea albumului și salvarea copertei rămân acțiuni separate.

## Flux și limite pentru asistentul de lansare

Pentru fiecare trimitere LIVE, artistul confirmă drepturile, transferul și posibilele costuri, apoi apasă butonul furnizorului. Schimbarea datelor anulează bifarea. Textele pot fi editate și copiate, dar nu se salvează sau publică automat. Nu folosi materiale fără drepturi; elimină metadatele nedorite înainte de upload. Verifică retenția și tarifele fiecărui serviciu. La timeout verifică istoricul furnizorului înainte de a retrimite: cererea poate fi deja facturată.

La fal, fiecare **Verifică rezultatul** cere acord separat și consultă coada fără să genereze din nou. Ultimul ID de cerere per utilizator și lansare rămâne în cache cel mult o oră; o nouă trimitere îl înlocuiește, fără anularea celei vechi. Imaginea se deschide doar la clic, pe `fal.media` sau un subdomeniu. Linkul poate expira. Nu se descarcă, nu se importă și nu se publică automat.

API web cu sesiune, CSRF și control de proprietate: `GET /api/v1/releases/{releaseId}/ai` pentru opțiuni, `POST` pe sufixele `/brief`, `/cover-draft`, `/transcribe` (6 trimiteri/10 min per utilizator), respectiv `/cover-draft/{requestId}` (15 verificări/min). Corpul conține `prompt` sau `audio`; în modul extern este obligatoriu `consent=1`, inclusiv la verificare, unde este singurul câmp necesar.

Contracte oficiale: [Gemini `generateContent`](https://ai.google.dev/api/generate-content), [Groq Speech to Text](https://console.groq.com/docs/speech-to-text), [fal Queue API](https://docs.fal.ai/model-apis/model-endpoints/queue) și [FLUX Schnell](https://fal.ai/models/fal-ai/flux/schnell/api).

## Acceptare pe staging

1. Verifică separat loginul, accesul la lansare și afișarea stării LIVE pentru fiecare furnizor activat. Starea LIVE confirmă configurația, nu validitatea cheii.
2. Trimite cu acord explicit câte un input de test fără date private: note fictive la Gemini, o înregistrare scurtă autorizată la Groq și un brief abstract la fal. Confirmă textul complet, transcrierea și traseul fal `Create with Sleeve → Create from a prompt → Auto → Generate cover → afișare automată pe canvas → Save as album cover`. Reîncarcă albumul și verifică PNG-ul. Verifică încărcarea prin proxy-ul privat și faptul că reluarea nu trimite un prompt nou.
3. Rulează același traseu de album → Jackpot → export → Hub cu `SLEEVE_AI_MODE=mock`; niciun pas obligatoriu nu depinde de generare externă. Nu activa chei pe demo dacă verificarea live nu a trecut.

## Verificare fără furnizori

În `backend`, fără configurație memorată:

```sh
test ! -e bootstrap/cache/config.php && APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: DB_URL= CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync SLEEVE_AI_MODE=mock vendor/bin/phpunit --do-not-cache-result --filter 'WorkspaceAiTest|AiGatewayTest'
```

În `frontend`: `node --test tests/workspaceAi.test.ts`. Testele folosesc HTTP simulat; nu certifică disponibilitatea modelelor, facturarea sau rezultatele live.
