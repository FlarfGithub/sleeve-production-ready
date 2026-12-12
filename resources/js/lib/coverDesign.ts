import catalog from '../../../contracts/cover-catalog.json' with { type: 'json' };
import { illustrate } from './coverArt.ts';

type Rect = readonly [number, number, number, number];
type Template = {
  image: Rect;
  title: Rect;
  background: string;
  ink: string;
  font: string;
  size: number;
  grain: number;
  showType: boolean;
};
export const coverFonts = {
  pirata: { label: 'Pirata One', css: '"Pirata One", sans-serif' },
  metal: { label: 'Metal Mania', css: '"Metal Mania", sans-serif' },
  glitch: { label: 'Rubik Glitch', css: '"Rubik Glitch", sans-serif' },
  sync: { label: 'Syncopate', css: '"Syncopate", sans-serif' },
  anton: { label: 'Anton', css: '"Anton", sans-serif' },
  barlow: { label: 'Barlow Condensed', css: '"Barlow Condensed", sans-serif' },
  fraunces: { label: 'Fraunces', css: '"Fraunces", sans-serif' },
  space: { label: 'Space Mono', css: '"Space Mono", sans-serif' },
  pacifico: { label: 'Pacifico', css: '"Pacifico", sans-serif' },
  righteous: { label: 'Righteous', css: '"Righteous", sans-serif' },
  unifrakturmaguntia: { label: 'UnifrakturMaguntia', css: '"UnifrakturMaguntia", sans-serif' },
  creepster: { label: 'Creepster', css: '"Creepster", sans-serif' },
  nosifer: { label: 'Nosifer', css: '"Nosifer", sans-serif' },
  'bungee-shade': { label: 'Bungee Shade', css: '"Bungee Shade", sans-serif' },
  monoton: { label: 'Monoton', css: '"Monoton", sans-serif' },
  orbitron: { label: 'Orbitron', css: '"Orbitron", sans-serif' },
  audiowide: { label: 'Audiowide', css: '"Audiowide", sans-serif' },
  staatliches: { label: 'Staatliches', css: '"Staatliches", sans-serif' },
  'playfair-display': { label: 'Playfair Display', css: '"Playfair Display", sans-serif' },
  'dancing-script': { label: 'Dancing Script', css: '"Dancing Script", sans-serif' },
  'permanent-marker': { label: 'Permanent Marker', css: '"Permanent Marker", sans-serif' },
  'special-elite': { label: 'Special Elite', css: '"Special Elite", sans-serif' },
  'bebas-neue': { label: 'Bebas Neue', css: '"Bebas Neue", sans-serif' },
  almendra: { label: 'Almendra', css: '"Almendra", sans-serif' },
  cinzel: { label: 'Cinzel', css: '"Cinzel", sans-serif' },
  'black-ops-one': { label: 'Black Ops One', css: '"Black Ops One", sans-serif' },
  editorial: { label: 'Editorial Serif', css: 'Georgia, "Times New Roman", serif' },
  modern: { label: 'Modern Grotesk', css: '"Manrope Variable", Arial, sans-serif' },
  impact: { label: 'Heavy Impact', css: 'Impact, "Arial Black", sans-serif' },
  mono: { label: 'Underground Mono', css: '"Courier New", monospace' },
  condensed: { label: 'Condensed Display', css: '"Arial Narrow", Impact, sans-serif' },
  classic: { label: 'Classic Record', css: '"Palatino Linotype", "Book Antiqua", Georgia, serif' },
  elegant: { label: 'Elegant Contrast', css: 'Didot, "Bodoni MT", Georgia, serif' },
  rounded: { label: 'Soft Pop', css: '"Trebuchet MS", "Manrope Variable", sans-serif' },
  technical: { label: 'Future Tech', css: '"Lucida Console", "Courier New", monospace' },
  expressive: { label: 'Handwritten', css: '"Comic Sans MS", cursive' },
} as const;
export type CoverFont = keyof typeof coverFonts;
export type CoverRect = [number, number, number, number];
export const clampCoverRect = (rect: CoverRect): CoverRect => {
  const width = Math.max(0.1, Math.min(1, rect[2]));
  const height = Math.max(0.06, Math.min(1, rect[3]));
  return [Math.max(0, Math.min(1 - width, rect[0])), Math.max(0, Math.min(1 - height, rect[1])), width, height];
};
const originals = {
  portrait: {
    image: [0.06, 0.06, 0.88, 0.65],
    title: [0.08, 0.74, 0.84, 0.16],
    background: '#172625',
    ink: '#fff3d8',
    font: 'Georgia, serif',
    size: 0.094,
    grain: 12,
    showType: true,
  },
  flyer: {
    image: [0.32, 0.08, 0.61, 0.64],
    title: [0.08, 0.56, 0.82, 0.33],
    background: '#d4da47',
    ink: '#161818',
    font: 'monospace',
    size: 0.128,
    grain: 38,
    showType: true,
  },
  type: {
    image: [0.6, 0.54, 0.34, 0.28],
    title: [0.07, 0.09, 0.84, 0.61],
    background: '#a52f39',
    ink: '#fff6ec',
    font: 'system-ui, sans-serif',
    size: 0.172,
    grain: 5,
    showType: true,
  },
  blank: {
    image: [0, 0, 1, 1],
    title: [0.08, 0.09, 0.84, 0.48],
    background: '#202020',
    ink: '#ffffff',
    font: 'system-ui, sans-serif',
    size: 0.12,
    grain: 0,
    showType: false,
  },
} satisfies Record<string, Template>;

// IDs are persisted as genre-direction indices. Append new entries, never reorder.
export const { genres, directions } = catalog;
export type Genre = (typeof genres)[number];
const palettes: Record<Genre, readonly [string, string, string, string]> = {
  Electronic: ['#101a37', '#adf7ee', '#371e73', '#fb79e4'],
  'Hip Hop': ['#241b17', '#ffd889', '#612c28', '#f7a963'],
  Pop: ['#f7adcb', '#29214a', '#bdf2ff', '#751d67'],
  Rock: ['#211c1c', '#f1e7d5', '#5f292d', '#f3c26b'],
  'R&B': ['#35243d', '#ffe5cf', '#723b67', '#d4a2ff'],
  Jazz: ['#1b3940', '#ffe2a0', '#573c2b', '#e8b588'],
  Ambient: ['#d8e6e1', '#234a58', '#a6b9db', '#243259'],
  Indie: ['#ece4d3', '#394b31', '#e9a98e', '#281b39'],
  'Heavy Metal': ['#100e11', '#fff1db', '#270b14', '#e52f27'],
  Experimental: ['#14121b', '#f2ffc4', '#23184f', '#d4ff39'],
  Latin: ['#f0aa51', '#40204b', '#ffb385', '#fff3bd'],
};
const layouts: readonly Pick<Template, 'image' | 'title' | 'font' | 'size' | 'grain'>[] = [
  { image: [0.08, 0.08, 0.84, 0.69], title: [0.1, 0.76, 0.8, 0.15], font: 'Georgia, serif', size: 0.095, grain: 20 },
  {
    image: [0.06, 0.06, 0.88, 0.88],
    title: [0.11, 0.12, 0.78, 0.52],
    font: 'system-ui, sans-serif',
    size: 0.17,
    grain: 3,
  },
  { image: [0.45, 0.07, 0.49, 0.79], title: [0.07, 0.15, 0.37, 0.65], font: 'Georgia, serif', size: 0.12, grain: 0 },
  {
    image: [0.18, 0.18, 0.64, 0.56],
    title: [0.08, 0.08, 0.84, 0.15],
    font: 'system-ui, sans-serif',
    size: 0.1,
    grain: 0,
  },
  { image: [0.04, 0.04, 0.92, 0.72], title: [0.09, 0.73, 0.82, 0.16], font: 'monospace', size: 0.115, grain: 55 },
  {
    image: [0.13, 0.13, 0.74, 0.66],
    title: [0.08, 0.07, 0.84, 0.2],
    font: 'system-ui, sans-serif',
    size: 0.13,
    grain: 4,
  },
  { image: [0.07, 0.07, 0.86, 0.86], title: [0.12, 0.6, 0.76, 0.27], font: 'Georgia, serif', size: 0.13, grain: 12 },
  { image: [0.06, 0.38, 0.88, 0.54], title: [0.06, 0.07, 0.88, 0.3], font: 'monospace', size: 0.15, grain: 28 },
  { image: [0.21, 0.06, 0.58, 0.67], title: [0.07, 0.73, 0.86, 0.18], font: 'Georgia, serif', size: 0.11, grain: 12 },
  {
    image: [0.08, 0.09, 0.84, 0.8],
    title: [0.08, 0.1, 0.84, 0.49],
    font: 'system-ui, sans-serif',
    size: 0.16,
    grain: 2,
  },
];
const genreFonts: Record<Genre, readonly CoverFont[]> = {
  Electronic: ['sync', 'righteous', 'space', 'orbitron', 'audiowide', 'monoton'],
  'Hip Hop': ['anton', 'barlow', 'space', 'bebas-neue', 'permanent-marker', 'black-ops-one'],
  Pop: ['righteous', 'pacifico', 'modern', 'dancing-script', 'bungee-shade', 'monoton'],
  Rock: ['barlow', 'anton', 'glitch', 'staatliches', 'special-elite', 'permanent-marker'],
  'R&B': ['fraunces', 'pacifico', 'modern', 'playfair-display', 'dancing-script', 'righteous'],
  Jazz: ['fraunces', 'barlow', 'playfair-display', 'bebas-neue', 'special-elite', 'monoton'],
  Ambient: ['modern', 'fraunces', 'sync', 'cinzel', 'almendra', 'space'],
  Indie: ['fraunces', 'pacifico', 'space', 'playfair-display', 'special-elite', 'dancing-script'],
  'Heavy Metal': [
    'pirata',
    'metal',
    'unifrakturmaguntia',
    'cinzel',
    'creepster',
    'nosifer',
    'almendra',
    'black-ops-one',
  ],
  Latin: ['pacifico', 'righteous', 'anton', 'dancing-script', 'permanent-marker', 'bungee-shade'],
  Experimental: [
    'glitch',
    'space',
    'sync',
    'staatliches',
    'monoton',
    'orbitron',
    'bungee-shade',
    'black-ops-one',
    'audiowide',
  ],
};
const fontFor = (genre: Genre, directionIndex: number) => genreFonts[genre][directionIndex % genreFonts[genre].length];
export const genreTemplates = Object.fromEntries(
  genres.flatMap((genre, gi) =>
    directions.map((direction, di) => {
      const palette = palettes[genre];
      const layout = layouts[di];
      const inverted = [2, 3, 5, 8].includes(di) && gi !== 8;
      const dark = [1, 4, 7, 9].includes(di);
      const background = inverted ? palette[1] : dark ? palette[2] : palette[0];
      const ink = inverted ? palette[0] : palette[1];
      return [`${gi}-${di}`, { ...layout, font: coverFonts[fontFor(genre, di)].css, background, ink, showType: true }];
    }),
  ),
) as Record<string, Template>;
export const templates: Record<string, Template> = { ...originals, ...genreTemplates };
export const templateCatalog = genres.flatMap((genre, gi) =>
  directions.map((direction, di) => ({
    id: `${gi}-${di}`,
    genre,
    direction,
    name: `${genre} / ${direction}`,
    background: genreTemplates[`${gi}-${di}`].background,
    ink: genreTemplates[`${gi}-${di}`].ink,
    font: fontFor(genre, di),
  })),
);
export function isCoverPreset(value: string) {
  return Object.prototype.hasOwnProperty.call(templates, value);
}
export type Preset = string;
type TextEffect = 'plain' | 'shadow' | 'outline' | 'glow';
export type Design = {
  titleTracking?: number;
  artistTracking?: number;
  titleUpper?: boolean;
  artistUpper?: boolean;
  titleEffectColor?: string;
  artistEffectColor?: string;
  titleEffect?: TextEffect;
  artistEffect?: TextEffect;
  grid: Preset;
  typography: Preset;
  background: string;
  ink: string;
  showType: boolean;
  grain: number;
  focalX: number;
  focalY: number;
  titleOffset: number;
  fontId?: CoverFont;
  titleBox?: CoverRect;
  imageBox?: CoverRect;
  artistBox?: CoverRect;
  illustration?: boolean;
  hideTitle?: boolean;
  hideArtist?: boolean;
  artistFont?: CoverFont;
  artistScale?: number;
  titleText?: string;
  artistText?: string;
  zoom?: number;
  brightness?: number;
  contrast?: number;
  saturation?: number;
  shade?: number;
  titleScale?: number;
  textAlign?: 'left' | 'center' | 'right';
};
export type CoverDocument = { layout: Design & { version: 1 }; has_photo: boolean; has_logo: boolean };
export type CoverDraft = { layout: CoverDocument['layout']; photo?: Blob; logo?: Blob };

export function preset(id: Preset, copy?: Pick<Design, 'titleText' | 'artistText'>): Design {
  const { background, ink, grain, showType } = templates[id] ?? templates.portrait;
  const entry = templateCatalog.find((item) => item.id === id);
  const design: Design = {
    grid: id,
    typography: id,
    background,
    ink,
    grain,
    showType,
    focalX: 0.5,
    focalY: 0.5,
    titleOffset: 0,
  };
  if (copy?.titleText) design.titleText = copy.titleText;
  if (copy?.artistText) design.artistText = copy.artistText;
  if (!entry) return design;

  design.illustration = true;
  design.fontId = entry.font;
  design.artistFont = ['Jazz', 'Indie', 'Pop', 'Latin'].includes(entry.genre) ? 'modern' : 'space';
  design.textAlign = ['Editorial', 'Brutalist', 'Future'].includes(entry.direction) ? 'left' : 'center';
  design.artistBox = [0.08, 0.91, 0.84, 0.065];
  design.shade = ['Dream', 'Future', 'Neon', 'Chrome'].includes(entry.direction) ? 48 : 0;
  if (entry.genre === 'Heavy Metal' && entry.direction === 'Neon') {
    design.imageBox = [0, 0.16, 1, 0.73];
    design.titleBox = [0.06, 0.025, 0.88, 0.17];
  }
  if (entry.genre === 'Experimental' && entry.direction === 'Brutalist') {
    design.imageBox = [0.06, 0.29, 0.88, 0.57];
    design.titleBox = [0.06, 0.055, 0.88, 0.22];
    design.artistBox = [0.06, 0.89, 0.88, 0.07];
  }
  return design;
}

// Without providers this is a local suggestion only. A live design uses Gemini's choice.
export function matchConcept(prompt: string) {
  const text = prompt.toLowerCase();
  const hints = [
    /electro|techno|synth|house/,
    /hip.?hop|rap\b|trap/,
    /pop/,
    /rock|punk/,
    /r&b|soul/,
    /jazz|swing/,
    /ambient|calm|mist|ceață/,
    /indie|folk/,
    /metal|doom|gothic|gotic/,
    /latin|salsa|reggaeton/,
    /experiment|glitch|avant.garde|noise/,
  ];
  const explicit = genres.findIndex((genre) => text.includes(genre.toLowerCase()));
  const genre = explicit < 0 ? hints.findIndex((pattern) => pattern.test(text)) : explicit;
  const direction = directions.findIndex((value) => text.includes(value.toLowerCase()));
  return `${genre < 0 ? 6 : genre}-${direction < 0 ? 0 : direction}`;
}

export function coverBoxes(design: Design) {
  const template = templates[design.grid] ?? templates.portrait;
  const typography = templates[design.typography] ?? templates.portrait;
  const title = [...(design.titleBox ?? typography.title)] as CoverRect;
  title[1] += design.titleOffset;
  return {
    image: clampCoverRect([...(design.imageBox ?? template.image)] as CoverRect),
    title: clampCoverRect(title),
    artist: clampCoverRect([...(design.artistBox ?? [0.08, 0.9, 0.65, 0.065])] as CoverRect),
  };
}

export function fitTitle(
  text: string,
  measure: (s: string, size: number) => number,
  width: number,
  height: number,
  max: number,
  min: number,
) {
  const wrap = (size: number, split = false) => {
    const lines: string[] = [];
    let line = '';
    for (const word of text.trim().split(/\s+/u)) {
      const next = line ? `${line} ${word}` : word;
      if (measure(next, size) <= width) {
        line = next;
        continue;
      }
      if (line) lines.push(line);
      line = '';
      if (!split || measure(word, size) <= width) {
        line = word;
        continue;
      }
      const characters = new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(word);
      for (const { segment } of characters) {
        if (line && measure(line + segment, size) > width) {
          lines.push(line);
          line = '';
        }
        line += segment;
      }
    }
    if (line) lines.push(line);
    return lines;
  };
  for (const split of [false, true]) {
    let best,
      low = min,
      high = max;
    while (low <= high) {
      const size = Math.floor((high + low) / 2);
      const lines = wrap(size, split);
      if (lines.length * size * 1.16 <= height && lines.every((line) => measure(line, size) <= width)) {
        best = { lines, size, fits: true };
        low = size + 1;
      } else high = size - 1;
    }
    if (best) return best;
  }
  return { lines: wrap(min, true), size: min, fits: false };
}

export function cropSource(
  w: number,
  h: number,
  aspect: number,
  x: number,
  y: number,
  zoom = 1,
): [number, number, number, number] {
  const cw = Math.min(w, h * aspect) / zoom,
    ch = Math.min(h, w / aspect) / zoom;
  return [(w - cw) * x, (h - ch) * y, cw, ch];
}

export function fontWeight(id?: CoverFont) {
  return id &&
    [
      'metal',
      'pirata',
      'glitch',
      'pacifico',
      'righteous',
      'anton',
      'unifrakturmaguntia',
      'creepster',
      'nosifer',
      'bungee-shade',
      'monoton',
      'audiowide',
      'staatliches',
      'permanent-marker',
      'special-elite',
      'bebas-neue',
      'black-ops-one',
    ].includes(id)
    ? 400
    : 700;
}

export const outputSize = 1600;
export function effectColor(design: Design, layer: 'title' | 'artist') {
  const color = layer === 'title' ? design.titleEffectColor : design.artistEffectColor;
  if (color) return color;
  const effect = layer === 'title' ? design.titleEffect : design.artistEffect;
  if (effect === 'glow') return design.ink;
  const rgb = parseInt(design.background.slice(1), 16);
  const lightness = (rgb >> 16) * 0.299 + ((rgb >> 8) & 255) * 0.587 + (rgb & 255) * 0.114;
  return lightness < 110 ? '#8251b8' : '#9d8ead';
}

// Shadow distances use device pixels even when the canvas transform scales the lettering.
function paintLine(
  ctx: CanvasRenderingContext2D,
  line: string,
  x: number,
  y: number,
  width: number,
  size: number,
  design: Design,
  layer: 'title' | 'artist',
) {
  const effect = layer === 'title' ? design.titleEffect : design.artistEffect;
  const scale = ctx.canvas.width / outputSize;
  if (effect === 'outline') {
    ctx.strokeStyle = effectColor(design, layer);
    ctx.lineJoin = 'round';
    ctx.lineWidth = size * 0.09;
    ctx.strokeText(line, x, y, width);
  } else if (effect === 'shadow' || effect === 'glow') {
    ctx.shadowColor = effectColor(design, layer);
    ctx.shadowBlur = size * scale * (effect === 'glow' ? 0.19 : 0.05);
    if (effect === 'shadow') ctx.shadowOffsetX = ctx.shadowOffsetY = size * scale * 0.055;
  }
  ctx.fillText(line, x, y, width);
}

export function draw(
  ctx: CanvasRenderingContext2D,
  design: Design,
  title: string,
  artist: string,
  image?: HTMLImageElement,
  logo?: HTMLImageElement,
) {
  const n = outputSize;
  ctx.setTransform(ctx.canvas.width / n, 0, 0, ctx.canvas.height / n, 0, 0);
  ctx.fillStyle = design.background;
  ctx.fillRect(0, 0, n, n);
  const entry = templateCatalog.find((item) => item.id === design.grid);
  const boxes = coverBoxes(design);
  const [ix, iy, iw, ih] = boxes.image.map((v) => v * n) as CoverRect;
  let lowResolution = false;
  if (image) {
    const crop = cropSource(
      image.naturalWidth,
      image.naturalHeight,
      iw / ih,
      design.focalX,
      design.focalY,
      design.zoom,
    );
    lowResolution = crop[2] < iw || crop[3] < ih;
    ctx.save();
    ctx.filter = `brightness(${design.brightness ?? 100}%) contrast(${design.contrast ?? 100}%) saturate(${design.saturation ?? 100}%)`;
    ctx.drawImage(image, ...crop, ix, iy, iw, ih);
    ctx.restore();
  } else if (design.illustration && entry) {
    ctx.save();
    ctx.translate(ix, iy);
    ctx.scale(iw / 1000, ih / 1000);
    ctx.beginPath();
    ctx.rect(0, 0, 1000, 1000);
    ctx.clip();
    illustrate(ctx, design.grid, palettes[entry.genre][3], design.background, design.ink);
    ctx.restore();
  } else if (design.grid !== 'blank') {
    ctx.fillStyle = design.ink;
    ctx.globalAlpha = 0.13;
    ctx.fillRect(ix, iy, iw, ih);
    ctx.globalAlpha = 1;
  }
  if (design.shade) {
    ctx.fillStyle = design.background;
    ctx.globalAlpha = design.shade / 100;
    ctx.fillRect(ix, iy, iw, ih);
    ctx.globalAlpha = 1;
  }
  const dots = Math.min(35000, ctx.canvas.width * 14);
  for (let i = 0, seed = 732; design.grain && i < dots; i++) {
    seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
    ctx.fillStyle = (seed ^ (seed >>> 19)) & 1 ? '#fff' : '#000';
    ctx.globalAlpha = design.grain / 230;
    ctx.fillRect(((seed & 65535) / 65536) * n, ((seed >>> 16) / 65536) * n, 3, 3);
  }
  ctx.globalAlpha = 1;
  let fits = true;
  if (design.showType && !design.hideTitle) {
    title = design.titleText?.trim() || title;
    if (design.titleUpper) title = title.toUpperCase();
    ctx.save();
    ctx.letterSpacing = (design.titleTracking ?? 0) + 'px';
    const type = templates[design.typography] ?? templates.portrait;
    const [x, top, w, h] = boxes.title.map((v) => v * n) as CoverRect;
    const family = design.fontId ? (coverFonts[design.fontId]?.css ?? type.font) : type.font;
    const font = (size: number) => `${fontWeight(design.fontId)} ${size}px ${family}`;
    const maxSize = type.size * n * (design.titleScale ?? 1);
    const fitted = fitTitle(
      title,
      (s, size) => {
        ctx.font = font(size);
        return ctx.measureText(s).width;
      },
      w,
      h,
      maxSize,
      Math.min(32, maxSize),
    );
    fits = fitted.fits;
    ctx.beginPath();
    ctx.rect(x, top, w, h);
    ctx.clip();
    ctx.textBaseline = 'top';
    ctx.textAlign = design.textAlign ?? 'left';
    ctx.font = font(fitted.size);
    ctx.fillStyle = design.ink;
    const tx = ctx.textAlign === 'center' ? x + w / 2 : ctx.textAlign === 'right' ? x + w : x;
    fitted.lines.forEach((line, i) =>
      paintLine(ctx, line, tx, top + fitted.size * i * 1.16, w, fitted.size, design, 'title'),
    );
    ctx.restore();
  }
  if (design.showType && !design.hideArtist) {
    artist = design.artistText?.trim() || artist;
    if (design.artistUpper) artist = artist.toUpperCase();
    const fontId = design.artistFont ?? design.fontId;
    const family = fontId ? coverFonts[fontId].css : templates[design.typography].font;
    const [ax, ay, aw, ah] = boxes.artist.map((v) => v * n) as CoverRect;
    ctx.save();
    ctx.beginPath();
    ctx.rect(ax, ay, aw, ah);
    ctx.clip();
    ctx.textBaseline = 'top';
    ctx.textAlign = design.textAlign ?? 'left';
    ctx.fillStyle = design.ink;
    const size = Math.min(48 * (design.artistScale ?? 1), ah * 0.85);
    ctx.letterSpacing = (design.artistTracking ?? 0) + 'px';
    ctx.font = `${fontWeight(fontId)} ${size}px ${family}`;
    paintLine(
      ctx,
      artist,
      ctx.textAlign === 'center' ? ax + aw / 2 : ctx.textAlign === 'right' ? ax + aw : ax,
      ay,
      aw,
      size,
      design,
      'artist',
    );
    ctx.restore();
  }
  if (logo) {
    const scale = Math.min((0.14 * n) / logo.naturalWidth, (0.105 * n) / logo.naturalHeight);
    const w = logo.naturalWidth * scale,
      h = logo.naturalHeight * scale;
    ctx.drawImage(logo, 0.94 * n - w, 0.95 * n - h, w, h);
  }
  return { fits, lowResolution };
}
