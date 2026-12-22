import { defineStore } from 'pinia';
import { ref, watch } from 'vue';
import { $t } from '@/i18n';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { useAuthStore } from './auth';
import { useAuthModal } from './authModal';
import { apiErrorMessage } from '../lib/apiError';

/**
 * ที่พักที่กดหัวใจไว้ (`saved-stays`) — เก็บกับบัญชีเท่านั้น ใช้ร่วมกับแอป
 *
 * แขกกดหัวใจ = เด้งหน้าต่างเข้าสู่ระบบ แล้วบันทึกให้ต่อทันทีเมื่อเข้าสำเร็จ
 * `slugs` คือชุดที่หน้าอื่น ๆ ใช้ระบายสีหัวใจ · `items` คือการ์ดเต็มสำหรับหน้า "ที่บันทึกไว้"
 */
export const useSavedStaysStore = defineStore('savedStays', () => {
  const slugs = ref(new Set());
  const items = ref([]);
  const loaded = ref(false);
  const busy = new Set();

  const auth = useAuthStore();

  async function load() {
    if (!auth.isLoggedIn) return [];
    try {
      const res = await api.get('/saved-stays');
      items.value = res.data?.data || [];
      slugs.value = new Set(items.value.map((s) => s.slug));
      loaded.value = true;
    } catch {
      // หัวใจเป็นของเสริม — โหลดไม่ได้ไม่ต้องรบกวนหน้า
    }
    return items.value;
  }

  watch(
    () => (auth.isLoggedIn ? auth.user?.id ?? undefined : null),
    (id) => {
      if (id === undefined) return;
      if (id === null) {
        slugs.value = new Set();
        items.value = [];
        loaded.value = false;
        return;
      }
      load();
    },
    { immediate: true },
  );

  const isSaved = (slug) => slugs.value.has(slug);

  /** สลับหัวใจ — ตอบสถานะใหม่ (true = บันทึกอยู่) หรือ null ถ้าไม่ได้เปลี่ยน */
  async function toggle(stay) {
    const slug = stay?.slug;
    if (!slug || busy.has(slug)) return null;

    if (!auth.isLoggedIn) {
      const ok = await useAuthModal().show();
      if (!ok) return null;
      await load();
      if (isSaved(slug)) return true;
    }

    const next = !isSaved(slug);
    busy.add(slug);
    // เปลี่ยนสีทันที ค่อยถามหลังบ้าน — พลาดแล้วค่อยคืน
    const before = new Set(slugs.value);
    const set = new Set(slugs.value);
    next ? set.add(slug) : set.delete(slug);
    slugs.value = set;

    try {
      if (next) {
        await api.post(`/stays/${slug}/save`);
        useToast().success($t('บันทึกที่พักแล้ว ดูและเทียบได้ที่ "ที่พักที่บันทึกไว้"'));
      } else {
        await api.delete(`/stays/${slug}/save`);
        items.value = items.value.filter((s) => s.slug !== slug);
      }
      if (next) load();
      return next;
    } catch (err) {
      slugs.value = before;
      useToast().error(apiErrorMessage(err, $t('บันทึกไม่สำเร็จ')));
      return null;
    } finally {
      busy.delete(slug);
    }
  }

  return { slugs, items, loaded, load, isSaved, toggle };
});
