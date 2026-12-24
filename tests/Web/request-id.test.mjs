import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createRequestIds } from '../../resources/js/lib/requestId.js';

test('same payload keeps its id, a changed payload gets a new one', () => {
  const ids = createRequestIds();
  const first = ids.idFor({ schedule_id: 1, seat_ids: ['A1'] });

  assert.match(first, /^[0-9a-f]{32}$/);
  assert.equal(ids.idFor({ schedule_id: 1, seat_ids: ['A1'] }), first);
  assert.notEqual(ids.idFor({ schedule_id: 1, seat_ids: ['A2'] }), first);
});

test('after success the same payload is a new request', () => {
  const ids = createRequestIds();
  const first = ids.idFor({ schedule_id: 1 });
  ids.clear();

  assert.notEqual(ids.idFor({ schedule_id: 1 }), first);
});
