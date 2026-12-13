export interface Identity { accent: string; opening?: string | null; energy: number }
export interface Design {
  featured: string | null;
  palette: 'auto' | 'scarlet' | 'coast' | 'mint' | 'ink';
  font: 'auto' | 'serif' | 'display' | 'mono';
  layout: 'music' | 'tour' | 'bio';
  popup: boolean;
  shop: string | null;
}
export interface ArtistSite {
  design: Design;
  profile: { name: string; bio: string | null };
  releases: { title: string; type: string; url: string; identity: Identity | null }[];
  events: { title: string; date: string; city: string; venue: string; url: string }[];
}
export const defaults: Design = { featured:null, palette:'auto', font:'auto', layout:'music', popup:true, shop:null };
export const colors = { scarlet:'#ff3535', coast:'#8dcaff', mint:'#8cebc0', ink:'#ededee' };
export function mainRelease(list: {url:string}[], pinned: string | null) {
  return Math.max(0,list.findIndex(r => r.url === pinned));
}
export function theme(identity?: Identity | null, design = defaults) {
  const signal = design.palette !== 'auto' ? colors[design.palette]
    : identity && /^#[0-9a-f]{6}$/i.test(identity.accent) ? identity.accent : colors.coast;
  const channels = [1,3,5].map(i => parseInt(signal.slice(i,i+2),16) / 255);
  const [r,g,b] = channels.map(v => v <= .04045 ? v/12.92 : ((v+.055)/1.055)**2.4);
  const lum = .2126*r+.7152*g+.0722*b;
  const font = design.font !== 'auto' ? design.font : (identity?.energy ?? 50) < 24 ? 'serif' : 'display';
  return {
    '--signal':signal, '--on-signal':lum > .179 ? '#000000' : '#ffffff',
    '--paper':'#090909', '--ink':'#fafafa',
    '--display': { display:'"Manrope Variable",sans-serif', serif:'Georgia,serif', mono:'ui-monospace,monospace' }[font],
    '--weight':font === 'serif' ? '500' : '850', '--slant':font === 'serif' ? 'italic' : 'normal',
    '--highlight':lum > .22 ? signal : `color-mix(in srgb, ${signal} 48%, white)`
  };
}
export function storeLink(url?:string | null) {
  return url && /^https:\/\/[a-z0-9][a-z0-9-]{0,62}\.(?:bandcamp\.com\/merch|myshopify\.com\/(?:products|collections)\/[a-z0-9-]+|bigcartel\.com\/product\/[a-z0-9-]+)\/?$/.test(url) ? url : null;
}
const fold = (text:string) => text.normalize('NFD').replace(/\p{M}/gu,'').toLowerCase().trim();
export function searchShows<T extends {city:string;title:string;venue:string}>(shows:T[], query:string) {
  const q = fold(query);
  return shows.filter(e => fold([e.city,e.venue,e.title].join(' ')).includes(q));
}
