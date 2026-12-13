<script setup lang="ts">
import { tr } from "@/lib/i18n";
import LanguagePicker from "@/components/LanguagePicker.vue";
import ThemeToggle from "@/components/ThemeToggle.vue";
import { demoError, euro } from "@/lib/demoCopy";
import { amounts } from "@/lib/tickets";
import {
  ref,
  computed,
  onMounted,
  onUnmounted,
  toRaw,
  defineAsyncComponent,
  h,
  watch,
} from "vue";
import {
  Disc3,
  Clapperboard,
  ArrowUpRight,
  ArrowLeft,
  Bell,
  Menu,
  Ticket,
  Users,
  AudioLines,
  X,
  CircleAlert,
} from "@lucide/vue";
import { toast } from "vue-sonner";
import { api, mock, type State, type Action } from "./data";
import { provideRelease } from "@/lib/release";
import { Button } from "@/components/ui/button";
import { Toaster } from "@/components/ui/sonner";
import { TooltipProvider } from "@/components/ui/tooltip";
import {
  Sheet,
  SheetContent,
  SheetClose,
  SheetTitle,
  SheetDescription,
  SheetTrigger,
} from "@/components/ui/sheet";
import {
  DropdownMenu,
  DropdownMenuTrigger,
  DropdownMenuContent,
  DropdownMenuLabel,
  DropdownMenuItem,
} from "@/components/ui/dropdown-menu";
import AccountMenu from "@/components/auth/AccountMenu.vue";
import Navigation from "@/components/Navigation.vue";
import PageSkeleton from "@/components/PageSkeleton.vue";
import Checkout from "@/components/Checkout.vue";
import Overview from "./screens/Overview.vue";
import "./style.css";

const props = defineProps<{ initial: State; offline?: boolean }>();
const store = props.offline ? mock(toRaw(props.initial)) : api;
const state = ref(props.initial);
const draft = provideRelease(props.initial);
const pages = computed(() => [
  tr('Overview', 'Prezentare', 'Resumen', 'Vue d’ensemble'),
  "Release Studio",
  "Jackpot AI",
  "Artist Hub",
  "Sleeve Tickets",
  tr('Artist page', 'Pagina artistei', 'Página del artista', 'Page de l’artiste'),
]);
const routes = ["overview", "studio", "jackpot", "hub", "tickets", "artist"];
const readPage = () => Math.max(0, routes.indexOf(location.hash.slice(1))) - 1;
const page = ref(readPage());
const views = [
  () => import("./screens/Studio.vue"),
  () => import("./screens/Jackpot.vue"),
  () => import("./screens/Hub.vue"),
  () => import("./screens/Tickets.vue"),
].map((loader, i) =>
  defineAsyncComponent<import("vue").Component>({
    loader,
    delay: 0,
    loadingComponent: () => h(PageSkeleton, { page: i }),
    errorComponent: () =>
      h("div", { role: "alert", class: "problem" }, [
        tr('Page failed to load. ', 'Pagina nu s-a încărcat. ', 'No se pudo cargar la página. ', 'Impossible de charger la page. '),
        h("button", { onClick: () => location.reload() }, tr('Reload', 'Reîncarcă', 'Recargar', 'Recharger')),
      ]),
  }),
);
const isPublic = computed(() => page.value === 4);
const menu = ref(false),
  seen = ref(false);
const source = ref<number>(),
  error = ref(false),
  busy = ref(false);
const tierId = ref<number>(),
  confirmed = ref(false);
const tier = computed(() =>
  state.value.tiers.find((t) => t.id === tierId.value),
);
const demandCount = computed(() =>
  Object.values(state.value.demands).reduce((a, b) => a + b, 0),
);
watch([page, pages], () => (document.title = pages.value[page.value + 1] + " · Sleeve"), {
  immediate: true,
});
function navigate() {
  menu.value = false;
  tierId.value = undefined;
  page.value = readPage();
  if (page.value < 2) source.value = undefined;
  window.scrollTo(0, 0);
}
function go(index: number, id?: number) {
  if (id !== undefined) source.value = id;
  const hash = "#" + routes[index + 1];
  if (location.hash !== hash) history.pushState(null, "", hash);
  navigate();
}
function checkout(id: number) {
  confirmed.value = false;
  tierId.value = id;
}
let version = 0,
  timer: number;
async function refresh() {
  const ticket = ++version;
  try {
    const data = await store.load();
    if (ticket === version) {
      state.value = data;
      error.value = false;
    }
  } catch {
    if (ticket === version) error.value = true;
  }
}
onMounted(() => {
  window.addEventListener("hashchange", navigate);
  if (!props.offline) {
    timer = window.setInterval(() => {
      if (
        !busy.value &&
        !document.hidden &&
        (page.value >= 2 || page.value === -1 || error.value)
      )
        refresh();
    }, 3000);
  }
});
onUnmounted(() => {
  clearInterval(timer);
  window.removeEventListener("hashchange", navigate);
});
async function send(action: Action) {
  if (busy.value) return;
  version++;
  busy.value = true;
  error.value = false;
  try {
    state.value = await store.send(action);
    seen.value = false;
    if (action.path === "publish") {
      const count = draft.destinations.length;
      const destinations = count > 2
        ? tr(`${count} platforms`, `${count} platforme`, `${count} plataformas`, `${count} plateformes`)
        : draft.destinations.join(", ");
      toast.success(tr('Release published in the demo.', 'Lansare publicată în demo.', 'Lanzamiento publicado en la demo.', 'Sortie publiée dans la démo.'), {
        description: tr(
          `Simulated delivery to: ${destinations}. Nothing was sent.`,
          `Trimis în simulare: ${destinations}. Nicio trimitere reală.`,
          `Envío simulado a: ${destinations}. No se ha enviado nada.`,
          `Envoi simulé vers : ${destinations}. Rien n’a été envoyé.`,
        ),
        action: {
          label: tr('Details', 'Detalii', 'Detalles', 'Détails'),
          onClick: () => {
            draft.step = "distribution";
            go(0);
          },
        },
      });
      go(1);
    }
    if (action.path === "reservations") {
      confirmed.value = true;
      toast.success(tr('Reservation recorded.', 'Rezervare înregistrată.', 'Reserva registrada.', 'Réservation enregistrée.'));
    }
    if (action.path === "demands")
      toast.success(tr('Request recorded.', 'Cerere înregistrată.', 'Solicitud registrada.', 'Demande enregistrée.'), {
        description: tr(
          'Each email address counts once per city.',
          'Fiecare adresă este numărată o singură dată pe oraș.',
          'Cada correo cuenta una sola vez por ciudad.',
          'Chaque adresse e-mail compte une seule fois par ville.',
        ),
      });
  } catch (e) {
    toast.error(demoError(e));
    if (!props.offline) void refresh();
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <TooltipProvider :delay-duration="200">
    <div class="shell">
      <aside v-if="!isPublic" class="sidebar">
        <Navigation
          :page="page"
          :artist="state.artist"
          :offline="offline"
          @go="go"
        />
      </aside>
      <div :class="{ 'main-shell': !isPublic }">
        <main class="wrap" :class="{ public: isPublic }">
          <header class="heading" v-if="!isPublic">
            <div class="inline-label">
              <Sheet v-model:open="menu">
                <SheetTrigger as-child
                  ><Button
                    variant="ghost"
                    size="icon"
                    class="mobile-menu -ml-2"
                    :aria-label="tr('Menu', 'Meniu', 'Menú', 'Menu')"
                    ><Menu class="size-6" /></Button
                ></SheetTrigger>
                <SheetContent
                  side="left"
                  class="max-w-72 bg-navy text-white border-none overflow-auto gap-0 [&>button:last-child]:hidden"
                >
                  <!-- The shared sheet has no option to localize its built-in close button. -->
                  <SheetClose
                    class="absolute top-4 right-4 p-1"
                    :aria-label="tr('Close menu', 'Închide meniul', 'Cerrar menú', 'Fermer le menu')"
                  ><X class="size-4" /></SheetClose>
                  <SheetTitle class="sr-only">{{ tr('Sleeve menu', 'Meniu Sleeve', 'Menú de Sleeve', 'Menu Sleeve') }}</SheetTitle
                  ><SheetDescription class="sr-only"
                    >{{ tr('Navigate between modules', 'Navigare între module', 'Navegar entre módulos', 'Navigation entre les modules') }}</SheetDescription
                  >
                  <Navigation
                    :page="page"
                    :artist="state.artist"
                    :offline="offline"
                    @go="go"
                  />
                </SheetContent>
              </Sheet>
              <h1 :key="page" aria-live="polite">
                {{ pages[page + 1]
                }}<span v-if="page === -1" class="heading-dot">.</span>
              </h1>
            </div>
            <div class="inline-label">
              <LanguagePicker />
              <ThemeToggle />
              <AccountMenu v-if="!offline" />
              <DropdownMenu
                @update:open="
                  (open) => {
                    if (open) seen = true;
                  }
                "
              >
                <DropdownMenuTrigger as-child
                  ><Button
                    :aria-label="tr('Notifications', 'Notificări', 'Notificaciones', 'Notifications')"
                    variant="outline"
                    size="icon-lg"
                    class="bell"
                    ><Bell class="size-[19px]" /><i v-if="!seen"></i></Button
                ></DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="max-w-[90vw] p-2">
                  <DropdownMenuLabel>{{ tr('Recent activity', 'Activitate recentă', 'Actividad reciente', 'Activité récente') }}</DropdownMenuLabel>
                  <DropdownMenuItem
                    @select="seen = true"
                  ><CircleAlert />{{
                    tr(
                      'Password reset and email verification are unavailable on the current Laravel Cloud plan.',
                      'Resetarea parolei și verificarea emailului nu sunt disponibile în planul actual Laravel Cloud.',
                      'El restablecimiento de contraseña y la verificación por correo no están disponibles en el plan actual de Laravel Cloud.',
                      'La réinitialisation du mot de passe et la vérification e-mail ne sont pas disponibles avec le plan Laravel Cloud actuel.',
                    )
                  }}</DropdownMenuItem>
                  <DropdownMenuItem @select="go(0)"
                    ><AudioLines />{{ draft.title }} ·
                    {{
                      state.published ? tr(
                        'Published in demo',
                        'Publicat în demo',
                        'Publicado en la demo',
                        'Publié en démo',
                      ) : tr('Draft', 'Ciornă', 'Borrador', 'Brouillon')
                    }}</DropdownMenuItem
                  >
                  <DropdownMenuItem @select="go(3)"
                    ><Users />{{ demandCount === 1 ? tr(
                      '1 concert request',
                      'O cerere de concert',
                      '1 solicitud de concierto',
                      '1 demande de concert',
                    ) : tr(`${demandCount} concert requests`, `${demandCount} cereri de concert`, `${demandCount} solicitudes de conciertos`, `${demandCount} demandes de concert`) }}</DropdownMenuItem
                  >
                  <DropdownMenuItem @select="go(3)"
                    ><Ticket />{{ state.event.venue }} ·
                    {{ euro(amounts(state.event).net) }} {{ tr('net of', 'net din', 'net de', 'net sur') }} {{ euro(state.event.target) }}</DropdownMenuItem
                  >
                </DropdownMenuContent>
              </DropdownMenu>
              <Button
                size="lg"
                class="public-button"
                :aria-label="pages[5]"
                @click="go(4)"
                ><span>{{ pages[5] }}</span><ArrowUpRight class="size-[18px]"
              /></Button>
            </div>
          </header>
          <div class="between flex-wrap py-5" v-else>
            <Button size="sm" variant="ghost" @click="go(2)"
              ><ArrowLeft /> Artist Hub</Button
            >
            <span class="hint">{{ tr('Public page · Demo', 'Pagină publică · Demo', 'Página pública · Demo', 'Page publique · Démo') }}</span>
            <LanguagePicker />
          </div>
          <div role="alert" v-if="error" class="problem between mb-5">
            {{ tr(
              'API connection failed. Check the Laravel server.',
              'Conexiunea cu API-ul a eșuat. Verifică serverul Laravel.',
              'Error de conexión con la API. Comprueba el servidor Laravel.',
              'Échec de la connexion à l’API. Vérifiez le serveur Laravel.',
            ) }}<button :aria-label="tr('Close', 'Închide', 'Cerrar', 'Fermer')" @click="error = false"><X /></button>
          </div>
          <nav
            v-if="!offline && (page === 0 || page === -1)"
            class="engine-links"
            :aria-label="tr('Media editors', 'Editoare media', 'Editores multimedia', 'Éditeurs multimédias')"
          >
            <a href="/album-demo"><Disc3 :size="18" /> {{ tr('Album editor', 'Editor album', 'Editor de álbumes', 'Éditeur d’album') }}</a>
            <a href="/jackpot-demo"
              ><Clapperboard :size="18" /> {{ tr('A/B video export', 'Export video A/B', 'Exportar vídeo A/B', 'Export vidéo A/B') }}</a
            >
          </nav>
          <KeepAlive>
            <Overview
              key="overview"
              v-if="page === -1"
              :data="state"
              @go="go"
            />
            <component
              v-else
              :key="page"
              :is="views[isPublic ? 2 : page]"
              :data="state"
              :busy="busy"
              :public-view="isPublic"
              @go="go"
              @send="send"
              @checkout="checkout"
            />
          </KeepAlive>
        </main>
      </div>
    </div>
    <Checkout
      v-if="tier"
      :tier="tier"
      :event="state.event"
      :busy="busy"
      :confirmed="confirmed"
      :public-view="isPublic"
      @close="tierId = undefined"
      @tickets="go(3)"
      @confirm="
        send({ path: 'reservations', tierId: tier!.id, sourceVideoId: source })
      "
    />
    <Toaster
      position="bottom-center"
      close-button
      :container-aria-label="tr('Notifications', 'Notificări', 'Notificaciones', 'Notifications')"
      :toast-options="{ closeButtonAriaLabel: tr('Dismiss notification', 'Închide notificarea', 'Cerrar notificación', 'Fermer la notification') }"
    />
  </TooltipProvider>
</template>
<style scoped>
.bell {
  position: relative;
  background: var(--card);
  box-shadow: none;
}
.bell i {
  position: absolute;
  background: var(--chart-1);
  width: 9px;
  height: 9px;
  border: 1.5px solid white;
  right: 9px;
  top: 8px;
  border-radius: 50%;
}
.public {
  max-width: 1170px;
}
@media (min-width: 961px) {
  .mobile-menu {
    display: none;
  }
}
@media (max-width: 620px) {
  h1 {
    font-size: 1.375rem;
  }
  .heading {
    gap: 6px;
  }
  .public-button span {
    display: none;
  }
  .public-button {
    width: 38px;
    height: 38px;
    padding: 0;
  }
  .inline-label {
    gap: 6px;
  }
}
@media (max-width: 520px) {
  .heading {
    flex-wrap: wrap;
    padding-block: 12px;
  }
  .heading > :last-child {
    margin-left: auto;
  }
}
</style>
