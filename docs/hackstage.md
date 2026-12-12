# Hackstage 2026 — selection strategy and demo

Reviewed 12 December 2026. Primary sources: [official event site and public jury](https://hackstage.ai/) and [official rules, as amended](https://hackstage.ai/rules). The analysis below maps published roles and weighted criteria to useful product evidence. It does not claim individual judges' preferences, inside knowledge, sponsorship, a partnership or a probability of selection.

## Why this project fits

For **Tools for Artists & Talents**, the Jackpot brief asks for automated UGC-style videos for TikTok and Instagram. The current demo focuses on one recipe. The Stan brothers show how an artist can turn a master and cover into two vertical videos, choose a public preview and see visits by campaign link. Footage-based recipes and ticket attribution are possible extensions.

**Which opening would make you stop scrolling?** Both Stan brothers write code. Eric, a full-stack programmer focused on AI and product design, opens one campaign link. David uses a counterexample from competitive programming practice to explain why one visitor can generate ten visits. The brothers then show how the same timing rule connects Eric’s input field to David’s timeline compiler.

The organizing ecosystem shown on the site includes Global Records Group, Global Records, NIBIRU, Beach, Please!, Selly Media Network, Vidra Productions, WBT, Honua Music Group and The Drop. A potential pilot would serve a label's release team and independent artists: authorized artist-owned assets in, short-form content drafts and local engagement/conversion signals out. Offer a limited pilot to measure editor time saved, content approval rate, output cost and attributed actions. Do not imply those organizations are users or have agreed to a pilot.

## Published scoring and how Sleeve can earn evidence

| Official criterion | Weight | Demonstrable evidence |
| --- | ---: | --- |
| Impact | 30% | Use a single release and propose a five-artist pilot measuring time to two approved clips. |
| Functionality | 25% | Start one real render, show a previously exported A/B pair, open campaign link B and check the visit counter after Refresh. Return to the new project's actual status. |
| Originality | 20% | Let the audience see the motion change while the audio stays fixed, then connect a visit to a specific campaign link. |
| Applicability | 15% | Show how the artist chooses the public preview and keeps the master private. |
| Presentation | 10% | Leave three seconds for music and hand the audience's question from one brother to the other. |

The rules specify individual scores 1–4 and weighted jury averages. Impact, followed by functionality, breaks ties. Together they are 55% of the score. Prioritize a verified creative and conversion path over extra half-working dashboards. Keep an offline version accessible and an honestly labeled sample for recovery.

## Public jury — relevance to Sleeve

The website currently lists fourteen individuals; article 6.1 of the published rules says twelve members. The actual attendance and panel assignment are not confirmed. These are roles published on the event site, with possible long-term evaluation topics. For current demo evidence and the designated speaker for each question, see [the Romanian jury sheet](PITCH_PLAN.md#8-cine-răspunde-în-funcție-de-întrebare).

| Public juror | Listed role | Evidence to show |
| --- | --- | --- |
| Laurențiu Bălașa | Bible Chat CEO/co-founder | Simple first-use workflow, understandable value, measurable adoption |
| Alex Cotoi | Music producer | Same-level master comparison, actual music timing, no synthetic vocal or face distortion |
| Alex Coțofană | Global Records Head of Marketing | Controlled hook test, tagged visits and conversion, real exports with consistent campaign conditions |
| Alexandra Crăciunescu | Global Records Music Distribution & Web Developer | Valid release metadata, store receipts labeled simulation, approved snapshot and real B2B delivery API path |
| Alexandra Hash | Vidra Productions CEO & Head of Film | Strong edit using real footage, source timecodes, safe crops, sync and editable shot selection |
| Claudiu Ilioiu | WBT General Manager | Artist onboarding and content approval, repeatable release process, transparent workload savings |
| Mihai Ionică | Nibiru / Beach, Please! Web Developer | Real mobile artist page, traceable link, responsive ticket inventory and reliable integration |
| Marius Iordache | Bible Chat co-founder & CTO | Typed timelines, AI validation, resilient queues, offline fallback, independent tests |
| Ștefan Lucian | Global Records CEO & Global Records Group founder | Potential multi-artist label pilot, unit economics and reliable distribution handoff |
| The Motans | Artist & Investor | Artist creative control, editable authentic story, preservation of identity and song |
| Dan Oros | Google COM; entrepreneur & AI advisor | Clear AI contribution, source-grounded reasoning, provider cost and measured output |
| Andrei Pitiș | Genezio CEO/co-founder | Shippable architecture, real workflow, deployment path and operational scalability |
| Andrei Șelaru | Beach, Please! CEO | Short-form clip that earns attention, traceable fan action, event demand and transparent commercial result |
| Marius Stancu | Bible Chat Chief Creative Officer | Quality and range of creative concepts, a compelling visual system and clear product narrative |

## Live demo for the Stan brothers

Use the [Romanian stage script](../DEMO_SCRIPT.md) and [production plan and research](PITCH_PLAN.md) for the current build. The product and scoring sections above describe broader goals. [Official rules, Art. 5.6](https://hackstage.ai/rules) allow four minutes for the presentation and three minutes for questions. For the intermediate review, the same script includes a 30-second segment per speaker.

| Time | Lead | Evidence |
| --- | --- | --- |
| 0:00–1:50 | Eric Stan (flarf), The Marketer | Play B, press T to introduce the brothers, point to zero in Audio start, start Jackpot and compare both saved exports. Open link B and press D to hand over. |
| 1:50–3:40 | David Stan, The Technician | Check the visit count. Use 9 to show why the last valid start is 9 seconds. Use 3 to compare 90 different frames and 360 matching frames. Check the new render and invite five artists to a pilot. |
| 3:40–4:00 | Shared buffer | Keep the closing question visible over the concert scene. |

### Before the demo

1. Rehearse on an isolated local workspace. Prepare a published test preview, both campaign links, and a pair of downloaded MP4s. Keep the earlier project's numbers visible when checking visits.
2. Try the [projection player](demo-player.html) offline with the prepared media. The portable copy in `demo-assets/Sleeve-Stan.html` includes the videos and rehearsal captures. Press R for a 44-second rehearsal. Run `node docs/pack-demo.mjs --verify` to check the frame and audio claims and rebuild the portable file. Git ignores that directory, so copy the portable file separately to the backup laptop.
3. Keep the claims precise. The AI-generated demo artwork is documented in [demo visuals](demo-visuals.md). The prepared artwork came from ImageGen. The separate fal integration has mock tests. In the demo, FFmpeg adds a slow zoom and turquoise border to B for three seconds. Visits include repeat requests. The free event workflow is separate. Paid VIP funding, retention lift and AI-selected shots are outside this demonstration.
4. Target 09:00 on 13 December for the final rehearsal. Submission closes at **10:00 Bucharest time**. Follow any organizer-announced schedule adjustment.

## Eligibility, transparency and IP checklist

The official event rules (Arts. 5, 8, 9) take precedence over the planning PDF.

- Construction window: 12 December 2026 10:00 to 13 December 2026 10:00 local time. Ideas, sketches and research prepared earlier are allowed; participant-written challenge-specific code from before the event is not eligible. The visible Git commits at 10:14 and 10:45 on 12 December are inside the window, but timestamps alone do not prove when code was authored. Preserve truthful provenance and exclude any earlier challenge code; ask the organizer about uncertain components. Do not modify history to obscure origins.
- List frameworks, open-source components, datasets, assets and AI tools, and accurately disclose which parts were AI-generated/assisted. Current likely manifest: Laravel, Inertia, Vue, Vite, Tailwind, WaveSurfer, PostgreSQL, FFmpeg and coding AI assistance; add actual runtime providers and all assets used before submission. Distinguish actual usage from planned dependencies.
- All real media requires permission under Art. 9, including relevant exceptions only as authorized by the organizer. Never synthesize someone else's identity; the event expressly restricts deepfakes and use of organizer/partner materials. Label AI-generated/manipulated content. Do not publish event-restricted materials outside the event or retain them contrary to instructions. Use fictional fan data for tests.
- The event's IP clause includes an organizer option for a non-exclusive internal-use license, with details in Art. 8. Review the current rules before submitting. Do not claim organizer endorsement, access to partner data or permission to distribute music.
- No fake commits, real charges, unsolicited curator messages or invented campaign performance. Confirm all production-only integrations remain disabled unless independently approved and appropriate.
