import type { Point, Stop } from './ticketWorld';

export type WorldRenderer = {
  resize(width: number, height: number): void;
  draw(latitudeRadians: number, longitudeRadians: number, radius: number): void;
  dispose(): void;
};
const rad = Math.PI/180;
const wrap = (deg: number) => ((deg+180)%360+360)%360-180;
const clampLat = (lat: number) => Math.min(89.9, Math.max(-89.9,lat));
export const jumpDuration = 520;

export function keyboardMotion(move: (x:number,y:number) => void, stop: () => void) {
  const directions: Record<string,string> = {arrowleft:'left',a:'left',arrowright:'right',d:'right',arrowup:'up',w:'up',arrowdown:'down',s:'down'};
  const keys = new Set<string>();
  const events = new AbortController();
  const options = {signal:events.signal};
  let frame = 0, last = 0;
  function step(time: number) {
    const dt = Math.max(0,Math.min(50,time-last)); last = time;
    const x = Number(keys.has('right'))-Number(keys.has('left'));
    const y = Number(keys.has('down'))-Number(keys.has('up'));
    const distance = dt*.26 / Math.max(1,Math.hypot(x,y));
    move(x*distance,y*distance);
    frame = requestAnimationFrame(step);
  }
  function clear() {
    if (frame) stop();
    keys.clear(); cancelAnimationFrame(frame); frame = 0;
  }
  window.addEventListener('keydown',e => {
    if (e.ctrlKey || e.altKey || e.metaKey || (e.target as Element)?.closest?.('input,textarea,select,[contenteditable],dialog')) return;
    const key = directions[e.key.toLowerCase()];
    if (!key) return;
    e.preventDefault(); keys.add(key);
    if (!frame) { last = performance.now(); frame = requestAnimationFrame(step); }
  },options);
  window.addEventListener('keyup',e => {
    if (keys.delete(directions[e.key.toLowerCase()]) && !keys.size) clear();
  },options);
  window.addEventListener('blur',clear,options);
  return () => { events.abort(); clear(); };
}

export function createCamera(canvas: HTMLCanvasElement, stops: Stop[], pins: HTMLElement[],
  nearby: (stop: Stop | null) => void, failed: () => void, lite: boolean,
  initial: Point, flat: boolean,
  createRenderer: (canvas:HTMLCanvasElement,lite:boolean,refresh:()=>void,failed:()=>void) => WorldRenderer,
  initialZoom = 1) {
  const panel = canvas.parentElement!;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const listeners = new AbortController();
  const options = { signal: listeners.signal };
  let [lat,lon] = initial;
  let width = 0, height = 0, radius = 1, zoom = initialZoom, frame = 0, disposed = false;
  let flight: {from:Point; to:Point; start:number} | null = null;
  const renderer = createRenderer(canvas,lite,schedule,failed);
  const locations = stops.map(({point:[y,x]}) => ({x,y,sin:Math.sin(y*rad),cos:Math.cos(y*rad)}));
  function schedule() {
    if (!disposed && !frame) frame = requestAnimationFrame(draw);
  }
  function draw(time: number) {
    frame = 0;
    if (!width || !height) return;
    if (flight) {
      const {from,to,start} = flight;
      const t = reduced.matches ? 1 : Math.min(1, Math.max(0,(time-start)/jumpDuration));
      const f = t*t*(3-2*t);
      lat = from[0]+(to[0]-from[0])*f; lon = wrap(from[1]+wrap(to[1]-from[1])*f);
      if (t < 1) schedule(); else flight = null;
    }
    renderer.draw(lat*rad,lon*rad,radius);
    const sin = Math.sin(lat*rad), cos = Math.cos(lat*rad);
    const placed: [number,number,HTMLElement][] = [];
    let closest = -1, distance = 25;
    locations.forEach((point,i) => {
      const delta = wrap(point.x-lon)*rad;
      const z = point.cos*Math.cos(delta);
      const x = radius*(flat ? delta : point.cos*Math.sin(delta));
      const y = radius*(flat ? (lat-point.y)*rad : z*sin-point.sin*cos);
      const pin = pins[i];
      const outside = (!flat && z*cos+point.sin*sin<=0) || Math.abs(x)>width/2-17 || Math.abs(y)>height/2-24;
      const d = Math.hypot(x,y);
      if (!outside && d<distance) { closest=i; distance=d; }
      const hide = outside || (Math.abs(x)<36 && y>-64 && y<20) || placed.some(([a,b])=>Math.hypot(x-a,y-b)<37);
      if (pin.hidden !== hide) pin.hidden = hide;
      if (hide) return;
      placed.push([x,y,pin]);
      pin.style.transform = `translate(${x}px,${y}px) translate(-50%,-50%)`;
    });
    for (const [x,y,pin] of placed) {
      pin.classList.toggle('named', Math.abs(x)<width/2-62 && Math.abs(y)<height/2-65 &&
        !(Math.abs(x)<72 && y>-84 && y<0) &&
        !placed.some(([a,b,p]) => p!==pin && Math.abs(x-a)<93 && Math.abs(y+21-b)<35));
    }
    if (!flight) nearby(stops[closest] ?? null);
  }
  const resize = new ResizeObserver(() => {
    width = canvas.clientWidth; height = canvas.clientHeight;
    radius = zoom*(flat ? Math.max(width/(2*Math.PI),height/Math.PI) : Math.min(width,height)*.43);
    renderer.resize(width,height); schedule();
  });
  resize.observe(canvas);
  function fly(point: Point) {
    flight = {from:[lat,lon],to:point,start:performance.now()}; schedule();
  }
  function jump(x:number,y:number) {
    // Invert the screen projection at the tap, then take the short route across the date line.
    const u = (x-width/2)/radius, v = (height/2-y)/radius;
    if (flat) return fly([clampLat(lat+v/rad),wrap(lon+u/rad)]);
    if (u*u+v*v>1) return;
    const z = Math.sqrt(1-u*u-v*v), c = Math.cos(lat*rad), s = Math.sin(lat*rad);
    fly([clampLat(Math.asin(Math.max(-1,Math.min(1,v*c+z*s)))/rad),wrap(lon+Math.atan2(u,z*c-v*s)/rad)]);
  }
  function pan(dx:number,dy:number) {
    flight = null;
    lon = wrap(lon+dx/radius/rad/(flat ? 1 : Math.max(.16,Math.cos(lat*rad))));
    lat = clampLat(lat-dy/radius/rad); schedule();
  }
  function magnify(amount:number,clientX?:number,clientY?:number) {
    // Zoom gestures never replace the active renderer or request remote map tiles.
    const next = Math.min(flat ? 32 : 2.8, Math.max(1,zoom*amount));
    if (next === zoom) return;
    const scale = next/zoom;
    if (clientX!=null && clientY!=null) {
      const rect = canvas.getBoundingClientRect();
      const dx = clientX-rect.left-width/2, dy = clientY-rect.top-height/2;
      const factor = (1-1/scale)*(flat ? 1 : radius/Math.max(radius,Math.hypot(dx,dy)));
      pan(dx*factor,dy*factor);
    }
    radius *= scale; zoom = next; schedule();
  }
  const touches = new Map<number, PointerEvent>();
  canvas.addEventListener('pointerdown',e => {
    if (e.button!==0 || touches.size>=2) return;
    canvas.focus({preventScroll:true}); canvas.setPointerCapture(e.pointerId);
    flight = null; touches.set(e.pointerId,e);
  },options);
  canvas.addEventListener('pointermove',e => {
    const prev = touches.get(e.pointerId);
    if (!prev) return;
    touches.set(e.pointerId,e);
    if (touches.size===2) {
      const other = [...touches.values()].find(t=>t.pointerId!==e.pointerId)!;
      const distance = (p:PointerEvent)=>Math.hypot(other.clientX-p.clientX,other.clientY-p.clientY);
      magnify(distance(e)/Math.max(1,distance(prev)),(other.clientX+e.clientX)/2,(other.clientY+e.clientY)/2);
      return;
    }
    panel.classList.add('walking'); pan(prev.clientX-e.clientX,prev.clientY-e.clientY);
  },options);
  canvas.addEventListener('lostpointercapture',e => { touches.delete(e.pointerId); panel.classList.remove('walking'); },options);
  canvas.addEventListener('dblclick',e => magnify(2,e.clientX,e.clientY),options);
  panel.addEventListener('wheel',e => {
    if (e.target !== canvas && !(e.target as Element).closest('.pin')) return;
    e.preventDefault();
    const pixels = e.deltaY * (e.deltaMode === 1 ? 16 : e.deltaMode === 2 ? height : 1);
    magnify(Math.exp(-Math.max(-180,Math.min(180,pixels))*(e.ctrlKey ? .012 : .0035)),e.clientX,e.clientY);
  },{...options,passive:false});
  const unbind = keyboardMotion((x,y) => { panel.classList.add('walking'); pan(x,y); },()=>panel.classList.remove('walking'));
  return { fly, jump, magnify, zoom: () => zoom, center: (): Point => [lat,lon], dispose() {
    disposed = true; unbind(); listeners.abort(); resize.disconnect(); cancelAnimationFrame(frame); renderer.dispose();
  } };
}
