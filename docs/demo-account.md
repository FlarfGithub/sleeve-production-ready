# Cont de prezentare Sleeve

În producție, `sh scripts/deploy.sh` execută `php artisan sleeve:provision-demo --no-interaction` după migrări. Comanda creează implicit un artist verificat, fără rol administrativ. Accesul se face la `/login`, prin autentificarea obișnuită, inclusiv hCaptcha. După autentificare se deschide `/workspace`. API-urile demonstrative locale rămân inaccesibile în producție.

## Primul deploy

- Adresa implicită este `demo@sleeve.test`. Pentru o adresă separată, setează `SLEEVE_DEMO_EMAIL` înainte de deploy, de exemplu `juriu2@sleeve.test`.
- În Laravel Cloud configurează `SLEEVE_DEMO_PASSWORD` ca secret privat de 15–72 de octeți înainte de primul deploy. Nu salva parola în Git sau în configurația frontend.
- Dacă parola lipsește, la crearea contului în producție se generează 32 de caractere aleatorii. Fișierul are permisiuni `0600` și se află în `jury/demo.txt` pe discul privat `local`, implicit `storage/app/private/jury/demo.txt`. Pentru altă adresă, numele fișierului este partea dinaintea lui @. Mută parola într-un manager de parole și șterge fișierul. Nu afișa conținutul în loguri.
- Verifică persistența discului privat și accesul comun din deploy, web și worker. Pe o instanță efemeră se pot pierde fișierul cu parola și materialele. Vezi [Laravel Cloud](laravel-cloud.md). Sunt necesare FFmpeg și FFprobe.
- Un cont existent își păstrează parola, starea verificării și toate materialele. Modificarea variabilelor de mediu nu resetează parola. Dacă adresa este deja ocupată de alt utilizator, folosește o altă adresă fictivă.

## Ce conține

- Mira Vale are lansarea privată „Unde scurte”, cu master MP3 și copertă pregătite. Albumul „Unde scurte · Sessions” conține două piste independente și este aprobat privat.
- Concertul „Unde scurte Live” la Club Atlas, București, este o schiță cu 40 de locuri gratuite. Site-ul, lansarea și concertul nu se publică automat.
- Pregătirea contului nu lansează randări, emailuri sau generări AI. Pentru o prezentare fără costuri, configurează mediul cu furnizorii externi dezactivați și `SLEEVE_AI_MODE=mock`. Testează exportul în Jackpot înaintea prezentării.

## După prezentare

Setează `SLEEVE_DEMO_ENABLED=false` pentru a opri crearea automată. Această opțiune păstrează accesul contului existent. Schimbă parola din cont și revocă sesiunile de jurizare după prezentare. Toți cei care folosesc aceeași parolă pot modifica aceleași date și setări.

În mediul local poți pregăti explicit același exemplu cu `php artisan db:seed --class=DemoAccountSeeder`. Comanda de dezvoltare `php artisan sleeve:demo-account` este separată și rămâne exclusiv locală.
