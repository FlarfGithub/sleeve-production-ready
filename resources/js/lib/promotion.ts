export type Curator = {
  id: number
  name: string
  playlist: string
  editor: string
  genres: string[]
  moods: string[]
  languages: string[]
  channel: 'form' | 'email'
  window: 'open' | 'recent' | 'paused'
  fee: number
  checked: string
}

export type Song = { title: string; artist: string; language: string; genre: string; mood: string; date: string }
export type Draft = { text: string; playlist: string; criteria: string[]; title: string; context: string }
export type Application = Draft & { id: number; at: string; status: 'submitted' | 'declined' | 'reviewing' }
export type CampaignLink = { project_id: number; variant_id: string; visits: number; reservations: number }
export type Hub = { hub: { url: string } | null; links: CampaignLink[]; previews: { project_id: number; variant_id: string }[] }

const day = 86400000

export function daysUntil(date: string, today: string) {
  const days = (Date.parse(date) - Date.parse(today)) / day
  return Number.isFinite(days) ? days : null
}

export function editorialDate(date: string) {
  return new Date(Date.parse(date) - 7 * day).toISOString().slice(0, 10)
}

export function matchPlaylists(directory: Curator[], song: Song, today: string) {
  const days = daysUntil(song.date, today)
  return directory.map(curator => {
    const criteria = [
      [song.genre, curator.genres],
      [song.mood, curator.moods],
      [song.language, curator.languages],
    ] as const
    const matched = criteria.filter(([value, options]) => value && options.includes(value)).map(([value]) => value)
    const total = criteria.filter(([value]) => value).length
    const reason = curator.window === 'paused' ? 'paused'
      : days === null ? 'unknown' : days > 0 ? 'upcoming'
      : curator.window === 'recent' && days < -30 ? 'expired'
      : song.language && !curator.languages.includes(song.language) ? 'language' : null
    return { ...curator, matched, total, reason }
  }).sort((a, b) => Number(!!a.reason) - Number(!!b.reason)
    || b.matched.length - a.matched.length || a.languages.length - b.languages.length)
}

export type Match = ReturnType<typeof matchPlaylists>[number]

export function pitchContext(song: Song, url: string) {
  return JSON.stringify([song.artist, song.title, song.date, song.genre, song.mood, song.language, url])
}

export function pitchFor(song: Song, curator: Match, story: string, url: string) {
  const ro = curator.languages[0] === 'ro'
  const style = curator.matched.filter(v => v !== song.language).join(' / ')
  const fit = style && (ro
    ? `Am ales playlistul tău pentru selecția ${style}.`
    : `I picked your playlist for its ${style} selection.`)
  const detail = [song.date, song.genre, song.mood, song.language.toUpperCase()].filter(Boolean).join(' · ')
  const intro = ro
    ? `Bună, ${curator.editor}!\n\nSunt ${song.artist}. Îți propun „${song.title}” pentru playlistul „${curator.playlist}”.`
    : `Hi ${curator.editor},\n\nI’m ${song.artist}. I’d love to share “${song.title}” for ${curator.playlist}.`
  const closing = ro ? 'Mulțumesc pentru timpul tău!' : 'Thanks for listening!'
  return [intro, [fit, story.trim()].filter(Boolean).join(' '), [detail, url].filter(Boolean).join('\n'), closing + '\n' + song.artist].filter(Boolean).join('\n\n')
}

// A tagged visit is a GET, and a reservation can later be cancelled.
// Compare only descriptive ratios for two variants of the same project.
export function compareLinks(links: CampaignLink[], project: number) {
  const rows = links.filter(link => link.project_id === project)
    .sort((a, b) => a.variant_id.localeCompare(b.variant_id))
    .map(link => ({ ...link, rate: link.visits ? link.reservations * 100 / link.visits : null }))
  const a = rows.find(row => row.variant_id.toUpperCase() === 'A')
  const b = rows.find(row => row.variant_id.toUpperCase() === 'B')
  const more = a && b && a.visits >= 100 && b.visits >= 100 && a.rate !== b.rate
    ? (a.rate! > b.rate! ? a : b) : null
  return {
    rows, more,
    visits: rows.reduce((sum, link) => sum + link.visits, 0),
    reservations: rows.reduce((sum, link) => sum + link.reservations, 0),
  }
}
