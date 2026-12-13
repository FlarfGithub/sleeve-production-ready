import { tr } from './i18n';

export function terms() {
  return [
    {
      id: 'prototype',
      title: tr('The Hackstage prototype', 'Prototipul Hackstage', 'El prototipo Hackstage', 'Le prototype Hackstage'),
      text: tr(
        'These terms apply to Sleeve Studio, Jackpot and Sleeve Tickets. Store distribution, paid promotion, subscription payments, royalties and ticket payments are simulated. A demo receipt does not deliver music to stores, transfer money or guarantee entry to an event.',
        'Acești termeni se aplică serviciilor Sleeve Studio, Jackpot și Sleeve Tickets. Distribuția către platforme, promovarea plătită, plățile pentru abonamente, veniturile muzicale și plata biletelor sunt simulate. O confirmare demo nu trimite muzica pe platforme, nu transferă bani și nu garantează accesul la evenimente.',
        'Estos términos se aplican a Sleeve Studio, Jackpot y Sleeve Tickets. La distribución, la promoción de pago, los pagos de suscripciones, las regalías y los pagos de entradas son simulados. Un recibo de prueba no envía música a plataformas, no transfiere dinero ni garantiza el acceso a eventos.',
        'Ces conditions concernent Sleeve Studio, Jackpot et Sleeve Tickets. La distribution, la promotion payante, les paiements des abonnements, les redevances et le paiement des billets sont simulés. Un reçu de démonstration ne diffuse pas votre musique, ne transfère pas d’argent et ne garantit pas l’entrée à un événement.'
      ),
    },
    {
      id: 'account',
      title: tr('Your account', 'Contul tău', 'Tu cuenta', 'Votre compte'),
      text: tr(
        'Use accurate account details and keep your password private. In a shared judging account, other presenters can view and edit the same projects. Use sample material there and keep your own copies of original files.',
        'Folosește date de cont corecte și păstrează parola în siguranță. Într-un cont comun de jurizare, ceilalți prezentatori pot vedea și edita aceleași proiecte. Folosește acolo materiale de test și păstrează copii ale originalelor.',
        'Usa datos correctos y protege tu contraseña. En una cuenta compartida del jurado, otros participantes pueden ver y editar los mismos proyectos. Usa material de prueba y conserva copias de los originales.',
        'Utilisez des informations exactes et protégez votre mot de passe. Dans un compte partagé avec le jury, les autres participants peuvent voir et modifier les mêmes projets. Utilisez des fichiers de démonstration et conservez vos originaux.'
      ),
    },
    {
      id: 'rights',
      title: tr('Music, images and voices', 'Muzică, imagini și voci', 'Música, imágenes y voces', 'Musique, images et voix'),
      text: tr(
        'You retain your rights. Only upload or publish work you have permission to use, including samples, faces, voices and contributions by others. You allow Sleeve to store, process and render it for the actions you request, and to display it where you authorize publication.',
        'Îți păstrezi drepturile. Încarcă sau publică doar materiale pentru care ai permisiune, inclusiv sample-uri, imagini cu persoane, voci și contribuții ale altor artiști. Permiți Sleeve să le stocheze, să le proceseze și să le randeze pentru acțiunile cerute și să le afișeze acolo unde autorizezi publicarea.',
        'Conservas tus derechos. Sube o publica solo material autorizado, incluidas muestras, imágenes de personas, voces y aportaciones de terceros. Permites a Sleeve almacenarlo, procesarlo y renderizarlo para las acciones solicitadas y mostrarlo donde autorices su publicación.',
        'Vous conservez vos droits. Importez ou publiez uniquement les contenus autorisés, y compris les extraits, visages, voix et contributions de tiers. Vous permettez à Sleeve de les stocker, de les traiter et de les rendre pour les opérations demandées, puis de les afficher là où vous autorisez leur publication.'
      ),
    },
    {
      id: 'publish',
      title: tr('Approval and publication', 'Aprobare și publicare', 'Aprobación y publicación', 'Validation et publication'),
      text: tr(
        'Approving an album is private. Publishing a page or enabling automatic website updates can make your work publicly accessible. Review AI drafts, credits, links and permissions before sharing. A live AI request can send files to an external provider and incur real provider costs.',
        'Aprobarea albumului este privată. Publicarea unei pagini sau activarea actualizărilor automate ale site-ului poate face materialele vizibile publicului. Verifică propunerile AI, creditele artistice, linkurile și permisiunile înainte de publicare. O cerere AI live poate trimite fișiere unui furnizor extern și poate genera costuri reale la furnizor.',
        'Aprobar un álbum es una acción privada. Publicar una página o activar actualizaciones automáticas puede hacer públicos tus materiales. Revisa las propuestas de IA, créditos, enlaces y permisos antes de compartirlos. Una solicitud de IA en vivo puede enviar archivos a un proveedor externo y generar costes reales.',
        'La validation d’un album reste privée. La publication d’une page ou les mises à jour automatiques peuvent rendre vos contenus publics. Vérifiez les propositions IA, les crédits, les liens et les autorisations avant diffusion. Une requête IA en direct peut transmettre des fichiers à un prestataire et entraîner des frais réels.'
      ),
    },
    {
      id: 'use',
      title: tr('Responsible use', 'Utilizare responsabilă', 'Uso responsable', 'Utilisation responsable'),
      text: tr(
        'Do not impersonate others, infringe rights, access another account without permission or disrupt the service. We may restrict access or remove content to address abuse. The prototype may change or be reset. Your mandatory legal rights remain unaffected.',
        'Nu uzurpa identitatea altor persoane, nu încălca drepturi, nu accesa conturi fără permisiune și nu perturba serviciul. Putem restricționa accesul sau elimina conținutul în caz de abuz. Prototipul se poate modifica sau reseta. Drepturile tale garantate de lege rămân valabile.',
        'No suplantes a otras personas, vulneres derechos, accedas a otras cuentas sin permiso ni interrumpas el servicio. Podemos restringir el acceso o retirar contenido en caso de abuso. El prototipo puede cambiar o reiniciarse. Tus derechos legales irrenunciables se mantienen.',
        'N’usurpez pas d’identité, ne violez pas les droits de tiers et ne perturbez pas le service. Tout accès à un autre compte exige une autorisation. Nous pouvons limiter l’accès ou retirer des contenus en cas d’abus. Le prototype peut changer ou être réinitialisé. Vos droits légaux impératifs restent applicables.'
      ),
    },
  ];
}

export function privacy() {
  return [
    {
      id: 'data',
      title: tr('Account and project data', 'Datele contului și ale proiectelor', 'Datos de cuenta y proyectos', 'Compte et projets'),
      text: tr(
        'Sleeve processes your name, email, password hash, sign-in times and IP address. Projects may contain tracks, artwork, videos, voice notes, credits, prompts and edits. The service uses these to authenticate you, save your work and create the previews and exports you request.',
        'Sleeve prelucrează numele, adresa de email, parola sub formă de hash, orele autentificărilor și adresa IP. Proiectele pot include piese, coperți, videoclipuri, note vocale, credite artistice, instrucțiuni AI și editări. Aceste date permit autentificarea, salvarea proiectelor, previzualizarea și exportul materialelor cerute.',
        'Sleeve trata tu nombre, correo, hash de contraseña, horas de acceso y dirección IP. Los proyectos pueden incluir canciones, portadas, vídeos, notas de voz, créditos, instrucciones y ediciones. Usamos estos datos para autenticarte, guardar tu trabajo y generar las vistas previas y exportaciones solicitadas.',
        'Sleeve traite votre nom, votre e-mail, l’empreinte de votre mot de passe, les heures de connexion et votre adresse IP. Les projets peuvent contenir morceaux, pochettes, vidéos, notes vocales, crédits, consignes et modifications. Ces données permettent de vous authentifier, d’enregistrer votre travail et de créer les aperçus et exports demandés.'
      ),
    },
    {
      id: 'visibility',
      title: tr('Public pages and fans', 'Pagini publice și fani', 'Páginas públicas y fans', 'Pages publiques et fans'),
      text: tr(
        'Drafts are accessible to people using your account. Published artist pages, clips and concert listings may be visible to anyone. Campaign links can associate visits, listening clicks, city requests and reservations with a video. City requests may include your email. Ticket records link the event, account, reservation and check-in.',
        'Persoanele care folosesc contul tău pot vedea schițele. Paginile publicate ale artiștilor, clipurile și concertele pot fi văzute de oricine. Linkurile de campanie pot asocia vizite, clicuri de ascultare, cereri de oraș și rezervări cu un videoclip. Cererile de oraș pot include emailul tău. Pentru bilete se înregistrează evenimentul, contul, rezervarea și validarea la intrare.',
        'Quienes usan tu cuenta pueden ver los borradores. Las páginas de artista, vídeos y eventos publicados pueden ser públicos. Los enlaces de campaña pueden asociar visitas, clics de escucha, peticiones de ciudad y reservas a un vídeo. Las peticiones pueden incluir tu correo. Los registros de entradas relacionan evento, cuenta, reserva y acceso.',
        'Les personnes utilisant votre compte peuvent consulter les brouillons. Les pages, vidéos et concerts publiés peuvent être visibles de tous. Les liens de campagne peuvent associer visites, clics d’écoute, demandes de ville et réservations à une vidéo. Les demandes peuvent inclure votre e-mail. La billetterie relie événement, compte, réservation et contrôle à l’entrée.'
      ),
    },
    {
      id: 'providers',
      title: tr('Service providers', 'Furnizori de servicii', 'Proveedores de servicios', 'Prestataires'),
      text: tr(
        'Hosting and email providers process the data needed to run Sleeve. hCaptcha may receive browser and network data for security. Maps can request tiles from OpenFreeMap and AWS. When you approve live AI processing, fal, Google Gemini or Groq may receive the relevant text, images, audio or video. Processing may occur outside the European Economic Area.',
        'Furnizorii de găzduire și email prelucrează datele necesare funcționării Sleeve. hCaptcha poate primi date despre browser și rețea pentru securitate. Harta poate solicita imagini și date de la OpenFreeMap și AWS. Când aprobi procesarea AI live, fal, Google Gemini sau Groq pot primi textul, imaginile, sunetul ori videoclipul relevant. Prelucrarea poate avea loc și în afara Spațiului Economic European.',
        'Los proveedores de alojamiento y correo tratan los datos necesarios para operar Sleeve. hCaptcha puede recibir datos del navegador y la red por seguridad. Los mapas pueden usar OpenFreeMap y AWS. Cuando autorizas la IA en vivo, fal, Google Gemini o Groq pueden recibir texto, imágenes, audio o vídeo relevantes. El tratamiento puede realizarse fuera del Espacio Económico Europeo.',
        'Les prestataires d’hébergement et de messagerie traitent les données nécessaires au service. hCaptcha peut recevoir des données de navigation et de réseau à des fins de sécurité. Les cartes peuvent utiliser OpenFreeMap et AWS. Avec votre accord pour l’IA en direct, fal, Google Gemini ou Groq peuvent recevoir les textes, images, sons ou vidéos concernés. Le traitement peut avoir lieu hors de l’Espace économique européen.'
      ),
    },
    {
      id: 'jackpot',
      title: tr('Jackpot and the site assistant', 'Jackpot și asistentul de site', 'Jackpot y el asistente web', 'Jackpot et l’assistant de site'),
      text: tr(
        'If you opt into automatic A/B editing, submitting a release can start private drafts. Gemini may receive artwork, frames, audio energy and timing data. Music Video mode also sends a reduced, silent copy of the full video. With separate approval, Groq receives the first 12 seconds of the edited mix for captions. Instant Story renders locally without AI. When you approve site assistance, Gemini receives your instructions, artist name, public release details, site layout and visible, unlocked text.',
        'Dacă alegi montajul automat A/B, trimiterea lansării poate porni crearea unor schițe private. Gemini poate primi coperta, cadre, date despre energia audio și timpii de montaj. Modul Music Video trimite și o copie integrală a videoclipului, la rezoluție redusă și fără sunet. Cu acord separat, Groq primește primele 12 secunde din mixul montat pentru subtitrări. Story instant se randează local, fără AI. Când aprobi asistența pentru site, Gemini primește instrucțiunile, numele artistului, detalii despre lansările publice, structura paginii și textele vizibile și deblocate.',
        'Si autorizas el montaje automático A/B, enviar un lanzamiento puede iniciar borradores privados. Gemini puede recibir la portada, fotogramas, energía del audio y tiempos. El modo Music Video también envía una copia completa del vídeo sin sonido y a baja resolución. Con permiso aparte, Groq recibe los primeros 12 segundos de la mezcla para subtítulos. Instant Story se genera localmente sin IA. Al autorizar la asistencia web, Gemini recibe tus instrucciones, nombre artístico, datos de lanzamientos públicos, diseño y textos visibles y desbloqueados.',
        'Si vous autorisez le montage automatique A/B, l’envoi d’une sortie peut lancer des brouillons privés. Gemini peut recevoir la pochette, des images, l’énergie audio et les repères temporels. Le mode Music Video envoie aussi une copie intégrale de la vidéo, muette et en basse résolution. Avec un accord distinct, Groq reçoit les 12 premières secondes du mix pour les sous-titres. Instant Story est généré localement sans IA. Si vous autorisez l’assistant du site, Gemini reçoit vos consignes, le nom d’artiste, les sorties publiques, la mise en page et les textes visibles et déverrouillés.'
      ),
    },
    {
      id: 'storage',
      title: tr('Cookies and retention', 'Cookie-uri și stocare', 'Cookies y conservación', 'Cookies et conservation'),
      text: tr(
        'Cookies maintain your session and help prevent forged requests. Your device can remember language, theme and map preferences. Account and project records can persist between demos until removed or reset. Clearing your browser does not delete server data. Security logs and backups may persist separately.',
        'Cookie-urile mențin sesiunea și ajută la prevenirea cererilor falsificate. Dispozitivul poate memora limba, tema și preferințele hărții. Contul și proiectele pot rămâne între demonstrații până la ștergere sau resetare. Ștergerea datelor din browser nu șterge datele de pe server. Jurnalele de securitate și copiile de rezervă se pot păstra separat.',
        'Las cookies mantienen tu sesión y ayudan a impedir solicitudes falsificadas. El dispositivo puede recordar idioma, tema y preferencias del mapa. Los datos de cuenta y proyectos pueden permanecer entre demostraciones hasta su eliminación o reinicio. Borrar el navegador no elimina datos del servidor. Los registros de seguridad y las copias pueden conservarse aparte.',
        'Les cookies maintiennent votre session et aident à prévenir les requêtes falsifiées. Votre appareil peut mémoriser la langue, le thème et la carte. Les comptes et projets peuvent rester entre les démonstrations jusqu’à leur suppression ou réinitialisation. Effacer les données du navigateur ne supprime pas celles du serveur. Les journaux et sauvegardes peuvent subsister séparément.'
      ),
    },
    {
      id: 'rights',
      title: tr('Your choices and rights', 'Opțiunile și drepturile tale', 'Tus opciones y derechos', 'Vos choix et vos droits'),
      text: tr(
        'Depending on the use, we rely on providing the requested service, legitimate interests in security, or consent for optional processing. Where applicable, you may withdraw consent, object, request access, correction, deletion, restriction or portability, and complain to your data protection authority.',
        'În funcție de scop, ne bazăm pe executarea serviciului solicitat, interesul legitim privind securitatea sau consimțământul pentru prelucrări opționale. După caz, îți poți retrage consimțământul, te poți opune prelucrării și poți cere acces, rectificare, ștergere, restricționare sau portabilitate. Poți depune o plângere la autoritatea de protecție a datelor.',
        'Según el fin, nos basamos en prestar el servicio solicitado, el interés legítimo en la seguridad o el consentimiento para usos opcionales. Cuando corresponda, puedes retirar el consentimiento, oponerte, solicitar acceso, rectificación, supresión, limitación o portabilidad y reclamar ante la autoridad de protección de datos.',
        'Selon la finalité, le traitement repose sur la fourniture du service demandé, l’intérêt légitime de sécuriser le service ou le consentement pour les usages facultatifs. Selon le cas, vous pouvez retirer votre consentement, vous opposer au traitement, demander accès, rectification, effacement, limitation ou portabilité et saisir l’autorité de protection des données.'
      ),
    },
  ];
}
