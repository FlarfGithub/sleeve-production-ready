// Run "node docs/pack-demo.mjs" to rebuild the offline player after editing the stage.
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { basename, extname } from 'node:path';
import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

// Check the specific claims projected in scenes 9 and 3 before a rehearsal.
if (process.argv.includes('--verify')) {
  const local = path => fileURLToPath(new URL(path, import.meta.url));
  const probe = path => JSON.parse(execFileSync('ffprobe', [
    '-v', 'error', '-show_entries', 'stream=codec_type,r_frame_rate,duration:format=duration', '-of', 'json', path,
  ], { encoding: 'utf8' }));
  const master = probe(local('../resources/js/demo.mp3'));
  assert.equal(Number(master.format.duration), 24, 'Expected the 24-second demo master');
  const measurements = JSON.parse(readFileSync(local('../demo-assets/mastering-preview-measurements.json'), 'utf8'));
  for (const profile of ['reference', 'warm', 'clear']) {
    const candidate = probe(local('../demo-assets/mastering-' + profile + '.mp3'));
    assert.ok(Math.abs(Number(candidate.format.duration) - 24) < .2, 'Mastering candidate duration: ' + profile);
    const values = measurements[profile];
    assert.ok(Number.isFinite(values.output_lufs) && values.output_lufs < -10 && values.output_lufs > -20, 'LUFS missing: ' + profile);
    assert.ok(Number.isFinite(values.output_true_peak_db) && Number.isFinite(values.loudness_range_lu), 'Master measurements missing: ' + profile);
  }
  const [a,b] = ['A','B'].map(id => {
    const file = local('../demo-assets/stan-social-' + id + '.mp4');
    const {streams} = probe(file);
    const video = streams.find(s => s.codec_type === 'video');
    assert.equal(video.r_frame_rate, '30/1');
    assert.equal(Number(video.duration), 15);
    assert.equal(Number(streams.find(s => s.codec_type === 'audio').duration), 15);
    const decode = (map,format) => execFileSync('ffmpeg', [
      '-v','error','-i',file,'-map',map,'-f',format,'-hash','sha256','-',
    ], { encoding: 'utf8' }).trim();
    const frames = decode('0:v:0','framehash').split('\n').filter(line => !line.startsWith('#'));
    assert.equal(frames.length,450);
    return {frames, audio:decode('0:a:0','hash')};
  });
  assert.equal(a.audio,b.audio,'Decoded audio differs between A and B');
  const differentHooks = a.frames.slice(0,90).filter((frame,i) => frame !== b.frames[i]).length;
  assert.ok(differentHooks >= 60, `Only ${differentHooks}/90 hook frames differ`);
  a.frames.slice(90).forEach((frame,i) => {
    assert.equal(frame,b.frames[i+90], 'A/B bodies differ at frame ' + (i+90));
  });
  for (const variant of ['A','B']) {
    const file = local('../demo-assets/jackpot-ai-' + variant + '.mp4');
    const {streams} = probe(file);
    const video = streams.find(s => s.codec_type === 'video');
    const audio = streams.find(s => s.codec_type === 'audio');
    assert.equal(video.r_frame_rate,'30/1', 'AI render frame rate: '+variant);
    assert.equal(Number(video.duration),15, 'AI render duration: '+variant);
    assert.equal(Number(audio.duration),15, 'AI audio duration: '+variant);
    const creative = probe(local('../demo-assets/jackpot-creative-' + variant + '.mp4'));
    const creativeVideo = creative.streams.find(s => s.codec_type === 'video');
    const creativeAudio = creative.streams.find(s => s.codec_type === 'audio');
    assert.equal(creativeVideo.r_frame_rate,'30/1', 'Editorial creative frame rate: '+variant);
    assert.ok(Math.abs(Number(creativeVideo.duration)-15)<.1, 'Editorial creative duration: '+variant);
    assert.ok(Math.abs(Number(creativeAudio.duration)-15)<.1, 'Editorial creative audio: '+variant);
  }
  console.log(`Verified 3 mastered audio previews, 24 s source, two 15 s local exports, ${differentHooks}/90 different hook frames, 360 identical body frames and matching audio; two real AI/Jackpot ads and two diverse editorial creatives contain 15 s video and audio at 30 fps.`);
}

const read = path => readFileSync(new URL(path, import.meta.url));
const types = {'.mp4':'video/mp4', '.mp3':'audio/mpeg', '.webp':'image/webp', '.png':'image/png', '.woff2':'font/woff2'};
const license = read('../node_modules/@fontsource-variable/manrope/LICENSE').toString();
const web = process.argv.includes('--web');
const build = new URL('../public/build/', import.meta.url);
if (web) mkdirSync(new URL('presentation/', build), { recursive: true });

function asset(path) {
  // The local rehearsal screenshots contain campaign links. Keep them out of the web build.
  if (web && ['../demo-assets/before.png', '../demo-assets/after.png'].includes(path)) return '';
  const content = read(path);
  const ext = extname(path);
  if (!web) return 'data:' + types[ext] + ';base64,' + content.toString('base64');

  const hash = createHash('sha256').update(content).digest('hex').slice(0, 12);
  const file = 'presentation/' + basename(path, ext) + '-' + hash + ext;
  writeFileSync(new URL(file, build), content);
  return '/build/' + file;
}

const html = read('demo-player.html').toString()
  .replace(/\.\.\/[\w/@.-]+\.(?:mp4|mp3|webp|png|woff2)/g, asset)
  .replace('<style>', () => '<!--\n' + license + '\n-->\n<style>');
writeFileSync(web ? new URL('demo-player.html', build) : new URL('../demo-assets/Sleeve-Stan.html', import.meta.url), html);
