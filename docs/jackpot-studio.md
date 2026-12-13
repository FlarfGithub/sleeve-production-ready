# Jackpot în workspace

Deschide [workspace-ul local](http://127.0.0.1:8010/workspace#release-jackpot) după [pornirea aplicației](../QUICK_START.md). Alege lansarea. Importul din Album Engine este explicit și păstrează fișierele private. Aprobarea unui album, aprobarea unui export și publicarea Hub-ului sunt acțiuni separate.

## Primul montaj

În Studio adaugă o copertă PNG sau JPEG și un master WAV sau MP3 de cel puțin 15 secunde. Poți încărca și videoclipul muzical, o filmare de telefon, imagini de la filmări, o notă vocală sau un demo timpuriu. Folosește doar materiale autorizate. La prima deschidere fără schiță, editorul preferă masterul și coperta din ultima revizie aprobată pentru distribuția simulată. În Media poți reveni la pachetul aprobat sau alege explicit alte surse din aceeași lansare.

**Automat** oferă trei idei redabile fără apel extern. Cu piesa și coperta pornește de la grafică, titlu și Music Story. Pentru un titlu prea lung apare o alternativă grafică. O notă vocală poate deschide piesa. Filmările de telefon și BTS pot forma un jurnal de până la patru secvențe. Un videoclip de cel puțin 12 secunde permite montaj continuu. Selecția altei idei pornește de la starea de dinaintea comparației. Editarea ulterioară devine noul punct de pornire. Poți reveni prin Undo. Salvează montajul pe care vrei să-l păstrezi în Istoric.

**Chat** acceptă local textul exact pentru cardul din ultimele trei secunde. Cu Gemini configurat, butonul de propunere cere o direcție pentru montaj sau o singură schimbare. Verifică propunerea înainte să o aplici. Ultimele opt intervenții aplicate se păstrează în schița privată. Modelul primește brief, opțiuni vizuale, intervale și energie. Nu primește filmarea, textul conversațiilor trecute sau permisiunea de publicare. Groq primește numai cele trei secunde de voce selectate la apăsarea comenzii de transcriere. Ambele servicii pot implica costuri. Corectează transcrierea înainte de export.

**Timeline** păstrează primele trei secunde pentru deschiderea fiecărei variante. Urmează trei intervale comune de câte trei secunde și cardul final. Alege un interval, apoi o scenă sau un timp precis în sursă. Poți păstra cadrul întreg ori regla decupajul orizontal. Fixarea păstrează filmarea, timpul de intrare și încadrarea pe intervalul ales. Pentru un videoclip sincronizat, marchează aceeași frază în master și în filmare înainte de aliniere. Verifică manual cadrele fixate. Pista proprie a filmării rămâne oprită.

În Audio poți alege o fereastră de 15 secunde din master. Energia măsurată nu identifică automat refrenul sau ritmul. O notă vocală reduce muzica la 18% pe durata introducerii. Demo-ul timpuriu înlocuiește primele trei secunde. În Text poți introduce versurile aprobate cu timpi proprii. Modul Words adaugă treptat cuvinte în intervalul unei replici, cu minimum 200 ms pe cuvânt. Pentru un interval prea scurt afișează replica întreagă.

## Export și publicare

Din Export alege varianta urmărită sau setul A/B. În Stil poți activa și C, un intro grafic. A/B compară deschiderile pe aceeași piesă, același corp de la secunda 3, același final și aceeași destinație. Ideile din Automat sunt alternative editoriale distincte. Alege Reels, Shorts sau TikTok, completează descrierea și verifică sursele. Ghidajele de încadrare sunt orientative și nu apar în MP4.

**Aprobă și randează** salvează mai întâi schița. Serverul verifică numărul reviziei, sursele și drepturile înainte de a porni randarea. Dacă alt tab a salvat între timp, revizuiește ultima schiță din Istoric. Se păstrează ultimele 15 revizii. Repetarea aceleiași comenzi pentru aceeași revizie refolosește rezultatele și reia numai joburile eșuate. Un export anterior rămâne accesibil din selector cât timp sursele sunt autorizate.

Rezultatul include MP4 H.264/AAC de 15 secunde, 1080 × 1920, 30 fps și poster JPEG. Pentru replici sau card final există SRT și WebVTT, inclusiv când alegi MP4 fără text. Linkul de campanie este separat pentru fiecare variantă și necesită Hub publicat. Verificările pentru platformă sunt locale paginii. Publicarea, stickerele, licențele și promovarea plătită rămân în aplicația de destinație.

## Operare și verificare

- Laravel folosește discul local privat. Procesul web și workerul trebuie să vadă aceleași fișiere. Sunt necesare FFmpeg cu libx264, AAC, libass și fonturile DejaVu, plus FFprobe. Rulează workerul cu `php artisan queue:work --timeout=600` pentru coada asincronă.
- Miniaturile și fragmentele proxy de 3 secunde pentru filmări incompatibile cu browserul sunt derivate private în `jackpot-preview/v1`. Se pot regenera. Monitorizează spațiul ocupat. MP4-ul final folosește originalele. Un browser fără decodor H.264 poate necesita redarea fișierului descărcat într-un player extern.
- Rutele editorului sunt sub `/api/v1/releases/{releaseId}/jackpot`. Comanda din workspace folosește `mode=approved`, `draftVersion` și `output` (A, B, C, AB sau ABC). API-ul anterior pentru lotul automat și [demo-ul separat](../JACKPOT_DEMO_README.md) rămân compatibile.
- Testele din `JackpotEditorTest` compară cadrele decodate, sunetul, variantele și o revizie care schimbă doar finalul. Rularea locală cu SQLite și răspunsuri AI simulate nu validează PostgreSQL, workerii distribuiți, costurile sau rezultatele live.
- Profilurile orizontale, Spotify Canvas, detectarea automată a subiectului, sincronizarea automată a versurilor cântate, video sintetic și restul catalogului din [planul de producție](production-plan.md) rămân etape separate.

## Repere tehnice

[FFmpeg](https://ffmpeg.org/ffmpeg-filters.html#zoompan) documentează evaluarea zoomului pe cadre și [filtrul ASS](https://ffmpeg.org/ffmpeg-filters.html#ass) pentru subtitrare. [TikTok Business](https://ads.tiktok.com/help/article/tiktok-auction-in-feed-ads?lang=en) recomandă formatul vertical 9:16 și precizează că zona sigură depinde de descriere și de elementele plasamentului. Verifică previzualizarea nativă înainte de publicare.
