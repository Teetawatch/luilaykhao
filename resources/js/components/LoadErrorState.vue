<template>
  <!-- หน้าโหลดข้อมูลไม่สำเร็จเพราะเน็ต/เซิร์ฟเวอร์ — ต่างจาก "ไม่พบข้อมูล" ที่ของไม่มีจริง
       เดิมหน้าจอง/หน้าทริป/หน้าจ่ายเงินว่างเปล่า หรือบอกว่า "ไม่พบ" ทั้งที่แค่เน็ตหลุด -->
  <div class="load-error" role="alert">
    <span class="material-symbols-rounded load-error__icon" aria-hidden="true">cloud_off</span>
    <h2 class="load-error__title">{{ title || $t('โหลดข้อมูลไม่สำเร็จ') }}</h2>
    <p class="load-error__text">{{ message || $t('อาจเป็นเพราะอินเทอร์เน็ตหรือระบบขัดข้องชั่วคราว ข้อมูลของคุณยังอยู่ครบ ลองใหม่อีกครั้งได้เลย') }}</p>
    <div class="load-error__actions">
      <button type="button" class="load-error__retry" :disabled="retrying" @click="retry">
        <span class="material-symbols-rounded" aria-hidden="true">refresh</span>
        {{ retrying ? $t('กำลังโหลด...') : $t('ลองใหม่') }}
      </button>
      <router-link v-if="backTo" :to="backTo" class="load-error__back">{{ backLabel || $t('กลับหน้าแรก') }}</router-link>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue';

const props = defineProps({
  title: { type: String, default: '' },
  message: { type: String, default: '' },
  backTo: { type: [String, Object], default: null },
  backLabel: { type: String, default: '' },
  /** ไม่ส่ง = โหลดทั้งหน้าใหม่ (รีเซ็ต state ทุกอย่างของหน้าแน่นอน) */
  onRetry: { type: Function, default: null },
});

const retrying = ref(false);

async function retry() {
  if (!props.onRetry) {
    window.location.reload();
    return;
  }
  retrying.value = true;
  try {
    await props.onRetry();
  } finally {
    retrying.value = false;
  }
}
</script>

<style scoped>
.load-error {
  max-width: 32rem;
  margin: 3rem auto;
  padding: 2.5rem 1.5rem;
  text-align: center;
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 1.25rem;
}
.load-error__icon {
  font-size: 3rem;
  color: #6b7280;
}
.load-error__title {
  margin-top: 0.75rem;
  font-size: 1.5rem;
  font-weight: 800;
  color: var(--color-text-dark, #1f2937);
}
.load-error__text {
  margin-top: 0.5rem;
  font-size: 1rem;
  color: #4b5563;
  line-height: 1.5;
}
.load-error__actions {
  margin-top: 1.5rem;
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  justify-content: center;
  align-items: center;
}
.load-error__retry {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  min-height: 44px;
  padding: 0 1.5rem;
  border-radius: 9999px;
  background: var(--color-accent, #1f6f4a);
  color: #fff;
  font-weight: 800;
  font-size: 1rem;
}
.load-error__retry:disabled {
  opacity: 0.7;
}
.load-error__retry:focus-visible,
.load-error__back:focus-visible {
  outline: 2px solid var(--color-accent, #1f6f4a);
  outline-offset: 2px;
}
.load-error__back {
  min-height: 44px;
  display: inline-flex;
  align-items: center;
  padding: 0 1rem;
  font-weight: 700;
  color: #374151;
  text-decoration: underline;
}
</style>
