# Cover Art — implementation research

> Product and provider research, not a list of released features. Model names, costs and proposed routes are not runtime configuration. See the [current feature and integration guide](../docs/integrations.md) and [setup](../QUICK_START.md).

The [album guide](album-engine.md#artwork-in-the-connected-workspace) describes the current Canvas editor and optional prompt-to-cover workflow with Gemini template selection and fal background generation. The masked editing, version storage and provider comparisons below are proposals.

Research snapshot: 12 December 2026. USD list prices from provider documentation; taxes, storage, retries, resolution and input-token charges can change the total. No paid inference was performed. Provider choice is provisional until a small blind comparison with licensed test media.

## Recommendation

Build Sleeve's album-cover editor as a deterministic, layered design system with optional generative backgrounds. The artist can choose **upload as-is**, human-designed template, AI-assisted artwork or a hybrid. Keep typography, logo, portrait and brand assets separately editable. Use fal for low-cost draft generation and masked inpainting; compare Nano Banana for reference-heavy tasks and GPT Image for difficult edits. The provider must never be responsible for enforcing a protected pixel region.

| Option | Role | Verified unit pricing | Decision |
| --- | --- | --- | --- |
| fal FLUX.1 Schnell | Draft backgrounds / abstract covers | $0.003/MP | Default cheap exploration; 3 × 1 MP ≈ $0.009 |
| fal FLUX.1 Pro Fill | Mask-guided inpainting | $0.05/MP, rounded upward | Default controlled background edits; 1,000² costs $0.05; 1,024² may bill as 2 MP ($0.10) |
| fal Nano Banana 2.1 Edit | Multi-reference, semantic art direction | Example with two 1K references: $0.044 (1K), $0.063 (2K), $0.138 (4K); actual token usage varies | Alternative for reference-aware edits; enforce protection locally |
| OpenAI GPT Image 2.6 Flare / Sunburst | Iteration / detailed artwork | Standard image output $30/M tokens, image input $8/M, text input $5/M; per-image total depends on resolution and quality | Compare selectively for challenging art direction; confirm availability and organization verification |
| Local SVG/Canvas and deterministic compositor | Type, grain, frame, palette, composition, protected logo | No external inference fee | Always available, renders editable layouts and offline demo |

A practical cover budget: three 1 MP Schnell concepts ($0.009) and two 1 MP Fill edits ($0.10) = **$0.109** before retry/storage. If a final 3,000×3,000 inpaint is supported by the endpoint, its nominal 9 MP price alone is $0.45; prefer a high-quality original source, native final composition and a single selected background upscale rather than generating every revision at full resolution. A 3,000×3,000 file with an upscaled low-resolution photo is not inherently print quality.

## UI and render architecture

1. **Import.** Store the original source by SHA-256, validate MIME and decoded dimensions, normalize orientation and preview it without re-encoding the uploaded original. For as-is approval, freeze the original file and metadata; export a thumbnail derivative separately.
2. **Template.** Each JSON template declares canvas dimensions, layers with normalized coordinates, focal point, title bounds, font roles, text wrapping, colors, grain and margins. Implement three distinct directions (documentary portrait, photocopied flyer, typography-led) and blank canvas. Use vue-konva for layer editing and preview; the backend renders the same layer specification to PNG. Fonts are pinned, licensed and bundled so preview and output agree.
3. **Protect.** Artist paints locked polygon/mask regions around face, signature or logo. Store mask coordinates at the original design resolution, and mark locked layer IDs. Build a binary edit mask from the inverse of the union of protected regions. Use provider-specific mask polarity and check it in an integration test. Treat the provider output as a candidate background, never overwrite the source.
4. **Composite.** Resize the candidate into the exact base coordinate system; output original pixels inside the protected mask and generated pixels only outside it. Feather on the editable side of the boundary. Draw original logo, type and all protected layers above the candidate. Verify the pixel difference over locked areas is zero before final encoding (except an explicitly approved geometric transform). A prompt alone cannot guarantee identity or a perfect lock.
5. **Preview and approve.** Return three variants, allow the artist to borrow layout/type/texture settings, inspect a 64px thumbnail and compare before/after. Save an immutable approved revision with layer manifest, provider model, prompt, source hash, mask hash and result hash. Invalidate dependent renders only after approval; keep previous export available.

Example proposed layer contract:

    {
      "schemaVersion": 1,
      "canvas": {"width": 3000, "height": 3000},
      "sourceAssetId": "asset_portrait",
      "templateId": "club-flyer-v1",
      "layers": [
        {"id":"portrait","kind":"image","assetId":"asset_portrait","locked":true,"rect":[0.15,0.12,0.70,0.76]},
        {"id":"signature","kind":"image","assetId":"asset_logo","locked":true,"rect":[0.72,0.82,0.16,0.10]},
        {"id":"title","kind":"text","text":"Unde scurte","font":"Manrope","rect":[0.08,0.08,0.65,0.22],"locked":false}
      ],
      "protectedMaskAssetId":"asset_mask",
      "mode":"hybrid"
    }

Backend implementation proposal: CoverTemplateService, CoverGenerationProvider interface, FalImageProvider, CoverCompositeService (GD/Imagick or FFmpeg for composition after capability check), GenerateCoverVariant queue job. Use Laravel HTTP requests with timeouts and stable request IDs; the fal queue returns a provider request ID for polling. Store outputs privately in local storage; do not expose localhost-only URLs to an external provider. For authorized assets, upload to the provider via a supported upload flow or supply a narrow, short-lived externally reachable signed URL. Validate downloaded image dimensions, MIME, size and trusted origin before processing. Never log credentials, private URLs or unpublished artwork.

Proposed routes: POST /api/v1/releases/{id}/covers (draft), POST /covers/{id}/variants (async, 202), GET /jobs/{id}, PATCH /covers/{id}/layers (revision), POST /covers/{id}/approve (immutable snapshot). In mock mode the frontend reads fixture revisions and pre-approved local artwork; no provider credentials are needed. Limit default generation to three previews, enforce per-project budget and let the artist explicitly request further edits.

## Provider qualification

Use 6 licensed cases: portrait with fine facial detail, transparent handwriting logo, long title, black-and-white texture, dark photo, and two references. Compare default Fill + compositing versus Nano Banana and Flare on the same brief. Measure elapsed p50/p95 including upload/queue, total billed cost, visual preference blind, edit relevance, font/logo accuracy (deterministic layer), pixel-diff inside locks, output size and revision reproducibility. Lock integrity and unchanged as-is upload are mandatory acceptance tests; record model/date/settings and avoid marketing claims about which model is universally best.

## Official sources

- [fal Schnell endpoint and price](https://fal.ai/models/fal-ai/flux-1/schnell)
- [fal Fill endpoint and price](https://fal.ai/models/fal-ai/flux-pro/v1/fill), [request schema](https://fal.ai/models/fal-ai/flux-pro/v1/fill/api)
- [fal Nano Banana 2.1 Edit, example costs and parameters](https://fal.ai/models/google/nano-banana-2.1/edit)
- [OpenAI Image 2.6 Flare](https://developers.openai.com/api/docs/models/gpt-image-2.6-flare), [API pricing](https://developers.openai.com/api/docs/pricing), [image edits and mask limitations](https://developers.openai.com/api/docs/guides/image-generation)
- [fal queue API](https://fal.ai/docs/documentation/model-apis/inference/queue), [pricing units](https://fal.ai/docs/documentation/model-apis/pricing)
- [Konva Vue integration](https://konvajs.org/docs/vue/index.html)
