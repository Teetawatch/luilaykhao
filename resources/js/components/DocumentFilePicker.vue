<template>
  <div class="mt-2">
    <!-- ถ่ายรูปเป็นทางหลัก: ไฟล์เล็ก อ่านง่าย และมือถือเปิดกล้องให้เลือกได้ทันที -->
    <label
      class="flex items-center justify-center gap-2 w-full py-3 rounded-2xl border-2 border-dashed border-violet-200 bg-white text-violet-600 font-bold text-sm cursor-pointer hover:border-violet-400 transition-all"
      :class="working ? 'opacity-60 pointer-events-none' : ''">
      <span class="material-symbols-rounded text-[18px]">{{ working ? 'hourglass_top' : 'photo_camera' }}</span>
      {{ working
        ? (shrinking ? $t('กำลังย่อไฟล์...') : (busyText || $t('กำลังอัปโหลด...')))
        : (hasFiles ? $t('ถ่ายรูปหรือเลือกรูปเพิ่ม') : $t('ถ่ายรูป / เลือกรูปเอกสาร')) }}
      <input type="file" class="hidden" accept="image/*" :multiple="multiple" :disabled="working"
        @change="onChange" />
    </label>
    <label v-if="!working"
      class="mt-1.5 flex items-center justify-center gap-1 py-1 text-xs font-bold text-gray-500 hover:text-violet-600 cursor-pointer transition-colors">
      <span class="material-symbols-rounded text-[16px]">picture_as_pdf</span>
      {{ $t('มีเป็นไฟล์ PDF? แนบ PDF ได้ (ไฟล์ใหญ่ระบบย่อให้อัตโนมัติ)') }}
      <input type="file" class="hidden" accept=".pdf,application/pdf" :multiple="multiple"
        @change="onChange" />
    </label>
  </div>
</template>

<script setup>
/**
 * ปุ่มแนบเอกสาร — ถ่ายรูป/เลือกรูปเป็นปุ่มหลัก PDF เป็นทางรอง
 *
 * ย่อไฟล์ในเครื่องก่อนส่งต่อเสมอ (lib/shrinkDocument) แล้วส่งออกเฉพาะไฟล์ที่ผ่าน
 * ชนิด/ขนาดแล้ว ผ่าน `picked` — หน้าที่ใช้ไม่ต้องรู้เรื่องย่อไฟล์เลย
 */
import { computed, ref } from 'vue';
import { $t } from '@/i18n';
import { useToast } from '../lib/toast';
import { MAX_SOURCE_MB, isPdfFile, shrinkDocument } from '../lib/shrinkDocument';

const props = defineProps({
  // หน้าที่ใช้กำลังอัปโหลดอยู่ — ปิดปุ่มไว้ก่อน
  busy: { type: Boolean, default: false },
  busyText: { type: String, default: '' },
  hasFiles: { type: Boolean, default: false },
  multiple: { type: Boolean, default: false },
  maxSizeMb: { type: Number, default: 10 },
});

const emit = defineEmits(['picked']);

const toast = useToast();
const shrinking = ref(false);
const working = computed(() => props.busy || shrinking.value);

async function onChange(event) {
  const picked = Array.from(event.target.files || []);
  // ล้าง input ทันที ไม่งั้นเลือกไฟล์ชื่อเดิมซ้ำจะไม่ยิง change อีก
  event.target.value = '';
  if (!picked.length || working.value) return;

  shrinking.value = true;
  const ready = [];
  try {
    for (const file of picked) {
      if (!file.type.startsWith('image/') && !isPdfFile(file)) {
        toast.error($t('"{name}" ไม่ใช่ไฟล์รูปภาพหรือ PDF', { name: file.name }));
        continue;
      }
      if (file.size > MAX_SOURCE_MB * 1024 * 1024) {
        toast.error($t('"{name}" ใหญ่เกิน {MAX_DOC_MB} MB', { name: file.name, MAX_DOC_MB: MAX_SOURCE_MB }));
        continue;
      }
      const small = await shrinkDocument(file);
      if (small.size > props.maxSizeMb * 1024 * 1024) {
        toast.error($t('"{name}" ใหญ่เกิน {MAX_DOC_MB} MB', { name: file.name, MAX_DOC_MB: props.maxSizeMb }));
        continue;
      }
      ready.push(small);
    }
  } finally {
    shrinking.value = false;
  }

  if (ready.length) emit('picked', ready);
}
</script>
