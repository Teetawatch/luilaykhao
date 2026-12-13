// แกนของตัวนับ "คลิกคุณภาพ" — ไม่ import อะไร (ทดสอบใน Node ได้) ดู partnerEngagement.js
//
// นับเวลาเฉพาะตอนแท็บอยู่หน้าจอ + การเลื่อน/แตะ ครบเกณฑ์แล้วส่งสัญญาณครั้งเดียว
// เซิร์ฟเวอร์จับเวลาเองและตัดสินเองทั้งหมด (App\Services\QualifiedClickService)

export const CLICK_KEY = 'llk_pclick';
export const PARTNER_REF_KEY = 'llk_partner_ref';
export const CLICK_TTL_MS = 2 * 60 * 60 * 1000;
export const TICK_MS = 1000;
export const RETRY_MS = 5000;
// หยุดนับเองถ้าค้างหน้าไว้นานแล้วยังไม่มี click_id
export const GIVE_UP_MS = 10 * 60 * 1000;

const INTERACTION_EVENTS = ['scroll', 'pointerdown', 'keydown', 'touchstart'];

export function rememberClickIdIn(storage, clickId, engageAfter, now = Date.now()) {
  if (!clickId || !storage) return;
  try {
    storage.setItem(CLICK_KEY, JSON.stringify({
      id: String(clickId).slice(0, 64),
      after: Math.max(1, Number(engageAfter) || 15),
      at: now,
    }));
  } catch {
    // ปิดที่เก็บข้อมูล — ไม่นับก็ไม่เป็นไร
  }
}

export function pendingClickIn(storage, now = Date.now()) {
  try {
    const raw = JSON.parse(storage?.getItem(CLICK_KEY) || 'null');
    if (!raw?.id || now - Number(raw.at || 0) > CLICK_TTL_MS) return null;
    return raw;
  } catch {
    return null;
  }
}

/**
 * @param {{
 *   tripSlug: string,
 *   post: (body: object) => Promise<any>,
 *   session: Storage, local: Storage,
 *   target: { addEventListener: Function, removeEventListener: Function },
 *   isVisible: () => boolean,
 *   isAutomated?: () => boolean,
 *   now?: () => number,
 *   setInterval?: Function, clearInterval?: Function,
 * }} deps
 * @returns {() => void} หยุดนับ
 */
export function createTripEngagementTracker(deps) {
  const now = deps.now || (() => Date.now());
  const every = deps.setInterval || setInterval;
  const clear = deps.clearInterval || clearInterval;
  const { tripSlug, session, local, target } = deps;

  if (!tripSlug) return () => {};

  let hasRef = false;
  try {
    hasRef = !!local?.getItem(PARTNER_REF_KEY);
  } catch {
    // ignore
  }
  // ไม่เคยเปิดลิงก์พาร์ทเนอร์เลย = ไม่ต้องนับ
  if (!pendingClickIn(session, now()) && !hasRef) return () => {};

  let activeMs = 0;
  let interactions = 0;
  let lastTick = now();
  let lastInteraction = -Infinity;
  let sending = false;
  let retryAt = 0;
  let stopped = false;
  let timer = null;
  const startedAt = now();

  const onInteract = () => {
    const t = now();
    // นับถี่สุดครั้งละครึ่งวินาที — เลื่อนยาว ๆ ไม่ใช่ร้อยครั้ง
    if (t - lastInteraction < 500) return;
    lastInteraction = t;
    interactions += 1;
  };

  INTERACTION_EVENTS.forEach((name) => target.addEventListener(name, onInteract, { passive: true }));

  const stop = () => {
    if (stopped) return;
    stopped = true;
    if (timer !== null) clear(timer);
    INTERACTION_EVENTS.forEach((name) => target.removeEventListener(name, onInteract));
  };

  const send = async (click) => {
    sending = true;
    try {
      const res = await deps.post({
        click_id: click.id,
        trip: tripSlug,
        active_seconds: Math.floor(activeMs / 1000),
        interactions,
        webdriver: deps.isAutomated ? deps.isAutomated() === true : false,
      });
      if (res?.data?.data?.done) {
        try {
          const current = pendingClickIn(session, now());
          if (!current || current.id === click.id) session.removeItem(CLICK_KEY);
        } catch {
          // ignore
        }
        stop();
        return;
      }
    } catch {
      // เครือข่ายสะดุด — ลองใหม่รอบหน้า
    } finally {
      sending = false;
    }
    retryAt = now() + RETRY_MS;
  };

  timer = every(() => {
    const t = now();
    // นับเฉพาะตอนแท็บนี้อยู่หน้าจอ · กันเครื่องหลับแล้วตื่นมาได้เวลาก้อนใหญ่
    if (deps.isVisible()) activeMs += Math.min(t - lastTick, 2 * TICK_MS);
    lastTick = t;

    const click = pendingClickIn(session, t);
    if (!click) {
      if (t - startedAt > GIVE_UP_MS) stop();
      return;
    }
    if (sending || t < retryAt) return;
    if (activeMs >= click.after * 1000 && interactions > 0) send(click);
  }, TICK_MS);

  return stop;
}
