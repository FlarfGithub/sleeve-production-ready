type Rect = readonly [number, number, number, number];
type Template = { image: Rect; title: Rect; background: string; ink: string; font: string; size: number; grain: number; showType: boolean };
export const coverFonts = {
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
  const width = Math.max(.1, Math.min(1, rect[2]));
  const height = Math.max(.06, Math.min(1, rect[3]));
  return [Math.max(0, Math.min(1 - width, rect[0])), Math.max(0, Math.min(1 - height, rect[1])), width, height];
};
const originals = {
  portrait: { image: [.06,.06,.88,.65], title: [.08,.74,.84,.16], background: '#172625', ink: '#fff3d8', font: 'Georgia, serif', size: .094, grain: 12, showType: true },
  flyer: { image: [.32,.08,.61,.64], title: [.08,.56,.82,.33], background: '#d4da47', ink: '#161818', font: 'monospace', size: .128, grain: 38, showType: true },
  type: { image: [.6,.54,.34,.28], title: [.07,.09,.84,.61], background: '#a52f39', ink: '#fff6ec', font: 'system-ui, sans-serif', size: .172, grain: 5, showType: true },
  blank: { image: [0,0,1,1], title: [.08,.09,.84,.48], background: '#202020', ink: '#ffffff', font: 'system-ui, sans-serif', size: .12, grain: 0, showType: false },
} satisfies Record<string, Template>;

export const genres = ['Electronic', 'Hip Hop', 'Pop', 'Rock', 'R&B', 'Jazz', 'Ambient', 'Indie', 'Metal', 'Latin'] as const;
export const directions = ['Noir', 'Neon', 'Editorial', 'Minimal', 'Analog', 'Chrome', 'Dream', 'Brutalist', 'Cinema', 'Future'] as const;
export type Genre = typeof genres[number];
const palettes: Record<Genre, readonly [string, string, string, string]> = {
  Electronic: ['#101a37','#adf7ee','#371e73','#fb79e4'],
  'Hip Hop': ['#241b17','#ffd889','#612c28','#f7a963'],
  Pop: ['#f7adcb','#29214a','#bdf2ff','#751d67'],
  Rock: ['#211c1c','#f1e7d5','#5f292d','#f3c26b'],
  'R&B': ['#35243d','#ffe5cf','#723b67','#d4a2ff'],
  Jazz: ['#1b3940','#ffe2a0','#573c2b','#e8b588'],
  Ambient: ['#d8e6e1','#234a58','#a6b9db','#243259'],
  Indie: ['#ece4d3','#394b31','#cd8771','#281b39'],
  Metal: ['#16191b','#e0e5e5','#512d36','#fc665c'],
  Latin: ['#f0aa51','#40204b','#d94d4d','#fff3bd'],
};
const layouts: readonly Pick<Template, 'image' | 'title' | 'font' | 'size' | 'grain'>[] = [
  { image:[.08,.08,.84,.69], title:[.1,.76,.8,.15], font:'Georgia, serif', size:.095, grain:20 },
  { image:[.06,.06,.88,.88], title:[.11,.12,.78,.52], font:'system-ui, sans-serif', size:.17, grain:3 },
  { image:[.45,.07,.49,.79], title:[.07,.15,.37,.65], font:'Georgia, serif', size:.12, grain:0 },
  { image:[.18,.18,.64,.56], title:[.08,.08,.84,.15], font:'system-ui, sans-serif', size:.1, grain:0 },
  { image:[.04,.04,.92,.72], title:[.09,.73,.82,.16], font:'monospace', size:.115, grain:55 },
  { image:[.13,.13,.74,.66], title:[.08,.07,.84,.2], font:'system-ui, sans-serif', size:.13, grain:4 },
  { image:[.07,.07,.86,.86], title:[.12,.6,.76,.27], font:'Georgia, serif', size:.13, grain:12 },
  { image:[.06,.38,.88,.54], title:[.06,.07,.88,.3], font:'monospace', size:.15, grain:28 },
  { image:[.21,.06,.58,.67], title:[.07,.73,.86,.18], font:'Georgia, serif', size:.11, grain:12 },
  { image:[.08,.09,.84,.8], title:[.08,.1,.84,.49], font:'system-ui, sans-serif', size:.16, grain:2 },
];
const genreFonts: Record<Genre, readonly CoverFont[]> = {
  Electronic: ['technical','modern','mono'], 'Hip Hop': ['impact','condensed','mono'],
  Pop: ['rounded','modern','expressive'], Rock: ['impact','condensed','editorial'],
  'R&B': ['elegant','classic','rounded'], Jazz: ['classic','elegant','editorial'],
  Ambient: ['modern','editorial','technical'], Indie: ['editorial','expressive','mono'],
  Metal: ['impact','condensed','technical'], Latin: ['rounded','impact','classic'],
};
const fontFor = (genre: Genre, directionIndex: number) => genreFonts[genre][directionIndex % 3];
export const genreTemplates = Object.fromEntries(genres.flatMap((genre, gi) =>
  directions.map((direction, di) => {
    const palette = palettes[genre];
    const layout = layouts[di];
    return [`${gi}-${di}`, { ...layout, font: coverFonts[fontFor(genre, di)].css, background: palette[di % 4], ink: palette[(di + 1) % 4], showType: true }];
  }),
)) as Record<string, Template>;
export const templates: Record<string, Template> = { ...originals, ...genreTemplates };
export const templateCatalog = genres.flatMap((genre, gi) => directions.map((direction, di) => ({
  id: `${gi}-${di}`, genre, direction, name: `${genre} / ${direction}`,
  background: genreTemplates[`${gi}-${di}`].background,
  ink: genreTemplates[`${gi}-${di}`].ink,
  font: fontFor(genre, di),
  titleBox: [...genreTemplates[`${gi}-${di}`].title] as CoverRect,
  imageBox: [...genreTemplates[`${gi}-${di}`].image] as CoverRect,
})));
export function isCoverPreset(value: string) {
  return Object.prototype.hasOwnProperty.call(templates, value);
}
export type Preset = string;
export type Design = {
  grid: Preset; typography: Preset; background: string; ink: string; showType: boolean;
  grain: number; focalX: number; focalY: number; titleOffset: number;
  fontId?: CoverFont; titleBox?: CoverRect; imageBox?: CoverRect; artistBox?: CoverRect;
  titleScale?: number; textAlign?: 'left' | 'center' | 'right';
};
export type CoverDocument = { layout: Design & { version: 1 }; has_photo: boolean; has_logo: boolean };
export type CoverDraft = { layout: CoverDocument['layout']; photo?: Blob; logo?: Blob };

export function preset(id: Preset): Design {
  const { background, ink, grain, showType } = templates[id] ?? templates.portrait;
  const entry = templateCatalog.find(item => item.id === id);
  return { grid: id, typography: id, background, ink, grain, showType, focalX: .5, focalY: .5, titleOffset: 0,
    ...(entry ? { fontId: entry.font } : {}) };
}

export function coverBoxes(design: Design) {
  const template = templates[design.grid] ?? templates.portrait;
  const typography = templates[design.typography] ?? templates.portrait;
  return {
    image: clampCoverRect([...(design.imageBox ?? template.image)] as CoverRect),
    title: clampCoverRect([...(design.titleBox ?? typography.title)] as CoverRect),
    artist: clampCoverRect([...(design.artistBox ?? [.08,.9,.65,.065])] as CoverRect),
  };
}

export function fitTitle(text: string, measure: (s: string, size: number) => number,
  width: number, height: number, max: number, min: number) {
  const wrap = (size: number) => {
    const lines: string[] = [];
    let line = '';
    for (const word of text.trim().split(/\s+/u)) {
      const next = line ? `${line} ${word}` : word;
      if (measure(next, size) <= width) { line = next; continue; }
      if (line) lines.push(line);
      line = '';
      const characters = new Intl.Segmenter(undefined, {granularity:'grapheme'}).segment(word);
      for (const {segment} of characters) {
        if (line && measure(line + segment, size) > width) { lines.push(line); line = ''; }
        line += segment;
      }
    }
    if (line) lines.push(line);
    return lines;
  };
  for (let size = max; size >= min; size--) {
    const lines = wrap(size);
    if (lines.length * size * 1.16 <= height && lines.every(line => measure(line, size) <= width)) {
      return { lines, size, fits: true };
    }
  }
  return { lines: wrap(min), size: min, fits: false };
}

export function cropSource(w: number, h: number, aspect: number, x: number, y: number): [number,number,number,number] {
  const cw = Math.min(w, h * aspect), ch = Math.min(h, w / aspect);
  return [(w - cw) * x, (h - ch) * y, cw, ch];
}

export const outputSize = 1600;
export function draw(ctx: CanvasRenderingContext2D, design: Design, title: string, artist: string,
  image?: HTMLImageElement, logo?: HTMLImageElement) {
  const n = outputSize;
  ctx.setTransform(ctx.canvas.width / n, 0, 0, ctx.canvas.height / n, 0, 0);
  ctx.fillStyle = design.background;
  ctx.fillRect(0, 0, n, n);
  const grid = templates[design.grid] ?? templates.portrait;
  const boxes = coverBoxes(design);
  const [ix,iy,iw,ih] = boxes.image.map(v => v*n) as CoverRect;
  let lowResolution = false;
  if (image) {
    const crop = cropSource(image.naturalWidth, image.naturalHeight, iw / ih, design.focalX, design.focalY);
    lowResolution = crop[2] < iw || crop[3] < ih;
    ctx.drawImage(image, ...crop, ix, iy, iw, ih);
  } else if (design.grid !== 'blank') {
    ctx.fillStyle = design.ink;
    ctx.globalAlpha = .13;
    ctx.fillRect(ix, iy, iw, ih);
    ctx.globalAlpha = 1;
  }
  for (let i = 0, seed = 732; design.grain && i < 35000; i++) {
    seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0;
    ctx.fillStyle = seed & 8192 ? '#fff' : '#000';
    ctx.globalAlpha = design.grain / 230;
    ctx.fillRect((seed & 65535) / 65536 * n, (seed >>> 16) / 65536 * n, 3, 3);
  }
  ctx.globalAlpha = 1;
  let fits = true;
  if (design.showType) {
    const type = templates[design.typography] ?? templates.portrait;
    const [x, y, w, h] = boxes.title.map(v => v*n) as CoverRect;
    const top = y + design.titleOffset * n;
    const family = design.fontId ? coverFonts[design.fontId]?.css ?? type.font : type.font;
    const font = (size: number) => `bold ${size}px ${family}`;
    const maxSize = type.size * n * (design.titleScale ?? 1);
    const fitted = fitTitle(title, (s, size) => { ctx.font = font(size); return ctx.measureText(s).width; }, w, h, maxSize, Math.min(32, maxSize));
    fits = fitted.fits;
    ctx.save();
    ctx.beginPath(); ctx.rect(x,top,w,h); ctx.clip();
    ctx.textBaseline = 'top';
    ctx.textAlign = design.textAlign ?? 'left';
    ctx.font = font(fitted.size);
    ctx.fillStyle = design.ink;
    const tx = ctx.textAlign === 'center' ? x + w/2 : ctx.textAlign === 'right' ? x + w : x;
    fitted.lines.forEach((line,i) => ctx.fillText(line, tx, top + fitted.size * i * 1.16));
    ctx.restore();
    const [ax,ay,aw,ah] = boxes.artist.map(v => v*n) as CoverRect;
    ctx.save();
    ctx.beginPath(); ctx.rect(ax,ay,aw,ah); ctx.clip();
    ctx.textBaseline = 'top';
    ctx.textAlign = design.textAlign ?? 'left';
    ctx.fillStyle = design.ink;
    ctx.font = `bold ${Math.min(48, ah * .85)}px ${family}`;
    ctx.fillText(artist, ctx.textAlign === 'center' ? ax+aw/2 : ctx.textAlign === 'right' ? ax+aw : ax, ay, aw);
    ctx.restore();
  }
  if (logo) {
    const scale = Math.min(.14*n / logo.naturalWidth, .105*n / logo.naturalHeight);
    const w = logo.naturalWidth * scale, h = logo.naturalHeight * scale;
    ctx.drawImage(logo, .94*n - w, .95*n - h, w, h);
  }
  return { fits, lowResolution };
}
