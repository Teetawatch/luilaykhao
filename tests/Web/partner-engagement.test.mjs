/* คลิกคุณภาพบนหน้าทริป (resources/js/lib/partnerEngagementCore.js)
 * สิ่งที่ต้องถูก: ไม่มีลิงก์พาร์ทเนอร์ = ไม่นับ, นับเฉพาะตอนแท็บอยู่หน้าจอ, ต้องมีการเลื่อน/แตะ,
 * ส่งครั้งเดียวแล้วลบ click_id, เซิร์ฟเวอร์ยังไม่จบ = ลองใหม่, หยุดแล้วไม่ส่งอีก
 * รัน: node tests/Web/partner-engagement.test.mjs */
import assert from 'node:assert/strict';
import {
  CLICK_KEY, PARTNER_REF_KEY, TICK_MS, RETRY_MS, createTripEngagementTracker, pendingClickIn, rememberClickIdIn,
} from '../../resources/js/lib/partnerEngagementCore.js';

function memoryStorage(initial = {}) {
  const data = new Map(Object.entries(initial));
  return {
    getItem: (k) => (data.has(k) ? data.get(k) : null),
    setItem: (k, v) => data.set(k, String(v)),
    removeItem: (k) => data.delete(k),
  };
}

function harness({ withClick = true, withRef = true, done = true } = {}) {
  let clock = 1_000_000;
  let tick = null;
  const listeners = new Map();
  const posts = [];
  const session = memoryStorage();
  const local = memoryStorage(withRef ? { [PARTNER_REF_KEY]: '{"code":"FRIEND1"}' } : {});
  if (withClick) rememberClickIdIn(session, 'click-123', 15, clock);
  const state = { visible: true, done };

  const stop = createTripEngagementTracker({
    tripSlug: 'doi-luang',
    post: async (body) => { posts.push(body); return { data: { data: { done: state.done } } }; },
    session,
    local,
    target: {
      addEventListener: (name, fn) => listeners.set(name, fn),
      removeEventListener: (name) => listeners.delete(name),
    },
    isVisible: () => state.visible,
    now: () => clock,
    setInterval: (fn) => { tick = fn; return 1; },
    clearInterval: () => { tick = null; },
  });

  return {
    posts, session, listeners, state, stop,
    advance: async (ms) => {
      for (let t = 0; t < ms; t += TICK_MS) {
        clock += TICK_MS;
        tick?.();
        await new Promise((r) => setImmediate(r));
      }
    },
    interact: (name = 'scroll') => { clock += 600; listeners.get(name)?.(); },
  };
}

// ไม่เคยมาจากลิงก์พาร์ทเนอร์ = ไม่ติดตั้งอะไรเลย
{
  const h = harness({ withClick: false, withRef: false });
  assert.equal(h.listeners.size, 0);
}

// ครบเวลาแต่ไม่เลื่อน/แตะ = ไม่ส่ง · เลื่อนแล้วส่งครั้งเดียว + ลบ click_id + หยุดฟัง
{
  const h = harness();
  await h.advance(20_000);
  assert.equal(h.posts.length, 0);
  h.interact();
  await h.advance(2_000);
  assert.equal(h.posts.length, 1);
  assert.equal(h.posts[0].click_id, 'click-123');
  assert.equal(h.posts[0].trip, 'doi-luang');
  assert.ok(h.posts[0].active_seconds >= 15);
  assert.equal(h.posts[0].webdriver, false);
  assert.equal(pendingClickIn(h.session), null);
  assert.equal(h.listeners.size, 0);
  await h.advance(10_000);
  assert.equal(h.posts.length, 1);
}

// แท็บอยู่เบื้องหลัง = เวลาไม่เดิน
{
  const h = harness();
  h.interact();
  h.state.visible = false;
  await h.advance(60_000);
  assert.equal(h.posts.length, 0);
  h.state.visible = true;
  await h.advance(16_000);
  assert.equal(h.posts.length, 1);
}

// เซิร์ฟเวอร์ยังไม่จบ (ยังไม่ครบตามนาฬิกาเซิร์ฟเวอร์) = เว้นแล้วลองใหม่ ไม่รัวยิง
{
  const h = harness({ done: false });
  h.interact();
  await h.advance(16_000);
  assert.equal(h.posts.length, 1);
  await h.advance(RETRY_MS - 2 * TICK_MS);
  assert.equal(h.posts.length, 1);
  h.state.done = true;
  await h.advance(2 * TICK_MS);
  assert.equal(h.posts.length, 2);
  assert.ok(h.session.getItem(CLICK_KEY) === null);
}

// ออกจากหน้าก่อนครบ = หยุดนับ ไม่ส่ง
{
  const h = harness();
  h.interact();
  h.stop();
  await h.advance(30_000);
  assert.equal(h.posts.length, 0);
}

console.log('partner-engagement: ok');
