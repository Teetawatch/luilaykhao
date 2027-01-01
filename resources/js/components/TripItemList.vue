<template>
  <!--
    รายการของหน้าทริป (สิ่งที่ต้องเตรียม จุดเด่น รวม/ไม่รวมในราคา เอกสาร) — สองคอลัมน์ แบบกระชับ
    พับอยู่ = ย่อเหลือบรรทัดเดียว กดปุ่มท้ายรายการเพื่ออ่านเต็ม
    ปุ่มขึ้นเฉพาะเมื่อมีข้อความถูกตัดหรือมีรายการซ่อนอยู่จริง (วัดจากหน้าจอ ไม่เดาจากความยาว)
  -->
  <div ref="root" class="items" :class="[{ 'items--muted': muted, 'items--dense': dense }, expanded ? '' : `fold-${fold}`]">
    <ul :id="listId" ref="list" class="items-list" :class="{ 'items-list--long': entries.length > MOBILE_PREVIEW + 1, 'items-list--single': entries.length === 1 }">
      <li v-for="(entry, idx) in entries" :key="idx" class="item">
        <span class="item-icon material-symbols-rounded" aria-hidden="true">{{ entry.icon }}</span>
        <div class="item-text">
          <p class="item-title" :class="{ 'item-title--sentence': entry.sentence }">{{ entry.title }}</p>
          <p v-if="entry.detail" class="item-detail">{{ entry.detail }}</p>
        </div>
        <span v-if="entry.price" class="item-price">{{ entry.price }}</span>
      </li>
    </ul>
    <button
      v-if="expanded || hasHidden || hasCut"
      type="button"
      class="items-more"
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
  // ข้อความที่แอดมินกรอก (แยกหัวข้อ/คำอธิบายให้) หรือ { title, detail, icon } ที่แยกมาแล้ว
  items: { type: Array, required: true },
  fallbackIcon: { type: String, default: 'check' },
  // all = พับทุกจอ, mobile = พับเฉพาะมือถือ, none = ไม่พับ (เรื่องที่ลูกค้าต้องเห็นก่อนจ่าย)
  fold: { type: String, default: 'all' },
  // ไอคอนสีเทา — รายการที่ไม่ใช่เรื่องที่ได้ไป
  muted: { type: Boolean, default: false },
  // รายการสั้น ๆ จำนวนมาก — ตัวบางลงและชิดขึ้น
  dense: { type: Boolean, default: false },
  withPrice: { type: Boolean, default: false },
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
  .map((item) => (item && typeof item === 'object' ? item : parseTripItem(item, { withPrice: props.withPrice })))
  .filter((entry) => entry.title)
  .map((entry) => ({
    ...entry,
    icon: entry.icon || tripItemIcon(entry.title) || props.fallbackIcon,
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
.items { scroll-margin-top: 13rem; }
.items-list { display: grid; grid-template-columns: minmax(0, 1fr); margin: 0; padding: 10px 16px; list-style: none; }
.item { display: flex; gap: 12px; min-width: 0; padding: 9px 0; }
.item-icon { flex: none; font-size: 20px; line-height: 22px; color: var(--color-accent); }
.items--muted .item-icon { color: var(--color-text-muted); }
.item-text { display: flex; flex: 1; flex-direction: column; min-width: 0; }
.item-title { font-size: 15px; font-weight: 700; line-height: 22px; color: var(--color-text-dark); overflow-wrap: anywhere; }
.item-detail { font-size: 14px; font-weight: 500; line-height: 22px; color: var(--color-text-muted); overflow-wrap: anywhere; }
.item-price { flex: none; font-size: 15px; font-weight: 700; line-height: 22px; font-variant-numeric: tabular-nums; color: var(--color-text-dark); }
.items:not(.fold-all) .item-title--sentence { font-weight: 500; }
.items--dense .items-list { padding-block: 4px 10px; }
.items--dense .item { padding-block: 6px; }
.items--dense .item-title { font-weight: 500; }

.items-more { display: flex; align-items: center; justify-content: center; gap: 4px; width: 100%; min-height: 44px; border-top: 1px solid var(--color-sand-dark); font-size: 14px; font-weight: 700; color: var(--color-accent); transition: background-color 0.2s; }
.items-more:hover { background: var(--color-sand); }
.items-more:focus-visible { outline: 2px solid var(--color-accent); outline-offset: -3px; border-radius: 1rem; }
.items-more .material-symbols-rounded { font-size: 18px; }

/* padding/margin หักล้างกัน — เผื่อที่ให้วรรณยุกต์ซึ่งสูงเกินบรรทัด ไม่งั้น overflow ตัดทิ้ง */
.fold-all .item-title, .fold-all .item-detail { overflow: hidden; margin-block: -5px; padding-block: 5px; text-overflow: ellipsis; white-space: nowrap; }

@media (max-width: 639.98px) {
  .fold-mobile .item-title, .fold-mobile .item-detail { overflow: hidden; margin-block: -5px; padding-block: 5px; text-overflow: ellipsis; white-space: nowrap; }
  .fold-all .items-list--long .item:nth-child(n + 6), .fold-mobile .items-list--long .item:nth-child(n + 6) { display: none; }
}
@media (min-width: 640px) {
  .items-list { padding-inline: 22px; }
  .items-list:not(.items-list--single) { grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 28px; }
}
</style>
