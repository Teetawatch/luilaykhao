<template>
  <!-- แถบชวนเปิดหน้าภาษาอังกฤษหรือจีน — ขึ้นเฉพาะหน้าไทย สำหรับคนที่เบราว์เซอร์ไม่มี
       ภาษาไทยเลยสักภาษาและยังไม่เคยเลือกภาษาเอง กดอย่างใดอย่างหนึ่งแล้วไม่ขึ้นอีก
       (คนไทยที่ตั้งเบราว์เซอร์เป็นอังกฤษส่วนใหญ่ยังมี th อยู่ในรายการ จึงไม่เห็นแถบนี้)
       เบราว์เซอร์ที่ภาษาแรกเป็นจีนได้คำชวนเป็นภาษาจีน ไปหน้า /zh -->
  <Transition name="lang-bar">
    <div v-if="visible" class="lang-bar" role="region" :aria-label="copy.region" :lang="copy.lang">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex items-center gap-3">
        <span class="material-symbols-rounded icon-20 shrink-0 text-accent" aria-hidden="true">language</span>
        <p class="flex-1 min-w-0 text-[14px] font-semibold text-text-dark leading-snug">
          {{ copy.message }}
        </p>
        <button type="button" class="lang-bar-btn" @click="accept">{{ copy.button }}</button>
        <button type="button" class="lang-bar-close" :aria-label="copy.keepThai" @click="dismiss">
          <span class="material-symbols-rounded icon-20" aria-hidden="true">close</span>
        </button>
      </div>
    </div>
  </Transition>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { CHINESE, ENGLISH, THAI, isForeign, rememberLocale, savedLocale, switchLocale } from '@/i18n';

const COPY = {
  [ENGLISH]: {
    lang: 'en',
    region: 'Language',
    message: 'This site is also available in English.',
    button: 'Switch to English',
    keepThai: 'Keep Thai',
  },
  [CHINESE]: {
    lang: 'zh-Hans',
    region: '语言',
    message: '本网站提供中文版。',
    button: '切换到中文',
    keepThai: '保留泰文',
  },
};

const visible = ref(false);
const target = ref(ENGLISH);
const copy = computed(() => COPY[target.value]);

function browserLanguages() {
  const langs = navigator.languages?.length ? navigator.languages : [navigator.language || ''];

  return langs.map((lang) => String(lang).toLowerCase());
}

onMounted(() => {
  if (isForeign || savedLocale()) return;
  const langs = browserLanguages();
  if (langs.some((lang) => lang.startsWith('th'))) return;
  // ภาษาแรกที่เบราว์เซอร์ตั้งไว้เป็นจีน → ชวนไปหน้าจีน (zh-TW/zh-HK อ่านตัวย่อได้ดีกว่าอังกฤษ)
  target.value = langs[0]?.startsWith('zh') ? CHINESE : ENGLISH;
  visible.value = true;
});

function accept() {
  switchLocale(target.value);
}

function dismiss() {
  rememberLocale(THAI);
  visible.value = false;
}
</script>

<style scoped>
.lang-bar {
  background: var(--color-accent-tint, #eef5f0);
  border-bottom: 1px solid var(--color-sand-dark);
}
.lang-bar-btn {
  flex-shrink: 0;
  height: 2.25rem;
  padding: 0 0.875rem;
  border-radius: 9999px;
  background: var(--color-accent);
  color: #fff;
  font-size: 14px;
  font-weight: 700;
}
.lang-bar-btn:hover {
  background: var(--color-primary);
}
.lang-bar-close {
  flex-shrink: 0;
  width: 2.25rem;
  height: 2.25rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 9999px;
  color: var(--color-text-muted);
}
.lang-bar-close:hover {
  background: rgba(0, 0, 0, 0.05);
}
.lang-bar-enter-active,
.lang-bar-leave-active {
  transition: opacity 0.25s ease;
}
.lang-bar-enter-from,
.lang-bar-leave-to {
  opacity: 0;
}
</style>
