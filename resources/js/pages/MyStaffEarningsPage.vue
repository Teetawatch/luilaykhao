<template>
  <div class="min-h-screen bg-[var(--color-sand)] pt-6 sm:pt-8 pb-14 sm:pb-24 earn-page">
    <div class="max-w-3xl mx-auto px-4 sm:px-6">
      <router-link to="/my-staff-trips" class="inline-flex items-center gap-1 text-sm text-[var(--color-text-muted)] mb-3 hover:text-[var(--color-accent)]">
        <span class="material-symbols-rounded text-[18px]">arrow_back</span> ตารางงานสตาฟ
      </router-link>
      <h1 class="text-3xl font-bold text-[#1a1c1c] mb-2">รายได้ของฉัน</h1>
      <p class="text-sm text-[var(--color-text-muted)] mb-6">
        ทริปจบแล้วทีมงานตรวจยอดและอนุมัติ แล้วโอนเข้าบัญชีที่คุณกรอกไว้
        <template v-if="data">· จ่าย{{ data.payout_mode === 'semi_monthly' ? 'รวมเดือนละ 2 ครั้ง (วันที่ 15 และสิ้นเดือน)' : 'ทีละทริปหลังทริปจบ' }}</template>
      </p>

      <div v-if="loading" class="flex justify-center py-16">
        <div class="w-10 h-10 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
      </div>

      <div v-else-if="error" class="bg-white border border-[var(--color-sand-dark)] rounded-2xl p-6 text-center text-[var(--color-text-muted)]">{{ error }}</div>

      <template v-else-if="data">
        <div v-if="data.paid_outside" class="card mb-4 text-sm text-[var(--color-text-muted)]">
          คุณเป็นทีมงานประจำที่รับเงินเดือน — ค่าตอบแทนไม่ได้จ่ายผ่านหน้านี้ สอบถามได้ที่ทีมงาน
        </div>

        <div class="grid grid-cols-3 gap-3 mb-5">
          <div class="card stat">
            <span>รออนุมัติ</span>
            <b>{{ money(data.totals.awaiting) }}</b>
          </div>
          <div class="card stat">
            <span>อนุมัติแล้ว รอโอน</span>
            <b class="text-[var(--color-accent)]">{{ money(data.totals.approved) }}</b>
          </div>
          <div class="card stat">
            <span>ได้รับปีนี้ (สุทธิ)</span>
            <b>{{ money(data.totals.paid_this_year) }}</b>
          </div>
        </div>

        <!-- บัญชีรับเงิน -->
        <section class="card mb-5">
          <div class="flex items-start justify-between gap-3 mb-2">
            <div>
              <h2 class="section-title">บัญชีรับเงิน</h2>
              <p class="text-xs text-[#889696]">เก็บแบบเข้ารหัส ทีมการเงินเห็นเพื่อโอนเท่านั้น</p>
            </div>
            <button v-if="!editingAccount" class="link-btn" @click="startEdit">{{ data.account ? 'แก้ไข' : 'กรอกบัญชี' }}</button>
          </div>

          <template v-if="!editingAccount">
            <div v-if="data.account" class="text-sm text-[#1a1c1c] space-y-1">
              <div v-if="data.account.number_masked">{{ data.account.bank || 'บัญชีธนาคาร' }} · <span class="tabular-nums">{{ data.account.number_masked }}</span></div>
              <div v-if="data.account.promptpay_masked">พร้อมเพย์ · <span class="tabular-nums">{{ data.account.promptpay_masked }}</span></div>
              <div class="text-[var(--color-text-muted)]">ชื่อบัญชี {{ data.account.name }}</div>
              <div v-if="!data.account.has_address && Number(data.withholding_percent) > 0" class="text-xs text-[#B45309]">ยังไม่มีที่อยู่ — ใช้พิมพ์บนหนังสือรับรองการหักภาษี (50 ทวิ)</div>
            </div>
            <p v-else class="text-sm text-[#B45309]">ยังไม่ได้กรอก — กรอกไว้เพื่อให้ทีมงานโอนค่าตอบแทนได้</p>
          </template>

          <form v-else class="grid sm:grid-cols-2 gap-3" @submit.prevent="saveAccount">
            <label class="field">
              <span>ธนาคาร</span>
              <input v-model="account.bank" maxlength="60" placeholder="เช่น กสิกรไทย" />
            </label>
            <label class="field">
              <span>เลขบัญชี</span>
              <input v-model="account.number" inputmode="numeric" maxlength="30" />
            </label>
            <label class="field">
              <span>ชื่อบัญชี</span>
              <input v-model="account.name" maxlength="120" required />
            </label>
            <label class="field">
              <span>พร้อมเพย์ (ถ้ามี)</span>
              <input v-model="account.promptpay" inputmode="numeric" maxlength="20" placeholder="เบอร์โทรหรือเลขบัตร" />
            </label>
            <label class="field sm:col-span-2">
              <span>ที่อยู่ (ถ้ามี)</span>
              <input v-model="account.address" maxlength="300" />
            </label>
            <div class="sm:col-span-2 flex gap-2 justify-end">
              <button type="button" class="ghost" @click="editingAccount = false">ยกเลิก</button>
              <button type="submit" class="primary" :disabled="saving">บันทึก</button>
            </div>
          </form>
        </section>

        <!-- งานที่จะถึง -->
        <section v-if="data.upcoming.length" class="mb-5">
          <h2 class="section-title mb-2">งานที่จะถึง <small>ยอดโดยประมาณ</small></h2>
          <div class="card divide-y divide-[#EEF2F2] !p-0">
            <div v-for="u in data.upcoming" :key="u.schedule_id" class="line">
              <div>
                <b>{{ u.trip_title }}</b>
                <span>{{ u.date_label }} · {{ u.from_board ? 'ยอดที่ตกลงตอนได้งาน' : 'ตามค่าแรงต่อวัน' }}</span>
              </div>
              <b class="amt">{{ u.estimate != null ? money(u.estimate) : 'ทีมงานกำหนด' }}</b>
            </div>
          </div>
        </section>

        <!-- รายได้แต่ละรอบ -->
        <section class="mb-5">
          <h2 class="section-title mb-2">รายได้แต่ละทริป</h2>
          <div v-if="!data.earnings.length" class="card text-sm text-[#889696] text-center">ยังไม่มีรายได้ — ทริปที่ทำจบแล้วจะขึ้นที่นี่</div>
          <div v-else class="card divide-y divide-[#EEF2F2] !p-0">
            <div v-for="e in data.earnings" :key="e.id" class="line">
              <div>
                <b>{{ e.schedule?.trip_title }}</b>
                <span>{{ e.schedule?.date_label }} · {{ basis(e) }}</span>
                <span v-if="e.adjustment" class="text-[#1D4ED8]">{{ e.adjustment > 0 ? '+' : '' }}{{ money(e.adjustment) }} · {{ e.adjustment_note }}</span>
                <span v-if="e.status === 'void'" class="text-[#B91C1C]">ไม่จ่าย: {{ e.void_reason }}</span>
              </div>
              <div class="text-right">
                <b class="amt" :class="{ 'line-through text-[#9CA3AF]': e.status === 'void' }">{{ money(e.amount) }}</b>
                <span class="chip" :class="e.status">{{ statusLabel(e) }}</span>
              </div>
            </div>
          </div>
        </section>

        <!-- ประวัติการโอน -->
        <section v-if="data.payouts.length">
          <h2 class="section-title mb-2">ประวัติการโอน</h2>
          <div class="card divide-y divide-[#EEF2F2] !p-0">
            <div v-for="p in data.payouts" :key="p.id" class="line">
              <div>
                <b>โอน {{ formatDate(p.paid_at) }}</b>
                <span>{{ p.earning_count }} งาน<template v-if="p.withholding_amount"> · ก่อนหัก {{ money(p.gross_amount) }} · หัก ณ ที่จ่าย {{ money(p.withholding_amount) }}</template></span>
                <a v-if="p.certificate_no" href="#" class="text-[var(--color-accent)] font-semibold" @click.prevent="openCertificate(p)">ดาวน์โหลดหนังสือรับรอง 50 ทวิ</a>
              </div>
              <b class="amt">{{ money(p.net_amount) }}</b>
            </div>
          </div>
          <p v-if="Number(data.withholding_percent) > 0" class="text-xs text-[#889696] mt-2">หัก ณ ที่จ่าย {{ data.withholding_percent }}% เมื่อโอนครั้งละ {{ money(data.withholding_min) }} บาทขึ้นไป — ใช้หนังสือ 50 ทวิ ประกอบการยื่นภาษีประจำปี</p>
        </section>
      </template>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { baht as money } from '../lib/money';
import { apiErrorMessage } from '../lib/apiError';
import { openPendingTab } from '../lib/openTab';

const toast = useToast();
const loading = ref(true);
const saving = ref(false);
const error = ref('');
const data = ref(null);
const editingAccount = ref(false);
const account = reactive({ bank: '', number: '', name: '', promptpay: '', address: '' });

function formatDate(iso) {
  if (!iso) return '-';
  return new Date(iso).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit', timeZone: 'Asia/Bangkok' });
}
function basis(e) {
  if (e.source === 'board') return 'ยอดที่ตกลงตอนได้งาน';
  if (e.rate) return `${Number(e.rate).toLocaleString('th-TH')} × ${e.days} วัน`;
  return `${e.days} วัน`;
}
function statusLabel(e) {
  if (e.status === 'awaiting_approval') return 'รออนุมัติ';
  if (e.status === 'approved') return e.due_on ? `รอโอน · ${formatDate(`${e.due_on}T00:00:00+07:00`)}` : 'รอโอน';
  if (e.status === 'paid') return 'โอนแล้ว';
  return 'ไม่จ่าย';
}

async function load() {
  try {
    const res = await api.get('/staff/earnings');
    data.value = res.data.data;
    error.value = '';
  } catch (e) {
    error.value = apiErrorMessage(e, 'โหลดข้อมูลไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

function startEdit() {
  // เลขเต็มไม่ส่งกลับมา — กรอกใหม่ทั้งชุด เติมเฉพาะส่วนที่เห็นได้
  Object.assign(account, { bank: data.value.account?.bank || '', number: '', name: data.value.account?.name || '', promptpay: '', address: '' });
  editingAccount.value = true;
}

async function saveAccount() {
  saving.value = true;
  try {
    const res = await api.put('/staff/payout-account', { ...account });
    data.value.account = res.data.data.account;
    editingAccount.value = false;
    toast.success(res.data.message || 'บันทึกแล้ว');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    saving.value = false;
  }
}

async function openCertificate(p) {
  // เปิดแท็บก่อนรอ API — Safari บล็อก window.open ที่เกิดหลัง await
  const tab = openPendingTab();
  try {
    const res = await api.get(`/staff/payouts/${p.id}/certificate`);
    if (tab) tab.location.href = res.data.data.url;
    else window.location.href = res.data.data.url;
  } catch (e) {
    tab?.close();
    toast.error(apiErrorMessage(e, 'เปิดหนังสือรับรองไม่สำเร็จ'));
  }
}

onMounted(load);
</script>

<style scoped>
.earn-page, .earn-page h1, .earn-page h2 { font-family: 'DB Heavent', sans-serif; }
.card { background: #fff; border: 1px solid #E8EEEF; border-radius: 16px; padding: 16px; }
.stat { display: flex; flex-direction: column; gap: 4px; padding: 12px 14px; }
.stat span { font-size: 12px; color: #889696; font-weight: 700; }
.stat b { font-size: 20px; color: #1a1c1c; }
.section-title { font-size: 18px; font-weight: 700; color: #1a1c1c; }
.section-title small { font-size: 12px; color: #889696; font-weight: 600; margin-left: 4px; }
.line { display: flex; justify-content: space-between; gap: 12px; padding: 12px 16px; align-items: flex-start; }
.line > div:first-child { display: flex; flex-direction: column; gap: 2px; font-size: 13px; color: #505E5E; min-width: 0; }
.line b { color: #1a1c1c; font-size: 14.5px; }
.line .amt { font-size: 16px; white-space: nowrap; display: block; }
.chip { display: inline-block; margin-top: 3px; font-size: 11.5px; font-weight: 700; border-radius: 999px; padding: 1px 8px; background: #F3F4F6; color: #4B5563; white-space: nowrap; }
.chip.approved { background: #ECFDF5; color: #2D7A4F; }
.chip.paid { background: #EFF6FF; color: #1D4ED8; }
.chip.void { background: #FEF2F2; color: #B91C1C; }
.link-btn { font-size: 13px; font-weight: 700; color: var(--color-accent); background: none; border: none; cursor: pointer; }
.field { display: flex; flex-direction: column; gap: 4px; font-size: 12.5px; color: #505E5E; font-weight: 600; }
.field input { border: 1px solid #D7E0E1; border-radius: 10px; padding: 9px 12px; font-size: 14px; color: #1a1c1c; font-family: inherit; outline: none; }
.field input:focus { border-color: var(--color-accent); }
.primary { background: var(--color-accent); color: #fff; border: none; border-radius: 10px; padding: 9px 18px; font-weight: 700; cursor: pointer; }
.primary:disabled { opacity: 0.5; }
.ghost { background: #fff; color: #505E5E; border: 1px solid #D7E0E1; border-radius: 10px; padding: 9px 18px; font-weight: 700; cursor: pointer; }
@media (max-width: 480px) {
  .stat b { font-size: 16px; }
}
</style>
