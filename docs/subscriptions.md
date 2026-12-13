# Abonamente Sleeve și costuri AI

Prețurile și încasările sunt simulate. Pe `/pricing` poți modifica volumele de lucru pentru a vedea cel mai ieftin plan care le acoperă. Calculatorul nu consumă credite. În `/workspace/subscription` alegi planul, testezi aprobarea sau refuzul plății și poți reveni la Free. Nu se colectează date bancare și nu există debitare recurentă.

## Ipoteze lunare

Prețurile sunt în EUR fără TVA. Pentru un cont plătitor, am estimat un comision de 3% + 0,35 € și un buget pentru stocare, trafic, randări și suport. Bugetul pentru aceste servicii este o ipoteză, nu un plafon tehnic. Un credit rezervă 0,01 € pentru AI. La consumul mediu presupunem utilizarea a 50% din credite, fără date istorice. Modelul se recalculează cu `php artisan sleeve:plans` din [catalogul unic](../app/Services/SubscriptionPlans.php).

| Plan | Preț | Credite | Comision | Alte costuri | AI mediu / maxim | Contribuție medie / minimă | Marjă la plafon |
|---|---:|---:|---:|---:|---:|---:|---:|
| Free | 0 € | 30 | 0 € | 0,20 € | 0,15 / 0,30 € | −0,35 / −0,50 € | fără încasări |
| Studio | 12 € | 240 | 0,71 € | 2 € | 1,20 / 2,40 € | 8,09 / 6,89 € | 57,4% |
| Pro | 29 € | 600 | 1,22 € | 6,50 € | 3 / 6 € | 18,28 / 15,28 € | 52,7% |
| Label | 79 € | 1.800 | 2,72 € | 18 € | 9 / 18 € | 49,28 / 40,28 € | 51,0% |

Contribuția este prețul minus comisionul, bugetul pentru celelalte servicii și costul AI. Profitul depinde și de costurile fixe, taxe, achiziția clienților și numărul de conturi gratuite.

Pentru un mix ipotetic de 60% Studio, 30% Pro și 10% Label, contribuția medie este 15,266 € per plătitor. Cu două conturi Free pentru fiecare plătitor și costuri fixe de 900 €/lună, pragul estimat este de **62 de plătitori** la consum mediu și **77 la plafon**. Calculul la plafon este `900 / (12,746 − 2 × 0,50)`, rotunjit în sus. Mai multe conturi gratuite sau costuri operaționale mai mari ridică pragul.

## Cum se consumă creditele

| Cerere nouă | Credite |
|---|---:|
| Schiță de copertă, brief, transcriere de cel mult 60 s, plan de montaj sau transcriere Jackpot | 1 |
| Copertă cu selecție de șablon și fundal sau set de trei idei Jackpot | 2 |
| Insert video de 3 s | 30 |
| Editare locală, export FFmpeg, verificare de stare, reutilizarea unui rezultat din cache | 0 |

De exemplu, media Studio presupune 20 de operații simple, 10 coperți, 10 seturi de idei și 2 inserții. Totalul este de 120 de credite. Bugetele folosesc reperele pentru [coperți](cover-ai.md) și [video](integrations.md), inclusiv estimarea de 0,252 USD pentru 3 s. Rezervele în EUR includ o marjă pentru variații de preț și curs. Sunt necesare facturi și volume reale pentru validare.

## Reguli de funcționare

- Planul activ rămâne în cont până îl schimbi. O schimbare confirmată are efect imediat. Refuzul păstrează planul. Soldul se calculează din noua limită și consumul existent, fără report, rambursări sau resetări la schimbarea planului.
- Toate albumele și lansările contului împart aceeași limită. Consumul reîncepe la zero în prima zi a fiecărei luni la 00:00 UTC. Dacă nu ajung creditele, API-ul răspunde cu HTTP 429 și `errors.credits` înainte de trimitere. Nu există suprataxe.
- Cererile AI simulate valide din workspace consumă credite în modul `mock`. O cerere live rezervă creditele înainte de trimitere. Rezervarea rămâne dacă furnizorul a putut factura chiar și un răspuns invalid sau incert. Repetarea aceleiași cereri Jackpot identificată prin amprentă nu dublează consumul.
- Toate conturile au și un plafon suplimentar de 30 de credite live pe lună. Plata de test nu îl poate mări. Permisiunile furnizorilor, consimțământul, limitele de frecvență și bugetul Jackpot de 24 h pe lansare se aplică în continuare. CLI-ul, demo-ul și instrumentele operatorului sunt separate de workspace.
- Tabela `monthly_ai_usage` păstrează creditele totale și live pe lună și cont. Înainte de lansare, măsoară separat conturile active și inactive, include lunile cu zero consum și confruntă creditele live cu facturile. Pentru conturile care schimbă planul, stabilește o regulă de atribuire folosind istoricul `mock_subscription_changes`.
