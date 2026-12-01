<template>
  <Teleport to="body">
    <Transition name="auth-modal">
      <div v-if="modal.open" class="fixed inset-0 z-[300] flex items-stretch sm:items-center justify-center sm:px-4"
        role="dialog" aria-modal="true" :aria-label="$t('เข้าสู่ระบบ')">
        <div class="auth-modal-backdrop absolute inset-0 bg-black/50" @click="close"></div>

        <!-- มือถือ: เต็มจอ (ช่องสมัคร + คีย์บอร์ดไม่อึดอัด) · คอมพิวเตอร์: หน้าต่างกลางจอ -->
        <div class="auth-modal-sheet relative bg-white w-full h-[100dvh] sm:h-auto sm:max-h-[92vh] sm:rounded-[24px] flex flex-col overflow-hidden"
          :class="panel?.wide ? 'sm:max-w-[720px]' : 'sm:max-w-[440px]'">
          <!-- แถบบนของมือถือ: ← ย้อนกลับ (ขั้นรหัสผ่าน/สมัคร) · ✕ ปิด -->
          <div class="sm:hidden shrink-0 flex items-center justify-between h-14 px-2 border-b border-sand-dark/60 pt-[env(safe-area-inset-top)] box-content">
            <button v-if="canGoBack" type="button" @click="panel.back()" :aria-label="$t('ย้อนกลับ')"
              class="w-11 h-11 rounded-full inline-flex items-center justify-center text-text-dark active:bg-sand">
              <i class="fa-solid fa-arrow-left text-lg"></i>
            </button>
            <span v-else class="w-11 h-11"></span>
            <img src="/images/logo.png?v=2" alt="Luilaykhao" class="h-9 w-9 object-contain" />
            <button type="button" @click="close" :aria-label="$t('ปิด')"
              class="w-11 h-11 rounded-full inline-flex items-center justify-center text-text-dark active:bg-sand">
              <i class="fa-solid fa-xmark text-xl"></i>
            </button>
          </div>

          <button type="button" @click="close" :aria-label="$t('ปิด')"
            class="hidden sm:inline-flex absolute top-3 right-3 w-9 h-9 rounded-full hover:bg-sand items-center justify-center text-text-muted z-10">
            <i class="fa-solid fa-xmark text-lg"></i>
          </button>

          <div class="flex-1 overflow-y-auto overscroll-contain px-5 pt-6 pb-[max(1.5rem,env(safe-area-inset-bottom))] sm:px-8 sm:pt-10 sm:pb-8">
            <div v-if="!panel?.wide" class="hidden sm:flex justify-center mb-3">
              <img src="/images/logo.png?v=2" alt="Luilaykhao" class="w-12 h-12 object-contain" />
            </div>
            <AuthPanel ref="panel" :key="openCount" :mode="modal.mode" :return-to="returnTo" mobile-header-back with-qr
              @success="onSuccess" />
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AuthPanel from './AuthPanel.vue';
import { useAuthModal } from '../../stores/authModal';

const modal = useAuthModal();
const route = useRoute();
const router = useRouter();
const openCount = ref(0);
const panel = ref(null);

// ปุ่มย้อนกลับบนแถบบนของมือถือ — ขั้นแรก (อีเมล) และตอนรอหน้าต่างเล็กไม่มีให้กด
const canGoBack = computed(() => !!panel.value && panel.value.step !== 'email' && !panel.value.waiting);

// มือถือออกไปหน้าผู้ให้บริการทั้งหน้า — กลับมาแล้วไปหน้าที่ตั้งใจจะไป หรือหน้าเดิม
const returnTo = computed(() => modal.redirect || route.fullPath);

function close() {
  modal.finish(false);
}

function onSuccess() {
  const target = modal.redirect;
  modal.finish(true);
  if (target && target !== route.fullPath) router.push(target);
}

function onKey(event) {
  if (event.key === 'Escape') close();
}

watch(() => modal.open, (open) => {
  if (open) openCount.value += 1;
  document.documentElement.style.overflow = open ? 'hidden' : '';
  if (open) window.addEventListener('keydown', onKey);
  else window.removeEventListener('keydown', onKey);
});

// กดลิงก์ในหน้าต่าง (ลืมรหัสผ่าน, ข้อกำหนด) หรือเปลี่ยนหน้าไปทางอื่น = ปิดหน้าต่าง
watch(() => route.fullPath, () => {
  if (modal.open) close();
});

onBeforeUnmount(() => {
  document.documentElement.style.overflow = '';
  window.removeEventListener('keydown', onKey);
});
</script>

<style scoped>
.auth-modal-enter-active,
.auth-modal-leave-active { transition: opacity 0.2s ease; }
.auth-modal-enter-active .auth-modal-sheet,
.auth-modal-leave-active .auth-modal-sheet { transition: transform 0.25s cubic-bezier(0.2, 0.8, 0.2, 1); }
.auth-modal-enter-from,
.auth-modal-leave-to { opacity: 0; }
.auth-modal-enter-from .auth-modal-sheet,
.auth-modal-leave-to .auth-modal-sheet { transform: translateY(24px); }
@media (max-width: 639.98px) {
  .auth-modal-enter-from .auth-modal-sheet,
  .auth-modal-leave-to .auth-modal-sheet { transform: translateY(100%); }
}
@media (prefers-reduced-motion: reduce) {
  .auth-modal-enter-active .auth-modal-sheet,
  .auth-modal-leave-active .auth-modal-sheet { transition: none; }
}
</style>
