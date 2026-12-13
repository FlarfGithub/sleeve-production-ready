export type DistributionTerms = {
  plan: string; month: string; resets: string; used: number; limit: number;
  commissionBps: number; slot: number | null; allowed: boolean;
};

export type Distribution = {
  mode: 'simulated';
  status: 'draft' | 'queued' | 'needs_correction' | 'distributed';
  distributed_at: string | null;
  revision: number | null;
  platforms: {
    platform: string;
    label: string;
    status: 'draft' | 'queued' | 'review' | 'scheduled' | 'live' | 'needs_correction' | 'distributed';
    revision: number | null;
    correction_note: string | null;
  }[];
};
