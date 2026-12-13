# Site builder pentru artiști

În [Site builder](/workspace/site), artistul editează site-ul din aceeași componentă Vue care afișează pagina fanilor. **Secțiuni** controlează ordinea, vizibilitatea, textele și acțiunea principală. Se pot folosi drag and drop, săgeți sau comenzi locale precum „Pune concertul înainte de merch”. Lacătul păstrează secțiunea la o actualizare automată. Ascunderea unei secțiuni modifică afișarea ei. Retragerea unui Hub sau eveniment se face separat.

**Temă** include Stage, Vinyl și Minimal. „Urmărește lansările noi” aplică setarea de influență la publicarea unui Hub. Culoarea se amestecă proporțional cu accentul extras din clip, iar la cel puțin 50% se poate schimba și fontul în funcție de energia audio. O culoare sau un font selectat manual protejează tema. Retragerea Hub-ului care a inspirat tema automată restabilește culoarea și fontul de bază dacă tema a rămas deblocată. Gemini poate propune o combinație de șablon, font și accent, o singură dată la cerere, după acord, pentru un credit. Primește titlul public, formatul și identitatea vizuală. Automatizarea obișnuită este locală.

## Asistent AI

În [Asistent AI](/workspace/site#assistant), comenzile de aranjare funcționează local. Încearcă „Pune concertul înainte de muzică”. Când Gemini este configurat, poți cere o propunere pentru textul de prezentare, temă și acțiunea principală. Fiecare trimitere cere acord și consumă un credit AI. Sunt trimise instrucțiunea, numele artistului, textele editabile, titlul și formatul lansărilor publice și setările temei. Fișierele media, URL-urile private și textele secțiunilor ascunse sau protejate sunt excluse.

Folosește **Previzualizează propunerea** și modul Telefon pentru a verifica schimbările. **Aplică în schiță** este reversibil prin Anulează. Salvarea și publicarea au controale separate. Pentru demonstrația locală fără furnizor, începe cu o comandă de aranjare și arată modificarea în previzualizare.

## Lansări

Din Hub, „Adaptează site-ul la clip” deschide fila Temă cu lansarea respectivă selectată. Poți alege și alt Hub public al artistului. Pentru clipurile noi, culoarea provine din coperta de la 12,4 secunde sau din intro la 1,5 secunde. Variantele vechi pot avea doar culoarea copertei. Influența se aplică peste culoarea de bază. Actualizările automate folosesc în continuare coperta. Gemini primește la cerere doar titlul, formatul, culoarea aleasă și energia audio. Propunerea se verifică în editor înainte de publicarea site-ului.

Album Engine → import explicit în Studio → export Jackpot → publicarea unui preview în Hub. Aprobarea privată și distribuția simulată nu declanșează schimbări pe site.

| Mod | Efect |
| --- | --- |
| Manual | Păstrează revizia curentă. |
| Doar magazin | Adaugă machete de produse fără să modifice tema sau catalogul muzical. |
| Doar banner | Anunță lansarea pe durata aleasă, cu numele sponsorului opțional. |
| Actualizare catalog | Include lansarea în Muzică. |
| Actualizare completă | Actualizează coperta, catalogul și tema, cu banner și merch opționale. |
| Personalizat | Combină independent cele cinci acțiuni. |

„Aplică în schiță” permite verificarea cu o lansare publică aleasă. O schiță este privată până la publicare. Publicarea automată necesită acord separat și un site deja public. Dacă există o schiță mai recentă, schimbările rămân pentru verificare. O programare în curs are prioritate. Schimbarea manuală a reviziei anulează programarea. Expirarea bannerului este verificată la afișare. Din **Istoric** se poate încărca una dintre ultimele 30 de versiuni și publica drept revizie nouă pe același URL. Retragerea întregului site din profil invalidează URL-ul.

### Monitorizare

Schimbarea linkurilor de streaming pentru același preview revocă URL-ul Hub și linkurile de campanie anterioare. Site-ul folosește adresa nouă inclusiv în istoric, programări și lucrările din coadă. Ordinea lansărilor, tema și termenul promoției se păstrează. Alegerea altui preview este o publicare nouă.

Durata unui banner nou începe la publicare, inclusiv la data programată. Modifică durata și reaplică lansarea în schiță pentru un termen nou. Reaplicarea aceleiași durate păstrează termenul. O campanie deja publicată care expiră înainte de o modificare programată se încheie la termenul inițial. Sponsorul se aplică unui singur banner implicit. Bifează „Păstrează sponsorul la lansările următoare” pentru un partener recurent.

Dacă un Hub sau un produs devine indisponibil înainte de termen, motivul opririi publicării apare în Istoric. O schiță pe Manual suspendă regulile automate active și apare în activitate la lansarea următoare. Pentru o lucrare întârziată, workerul păstrează doar acțiunile încă permise și folosește parametrii actuali. Schimbările manuale impun verificarea schiței.

În **Lansări**, activitatea ultimelor 12 actualizări indică starea și revizia rezultatului. Workerul aplică regulile alese pentru fiecare Hub. La două lansări consecutive pot intra în magazin ambele colecții. Ultimul Hub are prioritate pentru anunț, copertă și temă. Influența pornește de la culoarea de bază și nu se acumulează la fiecare previzualizare. Publicarea unei revizii care a fost modificată manual între timp necesită verificare.

Raportul de promovare numără separat accesările GET de pe banner, copertă și anunțul de la intrare. Numără și rezervările atribuite, inclusiv dacă au fost anulate ulterior. Un click nu confirmă o ascultare sau un vizitator unic. Previzualizările și cererile HEAD nu adaugă vizite. Datele de pe site sunt excluse din comparația variantelor Jackpot.

## Merch

În [Merch Studio](/workspace/merch) poți genera manual o machetă de tricou sau poster pentru o lansare proprie. Alege textul, fundalul, poziția, prețul de afișare și ridicarea la concert. Biblioteca arată macheta produsului și oferă separat PNG-ul de tipar. Produsele de pe lansări cu Hub public pot fi selectate în fila **Merch** din Website Builder.

Regenerarea după o schimbare de preț sau de ridicare înlocuiește oferta selectată pentru aceeași lansare, grafică, poziție și culoare. Oferta anterioară rămâne în istoric. Selecția manuală permite afișarea simultană a două oferte. Dacă generarea eșuează, anularea tranzacției curăță fișierele nou create.

Alege tricou negru sau alb cu imagine centrată sau pe piept, poster, preț în EUR și ridicare la concert. Machetele folosesc o decupare pătrată a cadrului de la 12,4 secunde din preview-ul public. Printul PNG de 2480 × 3508 px rămâne privat în Merch Studio. Cadrul trebuie să aibă cel puțin 450 px pe latura scurtă. Dimensiunea fizică este limitată pentru un minim de 300 PPI. Verificarea este locală. Nu reprezintă certificare de către o tipografie. Repetarea aceleiași rețete pentru același Hub reutilizează produsul.

Fanii văd produsele selectate după publicare și pot deschide magazinul extern configurat în profil. Nu se trimit comenzi, plăți sau reclame. Secțiunea de cereri pentru concerte numără o singură solicitare pe oraș și email. Pentru deduplicare se păstrează un HMAC al adresei, separat pe artist.

## Rulare

După migrarea incrementală `2026_12_23_000001_stabilize_site_publications`, pornește workerii cu versiunea curentă a codului. O excepție la salvarea reviziei permite o a doua încercare după cinci secunde pe coada asincronă. Eșecurile izolate de merch pot fi reluate din editor.

- Aplică migrarea incrementală cu `php artisan migrate`. Sunt necesare GD, DejaVu Sans, FFmpeg și FFprobe. Compilează cu `pnpm build:inertia`.
- Pentru coada asincronă folosește workerul Laravel al proiectului. Jobul `RefreshArtistSite` se lansează după tranzacția Hub. Dacă randarea merch eșuează, celelalte acțiuni aprobate pot continua. În **Lansări** se poate relua generarea. O reluare pentru merch păstrează termenul bannerului și nu reaplică tema. O machetă pierdută se poate regenera din aceeași rețetă.
- Schedulerul Laravel rulează `sleeve:publish-sites` în fiecare minut. Recuperează și cererile rămase în coadă peste trei minute. Local se poate folosi `php artisan schedule:work`. În producție configurează `php artisan schedule:run` o dată pe minut.
- Testele `SiteBuilderTest`, `ArtistWebsiteTest` și `tests/js/siteBuilder.test.ts` folosesc date fictive. Gemini este simulat.

## Decizii și surse

- Planul Sleeve Studio, secțiunea 4, și documentul de inginerie v6, paginile 22–24 și 28, stabilesc cele șase moduri, protecția modificărilor manuale și separarea machetei de print.
- [Wix Website Design](https://www.wix.com/website/design) și [Wix AI Website Builder](https://www.wix.com/ai-website-builder) au inspirat editarea vizuală, previzualizarea și propunerile urmate de control manual.
- [Shopify Theme Architecture](https://shopify.dev/docs/storefronts/themes/architecture/sections) descrie secțiuni reutilizabile, configurabile și reordonabile. În Sleeve, fiecare tip de secțiune are o identitate stabilă și citește datele publice proprii artistului. Editorul nu necesită cont Wix sau Shopify.
