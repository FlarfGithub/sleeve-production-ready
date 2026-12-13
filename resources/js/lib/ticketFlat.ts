import outlines from '../../data/ticket-outlines.json';
import type { WorldRenderer } from './ticketCamera';

// Reuse the same irregular facets across frames and at the longitude seam.
function facets(ctx: CanvasRenderingContext2D) {
  const tile = document.createElement('canvas');
  tile.width = tile.height = 720;
  const g = tile.getContext('2d')!;
  const colors = ['#1a927f','#238c81','#36ac87','#43b68d','#279e8e','#57bc90','#309778'];
  let seed = 42;
  const random = () => (seed = seed * 16807 % 2147483647) / 2147483647;
  const grid = Array.from({length: 9}, (_,y) => Array.from({length: 9}, (_,x) => ({
    x: x*90 + (x && x<8 ? random()*60-30 : 0), y: y*90 + (y && y<8 ? random()*60-30 : 0),
  })));
  for (let y=0; y<8; y++) for (let x=0; x<8; x++) {
    const a = grid[y][x], b = grid[y][x+1], c = grid[y+1][x], d = grid[y+1][x+1];
    for (const [p,q,r] of random()>.5 ? [[a,b,c],[b,c,d]] : [[a,b,d],[a,c,d]]) {
      g.beginPath(); g.moveTo(p.x,p.y); g.lineTo(q.x,q.y); g.lineTo(r.x,r.y); g.closePath();
      g.fillStyle = g.strokeStyle = colors[Math.floor(random()*colors.length)];
      g.stroke(); g.fill();
    }
  }
  return ctx.createPattern(tile,'repeat')!;
}

export function createRenderer(canvas: HTMLCanvasElement, lite: boolean): WorldRenderer {
  const ctx = canvas.getContext('2d', {alpha:false})!;
  const ratio = Math.min(devicePixelRatio, lite ? 1.5 : 2);
  const land = new Path2D(outlines.land), borders = new Path2D(outlines.borders);
  const mosaic = facets(ctx);
  const units = 1800 / Math.PI;
  return {
    resize(w,h) { canvas.width = w*ratio; canvas.height = h*ratio; },
    draw(lat,lon,radius) {
      ctx.resetTransform();
      ctx.fillStyle = '#103b54'; ctx.fillRect(0,0,canvas.width,canvas.height);
      const scale = radius * ratio / units;
      ctx.setTransform(scale,0,0,scale,canvas.width/2-lon*radius*ratio,canvas.height/2+lat*radius*ratio);
      const half = canvas.width / (2*ratio*radius);
      for (const offset of [-3600,0,3600]) {
        if (Math.abs(offset/units-lon) > Math.PI+half) continue;
        ctx.save(); ctx.translate(offset,0);
        ctx.strokeStyle = '#65cee427'; ctx.lineWidth = .8*ratio/scale;
        ctx.beginPath();
        for (let i=-1800;i<1800;i+=150) {
          ctx.moveTo(i,-900); ctx.lineTo(i,900);
          if (Math.abs(i)<=900) { ctx.moveTo(-1800,i); ctx.lineTo(1800,i); }
        }
        ctx.stroke();
        ctx.fillStyle = mosaic; ctx.fill(land,'evenodd');
        ctx.strokeStyle = '#a4f4ca'; ctx.stroke(land);
        ctx.strokeStyle = '#153f52b0'; ctx.stroke(borders);
        ctx.restore();
      }
    },
    dispose() { canvas.width = canvas.height = 0; },
  };
}
