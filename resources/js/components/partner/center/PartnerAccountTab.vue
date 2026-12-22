<template>
  <div class="space-y-5">
    <div class="grid gap-5 xl:grid-cols-[1fr_1.4fr]">
      <!-- ข้อมูลพาร์ทเนอร์ -->
      <section class="pc-card p-5">
        <p class="pc-title">ข้อมูลพาร์ทเนอร์</p>
        <dl class="mt-3 divide-y divide-[#EEF2F0] text-[14px]">
          <div v-for="row in infoRows" :key="row.label" class="flex items-center justify-between gap-3 py-2.5">
            <dt class="text-[#6B7C73]">{{ row.label }}</dt>
            <dd class="text-right font-bold text-[var(--color-primary)]">
              <span v-if="row.chip" class="pc-chip" :class="row.chipClass">{{ row.value }}</span>
              <template v-else>{{ row.value }}</template>
            </dd>
          </div>
        </dl>
        <p class="mt-3 text-[12px] text-[#8A9A92]">อยากเปลี่ยนชื่อที่ลูกค้าเห็น โค้ด หรืออัตราคอมมิชชัน ทักทีมงานได้เลย</p>
      </section>

      <!-- เอกสารรับเงิน / บัญชีรับเงิน -->
      <section class="pc-card p-5" :class="needsDocs ? '!border-amber-300' : ''">
        <div class="flex items-start justify-between gap-3">
          <div class="min-w-0">
            <p class="pc-title">{{ docsRequired ? 'เอกสารรับเงิน' : 'บัญชีรับค่าคอมมิชชัน' }}</p>
            <p class="pc-sub">โอนเข้าบัญชีชื่อเดียวกับบัตรประชาชนของคุณเท่านั้น</p>
          </div>
          <button v-if="!editing" class="pc-btn shrink-0" @click="startEdit">{{ editLabel }}</button>
        </div>

        <template v-if="!editing">
          <div class="mt-4 flex items-center gap-3 rounded-xl bg-[#F4F7F5] p-3.5">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-[var(--color-accent)]">
              <span class="material-symbols-rounded text-[20px]">account_balance</span>
            </span>
            <div class="min-w-0">
              <p v-if="partner.payout_account" class="truncate text-[14px] font-bold text-[var(--color-primary)]">{{ partner.payout_account.bank }} {{ partner.payout_account.number_masked }}</p>
              <p v-if="partner.payout_account" class="truncate text-[13px] text-[#4A5B53]">{{ partner.payout_account.name }}</p>
              <p v-else class="text-[14px] font-bold text-red-600">ยังไม่ได้ใส่บัญชีรับเงิน</p>
            </div>
          </div>
          <div v-if="docsRequired" class="mt-3 grid grid-cols-2 gap-2">
            <div v-for="d in docItems" :key="d.key" class="flex items-center gap-2 rounded-xl border p-3" :class="d.ok ? 'border-[#CFE3D8]' : 'border-amber-200 bg-amber-50'">
              <span class="material-symbols-rounded text-[20px]" :class="d.ok ? 'text-[var(--color-accent)]' : 'text-amber-700'">{{ d.ok ? 'check_circle' : 'error' }}</span>
              <span class="text-[13px] font-bold" :class="d.ok ? 'text-[var(--color-primary)]' : 'text-amber-900'">{{ d.label }}</span>
            </div>
          </div>
          <p v-if="needsDocs" class="mt-3 text-[13px] font-bold text-amber-800">ส่งให้ครบก่อนขอถอนเงิน</p>
          <p v-else-if="docsRequired && !partner.documents.terms_current" class="mt-3 text-[13px] font-bold text-amber-800">กติกามีฉบับใหม่ — กด "{{ editLabel }}" เพื่ออ่านและยอมรับ</p>
        </template>

        <!-- ฟอร์ม -->
        <form v-else class="mt-4 space-y-3" @submit.prevent="save">
          <div class="grid gap-2 sm:grid-cols-3">
            <input v-model="account.bank" required maxlength="60" placeholder="ธนาคาร เช่น กสิกรไทย" class="pc-input" />
            <input v-model="account.number" required maxlength="30" inputmode="numeric" :placeholder="partner.payout_account ? `เลขบัญชี (เดิม ${partner.payout_account.number_masked})` : 'เลขบัญชี'" class="pc-input" />
            <input v-model="account.name" required maxlength="100" placeholder="ชื่อบัญชี (ตรงกับบัตร)" class="pc-input" />
          </div>
          <template v-if="docsRequired">
            <PartnerDocumentPicker
              ref="docPicker"
              v-model="docFiles"
              :has="{ id_card: partner.documents.id_card, bank_book: partner.documents.bank_book }"
              :need-new-bank-book="accountChanged"
            />
            <label class="flex items-start gap-2 rounded-xl bg-[#F4F7F5] p-3 text-[14px] text-[var(--color-primary)]">
              <input v-model="acceptTerms" type="checkbox" class="mt-1 accent-[var(--color-accent)]" />
              <span>ฉันอ่านและยอมรับ<a href="#partner-terms" class="font-bold text-[var(--color-accent)] underline">กติกาพาร์ทเนอร์</a>ด้านล่าง รวมถึงขั้นต่ำการถอนเงิน {{ baht(partner.terms?.minimum_payout) }}</span>
            </label>
          </template>
          <div class="flex gap-2">
            <button type="submit" :disabled="saving || (docsRequired && !acceptTerms)" class="pc-btn pc-btn--solid flex-1">{{ saving ? 'กำลังบันทึก...' : 'บันทึก' }}</button>
            <button type="button" class="pc-btn" @click="editing = false">ยกเลิก</button>
          </div>
        </form>
      </section>
    </div>

    <!-- กติกา -->
    <section id="partner-terms" class="pc-card scroll-mt-28 p-5">
      <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
          <p class="pc-title">กติกาพาร์ทเนอร์</p>
          <p v-if="partner.terms" class="pc-sub">ฉบับ {{ partner.terms.version }}<template v-if="partner.documents?.terms_accepted_at"> · คุณยอมรับเมื่อ {{ thaiDate(partner.documents.terms_accepted_at) }}<template v-if="!partner.documents.terms_current"> (ฉบับก่อน)</template></template></p>
        </div>
      </div>
      <ol class="mt-3 space-y-2">
        <li v-for="(t, i) in termItems" :key="t" class="flex gap-3 text-[14px] leading-relaxed text-[#2C4A3A]">
          <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[var(--color-accent-tint)] text-[12px] font-black text-[var(--color-accent)]">{{ i + 1 }}</span>
          <span>{{ t }}</span>
        </li>
      </ol>
    </section>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import api from '../../../lib/axios';
import { useToast } from '../../../lib/toast';
import { baht, thaiDate } from '../../../lib/partnerFormat';
import PartnerDocumentPicker from '../PartnerDocumentPicker.vue';
import { apiErrorMessage } from '../../../lib/apiError';

const props = defineProps({ partner: { type: Object, required: true } });
const emit = defineEmits(['patch']);

const toast = useToast();
const editing = ref(false);
const saving = ref(false);
const account = ref({ bank: '', number: '', name: '' });
const docFiles = ref({});
const docPicker = ref(null);
const acceptTerms = ref(false);

const docsRequired = computed(() => !!props.partner.documents?.required);
const needsDocs = computed(() => docsRequired.value && !props.partner.documents.complete);

const editLabel = computed(() => {
  if (docsRequired.value) return props.partner.documents.complete ? 'เปลี่ยน' : 'ส่งเอกสาร';
  return props.partner.payout_account ? 'แก้ไข' : 'ใส่บัญชี';
});

const docItems = computed(() => [
  { key: 'id', label: 'บัตรประชาชน', ok: !!props.partner.documents?.id_card },
  { key: 'book', label: 'หน้าสมุดบัญชี', ok: !!props.partner.documents?.bank_book },
]);

// ครีเอเตอร์ไม่มีกติกาฉบับพาร์ทเนอร์ — ใช้กติกาค่าคอมของตัวเอง
const termItems = computed(() => (docsRequired.value ? props.partner.terms?.items : props.partner.rules) || []);

const infoRows = computed(() => {
  const p = props.partner;
  return [
    { label: 'ชื่อที่ลูกค้าเห็น', value: p.display_name },
    { label: 'โค้ด', value: p.code },
    { label: 'ประเภท', value: p.kind === 'creator' ? 'ครีเอเตอร์' : 'พาร์ทเนอร์ช่วยขาย' },
    { label: 'อัตราคอมมิชชัน', value: p.rate_label, chip: true, chipClass: 'pc-chip--accent' },
    { label: 'สถานะ', value: p.status === 'active' ? 'เปิดใช้งาน' : 'หยุดชั่วคราว', chip: true, chipClass: p.status === 'active' ? 'pc-chip--accent' : '!bg-amber-50 !text-amber-800' },
    { label: 'ถอนขั้นต่ำ', value: baht(p.withdrawal?.minimum) },
  ];
});

// เปลี่ยนเลข/ชื่อบัญชี = ต้องแนบหน้าสมุดบัญชีใหม่ (เทียบกับบัญชีที่บันทึกไว้แบบปิดเลข)
const accountChanged = computed(() => {
  const saved = props.partner.payout_account;
  if (!saved) return true;
  const digits = String(account.value.number || '').replace(/\D/g, '');
  return digits.slice(-4) !== String(saved.number_masked || '').slice(-4) || account.value.name.trim() !== (saved.name || '').trim();
});

function startEdit() {
  // เติมธนาคาร/ชื่อเดิมไว้ให้ (เลขบัญชีเต็มไม่ส่งกลับมา ต้องพิมพ์ใหม่)
  const saved = props.partner.payout_account;
  account.value = { bank: saved?.bank || '', number: '', name: saved?.name || '' };
  docFiles.value = {};
  acceptTerms.value = false;
  editing.value = true;
}

function firstError(e, fallback) {
  const errors = e.response?.data?.errors;
  return (errors && Object.values(errors)[0]?.[0]) || apiErrorMessage(e, fallback);
}

async function save() {
  if (docsRequired.value) return saveDocuments();
  saving.value = true;
  try {
    const res = await api.put('/partner/payout-account', account.value);
    const fresh = await api.get('/partner').catch(() => null);
    emit('patch', { payout_account: res.data.data.payout_account, ...(fresh?.data?.data ? { withdrawal: fresh.data.data.withdrawal } : {}) });
    editing.value = false;
    toast.success('บันทึกบัญชีรับเงินแล้ว');
  } catch (e) {
    toast.error(firstError(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    saving.value = false;
  }
}

async function saveDocuments() {
  const missing = docPicker.value?.missing() || [];
  if (missing.length) {
    toast.error('กรุณาแนบ' + missing.join(' และ'));
    return;
  }
  const fd = new FormData();
  for (const k of ['bank', 'number', 'name']) fd.append(k, account.value[k] || '');
  for (const key of ['id_card_image', 'bank_book_image']) {
    const file = docFiles.value[key];
    if (file) fd.append(key, file, file.name || `${key}.jpg`);
  }
  fd.append('accept_terms', '1');
  fd.append('terms_version', props.partner.terms?.version || '');
  saving.value = true;
  try {
    const res = await api.post('/partner/documents', fd);
    emit('patch', {
      payout_account: res.data.data.payout_account,
      documents: res.data.data.documents,
      withdrawal: res.data.data.withdrawal,
    });
    docPicker.value?.clear();
    editing.value = false;
    toast.success(res.data.message || 'บันทึกเอกสารแล้ว');
  } catch (e) {
    toast.error(firstError(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    saving.value = false;
  }
}

defineExpose({ startEdit });
</script>
