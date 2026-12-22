<template>
  <!-- Move Bookings Modal -->
  <div class="modal-overlay" v-if="showMoveBookingsModal">
    <div class="modal-card modal-xl">
      <div class="modal-header">
        <div>
          <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">swap_horiz</span>ย้ายรายการจอง</h2>
          <p class="modal-subtitle" v-if="moveSource">
            ต้นทาง: {{ moveSource.trip?.title }} — {{ moveSource.departure_date }}
            <span v-if="movePassengers.length">· เลือกแล้ว {{ selectedMovePassengerCount }} / {{ movePassengers.length }} คน</span>
          </p>
        </div>
        <button class="modal-close" @click="closeMoveBookingsModal"><span class="material-symbols-rounded">close</span></button>
      </div>
      <div class="modal-body">
        <div v-if="moveLoading" class="pickup-loading"><div class="spinner"></div></div>
        <template v-else>
        <div class="apply-section">
          <div class="move-selection-head">
            <div class="apply-section-title"><span class="material-symbols-rounded">groups</span> เลือกผู้โดยสารที่ต้องการย้าย</div>
            <div class="move-selection-actions">
              <button type="button" class="btn-sm btn-secondary" @click="selectAllMovePassengers">เลือกทั้งหมด</button>
              <button type="button" class="btn-sm btn-secondary" @click="moveSelectedPassengerIds = []">ยกเลิกทั้งหมด</button>
            </div>
          </div>

          <div v-if="movePassengerGroups.length" class="move-passenger-list">
            <div v-for="group in movePassengerGroups" :key="group.booking_id" class="move-booking-group">
              <label class="move-booking-head">
                <input
                  type="checkbox"
                  :checked="isMoveBookingGroupSelected(group)"
                  :indeterminate.prop="isMoveBookingGroupPartial(group)"
                  @change="toggleMoveBookingGroup(group)"
                />
                <div>
                  <strong>{{ group.booking_ref }}</strong>
                  <span>{{ group.passengers.length }} คน · {{ group.is_join_trip ? 'จอยทริป' : 'จองปกติ' }}</span>
                </div>
                <span class="status-badge" :class="`status-${group.status}`">{{ statusLabels[group.status] || group.status }}</span>
              </label>

              <label v-for="p in group.passengers" :key="p.id" class="move-passenger-item">
                <input type="checkbox" v-model="moveSelectedPassengerIds" :value="p.id" />
                <span class="move-passenger-name">{{ p.name }}</span>
                <span class="move-passenger-meta">
                  {{ p.phone || p.booking?.user?.phone || 'ไม่มีเบอร์' }}
                  <template v-if="!p.is_join_trip"> · ที่นั่ง {{ passengerSeatLabels(p).join(', ') || '—' }}</template>
                </span>
              </label>
            </div>
          </div>
          <div v-else class="empty-state">ไม่พบผู้โดยสารที่สามารถย้ายได้</div>
        </div>

        <div class="apply-section">
          <div class="move-selection-head">
            <div class="apply-section-title"><span class="material-symbols-rounded">calendar_month</span> เลือกรอบเดินทางปลายทาง (ย้ายข้ามทริปได้)</div>
            <div class="move-target-search">
              <span class="material-symbols-rounded">search</span>
              <input v-model.trim="moveTargetSearch" type="text" placeholder="ค้นหาทริปปลายทาง..." />
            </div>
          </div>
          <div class="copy-target-list">
            <div v-if="!moveTargetGroups.length" class="empty-state">ไม่พบทริปปลายทางที่ตรงกับคำค้นหา</div>
            <div v-for="group in moveTargetGroups" :key="group.trip_id" class="move-target-group" :class="{ 'is-source': group.isSource }" style="margin-bottom:8px;">
              <div class="move-target-trip-title">
                {{ group.trip_title }}
                <span v-if="group.isSource" class="move-source-tag">ทริปต้นทาง</span>
              </div>
              <label v-for="sch in group.schedules" :key="sch.id" class="copy-target-item" :class="{ disabled: isMoveTargetDisabled(sch) }">
                <input type="radio" v-model="moveTargetId" :value="sch.id" :disabled="isMoveTargetDisabled(sch)" />
                <div style="flex:1;">
                  <div style="display:flex;justify-content:space-between;">
                     <span>{{ sch.departure_date }}<span v-if="sch.return_date"> → {{ sch.return_date }}</span></span>
                     <span class="status-badge" :class="`status-${sch.status}`">{{ statusLabels[sch.status] }}</span>
                  </div>
                  <div style="font-size:11px;color:#6b7280;margin-top:2px;">
                    <span v-if="sch.departs_at">{{ departsTimeLabel(sch) }} · </span>ว่าง {{ sch.available_seats }} ที่นั่ง · {{ sch.vehicle?.name || sch.transport_type }}
                    <span v-if="sch.id !== moveSource.id && sch.available_seats < selectedMoveSeatCount" style="color:#dc2626;font-weight:700;">
                      · ที่นั่งไม่พอสำหรับ {{ selectedMoveSeatCount }} คน
                    </span>
                  </div>
                </div>
              </label>
            </div>
          </div>
        </div>
        <div v-if="moveTargetId" style="margin-top:16px;padding:12px;background:#fffbeb;border:1px solid #fef3c7;border-radius:8px;font-size:13px;color:#92400e;">
           <span class="material-symbols-rounded" style="font-size:16px;vertical-align:middle;margin-right:4px;">warning</span>
           ย้ายเฉพาะผู้โดยสารที่เลือก หากเลือกไม่ครบทั้งใบจอง ระบบจะแยกรายการจองใหม่ให้อัตโนมัติ กรณีย้ายข้ามทริป ระบบจะจับคู่จุดรับที่ชื่อตรงกันให้ หากไม่มีจุดตรงกันจะล้างจุดรับเดิมออกเพื่อไม่ให้ข้อมูลค้าง
        </div>

        <div v-if="moveTargetId && selectedMoveSeatPassengers.length && moveTargetHasNoSeatMap"
          style="margin-top:16px;padding:12px;background:#eff6ff;border:1px solid #dbeafe;border-radius:8px;font-size:13px;color:#1e40af;">
          <span class="material-symbols-rounded" style="font-size:16px;vertical-align:middle;margin-right:4px;">flight</span>
          รอบปลายทางเดินทางโดยเครื่องบิน ไม่มีผังที่นั่งให้เลือก — ที่นั่งเดิมจะถูกปล่อยคืน แล้วค่อยกรอกเลขที่นั่งจากสายการบินให้ทีหลังที่หน้าแก้ไขการจอง
        </div>

        <div v-if="moveTargetId && selectedMoveSeatPassengers.length && !moveTargetHasNoSeatMap" class="apply-section move-seat-section">
          <div class="move-selection-head">
            <div class="apply-section-title"><span class="material-symbols-rounded">airline_seat_recline_normal</span> เลือกที่นั่งปลายทาง</div>
            <div v-if="moveSeatMapLoading" class="text-muted-sm">กำลังโหลดที่นั่ง...</div>
            <div v-else class="text-muted-sm">ว่าง {{ availableMoveTargetSeats.length }} ที่นั่ง</div>
          </div>

          <div v-if="moveSeatMapError" class="alert-card" style="margin:0;">
            <span class="material-symbols-rounded">error</span>
            <span>{{ moveSeatMapError }}</span>
          </div>

          <div v-else class="move-seat-layout">
            <div class="move-seat-passengers">
              <button
                v-for="row in moveSeatAssignmentRows"
                :key="row.passenger.id"
                type="button"
                class="move-seat-person-card"
                :class="{ active: activeMoveSeatPassengerId === row.passenger.id, assigned: row.assignedSeatId }"
                @click="activeMoveSeatPassengerId = row.passenger.id"
              >
                <span class="move-seat-person-name">{{ row.passenger.name }}</span>
                <span class="move-seat-person-meta">
                  เดิม {{ row.originalSeatId || '—' }}
                  <template v-if="row.originalSeatId && !row.originalSeatAvailable"> · เดิมไม่ว่าง</template>
                </span>
                <strong>{{ row.assignedSeatId || 'ยังไม่เลือก' }}</strong>
              </button>
            </div>

            <div class="move-seat-map-panel">
              <div class="move-seat-map-legend">
                <span><i class="legend-box available"></i>ว่าง</span>
                <span><i class="legend-box selected"></i>เลือกอยู่</span>
                <span><i class="legend-box booked"></i>จองแล้ว/ล็อก</span>
              </div>

              <div class="move-seat-vehicle">
                <div class="move-seat-front">
                  <span>{{ moveTargetSeatMap?.front_label || 'หน้ารถ' }}</span>
                  <span v-if="moveTargetSeatMap?.show_driver !== false" class="move-driver">
                    <span class="material-symbols-rounded">{{ moveTargetSeatMap?.driver_icon || 'directions_car' }}</span>
                    คนขับ
                  </span>
                </div>

                <div class="move-seat-grid" :style="moveSeatGridStyle">
                  <template v-for="cell in moveSeatCells" :key="cell.key">
                    <div v-if="cell.type === 'aisle'" class="move-seat-aisle"></div>
                    <button
                      v-else-if="cell.seat"
                      type="button"
                      class="move-seat-button"
                      :class="moveSeatButtonClass(cell.seat)"
                      :disabled="!canSelectMoveSeat(cell.seat)"
                      :title="moveSeatTitle(cell.seat)"
                      @click="assignMoveSeat(cell.seat)"
                    >
                      <span class="material-symbols-rounded">airline_seat_recline_normal</span>
                      <strong>{{ cell.seat.label || cell.seat.id }}</strong>
                      <small v-if="moveSeatAssignedPassengerName(cell.seat.id)">{{ moveSeatAssignedPassengerName(cell.seat.id) }}</small>
                    </button>
                    <div v-else class="move-seat-empty"></div>
                  </template>
                </div>

                <div class="move-seat-rear">{{ moveTargetSeatMap?.rear_label || 'ท้ายรถ' }}</div>
              </div>
            </div>
          </div>

          <p v-if="moveSeatAssignmentError" class="move-seat-error">
            <span class="material-symbols-rounded">warning</span>
            {{ moveSeatAssignmentError }}
          </p>
        </div>
        </template>
      </div>
      <div class="modal-footer">
        <button class="btn-secondary" @click="closeMoveBookingsModal">ยกเลิก</button>
        <button class="btn-primary" @click="doMoveBookings" :disabled="moveSubmitting || moveLoading || moveSeatMapLoading || !moveTargetId || !selectedMovePassengerCount || Boolean(moveSeatAssignmentError)">
          <span class="material-symbols-rounded" :class="{ 'animate-spin': moveSubmitting }" v-if="moveSubmitting">sync</span>
          ย้าย {{ selectedMovePassengerCount }} คน
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
/**
 * ย้ายผู้โดยสารไปรอบอื่น (ทริปเดียวกันหรือข้ามทริป) พร้อมเลือกที่นั่งปลายทาง
 * แยกออกมาจาก SchedulesPage — หน้าแม่เปิดด้วย ref.open(schedule) ส่งรายการรอบที่จัดกลุ่มตามทริปมาทาง tripGroups
 * และโหลดรายการใหม่เมื่อได้ 'changed'
 */
import { ref, reactive, computed, watch } from 'vue';
import api from '../../lib/axios';
import { useAdminStore } from '../../stores/admin';
import { useToast } from '../../lib/toast';
import { apiErrorMessage } from '../../lib/apiError';

const props = defineProps({
  // groupedByTrip ของหน้าแม่: [{ trip_id, trip_title, schedules: [...] }] เรียงตามรอบถัดไป
  tripGroups: { type: Array, default: () => [] },
});
const emit = defineEmits(['changed']);
const admin = useAdminStore();
const toast = useToast();

const statusLabels = {
  open: 'เปิด', closed: 'ปิด', full: 'เต็ม', cancelled: 'ยกเลิก',
  pending: 'รอยืนยัน', confirmed: 'ยืนยันแล้ว', refunded: 'คืนเงินแล้ว'
};

// สำเนาจาก SchedulesPage — ป้ายเวลาออกรถของรอบ
const departsTimeLabel = (sch) => {
  if (!sch.departs_at) return '';
  const time = sch.departs_at.slice(11, 16);
  const nightBefore = sch.departs_at.slice(0, 10) < sch.departure_date;
  const range = sch.return_time ? `${time}–${String(sch.return_time).slice(0, 5)}` : time;
  return `ออกรถ ${range} น.${nightBefore ? ' (คืนก่อนวันทริป)' : ''}`;
};

const showMoveBookingsModal = ref(false);
const moveSubmitting = ref(false);
const moveLoading = ref(false);
const moveSource = ref(null);
const moveTargetId = ref(null);
const movePassengers = ref([]);
const moveSelectedPassengerIds = ref([]);
const moveTargetSeatMap = ref(null);
const moveSeatMapLoading = ref(false);
const moveSeatMapError = ref('');
const moveSeatAssignments = reactive({});
const activeMoveSeatPassengerId = ref(null);

// ค้นหาทริปปลายทาง (ช่วยให้รายการทริปเยอะ ๆ อยู่เป็นระเบียบ)
const moveTargetSearch = ref('');

// รอบปลายทาง: ย้ายข้ามทริปได้ — ทริปต้นทางปักไว้บนสุด ตามด้วยทริปอื่นเรียงตามรอบถัดไป
// แสดงเฉพาะรอบที่ยังไม่ผ่าน (หรือรอบต้นทางเองไว้จัดที่นั่ง) เพื่อความเป็นระเบียบ
const moveTargetGroups = computed(() => {
  if (!moveSource.value) return [];
  const sourceTid = moveSource.value.trip_id ?? moveSource.value.trip?.id;
  const sourceId = Number(moveSource.value.id);
  const today = new Date().toISOString().split('T')[0];
  const q = moveTargetSearch.value.trim().toLowerCase();

  const groups = props.tripGroups
    .map((g) => {
      const isSource = g.trip_id === sourceTid;
      const schedules = g.schedules.filter(
        (s) => s.departure_date >= today || Number(s.id) === sourceId,
      );
      return { ...g, schedules, isSource };
    })
    .filter((g) => g.schedules.length)
    // กรองด้วยคำค้นหา แต่คงทริปต้นทางไว้เสมอ
    .filter((g) => g.isSource || !q || g.trip_title.toLowerCase().includes(q));

  // ทริปต้นทางไว้บนสุด ที่เหลือคงลำดับเดิม (เรียงตามรอบถัดไปจาก tripGroups)
  const source = groups.filter((g) => g.isSource);
  const others = groups.filter((g) => !g.isSource);
  return [...source, ...others];
});

const selectedMovePassengerCount = computed(() => moveSelectedPassengerIds.value.length);
const selectedMovePassengers = computed(() => {
  const selected = new Set(moveSelectedPassengerIds.value);
  return movePassengers.value.filter((p) => selected.has(p.id));
});
const selectedMoveSeatCount = computed(() => selectedMovePassengers.value.filter((p) => !p.is_join_trip).length);
const selectedMoveSeatPassengers = computed(() => selectedMovePassengers.value.filter((p) => !p.is_join_trip && passengerSeatLabels(p).length));
const isSameScheduleMove = computed(() => moveSource.value && moveTargetId.value && Number(moveTargetId.value) === Number(moveSource.value.id));
const selectedOriginalMoveSeatIds = computed(() => {
  const seatIds = selectedMoveSeatPassengers.value.flatMap((passenger) => passengerSeatLabels(passenger));
  return new Set(seatIds.filter(Boolean));
});
const movePassengerGroups = computed(() => {
  const map = new Map();

  for (const passenger of movePassengers.value) {
    const booking = passenger.booking || {};
    const key = booking.id || passenger.booking_id || passenger.id;

    if (!map.has(key)) {
      map.set(key, {
        booking_id: key,
        booking_ref: booking.booking_ref || '-',
        status: booking.status || passenger.status || '',
        is_join_trip: Boolean(passenger.is_join_trip || booking.is_join_trip),
        passengers: [],
      });
    }

    map.get(key).passengers.push(passenger);
  }

  return [...map.values()];
});
const moveTargetSeats = computed(() => moveTargetSeatMap.value?.seats || []);
const availableMoveTargetSeats = computed(() => moveTargetSeats.value.filter((seat) => isMoveTargetSeatAvailable(seat.id)));
const moveSeatAssignmentRows = computed(() => selectedMoveSeatPassengers.value.map((passenger) => {
  const originalSeatId = passengerSeatLabels(passenger)[0] || '';
  return {
    passenger,
    originalSeatId,
    originalSeatAvailable: originalSeatId ? isMoveTargetSeatAvailable(originalSeatId) : false,
    assignedSeatId: moveSeatAssignments[passenger.id] || '',
  };
}));
const moveSeatGridColumns = computed(() => moveTargetSeatMap.value?.columns || []);
const moveSeatGridStyle = computed(() => ({
  gridTemplateColumns: moveSeatGridColumns.value.map((column) => column === '' ? '34px' : '58px').join(' '),
}));
const moveSeatCells = computed(() => {
  if (!moveTargetSeatMap.value) return [];

  const rows = moveTargetSeatMap.value.rows || 0;
  const columns = moveSeatGridColumns.value;
  const seatsById = new Map(moveTargetSeats.value.map((seat) => [seat.id, seat]));
  const cells = [];

  for (let row = 1; row <= rows; row += 1) {
    columns.forEach((column, columnIndex) => {
      if (column === '') {
        cells.push({ key: `aisle-${row}-${columnIndex}`, type: 'aisle' });
        return;
      }

      const seatId = `${column}${row}`;
      cells.push({ key: seatId, type: 'seat', seat: seatsById.get(seatId) || null });
    });
  }

  return cells;
});
// รอบปลายทางที่บินไปไม่มีผังที่นั่ง — ข้ามขั้นตอนเลือกที่นั่งทั้งก้อน ไม่งั้น
// ปุ่มยืนยันจะค้างอยู่ที่ "เลือกที่นั่งให้ครบ" ทั้งที่ไม่มีอะไรให้เลือก
const moveTargetHasNoSeatMap = computed(() => moveTargetSeatMap.value?.has_seat_map === false);

const moveSeatAssignmentError = computed(() => {
  if (!moveTargetId.value || !selectedMoveSeatPassengers.value.length) return '';
  if (moveSeatMapLoading.value) return 'กำลังโหลดข้อมูลที่นั่งปลายทาง';
  if (moveTargetHasNoSeatMap.value) return '';
  if (moveSeatMapError.value) return moveSeatMapError.value;

  const assignedSeats = selectedMoveSeatPassengers.value.map((p) => moveSeatAssignments[p.id]).filter(Boolean);
  if (assignedSeats.length < selectedMoveSeatPassengers.value.length) {
    return 'กรุณาเลือกที่นั่งปลายทางให้ครบทุกคนที่มีที่นั่งเดิม';
  }

  const duplicateSeats = assignedSeats.filter((seatId, index) => assignedSeats.indexOf(seatId) !== index);
  if (duplicateSeats.length) {
    return `มีการเลือกที่นั่งซ้ำ: ${[...new Set(duplicateSeats)].join(', ')}`;
  }

  const unavailableSeats = assignedSeats.filter((seatId) => !isMoveTargetSeatAvailable(seatId));
  if (unavailableSeats.length) {
    return `ที่นั่ง ${[...new Set(unavailableSeats)].join(', ')} ไม่ว่างในรอบปลายทาง`;
  }

  return '';
});

const open = async (sch) => {
  moveSource.value = sch;
  moveTargetId.value = null;
  movePassengers.value = [];
  moveSelectedPassengerIds.value = [];
  moveTargetSearch.value = '';
  resetMoveSeatSelection();
  showMoveBookingsModal.value = true;
  moveLoading.value = true;

  try {
    const res = await admin.fetchManifest(sch.id);
    movePassengers.value = res.data?.passengers || [];
    selectAllMovePassengers();
  } catch (e) {
    toast.error('ไม่สามารถดึงรายชื่อผู้โดยสารสำหรับย้ายรอบได้');
    closeMoveBookingsModal();
  } finally {
    moveLoading.value = false;
  }
};

const doMoveBookings = async () => {
  if (!moveTargetId.value || !selectedMovePassengerCount.value) return;
  if (!confirm(`ยืนยันการย้ายผู้โดยสาร ${selectedMovePassengerCount.value} คนจากวันที่ ${moveSource.value.departure_date} ใช่หรือไม่?\n\nการดำเนินการนี้จะเปลี่ยนข้อมูลถาวร`)) return;
  
  moveSubmitting.value = true;
  try {
    const res = await api.post('/admin/schedules/move-bookings', {
      source_schedule_id: moveSource.value.id,
      target_schedule_id: moveTargetId.value,
      passenger_ids: moveSelectedPassengerIds.value,
      seat_assignments: buildMoveSeatAssignmentsPayload(),
    });
    toast.success(res.data?.message || 'ย้ายการจองสำเร็จ');
    closeMoveBookingsModal();
    emit('changed');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'เกิดข้อผิดพลาดในการย้ายการจอง'));
  } finally {
    moveSubmitting.value = false;
  }
};

const closeMoveBookingsModal = () => {
  showMoveBookingsModal.value = false;
  moveSource.value = null;
  moveTargetId.value = null;
  movePassengers.value = [];
  moveSelectedPassengerIds.value = [];
  moveTargetSearch.value = '';
  resetMoveSeatSelection();
  moveLoading.value = false;
};

const selectAllMovePassengers = () => {
  moveSelectedPassengerIds.value = movePassengers.value.map((p) => p.id);
};

const isMoveBookingGroupSelected = (group) => {
  if (!group.passengers.length) return false;
  return group.passengers.every((p) => moveSelectedPassengerIds.value.includes(p.id));
};

const isMoveBookingGroupPartial = (group) => {
  const selectedCount = group.passengers.filter((p) => moveSelectedPassengerIds.value.includes(p.id)).length;
  return selectedCount > 0 && selectedCount < group.passengers.length;
};

const toggleMoveBookingGroup = (group) => {
  const selected = new Set(moveSelectedPassengerIds.value);
  const allSelected = group.passengers.every((p) => selected.has(p.id));

  group.passengers.forEach((p) => {
    if (allSelected) selected.delete(p.id);
    else selected.add(p.id);
  });

  moveSelectedPassengerIds.value = [...selected];
};

const passengerSeatLabels = (passenger) => {
  const passengers = movePassengers.value.filter((p) => p.booking?.id === passenger.booking?.id);
  const passengerIndex = passengers.findIndex((p) => p.id === passenger.id);
  const seats = passenger.booking?.seats || [];
  const byName = seats.filter((seat) => seat.passenger_name && seat.passenger_name === passenger.name);

  if (byName.length) return byName.map((seat) => seat.seat_id);
  return seats[passengerIndex]?.seat_id ? [seats[passengerIndex].seat_id] : [];
};

const resetMoveSeatSelection = () => {
  moveTargetSeatMap.value = null;
  moveSeatMapError.value = '';
  moveSeatMapLoading.value = false;
  activeMoveSeatPassengerId.value = null;
  Object.keys(moveSeatAssignments).forEach((key) => delete moveSeatAssignments[key]);
};

const isMoveTargetSeatAvailable = (seatId) => {
  const seat = moveTargetSeats.value.find((item) => item.id === seatId);
  return Boolean(seat && (seat.status === 'available' || (isSameScheduleMove.value && selectedOriginalMoveSeatIds.value.has(seatId))));
};

const initializeMoveSeatAssignments = () => {
  const usedSeats = new Set();

  selectedMoveSeatPassengers.value.forEach((passenger) => {
    const current = moveSeatAssignments[passenger.id];
    const originalSeatId = passengerSeatLabels(passenger)[0] || '';
    if (current && isMoveTargetSeatAvailable(current) && !usedSeats.has(current) && !(isSameScheduleMove.value && current === originalSeatId)) {
      usedSeats.add(current);
      return;
    }

    if (!isSameScheduleMove.value && originalSeatId && isMoveTargetSeatAvailable(originalSeatId) && !usedSeats.has(originalSeatId)) {
      moveSeatAssignments[passenger.id] = originalSeatId;
      usedSeats.add(originalSeatId);
    } else {
      moveSeatAssignments[passenger.id] = '';
    }
  });

  Object.keys(moveSeatAssignments).forEach((passengerId) => {
    if (!selectedMoveSeatPassengers.value.some((passenger) => String(passenger.id) === String(passengerId))) {
      delete moveSeatAssignments[passengerId];
    }
  });

  if (!selectedMoveSeatPassengers.value.some((passenger) => passenger.id === activeMoveSeatPassengerId.value)) {
    activeMoveSeatPassengerId.value = selectedMoveSeatPassengers.value.find((passenger) => !moveSeatAssignments[passenger.id])?.id
      || selectedMoveSeatPassengers.value[0]?.id
      || null;
  }
};

const buildMoveSeatAssignmentsPayload = () => {
  const payload = {};
  selectedMoveSeatPassengers.value.forEach((passenger) => {
    if (moveSeatAssignments[passenger.id]) {
      payload[passenger.id] = moveSeatAssignments[passenger.id];
    }
  });
  return payload;
};

const activeMoveSeatPassenger = computed(() => selectedMoveSeatPassengers.value.find((passenger) => passenger.id === activeMoveSeatPassengerId.value) || null);

const moveSeatAssignedPassengerName = (seatId) => {
  const passengerId = Object.entries(moveSeatAssignments).find(([, assignedSeatId]) => assignedSeatId === seatId)?.[0];
  if (!passengerId) return '';
  return selectedMoveSeatPassengers.value.find((passenger) => String(passenger.id) === String(passengerId))?.name || '';
};

const canSelectMoveSeat = (seat) => {
  if (!seat || !isMoveTargetSeatAvailable(seat.id) || !activeMoveSeatPassenger.value) return false;
  const assignedPassengerName = moveSeatAssignedPassengerName(seat.id);
  return !assignedPassengerName || moveSeatAssignments[activeMoveSeatPassenger.value.id] === seat.id;
};

const moveSeatButtonClass = (seat) => {
  const assignedPassengerName = moveSeatAssignedPassengerName(seat.id);
  const available = isMoveTargetSeatAvailable(seat.id);

  return {
    available: available && !assignedPassengerName,
    booked: !available,
    selected: Boolean(assignedPassengerName),
    active: activeMoveSeatPassenger.value && moveSeatAssignments[activeMoveSeatPassenger.value.id] === seat.id,
  };
};

const moveSeatTitle = (seat) => {
  if (!isMoveTargetSeatAvailable(seat.id)) {
    return seat.passenger_name ? `จองแล้วโดย ${seat.passenger_name}` : 'ที่นั่งไม่ว่าง';
  }

  const assignedPassengerName = moveSeatAssignedPassengerName(seat.id);
  if (assignedPassengerName) return `เลือกให้ ${assignedPassengerName}`;
  if (activeMoveSeatPassenger.value) return `เลือกที่นั่ง ${seat.label || seat.id} ให้ ${activeMoveSeatPassenger.value.name}`;
  return 'เลือกผู้โดยสารก่อน';
};

const assignMoveSeat = (seat) => {
  if (!canSelectMoveSeat(seat)) return;

  moveSeatAssignments[activeMoveSeatPassenger.value.id] = seat.id;
  activeMoveSeatPassengerId.value = selectedMoveSeatPassengers.value.find((passenger) => !moveSeatAssignments[passenger.id])?.id
    || activeMoveSeatPassenger.value.id;
};

const fetchMoveTargetSeatMap = async () => {
  if (!moveTargetId.value) {
    resetMoveSeatSelection();
    return;
  }

  moveSeatMapLoading.value = true;
  moveSeatMapError.value = '';

  try {
    const res = await api.get(`/schedules/${moveTargetId.value}/seats`);
    moveTargetSeatMap.value = res.data?.data || null;
    initializeMoveSeatAssignments();
  } catch (e) {
    moveTargetSeatMap.value = null;
    moveSeatMapError.value = apiErrorMessage(e, 'ไม่สามารถโหลดที่นั่งปลายทางได้');
  } finally {
    moveSeatMapLoading.value = false;
  }
};

const isMoveTargetDisabled = (sch) => {
  if (!moveSource.value) return true;
  if (!selectedMovePassengerCount.value) return true;
  if (Number(sch.id) === Number(moveSource.value.id)) return !selectedMoveSeatPassengers.value.length;
  return Number(sch.available_seats || 0) < selectedMoveSeatCount.value;
};

watch(moveTargetId, () => {
  fetchMoveTargetSeatMap();
});

watch(moveSelectedPassengerIds, () => {
  initializeMoveSeatAssignments();
}, { deep: true });

defineExpose({ open });
</script>

<style scoped>
@import url('../../pages/admin/admin-shared.css');

.text-muted-sm {
  font-size: 12px;
  color: #d1d5db;
}

.move-selection-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 10px;
}

.move-selection-actions {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.move-target-search {
  position: relative;
  display: flex;
  align-items: center;
  min-width: 220px;
}

.move-target-search .material-symbols-rounded {
  position: absolute;
  left: 10px;
  font-size: 18px;
  color: var(--color-text-muted);
  pointer-events: none;
}

.move-target-search input {
  width: 100%;
  padding: 8px 12px 8px 34px;
  border: 1px solid var(--color-border, #e5e7eb);
  border-radius: 10px;
  font-size: 13px;
  font-weight: 500;
  outline: none;
  transition: border-color 0.15s;
}

.move-target-search input:focus {
  border-color: var(--color-accent);
}

.move-target-trip-title {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 11px;
  font-weight: 700;
  color: var(--color-text-muted);
  text-transform: uppercase;
  padding: 4px 0;
}

.move-target-group.is-source {
  border-left: 3px solid var(--color-accent);
  padding-left: 10px;
  background: color-mix(in srgb, var(--color-accent) 5%, transparent);
  border-radius: 8px;
}

.move-source-tag {
  display: inline-flex;
  align-items: center;
  padding: 2px 8px;
  border-radius: 999px;
  background: var(--color-accent);
  color: #fff;
  font-size: 10px;
  font-weight: 800;
  letter-spacing: 0;
  text-transform: none;
}

.move-passenger-list {
  display: grid;
  gap: 10px;
  max-height: 320px;
  overflow-y: auto;
  padding-right: 4px;
}

.move-booking-group {
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  overflow: hidden;
  background: #ffffff;
}

.move-booking-head,
.move-passenger-item {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
}

.move-booking-head {
  background: #f8fafc;
  border-bottom: 1px solid #e5e7eb;
  cursor: pointer;
}

.move-booking-head strong,
.move-passenger-name {
  color: #111827;
  font-size: 13px;
  font-weight: 800;
}

.move-booking-head span,
.move-passenger-meta {
  color: #6b7280;
  font-size: 11px;
  font-weight: 600;
}

.move-passenger-item {
  grid-template-columns: auto minmax(120px, 0.8fr) minmax(0, 1fr);
  border-bottom: 1px solid #f3f4f6;
  cursor: pointer;
}

.move-passenger-item:last-child {
  border-bottom: none;
}

.move-passenger-item:hover {
  background: #fafafa;
}

.move-seat-section {
  margin-top: 16px;
}

.move-seat-layout {
  display: grid;
  grid-template-columns: minmax(220px, 280px) minmax(0, 1fr);
  gap: 14px;
  align-items: start;
}

.move-seat-passengers {
  display: grid;
  gap: 8px;
}

.move-seat-person-card {
  display: grid;
  gap: 3px;
  width: 100%;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  background: #ffffff;
  color: #374151;
  cursor: pointer;
  padding: 10px 12px;
  text-align: left;
  transition: border-color 0.15s, background 0.15s, box-shadow 0.15s;
}

.move-seat-person-card:hover,
.move-seat-person-card.active {
  background: #f0faf4;
  border-color: #b7dfc5;
  box-shadow: 0 0 0 3px rgba(45, 122, 79, 0.06);
}

.move-seat-person-card.assigned:not(.active) {
  background: #f8fafc;
}

.move-seat-person-name {
  color: #111827;
  font-size: 13px;
  font-weight: 900;
}

.move-seat-person-meta {
  color: #6b7280;
  font-size: 11px;
  font-weight: 700;
}

.move-seat-person-card strong {
  color: var(--color-accent);
  font-size: 18px;
  font-weight: 900;
}

.move-seat-map-panel {
  min-width: 0;
}

.move-seat-map-legend {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 10px;
  color: #6b7280;
  font-size: 11px;
  font-weight: 800;
}

.move-seat-map-legend span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.legend-box {
  width: 14px;
  height: 14px;
  border-radius: 4px;
  border: 1px solid #d1d5db;
}

.legend-box.available {
  background: #ffffff;
}

.legend-box.selected {
  background: #2d7a4f;
  border-color: #2d7a4f;
}

.legend-box.booked {
  background: #d1d5db;
}

.move-seat-vehicle {
  overflow-x: auto;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  background: #ffffff;
  padding: 16px;
}

.move-seat-front,
.move-seat-rear {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  color: #6b7280;
  font-size: 11px;
  font-weight: 900;
  text-transform: uppercase;
}

.move-seat-front {
  margin-bottom: 14px;
  padding-bottom: 12px;
  border-bottom: 1px dashed #d1d5db;
}

.move-seat-rear {
  margin-top: 14px;
  padding-top: 12px;
  border-top: 1px dashed #d1d5db;
}

.move-driver {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  border: 1px solid #e5e7eb;
  border-radius: 999px;
  padding: 3px 8px;
}

.move-driver .material-symbols-rounded {
  font-size: 15px;
}

.move-seat-grid {
  display: grid;
  gap: 8px;
  justify-content: center;
  min-width: max-content;
}

.move-seat-button {
  display: grid;
  place-items: center;
  gap: 1px;
  width: 58px;
  min-height: 62px;
  border: 1px solid #d1d5db;
  border-radius: 10px;
  background: #ffffff;
  color: #4b5563;
  cursor: pointer;
  padding: 6px 4px;
  transition: transform 0.12s, border-color 0.12s, background 0.12s, color 0.12s;
}

.move-seat-button:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: var(--color-accent);
  color: var(--color-accent);
}

.move-seat-button .material-symbols-rounded {
  font-size: 20px;
}

.move-seat-button strong {
  font-size: 11px;
  font-weight: 900;
  line-height: 1;
}

.move-seat-button small {
  max-width: 48px;
  overflow: hidden;
  color: inherit;
  font-size: 8px;
  font-weight: 800;
  line-height: 1.1;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.move-seat-button.selected {
  background: var(--color-accent);
  border-color: var(--color-accent);
  color: #ffffff;
}

.move-seat-button.active {
  box-shadow: 0 0 0 3px rgba(45, 122, 79, 0.18);
}

.move-seat-button.booked,
.move-seat-button:disabled {
  background: #e5e7eb;
  border-color: #d1d5db;
  color: #9ca3af;
  cursor: not-allowed;
}

.move-seat-aisle {
  width: 34px;
  min-height: 62px;
  border-radius: 999px;
  background: linear-gradient(to bottom, transparent, #e5e7eb, transparent);
  opacity: 0.7;
}

.move-seat-empty {
  width: 58px;
  min-height: 62px;
}

.move-seat-error,
.alert-card {
  display: flex;
  align-items: center;
  gap: 8px;
  border: 1px solid #fecaca;
  border-radius: 8px;
  background: #fef2f2;
  color: #b91c1c;
  font-size: 12px;
  font-weight: 700;
  margin: 10px 0 0;
  padding: 10px 12px;
}

.move-seat-error .material-symbols-rounded,
.alert-card .material-symbols-rounded {
  font-size: 17px;
}

@media (max-width: 768px) {
  .move-seat-layout {
    grid-template-columns: 1fr;
  }
  .move-seat-passengers {
    grid-template-columns: repeat(auto-fit, minmax(min(160px, 100%), 1fr));
  }
}

.copy-target-item.disabled {
  opacity: 0.5;
  cursor: not-allowed;
  background: #f3f4f6;
}

.modal-xl {
  max-width: 960px;
  width: 96vw;
}

.btn-sm {
  padding: 5px 12px;
  font-size: 12px;
  border-radius: 6px;
  border: 1px solid;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 600;
}

.btn-sm.btn-secondary {
  background: var(--color-white);
  border-color: var(--color-sand-dark);
  color: var(--color-text-mid);
}

.btn-sm.btn-secondary:hover {
  background: #f9fafb;
}

.copy-target-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  max-height: 280px;
  overflow-y: auto;
}

.copy-target-item {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 13px;
  color: var(--color-text-mid);
  cursor: pointer;
  padding: 8px 10px;
  border-radius: 6px;
  border: 1px solid var(--color-sand-dark);
  transition: background 0.15s;
}

.copy-target-item:hover {
  background: var(--color-sand);
  border-color: #b7dfc5;
}

.copy-target-item input {
  accent-color: var(--color-accent);
  width: 14px;
  height: 14px;
  flex-shrink: 0;
}

.modal-subtitle {
  font-size: 13px;
  color: var(--color-text-muted);
  margin: 2px 0 0;
}

.pickup-loading {
  display: flex;
  justify-content: center;
  padding: 30px;
}

.apply-section {
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  padding: 14px;
  margin-bottom: 14px;
}

.apply-section-title {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  font-weight: 700;
  color: var(--color-text-muted);
  text-transform: uppercase;
  letter-spacing: 0.4px;
  margin-bottom: 10px;
}
</style>
