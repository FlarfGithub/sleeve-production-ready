import type { CoverDocument } from "./coverDesign";
import type { Distribution, DistributionTerms } from "./distribution";
export const formats = {
  single: { name: "Single", min: 1, max: 1 },
  ep: { name: "EP", min: 2, max: 6 },
  album: { name: "Album", min: 2, max: 50 },
} as const;
export type ReleaseType = keyof typeof formats;
export type Details = { title: string; artist: string; release_date: string | null; release_type: ReleaseType };
export type Summary = Details & { id: number; status: "draft" | "ready" };
export type TrackFields = {
  title: string; primary_artist: string; featuring: string; credits: string;
  explicit: boolean; language: string; territories: string; isrc: string;
};
export type Track = {
  catalog?: Partial<{ [K in Exclude<keyof TrackFields, "title">]: TrackFields[K] | null }>;
  id: number; position: number; title: string; duration_ms: number;
  master_status?: "off" | "queued" | "running" | "completed" | "failed";
  use_master?: boolean;
  master_metrics?: { input_lufs: number; output_lufs: number; output_true_peak_db: number } | null;
};
export type Album = Summary & {
  tracks: Track[];
  has_cover: boolean;
  cover_design?: CoverDocument | null;
  issues: Record<string, string>;
  duration_ms: number;
  distribution: Distribution;
  terms?: DistributionTerms | null;
};
type DetailsSnapshot = Omit<Details, "release_type"> & Partial<Pick<Details, "release_type">>;

// A pending date or format edit can resolve (or introduce) a checklist item.
export function uploadIssues(album: Pick<Album, "issues" | "tracks">, form: Details, includeDesign = false) {
  const issues = { ...album.issues };
  if (includeDesign) delete issues.cover;
  delete issues.release_date;
  delete issues.single_track;
  delete issues.tracks;
  if (!form.release_date) issues.release_date = "Choose a release date.";
  if (album.tracks.length < formats[form.release_type].min) {
    if (form.release_type === "single") issues.single_track = "Add one track.";
    else issues.tracks = "Add at least two tracks.";
  }
  return issues;
}

export function detailsChanged(form: DetailsSnapshot, saved: DetailsSnapshot) {
  return (
    form.title !== saved.title ||
    form.artist !== saved.artist ||
    (form.release_type ?? "album") !== (saved.release_type ?? "album") ||
    (form.release_date || null) !== (saved.release_date || null)
  );
}

export function nextTrack(tracks: Track[], currentId: number) {
  const index = tracks.findIndex((track) => track.id === currentId);
  return index === -1 ? undefined : tracks[index + 1];
}

// Each request commits independently. Stop on failure so track order stays predictable.
export async function uploadFiles(
  files: File[],
  save: (file: File, index: number) => Promise<void>,
) {
  for (const [index, file] of files.entries()) {
    try {
      await save(file, index);
    } catch (error) {
      const reason = error instanceof Error ? error.message : "Upload failed.";
      const progress =
        files.length > 1
          ? ` ${index} of ${files.length} saved; ${files.length - index - 1} skipped.`
          : "";
      throw new Error(`${file.name}: ${reason}${progress}`, { cause: error });
    }
  }
}

function uploadId() {
  // randomUUID is restricted to secure contexts; getRandomValues also works on LAN HTTP.
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
}

export function uploadBatch(files: File[], autoMaster = false) {
  const pending = files.map(file => ({ file, id: uploadId(), autoMaster }));
  return {
    pending,
    async run(save: (item: (typeof pending)[number]) => Promise<void>) {
      while (pending.length) {
        await save(pending[0]);
        pending.shift();
      }
    },
  };
}

export function dropOrder(ids: number[], source: number, target: number) {
  const from = ids.indexOf(source);
  const to = ids.indexOf(target);
  return from < 0 || to < 0 || from === to ? null : moveTrack(ids, from, to);
}

export function moveTrack(ids: number[], from: number, to: number) {
  const result = ids.slice();
  if (from >= 0 && to >= 0 && from < ids.length && to < ids.length) {
    result.splice(to, 0, ...result.splice(from, 1));
  }
  return result;
}
export function clock(ms: number) {
  const seconds = Math.floor(ms / 1000);
  const pad = (v: number) => String(v).padStart(2, "0");
  const minutes = Math.floor(seconds / 60);
  return (
    (minutes < 60 ? minutes : `${Math.floor(minutes / 60)}:${pad(minutes % 60)}`) +
    ":" +
    pad(seconds % 60)
  );
}
export function fileTitle(name: string) {
  return (
    name
      .replace(/\.[^.]+$/, "")
      .trim()
      .slice(0, 160) || "Untitled"
  );
}
