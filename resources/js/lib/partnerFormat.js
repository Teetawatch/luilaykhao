// ตัวช่วยกลางของศูนย์พาร์ทเนอร์ (/partner/dashboard) — ตัวเลข วันที่ คัดลอก แชร์
// หน้าพาร์ทเนอร์เป็นภาษาไทยอย่างเดียวโดยตั้งใจ (ดู CLAUDE.md)
import { ref } from 'vue';
import { DATE_LOCALE } from '@/i18n';
import api from './axios';

export const money = (n) => Number(n || 0).toLocaleString(DATE_LOCALE, { maximumFractionDigits: 2 });

export const baht = (n) => `฿${money(n)}`;

/** "2026-11-01" → "1 พ.ย. 69" */
export function thaiDate(d) {
  if (!d) return '';
  const date = new Date(String(d).length === 10 ? `${d}T00:00:00` : d);
  return Number.isNaN(date.getTime()) ? String(d) : date.toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short', year: '2-digit' });
}

export function thaiDateTime(iso) {
  if (!iso) return '';
  const date = new Date(iso);
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString(DATE_LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

/** ป้ายสถานะค่าคอม (รายการคอม/คอมล่าสุด) */
export function commissionStatus(c) {
  if (c.type === 'clawback') return { label: 'หักคืน', cls: 'bg-red-50 text-red-700' };
  return {
    pending: { label: 'รอเดินทาง', cls: 'bg-amber-50 text-amber-800' },
    approved: { label: 'รอโอน', cls: 'bg-emerald-50 text-emerald-800' },
    paid: { label: 'โอนแล้ว', cls: 'bg-[#E8EFE9] text-[var(--color-primary-light)]' },
    void: { label: 'ไม่ได้คอมมิชชัน', cls: 'bg-gray-100 text-gray-500' },
  }[c.status] || { label: c.status, cls: 'bg-gray-100 text-gray-500' };
}

/** จดว่าพาร์ทเนอร์กดแชร์ — หลักฐานว่าตั้งใจแชร์ (ไม่รอผล) */
export function logShare(platform, link = null) {
  api.post('/partner/share', { platform, ...(link?.id ? { link_id: link.id } : {}) }).catch(() => {});
}

export function shareTo(platform, url, link = null) {
  const encoded = encodeURIComponent(url);
  const target = platform === 'line'
    ? `https://social-plugins.line.me/lineit/share?url=${encoded}`
    : `https://www.facebook.com/sharer/sharer.php?u=${encoded}`;
  window.open(target, '_blank', 'noopener,width=600,height=640');
  logShare(platform, link);
}

/** คัดลอกแล้วจำ key ไว้ 2 วินาที (ปุ่มเปลี่ยนเป็น "คัดลอกแล้ว") */
export function useCopy(onError) {
  const copied = ref('');
  async function copy(text, key) {
    try {
      await navigator.clipboard.writeText(text);
      copied.value = key;
      setTimeout(() => { if (copied.value === key) copied.value = ''; }, 2000);
      return true;
    } catch {
      onError?.('คัดลอกไม่สำเร็จ');
      return false;
    }
  }
  return { copied, copy };
}
