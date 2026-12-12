import { AmbientLight, DirectionalLight, Mesh, MeshPhongMaterial, OrthographicCamera,
  Scene, SphereGeometry, SRGBColorSpace, TextureLoader, WebGLRenderer } from 'three';
import earthUrl from '@/assets/ticket-earth.webp';
import heightUrl from '@/assets/ticket-height.png';
import type { WorldRenderer } from './ticketCamera';

export function createRenderer(canvas: HTMLCanvasElement, lite: boolean, refresh: () => void, failed: () => void): WorldRenderer {
  const renderer = new WebGLRenderer({ canvas, alpha: true, antialias: !lite, powerPreference: lite ? 'low-power' : 'default' });
  renderer.setPixelRatio(Math.min(devicePixelRatio, lite ? 1.5 : 2));
  const scene = new Scene();
  const camera = new OrthographicCamera(-1, 1, 1, -1, .1, 10);
  camera.position.z = 4;
  const texture = new TextureLoader().load(earthUrl, refresh, undefined, failed);
  texture.colorSpace = SRGBColorSpace;
  texture.anisotropy = Math.min(renderer.capabilities.getMaxAnisotropy(), lite ? 2 : 8);
  const relief = new TextureLoader().load(heightUrl, refresh);
  const segments = lite ? 144 : 320;
  const earth = new Mesh(new SphereGeometry(1, segments, segments / 2), new MeshPhongMaterial({
    map: texture, shininess: 16, specular: 0x173746,
    bumpMap: relief, bumpScale: .026, displacementMap: relief, displacementScale: .045,
  }));
  const sun = new DirectionalLight(0xffffff, 3.3);
  sun.position.set(-3, 4, 5);
  scene.add(earth, sun, new AmbientLight(0xc4d9ff, 1.35));
  canvas.addEventListener('webglcontextlost', failed);
  return {
    resize(w,h) {
      camera.left = -w/2; camera.right = w/2;
      camera.top = h/2; camera.bottom = -h/2;
      renderer.setSize(w,h,false);
    },
    draw(lat,lon,radius) {
      camera.zoom = radius;
      camera.updateProjectionMatrix();
      earth.rotation.set(lat, -lon - Math.PI / 2, 0, 'XYZ');
      renderer.render(scene, camera);
    },
    dispose() {
      canvas.removeEventListener('webglcontextlost',failed);
      texture.dispose(); relief.dispose(); earth.geometry.dispose(); earth.material.dispose(); renderer.dispose();
      renderer.forceContextLoss();
    },
  };
}
