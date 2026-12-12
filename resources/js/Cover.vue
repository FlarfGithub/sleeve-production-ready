<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { useRelease } from "./lib/release";
const draft = useRelease();
defineProps<{
  title: string;
  artist: string;
  alternate?: boolean;
  free?: boolean;
}>();
const lines = Array.from({ length: 105 }, (_, i) => {
  const t = i / 104;
  return (
    Array.from({ length: 161 }, (_, j) => {
      const a = (j * Math.PI) / 80;
      const r =
        115 + 28 * Math.sin(3 * a + 5 * t) + 13 * Math.cos(5 * a - 6 * t);
      return (
        (j ? "L" : "M") +
        (200 + r * Math.cos(a) + 95 * (t - 0.5)).toFixed(1) +
        " " +
        (194 + r * Math.sin(a) * 0.72 + 137 * (t - 0.5)).toFixed(1)
      );
    }).join("") + "Z"
  );
});
</script>
<template>
  <div
    v-if="draft.artMode !== 'lines'"
    class="art photo-cover"
    :class="{ flipped: alternate ?? draft.alternate, 'poster-cover': draft.artMode === 'poster' }"
  >
    <img :src="draft.image" :alt="tr('Cover', 'Copertă', 'Portada', 'Pochette') + ' · ' + title" />
    <div v-if="draft.artMode === 'poster'" class="poster-layout">
      <div class="poster-top"><span>SLEEVE RECORDS</span><span>MV — 001</span></div>
      <div class="poster-side" aria-hidden="true">SONIC PORTRAITS / 01</div>
      <div class="poster-bottom">
        <span class="poster-kicker">{{ tr('A sound from the city', 'Un sunet din oraș', 'Un sonido de la ciudad', 'Un son de la ville') }}</span>
        <strong v-if="draft.showTitle">{{ title }}</strong>
        <b>{{ artist }}</b>
      </div>
    </div>
    <div v-else-if="draft.showTitle" class="lettering" :class="draft.position">
      <span
        :style="{
          fontSize: Math.min(24, 240 / Math.max(1, title.length)) + 'cqi',
        }"
        >{{ title }}</span
      >
      <b>{{ artist }}</b>
    </div>
  </div>
  <svg
    v-else
    class="art"
    viewBox="0 0 400 400"
    :style="{
      background: (alternate ?? draft.alternate) ? '#c1cbff' : '#89bdfb',
    }"
    role="img"
    :aria-label="title"
  >
    <g
      transform="rotate(-27 200 200)"
      fill="none"
      stroke="#101f3e"
      stroke-width="1.2"
    >
      <path v-for="d in lines" :key="d" :d="d" />
    </g>
    <text
      x="19"
      y="39"
      :font-size="Math.min(26, 490 / Math.max(1, artist.length))"
      font-weight="800"
      letter-spacing="-1.6"
    >
      {{ artist }}
    </text>
    <text
      x="382"
      y="31"
      text-anchor="end"
      font-family="monospace"
      font-size="11"
    >
      MV—001
    </text>
    <text
      v-if="draft.showTitle"
      :x="free || draft.position === 'top' ? 382 : 17"
      :text-anchor="free || draft.position === 'top' ? 'end' : 'start'"
      y="380"
      :font-size="Math.min(57, 640 / Math.max(1, title.length))"
      font-weight="800"
      letter-spacing="-4"
    >
      {{ title }}
    </text>
  </svg>
</template>
<style scoped>
.art {
  display: block;
  width: 100%;
  aspect-ratio: 1;
  border-radius: inherit;
  overflow: hidden;
}
.photo-cover {
  position: relative;
  container-type: inline-size;
  background: var(--navy);
}
.photo-cover img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.flipped img {
  filter: hue-rotate(26deg) saturate(0.72);
}
.poster-cover img {
  filter: contrast(1.13) saturate(0.84);
}
.poster-cover.flipped img {
  filter: hue-rotate(26deg) saturate(0.84);
}
.poster-layout {
  position: absolute;
  inset: 4.5%;
  border: 0.6cqi solid #dfe5ff;
  color: #f7f8ff;
  background: linear-gradient(180deg, #0b1c441e 25%, #08183a00 42%, #061129e8 100%);
  font-family: Manrope, sans-serif;
  text-shadow: 0 1px 5px #0611298c;
}
.poster-top {
  display: flex;
  justify-content: space-between;
  margin: 4% 5%;
  font-size: 2.4cqi;
  letter-spacing: 0.18em;
  font-weight: 800;
}
.poster-side {
  position: absolute;
  right: -1%;
  top: 24%;
  font-size: 2cqi;
  letter-spacing: 0.24em;
  writing-mode: vertical-rl;
}
.poster-bottom {
  position: absolute;
  left: 5%;
  right: 5%;
  bottom: 5%;
  display: flex;
  flex-direction: column;
  gap: 1cqi;
}
.poster-kicker {
  font-size: 2.3cqi;
  letter-spacing: 0.25em;
  text-transform: uppercase;
}
.poster-bottom strong {
  font-size: 13cqi;
  font-weight: 800;
  letter-spacing: -0.07em;
  line-height: 0.95;
  overflow-wrap: anywhere;
}
.poster-bottom b {
  font-size: 3cqi;
  letter-spacing: 0.28em;
  text-transform: uppercase;
}
.lettering {
  position: absolute;
  inset: auto 0 0;
  padding: 24% 4% 9%;
  color: white;
  text-align: center;
  background: linear-gradient(transparent, #0711278a);
  text-shadow: 0 1px 5px #0e162a77;
}
.lettering.top {
  inset: 0 0 auto;
  padding: 9% 4% 24%;
  background: linear-gradient(#0711278a, transparent);
}
.lettering span {
  display: block;
  transform: rotate(-6deg);
  font:
    400 22cqi/0.9 Allison,
    cursive;
  margin-bottom: 5%;
  white-space: nowrap;
}
.lettering b {
  display: block;
  font-size: 3.3cqi;
  letter-spacing: 0.42em;
  text-transform: uppercase;
  overflow-wrap: anywhere;
}
</style>
