# Sleeve · scenariu de prejurizare (3 minute + 2 minute Q&A)

**HACKSTAGE 2026 · Mira Vale / „Unde scurte” = date fictive.** Folosiți [playerul offline](demo-assets/Sleeve-Stan.html), generat cu `node docs/pack-demo.mjs --verify`, pe un laptop cu sunet și browser cu Web Audio + MediaRecorder. Source-ul editabil este [docs/demo-player.html](docs/demo-player.html). Nu cere cont, server, token sau acces la servicii plătite. La deschidere începe în **V**; săgețile avansează, cifrele/literele de jos sar direct la scenă. Turul automat **R** este doar vizual; demonstrația live se operează manual.

## Firul de 3 minute

| Timp | Scenă / gest | Ce spune prezentatorul |
| --- | --- | --- |
| **0:00–0:18** | **V** · arătați fluxul din dreapta | „Sunt Eric și David, frații Stan. Sleeve ajută un artist independent să facă dintr-o singură lansare aprobată tot ce îi trebuie pentru a ajunge la fani: audio, artă, clipuri, distribuție, hub și concerte.” |
| **0:18–0:47** | **S** · ▶ Ascultă; Original → A → B; **Aprobă alegerea audio** | „Ascultăm același MP3, procesat în timp real prin EQ și compresor, și alegem cu urechea. Pentru mastering profesional căutăm un partener; ce auziți acum este un mock tehnic real, nu un serviciu automat extern.” |
| **0:47–1:12** | **A** · editați titlul ori presetul, **Aprobă revizia** | „Păstrăm imaginea originală protejată. Titlul și layoutul sunt versiuni; numai ce aprobă artistul devine sursă pentru release.” |
| **1:12–1:38** | **U** · **Publică release demo** → corectați Apple → **Importă explicit în Jackpot** | „Verificăm metadatele și vedem status separat pentru Spotify și Apple Music. Distribuția este simulată, iar importul din Album Engine în Jackpot este un gest explicit.” |
| **1:38–2:18** | **J** · schimbați rețeta sau textul; **● Exportă WebM + audio**; când apare linkul, descărcați | „Din copertă și master compunem cadre verticale live. Dacă am și un clip, îl selectez ca sursă. Playerul exportă acum un WebM cu muzică; în aplicație, workerul FFmpeg produce MP4.” |
| **2:18–2:38** | **2** · Spațiu, primele 3 s A/B | „Aceste două MP4-uri sunt exporturi FFmpeg reale. Au trei secunde cu începuturi diferite, apoi același corp și același audio. Editorul verifică durata: 15 s din masterul de 24 s.” |
| **2:38–2:52** | **X** · Deschide link B ca fan → Rezervă loc gratuit | „Clipul poartă varianta în link. Vizita și rezervarea sunt evenimente separate; artistul își aduce fanii în propriul hub și la concert. Aici contorul este o simulare offline.” |
| **2:52–3:00** | **5** · arătați site-ul, demo-ul și profilurile GitHub | „Puteți încerca Sleeve fără cont. Pentru acces la cod, trimiteți-ne numele vostru de utilizator GitHub și vă invităm ca colaboratori.” |

**Important pentru operator:** Folosiți aceleași butoane în ordinea de mai sus. La prima rulare a MP3, faceți un clic în player ca browserul să permită sunetul. Exportul WebM înregistrează 5 secunde; după încheiere apare linkul de descărcare. Dacă browserul nu suportă MediaRecorder, săriți direct la **2** și demonstrați fișierele MP4 deja verificate. Scenele **9** (ultimul start valid), **3** (90 cadre), **4** (capturi de test), **1** (coperta animată), **T/D** (echipa) sunt detalii opționale pentru întrebări. **M** comută sunetul MP4, **F** fullscreen, **H** ajutor, **C** ascunde comenzile.

## Q&A · clarificări tehnice (2 minute)

**Mastering:** două candidați sunt simulați prin EQ/comprimare Web Audio din același fișier. Nu sunt mastere exportate și nici o evaluare LUFS certificată. RoEx Tonn este un pilot posibil, fără apel live în prezentare.

**Album Engine:** proiect privat (IndexedDB/API), imagini și fișiere originale conservate, revizii cu aprobare explicită. `ready` este doar un acord privat. Distribuția către magazine și plățile sunt simulate. Nu se trimit informații sau fișiere către Spotify/Apple Music.

**Jackpot:** engine-ul backend `TimelineCompilerService` → `RenderVariantJob` → `VideoRenderService` folosește FFmpeg și asset-uri autorizate; cele două MP4-uri A/B sunt reale. Compozitorul browser din prezentare este un mock interactiv separat, care exportă WebM cu pista MP3, fără AI extern. Numai cântec + copertă înseamnă rețete artwork-led; voice-over sau filmare sunt folosite doar dacă există ca asset-uri.

**Marketing și tickets:** linkurile `/r/{opaqueId}` pot atribui vizite și rezervări în aplicația locală. Un clic nu dovedește ascultare ori retenție. Evenimentele gratuite pot avea rezervări în workspace; VIP/plata rămân simulate.

**Unde este produsul real:** `/workspace`, `/workspace/albums`, `/album-demo`, `/jackpot-demo` și `/demo` prin Laravel, conform `QUICK_START.md` și `docs/integrations.md`. Nu deschideți demo-urile API/Jackpot public pe internet. Pentru offline, prezentați exclusiv fișierul HTML portabil.
