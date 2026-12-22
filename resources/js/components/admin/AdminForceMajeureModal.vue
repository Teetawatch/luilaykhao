<template>
  <!-- เหตุสุดวิสัย: ยกเลิกรอบ → ลูกค้าเลือกรอบใหม่เอง -->
  <div class="modal-overlay" v-if="showForceMajeure">
    <div class="modal-card modal-lg">
      <div class="modal-header">
        <div>
          <h2>
            <span class="material-symbols-rounded" style="color:#d97706;margin-right:8px;">{{ fmActiveKind === 'underfilled' ? 'group_off' : fmActiveKind === 'cancel_refund' ? 'currency_exchange' : 'thunderstorm' }}</span>
            {{ fmActiveKind === 'underfilled' ? 'ยกเลิกรอบเพราะผู้ร่วมทริปไม่ครบ' : fmActiveKind === 'cancel_refund' ? 'ยกเลิกทริปและคืนเงินทุกคน' : 'ยกเลิกรอบเพราะเหตุสุดวิสัย' }}
          </h2>
          <p class="modal-subtitle" v-if="fmSchedule">
            {{ fmSchedule.trip?.title }} — {{ fmSchedule.departure_date }}
          </p>
        </div>
        <button class="modal-close" @click="closeForceMajeure" :disabled="fmSubmitting"><span class="material-symbols-rounded">close</span></button>
      </div>
      <div class="modal-body">
        <p v-if="fmLoading" class="text-muted-sm">กำลังโหลด…</p>

        <!-- ยังไม่เคยกด: ฟอร์มยืนยัน -->
        <template v-else-if="!fmOverview?.force_majeure_at">
          <div class="fm-kinds">
            <button type="button" class="fm-kind" :class="{ active: fmKind === 'force_majeure' }" @click="setFmKind('force_majeure')">
              <span class="material-symbols-rounded">thunderstorm</span>
              <span><strong>เหตุสุดวิสัย</strong><small>น้ำป่า พายุ อุทยานปิด — ไม่คืนเงิน ให้เลือกรอบใหม่</small></span>
            </button>
            <button type="button" class="fm-kind" :class="{ active: fmKind === 'underfilled' }"
              :disabled="!!fmUnderfilledBlocked" :title="fmUnderfilledBlocked || ''" @click="setFmKind('underfilled')">
              <span class="material-symbols-rounded">group_off</span>
              <span><strong>ผู้ร่วมทริปไม่ครบ</strong><small>{{ fmUnderfilledBlocked || 'เลือกรอบใหม่ หรือรับเงินคืนเต็มจำนวน' }}</small></span>
            </button>
            <button type="button" class="fm-kind" :class="{ active: fmKind === 'cancel_refund' }"
              :disabled="fmSchedule?.status === 'cancelled'" @click="setFmKind('cancel_refund')">
              <span class="material-symbols-rounded">currency_exchange</span>
              <span><strong>ทริปไม่ออก · คืนเงินทุกคน</strong><small>จบเลย ไม่มีรอบใหม่ คืนเต็มจำนวนรวมมัดจำ</small></span>
            </button>
          </div>
          <div class="fm-explain">
            <p><strong>กดแล้วจะเกิดอะไรขึ้น</strong></p>
            <ul v-if="fmKind === 'cancel_refund'">
              <li>รอบนี้เปลี่ยนเป็น "ยกเลิก" ทันที และทุกการจองในรอบถูกยกเลิก
                <template v-if="fmRefundPreview">
                  ({{ fmRefundPreview.bookings }} การจอง · จ่ายแล้ว {{ fmRefundPreview.paid_bookings }} ราย รวม <strong>฿{{ Number(fmRefundPreview.refund_total).toLocaleString() }}</strong>)
                </template>
              </li>
              <li>คนที่จ่ายเงินแล้วได้<strong>เงินคืนเต็มจำนวนรวมมัดจำ</strong> — ได้ push + อีเมล + SMS ให้กรอกบัญชีธนาคาร/พร้อมเพย์ในแอป เตือนซ้ำวันที่ 2 และ 5</li>
              <li>ลูกค้าติดตามได้ในแอปทีละขั้น: รอบัญชี → รอโอน → กำลังโอน → โอนแล้ว (พร้อมสลิป) และได้ push ทุกขั้น</li>
              <li>ได้บัญชีแล้วขึ้นคิวงาน "เงินคืนที่ต้องโอนให้ลูกค้า" — โอนแล้วกด "คืนเงินแล้ว" + แนบสลิปที่หน้าการจอง</li>
              <li>คนที่ยังไม่ได้จ่ายถูกยกเลิกเฉย ๆ · คิวรอที่นั่งถูกปิด · สตาฟประจำรอบได้รับแจ้ง · <strong>ย้อนกลับไม่ได้</strong></li>
            </ul>
            <ul v-else-if="fmKind === 'underfilled'">
              <li>รอบนี้เปลี่ยนเป็น "ยกเลิก" ทันที และเปิดกลับไม่ได้</li>
              <li>ทุกการจองในรอบ ({{ fmSchedule?.booked_seats || 0 }} ที่นั่ง) <strong>ไม่ถูกยกเลิกทันที</strong> ลูกค้าเลือกเองในแอป เว็บ และ LINE ว่าจะ<strong>ไปรอบใหม่ (ราคาเดิม)</strong> หรือ<strong>รับเงินคืนเต็มจำนวนรวมมัดจำ</strong></li>
              <li>ต้องตัดสินใจภายใน <strong>{{ fmDecideByPreview }}</strong> (14 วัน) รอบใหม่ที่เลือกได้ต้องออกไม่เกิน {{ fmUntilPreview }} · เลยกำหนดแล้วยังไม่เลือก ระบบคืนเงินให้เอง</li>
              <li>คนที่ขอคืนเงินกรอกเลขบัญชีเอง แล้วขึ้นคิวงาน "เงินคืนที่ต้องโอนให้ลูกค้า" ให้ทีมงานโอนและกดคืนเงินที่หน้าการจอง</li>
              <li>ลูกค้าได้รับแจ้งทาง push, LINE, SMS และอีเมล (ไม่มีคำว่าเหตุสุดวิสัย) · เตือนอีกครั้งตอนเหลือ 3 และ 1 วัน</li>
              <li>คิวรอที่นั่งของรอบนี้ถูกปิด และสตาฟที่ประจำรอบได้รับแจ้ง</li>
            </ul>
            <ul v-else>
              <li>รอบนี้เปลี่ยนเป็น "ยกเลิก" ทันที และเปิดกลับไม่ได้</li>
              <li>ทุกการจองในรอบ ({{ fmSchedule?.booked_seats || 0 }} ที่นั่ง) <strong>ไม่ถูกยกเลิก เงินยังอยู่</strong> และได้สิทธิ์เลือกรอบใหม่ของทริปนี้เองในแอป เว็บ และ LINE</li>
              <li>ราคาเดิม ไม่มีค่าธรรมเนียม เลือกรอบที่ออกเดินทางได้ถึง <strong>{{ fmUntilPreview }}</strong> (6 เดือนนับจากวันเดินทางเดิม) และไม่กินสิทธิ์เลื่อนปกติ</li>
              <li>ลูกค้าได้รับแจ้งทาง push, LINE, SMS และอีเมล · เปิดรอบใหม่ของทริปนี้เมื่อไหร่ ระบบแจ้งคนที่ยังไม่เลือกให้เอง</li>
              <li>คิวรอที่นั่งของรอบนี้ถูกปิด และสตาฟที่ประจำรอบได้รับแจ้ง</li>
            </ul>
          </div>
          <div class="form-group">
            <label>
              เหตุผล (ลูกค้าจะเห็นข้อความนี้ต่อท้ายคำว่า "เนื่องจาก")
              <template v-if="fmKind === 'underfilled'"> — เว้นว่างได้</template>
              <template v-if="fmKind === 'cancel_refund'"> — ลูกค้าเห็นในหน้าติดตามการคืนเงิน</template>
            </label>
            <div class="fm-chips">
              <button v-for="r in fmActivePresets" :key="r" type="button" class="fm-chip"
                :class="{ active: fmReason === r }" @click="fmReason = r">{{ r }}</button>
            </div>
            <input v-model="fmReason" type="text" maxlength="120" class="form-input"
              :placeholder="fmKind === 'underfilled' ? 'ผู้ร่วมเดินทางไม่ครบตามจำนวนขั้นต่ำ' : 'เช่น น้ำป่าไหลหลาก อุทยานประกาศปิดพื้นที่'" />
          </div>
        </template>

        <!-- กดแล้ว: ติดตามว่าใครเลือกรอบแล้วบ้าง -->
        <template v-else>
          <div class="fm-summary">
            <div><span class="fm-num">{{ fmOverview.counts.awaiting }}</span> รอเลือก</div>
            <div><span class="fm-num fm-ok">{{ fmOverview.counts.moved }}</span> เลือกรอบแล้ว</div>
            <template v-if="fmOverview.kind === 'underfilled'">
              <div><span class="fm-num fm-warn">{{ fmOverview.counts.refund_requested }}</span> รอโอนคืน</div>
              <div><span class="fm-num fm-muted">{{ fmOverview.counts.refunded + fmOverview.counts.cancelled }}</span> คืนแล้ว/ยกเลิก</div>
            </template>
            <template v-else>
              <div><span class="fm-num fm-warn">{{ fmOverview.counts.expired }}</span> หมดสิทธิ์</div>
              <div><span class="fm-num fm-muted">{{ fmOverview.counts.cancelled + fmOverview.counts.refunded + fmOverview.counts.refund_requested }}</span> ยกเลิก/คืนเงิน</div>
            </template>
          </div>
          <p v-if="fmOverview.kind === 'underfilled'" class="text-muted-sm" style="margin:8px 0 12px;">
            เหตุผล: {{ fmOverview.reason }} · ลูกค้าตัดสินใจได้ถึง {{ fmOverview.decide_by }} (เลยแล้วระบบคืนเงินให้เอง)
            · รอบใหม่ต้องออกไม่เกิน {{ fmOverview.until }}
            · โอนคืนแล้วกด "เปลี่ยนสถานะ → คืนเงินแล้ว" ที่หน้าการจอง
          </p>
          <p v-else class="text-muted-sm" style="margin:8px 0 12px;">
            เหตุผล: {{ fmOverview.reason }} · เลือกรอบที่ออกได้ถึง {{ fmOverview.until }}
            · ย้ายให้ลูกค้าเองได้ที่ปุ่ม "ย้ายการจอง" (สิทธิ์จะปิดให้อัตโนมัติ)
            · เปิดรอบใหม่ของทริปนี้เมื่อไหร่ ระบบกันที่นั่งให้คนที่ยังรอเลือก 48 ชั่วโมงแรก
          </p>
          <div class="fm-revert">
            <template v-if="fmOverview.can_revert">
              <span>กดเลื่อนผิดรอบ? ย้อนกลับได้ตราบใดที่ยังไม่มีลูกค้าคนไหนเลือกรอบใหม่หรือขอคืนเงิน — ระบบจะแจ้งลูกค้าว่าเดินทางตามเดิม</span>
              <button type="button" class="btn-sm btn-secondary" :disabled="fmSubmitting" @click="revertForceMajeure">
                ยกเลิกการเลื่อน
              </button>
            </template>
            <span v-else-if="fmOverview.revert_blocked_reason" class="text-muted-sm">
              ย้อนการเลื่อนไม่ได้แล้ว: {{ fmOverview.revert_blocked_reason }}
            </span>
          </div>
          <p v-if="!fmOverview.bookings.length" class="text-muted-sm">รอบนี้ไม่มีการจองที่ได้รับสิทธิ์</p>
          <table v-else class="data-table">
            <thead>
              <tr>
                <th>การจอง</th>
                <th>ลูกค้า</th>
                <th style="width:70px;">คน</th>
                <th style="width:110px;">ชำระแล้ว</th>
                <th style="width:190px;">สถานะ</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="b in fmOverview.bookings" :key="b.booking_ref">
                <td style="font-family:monospace;font-weight:700;">{{ b.booking_ref }}</td>
                <td>
                  <div style="font-weight:700;">{{ b.customer_name || '—' }}</div>
                  <div class="text-muted-sm">{{ b.customer_phone || '' }}</div>
                </td>
                <td>{{ b.passengers_count }}</td>
                <td>฿{{ Number(b.paid_amount || 0).toLocaleString() }}</td>
                <td>
                  <span class="status-badge" :class="fmStateClass(b.state)">{{ fmStateLabels[b.state] || b.state }}</span>
                  <div v-if="b.moved_to" class="text-muted-sm">→ {{ b.moved_to.label }}</div>
                  <div v-if="b.refund_amount" class="text-muted-sm">คืน ฿{{ Number(b.refund_amount).toLocaleString() }}</div>
                  <div v-if="b.refund_account" class="fm-account">
                    {{ b.refund_account.bank }} · <span style="font-family:monospace;">{{ b.refund_account.number }}</span><br>
                    {{ b.refund_account.name }}
                    <button type="button" class="btn-sm btn-secondary fm-copy" @click="copyRefundAccount(b)">คัดลอกเลขบัญชี</button>
                  </div>
                  <div v-else-if="b.state === 'refund_requested'" class="text-muted-sm" style="color:#dc2626;">ยังไม่มีเลขบัญชี — โทรขอลูกค้า</div>
                  <button v-if="b.choose_url" type="button" class="btn-sm btn-secondary fm-copy"
                    @click="copyChooseLink(b)" title="ลิงก์เลือกรอบใหม่ — ลูกค้าเปิดได้โดยไม่ต้องล็อกอิน">
                    คัดลอกลิงก์เลือกรอบ
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </template>
      </div>
      <div class="modal-footer">
        <button class="btn-secondary" @click="closeForceMajeure" :disabled="fmSubmitting">ปิด</button>
        <button v-if="!fmLoading && !fmOverview?.force_majeure_at" class="btn-primary btn-fm-confirm"
          @click="submitForceMajeure" :disabled="fmSubmitting || (fmKind !== 'underfilled' && !fmReason.trim()) || (fmKind === 'underfilled' && !!fmUnderfilledBlocked)">
          {{ fmSubmitting ? 'กำลังดำเนินการ…' : fmKind === 'cancel_refund' ? 'ยืนยันยกเลิกทริป และคืนเงินทุกคน' : 'ยืนยันยกเลิกรอบ และแจ้งลูกค้า' }}
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
/**
 * เหตุสุดวิสัย / ทริปไม่ออก — ยกเลิกรอบแล้วให้ลูกค้าเลือกรอบใหม่เอง หรือยกเลิกและคืนเงินทุกคน
 * แยกออกมาจาก SchedulesPage — หน้าแม่เปิดด้วย ref.open(schedule, kind) และโหลดรายการใหม่เมื่อได้ 'changed'
 */
import { ref, computed } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { apiErrorMessage } from '../../lib/apiError';

const emit = defineEmits(['changed']);
const toast = useToast();

// ─── เหตุสุดวิสัย (น้ำป่า พายุ อุทยานปิด) ──────────────────────────
// ยกเลิกรอบแต่ไม่ยกเลิกใบจอง — ลูกค้าเลือกรอบใหม่ของทริปเดิมเองภายใน 6 เดือน
// (เงื่อนไขการจองข้อ 6) หลังบ้านคือ ForceMajeureService
const showForceMajeure = ref(false);
const fmSchedule = ref(null);
const fmOverview = ref(null);
const fmLoading = ref(false);
const fmSubmitting = ref(false);
const fmReason = ref('');
const fmReasonPresets = [
  'น้ำป่าไหลหลาก',
  'พายุและคลื่นลมแรง',
  'อุทยานประกาศปิดพื้นที่',
  'หน่วยงานราชการประกาศเตือนภัย',
];
const fmUnderfilledPresets = [
  'ผู้ร่วมเดินทางไม่ครบตามจำนวนขั้นต่ำ',
];
const fmKind = ref('force_majeure');
const fmStateLabels = {
  awaiting: 'รอลูกค้าเลือก',
  moved: 'เลือกรอบใหม่แล้ว',
  expired: 'หมดสิทธิ์ ต้องติดต่อ',
  refund_requested: 'ขอคืนเงิน · รอโอน',
  refunded: 'โอนคืนแล้ว',
  cancelled: 'ยกเลิกแล้ว',
};
const fmStateClass = (state) => ({
  awaiting: 'status-full',
  moved: 'status-open',
  expired: 'status-cancelled',
  refund_requested: 'status-cancelled',
  refunded: 'status-closed',
  cancelled: 'status-closed',
}[state] || 'status-closed');

// ประเภทที่กำลังดู — ก่อนกดคือที่เลือกในฟอร์ม หลังกดคือของจริงจากหลังบ้าน
const fmActiveKind = computed(() => fmOverview.value?.kind || fmKind.value);
const fmActivePresets = computed(() => (fmKind.value === 'underfilled' ? fmUnderfilledPresets : fmReasonPresets));
// ทริปไม่ออก · คืนเงินทุกคน — จะยกเลิกกี่ใบ คืนรวมเท่าไร (RefundService)
const fmRefundPreview = ref(null);

// หลังบ้านปฏิเสธรอบที่ครบขั้นต่ำแล้ว/ผ่านวันไปแล้ว — บอกตั้งแต่ก่อนกด
const fmUnderfilledBlocked = computed(() => {
  const sch = fmSchedule.value;
  if (!sch) return null;
  const min = fmOverview.value?.underfilled_min_seats;
  if (sch.status === 'cancelled') return 'รอบนี้ถูกยกเลิกไปแล้ว';
  if (sch.departure_date && sch.departure_date.slice(0, 10) < bangkokTodayIso()) return 'รอบนี้ผ่านวันเดินทางไปแล้ว';
  if (min && Number(sch.booked_seats || 0) >= min) return `จองครบขั้นต่ำ ${min} ที่แล้ว`;
  return null;
});

function bangkokTodayIso() {
  return new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Bangkok' });
}

// วันสุดท้ายที่ลูกค้าตัดสินใจ = วันนี้ (เวลาไทย) + 14 วัน ตรงกับ ForceMajeureService::decideByFromToday
const fmDecideByPreview = computed(() => {
  const [y, m, d] = bangkokTodayIso().split('-').map(Number);
  return new Date(Date.UTC(y, m - 1, d + 14))
    .toLocaleDateString('th-TH', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
});

const setFmKind = (kind) => {
  fmKind.value = kind;
  if (kind === 'cancel_refund' && fmSchedule.value) loadFmRefundPreview(fmSchedule.value.id);
  // สลับประเภทแล้วเหตุผลเดิมของอีกแบบไม่ใช่ของแบบนี้
  if (kind === 'underfilled' && fmReasonPresets.includes(fmReason.value)) fmReason.value = '';
  if (kind === 'force_majeure' && fmUnderfilledPresets.includes(fmReason.value)) fmReason.value = '';
};

const copyRefundAccount = async (b) => {
  const a = b.refund_account;
  const text = `${a.bank} ${a.number} ${a.name} ฿${Number(b.refund_amount || 0).toLocaleString()} (${b.booking_ref})`;
  try {
    await navigator.clipboard.writeText(text);
    toast.success(`คัดลอกบัญชีของ ${b.booking_ref} แล้ว`);
  } catch {
    window.prompt('คัดลอกข้อมูลนี้', text);
  }
};

// วันสุดท้ายของสิทธิ์ — เดือนที่วันไม่พอ (31 ส.ค. + 6 = ก.พ.) ใช้วันสุดท้ายของเดือน ตรงกับหลังบ้าน
const fmUntilPreview = computed(() => {
  const date = fmSchedule.value?.departure_date;
  if (!date) return '—';
  const [y, m, d] = date.slice(0, 10).split('-').map(Number);
  const lastDay = new Date(Date.UTC(y, m - 1 + 6 + 1, 0)).getUTCDate();
  const until = new Date(Date.UTC(y, m - 1 + 6, Math.min(d, lastDay)));
  return until.toLocaleDateString('th-TH', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
});

const loadFmRefundPreview = async (id) => {
  fmRefundPreview.value = null;
  try {
    const res = await api.get(`/admin/schedules/${id}/cancel-refund`);
    fmRefundPreview.value = res.data.data;
  } catch {
    fmRefundPreview.value = null;
  }
};

const openForceMajeure = async (sch, kind = 'force_majeure') => {
  fmSchedule.value = sch;
  fmOverview.value = null;
  fmRefundPreview.value = null;
  fmKind.value = kind;
  fmReason.value = sch.force_majeure_reason || '';
  showForceMajeure.value = true;
  fmLoading.value = true;
  try {
    const res = await api.get(`/admin/schedules/${sch.id}/force-majeure`);
    fmOverview.value = res.data.data;
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดข้อมูลไม่สำเร็จ'));
    showForceMajeure.value = false;
  } finally {
    fmLoading.value = false;
  }
};

const closeForceMajeure = () => {
  if (fmSubmitting.value) return;
  showForceMajeure.value = false;
};

const submitCancelRefund = async () => {
  if (!fmSchedule.value || !fmReason.value.trim()) return;
  const total = fmRefundPreview.value ? ` รวม ฿${Number(fmRefundPreview.value.refund_total).toLocaleString()}` : '';
  if (!window.confirm(`ยืนยันยกเลิกทริปรอบ ${fmSchedule.value.departure_date} และคืนเงินเต็มจำนวนทุกคน${total}?\nทุกการจองในรอบจะถูกยกเลิก ลูกค้าจะได้แจ้งให้กรอกบัญชีรับเงินคืนในแอป — ย้อนกลับไม่ได้`)) return;
  fmSubmitting.value = true;
  try {
    const res = await api.post(`/admin/schedules/${fmSchedule.value.id}/cancel-refund`, { reason: fmReason.value.trim() });
    toast.success(res.data.message || 'ยกเลิกทริปและเปิดเรื่องคืนเงินแล้ว');
    showForceMajeure.value = false;
    emit('changed');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ดำเนินการไม่สำเร็จ'));
  } finally {
    fmSubmitting.value = false;
  }
};

const submitForceMajeure = async () => {
  if (fmKind.value === 'cancel_refund') return submitCancelRefund();
  const underfilled = fmKind.value === 'underfilled';
  if (!fmSchedule.value || (!underfilled && !fmReason.value.trim())) return;
  const question = underfilled
    ? `ยืนยันยกเลิกรอบ ${fmSchedule.value.departure_date} เพราะผู้ร่วมทริปไม่ครบ?\nลูกค้าทุกคนจะเลือกได้ว่าไปรอบใหม่หรือรับเงินคืนเต็มจำนวน — ทำแล้วเปิดรอบนี้กลับไม่ได้`
    : `ยืนยันยกเลิกรอบ ${fmSchedule.value.departure_date} และแจ้งลูกค้าทุกคนให้เลือกรอบใหม่?\nทำแล้วย้อนกลับไม่ได้`;
  if (!window.confirm(question)) return;
  fmSubmitting.value = true;
  try {
    const res = await api.post(`/admin/schedules/${fmSchedule.value.id}/force-majeure`, {
      kind: fmKind.value,
      reason: fmReason.value.trim() || null,
    });
    fmOverview.value = res.data.data;
    toast.success(res.data.message || 'ยกเลิกรอบและแจ้งลูกค้าแล้ว');
    emit('changed');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ดำเนินการไม่สำเร็จ'));
  } finally {
    fmSubmitting.value = false;
  }
};

// ลูกค้าที่ทีมงานจองให้ (บัญชีเงา) ล็อกอินไม่ได้ — ส่งลิงก์นี้ทางไลน์ให้เลือกรอบเองได้เลย
const copyChooseLink = async (b) => {
  const text = fmOverview.value?.kind === 'underfilled'
    ? `รอบ ${fmSchedule.value?.departure_date || ''} ของทริป ${fmSchedule.value?.trip?.title || ''} ไม่ได้ออกเดินทางเพราะผู้ร่วมทริปไม่ครบครับ `
      + `เลือกรอบใหม่ได้ฟรี ราคาเดิม หรือขอรับเงินคืนเต็มจำนวน ภายใน ${fmOverview.value?.decide_by || ''} ที่ลิงก์นี้ได้เลย (ไม่ต้องล็อกอิน)\n${b.choose_url}`
    : `รอบ ${fmSchedule.value?.departure_date || ''} ของทริป ${fmSchedule.value?.trip?.title || ''} ออกเดินทางไม่ได้ครับ `
      + `เลือกรอบใหม่ได้ฟรี ราคาเดิม ที่ลิงก์นี้ได้เลย (ไม่ต้องล็อกอิน)\n${b.choose_url}`;
  try {
    await navigator.clipboard.writeText(text);
    toast.success(`คัดลอกข้อความพร้อมลิงก์ของ ${b.booking_ref} แล้ว`);
  } catch {
    window.prompt('คัดลอกลิงก์นี้', b.choose_url);
  }
};

const revertForceMajeure = async () => {
  if (!fmSchedule.value) return;
  if (!window.confirm(`ยกเลิกการเลื่อนรอบ ${fmSchedule.value.departure_date}?\nรอบจะกลับมาเปิดตามเดิม สิทธิ์เลือกรอบใหม่ของลูกค้าถูกถอน และระบบจะแจ้งลูกค้าทุกคนว่าเดินทางตามกำหนดเดิม`)) return;
  fmSubmitting.value = true;
  try {
    const res = await api.post(`/admin/schedules/${fmSchedule.value.id}/force-majeure/revert`);
    toast.success(res.data.message || 'ย้อนการเลื่อนแล้ว');
    showForceMajeure.value = false;
    emit('changed');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ย้อนการเลื่อนไม่สำเร็จ'));
    // อาจมีลูกค้าเพิ่งเลือกรอบไประหว่างนั้น — โหลดสถานะล่าสุด
    if (fmSchedule.value) openForceMajeure(fmSchedule.value);
  } finally {
    fmSubmitting.value = false;
  }
};

defineExpose({ open: openForceMajeure });
</script>

<style scoped>
@import url('../../pages/admin/admin-shared.css');

.modal-lg {
  max-width: 860px;
}

.modal-subtitle {
  font-size: 13px;
  color: var(--color-text-muted);
  margin: 2px 0 0;
}

.text-muted-sm {
  font-size: 12px;
  color: #d1d5db;
}

.btn-sm {
  padding: 5px 12px;
  font-size: 12px;
  border-radius: 6px;
  border: 1px solid;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 600;
}

.btn-sm.btn-secondary {
  background: var(--color-white);
  border-color: var(--color-sand-dark);
  color: var(--color-text-mid);
}
.btn-sm.btn-secondary:hover {
  background: #f9fafb;
}

.fm-explain {
  background: #fffbeb;
  border: 1px solid #fde68a;
  border-radius: 12px;
  padding: 12px 14px;
  margin-bottom: 14px;
  font-size: 13px;
  color: #78350f;
}
.fm-explain ul {
  margin: 6px 0 0 18px;
  list-style: disc;
}
.fm-explain li {
  margin-bottom: 3px;
}
.fm-kinds {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  margin-bottom: 14px;
}
.fm-kind {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  text-align: left;
  padding: 12px;
  border: 2px solid #e5e7eb;
  border-radius: 12px;
  background: #fff;
  cursor: pointer;
}
.fm-kind strong { display: block; font-size: 14px; color: #111827; }
.fm-kind small { display: block; font-size: 12px; color: #6b7280; margin-top: 2px; line-height: 1.4; }
.fm-kind .material-symbols-rounded { color: #d97706; }
.fm-kind.active { border-color: #d97706; background: #fffbeb; }
.fm-kind:disabled { opacity: .55; cursor: not-allowed; }
.fm-account {
  margin-top: 4px;
  font-size: 12px;
  color: #374151;
  line-height: 1.5;
}
@media (max-width: 640px) {
  .fm-kinds { grid-template-columns: 1fr; }
}
.fm-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 6px 0 8px;
}
.fm-chip {
  border: 1px solid #e5e7eb;
  background: #fff;
  border-radius: 999px;
  padding: 4px 10px;
  font-size: 12px;
  cursor: pointer;
}
.fm-chip.active {
  border-color: #d97706;
  background: #fffbeb;
  color: #b45309;
  font-weight: 700;
}
.fm-summary {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 8px;
  font-size: 12px;
  color: #6b7280;
}
.fm-summary > div {
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 10px;
  text-align: center;
}
.fm-num {
  display: block;
  font-size: 22px;
  font-weight: 800;
  color: #d97706;
}
.fm-num.fm-ok { color: #059669; }
.fm-num.fm-warn { color: #dc2626; }
.fm-num.fm-muted { color: #9ca3af; }
.btn-fm-confirm {
  background: #d97706;
}
.fm-revert {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 12px;
  padding: 10px 12px;
  border: 1px dashed #e5e7eb;
  border-radius: 12px;
  font-size: 12px;
  color: #4b5563;
}
.fm-revert .btn-sm {
  white-space: nowrap;
}
.fm-copy {
  margin-top: 4px;
  font-size: 11px;
  white-space: nowrap;
}
</style>
