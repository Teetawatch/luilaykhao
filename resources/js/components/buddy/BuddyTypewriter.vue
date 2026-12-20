<template>
  <div class="buddy-rich" v-html="html"></div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { renderBuddyText } from './buddyText';

/**
 * พิมพ์คำตอบทีละนิด — คำตอบมาจากเซิร์ฟเวอร์ทั้งก้อน (ไม่ได้สตรีมโทเคน) จึงค่อย ๆ
 * เผยให้อ่านตามทัน ยาวแค่ไหนก็จบใน ~1.4 วินาที กดที่ข้อความเพื่อข้ามได้
 */
const props = defineProps({
  text: { type: String, default: '' },
  typing: { type: Boolean, default: false },
});
const emit = defineEmits(['done', 'tick']);

// นับเป็นตัวอักษรจริง (อีโมจิไม่ถูกผ่าครึ่งระหว่างพิมพ์)
const chars = computed(() => Array.from(props.text));
const shown = ref(props.typing ? 0 : chars.value.length);
let timer = null;

const reduceMotion = typeof window !== 'undefined'
  && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

function stop() {
  if (timer) clearInterval(timer);
  timer = null;
}

function finish() {
  stop();
  shown.value = chars.value.length;
  emit('done');
}

function start() {
  stop();
  if (!props.typing || reduceMotion) {
    finish();
    return;
  }
  const total = chars.value.length;
  const step = Math.max(2, Math.ceil(total / 70));
  timer = setInterval(() => {
    shown.value = Math.min(total, shown.value + step);
    emit('tick');
    if (shown.value >= total) finish();
  }, 20);
}

const html = computed(() => renderBuddyText(chars.value.slice(0, shown.value).join(''), shown.value < chars.value.length));

watch(() => props.text, () => {
  shown.value = props.typing ? 0 : chars.value.length;
  start();
});

onMounted(start);
onBeforeUnmount(stop);

defineExpose({ finish });
</script>
