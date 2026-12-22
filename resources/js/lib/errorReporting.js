/**
 * เก็บ error ฝั่งหน้าเว็บ — เดิมไม่มีเลย หน้าพังในเครื่องลูกค้าทีมไม่มีทางรู้
 *
 * - ทำงานเมื่อ shell ใส่ `<meta name="sentry-dsn">` (SENTRY_BROWSER_DSN ใน .env) เท่านั้น
 *   ไม่ตั้ง = ไม่โหลด Sentry เลย (ไม่เพิ่ม bundle, ไม่ส่งอะไรออก)
 * - @sentry/vue โหลดแบบ dynamic import หลังหน้าขึ้นแล้ว ไม่ถ่วงการเปิดหน้า
 *   error ที่เกิดก่อนโหลดเสร็จถูกเก็บคิวไว้แล้วส่งตามทีหลัง
 * - ไม่ส่งข้อมูลส่วนตัว: sendDefaultPii ปิด, ตัด token/อีเมล/เบอร์โทรออกจาก URL และข้อความ
 * - ไม่มี tracing/replay — แค่ error
 */

const MAX_QUEUE = 20;

let sentry = null;
let loading = null;
const queue = [];

function meta(name) {
  if (typeof document === 'undefined') return '';
  return document.querySelector(`meta[name="${name}"]`)?.getAttribute('content')?.trim() || '';
}

/** ลบของที่ห้ามออกนอกระบบจากข้อความ/URL — token ในลิงก์, อีเมล, เบอร์โทร, เลขบัตร */
export function scrub(text) {
  if (typeof text !== 'string' || !text) return text;
  return text
    .replace(/([?&](?:token|secret|code|signature|access_token|auth)=)[^&#\s]+/gi, '$1[filtered]')
    .replace(/Bearer\s+[A-Za-z0-9|._-]+/g, 'Bearer [filtered]')
    .replace(/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/gi, '[email]')
    .replace(/(?<!\d)\d{13}(?!\d)/g, '[id]')
    .replace(/(?<!\d)0\d{8,9}(?!\d)/g, '[phone]');
}

function scrubEvent(event) {
  if (event.request?.url) event.request.url = scrub(event.request.url);
  if (event.request?.headers) delete event.request.headers.Authorization;
  if (event.message) event.message = scrub(event.message);
  for (const ex of event.exception?.values || []) {
    if (ex.value) ex.value = scrub(ex.value);
  }
  for (const crumb of event.breadcrumbs || []) {
    if (crumb.message) crumb.message = scrub(crumb.message);
    if (crumb.data?.url) crumb.data.url = scrub(crumb.data.url);
  }
  return event;
}

/** error ที่ไม่ควรรายงาน — ผู้ใช้เน็ตหลุด/ยกเลิกเอง หรือ chunk เก่าหลัง deploy (router จัดการรีโหลดให้แล้ว) */
export function isNoise(error) {
  const message = String(error?.message || error || '');
  if (error?.name === 'CanceledError' || error?.code === 'ERR_CANCELED') return true;
  if (error?.isAxiosError && !error.response) return true; // เน็ตหลุด
  if (error?.isAxiosError && error.response?.status < 500) return true; // 4xx = ตอบตามกติกา ไม่ใช่บั๊กหน้าเว็บ
  return /ResizeObserver loop|Failed to fetch dynamically imported module|Importing a module script failed|Load failed$/i.test(message);
}

export function reportError(error, context = {}) {
  if (isNoise(error)) return;
  if (sentry) {
    sentry.captureException(error, { extra: context });
  } else if (loading && queue.length < MAX_QUEUE) {
    queue.push([error, context]);
  }
}

/**
 * ติดที่ app.js หลัง createApp — ต่อ errorHandler ของ Vue + error/unhandledrejection ของหน้า
 * ถ้าไม่ได้ตั้ง DSN ก็ยัง log ลง console ตามเดิม
 */
export function installErrorReporting(app, router) {
  const dsn = meta('sentry-dsn');

  const previous = app.config.errorHandler;
  app.config.errorHandler = (error, instance, info) => {
    console.error(error);
    reportError(error, { vue_info: info, route: router?.currentRoute?.value?.name });
    if (typeof previous === 'function') previous(error, instance, info);
  };

  if (!dsn || typeof window === 'undefined') return;

  window.addEventListener('error', (event) => reportError(event.error || event.message));
  window.addEventListener('unhandledrejection', (event) => reportError(event.reason));

  loading = import('./sentryClient')
    .then((Sentry) => {
      Sentry.init({
        app,
        dsn,
        environment: meta('sentry-environment') || undefined,
        release: meta('sentry-release') || undefined,
        sendDefaultPii: false,
        // errorHandler ของ Vue เราต่อเองข้างบน — ไม่ให้ Sentry ห่อซ้ำจนรายงานสองครั้ง
        attachErrorHandler: false,
        defaultIntegrations: false,
        integrations: [
          Sentry.dedupeIntegration(),
          Sentry.functionToStringIntegration(),
          Sentry.eventFiltersIntegration(),
          Sentry.linkedErrorsIntegration(),
          Sentry.httpContextIntegration(),
          Sentry.breadcrumbsIntegration({ console: false, dom: true, fetch: false, xhr: false, history: true }),
        ],
        sampleRate: 1.0,
        beforeSend: scrubEvent,
      });
      sentry = Sentry;
      while (queue.length) {
        const [error, context] = queue.shift();
        Sentry.captureException(error, { extra: context });
      }
    })
    .catch(() => {
      queue.length = 0;
    });
}
