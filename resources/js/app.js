import './bootstrap';
import { createApp } from 'vue';
import { createPinia } from 'pinia';
import { createHead } from '@unhead/vue/client';
import router from './router';
import App from './App.vue';
import { initAnalytics } from './lib/analytics';
import { installMotion } from './lib/motion';
import { installDialog } from './lib/dialog';
import { applySavedLocale, installI18n, loadMessages } from './i18n';
import { installErrorReporting } from './lib/errorReporting';
import api, { onSessionExpired } from './lib/axios';
import { migrateLegacyToken } from './lib/authSession';
import { useAuthStore } from './stores/auth';
import { useAuthModal } from './stores/authModal';

// Replays a consent decision made on an earlier visit. Consent Mode boots in
// its denied state on every page load, so without this a returning visitor who
// already accepted would silently stop being counted.
initAnalytics();

// คนที่เลือกภาษาอังกฤษไว้แล้วเปิดลิงก์ภาษาไทย ถูกพาไป /en/… ก่อน — ไม่ต้อง mount
// หน้าไทยให้เห็นวาบหนึ่ง ส่วนคำแปลโหลดก่อน mount เพื่อไม่ให้หน้าขึ้นไทยแล้วค่อยเปลี่ยน
if (!applySavedLocale()) {
    loadMessages().then(() => {
        const app = createApp(App);
        const head = createHead();
        installI18n(app);
        app.use(head);
        app.use(createPinia());
        app.use(router);
        installErrorReporting(app, router);
        installMotion(app, router);
        installDialog(app);
        installSessionExpiry();
        app.mount('#app');
        // ล็อกอินไว้ก่อนย้าย token เข้า cookie HttpOnly — ย้ายครั้งเดียวแล้วลบออกจาก localStorage
        migrateLegacyToken(api, { onExpired: () => useAuthStore().clearAuth() });
    });
}

/**
 * token หมดอายุ/ถูกเพิกถอน (เปลี่ยนรหัสผ่าน, ออกจากระบบที่อื่น) ระหว่างใช้งาน
 *
 * ไม่โหลดหน้าใหม่: ออกจากระบบในเครื่อง แล้วถ้าหน้านี้ต้องล็อกอิน เด้งหน้าต่างเข้าสู่ระบบทับหน้าเดิม
 * ข้อมูลที่กรอกค้างไว้ยังอยู่ เข้าสู่ระบบเสร็จก็กดส่งต่อได้เลย ปิดหน้าต่างไป = กลับหน้าแรก
 * หน้าที่ไม่ต้องล็อกอิน (หน้าทริป หน้าแรก) อยู่ต่อเงียบ ๆ ในฐานะผู้เยี่ยมชม
 */
function installSessionExpiry() {
    onSessionExpired(async ({ expired }) => {
        const auth = useAuthStore();
        if (expired) auth.clearAuth();

        const route = router.currentRoute.value;
        const needsAuth = route.matched.some((record) => record.meta?.requiresAuth);
        if (!needsAuth || auth.isLoggedIn) return;

        const modal = useAuthModal();
        if (modal.open) return;
        const ok = await modal.show({ redirect: null });
        if (!ok && router.currentRoute.value.fullPath === route.fullPath) router.replace('/');
    });
}
