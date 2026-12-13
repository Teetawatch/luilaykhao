<template>
  <Teleport to="body">
    <!-- มือถือ = แผ่นเลื่อนขึ้นจากล่าง, จอใหญ่ = กล่องกลางจอ — แถบปลายทางเลื่อนแนวนอนได้
         (overflow-x-auto) ป๊อปโอเวอร์ที่ผูกกับปุ่มจะโดนตัดขอบ จึงลอยเป็นชั้นของตัวเอง -->
    <div v-if="open" class="fixed inset-0 z-50 flex items-end sm:items-center sm:justify-center sm:p-6"
      role="dialog" aria-modal="true" :aria-label="$t('เลือกจังหวัด')" @keydown.esc="$emit('close')">
      <div class="absolute inset-0 bg-black/40" @click="$emit('close')"></div>

      <div class="relative w-full sm:max-w-2xl bg-white rounded-t-[1.75rem] sm:rounded-[1.25rem] max-h-[85vh] sm:max-h-[80vh] flex flex-col picker-in">
        <div class="px-5 sm:px-6 pt-5 pb-4 border-b border-gray-100 shrink-0">
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-extrabold text-[var(--color-text-dark)]">{{ $t('เลือกจังหวัด') }}</h2>
            <button type="button" @click="$emit('close')" :aria-label="$t('ปิด')"
              class="w-9 h-9 rounded-full bg-[var(--color-sand)] flex items-center justify-center cursor-pointer">
              <span class="material-symbols-rounded text-[20px]">close</span>
            </button>
          </div>
          <div class="relative">
            <span class="material-symbols-rounded absolute left-4 top-1/2 -translate-y-1/2 text-gray-400 text-[20px]">search</span>
            <!-- text-base: เล็กกว่า 16px ซาฟารีบน iOS จะซูมหน้าจอตอนพิมพ์ -->
            <input ref="searchInput" v-model="query" type="text" :placeholder="$t('ค้นหาจังหวัด')"
              :aria-label="$t('ค้นหาจังหวัด')"
              class="w-full bg-[var(--color-sand)] border border-transparent rounded-full pl-12 pr-4 py-3 text-base font-medium text-[var(--color-text-dark)] placeholder:text-gray-400 outline-none focus:bg-white focus:border-[var(--color-accent)] transition-colors" />
          </div>
        </div>

        <div class="overflow-y-auto px-5 sm:px-6 py-5">
          <!-- ค้นหาอยู่ = รายการเดียวเรียบ ๆ ไม่ต้องแบ่งภาค -->
          <template v-if="query.trim()">
            <div v-if="matches.length" class="grid grid-cols-2 sm:grid-cols-3 gap-2">
              <button v-for="p in matches" :key="p.key" type="button" @click="pick(p.key)"
                :aria-pressed="selected === p.key" :class="cellClass(selected === p.key)">
                <span class="truncate">{{ p.label }}</span>
                <span class="shrink-0 text-[11px] font-black tabular-nums opacity-60">{{ p.count }}</span>
              </button>
            </div>
            <p v-else class="text-center text-sm font-medium text-[var(--color-text-muted)] py-10">
              {{ $t('ยังไม่มีทริปในจังหวัดที่ค้นหา') }}
            </p>
          </template>

          <template v-else>
            <button type="button" @click="pick('')" :aria-pressed="!selected"
              class="w-full mb-6" :class="cellClass(!selected)">
              <span class="inline-flex items-center gap-2">
                <span class="material-symbols-rounded text-[18px]">public</span>
                {{ $t('ทุกจังหวัด') }}
              </span>
              <span class="shrink-0 text-[11px] font-black tabular-nums opacity-60">{{ total }}</span>
            </button>

            <!-- มากสุดก่อน (API เรียงตามจำนวนทริปมาแล้ว) โชว์เมื่อมีจังหวัดให้เลือกพอจะ "ยอดนิยม" -->
            <section v-if="popular.length" class="mb-7">
              <h3 class="text-xs font-extrabold tracking-[0.14em] uppercase text-[var(--color-text-muted)] mb-3">
                {{ $t('จังหวัดยอดนิยม') }}
              </h3>
              <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                <button v-for="p in popular" :key="p.key" type="button" @click="pick(p.key)"
                  :aria-pressed="selected === p.key" :class="cellClass(selected === p.key)">
                  <span class="truncate">{{ p.label }}</span>
                  <span class="shrink-0 text-[11px] font-black tabular-nums opacity-60">{{ p.count }}</span>
                </button>
              </div>
            </section>

            <section v-for="group in groups" :key="group.key" class="mb-6 last:mb-0">
              <h3 class="text-sm font-extrabold text-[var(--color-text-dark)] mb-3 flex items-center gap-2">
                <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">{{ regionIcons[group.key] || 'place' }}</span>
                {{ group.label }}
                <span class="text-xs font-bold text-[var(--color-text-muted)] tabular-nums">
                  {{ $t('{count} ทริป', { count: group.count }) }}
                </span>
              </h3>
              <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                <button v-for="p in group.items" :key="p.key" type="button" @click="pick(p.key)"
                  :aria-pressed="selected === p.key" :class="cellClass(selected === p.key)">
                  <span class="truncate">{{ p.label }}</span>
                  <span class="shrink-0 text-[11px] font-black tabular-nums opacity-60">{{ p.count }}</span>
                </button>
              </div>
            </section>
          </template>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
/**
 * แผ่นเลือกจังหวัดของหน้ารวมทริป — รับรายการจาก trips/destinations
 * (domestic.provinces: key, label, region, region_label, count) แสดงเฉพาะจังหวัด
 * ที่มีทริปอยู่จริง จะได้ไม่มีตัวเลือกที่กดแล้วเจอหน้าว่าง
 */
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps({
  open: { type: Boolean, default: false },
  provinces: { type: Array, default: () => [] },
  selected: { type: String, default: '' },
});

const emit = defineEmits(['pick', 'close']);

// ลำดับภาคเดียวกับ Place::REGIONS (เหนือลงใต้) — คนไทยไล่หาแบบนี้
const regionOrder = ['north', 'northeast', 'central', 'east', 'west', 'south'];
const regionIcons = {
  north: 'filter_hdr', northeast: 'grass', central: 'apartment',
  east: 'waves', west: 'forest', south: 'beach_access',
};

const query = ref('');
const searchInput = ref(null);

watch(() => props.open, (open) => {
  if (!open) return;
  query.value = '';
  // จอใหญ่โฟกัสช่องค้นหาให้เลย มือถือไม่ทำ เพราะคีย์บอร์ดจะเด้งขึ้นมาบังรายการ
  if (window.matchMedia?.('(min-width: 640px)').matches) {
    nextTick(() => searchInput.value?.focus());
  }
});

const total = computed(() => props.provinces.reduce((sum, p) => sum + p.count, 0));

// ยอดนิยมมีความหมายเมื่อมีจังหวัดมากพอ ถ้ามีไม่กี่จังหวัดก็ซ้ำกับรายการภาคด้านล่างเฉย ๆ
const popular = computed(() => (props.provinces.length > 8 ? props.provinces.slice(0, 6) : []));

const groups = computed(() => {
  const byRegion = new Map();
  for (const p of props.provinces) {
    const key = p.region || 'other';
    if (!byRegion.has(key)) byRegion.set(key, { key, label: p.region_label, count: 0, items: [] });
    const group = byRegion.get(key);
    group.count += p.count;
    group.items.push(p);
  }
  const rank = (key) => {
    const i = regionOrder.indexOf(key);
    return i === -1 ? regionOrder.length : i;
  };
  return [...byRegion.values()]
    .sort((a, b) => rank(a.key) - rank(b.key))
    // ในภาคเรียงตามชื่อ หาง่ายกว่าเรียงตามจำนวน (จำนวนมีให้ดูใน "ยอดนิยม" แล้ว)
    .map(g => ({ ...g, items: [...g.items].sort((a, b) => a.label.localeCompare(b.label, 'th')) }));
});

// ค้นได้ทั้งชื่อตามภาษาที่เปิดอยู่และคีย์ (chiang-mai) — หน้าไทยพิมพ์ "chiang" ก็เจอ
const matches = computed(() => {
  const q = query.value.trim().toLowerCase();
  const compact = q.replace(/[\s-]+/g, '');
  return props.provinces.filter(p =>
    p.label.toLowerCase().includes(q) || p.key.replace(/-/g, '').includes(compact));
});

function pick(key) {
  emit('pick', key);
}

function cellClass(active) {
  return [
    'flex items-center justify-between gap-2 rounded-xl border px-3.5 py-3 text-sm font-bold text-left transition-colors duration-200 cursor-pointer',
    active
      ? 'bg-[var(--color-accent)] border-[var(--color-accent)] text-white'
      : 'bg-white border-gray-200 text-[var(--color-text-mid)] hover:border-[var(--color-accent)]',
  ];
}
</script>

<style scoped>
@keyframes sheetUp {
  from { transform: translateY(100%); }
  to { transform: translateY(0); }
}

@keyframes popIn {
  from { opacity: 0; transform: translateY(12px) scale(0.98); }
  to { opacity: 1; transform: none; }
}

.picker-in {
  animation: sheetUp 0.3s cubic-bezier(0.16, 1, 0.3, 1);
}

@media (min-width: 640px) {
  .picker-in {
    animation: popIn 0.25s cubic-bezier(0.16, 1, 0.3, 1);
  }
}

@media (prefers-reduced-motion: reduce) {
  .picker-in {
    animation: none;
  }
}
</style>
