# Sleeve Studio | Hackstage application and app plan

**Challenge:** Tools for Artists & Talents  
**Jackpot focus:** Automatically turn an artist’s song, voice notes, artwork, and footage into editable TikToks, Instagram Reels, and social ads.

[Application pitch](#application-pitch) · [App structure](#app-structure) · [Architecture map and walkthrough](#app-architecture-map) · [24-hour delivery plan](#24-hour-delivery-plan) · [Research](#research-and-design-decisions) · [Build prompt](#copy-ready-build-prompt)

## Application pitch

Sleeve Studio helps independent artists release a song and answers the question that comes right after: **“What do I post now?”** An artist uploads a finished mix, listens to two automatic masters at matched volume, and picks the one that feels right. Then Sleeve asks, **“Do you already have your cover, or do you want to make one together?”**

If the artwork is finished, the artist uploads it directly. Sleeve checks the file, shows what it will look like as a streaming thumbnail, and lets them approve it exactly as supplied. If they choose **Make it with Sleeve**, they can start with a photograph, illustration, reference image, written idea, or blank canvas. They can pick a preset, describe a direction in their own words, or do both. A reference can guide just the lighting, palette, composition, or texture. The artist decides what Sleeve can change and what needs to stay theirs.

Behind the editor is a library of **human-designed, coded album-cover templates**. Each template describes how to build a composition: where a portrait sits, how a long title breaks across lines, how much space a logo needs, and how type, grain, ink, and color work together. Imagine uploading a street photo and asking, *“Keep my friend’s face and my handwritten logo. Make it feel like a faded club flyer, with the title running down the left.”* Sleeve can suggest three layouts, use AI to extend the wall where the title needs room, and place the original logo on its own editable layer. The artist can take the crop from one version, the lettering from another, and turn down the grain. Those choices can carry through an EP, a series of singles, or an entire campaign.

The artist adds credits, chooses a release date, selects destinations such as Spotify and Apple Music, and reviews the audio, artwork, and metadata together. **For Hackstage, distribution is simulated.** Clicking **Publish demo release** opens the centerpiece of Sleeve Studio: **a first batch of TikToks and Instagram Reels already edited around the artist’s song.** The artist can press play immediately. They don’t have to write a prompt or learn a video editor to get their first draft.

**Each video starts with a reason someone might stop scrolling.** Suppose the artist records a voice note saying, *“I nearly cut this line from the chorus.”* Sleeve opens on that sentence, captions it, lowers the music under their voice, then brings the finished track up on the exact lyric. Give it an early voice memo and the final recording, and listeners hear the same phrase go from a bedroom idea to a released song. Give it a rehearsal clip, and Sleeve can open on the breath before the first note. With only the track and cover, it can animate the sleeve, reveal one line in time, or turn the official artwork into a release-day teaser. An artist who wants to appear on camera can also get a one-shot filming prompt, record it on their phone, and drop the take straight into the edit.

The artist sees the drafts side by side, with a different opening, musical moment, and invitation in each. One might ask listeners which version they prefer. Another might leave room for a fan to sing the next line. Sleeve handles the vertical crop, music timing, caption placement, and transitions. The artist can change the first three seconds, correct a word, or swap a shot without rebuilding the video. They can export two openings for the same clip and give each its own link to see which brings more people to the release page.

**An artist who already has a music video can upload the whole thing and ask Sleeve to turn it into social ads.** They choose what they want a viewer to do: hear the single, watch the full video, or reserve a ticket. Sleeve finds the edits in the footage, lines them up with the song, and suggests moments that work as short stories. Imagine a video where the singer waits alone on a night bus, then steps into a packed room just as the chorus hits. Sleeve can open one ad on the empty seat and let the crowd be the payoff. A second version can put the crowd in the very first frame. The artist sees both cuts, the timecodes they came from, and where each link will take the fan. They can pin a favorite shot, protect a wide composition, or move a caption away from someone’s face. Sleeve exports the vertical video, cover frame, caption, and campaign link together. For the demo, the ad is a real video file and the media spend is simulated.

**The same footage can also become a Reel that feels like something the artist would actually post.** Tap a shot and Sleeve offers a specific recording prompt, such as “What happened just before the bus doors opened?” The artist records a quick phone reply. Sleeve captions the real answer, lets the original scene play underneath, then brings the song back at the moment they described. If they have footage from the shoot, it can pair the camera-roll moment with the finished shot for a behind-the-scenes reveal. If all they have is the official video, it can make a short scene loop or give viewers a detail to spot on a second watch. Before export, the artist can listen with sound, preview it muted, and check what Instagram or TikTok’s interface might cover. One upload gives them an ad to run today and a personal story they can post later.

**That release page also becomes the artist’s website.** Sleeve builds the first version from the approved artwork, audio, credits, and bio. The artist chooses what a visitor should do first: play the song, watch the clip, buy a ticket, or browse merch. They can change the layout in plain language, preview it on a phone, and publish updates as new releases and shows arrive. For merch, Sleeve can put the sleeve emblem on the front of a shirt and the tracklist on the back, or turn the artwork into a poster. The artist controls placement, color, price, and concert pickup, with separate previews for the product and its print artwork.

After release, the **social and promotion assistant** gives the artist a practical next step. Someone starting from zero gets profile images, an editable bio, a link-in-bio page, and a walkthrough for setting up their accounts. Someone with an audience gets a release-week sequence: introduce the song with the voice-note clip, post the demo comparison, then invite listeners to answer a question or request a show. Sleeve can prepare two ad versions around the same excerpt, suggest a small test around an artist-selected budget, and track release-page visits and outbound listening clicks. It also recommends independent playlist curators by genre, mood, language, and submission criteria, explains each match, drafts a personal pitch, and lets the artist approve and track simulated applications. Official editorial pitching gets its own **pre-release** reminder.

For an ad test, Sleeve keeps the chorus, caption, audience, destination, and budget the same while the artist tries the two openings. The results answer two different questions: did people stay for the chorus, and did they visit the release page afterward? Where the artist has platform watch-time data, they can enter it alongside the visits measured by Sleeve’s links. If people watch the reveal but rarely open the page, the next suggested edit changes the invitation at the end. If they leave before the reveal, the artist can bring the musical payoff forward and preview the difference. A small or incomplete test stays labeled inconclusive.

**Sleeve Tickets closes the loop between discovering a song and seeing the artist live.** Fans can request a show in their city. When there’s enough interest, the artist can publish a confirmed event or propose one that goes ahead once reservations cover its costs. They set the venue budget, sections, sale windows, ticket limits, and perks. Early bird might offer a lower price for the first 30 fans. VIP might include soundcheck access, early entry, and a signed poster collected at the venue. Fans see the full price before reserving. The artist sees what each tier contributes after fees and fulfillment, while Sleeve earns a disclosed, capped fee per paid ticket. Our demo ends with a fan following a clip to the artist’s site and reserving the last VIP place. On the artist’s screen, the show changes from *proposed* to *confirmed*, and they can see exactly why the numbers now work.

## App structure

**One release is the unit of work.** The artist approves a master, artwork, and release details once. Clips, ads, merch, and the website all reference that release. A fan arriving from a clip opens the public artist page. The artist sees the resulting visit or reservation in the campaign workspace.

### Navigation and screens

| Area | Screen and primary decision | Saved result or next action |
|---|---|---|
| Release setup | Upload a mix, audition two masters at matched volume, and approve one. | Approved audio and a downloadable WAV. |
| Artwork | Choose **Upload finished cover** or **Make it with Sleeve**. On the assisted route, mix layout variants, lock a logo, adjust type and grain, and check the thumbnail. | Approved cover revision, original assets, and editable layers for assisted designs. |
| Release review | Check audio, cover, credits, date, and destinations. Show the editorial-pitch reminder while the song is still unreleased. | **Publish demo release** saves a simulated receipt and opens the three playable drafts. |
| Campaign / Clips | Play three edits side by side. Choose one, edit its opening or captions, then export. | Versioned timeline, playable MP4, posting caption, and tagged release link. |
| Campaign / Music-video ads | Upload a finished music video, mark the hook, choose a goal, compare two openings, and pin a shot. | Two variants with the same body and destination. The artist can also record commentary for an organic Reel. |
| Artist site and merch | Preview the fan page on mobile. Pick the first action, order the sections, and position art on a shirt or poster. | Release page with a player, merch, concerts, and city requests. Product previews and print artwork remain distinct. |
| Promotion | Choose a profile setup guide, release-week post, ad test, or curator pitch. Approve copy and inspect results. | Social kit, simulated submission history, and link-level activity with each metric’s source. |
| Live / Sleeve Tickets | Review city demand, create an event, set ticket tiers and perks, then check the break-even calculation. | Fan checkout, demo pass, remaining inventory, and estimated artist payout. |

### How the Jackpot engine chooses an edit

| What the artist supplies | What Sleeve assembles | What the artist can change |
|---|---|---|
| Song and finished cover | Intact framed artwork, title reveal, or moving background around the sleeve. | Excerpt, opening line, framing, and ending. |
| Layered cover and timed lyrics | Moving-sleeve Reel that reveals a lyric at its musical cue. | Layer motion, lyric timing, font, and safe-area placement. |
| Voice note and approved lyric | Behind-the-song story that ducks the track under speech and lands on the lyric. | Transcript, cue point, voice/music balance, and shot. |
| Early recording and final master | Before-and-after clip aligned on the same musical phrase. | Match point and transition. |
| Finished music video | Two ads with different first shots, or a scene-based Reel with recorded commentary. | Goal, source timecodes, protected wide shot, focal point, and call to action. |

### Data and dependencies

- **Artist and release.** Store artist profile, credits, date, destination choices, original media, and approved revision IDs. Publication points to a specific approved revision.
- **Creative assets.** A cover stores its source, crop, protected layers, and type. Each video timeline references source timecodes and an audio revision. Keep a working export available when a newer edit is rendered.
- **Campaign and site.** Each link records its variant and destination. Count page visits, player starts, outbound clicks, city requests, and reservations separately. Watch time entered from a platform carries a source label.
- **Events and reservations.** Each event owns its tiers, shared perk capacities, costs, deadline, and status. A reservation updates inventory and expected contribution together. Confirm a proposed show when total contribution covers fixed costs. Retrying checkout must produce only one reservation.

### Sleeve as the artist’s music distributor

The artist submits the release once through Sleeve and follows each selected store from the same dashboard. Sleeve collects the approved recordings and covers, organizes the catalog details, checks the package, and keeps a record of what was submitted to each destination. **In the Hackstage demo, this preparation and tracking work locally. Delivery to Spotify, Apple Music, and other music services is simulated.**

| Step | What the artist sees | What Sleeve does |
|---|---|---|
| Prepare the release | Choose single, EP, or album. Review artist and featured-artist names, track order, titles, credits, explicit flags, rights confirmation, release date, territories, and destinations. | Connect each track to its approved master and the release to its cover. Allow existing recording and release identifiers when supplied. Use clearly labeled internal demo IDs otherwise. |
| Check and approve | A checklist links issues such as a missing master, incomplete credit, or missing cover directly to the relevant editor. | Validate the package locally. When the artist approves, freeze a numbered revision with the exact files, metadata, destinations, and intended release date. |
| Submit once | **Publish demo release** returns one submission receipt and a separate status card for each selected store. | Save the package and queue one local mock delivery per destination. A repeated click reopens the existing receipt. Campaign drafts and the artist’s website can now use the approved snapshot. |
| Track delivery | Each card shows a labeled simulation timeline, for example *Queued → In review → Scheduled → Live (demo)*. A store can also request a correction while another proceeds. | A local simulator produces status events and timestamps. The presenter can advance the demo clock to release day. The page links to an internal preview. No files are sent to stores, no public listing is created, and no store approval is implied. |
| Resolve a correction | Open the store’s message, fix the affected field, and resubmit. | Preserve the earlier receipt and submit a new package revision to the affected destination. Keep the other destination’s status visible. |

For the live presentation, show Spotify as **Scheduled (demo)** and Apple Music as **Needs correction (demo)**. Open the Apple Music card, correct a seeded featured-artist spelling issue, and resubmit. The artist can then open their automatically generated Reels while the simulated delivery progresses. This demonstrates both sides of Sleeve: the distributor dashboard tells the artist where their music stands, and the campaign workspace gives them something they can use immediately.

## App architecture map

Sleeve has two entry points. The artist signs into a private workspace to make and approve a release. A fan opens a public release or event link to listen, request a city, or reserve a ticket. Both use the same release identity. Publishing creates a snapshot of the approved work, so an unfinished edit stays private until the artist approves it.

### Where each part runs

The boxes below describe responsibilities. For the 24-hour build, use one web app, one local media worker, SQLite, and a media directory. A database-backed jobs table is sufficient for the queue. The larger product can move media storage and rendering off the laptop without changing the artist’s workflow.

```mermaid
flowchart TD
  Artist["Artist workspace"] --> API["App server"]
  Fan["Fan site and ticket page"] --> API
  API --> Studio["Release and artwork editor"]
  API --> Publish["Release publication"]
  API --> Live["Events and reservations"]
  API --> Growth["Promotion and attribution"]
  Studio --> Files["Source media and exports"]
  Studio --> DB["SQLite project records"]
  Publish --> Delivery["Distribution simulator"]
  Delivery --> DB
  Publish --> DB
  Publish --> Queue["Media job queue"]
  Queue --> Worker["Audio and video worker"]
  Worker --> Files
  Worker --> DB
  Live --> DB
  Growth --> DB
```

The app server checks who can edit each project. Public routes expose the published release, available products, and open events. Fans never need access to raw uploads, private takes, pitch drafts, or the artist’s budget. Both the artist page and fan checkout read event availability from the same inventory.

### From approved release to campaign

```mermaid
flowchart TD
  Release["Approved release snapshot"] --> Site["Generate artist page"]
  Release --> Select["Select recipes from available assets"]
  Release --> Merch["Compose merch previews"]
  Select --> Personal["Voice, demo, or performance Reel"]
  Select --> Sleeve["Artwork or lyric Reel"]
  Select --> Ads["Music-video ad variants"]
  Personal --> Timeline["Save editable timelines"]
  Sleeve --> Timeline
  Ads --> Timeline
  Timeline --> Preview["Render previews"]
  Preview --> Edit["Artist edits one version"]
  Edit --> Export["Export MP4 and tagged link"]
  Site --> Visit["Fan visits release page"]
  Export --> Visit
  Visit --> Listen["Listen or browse merch"]
  Visit --> Concert["Request city or reserve ticket"]
```

### How one release moves through the app

1. **Start a project and ingest the media.** The artist can start with one mix and a finished cover. Optional voice notes, stems, early recordings, references, lyrics, and clips each get a role. Keep originals intact. Inspect file format, dimensions, duration, and audio tracks at ingest. Store analysis such as scene boundaries separately so a caption edit never requires reanalyzing a whole music video.
2. **Approve the sound and sleeve.** The audio worker renders two treatments, measures the output, and supplies gain adjustments for a fair listening comparison. Playback gain stays separate from the exported master. Finished artwork follows a direct approval route. Assisted artwork stores layout rules, original image and logo layers, protected regions, crop, type, and textures. An AI suggestion creates a candidate revision. The artist can accept a background while keeping the original face, logo, or lettering.
3. **Publish a specific version.** Review checks that an approved master and cover exist and that credits, date, and destinations are present. One transaction records the release snapshot, simulated distribution receipt, and pending campaign jobs. Repeated clicks reuse the same result. The public page can appear while individual previews render. For the seeded demo, prepared previews appear immediately when their input versions match.
4. **Build the first three Reels.** The recipe selector checks available assets. A voice-note story needs real speech and a matching musical cue. A demo comparison needs two recordings aligned on the same phrase. When the artist supplies only song and art, artwork-led treatments remain available. Each recipe produces an editable timeline with source ranges, speech/music levels, captions, focal points, and an ending. FFmpeg renders the timeline. Moving a caption or changing an opening creates a new revision of that draft and queues only its render.
5. **Convert a supplied music video into ads.** Split the video into candidate shots, let the artist mark the hook, and assemble two openings around the same musical passage. Keep the remaining edit, destination, and campaign settings consistent. Preserve the source audio timing for lip-synced footage or use an artist-confirmed sync point. Preview framing and subtitle safe areas. Export the video, poster frame, approved copy, and a link carrying its variant ID. A commentary Reel can reuse the same shot analysis and add the artist’s recorded answer.
6. **Generate the website and merch.** The site builder reads the published snapshot into page sections for the player, bio, credits, merch, and shows. A request such as “put the next concert first” updates section order and gives the artist a mobile preview before approval. The merch composer scales artwork layers to a garment or poster print area and calculates effective resolution. It saves the print layout separately from the product mockup. A later artist-approved site edit can change the homepage without rerendering audio or video.
7. **Prepare the next social action.** The promotion assistant uses the actual assets available: a new account gets a bio, avatar, launch post, and setup guide; an established artist gets a release-week sequence and ad variants. Curator matching filters the demo directory against language, genre, mood, and submission windows. Each application retains its matched criteria, draft, artist approval, and simulated status. Official editorial reminders belong before the release date. No platform account or curator receives a message during the demo.
8. **Follow the fan’s visit.** A tagged link records which variant brought the fan to which release. Separate events record a page visit, player start, outbound listening click, city request, and ticket reservation. A direct visit has no variant attribution. Imported or manually supplied watch time carries a platform label. An outbound click alone cannot establish that the fan streamed the song.
9. **Confirm a show through reservations.** The artist sets fixed costs, a deadline, tier capacities, order limits, and perks. At checkout, validate the sale window, event deadline, remaining tier and shared-perk capacity, and the fan’s all-in price. Commit the reservation and inventory changes together. For a proposed event, compare total reserved contribution after per-ticket deductions with fixed costs. Once the threshold is reached, switch the event to confirmed once and issue the appropriate demo passes. If time runs out first, expire the holds and restore inventory. A normal confirmed event skips the threshold check.

**Illustrative ticket calculation.** Suppose a proposed show needs another 100 RON to cover fixed costs. A VIP reservation brings in 150 RON and incurs 30 RON of perk costs, 5 RON of processing, and a 5 RON Sleeve fee. Its contribution is 110 RON. If the VIP tier and its shared perk still have capacity, the reservation confirms the show with a 10 RON surplus. These are sample inputs; the demo simulates payment.

### State, ownership, and recovery

| Record | What it owns | What happens when something changes |
|---|---|---|
| Release and revision | Artist, credits, dates, source IDs, approved master and cover | Saving creates a draft. Publishing selects an approved snapshot and keeps previously exported files traceable. |
| Render job and timeline | Input revisions, recipe, edit instructions, status, output file | Jobs move through queued, running, and ready or failed. Retry uses the same inputs. A failed job leaves the last successful export available. |
| Site and merch layout | Published release ID, section order, product placements, fan destination | Updating a section refreshes the site. Updating print placement refreshes the mockup and print proof. |
| Campaign variant and visit | Clip version, objective, destination, event source | A changed opening gets a distinct variant ID. Prior visits remain attributed to the version the fan actually saw. |
| Event, tier, perk, and reservation | Fixed costs, sale rules, shared capacity, reservation status | Repeated checkout uses the original reservation. Concurrent requests for the last VIP place can produce only one successful reservation. |

### What the judges can verify

The planned live path covers cover edits, three playable previews, at least one fresh MP4 export, a working fan page, a tagged visit, and a reservation that changes inventory and show status. The prototype can use prepared AI variations and cached previews for its sample release. Distribution receipts, external posting, curator submissions, ad spend, merch fulfillment, and ticket payments are simulated. The public-facing workflow can run on the presentation laptop.


## 24-hour delivery plan

| Hours | Priority | Exit check |
|---|---|---|
| 0–3 | Prepare licensed sample assets, mark the hook and speech cues, define the shared records, and render a simple vertical video. | Play an exported file with sound outside the app. |
| 3–10 | Build the three core video recipes, cover renderer, and master selection. Reuse the timeline renderer for the two music-video ad openings. | Approve both cover routes and play one edit whose musical payoff matches its cue. |
| 10–16 | Connect publication, three playable drafts, post-edit export, and the artist page. | Change a shot, render the clip, play it, and follow its tagged link. |
| 16–20 | Connect one merch product, the curator and growth screens, and one proposed show with a limited VIP tier. | One reservation updates capacity, artist payout, and show status together. |
| 20–24 | Test with a changed title, locked logo, edited opening, and repeat checkout. Rehearse on the presentation laptop. | Run the three-minute journey from a reset, refresh, and verify saved state. |

**Scope decision for a small team:** protect the three-video reveal, one newly rendered MP4, cover approval, and the clip-to-ticket journey. Use cached sample previews while rendering, prepared AI treatments, one-screen secondary workflows, and clearly labeled simulated distribution, platform posting, ad spend, curator submissions, and payments. Treat extra video recipes as filming prompts until implemented.

**Three-minute presentation:** open on the strongest ten seconds of video. Show the artist’s real inputs and one cover edit. Publish, compare the drafts, and change an opening. Follow that variant’s link as a fan, reserve the final VIP place, then switch to the artist view to show the change in payout and event status.

## Research and design decisions

| Research finding | How it shapes Sleeve |
|---|---|
| Hackstage explicitly asks for automatically made, UGC-style videos for artists and their songs. TikTok’s creative guidance describes a hook, body, and close. [12–13 December, Bucharest](https://hackstage.ai/?utm_source=chatgpt.com) | **Show three playable videos as soon as the release is published.** Give each a distinct story, an audible musical payoff, and a reason to respond. Put the artist’s own voice or footage in the opening whenever available. |
| Instagram’s Trial Reels let creators try content with non-followers. TikTok restricts direct posts from unaudited API clients to private viewing. [about.fb.com](https://about.fb.com/news/2024/12/trial-reels-try-content-non-followers-first-see-what-perfoms-best/?utm_source=chatgpt.com) | Export two edits that differ only in their opening, with captions and posting instructions. Let the artist run the platform test. Sleeve can measure visits through its own links and identify which results came from the platform. |
| Adobe Express supports editable album templates and personal uploads. Adobe’s generative-fill workflow combines selections, references, and written instructions. Cloudinary documents focal-point-aware cropping. [www.adobe.com](https://www.adobe.com/express/create/cover/album?msockid=1cefe01aefeb61c103b6f695ee1f60d5\&utm_source=chatgpt.com) | Keep layout, typography, and original assets editable. Give AI a bounded job, such as extending a background. Save the focal point so the subject remains visible when a square cover becomes a vertical clip. |
| Bandzoogle already combines music, streaming links, merch, mailing lists, and tour dates on artist pages. Spotify offers editorial pitching for **upcoming, unreleased** music. [Bandzoogle](https://bandzoogle.com/features/smart-links?utm_source=chatgpt.com) | Sleeve’s advantage is **how the site gets made**: the artist approves the release once and the site inherits it. Surface the editorial deadline before publication, then use the post-release workspace for independent outreach and campaign follow-up. |
| Ticketmaster describes VIP packages that can include soundcheck access, signed items, or meet-and-greets. [Ticketmaster Help](https://help.ticketmaster.com/hc/en-us/articles/9785984155409-What-is-a-VIP-package-and-how-do-I-purchase-one?utm_source=chatgpt.com) | Model each perk with its own capacity or cost. A soundcheck may only fit ten people, and a signed poster costs money to fulfill. Counting those details makes the artist’s break-even estimate more useful. |
| Adobe documents finding cut points in a finished video and generating motion keyframes to follow a subject during reframing. [Scene Edit Detection](https://helpx.adobe.com/uk/premiere/desktop/edit-projects/change-clip-sequence/detect-edit-points-using-scene-edit-detection.html) · [Auto Reframe](https://helpx.adobe.com/uk/premiere/desktop/add-video-effects/commonly-used-effects/add-auto-reframe-effect-to-a-clip.html) | Start with the artist’s actual shots. Choose and crop each shot separately, allow a focal-point correction, and protect wide shots that need the full frame. |
| TikTok recommends sound, vertical framing, safe-zone placement, and keeping other settings constant during a split test. [Creative guidance](https://ads.tiktok.com/resources/help/article/creative-best-practices) · [Split-test guide](https://ads.tiktok.com/business/library/LeadGen_Vertical_Playbook_Walk.pdf) | Export two ad openings at the same duration with the same chorus and destination. Give each a trackable link and an editable placement preview. |
| Instagram documents total and average watch time for Reels. [Reels insights](https://about.fb.com/news/2023/04/instagram-reels-trending-audio-and-gifts-updates/) | Pair artist-supplied watch metrics with Sleeve’s own link visits. Label each metric’s source and keep missing figures empty. |

## Copy-ready build prompt

```text
Build Sleeve Studio for Hackstage’s “Tools for Artists & Talents” challenge. The centerpiece is the “Automated content for artists” Jackpot: an artist publishes a demo release and immediately receives three distinct, playable TikTok/Instagram Reel drafts made from that release. Build a single connected journey that a judge can experience in three minutes.

DEMO CONTRACT

Use one fictional artist, original or licensed media, and a preloaded project. Include a stereo track, an early recording of the same phrase, a short performance clip, a portrait or street photo, a transparent logo, a spoken anecdote, and artist-approved lyrics. Supply timestamps and transcripts for the sample. Allow replacement uploads. Keep the product genre-neutral.

Use the team’s fastest familiar stack. A sensible default is TypeScript, SQLite, SVG or Canvas for artwork, and FFmpeg for media rendering. The demo must run without external credentials. Clearly identify prepared AI examples, fictional curator data, simulated distribution, simulated applications, and simulated payments.

Share one release record across every screen. Persist original assets, approved revisions, credits, title, artist name, selected excerpt, release date, and destinations. Save enough timeline and layer data to regenerate outputs after an edit.

1. MASTER AND COVER

Accept a stereo WAV, offer two conservative preset masters, and provide loudness-matched A/B playback at the same timestamp. Export the selected processed WAV.

The cover screen starts with two equal choices:
• Upload finished cover. Preserve the source file, check format and dimensions, show a thumbnail proof, and allow immediate approval. Carry the entire artwork into downstream formats unless the artist approves a crop.
• Make it with Sleeve. Offer three coded presets and a blank canvas. Use photo, illustration, logo, prompt, and optional reference inputs. Ask which reference traits to borrow and which source elements must stay intact.

Implement one data-driven renderer. Each preset defines the grid, crop, focal point, protected regions, text bounds, line-break behavior, font choices, logo margins, layer order, palette, and texture blending. Use three visually distinct directions: documentary portrait, photocopied club flyer, and typography-led sleeve. Keep the original logo and artist/title lettering as independent layers.

Show three composition proposals from a brief. Allow the artist to borrow one proposal’s crop or typography, move the title, lock the logo, adjust grain, undo an edit, and approve a revision. Use prepared AI treatments for the sample if a provider is unavailable. Actual layout edits and square export must work. Flag low-resolution imagery and overflowing text. Test a long title.

2. RELEASE REVIEW AND SIMULATED DISTRIBUTION

Show the track, approved cover, credits, release date, and destinations together. Include the official editorial-pitch reminder before release. “Publish demo release” saves a clearly labeled simulated receipt, generates the artist page, and opens the video workspace. Preserve a resettable pre-publication state for the presentation.

Implement Sleeve’s distributor dashboard within release review. Save an immutable package manifest and one delivery record per selected platform. Include the store, revision, current status, timestamped history, and any correction reason. Use local deterministic transitions and a demo clock. Label every store status and receipt as simulated. For the test, submit to two stores, advance one to Scheduled, request a correction on the other, amend and resubmit that destination, then refresh. Confirm the first store retains its status, the old manifest remains readable, and repeated submission creates no duplicate jobs. Keep campaign generation independent of simulated store acceptance. The 24-hour build uses the seeded single for this flow.

3. JACKPOT — AUTOMATIC CREATOR-STYLE VIDEO ENGINE

On publication, select three recipes based on available source material. Automatically assemble real playable previews. Represent each video as an editable timeline: opening, source assets, music in/out points, speech cues, caption cues, crop, artwork layers, and ending.

Implement these three complete sample recipes:
A. The line I nearly cut. Open on the artist’s recorded anecdote. Caption the real words, duck the music during speech, and land on the lyric they referenced.
B. Voice memo to final master. Align the same musical phrase in both recordings. Play the early version, cut on the matching beat, then reveal the released version. Add simple “first recording” and “final version” labels.
C. The moving sleeve. Animate approved design layers, reveal an artist-supplied lyric in time, and end with the release identity. For flat uploaded artwork, frame the intact cover and animate the surrounding elements.

Design the recipe registry to support these additional ideas. Show them as optional concepts or filming prompts unless implemented:
• One-take invitation: the artist records “I wrote this after…” and Sleeve cuts to the hook.
• Open verse: invite a fan to sing over an artist-provided instrumental passage.
• Guess the next line: pause on an approved lyric and reveal the answer on the beat.
• Isolated detail: play a supplied vocal, harmony, or percussion stem, then bring in the full arrangement.
• Camera-roll diary: turn three artist-selected moments into a short story that lands on the chorus.
• Cover reveal: start on a small visual detail and pull back to reveal the complete sleeve.
• Rehearsal to stage: match a rehearsal moment with the corresponding live performance.
• Fan question: turn an artist-approved question and recorded answer into a reply clip.
• City invitation: use a recorded invitation and the hook to send listeners to a city-request page.
• Show-day invite: combine real event details, a performance excerpt, and the artist’s ticket link.

Every recipe must declare required assets and a fallback. With only song and art, produce three honest opening treatments from those assets. For arbitrary uploads, let the artist mark the hook or lyric entry. Use only supplied quotes, lyrics, stems, and event details.

The artist can change the first three seconds, select the excerpt, correct a caption, replace a shot, and preview the result. Keep captions readable inside mobile safe areas. Let the artist make two opening variants while keeping the rest constant. Generate distinct release links and posting captions. Export at least one newly rendered 9:16 MP4 with sound after an edit. Ensure it plays outside the app. Provide manual posting handoffs.

Music-video input for the same Jackpot engine: accept an original or licensed MP4/MOV and an optional behind-the-scenes clip. Seed a short landscape video with a recognisable setup, reveal, and chorus. On ingest, use ffprobe for file details, FFmpeg scene-change detection for candidate shot boundaries, and a simple shot strip with clickable source timecodes. Reuse a cached analysis for the sample. Let the artist mark the chorus, select a subject or focal point per shot, and pin a shot. Keep lip-synced performance frames aligned with their audio. If the video edit and approved master have different timing, retain the video mix or ask the artist to mark a sync point. Frame a wide shot intact when a vertical crop would lose the action.

Add “Turn music video into ads” and “Make a Reel from this scene” to the existing video workspace. For ads, take an objective, destination, length, and the chosen song moment. Build a 15-second pair on the existing timeline renderer: opening A establishes the scene, opening B starts on the reveal, and both share the same body, music, closing invitation, and destination. Use unique tracking parameters. Include safe-area overlays, muted preview, exportable cover frame, caption, and playable H.264/AAC vertical MP4. Preserve source timecodes and allow a swap without rerunning shot detection.

For organic Reels, add a director-commentary recipe: tap a source shot, show a specific recording prompt, accept an artist-recorded answer, overlay its approved transcript, duck the music, then return to the shot in sync. With behind-the-scenes footage, offer a before/after reveal. With video only, offer a scene loop with an artist-approved opening line. One commentary preview is enough for the demo. Optional polish: an editable loop point, alternative thumbnail, and side-by-side previews with sound off.

4. AUTOMATIC ARTIST WEBSITE AND MERCH

Generate a mobile artist page using the approved art, type, palette, audio, credits, and release copy. Include a player, streaming destinations marked as demo links, bio, merch, concerts, and a city-request form. Let the artist choose which action appears first, edit the bio, change the accent, reorder sections, and preview on mobile. Demonstrate one plain-language instruction such as “Put the next show above merch” through a bounded command.

Generate a shirt front/back and poster preview. Let the artist place the emblem on the chest and title or tracklist on the back. Support product color, price, and event pickup. Keep print artwork distinct from mockup imagery and display effective resolution at the selected print width. Simulate fulfillment.

5. SOCIAL, ADVERTISING, AND PLAYLIST ASSISTANCE

For a new artist, generate an avatar crop, bio, link-in-bio page, introductory post, and guided account-setup checklist. For an existing artist, generate a release-week sequence using the actual clips already created. Each suggested action should state the asset, audience, destination, and result to measure.

Create two ad drafts from the same excerpt with different openings. Let the artist choose a test budget. Simulate spend and label it clearly. Track real local demo events for release-page visits, player starts, outbound listening clicks, city requests, and reservations. Keep those metrics distinct from external streams or follower counts.

Add a music-video ad handoff containing the two rendered variants or one live export plus a cached sample, poster frames, approved copy, audience brief, test budget, and destination links. Simulate campaign launch. Record local tagged visits and downstream actions. Accept manually entered platform watch-time figures with a source label. Show cost per visit only when both spend and visits are available on a consistent basis. Include “insufficient data” when appropriate. Keep organic Reel results separate from the paid test.

Provide a small fictional curator directory with genre, mood, language, and submission rules. Explain each match, draft a pitch from release facts, let the artist personalize and approve a batch, and show simulated submission status. Keep official pre-release editorial pitching separate from post-release independent outreach.

6. SLEEVE TICKETS

Build a mobile event page and a reusable tier editor. Seed early bird, general admission, and VIP. Support price, capacity, section, sale window, order limit, perks, and pickup details. Include one limited-capacity VIP perk. Support confirmed shows and proposed shows with reservation deadlines.

Display the fan’s all-in total before reservation. Show the artist fixed venue and crew costs, per-tier fulfillment costs, illustrative processing costs, a disclosed capped Sleeve fee, and estimated take-home. Label sample rates. If tax is displayed, treat it as a separate illustrative input.

For proposed shows, calculate whether the contribution of the actual reserved tier mix covers fixed costs. Seed one show a single VIP reservation away from break-even. Simulate reservation and ticket issuance. Enforce inventory and perk capacity, prevent duplicate confirmation on retry, and expire unsuccessful proposed-show reservations. Let the judge see the artist’s numbers before and after the fan reserves.

7. TIMEBOX AND DEFINITION OF DONE

Hours 0–3: Prepare and timestamp the sample media. Define release, template, timeline, and event records. Get one bare-bones vertical video rendering with sound immediately.
Hours 3–10: Build the three video recipes and the cover renderer in parallel if team size allows. Finish direct cover upload, a protected logo layer, editable type, and master selection.
Hours 10–16: Connect simulated publication to three playable drafts, post-edit MP4 export, and the generated fan page. This is the core demo milestone.
Hours 16–20: Connect one shirt, one poster, one curator workflow, one growth plan, and one customizable VIP event. Keep secondary flows to one screen each.
Hours 20–24: Test both artwork routes, fix failures, and rehearse. Pre-render sample previews where helpful. If time slips, reduce secondary controls and extra recipes before cutting the automatic three-video reveal or live export.

Fit the additions inside the same timebox. In hours 0–3 include the music video, sample shot list, and chorus timestamp. In hours 3–10 reuse the timeline renderer for scene selection and the two ad openings. In hours 10–16 render one edited ad live and verify audiovisual sync. In hours 16–20 connect its tagged destination to the existing release-page analytics. Use the existing test and rehearsal window for mobile safe areas, shot swaps, missing watch-time data, and the finished-video upload. Use cached sample analysis if scene detection is slow; leave advanced subject tracking and platform analytics imports for later.

Acceptance test: approve a finished cover unchanged. Try the assisted route with a long title and locked logo. Publish. Play three different drafts, edit an opening, export the MP4, and play it outside the app. Open its release link, reserve the final VIP place, and verify inventory, payout, and show status. Refresh and confirm persistence.

Additional acceptance test: upload the supplied landscape music video, choose “Listen to the single,” and generate two 15-second ad drafts. Verify different first three seconds, identical remainder, correct release link, and stable lip sync. Pin a different shot and export a real vertical MP4. Open variant B’s tagged link and verify a local visit for B only. Switch to the personal Reel, play the artist’s actual commentary, and check that the song returns at the selected scene.

Live presentation order: open with ten seconds of the strongest generated video so the jury experiences the Jackpot immediately. Then show the inputs that produced it, make one visible artist edit, publish, and follow one fan from the clip to the reservation.
```
