<template>
  <!-- ชดเชยลูกค้าทั้งรอบ (รถมาช้า/รถเสีย) — บัตรแทนเงินสดหรือโค้ดส่วนลดเข้าบัญชีลูกค้า ดู TripCompensationService -->
  <div v-if="schedule" class="modal-overlay" @click.self="close">
    <div class="modal-card comp-modal">
      <div class="modal-header">
        <div>
          <h2>
            <span class="material-symbols-rounded comp-title-icon">volunteer_activism</span>
            ชดเชยลูกค้าทั้งรอบ
          </h2>
          <p class="comp-subtitle">{{ schedule.trip?.title }} — {{ schedule.departure_date?.slice(0, 10) }}</p>
        </div>
        <button class="modal-close" :disabled="submitting" @click="close"><span class="material-symbols-rounded">close</span></button>
      </div>

      <div class="modal-body">
        <p v-if="loading" class="comp-muted">กำลังโหลด…</p>
        <template v-else-if="overview">
          <div class="comp-kinds">
            <button type="button" class="comp-kind" :class="{ active: form.kind === 'voucher' }" @click="form.kind = 'voucher'">
              <span class="material-symbols-rounded">redeem</span>
              <span><strong>บัตรแทนเงินสด</strong><small>เข้ากระเป๋าบัตรของขวัญ ใช้จองทริปไหนก็ได้ ใช้ไม่หมดยอดเหลือเก็บไว้</small></span>
            </button>
            <button type="button" class="comp-kind" :class="{ active: form.kind === 'discount' }" @click="form.kind = 'discount'">
              <span class="material-symbols-rounded">sell</span>
              <span><strong>โค้ดส่วนลด</strong><small>% หรือ ฿ ใช้ได้ 1 ครั้งกับการจองครั้งถัดไป เข้า "คูปองของฉัน"</small></span>
            </button>
          </div>

          <div class="form-grid comp-grid">
            <template v-if="form.kind === 'voucher'">
              <div class="form-group">
                <label>คิดมูลค่าแบบ</label>
                <select v-model="form.basis">
                  <option value="per_traveller">ต่อคนที่ไป</option>
                  <option value="per_booking">ต่อการจอง (เท่ากันทุกใบ)</option>
                </select>
              </div>
              <div class="form-group">
                <label>มูลค่า (฿) {{ form.basis === 'per_traveller' ? 'ต่อคน' : 'ต่อการจอง' }}</label>
                <input v-model.number="form.value" type="number" min="1" :max="overview.limits.max_voucher_per_unit" step="50" placeholder="เช่น 300" />
              </div>
            </template>
            <template v-else>
              <div class="form-group">
                <label>ส่วนลดแบบ</label>
                <select v-model="form.discount_type">
                  <option value="percent">เปอร์เซ็นต์ (%)</option>
                  <option value="fixed">จำนวนเงิน (฿)</option>
                </select>
              </div>
              <div class="form-group">
                <label>ส่วนลด {{ form.discount_type === 'percent' ? '(%)' : '(฿)' }}</label>
                <input v-model.number="form.value" type="number" min="1" :max="form.discount_type === 'percent' ? 100 : overview.limits.max_fixed_discount"
                  :placeholder="form.discount_type === 'percent' ? 'เช่น 10' : 'เช่น 300'" />
              </div>
            </template>
            <div class="form-group">
              <label>ใช้ได้ถึง</label>
              <input v-model="form.expires_on" type="date" :min="minExpiry" />
            </div>
            <div class="form-group full-width">
              <label>ข้อความถึงลูกค้า <small class="comp-muted">— ขึ้นในแจ้งเตือนและบนบัตร</small></label>
              <div class="comp-presets">
                <button v-for="p in presets" :key="p" type="button" class="comp-chip" @click="form.reason = p">{{ p }}</button>
              </div>
              <textarea v-model="form.reason" rows="2" maxlength="300" placeholder="เช่น ขออภัยที่รถเสียระหว่างทาง ทำให้ทริปล่าช้า"></textarea>
            </div>
          </div>

          <div class="comp-list-head">
            <strong>ผู้ได้รับ ({{ selected.length }}/{{ overview.bookings.length }} การจอง)</strong>
            <button v-if="overview.bookings.length" type="button" class="comp-link" @click="toggleAll">
              {{ selected.length === overview.bookings.length ? 'ไม่เลือกทั้งหมด' : 'เลือกทั้งหมด' }}
            </button>
          </div>
          <p v-if="!overview.bookings.length" class="comp-empty">รอบนี้ยังไม่มีการจองที่ยืนยันแล้ว</p>
          <ul v-else class="comp-list">
            <li v-for="b in overview.bookings" :key="b.id" :class="{ off: !selected.includes(b.id) }">
              <label>
                <input type="checkbox" :value="b.id" v-model="selected" />
                <span class="comp-who">
                  <strong>{{ b.customer_name || 'ไม่ระบุชื่อ' }}</strong>
                  <small>{{ b.booking_ref }} · ไป {{ b.travellers }} คน<template v-if="b.customer_phone"> · {{ b.customer_phone }}</template></small>
                </span>
                <span v-if="b.compensated.length" class="comp-tag done">ได้แล้ว: {{ b.compensated.map(kindLabel).join(', ') }}</span>
                <span v-if="b.is_shadow" class="comp-tag" title="ทีมงานจองให้ ลูกค้ายังไม่ได้เข้าใช้บัญชี — ของจะรออยู่ในบัญชี แจ้งลูกค้าทาง LINE/โทรเอง">ยังไม่เปิดบัญชี</span>
                <span v-if="form.kind === 'voucher' && form.value > 0" class="comp-amount">฿{{ voucherFor(b).toLocaleString() }}</span>
              </label>
            </li>
          </ul>

          <div v-if="selected.length && form.value > 0" class="comp-summary">
            <template v-if="form.kind === 'voucher'">
              ออกบัตรแทนเงินสด <strong>{{ selected.length }} ใบ</strong> รวม <strong>฿{{ voucherTotal.toLocaleString() }}</strong>
            </template>
            <template v-else>
              แจกโค้ดส่วนลด <strong>{{ discountLabel }}</strong> ให้ <strong>{{ selectedAccounts }} บัญชี</strong> (บัญชีละ 1 สิทธิ์)
            </template>
            <span class="comp-muted"> · ลูกค้าได้แจ้งเตือนในแอป + LINE ทันที</span>
          </div>

          <div v-if="overview.history.length" class="comp-history">
            <strong>เคยชดเชยรอบนี้แล้ว</strong>
            <ul>
              <li v-for="h in overview.history" :key="h.id">
                <span class="material-symbols-rounded">{{ h.kind === 'voucher' ? 'redeem' : 'sell' }}</span>
                <span>
                  <template v-if="h.kind === 'voucher'">บัตร ฿{{ Number(h.value).toLocaleString() }} {{ h.basis === 'per_traveller' ? '/คน' : '/การจอง' }} · {{ h.recipients_count }} ใบ รวม ฿{{ Number(h.total_value || 0).toLocaleString() }}</template>
                  <template v-else>โค้ด {{ h.promotion_code }} ลด {{ h.discount_type === 'percent' ? `${Number(h.value)}%` : `฿${Number(h.value).toLocaleString()}` }} · {{ h.recipients_count }} การจอง</template>
                  <small>{{ h.reason }} · ถึง {{ h.expires_on }} · โดย {{ h.created_by || '—' }} {{ formatWhen(h.created_at) }}</small>
                </span>
              </li>
            </ul>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn-secondary" :disabled="submitting" @click="close">ปิด</button>
            <button type="button" class="btn-primary" :disabled="!canSubmit || submitting" @click="submit">
              {{ submitting ? 'กำลังแจก…' : form.kind === 'voucher' ? 'ออกบัตรเข้าบัญชีลูกค้า' : 'แจกโค้ดเข้าบัญชีลูกค้า' }}
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { apiErrorMessage } from '../lib/apiError';

const props = defineProps({
  schedule: { type: Object, default: null },
});
const emit = defineEmits(['close', 'issued']);
const toast = useToast();

const presets = [
  'ขออภัยที่รถมารับช้ากว่าเวลานัด',
  'ขออภัยที่รถเสียระหว่างทาง ทำให้ทริปล่าช้า',
  'ขออภัยที่กำหนดการคลาดเคลื่อนไปจากแผน',
];

const loading = ref(false);
const submitting = ref(false);
const overview = ref(null);
const selected = ref([]);

function bangkokIso(offsetDays = 0) {
  const [y, m, d] = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Bangkok' }).split('-').map(Number);
  return new Date(Date.UTC(y, m - 1, d + offsetDays)).toISOString().slice(0, 10);
}

const form = reactive({
  kind: 'voucher',
  basis: 'per_traveller',
  discount_type: 'percent',
  value: null,
  reason: '',
  expires_on: bangkokIso(180),
});

const minExpiry = computed(() => bangkokIso(overview.value?.limits?.min_valid_days ?? 7));

const load = async (id) => {
  loading.value = true;
  overview.value = null;
  try {
    const res = await api.get(`/admin/schedules/${id}/compensations`);
    overview.value = res.data.data;
    // คนที่เคยได้ไปแล้วไม่ติ๊กให้เอง — กันแจกซ้ำโดยไม่ตั้งใจ
    selected.value = overview.value.bookings.filter((b) => !b.compensated.length).map((b) => b.id);
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดข้อมูลไม่สำเร็จ'));
    emit('close');
  } finally {
    loading.value = false;
  }
};

watch(() => props.schedule?.id, (id) => {
  if (!id) return;
  Object.assign(form, { kind: 'voucher', basis: 'per_traveller', discount_type: 'percent', value: null, reason: '', expires_on: bangkokIso(180) });
  load(id);
}, { immediate: true });

const kindLabel = (k) => (k === 'voucher' ? 'บัตร' : 'โค้ด');

const voucherFor = (b) => {
  const v = Number(form.value) || 0;
  return form.basis === 'per_traveller' ? v * b.travellers : v;
};

const selectedBookings = computed(() => (overview.value?.bookings || []).filter((b) => selected.value.includes(b.id)));
const voucherTotal = computed(() => selectedBookings.value.reduce((sum, b) => sum + voucherFor(b), 0));
const selectedAccounts = computed(() => new Set(selectedBookings.value.map((b) => b.user_id)).size);
const discountLabel = computed(() => (form.discount_type === 'percent' ? `${Number(form.value)}%` : `฿${Number(form.value).toLocaleString()}`));

const canSubmit = computed(() => selected.value.length > 0 && Number(form.value) > 0 && form.reason.trim() && form.expires_on);

const toggleAll = () => {
  const all = overview.value.bookings.map((b) => b.id);
  selected.value = selected.value.length === all.length ? [] : all;
};

const formatWhen = (iso) => (iso
  ? new Date(iso).toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Bangkok' })
  : '');

const close = () => {
  if (!submitting.value) emit('close');
};

const submit = async () => {
  if (!canSubmit.value) return;
  const what = form.kind === 'voucher'
    ? `ออกบัตรแทนเงินสด ${selected.value.length} ใบ รวม ฿${voucherTotal.value.toLocaleString()}`
    : `แจกโค้ดส่วนลด ${discountLabel.value} ให้ ${selected.value.length} การจอง`;
  if (!window.confirm(`ยืนยัน${what}?\nของจะเข้าบัญชีลูกค้าและส่งแจ้งเตือนทันที — ยกเลิกทีหลังต้องทำทีละใบที่หน้าบัตรของขวัญ/โปรโมชัน`)) return;

  submitting.value = true;
  try {
    const res = await api.post(`/admin/schedules/${props.schedule.id}/compensations`, {
      kind: form.kind,
      basis: form.kind === 'voucher' ? form.basis : null,
      discount_type: form.kind === 'discount' ? form.discount_type : null,
      value: Number(form.value),
      reason: form.reason.trim(),
      expires_on: form.expires_on,
      booking_ids: selected.value,
    });
    toast.success(res.data.message || 'แจกเรียบร้อยแล้ว');
    emit('issued', res.data.data);
    await load(props.schedule.id);
  } catch (e) {
    toast.error(apiErrorMessage(e, 'แจกไม่สำเร็จ'));
  } finally {
    submitting.value = false;
  }
};
</script>

<style scoped src="../pages/admin/admin-shared.css"></style>
<style scoped>
.comp-modal { max-width: 720px; }
.comp-title-icon { color: #2d7a4f; margin-right: 8px; vertical-align: -4px; }
.comp-subtitle { margin: 4px 0 0; font-size: 13px; color: #6b7280; }
.comp-muted { color: #6b7280; font-weight: 400; }
.comp-kinds { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 18px; }
.comp-kind {
  display: flex; gap: 10px; align-items: flex-start; text-align: left;
  padding: 12px 14px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fff; cursor: pointer;
}
.comp-kind .material-symbols-rounded { color: #6b7280; }
.comp-kind strong { display: block; font-size: 14px; color: #111827; }
.comp-kind small { display: block; font-size: 12px; color: #6b7280; margin-top: 2px; line-height: 1.4; }
.comp-kind.active { border-color: #2d7a4f; background: #f0f7f3; }
.comp-kind.active .material-symbols-rounded { color: #2d7a4f; }
.comp-grid { margin-bottom: 18px; }
.comp-presets { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 4px; }
.comp-chip {
  border: 1px solid #e5e7eb; background: #f9fafb; border-radius: 999px; padding: 3px 10px;
  font-size: 12px; color: #374151; cursor: pointer;
}
.comp-chip:hover { border-color: #2d7a4f; color: #2d7a4f; }
.comp-list-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; font-size: 14px; }
.comp-link { background: none; border: none; color: #2d7a4f; cursor: pointer; font-size: 13px; padding: 0; }
.comp-empty { color: #6b7280; font-size: 14px; }
.comp-list { list-style: none; margin: 0; padding: 0; border: 1px solid #e5e7eb; border-radius: 12px; max-height: 280px; overflow-y: auto; }
.comp-list li + li { border-top: 1px solid #f3f4f6; }
.comp-list li.off { opacity: 0.55; }
.comp-list label { display: flex; align-items: center; gap: 10px; padding: 9px 12px; cursor: pointer; flex-wrap: wrap; }
.comp-who { display: flex; flex-direction: column; flex: 1; min-width: 160px; }
.comp-who strong { font-size: 14px; color: #111827; }
.comp-who small { font-size: 12px; color: #6b7280; }
.comp-tag { font-size: 11px; padding: 2px 8px; border-radius: 999px; background: #fef3c7; color: #92400e; }
.comp-tag.done { background: #e0f2fe; color: #075985; }
.comp-amount { font-weight: 700; color: #2d7a4f; font-size: 14px; }
.comp-summary { margin-top: 12px; padding: 10px 14px; border-radius: 10px; background: #f0f7f3; font-size: 14px; color: #14532d; }
.comp-history { margin-top: 18px; font-size: 14px; }
.comp-history ul { list-style: none; margin: 8px 0 0; padding: 0; }
.comp-history li { display: flex; gap: 8px; padding: 6px 0; border-top: 1px solid #f3f4f6; }
.comp-history li .material-symbols-rounded { color: #6b7280; font-size: 18px; }
.comp-history small { display: block; color: #6b7280; font-size: 12px; }
@media (max-width: 560px) {
  .comp-kinds, .comp-grid { grid-template-columns: 1fr; }
}
</style>
