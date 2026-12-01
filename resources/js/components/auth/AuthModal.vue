<template>
  <Teleport to="body">
    <Transition name="auth-modal">
      <div v-if="modal.open" class="fixed inset-0 z-[300] flex items-end sm:items-center justify-center sm:px-4"
        role="dialog" aria-modal="true" :aria-label="$t('เข้าสู่ระบบ')">
        <div class="auth-modal-backdrop absolute inset-0 bg-black/50" @click="close"></div>

        <div class="auth-modal-sheet relative bg-white w-full sm:max-w-[440px] rounded-t-[24px] sm:rounded-[24px] max-h-[92vh] overflow-y-auto overscroll-contain">
          <button type="button" @click="close" :aria-label="$t('ปิด')"
            class="absolute top-3 right-3 w-9 h-9 rounded-full hover:bg-sand inline-flex items-center justify-center text-text-muted z-10">
            <i class="fa-solid fa-xmark text-lg"></i>
          </button>

          <div class="px-5 pt-8 pb-6 sm:px-8 sm:pt-10 sm:pb-8">
            <div class="flex justify-center mb-3">
              <img src="/images/logo.png?v=2" alt="Luilaykhao" class="w-12 h-12 object-contain" />
            </div>
            <AuthPanel :key="openCount" :mode="modal.mode" :return-to="returnTo" @success="onSuccess" />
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
