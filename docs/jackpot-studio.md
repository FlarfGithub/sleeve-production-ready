# Jackpot în workspace

Deschide [workspace-ul local](http://127.0.0.1:8010/workspace#release-jackpot) după [pornirea aplicației](../QUICK_START.md). Alege lansarea. Importul din Album Engine este explicit și păstrează fișierele private. Aprobarea unui album, aprobarea unui export și publicarea Hub-ului sunt acțiuni separate.

## Primul montaj

În Studio adaugă o copertă PNG sau JPEG și un master WAV sau MP3 de cel puțin 15 secunde. Poți încărca și videoclipul muzical, o filmare de telefon, imagini de la filmări, o notă vocală sau un demo timpuriu. Folosește doar materiale autorizate. La prima deschidere fără schiță, editorul preferă masterul și coperta din ultima revizie aprobată pentru distribuția simulată. În Media poți reveni la pachetul aprobat sau alege explicit alte surse din aceeași lansare.

**Automat** oferă trei idei redabile fără apel extern. Cu piesa și coperta pornește de la grafică, titlu și Music Story. Pentru un titlu prea lung apare o alternativă grafică. O notă vocală poate deschide piesa. Filmările de telefon și BTS pot forma un jurnal de până la patru secvențe. Un videoclip de cel puțin 12 secunde permite montaj continuu. Selecția altei idei pornește de la starea de dinaintea comparației. Editarea ulterioară devine noul punct de pornire. Poți reveni prin Undo. Salvează montajul pe care vrei să-l păstrezi în Istoric.

**Chat** acceptă local textul exact pentru cardul din ultimele trei secunde. Cu Gemini configurat, butonul de propunere cere o direcție pentru montaj sau o singură schimbare. Verifică propunerea înainte să o aplici. Ultimele opt intervenții aplicate se păstrează în schița privată. Modelul primește brief, opțiuni vizuale, intervale și energie. Nu primește filmarea, textul conversațiilor trecute sau permisiunea de publicare. Groq primește numai cele trei secunde de voce selectate la apăsarea comenzii de transcriere. Ambele servicii pot implica costuri. Corectează transcrierea înainte de export.

**Timeline** păstrează primele trei secunde pentru deschiderea fiecărei variante. Urmează trei intervale comune de câte trei secunde și cardul final. Alege un interval, apoi o scenă sau un timp precis în sursă. Poți păstra cadrul întreg ori regla decupajul orizontal. Fixarea păstrează filmarea, timpul de intrare și încadrarea pe intervalul ales. Pentru un videoclip sincronizat, marchează aceeași frază în master și în filmare înainte de aliniere. Verifică manual cadrele fixate. Pista proprie a filmării rămâne oprită.

În Audio poți alege o fereastră de 15 secunde din master. Energia măsurată oferă sugestii de fragment. Detectează pulsul estimează separat tempo-ul din variațiile energiei la 10 ms. Pentru un montaj nesincronizat care are material suficient, Taie pe ritm apropie tăieturile de la 6 și 9 s de pulsul cel mai apropiat, cu o limită de 12 cadre. Filmările oficiale și segmentele fixate păstrează timpii lor. Încadrează după mișcare calculează o poziție orizontală stabilă din contrast și mișcare. Verifică decupajul manual. O notă vocală reduce muzica la 18% pe durata introducerii. Demo-ul timpuriu înlocuiește primele trei secunde. În Text poți introduce versurile aprobate cu timpi proprii. Modul Words adaugă treptat cuvinte în intervalul unei replici, cu minimum 200 ms pe cuvânt. Pentru un interval prea scurt afișează replica întreagă.

## Formate și materiale

Creează → Formate include 24 de opțiuni din PDF și încă patru variante pentru strofă liberă, ghicirea versului, pistă izolată și repetiție urmată de concert. Sunt puncte de plecare editabile. Introdu sursele cerute în Studio. Pentru un vot între coperți se afișează coperta lansării prima, apoi alternativa. Pentru produse poți importa o simulare din aceeași lansare după confirmarea drepturilor. Citarea, data și acordul fanilor se confirmă manual. Stickerele, duetul, sondajele și permisiunile native se finalizează în aplicația de destinație.

Orașul, data și sala vin din următorul eveniment publicat și confirmat sau gratuit eligibil în Hub. Comparația VIP cere două categorii disponibile. Reminderul de vânzare cere bilete disponibile. Schimbările în datele legate de eveniment pot invalida aprobarea sau redarea publică. Refă formatul cu datele noi și aprobă din nou.

Text → Versuri aprobate acceptă LRC cu timpi sau TXT cu un rând per replică, maximum 64 KB. Textul simplu se distribuie după pulsul estimat sau la intervale egale. Verifică timpii față de vocea cântată. O strofă instrumentală sau o pistă izolată ocupă intervalul de intro de trei secunde. Piesa revine la secunda trei.

## Generare opțională

În modul live, Automat → Gemini poate propune trei montaje pe revizia salvată. Sunt trimise indicațiile, energia, timpii și identificatorii scenelor selectate. Trimiterea a cel mult opt miniaturi și a replicilor aprobate din primele trei secunde ale unei note vocale au selecții separate. Verifică fiecare propunere înainte de salvare. Plannerul respinge indicii inexistenți. O propunere legată de o revizie veche nu se aplică la cea curentă.

B-roll trimite la fal o copie redimensionată a copertei și indicațiile pentru un insert de trei secunde. Verifică starea cererii existente. Confirmă separat utilizarea pe B. Istoricul privat reține furnizorul prin model, operația, revizia, intrările și rezultatul. O cerere identică refolosește aceeași înregistrare. La o trimitere incertă verifică istoricul furnizorului înaintea altei încercări.

Am ales o limită locală estimativă de 1 USD pe lansare în 24 de ore, cu 0,010 USD pentru cele trei propuneri și 0,252 USD pentru un insert. Aceste valori din [StudioGeneration](../app/Services/Jackpot/StudioGeneration.php) sunt estimări de planificare. Factura depinde de furnizor, model și consum. Chat și transcrierea Groq au comenzi separate și nu intră în suma rezervată afișată aici. Rularea testelor folosește răspunsuri simulate.

## Export și publicare

Din Export alege varianta urmărită sau setul A/B. În Stil poți activa și C, un intro grafic. A/B compară deschiderile pe aceeași piesă, același corp de la secunda 3, același final și aceeași destinație. Ideile din Automat sunt alternative editoriale distincte. Alege Reels, Shorts sau TikTok, completează descrierea și verifică sursele. Ghidajele de încadrare sunt orientative și nu apar în MP4.

**Aprobă și randează** salvează mai întâi schița. Serverul verifică numărul reviziei, sursele și drepturile înainte de a porni randarea. Dacă alt tab a salvat între timp, revizuiește ultima schiță din Istoric. Se păstrează ultimele 15 revizii. Repetarea aceleiași comenzi pentru aceeași revizie refolosește rezultatele și reia numai joburile eșuate. Un export anterior rămâne accesibil din selector cât timp sursele sunt autorizate.

Pentru clipuri sunt disponibile MP4 H.264/AAC de 15 secunde la 30 fps și poster JPEG cu moment selectabil. Alege vertical 1080 × 1920, feed 1080 × 1350, pătrat 1080 × 1080 sau orizontal 1920 × 1080. Profilul [Spotify Canvas](https://support.spotify.com/us/artists/article/canvas-guidelines/) folosește doar coperta animată în buclă la 576 × 1024, 180 cadre în șase secunde, fără sunet, subtitrări sau CTA. Verifică separat eligibilitatea graficii pe platformă. Pentru replici sau card final există SRT și WebVTT, inclusiv când alegi MP4 fără text. Linkul de campanie este separat pentru fiecare variantă și necesită Hub publicat. Verificările pentru platformă sunt locale paginii. Publicarea, stickerele, licențele și promovarea plătită rămân în aplicația de destinație.

## Operare și verificare

- Laravel folosește discul local privat. Procesul web și workerul trebuie să vadă aceleași fișiere. Sunt necesare FFmpeg cu libx264, AAC, libass și fonturile DejaVu, plus FFprobe. Rulează workerul cu `php artisan queue:work --timeout=600` pentru coada asincronă.
- Miniaturile și fragmentele proxy de până la 3,8 secunde pentru filmări incompatibile cu browserul sunt derivate private în `jackpot-preview/v2`. Se pot regenera. Monitorizează spațiul ocupat. MP4-ul final folosește originalele. Un browser fără decodor H.264 poate necesita redarea fișierului descărcat într-un player extern.
- Rutele editorului sunt sub `/api/v1/releases/{releaseId}/jackpot`. Comanda din workspace folosește `mode=approved`, `draftVersion` și `output` (A, B, C, AB sau ABC). API-ul anterior pentru lotul automat și [demo-ul separat](../JACKPOT_DEMO_README.md) rămân compatibile.
- Testele din `JackpotEditorTest` compară cadrele decodate, sunetul, variantele și o revizie care schimbă doar finalul. Rularea locală cu SQLite și răspunsuri AI simulate nu validează PostgreSQL, workerii distribuiți, costurile sau rezultatele live.
- Pentru lansarea în producție rămân verificarea calității pe materiale autorizate, alinierea automată a versurilor cântate, urmărirea semantică a subiectului, validarea cu furnizorii live, confirmările automate prin webhook semnat și verificarea costului real. Generarea cu prezentator sintetic, publicarea automată și rezervarea de promovare plătită nu sunt oferite în editor.
- Înainte de publicare, Hub verifică sursele declarate în timeline, permisiunea și digestul. Exporturile vechi fără manifest păstrează compatibilitatea. Catalogul și API-ul de schițe sunt acoperite în [testele JS](../tests/js/jackpotCatalog.test.ts) și [testele PHP](../tests/Feature/JackpotEditorTest.php).

## Repere tehnice

[FFmpeg](https://ffmpeg.org/ffmpeg-filters.html#zoompan) documentează evaluarea zoomului pe cadre și [filtrul ASS](https://ffmpeg.org/ffmpeg-filters.html#ass) pentru subtitrare. [TikTok Business](https://ads.tiktok.com/help/article/tiktok-auction-in-feed-ads?lang=en) recomandă formatul vertical 9:16 și precizează că zona sigură depinde de descriere și de elementele plasamentului. Verifică previzualizarea nativă înainte de publicare.
