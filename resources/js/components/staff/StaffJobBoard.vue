<template>
  <section class="mb-8" style="font-family:'DB Heavent', sans-serif;">
    <div class="flex flex-wrap items-end justify-between gap-2 mb-3">
      <div>
        <h2 class="text-xl font-bold text-[#1a1c1c]">งานที่เปิดรับ</h2>
        <p class="text-sm text-[var(--color-text-muted)]">กดขอรับงานได้เลย ทีมงานยืนยันแล้วชื่อคุณจะเข้าทีมของรอบนั้นทันที</p>
      </div>
      <span v-if="pendingCount" class="text-xs font-bold px-3 py-1 rounded-full bg-[#FFF7ED] text-[#9A3412]">รอทีมงานยืนยัน {{ pendingCount }} งาน</span>
    </div>

    <!-- สถานะขาประจำ / ใบเตือน -->
    <div v-if="standing" class="bg-white rounded-2xl border p-4 mb-3 flex flex-wrap items-start gap-3" :class="standing.suspended ? 'border-[#FECACA]' : standing.active_points ? 'border-[#FDE68A]' : 'border-[var(--color-sand-dark)]'">
      <span class="material-symbols-rounded text-[26px]" :class="standing.trusted ? 'text-[#F59E0B]' : 'text-[#A0B0B0]'">{{ standing.trusted ? 'star' : 'star_outline' }}</span>
      <div class="flex-1 min-w-[200px]">
        <div class="font-bold text-[#1a1c1c]">
          <template v-if="standing.suspended">งดขอรับงานจากกระดานถึง {{ formatDate(standing.suspended_until) }}</template>
          <template v-else-if="standing.trusted">คุณเป็นขาประจำ — งานที่เปิดให้ขาประจำ กดรับแล้วเข้าทีมทันที</template>
          <template v-else-if="standing.active_points">มีใบเตือน {{ standing.active_points }} แต้ม — ยังไม่เป็นขาประจำจนใบหมดอายุ</template>
          <template v-else-if="standing.jobs_needed > 0">อีก {{ standing.jobs_needed }} งานจะเป็นขาประจำ</template>
          <template v-else>ยังไม่เป็นขาประจำ</template>
        </div>
        <p class="text-sm text-[var(--color-text-muted)]">
          ทำงานจบแล้ว {{ standing.completed_jobs }} รอบ<template v-if="standing.rating_avg"> · รีวิวเฉลี่ย {{ standing.rating_avg }} ({{ standing.rating_count }})</template>
          <template v-if="!standing.trusted && !standing.active_points && standing.jobs_needed === 0 && standing.rating_count >= standing.min_reviews"> · ต้องได้รีวิวเฉลี่ย {{ standing.min_rating }} ขึ้นไป</template>
        </p>
      </div>
    </div>

    <div v-if="loading" class="bg-white rounded-2xl border border-[var(--color-sand-dark)] p-6 text-center text-sm text-[#889696]">กำลังโหลดงาน...</div>
    <div v-else-if="!jobs.length" class="bg-white rounded-2xl border border-[var(--color-sand-dark)] p-6 text-center text-sm text-[var(--color-text-muted)]">
      ตอนนี้ยังไม่มีงานเปิดรับ — มีงานใหม่ที่ตรงกับตำแหน่งและภาคของคุณ เราจะแจ้งเตือนทันที
    </div>

    <div v-else class="grid sm:grid-cols-2 gap-3">
      <article v-for="job in jobs" :key="job.id" class="bg-white border rounded-2xl overflow-hidden flex flex-col" :class="job.my_request?.status === 'confirmed' ? 'border-[#A7F3D0]' : 'border-[var(--color-sand-dark)]'">
        <div class="flex gap-3 p-4">
          <img v-if="job.trip?.image_url" :src="job.trip.image_url" alt="" class="w-16 h-16 rounded-xl object-cover shrink-0" loading="lazy" />
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-1.5 mb-1">
              <span class="text-xs font-bold px-2 py-0.5 rounded-full bg-[#ECFDF3] text-[#047857]">{{ job.position_label }}</span>
              <span v-if="job.matches_me" class="text-xs font-bold px-2 py-0.5 rounded-full bg-[#EFF6FF] text-[#1D4ED8]">ตรงกับคุณ</span>
              <span v-if="job.trip?.region_label" class="text-xs text-[#889696]">{{ job.trip.region_label }}</span>
            </div>
            <h3 class="font-bold text-[#1a1c1c] leading-snug">{{ job.trip?.title }}</h3>
            <p class="text-sm text-[#6b7280]">{{ job.schedule?.date_label }}<template v-if="job.trip?.location"> · {{ job.trip.location }}</template></p>
          </div>
        </div>

        <div class="px-4 pb-3 flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <span class="text-lg font-bold text-[#1a1c1c]">{{ money(job.my_request?.pay_total ?? job.pay_total) }}</span>
          <span class="text-xs text-[#6b7280]">{{ job.pay_type === 'per_day' ? `${money(job.pay_amount)} × ${job.days} วัน` : 'เหมาทั้งรอบ' }}</span>
          <span class="text-xs text-[#6b7280] ml-auto">เหลือ {{ job.remaining }} จาก {{ job.slots }} คน</span>
        </div>

        <div v-if="job.required_skills?.length || job.note" class="px-4 pb-3 space-y-1.5">
          <div v-if="job.required_skills?.length" class="flex flex-wrap gap-1.5">
            <span v-for="s in job.required_skills" :key="s.key" class="text-xs px-2 py-0.5 rounded-lg bg-[#F3F4F6] text-[#4B5563]">{{ s.label }}</span>
          </div>
          <p v-if="job.note" class="text-sm text-[#334155] whitespace-pre-line">{{ job.note }}</p>
        </div>

        <div class="mt-auto border-t border-[#F0F3F3] px-4 py-3">
          <div v-if="job.my_request?.status === 'confirmed'" class="text-sm font-bold text-[#047857] flex items-center gap-1.5">
            <span class="material-symbols-rounded text-[18px]">verified</span> ได้งานนี้แล้ว — ดูรายละเอียดในตารางงานด้านล่าง
          </div>
          <button
            v-else-if="job.can_claim"
            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-[var(--color-accent)] text-white font-bold text-sm disabled:opacity-60"
            :disabled="busyId === job.id"
            @click="claim(job)"
          >
            <span class="material-symbols-rounded text-[18px]">bolt</span>
            รับงานนี้เลย
          </button>
          <div v-else-if="['dropped', 'removed'].includes(job.my_request?.status)" class="text-sm text-[#6b7280]">คุณออกจากงานนี้แล้ว</div>
          <div v-else-if="job.my_request?.status === 'pending'" class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-sm font-bold text-[#9A3412]">ส่งคำขอแล้ว รอทีมงานยืนยัน</span>
            <button class="text-sm font-semibold text-[#6b7280] hover:text-[#B91C1C]" :disabled="busyId === job.id" @click="withdraw(job)">ถอนคำขอ</button>
          </div>
          <div v-else-if="job.my_request?.status === 'declined'" class="text-sm text-[#6b7280]">
            งานนี้ยังไม่ได้รับเลือก<template v-if="job.my_request.decline_reason"> — {{ job.my_request.decline_reason }}</template>
          </div>
          <div v-else-if="job.on_round" class="text-sm text-[#6b7280]">คุณอยู่ในทีมของรอบนี้แล้ว</div>
          <div v-else-if="job.conflict" class="text-sm text-[#B91C1C]">วันชนกับงาน {{ job.conflict.trip_title }} {{ job.conflict.date_label }}</div>
          <div v-else-if="!job.accepts_requests" class="text-sm text-[#6b7280]">{{ job.status === 'filled' ? 'ได้คนครบแล้ว' : 'ปิดรับแล้ว' }}</div>
          <div v-else-if="!job.can_request" class="text-sm text-[#6b7280]">ขอรับงานนี้ไม่ได้ตอนนี้</div>
          <button
            v-else
            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-[var(--color-accent)] text-white font-bold text-sm disabled:opacity-60"
            :disabled="busyId === job.id"
            @click="request(job)"
          >
            <span class="material-symbols-rounded text-[18px]">front_hand</span>
            {{ job.my_request?.status === 'withdrawn' ? 'ขอรับงานนี้อีกครั้ง' : 'ขอรับงานนี้' }}
          </button>
        </div>
      </article>
    </div>
  </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';
import { apiErrorMessage } from '../../lib/apiError';
import { thaiShort as formatDate } from '../../lib/thaiDate';

const props = defineProps({ cutoffDays: { type: Number, default: 7 } });
const emit = defineEmits(['claimed']);
const cutoffDays = computed(() => props.cutoffDays);
const toast = useToast();
const swal = useSwal();

const jobs = ref([]);
const standing = ref(null);
const loading = ref(false);
const busyId = ref(null);

const pendingCount = computed(() => jobs.value.filter((j) => j.my_request?.status === 'pending').length);

function money(n) {
  return `${Number(n || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 })} บาท`;
}

async function load() {
  loading.value = true;
  try {
    const res = await api.get('/staff/jobs');
    jobs.value = res.data.data || [];
    standing.value = res.data.meta?.standing || null;
  } catch {
    jobs.value = [];
  } finally {
    loading.value = false;
  }
}

function replace(job) {
  if (!job) return;
  jobs.value = jobs.value.map((j) => (j.id === job.id ? job : j));
}

async function request(job) {
  const res = await swal.confirm({
    input: 'textarea',
    title: `ขอรับงาน${job.position_label}?`,
    text: `${job.trip?.title} · ${job.schedule?.date_label} — ฝากข้อความถึงทีมงานได้ (ไม่บังคับ)`,
    inputPlaceholder: 'เช่น เคยนำทริปนี้มาแล้ว 3 รอบ',
    confirmText: 'ส่งคำขอ',
  });
  if (!res.isConfirmed) return;
  busyId.value = job.id;
  try {
    const r = await api.post(`/staff/jobs/${job.id}/request`, { note: String(res.value || '').trim() || null });
    toast.success(r.data?.message || 'ส่งคำขอแล้ว');
    replace(r.data?.data);
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ส่งคำขอไม่สำเร็จ'));
    load();
  } finally {
    busyId.value = null;
  }
}

async function claim(job) {
  const res = await swal.confirm({
    title: `รับงาน${job.position_label}?`,
    text: `${job.trip?.title} · ${job.schedule?.date_label} · ${money(job.pay_total)} — กดแล้วเข้าทีมของรอบทันที ถอนตัวเองได้ถึง ${cutoffDays} วันก่อนออกเดินทาง`,
    confirmText: 'รับงาน',
  });
  if (!res.isConfirmed) return;
  busyId.value = job.id;
  try {
    const r = await api.post(`/staff/jobs/${job.id}/claim`);
    toast.success(r.data?.message || 'รับงานแล้ว');
    replace(r.data?.data);
    emit('claimed');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'รับงานไม่สำเร็จ'));
    load();
  } finally {
    busyId.value = null;
  }
}

async function withdraw(job) {
  const res = await swal.confirm({ title: 'ถอนคำขอนี้?', text: 'ขอใหม่ได้ภายหลังถ้างานยังเปิดรับอยู่', confirmText: 'ถอนคำขอ', icon: 'warning' });
  if (!res.isConfirmed) return;
  busyId.value = job.id;
  try {
    const r = await api.post(`/staff/job-requests/${job.my_request.id}/withdraw`);
    toast.success(r.data?.message || 'ถอนคำขอแล้ว');
    replace(r.data?.data);
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ถอนคำขอไม่สำเร็จ'));
    load();
  } finally {
    busyId.value = null;
  }
}

onMounted(load);
defineExpose({ load });
</script>
