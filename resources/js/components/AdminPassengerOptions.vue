<template>
  <!-- ตัวเลือกของทริปที่ผู้เดินทางคนนี้เลือก (จองแทนลูกค้า / แก้ใบจอง) — เว้นว่างได้ แปลว่ายังไม่ระบุ -->
  <div v-if="groups?.length" class="po-grid">
    <label v-for="group in groups" :key="group.id" class="po-field">
      <span>{{ group.name }}</span>
      <select :value="selectedId(group)" @change="pick(group, $event.target.value)">
        <option value="">ยังไม่ระบุ</option>
        <option v-if="closedHeld(group)" :value="closedHeld(group).choice_id">
          {{ closedHeld(group).choice_name }} · {{ priceLabel(closedHeld(group).price) }} · ปิดรับแล้ว
        </option>
        <option v-for="choice in group.choices" :key="choice.id" :value="choice.id"
          :disabled="choice.is_sold_out && !isHeld(choice.id)">
          {{ choice.name }} · {{ priceLabel(heldPrice(choice.id) ?? choice.price) }}
          <template v-if="choice.is_sold_out"> · เต็มแล้ว</template>
          <template v-else-if="choice.available !== null"> · เหลือ {{ choice.available }}</template>
        </option>
      </select>
    </label>
  </div>
</template>

<script setup>
import { withChoice } from '../lib/tripOptions';

const props = defineProps({
  groups: { type: Array, default: () => [] },
  modelValue: { type: Array, default: () => [] },
  // สิ่งที่ใบจองถืออยู่ก่อนแก้ (passengers[].options) — ราคาที่ตกลงไว้แล้วไม่เปลี่ยนตามราคาใหม่
  held: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue']);

const isHeld = (id) => props.held.some((option) => option.choice_id === id);
const heldPrice = (id) => props.held.find((option) => option.choice_id === id)?.price;
const closedHeld = (group) => props.held.find(
  (option) => option.group_id === group.id && option.choice_id && !group.choices.some((choice) => choice.id === option.choice_id),
);

function selectedId(group) {
  const ids = [...group.choices.map((choice) => choice.id), closedHeld(group)?.choice_id];
  return props.modelValue.find((id) => ids.includes(id)) ?? '';
}

function pick(group, value) {
  const closed = closedHeld(group)?.choice_id;
  emit('update:modelValue', withChoice(group, props.modelValue.filter((id) => id !== closed), Number(value) || null));
}

const priceLabel = (price) => (Number(price) > 0 ? `+฿${Number(price).toLocaleString('th-TH')}` : 'ไม่บวกเพิ่ม');
</script>

<style scoped>
.po-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; }
.po-field { display: flex; flex-direction: column; gap: 6px; font-size: 14px; font-weight: 600; color: #374151; min-width: 0; }
.po-field select {
  width: 100%; height: 42px; padding: 0 12px; border: 1px solid #d1d5db; border-radius: 10px;
  background: #fff; color: #111827; font: inherit; font-weight: 400; font-size: 14px;
}
.po-field select:focus { outline: 2px solid var(--color-accent); outline-offset: -1px; }
</style>
