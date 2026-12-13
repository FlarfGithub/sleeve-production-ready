import type { StudioDraft } from './jackpotStudio';

export type PairMode = 'cover' | 'assisted' | 'video';
export type PairOption = { mode: PairMode; estimate: number; credits: number; speech:boolean; speechMills:number; available: boolean };
export type PairConsent = {
  mode: PairMode; language: string; estimate: number; consent: true; transcribe:boolean; videos: number[]; intro?: number; direction?: string;
};
export function coverConsent(language:string):PairConsent {
  return {mode:'cover',consent:true,language,estimate:0,transcribe:false,videos:[]};
}

export type PairStatus = {
  modes: PairOption[];
  history?: {id:number;mode:PairMode}[];
  approved?: {master:number;cover:number}|null;
  pair: null | {
    id: number; mode: PairMode; state: string; revision: number; progress: Partial<Record<'A' | 'B', number>>;
    animation?: string; draft?: Omit<StudioDraft,'variant'>; reason?: string; prompt?:string; sync?:string; transcription?:'review'|'unavailable'; sources?: Record<string, string>;
  };
};
export const pairNames = {cover:'Animated cover', assisted:'AI Montage · Gemini', video:'Music Video · Gemini'};

export function pairName(mode:PairMode,ro:boolean) {
  return mode==='cover'&&ro?'Copertă animată':pairNames[mode];
}

export function sourceName(role:string,ro:boolean){
  const labels:Record<string,string>={
    cover:ro?'Copertă':'Artwork',master:'Master',mastered:ro?'Master aprobat':'Approved master',
    music_video:ro?'Videoclip':'Music video',phone_clip:ro?'Filmarea de telefon':'Phone footage',
    bts:ro?'Din culise':'Behind the scenes',ai_insert:'AI',
    voice_note:ro?'Notă vocală':'Voice note',early_demo:ro?'Demo inițial':'Early demo',stem:'Stem',instrumental:'Instrumental',
  };
  return labels[role]??role;
}
