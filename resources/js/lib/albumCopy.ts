import { tr } from './i18n.ts';
import type { Track } from './album';

export function albumIssue(key: string, fallback: string, tracks: Pick<Track, 'id' | 'position'>[]) {
  switch (key) {
    case 'release_date':
      return tr('Choose a release date.', 'Alege data lansării.', 'Elige la fecha de lanzamiento.', 'Choisissez une date de sortie.');
    case 'cover':
      return tr('Add a square cover.', 'Adaugă o copertă pătrată.', 'Añade una portada cuadrada.', 'Ajoutez une pochette carrée.');
    case 'tracks':
      return tr('Add at least two tracks.', 'Adaugă cel puțin două piese.', 'Añade al menos dos pistas.', 'Ajoutez au moins deux pistes.');
    case 'single_track':
      return tr('Add one track for this single.', 'Adaugă o piesă pentru acest single.', 'Añade una pista para este single.', 'Ajoutez une piste pour ce single.');
    default: {
      const mastering = tracks.find(t => `master.${t.id}` === key);
      if (mastering) return tr(
        `Track ${mastering.position} · Finish mastering or use the original.`,
        `Piesa ${mastering.position} · Finalizează masterizarea sau folosește originalul.`,
        `Pista ${mastering.position} · Completa la masterización o usa el original.`,
        `Piste ${mastering.position} · Terminez le mastering ou utilisez l’original.`,
      );
      const position = tracks.find(t => `tracks.${t.id}` === key)?.position;
      return position === undefined ? fallback : tr(
        `Audio missing for track ${position}.`, `Lipsește fișierul audio al piesei ${position}.`,
        `Falta el audio de la pista ${position}.`, `Le fichier audio de la piste ${position} est manquant.`,
      );
    }
  }
}
