<template>
  <!--
    สิ่งที่ต้องเตรียม — สองคอลัมน์ ทุกอย่างย่อเหลือบรรทัดเดียว กดปุ่มท้ายการ์ดเพื่ออ่านเต็ม
    ปุ่มขึ้นเฉพาะเมื่อมีข้อความถูกตัดหรือมีรายการซ่อนอยู่จริง (วัดจากหน้าจอ ไม่เดาจากความยาว)
  -->
  <div ref="root" class="pack" :class="{ 'is-folded': !expanded }">
    <ul :id="listId" ref="list" class="pack-list" :class="{ 'pack-list--long': entries.length > MOBILE_PREVIEW + 1 }">
      <li v-for="(entry, idx) in entries" :key="idx" class="pack-item">
        <span class="pack-icon material-symbols-rounded" aria-hidden="true">{{ entry.icon }}</span>
        <div class="pack-text">
          <p class="pack-title" :class="{ 'pack-title--sentence': entry.sentence }">{{ entry.title }}</p>
          <p v-if="entry.detail" class="pack-detail">{{ entry.detail }}</p>
        </div>
      </li>
    </ul>
    <button
      v-if="expanded || hasHidden || hasCut"
      type="button"
      class="pack-more"
      :aria-expanded="expanded"
      :aria-controls="listId"
      @click="toggle"
    >
      {{ moreLabel }}
      <span class="material-symbols-rounded" aria-hidden="true">{{ expanded ? 'expand_less' : 'expand_more' }}</span>
    </button>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { $t } from '@/i18n';
import { parseTripItem, tripItemIcon } from '../lib/tripItemEntry';

const props = defineProps({
  items: { type: Array, required: true },
});

// มือถือเห็นเท่านี้ก่อน (ตรงกับ nth-child ใน CSS) — เหลืออีกรายการเดียวแสดงไปเลย
const MOBILE_PREVIEW = 5;

// ไม่มีหัวข้อให้แยกและยาวเป็นประโยค — เปิดอ่านเต็มแล้วตัวหนาหลายบรรทัดอ่านยาก
const SENTENCE = 60;

const listId = useId();
const root = ref(null);
const list = ref(null);
const expanded = ref(false);
const hasCut = ref(false);
const hasHidden = ref(false);

const entries = computed(() => props.items
  .map((item) => parseTripItem(item))
  .filter((entry) => entry.title)
  .map((entry) => ({
    ...entry,
    icon: tripItemIcon(entry.title) || 'inventory_2',
    sentence: !entry.detail && entry.title.length > SENTENCE,
  })));

const moreLabel = computed(() => {
  if (expanded.value) return $t('ย่อลง');
  return hasHidden.value
    ? $t('ดูทั้งหมด {count} รายการ', { count: entries.value.length })
    : $t('อ่านรายละเอียดทั้งหมด');
});

function measure() {
  if (!list.value || expanded.value) return;
  hasHidden.value = [...list.value.children].some((item) => getComputedStyle(item).display === 'none');
  hasCut.value = [...list.value.querySelectorAll('p')].some((line) => line.scrollWidth > line.clientWidth);
}

async function toggle() {
  expanded.value = !expanded.value;
  if (expanded.value) return;
  await nextTick();
  measure();
  // ย่อจากท้ายการ์ดยาว หัวการ์ดอยู่เหนือจอไปแล้ว — พากลับมาที่การ์ด
  if (root.value?.getBoundingClientRect().top < 0) root.value.scrollIntoView({ block: 'start' });
}

let observer = null;
onMounted(() => {
  measure();
  observer = new ResizeObserver(measure);
  observer.observe(list.value);
  // ฟอนต์จริงกว้างไม่เท่าฟอนต์สำรอง ต้องวัดใหม่เมื่อโหลดเสร็จ
  document.fonts?.ready.then(measure);
});
onBeforeUnmount(() => observer?.disconnect());
watch(entries, () => nextTick(measure));
</script>

<style scoped>
.pack { overflow: hidden; border: 1px solid var(--color-sand-dark); border-radius: 1rem; background: #fff; scroll-margin-top: 13rem; }
.pack-list { display: grid; grid-template-columns: minmax(0, 1fr); margin: 0; padding: 10px 16px; list-style: none; }
.pack-item { display: flex; gap: 12px; min-width: 0; padding: 9px 0; }
.pack-icon { flex: none; font-size: 20px; line-height: 22px; color: var(--color-accent); }
.pack-text { display: flex; flex: 1; flex-direction: column; min-width: 0; }
.pack-title { font-size: 15px; font-weight: 700; line-height: 22px; color: var(--color-text-dark); overflow-wrap: anywhere; }
.pack-detail { font-size: 14px; font-weight: 500; line-height: 22px; color: var(--color-text-muted); overflow-wrap: anywhere; }
.pack:not(.is-folded) .pack-title--sentence { font-weight: 500; }
/* padding/margin หักล้างกัน — เผื่อที่ให้วรรณยุกต์ซึ่งสูงเกินบรรทัด ไม่งั้น overflow ตัดทิ้ง */
.is-folded .pack-title, .is-folded .pack-detail { overflow: hidden; margin-block: -5px; padding-block: 5px; text-overflow: ellipsis; white-space: nowrap; }

.pack-more { display: flex; align-items: center; justify-content: center; gap: 4px; width: 100%; min-height: 44px; border-top: 1px solid var(--color-sand-dark); font-size: 14px; font-weight: 700; color: var(--color-accent); transition: background-color 0.2s; }
.pack-more:hover { background: var(--color-sand); }
.pack-more:focus-visible { outline: 2px solid var(--color-accent); outline-offset: -3px; border-radius: 0 0 1rem 1rem; }
.pack-more .material-symbols-rounded { font-size: 18px; }

@media (max-width: 639.98px) {
  .is-folded .pack-list--long .pack-item:nth-child(n + 6) { display: none; }
}
@media (min-width: 640px) {
  .pack-list { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 28px; padding-inline: 22px; }
}
</style>
