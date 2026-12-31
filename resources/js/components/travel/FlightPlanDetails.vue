<template>
  <!-- เที่ยวบิน + จุดนัดพบของรอบหนึ่ง ใช้ทั้งหน้าทริป หน้าจอง และหน้าหลังจอง -->
  <div class="fp">
    <div v-for="group in groups" :key="group.key" class="fp-group">
      <p class="fp-group__title">{{ group.key === 'return' ? $t('ขากลับ') : $t('ขาไป') }}</p>
      <template v-for="(leg, i) in group.legs" :key="leg.id || i">
        <article class="fp-leg" :class="{ 'is-cancelled': leg.status?.state === 'cancelled' }">
          <header class="fp-leg__head">
            <AirlineLogo :url="leg.airline_logo_url" />
            <strong>{{ [leg.airline, leg.flight_no].filter(Boolean).join(' ') || $t('เที่ยวบิน') }}</strong>
            <span v-if="leg.status" class="fp-status" :class="`fp-status--${statusTone(leg)}`">{{ leg.status.label }}</span>
          </header>
          <div class="fp-route">
            <div v-for="side in sidesOf(leg)" :key="side.key" class="fp-side">
              <p class="fp-time">
                {{ side.time || '-' }}
                <s v-if="side.planned">{{ side.planned }}</s>
              </p>
              <p v-if="side.time" class="fp-zone">{{ side.zone }}</p>
              <p class="fp-place">{{ side.place }}</p>
              <p class="fp-day">{{ side.day }}</p>
            </div>
            <span class="fp-route__mid">
              <span class="material-symbols-rounded" aria-hidden="true">flight</span>
              {{ durationText(leg.duration_minutes) }}
            </span>
          </div>
          <dl v-if="factsOf(leg).length" class="fp-facts">
            <div v-for="fact in factsOf(leg)" :key="fact.label"><dt>{{ fact.label }}</dt><dd>{{ fact.value }}</dd></div>
          </dl>
          <p v-if="leg.status?.message" class="fp-note">{{ leg.status.message }}</p>
          <p v-if="leg.note" class="fp-note">{{ leg.note }}</p>
        </article>
        <p v-if="leg.layover_minutes" class="fp-layover">
          <span class="material-symbols-rounded">connecting_airports</span>
          {{ $t('ต่อเครื่องที่ {place} · รอ {time}', { place: leg.to_name || leg.to || '-', time: durationText(leg.layover_minutes) }) }}
        </p>
      </template>
    </div>

    <ul v-if="plan.meeting_point || plan.baggage_allowance" class="fp-info">
      <li v-if="plan.meeting_point">
        <span class="material-symbols-rounded">location_on</span>
        <div>
          <p class="fp-info__label">{{ $t('จุดนัดพบ') }}</p>
          <p>{{ plan.meeting_point }}<template v-if="meetingText"> · {{ meetingText }}</template></p>
          <a v-if="plan.meeting_map_url" :href="plan.meeting_map_url" target="_blank" rel="noopener">{{ $t('เปิดแผนที่') }}</a>
        </div>
      </li>
      <li v-if="plan.baggage_allowance">
        <span class="material-symbols-rounded">luggage</span>
        <div>
          <p class="fp-info__label">{{ $t('น้ำหนักกระเป๋า') }}</p>
          <p>{{ plan.baggage_allowance }}</p>
        </div>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { $t } from '@/i18n';
import AirlineLogo from './AirlineLogo.vue';
import { clockOf, dayOf, durationText, flightGroups, liveValue, statusTone } from '../../lib/flightPlan';

const props = defineProps({ plan: { type: Object, required: true } });

const groups = computed(() => flightGroups(props.plan));

const sidesOf = (leg) => [
  { key: 'depart', place: leg.from_name || leg.from || '-', zone: leg.depart_time_label },
  { key: 'arrive', place: leg.to_name || leg.to || '-', zone: leg.arrive_time_label },
].map((side) => {
  const now = leg[`effective_${side.key}_at`] || leg[`${side.key}_at`];
  const planned = leg[`${side.key}_at`];
  return { ...side, time: clockOf(now), day: dayOf(now), planned: planned && `${clockOf(planned)}${dayOf(planned)}` !== `${clockOf(now)}${dayOf(now)}` ? clockOf(planned) : '' };
});

const factsOf = (leg) => [
  { label: $t('อาคาร'), value: liveValue(leg, 'terminal') },
  { label: $t('เคาน์เตอร์เช็คอิน'), value: liveValue(leg, 'checkin_counter') },
  { label: $t('ประตูขึ้นเครื่อง'), value: liveValue(leg, 'gate') },
  { label: $t('สายพานกระเป๋า'), value: liveValue(leg, 'belt') },
].filter((fact) => fact.value);

const meetingText = computed(() => {
  const at = props.plan.meeting_at;
  if (at) return [dayOf(at), $t('{time} (เวลาไทย)', { time: clockOf(at) })].filter(Boolean).join(' ');
  return props.plan.meeting_time ? $t('{time} (เวลาไทย)', { time: String(props.plan.meeting_time).slice(0, 5) }) : '';
});
</script>

<style scoped>
.fp { display: grid; gap: 20px; color: #1a1c1c; font-size: 14px; }
.fp-group { display: grid; gap: 10px; }
.fp-group__title { font-weight: 800; font-size: 15px; }
.fp-leg { border: 1px solid #E8EEEF; border-radius: 14px; padding: 14px 16px; background: #fff; }
.fp-leg.is-cancelled .fp-time { text-decoration: line-through; color: #6B7878; }
.fp-leg__head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.fp-leg__head strong { flex: 1 1 0; min-width: 120px; overflow-wrap: anywhere; }
.fp-status { font-size: 12px; font-weight: 700; padding: 2px 8px; border-radius: 6px; }
.fp-status--ok { background: #dcfce7; color: #166534; }
.fp-status--info { background: #e0f2fe; color: #075985; }
.fp-status--warn { background: #fef3c7; color: #92400e; }
.fp-status--bad { background: #fee2e2; color: #991b1b; }
.fp-route { display: grid; grid-template-columns: 1fr auto 1fr; gap: 8px 12px; margin-top: 10px; align-items: start; }
.fp-side { min-width: 0; overflow-wrap: anywhere; }
.fp-side:first-child { order: 1; }
.fp-side:nth-child(2) { order: 3; text-align: right; }
.fp-route__mid { order: 2; display: grid; justify-items: center; font-size: 12px; color: #6B7878; padding-top: 4px; white-space: nowrap; }
.fp-route__mid .material-symbols-rounded { font-size: 20px; transform: rotate(90deg); color: var(--color-accent); }
.fp-time { font-size: 20px; font-weight: 800; line-height: 1.2; font-variant-numeric: tabular-nums; }
.fp-time s { font-size: 13px; font-weight: 600; color: #6B7878; margin-left: 4px; }
.fp-zone { font-size: 12px; font-weight: 700; color: var(--color-accent); }
.fp-place { font-weight: 600; margin-top: 4px; line-height: 1.4; }
.fp-day { font-size: 12.5px; color: #6B7878; }
.fp-facts { display: flex; flex-wrap: wrap; gap: 6px 20px; margin-top: 12px; padding-top: 10px; border-top: 1px solid #F0F3F3; font-size: 13px; }
.fp-facts div { display: flex; gap: 6px; }
.fp-facts dt { color: #6B7878; }
.fp-facts dd { font-weight: 700; }
.fp-note { margin-top: 8px; font-size: 13px; color: #4A5555; line-height: 1.6; white-space: pre-line; }
.fp-layover { display: flex; align-items: center; gap: 6px; font-size: 13px; color: #4A5555; }
.fp-layover .material-symbols-rounded { font-size: 18px; color: #6B7878; }
.fp-info { display: grid; gap: 12px; }
.fp-info li { display: flex; gap: 10px; line-height: 1.6; }
.fp-info .material-symbols-rounded { font-size: 20px; color: var(--color-accent); margin-top: 1px; }
.fp-info__label { font-size: 12.5px; color: #6B7878; font-weight: 600; }
.fp-info a { color: var(--color-accent); font-weight: 700; font-size: 13px; }
</style>
