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

export function keyboardMotion(canvas: HTMLCanvasElement, move: (x:number,y:number) => void, stop: () => void) {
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
  canvas.addEventListener('keydown',e => {
    if (e.ctrlKey || e.altKey || e.metaKey) return;
    const key = directions[e.key.toLowerCase()];
    if (!key) return;
    e.preventDefault(); keys.add(key);
    if (!frame) { last = performance.now(); frame = requestAnimationFrame(step); }
  },options);
  window.addEventListener('keyup',e => {
    if (keys.delete(directions[e.key.toLowerCase()]) && !keys.size) clear();
  },options);
  canvas.addEventListener('blur',clear,options);
  window.addEventListener('blur',clear,options);
  return () => { events.abort(); clear(); };
}

// The origin is the centre of the viewport. The globe uses an orthographic projection.
export function pointAt([lat,lon]: Point, flat: boolean, u: number, v: number): Point | null {
  if (flat) return [clampLat(lat+v/rad),wrap(lon+u/rad)];
  if (u*u+v*v>1) return null;
  const z = Math.sqrt(1-u*u-v*v), c = Math.cos(lat*rad), s = Math.sin(lat*rad);
  return [clampLat(Math.asin(Math.max(-1,Math.min(1,v*c+z*s)))/rad),wrap(lon+Math.atan2(u,z*c-v*s)/rad)];
}

export function zoomCenter(center: Point, flat: boolean, u: number, v: number, scale: number): Point {
  const anchor = pointAt(center,flat,u,v);
  if (!anchor) return center;
  if (flat) return pointAt(anchor,true,-u/scale,-v/scale)!;
  // Solve the forward projection for the new centre, keeping the point under the cursor.
  const phi = anchor[0]*rad;
  const sinDelta = u/(scale*Math.cos(phi));
  if (Math.abs(sinDelta)>=1) return center;
  let delta = Math.asin(sinDelta);
  if (Math.abs(wrap(anchor[1]-center[1])) > 90) delta = Math.PI-delta;
  const z = Math.cos(phi)*Math.cos(delta);
  const offset = v/(scale*Math.hypot(z,Math.sin(phi)));
  if (Math.abs(offset)>=1) return center;
  const latitude = wrap((Math.atan2(Math.sin(phi),z)-Math.asin(offset))/rad);
  return [clampLat(latitude),wrap(anchor[1]-delta/rad)];
}

export const maxZoom = (flat: boolean) => flat ? 32 : 6;

// Reserve space for the robot, map controls and other pins in screen coordinates.
export function pinLayout(panel: HTMLElement, width: number, height: number) {
  const rect = panel.getBoundingClientRect();
  const obstacles = [...panel.querySelectorAll<HTMLElement>('.tools,.score,.location,.loading,.unavailable')].map(el => {
    const box = el.getBoundingClientRect();
    return { left: box.left-rect.left, right: box.right-rect.left, top: box.top-rect.top, bottom: box.bottom-rect.top };
  });
  obstacles.push({left:width/2-22,right:width/2+22,top:height/2-54,bottom:height/2+7});
  function blocked(x:number, y:number, w:number, h:number) {
    return x<w || y<h || x>width-w || y>height-h ||
      obstacles.some(b => x+w>b.left && x-w<b.right && y+h>b.top && y-h<b.bottom);
  }
  const placed: [number,number,HTMLElement][] = [];
  return {
    place(pin: HTMLElement, x:number, y:number) {
      pin.hidden = blocked(x,y,20,20) || placed.some(([a,b])=>Math.abs(x-a)<40 && Math.abs(y-b)<40);
      if (pin.hidden) return;
      placed.push([x,y,pin]);
      pin.style.transform = `translate(${x-width/2}px,${y-height/2}px) translate(-50%,-50%)`;
    },
    labels() {
      const labels: [number,number,number][] = [];
      for (const [x,y,pin] of placed) {
        const half = Math.min(58, (pin.title.length+1)*4);
        const visible = !blocked(x,y+24,half,11) &&
          !labels.some(([a,b,w]) => Math.abs(x-a)<half+w+4 && Math.abs(y-b)<22) &&
          !placed.some(([a,b,p]) => p!==pin && Math.abs(x-a)<half+22 && Math.abs(y+24-b)<31);
        if (visible) labels.push([x,y,half]);
        pin.classList.toggle('named',visible);
      }
    },
  };
}

export function createCamera(canvas: HTMLCanvasElement,
  nearby: (stop: Stop | null) => void, failed: () => void, lite: boolean,
  initial: Point, flat: boolean,
  createRenderer: (canvas:HTMLCanvasElement,lite:boolean,refresh:()=>void,failed:()=>void) => WorldRenderer,
  initialZoom: number, zoomChanged: (value: number) => void) {
  const panel = canvas.parentElement!;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const listeners = new AbortController();
  const options = { signal: listeners.signal };
  let [lat,lon] = initial;
  let width = 0, height = 0, radius = 1, zoom = initialZoom, frame = 0, disposed = false;
  let flight: {from:Point; to:Point; start:number} | null = null;
  const renderer = createRenderer(canvas,lite,schedule,failed);
  let stops: Stop[] = [], pins: HTMLElement[] = [];
  let locations: { x:number; y:number; sin:number; cos:number }[] = [];
  function setPins(cities:Stop[], elements:HTMLElement[]) {
    stops = cities;
    pins = elements;
    locations = stops.map(({point:[y,x]}) => ({x,y,sin:Math.sin(y*rad),cos:Math.cos(y*rad)}));
    schedule();
  }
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
    const layout = pinLayout(panel,width,height);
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
      if (outside) pin.hidden = true;
      else layout.place(pin,x+width/2,y+height/2);
    });
    layout.labels();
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
    const target = pointAt([lat,lon],flat,u,v);
    if (target) fly(target);
  }
  function pan(dx:number,dy:number) {
    flight = null;
    lon = wrap(lon+dx/radius/rad/(flat ? 1 : Math.max(.16,Math.cos(lat*rad))));
    lat = clampLat(lat-dy/radius/rad); schedule();
  }
  function magnify(amount:number,clientX?:number,clientY?:number) {
    // Zoom gestures never replace the active renderer or request remote map tiles.
    const next = Math.min(maxZoom(flat), Math.max(1,zoom*amount));
    if (next === zoom) return false;
    const scale = next/zoom;
    if (clientX!=null && clientY!=null) {
      flight = null;
      const rect = canvas.getBoundingClientRect();
      const u = (clientX-rect.left-width/2)/radius, v = (height/2-clientY+rect.top)/radius;
      [lat,lon] = zoomCenter([lat,lon],flat,u,v,scale);
    }
    radius *= scale; zoom = next; zoomChanged(next); schedule();
    return true;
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
      const before = distance(prev), after = distance(e);
      if (Math.min(before,after)>8) {
        magnify(after/before,(other.clientX+prev.clientX)/2,(other.clientY+prev.clientY)/2);
      }
      pan((prev.clientX-e.clientX)/2,(prev.clientY-e.clientY)/2);
      return;
    }
    panel.classList.add('walking'); pan(prev.clientX-e.clientX,prev.clientY-e.clientY);
  },options);
  canvas.addEventListener('lostpointercapture',e => { touches.delete(e.pointerId); panel.classList.remove('walking'); },options);
  panel.addEventListener('wheel',e => {
    if (e.target !== canvas && !(e.target as Element).closest('.pin')) return;
    const pixels = e.deltaY * (e.deltaMode === 1 ? 16 : e.deltaMode === 2 ? height : 1);
    if (magnify(Math.exp(-Math.max(-180,Math.min(180,pixels))*(e.ctrlKey ? .012 : .0035)),e.clientX,e.clientY) || e.ctrlKey) e.preventDefault();
  },{...options,passive:false});
  const unbind = keyboardMotion(canvas,(x,y) => { panel.classList.add('walking'); pan(x,y); },()=>panel.classList.remove('walking'));
  return { setPins, fly, jump, magnify, zoom: () => zoom, center: (): Point => [lat,lon], dispose() {
    disposed = true; unbind(); listeners.abort(); resize.disconnect(); cancelAnimationFrame(frame); renderer.dispose();
  } };
}
