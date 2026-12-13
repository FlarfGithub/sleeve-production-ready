import test from 'node:test'
import assert from 'node:assert/strict'
import { pointAt, zoomCenter } from '../../resources/js/lib/ticketCamera.ts'
import { searchAtlas, stopsFor, type Concert, type Point } from '../../resources/js/lib/ticketWorld.ts'

const show: Concert = {
  title: 'Unde scurte', artist: 'Mira Vale', venue: 'Club Atlas', city: 'București',
  date: '2027-01-13', point: [44.432,26.106], available: 1, url: '/shows/example',
}
const shows = [show, {...show, title:'Ecouri',available:0}, {...show,point:null,city:'Brașov'}]

test('filters keep city, venue, artist and ticket counts aligned with the list', () => {
  const stops = stopsFor(shows)
  for (const term of ['bucuresti','  Mira  ','ATLAS']) {
    const { cities, concerts } = searchAtlas(shows,stops,term,true)
    assert.equal(cities.length,1)
    assert.deepEqual(cities[0].concerts,[show])
    assert.equal(concerts.length,term==='bucuresti' ? 1 : 2)
  }
  assert.equal(searchAtlas(shows,stops,'Ecouri',true).cities.length,0)
  assert.equal(searchAtlas(shows,stops,'Ecouri',false).cities[0].concerts.length,1)
  assert.equal(stops[0].concerts.length,2)
})

test('unmapped shows stay bookable and landmarks remain searchable without shows', () => {
  const stops = stopsFor(shows)
  const remote = searchAtlas(shows,stops,'brasov',false)
  assert.equal(remote.concerts.length,1)
  assert.deepEqual(remote.cities,[])
  assert.equal(searchAtlas(shows,stops,'reykjavik',false).cities[0].name,'Reykjavík')
  assert.equal(searchAtlas(shows,stops,'reykjavik',true).cities.length,0)
  assert.equal(searchAtlas([],stopsFor([]),'',false).cities.length,23)
})

test('zoom keeps the cursor over the same coordinates, including across the date line', () => {
  for (const flat of [false,true]) {
    for (const center of [[44,26],[-20,179],[0,-179]] as Point[]) {
      for (const scale of [1.7,0.8]) {
        const before = pointAt(center,flat,.18,-.22)!
        const next = zoomCenter(center,flat,.18,-.22,scale)
        const after = pointAt(next,flat,.18/scale,-.22/scale)!
        assert.ok(Math.abs(before[0]-after[0])<1e-7)
        assert.ok(Math.abs(before[1]-after[1])<1e-7)
      }
    }
  }
})

test('outside the globe, taps are ignored and wheel zoom stays centred', () => {
  assert.equal(pointAt([0,0],false,1,1),null)
  assert.deepEqual(zoomCenter([44,26],false,2,0,1.3),[44,26])
  assert.deepEqual(pointAt([0,179],true,Math.PI/180*2,0),[0,-179])
})

