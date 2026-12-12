// The same normalized, deterministic artwork is used on the shelf, stage and export.
export function illustrate(ctx: CanvasRenderingContext2D, id: string, accent: string, paper: string, ink: string) {
  const [genre, variant] = id.split('-').map(Number);
  let seed = 193 + genre * 43 + variant;
  const random = () => (seed = (Math.imul(seed, 1664525) + 1013904223) >>> 0) / 4294967296;
  function disc(x: number, y: number, r: number, fill: string) {
    ctx.fillStyle = fill;
    ctx.beginPath();
    ctx.arc(x, y, r, 0, Math.PI * 2);
    ctx.fill();
  }
  const sky = ctx.createLinearGradient(0, 0, 0, 1000);
  sky.addColorStop(0, paper);
  sky.addColorStop(0.72, accent);
  sky.addColorStop(1, ink);
  ctx.fillStyle = sky;
  ctx.fillRect(0, 0, 1000, 1000);
  const x = 500 + Math.sin(variant * 3.8) * 175;
  if ([8, 6, 7, 3].includes(genre)) {
    // Layered woodcut ridges and a solar eclipse.
    const metal = genre === 8;
    for (let i = 0; i < 320; i++) disc(random() * 1000, random() * 640, random() * 2, ink);
    const radius = 145 + (variant % 3) * 49;
    disc(x, 400, radius, ink);
    if (metal || genre === 3) {
      disc(x + 9, 390, radius - 17, paper);
      ctx.strokeStyle = ink;
      ctx.lineWidth = 2;
      for (let i = 0; i < 144; i++) {
        const angle = (i * Math.PI) / 72,
          length = radius + random() * 54 + (i % 36 === 0 ? 135 : 0);
        ctx.beginPath();
        ctx.moveTo(x + Math.cos(angle) * (radius + 7), 400 + Math.sin(angle) * (radius + 7));
        ctx.lineTo(x + Math.cos(angle) * length, 400 + Math.sin(angle) * length);
        ctx.stroke();
      }
    }
    for (let i = 0; i < 8; i++) {
      ctx.fillStyle = paper;
      ctx.globalAlpha = 0.22 + i * 0.11;
      ctx.beginPath();
      ctx.moveTo(0, 1000);
      let noise = 0;
      for (let j = 0; j <= 1000; j += 2) {
        noise = noise * 0.96 + (random() - 0.5) * (metal ? 42 : 9);
        const ridge = Math.sin(j * 0.008 + i * 2 + variant) * 85 + Math.cos(j * 0.016 + i) * 28;
        ctx.lineTo(j, 548 + i * 61 + ridge + noise);
      }
      ctx.lineTo(1000, 1000);
      ctx.fill();
    }
  } else if (genre === 10 || genre === 0) {
    // Interference prints and displaced scanlines.
    ctx.fillStyle = paper;
    ctx.fillRect(0, 0, 1000, 1000);
    ctx.translate(500, 500);
    ctx.rotate((variant - 4) * 0.21);
    ctx.lineWidth = genre === 10 ? 7 : 4;
    for (let i = 0; i < 125; i++) {
      ctx.strokeStyle = i % 7 === 0 ? ink : accent;
      ctx.beginPath();
      ctx.ellipse(Math.sin(i / 23) * 135, (i - 62) * 3, 90 + i * 2, 400 - i * 2.7, i * 0.019 + variant, 0, 2 * Math.PI);
      ctx.stroke();
    }
    if (genre === 10) {
      for (let i = 0; i < 48; i++) {
        ctx.fillStyle = i % 3 === 0 ? ink : paper;
        ctx.fillRect(random() * 1100 - 650, random() * 1000 - 500, random() * 500, random() * 22);
      }
    }
  } else if (genre === 1) {
    // Offset silhouette of a city on a half-tone screen.
    disc(x, 380, 290, ink);
    for (let i = 0; i < 28; i++) {
      const left = i * 38,
        top = 310 + random() * 450;
      ctx.fillStyle = paper;
      ctx.fillRect(left, top, 40, 1000);
      ctx.fillRect(left + 20, top - random() * 130, 3, 200);
      for (let j = top + 20; j < 1000; j += 20) if (random() > 0.6) disc(left + 19, j, 4, accent);
    }
  } else {
    // Cut-paper shapes, radial grooves and floating glass beads.
    for (let i = 0; i < 10; i++) {
      const cx = random() * 1000,
        cy = random() * 1000,
        r = 80 + random() * 270;
      if (genre === 2 || genre === 4) {
        const glass = ctx.createRadialGradient(cx - r * 0.4, cy - r * 0.4, 0, cx, cy, r);
        glass.addColorStop(0, '#ffffff');
        glass.addColorStop(0.35, accent);
        glass.addColorStop(0.9, paper);
        glass.addColorStop(1, ink);
        ctx.fillStyle = glass;
        ctx.beginPath();
        ctx.arc(cx, cy, r, 0, Math.PI * 2);
        ctx.fill();
      } else {
        ctx.fillStyle = [ink, accent, paper][i % 3];
        ctx.beginPath();
        ctx.arc(cx, cy, r, i + variant, i + variant + Math.PI);
        ctx.fill();
      }
    }
    ctx.strokeStyle = ink;
    ctx.lineWidth = 3;
    for (let i = 0; i < 20; i++) {
      ctx.beginPath();
      ctx.arc(x, 500, 165 + i * 13, 0, Math.PI * 1.6);
      ctx.stroke();
    }
  }
}
