import type { State } from "../data.ts";

type Concert = State["event"];
export const tierName = (name: string) =>
  name === "General" ? "General Admission" : name;
export const cityList = (demands: State["demands"]) =>
  Object.entries(demands).sort((a, b) => b[1] - a[1]);
export const eventDate = (date: string) =>
  new Date(date + "T12:00:00").toLocaleDateString("ro-RO", {
    dateStyle: "long",
  });
export const euro = (value: number) =>
  value.toLocaleString("ro-RO", { maximumFractionDigits: 2 }) + " €";
export function amounts(event: Concert) {
  const net = Math.round((event.funded - event.fees) * 100) / 100;
  return {
    net,
    balance: Math.round((net - event.target) * 100) / 100,
    percent:
      event.target > 0 ? Math.floor((net / event.target) * 100) : 0,
  };
}
