<template>
  <!--
    สิ่งที่ต้องเตรียม — การ์ดเดียว ไอคอนตามของจริง หัวข้อหนึ่งน้ำหนัก คำอธิบายอีกน้ำหนัก
    รายการสั้นเรียงสองคอลัมน์ ถ้ามีรายการที่อธิบายยาวจะเป็นแถวเต็ม หัวข้อซ้าย คำอธิบายขวา
  -->
  <ul class="pack" :class="roomy ? 'pack--rows' : 'pack--grid'">
    <li v-for="(entry, idx) in entries" :key="idx" class="pack-item">
      <span class="pack-icon material-symbols-rounded" aria-hidden="true">{{ entry.icon }}</span>
      <div class="pack-text">
        <p class="pack-title" :class="{ 'pack-title--sentence': entry.sentence }">{{ entry.title }}</p>
        <p v-if="entry.detail" class="pack-detail">{{ entry.detail }}</p>
      </div>
    </li>
  </ul>
</template>

<script setup>
import { computed } from 'vue';
import { parseTripItem, tripItemIcon } from '../lib/tripItemEntry';

const props = defineProps({
  items: { type: Array, required: true },
});

// ยาวกว่านี้อัดในครึ่งการ์ดแล้วเป็นก้อนข้อความหลายบรรทัด
const LONG_TEXT = 90;
// ไม่มีหัวข้อให้แยกและยาวเป็นประโยค — ตัวหนาทั้งประโยคอ่านยาก
const SENTENCE = 60;

const entries = computed(() => props.items
  .map((item) => parseTripItem(item))
  .filter((entry) => entry.title)
  .map((entry) => ({
    ...entry,
    icon: tripItemIcon(entry.title) || 'inventory_2',
    sentence: !entry.detail && entry.title.length > SENTENCE,
  })));

const roomy = computed(() => entries.value.some(
  (entry) => entry.detail.length > LONG_TEXT || entry.title.length > LONG_TEXT,
));
</script>

<style scoped>
.pack { list-style: none; margin: 0; padding: 0; overflow: hidden; border: 1px solid #f3f4f6; border-radius: 2rem; background: #fff; }
.pack-item { display: flex; align-items: flex-start; gap: 14px; padding: 16px; }
.pack-item + .pack-item { border-top: 1px solid #f3f4f6; }
.pack-icon { flex: none; display: flex; align-items: center; justify-content: center; width: 44px; height: 44px; border-radius: 12px; background: var(--color-accent-tint); color: var(--color-accent); font-size: 24px; }
/* บรรทัดเดียวอยู่กลางไอคอนพอดี หลายบรรทัดเริ่มจากแนวบนของไอคอน */
.pack-text { flex: 1; min-width: 0; min-height: 44px; display: flex; flex-direction: column; justify-content: center; }
.pack-title { font-size: 1rem; font-weight: 800; line-height: 1.5; color: var(--color-text-dark); overflow-wrap: anywhere; }
.pack-title--sentence { font-weight: 500; line-height: 1.65; color: var(--color-text-mid); }
.pack-detail { margin-top: 2px; font-size: 15px; font-weight: 500; line-height: 1.65; color: var(--color-text-muted); overflow-wrap: anywhere; }

@media (min-width: 640px) {
  .pack-item { gap: 18px; padding: 20px 28px; }
  .pack-icon { width: 48px; height: 48px; border-radius: 14px; font-size: 26px; }
  .pack-text { min-height: 48px; }
  .pack-title { font-size: 1.0625rem; }

  .pack--grid { display: grid; grid-template-columns: 1fr 1fr; }
  /* เส้นคั่นซ้าย-บนทุกช่อง เส้นที่ขอบนอกเลยกรอบออกไปแล้วโดนตัดทิ้ง */
  .pack--grid .pack-item { margin: -1px 0 0 -1px; border-top: 1px solid #f3f4f6; border-left: 1px solid #f3f4f6; }
  .pack--grid .pack-item:last-child:nth-child(odd) { grid-column: 1 / -1; }
}

@media (min-width: 768px) {
  .pack--rows .pack-item { padding-block: 18px 20px; }
  .pack--rows .pack-text { display: grid; grid-template-columns: minmax(0, 15rem) minmax(0, 1fr); column-gap: 28px; align-items: start; align-content: start; }
  /* บรรทัดแรกของทั้งสองช่องอยู่กลางไอคอน ไม่ว่าคำอธิบายจะยาวกี่บรรทัด */
  .pack--rows .pack-title, .pack--rows .pack-detail { margin-top: 0; padding-top: 11px; }
  .pack--rows .pack-title:only-child { grid-column: 1 / -1; }
}
</style>
