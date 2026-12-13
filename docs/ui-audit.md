# Audit UI pentru demonstrația Hackstage

Auditul a folosit Chromium la 320 și 1366 px, o bază SQLite temporară și un profil fictiv. Au fost urmărite încărcarea paginilor, erorile JavaScript și depășirea lățimii disponibile. Merch și Website Builder au fost parcurse și prin interacțiuni. Dashboard și Jackpot Engine au fost excluse din auditul UI.

Cele 26 de rute verificate au afișat conținutul fără erori JavaScript necapturate sau derulare orizontală la nivelul paginii. Au trecut buildul Inertia, cele 83 de teste JavaScript și cele 120 de teste PHPUnit din aria auditului.

| Suprafață | Verificare și rezultat |
| --- | --- |
| Site public și autentificare | Pagina principală, Studio, planurile, distribuția, autentificarea, înregistrarea și resetarea au afișat conținutul la ambele lățimi. |
| Album Engine și workspace | Am verificat editorul conectat, editorul local, profilul de artist, securitatea contului, distribuția simulată, abonamentele și redevențele. |
| Promovare | Am verificat Playlist Pitcher și Sleeve Marketing AI în workspace și în demo-ul local. |
| Sleeve Tickets | Am verificat harta, panoul organizatorului, evenimentele gratuite și paginile publice pentru un eveniment gratuit și un concert cu bilete simulate. Testul SQLite pentru ultimul VIP a confirmat un singur câștigător. |
| Website Builder și site-ul artistului | Am verificat comanda locală pentru ordinea secțiunilor, propunerea Gemini simulată, acordul la trimitere, compararea în previzualizare, aplicarea, anularea și publicarea explicită a unei schițe în baza temporară. Zona de previzualizare poate fi focalizată cu tastatura, iar câmpurile de căutare a concertelor și cerere de oraș au etichete accesibile. |
| Merch Studio | Ruta trimite către o componentă inclusă în build. Checkbox-ul de ridicare este aliniat cu eticheta și funcționează cu tasta Spațiu. Am generat un tricou și un poster, am verificat machetele și am descărcat fișierele private de 2480 × 3508 px. Am verificat și textul negru pe fundal alb. |

Pentru demonstrație, comanda locală din asistent funcționează fără conexiune la un furnizor AI. Configurarea și limitele integrării sunt descrise în [ghidul Website Builder](site-builder.md#asistent-ai). Auditul a folosit date fictive și apeluri Gemini simulate. Harta de bază a fost verificată local. Randarea regională cu servicii externe și livrarea emailurilor reale rămân neverificate. Variantele comerciale, stocul și livrarea merch din planul original rămân în afara fluxului demonstrativ.
