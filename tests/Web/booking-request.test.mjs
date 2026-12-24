import assert from 'node:assert/strict';
import { test } from 'node:test';
import { AlreadyBookedError, createBookingSender } from '../../resources/js/lib/bookingRequest.js';

const offline = () => Object.assign(new Error('Network Error'), {});
const http = (status) => Object.assign(new Error(String(status)), { response: { status } });

function setup({ results = [], booking = null, stored = null } = {}) {
  const sent = [];
  const asked = [];
  let kept = stored;
  let n = 0;
  const send = createBookingSender({
    post: async (body) => {
      sent.push(body);
      const result = results.shift();
      if (result instanceof Error) throw result;
      return result ?? 'ok';
    },
    ask: async (id) => {
      asked.push(id);
      if (booking instanceof Error) throw booking;
      return booking;
    },
    storage: { get: () => kept, set: (id) => { kept = id; }, remove: () => { kept = null; } },
    newId: () => `id-${++n}`,
  });
  return { send, sent, asked, kept: () => kept };
}

test('same data after a dropped connection goes out with the same id', async () => {
  const t = setup({ results: [offline()] });
  await assert.rejects(t.send({ seats: 1 }));
  assert.equal(t.kept(), 'id-1');

  assert.equal(await t.send({ seats: 1 }), 'ok');
  assert.deepEqual(t.sent.map((b) => b.client_request_id), ['id-1', 'id-1']);
  assert.deepEqual(t.asked, []);
  assert.equal(t.kept(), null);
});

test('edited data: the first booking exists, so nothing is sent', async () => {
  const t = setup({ results: [http(500)], booking: { booking_ref: 'LLK-1' } });
  await assert.rejects(t.send({ seats: 1 }));

  await assert.rejects(t.send({ seats: 2 }), (e) => e instanceof AlreadyBookedError && e.bookingRef === 'LLK-1');
  assert.equal(t.sent.length, 1);

  // บอกลูกค้าแล้ว — กดอีกครั้งคือการจองใบใหม่จริง ๆ
  await t.send({ seats: 2 });
  assert.equal(t.sent[1].client_request_id, 'id-2');
});

test('edited data: the first request never became a booking', async () => {
  const t = setup({ results: [offline()] });
  await assert.rejects(t.send({ seats: 1 }));
  await t.send({ seats: 2 });

  assert.deepEqual(t.asked, ['id-1']);
  assert.equal(t.sent[1].client_request_id, 'id-2');
});

test('edited data but still offline: nothing is sent and the id is kept', async () => {
  const t = setup({ results: [offline()], booking: offline() });
  await assert.rejects(t.send({ seats: 1 }));
  await assert.rejects(t.send({ seats: 2 }));

  assert.equal(t.sent.length, 1);
  assert.equal(t.kept(), 'id-1');
});

test('after a page reload the unanswered request is asked about first', async () => {
  const t = setup({ stored: 'old', booking: { booking_ref: 'LLK-9' } });
  await assert.rejects(t.send({ seats: 1 }), AlreadyBookedError);
  assert.deepEqual(t.asked, ['old']);
});

test('a clear refusal ends the request', async () => {
  const t = setup({ results: [http(422)] });
  await assert.rejects(t.send({ seats: 1 }));
  assert.equal(t.kept(), null);
  await t.send({ seats: 1 });
  assert.equal(t.sent[1].client_request_id, 'id-2');
});
