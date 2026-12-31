<template>
  <!-- เอกสารและเที่ยวบินหลังจอง (ฉบับเว็บของหน้าเดียวกันในแอป) -->
  <section class="th">
    <div v-if="loading" class="th-card th-muted">{{ $t('กำลังโหลดเอกสารเดินทาง…') }}</div>
    <div v-else-if="failed" class="th-card">
      <p class="th-muted">{{ $t('โหลดเอกสารเดินทางไม่สำเร็จ') }}</p>
      <button type="button" class="th-link" @click="load">{{ $t('ลองใหม่') }}</button>
    </div>
    <template v-else-if="hub">
      <div v-if="hub.flight_plan && hasFlightPlan(hub.flight_plan)" class="th-card">
        <h2 class="th-title">{{ $t('เที่ยวบินและจุดนัดพบ') }}</h2>
        <FlightPlanDetails :plan="hub.flight_plan" class="th-gap" />
        <details v-if="hub.updates.length" class="th-more">
          <summary>{{ $t('ประวัติการแจ้งเปลี่ยนแปลง') }}</summary>
          <div v-for="u in hub.updates" :key="u.id" class="th-update">
            <strong>{{ u.title }}</strong>
            <p>{{ u.body }}</p>
            <span class="th-muted">{{ dateTime(u.created_at) }}</span>
          </div>
        </details>
      </div>

      <div class="th-card">
        <h2 class="th-title">{{ $t('เอกสารและความพร้อมก่อนเดินทาง') }}</h2>
        <p class="th-muted">{{ $t('ถ้าใช้แอป เปิดดูได้แม้ไม่มีสัญญาณอินเทอร์เน็ต') }}</p>
        <p v-if="hub.notes" class="th-notes">{{ hub.notes }}</p>
        <p v-if="hub.needs_identity" class="th-notes">{{ $t('ยังไม่ได้เลือกว่าคุณเป็นผู้เดินทางคนไหน เลือกได้ในหน้าการจองของแอป') }}</p>

        <div v-for="p in hub.passengers.filter((x) => !x.not_going)" :key="p.id" class="th-person">
          <div class="th-person__head">
            <strong>{{ p.name }}</strong>
            <span class="th-chip" :class="p.ready ? 'is-done' : 'is-todo'">{{ p.ready ? $t('พร้อมเดินทาง') : $t('ยังไม่ครบ') }}</span>
          </div>
          <p v-if="p.ticket?.pnr" class="th-muted">{{ $t('รหัสการจองสายการบิน (PNR)') }} <b>{{ p.ticket.pnr }}</b></p>
          <ul class="th-items">
            <li v-for="item in p.readiness" :key="item.item">
              <span class="material-symbols-rounded" :class="`is-${item.status}`">{{ ICON[item.status] || 'info' }}</span>
              <div class="th-items__body">
                <p><b>{{ item.label }}</b> · {{ statusText[item.status] || '' }}</p>
                <p v-if="item.hint" class="th-muted">{{ item.hint }}</p>
                <p v-if="item.opens_on && item.status === 'later'" class="th-muted">{{ $t('เริ่มกรอกได้ {date}', { date: thaiShort(item.opens_on) }) }}</p>
                <p v-if="item.disclaimer && item.status !== 'done'" class="th-muted">{{ item.disclaimer }}</p>
                <div v-if="actionsOf(item).length || item.can_confirm" class="th-items__actions">
                  <a v-for="a in actionsOf(item)" :key="a.url" :href="a.url" :target="a.external ? '_blank' : null" rel="noopener" class="th-link">{{ a.label }}</a>
                  <button v-if="item.can_confirm" type="button" class="th-link" :disabled="saving === `${p.id}-${item.item}`" @click="confirmItem(p, item)">
                    {{ item.status === 'done' ? $t('ยังไม่เรียบร้อย') : $t('เรียบร้อยแล้ว') }}
                  </button>
                </div>
              </div>
            </li>
          </ul>
          <TravelFileLinks :files="p.files" />
        </div>

        <div v-if="hub.round_files.length" class="th-person">
          <strong>{{ $t('เอกสารของทุกคนในทริป') }}</strong>
          <TravelFileLinks :files="hub.round_files" />
        </div>
      </div>

      <div v-if="hasHelp" class="th-card">
        <h2 class="th-title">{{ $t('ขอความช่วยเหลือที่ปลายทาง') }}</h2>
        <ul class="th-help">
          <li v-for="n in hub.help.emergency" :key="n.label"><span>{{ n.label }}</span><a :href="`tel:${n.phone}`">{{ n.phone }}</a></li>
          <li v-if="hub.help.embassy">
            <span>{{ hub.help.embassy.name }}
              <small v-if="hub.help.embassy.address">{{ hub.help.embassy.address }}</small>
              <small v-if="hub.help.embassy.checked_on">{{ $t('ตรวจข้อมูลเมื่อ {date}', { date: thaiShort(hub.help.embassy.checked_on) }) }}</small>
            </span>
            <a v-if="embassyPhone" :href="telHref(embassyPhone)">{{ embassyPhone }}</a>
          </li>
          <li v-if="hub.help.consular_hotline"><span>{{ $t('สายด่วนกงสุลไทย 24 ชั่วโมง') }}</span><a :href="telHref(hub.help.consular_hotline)">{{ hub.help.consular_hotline }}</a></li>
          <li v-if="hub.help.insurance">
            <span>{{ $t('ประกันเดินทาง') }} {{ hub.help.insurance.company }}
              <small v-if="hub.help.insurance.policy_no">{{ $t('เลขกรมธรรม์ {no}', { no: hub.help.insurance.policy_no }) }}</small>
              <small v-if="hub.help.insurance.note">{{ hub.help.insurance.note }}</small>
            </span>
            <a v-if="hub.help.insurance.phone" :href="telHref(hub.help.insurance.phone)">{{ hub.help.insurance.phone }}</a>
          </li>
          <li v-for="(h, i) in hub.help.hotels" :key="i">
            <span>{{ h.name }}<template v-if="h.name_local"> · {{ h.name_local }}</template>
              <small v-if="h.dates">{{ h.dates }}</small>
              <small v-if="h.address">{{ h.address }}</small>
              <small v-if="h.address_local">{{ h.address_local }}</small>
              <a v-if="h.map_url" :href="h.map_url" target="_blank" rel="noopener">{{ $t('เปิดแผนที่') }}</a>
            </span>
            <a v-if="h.phone" :href="telHref(h.phone)">{{ h.phone }}</a>
          </li>
        </ul>
      </div>
    </template>
  </section>
</template>

<script setup>
import { computed, h, onMounted, ref } from 'vue';
import { $t, DATE_LOCALE } from '@/i18n';
import api from '../../lib/axios';
import { apiErrorMessage } from '../../lib/apiError';
import { useToast } from '../../lib/toast';
import { thaiShort } from '../../lib/thaiDate';
import { hasFlightPlan } from '../../lib/flightPlan';
import FlightPlanDetails from './FlightPlanDetails.vue';

const props = defineProps({
  bookingRef: { type: String, required: true },
  passportUrl: { type: String, default: '' },
});

const TravelFileLinks = (p) => (p.files.length
  ? h('ul', { class: 'th-files' }, p.files.map((f) => h('li', { key: f.id }, [
    h('span', { class: 'material-symbols-rounded' }, f.is_pdf ? 'picture_as_pdf' : 'image'),
    h('a', { href: f.url, target: '_blank', rel: 'noopener' }, f.title || f.kind_label),
    f.reference ? h('span', null, f.reference) : null,
  ])))
  : null);
TravelFileLinks.props = ['files'];

const toast = useToast();
const hub = ref(null);
const loading = ref(true);
const failed = ref(false);
const saving = ref('');

const ICON = { done: 'check_circle', todo: 'radio_button_unchecked', problem: 'error', waiting: 'hourglass_top', later: 'schedule', none: 'remove_circle_outline' };
const statusText = {
  done: $t('เรียบร้อย'), todo: $t('รอคุณดำเนินการ'), problem: $t('มีปัญหา'),
  waiting: $t('รอทีมงาน'), later: $t('ยังไม่ถึงเวลา'), none: $t('ไม่ต้องใช้'),
};

const actionsOf = (item) => {
  if (item.status === 'done' || item.status === 'none') return [];
  const list = [];
  if (item.action === 'passport' && props.passportUrl) list.push({ url: props.passportUrl, label: $t('กรอกข้อมูลพาสปอร์ต') });
  if (item.url && item.status !== 'later') list.push({ url: item.url, label: $t('เปิดเว็บทางการ'), external: true });
  return list;
};

const embassyPhone = computed(() => hub.value?.help?.embassy?.emergency_phone || hub.value?.help?.embassy?.phone || '');
const hasHelp = computed(() => {
  const help = hub.value?.help;
  return Boolean(help && (help.emergency.length || help.embassy || help.consular_hotline || help.insurance || help.hotels.length));
});
const telHref = (phone) => `tel:${String(phone).replace(/[^\d+]/g, '')}`;
const dateTime = (iso) => new Date(iso).toLocaleString(DATE_LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

const load = async () => {
  loading.value = true;
  failed.value = false;
  try {
    hub.value = (await api.get(`/bookings/${props.bookingRef}/travel`)).data.data;
  } catch {
    failed.value = true;
  } finally {
    loading.value = false;
  }
};

const confirmItem = async (person, item) => {
  saving.value = `${person.id}-${item.item}`;
  try {
    const { data } = await api.post(`/bookings/${props.bookingRef}/travel/readiness`, {
      passenger_id: person.id, item: item.item, done: item.status !== 'done',
    });
    hub.value = data.data;
  } catch (e) {
    toast.error(apiErrorMessage(e, $t('บันทึกไม่สำเร็จ ลองใหม่อีกครั้ง')));
  } finally {
    saving.value = '';
  }
};

onMounted(load);
</script>

<style scoped>
.th { display: grid; gap: 16px; font-size: 14px; color: #1a1c1c; }
.th-card { background: #fff; border: 1px solid #E8EEEF; border-radius: 20px; padding: 20px; }
.th-title { font-size: 16px; font-weight: 800; }
.th-muted { font-size: 13px; color: #5F6C6C; line-height: 1.6; }
.th-gap { margin-top: 14px; }
.th-notes { margin-top: 10px; padding: 10px 12px; background: #F6F8F8; border-radius: 10px; font-size: 13px; line-height: 1.6; white-space: pre-line; }
.th-person { margin-top: 16px; padding-top: 16px; border-top: 1px solid #F0F3F3; }
.th-person__head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; }
.th-chip { font-size: 12px; font-weight: 700; padding: 2px 8px; border-radius: 6px; }
.th-chip.is-done { background: #dcfce7; color: #166534; }
.th-chip.is-todo { background: #fef3c7; color: #92400e; }
.th-items { display: grid; gap: 12px; margin-top: 12px; }
.th-items li { display: flex; gap: 10px; }
.th-items .material-symbols-rounded { font-size: 20px; color: #6B7878; }
.th-items .is-done { color: #15803d; }
.th-items .is-todo { color: #b45309; }
.th-items .is-problem { color: #b91c1c; }
.th-items__body { min-width: 0; flex: 1; line-height: 1.6; }
.th-items__actions { display: flex; flex-wrap: wrap; gap: 4px 16px; margin-top: 2px; }
.th-link { color: var(--color-accent); font-weight: 700; font-size: 13px; padding: 6px 0; background: none; border: 0; cursor: pointer; }
.th-link:disabled { opacity: 0.5; }
:deep(.th-files) { display: grid; gap: 4px; margin-top: 12px; }
:deep(.th-files li) { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 6px 0; font-size: 13.5px; }
:deep(.th-files .material-symbols-rounded) { font-size: 20px; color: var(--color-accent); }
:deep(.th-files a) { font-weight: 700; color: var(--color-accent); }
.th-more { margin-top: 14px; }
.th-more summary { cursor: pointer; font-weight: 700; font-size: 13px; color: var(--color-accent); }
.th-update { padding: 10px 0; border-bottom: 1px solid #F0F3F3; line-height: 1.6; }
.th-update p { white-space: pre-line; }
.th-help { margin-top: 10px; }
.th-help li { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-top: 1px solid #F0F3F3; line-height: 1.6; }
.th-help li:first-child { border-top: 0; }
.th-help li > span { min-width: 0; overflow-wrap: anywhere; }
.th-help small { display: block; font-size: 13px; color: #5F6C6C; }
.th-help a { font-weight: 700; color: var(--color-accent); white-space: nowrap; }
</style>
