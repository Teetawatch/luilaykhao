<template>
  <div class="pa">
    <div class="head">
      <div class="tabs">
        <button v-for="d in [7, 30, 90]" :key="d" class="tab" :class="{ active: days === d }" @click="setDays(d)">{{ d }} วัน</button>
      </div>
      <span v-if="data" class="muted">{{ formatDate(data.from) }} – {{ formatDate(data.to) }}</span>
    </div>

    <div v-if="loading && !data" class="empty-hint">กำลังโหลด...</div>
    <template v-else-if="data">
      <div class="cards">
        <div class="card">
          <span class="label">ใบจองจากพาร์ทเนอร์ (ยืนยันแล้ว)</span>
          <b>{{ t.bookings_confirmed }} ใบ</b>
          <small>ยอดขาย ฿{{ money(t.sales) }} · ทั้งหมด {{ t.bookings }} ใบ</small>
        </div>
        <div class="card">
          <span class="label">ต้นทุนรวม</span>
          <b>฿{{ money(t.cost) }}</b>
          <small>คอมมิชชัน ฿{{ money(t.commission_cost) }} · ค่าคลิก ฿{{ money(t.activity_cost) }}<template v-if="t.cost_ratio !== null"> · {{ t.cost_ratio }}% ของยอดขาย</template></small>
        </div>
        <div class="card">
          <span class="label">ต้นทุนต่อใบจอง</span>
          <b>{{ t.cost_per_booking !== null ? '฿' + money(t.cost_per_booking) : '—' }}</b>
          <small>พาร์ทเนอร์ที่มีความเคลื่อนไหว {{ t.active_partners }} คน</small>
        </div>
        <div class="card">
          <span class="label">คลิกคุณภาพ</span>
          <b>{{ t.clicks_qualified }} / {{ t.clicks_unique }} คน</b>
          <small>
            ผ่าน {{ t.qualify_rate ?? 0 }}% · เปิดทั้งหมด {{ t.clicks_raw }} ครั้ง · ไม่ผ่าน {{ t.clicks_rejected }} · ติดธง {{ t.clicks_flagged }}
          </small>
        </div>
        <div v-if="t.campaign_click_extra || t.campaign_bonus" class="card">
          <span class="label">จ่ายเพิ่มจากแคมเปญ</span>
          <b>฿{{ money(t.campaign_click_extra + t.campaign_bonus) }}</b>
          <small>ค่าคลิกเพิ่ม ฿{{ money(t.campaign_click_extra) }} · โบนัสจอง ฿{{ money(t.campaign_bonus) }}</small>
        </div>
      </div>

      <!-- รายวัน -->
      <section class="box">
        <h3>รายวัน</h3>
        <div class="legend"><span class="dot clicks"></span>คลิกคุณภาพ <span class="dot bookings"></span>ใบจอง</div>
        <div class="bars" :class="{ dense: days > 30 }">
          <div v-for="d in data.daily" :key="d.day" class="bar" :title="`${formatDate(d.day)} · คลิกคุณภาพ ${d.qualified} · ใบจอง ${d.bookings} · ต้นทุน ฿${money(d.cost)}`">
            <span class="b clicks" :style="{ height: pct(d.qualified, maxQualified) + '%' }"></span>
            <span class="b bookings" :style="{ height: pct(d.bookings, maxBookings) + '%' }"></span>
          </div>
        </div>
      </section>

      <!-- ใครคุ้ม -->
      <section class="box">
        <h3>พาร์ทเนอร์</h3>
        <div v-if="!data.top_partners.length" class="muted">ยังไม่มีความเคลื่อนไหวในช่วงนี้</div>
        <div v-else class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>โค้ด</th><th>ชื่อ</th><th>คลิก</th><th>ผ่าน</th><th>ติดธง</th><th>ใบจอง</th><th>ยอดขาย</th><th>ต้นทุน</th><th>ต่อใบจอง</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in data.top_partners" :key="p.id" class="clickable" @click="$emit('open-partner', p)">
                <td><span class="code">{{ p.code }}</span></td>
                <td>{{ p.display_name }} <span v-if="p.kind === 'creator'" class="badge">ครีเอเตอร์</span></td>
                <td>{{ p.clicks }}</td>
                <td>{{ p.qualify_rate !== null ? p.qualify_rate + '%' : '—' }}</td>
                <td :class="{ warn: p.flagged > 0 }">{{ p.flagged }}</td>
                <td>{{ p.bookings }}</td>
                <td>฿{{ money(p.sales) }}</td>
                <td>฿{{ money(p.cost) }}</td>
                <td>{{ p.cost_per_booking !== null ? '฿' + money(p.cost_per_booking) : '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <div class="two">
        <section class="box">
          <h3>ทริปที่ขายผ่านพาร์ทเนอร์</h3>
          <div v-if="!data.top_trips.length" class="muted">ยังไม่มี</div>
          <div v-else class="table-wrap">
            <table>
              <thead><tr><th>ทริป</th><th>คลิก</th><th>ใบจอง</th><th>ยอดขาย</th><th>คอมมิชชัน</th></tr></thead>
              <tbody>
                <tr v-for="trip in data.top_trips" :key="trip.id">
                  <td>{{ trip.title }}</td>
                  <td>{{ trip.clicks }}</td>
                  <td>{{ trip.bookings }}</td>
                  <td>฿{{ money(trip.sales) }}</td>
                  <td>฿{{ money(trip.commission) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </section>
        <section class="box">
          <h3>คลิกมาจากไหน</h3>
          <div v-if="!data.platforms.length" class="muted">ยังไม่มี</div>
          <div v-for="p in data.platforms" :key="p.platform" class="hbar">
            <span class="hbar-label">{{ platformLabel[p.platform] || p.platform }}</span>
            <div class="hbar-track"><span :style="{ width: pct(p.clicks, maxPlatform) + '%' }"></span></div>
            <span class="hbar-num">{{ p.clicks }} <small>({{ p.qualified }} ผ่าน)</small></span>
          </div>
        </section>
      </div>

      <section v-if="data.campaigns.length" class="box">
        <h3>แคมเปญในช่วงนี้</h3>
        <div v-for="c in data.campaigns" :key="c.id" class="camp">
          <b>{{ c.name }}</b>
          <span class="muted">{{ formatDate(c.starts_on) }} – {{ formatDate(c.ends_on) }}</span>
          <span>ใช้ไป ฿{{ money(c.spent) }} · คลิกเพิ่ม {{ c.stats.boosted_clicks }} · ใบจอง {{ c.stats.bookings }} · โบนัส ฿{{ money(c.stats.bonus_total) }}</span>
        </div>
      </section>
    </template>

    <!-- ส่งออก -->
    <section v-if="canExport" class="box">
      <h3><i class="fas fa-file-csv"></i> ส่งออก CSV (เปิดด้วย Excel ได้)</h3>
      <div class="export">
        <select v-model="exportType" class="input">
          <option value="due">ยอดที่ต้องโอน + เลขบัญชี (ตอนนี้)</option>
          <option value="commissions">รายการคอมมิชชัน/โบนัส/ค่าคลิกรายวัน</option>
          <option value="rewards">ค่าคลิกรายตัว (มีคะแนนเสี่ยง)</option>
          <option value="partners">รายชื่อพาร์ทเนอร์ + ยอดสะสม</option>
        </select>
        <template v-if="['commissions', 'rewards'].includes(exportType)">
          <input v-model="exportFrom" class="input" type="date" />
          <input v-model="exportTo" class="input" type="date" />
        </template>
        <button class="primary-btn sm" :disabled="exporting" @click="download">
          <i class="fas" :class="exporting ? 'fa-spinner fa-spin' : 'fa-download'"></i> ดาวน์โหลด
        </button>
      </div>
      <p class="muted">ไฟล์ยอดโอนมีเลขบัญชีเต็ม — ส่งออกได้เฉพาะแอดมิน/ฝ่ายการเงิน และทุกครั้งถูกบันทึกไว้</p>
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useAuthStore } from '../../stores/auth';

// ภาพรวมพาร์ทเนอร์ + ส่งออก (Creator Partner เฟส 3) — ดู App\Services\PartnerAnalyticsService

defineEmits(['open-partner']);
const toast = useToast();
const auth = useAuthStore();

const days = ref(30);
const data = ref(null);
const loading = ref(false);
const exporting = ref(false);
const exportType = ref('due');
const isoDay = (offset = 0) => new Date(Date.now() + 7 * 3600 * 1000 - offset * 86400000).toISOString().slice(0, 10);
const exportFrom = ref(isoDay(29));
const exportTo = ref(isoDay(0));

const canExport = computed(() => {
  const roles = auth.user?.roles || [];
  return roles.includes('admin') || roles.includes('finance');
});

const t = computed(() => data.value?.totals || {});
const maxQualified = computed(() => Math.max(1, ...(data.value?.daily || []).map((d) => d.qualified)));
const maxBookings = computed(() => Math.max(1, ...(data.value?.daily || []).map((d) => d.bookings)));
const maxPlatform = computed(() => Math.max(1, ...(data.value?.platforms || []).map((p) => p.clicks)));
const pct = (n, max) => Math.round((n / max) * 100);

const platformLabel = {
  line: 'LINE', facebook: 'Facebook', instagram: 'Instagram', tiktok: 'TikTok', x: 'X', youtube: 'YouTube',
  telegram: 'Telegram', whatsapp: 'WhatsApp', discord: 'Discord', google: 'Google', direct: 'เปิดตรง', other: 'อื่น ๆ',
};

const money = (n) => Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });

function formatDate(d) {
  if (!d) return '';
  const date = new Date(`${d}T00:00:00`);
  return Number.isNaN(date.getTime()) ? d : date.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
}

async function load() {
  loading.value = true;
  try {
    const res = await api.get('/admin/partner-analytics', { params: { days: days.value } });
    data.value = res.data.data;
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

function setDays(d) {
  days.value = d;
  load();
}

async function download() {
  if (exporting.value) return;
  exporting.value = true;
  try {
    const params = { type: exportType.value };
    if (['commissions', 'rewards'].includes(exportType.value)) {
      params.from = exportFrom.value;
      params.to = exportTo.value;
    }
    const res = await api.get('/admin/partner-export', { params, responseType: 'blob' });
    const disposition = res.headers?.['content-disposition'] || '';
    const name = /filename="?([^";]+)"?/.exec(disposition)?.[1] || `partners-${exportType.value}.csv`;
    const url = URL.createObjectURL(new Blob([res.data], { type: 'text/csv;charset=utf-8' }));
    const a = document.createElement('a');
    a.href = url;
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch (e) {
    let message = 'ส่งออกไม่สำเร็จ';
    try {
      message = JSON.parse(await e.response?.data?.text?.())?.message || message;
    } catch {
      // ไม่ใช่ JSON
    }
    toast.error(message);
  } finally {
    exporting.value = false;
  }
}

onMounted(load);
</script>

<style scoped>
.pa { display: flex; flex-direction: column; gap: 14px; }
.head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.tabs { display: flex; gap: 8px; flex-wrap: wrap; }
.tab { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 999px; padding: 6px 12px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; }
.tab.active { background: #ecfdf5; border-color: #2D7A4F; color: #2D7A4F; }
.muted { color: #9ca3af; font-size: 12px; margin: 0; }
.cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 12px 14px; display: flex; flex-direction: column; gap: 4px; }
.card .label { font-size: 12px; color: #6b7280; font-weight: 700; }
.card b { font-size: 17px; color: #1f2937; }
.card small { font-size: 12px; color: #6b7280; }
.box { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 12px 14px; display: flex; flex-direction: column; gap: 8px; min-width: 0; }
.box h3 { margin: 0; font-size: 14px; font-weight: 800; color: #1f2937; }
.box h3 i { color: #2D7A4F; margin-right: 6px; }
.legend { display: flex; align-items: center; gap: 6px; font-size: 12px; color: #6b7280; }
.dot { width: 10px; height: 10px; border-radius: 3px; display: inline-block; margin-left: 6px; }
.dot.clicks, .b.clicks { background: #86c5a0; }
.dot.bookings, .b.bookings { background: #2D7A4F; }
.bars { display: flex; align-items: flex-end; gap: 4px; height: 120px; overflow-x: auto; }
.bars.dense { gap: 1px; }
.bar { flex: 1; min-width: 8px; height: 100%; display: flex; align-items: flex-end; gap: 1px; }
.bars.dense .bar { min-width: 4px; }
.b { flex: 1; border-radius: 3px 3px 0 0; min-height: 1px; }
.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th { text-align: left; font-size: 12px; color: #6b7280; font-weight: 700; padding: 6px 8px; border-bottom: 1px solid #e5e7eb; white-space: nowrap; }
td { padding: 6px 8px; border-bottom: 1px solid #f3f4f6; color: #374151; white-space: nowrap; }
tbody tr.clickable { cursor: pointer; }
tbody tr:hover { background: #f9fafb; }
td.warn { color: #b45309; font-weight: 700; }
.code { font-family: ui-monospace, monospace; font-size: 12px; background: #f3f4f6; border-radius: 6px; padding: 1px 5px; }
.badge { font-size: 11px; font-weight: 700; border-radius: 999px; padding: 1px 6px; background: #eff6ff; color: #1d4ed8; }
.two { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 14px; }
.hbar { display: grid; grid-template-columns: 90px 1fr auto; gap: 8px; align-items: center; font-size: 13px; color: #374151; }
.hbar-track { height: 8px; background: #f3f4f6; border-radius: 999px; overflow: hidden; }
.hbar-track span { display: block; height: 100%; background: #2D7A4F; }
.hbar-num small { color: #9ca3af; }
.camp { display: flex; gap: 10px; flex-wrap: wrap; align-items: baseline; font-size: 13px; color: #374151; padding: 4px 0; border-bottom: 1px solid #f3f4f6; }
.export { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.input { border: 1px solid #d1d5db; border-radius: 10px; padding: 8px 10px; font-size: 14px; font-family: inherit; }
.empty-hint { padding: 24px; text-align: center; color: #6b7280; font-size: 13px; background: #fff; border: 1px dashed #e5e7eb; border-radius: 14px; }
.primary-btn { border: 0; background: #2D7A4F; color: #fff; border-radius: 10px; padding: 8px 14px; font-size: 13px; font-weight: 800; cursor: pointer; font-family: inherit; }
.primary-btn:disabled { opacity: .5; cursor: default; }
</style>
