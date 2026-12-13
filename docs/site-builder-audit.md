# Audit Site Builder · 13 decembrie 2026

**Actualizare după audit** · Cele patru probleme P1 au fost corectate local. [Testele de regresie](../tests/Feature/SiteBuilderTest.php) acoperă rotația linkurilor, publicarea programată, prețurile și reluarea după erori. Am verificat și selecția produselor, sponsorii, rezoluția graficii noi și curățarea fișierelor. [Ghidul editorului](site-builder.md) descrie comportamentul actual. Tabelul de mai jos păstrează observațiile inițiale înainte de remediere.

## Probleme cu impact asupra fanilor

| Prioritate | Reproducere și rezultat observat | Criteriu de acceptare |
| --- | --- | --- |
| P1 · Lansarea greșită | Publică A, apoi B, cu actualizare completă, banner și tricou. Modifică doar Spotify la A. A înlocuiește B pe copertă și banner. Termenul se resetează. Rămân trei produse în baza de date pentru două tricouri vizibile. [HubController](../app/Http/Controllers/HubController.php#L96), [ArtistPage](../app/Services/ArtistPage.php#L18), [SiteMerch](../app/Services/SiteMerch.php#L72) | Păstrează revocarea linkurilor anterioare. Separă schimbarea URL-ului de data lansării și identitatea graficii. B își păstrează tema, coperta și termenul. A primește linkul nou fără regenerarea printului identic. |
| P1 · Programare pierdută | Aplică în schiță un banner de o zi și schimbă titlul. Programează publicarea peste două zile. Cererea este acceptată. La termen dispare programarea, titlul rămâne vechi și revizia rămâne schiță. [SiteAutomation](../app/Services/SiteAutomation.php#L52), [SiteRevisions](../app/Services/SiteRevisions.php#L107) | Calculează durata bannerului nou de la publicarea programată. Validează la programare termenele fixe incompatibile. Afișează în istoric motivul oricărei publicări neexecutate. |
| P1 · Două prețuri | Generează un tricou de 29 EUR. Schimbă doar prețul la 35 EUR, regenerează și publică. Apar ambele oferte. Machetele au conținut identic verificat prin SHA-256. [SiteMerch](../app/Services/SiteMerch.php#L72), [SiteAutomation](../app/Services/SiteAutomation.php#L66) | Înlocuiește oferta selectată în schiță când diferă doar condițiile comerciale. Păstrează versiunea veche în istoric. O a doua ofertă necesită o alegere explicită. |
| P1 · Reluare automată ineficientă | Simulează o eroare temporară la inserarea reviziei. La a doua execuție jobul se oprește fără actualizare. Recuperarea după cinci minute ignoră starea `failed`. Reluarea manuală funcționează. [RefreshArtistSite](../app/Jobs/RefreshArtistSite.php#L13), [SiteUpdates](../app/Services/SiteUpdates.php#L82) | Marchează eșecul definitiv după epuizarea încercărilor. În testul cu o eroare urmată de succes trebuie să apară exact o revizie și un singur set de produse. |

## Alte rezultate reproduse

- **Regulile schiței.** Cu automatizare publicată, salvarea unei schițe pe Manual face ca următoarea lansare să nu apară deloc în activitate. Dacă generarea era deja în coadă când artistul a trecut de la tricou la poster, schița rezultată conține tricoul și indică „doar poster”. Pagina publică rămâne protejată. Afișează regulile active separat de propuneri și cere verificare la schimbarea parametrilor. [SiteUpdates](../app/Services/SiteUpdates.php#L15) și [procesarea în coadă](../app/Services/SiteUpdates.php#L98).
- **Durata și sponsorul.** Schimbarea duratei de la 14 zile la o zi și reaplicarea pe același Hub lasă bannerul vizibil în ziua a treia. După expirare, numele sponsorului reapare pe lansarea următoare dacă artistul nu l-a șters. Separă editarea campaniei curente de valorile implicite pentru următoarele lansări. Oferă o alegere explicită pentru sponsor recurent. [SiteBuilder](../resources/js/pages/SiteBuilder.vue#L337) și [SiteAutomation](../app/Services/SiteAutomation.php#L52).
- **Fișiere rămase pe disc.** Cu tricou și poster activate, o eroare la inserarea posterului lasă două PNG-uri de tricou fără produs în baza de date. Bannerul se publică și apare starea de succes parțial. Curăță fișierele create de întreaga operație anulată, păstrând fișierele preexistente. [SiteMerch](../app/Services/SiteMerch.php#L87).
- **Rezoluția pentru tipar.** La o sursă pătrată de 800 px, grafica de pe piept ajunge la 680 px pe 57,6 mm. Interfața raportează 353 PPI din sursă, iar PNG-ul final are 300 PPI. Calculează valoarea afișată din pixelii păstrați după redimensionare. [SiteMerch](../app/Services/SiteMerch.php#L156).
- **Influența temei.** După o lansare cu influență 100%, setarea la 0% și publicarea altei lansări readuc culoarea și fontul de bază. Acest comportament respectă formula documentată. Pentru a păstra aspectul curent există lacătul. Previzualizarea ar trebui să arate efectul înainte de publicare. [SiteAutomation](../app/Services/SiteAutomation.php#L58).

## Ce lipsește pentru promovare și vânzare

Raportul site-ului măsoară trecerile către Hub de pe banner, copertă și anunțul la intrare, plus rezervările atribuite. Traficul acestor poziții este exclus din comparația Jackpot. Următorul pas este măsurarea separată a pornirilor playerului, ieșirilor către platformele de streaming și magazin și cererilor de concert atribuite campaniei. Un click pe Spotify nu dovedește o ascultare. Vezi [SitePromotion](../app/Services/SitePromotion.php#L50), [ArtistCanvas](../resources/js/components/ArtistCanvas.vue#L127) și [planul de producție](production-plan.md#L119).

Merch generează machete și fișiere de tipar. Magazinul folosește un link extern comun. Pentru un parcurs de cumpărare complet lipsesc destinația fiecărui produs, variantele de mărime, stocul și confirmarea comenzii. Bugetele publicitare, plata și livrarea reală nu au fost testate.

## Verificare

Am verificat versiunea locală de pe `main`, inclusiv modificările necomise peste `ad2e8fb2`. Au trecut 18 teste PHPUnit existente din SiteBuilderTest, ArtistWebsiteTest și CampaignTest, plus 3 teste JavaScript din siteBuilder și artist. Alte 12 teste temporare au caracterizat comportamentul actual. Împreună, cele 30 de teste PHP au executat 614 aserțiuni. Testele temporare confirmă reproducerea problemelor și includ un control pentru ștergerea sponsorului.

Am folosit SQLite în memorie, fișiere fictive, FFmpeg local și erori simulate. Testele de reluare au apelat direct joburile capturate din coada simulată. Nu au existat cereri AI plătite, campanii externe sau schimbări de comportament în aplicație.
