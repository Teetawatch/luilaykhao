<template>
  <div class="admin-page van-services-page">
    <div class="page-header">
      <div>
        <h1 class="page-title"><span class="material-symbols-rounded heading-icon">airport_shuttle</span> บริการรถตู้</h1>
        <p class="page-subtitle">
          ภาพรวมบริการรถตู้ที่ขายแยกจากทริป — รถรับส่งโรงแรม/สนามบิน (ขายคู่กับใบจองทริป) และเหมารถตู้พร้อมคนขับรายวัน
        </p>
      </div>
      <div class="head-actions">
        <router-link class="btn-secondary" :to="{ name: 'admin-transfers', query: { tab: 'services', new: '1' } }">
          <span class="material-symbols-rounded">add</span> เพิ่มบริการรถรับส่ง
        </router-link>
        <router-link class="btn-primary" :to="{ name: 'admin-van-hires', query: { tab: 'packages', new: '1' } }">
          <span class="material-symbols-rounded">add</span> เพิ่มแพ็กเกจเหมารถ
        </router-link>
      </div>
    </div>

    <p class="trip-note">
      <span class="material-symbols-rounded">info</span>
      <span>ทริปนำเที่ยวที่เดินทางด้วยรถตู้และขายเป็นที่นั่ง (มีรอบ วันเดินทาง ราคาต่อคน) ให้สร้างที่หน้า
        <router-link :to="{ name: 'admin-trips' }">ทริป</router-link> ตามปกติ — หน้านี้มีเฉพาะบริการรถตู้ที่คิดราคาต่อคัน</span>
    </p>

    <div class="stat-row">
      <router-link class="stat-card" :to="{ name: 'admin-transfers', query: { tab: 'services' } }">
        <span class="stat-icon"><span class="material-symbols-rounded">local_taxi</span></span>
        <span class="stat-info">
          <span class="stat-value">{{ activeServices }}<small v-if="services.length > activeServices"> / {{ services.length }}</small></span>
          <span class="stat-label">บริการรถรับส่งที่เปิดขาย</span>
        </span>
      </router-link>
      <router-link class="stat-card" :class="{ warn: transferSummary.unassigned }" :to="{ name: 'admin-transfers' }">
        <span class="stat-icon"><span class="material-symbols-rounded">assignment_late</span></span>
        <span class="stat-info">
          <span class="stat-value">{{ transferSummary.unassigned ?? 0 }}</span>
          <span class="stat-label">งานรถรับส่งรอจัดรถ</span>
        </span>
      </router-link>
      <router-link class="stat-card" :to="{ name: 'admin-van-hires', query: { tab: 'packages' } }">
        <span class="stat-icon"><span class="material-symbols-rounded">airport_shuttle</span></span>
        <span class="stat-info">
          <span class="stat-value">{{ activePackages }}<small v-if="packages.length > activePackages"> / {{ packages.length }}</small></span>
          <span class="stat-label">แพ็กเกจเหมารถที่เปิดขาย</span>
        </span>
      </router-link>
      <router-link class="stat-card" :class="{ warn: hireSummary.attention }" :to="{ name: 'admin-van-hires' }">
        <span class="stat-icon"><span class="material-symbols-rounded">pending_actions</span></span>
        <span class="stat-info">
          <span class="stat-value">{{ hireSummary.attention ?? 0 }}</span>
          <span class="stat-label">คำขอเหมารถที่ต้องทำ</span>
        </span>
      </router-link>
    </div>

    <div v-if="loading" class="loading-state"><div class="spinner"></div></div>

    <template v-else>
      <!-- ─── รถรับส่ง ─── -->
      <section class="svc-section">
        <header class="svc-head">
          <div>
            <h2>รถรับส่ง (โรงแรม ↔ สถานที่ / สนามบิน)</h2>
            <p class="muted">ราคาต่อคันตามขนาดรถ · ลูกค้าสั่งได้เฉพาะเมื่อมีใบจองทริปที่ยืนยันแล้ว และต้องผูกบริการกับทริปก่อนลูกค้าจะเห็น</p>
          </div>
          <router-link class="link-more" :to="{ name: 'admin-transfers', query: { tab: 'services' } }">จัดการทั้งหมด →</router-link>
        </header>

        <div v-if="!services.length" class="empty-state">
          <span class="material-symbols-rounded">add_road</span>
          <p>ยังไม่มีบริการรถรับส่ง</p>
          <router-link class="btn-secondary" :to="{ name: 'admin-transfers', query: { tab: 'services', new: '1' } }">เพิ่มบริการรถรับส่ง</router-link>
        </div>
        <div v-else class="svc-list">
          <router-link v-for="s in services" :key="s.id" class="svc-card" :class="{ off: !s.is_active }"
            :to="{ name: 'admin-transfers', query: { tab: 'services', edit: String(s.id) } }">
            <div class="svc-main">
              <div class="svc-title">
                <span class="kind-chip" :class="s.kind">{{ s.kind === 'airport' ? `สนามบิน ${s.airport_code || ''}`.trim() : 'โรงแรม/สถานที่' }}</span>
                <h3>{{ s.title }}</h3>
              </div>
              <p class="muted">ปลายทาง {{ s.destination_name || '—' }} · {{ (s.directions || []).map(directionLabel).join(' / ') }}</p>
              <p class="tiers">
                <span v-for="t in s.vehicle_tiers" :key="t.key" class="tier-chip">{{ t.label }} ≤{{ t.max_passengers }} คน · ฿{{ money(t.price) }}/คัน</span>
              </p>
              <p class="muted">ขายกับ: {{ s.trips?.length ? s.trips.map(t => t.title).join(', ') : 'ยังไม่ผูกทริป (ลูกค้ายังไม่เห็น)' }}</p>
            </div>
            <div class="svc-side">
              <span class="status-badge" :class="s.is_active ? 'status-active' : 'status-inactive'">{{ s.is_active ? 'เปิดขาย' : 'ปิดขาย' }}</span>
              <span v-if="s.open_bookings_count" class="muted">{{ s.open_bookings_count }} งานเปิดอยู่</span>
              <span class="edit-hint"><span class="material-symbols-rounded">edit</span> แก้ไข</span>
            </div>
          </router-link>
        </div>
      </section>

      <!-- ─── เหมารถตู้รายวัน ─── -->
      <section class="svc-section">
        <header class="svc-head">
          <div>
            <h2>เหมารถตู้พร้อมคนขับรายวัน</h2>
            <p class="muted">ราคาต่อคันต่อวัน · ลูกค้าส่งคำขอที่หน้า /van-hire แล้วทีมงานยืนยันรถว่างและราคาก่อนจ่าย</p>
          </div>
          <router-link class="link-more" :to="{ name: 'admin-van-hires', query: { tab: 'packages' } }">จัดการทั้งหมด →</router-link>
        </header>

        <div v-if="!packages.length" class="empty-state">
          <span class="material-symbols-rounded">add_road</span>
          <p>ยังไม่มีแพ็กเกจเหมารถ</p>
          <router-link class="btn-secondary" :to="{ name: 'admin-van-hires', query: { tab: 'packages', new: '1' } }">เพิ่มแพ็กเกจเหมารถ</router-link>
        </div>
        <div v-else class="svc-list">
          <router-link v-for="p in packages" :key="p.id" class="svc-card" :class="{ off: !p.is_active }"
            :to="{ name: 'admin-van-hires', query: { tab: 'packages', edit: String(p.id) } }">
            <img v-if="p.cover_image || p.vehicle_photos?.[0]" :src="p.cover_image || p.vehicle_photos[0]" :alt="p.title" class="svc-thumb" loading="lazy" />
            <div class="svc-main">
              <div class="svc-title"><h3>{{ p.title }}</h3></div>
              <p class="muted">{{ p.area || 'ทุกพื้นที่' }} · วันละ {{ p.hours_per_day }} ชม. · เหมา {{ p.min_days }}–{{ p.max_days }} วัน
                · ขอล่วงหน้า {{ p.min_days_ahead }} วัน</p>
              <p class="tiers">
                <span v-for="t in p.vehicle_tiers" :key="t.key" class="tier-chip">{{ t.label }} ≤{{ t.max_passengers }} คน · ฿{{ money(t.price) }}/วัน</span>
              </p>
            </div>
            <div class="svc-side">
              <span class="status-badge" :class="p.is_active ? 'status-active' : 'status-inactive'">{{ p.is_active ? 'เปิดขาย' : 'ปิดขาย' }}</span>
              <span v-if="p.from_price" class="from-price">เริ่ม ฿{{ money(p.from_price) }}<template v-if="p.from_price_max">–{{ money(p.from_price_max) }}</template>/วัน</span>
              <span v-if="p.open_count" class="muted">{{ p.open_count }} ใบเปิดอยู่</span>
              <span class="edit-hint"><span class="material-symbols-rounded">edit</span> แก้ไข</span>
            </div>
          </router-link>
        </div>
      </section>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../lib/axios';

/**
 * "บริการรถตู้" — ภาพรวมของบริการรถตู้ที่คิดราคาต่อคัน (TransferBookingService + VanHireService).
 * เดิมหน้านี้เปิดฟอร์มสร้างทริป (TripEditPage) และกรองทริปหมวด "climbing" มาแสดงเป็นรถตู้
 * ซึ่งไม่ใช่บริการรถตู้จริง — การเพิ่ม/แก้ไขทำในหน้ารถรับส่งและหน้าเหมารถตู้ ผ่าน ?tab=&new=/&edit=
 */
const loading = ref(true);
const services = ref([]);
const packages = ref([]);
const transferSummary = ref({});
const hireSummary = ref({});

const activeServices = computed(() => services.value.filter((s) => s.is_active).length);
const activePackages = computed(() => packages.value.filter((p) => p.is_active).length);

const directionLabel = (d) => (d === 'to' ? 'ขาไป' : 'ขากลับ');
const money = (n) => Number(n || 0).toLocaleString('th-TH', { maximumFractionDigits: 0 });

onMounted(async () => {
  const [svc, pkg, tSum, hSum] = await Promise.allSettled([
    api.get('/admin/transfer-services'),
    api.get('/admin/van-hire-packages'),
    api.get('/admin/transfers/summary'),
    api.get('/admin/van-hires/summary'),
  ]);
  if (svc.status === 'fulfilled') services.value = svc.value.data.data || [];
  if (pkg.status === 'fulfilled') packages.value = pkg.value.data.data || [];
  if (tSum.status === 'fulfilled') transferSummary.value = tSum.value.data.data || {};
  if (hSum.status === 'fulfilled') hireSummary.value = hSum.value.data.data || {};
  loading.value = false;
});
</script>

<style scoped>
@import url('./admin-shared.css');

.head-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.head-actions a { text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }

.trip-note {
  display: flex; gap: 8px; align-items: flex-start;
  background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 12px;
  padding: 10px 14px; font-size: 13px; color: #4b5563; margin-bottom: 18px;
}
.trip-note .material-symbols-rounded { font-size: 18px; color: #6b7280; }
.trip-note a { color: #2d7a4f; font-weight: 700; }

.stat-row { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 24px; }
.stat-card {
  display: flex; align-items: center; gap: 12px; padding: 16px;
  background: #fff; border: 1px solid #e5e7eb; border-radius: 14px;
  text-decoration: none; color: inherit;
}
.stat-card:hover { border-color: #cbd5e1; }
.stat-card.warn { border-color: #fcd34d; background: #fffbeb; }
.stat-icon {
  width: 42px; height: 42px; border-radius: 12px; flex: none;
  display: flex; align-items: center; justify-content: center;
  background: #ecfdf5; color: #2d7a4f;
}
.stat-card.warn .stat-icon { background: #fef3c7; color: #b45309; }
.stat-info { display: flex; flex-direction: column; min-width: 0; }
.stat-value { font-size: 22px; font-weight: 800; color: #111827; line-height: 1.1; }
.stat-value small { font-size: 13px; color: #9ca3af; font-weight: 600; }
.stat-label { font-size: 12px; color: #6b7280; }

.svc-section { margin-bottom: 28px; }
.svc-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; margin-bottom: 10px; }
.svc-head h2 { font-size: 17px; font-weight: 800; color: #111827; margin: 0; }
.link-more { font-size: 13px; font-weight: 700; color: #2d7a4f; text-decoration: none; white-space: nowrap; }

.svc-list { display: flex; flex-direction: column; gap: 10px; }
.svc-card {
  display: flex; gap: 14px; align-items: flex-start; padding: 14px 16px;
  background: #fff; border: 1px solid #e5e7eb; border-radius: 14px;
  text-decoration: none; color: inherit;
}
.svc-card:hover { border-color: #2d7a4f; }
.svc-card.off { opacity: 0.65; }
.svc-thumb { width: 72px; height: 72px; border-radius: 10px; object-fit: cover; flex: none; }
.svc-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 4px; }
.svc-title { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.svc-title h3 { font-size: 15px; font-weight: 800; color: #111827; margin: 0; }
.svc-side { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; flex: none; text-align: right; }
.muted { font-size: 12.5px; color: #6b7280; margin: 0; }
.tiers { display: flex; flex-wrap: wrap; gap: 6px; margin: 2px 0; }
.tier-chip { font-size: 12px; background: #f3f4f6; color: #374151; border-radius: 999px; padding: 2px 10px; }
.kind-chip { font-size: 11px; font-weight: 700; border-radius: 999px; padding: 2px 8px; background: #ecfdf5; color: #2d7a4f; }
.kind-chip.airport { background: #eff6ff; color: #1d4ed8; }
.from-price { font-size: 13px; font-weight: 800; color: #2d7a4f; }
.edit-hint { display: inline-flex; align-items: center; gap: 2px; font-size: 12px; font-weight: 700; color: #6b7280; }
.edit-hint .material-symbols-rounded { font-size: 15px; }

.empty-state { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 24px; background: #fff; border: 1px dashed #d1d5db; border-radius: 14px; color: #6b7280; }
.empty-state .btn-secondary { text-decoration: none; }

@media (max-width: 900px) {
  .stat-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 600px) {
  .svc-card { flex-wrap: wrap; }
  .svc-side { flex-direction: row; align-items: center; flex-wrap: wrap; width: 100%; justify-content: flex-start; text-align: left; }
  .svc-head { flex-direction: column; align-items: flex-start; }
}
</style>
