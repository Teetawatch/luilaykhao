<template>
  <!-- กลุ่มตัวเลือกของทริป (ตั๋วเครื่องบิน / เอทีวี) — ดู TripOptionService -->
  <div class="to-panel">
    <div class="to-head">
      <div>
        <h3 class="to-title"><span class="material-symbols-rounded">rule</span> ตัวเลือกตอนจอง</h3>
        <p class="to-sub">
          สิ่งที่ผู้เดินทางแต่ละคน<strong>เลือกได้คนละหนึ่งข้อ</strong> เช่น ไม่รวม / รวมตั๋วเครื่องบิน
          ลูกค้าที่จองผ่านเว็บไม่เลือกก็จองได้ ระบบจะขึ้นว่า "ยังไม่ระบุ" และไม่บวกเงินเพิ่ม
          ราคาที่ใส่คือส่วนที่<strong>บวกเพิ่มต่อคน</strong>จากราคาทริป ข้อที่ไม่คิดเงินใส่ 0
          ปรับราคาหรือจำนวนเฉพาะรอบได้ที่หน้ารอบเดินทาง
        </p>
      </div>
    </div>

    <div v-if="error" class="to-error"><span class="material-symbols-rounded">error</span> {{ error }}</div>
    <p v-if="loading" class="to-empty">กำลังโหลด…</p>

    <template v-else-if="loaded">
      <p v-if="!groups.length" class="to-empty">ทริปนี้ยังไม่มีตัวเลือก ลูกค้าจองได้ตามปกติ</p>

      <section v-for="(group, gi) in groups" :key="group.key" :class="['to-group', { off: !group.is_active }]">
        <div class="to-group-head">
          <div class="to-field grow">
            <label :for="`to-name-${group.key}`">ชื่อกลุ่ม</label>
            <input :id="`to-name-${group.key}`" v-model="group.name" type="text" maxlength="120" class="to-input" placeholder="เช่น ตั๋วเครื่องบิน" />
          </div>
          <div class="to-tools">
            <label class="to-check"><input v-model="group.is_active" type="checkbox" /> เปิดใช้</label>
            <button type="button" class="to-icon" :disabled="gi === 0" title="เลื่อนขึ้น" aria-label="เลื่อนกลุ่มขึ้น" @click="move(groups, gi, -1)">
              <span class="material-symbols-rounded">arrow_upward</span>
            </button>
            <button type="button" class="to-icon" :disabled="gi === groups.length - 1" title="เลื่อนลง" aria-label="เลื่อนกลุ่มลง" @click="move(groups, gi, 1)">
              <span class="material-symbols-rounded">arrow_downward</span>
            </button>
            <button type="button" class="to-icon danger" title="ลบกลุ่ม" aria-label="ลบกลุ่ม" @click="removeGroup(gi)">
              <span class="material-symbols-rounded">delete</span>
            </button>
          </div>
        </div>

        <div class="to-field">
          <label :for="`to-desc-${group.key}`">คำอธิบาย <small>(ไม่บังคับ)</small></label>
          <input :id="`to-desc-${group.key}`" v-model="group.description" type="text" maxlength="500" class="to-input" placeholder="เช่น บินไป-กลับ กรุงเทพ–ฮานอย รวมกระเป๋า 20 กก." />
        </div>

        <ul class="to-choices">
          <li v-for="(choice, ci) in group.choices" :key="choice.key" :class="['to-choice', { off: !choice.is_active }]">
            <div class="to-field name">
              <label :for="`to-c-${choice.key}`">ตัวเลือกที่ {{ ci + 1 }}</label>
              <input :id="`to-c-${choice.key}`" v-model="choice.name" type="text" maxlength="120" class="to-input" placeholder="เช่น รวมตั๋วเครื่องบิน" />
            </div>
            <div class="to-field price">
              <label :for="`to-p-${choice.key}`">บวกเพิ่ม (฿/คน)</label>
              <input :id="`to-p-${choice.key}`" v-model="choice.price" type="number" min="0" step="1" inputmode="decimal" class="to-input" placeholder="0" />
            </div>
            <div class="to-field cap">
              <label :for="`to-q-${choice.key}`">รับได้ (คน/รอบ)</label>
              <input :id="`to-q-${choice.key}`" v-model="choice.capacity" type="number" min="1" step="1" inputmode="numeric" class="to-input" placeholder="ไม่จำกัด" />
            </div>
            <div class="to-field note">
              <label :for="`to-n-${choice.key}`">หมายเหตุ <small>(ไม่บังคับ)</small></label>
              <input :id="`to-n-${choice.key}`" v-model="choice.note" type="text" maxlength="300" class="to-input" placeholder="เช่น นั่ง 2 คนต่อคัน" />
            </div>
            <div class="to-tools">
              <label class="to-check"><input v-model="choice.is_active" type="checkbox" /> เปิดใช้</label>
              <button type="button" class="to-icon" :disabled="ci === 0" title="เลื่อนขึ้น" aria-label="เลื่อนตัวเลือกขึ้น" @click="move(group.choices, ci, -1)">
                <span class="material-symbols-rounded">arrow_upward</span>
              </button>
              <button type="button" class="to-icon" :disabled="ci === group.choices.length - 1" title="เลื่อนลง" aria-label="เลื่อนตัวเลือกลง" @click="move(group.choices, ci, 1)">
                <span class="material-symbols-rounded">arrow_downward</span>
              </button>
              <button type="button" class="to-icon danger" :disabled="group.choices.length === 1" title="ลบตัวเลือก" aria-label="ลบตัวเลือก" @click="group.choices.splice(ci, 1)">
                <span class="material-symbols-rounded">close</span>
              </button>
            </div>
          </li>
        </ul>

        <p v-if="allPriced(group)" class="to-warn">
          <span class="material-symbols-rounded">info</span>
          ทุกข้อในกลุ่มนี้คิดเงินเพิ่ม ลูกค้าจะจ่ายมากกว่าราคาทริปที่โชว์เสมอ — ปกติควรมีหนึ่งข้อเป็น 0
        </p>

        <button type="button" class="to-btn ghost small" :disabled="group.choices.length >= 20" @click="group.choices.push(newChoice())">
          <span class="material-symbols-rounded">add</span> เพิ่มตัวเลือก
        </button>
      </section>

      <div class="to-foot">
        <button type="button" class="to-btn ghost" :disabled="groups.length >= 10" @click="addGroup()">
          <span class="material-symbols-rounded">add</span> เพิ่มกลุ่มตัวเลือก
        </button>
        <button type="button" class="to-btn" :disabled="saving || !dirty" @click="save()">
          {{ saving ? 'กำลังบันทึก…' : dirty ? 'บันทึกตัวเลือก' : 'บันทึกแล้ว' }}
        </button>
      </div>
      <p class="to-note">แก้หรือลบตัวเลือกไม่กระทบใบจองเก่า ใบเก่ายังเก็บชื่อและราคาตอนที่จองไว้</p>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { onBeforeRouteLeave } from 'vue-router';
import api from '../lib/axios';
import { apiErrorMessage } from '../lib/apiError';
import { useToast } from '../lib/toast';

const props = defineProps({
  tripId: { type: Number, required: true },
});

const toast = useToast();
const groups = ref([]);
const savedState = ref('[]');
const loading = ref(false);
const loaded = ref(false);
const saving = ref(false);
const error = ref('');

let nextKey = 0;
const key = () => `k${++nextKey}`;
const newChoice = (price = '') => ({ key: key(), id: null, name: '', note: '', price, capacity: '', is_active: true });

const url = () => `/admin/trips/${props.tripId}/option-groups`;
const blank = (value) => value === '' || value === null || value === undefined;

const payload = () => groups.value.map((group) => ({
  id: group.id,
  name: group.name.trim(),
  description: group.description?.trim() || null,
  is_active: group.is_active,
  choices: group.choices.map((choice) => ({
    id: choice.id,
    name: choice.name.trim(),
    note: choice.note?.trim() || null,
    price: blank(choice.price) ? 0 : Number(choice.price),
    capacity: blank(choice.capacity) ? null : Number(choice.capacity),
    is_active: choice.is_active,
  })),
}));
const dirty = computed(() => JSON.stringify(payload()) !== savedState.value);

function fill(rows) {
  groups.value = rows.map((group) => ({
    ...group,
    key: key(),
    description: group.description || '',
    choices: group.choices.map((choice) => ({ ...choice, key: key(), note: choice.note || '', capacity: choice.capacity ?? '' })),
  }));
  savedState.value = JSON.stringify(payload());
}

async function load() {
  loading.value = true;
  error.value = '';
  try {
    fill((await api.get(url())).data.data);
    loaded.value = true;
  } catch (e) {
    error.value = apiErrorMessage(e, 'โหลดตัวเลือกไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

/** บันทึกสำเร็จ = true — หน้าแก้ทริปเรียกก่อนบันทึกทริปด้วย */
async function save() {
  saving.value = true;
  error.value = '';
  try {
    const res = await api.put(url(), { groups: payload() });
    fill(res.data.data);
    toast.success(res.data.message || 'บันทึกตัวเลือกของทริปแล้ว');
    return true;
  } catch (e) {
    error.value = apiErrorMessage(e, 'บันทึกตัวเลือกไม่สำเร็จ');
    toast.error(error.value);
    return false;
  } finally {
    saving.value = false;
  }
}

function addGroup() {
  // ข้อแรกเป็น 0 ไว้ให้ — ราคาทริปที่โชว์คือราคาของข้อที่ถูกที่สุด
  groups.value.push({ key: key(), id: null, name: '', description: '', is_active: true, choices: [newChoice(0), newChoice()] });
}

function removeGroup(index) {
  const group = groups.value[index];
  if (group.id && !window.confirm(`ลบกลุ่ม "${group.name}"? มีผลเมื่อกดบันทึก ใบจองเก่ายังเห็นตัวเลือกเดิม`)) return;
  groups.value.splice(index, 1);
}

function move(list, index, step) {
  const [item] = list.splice(index, 1);
  list.splice(index + step, 0, item);
}

function allPriced(group) {
  const open = group.choices.filter((choice) => choice.is_active);
  return group.is_active && open.length > 0 && open.every((choice) => Number(choice.price) > 0);
}

// ออกจากหน้าทั้งที่ยังไม่ได้บันทึก = ตัวเลือกที่พิมพ์ไว้หายหมด ต้องถามก่อน
onBeforeRouteLeave(() => !dirty.value || window.confirm('ยังไม่ได้บันทึกตัวเลือกของทริป ออกจากหน้านี้เลยไหม'));

defineExpose({ dirty, save });

onMounted(load);
</script>

<style scoped>
.to-panel { display: flex; flex-direction: column; gap: 16px; }
.to-title { display: flex; align-items: center; gap: 8px; font-size: 20px; font-weight: 700; color: #111827; margin: 0; }
.to-title .material-symbols-rounded { color: var(--color-accent); }
.to-sub { margin: 4px 0 0; font-size: 14px; color: #6b7280; max-width: 720px; line-height: 1.6; }
.to-group { display: flex; flex-direction: column; gap: 14px; border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; }
.to-group.off, .to-choice.off { background: #f9fafb; }
.to-group-head { display: flex; gap: 12px; align-items: flex-end; }
.to-field { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.to-field.grow { flex: 1; }
.to-field label { font-size: 13px; font-weight: 600; color: #374151; }
.to-field small { font-weight: 400; color: #6b7280; }
.to-input {
  width: 100%; height: 42px; padding: 0 12px; border: 1px solid #e5e7eb; border-radius: 10px;
  background: #fff; color: #111827; font: inherit; font-size: 15px;
}
.to-input:focus { outline: 2px solid var(--color-accent); outline-offset: -1px; }
.to-choices { list-style: none; margin: 0; padding: 0; border: 1px solid #e5e7eb; border-radius: 12px; overflow: hidden; }
.to-choice { display: grid; grid-template-columns: minmax(0, 2fr) 130px 130px minmax(0, 2fr) auto; gap: 10px; align-items: end; padding: 12px; }
.to-choice + .to-choice { border-top: 1px solid #e5e7eb; }
.to-tools { display: flex; align-items: center; gap: 6px; min-height: 42px; }
.to-check { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; color: #374151; white-space: nowrap; margin-right: 4px; }
.to-icon {
  display: inline-flex; align-items: center; justify-content: center; width: 38px; height: 38px; flex: none;
  border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; color: #4b5563; cursor: pointer;
}
.to-icon .material-symbols-rounded { font-size: 19px; }
.to-icon.danger { color: #b91c1c; }
.to-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 42px; padding: 0 16px;
  border-radius: 10px; border: 1px solid var(--color-accent); background: var(--color-accent); color: #fff;
  font-size: 15px; font-weight: 600; cursor: pointer; white-space: nowrap;
}
.to-btn .material-symbols-rounded { font-size: 18px; }
.to-btn.ghost { background: #fff; color: #374151; border-color: #e5e7eb; }
.to-btn.small { height: 38px; align-self: flex-start; font-size: 14px; }
.to-btn:disabled, .to-icon:disabled { opacity: .5; cursor: default; }
.to-foot { display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.to-warn, .to-error { display: flex; align-items: flex-start; gap: 8px; margin: 0; padding: 10px 14px; border-radius: 10px; font-size: 14px; line-height: 1.5; }
.to-warn { background: #fffbeb; color: #92400e; }
.to-error { background: #fef2f2; color: #b91c1c; }
.to-warn .material-symbols-rounded, .to-error .material-symbols-rounded { font-size: 19px; }
.to-empty, .to-note { margin: 0; font-size: 14px; color: #6b7280; }
@media (max-width: 1100px) {
  .to-choice { grid-template-columns: 1fr 1fr; }
  .to-choice .name, .to-choice .note, .to-choice .to-tools { grid-column: 1 / -1; }
}
@media (max-width: 720px) {
  .to-group { padding: 12px; }
  .to-group-head { flex-direction: column; align-items: stretch; }
  .to-foot .to-btn { flex: 1; }
}
</style>
