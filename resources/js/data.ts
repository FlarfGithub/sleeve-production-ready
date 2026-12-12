import type fixture from "../../contracts/demo.json";
export type State = Omit<typeof fixture, "demands" | "aiVideos"> & {
  demands: Record<string, number>;
  aiVideos?: Array<{
    slot: string;
    url: string;
    adUrl: string | null;
    provider: "fal";
    model: string;
    requestId: string;
    generatedAt: string;
  }>;
};
export type Action =
  | { path: "publish" }
  | { path: "reservations"; tierId: number; sourceVideoId?: number }
  | { path: "demands"; city: string; email: string };
export type Store = {
  load: () => Promise<State>;
  send: (action: Action) => Promise<State>;
};

export function mock(initial: State): Store {
  const state = structuredClone(initial);
  const requests = new Set<string>();
  return {
    async load() {
      return structuredClone(state);
    },
    async send(action) {
      if (action.path === "publish") state.published = true;
      if (action.path === "demands") {
        const city = action.city
          .trim()
          .toLowerCase()
          .replace(/(^|[ -])\p{L}/gu, (s) => s.toUpperCase());
        const key = city + "|" + action.email.trim().toLowerCase();
        if (!city) throw Error("Introdu un oraș.");
        if (!requests.has(key)) {
          requests.add(key);
          state.demands[city] = (state.demands[city] ?? 0) + 1;
        }
      }
      if (action.path === "reservations") {
        const tier = state.tiers.find((t) => t.id === action.tierId);
        if (!tier || tier.sold >= tier.capacity)
          throw Error("Categoria este epuizată.");
        tier.sold++;
        const e = state.event;
        e.funded += tier.price;
        e.fees = Math.round((e.fees + tier.price * 0.05) * 100) / 100;
        if (Math.round((e.funded - e.fees) * 100) >= e.target * 100)
          e.status = "confirmed";
      }
      return structuredClone(state);
    },
  };
}
async function request(action?: Action): Promise<State> {
  const { path, ...body } = action ?? { path: "" };
  const response = await fetch("/api/demo" + (path ? "/" + path : ""), {
    headers: { Accept: "application/json", "Content-Type": "application/json" },
    method: path ? "POST" : "GET",
    body: path ? JSON.stringify(body) : undefined,
  });
  if (!response.headers.get("Content-Type")?.includes("application/json"))
    throw Error("API indisponibil.");
  const data = await response.json();
  if (!response.ok) throw Error(data.message);
  return data;
}
export const api: Store = { load: () => request(), send: request };
