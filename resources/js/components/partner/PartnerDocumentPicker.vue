<template>
  <div class="grid gap-3 sm:grid-cols-2">
    <label
      v-for="slot in slots"
      :key="slot.key"
      class="relative flex cursor-pointer flex-col items-center justify-center overflow-hidden rounded-2xl border-2 border-dashed p-3 text-center transition"
      :class="previews[slot.key] || has[slot.has] ? 'border-[var(--color-accent)]/40 bg-[#F4F7F5]' : 'border-gray-200 hover:border-[var(--color-accent)]/60'"
    >
      <input type="file" accept="image/*,application/pdf" class="sr-only" @change="pick(slot.key, $event)" />
      <img v-if="previews[slot.key]" :src="previews[slot.key]" alt="" class="h-28 w-full rounded-xl object-cover" />
      <span v-else class="material-symbols-rounded text-[34px]" :class="has[slot.has] ? 'text-[var(--color-accent)]' : 'text-[#889696]'">
        {{ has[slot.has] ? 'task_alt' : slot.icon }}
      </span>
      <span class="mt-2 text-sm font-bold text-[#1a1c1c]">{{ slot.title }} <span v-if="required(slot)" class="text-red-500">*</span></span>
      <span class="mt-0.5 text-xs text-[var(--color-text-muted)]">{{ slot.hint }}</span>
      <span class="mt-1 text-xs font-bold text-[var(--color-accent)]">
        {{ previews[slot.key] ? 'เปลี่ยนรูป' : has[slot.has] ? 'แนบไว้แล้ว · แตะเพื่อเปลี่ยน' : 'แตะเพื่อแนบรูป' }}
      </span>
    </label>
  </div>
</template>

<script setup>
import { onBeforeUnmount, reactive } from 'vue';
import { shrinkDocument } from '../../lib/shrinkDocument';
import { useToast } from '../../lib/toast';

// รูปบัตรประชาชน + หน้าสมุดบัญชีของพาร์ทเนอร์ช่วยขาย (ใบสมัคร และ "เอกสารรับเงิน" ในหน้าพาร์ทเนอร์)
// ย่อรูป/แปลง PDF เป็น JPEG ก่อนส่งด้วย shrinkDocument · หน้าพาร์ทเนอร์เป็นภาษาไทยอย่างเดียวโดยตั้งใจ

const props = defineProps({
  // ที่ส่งไว้แล้วบนเซิร์ฟเวอร์ { id_card: bool, bank_book: bool } — มีแล้วไม่บังคับแนบซ้ำ
  has: { type: Object, default: () => ({}) },
  // บังคับแนบหน้าสมุดบัญชีใหม่แม้มีอยู่แล้ว (เปลี่ยนบัญชี)
  needNewBankBook: { type: Boolean, default: false },
});
const files = defineModel({ type: Object, default: () => ({}) });

const toast = useToast();
const previews = reactive({});

const slots = [
  { key: 'id_card_image', has: 'id_card', icon: 'badge', title: 'รูปบัตรประชาชน', hint: 'ด้านหน้า เห็นชื่อและเลขบัตรชัด' },
  { key: 'bank_book_image', has: 'bank_book', icon: 'account_balance', title: 'หน้าสมุดบัญชี', hint: 'หน้าที่มีชื่อและเลขบัญชี ชื่อเดียวกับบัตร' },
];

function required(slot) {
  if (slot.key === 'bank_book_image' && props.needNewBankBook) return true;
  return !props.has[slot.has];
}

async function pick(key, event) {
  const file = event.target.files?.[0];
  event.target.value = '';
  if (!file) return;
  let shrunk = file;
  try {
    shrunk = await shrinkDocument(file);
  } catch {
    shrunk = file;
  }
  if (shrunk.size > 10 * 1024 * 1024) {
    toast.error('ไฟล์ใหญ่เกิน 10MB');
    return;
  }
  if (previews[key]) URL.revokeObjectURL(previews[key]);
  previews[key] = URL.createObjectURL(shrunk);
  files.value = { ...files.value, [key]: shrunk };
}

function missing() {
  return slots.filter((s) => required(s) && !files.value?.[s.key]).map((s) => s.title);
}

function clear() {
  Object.values(previews).forEach((u) => u && URL.revokeObjectURL(u));
  Object.keys(previews).forEach((k) => delete previews[k]);
  files.value = {};
}

defineExpose({ missing, clear });
onBeforeUnmount(() => Object.values(previews).forEach((u) => u && URL.revokeObjectURL(u)));
</script>
