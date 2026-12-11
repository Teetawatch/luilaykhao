<template>
  <div v-if="list.length" class="van-photos">
    <!-- แถวรูปเลื่อนซ้าย-ขวา กดรูปไหนก็เปิดดูเต็มจอ -->
    <div class="flex gap-2 overflow-x-auto snap-x snap-mandatory pb-1 -mx-1 px-1" :data-testid="testid">
      <button v-for="(url, i) in list" :key="url + i" type="button" :data-photo="i"
        class="snap-start shrink-0 rounded-2xl overflow-hidden bg-gray-100 focus:outline-none focus:ring-2 focus:ring-emerald-400"
        :class="list.length === 1 ? 'w-full h-44 sm:h-56' : 'w-[78%] sm:w-72 h-40 sm:h-44'"
        :aria-label="$t('ดูรูปรถ {n} จาก {total}', { n: i + 1, total: list.length })"
        @click="open(i)">
        <img :src="url" :alt="alt" class="w-full h-full object-cover" loading="lazy" />
      </button>
    </div>

    <Teleport to="body">
      <div v-if="index !== null" class="fixed inset-0 z-[1000] bg-black/90 flex items-center justify-center" role="dialog" aria-modal="true"
        data-testid="van-photo-viewer" @click.self="close">
        <img :src="list[index]" :alt="alt" class="max-w-[92vw] max-h-[82vh] object-contain rounded-xl" />
        <span class="absolute top-4 left-1/2 -translate-x-1/2 text-white/80 text-sm font-bold">{{ index + 1 }} / {{ list.length }}</span>
        <button type="button" class="viewer-btn top-3 right-3" :aria-label="$t('ปิด')" @click="close">
          <span class="material-symbols-rounded">close</span>
        </button>
        <template v-if="list.length > 1">
          <button type="button" class="viewer-btn left-3 top-1/2 -translate-y-1/2" :aria-label="$t('รูปก่อนหน้า')" @click="step(-1)">
            <span class="material-symbols-rounded">chevron_left</span>
          </button>
          <button type="button" class="viewer-btn right-3 top-1/2 -translate-y-1/2" :aria-label="$t('รูปถัดไป')" @click="step(1)">
            <span class="material-symbols-rounded">chevron_right</span>
          </button>
        </template>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, onBeforeUnmount, ref } from 'vue';

/** รูปรถของเหมารถตู้ — แพ็กเกจ (ก่อนขอเหมา) หรือรถคันจริงที่จัดให้แล้ว */
const props = defineProps({
  photos: { type: Array, default: () => [] },
  alt: { type: String, default: '' },
  testid: { type: String, default: 'van-photos' },
});

const list = computed(() => (props.photos || []).filter((url) => typeof url === 'string' && url.trim() !== ''));
const index = ref(null);

function onKey(e) {
  if (index.value === null) return;
  if (e.key === 'Escape') close();
  else if (e.key === 'ArrowRight') step(1);
  else if (e.key === 'ArrowLeft') step(-1);
}

function open(i) {
  index.value = i;
  window.addEventListener('keydown', onKey);
}

function close() {
  index.value = null;
  window.removeEventListener('keydown', onKey);
}

function step(dir) {
  const n = list.value.length;
  index.value = (index.value + dir + n) % n;
}

onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<style scoped>
.viewer-btn {
  position: absolute;
  width: 44px;
  height: 44px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.14);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
}
.viewer-btn:hover { background: rgba(255, 255, 255, 0.24); }
</style>
