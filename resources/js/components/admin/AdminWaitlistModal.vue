<template>
  <!-- Waitlist Modal — ใครรอที่นั่งรอบนี้อยู่บ้าง -->
  <div class="modal-overlay" v-if="showWaitlistModal">
    <div class="modal-card modal-lg">
      <div class="modal-header">
        <div>
          <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">hourglass_bottom</span>คิวรอที่นั่ง</h2>
          <p class="modal-subtitle" v-if="waitlistSchedule">
            {{ waitlistSchedule.trip?.title }} — {{ waitlistSchedule.departure_date }}
            · ที่นั่ง {{ waitlistSchedule.booked_seats || 0 }}/{{ waitlistSchedule.total_seats }}
          </p>
        </div>
        <button class="modal-close" @click="showWaitlistModal = false"><span class="material-symbols-rounded">close</span></button>
      </div>
      <div class="modal-body">
        <p v-if="waitlistLoading" class="text-muted-sm">กำลังโหลด…</p>
        <p v-else-if="!waitlistEntries.length" class="text-muted-sm">ยังไม่มีใครรอคิวในรอบนี้</p>
        <table v-else class="data-table">
          <thead>
            <tr>
              <th style="width:56px;">คิว</th>
              <th>ลูกค้า</th>
              <th style="width:90px;">ที่นั่ง</th>
              <th style="width:150px;">สถานะ</th>
              <th style="width:150px;">เข้าคิวเมื่อ</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="e in waitlistEntries" :key="e.id">
              <td>{{ e.position ?? '—' }}</td>
              <td>
                <div style="font-weight:700;">{{ e.user?.name || '—' }}</div>
                <div class="text-muted-sm">{{ e.user?.phone || e.user?.email || '' }}</div>
              </td>
              <td>{{ e.seat_count }}</td>
              <td>
                <span class="status-badge" :class="waitlistStatusClass(e.status)">{{ waitlistStatusLabels[e.status] || e.status }}</span>
                <div v-if="e.status === 'offered' && e.expires_at" class="text-muted-sm">
                  หมดเวลา {{ flashEndLabel(e.expires_at) }}
                </div>
              </td>
              <td class="text-muted-sm">{{ flashEndLabel(e.created_at) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
      <div class="modal-footer">
        <button class="btn-secondary" @click="showWaitlistModal = false">ปิด</button>
      </div>
    </div>
  </div>
</template>

<script setup>
/**
 * คิวรอที่นั่งของรอบ (แยกออกมาจาก admin/SchedulesPage.vue) — หน้าหลักเรียก open(รอบ) ผ่าน ref
 */
import { ref } from 'vue';
import api from '../../lib/axios';

// ─── Waitlist (คิวรอที่นั่ง) ─────────────────────────────────
// รอบที่มีคิวรอ = ดีมานด์ที่ยังขายไม่ได้ ทีมงานควรเห็นเพื่อตัดสินใจเปิดรถเพิ่ม
// หรือติดต่อลูกค้าเองได้ ระบบแจกสิทธิ์อัตโนมัติอยู่แล้ว หน้านี้จึงเป็นแบบอ่านอย่างเดียว
const showWaitlistModal = ref(false);
const waitlistSchedule = ref(null);
const waitlistEntries = ref([]);
const waitlistLoading = ref(false);

const waitlistStatusLabels = {
  waiting: 'กำลังรอคิว',
  offered: 'ได้รับสิทธิ์แล้ว',
  booked: 'จองแล้ว',
  expired: 'หมดเวลา',
  cancelled: 'ออกจากคิว',
};

const waitlistStatusClass = (status) => {
  if (status === 'offered') return 'status-open';
  if (status === 'booked') return 'status-closed';
  if (status === 'waiting') return 'status-full';
  return 'status-cancelled';
};

const openWaitlist = async (sch) => {
  waitlistSchedule.value = sch;
  waitlistEntries.value = [];
  waitlistLoading.value = true;
  showWaitlistModal.value = true;
  try {
    const res = await api.get(`/admin/schedules/${sch.id}/waitlist`);
    waitlistEntries.value = res.data.data || [];
  } catch {
    waitlistEntries.value = [];
  } finally {
    waitlistLoading.value = false;
  }
};

// วัน/เวลาแบบสั้น "05/01 14:30" — ชุดเดียวกับ flashEndLabel ของหน้ารอบ
const flashEndLabel = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  const pad = (n) => String(n).padStart(2, '0');
  return `${pad(d.getDate())}/${pad(d.getMonth() + 1)} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

defineExpose({ open: openWaitlist });
</script>

<style scoped>
@import url('../../pages/admin/admin-shared.css');

.modal-lg {
  max-width: 860px;
}

.modal-subtitle {
  font-size: 13px;
  color: var(--color-text-muted);
  margin: 2px 0 0;
}

.text-muted-sm {
  font-size: 12px;
  color: #d1d5db;
}
</style>
