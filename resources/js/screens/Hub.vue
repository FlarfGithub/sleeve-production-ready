<script setup lang="ts">
import { tr } from "@/lib/i18n";
import { euro } from "@/lib/demoCopy";
import { computed } from "vue";
import { ArrowUpRight, MapPin, Shirt, Music2 } from "@lucide/vue";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Input } from "@/components/ui/input";
import {
  Form,
  FormField,
  FormItem,
  FormControl,
  FormLabel,
  FormMessage,
} from "@/components/ui/form";
import { useRelease } from "@/lib/release";
import type { State, Action } from "@/data";
import Event from "@/Event.vue";
import Cover from "@/Cover.vue";
import Player from "@/components/Player.vue";
import Tiers from "@/components/Tiers.vue";
import portrait from "@/assets/mira.webp";
const props = defineProps<{
  data: State;
  busy: boolean;
  publicView: boolean;
}>();
const emit = defineEmits<{ send: [Action]; checkout: [number] }>();
const draft = useRelease();
const artist = computed(() => draft.artist.trim() || props.data.artist);
const title = computed(() => draft.title.trim() || props.data.title);
const streaming = computed(() => {
  const query = encodeURIComponent(artist.value + " " + title.value);
  return [
    ["Spotify", "https://open.spotify.com/search/" + query],
    ["Apple Music", "https://music.apple.com/ro/search?term=" + query],
    ["YouTube Music", "https://music.youtube.com/search?q=" + query],
  ];
});
function request(values: Record<string, string>) {
  emit("send", {
    path: "demands",
    city: values.city.trim(),
    email: values.email.trim(),
  });
}
</script>
<template>
  <div class="stack enter">
    <div class="profile">
      <img :src="portrait" alt="" class="rounded-full" />
      <div>
        <component :is="publicView ? 'h1' : 'h2'">{{ artist }}</component>
        <p>
          {{ tr(
            `Indie pop from Bucharest. ${artist} blends vocals, synths and city sounds into a late-night diary.`,
            `Indie pop din București. ${artist} îmbină vocea, sintetizatoarele și sunetele orașului într-un jurnal de noapte.`,
            `Indie pop de Bucarest. ${artist} combina voces, sintetizadores y sonidos de la ciudad en un diario nocturno.`,
            `Indie pop de Bucarest. ${artist} mêle voix, synthétiseurs et sons de la ville dans un journal nocturne.`,
          ) }}
        </p>
      </div>
    </div>
    <div class="grid2 content">
      <div class="stack music">
        <div class="panel stack">
          <div class="between">
            <h2><Music2 />{{ tr('Single', 'Single', 'Sencillo', 'Single') }}</h2>
            <Badge variant="secondary">{{
              data.published ? tr(
                'Published in demo',
                'Publicat în demo',
                'Publicado en la demo',
                'Publié en démo',
              ) : tr('Demo preview', 'Preview demo', 'Vista previa de la demo', 'Aperçu de la démo')
            }}</Badge>
          </div>
          <div class="inline-label gap-5">
            <div class="w-24 rounded-lg shrink-0">
              <Cover :title="title" :artist="artist" />
            </div>
            <div class="wrap-anywhere">
              <strong class="text-xl tracking-tight">{{ title }}</strong>
              <p>{{ artist }}</p>
            </div>
          </div>
          <div class="inline-label bg-ice-blue rounded-full py-2 pl-2 pr-4">
            <Player :src="draft.audio" :title="title" seek />
          </div>
          <div class="inline-label flex-wrap">
            <Button
              as="a"
              v-for="[platform, url] of streaming"
              :href="url"
              :key="platform"
              target="_blank"
              rel="noopener noreferrer"
              variant="outline"
              size="sm"
              >{{ platform }} <ArrowUpRight
            /></Button>
          </div>
          <p class="hint">
            {{ tr(
              'Links open platform searches. The track is only in the demo.',
              'Linkurile deschid căutarea pe platforme. Piesa este în demo.',
              'Los enlaces abren búsquedas en las plataformas. La pista solo está en la demo.',
              'Les liens lancent une recherche sur les plateformes. Le morceau est uniquement dans la démo.',
            ) }}
          </p>
        </div>
        <div class="panel stack merch">
          <div class="between">
            <h2><Shirt />{{ tr('Merch', 'Merch', 'Productos', 'Produits dérivés') }}</h2>
            <Badge variant="secondary">{{ tr('Demo', 'Demo', 'Demo', 'Démo') }}</Badge>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <div class="product">
                <div class="shirt">
                  <div><Cover :title="title" :artist="artist" /></div>
                </div>
              </div>
              <div class="between flex-wrap gap-1 mt-2">
                <b>{{ tr('T-shirt', 'Tricou', 'Camiseta', 'T-shirt') }}</b><b>{{ euro(25) }}</b>
              </div>
            </div>
            <div>
              <div class="product">
                <div class="poster">
                  <Cover :title="title" :artist="artist" />
                </div>
              </div>
              <div class="between flex-wrap gap-1 mt-2">
                <b>{{ tr('Poster', 'Poster', 'Póster', 'Affiche') }}</b><b>{{ euro(12) }}</b>
              </div>
            </div>
          </div>
          <p class="hint">
            {{ tr(
              `“${title}” collection · Free pickup at the concert`,
              `Colecția „${title}” · Ridicare gratuită la concert`,
              `Colección «${title}» · Recogida gratuita en el concierto`,
              `Collection « ${title} » · Retrait gratuit au concert`,
            ) }}
          </p>
        </div>
      </div>
      <div class="stack shows">
        <Event :event="data.event" />
        <Tiers
          :data="data"
          :busy="busy"
          @checkout="$emit('checkout', $event)"
        />
        <Form class="panel stack gap-4" @submit="request">
          <h2><MapPin />{{ tr('Request a concert', 'Cere un concert', 'Solicitar un concierto', 'Demander un concert') }}</h2>
          <FormField
            v-slot="{ componentField }"
            name="city"
            :rules="
              (v: unknown) => !!String(v ?? '').trim() || tr('Enter a city.', 'Introdu un oraș.', 'Introduce una ciudad.', 'Indiquez une ville.')
            "
          >
            <FormItem
              ><FormLabel>{{ tr('City', 'Oraș', 'Ciudad', 'Ville') }}</FormLabel
              ><FormControl
                ><Input
                  v-bind="componentField"
                  maxlength="80"
                  :placeholder="tr('Your city', 'Orașul tău', 'Tu ciudad', 'Votre ville')"
                  autocomplete="address-level2" /></FormControl
              ><FormMessage
            /></FormItem>
          </FormField>
          <FormField
            v-slot="{ componentField }"
            name="email"
            :rules="
              (v: unknown) =>
                /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(v)) ||
                tr('Enter a valid email address.', 'Introdu o adresă validă.', 'Introduce un correo válido.', 'Indiquez une adresse e-mail valide.')
            "
          >
            <FormItem
              ><FormLabel>{{ tr('Email', 'Email', 'Correo electrónico', 'E-mail') }}</FormLabel
              ><FormControl
                ><Input
                  type="email"
                  v-bind="componentField"
                  maxlength="254"
                  placeholder="fan@example.test"
                  autocomplete="email" /></FormControl
              ><FormMessage
            /></FormItem>
          </FormField>
          <Button type="submit" size="lg" :disabled="busy"
            >{{ tr('Send request', 'Trimite cererea', 'Enviar solicitud', 'Envoyer la demande') }} <ArrowUpRight
          /></Button>
          <p class="hint">
            {{ tr(
              'Use fictitious details in the demo. Each email address counts once per city.',
              'Folosește date fictive în demo. Se numără o cerere pe adresă în fiecare oraș.',
              'Usa datos ficticios en la demo. Se cuenta una solicitud por correo y ciudad.',
              'Utilisez des données fictives dans la démo. Une seule demande par adresse et par ville est comptée.',
            ) }}
          </p>
        </Form>
      </div>
    </div>
  </div>
</template>
<style scoped>
.profile {
  display: flex;
  align-items: center;
  gap: clamp(20px, 2.4vw, 36px);
  padding: clamp(26px, 3vw, 48px);
  background:
    linear-gradient(90deg, #081730c9, #0d193633),
    url(../assets/coast.webp) center 55% / cover;
  color: white;
  border-radius: 22px;
  overflow-wrap: anywhere;
}
.profile img {
  width: clamp(110px, 10vw, 155px);
  box-shadow: 0 6px 24px #020d2b88;
}
.profile h1,
.profile h2 {
  font-size: clamp(36px, 4vw, 64px);
  letter-spacing: -0.06em;
  line-height: 1.04;
}
.profile p {
  color: white;
  max-width: 480px;
  margin-top: 12px;
}
.content {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}
.product {
  height: clamp(136px, 13vw, 190px);
  border-radius: 11px;
  display: grid;
  place-items: center;
  background: linear-gradient(135deg, var(--accent), var(--muted));
}
.poster {
  width: 52%;
  max-width: 128px;
  border: 6px solid white;
  box-shadow: 1px 5px 12px #11224044;
  transform: rotate(6deg);
}
.shirt {
  width: 80%;
  max-width: 160px;
  aspect-ratio: 1.05;
  clip-path: polygon(
    35% 3%,
    41% 7%,
    50% 9%,
    59% 7%,
    65% 3%,
    80% 8%,
    100% 30%,
    86% 44%,
    78% 36%,
    80% 95%,
    50% 98%,
    20% 95%,
    22% 36%,
    14% 44%,
    0 30%,
    20% 8%
  );
  background: linear-gradient(
    100deg,
    #181d2b,
    #0d1321 23%,
    #232c3c 26%,
    #111522 56%,
    #192331 70%,
    #060c16 78%,
    #171d26
  );
  display: grid;
  place-items: center;
}
.shirt div {
  width: 40%;
  margin-top: -9%;
}
@media (max-width: 760px) {
  .profile {
    flex-direction: column;
    text-align: center;
    padding: 24px 18px;
    gap: 14px;
  }
  .content {
    display: flex;
    flex-direction: column;
    align-items: stretch;
  }
  .music,
  .shows {
    display: contents;
  }
  .merch {
    order: 1;
  }
  .poster {
    max-width: 98px;
  }
  .shirt {
    max-width: 132px;
  }
}
</style>
