/**
 * ส่วนของ @sentry/vue ที่ errorReporting.js ใช้จริง — import แบบระบุชื่อเพื่อให้ bundler ตัดที่เหลือทิ้ง
 * (import('@sentry/vue') ตรง ๆ ได้ทั้ง namespace ~450 kB รวม tracing/replay ที่ไม่ได้ใช้)
 * ไฟล์นี้โหลดแบบ dynamic เฉพาะเมื่อตั้ง SENTRY_BROWSER_DSN เท่านั้น
 */
export {
  init,
  captureException,
  dedupeIntegration,
  functionToStringIntegration,
  eventFiltersIntegration,
  linkedErrorsIntegration,
  httpContextIntegration,
  breadcrumbsIntegration,
} from '@sentry/vue';
