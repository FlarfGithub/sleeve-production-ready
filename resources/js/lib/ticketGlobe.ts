import { AmbientLight, DirectionalLight, Mesh, MeshPhongMaterial, OrthographicCamera,
  Scene, SphereGeometry, SRGBColorSpace, TextureLoader, Vector3, WebGLRenderer } from 'three';
import earthUrl from '@/assets/ticket-earth.webp';
import heightUrl from '@/assets/ticket-height.png';
import type { Point, Stop } from './ticketWorld';

const rad = Math.PI / 180;
const wrap = (deg: number) => ((deg + 180) % 360 + 360) % 360 - 180;

export function createGlobe(canvas: HTMLCanvasElement, stops: Stop[], pins: HTMLElement[],
  nearby: (stop: Stop | null) => void, failed: () => void, lite: boolean,
  region: (point: Point) => void, initial: Point) {
  const renderer = new WebGLRenderer({ canvas, alpha: true, antialias: !lite, powerPreference: lite ? 'low-power' : 'default' });
  renderer.setPixelRatio(Math.min(devicePixelRatio, lite ? 1.5 : 2));
  const scene = new Scene();
  const camera = new OrthographicCamera(-1, 1, 1, -1, .1, 10);
  camera.position.z = 4;
  const texture = new TextureLoader().load(earthUrl, () => draw(), undefined, failed);
  texture.colorSpace = SRGBColorSpace;
  texture.anisotropy = Math.min(renderer.capabilities.getMaxAnisotropy(), lite ? 2 : 8);
  const relief = new TextureLoader().load(heightUrl, () => draw());
  const segments = lite ? 144 : 320;
  const earth = new Mesh(new SphereGeometry(1, segments, segments / 2), new MeshPhongMaterial({
    map: texture, shininess: 16, specular: 0x173746,
    bumpMap: relief, bumpScale: .026, displacementMap: relief, displacementScale: .045,
  }));
  const sun = new DirectionalLight(0xffffff, 3.3);
  sun.position.set(-3, 4, 5);
  scene.add(earth, sun, new AmbientLight(0xc4d9ff, 1.35));

  const normals = stops.map(({ point: [lat, lon] }) => new Vector3().setFromSphericalCoords(1, (90-lat)*rad, (lon+90)*rad));
  const pos = new Vector3();
  let [lat, lon] = initial;
  let width = 0, height = 0, radius = 1, zoom = 1, frame = 0, disposed = false;
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  let target: Point | null = null;
  const keys = new Set<string>();
  const panel = canvas.parentElement!;
  function draw() {
    if (disposed || !width || !height) return;
    radius = Math.min(width, height) * .43 * zoom;
    camera.zoom = radius;
    camera.updateProjectionMatrix();
    earth.rotation.set(lat * rad, -lon * rad - Math.PI / 2, 0, 'XYZ');
    renderer.render(scene, camera);
    const placed: [number, number][] = [];
    let closest = -1, distance = 26;
    // The player occupies the space just above the centre of the globe.
    normals.forEach((normal, i) => {
      pos.copy(normal).applyQuaternion(earth.quaternion);
      const x = pos.x * radius, y = -pos.y * radius;
      const pin = pins[i];
      const hidden = pos.z <= 0 || Math.abs(x) > width/2-17 || Math.abs(y) > height/2-24;
      if (!hidden && Math.hypot(x,y) < distance) { closest = i; distance = Math.hypot(x,y); }
      pin.hidden = hidden || (Math.abs(x)<36 && y>-64 && y<18) || placed.some(([px,py]) => Math.hypot(x-px, y-py) < 36);
      if (pin.hidden) return;
      placed.push([x,y]);
      pin.style.transform = `translate(${x}px,${y}px) translate(-50%,-50%)`;
    });
    let index = 0;
    for (let i = 0; i < pins.length; i++) {
      const pin = pins[i];
      if (pin.hidden) continue;
      const [x,y] = placed[index++];
      pin.classList.toggle('named', Math.abs(x)<width/2-65 && Math.abs(y)<height/2-55 &&
        !(Math.abs(x)<72 && y>-84 && y<0) &&
        !placed.some(([px,py],j) => j !== index-1 && Math.abs(x-px)<93 && Math.abs(y+21-py)<35));
    }
    nearby(stops[closest] ?? null);
  }
  const resize = new ResizeObserver(() => {
    width = canvas.clientWidth; height = canvas.clientHeight;
    camera.left = -width/2; camera.right = width/2;
    camera.top = height/2; camera.bottom = -height/2;
    renderer.setSize(width,height,false);
    draw();
  });
  resize.observe(canvas);
  function move(dx: number, dy: number) {
    lon = wrap(lon + dx / Math.max(.16, Math.cos(lat*rad)));
    lat = Math.min(89, Math.max(-89, lat + dy));
    draw();
  }
  let last = 0;
  function tick(time: number) {
    frame = 0;
    const dt = Math.min(50, time-last); last = time;
    if (target) {
      const dx = wrap(target[1]-lon), dy = target[0]-lat;
      const amount = reduced.matches || Math.hypot(dx,dy)<.05 ? 1 : 1-Math.exp(-dt/140);
      lat += dy*amount; lon = wrap(lon+dx*amount);
      if (amount === 1) target = null;
      draw();
    } else if (keys.size) {
      const d = dt * .045 / zoom;
      move((+keys.has('right')- +keys.has('left'))*d,(+keys.has('up')- +keys.has('down'))*d);
    }
    if (target || keys.size) frame = requestAnimationFrame(tick);
    else if (!touches.size) panel.classList.remove('walking');
  }
  function start() {
    panel.classList.add('walking');
    if (!frame) { last = performance.now(); frame = requestAnimationFrame(tick); }
  }
  function fly(point: Point) { keys.clear(); target = point; start(); }
  function magnify(amount: number, clientX?: number, clientY?: number) {
    const next = Math.max(1, zoom * amount);
    const scale = Math.min(2.8, next) / zoom;
    zoom *= scale;
    if (clientX != null && clientY != null) {
      const rect = canvas.getBoundingClientRect();
      const dx = clientX - rect.left - width/2, dy = height/2 - (clientY - rect.top);
      const factor = (1 - 1/scale) / rad / Math.max(radius,Math.hypot(dx,dy));
      move(dx*factor,dy*factor);
    } else draw();
    if (next > 2.8) region([lat,lon]);
  }
  const touches = new Map<number, PointerEvent>();
  const listeners = new AbortController();
  const options = { signal: listeners.signal };
  canvas.addEventListener('pointerdown', e => {
    if (e.button !== 0 || touches.size >= 2) return;
    canvas.focus({preventScroll:true});
    canvas.setPointerCapture(e.pointerId);
    target = null; touches.set(e.pointerId,e);
  },options);
  canvas.addEventListener('pointermove', e => {
    const prev = touches.get(e.pointerId);
    if (!prev) return;
    touches.set(e.pointerId,e);
    if (touches.size === 2) {
      const other = [...touches.values()].find(t => t.pointerId !== e.pointerId)!;
      const distance = (p: PointerEvent) => Math.hypot(other.clientX-p.clientX,other.clientY-p.clientY);
      magnify(distance(e)/Math.max(1,distance(prev)), (other.clientX+e.clientX)/2, (other.clientY+e.clientY)/2);
      return;
    }
    panel.classList.add('walking');
    move((prev.clientX-e.clientX)/radius/rad,(e.clientY-prev.clientY)/radius/rad);
  },options);
  canvas.addEventListener('lostpointercapture', e => { touches.delete(e.pointerId); panel.classList.remove('walking'); },options);
  canvas.addEventListener('dblclick', e => magnify(2,e.clientX,e.clientY),options);
  canvas.addEventListener('wheel', e => {
    e.preventDefault();
    const pixels = e.deltaY * (e.deltaMode === 1 ? 16 : e.deltaMode === 2 ? height : 1);
    magnify(Math.exp(-Math.max(-180,Math.min(180,pixels))*(e.ctrlKey ? .012 : .0035)),e.clientX,e.clientY);
  },{...options, passive:false});
  const directions: Record<string,string> = {arrowleft:'left',a:'left',arrowright:'right',d:'right',arrowup:'up',w:'up',arrowdown:'down',s:'down'};
  window.addEventListener('keydown', e => {
    if (e.ctrlKey || e.metaKey || e.altKey || (e.target as HTMLElement)?.closest('input,select,textarea,[contenteditable]')) return;
    const key = directions[e.key.toLowerCase()];
    if (!key) return;
    e.preventDefault(); keys.add(key); target = null; start();
  },options);
  window.addEventListener('keyup', e => keys.delete(directions[e.key.toLowerCase()]),options);
  window.addEventListener('blur', () => keys.clear(),options);
  canvas.addEventListener('webglcontextlost',failed,options);
  return { fly, magnify, center: (): Point => [lat,lon], dispose() {
    disposed = true; listeners.abort(); resize.disconnect(); cancelAnimationFrame(frame);
    texture.dispose(); relief.dispose(); earth.geometry.dispose(); earth.material.dispose(); renderer.dispose();
    renderer.forceContextLoss();
  } };
}
