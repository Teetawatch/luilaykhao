<template>
  <div class="min-h-screen bg-[var(--color-sand)] pb-16 sm:pb-32">
    <PageHeader
      :title="$t('ครีเอเตอร์ เล่าทริป')"
      :subtitle="$t('เล่าทริปที่อยากแนะนำ ได้โบนัสและค่าคอมมิชชันจริง')"
      :crumbs="[{ to: '/feed', label: $t('ฟีดจากนักเดินทาง') }]"
      container="max-w-2xl px-4 sm:px-6"
    />
    <div class="max-w-2xl mx-auto px-4 sm:px-6 pt-6 sm:pt-8 space-y-5">
      <div v-if="loading" class="flex justify-center py-14 sm:py-24">
        <div class="w-10 h-10 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
      </div>

      <div v-else-if="failed" class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6 text-center">
        <p class="font-bold text-[#1a1c1c]">{{ $t('โหลดข้อมูลไม่สำเร็จ ลองอีกครั้ง') }}</p>
        <button class="mt-4 rounded-full bg-[var(--color-accent)] px-5 py-2.5 text-sm font-bold text-white" @click="load">{{ $t('ลองอีกครั้ง') }}</button>
      </div>

      <!-- ── ยังไม่สมัคร ── -->
      <template v-else-if="!data.joined">
        <section class="rounded-[0.875rem] border border-[#F3E3BF] bg-gradient-to-b from-[#FFF7E6] to-white p-6 sm:p-8">
          <span class="material-symbols-rounded text-[36px] text-[#B45309]">edit_note</span>
          <h2 class="mt-2 text-[24px] sm:text-[28px] font-bold text-[#1a1c1c]">{{ $t('เล่าทริป ได้เงินจริง') }}</h2>
          <p class="mt-1 text-[14px] leading-relaxed text-[var(--color-text-muted)]">{{ $t('รูปและเรื่องเล่าของคุณช่วยให้คนอื่นตัดสินใจไปเที่ยว เราจึงแบ่งรายได้ให้คุณ') }}</p>
          <ul class="mt-5 divide-y divide-[#F1E7D3]">
            <li v-for="way in ways" :key="way.label" class="flex items-center gap-3 py-3">
              <span class="material-symbols-rounded text-[22px] text-[var(--color-accent)]">{{ way.icon }}</span>
              <span class="flex-1 text-[14px] text-[#1a1c1c]">{{ way.label }}</span>
              <b class="text-[14px] text-[var(--color-accent)] text-right">{{ way.value }}</b>
            </li>
          </ul>
          <p v-if="terms.min_payout > 0" class="mt-3 text-[12px] font-bold text-[#889696]">
            {{ $t('โอนเมื่อยอดรอโอนครบ {amount}', { amount: money(terms.min_payout) }) }}
          </p>
        </section>

        <p v-if="data.unclaimed_featured > 0 && terms.enabled" class="flex gap-2 rounded-2xl bg-[#FFF4D6] p-4 text-[13px] font-bold text-[#8A5A00]">
          <span class="material-symbols-rounded text-[20px]">workspace_premium</span>
          {{ $t('มี {count} โพสต์ของคุณที่ทีมงานคัดเลือกแล้ว สมัครตอนนี้รับโบนัสย้อนหลัง', { count: data.unclaimed_featured }) }}
        </p>

        <ul class="rounded-[0.875rem] border border-[var(--color-sand-dark)] bg-white p-5 space-y-2 text-[13px] text-[var(--color-text-muted)]">
          <li v-for="rule in rules" :key="rule" class="flex gap-2">
            <span class="material-symbols-rounded text-[16px] text-[#889696]">check_circle</span>{{ rule }}
          </li>
        </ul>

        <p v-if="!terms.enabled" class="rounded-2xl bg-[#EEF1F1] p-4 text-[13px] font-bold text-[var(--color-text-muted)]">{{ $t('ตอนนี้ยังไม่เปิดรับสมัครครีเอเตอร์') }}</p>
        <p v-else-if="!isLoggedIn" class="rounded-2xl bg-white border border-[var(--color-sand-dark)] p-4 text-[13px] text-[var(--color-text-muted)]">
          <router-link :to="{ path: '/login', query: { redirect: '/creator' } }" class="font-bold text-[var(--color-accent)]">{{ $t('เข้าสู่ระบบ') }}</router-link>
          {{ $t('เพื่อสมัครเป็นครีเอเตอร์') }}
        </p>
        <p v-else-if="!data.eligible" class="flex gap-2 rounded-2xl bg-[#E9F5EE] p-4 text-[13px] font-bold text-[var(--color-accent)]">
          <span class="material-symbols-rounded text-[20px]">hiking</span>{{ $t('สมัครได้หลังเดินทางกับเราอย่างน้อย 1 ทริป') }}
        </p>
        <div v-else class="space-y-3">
          <label class="flex items-start gap-3 cursor-pointer text-[14px] text-[#1a1c1c]">
            <input v-model="accepted" type="checkbox" class="mt-1 h-4 w-4 accent-[var(--color-accent)]" />
            {{ $t('ฉันยอมรับเงื่อนไขครีเอเตอร์ข้างต้น') }}
          </label>
          <button
            class="w-full rounded-full bg-[var(--color-accent)] py-3.5 text-[15px] font-bold text-white disabled:opacity-50"
            :disabled="!accepted || joining"
            @click="join"
          >{{ joining ? $t('กำลังสมัคร...') : $t('สมัครเป็นครีเอเตอร์') }}</button>
        </div>
      </template>

      <!-- ── สมัครแล้ว ── -->
      <template v-else>
        <p v-if="data.partner_status !== 'active'" class="rounded-2xl bg-amber-50 border border-amber-200 p-4 text-[13px] font-bold text-amber-800">
          {{ $t('บัญชีหยุดชั่วคราว — การจองใหม่จะไม่นับค่าคอมมิชชัน') }}
        </p>

        <!-- ยอดรอโอน เทียบขั้นต่ำ -->
        <section class="rounded-[0.875rem] border border-[var(--color-sand-dark)] bg-white p-6">
          <p class="text-[13px] font-bold text-[#889696]">{{ $t('ยอดรอโอน') }}</p>
          <p class="mt-1 text-[34px] font-bold text-[#1a1c1c] leading-none">{{ money(summary.approved) }}</p>
          <template v-if="minPayout > 0">
            <div class="mt-4 h-2 rounded-full bg-[#EDF1F1] overflow-hidden">
              <div class="h-full rounded-full bg-[var(--color-accent)] transition-all" :style="{ width: `${progress}%` }"></div>
            </div>
            <p class="mt-2 text-[12px] font-bold" :class="reached ? 'text-[var(--color-accent)]' : 'text-[#889696]'">
              {{ reached ? $t('ครบยอดขั้นต่ำแล้ว ทีมงานจะโอนรอบถัดไป') : $t('อีก {amount} ถึงยอดโอนขั้นต่ำ', { amount: money(minPayout - summary.approved) }) }}
            </p>
          </template>
          <div class="mt-5 grid grid-cols-2 gap-3 text-[13px]">
            <div><p class="text-[#889696]">{{ $t('รอเดินทาง') }}</p><b class="text-[16px] text-[#1a1c1c]">{{ money(summary.pending) }}</b></div>
            <div><p class="text-[#889696]">{{ $t('โอนแล้ว') }}</p><b class="text-[16px] text-[#1a1c1c]">{{ money(summary.paid) }}</b></div>
          </div>
        </section>

        <!-- ขอถอนเงินเอง (Creator Partner เฟส 2) -->
        <PartnerWithdrawCard
          v-if="data.withdrawal"
          :state="data.withdrawal"
          :account="data.payout_account"
          @updated="(w) => { data.withdrawal = w; }"
          @edit-account="editingAccount = true"
        />

        <!-- ลิงก์ติดตาม + รายได้จากคลิก อยู่หน้าพาร์ทเนอร์ (ภาษาไทย) -->
        <router-link to="/partner/dashboard" class="flex items-center gap-3 rounded-[0.875rem] border border-[var(--color-sand-dark)] bg-white p-5">
          <span class="material-symbols-rounded text-[22px] text-[var(--color-accent)]">add_link</span>
          <span class="min-w-0 flex-1">
            <span class="block text-[14px] font-bold text-[#1a1c1c]">{{ $t('ลิงก์ติดตามและรายได้จากคลิก') }}</span>
            <span class="block text-[12px] text-[#889696]">{{ $t('สร้างลิงก์ทริปพร้อม QR ดูว่ามีคนกดและจองจากที่ไหน') }}</span>
          </span>
          <span class="material-symbols-rounded text-[20px] text-[#889696]">chevron_right</span>
        </router-link>

        <!-- บัญชีรับเงิน + โค้ด -->
        <section class="rounded-[0.875rem] border border-[var(--color-sand-dark)] bg-white p-5">
          <div class="flex items-start gap-3">
            <span class="material-symbols-rounded text-[22px]" :class="data.payout_account ? 'text-[var(--color-accent)]' : 'text-[#B45309]'">account_balance</span>
            <div class="flex-1 min-w-0">
              <p class="text-[14px] font-bold text-[#1a1c1c]">{{ $t('บัญชีรับเงิน') }}</p>
              <p v-if="data.payout_account" class="text-[13px] text-[var(--color-text-muted)]">
                {{ data.payout_account.bank }} {{ data.payout_account.number_masked }} · {{ data.payout_account.name }}
              </p>
              <p v-else class="text-[13px] text-[var(--color-text-muted)]">{{ $t('ยังไม่มีบัญชีรับเงิน — เพิ่มไว้เพื่อให้ทีมงานโอนได้') }}</p>
            </div>
            <button v-if="!editingAccount" class="text-[13px] font-bold text-[var(--color-accent)]" @click="editingAccount = true">
              {{ data.payout_account ? $t('แก้ไข') : $t('เพิ่มบัญชี') }}
            </button>
          </div>
          <form v-if="editingAccount" class="mt-4 grid gap-3" @submit.prevent="saveAccount">
            <input v-model.trim="account.bank" required maxlength="60" class="creator-input" :placeholder="$t('ธนาคาร หรือ พร้อมเพย์')" />
            <input v-model.trim="account.number" required maxlength="30" inputmode="numeric" class="creator-input" :placeholder="$t('เลขบัญชี / เบอร์พร้อมเพย์')" />
            <input v-model.trim="account.name" required maxlength="100" class="creator-input" :placeholder="$t('ชื่อบัญชี')" />
            <div class="flex gap-2">
              <button type="submit" class="flex-1 rounded-full bg-[var(--color-accent)] py-2.5 text-[14px] font-bold text-white disabled:opacity-50" :disabled="savingAccount">{{ $t('บันทึก') }}</button>
              <button type="button" class="rounded-full border border-[var(--color-sand-dark)] px-5 text-[14px] font-bold text-[var(--color-text-muted)]" @click="editingAccount = false">{{ $t('ยกเลิก') }}</button>
            </div>
          </form>
          <div class="mt-4 flex items-center gap-3 border-t border-[#F1F4F4] pt-4">
            <span class="text-[13px] text-[#889696]">{{ $t('โค้ดของคุณ') }}</span>
            <b class="flex-1 text-right tracking-widest text-[15px] text-[#1a1c1c]">{{ data.code }}</b>
            <button class="material-symbols-rounded text-[18px] text-[#889696]" :aria-label="$t('คัดลอก')" @click="copyCode">content_copy</button>
          </div>
        </section>

        <router-link to="/feed" class="flex items-center justify-center gap-2 rounded-full bg-[var(--color-accent)] py-3.5 text-[15px] font-bold text-white">
          <span class="material-symbols-rounded text-[20px]">dynamic_feed</span>{{ $t('ไปเล่าทริปในฟีด') }}
        </router-link>
      </template>

      <!-- ── สถิติรายโพสต์ (ทั้งคนที่สมัครแล้วและยังไม่สมัคร ถ้ามีโพสต์) ── -->
      <section v-if="!loading && !failed && stats.posts.length" class="rounded-[0.875rem] border border-[var(--color-sand-dark)] bg-white p-5">
        <h3 class="text-[16px] font-bold text-[#1a1c1c]">{{ $t('สถิติโพสต์ของคุณ') }}</h3>
        <div class="mt-3 grid grid-cols-4 gap-2 text-center">
          <div v-for="t in statTotals" :key="t.label" class="rounded-xl bg-[#F6F8F8] py-2.5">
            <b class="block text-[17px] text-[#1a1c1c]">{{ t.value }}</b>
            <span class="text-[11px] text-[#889696]">{{ t.label }}</span>
          </div>
        </div>
        <ul class="mt-4 divide-y divide-[#F1F4F4]">
          <li v-for="p in stats.posts" :key="p.id">
            <router-link :to="`/feed/${p.id}`" class="flex gap-3 py-3">
              <img v-if="p.cover_url" :src="p.cover_url" alt="" loading="lazy" class="w-14 h-14 rounded-xl object-cover bg-[#EDF1F1] shrink-0" />
              <div class="min-w-0 flex-1">
                <p class="truncate text-[14px] font-bold text-[#1a1c1c]">
                  <span v-if="p.featured" class="material-symbols-rounded text-[15px] text-[#B45309] align-[-2px]">workspace_premium</span>
                  {{ p.title || p.excerpt || p.trip_title }}
                </p>
                <p class="text-[12px] text-[#889696]">
                  {{ $t('อ่าน {n}', { n: p.views }) }} · {{ $t('กดดูทริป {n}', { n: p.trip_clicks }) }} · {{ $t('จอง {n}', { n: p.bookings }) }}
                  <template v-if="p.status === 'hidden'"> · <span class="text-[#B91C1C]">{{ $t('ถูกซ่อน') }}</span></template>
                </p>
              </div>
              <b class="shrink-0 text-[14px]" :class="p.earned > 0 ? 'text-[var(--color-accent)]' : 'text-[#B0BABA]'">{{ money(p.earned) }}</b>
            </router-link>
          </li>
        </ul>
      </section>

      <!-- ── รายได้ + ประวัติการโอน ── -->
      <template v-if="!loading && !failed && data.joined">
        <section class="rounded-[0.875rem] border border-[var(--color-sand-dark)] bg-white p-5">
          <h3 class="text-[16px] font-bold text-[#1a1c1c]">{{ $t('รายได้ล่าสุด') }}</h3>
          <p v-if="!earnings.length" class="py-5 text-center text-[13px] text-[#889696]">{{ $t('ยังไม่มีรายได้ — เล่าทริปแรกของคุณในฟีด แล้วรอทีมงานคัดเลือก') }}</p>
          <ul v-else class="mt-2 divide-y divide-[#F1F4F4]">
            <li v-for="c in earnings" :key="c.id" class="flex items-center gap-3 py-3">
              <span class="material-symbols-rounded text-[20px]" :class="c.type === 'bonus' ? 'text-[#B45309]' : 'text-[var(--color-accent)]'">
                {{ c.type === 'bonus' ? 'workspace_premium' : 'confirmation_number' }}
              </span>
              <div class="min-w-0 flex-1">
                <p class="truncate text-[14px] font-bold text-[#1a1c1c]">{{ c.type === 'bonus' ? $t('โบนัสโพสต์ที่คัดเลือก') : (c.trip_title || $t('ทริป')) }}</p>
                <p class="truncate text-[12px] text-[#889696]">
                  <template v-if="c.type === 'bonus'">{{ c.trip_title }}</template>
                  <template v-else>{{ c.trip_post_id ? $t('จองจากโพสต์ · {seats} ที่นั่ง', { seats: c.seats }) : $t('จองผ่านโค้ด · {seats} ที่นั่ง', { seats: c.seats }) }}</template>
                </p>
              </div>
              <div class="text-right shrink-0">
                <b class="block text-[14px]" :class="c.status === 'void' ? 'text-[#B0BABA] line-through' : 'text-[#1a1c1c]'">{{ money(c.amount) }}</b>
                <span class="text-[11px] font-bold" :class="statusClass(c.status)">{{ statusLabel(c.status) }}</span>
              </div>
            </li>
          </ul>
          <button v-if="hasMore" :disabled="rowsLoading" class="mt-3 w-full rounded-xl border border-[var(--color-sand-dark)] py-2.5 text-[13px] font-bold text-[var(--color-text-muted)]" @click="loadEarnings(page + 1)">
            {{ rowsLoading ? $t('กำลังโหลด...') : $t('ดูเพิ่ม') }}
          </button>
        </section>

        <section v-if="payouts.length" class="rounded-[0.875rem] border border-[var(--color-sand-dark)] bg-white p-5">
          <h3 class="text-[16px] font-bold text-[#1a1c1c]">{{ $t('ประวัติการโอน') }}</h3>
          <ul class="mt-2 divide-y divide-[#F1F4F4]">
            <li v-for="p in payouts" :key="p.id" class="flex items-center justify-between py-3 text-[13px]">
              <div>
                <p class="font-bold text-[#1a1c1c]">{{ dateLabel(p.paid_at) }}</p>
                <p class="text-[#889696]">{{ $t('{count} รายการ', { count: p.commission_count }) }}<template v-if="p.reference"> · {{ p.reference }}</template></p>
              </div>
              <b class="text-[15px] text-[var(--color-accent)]">{{ money(p.amount) }}</b>
            </li>
          </ul>
        </section>

        <ul class="rounded-[0.875rem] border border-[var(--color-sand-dark)] bg-white p-5 space-y-2 text-[13px] text-[var(--color-text-muted)]">
          <li v-for="rule in rules" :key="rule" class="flex gap-2">
            <span class="material-symbols-rounded text-[16px] text-[#889696]">check_circle</span>{{ rule }}
          </li>
        </ul>
      </template>
    </div>
  </div>
</template>

<script setup>
import { $t, DATE_LOCALE } from '@/i18n';
import { computed, onMounted, ref } from 'vue';
import { useHead } from '@unhead/vue';
import PartnerWithdrawCard from '../components/partner/PartnerWithdrawCard.vue';
import PageHeader from '../components/PageHeader.vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';
import { useAuthStore } from '../stores/auth';
import { bahtExact as money } from '../lib/money';
import { apiErrorMessage } from '../lib/apiError';

/**
 * ครีเอเตอร์ "เล่าทริป" บนเว็บ — แบบเดียวกับหน้าในแอป (CreatorScreen)
 * ตัวเลขทุกตัวมาจาก GET /me/creator (SiteSettings) แก้ที่ /admin/settings แล้วเปลี่ยนตาม
 * ยอด/ประวัติ/บัญชีรับเงิน ใช้เส้นทาง /partner/* ร่วมกับพาร์ทเนอร์
 */
useHead({ title: computed(() => $t('ครีเอเตอร์ เล่าทริป')) });

const toast = useToast();
const auth = useAuthStore();
const isLoggedIn = computed(() => auth.isLoggedIn);

const loading = ref(true);
const failed = ref(false);
const data = ref({ joined: false, terms: {} });
const stats = ref({ totals: {}, posts: [] });
const accepted = ref(false);
const joining = ref(false);

const earnings = ref([]);
const page = ref(1);
const hasMore = ref(false);
const rowsLoading = ref(false);
const payouts = ref([]);

const editingAccount = ref(false);
const savingAccount = ref(false);
const account = ref({ bank: '', number: '', name: '' });

const terms = computed(() => ({ enabled: true, ...(data.value.terms || {}) }));
const summary = computed(() => data.value.summary || { approved: 0, pending: 0, paid: 0, min_payout: 0 });
const minPayout = computed(() => Number(summary.value.min_payout ?? terms.value.min_payout ?? 0));
const reached = computed(() => minPayout.value <= 0 || Number(summary.value.approved) >= minPayout.value);
const progress = computed(() => (minPayout.value > 0 ? Math.min(100, (Number(summary.value.approved) / minPayout.value) * 100) : 100));

function percent(n) {
  const value = Number(n || 0);
  return Number.isInteger(value) ? String(value) : value.toFixed(1);
}

const ways = computed(() => [
  { icon: 'photo_camera', label: $t('โพสต์รูปที่ทีมงานคัดเลือก'), value: $t('{amount}/โพสต์', { amount: money(terms.value.bonus_moment) }) },
  { icon: 'menu_book', label: $t('เรื่องเล่าที่ทีมงานคัดเลือก'), value: $t('{amount}/โพสต์', { amount: money(terms.value.bonus_story) }) },
  {
    icon: 'confirmation_number',
    label: $t('มีคนกด "ดูทริปนี้" จากโพสต์แล้วจอง'),
    value: $t('{percent}% สูงสุด {cap}/ใบจอง', { percent: percent(terms.value.commission_percent), cap: money(terms.value.commission_cap) }),
  },
]);

const rules = computed(() => [
  $t('โบนัสได้ทันทีที่ทีมงานคัดเลือก · โพสต์ที่ถูกซ่อนหรือลบก่อนโอนจะไม่ได้โบนัส'),
  $t('ค่าคอมมิชชันได้เมื่อผู้จองเดินทางจริงและชำระครบ คิดจากค่าทริปหลังส่วนลด'),
  $t('จองเองหรือยกเลิกการจองไม่นับค่าคอมมิชชัน'),
  ...(minPayout.value > 0 || terms.value.min_payout > 0
    ? [$t('โอนเมื่อยอดรอโอนครบ {amount}', { amount: money(minPayout.value || terms.value.min_payout) })]
    : []),
  $t('ทีมงานโอนเข้าบัญชีที่คุณกรอกไว้ ยอดที่ยังไม่ครบสะสมไว้รอบถัดไป'),
]);

const statTotals = computed(() => [
  { label: $t('อ่าน'), value: stats.value.totals.views ?? 0 },
  { label: $t('กดดูทริป'), value: stats.value.totals.trip_clicks ?? 0 },
  { label: $t('การจอง'), value: stats.value.totals.bookings ?? 0 },
  { label: $t('รายได้'), value: money(stats.value.totals.earned) },
]);

function statusLabel(status) {
  return { pending: $t('รอเดินทาง'), approved: $t('รอโอน'), paid: $t('โอนแล้ว') }[status] || $t('ไม่ได้');
}

function statusClass(status) {
  return { pending: 'text-[#B45309]', approved: 'text-[var(--color-accent)]', paid: 'text-[#1a1c1c]' }[status] || 'text-[#889696]';
}

function dateLabel(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Bangkok' });
}

// คนที่ยังไม่ล็อกอินก็อ่านเงื่อนไขได้ — ใช้ตัวเลขชุดเดียวกับที่หน้าสมัครแสดง
async function loadPublicTerms() {
  const res = await api.get('/creator/terms');
  data.value = { joined: false, eligible: false, terms: res.data.data || {} };
}

async function load() {
  loading.value = true;
  failed.value = false;
  try {
    if (!isLoggedIn.value) {
      await loadPublicTerms();
      return;
    }
    const [me, posts] = await Promise.all([api.get('/me/creator'), api.get('/me/creator/posts')]);
    data.value = me.data.data || { joined: false, terms: {} };
    stats.value = posts.data.data || { totals: {}, posts: [] };
    if (data.value.joined) await Promise.all([loadEarnings(1), loadPayouts()]);
  } catch {
    failed.value = true;
  } finally {
    loading.value = false;
  }
}

async function loadEarnings(next) {
  rowsLoading.value = true;
  try {
    const res = await api.get('/partner/commissions', { params: { page: next } });
    const rows = res.data.data || [];
    earnings.value = next === 1 ? rows : [...earnings.value, ...rows];
    page.value = res.data.meta?.current_page ?? next;
    hasMore.value = page.value < (res.data.meta?.last_page ?? 1);
  } catch {
    if (next > 1) toast.error($t('โหลดข้อมูลไม่สำเร็จ ลองอีกครั้ง'));
  } finally {
    rowsLoading.value = false;
  }
}

async function loadPayouts() {
  try {
    const res = await api.get('/partner/payouts');
    payouts.value = res.data.data || [];
  } catch {
    // ไม่บังคับ — ยอด "โอนแล้ว" ด้านบนยังบอกภาพรวมได้
  }
}

async function join() {
  if (!accepted.value || joining.value) return;
  joining.value = true;
  try {
    const res = await api.post('/me/creator', { accept_terms: true });
    data.value = res.data.data;
    toast.success($t('สมัครแล้ว เริ่มเล่าทริปได้เลย'));
    await Promise.all([loadEarnings(1), loadPayouts()]);
  } catch (e) {
    toast.error(apiErrorMessage(e, $t('สมัครไม่สำเร็จ ลองอีกครั้ง')));
  } finally {
    joining.value = false;
  }
}

async function saveAccount() {
  if (savingAccount.value) return;
  savingAccount.value = true;
  try {
    const res = await api.put('/partner/payout-account', account.value);
    data.value = { ...data.value, payout_account: res.data.data?.payout_account };
    // มีบัญชีแล้ว ปุ่มขอถอนอาจกดได้ — ขอสถานะใหม่
    api.get('/me/creator').then((r) => { data.value = { ...data.value, withdrawal: r.data.data?.withdrawal }; }).catch(() => {});
    editingAccount.value = false;
    account.value = { bank: '', number: '', name: '' };
    toast.success($t('บันทึกบัญชีรับเงินแล้ว'));
  } catch (e) {
    toast.error(apiErrorMessage(e, $t('บันทึกไม่สำเร็จ')));
  } finally {
    savingAccount.value = false;
  }
}

async function copyCode() {
  try {
    await navigator.clipboard.writeText(data.value.code || '');
    toast.success($t('คัดลอกแล้ว'));
  } catch {
    // ไม่มีสิทธิ์คลิปบอร์ด — โค้ดยังเห็นอยู่บนหน้า
  }
}

onMounted(load);
</script>

<style scoped>
.creator-input {
  width: 100%;
  border: 1px solid #e8eeef;
  border-radius: 12px;
  padding: 10px 14px;
  font-size: 14px;
  background: #fff;
}
.creator-input:focus {
  outline: none;
  border-color: var(--color-accent);
}
</style>
