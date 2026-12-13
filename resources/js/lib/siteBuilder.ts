import type { ArtistSite } from './artist.ts';

export type Kind = 'hero' | 'music' | 'events' | 'bio' | 'merch' | 'city' | 'cta';
export type Block = { kind: Kind; order: number; text?: string | null; color?: string | null; hidden?: boolean; locked?: boolean };
export type Product = { id: number; image: string; kind: string; title: string; price: number; pickup: boolean; ppi: number | null };
export type SiteLayout = {
  template: 'stage' | 'vinyl' | 'minimal';
  font: 'display' | 'serif' | 'mono';
  action: 'listen' | 'watch' | 'events' | 'merch';
  accent: string; featured: string | null; catalog: string[]; banner: string | null; expires: string | null;
  promotionBase?: string; baseAccent: string; baseFont: 'display' | 'serif' | 'mono'; themeFrom?: string | null;
  sponsor: string | null; bannerDuration?: number; themeLocked: boolean; popup: boolean;
};
export type Policy = {
  preset: 'manual' | 'shop' | 'banner' | 'catalog' | 'full' | 'custom';
  shop: boolean; banner: boolean; promote: boolean; theme: boolean; catalog: boolean; automatic: boolean;
  shirt: boolean; poster: boolean; shirtPrice: number; posterPrice: number; garment: 'black' | 'white';
  placement: 'chest' | 'center'; pickup: boolean; bannerDays: number; repeatSponsor: boolean; influence: number;
};
export type Draft = { blocks: Block[]; layout: SiteLayout & { products: number[] }; policy: Policy };
export type AssistantSuggestion = {
  copy: { kind: Extract<Kind, 'hero' | 'bio' | 'cta'>; text: string }[];
  template: SiteLayout['template']; accent: string; font: SiteLayout['font']; action: SiteLayout['action']; rationale: string;
};
export type Builder = Draft & {
  page: ArtistSite; url: string | null; version: number; published: number | null; scheduled: string | null;
  history: { version: number; status: string; date: string; release: boolean; issue: 'banner'|'release'|'merch'|null }[];
  updates: {id:number;title:string;status:'queued'|'scheduled'|'failed'|'published'|'draft'|'partial'|'withdrawn'|'skipped';issue:string|null;version:number|null}[];
  promotions: {title:string; slot:'banner'|'hero'|'popup'; clicks:number; reservations:number}[];
  cities: {city: string; votes: number}[]; products: Product[]; gemini: boolean;
};

export function applyAssistantSuggestion(draft: Draft, suggestion: AssistantSuggestion): Draft {
  const copy = new Map(suggestion.copy.map(item => [item.kind, item.text]));
  const cta = draft.blocks.find(block => block.kind === 'cta');
  const { template, accent, font } = suggestion;
  const accentChanged = accent !== draft.layout.accent;
  const fontChanged = font !== draft.layout.font;

  return {
    ...draft,
    blocks: draft.blocks.map(block => {
      const text = copy.get(block.kind as Extract<Kind, 'hero' | 'bio' | 'cta'>);
      return text !== undefined && !block.locked && !block.hidden ? { ...block, text } : block;
    }),
    layout: {
      ...draft.layout,
      action: cta && !cta.hidden && !cta.locked ? suggestion.action : draft.layout.action,
      ...(draft.layout.themeLocked ? {} : {
        template, accent, font,
        ...(accentChanged ? { baseAccent: accent } : {}),
        ...(fontChanged ? { baseFont: font } : {}),
        ...(accentChanged || fontChanged ? { themeFrom: null } : {}),
      }),
    },
  };
}

export function moveBlock(blocks: Block[], from: number, to: number) {
  if (from < 0 || to < 0 || to >= blocks.length || from >= blocks.length || from === to) return;
  const [block] = blocks.splice(from, 1);
  blocks.splice(to, 0, block);
  blocks.forEach((item, index) => item.order = index);
}

export function arrange(blocks: Block[], input: string) {
  const text = input.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase().trim().replace(/[.!]$/, '')
    .replace(/the next show|concertul|concertele|shows|concerts?/g,'events').replace(/muzica/g,'music');
  const move = /^(?:put|move|pune|muta) (\w+) (before|after|above|inainte de|deasupra|dupa) (\w+)$/.exec(text);
  const change = /^(hide|show|ascunde|arata) (\w+)$/.exec(text);
  if (change) {
    const item = blocks.find(b => b.kind === change[2]);
    if (!item) return false;
    item.hidden = ['hide','ascunde'].includes(change[1]);
    return true;
  }
  if (!move) return false;
  const from = blocks.findIndex(b => b.kind === move[1]);
  const target = blocks.findIndex(b => b.kind === move[3]);
  if (from < 0 || target < 0 || from === target) return false;
  moveBlock(blocks, from, target - Number(from < target) + Number(['after','dupa'].includes(move[2])));
  return true;
}
