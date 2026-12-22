import { defineStore } from 'pinia';
import { safeRedirect } from '../lib/safeRedirect';

// ตัว resolve ของ Promise ไม่ใช่ state (ใส่ใน pinia แล้ว devtools พยายาม serialize)
let settle = null;

/**
 * หน้าต่างเข้าสู่ระบบ/สมัครสมาชิกบนเว็บ — เด้งทับหน้าที่อยู่ ไม่ต้องเปลี่ยนหน้า
 *
 * ใครก็เปิดได้: `await useAuthModal().show({ redirect })` ได้ true เมื่อเข้าสู่ระบบสำเร็จ
 * ส่วนลิงก์ไป /login, /register และหน้าที่ต้องล็อกอิน router ดักให้เอง (router/index.js)
 * `redirect` = หน้าที่จะไปต่อหลังเข้าสู่ระบบ (null = อยู่หน้าเดิม)
 */
export const useAuthModal = defineStore('authModal', {
  state: () => ({
    open: false,
    mode: 'login',
    redirect: null,
  }),

  actions: {
    show({ mode = 'login', redirect = null } = {}) {
      settle?.(false);
      this.mode = mode === 'register' ? 'register' : 'login';
      this.redirect = safeRedirect(redirect);
      this.open = true;

      return new Promise((resolve) => { settle = resolve; });
    },

    finish(success) {
      this.open = false;
      settle?.(success);
      settle = null;
    },
  },
});
