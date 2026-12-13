import type { DistributionTerms } from './distribution';

export type Statement = {
  terms: DistributionTerms;
  minimum: number;
  catalog: { id: number; title: string; platforms: string[]; reported: string[] }[];
  platforms: Record<string, string>;
  balance: { gross: number; fees: number; available: number; revision: number };
  lines: {
    id: number; month: string; title: string; platform: string; plan: string;
    commission_bps: number; gross_cents: number; fee_cents: number; payout_id: number | null;
  }[];
  payouts: { id: number; amount_cents: number; created_at: string }[];
};

export function euroCents(input: string, allowZero = false): number | null {
  const match = /^(\d{1,7})(?:[.,](\d{1,2}))?$/.exec(input.trim());
  if (!match) return null;
  const cents = Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
  return cents >= (allowZero ? 0 : 1) && cents <= 100_000_000 ? cents : null;
}

export function royaltySplit(gross: number, rateBps: number) {
  const fee = Math.floor((gross * rateBps + 5000) / 10000);
  return { fee, artist: gross - fee };
}
