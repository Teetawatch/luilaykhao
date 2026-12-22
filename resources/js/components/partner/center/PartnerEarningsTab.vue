<template>
  <div class="space-y-5">
    <div class="grid gap-5 xl:grid-cols-[1fr_340px]">
      <PartnerEarningsPanel :partner="partner" />

      <div class="space-y-5">
        <PartnerWithdrawCard
          v-if="partner.withdrawal"
          :state="partner.withdrawal"
          :account="partner.payout_account"
          @updated="(w) => $emit('patch', { withdrawal: w })"
          @edit-account="$emit('go', 'account')"
        />

        <!-- ประวัติการโอน -->
        <section class="pc-card p-5">
          <p class="pc-title">ประวัติการโอน</p>
          <p v-if="!payouts.length" class="mt-2 text-[13px] text-[#6B7C73]">ยังไม่มีการโอน — ทีมงานโอนเข้าบัญชีที่คุณแจ้งไว้ แล้วจะขึ้นที่นี่</p>
          <div v-for="p in payouts" :key="p.id" class="flex items-center justify-between gap-3 border-b border-[#EEF2F0] py-2.5 last:border-0">
            <div class="min-w-0">
              <p class="text-[14px] font-bold text-[var(--color-primary)]">{{ thaiDate(p.paid_at) }}</p>
              <p class="truncate text-[12px] text-[#6B7C73]">{{ p.commission_count }} รายการ<template v-if="p.reference"> · อ้างอิง {{ p.reference }}</template></p>
            </div>
            <p class="shrink-0 text-[15px] font-black text-[var(--color-accent)]">{{ baht(p.amount) }}</p>
          </div>
        </section>
      </div>
    </div>

    <!-- รายการคอม -->
    <section class="pc-card p-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="pc-title">รายการค่าคอมมิชชัน</p>
        <div class="pc-seg max-w-full overflow-x-auto">
          <button v-for="t in tabs" :key="t.key || 'all'" class="shrink-0" :class="{ 'is-on': filter === t.key }" @click="setFilter(t.key)">{{ t.label }}</button>
        </div>
      </div>
      <p class="mt-1 text-[12px] text-[#8A9A92]">รอเดินทาง = ลูกค้ายังไม่เดินทาง · รอโอน = อนุมัติแล้ว ถอนได้ · ไม่ได้คอมมิชชัน = ยกเลิก/คืนเงิน</p>
      <div v-if="!rows.length && !loading" class="py-10 text-center">
        <span class="material-symbols-rounded text-[36px] text-[#C5D0CA]">receipt_long</span>
        <p class="mt-1 text-[14px] text-[#6B7C73]">ยังไม่มีรายการ</p>
      </div>
      <div class="mt-2">
        <PartnerCommissionRow v-for="c in rows" :key="c.id" :row="c" />
      </div>
      <button v-if="hasMore" :disabled="loading" class="pc-btn mt-3 w-full" @click="loadRows(page + 1)">
        {{ loading ? 'กำลังโหลด...' : 'ดูเพิ่ม' }}
      </button>
    </section>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import api from '../../../lib/axios';
import { useToast } from '../../../lib/toast';
import { baht, thaiDate } from '../../../lib/partnerFormat';
import PartnerEarningsPanel from '../PartnerEarningsPanel.vue';
import PartnerWithdrawCard from '../PartnerWithdrawCard.vue';
import PartnerCommissionRow from './PartnerCommissionRow.vue';
import { apiErrorMessage } from '../../../lib/apiError';

defineProps({ partner: { type: Object, required: true } });
defineEmits(['patch', 'go']);

const toast = useToast();

const tabs = [
  { key: null, label: 'ทั้งหมด' },
  { key: 'pending', label: 'รอเดินทาง' },
  { key: 'approved', label: 'รอโอน' },
  { key: 'paid', label: 'โอนแล้ว' },
  { key: 'void', label: 'ไม่ได้คอมมิชชัน' },
];
const filter = ref(null);
const rows = ref([]);
const page = ref(1);
const hasMore = ref(false);
const loading = ref(false);
const payouts = ref([]);

async function loadRows(p) {
  loading.value = true;
  try {
    const params = { page: p };
    if (filter.value) params.status = filter.value;
    const res = await api.get('/partner/commissions', { params });
    rows.value = p === 1 ? res.data.data : [...rows.value, ...res.data.data];
    page.value = res.data.meta.current_page;
    hasMore.value = res.data.meta.current_page < res.data.meta.last_page;
  } catch (e) {
    toast.error(apiErrorMessage(e, 'โหลดรายการไม่สำเร็จ'));
  } finally {
    loading.value = false;
  }
}

function setFilter(key) {
  filter.value = key;
  loadRows(1);
}

async function loadPayouts() {
  try {
    const res = await api.get('/partner/payouts');
    payouts.value = (res.data.data || []).slice(0, 6);
  } catch {
    payouts.value = [];
  }
}

onMounted(() => {
  loadRows(1);
  loadPayouts();
});
</script>
