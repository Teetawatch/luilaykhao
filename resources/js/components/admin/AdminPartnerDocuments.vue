<template>
  <div class="pd">
    <div class="pd-head">
      <b><i class="fas fa-id-card"></i> เอกสารรับเงิน</b>
      <span v-if="termsVersion" class="pd-terms">ยอมรับกติกาฉบับ {{ termsVersion }}<template v-if="termsAt"> · {{ date(termsAt) }}</template></span>
    </div>
    <div class="pd-grid">
      <a v-for="d in docs" :key="d.key" :href="d.url || undefined" target="_blank" rel="noopener" class="pd-card" :class="{ missing: !d.url }">
        <img v-if="d.url" :src="d.url" :alt="d.label" loading="lazy" />
        <span v-else class="pd-empty"><i class="fas fa-circle-exclamation"></i> ยังไม่ได้ส่ง</span>
        <span class="pd-label">{{ d.label }}</span>
      </a>
    </div>
    <p class="pd-hint">ตรวจว่าชื่อบัญชีตรงกับชื่อบนบัตรก่อนโอน · ลิงก์รูปหมดอายุใน 30 นาที ปิดแล้วเปิดใหม่ถ้ารูปไม่ขึ้น</p>
  </div>
</template>

<script setup>
import { computed } from 'vue';

// รูปบัตรประชาชน + หน้าสมุดบัญชีของพาร์ทเนอร์ (ลิงก์ลงชื่ออายุสั้นจาก MediaDisk::privateUrl)
// ใช้ในรายละเอียดใบสมัคร (AdminPartnerApplications) และลิ้นชักพาร์ทเนอร์ (PartnersPage)

const props = defineProps({
  images: { type: Object, default: () => ({}) },
  termsVersion: { type: String, default: null },
  termsAt: { type: String, default: null },
});

const docs = computed(() => [
  { key: 'id', label: 'บัตรประชาชน', url: props.images?.id_card_image_url },
  { key: 'book', label: 'หน้าสมุดบัญชี', url: props.images?.bank_book_image_url },
]);

function date(iso) {
  const d = new Date(iso);
  return Number.isNaN(d.getTime()) ? '' : d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
}
</script>

<style scoped>
.pd { border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px; margin: 12px 0; background: #fafafa; }
.pd-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 13px; color: #1f2937; }
.pd-terms { font-size: 12px; color: #6b7280; }
.pd-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-top: 10px; }
.pd-card { display: flex; flex-direction: column; border: 1px solid #e5e7eb; border-radius: 10px; overflow: hidden; background: #fff; text-decoration: none; color: #374151; }
.pd-card img { width: 100%; height: 130px; object-fit: cover; background: #f3f4f6; }
.pd-card.missing { border-style: dashed; border-color: #f59e0b; }
.pd-empty { height: 130px; display: flex; align-items: center; justify-content: center; gap: 6px; font-size: 13px; color: #b45309; }
.pd-label { padding: 6px 8px; font-size: 12px; font-weight: 700; }
.pd-hint { margin: 8px 0 0; font-size: 12px; color: #6b7280; }
</style>
