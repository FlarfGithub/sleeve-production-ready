type Rect = readonly [number, number, number, number];
type Template = { image: Rect; title: Rect; background: string; ink: string; font: string; size: number; grain: number; showType: boolean };
export const templates = {
  portrait: { image: [.06,.06,.88,.65], title: [.08,.74,.84,.16], background: '#172625', ink: '#fff3d8', font: 'Georgia, serif', size: .094, grain: 12, showType: true },
  flyer: { image: [.32,.08,.61,.64], title: [.08,.56,.82,.33], background: '#d4da47', ink: '#161818', font: 'monospace', size: .128, grain: 38, showType: true },
  type: { image: [.6,.54,.34,.28], title: [.07,.09,.84,.61], background: '#a52f39', ink: '#fff6ec', font: 'system-ui, sans-serif', size: .172, grain: 5, showType: true },
  blank: { image: [0,0,1,1], title: [.08,.09,.84,.48], background: '#202020', ink: '#ffffff', font: 'system-ui, sans-serif', size: .12, grain: 0, showType: false },
} satisfies Record<string, Template>;
export type Preset = keyof typeof templates;
export type Design = {
  grid: Preset; typography: Preset; background: string; ink: string; showType: boolean;
  grain: number; focalX: number; focalY: number; titleOffset: number;
};
export type CoverDocument = { layout: Design & { version: 1 }; has_photo: boolean; has_logo: boolean };
export type CoverDraft = { layout: CoverDocument['layout']; photo?: Blob; logo?: Blob };

export function preset(id: Preset): Design {
  const { background, ink, grain, showType } = templates[id];
  return { grid: id, typography: id, background, ink, grain, showType, focalX: .5, focalY: .5, titleOffset: 0 };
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
  const grid = templates[design.grid];
  const [ix,iy,iw,ih] = grid.image.map(v => v*n) as [number,number,number,number];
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
    const type = templates[design.typography];
    const [x, y, w, h] = type.title.map(v => v*n) as [number,number,number,number];
    const top = y + design.titleOffset * n;
    const font = (size: number) => `bold ${size}px ${type.font}`;
    const fitted = fitTitle(title, (s, size) => { ctx.font = font(size); return ctx.measureText(s).width; }, w, h, type.size*n, 45);
    fits = fitted.fits;
    ctx.save();
    ctx.beginPath(); ctx.rect(x,top,w,h); ctx.clip();
    ctx.textBaseline = 'top';
    ctx.font = font(fitted.size);
    ctx.fillStyle = design.ink;
    fitted.lines.forEach((line,i) => ctx.fillText(line, x, top + fitted.size * i * 1.16));
    ctx.restore();
    ctx.textBaseline = 'bottom';
    ctx.font = 'bold 48px system-ui, sans-serif';
    ctx.fillText(artist, .08*n, .96*n, .65*n);
  }
  if (logo) {
    const scale = Math.min(.14*n / logo.naturalWidth, .105*n / logo.naturalHeight);
    const w = logo.naturalWidth * scale, h = logo.naturalHeight * scale;
    ctx.drawImage(logo, .94*n - w, .95*n - h, w, h);
  }
  return { fits, lowResolution };
}
