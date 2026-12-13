# Playlist Pitcher și Sleeve Marketing AI

În meniul **Promovare** intri la `/workspace/pitch` sau `/workspace/marketing`. Din bara laterală a studioului, linkurile deschid direct lansarea curentă. Ambele pagini acceptă `?release=<id>&track=<source_asset_id>`. Datele vin din lansările contului și din tracklist. Fără lansări, vezi exemplul Mira Vale. În local și testing poți folosi și `/demo/pitch` și `/demo/marketing` fără cont.

## Verificare rapidă

1. În demo, pornește „Unde scurte”. Alege un playlist, personalizează mesajul și adaugă-l la aprobare. Repetă cu alt curator.
2. În **De aprobat** selectează mesajele și bifează aprobarea. O modificare retrage aprobarea. După simulare, istoricul păstrează textul și criteriile. Poți simula și starea unei evaluări.
3. Schimbă data în viitor. În **Spotify Editorial** verifică reperul de șapte zile. Directorul independent așteaptă lansarea. Data de test, genul, atmosfera și limba din mockup nu modifică lansarea.
4. Deschide **Sleeve Marketing AI**. Compară variantele, selectează o întrebare și editează o postare din plan. Bugetul de test se împarte egal între A și B.

## Date și limite

- Directorul fictiv din `CuratorOutreach` are opt exemple. Potrivirea numără criteriile explicite pe care playlistul le acceptă. Numitorul exclude datele lipsă. Limba incompatibilă, data necunoscută sau viitoare și ferestrele închise blochează simularea. Scorul nu prezice acceptarea.
- Schițele, istoricul, bugetul și progresul sunt în `sessionStorage`, separat pe utilizator, lansare și piesă. Se pierd la închiderea filei. Niciun mesaj, material sau buget nu ajunge la un serviciu extern. Nu se consumă credite. Recomandările și răspunsurile sunt simulate local.
- În exemplul din `contracts/demo.json`, 218 și 94 reprezintă clicuri fictive. În cont, sursa este `GET /api/v1/releases/{releaseId}/hub`. Sunt comparate linkurile publicației curente din același proiect Jackpot, la nivel de lansare. Vizitele includ cereri repetate. Rezervările includ și anulările ulterioare. Raportul este descriptiv de la 100 de vizite pe fiecare variantă, un prag local. Expunerea, ascultările și timpul de vizionare rămân necunoscute.
- Teste specifice cu `node --test tests/js/promotion.test.ts` și `vendor/bin/phpunit --do-not-cache-result tests/Feature/PromotionTest.php`.

## Referințe

Planul Sleeve Studio, secțiunea 5, documentul de inginerie v6, paginile 25 și 28, și [planul de producție](production-plan.md#75-site-merch-growth-și-evenimente--etapele-45) descriu fluxul de promovare.

- [Spotify for Artists despre pitching editorial](https://support.spotify.com/us/artists/article/pitching-music-and-videos-to-playlist-editors/) explică eligibilitatea pieselor nelansate și momentul pentru Release Radar.
- [Spotify despre promovarea plătită](https://support.spotify.com/us/artists/article/third-party-services-that-guarantee-streams/) explică riscurile serviciilor care garantează plasări sau ascultări.
- [Meta despre Instagram Reels Insights](https://about.fb.com/news/2023/04/instagram-reels-trending-audio-and-gifts-updates/) definește timpul total și mediu de vizionare separat de clicurile din Sleeve.
