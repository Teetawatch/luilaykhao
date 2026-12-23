<template>
  <div class="min-h-[calc(100vh-4rem)] flex items-center justify-center px-4 py-8 sm:py-12 bg-[var(--color-sand)]">
    <div class="w-full" :class="panel?.wide ? 'max-w-3xl' : 'max-w-md'">
      <!-- หน้าเต็มสำหรับคนที่เปิดลิงก์ /login หรือ /register ตรง ๆ (อีเมล, LINE, รีเฟรช)
           กดจากในเว็บจะได้หน้าต่างเด้งทับแทน (components/auth/AuthModal.vue) — ใช้ฟอร์มเดียวกัน -->
      <div class="bg-white rounded-[0.875rem] p-6 sm:p-8 border border-[var(--color-sand-dark)]">
        <div class="flex justify-center mb-4">
          <img src="/images/logo.png?v=2" alt="Luilaykhao" class="w-16 h-16 object-contain" />
        </div>
        <AuthPanel ref="panel" with-qr :mode="route.name === 'register' ? 'register' : 'login'" :return-to="target"
          :initial-error="initialError" @success="router.replace(target)" />
      </div>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AuthPanel from '../components/auth/AuthPanel.vue';
import { consumeReturnPath } from '../lib/socialAuth';
import { safeRedirect } from '../lib/safeRedirect';

const router = useRouter();
const route = useRoute();
const panel = ref(null);

// ไปหน้าผู้ให้บริการทั้งหน้าแล้วกลับมาพร้อมข้อผิดพลาด — หน้าที่จำไว้ยังใช้ได้
const target = safeRedirect(route.query.redirect) || consumeReturnPath() || '/';

// ข้อผิดพลาดจากการเข้าสู่ระบบด้วยโซเชียล (?error=)
let initialError = '';
if (route.query.error === 'social_auth_cancelled') {
  initialError = $t('ยกเลิกการเข้าสู่ระบบแล้ว');
} else if (route.query.error) {
  initialError = route.query.message || $t('การเข้าสู่ระบบล้มเหลว กรุณาลองใหม่อีกครั้ง');
}
</script>
