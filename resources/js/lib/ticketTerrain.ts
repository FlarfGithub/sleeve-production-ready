import { Map as VectorMap, setWorkerCount, type StyleSpecification, type LayerSpecification } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';
import type { Point, Stop } from './ticketWorld';
import { keyboardMotion, jumpDuration, pinLayout } from './ticketCamera';

const minZoom = 3;
const regionZoom = 6.4;
const cityZoom = 16.6;
const location = ([lat, lon]: Point): [number, number] => [lon, Math.max(-85, Math.min(85, lat))];

function style(lite: boolean): StyleSpecification {
  const layers: LayerSpecification[] = [
    { id: 'land', type: 'background', paint: { 'background-color': ['interpolate', ['linear'], ['zoom'], 4, '#267e89', 13, '#396470', 16, '#425563'] } },
    { id: 'forest', type: 'fill', source: 'world', 'source-layer': 'landcover', minzoom: 5,
      paint: { 'fill-color': ['match', ['get', 'class'], 'wood', '#236b60', 'ice', '#c7e9ef', 'sand', '#d9b57d', '#499777'] } },
    { id: 'parks', type: 'fill', source: 'world', 'source-layer': 'park', minzoom: 9,
      paint: { 'fill-color': '#398e73', 'fill-opacity': .68 } },
    { id: 'districts', type: 'fill', source: 'world', 'source-layer': 'landuse', minzoom: 9,
      paint: { 'fill-color': ['match', ['get', 'class'], 'residential', '#566a79', ['commercial','retail'], '#806e80', 'industrial', '#657384', '#4b8275'], 'fill-opacity': .62 } },
    { id: 'relief', type: 'hillshade', source: 'heights', maxzoom: 14,
      paint: { 'hillshade-shadow-color': '#0a264b', 'hillshade-highlight-color': '#ffedbf', 'hillshade-exaggeration': .59 } },
    { id: 'water', type: 'fill', source: 'world', 'source-layer': 'water', paint: { 'fill-color': '#123d6d' } },
    { id: 'rivers', type: 'line', source: 'world', 'source-layer': 'waterway', minzoom: 8,
      paint: { 'line-color': '#26598c', 'line-width': ['interpolate',['linear'],['zoom'],8,.6,16,3] } },
    { id: 'borders', type: 'line', source: 'world', 'source-layer': 'boundary', maxzoom: 13,
      filter: ['<=',['get','admin_level'], 4], paint: { 'line-color': '#d4f3f2', 'line-opacity': .55, 'line-dasharray': [4,2] } },
    { id: 'streets', type: 'line', source: 'world', 'source-layer': 'transportation', minzoom: 7,
      filter: ['==',['geometry-type'],'LineString'],
      paint: {
        'line-color': ['match',['get','class'],['motorway','trunk','primary'],'#ffbf72',['secondary','tertiary'],'#ffd99d',['rail','path'],'#799699','#b8cad1'],
        'line-width': ['interpolate',['exponential',1.55],['zoom'],7,.45,13,1.6,17,7,20,31],
      } },
    { id: 'buildings', type: 'fill-extrusion', source: 'world', 'source-layer': 'building', minzoom: lite ? 15.4 : 14,
      filter: ['!=',['get','hide_3d'],true],
      paint: {
        'fill-extrusion-height': ['coalesce',['get','render_height'],6],
        'fill-extrusion-base': ['coalesce',['get','render_min_height'],0],
        'fill-extrusion-color': ['interpolate',['linear'],['coalesce',['get','render_height'],6],0,'#a8cada',14,'#f1e4d1',50,'#f0b281',140,'#fa926a'],
        'fill-extrusion-vertical-gradient': !lite,
      } },
    { id: 'places', type: 'symbol', source: 'world', 'source-layer': 'place', maxzoom: 15,
      layout: { 'text-field': ['get','name'], 'text-font': ['Noto Sans Regular'], 'text-size': 14, 'text-padding': 14, 'symbol-sort-key': ['coalesce',['get','rank'],10] },
      paint: { 'text-color': '#ffffff', 'text-halo-color': '#173346', 'text-halo-width': 1.6 } },
    { id: 'street-names', type: 'symbol', source: 'world', 'source-layer': 'transportation_name', minzoom: 14,
      layout: { 'symbol-placement': 'line', 'text-field': ['get','name'], 'text-font': ['Noto Sans Regular'], 'text-size': 13, 'text-pitch-alignment': 'viewport' },
      paint: { 'text-color': '#fff9ec', 'text-halo-color': '#23394a', 'text-halo-width': 1.5 } },
  ];
  return {
    version: 8, glyphs: 'https://tiles.openfreemap.org/fonts/{fontstack}/{range}.pbf',
    light: { anchor: 'viewport', position: [1.2, 220, 42], intensity: .58 },
    sources: {
      world: { type: 'vector', url: 'https://tiles.openfreemap.org/planet' },
      heights: { type: 'raster-dem', tileSize: 256, encoding: 'terrarium', maxzoom: lite ? 10 : 12,
        tiles: ['https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png'] },
    }, layers,
  };
}

export function createTerrain(container: HTMLElement, initial: Point, city: boolean, lite: boolean,
  nearby: (stop: Stop | null) => void,
  changed: (city: boolean, tilted: boolean, bearing: number, atMax: boolean) => void, exit: (point: Point) => void,
  ready: () => void, failed: () => void) {
  const pitch = lite ? 45 : 56;
  setWorkerCount(lite ? 1 : 2);
  const map = new VectorMap({
    container, style: style(lite), center: location(initial), zoom: city ? cityZoom : regionZoom,
    minZoom, maxZoom: 20, pitch: city ? pitch : 35, maxPitch: lite ? 55 : 68, bearing: city ? -16 : 0,
    keyboard: false, doubleClickZoom: false,
    pixelRatio: Math.min(devicePixelRatio, lite ? 1.5 : 2), maxTileCacheSize: lite ? 32 : 96,
    canvasContextAttributes: { antialias: !lite, powerPreference: lite ? 'low-power' : 'default' },
    cancelPendingTileRequestsWhileZooming: true, fadeDuration: lite ? 0 : 150,
    attributionControl: false, refreshExpiredTiles: false,
  });
  const resize = new ResizeObserver(() => map.resize());
  resize.observe(container);
  const center = (): Point => [map.getCenter().lat, map.getCenter().wrap().lng];
  const panel = container.parentElement!;
  let terrain = false, loaded = false;
  let stops: Stop[] = [], pins: HTMLElement[] = [];
  function relief() {
    // Keep the elevation mesh out of street view, where it would compete with buildings.
    const enable = map.getZoom() < 13.8 && map.getPitch() > 0;
    if (terrain === enable || !loaded) return;
    terrain = enable;
    map.setTerrain(enable ? { source: 'heights', exaggeration: 1.65 } : null);
  }
  function sync() {
    const zoom = map.getZoom();
    changed(zoom >= 12, map.getPitch() > 0, map.getBearing(), zoom >= map.getMaxZoom());
    let nearest: Stop | null = null, distance = 26;
    const bounds = map.getBounds();
    const w = container.clientWidth, h = container.clientHeight;
    const layout = pinLayout(panel,w,h);
    stops.forEach((stop,i) => {
      const pin = pins[i];
      if (!bounds.contains(location(stop.point))) { pin.hidden = true; return; }
      const { x, y } = map.project(location(stop.point));
      const d = Math.hypot(x-w/2,y-h/2);
      if (d < distance) { nearest = stop; distance = d; }
      layout.place(pin,x,y);
    });
    if (zoom>8) layout.labels();
    else for (const pin of pins) pin.classList.remove('named');
    nearby(nearest);
  }
  const timeout = window.setTimeout(() => { if (!loaded) failed(); }, 20000);
  map.on('load', () => { loaded = true; relief(); sync(); ready(); });
  map.on('error', e => {
    if (!loaded && 'sourceId' in e && e.sourceId === 'world' && !('tile' in e)) {
      queueMicrotask(failed);
    }
  });
  map.on('webglcontextlost', failed);
  map.on('movestart', () => panel.classList.add('walking'));
  map.on('move', sync);
  map.on('moveend', () => {
    panel.classList.remove('walking');
    if (map.getZoom() <= minZoom + .01) exit(center());
    else relief();
  });
  const unbind = keyboardMotion(map.getCanvas(),(x,y) => {
    map.panBy([x,y], {duration:0});
    panel.classList.add('walking');
  }, () => panel.classList.remove('walking'));
  return {
    center,
    setPins(cities: Stop[], elements: HTMLElement[]) {
      stops = cities;
      pins = elements;
      sync();
    },
    north() { map.resetNorth({duration:320}); },
    doubleTap(x:number,y:number) {
      map.easeTo({zoom:map.getZoom()+1,around:map.unproject([x,y]),duration:260});
    },
    jump(x:number,y:number) {
      map.easeTo({center:map.unproject([x,y]), duration:jumpDuration, easing:t=>t*t*(3-2*t)});
    },
    focus(point: Point, city: boolean) {
      const options = {center: location(point), zoom: city ? cityZoom : regionZoom, pitch: city ? pitch : 35, bearing: city ? -16 : 0};
      if (lite || !map.getBounds().contains(options.center)) map.jumpTo(options);
      else map.easeTo({...options,duration:650});
    },
    zoom(delta: number) { map.zoomTo(map.getZoom()+delta,{duration:180}); },
    tilt() { map.easeTo({pitch:map.getPitch() ? 0 : pitch, duration:300}); },
    dispose() {
      clearTimeout(timeout); unbind(); resize.disconnect();
      panel.classList.remove('walking'); map.remove();
    },
  };
}
