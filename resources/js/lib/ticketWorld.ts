export type Point = [latitude: number, longitude: number];
export type Concert = {
  title: string; artist: string; venue: string; city: string; date: string;
  proposed?: boolean; currency?: string; from_minor?: number | null; free?: boolean;
  point: Point | null; available: number; url: string;
};
export type Stop = { name: string; point: Point; concerts: Concert[] };

// Waypoints keep exploration available even before the first concert is announced.
const landmarks: Record<string, Point> = {
  București: [44.432, 26.106], London: [51.509, -0.126], Berlin: [52.524, 13.411],
  Paris: [48.853, 2.349], Madrid: [40.417, -3.703], Istanbul: [41.014, 28.95],
  Reykjavík: [64.135, -21.895], Cairo: [30.063, 31.25], Lagos: [6.454, 3.395],
  Nairobi: [-1.283, 36.817], 'Cape Town': [-33.926, 18.423], Mumbai: [19.073, 72.883],
  Tokyo: [35.69, 139.692], Seoul: [37.566, 126.978], Bangkok: [13.754, 100.501],
  Sydney: [-33.868, 151.207], Auckland: [-36.849, 174.763], 'New York': [40.714, -74.006],
  'Los Angeles': [34.052, -118.244], 'Mexico City': [19.428, -99.128],
  'Buenos Aires': [-34.613, -58.377], 'São Paulo': [-23.548, -46.637], Bogotá: [4.61, -74.082],
};

export function stopsFor(concerts: Concert[]) {
  const stops = new Map<string, Stop>();
  for (const concert of concerts) {
    if (!concert.point) continue;
    const key = concert.point.join();
    if (!stops.has(key)) stops.set(key, { name: concert.city, point: concert.point, concerts: [] });
    stops.get(key)!.concerts.push(concert);
  }
  for (const [name, point] of Object.entries(landmarks)) {
    if (!stops.has(point.join())) stops.set(point.join(), { name, point, concerts: [] });
  }
  return [...stops.values()];
}

export const normalize = (value: string) => value.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');

// Keep unlocated concerts in the directory. Only a mapped result can be a destination.
export function searchAtlas(concerts: Concert[], stops: Stop[], search: string, availableOnly: boolean) {
  const query = normalize(search.trim());
  if (!query && !availableOnly) return { concerts, cities: stops };
  const results = concerts.filter(c => (!availableOnly || c.available > 0) &&
    normalize([c.title, c.venue, c.artist, c.city].join(' ')).includes(query));
  const matching = new Set(results);
  const cities = stops.map(stop => ({
    ...stop, concerts: stop.concerts.filter(c => matching.has(c)),
  })).filter(stop => stop.concerts.length || (!availableOnly && normalize(stop.name).includes(query)));
  return { concerts: results, cities };
}
