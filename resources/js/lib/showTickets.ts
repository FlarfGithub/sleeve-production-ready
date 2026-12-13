export type Tier = {
  id: number; name: string; section?: string; price_minor: number; fee_cents: number;
  available: number; max_per_order: number; pickup?: string; includes: string[]; perk?: string
  sale_starts_at?: string; sale_ends_at?: string; on_sale: boolean
}
export type ConcertShow = {
  title: string; city: string; venue: string; date: string; timezone: string; currency: string; artwork: string;
  funding?: string; deadline?: string; funding_ends_at?: string; closed: boolean; progress: number; tiers: Tier[]
}
export type OwnShow = Omit<ConcertShow,'tiers'> & {
  id: number; url: string|null; kind: string; fixed_costs_cents: number; crew_cents: number; raised_cents: number;
  totals: {gross:number; fees:number; processing:number; perks:number};
  break_even: {remaining_cents:number; viable:boolean};
  tiers: (Tier & {sold:number; capacity:number; contribution_cents:number; processing_cents:number; perk_cost_cents:number})[]
  perks: {name:string; capacity:number; used:number}[]
}
export function money(minor:number, currency='RON', locale='ro') {
  return new Intl.NumberFormat(locale,{style:'currency',currency,currencyDisplay:'code',minimumFractionDigits:minor%100?2:0}).format(minor/100)
}
export function localTime(utc:string, timeZone:string, locale:string) {
  return new Date(utc.replace(' ','T')+'Z').toLocaleString(locale,{timeZone, dateStyle:'medium', timeStyle:'short'})
}
export const minor = (value:number) => Math.round((Number(value)||0)*100)
export const ticketFee = (price:number) => price ? Math.min(500, Math.floor((price+10)/20)+30) : 0
export function contribution(t:{price:number;processing:number;perk_cost:number}){
  const price=minor(t.price)
  return price-ticketFee(price)-minor(t.processing)-minor(t.perk_cost)
}
