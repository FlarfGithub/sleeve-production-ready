# Sleeve Tickets

## Acces

| Rută | Cine o folosește | Ce se poate face |
| --- | --- | --- |
| `/tickets` | Public | Explorezi globul 3D sau harta 2D și alegi un concert. Pozițiile indică orașe. |
| `/tickets/artist` | Artist Sleeve | Alegi un oraș cerut de fani, creezi o schiță, publici explicit, urmărești costurile și validezi biletele. |
| `/tickets/artist/free` | Artist Sleeve | Gestionezi evenimentele cu acces gratuit și lista de rezervări. |
| `/shows/{token}` | Fani | Vezi prețurile finale. Pentru rezervare intri în cont și urmezi regulile de verificare ale aplicației. |
| `/tickets/demo` | Local și teste | Alegi „Ultimul bilet VIP”, compari variantele A/B, rezervi și poți relua demonstrația. |

Profilul din `artists` trebuie să aparțină contului curent. Conturile fără profil sunt îndrumate către `/workspace/artist`. Un artist își poate gestiona doar propriile concerte. Cererile pe orașe provin din blocul publicat al site-ului artistului și sunt grupate fără a trimite adresele de email în panou.

## De la clip la bilet

Hub-ul transmite varianta campaniei către concert prin autentificare. O rezervare directă nu primește o variantă fictivă. Concertele noi din editor folosesc RON. Cele vechi în EUR își păstrează moneda. Prețul final include comisionul Sleeve simulat de 5% plus 0,30 pe bilet, plafonat la 5 unități monetare. Procesarea și beneficiile sunt costuri separate. Calculele și tarifele salvate cu rezervarea folosesc unități minore întregi.

Exemplul de la paginile 29 și 30 din PDF și [planul de produs](../fisiere_date/Sleeve-Studio-App-Plan.md) se poate repeta pe `/tickets/demo`. Din 150 RON rămân 110 după 5 RON procesare, 5 RON comision și 30 RON beneficii. Cu 900 RON deja rezervați și 1.000 RON costuri, concertul se confirmă cu 10 RON surplus. Scenariul rulează în pagină. QR-ul demonstrativ nu permite accesul la concerte. Demo-ul în EUR din `/demo` rămâne separat.

Playerul preferă reclamele deja importate în catalogul fal și folosește montajele locale `demo-assets/jackpot-creative-A.mp4` și `B` dacă sunt disponibile. [Fluxul fal](https://docs.fal.ai/model-apis/model-endpoints/queue) separă trimiterea, verificarea și preluarea rezultatului. Tickets doar citește materialele locale. Nu trimite fișiere și nu lansează generări.

## Inventar și acces

Pentru un concert propus, rezervarea blochează locurile și beneficiul comun până la atingerea pragului. Când suma contribuțiilor acoperă costurile fixe, toate rezervările active primesc câte un cod QR pe loc. Concertele confirmate emit biletele imediat. La intrare, un cititor QR care introduce text în câmpul Check-in transmite codul. O nouă scanare indică prima oră de acces.

Ferestrele de vânzare sunt introduse în fusul orar al concertului și stocate în UTC. La termen, vânzarea pentru o propunere neconfirmată se închide. Rulează `php artisan schedule:work` pentru eliberarea automată a locurilor în fiecare minut sau `php artisan sleeve:shows-expire` pentru o singură verificare. Nu se colectează și nu se decontează bani.

## Verificare pe SQLite

[Tranzacțiile SQLite](https://sqlite.org/lang_transaction.html) permit un singur scriitor. Tickets obține dreptul de scriere înainte de citirea inventarului, inclusiv la expirare și check-in. La [reîncercarea unei comenzi](https://docs.stripe.com/api/idempotent_requests), clientul păstrează cheia și totalul. Aceeași cheie cu o comandă diferită produce un conflict. Se păstrează limita existentă de o rezervare per cont și categorie.

```sh
vendor/bin/phpunit --do-not-cache-result --filter 'SleeveTicketsTest|TicketSecurityTest|ArtistWebsiteTest'
php scripts/test-ticket-concurrency.php
pnpm test
pnpm build:inertia
```

PHPUnit folosește SQLite în memorie. Testul de concurență necesită extensia CLI `pcntl` și un fișier SQLite temporar comun proceselor. Douăzeci de comenzi încearcă să rezerve ultimul VIP în timp ce rulează verificarea expirărilor. Se verifică un singur câștigător, 19 conflicte, un singur bilet și aceeași rezervare la reîncercare.
