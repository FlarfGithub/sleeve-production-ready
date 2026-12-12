import test from "node:test";
import assert from "node:assert/strict";
import demo from "../../contracts/demo.json" with { type: "json" };
import { mock } from "../../resources/js/data.ts";
import { amounts, cityList } from "../../resources/js/lib/tickets.ts";
test("VIP confirms once and reset is isolated", async () => {
  const store = mock(demo);
  await store.send({ path: "publish" });
  const action = { path: "reservations", tierId: 3 } as const;
  const data = await store.send(action);
  assert.equal(data.published, true);
  assert.equal(data.event.status, "confirmed");
  assert.equal(data.event.funded, 1000);
  assert.equal(data.event.fees, 50);
  await assert.rejects(store.send(action));
  assert.equal(demo.event.funded, 940);
});
test("Duplicate requests count once, GA keeps the event proposed", async () => {
  const store = mock(demo);
  for (const email of ["Fan@demo.test", "fan@demo.test"]) {
    const state = await store.send({ path: "demands", city: "iași", email });
    assert.equal(state.demands["Iași"], 5);
  }
  const state = await store.send({ path: "reservations", tierId: 2 });
  assert.equal(state.event.funded, 965);
  assert.equal(state.event.status, "proposed");
  assert.equal(state.event.fees, 48.25);
});

test("Ticket confirmation and funding use net revenue after fees", async () => {
  const store = mock(demo);
  assert.deepEqual(amounts(demo.event), {
    net: 893,
    balance: -47,
    percent: 95,
  });
  const { event } = await store.send({
    path: "reservations",
    tierId: 3,
    sourceVideoId: 2,
  });
  assert.deepEqual(amounts(event), { net: 950, balance: 10, percent: 101 });
  const extra = await store.send({ path: "reservations", tierId: 2 });
  assert.deepEqual(amounts(extra.event), {
    net: 973.75,
    balance: 33.75,
    percent: 103,
  });
  assert.equal(extra.event.status, "confirmed");
});

test("Gross funding alone does not confirm a concert", async () => {
  const fixture = structuredClone(demo);
  fixture.event.target = 980;
  const state = await mock(fixture).send({ path: "reservations", tierId: 3 });
  assert.equal(state.event.funded, 1000);
  assert.equal(state.event.fees, 50);
  assert.equal(state.event.status, "proposed");
  assert.equal(amounts(state.event).balance, -30);
});

test("Demand rows include new cities and sort by fan count", async () => {
  const store = mock(demo);
  const { demands } = await store.send({
    path: "demands",
    city: "  cluj-napoca ",
    email: "test@example.test",
  });
  assert.deepEqual(cityList(demands), [
    ["București", 12],
    ["Cluj-Napoca", 8],
    ["Iași", 4],
  ]);
  assert.deepEqual(cityList({}), []);
});
