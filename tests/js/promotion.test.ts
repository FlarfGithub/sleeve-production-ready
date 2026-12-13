import test from 'node:test'
import assert from 'node:assert/strict'
import { compareLinks, daysUntil, editorialDate, matchPlaylists, pitchContext, pitchFor, type Curator } from '../../resources/js/lib/promotion.ts'

const today = '2026-12-13'
const song = { artist: 'Mira', title: 'Unde', genre: 'pop', language: 'ro', mood: 'dreamy', date: today }
const curator: Curator = {
  id: 1, name: 'Demo', editor: 'Ana', playlist: 'Test playlist', genres: ['pop'], languages: ['ro'],
  moods: ['dreamy'], channel: 'form', fee: 0, checked: today, window: 'recent',
}

test('editorial target crosses a calendar year, upcoming tracks cannot go to independent playlists', () => {
  assert.equal(editorialDate('2027-01-05'), '2026-12-29')
  assert.equal(daysUntil('2026-12-20', today), 7)
  assert.equal(daysUntil('', today), null)
  const reason = (date: string) => matchPlaylists([curator], { ...song, date }, today)[0].reason
  assert.equal(reason(''), 'unknown')
  assert.equal(reason('2026-12-14'), 'upcoming')
  assert.equal(reason(today), null)
  assert.equal(reason('2026-11-13'), null)
  assert.equal(reason('2026-11-12'), 'expired')
})

test('ranks by explicit criteria, separates language and window restrictions, skips unknown metadata', () => {
  const list = matchPlaylists([{ ...curator, window: 'paused' }, { ...curator, languages: ['fr'] },
    { ...curator, genres: ['lo-fi'] }, curator], song, today)
  assert.deepEqual(list.map(row => row.reason), [null, null, 'paused', 'language'])
  assert.deepEqual(list[0].matched, ['pop', 'dreamy', 'ro'])
  assert.equal(list[1].matched.length, 2)
  assert.equal(matchPlaylists([curator], { ...song, mood: '' }, today)[0].total, 2)
  const text = pitchFor(song, list[0], 'Detaliu personal', '')
  for (const value of ['Ana', 'Test playlist', 'Detaliu personal', 'Mira', 'Unde']) assert.ok(text.includes(value))
  assert.ok(!text.includes('http'))
  assert.notEqual(pitchContext(song, ''), pitchContext({ ...song, date: '2026-12-12' }, ''))
  assert.notEqual(pitchContext(song, ''), pitchContext(song, 'https://example.test'))
})

test('counts only one project and compares reservation ratios with enough visits to both variants', () => {
  const a = { project_id: 1, variant_id: 'A', visits: 200, reservations: 6 }
  const b = { project_id: 1, variant_id: 'B', visits: 100, reservations: 5 }
  const stats = compareLinks([a, b, { ...a, project_id: 2 }], 1)
  assert.equal(stats.visits, 300)
  assert.equal(stats.more?.variant_id, 'B')
  assert.equal(compareLinks([a, { ...b, visits: 99 }], 1).more, null)
  assert.equal(compareLinks([a, { ...b, reservations: 3 }], 1).more, null)
  assert.equal(compareLinks([a, { ...b, project_id: 2 }], 1).more, null)
  assert.equal(compareLinks([{ ...a, visits: 0 }], 1).rows[0].rate, null)
})
