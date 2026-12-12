# Sleeve pe scena HACKSTAGE 2026

**Un proiect creat de frații Stan, Stan David și Stan Eric (flarf).** Amândoi scriu cod. Eric este programator full-stack, pasionat de AI, de felul în care oamenii iau decizii și de marketing. David este olimpic și abordează informatica prin matematică, algoritmică și programare de concurs.

[Textul integral de repetat și indicațiile pentru operator](../DEMO_SCRIPT.md) · [Playerul local](demo-player.html) · [Rularea aplicației](live-implementation.md)

## 1. Ideea pe care o ține minte sala

**La care dintre cele două clipuri v-ați opri?** Eric lasă publicul să aleagă din instinct. David arată ce putem măsura după o alegere. La 0:35 Eric arată cifra zero în câmpul Audio start. La 2:36 David revine la el și întreabă până unde se poate muta începutul clipului. Publicul poate face singur calculul.

Pentru lansarea fictivă „Unde scurte” a Mirei Vale, Sleeve pornește de la master și copertă, produce două clipuri verticale de 15 secunde și îi permite artistei să distribuie linkuri separate spre aceeași pagină. A păstrează coperta fixă. B începe cu un zoom și un chenar turcoaz timp de trei secunde. Putem vedea prin ce link au venit accesările.

| Parte | Cine vorbește | Cine operează | Ce rămâne pe ecran |
|---|---|---|---|
| I · 0:00–1:50 · 110 s | Stan Eric, **The Marketer** | David | De la decizia artistei la pagina pe care Eric o deschide prin linkul B |
| II · 1:50–3:40 · 110 s | Stan David, **The Technician** | Eric | Contorul B, limita de 9 secunde și comparația celor 450 de cadre |
| 3:40–4:00 · 20 s | Rezervă comună | Eric | Întrebarea finală peste imaginea de concert |

**O singură predare la 1:50.** Eric spune „Și acum, să explicăm mai în detaliu partea tehnică. Îi dau cuvântul fratelui meu, David. Ce a înregistrat Sleeve când am deschis linkul?” David răspunde „Hai să verificăm.” Eric apasă Refresh. Cei doi schimbă locurile și fiecare lucrează cu ce a construit celălalt.

### Frații Stan, văzuți prin codul lor

| Cine | Un exemplu din GitHub | Contribuția din Sleeve pe care o arătăm |
|---|---|---|
| **Eric** · flarf · [FlarfGithub](https://github.com/FlarfGithub) | În [MovieRoll](https://github.com/FlarfGithub/movieroll), Eric a legat selecția unui film de o rolă animată. În [use-reel-sound.ts](https://github.com/FlarfGithub/movieroll/blob/b91a9b87b9982a52374e9456aa1869cdb27f79ee/src/hooks/use-reel-sound.ts#L82-L98), trecerea unui afiș și rezultatul final au sunete distincte, sintetizate cu Web Audio. | În [Workspace.vue](../frontend/src/pages/Workspace.vue), parametrul `maxCue` limitează câmpul Audio start. Funcția `generate` convertește secundele în milisecunde. Eric a scris și [integrarea fal](../backend/app/Services/Ai/FalGateway.php) pentru operații precum `cover-draft` și [testele cu răspunsuri simulate](../backend/tests/Feature/AiGatewayTest.php). Vezi contribuțiile `8d0a91d` și `751ffbb`. |
| **David** · [Flofy-Dev](https://github.com/Flofy-Dev) | În propriul fork al [proiectului de compilare a nucleului Android](https://github.com/Flofy-Dev/aosp_kernel_gki_builder/commit/9e181eec4077a5877d0a708462c5a251d7a899f8), David a modificat dependențele folosite de GitHub Actions pentru Android 14. | În [TimelineCompilerService](../backend/app/Services/Jackpot/TimelineCompilerService.php), David calculează ultimul start permis, verifică materialele și compune două începuturi de 3 s cu același rest de 12 s. [VideoRenderService](../backend/app/Services/Jackpot/VideoRenderService.php) verifică succesiunea segmentelor și durata totală. Vezi contribuția `4e9545f`. |

**Unde se întâlnesc contribuțiile.** Eric a scris și cod pe server. Unul dintre testele sale cere 999 de imagini și verifică dacă integrarea fal trimite o cerere pentru una singură. David a lucrat și cu AI. În [GeminiProvider](../backend/app/Services/Ai/GeminiProvider.php), metoda `suggestHooks` descrie cum trebuie să arate o sugestie de început, cu sursă, timp, descriere și scor. Aceste exemple pot fi discutate la întrebări. În cele două MP4-uri proiectate, startul a fost ales manual.

**Cum le folosim pe scenă.** „The Marketer” și „The Technician” sunt rolurile din prezentare. La T, publicul vede două nume și două întrebări despre același clip. Eric arată unde alege artista începutul. David demonstrează ce face algoritmul dacă artista îl mută cu o secundă prea târziu. Exemplele din proiectele anterioare sunt pentru conversația cu juriul. Orientarea spre AI și experiența olimpică fac parte din prezentarea personală a fraților. GitHub documentează contribuțiile la cod.

**Dacă vă întreabă cum lucrați împreună**, Eric poate spune „Când Mira își alege fragmentul, eu limitez în formular secunda de la care poate porni.” David completează „Eu verific aceeași limită la montaj. Dacă apare și o filmare, calculez cât material avem din fiecare sursă și iau limita mai mică.” În proiectul prezentat folosim o copertă statică.

## 2. Ce preluăm din cercetare

| Referință și moment de urmărit | Alegerea de regie pentru Sleeve |
|---|---|
| La [PDC 2003, Microsoft](https://learn.microsoft.com/en-us/shows/pdc-2003/), Bill Gates îi predă scena lui Hillel Cooperman. Mai târziu, Cooperman îndreaptă atenția spre calculatorul lui Craig Beilinson înainte să partajeze o imagine, iar Craig verifică fișierul. Vezi [transcrierea demonstrației Longhorn](https://docs.google.com/document/d/11rNIgcaDLOrEMeItfH3vTeMcFM7Zcyw5BFZl4RkS-gA/edit), pasajul „Share with Craig”, și [proveniența arhivei](https://longhorn.ms/hillel-demoes-longhorn-extended-cut/). | **Acțiune pe un ecran, efect pe celălalt.** La 1:17 Eric cere să urmărim contorul B. După clic, David verifică efectul în contul artistei. Două file sunt suficiente. Păstrați aceeași fereastră de proiecție când schimbați vorbitorul. |
| În prezentarea [iPhone la Macworld 2007](https://singjupost.com/steve-jobs-iphone-2007-presentation-full-transcript/), Steve Jobs întreabă cum parcurgi lista artiștilor și lasă gestul să dea răspunsul. La primul apel, Jony Ive și Phil Schiller devin parte din demonstrație. [Apple descrie produsul lansat în acea zi](https://www.apple.com/newsroom/2007/01/09Apple-Reinvents-the-Phone-with-iPhone/). | **Eric conduce prin curiozitate.** La „acum”, pornește muzica. Lasă publicul să decidă înainte de a spune că preferă B. Când îl cheamă pe David, acesta are deja o acțiune de verificat. Păstrați umorul vostru de frați. |
| [Kevin Hale, Y Combinator](https://www.ycombinator.com/blog/how-to-design-a-better-pitch-deck/) discută lizibilitatea din ultimul rând și dificultatea capturilor de interfață în prezentări scurte. | **Spuneți ce trebuie privit.** Măriți zona Campaign links, citiți valoarea inițială și arătați chenarul turcoaz care dispare la secunda 3. La repetiție, cineva din ultimul rând trebuie să poată spune ce s-a schimbat. |
| [TikTok Ads Manager, About Split Testing](https://ads.tiktok.com/resources/help/article/split-testing?lang=en) descrie cum separăm grupurile, păstrăm celelalte condiții constante și verificăm semnificația statistică a diferenței. | **„A câștigat B?”** Lăsați o secundă de tăcere. Zece deschideri făcute de Eric ar însemna zece accesări de la un singur om. Votul sălii și contorul au scopuri diferite. Validarea pe platformă este o etapă viitoare. |

### Criteriile care schimbă demonstrația

[Pagina HACKSTAGE](https://www.hackstage.ai/) cere la Jackpot conținut automat în stil UGC pentru TikTok și Instagram. Alegem **Tools for Artists & Talents**. Demonstrăm o singură rețetă, *moving sleeve*, un clip construit din copertă și muzică. Materiale filmate de artist, montaj automat după voce sau versuri și alte formate UGC rămân propuneri. Dacă sunteți întrebați ce ați încerca în continuare, propuneți să comparați o filmare verticală de la repetiții cu aceeași copertă pe aceleași trei secunde.

Conform [regulamentului, art. 2.2, 5.5–5.6 și 6.2–6.3](https://hackstage.ai/rules), predarea este până la **13 decembrie 2026, 10:00, ora Bucureștiului**. Demo-urile echipelor selectate încep de la ora 11:00, în funcție de programul anunțat. Limitele sunt **4 minute de prezentare și 3 minute pentru întrebări**. Pentru evaluarea intermediară folosiți [scenariul de un minut](../DEMO_SCRIPT.md#evaluarea-la-masă-30--30-de-secunde).

| Criteriu | Pondere | Ce vede juriul |
|---|---:|---|
| Impact | 30% | Eric pornește de la problema lansării de vineri. David propune să măsoare timpul până la aprobarea a două clipuri. |
| Funcționalitate | 25% | Generate A/B, două MP4-uri, accesarea prin B și contorul după Refresh. |
| Originalitate | 20% | Aceleași materiale artistice, o diferență vizibilă și linkuri distincte pe variante. |
| Aplicabilitate | 15% | Artistul alege ce publică. Pilotul compară timpul și costul cu munca de azi. |
| Prezentare | 10% | Întrebarea din deschidere revine la final. Ambii frați arată ceva verificabil. |

Impactul și funcționalitatea însumează 55% și decid primele departajări. Păstrați demonstrația în aplicație chiar dacă asta înseamnă să tăiați votul. Secțiunea de întrebări frecvente a evenimentului cere folosirea AI. Art. 5.2 și 9 din regulament acoperă declararea contribuțiilor și marcarea materialelor. Menționați instrumentele folosite efectiv, inclusiv [coperta creată cu AI](demo-visuals.md), și asistența la cod sau prezentare. În această rețetă, FFmpeg produce clipurile după reguli explicite. Cererea de generare din Workspace folosește coperta deja pregătită. Modulul fal este separat de acest traseu.

## 3. Regia celor două părți

| Timp | Semnalul vorbitorului | Ce face celălalt frate |
|---|---|---|
| 0:00–0:13 | Eric spune „chiar acum” | David pornește B. Exact trei secunde de muzică și o pauză. |
| 0:13–0:35 | „Eu sunt Eric, online flarf.” | David apasă T. Numele, conturile GitHub și cele două întrebări intră pe rând. |
| 0:35–0:55 | „Las zero și generez” | Fila 2. Arătați 0 din Audio start. David apasă Generate A/B previews o dată și urmărește numărul noului proiect. |
| 0:55–1:17 | „Priviți” | Fila 1, tasta 2 și Spațiu. Două MP4-uri pregătite, un singur sunet. Eric cere votul înainte de a spune ce preferă. |
| 1:17–1:36 | „Țineți minte numărul” | Fila 3, rândul B. Fila 4, un singur clic pe linkul de campanie. |
| 1:36–1:50 | „Îi dau cuvântul fratelui meu, David.” | Fila 1, D. Lumina trece la David. El preia microfonul, Eric preia laptopul. |
| 1:50–2:10 | „Hai să verificăm.” | Eric revine la fila 3, apasă Refresh în Hub și arată rândurile aceluiași proiect. |
| 2:10–2:36 | „A câștigat B?” | David arată spre Eric la contraexemplu. Cele zece deschideri rămân ipotetice. |
| 2:36–3:03 | „Cât de târziu putem începe?” | Fila 1, tasta 9. Așteptați un răspuns, apoi → la „La nouă” și → la „La zece”. |
| 3:03–3:23 | „La 30 de cadre pe secundă” | Tasta 3. La „În B”, → pentru 45. La „Am comparat”, → pentru 90. La ultima propoziție, fila 2, arătați starea noului proiect. |
| 3:23–3:40 | „Cu ce trei secunde ați începe?” | Fila 1, tasta 5 la ultima întrebare. Frații stau unul lângă celălalt. |

**Ritm de repetiție.** Fiecare are 175 de cuvinte în replicile de bază. La 120 de cuvinte pe minut, textul ocupă aproximativ 88 de secunde de persoană. Rămân circa 22 de secunde fiecăruia pentru muzică, pauze și operare. Este o estimare de lucru. Cronometrați de la prima silabă, inclusiv schimbul de microfon. Păstrați la vedere doar reperele 0:55, 1:50, 2:36 și 3:23.

## 4. Pregătirea concretă

### Fișiere și comenzi

- **Pe laptopul de repetiție**, deschideți direct în browser fișierul local `demo-assets/Sleeve-Stan.html`. Are incluse clipurile, imaginea de concert, fonturile și două capturi din test. După schimbări în player, rulați `node docs/pack-demo.mjs --verify` din rădăcina proiectului. Cu FFmpeg și ffprobe instalate, comanda verifică duratele, compară cadrele și sunetul, apoi reface copia portabilă. Pentru al doilea laptop ajunge această copie. Aplicația live rulează separat.
- [Versiunea cu surse separate](demo-player.html) folosește din `demo-assets/` cele patru clipuri `stan-social-*.mp4` și `jackpot-creative-*.mp4`, plus cele trei mostre `mastering-*.mp3`. Acestea sunt incluse în Git pentru prezentarea publică de la `/prezentare`. Pentru copia portabilă cu verificare completă păstrați local și capturile `before.png` și `after.png`, măsurătorile `mastering-preview-measurements.json` și clipurile `jackpot-ai-A.mp4` și `jackpot-ai-B.mp4`.
- **R** sau butonul **Auto** pornește turul de 44 s pentru repetiție. R din nou sau Esc îl oprește. Dacă schimbați fila, playerul oprește turul și sunetul. Pe scenă păstrați controlul manual.
- **1** arată B, **T** prezintă echipa, **2** arată A și B. **Spațiu** redă primele trei secunde sau oprește redarea, iar **P** pornește toate cele 15 secunde. Așteptați o secundă după 2 pentru ca cele două clipuri să ajungă în poziție.
- **D** declanșează predarea scenei de la Eric la David. **5** deschide ultimul slide cu site-ul, interfața demo și profilurile GitHub. Din copia portabilă, aceste linkuri necesită internet.
- **← / →** sau **Page Up / Page Down** parcurg turul manual, inclusiv reperele intermediare. În modul 9, opririle sunt 0, 9 și 10 secunde. În modul 3, contorul trece de la 0 la 45 și apoi la 90. **C** ascunde sau afișează comenzile. **M** comută sunetul, **H** deschide ajutorul. **F** mărește doar playerul. La treceri între file, folosiți modul de ecran complet al browserului, de exemplu F11 pe laptopul Linux.
- Testați sunetul prin HDMI. Ambele clipuri pornesc la cerere, numai B emite sunet. Opriți notificările, folosiți date fictive și testați din ultima bancă. Păstrați tokenurile și parolele conturilor în afara materialelor publice. Capturile incluse provin dintr-o instanță locală temporară.

### Proiectul pregătit și generarea de pe scenă

1. Urmați [instrucțiunile pentru aplicația Inertia](live-implementation.md#run-locally). Folosiți un cont de test verificat cu numele Mira Vale, `/workspace`, workerul de randare și FFmpeg. Paginile publice de marketing, `/demo` și modul standalone au alte scopuri.
2. Creați un single „Unde scurte”. Încărcați masterul de test [demo.mp3](../frontend/src/demo.mp3) și versiunea PNG a [copertei](../frontend/src/assets/mira.webp), disponibilă local în `demo-assets/mira.png`. Formularul acceptă PNG sau JPEG pentru copertă. Folosiți numai materiale pentru care aveți permisiune de folosire și de proiecție. Numele de scenă și data lansării fac parte din poveste.
3. Cu începutul audio la 0, generați **P**, proiectul de repetiție. După două stări Completed, verificați ambele descărcări. În Hub apăsați Refresh, alegeți B din P la Public preview și publicați pe instanța locală doar dacă aveți acordul necesar. Creați câte un Campaign link pentru A și B din P. Fiecare link indică sursa, iar ambele au aceeași destinație publicată.
4. Salvați exact linkul B care începe cu `/r/`. Un acces direct la `/hub/` ocolește contorul campaniei. Dacă schimbați clipul publicat sau linkurile de streaming ori retrageți pagina, legăturile existente devin invalide. Dacă faceți asta, recreați linkurile și favoritul. Notați valorile inițiale după repetiție. Se pot afla deja peste zero.
5. La 0:35, porniți **G**, un proiect nou cu aceleași materiale. Între timp, folosiți exporturile pregătite în player și linkurile lui P. Comparați la repetiție începutul lui B din P cu cel din player. În ambele trebuie să apară zoomul și chenarul turcoaz. Când reveniți la G, căutați noul număr de proiect, fiindcă P poate avea deja două butoane de descărcare. Nu republicați Hub în timpul prezentării.
6. La 1:50 verificați diferența pentru P. Într-un test controlat, un singur GET pe B produce o accesare suplimentară la B. Dacă valorile se schimbă altfel, citiți ce apare și arătați capturile cu eticheta lor. Evitați distribuirea linkului către toată sala înainte de probă.

### Două repetiții scurte

- **Prima cu aplicația pornită.** David urmărește timpul lui Eric, Eric pe al lui David. Verificați ce se întâmplă cu focusul după Ctrl+1, apoi 2, apoi Spațiu. Folosiți o singură fereastră și cele patru file din scenariu.
- **A doua fără aplicație.** Folosiți numai fișierul portabil și spuneți că arătați o repetiție înregistrată. Testați și M pentru situația în care sala nu are sonorizare. Parcurgeți [replicile de rezervă](../DEMO_SCRIPT.md#dacă-planul-se-schimbă). La final întrebați un coleg ce a măsurat contorul B.

## 5. Fișa tehnică a lui David

### Ultimul start valid

Fie `D` durata piesei și `s` punctul de pornire. Pentru un clip de 15 s, testul este `0 ≤ s` și `s + 15 ≤ D`. Eric arată câmpul în secunde întregi. David calculează limita în milisecunde. În ambele cazuri, piesa demo se termină la secunda 24.

| Comandă | Ce vede sala | Calculul lui David |
|---|---|---|
| 9 | Selecția începe la 0, ca în interfața lui Eric | Rămân 24 s de muzică pentru un clip de 15 s. |
| → | Selecția ajunge exact la capătul formei de undă | 9 + 15 = 24. Egalitatea e permisă. |
| → | O secundă apare hașurată dincolo de piesă | 10 + 15 = 25. Ar lipsi ultima secundă. |

**Întrebare de departajare.** „Dacă piesa are exact 15 secunde?” Singura poziție permisă este 0. Sub 15 s nu există nicio poziție validă. Pentru o sursă video, [compilatorul](../backend/app/Services/Jackpot/TimelineCompilerService.php) ia și limita impusă de durata filmării. În traseul prezentat avem doar master și copertă.

### Ce diferă în cele două fișiere

**3 × 30 = 90 de cadre.** În A coperta stă pe loc. În B, primele 90 de cadre au chenar turcoaz și zoom progresiv. Tasta 3 pornește contorul de la 0. Cu → ajungeți la 45 de cadre parcurse, după 1,5 s. Încă un → îl duce la 90, când începe partea comună. Contorul arată câte cadre au trecut. În fișierele verificate, cadrele 0–89 diferă și cadrele 90–449 coincid.

**Dacă juriul cere algoritmul**, David poate spune „Țin un cursor la sfârșitul ultimului segment. Următorul trebuie să înceapă exact acolo. După trei, nouă și încă trei secunde, cursorul trebuie să fie la 15. Orice gol sau suprapunere oprește randarea.” Verificarea continuității parcurge o dată lista de segmente. Pentru `n` segmente, verificarea are timp liniar și folosește un singur cursor. Codarea video are un cost separat.

| Întrebare tehnică | Unde se poate verifica |
|---|---|
| Cine alege fragmentul? | Artistul alege startul în [Workspace](../frontend/src/pages/Workspace.vue). [JackpotController](../backend/app/Http/Controllers/JackpotController.php) validează sursele, apartenența la lansare, acordul și durata. |
| Cum apar cele două variante? | [Compilatorul](../backend/app/Services/Jackpot/TimelineCompilerService.php) descrie cele două începuturi. După salvare, Laravel lansează câte un [job](../backend/app/Jobs/RenderVariantJob.php). [VideoRenderService](../backend/app/Services/Jackpot/VideoRenderService.php) codează segmentele separat cu FFmpeg și atașează același fragment audio fiecărui montaj. |
| Ce poate vedea un fan? | [HubController](../backend/app/Http/Controllers/HubController.php) servește fragmentul publicat. Masterul și celelalte exporturi rămân private. O persoană cu linkul poate salva fragmentul publicat. |
| Ce reprezintă numărul? | [AttributionController](../backend/app/Http/Controllers/AttributionController.php) asociază linkul cu proiectul, varianta și publicarea. GET pe linkul valid înregistrează o vizită și redirecționează, HEAD nu crește numărul. [HubPanel](../frontend/src/pages/HubPanel.vue) actualizează valorile la Refresh. Accesările repetate și boții pot intra în total. |
| Ce rol are AI? | [Proveniența materialelor](demo-visuals.md) documentează coperta fictivă. Rețeta demonstrată folosește un punct de pornire ales de om și randare deterministă. Selecția automată a refrenului cu AI este o idee pentru viitor. |

### Ce a trecut în proba din 12 decembrie 2026

- **Repetiția inițială în browser, înainte de actualizarea efectului.** Într-o copie izolată cu SQLite, cont de test verificat, Laravel, Inertia, worker și FFmpeg, am creat „Unde scurte”, am încărcat MP3-ul de 24 s și coperta PNG, am generat A și B și am descărcat ambele exporturi. La prima rulare interfața le-a afișat împreună după aproximativ 31 s. Într-o probă cu mai multe file, noul proiect a afișat ambele exporturi după aproximativ 46 s. Pagina verifică periodic stările, la 15 s cât timp există sarcini active. Rezultatul unei rulări servește la organizarea repetiției, fără a garanta o anumită latență.
- **Proba actualizată cu `b9987b4`.** Am rulat într-o copie temporară testul [WorkspaceSecurityTest](../backend/tests/Feature/WorkspaceSecurityTest.php) adaptat pentru piesa demo și coperta Mirei. Cu SQLite în memorie și FFmpeg, starturile 0 și 9 s au produs fiecare două exporturi. La 10 s cererea a primit HTTP 422 înainte de a porni o randare. Aceasta este verificarea din controler. Compilatorul are propria verificare a limitei. Modul 9 ilustrează calculul, fără cereri către server.
- **Fișierele din player.** Din proba cu startul la zero provin `stan-zoom-A.mp4` și `stan-zoom-B.mp4`. Fiecare are H.264 și AAC, 1080 × 1920, 15 s, 450 de cadre la 30 fps. Am comparat sunetul decodat și fiecare cadru. Sunetul coincide integral, iar toate cele 360 de cadre de după introducere sunt identice. Afirmația se referă la aceste exporturi. Se poate verifica din nou cu `node docs/pack-demo.mjs --verify`.
- **Linkuri.** După publicarea locală a variantei B, o fereastră separată a deschis linkul B, a ajuns la Hub și a redat fragmentul. La Refresh, A a rămas la 0 și B a trecut de la 0 la 1. La următoarele trei probe, B a urcat pe rând la 2, 3 și 4. A a rămas la 0. Am verificat că ultima valoare se păstrează după reîncărcare. Capturile din modul 4 păstrează prima probă. Aceste cifre reprezintă acțiuni de test.
- **Integrarea AI.** Cele cinci teste din `AiGatewayTest` au trecut în copia izolată, cu 27 de verificări și răspunsuri simulate. Ele verifică inclusiv acordul, limitarea numărului de imagini și citirea marcajelor de timp. Calitatea rezultatelor unui furnizor real rămâne de evaluat.
- **Proiecție.** Am verificat cele opt scene ale playerului în Chromium, offline, la 1280 × 720, și comparația la 1920 × 1080. Proiectorul, sunetul din sală și ritmul vorbitorilor rămân de verificat la fața locului. Dacă eticheta butonului Play preview apare tăiată în Hub, folosiți comenzile video native. Scenariul principal cere doar deschiderea paginii.
- **Limite.** Nicio postare socială, măsurare de retenție a publicului sau plată reală. Tickets gestionează separat rezervări gratuite. Scenariul VIP din datele demonstrative simulează atingerea unui prag financiar. Atribuirea unei rezervări unui clip din Workspace rămâne de implementat.

## 6. Întrebările juriului și pilotul

Primul răspuns durează aproximativ 15 secunde. Răspunde fratele care are dovada. Celălalt intervine doar dacă întrebarea are o a doua parte.

| Întrebare | Cine răspunde | Răspuns scurt |
|---|---|---|
| De ce și-ar schimba un artist modul de lucru? | Eric | „Dacă Mira are doar masterul și coperta, în același proiect poate genera două clipuri și pregăti linkurile lor. Vrem să aflăm cât timp îi salvează asta la o lansare.” |
| Voi ce ați construit împreună? | Eric | „Eu am scris câmpul care îi permite Mirei să aleagă de unde pornește piesa. David a scris compilatorul care verifică alegerea și construiește ambele montaje.” |
| Unde intervine AI? | Eric | „Am scris integrarea cu fal pentru schițe de copertă, printre altele. Pentru Mira am pregătit separat o imagine cu ImageGen. Când apăs Generate, FFmpeg folosește imaginea aleasă.” |
| Ce ați construit înainte? | Ambii | Eric spune „În MovieRoll am dat fiecărui afiș un sunet și alegerii finale altul.” David continuă „Eu am lucrat și la configurarea compilării pentru Android. În Sleeve mă interesează ce condiții trebuie să respecte un montaj.” |
| Cum știți că publicul preferă B? | David | „Nu avem încă o măsurătoare a preferinței. Am demonstrat că știm care link a fost accesat. Pentru preferință trebuie să comparăm două grupuri separate în condiții similare.” |
| Ce protejează identitatea artistei? | Eric | „Artista alege sursele, fragmentul și ce apare pe pagina ei. În B mărim coperta aleasă. Vocea și muzica rămân cele din fișierul artistei.” |
| Ce costă o lansare și câte puteți procesa? | David | „Putem măsura durata joburilor și costul de procesare. Pentru costul complet includem stocarea, reluările și timpul editorului. Nu avem încă un test la scara unui catalog.” |
| Cum legați piesa de un concert? | Eric | „Tickets permite rezervări gratuite pentru evenimente separate. Legarea unei rezervări de varianta unui clip rămâne un pas viitor.” |
| Ce ați adăuga după pilot? | David | „Aș compara selecția manuală a fragmentului cu o sugestie automată. Artistul alege, iar noi înregistrăm dacă a păstrat sugestia și cât timp a economisit.” |

### Cum am verifica promisiunea

**Cerem o echipă de lansare și cinci artiști**, câte o piesă pentru fiecare. Folosim aceleași fișiere și același obiectiv în fluxul curent și în Sleeve. Alternăm ordinea celor două metode între artiști pentru a reduce efectul familiarizării. Oprim cronometrul la a doua aprobare și consemnăm și cazurile în care nu s-a ajuns la două aprobări. Raportăm separat minutele de lucru, timpul de așteptare, reviziile și costul total per clip aprobat. Cinci lansări pot indica probleme de utilizare. Rezultatele rămân exploratorii.

**Testul de campanie este separat.** Cu acordul artiștilor și datele necesare de la platformă, stabilim înainte de test obiectivul, durata și volumul minim. În două grupuri separate ținem constante publicul eligibil, bugetul, perioada, fragmentul audio și destinația. Comparăm rata de vizionare până la trei secunde numai dacă platforma oferă evenimentul și același numitor în ambele grupuri. Raportăm distinct accesările linkurilor. Dacă nu avem date suficiente pentru o decizie, rezultatul rămâne neconcludent.

## 7. Context de piață pentru întrebări

Materialul de cercetare anterior rămâne util la discuții. Deschiderea pitch-ului se bazează pe cântec. Cifrele de industrie nu măsoară rezultatele Sleeve.

| Informație din cercetarea inițială | Cum o folosim |
|---|---|
| Raportul Luminate prezentat de TikTok pe 18 noiembrie 2026 indică un moment viral anterior pe TikTok pentru 94% din piesele analizate care au intrat în Billboard Global 200 în 2025. TikTok a comandat analiza. [S3] | Selecția cuprinde hituri. Ea nu estimează probabilitatea de succes a unei lansări obișnuite. |
| În sondajul Luminate din T1 2025, importanța clipurilor scurte pentru descoperirea muzicii a crescut față de 2023 cu 5 puncte procentuale în Regatul Unit și cu 3 în Italia. Deloitte leagă clipurile UGC de descoperire și de relația cu artistul. [S4], [S5] | Justifică interesul pentru clipuri scurte. Evităm extrapolarea la publicul din România. |
| [Global Records](https://globalrecords.com/about/) menționează peste 700 de lansări pe an. Cifra de peste 150 se referă la producții video. [S6] | O echipă cu lansări frecvente ar putea măsura timpul economisit. Nu avem un pilot confirmat cu labelul. |
| Rotor oferă video muzical, Feature.fm oferă smart links, iar Bandsintown colectează cereri pentru concerte. [S7]–[S9] | Ipoteza Sleeve este că artistul câștigă timp dacă păstrează în același proiect materialele, variantele și linkurile. Comparăm cu fluxul lui actual, inclusiv editarea manuală sau în CapCut. |

## 8. Cine răspunde în funcție de întrebare

[Site-ul evenimentului](https://www.hackstage.ai/) afișează 14 nume, iar [regulamentul, art. 6.1](https://hackstage.ai/rules), menționează 12 membri. Tabelul acoperă rolurile publicate. Sunt ipoteze de pregătire, fără presupuneri despre preferințe sau vot.

| Rol public | Cine preia | Întrebarea de pregătit și reperul din demo |
|---|---|---|
| Laurențiu Bălașa, CEO Bible Chat [S10] | Eric | Ar folosi artiștii produsul la următoarea piesă? Urmărim revenirea după pilotul de la 3:23. |
| Alex Cotoi, producător muzical | David | Ce se întâmplă cu sunetul? La 3:03 arătăm fragmentul comun și putem explica verificarea audio. |
| Alex Coțofană, Head of Marketing, Global Records [S11] | Eric | Ce învață echipa de campanie? La 1:17 alegem sursa B. La 2:10 delimităm accesările de retenție. |
| Alexandra Crăciunescu, Music Distribution & Web Developer, Global Records | David | Ce primește artistul? La finalul explicației de la 3:03 arătăm starea exporturilor. Publicarea în Hub este separată de livrarea către servicii de streaming. |
| Alexandra Hash, CEO & Head of Film, Vidra [S12] | Eric | Ce control creativ rămâne? La 0:55 artista poate alege între două începuturi. Editarea liberă a cadrelor e o direcție viitoare. |
| Claudiu Ilioiu, GM WBT [S13] | Eric | Ce poate face un artist cu foarte puțin material? La 0:35 avem nevoie de o piesă și o copertă autorizate. |
| Mihai Ionică, Web Developer, Nibiru / Beach, Please! | David | Ce primește vizitatorul? La 1:17 vede pagina cu fragmentul ales. Putem deschide aceeași adresă într-o sesiune separată. |
| Marius Iordache, CTO Bible Chat [S10] | David | Cum evităm duplicarea unui export? La revenirea la proiectul G putem indica sarcinile. Codul verifică dacă o sarcină este deja terminată înainte de a o relua. |
| Ștefan Lucian, CEO Global Records / fondator GRG [S6] | Eric | Cum estimăm valoarea pentru catalog? La 3:23 propunem să comparăm timpul și costul pentru același rezultat. |
| The Motans, artist și investitor [S14] | Eric | Cine alege reprezentarea publică? La 0:55 vorbim despre alegerea artistei. Hub prezintă un singur fragment aprobat. |
| Dan Oros, COM Google / AI Advisor [S15] | Eric | Ce a produs AI? La 0:35 apare coperta. Eric poate explica separat integrarea fal și proveniența copertei. |
| Andrei Pitiș, CEO Genezio [S16] | David | Unde apare riscul de scalare? La întrebări putem arăta cele două sarcini din coadă. La volum, măsurăm timpul până la export și rata erorilor. |
| Andrei Șelaru, CEO Beach, Please! [S1], [S17] | Eric | Indică vizitele cerere pentru concerte? La 2:10 explicăm limita semnalului. Evenimentele gratuite sunt separate. |
| Marius Stancu, Chief Creative Officer Bible Chat | Eric | Ce recunoaște fanul de la prima secundă la pagina artistei? Coperta Mirei revine la 0:00, 0:55 și 1:17. |

## 9. Surse consultate (12 decembrie 2026)

**Eveniment și industrie**

- [S1] [HACKSTAGE — site, challenges, lista nominală a juriului](https://www.hackstage.ai/)
- [S2] [HACKSTAGE — regulamentul oficial, articolele 2, 5, 6, 8, 9](https://hackstage.ai/rules)
- [S3] [TikTok Newsroom — Luminate Music Impact Report 2026, 18 noiembrie 2026](https://newsroom.tiktok.com/94-of-global-hits-went-viral-on-tiktok-first-reveals-new-2026-music-impact-report/?lang=en) — comandat de TikTok, limite de interpretare în §7.
- [S4] [Luminate — Europe Embraces Myriad Music Discovery Sources, From Twitch to Festivals](https://luminatedata.com/blog/europe-embraces-myriad-music-discovery-sources-from-twitch-to-festivals/) — cercetare T1 2025.
- [S5] [Deloitte Insights — UGC videos and music discovery](https://www.deloitte.com/us/en/insights/industry/technology/digital-media-trends-consumption-habits-survey/2024/ugc-videos-music-discovery.html) — 2024.
- [S6] [Global Records — about](https://globalrecords.com/about/) și [artists](https://globalrecords.com/our-artists/) — afirmațiile publice ale companiei, nu date independente de audit.
- [S7] [Rotor Videos — product](https://rotorvideos.com/)
- [S8] [Feature.fm — artist smart links](https://feature.fm/pricing/artist)
- [S9] [Bandsintown — How Request A Show works](https://help.artists.bandsintown.com/en/articles/7048839-how-request-a-show-works)

**Context profesional al juraților**. Pentru rolurile tuturor celor 14 am folosit S1.

- [S10] [EY Romania — Laurențiu Bălașa și Marius Iordache, Entrepreneur Of The Year 2025](https://www.ey.com/ro_ro/newsroom/2026/03/laurentiu-balasa-si-marius-iordache--bible-chat--sunt-antrepreno), martie 2026.
- [S11] [Mastering The Music Business — Alex Coțofană](https://www.masteringthemusicbusiness.ro/speaker/alex-cotofana/)
- [S12] [Mastering The Music Business — Alexandra Hash](https://www.masteringthemusicbusiness.ro/speaker/alexandra-hash/)
- [S13] [WBT — We Believe In Talents](https://www.wbt.ro/)
- [S14] [Global Records — The Motans](https://globalrecords.com/our-artists/the-motans/)
- [S15] [Dan Oros — profil profesional public](https://danoros.com/)
- [S16] [GPeC — Andrei Pitiș](https://www.gpec.ro/speakeri/andrei-pitis/)
- [S17] [Adevărul — anunț Hackstage și declarația organizatorului, 9 decembrie 2026](https://adevarul.ro/stil-de-viata/tehnologie/hackstage-cel-mai-mare-hackathon-din-romania-2577788.html)

**Arhive din cercetarea anterioară**

- [S18] [Microsoft Learn — PDC 2003, materialele oficiale](https://learn.microsoft.com/en-us/shows/pdc-2003/)
- [S19] [BetaArchive — Get Users to Fall in Love With Your Software, transcript și Aero](https://www.betaarchive.com/wiki/index.php/Windows_Longhorn/Get_Users_to_Fall_in_Love_With_Your_Software)
- [S20] [BetaArchive — Longhorn Days, capturi și legături către demonstrații Director](https://www.betaarchive.com/wiki/index.php/Windows_Longhorn/Longhorn_Days)
- [S21] [Longhorn.ms — Hillel demoes Longhorn (Extended cut)](https://longhorn.ms/hillel-demoes-longhorn-extended-cut/) și [footage recuperat al demo-ului Aero](https://www.youtube.com/watch?v=KKEOkvcyVZY) — arhive comunitare, diferite de materialul Microsoft oficial. Nu este necesar să rulăm vechi executabile.
- [S22] [MDN — View Transition API](https://developer.mozilla.org/en-US/docs/Web/API/View_Transition_API) și [Using View Transition API](https://developer.mozilla.org/en-US/docs/Web/API/View_Transition_API/Using).

Sursele suplimentare pentru regie, predarea scenei și comparația A/B apar direct în secțiunea 2, lângă deciziile pe care le susțin.
