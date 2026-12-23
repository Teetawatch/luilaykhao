<template>
  <div class="min-h-screen bg-[var(--color-sand)] pb-16 sm:pb-32">
    <PageHeader
      :title="$t('กลุ่มไปด้วยกัน')"
      :subtitle="$t('กลุ่มที่คุณตั้งเองหรือถูกเพื่อนชวน แต่ละคนเลือกที่นั่งของตัวเอง แล้วค่อยจองรวมทีเดียว')"
      :crumbs="[{ to: '/profile', label: $t('บัญชีของฉัน') }]"
      container="max-w-2xl px-4 sm:px-6"
    />
    <div class="max-w-2xl mx-auto px-4 sm:px-6 pt-6 sm:pt-8">

      <div v-if="loading" class="flex flex-col items-center justify-center py-14 sm:py-24 space-y-4">
        <div class="w-10 h-10 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
        <p class="text-[var(--color-text-muted)] font-medium animate-pulse text-sm">{{ $t('กำลังโหลดกลุ่ม...') }}</p>
      </div>

      <div v-else-if="!plans.length" class="bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] p-6 sm:p-8 text-center">
        <span class="material-symbols-rounded text-[44px] text-[#B4C4C4]">group</span>
        <p class="text-[#1a1c1c] font-bold mt-3 mb-1">{{ $t('ยังไม่มีกลุ่ม') }}</p>
        <p class="text-[var(--color-text-muted)] text-sm mb-5"> {{ $t('เปิดหน้าทริปที่อยากไป แล้วกด "ชวนเพื่อนไปด้วยกัน" เพื่อตั้งกลุ่มแรกของคุณ') }} </p>
        <router-link
          to="/trips"
          class="inline-flex items-center gap-1.5 rounded-[14px] bg-[var(--color-accent)] text-white text-sm font-bold px-5 py-3"
        >
          <span class="material-symbols-rounded text-[18px]">explore</span> {{ $t('ดูทริปที่เปิดอยู่') }} </router-link>
      </div>

      <ul v-else class="space-y-3">
        <li v-for="plan in plans" :key="plan.id">
          <router-link
            :to="`/group/${plan.invite_code}`"
            class="block bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] overflow-hidden"
          >
            <div class="flex gap-4 p-4">
              <img
                v-if="planImage(plan)"
                :src="planImage(plan)"
                :alt="plan.trip?.title"
                class="w-20 h-20 rounded-[14px] object-cover shrink-0"
              />
              <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-3">
                  <p class="font-bold text-[#1a1c1c] text-sm leading-snug">
                    {{ plan.name || plan.trip?.title || $t('กลุ่มเดินทาง') }}
                  </p>
                  <span
                    class="rounded-full px-2.5 py-0.5 text-[11px] font-bold shrink-0"
                    :class="plan.booking_ref
                      ? 'bg-[var(--color-accent)]/10 text-[var(--color-accent)]'
                      : plan.is_open ? 'bg-accent-tint text-accent' : 'bg-[var(--color-sand)] text-[#8A9A9A]'"
                  >
                    {{ plan.booking_ref ? $t('จองแล้ว') : plan.is_open ? $t('กำลังรวมกลุ่ม') : $t('ปิดรับแล้ว') }}
                  </span>
                </div>

                <p v-if="plan.name && plan.trip?.title" class="text-[12px] text-[var(--color-text-muted)] mt-0.5 truncate">
                  {{ plan.trip.title }}
                </p>

                <p class="text-[12px] text-[#8A9A9A] mt-1.5">
                  <span v-if="plan.schedule?.departure_date">{{ thaiShort(plan.schedule.departure_date) }} · </span> {{ $t('{p} / {seat_count} ที่นั่ง', { p: plan.claimed_seat_ids?.length || 0, seat_count: plan.seat_count }) }} <span v-if="plan.is_host"> {{ $t('· คุณเป็นหัวหน้ากลุ่ม') }}</span>
                </p>

                <div class="flex -space-x-2 mt-2.5">
                  <template v-for="member in plan.members.slice(0, 5)" :key="member.id">
                    <img
                      v-if="member.avatar_url"
                      :src="member.avatar_url"
                      :alt="member.display_name"
                      class="w-7 h-7 rounded-full object-cover border-2 border-white"
                    />
                    <span
                      v-else
                      class="w-7 h-7 rounded-full bg-[#E8EEEF] text-[var(--color-text-muted)] text-[11px] font-bold flex items-center justify-center border-2 border-white"
                    >{{ (member.display_name || '?').charAt(0) }}</span>
                  </template>
                  <span
                    v-if="plan.members.length > 5"
                    class="w-7 h-7 rounded-full bg-[var(--color-sand)] text-[#8A9A9A] text-[11px] font-bold flex items-center justify-center border-2 border-white"
                  >+{{ plan.members.length - 5 }}</span>
                </div>
              </div>
            </div>
          </router-link>
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup>
import PageHeader from '../components/PageHeader.vue';
import { onMounted, ref } from 'vue';
import api from '../lib/axios';
import { thaiShort } from '../lib/thaiDate';

const loading = ref(true);
const plans = ref([]);

function planImage(plan) {
  return plan.trip?.thumbnail_image || plan.trip?.cover_image || null;
}

onMounted(async () => {
  try {
    const res = await api.get('/group-plans/mine');
    plans.value = res.data?.data || [];
  } finally {
    loading.value = false;
  }
});
</script>
