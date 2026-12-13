<script setup lang="ts">
import { computed, ref } from 'vue';
import { AudioLines, Check, Download, Film, Image, MessageCircle, Plus, Scissors, Upload } from '@lucide/vue';
import { tr } from '@/lib/i18n';
import { socialIdeas, type Media, type RenderProject, type ReleaseSources, type SocialIdea, type IdeaTarget } from '@/lib/jackpotStudio';
import JackpotMonitor from './JackpotMonitor.vue';
import ActivityPulse from './ActivityPulse.vue';

const props=defineProps<{
  releaseId:number; title:string; assets:Media[]; projects:RenderProject[];
  selection:ReleaseSources; peak:number; status:'loading'|'ready'|'failed'; disabled:boolean;
}>();
const emit=defineEmits<{editVideo:[];open:[SocialIdea,IdeaTarget];play:[];upload:['master'|'cover'];review:[number]}>();
const base='/api/v1/releases/'+props.releaseId;
const monitors=ref<InstanceType<typeof JackpotMonitor>[]>([]);
const latest=computed(()=>props.projects.find(p=>p.variants.some(v=>v.export_url)));
const progress=computed(()=>props.projects.flatMap(p=>p.variants).filter(v=>['queued','running'].includes(v.status)));
const ideas=computed(()=>props.status==='ready'?socialIdeas(props.assets,props.selection,props.title,{
  cta:tr('Listen now','Ascultă acum','Escucha ahora','Écouter'),
  early_demo:tr('First recording','Prima înregistrare','Primera grabación','Premier enregistrement'),
  stem:tr('Isolated track','Pistă izolată','Pista aislada','Piste isolée'),
  instrumental:'Instrumental',master:tr('Final version','Versiunea finală','Versión final','Version finale'),
},props.peak):[]);
const graphicsOnly=computed(()=>ideas.value.every(i=>i.sources.length===2));
const details=computed(()=>({
  cover:[tr('Moving sleeve','Copertă în mișcare','Portada en movimiento','Pochette animée'),
    tr('A slow push in keeps the full artwork visible.','Coperta se apropie lent și rămâne întreagă.','La portada se acerca sin recorte.','La pochette se rapproche sans recadrage.')],
  title:[tr('Title reveal','Titlu animat','Título animado','Titre animé'),
    tr('The title appears over the artwork in the first three seconds.','Titlul apare pe copertă în primele trei secunde.','El título aparece en los tres primeros segundos.','Le titre apparaît pendant les trois premières secondes.')],
  framed:[tr('Framed sleeve','Copertă în ramă','Portada enmarcada','Pochette encadrée'),
    tr('A white frame opens on mint.','Clipul începe cu o ramă albă pe verde mentă.','Marco blanco sobre verde menta.','Un cadre blanc sur fond menthe ouvre le clip.')],
  story:['Music Story',tr('The track opens against a rose backdrop.','Fragmentul muzical începe pe un fundal roz.','La canción empieza sobre fondo rosa.','Le morceau commence sur fond rose.')],
  montage:[tr('Release diary','Jurnal de lansare','Diario del lanzamiento','Journal de sortie'),
    tr('Three-second cuts from your footage lead into the sleeve.','Secvențe de trei secunde din filmările tale duc spre copertă.','Tomas de tres segundos antes de la portada.','Plans de trois secondes avant la pochette.')],
  voice_note:[tr('Behind the song','Povestea piesei','Tras la canción','Histoire du morceau'),
    tr('Your voice opens over the music at reduced volume.','Vocea ta deschide clipul peste muzica dată mai încet.','Tu voz abre con música de fondo.','Ta voix ouvre le clip sur un fond musical.')],
  video:[tr('Music video','Videoclip','Videoclip','Clip musical'),
    tr('The original shot order is preserved. Check sync with the master.','Păstrăm ordinea cadrelor. Verifică sincronul cu masterul.','Se conserva el orden. Revisa la sincronía.','Ordre original conservé. Vérifie la synchronisation.')],
  early_demo:[tr('Demo to master','De la demo la master','De demo a máster','Démo au master'),
    tr('The master takes over at 3s. Check the phrase in Audio.','Masterul intră la 3 s. Verifică fraza în Audio.','El máster entra a los 3 s. Revisa la frase.','Le master arrive à 3 s. Vérifie la phrase.')],
  instrumental:['Instrumental',tr('Three seconds of backing before the full mix.','Trei secunde de instrumental înaintea mixului complet.','Tres segundos de instrumental antes de la mezcla.','Trois secondes d’instrumental avant le mix.')],
  stem:[tr('Isolated track','Pistă izolată','Pista aislada','Piste isolée'),tr('One part opens before the full arrangement.','Auzi întâi o singură pistă, apoi tot aranjamentul.','Una pista antes de la mezcla.','Une seule piste avant le mix.')],
}));
const roles=computed<Record<string,string>>(()=>({
  master:'Master',mastered:'Master',cover:tr('Art','Copertă','Portada','Pochette'),
  phone_clip:tr('Phone','Telefon','Móvil','Mobile'),bts:'BTS',music_video:'Video',
  early_demo:'Demo',voice_note:tr('Voice','Voce','Voz','Voix'),stem:'Stem',instrumental:'Instrumental',
}));
function pause(){for(const monitor of monitors.value)monitor.pause()}
function play(){pause();emit('play')}
function open(idea:SocialIdea,target:IdeaTarget){pause();emit('open',idea,target)}
defineExpose({pause});
</script>

<template>
  <section id="release-ads" aria-labelledby="release-heading">
    <header>
      <div class="identity">
        <small>JACKPOT · {{tr('SOCIAL ADS','RECLAME SOCIAL MEDIA','ANUNCIOS','PUBLICITÉS')}} <template v-if="selection.revision"> · v{{selection.revision}}</template></small>
        <h2 id="release-heading" tabindex="-1">{{title}}</h2>
      </div>
      <div class="tools">
        <button v-if="ideas.length&&assets.some(a=>a.role==='music_video'&&(a.duration_ms??0)>=12000)" :disabled="disabled" @click="pause();emit('editVideo')"><Scissors/>{{tr('Edit music video','Editează videoclipul','Editar videoclip','Monter le clip')}}</button>
        <a href="#release-materials"><Plus/>{{tr('Add footage or audio','Adaugă filmări sau audio','Añadir vídeo o audio','Ajouter vidéo ou audio')}}</a>
        <a href="#release-jackpot" class="primary" @click="pause"><Film/>{{tr('Studio','Studio','Estudio','Studio')}}</a>
      </div>
    </header>
    <ActivityPulse v-if="status==='loading'">{{tr('Checking sources…','Verific sursele…','Verificando fuentes…','Vérification des sources…')}}</ActivityPulse>
    <p v-else-if="status==='failed'||(!ideas.length&&selection.revision)" role="alert">
      {{tr('Approved sources unavailable. Check this release.','Sursele aprobate sunt indisponibile. Verifică lansarea.','Revisa las fuentes aprobadas.','Vérifie les sources approuvées.')}}
    </p>
    <template v-else-if="ideas.length">
      <p class="caption">{{graphicsOnly?tr('Three artwork treatments','Trei variante grafice','Tres diseños','Trois créations graphiques'):tr('Three edits','Trei montaje','Tres montajes','Trois montages')}} · {{tr('Private previews','Previzualizări private','Vistas privadas','Aperçus privés')}} · 9:16 · 15 s</p>
      <div class="reels">
        <article v-for="idea in ideas" :key="idea.kind" :data-kind="idea.kind">
          <JackpotMonitor ref="monitors" compact :key="JSON.stringify(idea.edit)" :edit="idea.edit"
            :variant="idea.variant" :assets="idea.sources" :base="base" :title="title" :beats="[]" :bins="[]" busy="" @start="play"/>
          <div class="body">
            <div class="idea-title"><h3>{{details[idea.kind][0]}}</h3><b>{{idea.edit.sequence.placement}}</b></div>
            <p>{{details[idea.kind][1]}}</p>
            <small>{{idea.sources.map(a=>roles[a.role]+' #'+a.id).join(' · ')}} · {{idea.edit.cue}}s</small>
            <div class="actions">
              <button :disabled="disabled" @click="open(idea,'timeline')"><Scissors/>Timeline</button>
              <button :disabled="disabled" @click="open(idea,'chat')"><MessageCircle/>Chat</button>
              <button :disabled="disabled" class="primary" @click="open(idea,'export')"><Download/>Export</button>
            </div>
          </div>
        </article>
      </div>
    </template>
    <div v-else class="missing">
      <p>{{tr('Three 15s ads need a master and artwork.','Pentru trei reclame de 15 s ai nevoie de master și copertă.','Tres anuncios de 15 s requieren un máster y una portada.','Trois clips de 15 s nécessitent un master et une pochette.')}}</p>
      <button @click="emit('upload','master')"><AudioLines/> Master · ≥ 15 s <Check v-if="selection.master"/><Upload v-else/></button>
      <button @click="emit('upload','cover')"><Image/> {{roles.cover}} · PNG / JPEG <Check v-if="selection.cover"/><Upload v-else/></button>
    </div>
    <div v-if="progress.length" class="progress">
      <ActivityPulse>{{tr('Rendering…','Se randează…','Renderizando…','Rendu…')}}</ActivityPulse>
      <label v-for="v in progress" :key="v.job_id">{{v.variant_id}} <progress max="100" :value="v.progress_percent"/> {{v.progress_percent}}%</label>
    </div>
    <footer v-if="latest">
      <strong>{{tr('Last export','Ultimul export','Última exportación','Dernier export')}} #{{latest.project_id}}</strong>
      <template v-for="v in latest.variants.filter(v=>v.export_url)" :key="v.job_id">
        <a :href="v.export_url!" :download="'jackpot-'+v.job_id+'.mp4'"><Download/> MP4 · {{v.variant_id}}</a>
        <button v-if="v.duration_ms===15000" class="primary" @click="pause();emit('review',v.job_id)">
          {{tr('Review & publish','Verifică și publică','Revisar y publicar','Vérifier et publier')}} · {{v.variant_id}}
        </button>
      </template>
    </footer>
  </section>
</template>

<style scoped>
.progress { display:flex;gap:14px;align-items:center;flex-wrap:wrap;margin-top:14px;font-size:13px }
progress { accent-color:var(--primary);max-width:120px;vertical-align:middle }
article { animation:sleeve-rise .35s var(--sleeve-ease) backwards }
article:nth-child(2) { animation-delay:.06s }
article:nth-child(3) { animation-delay:.12s }
section{grid-column:1/-1;min-width:0;container-type:inline-size;scroll-margin-top:18px;padding-bottom:20px;border-bottom:1px solid var(--border)}
header,.idea-title,footer,.tools,.actions,.missing,a,button{display:flex;align-items:center;gap:8px}
header,.idea-title{justify-content:space-between}
header,.missing,footer,.tools,.actions{flex-wrap:wrap}
.identity{min-width:0;flex:1 1 250px}
h2,h3{margin:0;letter-spacing:0;font-weight:850;overflow-wrap:anywhere;line-height:1.2}
h2{font-size:28px;margin:3px 0}
h3{font-size:16px}
.identity small,b{font-weight:800;color:var(--deep-blue);font-size:11px}
p,small{font-size:13px;color:var(--muted-foreground);line-height:1.5;overflow-wrap:anywhere}
.caption,.missing,footer{margin-top:10px}
.missing p{width:100%;margin-bottom:4px}
button,a{background:var(--ice-blue);color:var(--deep-blue);font-weight:750;font-size:12px;padding:8px 12px;border-radius:7px;cursor:pointer;min-height:38px;justify-content:center}
button:hover,a:hover{box-shadow:inset 0 0 0 1px currentColor}
.primary{background:var(--primary);color:var(--primary-foreground)}
button:disabled{opacity:.5;cursor:default}
svg{width:16px;height:16px;flex:none}
.reels{margin-top:14px;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
article{border-radius:8px;border:1px solid var(--border);background:var(--card);display:flex;flex-direction:column;min-width:0}
.body{padding:14px;display:flex;flex-direction:column;gap:7px;flex:1}
.body small{margin-top:auto;font-size:11px}
.actions{margin-top:5px;gap:5px}
.actions button{padding-inline:6px;gap:5px;flex:1}
footer{font-size:12px}
@container(max-width:884px){.actions button{font-size:11px}.actions svg{display:none}.body{padding:11px}.reels{gap:9px}}
@container(max-width:704px){.reels{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:8px}.reels article{flex:0 0 min(88%,320px);scroll-snap-align:start}.tools a{padding:7px 9px}.actions button{min-height:42px}.actions svg{display:block}}
@container(max-width:310px){.actions svg{display:none}.tools a{font-size:11px}}
</style>
