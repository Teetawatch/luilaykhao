<template>
  <div class="min-h-screen bg-[var(--color-sand)] pb-16 sm:pb-32">
    <PageHeader
      :title="$t('แต้มสะสม')"
      :subtitle="$t('สะสมแต้มจากการจองและแลกรับของรางวัลสุดคุ้ม')"
      :crumbs="[{ to: '/profile', label: $t('บัญชีของฉัน') }]"
      container="max-w-3xl px-4 sm:px-6"
    />
    <div class="max-w-3xl mx-auto px-4 sm:px-6 pt-6 sm:pt-8">

      <!-- Loading -->
      <div v-if="loading" class="flex flex-col items-center justify-center py-14 sm:py-24 space-y-4">
        <div class="w-10 h-10 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
        <p class="text-[var(--color-text-muted)] font-medium animate-pulse text-sm" style="font-family: 'DB Heavent', sans-serif;">{{ $t('กำลังโหลดข้อมูล...') }}</p>
      </div>

      <template v-else>
        <!-- Account Card -->
        <div class="relative rounded-[24px] overflow-hidden mb-6 sm:mb-8 text-white transition-colors"
          :class="tierBg">
          <div class="absolute inset-0 opacity-5" style="background:repeating-linear-gradient(45deg,#fff 0,#fff 1px,transparent 0,transparent 50%);background-size:20px 20px;"></div>
          <div class="relative p-6 sm:p-8">
            <div class="flex justify-between items-start mb-6">
              <div>
                <p class="text-white/80 text-[13px] font-bold uppercase tracking-wide mb-1" style="font-family:'DB Heavent', sans-serif;">{{ $t('ระดับสมาชิก') }}<span v-if="account?.tier_level && account?.tier_count"> · {{ $t('{level} จาก {count}', { level: account.tier_level, count: account.tier_count }) }}</span></p>
                <p class="text-3xl font-bold" style="font-family:'DB Heavent', sans-serif;">{{ account?.tier_label }}</p>
                <p v-if="account?.tier_tagline" class="text-white/75 text-sm mt-1" style="font-family:'DB Heavent', sans-serif;">{{ account.tier_tagline }}</p>
              </div>
              <span class="material-symbols-rounded text-[48px] opacity-90" style="font-variation-settings:'FILL' 1;">explore</span>
            </div>
            
            <div class="flex flex-wrap gap-6 sm:gap-8 mb-4">
              <div>
                <p class="text-white/80 text-[13px] font-bold mb-1" style="font-family:'DB Heavent', sans-serif;">{{ $t('แต้มคงเหลือ') }}</p>
                <p class="text-4xl font-extrabold tracking-tight" style="font-family:'DB Heavent', sans-serif;">{{ account?.points?.toLocaleString() }}</p>
                <p v-if="account?.expiring_points" class="text-[12px] font-bold text-white/90 mt-1.5 flex items-center gap-1" style="font-family:'DB Heavent', sans-serif;">
                  <span class="material-symbols-rounded text-[14px]">schedule</span> {{ $t('{expiring_points} แต้มหมดอายุ {thaiShort}', { expiring_points: account.expiring_points.toLocaleString(), thaiShort: thaiShort(account.expiring_at) }) }}
                </p>
              </div>
              <div>
                <p class="text-white/80 text-[13px] font-bold mb-1" style="font-family:'DB Heavent', sans-serif;">{{ $t('แต้มสะสมตลอดกาล') }}</p>
                <p class="text-2xl font-bold mt-2 tracking-tight" style="font-family:'DB Heavent', sans-serif;">{{ account?.lifetime_points?.toLocaleString() }}</p>
              </div>
              <div>
                <p class="text-white/80 text-[13px] font-bold mb-1" style="font-family:'DB Heavent', sans-serif;">{{ $t('ไปด้วยกันมาแล้ว') }}</p>
                <p class="text-2xl font-bold mt-2 tracking-tight" style="font-family:'DB Heavent', sans-serif;">{{ $t('{toLocaleString} ทริป', { toLocaleString: (account?.lifetime_trips ?? 0).toLocaleString() }) }}</p>
              </div>
            </div>

            <!-- Progress to next tier -->
            <div v-if="account?.next_tier" class="mt-6 bg-black/10 rounded-[16px] p-4 backdrop-blur-sm">
              <div class="flex justify-between text-[13px] font-bold text-white mb-2" style="font-family:'DB Heavent', sans-serif;">
                <span>{{ account.tier_label }}</span>
                <span>{{ $t('{label} ({at} ทริป)', { label: account.next_tier.label, at: account.next_tier.at.toLocaleString() }) }}</span>
              </div>
              <div class="h-2.5 bg-black/20 rounded-full overflow-hidden">
                <div
                  class="h-full bg-white rounded-full transition-all duration-1000 ease-out"
                  :style="{ width: tierProgress + '%' }"></div>
              </div>
              <p class="text-[12px] text-white/90 mt-2 font-medium" style="font-family:'DB Heavent', sans-serif;"> {{ $t('ไปด้วยกันอีก {trips_needed} ทริป เพื่อเลื่อนระดับเป็น {label}', { trips_needed: account.next_tier.trips_needed.toLocaleString(), label: account.next_tier.label }) }}
              </p>
            </div>
            <div v-else class="mt-6">
              <span class="text-[13px] font-bold bg-white/20 rounded-[12px] px-3.5 py-1.5 flex items-center w-fit gap-1" style="font-family:'DB Heavent', sans-serif;">
                <span class="material-symbols-rounded text-[18px]">verified</span> {{ $t('ระดับสูงสุด') }} </span>
            </div>
          </div>
        </div>

        <!-- สิทธิ์ที่ได้ตอนนี้ + บันไดระดับ — ทั้งชื่อและเกณฑ์มาจาก API ทั้งหมด
             เพื่อให้เว็บกับแอปพูดตรงกันเสมอ -->
        <section v-if="account?.perks?.length" class="mb-6 sm:mb-8 bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-5 sm:p-6">
          <h2 class="text-[13px] font-bold text-[var(--color-text-muted)] mb-4">{{ $t('สิทธิ์ที่คุณได้ตอนนี้') }}</h2>
          <ul class="grid sm:grid-cols-2 gap-2.5">
            <li v-for="perk in account.perks" :key="perk.key" class="flex items-start gap-2.5 text-sm font-medium text-[#1a1c1c]">
              <span class="material-symbols-rounded text-[18px] text-[#0F6B5C] mt-0.5 shrink-0" style="font-variation-settings:'FILL' 1">check_circle</span>
              {{ perk.label }}
            </li>
          </ul>
        </section>

        <section v-if="account?.tiers?.length" class="mb-6 sm:mb-8 bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] overflow-hidden">
          <h2 class="text-[13px] font-bold text-[var(--color-text-muted)] px-5 sm:px-6 pt-5 pb-3">{{ $t('ระดับสมาชิกทั้งหมด') }}</h2>
          <div v-for="step in account.tiers" :key="step.code"
            class="px-5 sm:px-6 py-4 border-t border-[#F0F4F4]"
            :class="step.code === account.tier ? 'bg-[var(--color-sand)]' : ''">
            <div class="flex items-center justify-between gap-3 mb-1">
              <div class="flex items-center gap-2 min-w-0">
                <span v-if="step.level" class="w-6 h-6 shrink-0 rounded-full text-[11px] font-bold text-white flex items-center justify-center"
                  :class="tierDot[step.code] || 'bg-[var(--color-accent)]'">{{ step.level }}</span>
                <span class="font-bold text-[#1a1c1c]">{{ step.label }}</span>
                <TierBadge v-if="step.code === account.tier" :tier="step.code" :label="$t('ระดับของคุณ')" size="sm" />
              </div>
              <span class="text-xs font-bold text-[#889696] shrink-0">
                {{ step.min_trips === 0 ? $t('เริ่มต้น') : $t('{min_trips} ทริป', { min_trips: step.min_trips.toLocaleString() }) }}
              </span>
            </div>
            <p class="text-xs text-[var(--color-text-muted)] mb-2">{{ step.tagline }}</p>
            <p v-if="step.perks.length" class="text-xs text-[var(--color-text-muted)]">
              {{ step.perks.map(p => p.label).join(' · ') }}
            </p>
            <p v-else class="text-xs text-[#889696]">{{ $t('เริ่มสะสมแต้มจากทริปแรกได้เลย') }}</p>
          </div>
        </section>

        <!-- Tabs -->
        <div class="flex gap-2 mb-6 sm:mb-8 bg-[#E8EEEF] p-1.5 rounded-[16px] w-fit max-w-full overflow-x-auto">
          <button
            v-for="tab in tabs"
            :key="tab.key"
            @click="activeTab = tab.key"
            class="px-4 sm:px-5 py-2.5 text-sm font-bold rounded-[12px] transition-all duration-300 flex items-center gap-2 shrink-0 whitespace-nowrap"
            :class="activeTab === tab.key ? 'bg-white text-[var(--color-accent)]' : 'text-[var(--color-text-muted)] hover:text-[var(--color-accent)] hover:bg-white/40'"
            style="font-family:'DB Heavent', sans-serif;">
            <span class="material-symbols-rounded text-[20px]" :style="activeTab === tab.key ? 'font-variation-settings:\'FILL\' 1' : 'font-variation-settings:\'FILL\' 0'">
              {{ tab.icon }}
            </span>
            {{ tab.label }}
          </button>
        </div>

        <!-- Rewards Tab -->
        <div v-if="activeTab === 'rewards'">
          <div v-if="rewards.length === 0" class="text-center py-12 sm:py-20 bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] flex flex-col items-center">
            <div class="w-20 h-20 bg-[var(--color-sand)] rounded-full flex items-center justify-center mb-5">
              <span class="material-symbols-rounded text-4xl text-[#A0B0B0]">card_giftcard</span>
            </div>
            <p class="text-[var(--color-text-muted)] font-bold text-lg" style="font-family:'DB Heavent', sans-serif;">{{ $t('ยังไม่มีของรางวัลในขณะนี้') }}</p>
          </div>
          <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div
              v-for="r in rewards"
              :key="r.id"
              class="bg-white rounded-[0.875rem] p-5 md:p-6 flex flex-col border border-[var(--color-sand-dark)] hover:border-[var(--color-accent)]/30 transition-all group">
              <div v-if="r.image" class="-mx-5 -mt-5 md:-mx-6 md:-mt-6 mb-4 overflow-hidden rounded-t-[20px] aspect-[16/9] bg-[var(--color-sand)]">
                <img :src="r.image" :alt="r.name" loading="lazy" class="w-full h-full object-cover" />
              </div>
              <div class="flex justify-between items-start mb-4">
                <div v-if="!r.image" class="w-12 h-12 bg-[var(--color-sand)] rounded-[12px] flex items-center justify-center border border-[var(--color-sand-dark)] group-hover:scale-105 transition-transform">
                  <span class="material-symbols-rounded text-[28px] text-[var(--color-accent)]">{{ rewardIcon(r.type) }}</span>
                </div>
                <span class="ml-auto text-[12px] font-bold bg-[#E3F2F2] text-[var(--color-accent)] rounded-[8px] px-3 py-1.5"
                  style="font-family:'DB Heavent', sans-serif;"> {{ $t('ใช้ {points_required} แต้ม', { points_required: r.points_required.toLocaleString() }) }} </span>
              </div>
              <h3 class="text-[16px] font-bold text-[#1a1c1c] mb-1.5" style="font-family:'DB Heavent', sans-serif;">{{ r.name }}</h3>
              <p class="text-[14px] text-[var(--color-text-muted)] flex-1 mb-5 leading-relaxed" style="font-family:'DB Heavent', sans-serif;">{{ r.description }}</p>
              <div class="flex justify-between items-center pt-4 border-t border-[#F4F7F6]">
                <span class="text-[14px] font-bold text-[var(--color-accent)]" style="font-family:'DB Heavent', sans-serif;">
                  {{ rewardValue(r) }}
                </span>
                <button
                  @click="redeemReward(r)"
                  :disabled="(account?.points ?? 0) < r.points_required || redeeming === r.id"
                  class="bg-[var(--color-accent)] text-white px-5 py-2.5 rounded-[12px] text-sm font-bold disabled:opacity-50 disabled:cursor-not-allowed hover:bg-[var(--color-accent-mid)] transition-all flex items-center gap-1.5 shadow-sm/20"
                  style="font-family:'DB Heavent', sans-serif;">
                  <span v-if="redeeming === r.id" class="material-symbols-rounded text-[18px] animate-spin">progress_activity</span>
                  {{ redeeming === r.id ? $t('กำลังแลก...') : $t('แลกรับเลย') }}
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Coupons Tab -->
        <div v-else-if="activeTab === 'coupons'">
          <div v-if="coupons.length === 0" class="text-center py-12 sm:py-20 bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] flex flex-col items-center">
            <div class="w-20 h-20 bg-[var(--color-sand)] rounded-full flex items-center justify-center mb-5">
              <span class="material-symbols-rounded text-4xl text-[#A0B0B0]">local_activity</span>
            </div>
            <p class="text-[var(--color-text-muted)] font-bold text-lg" style="font-family:'DB Heavent', sans-serif;">{{ $t('ยังไม่มีคูปอง') }}</p>
          </div>
          <div v-else class="space-y-4">
            <div
              v-for="c in coupons"
              :key="c.id"
              class="bg-white rounded-[0.875rem] p-5 flex items-center gap-4 border border-[var(--color-sand-dark)]"
              :class="{ 'opacity-60 grayscale-[0.5]': c.is_used || isExpired(c.expires_at) }">
              <div class="w-14 h-14 bg-[var(--color-sand)] rounded-[16px] flex items-center justify-center border border-[var(--color-sand-dark)] shrink-0">
                 <span class="material-symbols-rounded text-[32px] text-[var(--color-accent)]">{{ rewardIcon(c.reward_type) }}</span>
              </div>
              <div class="flex-1 min-w-0 pr-4">
                <p class="font-bold text-[15px] text-[#1a1c1c] truncate" style="font-family:'DB Heavent', sans-serif;">{{ c.reward_name }}</p>
                <div class="flex items-center gap-3 mt-1">
                  <p class="font-mono text-lg text-[var(--color-accent)] font-bold tracking-widest bg-[#E3F2F2] px-2 py-0.5 rounded-[6px]">{{ c.coupon_code }}</p>
                </div>
                <p class="text-[12px] text-[#889696] mt-2 flex items-center gap-1" style="font-family:'DB Heavent', sans-serif;">
                  <span class="material-symbols-rounded text-[14px]">event</span> {{ $t('หมดอายุ: {formatDate}', { formatDate: formatDate(c.expires_at) }) }}
                </p>
              </div>
              <span
                class="shrink-0 text-[11px] font-bold rounded-[8px] px-3 py-1.5 flex items-center gap-1 border"
                :class="c.is_used ? 'bg-[var(--color-sand)] text-[#A0B0B0] border-[var(--color-sand-dark)]' : isExpired(c.expires_at) ? 'bg-[#FEF2F2] text-[#DC2626] border-[#FCA5A5]' : 'bg-[#E3F2F2] text-[var(--color-accent)] border-[#BCDFDF]'"
                style="font-family:'DB Heavent', sans-serif;">
                <span v-if="c.is_used" class="material-symbols-rounded text-[14px]">check_circle</span>
                <span v-else-if="isExpired(c.expires_at)" class="material-symbols-rounded text-[14px]">error</span>
                <span v-else class="material-symbols-rounded text-[14px]">verified</span>
                {{ c.is_used ? $t('ใช้สิทธิ์แล้ว') : isExpired(c.expires_at) ? $t('หมดอายุ') : $t('พร้อมใช้งาน') }}
              </span>
            </div>
          </div>
        </div>

        <!-- Transfer Tab -->
        <PointTransferPanel v-else-if="activeTab === 'transfer'" @transferred="loadData(true)" />

        <!-- History Tab -->
        <div v-else-if="activeTab === 'history'">
          <div v-if="!account?.transactions?.length" class="text-center py-12 sm:py-20 bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] flex flex-col items-center">
            <div class="w-20 h-20 bg-[var(--color-sand)] rounded-full flex items-center justify-center mb-5">
              <span class="material-symbols-rounded text-4xl text-[#A0B0B0]">history</span>
            </div>
            <p class="text-[var(--color-text-muted)] font-bold text-lg" style="font-family:'DB Heavent', sans-serif;">{{ $t('ยังไม่มีประวัติแต้ม') }}</p>
          </div>
          <div v-else class="space-y-3">
            <div
              v-for="t in account?.transactions"
              :key="t.id"
              class="bg-white rounded-[16px] p-4 flex items-center gap-4 border border-[var(--color-sand-dark)]">
              <div
                class="w-12 h-12 rounded-full flex items-center justify-center shrink-0 border"
                :class="t.type === 'earn' ? 'bg-[#F0FAFA] border-[#BCDFDF] text-[var(--color-accent)]' : 'bg-[#FFFBEB] border-[#FDE68A] text-[#D97706]'">
                <span class="material-symbols-rounded text-[24px]">{{ t.type === 'earn' ? 'add' : 'remove' }}</span>
              </div>
              <div class="flex-1 min-w-0 pr-4">
                <p class="text-[14px] font-bold text-[#1a1c1c] truncate" style="font-family:'DB Heavent', sans-serif;">{{ t.description }}</p>
                <p class="text-[12px] text-[#A0B0B0] mt-0.5 flex items-center gap-1" style="font-family:'DB Heavent', sans-serif;">
                  <span class="material-symbols-rounded text-[14px]">calendar_today</span>
                  {{ formatDate(t.created_at) }}
                </p>
              </div>
              <div class="text-right shrink-0">
                <p
                  class="font-bold text-lg"
                  :class="t.type === 'earn' ? 'text-[var(--color-accent)]' : 'text-[#D97706]'"
                  style="font-family:'DB Heavent', sans-serif;">
                  {{ t.type === 'earn' ? '+' : '-' }}{{ Math.abs(t.points) }}
                </p>
                <p class="text-[12px] text-[#889696] font-medium mt-0.5" style="font-family:'DB Heavent', sans-serif;">{{ $t('คงเหลือ {balance_after}', { balance_after: t.balance_after }) }}</p>
              </div>
            </div>
          </div>
        </div>

      </template>

      <!-- Redeem Success Modal -->
      <div v-if="redeemResult" v-dialog="() => (redeemResult = null)" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 transition-all pr-4 sm:pr-6 md:pr-0">
        <div class="bg-white rounded-[24px] w-full max-w-sm p-6 sm:p-8 text-center relative">
          <div class="w-20 h-20 bg-[#E3F2F2] rounded-full flex items-center justify-center mx-auto mb-5 border-4 border-white">
            <span class="material-symbols-rounded text-[40px] text-[var(--color-accent)]">check_circle</span>
          </div>
          <h2 class="text-2xl font-bold text-[#1a1c1c] mb-2" style="font-family:'DB Heavent', sans-serif;">{{ $t('แลกรับสำเร็จ!') }}</h2>
          <p class="text-[var(--color-text-muted)] mb-5 text-[15px]" style="font-family:'DB Heavent', sans-serif;">{{ redeemResult.reward?.name }}</p>
          
          <div class="bg-[var(--color-sand)] border border-[var(--color-sand-dark)] rounded-[16px] px-4 py-4 mb-5 relative overflow-hidden">
             <p class="text-[12px] text-[#889696] font-bold uppercase tracking-wider mb-2" style="font-family:'DB Heavent', sans-serif;">{{ $t('รหัสคูปองของคุณ') }}</p>
             <p class="text-3xl font-mono font-bold text-[var(--color-accent)] tracking-widest">
               {{ redeemResult.coupon_code }}
             </p>
          </div>
          
          <p class="text-[14px] text-[var(--color-text-muted)] mb-6 font-medium" style="font-family:'DB Heavent', sans-serif;"> {{ $t('แต้มคงเหลือ') }} <span class="font-bold text-[#1a1c1c]">{{ redeemResult.points_remaining?.toLocaleString() }}</span> {{ $t('แต้ม') }} </p>
          <button
            @click="redeemResult = null"
            class="w-full bg-[var(--color-accent)] text-white py-3.5 rounded-[16px] font-bold hover:bg-[var(--color-accent-mid)] transition-all"
            style="font-family:'DB Heavent', sans-serif;"> {{ $t('ตกลง') }} </button>
        </div>
      </div>

    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import PageHeader from '../components/PageHeader.vue';
import { ref, computed, onMounted } from 'vue';
import { useRoute } from 'vue-router';
import TierBadge from '../components/TierBadge.vue';
import PointTransferPanel from '../components/PointTransferPanel.vue';
import api from '../lib/axios';
import { thaiShort, thaiShort as formatDate } from '../lib/thaiDate';
import { apiErrorMessage } from '../lib/apiError';

const loading = ref(true);
const account = ref(null);
const rewards = ref([]);
const coupons = ref([]);
// ?tab=transfer — ลิงก์จากแจ้งเตือน "ได้รับแต้มจากเพื่อน" เปิดแท็บนี้ตรง ๆ
const route = useRoute();
const activeTab = ref(['rewards', 'coupons', 'transfer', 'history'].includes(route.query.tab) ? route.query.tab : 'rewards');
const redeeming = ref(null);
const redeemResult = ref(null);

const tabs = [
  { key: 'rewards', label: $t('ของรางวัล'), icon: 'card_giftcard' },
  { key: 'coupons', label: $t('คูปองของฉัน'), icon: 'local_play' },
  { key: 'transfer', label: $t('โอนแต้ม'), icon: 'send' },
  { key: 'history', label: $t('ประวัติแต้ม'), icon: 'history' },
];

// สีประจำระดับบนบันไดระดับ — ชุดเดียวกับพื้นบัตรด้านบน (ระดับแรกใช้สีหลักของเว็บ)
const tierDot = {
  frequent: 'bg-[#4B5563]',
  comrade: 'bg-[#8A5A12]',
  insider: 'bg-[#16191E]',
};

const tierBg = computed(() => ({
  frequent: 'bg-[#4B5563]',
  comrade: 'bg-[#8A5A12]',
  insider: 'bg-[#16191E]',
}[account.value?.tier] || 'bg-[var(--color-accent)]'));

/**
 * ความคืบหน้าไปยังระดับถัดไป — วัดจากจำนวนทริประหว่างเกณฑ์ของระดับปัจจุบันกับ
 * ระดับถัดไป เกณฑ์ทั้งหมดมาจาก API (data.tiers) จึงไม่ต้องฮาร์ดโค้ดตัวเลขซ้ำฝั่งนี้
 */
const tierProgress = computed(() => {
  const next = account.value?.next_tier;
  if (!next) return 100;

  const current = (account.value.tiers || []).find(t => t.code === account.value.tier);
  const floor = current?.min_trips ?? 0;
  const span = next.at - floor;

  if (span <= 0) return 100;

  const travelled = (account.value.lifetime_trips ?? 0) - floor;
  return Math.min(100, Math.max(0, (travelled / span) * 100));
});

// silent — รีเฟรชยอดหลังโอนแต้มโดยไม่ถอดทั้งหน้าออก (แท็บโอนจะได้ไม่โหลดใหม่ทั้งแท็บ)
async function loadData(silent = false) {
  if (!silent) loading.value = true;
  try {
    const [accRes, rewardsRes, couponsRes] = await Promise.all([
      api.get('/loyalty/account'),
      api.get('/loyalty/rewards'),
      api.get('/loyalty/coupons'),
    ]);
    account.value = accRes.data.data;
    rewards.value = rewardsRes.data.data;
    coupons.value = couponsRes.data.data;
  } finally {
    loading.value = false;
  }
}

async function redeemReward(reward) {
  if (!confirm($t('แลกรับ "{name}" ใช้ {points_required} แต้ม?', { name: reward.name, points_required: reward.points_required }))) return;
  redeeming.value = reward.id;
  try {
    const res = await api.post('/loyalty/redeem', { reward_id: reward.id });
    redeemResult.value = res.data.data;
    await loadData();
  } catch (e) {
    alert(apiErrorMessage(e, $t('แลกรับไม่สำเร็จ')));
  } finally {
    redeeming.value = null;
  }
}

function rewardIcon(type) {
  return {
    discount_percent: 'local_offer',
    discount_fixed: 'payments',
    free_rental: 'backpack',
    free_item: 'card_giftcard',
  }[type] || 'card_giftcard';
}

/** ข้อความมูลค่ามาจาก API (`value_label`) — ความหมายของ discount_value ต่างกันตามชนิด */
function rewardValue(r) {
  return r.value_label || r.name;
}

function isExpired(date) {
  return date && new Date(date) < new Date();
}

onMounted(loadData);
</script>
