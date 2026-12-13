# Jackpot în workspace

Deschide [workspace-ul local](http://127.0.0.1:8010/workspace/jackpot) după [pornirea aplicației](../QUICK_START.md). Alege lansarea. Importul din Album Engine este explicit și păstrează fișierele private. Aprobarea unui album, aprobarea unui export și publicarea Hub-ului sunt acțiuni separate.

## Reclamele din pagina lansării

Deschide [workspace-ul](http://127.0.0.1:8000/workspace) și alege **Lansările tale**. Creează sau selectează o lansare. În Release Studio adaugă un master de cel puțin 15 secunde și coperta. Poți și să imporți explicit o piesă aprobată din Album Engine. În **Materiale Jackpot** poți adăuga mai multe filmări sau înregistrări de același tip și le poți verifica înainte de montaj. Confirmă drepturile pentru fiecare lot.

În **Jackpot A/B** apasă **Generează A/B** pentru coperta animată. Serverul alege local o fereastră de 15 s după energia masterului. Poți descărca fiecare previzualizare din galerie sau poți deschide montajul în Studio pentru a schimba începutul în Audio și a aproba exportul la 1080 × 1920. În **Distribuție**, bifează separat generarea la trimiterea lansării. Rezultatele apar la `/workspace/albums?release=ID#release-ads`. Deschiderea paginii și aprobarea unui album nu trimit materiale la AI.

| Mod | Date trimise | Montaj | Credite și rezervă estimată |
| --- | --- | --- | --- |
| Copertă animată | Doar procesare locală | În A, șase benzi recompun coperta. În B, un vinil cu eticheta copertei iese din plic. Animația continuă pe același master de la secunda 3. Fără transcriere sau text adăugat. | 0 |
| AI Montage · Gemini | Copertă redusă, până la 16 miniaturi din maximum patru filmări, timpi, energie audio și limbă | Gemini scrie indicațiile de montaj și alege o fereastră muzicală. Al doilea apel folosește indicațiile pentru trei propuneri. Serverul validează sursele și preferă două deschideri filmate. Cu o singură copertă, mișcarea diferă între A și B. | 3 · 0,020 USD |
| Music Video · Gemini | Copertă redusă, două cadre, energie audio și o copie integrală fără sunet la 384 px și 2 fps | Pentru un videoclip de 12–600 s, Gemini scrie indicațiile, apoi alege o secvență continuă de 12 s și o altă deschidere de 3 s. Serverul caută sincronul cu masterul și reîncadrează filmările late după mișcare sau urmărirea locală disponibilă. Verifică deschiderea B și orice avertisment de sincronizare. | 3 · 0,110 USD |
| Subtitrări în Studio · Groq Whisper | Doar cu acord în Text, 12 s din sursa selectată | Verifică și aplică manual replicile în editor. Generarea din galerie și distribuție nu pornește transcrierea. | +1 · 0,001 USD |
| Story instant | Procesare locală fără AI | Copertă, titlu, artist, forma de undă și progresul redării într-un MP4 cu sunet de 15 s, 720 × 1280. Folosește accentul HEX din Hub sau culoarea extrasă din copertă. | 0 |

Poți adăuga până la 320 de caractere în **Indicații pentru Gemini**. Dacă lași câmpul gol, modelul scrie singur regia. O schimbare a indicațiilor cere un nou acord. Gemini vede evoluția energiei în cinci intervale de câte 3 s pentru fiecare fragment propus. AI Montage caută momente din întreaga filmare, preferă secvențe distincte și poate apropia tăieturile de la 6 și 9 s de pulsul detectat, în limita a 12 cadre. Păstrează tăieturile inițiale când filmarea este prea scurtă, conține un videoclip muzical în partea comună sau ritmul este incert.

Se folosește prima piesă și coperta reviziei aprobate pentru distribuție. În lipsa unei revizii se folosesc sursele alese în Studio. Opțional poți alege primele trei secunde dintr-o notă vocală, un demo, o pistă izolată sau un instrumental. Verifică sincronizarea și sensul fragmentelor înainte de export.

**Dashboardul** arată inițializarea, procesarea la furnizor, progresul randării și apoi două MP4 private 540 × 960 cu sunet și postere. Ambele au 450 de cadre la 30 fps. Doar primele 90 diferă. Workerul randează o singură dată cele 360 de cadre comune pentru pereche. Istoricul păstrează accesul la ultimele 12 perechi finalizate din revizia curentă. **Timeline**, **Chat** și **Verifică și exportă A/B** deschid proiectul în `/workspace/jackpot?release=ID`. Generarea nu modifică schița salvată. Exportul final și publicarea în Hub au aprobări separate.

**Story instant** este disponibil din dashboard și din editor, inclusiv în timpul generării A/B. În editor alege începutul fragmentului în Audio. Cele 64 de bare reprezintă energia audio a fragmentului. Cursorul avansează la 30 fps, iar înălțimea și culoarea barelor se schimbă gradual. Endpointul privat `POST /api/v1/releases/{releaseId}/jackpot/story` primește `master`, `cover` și `ms`. Necesită GD cu FreeType și fonturile DejaVu Sans. Rezultatul se reutilizează pentru aceeași combinație de surse, metadate, culoare și timp.

### Două MP4 din terminal

Din rădăcina proiectului rulează comanda cu un master local MP3 sau WAV și o copertă PNG sau JPEG. Opțiunea `--start` este exprimată în secunde, implicit 0. Trebuie să rămână cel puțin 15 s de muzică.

```sh
php artisan sleeve:jackpot-pair demo-assets/mastering-reference.mp3 demo-assets/mira.png --start=2
```

Comanda randează sincron, verifică fiecare MP4 cu FFprobe și afișează căile către `A.mp4` și `B.mp4` într-un director nou pe discul privat `local`. Nu creează lansări sau joburi și nu apelează furnizori. Varianta web folosește workerul pentru previzualizări și exporturi.

### Configurare pentru perechi automate

Coperta animată funcționează inclusiv în modul mock. Doar pentru opțiunile AI configurează pe server `SLEEVE_AI_MODE=fal`, furnizorii permiși în `SLEEVE_AI_WORKSPACE_PROVIDERS` și acreditările pentru Gemini și opțional Groq. Valoarea istorică `fal` activează modul live al aplicației. Jackpot din workspace nu trimite comenzi noi către fal. În modul mock nu apar perechi AI fictive. Sunt necesare FFmpeg, FFprobe, discul privat comun și workerul asincron. Pentru configurația uzuală folosește `QUEUE_CONNECTION=database`, `DB_QUEUE_RETRY_AFTER=2460` și `php artisan queue:work database --timeout=2400`. Pentru conexiuni sync sau null jobul folosește explicit coada database. Repornește workerul după actualizarea codului sau configurației.

Plafoanele implicite sunt 30 de credite live pe cont pe lună și 1 USD pe lansare în 24 h. Plafonul live se aplică tuturor furnizorilor din cont. Schimbarea planului simulat nu îl mărește. Valorile sunt rezerve interne, iar factura reală depinde de furnizor.

`POST /api/v1/releases/{releaseId}/distribution` acceptă opțional obiectul `jackpot` cu `mode`, `language`, `consent`, `estimate` în miimi USD și selecțiile opționale `videos`, `intro`, `direction` și `transcribe`. Modurile sunt `cover`, `assisted` și `video`. Modul `cover` cere estimare zero și exclude filmările, introducerea audio, indicațiile și transcrierea. Validarea și rezervarea au loc în aceeași tranzacție. O eroare de buget înainte de trimitere permite reluarea fără Jackpot. O eroare ulterioară la furnizor nu anulează lansarea. Pentru generare separată folosește `POST /api/v1/releases/{releaseId}/jackpot/pairs`. GET pe aceeași adresă afișează starea. O cerere identică reutilizează înregistrarea. În starea `uncertain` verifică istoricul furnizorului înainte de o nouă comandă.

## Primul montaj

În Studio adaugă o copertă PNG sau JPEG și un master WAV sau MP3 de cel puțin 15 secunde. Poți încărca și videoclipul muzical, o filmare de telefon, imagini de la filmări, o notă vocală sau un demo timpuriu. Folosește doar materiale autorizate. La prima deschidere fără schiță, editorul preferă masterul și coperta din ultima revizie aprobată pentru distribuția simulată. În Media poți reveni la pachetul aprobat sau alege explicit alte surse din aceeași lansare.

**Automat** din editor oferă propuneri Gemini pe revizia salvată, în funcție de furnizorii configurați. Pentru perechea automată folosește legătura Jackpot · A/B. Formatele și controalele manuale rămân disponibile separat.

**Chat** permite să verifici propunerea în monitor, să revii la original sau să aplici modificarea pe timeline. Pentru „Doar finalul” comparația pornește la secunda 12. Chat acceptă local textul exact pentru cardul din ultimele trei secunde. Cu Gemini configurat, butonul de propunere cere o direcție pentru montaj sau o singură schimbare. Verifică propunerea înainte să o aplici. Ultimele opt intervenții aplicate se păstrează în schița privată. Modelul primește brief, opțiuni vizuale, intervale și energie. Nu primește filmarea, textul conversațiilor trecute sau permisiunea de publicare. Pentru o notă vocală, Groq primește cele trei secunde de intro selectate la apăsarea comenzii de transcriere. Ambele servicii pot implica costuri. Corectează transcrierea înainte de export.

**Timeline** păstrează primele trei secunde pentru deschiderea fiecărei variante. Urmează trei intervale comune de câte trei secunde și cardul final. Alege un interval, apoi o scenă sau un timp precis în sursă. Poți păstra cadrul întreg ori regla decupajul orizontal. Fixarea păstrează filmarea, timpul de intrare și încadrarea pe intervalul ales. Pentru un videoclip sincronizat, marchează aceeași frază în master și în filmare înainte de aliniere. Verifică manual cadrele fixate. Pista proprie a filmării rămâne oprită.

În Audio poți alege o fereastră de 15 secunde din master. Energia măsurată oferă sugestii de fragment. Detectează pulsul estimează separat tempo-ul din variațiile energiei la 10 ms. Pentru un montaj nesincronizat care are material suficient, Taie pe ritm apropie tăieturile de la 6 și 9 s de pulsul cel mai apropiat, cu o limită de 12 cadre. Filmările oficiale și segmentele fixate păstrează timpii lor. Încadrează după mișcare calculează o poziție orizontală stabilă din contrast și mișcare. Verifică decupajul manual. O notă vocală reduce muzica la 18% pe durata introducerii. Demo-ul timpuriu înlocuiește primele trei secunde. În Text poți introduce versurile aprobate cu timpi proprii. În lipsa timpilor de la transcriere, modul Words adaugă treptat cuvinte în intervalul unei replici, cu minimum 200 ms pe cuvânt. Pentru un interval prea scurt afișează replica întreagă.

## Montaj din videoclip

În **Materiale Jackpot** încarcă un videoclip muzical de cel puțin 12 s cu drepturile confirmate. Cu un master de minimum 15 s și o copertă, **Editează videoclipul** apare în galerie, la fișier și în panoul Creează. Randarea păstrează masterul ca pistă muzicală. Sunetul sursei video este disponibil pentru comparație și transcriere.

| Format | Primele 3 s | Secundele 3–12 |
| --- | --- | --- |
| Reclame A/B | A pornește la marcajul ales. B arată alt moment din filmare. | Ambele continuă din A, pe același audio. |
| Reel | Începutul fragmentului ales | Continuarea fragmentului |
| Din culise | O filmare BTS sau de telefon | Videoclipul de la marcajul A plus 3 s |
| Comentariu | O notă vocală peste muzica redusă | Videoclipul și masterul |

1. Alege o miniatură, marchează poziția curentă din player sau introdu timpul în secunde. FFmpeg detectează tăieturile pe toată filmarea. Panoul păstrează până la 32 de momente la distanță de minimum 650 ms. Marcajul B este o sugestie vizuală și poate să nu coincidă cu mișcarea buzelor.
2. **Sincronizează local** compară 12 s de sunet din filmare cu variațiile de amplitudine din prima oră a masterului. Caută la 50 ms și ajustează la 10 ms. Scorul este o corelație, fără garanția sincronizării versurilor. Când pista lipsește, pasajul se repetă sau rezultatul este incert, verifică manual ambele poziții.
3. **Fragmente sugerate** combină energia primelor trei secunde, energia întregului fragment și numărul de schimbări de scenă. Sunt până la trei sugestii, distanțate cu minimum trei secunde. Folosesc decalajul curent. Repetă sincronizarea dacă filmarea are pauze față de master. Alege **Cadru întreg** sau **Umple 9:16**, apoi Reels, Shorts sau TikTok. Formatul este vertical, 1080 × 1920. Obiectivul alege textul cardului de la 12 la 15 s. Destinația linkului se configurează separat în Hub. Verifică în Media cadrele fixate și decupajul. Montajul e reversibil prin Undo.
4. În **Text → Subtitrări AI** poți porni fără versuri scrise. Salvează revizia și selectează masterul sau pista videoclipului. Pista video este eligibilă când A și corpul sunt 12 s continue din același fișier, fără tăieturi deplasate sau intro audio. Pentru celelalte montaje se folosește masterul. După acord, Groq Whisper primește exclusiv cele 12 s selectate ca WAV mono la 16 kHz. O transcriere nouă costă un credit. Aceeași analiză reușită pentru același artist, fișier, interval și model rămâne în cache 24 h.
5. Ascultă și corectează frazele propuse. Aplicarea înlocuiește subtitrările din montaj. Sunt acceptate până la 16 rânduri de maximum 42 de caractere. **Words** redă timpii disponibili ai cuvintelor în monitor și MP4. Mutarea întregului rând păstrează distanțele. Schimbarea numărului de cuvinte sau a limitelor individuale ale rândului revine la distribuția uniformă. SRT și VTT conțin frazele complete. Aprobarea randării și publicarea sunt separate.

### Montaj automat și regie vizuală

**Montaj automat** compară pozițiile audio și folosește fragmentele compatibile. În primele zece minute de master, analiza locală caută 12 s care se repetă la cel puțin 13 s distanță. Compară clasele de înălțime și distribuția spectrală la fiecare jumătate de secundă. Un pasaj repetat poate fi refren, strofă sau instrumental. Sugestiile sunt orientative. Dacă sunetul lipsește sau potrivirea e incertă, reglează manual marcajele și folosește butonul de creare.

**Regie vizuală → Gemini** cere o revizie salvată și acord separat. Pregătește un MP4 privat fără audio sau metadate de intrare, de cel mult 384 px pe latura lungă, la 2 cadre pe secundă. Acceptă o singură filmare de 12 s până la 10 minute și maximum 12 MB pentru copia redusă. Furnizorul primește copia pe toată durata clipului. Două credite și o rezervă internă de 0,100 USD pe lansare se înregistrează înainte de procesare. Aceasta este o rezervă de buget, fără promisiuni despre tariful furnizorului. Aceeași solicitare se reutilizează pentru revizia salvată. Verifică descrierea și intervalele sugerate înainte de a aplica montajul. Filmările lungi rămân disponibile pentru montaj local.

**Urmărește subiectul** folosește local [OpenCV YuNet](https://github.com/opencv/opencv_zoo/tree/main/models/face_detection_yunet) la 6 cadre/s. Calculează poziția feței principale și folosește mișcarea când nu găsește o față. Nu identifică persoana. Verifică scenele de grup, schimbările rapide și ocluziile. Cele șapte poziții per secvență sunt interpolate la fiecare jumătate de secundă în monitor și la randarea verticală. Editarea focalizării sau schimbarea intervalului în Media trece la control manual. Cadrele fixate sunt păstrate.

**Salvează și deschide subtitrările** pregătește etapa de verificare a fragmentului audio. **Atenuează acompaniamentul local** aplică o mască spectrală calculată din cadre similare și din diferența dintre canale. Pentru voci procesate, compară rezultatul cu pista originală. Fiecare mod are propria intrare în cache. Masterul exportat rămâne intact. Trimiterea la Groq cere un acord suplimentar.

Pentru A/B, dacă ambele variante ale aceluiași proiect au minimum 100 de vizite în Hub, o rată diferită de clic și deschiderea mai performantă provine din clipul ales, panoul afișează valorile CTR. Se poate refolosi poziția respectivă în B. Montajul local automat o preferă atunci când rămâne diferită de A. Comparația este descriptivă. Linkurile site-ului și alte proiecte sunt excluse. Nu se trimit date despre vizitatori la Gemini.

### Referințe GitHub

Am folosit [AutoClip](https://github.com/artbyjazi/autoclip) pentru selecția și revizuirea fragmentelor, [auto-editor](https://github.com/WyattBlue/auto-editor) pentru analiza semnalului și [PySceneDetect](https://github.com/Breakthrough/PySceneDetect/blob/main/scenedetect/detectors/adaptive_detector.py) pentru distanțarea tăieturilor. [Whisper](https://github.com/openai/whisper/blob/main/whisper/timing.py), [WhisperX](https://github.com/m-bain/whisperX), [faster-whisper](https://github.com/SYSTRAN/faster-whisper) și [Lyrics Transcriber](https://github.com/nomadkaraoke/python-lyrics-transcriber) au orientat lucrul cu timpii cuvintelor și corectarea textului. Implementarea folosește FFmpeg local și integrarea Groq din Sleeve. Aceste proiecte sunt referințe de proiectare și nu necesită instalare.

## Formate și materiale

Creează → Formate include 24 de opțiuni din PDF și încă patru variante pentru strofă liberă, ghicirea versului, pistă izolată și repetiție urmată de concert. Sunt puncte de plecare editabile. Introdu sursele cerute în Studio. Pentru un vot între coperți se afișează coperta lansării prima, apoi alternativa. Pentru produse poți importa o simulare din aceeași lansare după confirmarea drepturilor. Citarea, data și acordul fanilor se confirmă manual. Stickerele, duetul, sondajele și permisiunile native se finalizează în aplicația de destinație.

Orașul, data și sala vin din următorul eveniment publicat și confirmat sau gratuit eligibil în Hub. Comparația VIP cere două categorii disponibile. Reminderul de vânzare cere bilete disponibile. Schimbările în datele legate de eveniment pot invalida aprobarea sau redarea publică. Refă formatul cu datele noi și aprobă din nou.

Text → Versuri aprobate → Sincronizează cu vocea folosește opțional [Groq Whisper](https://console.groq.com/docs/speech-to-text). După salvare și consimțământ se trimit doar primele 12 secunde ale fragmentului de master ales, în WAV mono la 16 kHz. Textul versurilor rămâne în browser în timpul analizei. Alinierea potrivește cuvintele în ordine, păstrează diacriticele originale și cere potrivirea a cel puțin două treimi din fiecare rând. Verifică propunerea înainte să aplici timpii. O voce foarte procesată sau versurile repetate pot necesita corecții. Cuvintele din stilul Words continuă să apară la intervale egale în interiorul fiecărui rând.

Text → Versuri aprobate acceptă LRC cu timpi sau TXT cu un rând per replică, maximum 64 KB. Textul simplu se distribuie după pulsul estimat sau la intervale egale. Verifică timpii față de vocea cântată. O strofă instrumentală sau o pistă izolată ocupă intervalul de intro de trei secunde. Piesa revine la secunda trei.

### Instalarea analizei locale

În rădăcina proiectului rulează `sh scripts/setup-jackpot-analysis.sh` cu Python 3.14, pip cu suport pentru `--python`, curl și sha256sum. Scriptul instalează versiunile testate de NumPy și OpenCV în `storage/app/jackpot-env`, verifică SHA-256 pentru YuNet și păstrează licența MIT. Acest director este privat și se pregătește la instalare. Nu este necesar pentru exporturile deja salvate sau controalele manuale. FFmpeg și FFprobe sunt obligatorii.

## Generare opțională

În modul live, Automat → Gemini poate propune trei montaje pe revizia salvată. Alege până la patru filmări din aceeași lansare. Plannerul alternează între surse când alege cele opt scene candidate. Sunt trimise indicațiile, energia, timpii și identificatorii scenelor selectate. Serverul verifică scenariile primite prin [răspunsuri structurate Gemini](https://ai.google.dev/gemini-api/docs/structured-output) înainte de previzualizare. Trimiterea a cel mult opt miniaturi și a replicilor aprobate din primele trei secunde ale unei note vocale au selecții separate. Verifică fiecare propunere înainte de salvare. Plannerul respinge indicii inexistenți. O propunere legată de o revizie veche nu se aplică la cea curentă.

O cerere de trei propuneri din editor rezervă 0,010 USD. Istoricul păstrează revizia, intrările și rezultatul. Cererile identice reutilizează înregistrarea. Pentru cererile vechi de insert se păstrează doar recuperarea și importul privat.

## Export și publicare

Din Export alege varianta urmărită sau setul A/B. În Stil poți activa și C, un intro grafic. A/B compară deschiderile pe aceeași piesă, același corp de la secunda 3, același final și aceeași destinație. Ideile din Automat sunt alternative editoriale distincte. Alege Reels, Shorts sau TikTok, completează descrierea și verifică sursele. Ghidajele de încadrare sunt orientative și nu apar în MP4.

**Aprobă și randează** salvează mai întâi schița. Serverul verifică numărul reviziei, sursele și drepturile înainte de a porni randarea. Dacă alt tab a salvat între timp, revizuiește ultima schiță din Istoric. Se păstrează ultimele 15 revizii. Repetarea aceleiași comenzi pentru aceeași revizie refolosește rezultatele și reia numai joburile eșuate. Un export anterior rămâne accesibil din selector cât timp sursele sunt autorizate.

Pentru clipuri sunt disponibile MP4 H.264/AAC de 15 secunde la 30 fps și poster JPEG cu moment selectabil. Alege vertical 1080 × 1920, feed 1080 × 1350, pătrat 1080 × 1080 sau orizontal 1920 × 1080. Profilul [Spotify Canvas](https://support.spotify.com/us/artists/article/canvas-guidelines/) folosește doar coperta animată în buclă la 576 × 1024, 180 cadre în șase secunde, fără sunet, subtitrări sau CTA. Verifică separat eligibilitatea graficii pe platformă. Pentru replici sau card final există SRT și WebVTT, inclusiv când alegi MP4 fără text. Linkul de campanie este separat pentru fiecare variantă și necesită Hub publicat. Verificările pentru platformă sunt locale paginii. Publicarea, stickerele, licențele și promovarea plătită rămân în aplicația de destinație.

## Operare și verificare

- Laravel folosește discul local privat. Procesul web și workerul trebuie să vadă aceleași fișiere. Sunt necesare FFmpeg cu libx264, AAC, libass și fonturile DejaVu, plus FFprobe. Rulează workerul cu `php artisan queue:work --timeout=600` pentru coada asincronă.
- Miniaturile și fragmentele proxy de până la 3,8 secunde pentru filmări incompatibile cu browserul sunt derivate private în `jackpot-preview/v2`. Se pot regenera. Monitorizează spațiul ocupat. MP4-ul final folosește originalele. Un browser fără decodor H.264 poate necesita redarea fișierului descărcat într-un player extern.
- Rutele editorului sunt sub `/api/v1/releases/{releaseId}/jackpot`. Comanda din workspace folosește `mode=approved`, `draftVersion` și `output` (A, B, C, AB sau ABC). API-ul anterior pentru lotul automat și [demo-ul separat](../JACKPOT_DEMO_README.md) rămân compatibile.
- Testele din `JackpotEditorTest` compară cadrele decodate, sunetul, variantele și o revizie care schimbă doar finalul. Rularea locală cu SQLite și răspunsuri AI simulate nu validează workerii distribuiți, costurile sau rezultatele live.
- Pentru lansarea în producție rămân verificarea calității pe materiale autorizate, alinierea automată a versurilor cântate, urmărirea semantică a subiectului, verificarea livrării reale a notificărilor semnate și a costului facturat. Generarea cu prezentator sintetic, publicarea automată și rezervarea de promovare plătită nu sunt oferite în editor.
- Înainte de publicare, Hub verifică sursele declarate în timeline, permisiunea și digestul. Exporturile vechi fără manifest păstrează compatibilitatea. Catalogul și API-ul de schițe sunt acoperite în [testele JS](../tests/js/jackpotCatalog.test.ts) și [testele PHP](../tests/Feature/JackpotEditorTest.php).

## Verificare live din 13 decembrie 2026

Cu materiale sintetice, primul apel Gemini a creat indicațiile de montaj, iar al doilea a selectat deschiderile de la 0 și 12 s. Sincronizarea cu masterul a reușit. Groq a întors 47 de cuvinte cu timpi. În MP4-urile A/B au diferit primele 90 de cadre. Următoarele 360 și fluxul AAC au coincis. Rezerva estimată pentru acest test a fost 0,111 USD.

Pentru ambele cereri Gemini, opțiunea fără text se transmite ca `none` și se convertește la text gol după validare. Un șir gol în lista de opțiuni produce HTTP 400. Testele de regresie verifică schema transmisă și textul final primit în editor.

## Repere tehnice

[FFmpeg](https://ffmpeg.org/ffmpeg-filters.html#zoompan) documentează evaluarea zoomului pe cadre și [filtrul ASS](https://ffmpeg.org/ffmpeg-filters.html#ass) pentru subtitrare. [TikTok Business](https://ads.tiktok.com/help/article/tiktok-auction-in-feed-ads?lang=en) recomandă formatul vertical 9:16 și precizează că zona sigură depinde de descriere și de elementele plasamentului. Verifică previzualizarea nativă înainte de publicare.
