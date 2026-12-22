<template>
  <div class="min-h-screen flex items-center justify-center bg-sand/20 px-6">
    <div class="text-center max-w-sm">
      <div v-if="state === 'working'" class="space-y-4">
        <i class="fa-solid fa-circle-notch fa-spin text-4xl text-accent"></i>
        <p class="text-text-muted font-heavent">{{ $t('กำลังเข้าสู่ระบบ...') }}</p>
      </div>
      <!-- หน้าต่างเล็กปิดตัวเองไม่ได้ (บางเบราว์เซอร์) — หน้าเดิมไปต่อแล้ว บอกให้ปิดเอง -->
      <div v-else-if="state === 'popup-done'" class="space-y-4">
        <i class="fa-solid fa-circle-check text-4xl text-accent"></i>
        <p class="text-text-dark font-heavent font-bold">{{ ok ? $t('เข้าสู่ระบบเรียบร้อย') : $t('ยังไม่ได้เข้าสู่ระบบ') }}</p>
        <p class="text-sm text-text-muted">{{ $t('ปิดหน้าต่างนี้แล้วกลับไปที่หน้าเดิมได้เลย') }}</p>
        <button type="button" class="text-accent hover:underline text-sm font-semibold" @click="closeWindow">{{ $t('ปิดหน้าต่าง') }}</button>
      </div>
      <div v-else class="space-y-4">
        <i class="fa-solid fa-circle-exclamation text-4xl text-red-500"></i>
        <p class="text-red-700 font-heavent">{{ errorMsg }}</p>
        <router-link to="/login" class="text-accent hover:underline text-sm">{{ $t('กลับสู่หน้าเข้าสู่ระบบ') }}</router-link>
      </div>
    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { onMounted, ref } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import api from '../lib/axios';
import { consumeReturnPath, reportPopupResult } from '../lib/socialAuth';
import { safeRedirect } from '../lib/safeRedirect';

const router = useRouter();
const route = useRoute();
const auth = useAuthStore();
const state = ref('working'); // working | popup-done | error
const errorMsg = ref('');
const ok = ref(false);

// หน้าต่างเล็กที่หน้าต่างเข้าสู่ระบบเปิดไว้ (หลังบ้านใส่ popup=1 มาให้)
const isPopup = route.query.popup === '1';

function closeWindow() {
  window.close();
}

function finishPopup(result) {
  reportPopupResult(result);
  ok.value = result.status === 'success';
  window.close();
  // ยังอยู่ = ปิดเองไม่ได้
  setTimeout(() => { state.value = 'popup-done'; }, 300);
}

function fail(message) {
  if (isPopup) {
    finishPopup({ status: 'error', message });
    return;
  }
  state.value = 'error';
  errorMsg.value = message;
}

onMounted(async () => {
  // code = โค้ดใช้ครั้งเดียว แลกเป็น cookie HttpOnly + ข้อมูลผู้ใช้ (token/โปรไฟล์ไม่อยู่ใน URL)
  // token + user = แบบเดิม (build ที่ API อยู่โดเมนอื่น)
  const { token, code, user: userParam, error, message } = route.query;

  if (error || !(code || (token && userParam))) {
    if (isPopup) {
      finishPopup({
        status: error === 'social_auth_cancelled' ? 'cancelled' : 'error',
        message: message || $t('การเข้าสู่ระบบผ่าน Social ล้มเหลว กรุณาลองใหม่อีกครั้ง'),
      });
      return;
    }
    state.value = 'error';
    errorMsg.value = $t('การเข้าสู่ระบบผ่าน Social ล้มเหลว กรุณาลองใหม่อีกครั้ง');
    return;
  }

  let user = null;
  if (code) {
    // เอาโค้ดออกจากแถบที่อยู่ก่อน — ใช้ได้ครั้งเดียวอยู่แล้ว แต่ไม่ต้องค้างในประวัติ
    router.replace({ query: { ...route.query, code: undefined } }).catch(() => {});
    try {
      const res = await api.post('/auth/web-session', { code });
      user = res.data?.data?.user || null;
      if (!user) throw new Error('no user');
    } catch {
      fail($t('การเข้าสู่ระบบผ่าน Social ล้มเหลว กรุณาลองใหม่อีกครั้ง'));
      return;
    }
  } else {
    try {
      user = JSON.parse(userParam);
    } catch {
      fail($t('เกิดข้อผิดพลาดในการประมวลผลข้อมูล กรุณาลองใหม่อีกครั้ง'));
      return;
    }
  }

  auth.setAuth({ user, token: code ? null : token });

  if (isPopup) {
    finishPopup({ status: 'success' });
    return;
  }

  // ไปทั้งหน้า (มือถือ) — กลับไปหน้าที่ลูกค้าอยู่ก่อนกดเข้าสู่ระบบ
  router.replace(consumeReturnPath() || safeRedirect(route.query.redirect, '/'));
});
</script>
