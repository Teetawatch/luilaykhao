<template>
  <!-- เมนูมือถือ (row): ไม่มี hover จึงเป็นปุ่มแบ่งช่อง กดทีเดียวไปภาษานั้น -->
  <div
    v-if="variant === 'row'"
    class="lang-row"
    role="group"
    aria-label="Language / ภาษา / 语言"
  >
    <span class="lang-row__label">
      <LanguageFlag :locale="current" :size="22" />
      <span>{{ $t('ภาษา') }}</span>
    </span>
    <div class="lang-row__options">
      <a
        v-for="option in OPTIONS"
        :key="option.code"
        :href="hrefFor(option.code)"
        :hreflang="option.hreflang"
        :lang="option.hreflang"
        class="lang-row__option focus-ring"
        :class="{ 'is-current': option.code === current }"
        :aria-current="option.code === current ? 'true' : undefined"
        :aria-label="option.label"
        @click.prevent="switchLocale(option.code)"
      >
        <LanguageFlag :locale="option.code" :size="16" />
        <span>{{ option.short }}</span>
      </a>
    </div>
  </div>

  <!-- แถบบนเดสก์ท็อป (pill): ธงของภาษาปัจจุบัน ชี้เมาส์แล้วรายการภาษาเลื่อนลงมา
       กด/แตะปุ่มก็เปิดได้ (คีย์บอร์ด จอสัมผัสที่ไม่มี hover) Esc หรือคลิกข้างนอกปิด
       ทุกภาษาเป็นลิงก์จริง — คลิกขวา/เปิดแท็บใหม่ได้ บ็อตเห็นว่ามีภาษาอื่น -->
  <div
    v-else
    ref="rootRef"
    class="lang-menu"
    @mouseenter="onEnter"
    @mouseleave="onLeave"
    @keydown.esc="close(true)"
  >
    <button
      ref="triggerRef"
      type="button"
      class="lang-menu__trigger focus-ring"
      :class="{ 'is-open': open }"
      aria-haspopup="true"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-label="`${currentOption.name} — Language / ภาษา / 语言`"
      @click="toggle"
    >
      <LanguageFlag :locale="current" :size="20" />
      <span>{{ currentOption.short }}</span>
      <span class="material-symbols-rounded icon-18 lang-menu__chevron" aria-hidden="true">expand_more</span>
    </button>

    <Transition name="lang-drop">
      <div v-show="open" class="lang-menu__panel">
        <ul class="lang-menu__list">
          <li v-for="option in OPTIONS" :key="option.code">
            <a
              :href="hrefFor(option.code)"
              :hreflang="option.hreflang"
              :lang="option.hreflang"
              class="lang-menu__item focus-ring"
              :class="{ 'is-current': option.code === current }"
              :aria-current="option.code === current ? 'true' : undefined"
              :aria-label="option.label"
              @click.prevent="choose(option.code)"
            >
              <LanguageFlag :locale="option.code" :size="22" />
              <span class="flex-1">{{ option.name }}</span>
              <span v-if="option.code === current" class="material-symbols-rounded icon-18 text-accent" aria-hidden="true">check</span>
            </a>
          </li>
        </ul>
      </div>
    </Transition>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { $t, CHINESE, ENGLISH, LOCALE, THAI, localePath, switchLocale } from '@/i18n';
import LanguageFlag from './LanguageFlag.vue';

defineProps({
  // pill = เมนูเลื่อนลงบนแถบบนเดสก์ท็อป · row = แถวในเมนูมือถือ
  variant: { type: String, default: 'pill' },
});

// ชื่อภาษาเขียนเป็นภาษานั้นเอง — คนที่อ่านภาษาปัจจุบันไม่ออกก็หาภาษาตัวเองเจอ
const OPTIONS = [
  { code: THAI, hreflang: 'th', short: 'ไทย', name: 'ไทย', label: 'ดูหน้านี้เป็นภาษาไทย' },
  { code: ENGLISH, hreflang: 'en', short: 'EN', name: 'English', label: 'View this page in English' },
  { code: CHINESE, hreflang: 'zh-Hans', short: '中文', name: '简体中文', label: '以中文查看此页面' },
];

const route = useRoute();
const current = LOCALE;
const currentOption = OPTIONS.find((option) => option.code === current) || OPTIONS[0];

const hrefFor = (code) => localePath(route.fullPath, code);

// ── เปิด/ปิดเมนู ──────────────────────────────────────────────────────
const open = ref(false);
const rootRef = ref(null);
const triggerRef = ref(null);
// เครื่องที่มี hover จริง (เมาส์) — จอสัมผัสยิง mouseenter ปลอมตอนแตะ ซึ่งจะเปิดแล้ว
// click ก็ toggle ปิดทันที จึงให้จอสัมผัสใช้การแตะอย่างเดียว
const canHover = typeof window !== 'undefined' && window.matchMedia?.('(hover: hover)').matches;
let closeTimer = null;

function onEnter() {
  if (!canHover) return;
  clearTimeout(closeTimer);
  open.value = true;
}

function onLeave() {
  if (!canHover) return;
  clearTimeout(closeTimer);
  // หน่วงนิดหนึ่ง เมาส์เลื่อนจากปุ่มลงไปที่รายการจะได้ไม่ปิดกลางทาง
  closeTimer = setTimeout(() => { open.value = false; }, 140);
}

function toggle() {
  clearTimeout(closeTimer);
  open.value = !open.value;
}

function close(refocus = false) {
  if (!open.value) return;
  open.value = false;
  if (refocus) triggerRef.value?.focus();
}

function choose(code) {
  open.value = false;
  switchLocale(code);
}

function onDocumentPointer(event) {
  if (open.value && rootRef.value && !rootRef.value.contains(event.target)) close();
}

// โฟกัสออกนอกเมนู (กด Tab ผ่านไป) ก็ปิด
function onFocusOut(event) {
  if (rootRef.value && !rootRef.value.contains(event.relatedTarget)) open.value = false;
}

onMounted(() => {
  document.addEventListener('pointerdown', onDocumentPointer);
  rootRef.value?.addEventListener('focusout', onFocusOut);
});

onBeforeUnmount(() => {
  clearTimeout(closeTimer);
  document.removeEventListener('pointerdown', onDocumentPointer);
  rootRef.value?.removeEventListener('focusout', onFocusOut);
});
</script>

<style scoped>
/* ── เดสก์ท็อป: เมนูเลื่อนลง ── */
.lang-menu {
  position: relative;
  display: inline-flex;
}
.lang-menu__trigger {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  height: 2.5rem;
  padding: 0 0.5rem 0 0.625rem;
  border-radius: 9999px;
  border: 1px solid var(--color-sand-dark);
  background: #fff;
  font-size: 14px;
  font-weight: 700;
  color: var(--color-text-dark);
  transition: border-color 0.2s, color 0.2s;
}
.lang-menu__trigger:hover,
.lang-menu__trigger.is-open {
  border-color: var(--color-accent);
  color: var(--color-accent);
}
.lang-menu__chevron {
  color: var(--color-text-muted);
  transition: transform 0.2s ease;
}
.lang-menu__trigger.is-open .lang-menu__chevron {
  transform: rotate(180deg);
}
/* pt แทน margin: ช่องว่างระหว่างปุ่มกับรายการยังนับเป็นตัวเมนู เมาส์ผ่านแล้วไม่ปิด */
.lang-menu__panel {
  position: absolute;
  top: 100%;
  right: 0;
  z-index: 60;
  padding-top: 0.5rem;
  min-width: 11.5rem;
}
.lang-menu__list {
  padding: 0.375rem;
  border-radius: 1rem;
  border: 1px solid var(--color-sand-dark);
  background: #fff;
}
.lang-menu__item {
  display: flex;
  white-space: nowrap;
  align-items: center;
  gap: 0.75rem;
  padding: 0.625rem 0.75rem;
  border-radius: 0.75rem;
  font-size: 14px;
  font-weight: 600;
  color: var(--color-text-dark);
  transition: background-color 0.15s, color 0.15s;
}
.lang-menu__item:hover {
  background: var(--color-sand, #f6f3ee);
  color: var(--color-accent);
}
.lang-menu__item.is-current {
  font-weight: 800;
}
.lang-drop-enter-active,
.lang-drop-leave-active {
  transition: opacity 0.18s ease, transform 0.18s ease;
}
.lang-drop-enter-from,
.lang-drop-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}
@media (prefers-reduced-motion: reduce) {
  .lang-drop-enter-active,
  .lang-drop-leave-active,
  .lang-menu__chevron {
    transition: none;
  }
}

/* ── มือถือ: แถวปุ่มแบ่งช่อง ── */
.lang-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  width: 100%;
  padding: 0.5rem 0.5rem 0.5rem 1rem;
  border-radius: 1rem;
  border: 1px solid var(--color-sand-dark);
  background: #fff;
  font-size: 15px;
  font-weight: 700;
  color: var(--color-text-dark);
}
.lang-row__label {
  display: inline-flex;
  align-items: center;
  gap: 0.875rem;
}
.lang-row__options {
  display: inline-flex;
  align-items: center;
  gap: 0.125rem;
}
.lang-row__option {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  height: 2.5rem;
  padding: 0 0.625rem;
  border-radius: 9999px;
  font-size: 14px;
  color: var(--color-text-muted);
  transition: background-color 0.2s, color 0.2s;
}
.lang-row__option.is-current {
  background: var(--color-sand, #f6f3ee);
  color: var(--color-text-dark);
  box-shadow: inset 0 0 0 1.5px var(--color-accent);
}
.lang-row__option:active {
  transform: scale(0.96);
}
</style>
