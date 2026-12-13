export type Mix = Record<'simple' | 'design' | 'ideas' | 'insert', number>;
export type Plan = { name: string; price: number; credits: number; sample: Mix; releases: number; commissionBps: number };
export type Catalog = { plans: Plan[]; costs: Mix };
export type Subscription = {
  plan: string;
  revision: number;
  resets: string;
  limit: number;
  used: number;
  remaining: number;
  liveMode: boolean;
  liveUsed: number;
  liveLimit: number;
};
export type PlanChange = { id: number; plan: string; price: number; date: string };
export type SubscriptionHistory = {
  changes: PlanChange[];
  usage: { month: string; used: number; liveUsed: number }[];
};

export const emptyMix = (): Mix => ({ simple: 0, design: 0, ideas: 0, insert: 0 });

export function previewUsage(catalog: Catalog, account: Pick<Subscription, 'used' | 'limit'>, mix: Mix) {
  const added = estimate(catalog, mix).credits;
  const total = account.used + added;
  return {
    added,
    remaining: Math.max(0, account.limit - total),
    shortfall: Math.max(0, total - account.limit),
    plan: catalog.plans.find(plan => plan.credits >= total),
  };
}

export function estimate(catalog: Catalog, mix: Mix) {
  const keys = Object.keys(catalog.costs) as (keyof Mix)[];
  const credits = keys.reduce((total, key) => total + mix[key] * catalog.costs[key], 0);
  return { credits, plan: catalog.plans.find(plan => plan.credits >= credits) };
}

export function example(plan: Plan, costs: Mix) {
  const extra = plan.sample.insert ? 'insert' : 'ideas';
  const covers = plan.sample.design * 2;
  const count = plan.sample[extra] * 2;
  return { covers, extra, count, left: plan.credits - covers * costs.design - count * costs[extra] } as const;
}
