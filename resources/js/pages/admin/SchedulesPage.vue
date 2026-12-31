<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title"><span class="material-symbols-rounded">calendar_month</span> รอบเดินทาง</h1>
        <p class="page-subtitle">จัดการรอบเดินทางและตารางวันเดินทาง</p>
      </div>
      <div class="page-actions">
        <div class="page-actions-secondary">
          <router-link class="btn-secondary" to="/admin/price-sheet">
            <span class="material-symbols-rounded">sell</span> ราคาทริป
          </router-link>
          <button class="btn-secondary" @click="openBulkJoinTripModal()">
            <span class="material-symbols-rounded">group_add</span> จัดการจอยทริป
          </button>
          <button class="btn-secondary" @click="openTemplateManager()">
            <span class="material-symbols-rounded">bookmark</span> เทมเพลตจุดรับ
          </button>
          <button class="btn-secondary" @click="openBatchForm()">
            <span class="material-symbols-rounded">layers</span> สร้างหลายรอบพร้อมกัน
          </button>
        </div>
        <button class="btn-primary" @click="openForm()">
          <span class="material-symbols-rounded">add</span> เพิ่มรอบใหม่
        </button>
      </div>
    </div>

    <!-- Filters -->
    <div class="filters-bar">
      <div class="search-box">
        <span class="material-symbols-rounded">search</span>
        <input v-model="filters.search" placeholder="ค้นหาชื่อทริป..." @input="debouncedFetch" />
      </div>
      <select v-model="filters.status" @change="fetchData()">
        <option value="">ทุกสถานะ</option>
        <option value="open">เปิด</option>
        <option value="closed">ปิด</option>
        <option value="full">เต็ม</option>
        <option value="cancelled">ยกเลิก</option>
      </select>
      <label class="checkbox-filter">
        <input type="checkbox" v-model="filters.upcoming" @change="fetchData()" />
        <span>เฉพาะที่กำลังจะถึง</span>
      </label>
    </div>

    <!-- Trip cards -->
    <div class="accordion-loading" v-if="admin.loading"><div class="spinner"></div></div>
    <template v-else>
      <div v-if="!groupedByTrip.length" class="empty-card">ไม่พบรอบเดินทาง</div>

      <div v-else class="trip-cards-grid">
        <div v-for="group in groupedByTrip" :key="group.trip_id" class="trip-card" @click="openTripSchedules(group)">
          <div class="trip-card-img">
            <img v-if="group.trip_image" :src="group.trip_image" :alt="group.trip_title" loading="lazy" />
            <div v-else class="trip-card-img--ph"><span class="material-symbols-rounded">image</span></div>
            <span class="trip-card-count"><span class="material-symbols-rounded icon-xs">event</span> {{ group.schedules.length }} รอบ</span>
          </div>
          <div class="trip-card-body">
            <h3 class="trip-card-title">{{ group.trip_title }}</h3>
            <div class="trip-card-next">
              <span class="material-symbols-rounded icon-xs">calendar_month</span>
              <span v-if="group.nextDate">รอบถัดไป {{ group.nextDate }}</span>
              <span v-else class="text-muted-sm">ไม่มีรอบที่กำลังจะถึง</span>
            </div>
            <div class="trip-card-stats">
              <span class="tc-stat tc-open">เปิด {{ group.openCount }}</span>
              <span v-if="group.fullCount" class="tc-stat tc-full">เต็ม {{ group.fullCount }}</span>
            </div>
          </div>
        </div>
      </div>
    </template>

    <!-- Schedules Modal (per-trip) -->
    <div class="modal-overlay" v-if="activeGroup" @click.self="closeSchedulesModal">
      <div class="modal-card modal-xl schedules-modal">
        <div class="modal-header">
          <div class="smh-left">
            <img v-if="activeGroup.trip_image" :src="activeGroup.trip_image" :alt="activeGroup.trip_title" class="smh-thumb" />
            <div>
              <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">calendar_month</span>{{ activeGroup.trip_title }}</h2>
              <p class="modal-subtitle">{{ activeGroup.schedules.length }} รอบ<span v-if="activeGroup.nextDate"> · รอบถัดไป {{ activeGroup.nextDate }}</span></p>
            </div>
          </div>
          <button class="modal-close" @click="closeSchedulesModal"><span class="material-symbols-rounded">close</span></button>
        </div>

        <div class="schedules-modal-toolbar">
          <button class="btn-sm btn-secondary" @click="openBatchFormForTrip(activeGroup.trip_id)" title="สร้างหลายรอบ">
            <span class="material-symbols-rounded">layers</span> เพิ่มหลายรอบ
          </button>
          <button class="btn-sm btn-secondary" @click="openForm({ trip_id: activeGroup.trip_id })" title="เพิ่มรอบเดียว">
            <span class="material-symbols-rounded">add</span> เพิ่มรอบ
          </button>
          <button class="btn-sm btn-danger-sm" @click="deleteTripGroup(activeGroup)" title="ลบทุกรอบในทริปนี้">
            <span class="material-symbols-rounded">delete</span> ลบทั้งหมด
          </button>
          <button
            v-if="pastScheduleCount"
            class="btn-sm btn-secondary toolbar-end"
            @click="showPastSchedules = !showPastSchedules"
            :title="showPastSchedules ? 'ซ่อนรอบที่ผ่านไปแล้ว' : 'แสดงรอบที่ผ่านไปแล้ว'"
          >
            <span class="material-symbols-rounded">{{ showPastSchedules ? 'visibility_off' : 'history' }}</span>
            {{ showPastSchedules ? 'ซ่อนรอบที่ผ่านไปแล้ว' : `รอบที่ผ่านไปแล้ว ${pastScheduleCount} รอบ` }}
          </button>
        </div>

        <div class="modal-body schedules-modal-body">
          <div class="schedule-table-wrap">
            <table class="data-table schedule-inner-table">
              <thead>
                <tr>
                  <th>วันเดินทาง</th>
                  <th>วันกลับ</th>
                  <th>พาหนะ</th>
                  <th>ที่นั่ง</th>
                  <th>จุดรับ</th>
                  <th>สถานะ</th>
                  <th>การจัดการ</th>
                </tr>
              </thead>
              <tbody v-if="!visibleSchedules.length">
                <tr>
                  <td :colspan="7" class="schedule-empty-row">
                    ทริปนี้มีแต่รอบที่ผ่านไปแล้ว — กด "รอบที่ผ่านไปแล้ว {{ pastScheduleCount }} รอบ" ด้านบนเพื่อดู
                  </td>
                </tr>
              </tbody>
              <tbody v-for="m in groupSchedulesByMonth(visibleSchedules)" :key="m.key">
                <tr class="month-sep-row" :class="{ 'is-past': isPastMonth(m) }">
                  <td :colspan="7">
                    <span class="material-symbols-rounded month-sep-icon">event</span>
                    <span class="month-sep-label">{{ m.label }}</span>
                    <span class="month-sep-count">{{ m.schedules.length }} รอบ</span>
                    <span v-if="isPastMonth(m)" class="month-sep-past">ผ่านไปแล้ว</span>
                  </td>
                </tr>
                <tr v-for="sch in m.schedules" :key="sch.id"
                  :class="{ 'row-past': isPastSchedule(sch), 'row-today': isTodaySchedule(sch) }">
                  <td class="date">
                    {{ sch.departure_date }}
                    <span v-if="isTodaySchedule(sch)" class="today-pill">วันนี้</span>
                    <div v-if="sch.departs_at" class="text-muted-sm">
                      <span class="material-symbols-rounded icon-xs">schedule</span>
                      {{ departsTimeLabel(sch) }}
                    </div>
                    <span v-if="slotLabelFor(sch)" class="slot-pill" :class="`slot-pill--${slotKeyOf(sch)}`">{{ slotLabelFor(sch) }}</span>
                  </td>
                  <td class="date">
                    <span v-if="isDayTrip(sch)" class="daytrip-pill">
                      <span class="material-symbols-rounded icon-xs">wb_sunny</span> เดย์ทริป
                    </span>
                    <template v-else>{{ sch.return_date }}</template>
                  </td>
                  <td>
                    <span class="type-tag" :class="`type-${sch.transport_type === 'van' ? 'trekking' : 'diving'}`">
                      <span class="material-symbols-rounded" style="font-size:14px;">{{ transportIcon(sch.transport_type) }}</span>
                      {{ sch.vehicle?.name || transportLabels[sch.transport_type] || sch.transport_type }}
                    </span>
                  </td>
                  <td>
                    <div class="seats-info">
                      <div class="seats-bar">
                        <div class="seats-fill" :style="{ width: Math.min(100, ((sch.booked_seats || 0) / sch.total_seats) * 100) + '%' }"></div>
                      </div>
                      <span class="seats-text">{{ sch.booked_seats || 0 }}/{{ sch.total_seats }}</span>
                    </div>
                    <!-- คนที่รอที่นั่งอยู่ = ดีมานด์จริงของรอบนี้ ใช้ตัดสินใจเปิดรถเพิ่ม -->
                    <button v-if="sch.waitlist_count > 0" class="waitlist-pill" @click="openWaitlist(sch)"
                      :title="`ดูรายชื่อคิวรอที่นั่ง ${sch.waitlist_count} คน`">
                      <span class="material-symbols-rounded icon-xs">hourglass_bottom</span>
                      คิวรอ {{ sch.waitlist_count }}
                    </button>
                  </td>
                  <td>
                    <div v-if="sch.pickup_points?.length || isHotelPickupTrip(sch.trip)" style="display:flex;flex-wrap:wrap;gap:3px;">
                      <span v-if="isHotelPickupTrip(sch.trip)" class="region-pill hotel-pill" title="ลูกค้าปักหมุดโรงแรมตอนจอง ดูหมุดได้ที่หน้าภาพรวมรอบ">
                        <span class="material-symbols-rounded icon-xs">hotel</span> รับที่โรงแรม
                      </span>
                      <span v-for="pt in sch.pickup_points" :key="pt.id" class="region-pill">{{ pt.region_label }}</span>
                    </div>
                    <span v-else class="text-muted-sm">—</span>
                  </td>
                  <td>
                    <div style="display:flex;align-items:center;gap:4px;flex-wrap:wrap;">
                      <span class="status-badge" :class="`status-${sch.status}`">{{ statusLabels[sch.status] }}</span>
                      <button v-if="sch.force_majeure_at" type="button" class="status-badge badge-force-majeure"
                        @click="openForceMajeure(sch)" title="ดูว่าใครเลือกรอบใหม่/ขอคืนเงินแล้วบ้าง">
                        <template v-if="sch.postpone_kind === 'underfilled'">
                          <span class="material-symbols-rounded icon-xs">group_off</span> คนไม่ครบ
                        </template>
                        <template v-else>
                          <span class="material-symbols-rounded icon-xs">thunderstorm</span> เหตุสุดวิสัย
                        </template>
                      </button>
                      <span v-if="sch.is_private" class="status-badge badge-charter" title="ลูกค้าจองแบบทัวร์ส่วนตัวจากหน้าทริป — ระบบเปิดรอบนี้ให้กลุ่มเดียว">
                        <span class="material-symbols-rounded icon-xs">airport_shuttle</span>
                        {{ sch.private_hold_until ? 'ทัวร์ส่วนตัว · รอลูกค้าจอง' : 'ทัวร์ส่วนตัว' }}
                      </span>
                      <span v-else-if="sch.is_charter" class="status-badge badge-charter">
                        <span class="material-symbols-rounded icon-xs">lock</span> รอบเหมา
                      </span>
                      <span v-if="sch.join_trip_enabled" class="status-badge badge-join-trip">
                        <span class="material-symbols-rounded icon-xs">group_add</span> จอยทริป ฿{{ Number(sch.join_trip_price || 0).toLocaleString() }}
                        · {{ joinTripSeatLabel(sch) }}
                      </span>
                      <span v-if="sch.flash_sale" class="status-badge badge-flash-sale" :class="{ 'badge-flash-inactive': !sch.flash_sale.active }">
                        <span class="material-symbols-rounded icon-xs">bolt</span>
                        Flash ฿{{ Number(sch.flash_sale.price || 0).toLocaleString() }}
                        <template v-if="sch.flash_sale.upcoming"> · เริ่ม {{ flashEndLabel(sch.flash_sale.starts_at) }}</template>
                        <template v-else-if="sch.flash_sale.ends_at"> · ถึง {{ flashEndLabel(sch.flash_sale.ends_at) }}</template>
                      </span>
                    </div>
                  </td>
                  <td>
                    <div class="action-btns">
                      <button class="btn-icon btn-pickup" @click="openPickupManager(sch)" title="จัดการจุดรับ">
                        <span class="material-symbols-rounded">location_on</span>
                      </button>
                      <button class="btn-icon"
                        :class="sch.vehicle_options?.length ? 'btn-active' : 'btn-pickup'"
                        @click="openRideManager(sch)"
                        :title="sch.vehicle_options?.length ? `ประเภทรถ (${sch.vehicle_options.length} แบบ)` : 'ตั้งประเภทรถ (บัส/ตู้ คนละราคา)'">
                        <span class="material-symbols-rounded">directions_bus</span>
                      </button>
                      <button class="btn-icon" :class="sch.custom_route?.length ? 'btn-active' : 'btn-pickup'"
                        @click="openRouteEditor(sch)"
                        :title="sch.custom_route?.length ? 'เส้นทางเดินรถ (ใช้เส้นวาดเองอยู่)' : 'วาดเส้นทางเดินรถเอง'">
                        <span class="material-symbols-rounded">route</span>
                      </button>
                      <!-- รถ คนขับ สตาฟของรอบในหน้าต่างเดียว — ไม่ต้องไปหน้ายานพาหนะ/หน้าจัดสตาฟ -->
                      <button class="btn-sm btn-secondary btn-manifest-text" @click="crewSchedule = sch"
                        title="เตรียมรถและทีม — เลือกรถหรือใส่รถเช่าคันใหม่ คนขับ และสตาฟ บันทึกครั้งเดียว">
                        <span class="material-symbols-rounded">assignment_ind</span> รถ & ทีม
                      </button>
                      <button class="btn-sm btn-secondary btn-manifest-text" @click="openManifest(sch)" title="รายชื่อผู้โดยสาร">
                        <span class="material-symbols-rounded">group</span> รายชื่อ
                      </button>
                      <span class="action-divider"></span>
                      <button class="btn-icon"
                        :class="sch.join_trip_enabled ? 'btn-active' : 'btn-inactive'"
                        @click="toggleJoinTrip(sch)"
                        :title="sch.join_trip_enabled ? 'ปิดจอยทริป' : 'เปิดจอยทริป'">
                        <span class="material-symbols-rounded">group_add</span>
                      </button>
                      <button class="btn-icon"
                        :class="sch.is_charter ? 'btn-charter-active' : 'btn-inactive'"
                        :disabled="!!sch.is_private"
                        @click="toggleCharter(sch)"
                        :title="sch.is_charter ? 'ยกเลิกรอบเหมา' : 'ตั้งเป็นรอบเหมา'">
                        <span class="material-symbols-rounded">lock</span>
                      </button>
                      <span class="action-divider"></span>
                      <button v-if="sch.has_trip_options" class="btn-icon" @click="optionsSchedule = sch"
                        title="ตัวเลือกของรอบนี้ (ตั๋วเครื่องบิน / เอทีวี …) — ใครเลือกอะไร และราคาเฉพาะรอบ">
                        <span class="material-symbols-rounded">rule</span>
                      </button>
                      <button class="btn-icon btn-clone" @click="openCopyScheduleModal(sch)" title="คัดลอกรอบเดินทาง">
                        <span class="material-symbols-rounded">file_copy</span>
                      </button>
                      <button v-if="sch.booked_seats > 0" class="btn-icon btn-move" @click="openMoveBookingsModal(sch)" title="ย้ายการจองไปยังรอบอื่น">
                        <span class="material-symbols-rounded">swap_horiz</span>
                      </button>
                      <button v-if="sch.booked_seats > 0" class="btn-icon btn-compensate" @click="compSchedule = sch"
                        title="ชดเชยลูกค้าทั้งรอบ (รถมาช้า/รถเสีย) — บัตรแทนเงินสดหรือโค้ดส่วนลดเข้าบัญชี">
                        <span class="material-symbols-rounded">volunteer_activism</span>
                      </button>
                      <button class="btn-icon btn-force-majeure" @click="openForceMajeure(sch)"
                        :title="sch.force_majeure_at ? 'ลูกค้าที่รอเลือกรอบใหม่' : 'ยกเลิกรอบ (เหตุสุดวิสัย/คนไม่ครบ) ให้ลูกค้าเลือกรอบใหม่เอง'">
                        <span class="material-symbols-rounded">thunderstorm</span>
                      </button>
                      <span class="action-divider"></span>
                      <button class="btn-icon btn-edit" @click="openForm(sch)" title="แก้ไข"><span class="material-symbols-rounded">edit</span></button>
                      <button class="btn-icon btn-delete" @click="confirmDelete(sch)" title="ลบ"><span class="material-symbols-rounded">delete</span></button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <AdminCompensationModal :schedule="compSchedule" @close="compSchedule = null" />
    <AdminScheduleOptionsModal :schedule="optionsSchedule" @close="optionsSchedule = null" @saved="fetchData()" />
    <AdminScheduleCrewModal :schedule="crewSchedule" :vehicles="vehicleOptions"
      @close="crewSchedule = null" @saved="onCrewSaved" />

    <!-- Form Modal -->
    <div class="modal-overlay" v-if="showForm">
      <div class="modal-card sf-modal">
        <div class="sf-header">
          <div class="sf-header-icon">
            <span class="material-symbols-rounded">{{ editing ? 'edit_calendar' : 'calendar_add_on' }}</span>
          </div>
          <div class="sf-header-text">
            <h2>{{ editing ? 'แก้ไขรอบเดินทาง' : 'เพิ่มรอบใหม่' }}</h2>
            <p>{{ formTripTitle || 'เลือกทริป กำหนดวัน แล้วตั้งค่าที่นั่งและการชำระเงิน' }}</p>
          </div>
          <button type="button" class="modal-close" @click="showForm = false" aria-label="ปิด">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>

        <form @submit.prevent="submitForm" class="sf-form">
          <div class="sf-body">

            <!-- ① ทริปและวันเดินทาง -->
            <section class="sf-section">
              <header class="sf-section-head">
                <span class="sf-section-icon"><span class="material-symbols-rounded">event</span></span>
                <div>
                  <h3>ทริปและวันเดินทาง</h3>
                  <p>รอบนี้เป็นของทริปไหน ไปวันไหน กลับวันไหน</p>
                </div>
              </header>

              <div class="form-grid">
                <div class="form-group full-width">
                  <label>ทริป <span class="sf-req">*</span></label>
                  <select v-model.number="form.trip_id" required>
                    <option value="" disabled>เลือกทริป</option>
                    <option v-for="t in tripOptions" :key="t.id" :value="t.id">{{ t.title }}</option>
                  </select>
                </div>

                <div class="form-group full-width">
                  <label>รูปแบบทริป</label>
                  <div class="sf-seg" role="radiogroup">
                    <label :class="{ on: !form.is_day_trip }">
                      <input type="radio" v-model="form.is_day_trip" :value="false" />
                      <span class="material-symbols-rounded">bedtime</span>
                      ค้างคืน
                    </label>
                    <label :class="{ on: form.is_day_trip }">
                      <input type="radio" v-model="form.is_day_trip" :value="true" />
                      <span class="material-symbols-rounded">wb_sunny</span>
                      เดย์ทริป · ไป-กลับวันเดียว
                    </label>
                  </div>
                </div>

                <div class="form-group" :class="{ 'full-width': form.is_day_trip }">
                  <label>วันเดินทาง <span class="sf-req">*</span></label>
                  <input v-model="form.departure_date" type="date" required />
                </div>
                <div class="form-group" v-if="!form.is_day_trip">
                  <label>
                    วันกลับ <span class="sf-req">*</span>
                    <span v-if="formDurationLabel" class="sf-label-chip">{{ formDurationLabel }}</span>
                  </label>
                  <input v-model="form.return_date" type="date" :min="form.departure_date || null" required />
                </div>

                <div class="form-group full-width">
                  <label>เวลาออกรถจริง <span class="sf-optional">ไม่บังคับ</span></label>
                  <div class="sf-inline">
                    <input v-model="form.departs_time" type="time" class="sf-time" />
                    <label class="sf-check" v-if="form.departs_time">
                      <input type="checkbox" v-model="form.departs_night_before" />
                      <span class="material-symbols-rounded">dark_mode</span>
                      รถออกคืนก่อนวันทริป
                    </label>
                    <button type="button" class="sf-link-btn" v-if="form.departs_time"
                      @click="form.departs_time = ''; form.departs_night_before = false;">ล้างเวลา</button>
                  </div>
                  <p class="sf-preview" v-if="form.departs_time && form.departure_date">
                    <span class="material-symbols-rounded">visibility</span>
                    ลูกค้าจะเห็นว่าออกเดินทาง
                    <strong>{{ formDateLabel(form.departs_night_before ? shiftDateStr(form.departure_date, -1) : form.departure_date) }}
                      เวลา {{ form.departs_time }} น.</strong>
                  </p>
                  <p class="sf-preview sf-preview--warn" v-if="isPreDawnNightBefore(form) && form.departure_date">
                    <span class="material-symbols-rounded">warning</span>
                    <span>
                      ติ๊กคืนก่อนแล้วตั้ง {{ form.departs_time }} น. = รถออก<strong>เช้ามืดของ{{ formDateLabel(shiftDateStr(form.departure_date, -1)) }}</strong>
                      เร็วกว่าวันทริปหนึ่งวันเต็ม ถ้าหมายถึงเช้ามืดของวันทริป ({{ formDateLabel(form.departure_date) }}) ให้เอาติ๊กออก
                    </span>
                  </p>
                  <p class="sf-help" v-else-if="!form.departs_time">เว้นว่างได้ ระบบจะนับถอยหลังเป็นวันแทนชั่วโมง</p>
                </div>

                <!-- วันรับตรงช่วงหยุดยาว — สถิติรถถึงจุดรับจริงของทริปนี้ (PickupArrivalStatsService) -->
                <div class="form-group full-width" v-if="formRush?.rush">
                  <p class="sf-preview sf-preview--warn">
                    <span class="material-symbols-rounded">traffic</span>
                    <span>
                      วันรถรับตรงกับช่วงหยุดยาว<strong v-if="formRush.rush.name"> {{ formRush.rush.name }}</strong>
                      <template v-if="formRush.enough_data">
                        — {{ formRush.source === 'trip' ? 'ทริปนี้' : 'ทุกทริปรวมกัน' }}ช่วงหยุดยาวรถถึงจุดรับช้ากว่านัดเฉลี่ย
                        <strong>{{ Math.round(formRush.holiday.avg_late) }} นาที</strong>
                        (วันปกติ {{ Math.round(formRush.normal.avg_late) }} นาที · จาก {{ formRush.holiday.rounds }} รอบ)
                        <template v-if="formRush.suggest_shift_minutes">
                          แนะนำนัดทุกจุดเร็วขึ้น <strong>{{ formRush.suggest_shift_minutes }} นาที</strong>
                          — บันทึกรอบแล้วกด "เลื่อนเวลานัด" ในหน้าจุดรับ
                        </template>
                      </template>
                      <template v-else>
                        — ถนนออกจากเมืองมักติด รถอาจถึงจุดรับช้ากว่านัด 15–40 นาที ลองนัดให้เร็วขึ้น
                      </template>
                    </span>
                  </p>
                </div>

                <!-- ทัวร์ครึ่งวัน: ลูกค้าเห็นช่วงเวลา "05:30–13:30" และแยกรอบเช้า/บ่ายในวันเดียวกันได้ -->
                <div class="form-group" v-if="form.departs_time">
                  <label>เวลากลับถึง (โดยประมาณ) <span class="sf-optional">ไม่บังคับ</span></label>
                  <input v-model="form.return_time" type="time" class="sf-time" />
                  <p class="sf-help">ใส่สำหรับทัวร์ครึ่งวัน/เดย์ทริป — ลูกค้าเห็น "{{ form.departs_time }}–{{ form.return_time || '…' }}"</p>
                </div>
              </div>
            </section>

            <!-- ② ที่นั่ง พาหนะ ราคา -->
            <section class="sf-section">
              <header class="sf-section-head">
                <span class="sf-section-icon"><span class="material-symbols-rounded">airline_seat_recline_normal</span></span>
                <div>
                  <h3>ที่นั่ง พาหนะ และราคา</h3>
                  <p>จำนวนที่รับได้ เดินทางด้วยอะไร และราคาเฉพาะรอบนี้</p>
                </div>
              </header>

              <div class="form-grid">
                <div class="form-group full-width">
                  <label>ประเภทพาหนะ <span class="sf-req">*</span></label>
                  <div class="sf-tiles" role="radiogroup">
                    <label v-for="t in transportTypeOptions" :key="t.value" :class="{ on: form.transport_type === t.value }">
                      <input type="radio" v-model="form.transport_type" :value="t.value" />
                      <span class="material-symbols-rounded">{{ t.icon }}</span>
                      <span>{{ t.label }}</span>
                    </label>
                  </div>
                  <p v-if="form.transport_type === 'flight'" class="sf-callout sf-callout--info">
                    <span class="material-symbols-rounded">info</span>
                    รอบเครื่องบินจะไม่มีผังที่นั่งให้ลูกค้าเลือก — กรอกเลขที่นั่งจริงให้แต่ละคนได้ที่หน้าแก้ไขการจอง
                  </p>
                  <p v-if="tripById(form.trip_id)?.is_international" class="sf-callout sf-callout--warn">
                    <span class="material-symbols-rounded">public</span>
                    <span>{{ travelCheckText(form.transport_type) }}</span>
                  </p>
                </div>

                <div class="form-group">
                  <label>จำนวนที่นั่ง <span class="sf-req">*</span></label>
                  <div class="sf-affix">
                    <input v-model.number="form.total_seats" type="number" min="1" required />
                    <span>ที่นั่ง</span>
                  </div>
                </div>
                <div class="form-group">
                  <label>ยานพาหนะ</label>
                  <VehicleSelect v-model="form.vehicle_id" :vehicles="vehicleSelectOptions" empty-label="ยังไม่ระบุ" />
                </div>

                <div class="form-group" :class="{ 'full-width': !editing }">
                  <label>ราคาพิเศษรอบนี้</label>
                  <div class="sf-affix sf-affix--pre">
                    <span>฿</span>
                    <input v-model.number="form.price_override" type="number" min="0" placeholder="เว้นว่าง = ใช้ราคาทริป" />
                  </div>
                </div>
                <div class="form-group">
                  <label>ขั้นต่ำที่ยอมออกรอบนี้</label>
                  <div class="sf-affix">
                    <input v-model.number="form.min_seats" type="number" min="1" :placeholder="`เว้นว่าง = ${globalMinSeatsLabel}`" />
                    <span>คน</span>
                  </div>
                  <p class="sf-help">ต่ำกว่านี้ = รอบ "ยังไม่ครบ" (แจ้งลูกค้า, ขึ้นเรดาร์รอบเสี่ยง) ถึงแล้ว = การันตีออกเดินทาง</p>
                </div>
                <div class="form-group" v-if="editing">
                  <label>สถานะรอบ</label>
                  <select v-model="form.status" class="sf-status-select" :class="`is-${form.status}`">
                    <option value="open">เปิดรับจอง</option>
                    <option value="closed">ปิดรับจอง</option>
                    <option value="full">เต็ม</option>
                    <option value="cancelled">ยกเลิก</option>
                  </select>
                </div>
              </div>
            </section>

            <!-- น้ำดื่มเฉพาะรอบ — ว่าง = ใช้ค่าของทริป (App\Support\TripWaterPlan) -->
            <section class="sf-section">
              <header class="sf-section-head">
                <span class="sf-section-icon"><span class="material-symbols-rounded">water_drop</span></span>
                <div>
                  <h3>น้ำดื่มที่แจกรอบนี้</h3>
                  <p>
                    ไม่ติ๊ก = ใช้ตามที่ตั้งไว้ในทริป ติ๊กเมื่อรอบนี้แจกต่างไป (เช่น ช่วงร้อนแจกเพิ่ม) —
                    ลูกค้าเห็นในหน้าสรุปก่อนจ่ายเงิน ใบจอง คู่มือวันเดินทาง และใบเดินทาง
                  </p>
                </div>
              </header>
              <AdminWaterPlanEditor
                v-model="form.water_plan"
                toggle-label="กำหนดน้ำดื่มเฉพาะรอบนี้"
                :off-hint="editing && editing.water && !editing.water_plan
                  ? `ตอนนี้ใช้ตามทริป: ${editing.water.summary}`
                  : 'ตอนนี้ใช้ตามทริป (ถ้าทริปยังไม่ได้ระบุ ลูกค้าจะไม่เห็นเรื่องน้ำ)'"
              />
            </section>

            <!-- ที่พักเฉพาะรอบ — ว่าง = ใช้ค่าของทริป (App\Support\TripLodgingPlan) -->
            <section class="sf-section">
              <header class="sf-section-head">
                <span class="sf-section-icon"><span class="material-symbols-rounded">hotel</span></span>
                <div>
                  <h3>ที่พักรอบนี้</h3>
                  <p>ไม่ติ๊ก = ใช้ตามที่ตั้งไว้ในทริป ติ๊กเมื่อรอบนี้พักคนละที่ (เช่น โรงแรมเดิมเต็ม)</p>
                </div>
              </header>
              <AdminLodgingPlanEditor
                v-model="form.lodging_plan"
                :expected-nights="formNights"
                toggle-label="กำหนดที่พักเฉพาะรอบนี้"
                :off-hint="editing && editing.lodging && !editing.lodging_plan
                  ? `ตอนนี้ใช้ตามทริป: ${editing.lodging.summary}`
                  : 'ตอนนี้ใช้ตามทริป (ถ้าทริปยังไม่ได้ระบุ ลูกค้าจะไม่เห็นเรื่องที่พัก)'"
              />
            </section>

            <!-- ③ แผนการบิน — รอบที่บินไปไม่มีจุดขึ้นรถ จุดนัดพบที่สนามบินคือสิ่งที่มาแทน -->
            <section class="sf-section" v-if="form.transport_type === 'flight'">
              <header class="sf-section-head">
                <span class="sf-section-icon"><span class="material-symbols-rounded">flight_takeoff</span></span>
                <div>
                  <h3>จุดนัดพบและเที่ยวบิน</h3>
                  <p>
                    ลูกค้าเห็นข้อมูลนี้แทนจุดขึ้นรถ — บนใบจอง การ์ด "วันเดินทาง" และอีเมลก่อนเดินทาง
                    เว้นว่างได้ถ้ายังไม่ออกตั๋ว
                  </p>
                </div>
              </header>

              <div class="form-grid">
                <div class="form-group full-width">
                  <label>จุดนัดพบ</label>
                  <input v-model="form.meeting_point" type="text"
                    placeholder="สนามบินสุวรรณภูมิ ชั้น 4 ประตู 3 เคาน์เตอร์ D" />
                </div>
                <div class="form-group">
                  <label>เวลานัดพบ</label>
                  <input v-model="form.meeting_time" type="time" />
                  <p class="sf-help" v-if="form.meeting_time">เวลาไทย — ระบบจับวันให้เองแม้เครื่องออกหลังเที่ยงคืน</p>
                </div>
                <div class="form-group">
                  <label>น้ำหนักกระเป๋าที่รวมในทริป</label>
                  <input v-model="form.baggage_allowance" type="text" placeholder="โหลด 20 กก. + ถือขึ้นเครื่อง 7 กก." />
                </div>
                <div class="form-group full-width">
                  <label>ลิงก์แผนที่จุดนัดพบ</label>
                  <input v-model="form.meeting_map_url" type="url" placeholder="https://maps.app.goo.gl/..." />
                </div>
              </div>

              <div class="flight-legs">
                <div class="sf-subhead">
                  <span>เที่ยวบิน</span>
                  <span class="sf-count" v-if="form.flights.length">{{ form.flights.length }} ขา</span>
                </div>

                <div v-if="!form.flights.length" class="sf-empty">
                  <span class="material-symbols-rounded">connecting_airports</span>
                  ยังไม่มีเที่ยวบิน — เพิ่มขาไปและขากลับเมื่อออกตั๋วแล้ว
                </div>

                <div v-for="(leg, i) in form.flights" :key="i" class="flight-leg">
                  <div class="flight-leg-head">
                    <span class="flight-leg-no">ขาที่ {{ i + 1 }}</span>
                    <div class="sf-seg sf-seg--sm" role="radiogroup">
                      <label :class="{ on: leg.direction !== 'return' }">
                        <input type="radio" v-model="leg.direction" value="outbound" />
                        <span class="material-symbols-rounded">flight_takeoff</span>ขาไป
                      </label>
                      <label :class="{ on: leg.direction === 'return' }">
                        <input type="radio" v-model="leg.direction" value="return" />
                        <span class="material-symbols-rounded">flight_land</span>ขากลับ
                      </label>
                    </div>
                    <button type="button" class="sf-icon-btn sf-icon-btn--danger" @click="removeFlightLeg(i)"
                      title="ลบขานี้" aria-label="ลบขานี้">
                      <span class="material-symbols-rounded">delete</span>
                    </button>
                  </div>
                  <div class="form-grid flight-leg-grid">
                    <div class="form-group">
                      <label>สายการบิน</label>
                      <input v-model="leg.airline" type="text" placeholder="Thai Airways" />
                    </div>
                    <div class="form-group">
                      <label>เที่ยวบิน</label>
                      <input v-model="leg.flight_no" type="text" placeholder="TG319" />
                    </div>
                    <div class="form-group">
                      <label>ต้นทาง</label>
                      <input v-model="leg.from" type="text" placeholder="BKK" list="flight-airports" />
                    </div>
                    <div class="form-group">
                      <label>ปลายทาง</label>
                      <input v-model="leg.to" type="text" placeholder="KTM" list="flight-airports" />
                    </div>
                    <div class="form-group">
                      <label>ออก <span class="sf-optional">{{ clockLabel(leg.from, leg.from_timezone) || 'เวลาท้องถิ่นต้นทาง' }}</span></label>
                      <input v-model="leg.depart_at_local" type="datetime-local" />
                      <select v-if="leg.from && !airportOf(leg.from)" v-model="leg.from_timezone" class="flight-leg-zone"
                        aria-label="เขตเวลาต้นทาง">
                        <option value="">ไม่รู้จักสนามบินนี้ เลือกเขตเวลา</option>
                        <option v-for="z in timezoneOptions" :key="z.tz" :value="z.tz">{{ z.label }}</option>
                      </select>
                    </div>
                    <div class="form-group">
                      <label>ถึง <span class="sf-optional">{{ clockLabel(leg.to, leg.to_timezone) || 'เวลาท้องถิ่นปลายทาง' }}</span></label>
                      <input v-model="leg.arrive_at_local" type="datetime-local" />
                      <select v-if="leg.to && !airportOf(leg.to)" v-model="leg.to_timezone" class="flight-leg-zone"
                        aria-label="เขตเวลาปลายทาง">
                        <option value="">ไม่รู้จักสนามบินนี้ เลือกเขตเวลา</option>
                        <option v-for="z in timezoneOptions" :key="z.tz" :value="z.tz">{{ z.label }}</option>
                      </select>
                    </div>
                    <div class="form-group">
                      <label>อาคารผู้โดยสาร</label>
                      <input v-model="leg.terminal" type="text" maxlength="40" placeholder="1" />
                    </div>
                    <div class="form-group">
                      <label>เคาน์เตอร์เช็คอิน</label>
                      <input v-model="leg.checkin_counter" type="text" maxlength="60" placeholder="H" />
                    </div>
                    <div class="form-group full-width">
                      <label>หมายเหตุ</label>
                      <input v-model="leg.note" type="text" placeholder="ต่อเครื่องที่ KUL 2 ชม." />
                    </div>
                  </div>
                </div>

                <datalist id="flight-airports">
                  <option v-for="a in airportOptions" :key="a.code" :value="a.code">{{ a.label }}</option>
                </datalist>
                <p v-if="form.flights.length" class="sf-help">
                  กรอกเวลาตามที่พิมพ์บนตั๋ว ระบบบอกลูกค้าให้เองว่าเป็นเวลาของเมืองไหน ดีเลย์หรือเปลี่ยนเกตแจ้งที่เมนู "เตรียมบิน"
                </p>
                <button type="button" class="sf-add-btn" @click="addFlightLeg">
                  <span class="material-symbols-rounded">add</span>
                  เพิ่มขาบิน
                </button>
              </div>
            </section>

            <!-- ④ การชำระเงิน -->
            <section class="sf-section">
              <header class="sf-section-head">
                <span class="sf-section-icon"><span class="material-symbols-rounded">payments</span></span>
                <div>
                  <h3>การชำระเงิน</h3>
                  <p>ลูกค้าจ่ายเต็มได้เสมอ ส่วนนี้คือทางเลือกเพิ่มเติม</p>
                </div>
              </header>

              <!-- Installment: อัตโนมัติจากวันเดินทาง ไม่มีอะไรให้ตั้ง -->
              <div class="form-auto-note">
                <span class="material-symbols-rounded" style="font-size:18px;">bolt</span>
                <div>
                  <strong>ผ่อนชำระเปิดอัตโนมัติ</strong>
                  <p>ระบบแบ่งงวดให้เองจากวันที่ลูกค้าจองถึงวันเดินทาง งวดสุดท้ายปิดยอดก่อนเดินทาง 15 วัน — รอบที่ใกล้เกินไปจะซ่อนตัวเลือกให้เอง</p>
                </div>
              </div>

              <div class="sf-option" :class="{ on: form.deposit_enabled }" style="--opt:#0d9488;--opt-bg:#f0fdfa;">
                <label class="sf-option-head">
                  <span class="sf-option-icon"><span class="material-symbols-rounded">savings</span></span>
                  <span class="sf-option-text">
                    <strong>รับมัดจำ</strong>
                    <small>จ่ายมัดจำตอนจอง ส่วนที่เหลือชำระก่อนเดินทาง 15 วัน · ระบบส่งอีเมล/SMS เตือนให้เอง</small>
                  </span>
                  <input type="checkbox" class="sf-switch-input" v-model="form.deposit_enabled" />
                  <span class="sf-switch" aria-hidden="true"></span>
                </label>
                <div v-if="form.deposit_enabled" class="sf-option-body">
                  <div class="form-grid">
                    <div class="form-group">
                      <label>คิดมัดจำเป็น</label>
                      <div class="sf-seg" role="radiogroup">
                        <label :class="{ on: form.deposit_type === 'amount' }">
                          <input type="radio" v-model="form.deposit_type" value="amount" />
                          จำนวนเงิน (฿)
                        </label>
                        <label :class="{ on: form.deposit_type === 'percent' }">
                          <input type="radio" v-model="form.deposit_type" value="percent" />
                          เปอร์เซ็นต์ (%)
                        </label>
                      </div>
                    </div>
                    <div v-if="form.deposit_type === 'amount'" class="form-group">
                      <label>ยอดมัดจำต่อท่าน <span class="sf-req">*</span></label>
                      <div class="sf-affix sf-affix--pre">
                        <span>฿</span>
                        <input v-model.number="form.deposit_amount" type="number" min="0" step="1" placeholder="เช่น 2000" required />
                      </div>
                    </div>
                    <div v-else class="form-group">
                      <label>เปอร์เซ็นต์มัดจำ <span class="sf-req">*</span></label>
                      <div class="sf-affix">
                        <input v-model.number="form.deposit_percent" type="number" min="1" max="99" placeholder="เช่น 30" required />
                        <span>%</span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </section>

            <!-- ⑤ ตัวเลือกเพิ่มเติม -->
            <section class="sf-section">
              <header class="sf-section-head">
                <span class="sf-section-icon"><span class="material-symbols-rounded">tune</span></span>
                <div>
                  <h3>ตัวเลือกเพิ่มเติม</h3>
                  <p>เปิดเฉพาะที่รอบนี้ต้องใช้</p>
                </div>
              </header>

              <div class="sf-options">
                <!-- Join Trip -->
                <div class="sf-option" :class="{ on: form.join_trip_enabled }" style="--opt:#0f766e;--opt-bg:#f0fdfa;">
                  <label class="sf-option-head">
                    <span class="sf-option-icon"><span class="material-symbols-rounded">group_add</span></span>
                    <span class="sf-option-text">
                      <strong>จอยทริป (Join Trip)</strong>
                      <small>ข้ามการเลือกที่นั่งและไม่มีผ่อนชำระ · โควตาแยกจากที่นั่งบนรถ</small>
                    </span>
                    <input type="checkbox" class="sf-switch-input" v-model="form.join_trip_enabled" />
                    <span class="sf-switch" aria-hidden="true"></span>
                  </label>
                  <div v-if="form.join_trip_enabled" class="sf-option-body">
                    <div class="form-grid">
                      <div class="form-group">
                        <label>ราคาจอยทริปต่อท่าน <span class="sf-req">*</span></label>
                        <div class="sf-affix sf-affix--pre">
                          <span>฿</span>
                          <input v-model.number="form.join_trip_price" type="number" min="0" placeholder="ระบุราคา" required />
                        </div>
                      </div>
                      <div class="form-group">
                        <label>รับจอยได้</label>
                        <div class="sf-affix">
                          <input v-model.number="form.join_trip_seats" type="number" min="1" max="500" placeholder="เว้นว่าง = ไม่จำกัด" />
                          <span>คน</span>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Charter -->
                <div class="sf-option" :class="{ on: form.is_charter }" style="--opt:#7c3aed;--opt-bg:#f5f3ff;">
                  <label class="sf-option-head">
                    <span class="sf-option-icon"><span class="material-symbols-rounded">lock</span></span>
                    <span class="sf-option-text">
                      <strong>รอบเหมา</strong>
                      <small>แสดงในแอปพร้อมป้าย "รอบเหมา" แต่ลูกค้าทั่วไปกดจองไม่ได้</small>
                    </span>
                    <input type="checkbox" class="sf-switch-input" v-model="form.is_charter" />
                    <span class="sf-switch" aria-hidden="true"></span>
                  </label>
                </div>

                <!-- Flash Sale -->
                <div class="sf-option" :class="{ on: form.flash_sale_enabled }" style="--opt:#ea580c;--opt-bg:#fff7ed;">
                  <label class="sf-option-head">
                    <span class="sf-option-icon"><span class="material-symbols-rounded">bolt</span></span>
                    <span class="sf-option-text">
                      <strong>Flash Sale</strong>
                      <small>ราคาพิเศษช่วงใกล้ออกทริป พร้อม Push แจ้งลูกค้าเมื่อเริ่ม</small>
                    </span>
                    <input type="checkbox" class="sf-switch-input" v-model="form.flash_sale_enabled" />
                    <span class="sf-switch" aria-hidden="true"></span>
                  </label>
                  <div v-if="form.flash_sale_enabled" class="sf-option-body">
                    <div class="form-grid">
                      <div class="form-group full-width">
                        <label>ราคา Flash Sale ต่อท่าน <span class="sf-req">*</span></label>
                        <div class="sf-affix sf-affix--pre">
                          <span>฿</span>
                          <input v-model.number="form.flash_sale_price" type="number" min="0" placeholder="เช่น 1990" required />
                        </div>
                      </div>
                      <div class="form-group">
                        <label>เริ่ม <span class="sf-optional">ว่าง = เริ่มทันที</span></label>
                        <input v-model="form.flash_sale_starts_at_local" type="datetime-local" />
                      </div>
                      <div class="form-group">
                        <label>สิ้นสุด <span class="sf-optional">ว่าง = ไม่มีนับถอยหลัง</span></label>
                        <input v-model="form.flash_sale_ends_at_local" type="datetime-local" />
                      </div>
                    </div>
                    <p class="sf-help sf-help--block">
                      ตั้งเวลาเริ่มล่วงหน้าได้ — ก่อนถึงเวลาราคายังปกติและยังไม่ส่ง Push ·
                      ราคาพิเศษมีผลจนหมดเวลา ที่นั่งเต็ม หรือถึงวันออกเดินทาง
                    </p>
                  </div>
                </div>
              </div>
            </section>
          </div>

          <div class="sf-footer">
            <div class="sf-summary" v-if="form.departure_date">
              <span class="material-symbols-rounded">event</span>
              <span>
                {{ formDateLabel(form.departure_date) }}
                <template v-if="!form.is_day_trip && form.return_date && form.return_date !== form.departure_date">
                  – {{ formDateLabel(form.return_date) }}
                </template>
                <template v-if="form.total_seats"> · {{ form.total_seats }} ที่นั่ง</template>
              </span>
            </div>
            <!-- เปิดรอบทีละเยอะ ๆ แล้วไม่อยากให้มือถือลูกค้าเด้งทุกรอบ — ติ๊กออกได้ -->
            <label class="sf-notify" v-if="showsNewRoundNotice" :class="{ 'is-off': !form.notify_customers }">
              <input type="checkbox" v-model="form.notify_customers" />
              <span class="material-symbols-rounded">{{ form.notify_customers ? 'notifications_active' : 'notifications_off' }}</span>
              <span>{{ form.notify_customers ? 'แจ้งลูกค้าว่าเปิดรอบใหม่' : 'ไม่แจ้งเตือนลูกค้า' }}</span>
            </label>
            <div class="sf-footer-actions">
              <button type="button" class="btn-secondary" @click="showForm = false">ยกเลิก</button>
              <button type="submit" class="btn-primary" :disabled="submitting">
                <span class="material-symbols-rounded" :class="{ 'animate-spin': submitting }">{{ submitting ? 'sync' : 'check' }}</span>
                {{ editing ? 'บันทึกการแก้ไข' : 'สร้างรอบ' }}
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>

    <!-- Pickup Points Manager Modal (Region-grouped) -->
    <div class="modal-overlay" v-if="showPickupManager">
      <div class="modal-card modal-xl">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">location_on</span>จุดรับผู้โดยสาร</h2>
            <p class="modal-subtitle" v-if="pickupSchedule && isHotelPickupTrip(pickupSchedule.trip)" style="color:#0369a1;">
              <span class="material-symbols-rounded icon-xs">hotel</span>
              ทริปนี้รับที่โรงแรม ไม่ต้องตั้งจุดรับ — เพิ่มเฉพาะเมื่ออยากมีจุดนัดให้ลูกค้าเลือกแทนการรับที่โรงแรม
            </p>
            <p class="modal-subtitle" v-if="pickupSchedule">
              {{ pickupSchedule.trip?.title }} — {{ pickupSchedule.departure_date }}
              <span v-if="pickupSchedule.vehicle?.license_plate" style="color:var(--color-accent); font-weight:700; margin-left:4px;">
                ({{ pickupSchedule.vehicle.license_plate }})
              </span>
            </p>
          </div>
          <div style="display:flex;gap:8px;align-items:center;">
            <button v-if="pickupTemplates.length" class="btn-sm btn-secondary" @click="showApplyTemplateDropdown = !showApplyTemplateDropdown" style="position:relative;">
              <span class="material-symbols-rounded">bookmark_add</span> ใช้เทมเพลต
              <div v-if="showApplyTemplateDropdown" class="template-dropdown" @click.stop>
                <div v-for="tpl in pickupTemplates" :key="tpl.id" class="template-dropdown-item" @click="applyTemplateToSchedule(tpl)">
                  <span class="material-symbols-rounded" style="font-size:15px;">bookmark</span>
                  <span>{{ tpl.name }}</span>
                  <span class="tpl-count">{{ tpl.points.length }} จุด</span>
                </div>
              </div>
            </button>
            <button class="btn-sm btn-secondary" @click="saveCurrentAsTemplate()">
              <span class="material-symbols-rounded">bookmark</span> บันทึกเป็นเทมเพลต
            </button>
            <button class="btn-sm btn-secondary" @click="togglePullDropdown()" style="position:relative;">
              <span class="material-symbols-rounded">download</span> ดึงจากรอบอื่น
              <div v-if="showPullDropdown" class="template-dropdown" @click.stop style="min-width:240px;">
                <div v-if="pullLoading" class="template-dropdown-item" style="justify-content:center;">
                  <span class="material-symbols-rounded animate-spin">sync</span>
                </div>
                <div v-else-if="!pullSources.length" class="template-dropdown-item" style="color:var(--color-text-muted);">
                  ไม่มีรอบอื่นของทริปนี้ที่มีจุดรับ
                </div>
                <div v-else v-for="src in pullSources" :key="src.id" class="template-dropdown-item" @click="pullFromRound(src)">
                  <span class="material-symbols-rounded" style="font-size:15px;">event</span>
                  <span>{{ src.departure_date_label || src.departure_date }}</span>
                  <span class="tpl-count">{{ src.pickup_points_count }} จุด</span>
                </div>
              </div>
            </button>
            <button class="btn-sm btn-secondary" @click="copyPickupTimes()" :disabled="!pickupPointsWithTime">
              <span class="material-symbols-rounded">schedule</span> คัดลอกเวลาไปทุกรอบ
            </button>
            <button class="btn-sm btn-primary" @click="copyPickupPoints(pickupSchedule)" :disabled="!pickupPoints.length">
              <span class="material-symbols-rounded">content_copy</span> คัดลอกไปรอบอื่น
            </button>
            <button class="modal-close" @click="showPickupManager = false"><span class="material-symbols-rounded">close</span></button>
          </div>
        </div>
        <div class="modal-body">
          <div v-if="pickupLoading" class="pickup-loading"><div class="spinner"></div></div>
          <template v-else>

            <p class="pickup-time-hint">
              <span class="material-symbols-rounded">schedule</span>
              เวลาขึ้นรถกรอกที่ช่องนาฬิกาช่องเดียว — แอปกับเว็บอ่านจากช่องนี้เพื่อคิด ETA
              และเรียงลำดับการรับ ส่วน "หมายเหตุ" เป็นข้อความอิสระที่ไม่ถูกนำไปคำนวณ
            </p>

            <!-- รอบนี้รถรับช่วงหยุดยาว — สถิติจริง + เลื่อนเวลานัดทุกจุดในคลิกเดียว -->
            <div v-if="pickupRush?.rush" class="rush-card">
              <span class="material-symbols-rounded rush-card__icon">traffic</span>
              <div class="rush-card__body">
                <strong>รอบนี้รถรับช่วงหยุดยาว{{ pickupRush.rush.name ? ' · ' + pickupRush.rush.name : '' }}</strong>
                <p v-if="pickupRush.enough_data">
                  {{ pickupRush.source === 'trip' ? 'ทริปนี้' : 'ทุกทริปรวมกัน' }}ช่วงหยุดยาวรถถึงจุดรับช้ากว่านัดเฉลี่ย
                  {{ Math.round(pickupRush.holiday.avg_late) }} นาที
                  ({{ pickupRush.holiday.late_share }}% ของจุดช้าเกิน 10 นาที) วันปกติเฉลี่ย {{ Math.round(pickupRush.normal.avg_late) }} นาที
                </p>
                <p v-else>ยังมีสถิติไม่พอ — ปกติช่วงหยุดยาวรถถึงจุดรับช้ากว่านัด 15–40 นาที</p>
                <ul v-if="pickupRush.points?.length" class="rush-card__points">
                  <li v-for="pt in pickupRush.points.slice(0, 4)" :key="pt.name">
                    {{ pt.name }} · ช้าเฉลี่ย {{ Math.round(pt.avg_late) }} นาที ({{ pt.rounds }} รอบ)
                  </li>
                </ul>
                <div class="rush-card__actions">
                  <label>
                    เลื่อนเวลานัดทุกจุดเร็วขึ้น
                    <input v-model.number="shiftMinutes" type="number" min="5" max="120" step="5" class="rush-card__input" />
                    นาที (รวมเวลารถออก)
                  </label>
                  <button class="btn-sm btn-primary" @click="shiftPickupTimes()"
                    :disabled="shiftingPickups || !pickupPointsWithTime || !(shiftMinutes > 0)">
                    <span class="material-symbols-rounded">history</span> เลื่อนเวลานัด
                  </button>
                </div>
              </div>
            </div>

            <!-- Region sections -->
            <div v-for="r in REGIONS" :key="r.value" class="pickup-region-section">
              <div class="pickup-region-header">
                <div class="pickup-region-title">
                  <span class="region-dot"></span>
                  <span>{{ r.label }}</span>
                  <span class="pickup-region-count">{{ pickupPointsByRegion[r.value]?.length || 0 }} จุด</span>
                </div>
                <button type="button" class="btn-sm btn-secondary" @click="startAddInRegion(r.value)">
                  <span class="material-symbols-rounded">add</span> เพิ่มจุด
                </button>
              </div>

              <!-- Points in this region -->
              <div class="pickup-region-body">
                <!-- Existing points -->
                <div v-if="pickupPointsByRegion[r.value]?.length" class="pickup-region-list">
                  <div v-for="pt in pickupPointsByRegion[r.value]" :key="pt.id" class="pickup-item">
                    <template v-if="editingPickup?.id === pt.id">
                      <!-- Inline edit form -->
                      <div class="pickup-item-edit">
                        <div class="pif-row">
                          <input v-model="pickupForm.pickup_location" placeholder="จุดขึ้นรถ *" class="pif-location" />
                          <input v-model="pickupForm.notes" placeholder="หมายเหตุ (ไม่บังคับ)" class="pif-notes" />
                          <div class="pif-price-wrap">
                            <span class="pif-baht">฿</span>
                            <input v-model.number="pickupForm.price" type="number" min="0" placeholder="ราคา" class="pif-price" />
                          </div>
                        </div>
                        <div class="pif-row">
                          <label class="pif-time-wrap" title="เวลาขึ้นรถ">
                            <span class="material-symbols-rounded">schedule</span>
                            <input v-model="pickupForm.pickup_time" type="time" class="pif-time" />
                          </label>
                          <input v-model="pickupForm.map_url" placeholder="Google Maps URL (ไม่บังคับ)" class="pif-map" />
                          <input v-model.number="pickupForm.sort_order" type="number" min="0" placeholder="ลำดับ" class="pif-order" />
                        </div>
                        <div class="pif-row pif-image-row">
                          <div class="pif-image-preview" v-if="pickupForm.image_url">
                            <img :src="pickupForm.image_url" alt="รูปจุดรับ" />
                            <button type="button" class="pif-image-remove" @click="pickupForm.image_url = ''" title="ลบรูป">
                              <span class="material-symbols-rounded">close</span>
                            </button>
                          </div>
                          <label class="pif-image-upload">
                            <input type="file" accept="image/*" @change="uploadPickupImage" hidden :disabled="pickupImageUploading" />
                            <span class="material-symbols-rounded" :class="{ 'animate-spin': pickupImageUploading }">{{ pickupImageUploading ? 'sync' : 'add_photo_alternate' }}</span>
                            {{ pickupForm.image_url ? 'เปลี่ยนรูป' : 'อัปโหลดรูปจุดรับ' }}
                          </label>
                        </div>
                        <!-- คู่มือ "รอตรงไหน" — จุดยืนจริงที่ละเอียดกว่าชื่อสถานที่ -->
                        <div class="mg-box">
                          <div class="mg-head">
                            <span class="material-symbols-rounded">where_to_vote</span>
                            <div>
                              <b>คู่มือรอตรงไหน</b>
                              <small>ลูกค้าเห็นในแอปวันเดินทาง ใบเดินทาง /t/ และ push คืนก่อนเดินทาง · จุดชื่อเดียวกันในรอบ/ทริปใหม่ได้คู่มือนี้เอง</small>
                            </div>
                          </div>
                          <input v-model="pickupForm.meeting_spot" maxlength="255" placeholder="จุดสังเกต เช่น หน้า 7-Eleven ข้างทางออก 3 ฝั่งถนนพหลโยธิน" class="mg-input" />
                          <input v-model="pickupForm.meeting_map_url" maxlength="500" placeholder="ลิงก์ Google Maps ของจุดยืนจริง (หรือพิกัด 13.7563, 100.5018) — ใช้นำทางเดินเท้า" class="mg-input" />
                          <!-- รถไฟฟ้าใกล้จุด — ลูกค้ากรุงเทพฯ นั่ง BTS/MRT มา ต้องรู้ว่าลงสถานีไหน ทางออกไหน -->
                          <div class="mg-transit">
                            <div class="mg-transit-head">
                              <span class="mg-rail" style="background:#76B82A;color:#fff">BTS</span>
                              <span class="mg-rail" style="background:#1B4FA0;color:#fff">MRT</span>
                              <b>รถไฟฟ้าใกล้จุดนี้</b>
                              <small>ลงสถานีไหน ทางออกไหน เดินกี่นาที (สูงสุด {{ MAX_TRANSIT_STATIONS }} สถานี)</small>
                            </div>
                            <div v-for="(st, i) in pickupForm.transit" :key="i" class="mg-transit-row">
                              <span class="mg-rail" :style="{ background: transitLine(st.line).color, color: transitLine(st.line).text }">{{ transitLine(st.line).system }}</span>
                              <select v-model="st.line" class="mg-transit-line" title="สายรถไฟฟ้า">
                                <option v-for="ln in TRANSIT_LINES" :key="ln.key" :value="ln.key">{{ ln.system }} {{ ln.name }}</option>
                              </select>
                              <input v-model="st.station" maxlength="80" placeholder="สถานี เช่น อโศก" class="mg-input mg-transit-station" />
                              <input v-model="st.code" maxlength="8" :placeholder="`รหัส ${transitLine(st.line).code}…`" class="mg-transit-short" title="รหัสสถานีบนป้าย เช่น E4, BL22 (ไม่บังคับ)" />
                              <input v-model="st.exit" maxlength="20" placeholder="ทางออก" class="mg-transit-short" title="ทางออกหมายเลข เช่น 3 หรือ 1A" />
                              <input v-model.number="st.walk_minutes" type="number" min="0" max="60" placeholder="เดิน นาที" class="mg-transit-short" title="เดินจากทางออกถึงจุดรอรถกี่นาที" />
                              <button type="button" class="btn-icon btn-delete" @click="pickupForm.transit.splice(i, 1)" title="ลบสถานีนี้"><span class="material-symbols-rounded">delete</span></button>
                            </div>
                            <button v-if="pickupForm.transit.length < MAX_TRANSIT_STATIONS" type="button" class="btn-sm btn-secondary mg-add" @click="pickupForm.transit.push(emptyTransitRow())">
                              <span class="material-symbols-rounded">train</span> เพิ่มสถานีรถไฟฟ้า ({{ pickupForm.transit.length }}/{{ MAX_TRANSIT_STATIONS }})
                            </button>
                          </div>
                          <div class="mg-steps">
                            <div v-for="(step, i) in pickupForm.meeting_steps" :key="i" class="mg-step">
                              <span class="mg-step-n">{{ i + 1 }}</span>
                              <div class="pif-image-preview" v-if="step.image_url">
                                <img :src="step.image_url" :alt="`ขั้นที่ ${i + 1}`" />
                                <button type="button" class="pif-image-remove" @click="step.image_url = ''" title="ลบรูป">
                                  <span class="material-symbols-rounded">close</span>
                                </button>
                              </div>
                              <label v-else class="pif-image-pick" title="อัปโหลดรูปขั้นนี้">
                                <input type="file" accept="image/*" @change="uploadPickupImage($event, step)" hidden :disabled="pickupImageUploading" />
                                <span class="material-symbols-rounded" :class="{ 'animate-spin': pickupImageUploading }">{{ pickupImageUploading ? 'sync' : 'add_photo_alternate' }}</span>
                              </label>
                              <input v-model="step.caption" maxlength="200" :placeholder="i === 0 ? 'เช่น ออกจาก BTS ทางออก 3 แล้วเลี้ยวซ้าย' : 'คำบรรยายขั้นนี้'" class="mg-input mg-caption" />
                              <button type="button" class="btn-icon btn-delete" @click="pickupForm.meeting_steps.splice(i, 1)" title="ลบขั้นนี้"><span class="material-symbols-rounded">delete</span></button>
                            </div>
                            <button v-if="pickupForm.meeting_steps.length < 4" type="button" class="btn-sm btn-secondary mg-add" @click="pickupForm.meeting_steps.push({ image_url: '', caption: '' })">
                              <span class="material-symbols-rounded">add</span> เพิ่มรูปนำทางทีละขั้น ({{ pickupForm.meeting_steps.length }}/4)
                            </button>
                          </div>
                        </div>
                        <div class="pif-actions">
                          <button type="button" class="btn-sm btn-secondary" @click="cancelEditPickup">ยกเลิก</button>
                          <button type="button" class="btn-sm btn-primary" @click="submitPickupForm" :disabled="pickupSubmitting">
                            <span class="material-symbols-rounded" :class="{ 'animate-spin': pickupSubmitting }" v-if="pickupSubmitting">sync</span> บันทึก
                          </button>
                        </div>
                      </div>
                    </template>
                    <template v-else>
                      <!-- Display row -->
                      <div class="pickup-item-display">
                        <img v-if="pt.image_url" :src="pt.image_url" class="pid-thumb" alt="รูปจุดรับ" />
                        <div class="pid-left">
                          <span class="pid-location"><span class="material-symbols-rounded" style="font-size:16px;">push_pin</span> {{ pt.pickup_location }}</span>
                          <span class="pid-notes" v-if="pt.notes"><span class="material-symbols-rounded" style="font-size:16px;">sticky_note_2</span> {{ pt.notes }}</span>
                          <span class="pid-guide" v-if="pt.meeting_guide">
                            <span v-for="(st, i) in pt.transit || []" :key="`tr-${i}`" class="pid-transit">
                              <span class="mg-rail" :style="{ background: st.color, color: st.text_color }">{{ st.system }}<b v-if="st.code">{{ st.code }}</b></span>
                              {{ st.station }}<template v-if="st.exit"> · ทางออก {{ st.exit }}</template>
                            </span>
                            <template v-if="pt.meeting_spot || pt.meeting_steps?.length">
                              <span class="material-symbols-rounded">where_to_vote</span>
                              {{ pt.meeting_spot || 'มีรูปนำทาง' }}<template v-if="pt.meeting_steps?.length"> · รูป {{ pt.meeting_steps.length }} ขั้น</template>
                            </template>
                            <button type="button" class="pid-guide-sync" @click="syncMeetingGuide(pt)" :disabled="meetingSyncingId === pt.id" title="ใช้คู่มือนี้กับจุดชื่อเดียวกันทุกรอบที่ยังไม่ออก">
                              <span class="material-symbols-rounded" :class="{ 'animate-spin': meetingSyncingId === pt.id }">{{ meetingSyncingId === pt.id ? 'sync' : 'sync_alt' }}</span> ใช้กับทุกรอบ
                            </button>
                          </span>
                          <span class="pid-guide pid-guide-empty" v-else>
                            <span class="material-symbols-rounded">help</span> ยังไม่มีคู่มือรอตรงไหน — กดแก้ไขเพื่อเพิ่ม
                          </span>
                        </div>
                        <div class="pid-right">
                          <span class="pid-time" v-if="pt.pickup_time"><span class="material-symbols-rounded">schedule</span> {{ pt.pickup_time }} น.</span>
                          <a :href="pt.map_url" target="_blank" class="pid-map" v-if="pt.map_url" title="ดูแผนที่">
                            <span class="material-symbols-rounded">map</span>
                          </a>
                          <span class="pid-price">฿{{ Number(pt.price).toLocaleString() }}</span>
                          <button class="btn-icon btn-edit" @click="editPickupPoint(pt)" title="แก้ไข"><span class="material-symbols-rounded">edit</span></button>
                          <button class="btn-icon btn-delete" @click="deletePickupPoint(pt)" title="ลบ"><span class="material-symbols-rounded">delete</span></button>
                        </div>
                      </div>
                    </template>
                  </div>
                </div>

                <!-- Inline add form for this region -->
                <div v-if="addingInRegion === r.value" class="pickup-item-edit pickup-item-add">
                  <div class="pif-row">
                    <input v-model="pickupForm.pickup_location" placeholder="จุดขึ้นรถ *" class="pif-location" />
                    <input v-model="pickupForm.notes" placeholder="หมายเหตุ (ไม่บังคับ)" class="pif-notes" />
                    <div class="pif-price-wrap">
                      <span class="pif-baht">฿</span>
                      <input v-model.number="pickupForm.price" type="number" min="0" placeholder="ราคา" class="pif-price" />
                    </div>
                  </div>
                  <div class="pif-row">
                    <label class="pif-time-wrap" title="เวลาขึ้นรถ">
                      <span class="material-symbols-rounded">schedule</span>
                      <input v-model="pickupForm.pickup_time" type="time" class="pif-time" />
                    </label>
                    <input v-model="pickupForm.map_url" placeholder="Google Maps URL (ไม่บังคับ)" class="pif-map" />
                    <input v-model.number="pickupForm.sort_order" type="number" min="0" placeholder="ลำดับ" class="pif-order" />
                  </div>
                  <div class="pif-row pif-image-row">
                    <div class="pif-image-preview" v-if="pickupForm.image_url">
                      <img :src="pickupForm.image_url" alt="รูปจุดรับ" />
                      <button type="button" class="pif-image-remove" @click="pickupForm.image_url = ''" title="ลบรูป">
                        <span class="material-symbols-rounded">close</span>
                      </button>
                    </div>
                    <label class="pif-image-upload">
                      <input type="file" accept="image/*" @change="uploadPickupImage" hidden :disabled="pickupImageUploading" />
                      <span class="material-symbols-rounded" :class="{ 'animate-spin': pickupImageUploading }">{{ pickupImageUploading ? 'sync' : 'add_photo_alternate' }}</span>
                      {{ pickupForm.image_url ? 'เปลี่ยนรูป' : 'อัปโหลดรูปจุดรับ' }}
                    </label>
                  </div>
                  <div class="pif-actions">
                    <button type="button" class="btn-sm btn-secondary" @click="addingInRegion = null">ยกเลิก</button>
                    <button type="button" class="btn-sm btn-primary" @click="submitPickupForm" :disabled="pickupSubmitting">
                      <span class="material-symbols-rounded" :class="{ 'animate-spin': pickupSubmitting }" v-if="pickupSubmitting">sync</span> เพิ่มจุดรับ
                    </button>
                  </div>
                </div>

                <!-- Empty state for region -->
                <div v-if="!pickupPointsByRegion[r.value]?.length && addingInRegion !== r.value" class="pickup-region-empty">
                  <span class="material-symbols-rounded">wrong_location</span> ยังไม่มีจุดรับในภาคนี้
                </div>
              </div>
            </div>

          </template>
        </div>
      </div>
    </div>

    <!-- ประเภทรถของรอบ — รอบเดียววิ่งทั้งบัสและตู้ ลูกค้าเลือกเองในหน้าจอง -->
    <div class="modal-overlay" v-if="showRideManager">
      <div class="modal-card modal-xl">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">directions_bus</span>ประเภทรถของรอบนี้</h2>
            <p class="modal-subtitle" v-if="rideSchedule">
              {{ rideSchedule.trip?.title }} — {{ rideSchedule.departure_date }}
              · ราคาปกติ ฿{{ Number(rideSchedule.price || 0).toLocaleString() }}
            </p>
          </div>
          <button class="modal-close" @click="showRideManager = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="ride-hint">
            <span class="material-symbols-rounded" style="font-size:16px;">info</span>
            <span>
              ส่วนต่างคิด<b>ต่อคน</b> บวกจากราคาที่ลูกค้าเห็นอยู่แล้ว (ราคารอบ หรือราคาโซนของจุดขึ้นรถ) — ใส่ค่าติดลบได้ถ้าคันนั้นถูกกว่า
              · ตั้งไว้แบบเดียวลูกค้าจะไม่เห็นตัวเลือก ต้องมีอย่างน้อยสองแบบ
              · <b>แบบแรกควรเป็นส่วนต่าง 0</b> เพราะเป็นค่าตั้งต้นของช่องทางที่ยังไม่มีปุ่มให้เลือก
              · แต่ละคันมีผังที่นั่งของตัวเอง (A1 ของบัสกับ A1 ของตู้เป็นคนละที่) — ผูกรถไว้เพื่อใช้ผังของคันนั้น
              หรือปิด "ให้เลือกที่นั่ง" ถ้าทีมงานจะจัดที่นั่งหน้างาน
            </span>
          </div>

          <div v-if="rideLoading" class="pickup-loading"><div class="spinner"></div></div>
          <template v-else>
            <div v-if="!rideOptions.length" class="ride-empty">
              ยังไม่ได้ตั้งประเภทรถ — รอบนี้ใช้พาหนะเดียวตามที่ตั้งไว้ในรอบ ({{ transportLabels[rideSchedule?.transport_type] || rideSchedule?.transport_type }})
            </div>

            <div v-for="opt in rideOptions" :key="opt.id" class="ride-item" :class="{ 'ride-item-off': !opt.is_active }">
              <div class="ride-item-grid">
                <label class="ride-field ride-field-label">
                  <span>ชื่อที่ลูกค้าเห็น *</span>
                  <input v-model="opt.label" type="text" maxlength="60" placeholder="รถบัส 40 ที่นั่ง" />
                </label>
                <label class="ride-field">
                  <span>ประเภท</span>
                  <select v-model="opt.transport_type">
                    <option :value="null">ไม่ระบุ</option>
                    <option value="bus">รถบัส</option>
                    <option value="van">รถตู้</option>
                    <option value="boat">เรือ</option>
                  </select>
                </label>
                <label class="ride-field">
                  <span>ส่วนต่างต่อคน (บาท)</span>
                  <input v-model.number="opt.price_adjustment" type="number" step="1" placeholder="0" />
                </label>
                <label class="ride-field">
                  <span>โควตาที่นั่ง</span>
                  <input v-model.number="opt.seats" type="number" min="0" placeholder="ไม่จำกัด" />
                </label>
                <label class="ride-field">
                  <span>รถ (ผังที่นั่ง)</span>
                  <VehicleSelect v-model="opt.vehicle_id" :vehicles="vehicleOptions" empty-label="ใช้รถของรอบ" size="sm" />
                </label>
                <label class="ride-field ride-field-toggle">
                  <span>ให้เลือกที่นั่ง</span>
                  <input v-model="opt.seat_selection" type="checkbox" />
                </label>
                <label class="ride-field ride-field-note">
                  <span>หมายเหตุ</span>
                  <input v-model="opt.note" type="text" maxlength="255" placeholder="ที่นั่งกว้าง มีห้องน้ำบนรถ" />
                </label>
                <label class="ride-field ride-field-toggle">
                  <span>เปิดให้เลือก</span>
                  <input v-model="opt.is_active" type="checkbox" />
                </label>
              </div>
              <div class="ride-item-foot">
                <span class="ride-price">
                  ลูกค้าจ่าย ฿{{ ridePriceLabel(opt) }}/คน
                  <template v-if="opt.seats !== null && opt.seats !== ''"> · จองแล้ว {{ opt.booked_seats }}/{{ opt.seats }} ที่</template>
                  <template v-else> · จองแล้ว {{ opt.booked_seats }} ที่ (ไม่จำกัดโควตา)</template>
                </span>
                <div style="display:flex;gap:6px;">
                  <button class="btn-sm btn-primary" @click="saveRideOption(opt)" :disabled="rideSaving">
                    <span class="material-symbols-rounded">save</span> บันทึก
                  </button>
                  <button class="btn-icon btn-delete" @click="deleteRideOption(opt)" title="ลบ">
                    <span class="material-symbols-rounded">delete</span>
                  </button>
                </div>
              </div>
            </div>

            <form class="ride-add" @submit.prevent="createRideOption">
              <div class="ride-item-grid">
                <label class="ride-field ride-field-label">
                  <span>เพิ่มประเภทรถ *</span>
                  <input v-model="rideForm.label" type="text" maxlength="60" placeholder="รถตู้ VIP 9 ที่นั่ง" />
                </label>
                <label class="ride-field">
                  <span>ประเภท</span>
                  <select v-model="rideForm.transport_type">
                    <option :value="null">ไม่ระบุ</option>
                    <option value="bus">รถบัส</option>
                    <option value="van">รถตู้</option>
                    <option value="boat">เรือ</option>
                  </select>
                </label>
                <label class="ride-field">
                  <span>ส่วนต่างต่อคน (บาท)</span>
                  <input v-model.number="rideForm.price_adjustment" type="number" step="1" placeholder="0" />
                </label>
                <label class="ride-field">
                  <span>โควตาที่นั่ง</span>
                  <input v-model.number="rideForm.seats" type="number" min="0" placeholder="ไม่จำกัด" />
                </label>
                <label class="ride-field">
                  <span>รถ (ผังที่นั่ง)</span>
                  <VehicleSelect v-model="rideForm.vehicle_id" :vehicles="vehicleOptions" empty-label="ใช้รถของรอบ" size="sm" />
                </label>
                <label class="ride-field ride-field-toggle">
                  <span>ให้เลือกที่นั่ง</span>
                  <input v-model="rideForm.seat_selection" type="checkbox" />
                </label>
                <label class="ride-field ride-field-note">
                  <span>หมายเหตุ</span>
                  <input v-model="rideForm.note" type="text" maxlength="255" placeholder="ที่นั่งกว้าง มีห้องน้ำบนรถ" />
                </label>
                <div class="ride-field ride-field-toggle">
                  <span>&nbsp;</span>
                  <button class="btn-sm btn-primary" type="submit" :disabled="rideSaving || !rideForm.label">
                    <span class="material-symbols-rounded">add</span> เพิ่ม
                  </button>
                </div>
              </div>
            </form>
          </template>
        </div>
      </div>
    </div>

    <!-- Route Editor Modal — วาดเส้นทางเดินรถเองบนแผนที่ (override เส้นจาก Google) -->
    <div class="modal-overlay" v-if="showRouteEditor">
      <div class="modal-card modal-xl">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">route</span>เส้นทางเดินรถ (วาดเอง)</h2>
            <p class="modal-subtitle" v-if="routeSchedule">
              {{ routeSchedule.trip?.title }} — {{ routeSchedule.departure_date }}
            </p>
          </div>
          <div style="display:flex;gap:8px;align-items:center;">
            <button class="btn-sm btn-secondary" @click="seedRouteFromStops" title="วางจุดเริ่มต้นตามจุดรับ → ปลายทาง แล้วค่อยดัดเส้น">
              <span class="material-symbols-rounded">auto_fix_high</span> เริ่มจากจุดรับ
            </button>
            <button class="btn-sm btn-secondary" @click="undoRoutePoint" :disabled="!routePoints.length">
              <span class="material-symbols-rounded">undo</span> ย้อนกลับ
            </button>
            <button class="btn-sm btn-secondary" @click="routePoints = []; redrawRoute();" :disabled="!routePoints.length">
              <span class="material-symbols-rounded">mop</span> ล้างเส้น
            </button>
            <button class="modal-close" @click="closeRouteEditor"><span class="material-symbols-rounded">close</span></button>
          </div>
        </div>
        <div class="modal-body" style="padding:0;">
          <div class="route-editor-hint">
            <span class="material-symbols-rounded" style="font-size:16px;">touch_app</span>
            คลิกบนแผนที่เพื่อเพิ่มจุดตามลำดับ · ลากหมุดเพื่อขยับ · คลิกขวาที่หมุดเพื่อลบ —
            ถ้าไม่วาด ระบบใช้เส้นทางจาก Google อัตโนมัติ
          </div>
          <div ref="routeMapEl" class="route-editor-map"></div>
          <div class="route-editor-footer">
            <div class="route-editor-stats">
              <span><b>{{ routePoints.length }}</b> จุด</span>
              <span v-if="routeDistanceText">ระยะทางรวม <b>{{ routeDistanceText }}</b></span>
              <span v-if="routeSchedule?.custom_route?.length" class="route-badge-custom">รอบนี้ใช้เส้นวาดเองอยู่</span>
              <span v-else class="route-badge-auto">รอบนี้ใช้เส้นอัตโนมัติ (Google)</span>
            </div>
            <div style="display:flex;gap:8px;">
              <button v-if="routeSchedule?.custom_route?.length" class="btn-sm btn-danger" @click="clearSavedRoute" :disabled="routeSaving">
                <span class="material-symbols-rounded">delete</span> ลบเส้นวาดเอง (กลับไปใช้อัตโนมัติ)
              </button>
              <button class="btn-sm btn-primary" @click="saveRoute" :disabled="routeSaving || routePoints.length < 2">
                <span class="material-symbols-rounded" :class="{ 'animate-spin': routeSaving }">{{ routeSaving ? 'sync' : 'save' }}</span>
                บันทึกเส้นทาง
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="modal-overlay" v-if="showManifest">
      <div class="modal-card modal-xl">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">group</span>รายชื่อผู้โดยสาร</h2>
            <p class="modal-subtitle" v-if="manifestData">
              {{ manifestData.schedule.trip.title }} — {{ manifestData.schedule.departure_date }}
            </p>
          </div>
          <div style="display:flex;gap:8px;">
            <button v-if="manifestData?.passengers?.length" class="btn-sm btn-secondary" @click="printManifest">
              <span class="material-symbols-rounded">print</span> พิมพ์รายชื่อ
            </button>
            <button
              v-if="manifestData?.permit_form"
              class="btn-sm btn-secondary"
              :disabled="downloadingPermitForms"
              :title="`แบบฟอร์ม ${manifestData.permit_form.name} — คนละชุด กรอกข้อมูลที่มีให้แล้ว`"
              @click="downloadPermitForms"
            >
              <span class="material-symbols-rounded">{{ downloadingPermitForms ? 'hourglass_top' : 'description' }}</span> แบบฟอร์มอุทยาน (PDF)
            </button>
            <button
              v-if="manifestData?.permit_form"
              class="btn-sm btn-secondary"
              :disabled="downloadingPermitForms"
              title="ไฟล์ละคน สำหรับแนบทีละคนในระบบลงทะเบียนของอุทยาน — ชื่อไฟล์บอกว่าใครยังไม่เซ็น"
              @click="downloadPermitForms('zip')"
            >
              <span class="material-symbols-rounded">folder_zip</span> แยกไฟล์รายคน (ZIP)
            </button>
            <button class="modal-close" @click="showManifest = false"><span class="material-symbols-rounded">close</span></button>
          </div>
        </div>
        <div class="modal-body">
          <div v-if="manifestLoading" class="pickup-loading"><div class="spinner"></div></div>
          <template v-else-if="manifestData">
            <div class="manifest-summary">
              <div class="ms-item">
                <span class="ms-label">ผู้โดยสารปกติ</span>
                <span class="ms-value">{{ manifestData.regular_passengers_count }}</span>
              </div>
              <div class="ms-item ms-join">
                <span class="ms-label">ผู้โดยสารจอยทริป</span>
                <span class="ms-value">
                  {{ manifestData.join_trip_passengers_count }}<template v-if="manifestData.schedule?.join_trip_seats">/{{ manifestData.schedule.join_trip_seats }}</template>
                </span>
              </div>
              <div class="ms-item ms-total">
                <span class="ms-label">ทั้งหมด</span>
                <span class="ms-value">{{ manifestData.total_passengers }}</span>
              </div>
            </div>
            <div v-if="manifestData.permit_form?.requires_signature" class="permit-sign-summary">
              <span class="material-symbols-rounded">signature</span>
              เซ็นแบบฟอร์มอุทยานแล้ว <strong>{{ permitSignedCount }}/{{ permitSignableCount }}</strong> คน
              <span v-if="manifestData.permit_form.sign_due_days != null" class="text-muted-sm">
                · ต้องเซ็นก่อนเดินทาง {{ manifestData.permit_form.sign_due_days }} วัน (ลูกค้าได้แจ้งเตือนอัตโนมัติ)
              </span>
              <button
                v-if="Object.keys(manifestData.permit_links || {}).length"
                class="permit-copy-all"
                title="ข้อความพร้อมลิงก์ของทุกคนที่ยังไม่เซ็น — แปะในกลุ่มไลน์ของรอบได้เลย"
                @click="copyAllPermitLinks"
              >
                <span class="material-symbols-rounded">content_copy</span>
                ก๊อปลิงก์ทุกคนที่ยังไม่เซ็น ({{ Object.keys(manifestData.permit_links).length }})
              </button>
            </div>

            <div class="manifest-table-wrap">
              <table class="data-table manifest-table">
                <thead>
                  <tr>
                    <th>ชื่อ - นามสกุล</th>
                    <th>ประเภท</th>
                    <th>ที่นั่ง / จุดรับ</th>
                    <th>เบอร์โทร</th>
                    <th>การชำระเงิน</th>
                    <th style="text-align:right;">การจัดการ</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="p in manifestData.passengers" :key="p.id">
                    <td>
                      <div class="passenger-name-cell">
                        <span class="p-name">{{ p.name }}</span>
                        <span v-if="p.nickname" class="p-nickname">({{ p.nickname }})</span>
                      </div>
                      <div v-if="manifestData.permit_form?.requires_signature && !p.not_going_at" class="p-permit">
                        <template v-if="hasSignedPermit(p)">
                          <span class="permit-ok">✍️ เซ็นแบบฟอร์มแล้ว</span>
                          <button class="permit-clear" title="เซ็นผิดคน หรือต้องให้เซ็นใหม่" @click="clearPermitSignature(p)">ล้าง</button>
                        </template>
                        <template v-else>
                          <span class="permit-missing">ยังไม่เซ็นแบบฟอร์ม</span>
                          <button
                            v-if="manifestData.permit_links?.[p.id]"
                            class="permit-action"
                            title="ก๊อปข้อความพร้อมลิงก์เซ็นของคนนี้ ไปส่งทางไลน์"
                            @click="copyPermitLink(p)"
                          >ก๊อปลิงก์</button>
                          <button
                            class="permit-action"
                            :disabled="remindingRef === p.booking?.booking_ref"
                            title="ส่งแจ้งเตือนไปที่แอป/ไลน์ของคนจองใบนี้ทันที (วันละครั้งต่อใบ)"
                            @click="remindPermit(p)"
                          >แจ้งเตือน</button>
                        </template>
                      </div>
                    </td>
                    <td>
                      <span v-if="p.is_join_trip" class="status-badge badge-join-trip">จอยทริป</span>
                      <span v-else class="status-badge badge-normal">ปกติ</span>
                    </td>
                    <td>
                      <div class="p-seats-pickup">
                        <div class="p-seats">
                          <span class="material-symbols-rounded" style="font-size:14px;color:#6b7280;">chair</span>
                          <span v-if="p.is_join_trip" class="text-muted-sm">ไม่ระบุ</span>
                          <span v-else>{{ p.booking?.seats?.map(s => s.seat_id).join(', ') || '—' }}</span>
                        </div>
                        <div class="p-pickup" v-if="p.booking?.pickupPoint">
                          <span class="material-symbols-rounded" style="font-size:14px;color:var(--color-accent);">location_on</span>
                          {{ p.booking.pickupPoint.pickup_location }}
                        </div>
                        <!-- รอบที่วิ่งหลายคัน — ต้องรู้ว่าคนนี้ขึ้นคันไหน -->
                        <div class="p-pickup" v-if="p.vehicle_option_label">
                          <span class="material-symbols-rounded" style="font-size:14px;color:var(--color-accent);">directions_bus</span>
                          {{ p.vehicle_option_label }}
                        </div>
                        <!-- ทัวร์ครึ่งวัน: ภาษาไกด์ที่ใบจองนี้เลือก -->
                        <div class="p-pickup" v-if="p.guide_language">
                          <span class="material-symbols-rounded" style="font-size:14px;color:var(--color-accent);">record_voice_over</span>
                          ไกด์{{ guideLanguageLabel(p.guide_language) || p.guide_language }}
                        </div>
                      </div>
                    </td>
                    <td>{{ p.phone || p.booking?.user?.phone || '—' }}</td>
                    <td>
                      <div class="p-payment-info" v-if="p.booking">
                         <span class="status-badge" :class="`status-${p.booking.status}`">{{ statusLabels[p.booking.status] || p.booking.status }}</span>
                         <span class="p-amount">฿{{ Number(p.booking.paid_amount).toLocaleString() }} / ฿{{ Number(p.booking.total_amount).toLocaleString() }}</span>
                      </div>
                    </td>
                    <td style="text-align:right;">
                      <button class="btn-icon btn-view-details" @click="viewPassengerDetails(p)" title="ดูรายละเอียดเพิ่มเติม">
                        <span class="material-symbols-rounded">visibility</span>
                      </button>
                    </td>
                  </tr>
                  <tr v-if="!manifestData.passengers.length">
                    <td colspan="6" class="empty-state">ยังไม่มีผู้โดยสาร</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </div>
      </div>
    </div>

    <!-- Passenger Details Modal -->
    <div class="modal-overlay" v-if="selectedPassenger" style="z-index: 1001;">
      <div class="modal-card">
        <div class="modal-header">
          <h2>รายละเอียดผู้โดยสาร</h2>
          <button class="modal-close" @click="selectedPassenger = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body passenger-details-body">
          <div class="pd-section">
            <h3 class="pd-title">ข้อมูลทั่วไป</h3>
            <div class="pd-grid">
              <div class="pd-item"><span class="pd-label">ชื่อ-นามสกุล</span><span class="pd-value">{{ selectedPassenger.name }}</span></div>
              <div class="pd-item"><span class="pd-label">ชื่อเล่น</span><span class="pd-value">{{ selectedPassenger.nickname || '—' }}</span></div>
              <div class="pd-item"><span class="pd-label">เบอร์โทรศัพท์</span><span class="pd-value">{{ selectedPassenger.phone || selectedPassenger.booking?.user?.phone || '—' }}</span></div>
              <div class="pd-item"><span class="pd-label">เลขบัตรประชาชน/พาสปอร์ต</span><span class="pd-value">{{ selectedPassenger.id_card || '—' }}</span></div>
            </div>
          </div>

          <div class="pd-section">
            <h3 class="pd-title">ข้อมูลสุขภาพและอาหาร</h3>
            <div class="pd-grid">
              <div class="pd-item"><span class="pd-label">กรุ๊ปเลือด</span><span class="pd-value">{{ selectedPassenger.blood_group || '—' }}</span></div>
              <div class="pd-item"><span class="pd-label">แพ้อาหาร/แพ้ยา</span><span class="pd-value">{{ selectedPassenger.allergies || 'ไม่มี' }}</span></div>
              <div class="pd-item"><span class="pd-label">อาหารฮาลาล</span><span class="pd-value">{{ selectedPassenger.halal_food ? 'ต้องการ' : 'ไม่ต้องการ' }}</span></div>
              <div class="pd-item full"><span class="pd-label">ประวัติสุขภาพ/โรคประจำตัว</span><span class="pd-value">{{ selectedPassenger.health_notes || '—' }}</span></div>
            </div>
          </div>

          <div class="pd-section" v-if="selectedPassenger.emergency_contact">
            <h3 class="pd-title">ติดต่อฉุกเฉิน</h3>
            <div class="pd-grid">
              <div class="pd-item"><span class="pd-label">ชื่อผู้ติดต่อ</span><span class="pd-value">{{ selectedPassenger.emergency_contact }}</span></div>
              <div class="pd-item"><span class="pd-label">เบอร์ติดต่อ</span><span class="pd-value">{{ selectedPassenger.emergency_phone }}</span></div>
            </div>
          </div>

          <div class="pd-section" v-if="selectedPassenger.dive_cert_level">
            <h3 class="pd-title">ข้อมูลดำน้ำ</h3>
            <div class="pd-grid">
              <div class="pd-item"><span class="pd-label">ระดับบัตรดำน้ำ</span><span class="pd-value">{{ selectedPassenger.dive_cert_level }}</span></div>
              <div class="pd-item"><span class="pd-label">เลขบัตรดำน้ำ</span><span class="pd-value">{{ selectedPassenger.cert_number || '—' }}</span></div>
              <div class="pd-item"><span class="pd-label">น้ำหนัก (kg)</span><span class="pd-value">{{ selectedPassenger.weight || '—' }}</span></div>
            </div>
          </div>

          <div class="pd-section">
            <h3 class="pd-title">การจอง</h3>
            <div class="pd-grid">
              <div class="pd-item"><span class="pd-label">เลขที่การจอง</span><span class="pd-value">{{ selectedPassenger.booking?.booking_ref }}</span></div>
              <div class="pd-item"><span class="pd-label">ที่นั่ง</span><span class="pd-value">{{ selectedPassenger.booking?.seats?.map(s => s.seat_id).join(', ') || '—' }}</span></div>
              <div class="pd-item"><span class="pd-label">จุดรับ</span><span class="pd-value">{{ selectedPassenger.booking?.pickupPoint?.pickup_location || '—' }}</span></div>
              <div class="pd-item"><span class="pd-label">สถานะการจอง</span><span class="pd-value status-badge" :class="`status-${selectedPassenger.booking?.status}`">{{ statusLabels[selectedPassenger.booking?.status] }}</span></div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button class="btn-primary" @click="selectedPassenger = null">ปิด</button>
        </div>
      </div>
    </div>
    <div class="modal-overlay" v-if="showBatchForm">
      <div class="modal-card modal-xl">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">layers</span>สร้างหลายรอบพร้อมกัน</h2>
            <p class="modal-subtitle">กำหนดพาหนะ + จุดขึ้นรถครั้งเดียว แล้วเพิ่มวันเดินทางได้หลายรอบ</p>
          </div>
          <button class="modal-close" @click="showBatchForm = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <form @submit.prevent="submitBatchForm" class="modal-body">

          <!-- Section 1: Trip + Vehicle -->
          <div class="batch-section">
            <h3 class="section-label"><span class="material-symbols-rounded">info</span> ข้อมูลพื้นฐาน</h3>
            <div class="form-grid">
              <div class="form-group full-width">
                <label>ทริป *</label>
                <select v-model.number="batchForm.trip_id" required>
                  <option value="" disabled>เลือกทริป</option>
                  <option v-for="t in tripOptions" :key="t.id" :value="t.id">{{ t.title }}</option>
                </select>
              </div>
              <div class="form-group">
                <label>ประเภทพาหนะ *</label>
                <select v-model="batchForm.transport_type" required>
                  <option value="van">รถตู้</option>
                  <option value="boat">เรือ</option>
                  <option value="bus">รถบัส</option>
                  <option value="flight">เครื่องบิน</option>
                </select>
              </div>
              <p v-if="tripById(batchForm.trip_id)?.is_international" class="sf-callout sf-callout--warn full-width">
                <span class="material-symbols-rounded">public</span>
                <span>{{ travelCheckText(batchForm.transport_type) }}</span>
              </p>
              <div class="form-group">
                <label>ยานพาหนะ</label>
                <VehicleSelect v-model="batchForm.vehicle_id" :vehicles="vehicleOptions" empty-label="ไม่ระบุ" />
              </div>
              <div class="form-group">
                <label>จำนวนที่นั่ง / รอบ *</label>
                <input v-model.number="batchForm.total_seats" type="number" min="1" required />
              </div>
              <div class="form-group">
                <label>ราคาพิเศษ (฿)</label>
                <input v-model.number="batchForm.price_override" type="number" min="0" placeholder="ไม่ระบุใช้ราคาทริป" />
              </div>
              <div class="form-group">
                <label>ขั้นต่ำที่ยอมออก (คน)</label>
                <input v-model.number="batchForm.min_seats" type="number" min="1" :placeholder="`เว้นว่าง = ${globalMinSeatsLabel}`" />
              </div>
              <div class="form-group full-width">
                <label>เวลาออกรถจริง (ไม่บังคับ — ใช้กับทุกรอบ)</label>
                <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
                  <input v-model="batchForm.departs_time" type="time" style="max-width:140px;" />
                  <label class="daytrip-toggle" style="margin:0;" v-if="batchForm.departs_time">
                    <input type="checkbox" v-model="batchForm.departs_night_before" />
                    <span class="material-symbols-rounded icon-xs">dark_mode</span>
                    <span>รถออกคืนก่อนวันทริป</span>
                  </label>
                  <button type="button" class="btn-sm btn-secondary" v-if="batchForm.departs_time"
                    @click="batchForm.departs_time = ''; batchForm.departs_night_before = false;">ล้าง</button>
                </div>
                <p class="sf-preview sf-preview--warn" v-if="isPreDawnNightBefore(batchForm)">
                  <span class="material-symbols-rounded">warning</span>
                  <span>
                    ติ๊กคืนก่อนแล้วตั้ง {{ batchForm.departs_time }} น. = รถออก<strong>เช้ามืดของวันก่อนวันทริป</strong>
                    เร็วไปหนึ่งวันเต็ม ถ้าหมายถึงเช้ามืดของวันทริปเอง ให้เอาติ๊กออก
                  </span>
                </p>
              </div>
              <div class="form-group" v-if="batchForm.departs_time">
                <label>เวลากลับถึง (โดยประมาณ)</label>
                <input v-model="batchForm.return_time" type="time" style="max-width:140px;" />
              </div>
              <!-- ทัวร์ครึ่งวัน: หลายช่วงเวลาต่อวัน = วันละหลายรอบ (วัน × ช่วงเวลา) -->
              <div class="form-group full-width" v-if="batchForm.departs_time && !batchForm.departs_night_before">
                <label>ช่วงเวลาเพิ่มเติมในวันเดียวกัน <span class="text-muted-sm">(ทัวร์ครึ่งวัน เช่น รอบบ่าย)</span></label>
                <div v-for="(slot, i) in batchForm.extra_slots" :key="i" class="batch-slot-row">
                  <span class="batch-slot-no">ช่วงที่ {{ i + 2 }}</span>
                  <input v-model="slot.departs_time" type="time" style="max-width:140px;" aria-label="เวลาออกรถ" />
                  <span class="text-muted-sm">ถึง</span>
                  <input v-model="slot.return_time" type="time" style="max-width:140px;" aria-label="เวลากลับถึง" />
                  <button type="button" class="btn-icon" @click="batchForm.extra_slots.splice(i, 1)" title="ลบช่วงเวลานี้">
                    <span class="material-symbols-rounded">close</span>
                  </button>
                </div>
                <button type="button" class="btn-sm btn-secondary" @click="batchForm.extra_slots.push({ departs_time: '', return_time: '' })">
                  <span class="material-symbols-rounded">add</span> เพิ่มช่วงเวลา
                </button>
                <p class="text-muted-sm" style="margin-top:6px;">
                  ช่วงแรก {{ batchForm.departs_time }}{{ batchForm.return_time ? `–${batchForm.return_time}` : '' }} น.
                  <template v-if="batchSlots.length > 1"> · ทุกวันที่เลือกจะได้ {{ batchSlots.length }} รอบ ({{ batchSlots.map(s => s.departs_time).join(', ') }})</template>
                </p>
              </div>
            </div>

            <!-- Join Trip + Installment in batch -->
            <div class="batch-features-row">
              <div class="batch-feature-item">
                <label class="form-toggle-label form-toggle-label--sm">
                  <input type="checkbox" v-model="batchForm.join_trip_enabled" class="check-join-trip" />
                  <span>เปิดจอยทริป</span>
                </label>
                <div v-if="batchForm.join_trip_enabled" class="batch-feature-input">
                  <span class="input-label-inline">ราคา ฿</span>
                  <input v-model.number="batchForm.join_trip_price" type="number" min="0" placeholder="ราคา" class="input-sm-100" />
                  <span class="input-label-inline">รับ</span>
                  <input v-model.number="batchForm.join_trip_seats" type="number" min="1" max="500" placeholder="ไม่จำกัด" class="input-sm-80" />
                  <span class="input-label-inline">คน</span>
                </div>
              </div>
              <div class="batch-feature-item">
                <label class="form-toggle-label form-toggle-label--sm">
                  <input type="checkbox" v-model="batchForm.deposit_enabled" class="check-deposit" />
                  <span>เปิดจ่ายมัดจำ</span>
                </label>
                <div v-if="batchForm.deposit_enabled" class="batch-feature-input">
                  <select v-model="batchForm.deposit_type" class="select-sm">
                    <option value="amount">บาท</option>
                    <option value="percent">%</option>
                  </select>
                  <input v-if="batchForm.deposit_type === 'amount'" v-model.number="batchForm.deposit_amount" type="number" min="0" placeholder="ยอด" class="input-sm-80" />
                  <input v-else v-model.number="batchForm.deposit_percent" type="number" min="1" max="99" placeholder="%" class="input-sm-60" />
                </div>
              </div>
            </div>
          </div>

          <!-- Section 2: Dates -->
          <div class="batch-section">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;flex-wrap:wrap;gap:10px;">
              <h3 class="section-label" style="margin:0;">
                <span class="material-symbols-rounded">calendar_month</span> วันเดินทาง ({{ batchForm.dates.length }} วัน{{ batchSlots.length > 1 ? ` × ${batchSlots.length} ช่วงเวลา` : '' }})
                <span v-if="batchMonthsCovered > 1" class="batch-months-chip">{{ batchMonthsCovered }} เดือน</span>
              </h3>
              <label class="daytrip-toggle">
                <input type="checkbox" v-model="batchForm.is_day_trip" />
                <span class="material-symbols-rounded icon-xs">wb_sunny</span>
                <span>เดย์ทริป — ไป-กลับวันเดียว</span>
              </label>
            </div>

            <!-- Auto-generate helper -->
            <div class="date-gen">
              <span class="date-gen-label"><span class="material-symbols-rounded icon-xs">auto_awesome</span> สร้างอัตโนมัติ</span>
              <div class="date-gen-field">
                <span>เริ่ม</span>
                <input v-model="batchGen.start" type="date" />
              </div>
              <div class="date-gen-field">
                <span>จำนวน</span>
                <input v-model.number="batchGen.count" type="number" min="1" class="input-sm-60" />
                <span>รอบ</span>
              </div>
              <div class="date-gen-field">
                <span>ทุกๆ</span>
                <input v-model.number="batchGen.every" type="number" min="1" class="input-sm-60" />
                <span>วัน</span>
              </div>
              <div class="date-gen-field" v-if="!batchForm.is_day_trip">
                <span>ค้าง</span>
                <input v-model.number="batchGen.nights" type="number" min="0" class="input-sm-60" />
                <span>คืน</span>
              </div>
              <button type="button" class="btn-sm btn-primary" @click="generateDates">
                <span class="material-symbols-rounded">playlist_add</span> สร้างวัน
              </button>
            </div>

            <div class="date-rows">
              <div v-for="(d, i) in batchForm.dates" :key="i" class="date-row">
                <span class="date-row-num">{{ i + 1 }}</span>
                <div class="form-group" style="flex:1;margin:0;">
                  <input v-model="d.departure_date" type="date" required placeholder="วันเดินทาง" />
                </div>
                <template v-if="!batchForm.is_day_trip">
                  <span style="color:#9ca3af;font-size:13px;">→</span>
                  <div class="form-group" style="flex:1;margin:0;">
                    <input v-model="d.return_date" type="date" required placeholder="วันกลับ" />
                  </div>
                </template>
                <span v-else class="daytrip-pill"><span class="material-symbols-rounded icon-xs">wb_sunny</span> ไป-กลับวันเดียว</span>
                <span v-if="rowMonthLabel(d)" class="date-row-month">{{ rowMonthLabel(d) }}</span>
                <button type="button" class="btn-icon btn-delete" @click="removeDateRow(i)" :disabled="batchForm.dates.length <= 1">
                  <span class="material-symbols-rounded">close</span>
                </button>
              </div>
            </div>
          </div>

          <!-- Section 3: Pickup Points -->
          <div class="batch-section">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:14px;">
              <h3 class="section-label" style="margin:0;"><span class="material-symbols-rounded">location_on</span> จุดขึ้นรถแต่ละภูมิภาค</h3>
              <button type="button" class="btn-sm btn-secondary" @click="addPickupRow">
                <span class="material-symbols-rounded">add</span> เพิ่มภูมิภาค
              </button>
            </div>
            <div class="pickup-inline-list">
              <div v-for="(pt, i) in batchForm.pickups" :key="i" class="pickup-inline-row">
                <div class="pickup-inline-left">
                  <select v-model="pt.region" @change="onBatchRegionChange(pt)" style="min-width:130px;">
                    <option value="" disabled>ภูมิภาค</option>
                    <option v-for="r in REGIONS" :key="r.value" :value="r.value">{{ r.label }}</option>
                  </select>
                  <input v-model="pt.pickup_location" placeholder="จุดขึ้นรถ เช่น ปั้ม PTT เชียงใหม่" style="flex:2;" />
                  <label class="pif-time-wrap" title="เวลาขึ้นรถ">
                    <span class="material-symbols-rounded">schedule</span>
                    <input v-model="pt.pickup_time" type="time" class="pif-time" />
                  </label>
                  <input v-model="pt.notes" placeholder="หมายเหตุ (ไม่บังคับ)" style="flex:1;" />
                </div>
                <div class="pickup-inline-right">
                  <div style="display:flex;align-items:center;gap:6px;">
                    <span style="font-size:12px;color:#6b7280;">฿</span>
                    <input v-model.number="pt.price" type="number" min="0" placeholder="ราคา" style="width:90px;" />
                  </div>
                  <input v-model="pt.map_url" placeholder="Maps URL (ไม่บังคับ)" style="flex:1;" />
                  <div class="pif-image-preview" v-if="pt.image_url">
                    <img :src="pt.image_url" alt="รูปจุดรับ" />
                    <button type="button" class="pif-image-remove" @click="pt.image_url = ''" title="ลบรูป">
                      <span class="material-symbols-rounded">close</span>
                    </button>
                  </div>
                  <label class="pif-image-upload">
                    <input type="file" accept="image/*" @change="uploadPickupImage($event, pt)" hidden :disabled="pickupImageUploading" />
                    <span class="material-symbols-rounded" :class="{ 'animate-spin': pickupImageUploading }">{{ pickupImageUploading ? 'sync' : 'add_photo_alternate' }}</span>
                    {{ pt.image_url ? 'เปลี่ยนรูป' : 'รูป' }}
                  </label>
                  <button type="button" class="btn-icon btn-delete" @click="removePickupRow(i)">
                    <span class="material-symbols-rounded">close</span>
                  </button>
                </div>
              </div>
              <div v-if="!batchForm.pickups.length" class="pickup-inline-empty">
                <span class="material-symbols-rounded">wrong_location</span> ไม่มีจุดขึ้นรถ (เพิ่มได้ภายหลัง)
              </div>
            </div>
          </div>

          <!-- Section 4: แจ้งเตือนลูกค้า — ไม่มีตัวเลือก "แจ้งทีละรอบ" เพราะเปิด 20 รอบ = มือถือลูกค้าเด้ง 20 ครั้ง -->
          <div class="batch-section">
            <h3 class="section-label"><span class="material-symbols-rounded">notifications</span> แจ้งเตือนลูกค้า</h3>
            <div class="notify-choices">
              <label class="notify-choice" :class="{ 'is-active': batchForm.notify_mode === 'summary' }">
                <input type="radio" value="summary" v-model="batchForm.notify_mode" />
                <span class="notify-choice-text">
                  <strong>แจ้งครั้งเดียวรวมทุกรอบ</strong>
                  <small>ลูกค้าได้แจ้งเตือนเดียว "เปิดจองเพิ่ม {{ batchForm.dates.length }} รอบ" แทนการเด้งทีละรอบ</small>
                </span>
              </label>
              <label class="notify-choice" :class="{ 'is-active': batchForm.notify_mode === 'none' }">
                <input type="radio" value="none" v-model="batchForm.notify_mode" />
                <span class="notify-choice-text">
                  <strong>ไม่ต้องแจ้งเตือน</strong>
                  <small>เปิดรอบเงียบ ๆ ลูกค้าเห็นเองเมื่อเข้าแอป/เว็บ — คนที่กดติดตามทริปก็จะไม่ได้แจ้งเตือน</small>
                </span>
              </label>
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn-secondary" @click="showBatchForm = false">ยกเลิก</button>
            <button type="submit" class="btn-primary" :disabled="batchSubmitting">
              <span class="material-symbols-rounded" :class="{ 'animate-spin': batchSubmitting }" v-if="batchSubmitting">sync</span>
              {{ batchSubmitting ? 'กำลังสร้าง...' : `สร้าง ${batchRoundCount} รอบ` }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Copy Schedule Modal -->
    <div class="modal-overlay" v-if="showCopyScheduleModal">
      <div class="modal-card">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">file_copy</span>คัดลอกรอบเดินทาง</h2>
            <p class="modal-subtitle" v-if="copyScheduleSource">ต้นฉบับ: {{ copyScheduleSource.trip?.title }} — {{ copyScheduleSource.departure_date }}</p>
          </div>
          <button class="modal-close" @click="showCopyScheduleModal = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-grid">
            <div class="form-group full-width">
              <label>ทริปปลายทาง *</label>
              <select v-model.number="copyScheduleForm.trip_id" required>
                <option value="" disabled>เลือกทริป</option>
                <option v-for="t in tripOptions" :key="t.id" :value="t.id">{{ t.title }}</option>
              </select>
            </div>
            <div class="form-group">
              <label>วันเดินทางใหม่ *</label>
              <input v-model="copyScheduleForm.departure_date" type="date" required />
            </div>
            <div class="form-group">
              <label>วันกลับใหม่ *</label>
              <input v-model="copyScheduleForm.return_date" type="date" required />
            </div>
            <p v-if="tripById(copyScheduleForm.trip_id)?.is_international" class="sf-callout sf-callout--warn full-width">
              <span class="material-symbols-rounded">public</span>
              <span>{{ travelCheckText(copyScheduleSource?.transport_type) }}</span>
            </p>
          </div>
          <label class="checkbox-filter" style="margin-top:4px;">
            <input type="checkbox" v-model="copyScheduleForm.include_pickups" />
            <span>คัดลอกจุดรับพร้อมกัน</span>
          </label>
          <label class="checkbox-filter" style="margin-top:8px;">
            <input type="checkbox" v-model="copyScheduleForm.notify_customers" />
            <span>แจ้งเตือนลูกค้าว่าเปิดรอบใหม่</span>
          </label>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="showCopyScheduleModal = false">ยกเลิก</button>
          <button class="btn-primary" @click="doCopySchedule" :disabled="copyScheduleSubmitting || !copyScheduleForm.trip_id || !copyScheduleForm.departure_date || !copyScheduleForm.return_date">
            <span class="material-symbols-rounded" :class="{ 'animate-spin': copyScheduleSubmitting }" v-if="copyScheduleSubmitting">sync</span>
            คัดลอกรอบ
          </button>
        </div>
      </div>
    </div>

    <!-- Waitlist Modal — ใครรอที่นั่งรอบนี้อยู่บ้าง -->
    <AdminWaitlistModal ref="waitlistModal" />

    <AdminForceMajeureModal ref="forceMajeureModal" @changed="fetchData" />

    <AdminMoveBookingsModal ref="moveBookingsModal" :trip-groups="groupedByTrip" @changed="fetchData" />

    <!-- Pickup Template Manager Modal -->
    <div class="modal-overlay" v-if="showTemplateManager">
      <div class="modal-card modal-xl">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">bookmark</span>เทมเพลตจุดรับ</h2>
            <p class="modal-subtitle">จัดการชุดจุดรับที่ใช้บ่อย แก้ครั้งเดียวนำไปใช้ได้หลายรอบ</p>
          </div>
          <button class="modal-close" @click="showTemplateManager = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div style="display:flex;gap:12px;margin-bottom:16px;">
            <button class="btn-sm btn-primary" @click="startNewTemplate()">
              <span class="material-symbols-rounded">add</span> สร้างเทมเพลตใหม่
            </button>
          </div>

          <div v-if="!pickupTemplates.length" class="pickup-inline-empty">
            <span class="material-symbols-rounded">bookmark_border</span> ยังไม่มีเทมเพลต
          </div>

          <div v-for="tpl in pickupTemplates" :key="tpl.id" class="tpl-card">
            <div class="tpl-card-header">
              <div class="tpl-card-title">
                <span class="material-symbols-rounded" style="color:var(--color-accent);">bookmark</span>
                <template v-if="editingTemplate?.id === tpl.id">
                  <input v-model="editingTemplate.name" class="tpl-name-input" placeholder="ชื่อเทมเพลต" />
                </template>
                <template v-else>
                  <span>{{ tpl.name }}</span>
                  <span class="tpl-count">{{ tpl.points.length }} จุด</span>
                </template>
              </div>
              <div style="display:flex;gap:6px;">
                <button v-if="editingTemplate?.id !== tpl.id" class="btn-sm btn-secondary" @click="openApplyTemplateModal(tpl)">
                  <span class="material-symbols-rounded">rocket_launch</span> นำไปใช้
                </button>
                <button v-if="editingTemplate?.id !== tpl.id" class="btn-icon btn-edit" @click="startEditTemplate(tpl)"><span class="material-symbols-rounded">edit</span></button>
                <button v-if="editingTemplate?.id !== tpl.id" class="btn-icon btn-delete" @click="deleteTemplate(tpl.id)"><span class="material-symbols-rounded">delete</span></button>
                <template v-if="editingTemplate?.id === tpl.id">
                  <button class="btn-sm btn-secondary" @click="cancelEditTemplate">ยกเลิก</button>
                  <button class="btn-sm btn-primary" @click="saveEditTemplate">บันทึก</button>
                </template>
              </div>
            </div>
            <div class="tpl-card-body">
              <div v-if="editingTemplate?.id === tpl.id">
                <div v-for="r in REGIONS" :key="r.value" class="tpl-region-section">
                  <div class="tpl-region-label">
                    <span class="region-dot"></span>{{ r.label }}
                    <button type="button" class="btn-sm btn-secondary" style="margin-left:auto;" @click="addTplPoint(r.value)">
                      <span class="material-symbols-rounded">add</span>
                    </button>
                  </div>
                  <div v-for="(pt, pi) in editingTemplate.points.filter(p => p.region === r.value)" :key="pi" class="tpl-point-row">
                    <input v-model="pt.pickup_location" placeholder="จุดขึ้นรถ *" style="flex:2;" />
                    <label class="pif-time-wrap" title="เวลาขึ้นรถ">
                      <span class="material-symbols-rounded">schedule</span>
                      <input v-model="pt.pickup_time" type="time" class="pif-time" />
                    </label>
                    <input v-model="pt.notes" placeholder="หมายเหตุ (ไม่บังคับ)" style="flex:1;" />
                    <div style="display:flex;align-items:center;gap:4px;">
                      <span style="font-size:12px;color:#6b7280;">฿</span>
                      <input v-model.number="pt.price" type="number" min="0" placeholder="ราคา" style="width:80px;" />
                    </div>
                    <input v-model="pt.map_url" placeholder="Maps URL" style="flex:1.5;" />
                    <div class="pif-image-preview" v-if="pt.image_url">
                      <img :src="pt.image_url" alt="รูปจุดรับ" />
                      <button type="button" class="pif-image-remove" @click="pt.image_url = ''" title="ลบรูป">
                        <span class="material-symbols-rounded">close</span>
                      </button>
                    </div>
                    <label class="pif-image-upload">
                      <input type="file" accept="image/*" @change="uploadPickupImage($event, pt)" hidden :disabled="pickupImageUploading" />
                      <span class="material-symbols-rounded" :class="{ 'animate-spin': pickupImageUploading }">{{ pickupImageUploading ? 'sync' : 'add_photo_alternate' }}</span>
                      {{ pt.image_url ? 'เปลี่ยนรูป' : 'รูป' }}
                    </label>
                    <button type="button" class="pif-image-pick" @click="openImagePicker(pt)" title="เลือกจากรูปที่มีอยู่">
                      <span class="material-symbols-rounded">photo_library</span>
                    </button>
                    <button type="button" class="btn-icon btn-delete" @click="removeTplPoint(r.value, pi)"><span class="material-symbols-rounded">close</span></button>
                  </div>
                  <div v-if="!editingTemplate.points.filter(p => p.region === r.value).length" class="tpl-region-empty">ไม่มีจุดรับในภาคนี้</div>
                </div>
              </div>
              <div v-else class="tpl-points-preview">
                <div v-for="(pt, pi) in tpl.points" :key="pi" class="tpl-preview-item">
                  <img v-if="pt.image_url" :src="pt.image_url" class="pid-thumb" alt="รูปจุดรับ" />
                  <span class="region-pill">{{ REGIONS.find(r=>r.value===pt.region)?.label || pt.region }}</span>
                  <span>{{ pt.pickup_location }}</span>
                  <span style="color:#6b7280;font-size:12px;">{{ pt.notes }}</span>
                  <span style="font-weight:700;color:var(--color-text-dark);white-space:nowrap;">฿{{ Number(pt.price||0).toLocaleString() }}</span>
                </div>
                <div v-if="!tpl.points.length" style="font-size:12px;color:#9ca3af;padding:8px;">ไม่มีจุดรับในเทมเพลตนี้</div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Apply Template to Schedules Modal -->
    <div class="modal-overlay" v-if="showApplyTemplateModal">
      <div class="modal-card">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">rocket_launch</span>นำเทมเพลตไปใช้</h2>
            <p class="modal-subtitle">เทมเพลตที่เลือก: <strong>{{ applyTemplateIds.length }}</strong> เทมเพลต · {{ applyTotalPoints }} จุด</p>
          </div>
          <button class="modal-close" @click="showApplyTemplateModal = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">

          <!-- Step 1: เลือกเทมเพลต -->
          <div class="apply-section">
            <div class="apply-section-title"><span class="material-symbols-rounded">bookmark</span> เลือกเทมเพลต (เลือกได้หลายอัน)</div>
            <div class="apply-tpl-list">
              <label v-for="tpl in pickupTemplates" :key="tpl.id" class="apply-tpl-item" :class="{ selected: applyTemplateIds.includes(tpl.id) }">
                <input type="checkbox" v-model="applyTemplateIds" :value="tpl.id" style="accent-color:var(--color-accent);width:14px;height:14px;flex-shrink:0;" />
                <span class="material-symbols-rounded" style="font-size:15px;color:var(--color-accent);">bookmark</span>
                <span style="flex:1;">{{ tpl.name }}</span>
                <span class="tpl-count">{{ tpl.points.length }} จุด</span>
              </label>
            </div>
          </div>

          <!-- Step 2: mode -->
          <div class="apply-section">
            <div class="apply-section-title"><span class="material-symbols-rounded">tune</span> วิธีใช้งาน</div>
            <div class="apply-mode-wrap">
              <label class="apply-mode-option" :class="{ active: applyMode === 'append' }">
                <input type="radio" v-model="applyMode" value="append" />
                <span class="material-symbols-rounded">add_circle</span>
                <div>
                  <div style="font-weight:700;"> เพิ่มเข้าไป</div>
                  <div style="font-size:11px;color:#6b7280;">จุดรับเดิมยังคงอยู่ เพิ่มจากเทมเพลตที่เลือก</div>
                </div>
              </label>
              <label class="apply-mode-option" :class="{ active: applyMode === 'replace' }">
                <input type="radio" v-model="applyMode" value="replace" />
                <span class="material-symbols-rounded">sync</span>
                <div>
                  <div style="font-weight:700;">เขียนทับทั้งหมด</div>
                  <div style="font-size:11px;color:#ef4444;">ลบจุดรับเดิมทั้งหมดแล้วเขียนใหม่</div>
                </div>
              </label>
            </div>
          </div>

          <!-- Step 3: เลือกรอบ -->
          <div class="apply-section">
            <div class="apply-section-title"><span class="material-symbols-rounded">calendar_month</span> เลือกรอบเดินทาง</div>
            <div style="display:flex;gap:8px;margin-bottom:8px;">
              <button class="btn-sm btn-secondary" @click="applySelectAll()">เลือกทั้งหมด</button>
              <button class="btn-sm btn-secondary" @click="applySelectedScheduleIds = []">ยกเลิกทั้งหมด</button>
            </div>
            <div class="copy-target-list">
              <div v-for="group in groupedByTrip" :key="group.trip_id" style="margin-bottom:8px;">
                <div style="font-size:11px;font-weight:700;color:var(--color-text-muted);text-transform:uppercase;padding:4px 0;">{{ group.trip_title }}</div>
                <label v-for="sch in group.schedules" :key="sch.id" class="copy-target-item">
                  <input type="checkbox" v-model="applySelectedScheduleIds" :value="sch.id" />
                  <span>
                    {{ sch.departure_date }}<span v-if="sch.return_date"> → {{ sch.return_date }}</span>
                    <span v-if="sch.vehicle?.license_plate" style="margin-left:8px; color:var(--color-accent); font-weight:700;">
                      ({{ sch.vehicle.license_plate }})
                    </span>
                  </span>
                  <span class="status-badge" :class="`status-${sch.status}`" style="margin-left:auto;">{{ statusLabels[sch.status] }}</span>
                </label>
              </div>
            </div>
          </div>

        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="showApplyTemplateModal = false">ยกเลิก</button>
          <button class="btn-primary" @click="doApplyTemplate" :disabled="!applySelectedScheduleIds.length || !applyTemplateIds.length || applyTemplateSubmitting">
            <span class="material-symbols-rounded" :class="{ 'animate-spin': applyTemplateSubmitting }" v-if="applyTemplateSubmitting">sync</span>
            {{ applyMode === 'replace' ? 'เขียนทับ' : 'เพิ่มจุดรับ' }}ใน {{ applySelectedScheduleIds.length }} รอบ
          </button>
        </div>
      </div>
    </div>

    <!-- Copy Pickup Modal -->
    <div class="modal-overlay" v-if="showCopyModal">
      <div class="modal-card">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">content_copy</span>คัดลอกจุดรับไปยังรอบอื่น</h2>
            <p class="modal-subtitle">
              จาก <strong>{{ copySource?.trip?.title }} — {{ copySource?.departure_date }}</strong>
              <span v-if="copySource?.vehicle?.license_plate">({{ copySource.vehicle.license_plate }})</span>
              · {{ copySourceCount }} จุด
            </p>
          </div>
          <button class="modal-close" @click="showCopyModal = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">

          <!-- mode -->
          <div class="apply-section">
            <div class="apply-section-title"><span class="material-symbols-rounded">tune</span> วิธีใช้งาน</div>
            <div class="apply-mode-wrap">
              <label class="apply-mode-option" :class="{ active: copyMode === 'images' }">
                <input type="radio" v-model="copyMode" value="images" />
                <span class="material-symbols-rounded">image</span>
                <div>
                  <div style="font-weight:700;">เฉพาะรูป <span style="font-size:10px;color:#059669;font-weight:700;">· ปลอดภัยกับใบจอง</span></div>
                  <div style="font-size:11px;color:#6b7280;">อัปเดตเฉพาะรูปให้จุดที่ชื่อตรงกัน ไม่ลบ/ไม่เพิ่มจุด</div>
                </div>
              </label>
              <label class="apply-mode-option" :class="{ active: copyMode === 'times' }">
                <input type="radio" v-model="copyMode" value="times" />
                <span class="material-symbols-rounded">schedule</span>
                <div>
                  <div style="font-weight:700;">เฉพาะเวลาขึ้นรถ <span style="font-size:10px;color:#059669;font-weight:700;">· ปลอดภัยกับใบจอง</span></div>
                  <div style="font-size:11px;color:#6b7280;">อัปเดตเฉพาะเวลาให้จุดที่ชื่อตรงกัน ไม่ลบ/ไม่เพิ่มจุด</div>
                </div>
              </label>
              <label class="apply-mode-option" :class="{ active: copyMode === 'append' }">
                <input type="radio" v-model="copyMode" value="append" />
                <span class="material-symbols-rounded">add_circle</span>
                <div>
                  <div style="font-weight:700;">เพิ่มเข้าไป</div>
                  <div style="font-size:11px;color:#6b7280;">จุดรับเดิมยังคงอยู่ ข้ามจุดที่ซ้ำ</div>
                </div>
              </label>
              <label class="apply-mode-option" :class="{ active: copyMode === 'replace' }">
                <input type="radio" v-model="copyMode" value="replace" />
                <span class="material-symbols-rounded">sync</span>
                <div>
                  <div style="font-weight:700;">เขียนทับทั้งหมด</div>
                  <div style="font-size:11px;color:#ef4444;">ลบจุดรับเดิมทั้งหมดแล้วเขียนใหม่ (ใบจองอาจเสียจุดรับ)</div>
                </div>
              </label>
            </div>
          </div>

          <!-- target select -->
          <div class="apply-section">
            <div class="apply-section-title"><span class="material-symbols-rounded">calendar_month</span> เลือกรอบปลายทาง ({{ copySelectedIds.length }} รอบ)</div>
            <div class="search-box copy-target-search">
              <span class="material-symbols-rounded">search</span>
              <input
                v-model="copySearch"
                type="text"
                placeholder="ค้นหาชื่อทริป วันที่ หรือทะเบียนรถ..."
                aria-label="ค้นหารอบปลายทาง"
              />
              <button
                v-if="copySearch"
                type="button"
                class="copy-search-clear"
                aria-label="ล้างคำค้นหา"
                @click="copySearch = ''"
              >
                <span class="material-symbols-rounded">close</span>
              </button>
            </div>
            <div style="display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap;align-items:center;">
              <button class="btn-sm btn-secondary" @click="copySelectAll()" :disabled="!copyVisibleTargets.length">
                {{ copySearch.trim() ? `เลือกทั้งหมดที่พบ (${copyVisibleTargets.length})` : 'เลือกทั้งหมด' }}
              </button>
              <button class="btn-sm btn-secondary" @click="copySelectedIds = []">ยกเลิกทั้งหมด</button>
              <span v-if="copyHiddenSelectedCount" class="copy-hidden-note">
                เลือกไว้อีก {{ copyHiddenSelectedCount }} รอบที่ไม่ตรงกับคำค้นหา
              </span>
            </div>
            <div class="copy-target-list">
              <div v-for="group in copyTargetGroups" :key="group.trip_id" style="margin-bottom:8px;">
                <div style="font-size:11px;font-weight:700;color:var(--color-text-muted);text-transform:uppercase;padding:4px 0;">{{ group.trip_title }}</div>
                <label v-for="sch in group.schedules" :key="sch.id" class="copy-target-item">
                  <input type="checkbox" v-model="copySelectedIds" :value="sch.id" />
                  <span>
                    {{ sch.departure_date }}<span v-if="sch.return_date"> → {{ sch.return_date }}</span>
                    <span v-if="sch.vehicle?.license_plate" style="margin-left:8px; color:var(--color-accent); font-weight:700;">
                      ({{ sch.vehicle.license_plate }})
                    </span>
                  </span>
                  <span class="status-badge" :class="`status-${sch.status}`" style="margin-left:auto;">{{ statusLabels[sch.status] }}</span>
                </label>
              </div>
              <div v-if="!copyTargets.length" class="pickup-inline-empty">
                <span class="material-symbols-rounded">event_busy</span> ไม่มีรอบอื่นให้คัดลอก
              </div>
              <div v-else-if="!copyTargetGroups.length" class="pickup-inline-empty">
                <span class="material-symbols-rounded">search_off</span> ไม่พบรอบที่ตรงกับ “{{ copySearch.trim() }}”
              </div>
            </div>
          </div>

        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="showCopyModal = false">ยกเลิก</button>
          <button class="btn-primary" @click="doCopyPickups" :disabled="!copySelectedIds.length || copySubmitting">
            <span class="material-symbols-rounded" :class="{ 'animate-spin': copySubmitting }" v-if="copySubmitting">sync</span>
            {{ copyMode === 'images' ? 'ซิงค์รูป' : copyMode === 'times' ? 'คัดลอกเวลา' : copyMode === 'replace' ? 'เขียนทับ' : 'คัดลอก' }}ไป {{ copySelectedIds.length }} รอบ
          </button>
        </div>
      </div>
    </div>

    <!-- Existing Pickup Image Picker Modal -->
    <div class="modal-overlay" v-if="showImagePicker" @click.self="showImagePicker = false">
      <div class="modal-card">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:var(--color-accent);margin-right:8px;">photo_library</span>เลือกรูปที่มีอยู่</h2>
            <p class="modal-subtitle">รูปจุดรับที่เคยอัปโหลดไว้ · กดเพื่อใช้รูปนั้น</p>
          </div>
          <button class="modal-close" @click="showImagePicker = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div v-if="imagePickerLoading" class="pickup-loading"><div class="spinner"></div></div>
          <div v-else-if="!existingImages.length" class="pickup-inline-empty">
            <span class="material-symbols-rounded">image_not_supported</span> ยังไม่มีรูปที่เคยอัปโหลด
          </div>
          <div v-else class="img-picker-grid">
            <button
              v-for="(img, i) in existingImages" :key="i"
              type="button"
              class="img-picker-item"
              :class="{ active: imagePickerTarget?.image_url === img.url }"
              @click="pickExistingImage(img.url)"
            >
              <img :src="img.url" :alt="img.label" loading="lazy" />
              <span class="img-picker-label">{{ img.label }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Bulk Join Trip Modal -->
    <div class="modal-overlay" v-if="showBulkJoinTrip">
      <div class="modal-card modal-xl">
        <div class="modal-header">
          <div>
            <h2><span class="material-symbols-rounded" style="color:#059669;margin-right:8px;">group_add</span>จัดการจอยทริปแบบกลุ่ม</h2>
            <p class="modal-subtitle">เลือกรอบเดินทางที่ต้องการ แล้วเปิด/ปิดจอยทริปพร้อมกัน</p>
          </div>
          <button class="modal-close" @click="showBulkJoinTrip = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">

          <!-- Settings -->
          <div class="batch-section">
            <h3 class="section-label"><span class="material-symbols-rounded">tune</span> ตั้งค่าจอยทริป</h3>
            <div class="form-grid">
              <div class="form-group">
                <label>สถานะจอยทริป</label>
                <select v-model="bulkJoinTripForm.enabled">
                  <option :value="true">เปิดใช้งาน</option>
                  <option :value="false">ปิดใช้งาน</option>
                </select>
              </div>
              <div class="form-group" v-if="bulkJoinTripForm.enabled">
                <label>ราคาจอยทริป (฿) *</label>
                <input v-model.number="bulkJoinTripForm.price" type="number" min="0" placeholder="ราคาต่อท่าน" />
              </div>
              <div class="form-group" v-if="bulkJoinTripForm.enabled">
                <label>รับจอยได้กี่คน</label>
                <input v-model.number="bulkJoinTripForm.seats" type="number" min="1" max="500" placeholder="เว้นว่าง = ไม่จำกัด" />
              </div>
            </div>
          </div>

          <!-- Schedule Selection -->
          <div class="batch-section">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
              <h3 class="section-label" style="margin:0;"><span class="material-symbols-rounded">calendar_month</span> เลือกรอบเดินทาง ({{ bulkJoinTripSelectedIds.length }} รอบ)</h3>
              <div style="display:flex;gap:8px;">
                <button type="button" class="btn-sm btn-secondary" @click="bulkJoinTripSelectAll()">เลือกทั้งหมด</button>
                <button type="button" class="btn-sm btn-secondary" @click="bulkJoinTripSelectedIds = []">ยกเลิกทั้งหมด</button>
              </div>
            </div>
            <div class="copy-target-list" style="max-height:340px;overflow-y:auto;">
              <div v-for="group in groupedByTrip" :key="group.trip_id" style="margin-bottom:10px;">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:4px 0;">
                  <span style="font-size:11px;font-weight:700;color:var(--color-text-muted);text-transform:uppercase;">{{ group.trip_title }}</span>
                  <button type="button" style="font-size:10px;color:var(--color-accent);font-weight:700;cursor:pointer;background:none;border:none;text-decoration:underline;" @click="bulkJoinTripToggleGroup(group)">เลือกทั้งกลุ่ม</button>
                </div>
                <label v-for="sch in group.schedules" :key="sch.id" class="copy-target-item">
                  <input type="checkbox" v-model="bulkJoinTripSelectedIds" :value="sch.id" />
                  <span style="flex:1;">
                    {{ sch.departure_date }}<span v-if="sch.return_date"> → {{ sch.return_date }}</span>
                    <span v-if="sch.vehicle?.license_plate" style="margin-left:8px; color:var(--color-accent); font-weight:700;">({{ sch.vehicle.license_plate }})</span>
                  </span>
                  <span v-if="sch.join_trip_enabled" style="font-size:10px;font-weight:700;color:#059669;background:#ecfdf5;border:1px solid #a7f3d0;padding:2px 8px;border-radius:8px;">จอยทริป ฿{{ Number(sch.join_trip_price || 0).toLocaleString() }} · {{ joinTripSeatLabel(sch) }}</span>
                  <span v-else style="font-size:10px;color:#9ca3af;">—</span>
                </label>
              </div>
            </div>
          </div>

        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="showBulkJoinTrip = false">ยกเลิก</button>
          <button class="btn-primary" @click="doBulkJoinTrip" :disabled="!bulkJoinTripSelectedIds.length || bulkJoinTripSubmitting">
            <span class="material-symbols-rounded" :class="{ 'animate-spin': bulkJoinTripSubmitting }" v-if="bulkJoinTripSubmitting">sync</span>
            {{ bulkJoinTripForm.enabled ? 'เปิดจอยทริป' : 'ปิดจอยทริป' }}ใน {{ bulkJoinTripSelectedIds.length }} รอบ
          </button>
        </div>
      </div>
    </div>

    <!-- Delete Confirm -->
    <div class="modal-overlay" v-if="showDeleteConfirm">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h2>ยืนยันการลบ</h2>
          <button class="modal-close" @click="showDeleteConfirm = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <p class="confirm-text">คุณต้องการลบรอบเดินทางนี้ใช่หรือไม่?</p>
          <p class="confirm-warning"><span class="material-symbols-rounded">warning</span> การดำเนินการนี้ไม่สามารถย้อนกลับได้</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="showDeleteConfirm = false">ยกเลิก</button>
          <button class="btn-danger" @click="doDelete" :disabled="submitting">ลบรอบ</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import AdminForceMajeureModal from '../../components/admin/AdminForceMajeureModal.vue';
import AdminMoveBookingsModal from '../../components/admin/AdminMoveBookingsModal.vue';
import AdminWaitlistModal from '../../components/admin/AdminWaitlistModal.vue';
import { ref, reactive, computed, onMounted, onUnmounted, nextTick, watch } from 'vue';
import { addBaseTiles } from '../../lib/mapTiles';
import { useRoute } from 'vue-router';
import { useAdminStore } from '../../stores/admin';
import api from '../../lib/axios';
import VehicleSelect from '../../components/VehicleSelect.vue';
import AdminCompensationModal from '../../components/AdminCompensationModal.vue';
import AdminScheduleOptionsModal from '../../components/AdminScheduleOptionsModal.vue';
import AdminScheduleCrewModal from '../../components/AdminScheduleCrewModal.vue';
import AdminWaterPlanEditor, { cloneWaterPlan, buildWaterPlanPayload } from '../../components/AdminWaterPlanEditor.vue';
import AdminLodgingPlanEditor, { cloneLodgingPlan, buildLodgingPlanPayload } from '../../components/AdminLodgingPlanEditor.vue';
import { useToast } from '../../lib/toast';
import { guideLanguageLabel } from '../../lib/tripDuration';
import { TRANSIT_LINES, MAX_TRANSIT_STATIONS, transitLine, emptyTransitRow, buildTransitPayload } from '../../lib/transitLines';
import { apiErrorMessage } from '../../lib/apiError';
import { airportOf, airportOptions, clockLabel, timezoneOptions } from '../../lib/airports';
const toast = useToast();
const route = useRoute();

const REGIONS = [
  { value: 'bangkok',   label: 'กรุงเทพมหานคร' },
  { value: 'north',     label: 'ภาคเหนือ' },
  { value: 'northeast', label: 'ภาคอีสาน' },
  { value: 'central',   label: 'ภาคกลาง' },
  { value: 'east',      label: 'ภาคตะวันออก' },
  { value: 'west',      label: 'ภาคตะวันตก' },
  { value: 'south',     label: 'ภาคใต้' },
];

const admin = useAdminStore();
const filters = reactive({ search: '', status: '', upcoming: false });

// Group all schedules by trip, sorted by departure_date
const groupedByTrip = computed(() => {
  const all = admin.schedules.data || [];
  const map = new Map();
  for (const sch of all) {
    const tid = sch.trip_id;
    if (!map.has(tid)) {
      map.set(tid, {
        trip_id: tid,
        trip_title: sch.trip?.title || 'N/A',
        trip_image: sch.trip?.thumbnail_image || sch.trip?.cover_image || null,
        schedules: [],
        nextDate: null,
        openCount: 0,
        fullCount: 0,
      });
    }
    map.get(tid).schedules.push(sch);
  }
  const today = new Date().toISOString().split('T')[0];
  const groups = [];
  for (const g of map.values()) {
    g.schedules.sort((a, b) => a.departure_date > b.departure_date ? 1 : -1);
    const next = g.schedules.find(s => s.departure_date >= today && s.status === 'open');
    g.nextDate = next?.departure_date || null;
    g.openCount = g.schedules.filter(s => s.status === 'open').length;
    g.fullCount = g.schedules.filter(s => s.status === 'full').length;
    groups.push(g);
  }
  groups.sort((a, b) => (a.nextDate || '9999') > (b.nextDate || '9999') ? 1 : -1);
  return groups;
});

// คลิกการ์ดทริปเพื่อเปิด modal ดูรอบเดินทางทั้งหมดของทริปนั้น
// เก็บเป็น trip_id แล้ว derive group จาก groupedByTrip เพื่อให้ข้อมูลใน modal
// อัปเดตตามอัตโนมัติเมื่อมีการเพิ่ม/แก้ไข/ลบรอบ
const activeTripId = ref(null);
const activeGroup = computed(() =>
  groupedByTrip.value.find(g => g.trip_id === activeTripId.value) || null
);
const openTripSchedules = (group) => { activeTripId.value = group.trip_id; showPastSchedules.value = false; };
const closeSchedulesModal = () => { activeTripId.value = null; showPastSchedules.value = false; };

// ─── Month grouping & day-trip helpers ─────────────────────
const MONTH_TH = ['มกราคม','กุมภาพันธ์','มีนาคม','เมษายน','พฤษภาคม','มิถุนายน','กรกฎาคม','สิงหาคม','กันยายน','ตุลาคม','พฤศจิกายน','ธันวาคม'];
const monthKeyOf = (dateStr) => (dateStr ? String(dateStr).slice(0, 7) : '');
const monthLabelOf = (dateStr) => {
  if (!dateStr) return '';
  const [y, m] = String(dateStr).split('-');
  return `${MONTH_TH[parseInt(m, 10) - 1]} ${parseInt(y, 10) + 543}`;
};
// Group a trip's schedules into [{ key, label, schedules }] ordered by month
const groupSchedulesByMonth = (schedules) => {
  const map = new Map();
  for (const sch of schedules) {
    const k = monthKeyOf(sch.departure_date);
    if (!map.has(k)) map.set(k, { key: k, label: monthLabelOf(sch.departure_date), schedules: [] });
    map.get(k).schedules.push(sch);
  }
  return [...map.values()].sort((a, b) => (a.key > b.key ? 1 : -1));
};
const isDayTrip = (sch) => !!sch.departure_date && sch.departure_date === sch.return_date;

// วันนี้ตามเวลาไทย (YYYY-MM-DD) — ใช้เทียบว่ารอบไหนผ่านไปแล้ว
const todayKey = computed(() => {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Bangkok', year: 'numeric', month: '2-digit', day: '2-digit',
  }).format(new Date());
  return parts;
});
const isPastSchedule = (sch) => !!sch.departure_date && sch.departure_date < todayKey.value;
const isTodaySchedule = (sch) => !!sch.departure_date && sch.departure_date === todayKey.value;
const isPastMonth = (m) => !!m.key && m.key < todayKey.value.slice(0, 7);

// รอบที่ผ่านไปแล้วซ่อนไว้ก่อน — แอดมินเปิดหน้านี้เพื่อจัดการรอบข้างหน้าเกือบทุกครั้ง
// ทริปที่วิ่งมาทั้งปีจะดันรอบที่ยังขายอยู่ตกไปท้ายตาราง (ยังกดดูย้อนหลังได้จากปุ่ม)
const showPastSchedules = ref(false);
const pastScheduleCount = computed(
  () => (activeGroup.value?.schedules || []).filter(isPastSchedule).length,
);
const visibleSchedules = computed(() => {
  const list = activeGroup.value?.schedules || [];

  return showPastSchedules.value ? list : list.filter((sch) => !isPastSchedule(sch));
});
const showForm = ref(false);
const showDeleteConfirm = ref(false);
const editing = ref(null);
const deleting = ref(null);
const submitting = ref(false);
const tripOptions = ref([]);
const vehicleOptions = ref([]);

// ช่องขั้นต่ำต่อรอบที่เว้นว่าง = ใช้ค่ากลางที่หน้าตั้งค่าระบบ
const globalMinSeatsLabel = 'ค่ากลางในตั้งค่าระบบ';

const form = reactive({
  trip_id: '', departure_date: '', return_date: '', is_day_trip: false,
  departs_time: '', departs_night_before: false, return_time: '', min_seats: null,
  total_seats: 10, transport_type: 'van', vehicle_id: null,
  price_override: null, status: 'open', notify_customers: true,
  deposit_enabled: false, deposit_type: 'amount', deposit_amount: null, deposit_percent: null,
  join_trip_enabled: false, join_trip_price: null, join_trip_seats: null,
  is_charter: false,
  flash_sale_enabled: false, flash_sale_price: null, flash_sale_starts_at_local: '', flash_sale_ends_at_local: '',
  // แผนการบิน (เฉพาะรอบ transport_type = flight)
  meeting_point: '', meeting_map_url: '', meeting_time: '', baggage_allowance: '', flights: [],
  // น้ำดื่มเฉพาะรอบ — null = ใช้ของทริป
  water_plan: null,
  // ที่พักเฉพาะรอบ — null = ใช้ของทริป
  lodging_plan: null,
});

// datetime-local (local time) → เก็บ/แสดงเทียบกับ ISO (UTC) ที่ backend ส่งมา
const toLocalInput = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const flashEndLabel = (iso) => {
  if (!iso) return '';
  const d = new Date(iso);
  const pad = (n) => String(n).padStart(2, '0');
  return `${pad(d.getDate())}/${pad(d.getMonth() + 1)} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

// ─── เวลาออกรถจริง (departs_at) ─────────────────────────────
// รถอาจออกคืนก่อนวันทริป เช่น ทริปเสาร์ที่ 13 แต่รถออกศุกร์ที่ 12 เวลา 23:30

// จำนวนคืนตามวันไป–กลับในฟอร์ม — ใช้เตือนเมื่อกรอกที่พักไม่ครบคืน
const formNights = computed(() => {
  if (form.is_day_trip || !form.departure_date || !form.return_date) return 0;
  const days = Math.round((new Date(`${form.return_date}T00:00:00`) - new Date(`${form.departure_date}T00:00:00`)) / 86400000);
  return Math.max(0, days || 0);
});

const shiftDateStr = (dateStr, days) => {
  const d = new Date(`${dateStr}T00:00:00`);
  d.setDate(d.getDate() + days);
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${d.getFullYear()}-${m}-${day}`;
};

// ติ๊ก "คืนก่อน" กับเวลาเที่ยงคืนถึงตีห้า — "ตี 4 คืนวันศุกร์" ในภาษาพูดคือเช้าวันเสาร์
// แต่ระบบเก็บเป็นตี 4 ของวันศุกร์ ลูกค้าจะมาก่อนหนึ่งวันเต็ม เตือนให้ทวนก่อนบันทึก
const isPreDawnNightBefore = (f) =>
  !!f?.departs_night_before && !!f?.departs_time && f.departs_time < '06:00';

const buildDepartsAt = (departureDate, time, nightBefore) => {
  if (!time || !departureDate) return null;
  const date = nightBefore ? shiftDateStr(departureDate, -1) : departureDate;
  return `${date} ${time}:00`;
};

// ─── แผนการบิน ───────────────────────────────────────────────
// เวลาในขาบินเก็บเป็น wall-clock ("2026-09-05 00:30:00") ไม่ใช่ ISO/UTC —
// ช่อง datetime-local ต้องการรูป "2026-09-05T00:30" จึงแปลงตรง ๆ ด้วยการตัดสตริง
// ห้ามผ่าน new Date() เพราะจะเลื่อนเวลาตาม timezone ของเบราว์เซอร์
const flightsFromPlan = (plan) => {
  const legs = [...(plan?.legs?.outbound || []), ...(plan?.legs?.return || [])];
  return legs.map((leg) => ({
    // id ผูกสถานะที่แจ้งสด (ดีเลย์/เกต) ไว้กับขานี้ ต้องส่งกลับไปเสมอ
    id: leg.id || null,
    direction: leg.direction || 'outbound',
    airline: leg.airline || '',
    flight_no: leg.flight_no || '',
    from: leg.from || '',
    to: leg.to || '',
    depart_at_local: (leg.depart_at || '').slice(0, 16).replace(' ', 'T'),
    arrive_at_local: (leg.arrive_at || '').slice(0, 16).replace(' ', 'T'),
    // สนามบินในทะเบียนรู้เขตเวลาเองอยู่แล้ว เก็บเฉพาะที่ต้องเลือกมือ
    from_timezone: airportOf(leg.from) ? '' : leg.from_timezone || '',
    to_timezone: airportOf(leg.to) ? '' : leg.to_timezone || '',
    terminal: leg.terminal || '',
    checkin_counter: leg.checkin_counter || '',
    note: leg.note || '',
  }));
};

const addFlightLeg = () => {
  form.flights.push({
    direction: form.flights.some((l) => l.direction === 'outbound') ? 'return' : 'outbound',
    airline: '', flight_no: '', from: '', to: '',
    depart_at_local: '', arrive_at_local: '', note: '', id: null,
    from_timezone: '', to_timezone: '', terminal: '', checkin_counter: '',
  });
};

const removeFlightLeg = (i) => form.flights.splice(i, 1);

const departsTimeLabel = (sch) => {
  if (!sch.departs_at) return '';
  const time = sch.departs_at.slice(11, 16);
  const nightBefore = sch.departs_at.slice(0, 10) < sch.departure_date;
  // ทัวร์ครึ่งวันมีเวลากลับ — แสดงเป็นช่วง "08:00–13:30" ให้แยกรอบเช้า/บ่ายออก
  const range = sch.return_time ? `${time}–${String(sch.return_time).slice(0, 5)}` : time;
  return `ออกรถ ${range} น.${nightBefore ? ' (คืนก่อนวันทริป)' : ''}`;
};

// ── ช่วงเวลาของรอบ (เช้า/บ่าย/เย็น) ─────────────────────────────
// ขึ้นป้ายเฉพาะวันที่ทริปเดียวกันมีรอบหลายช่วงเวลา (ทัวร์ครึ่งวันเปิดเช้า+บ่าย)
// วันที่มีรอบเดียวหรือหลายคันเวลาเดียวกัน (ขบวนรถ) ไม่ต้องมีป้าย
const slotKeyOf = (sch) => {
  if (!sch?.departs_at || sch.departs_at.slice(0, 10) !== sch.departure_date) return null;
  const hour = Number(sch.departs_at.slice(11, 13));
  if (hour < 12) return 'morning';
  if (hour < 17) return 'afternoon';
  return 'evening';
};
const SLOT_LABELS = { morning: 'รอบเช้า', afternoon: 'รอบบ่าย', evening: 'รอบเย็น' };
const slotsPerDay = computed(() => {
  const map = new Map();
  for (const sch of admin.schedules.data || []) {
    if (sch.status === 'cancelled') continue;
    const key = slotKeyOf(sch);
    if (!key) continue;
    const day = `${sch.trip_id}|${sch.departure_date}`;
    if (!map.has(day)) map.set(day, new Set());
    map.get(day).add(key);
  }
  return map;
});
const slotLabelFor = (sch) => {
  const key = slotKeyOf(sch);
  if (!key) return '';
  return (slotsPerDay.value.get(`${sch.trip_id}|${sch.departure_date}`)?.size || 0) > 1 ? SLOT_LABELS[key] : '';
};

const statusLabels = {
  open: 'เปิด', closed: 'ปิด', full: 'เต็ม', cancelled: 'ยกเลิก',
  pending: 'รอยืนยัน', confirmed: 'ยืนยันแล้ว', refunded: 'คืนเงินแล้ว'
};

const transportLabels = { van: 'รถตู้', boat: 'เรือ', bus: 'รถบัส', flight: 'เครื่องบิน' };

function transportIcon(type) {
  if (type === 'van') return 'airport_shuttle';
  if (type === 'bus') return 'directions_bus';
  if (type === 'flight') return 'flight';
  return 'directions_boat';
}

let debounceTimer = null;
const debouncedFetch = () => {
  clearTimeout(debounceTimer);
  debounceTimer = setTimeout(() => fetchData(), 300);
};

const fetchData = () => {
  const params = { per_page: 500 };
  if (filters.search) params.search = filters.search;
  if (filters.status) params.status = filters.status;
  if (filters.upcoming) params.upcoming = 1;
  // เปิดหน้ามาให้ทุกหัวข้อ "ปิด" ไว้ก่อน แล้วค่อยกดเปิดเฉพาะที่ต้องการ
  // คืน promise ไว้ให้จุดที่ต้องรอข้อมูลก่อนทำงานต่อ (เช่น deep link ?trip=)
  return admin.fetchSchedules(params);
};

// ขอมาให้ครบทุกคัน — backend แบ่งหน้าเสมอ และเรียงตามชื่อ รถที่เพิ่งเพิ่มเข้ามา
// จึงไปตกอยู่หน้าหลังแล้วหายไปจากช่อง “ยานพาหนะ” เฉย ๆ ทั้งที่บันทึกสำเร็จแล้ว
// (หน้าจัดการยานพาหนะเจอบั๊กเดียวกันนี้มาก่อน จึงขอ per_page สูงเหมือนกัน)
// และแยกผลสองคำขอออกจากกัน ไม่ให้ฝั่งหนึ่งพังแล้วอีกฝั่งว่างตามไปแบบเงียบ ๆ
const loadOptions = async () => {
  const [tripsRes, vehiclesRes] = await Promise.allSettled([
    api.get('/admin/trips', { params: { per_page: 500 } }),
    api.get('/admin/vehicles', { params: { per_page: 500 } }),
  ]);
  if (tripsRes.status === 'fulfilled') tripOptions.value = tripsRes.value.data.data || [];
  else console.error('Failed to fetch trips:', tripsRes.reason);
  if (vehiclesRes.status === 'fulfilled') vehicleOptions.value = vehiclesRes.value.data.data || [];
  else console.error('Failed to fetch vehicles:', vehiclesRes.reason);
};

// รถที่รอบนี้ผูกไว้ต้องอยู่ในตัวเลือกเสมอ ถ้ามันหลุดรายการ (เช่นถูกลบทิ้งไปแล้ว)
// ช่องจะว่างและกดบันทึกครั้งเดียวรถก็หลุดจากรอบไปโดยไม่ได้ตั้งใจ
const vehicleSelectOptions = computed(() => {
  const current = editing.value?.vehicle;
  if (!current?.id || vehicleOptions.value.some((v) => v.id === current.id)) return vehicleOptions.value;
  return [...vehicleOptions.value, current].sort((a, b) => (a.name || '').localeCompare(b.name || '', 'th'));
});

// ─── ฟอร์มรอบ: ตัวช่วยแสดงผล ──────────────────────────────
const transportTypeOptions = [
  { value: 'van', label: 'รถตู้', icon: 'airport_shuttle' },
  { value: 'bus', label: 'รถบัส', icon: 'directions_bus' },
  { value: 'boat', label: 'เรือ', icon: 'directions_boat' },
  { value: 'flight', label: 'เครื่องบิน', icon: 'flight' },
];

// ทริปครึ่งวัน/เดย์ทริป (1 วัน หรือมีระยะเวลาเป็นชั่วโมง) — เลือกทริปแล้วตั้งเป็น
// "เดย์ทริป" ให้เลย ไม่ต้องกดเองทุกครั้ง (ยังเปลี่ยนกลับเองได้)
const tripById = (id) => tripOptions.value.find((t) => Number(t.id) === Number(id)) || null;
const isSameDayTrip = (trip) => !!trip && (
  Number(trip.duration_days) === 1 || trip.duration_hours_min != null || trip.duration_hours_max != null
);
const isHotelPickupTrip = (trip) => trip?.pickup_mode === 'hotel';

// ป้าย "เดินทางโดยรถ/เครื่องบิน" ของทริปต่างประเทศสรุปจากพาหนะของรอบ และฟอร์มตั้งต้นที่รถตู้
// ลืมเปลี่ยน = ทริปที่ต้องบินขึ้นว่านั่งรถไป
const TRAVEL_WORDS = { van: 'เดินทางโดยรถ', bus: 'เดินทางโดยรถ', boat: 'เดินทางโดยเรือ', flight: 'เดินทางโดยเครื่องบิน' };
const travelCheckText = (type) =>
  `ทริปต่างประเทศ — ตรวจประเภทพาหนะให้ตรงกับรอบจริง ตอนนี้ลูกค้าจะเห็นรอบนี้เป็น "${TRAVEL_WORDS[type] || 'ไม่ระบุ'}"`;

const formTripTitle = computed(() => tripOptions.value.find((t) => t.id === form.trip_id)?.title || '');

// "2026-10-12" → "ส. 12 ต.ค. 69" — ประกอบวันที่จากสตริงตรง ๆ ไม่ขึ้นกับ timezone ของเบราว์เซอร์
const formDateLabel = (dateStr) => {
  if (!dateStr) return '';
  const [y, m, d] = dateStr.split('-').map(Number);
  return new Date(y, m - 1, d).toLocaleDateString('th-TH', {
    weekday: 'short', day: 'numeric', month: 'short', year: '2-digit',
  });
};

const formDurationLabel = computed(() => {
  if (form.is_day_trip || !form.departure_date || !form.return_date) return '';
  const nights = Math.round((new Date(`${form.return_date}T00:00:00`) - new Date(`${form.departure_date}T00:00:00`)) / 86400000);
  if (nights < 0) return 'วันกลับก่อนวันไป';
  return nights === 0 ? 'ไป-กลับวันเดียว' : `${nights + 1} วัน ${nights} คืน`;
});

// สร้างรอบใหม่ หรือเปลี่ยนรอบที่ปิดอยู่ให้กลับมาเปิดจอง = ลูกค้าได้แจ้งเตือน "เปิดรอบใหม่"
const showsNewRoundNotice = computed(() =>
  form.status === 'open' && (!editing.value || editing.value.status !== 'open'));

const openForm = (item = null) => {
  // ดึงรายการทริป/รถใหม่ทุกครั้งที่เปิดฟอร์ม — เดิมโหลดครั้งเดียวตอนเปิดหน้า รถที่เพิ่ม
  // ระหว่างที่หน้านี้ค้างอยู่ (หรือเพิ่มจากอีกแท็บ) จึงไม่ขึ้นจนกว่าจะรีเฟรชหน้า
  loadOptions();
  // item can be a full schedule (edit) or { trip_id } (new schedule for trip)
  editing.value = item?.departure_date ? item : null;
  if (item?.departure_date) {
    Object.assign(form, {
      trip_id: item.trip_id,
      departure_date: item.departure_date,
      return_date: item.return_date,
      is_day_trip: item.departure_date === item.return_date,
      departs_time: item.departs_at ? item.departs_at.slice(11, 16) : '',
      departs_night_before: !!item.departs_at && item.departs_at.slice(0, 10) < item.departure_date,
      return_time: item.return_time || '',
      min_seats: item.min_seats ?? null,
      total_seats: item.total_seats,
      transport_type: item.transport_type,
      vehicle_id: item.vehicle?.id || null,
      price_override: item.price || null,
      status: item.status,
      notify_customers: true,
      deposit_enabled: !!item.deposit_enabled,
      deposit_type: item.deposit_type || 'amount',
      deposit_amount: item.deposit_amount ? Number(item.deposit_amount) : null,
      deposit_percent: item.deposit_percent || null,
      join_trip_enabled: !!item.join_trip_enabled,
      join_trip_price: item.join_trip_price || null,
      join_trip_seats: item.join_trip_seats ?? null,
      is_charter: !!item.is_charter,
      flash_sale_enabled: !!item.flash_sale,
      flash_sale_price: item.flash_sale?.price || null,
      flash_sale_starts_at_local: toLocalInput(item.flash_sale?.starts_at),
      flash_sale_ends_at_local: toLocalInput(item.flash_sale?.ends_at),
      meeting_point: item.flight_plan?.meeting_point || '',
      meeting_map_url: item.flight_plan?.meeting_map_url || '',
      meeting_time: item.flight_plan?.meeting_time || '',
      baggage_allowance: item.flight_plan?.baggage_allowance || '',
      flights: flightsFromPlan(item.flight_plan),
      water_plan: cloneWaterPlan(item.water_plan),
      lodging_plan: cloneLodgingPlan(item.lodging_plan),
    });
  } else {
    Object.assign(form, {
      trip_id: item?.trip_id || '',
      departure_date: '', return_date: '', is_day_trip: false,
      departs_time: '', departs_night_before: false, return_time: '', min_seats: null,
      total_seats: 10, transport_type: 'van', vehicle_id: null,
      price_override: null, status: 'open', notify_customers: true,
      deposit_enabled: false, deposit_type: 'amount', deposit_amount: null, deposit_percent: null,
      join_trip_enabled: false, join_trip_price: null, join_trip_seats: null,
      is_charter: false,
      flash_sale_enabled: false, flash_sale_price: null, flash_sale_starts_at_local: '', flash_sale_ends_at_local: '',
      meeting_point: '', meeting_map_url: '', meeting_time: '', baggage_allowance: '', flights: [],
      water_plan: null,
      lodging_plan: null,
    });
  }
  showForm.value = true;
};

const submitForm = async () => {
  submitting.value = true;
  try {
    const data = { ...form };
    if (data.is_day_trip) data.return_date = data.departure_date;
    delete data.is_day_trip;
    data.departs_at = buildDepartsAt(data.departure_date, data.departs_time, data.departs_night_before);
    delete data.departs_time;
    delete data.departs_night_before;
    // ไม่มีเวลาออก = ไม่มีช่วงเวลา; ช่องที่ล้างแล้วเป็น '' ต้องส่ง null
    data.return_time = data.departs_at && data.return_time ? data.return_time : null;
    data.min_seats = Number(data.min_seats) > 0 ? Number(data.min_seats) : null;
    if (!data.price_override) data.price_override = null;
    data.water_plan = buildWaterPlanPayload(data.water_plan);
    data.lodging_plan = buildLodgingPlanPayload(data.lodging_plan);
    if (!data.deposit_enabled) {
      data.deposit_type = null;
      data.deposit_amount = null;
      data.deposit_percent = null;
    } else if (data.deposit_type === 'amount') {
      data.deposit_percent = null;
    } else if (data.deposit_type === 'percent') {
      data.deposit_amount = null;
    }
    // จอยทริป: ปิดแล้วต้องล้างราคา/โควตาทิ้ง ไม่งั้นค่าเก่าค้างอยู่ในรอบ
    // ช่องโควตาที่เว้นว่างไว้ = ไม่จำกัด จึงส่ง null ไม่ใช่ ''
    if (!data.join_trip_enabled) {
      data.join_trip_price = null;
      data.join_trip_seats = null;
    } else if (!data.join_trip_seats) {
      data.join_trip_seats = null;
    }
    // Flash sale: send start/end times as UTC ISO; clear all when turned off.
    if (data.flash_sale_enabled) {
      data.flash_sale_starts_at = data.flash_sale_starts_at_local
        ? new Date(data.flash_sale_starts_at_local).toISOString()
        : null;
      data.flash_sale_ends_at = data.flash_sale_ends_at_local
        ? new Date(data.flash_sale_ends_at_local).toISOString()
        : null;
    } else {
      data.flash_sale_price = null;
      data.flash_sale_starts_at = null;
      data.flash_sale_ends_at = null;
    }
    delete data.flash_sale_starts_at_local;
    delete data.flash_sale_ends_at_local;
    // แผนการบิน: ส่งเฉพาะรอบที่บินไป รอบอื่นล้างทิ้งเพื่อไม่ให้ข้อมูลเก่าค้างอยู่
    // เมื่อแอดมินเปลี่ยนพาหนะจากเครื่องบินเป็นรถตู้
    if (data.transport_type === 'flight') {
      data.meeting_point = data.meeting_point || null;
      data.meeting_map_url = data.meeting_map_url || null;
      data.meeting_time = data.meeting_time || null;
      data.baggage_allowance = data.baggage_allowance || null;
      data.flights = (data.flights || [])
        .filter((leg) => leg.flight_no || leg.airline || leg.from || leg.to)
        .map((leg) => ({
          id: leg.id || null,
          direction: leg.direction || 'outbound',
          airline: leg.airline || null,
          flight_no: leg.flight_no || null,
          from: leg.from || null,
          to: leg.to || null,
          // เวลาที่แอดมินกรอกคือเวลาที่ลูกค้าต้องเห็น ส่งเป็น wall-clock ตรง ๆ
          // ไม่ผ่าน toISOString() ที่จะเลื่อนเวลาไปตาม timezone ของเบราว์เซอร์
          depart_at: leg.depart_at_local ? `${leg.depart_at_local.replace('T', ' ')}:00` : null,
          arrive_at: leg.arrive_at_local ? `${leg.arrive_at_local.replace('T', ' ')}:00` : null,
          from_timezone: airportOf(leg.from) ? null : leg.from_timezone || null,
          to_timezone: airportOf(leg.to) ? null : leg.to_timezone || null,
          terminal: leg.terminal || null,
          checkin_counter: leg.checkin_counter || null,
          note: leg.note || null,
        }));
    } else {
      data.meeting_point = null;
      data.meeting_map_url = null;
      data.meeting_time = null;
      data.baggage_allowance = null;
      data.flights = null;
    }
    if (editing.value) {
      await admin.updateSchedule(editing.value.id, data);
    } else {
      await admin.createSchedule(data);
    }
    showForm.value = false;
    fetchData();
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  } finally {
    submitting.value = false;
  }
};

const confirmDelete = (item) => { deleting.value = item; showDeleteConfirm.value = true; };

// ─── Batch Create ──────────────────────────────────────────
const showBatchForm = ref(false);
const batchSubmitting = ref(false);

const batchForm = reactive({
  trip_id: '',
  transport_type: 'van',
  vehicle_id: null,
  total_seats: 10,
  price_override: null,
  is_day_trip: false,
  departs_time: '',
  departs_night_before: false,
  return_time: '',
  extra_slots: [],
  min_seats: null,
  dates: [{ departure_date: '', return_date: '' }],
  pickups: [],
  join_trip_enabled: false,
  join_trip_price: null,
  join_trip_seats: null,
  deposit_enabled: false,
  deposit_type: 'amount',
  deposit_amount: null,
  deposit_percent: null,
  notify_mode: 'summary',
});

// ─── Move Bookings — components/admin/AdminMoveBookingsModal.vue ───
const moveBookingsModal = ref(null);
const openMoveBookingsModal = (sch) => moveBookingsModal.value?.open(sch);

const openBatchForm = (presetTripId = '') => {
  loadOptions();
  Object.assign(batchForm, {
    trip_id: presetTripId || '',
    transport_type: 'van',
    vehicle_id: null,
    total_seats: 10,
    price_override: null,
    is_day_trip: false,
    departs_time: '',
    departs_night_before: false,
    return_time: '',
    extra_slots: [],
    min_seats: null,
    dates: [{ departure_date: '', return_date: '' }],
    pickups: [],
    join_trip_enabled: false,
    join_trip_price: null,
    join_trip_seats: null,
    deposit_enabled: false,
    deposit_type: 'amount',
    deposit_amount: null,
    deposit_percent: null,
    notify_mode: 'summary',
  });
  showBatchForm.value = true;
};

const openBatchFormForTrip = (tripId) => openBatchForm(tripId);

const deleteTripGroup = async (group) => {
  const count = group.schedules.length;
  if (!confirm(`ลบรอบเดินทางทั้งหมด ${count} รอบ ของ "${group.trip_title}" ใช่หรือไม่?\n\nการดำเนินการนี้ไม่สามารถย้อนกลับได้`)) return;
  try {
    await Promise.all(group.schedules.map(sch => admin.deleteSchedule(sch.id)));
    fetchData();
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  }
};

// ช่วงเวลาที่จะสร้างต่อวัน — ช่วงแรกคือช่องเวลาหลัก ตามด้วยช่วงเพิ่มเติม (ตัดช่วงว่าง/ซ้ำ)
// ไม่ตั้งเวลา = วันละหนึ่งรอบแบบเดิม; รถออกคืนก่อนวันทริปใช้ได้ช่วงเดียว
const batchSlots = computed(() => {
  const main = { departs_time: batchForm.departs_time, return_time: batchForm.return_time };
  if (!batchForm.departs_time || batchForm.departs_night_before) return [main];
  const seen = new Set();
  return [main, ...(batchForm.extra_slots || [])].filter((slot) => {
    if (!slot.departs_time || seen.has(slot.departs_time)) return false;
    seen.add(slot.departs_time);
    return true;
  });
});
// เวลานัดที่จุดรับกรอกไว้ตามช่วงแรก — ช่วงอื่นเลื่อนตามระยะห่างของเวลาออกรถ
// (ช่วงแรก 08:00 จุดรับ 07:30 → ช่วง 13:00 ได้ 12:30)
const clockToMinutes = (hhmm) => {
  const [h, m] = String(hhmm || '').split(':').map(Number);
  return Number.isFinite(h) && Number.isFinite(m) ? h * 60 + m : null;
};
const slotOffsetMinutes = (slot) => {
  const base = clockToMinutes(batchForm.departs_time);
  const own = clockToMinutes(slot.departs_time);
  return base === null || own === null ? 0 : own - base;
};
const shiftClock = (hhmm, minutes) => {
  const t = clockToMinutes(hhmm);
  if (t === null || !minutes) return hhmm;
  const total = ((t + minutes) % 1440 + 1440) % 1440;
  return `${String(Math.floor(total / 60)).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
};
const batchRoundCount = computed(() => batchForm.dates.filter((d) => d.departure_date).length * batchSlots.value.length);

const addDateRow = () => batchForm.dates.push({ departure_date: '', return_date: '' });
const removeDateRow = (i) => { if (batchForm.dates.length > 1) batchForm.dates.splice(i, 1); };

// Live month label for a batch date row (updates as the admin types)
const rowMonthLabel = (d) => monthLabelOf(d.departure_date);
// Distinct months covered by the current date list, for the summary chip
const batchMonthsCovered = computed(() => {
  const set = new Set(batchForm.dates.map(d => monthKeyOf(d.departure_date)).filter(Boolean));
  return set.size;
});

// ─── Auto-generate dates ───────────────────────────────────
const batchGen = reactive({ start: '', count: 4, every: 7, nights: 1 });
const addDays = (dateStr, days) => {
  const dt = new Date(dateStr + 'T00:00:00');
  dt.setDate(dt.getDate() + days);
  const y = dt.getFullYear();
  const m = String(dt.getMonth() + 1).padStart(2, '0');
  const day = String(dt.getDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
};
const generateDates = () => {
  if (!batchGen.start) { toast.error('กรุณาเลือกวันเริ่มต้น'); return; }
  const count = Math.max(1, Number(batchGen.count) || 1);
  const every = Math.max(1, Number(batchGen.every) || 1);
  const nights = batchForm.is_day_trip ? 0 : Math.max(0, Number(batchGen.nights) || 0);
  const rows = [];
  for (let i = 0; i < count; i++) {
    const dep = addDays(batchGen.start, i * every);
    rows.push({ departure_date: dep, return_date: addDays(dep, nights) });
  }
  // Drop any leading blank row, then append generated rows
  const existing = batchForm.dates.filter(d => d.departure_date);
  batchForm.dates = [...existing, ...rows];
  toast.success(`สร้าง ${rows.length} วันเดินทางแล้ว`);
};

// เลือกทริปครึ่งวัน/เดย์ทริป = ตั้งเดย์ทริปให้ (ดูทั้งตอนเลือกทริปและตอนรายการทริปโหลดเสร็จ)
watch(() => tripById(batchForm.trip_id), (trip) => {
  if (trip) batchForm.is_day_trip = isSameDayTrip(trip);
});
watch(() => tripById(form.trip_id), (trip) => {
  if (trip && !editing.value) form.is_day_trip = isSameDayTrip(trip);
});

// Keep return_date in sync with departure when day-trip mode is on
watch(() => batchForm.is_day_trip, (on) => {
  if (on) batchForm.dates.forEach(d => { d.return_date = d.departure_date; });
});

const addPickupRow = () => batchForm.pickups.push({
  region: '', region_label: '', pickup_location: '', price: '', notes: '', pickup_time: '', map_url: '', image_url: '',
});
const removePickupRow = (i) => batchForm.pickups.splice(i, 1);

const onBatchRegionChange = (pt) => {
  const found = REGIONS.find(r => r.value === pt.region);
  if (found) pt.region_label = found.label;
};

const submitBatchForm = async () => {
  batchSubmitting.value = true;
  const results = [];
  let failure = null;
  try {
    const slots = batchSlots.value;
    for (const d of batchForm.dates) {
      if (!d.departure_date) continue;
      const returnDate = batchForm.is_day_trip ? d.departure_date : d.return_date;
      for (const slot of slots) {
        const scheduleRes = await api.post('/admin/schedules', {
          trip_id: batchForm.trip_id,
          transport_type: batchForm.transport_type,
          vehicle_id: batchForm.vehicle_id,
          total_seats: batchForm.total_seats,
          price_override: batchForm.price_override || null,
          departure_date: d.departure_date,
          departs_at: buildDepartsAt(d.departure_date, slot.departs_time, batchForm.departs_night_before),
          return_time: slot.departs_time && slot.return_time ? slot.return_time : null,
          min_seats: Number(batchForm.min_seats) > 0 ? Number(batchForm.min_seats) : null,
          return_date: returnDate,
          status: 'open',
          // ทุกรอบสร้างแบบเงียบ — ถ้าเลือก "แจ้งครั้งเดียว" จะประกาศรวมหลังสร้างครบ
          notify_customers: false,
          join_trip_enabled: batchForm.join_trip_enabled || false,
          join_trip_price: batchForm.join_trip_enabled ? batchForm.join_trip_price : null,
          join_trip_seats: batchForm.join_trip_enabled ? (batchForm.join_trip_seats || null) : null,
          deposit_enabled: batchForm.deposit_enabled || false,
          deposit_type: batchForm.deposit_enabled ? batchForm.deposit_type : null,
          deposit_amount: batchForm.deposit_enabled && batchForm.deposit_type === 'amount' ? batchForm.deposit_amount : null,
          deposit_percent: batchForm.deposit_enabled && batchForm.deposit_type === 'percent' ? batchForm.deposit_percent : null,
        });
        const scheduleId = scheduleRes.data.data.id;
        for (const pt of batchForm.pickups) {
          if (!pt.region || !pt.pickup_location || pt.price === '') continue;
          await api.post(`/admin/schedules/${scheduleId}/pickup-points`, {
            region: pt.region,
            region_label: pt.region_label,
            pickup_location: pt.pickup_location,
            price: pt.price,
            notes: pt.notes || null,
            pickup_time: shiftClock(pt.pickup_time, slotOffsetMinutes(slot)) || null,
            map_url: pt.map_url || null,
            image_url: pt.image_url || null,
          });
        }
        results.push(scheduleId);
      }
    }
  } catch (e) {
    failure = apiErrorMessage(e, 'เกิดข้อผิดพลาด');
  }

  // รอบที่สร้างได้ก่อนเกิดข้อผิดพลาดก็เปิดขายอยู่แล้ว จึงประกาศด้วยเหมือนกัน
  let notice = '';
  if (results.length && batchForm.notify_mode === 'summary') {
    try {
      const res = await api.post('/admin/schedules/announce', { schedule_ids: results });
      notice = res.data.message;
    } catch (e) {
      notice = `ส่งแจ้งเตือนไม่สำเร็จ: ${apiErrorMessage(e, 'เกิดข้อผิดพลาด')}`;
    }
  }
  batchSubmitting.value = false;

  if (failure) {
    if (results.length) fetchData();
    alert(results.length
      ? `สร้างได้ ${results.length} รอบ แล้วเกิดข้อผิดพลาด: ${failure}${notice ? `\n${notice}` : ''}`
      : failure);
    return;
  }
  showBatchForm.value = false;
  fetchData();
  alert(`สร้าง ${results.length} รอบสำเร็จ${notice ? `\n${notice}` : ''}`);
};

// ─── Waitlist (คิวรอที่นั่ง) — components/admin/AdminWaitlistModal.vue ───
const waitlistModal = ref(null);
const openWaitlist = (sch) => waitlistModal.value?.open(sch);

// ─── เหตุสุดวิสัย (น้ำป่า พายุ อุทยานปิด) ──────────────────────────
// ยกเลิกรอบแต่ไม่ยกเลิกใบจอง — หน้าต่างอยู่ใน AdminForceMajeureModal (หลังบ้านคือ ForceMajeureService)
const forceMajeureModal = ref(null);
const openForceMajeure = (sch, kind = 'force_majeure') => forceMajeureModal.value?.open(sch, kind);
// ชดเชยลูกค้าทั้งรอบ — null = ปิดหน้าต่าง (AdminCompensationModal)
const compSchedule = ref(null);
// ตัวเลือกของทริปในรอบนี้ — null = ปิดหน้าต่าง (AdminScheduleOptionsModal)
const optionsSchedule = ref(null);
// เตรียมรถและทีม — null = ปิดหน้าต่าง (AdminScheduleCrewModal)
const crewSchedule = ref(null);
const onCrewSaved = ({ vehicleCreated }) => {
  fetchData();
  // รถเช่าคันใหม่ต้องเลือกได้ทันทีในฟอร์มแก้รอบ/ตัวเลือกรถ
  if (vehicleCreated) loadOptions();
};

// ─── Copy Schedule ─────────────────────────────────────────
const showCopyScheduleModal = ref(false);
const copyScheduleSource = ref(null);
const copyScheduleSubmitting = ref(false);
const copyScheduleForm = reactive({
  trip_id: '',
  departure_date: '',
  return_date: '',
  include_pickups: true,
  notify_customers: true,
});

const openCopyScheduleModal = (sch) => {
  copyScheduleSource.value = sch;
  Object.assign(copyScheduleForm, {
    trip_id: sch.trip_id,
    departure_date: '',
    return_date: '',
    include_pickups: true,
    notify_customers: true,
  });
  showCopyScheduleModal.value = true;
};

const doCopySchedule = async () => {
  copyScheduleSubmitting.value = true;
  try {
    const src = copyScheduleSource.value;
    // คงเวลาออกรถจริงของต้นฉบับ (รวม offset คืนก่อนวันทริป) เทียบกับวันใหม่
    const srcNightBefore = !!src.departs_at && src.departs_at.slice(0, 10) < src.departure_date;
    const newScheduleRes = await api.post('/admin/schedules', {
      trip_id: copyScheduleForm.trip_id,
      departure_date: copyScheduleForm.departure_date,
      departs_at: src.departs_at
        ? buildDepartsAt(copyScheduleForm.departure_date, src.departs_at.slice(11, 16), srcNightBefore)
        : null,
      return_date: copyScheduleForm.return_date,
      return_time: src.departs_at ? (src.return_time || null) : null,
      min_seats: src.min_seats ?? null,
      total_seats: src.total_seats,
      transport_type: src.transport_type,
      vehicle_id: src.vehicle?.id || null,
      price_override: src.price || null,
      status: 'open',
      deposit_enabled: src.deposit_enabled || false,
      deposit_type: src.deposit_enabled ? (src.deposit_type || 'amount') : null,
      deposit_amount: src.deposit_enabled && src.deposit_type !== 'percent' ? (src.deposit_amount ? Number(src.deposit_amount) : null) : null,
      deposit_percent: src.deposit_enabled && src.deposit_type === 'percent' ? src.deposit_percent : null,
      join_trip_enabled: src.join_trip_enabled || false,
      join_trip_price: src.join_trip_price || null,
      join_trip_seats: src.join_trip_seats ?? null,
      // น้ำดื่มที่รอบต้นฉบับแก้ทับไว้ติดไปด้วย (null = ใช้ของทริปเหมือนเดิม)
      water_plan: buildWaterPlanPayload(cloneWaterPlan(src.water_plan)),
      lodging_plan: buildLodgingPlanPayload(cloneLodgingPlan(src.lodging_plan)),
      notify_customers: copyScheduleForm.notify_customers,
    });
    const newId = newScheduleRes.data.data.id;
    if (copyScheduleForm.include_pickups) {
      const ptRes = await api.get(`/admin/schedules/${src.id}/pickup-points`);
      for (const pt of ptRes.data.data) {
        await api.post(`/admin/schedules/${newId}/pickup-points`, {
          region: pt.region,
          region_label: pt.region_label,
          pickup_location: pt.pickup_location,
          price: pt.price,
          notes: pt.notes || null,
          pickup_time: pt.pickup_time || null,
          map_url: pt.map_url || null,
          image_url: pt.image_url || null,
          latitude: pt.latitude || null,
          longitude: pt.longitude || null,
          sort_order: pt.sort_order || 0,
        });
      }
    }
    showCopyScheduleModal.value = false;
    fetchData();
    const destTrip = tripOptions.value.find(t => t.id === copyScheduleForm.trip_id);
    alert(`คัดลอกรอบเดินทางสำเร็จ${destTrip ? ` ไปยัง ${destTrip.title}` : ''}`);
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  } finally {
    copyScheduleSubmitting.value = false;
  }
};

// ─── Copy Pickup Points ────────────────────────────────────
const showCopyModal = ref(false);
const copySource = ref(null);
const copySelectedIds = ref([]);
const copySubmitting = ref(false);
const copyMode = ref('append'); // 'append' | 'replace'
const copySourceCount = ref(0);
const copySearch = ref('');

const copyTargets = computed(() =>
  (admin.schedules.data || []).filter(s => s.id !== copySource.value?.id)
);

// ค้นหารอบปลายทาง — ทุกคำต้องเจอในชื่อทริป วันที่ ทะเบียนรถ หรือสถานะ
// (พิมพ์ "อินทนนท์ 2026-07" หรือ "อินทนนท์ ก.ย." ก็กรองได้ทั้งทริปและเดือน)
const copyThaiDates = (ymd) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(ymd || '');
  if (!m) return '';
  const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
  return ['short', 'long']
    .map((month) => d.toLocaleDateString('th-TH', { day: 'numeric', month, year: 'numeric' }))
    .join(' ');
};

const copySearchText = (sch) => [
  sch.trip?.title,
  sch.departure_date,
  sch.return_date,
  copyThaiDates(sch.departure_date),
  copyThaiDates(sch.return_date),
  sch.vehicle?.license_plate,
  sch.vehicle?.name,
  statusLabels[sch.status],
].filter(Boolean).join(' ').toLowerCase();

const copyVisibleTargets = computed(() => {
  const words = copySearch.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
  if (!words.length) return copyTargets.value;
  return copyTargets.value.filter((sch) => {
    const text = copySearchText(sch);
    return words.every((w) => text.includes(w));
  });
});

// รอบที่ติ๊กไว้แต่ถูกคำค้นหาซ่อนอยู่ — ยังคัดลอกไปด้วย จึงต้องบอกให้เห็น
const copyHiddenSelectedCount = computed(() => {
  const visible = new Set(copyVisibleTargets.value.map((s) => s.id));
  return copySelectedIds.value.filter((id) => !visible.has(id)).length;
});

// Group target rounds by trip, putting the source's trip first for quick access
const copyTargetGroups = computed(() => {
  const map = new Map();
  for (const sch of copyVisibleTargets.value) {
    const tid = sch.trip_id;
    if (!map.has(tid)) {
      map.set(tid, { trip_id: tid, trip_title: sch.trip?.title || 'N/A', schedules: [] });
    }
    map.get(tid).schedules.push(sch);
  }
  const groups = [...map.values()];
  groups.sort((a, b) => {
    if (a.trip_id === copySource.value?.trip_id) return -1;
    if (b.trip_id === copySource.value?.trip_id) return 1;
    return a.trip_title.localeCompare(b.trip_title);
  });
  for (const g of groups) g.schedules.sort((a, b) => a.departure_date > b.departure_date ? 1 : -1);
  return groups;
});

// ตอนค้นหาอยู่ = เพิ่มเฉพาะรอบที่เห็น โดยไม่ทิ้งรอบที่ติ๊กไว้ก่อนหน้า
const copySelectAll = () => {
  const ids = new Set(copySelectedIds.value);
  for (const s of copyVisibleTargets.value) ids.add(s.id);
  copySelectedIds.value = [...ids];
};

// ── ดึงจุดรับจากรอบอื่น (pull) ─────────────────────
const showPullDropdown = ref(false);
const pullSources = ref([]);
const pullLoading = ref(false);

const togglePullDropdown = async () => {
  showPullDropdown.value = !showPullDropdown.value;
  if (!showPullDropdown.value || !pickupSchedule.value) return;
  pullLoading.value = true;
  try {
    const res = await api.get(`/admin/schedules/${pickupSchedule.value.id}/pickup-points/copy-sources`);
    pullSources.value = res.data.data || [];
  } catch (e) {
    pullSources.value = [];
  } finally {
    pullLoading.value = false;
  }
};

const pullFromRound = async (src) => {
  if (!pickupSchedule.value) return;
  showPullDropdown.value = false;
  try {
    const res = await api.post(`/admin/schedules/${pickupSchedule.value.id}/pickup-points/copy-from`, {
      source_schedule_id: src.id,
    });
    await loadPickupPoints(pickupSchedule.value.id);
    fetchData();
    alert(res.data.message || 'คัดลอกจุดรับสำเร็จ');
  } catch (e) {
    alert(apiErrorMessage(e, 'คัดลอกไม่สำเร็จ'));
  }
};

const copyPickupPoints = async (sch) => {
  if (!sch) return;
  copySource.value = sch;
  copySelectedIds.value = [];
  copySearch.value = '';
  copyMode.value = 'images';
  // Prefer already-loaded points when copying from the open pickup manager
  copySourceCount.value = (sch.id === pickupSchedule.value?.id ? pickupPoints.value.length : (sch.pickup_points?.length || 0));
  showCopyModal.value = true;
};

// จุดรับที่กรอกเวลาไว้แล้ว — ไม่มีสักจุดก็ไม่มีอะไรให้คัดลอก
const pickupPointsWithTime = computed(
  () => pickupPoints.value.filter((pt) => pt.pickup_time).length,
);

// "คัดลอกเวลาไปทุกรอบ" — ใช้กล่องเดิม แต่ตั้งโหมดเวลาและติ๊กรอบของทริปนี้ไว้ให้แล้ว
// ยังเห็นรายชื่อรอบและปลดติ๊กก่อนกดยืนยันได้ ไม่ใช่ปุ่มที่ยิงทันทีโดยไม่ให้ดู
const copyPickupTimes = () => {
  const sch = pickupSchedule.value;
  if (!sch) return;

  copySource.value = sch;
  copySearch.value = '';
  copyMode.value = 'times';
  copySourceCount.value = pickupPointsWithTime.value;
  copySelectedIds.value = copyTargets.value
    .filter((target) => target.trip_id === sch.trip_id)
    .map((target) => target.id);
  showCopyModal.value = true;
};

const doCopyPickups = async () => {
  copySubmitting.value = true;
  try {
    // Image-only sync: update image_url on matching points in target rounds.
    // Booking-safe — no points are created or deleted.
    // เวลาขึ้นรถอย่างเดียว — จับคู่จุดด้วยชื่อ ไม่สร้าง/ไม่ลบจุดไหน ใบจองจึงไม่ขยับ
    if (copyMode.value === 'times') {
      const timeRes = await api.post(`/admin/schedules/${copySource.value.id}/pickup-points/sync-times`, {
        schedule_ids: copySelectedIds.value,
      });
      showCopyModal.value = false;
      fetchData();
      const d = timeRes.data.data || {};
      alert(`คัดลอกเวลาไป ${d.updated_schedules ?? 0} รอบ (${d.updated_points ?? 0} จุด)\nจุดที่ชื่อไม่ตรงกันจะถูกข้าม`);
      return;
    }
    if (copyMode.value === 'images') {
      const syncRes = await api.post(`/admin/schedules/${copySource.value.id}/pickup-points/sync-images`, {
        schedule_ids: copySelectedIds.value,
      });
      showCopyModal.value = false;
      fetchData();
      const d = syncRes.data.data || {};
      alert(`ซิงค์รูปไป ${d.updated_schedules ?? 0} รอบ (${d.updated_points ?? 0} จุด)\nจุดที่ชื่อไม่ตรงกันจะถูกข้าม`);
      return;
    }
    const res = await api.get(`/admin/schedules/${copySource.value.id}/pickup-points`);
    const points = res.data.data;
    let skippedCount = 0;
    for (const targetId of copySelectedIds.value) {
      if (copyMode.value === 'replace') {
        // Wipe existing points first — no duplicate handling needed
        const existingRes = await api.get(`/admin/schedules/${targetId}/pickup-points`);
        for (const pt of (existingRes.data.data || [])) {
          await api.delete(`/admin/schedules/${targetId}/pickup-points/${pt.id}`);
        }
      }
      // In append mode, skip points that already exist (region + location)
      let existingKeys = new Set();
      if (copyMode.value === 'append') {
        const existingRes = await api.get(`/admin/schedules/${targetId}/pickup-points`);
        existingKeys = new Set((existingRes.data.data || []).map(p => `${p.region}::${p.pickup_location}`));
      }
      for (const pt of points) {
        const key = `${pt.region}::${pt.pickup_location}`;
        if (existingKeys.has(key)) {
          skippedCount++;
          continue; // skip duplicate
        }
        await api.post(`/admin/schedules/${targetId}/pickup-points`, {
          region: pt.region,
          region_label: pt.region_label,
          pickup_location: pt.pickup_location,
          price: pt.price,
          notes: pt.notes || null,
          pickup_time: pt.pickup_time || null,
          map_url: pt.map_url || null,
          image_url: pt.image_url || null,
          latitude: pt.latitude || null,
          longitude: pt.longitude || null,
          sort_order: pt.sort_order || 0,
        });
        existingKeys.add(key);
      }
    }
    showCopyModal.value = false;
    fetchData();
    const verb = copyMode.value === 'replace' ? 'เขียนทับ' : 'คัดลอก';
    const msg = `${verb}จุดรับไป ${copySelectedIds.value.length} รอบสำเร็จ`;
    alert(skippedCount ? `${msg}\n(ข้ามจุดรับที่ซ้ำ ${skippedCount} จุด)` : msg);
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  } finally {
    copySubmitting.value = false;
  }
};

// ─── Pickup Templates (localStorage) ─────────────────────
const TEMPLATES_KEY = 'luilaykhao_pickup_templates';
const loadTemplates = () => {
  try { return JSON.parse(localStorage.getItem(TEMPLATES_KEY) || '[]'); } catch { return []; }
};
const saveTemplates = (list) => localStorage.setItem(TEMPLATES_KEY, JSON.stringify(list));

const pickupTemplates = ref(loadTemplates());
const showTemplateManager = ref(false);
const editingTemplate = ref(null);

const openTemplateManager = () => {
  // Only reload from storage if currently empty to avoid wiping unsaved changes
  if (pickupTemplates.value.length === 0) {
    pickupTemplates.value = loadTemplates();
  }
  editingTemplate.value = null;
  showTemplateManager.value = true;
};

const startNewTemplate = () => {
  editingTemplate.value = {
    id: Date.now().toString(),
    name: 'เทมเพลตใหม่',
    points: [],
    _isNew: true,
  };
  pickupTemplates.value = [editingTemplate.value, ...pickupTemplates.value];
};

const startEditTemplate = (tpl) => {
  const copy = JSON.parse(JSON.stringify(tpl));
  // เทมเพลตที่บันทึกไว้ก่อนมีช่องเวลาไม่มีคีย์นี้ — เติมให้ก่อนผูก v-model
  copy.points = (copy.points || []).map((pt) => ({ pickup_time: '', ...pt }));
  editingTemplate.value = copy;
};

const cancelEditTemplate = () => {
  if (editingTemplate.value?._isNew) {
    pickupTemplates.value = pickupTemplates.value.filter(t => t.id !== editingTemplate.value.id);
    saveTemplates(pickupTemplates.value);
  }
  editingTemplate.value = null;
};

const saveEditTemplate = () => {
  const idx = pickupTemplates.value.findIndex(t => t.id === editingTemplate.value.id);
  const saved = { ...editingTemplate.value };
  delete saved._isNew;
  if (idx >= 0) pickupTemplates.value[idx] = saved;
  else pickupTemplates.value.unshift(saved);
  saveTemplates(pickupTemplates.value);
  editingTemplate.value = null;
};

const deleteTemplate = (id) => {
  if (!confirm('ลบเทมเพลตนี้ใช่หรือไม่?')) return;
  pickupTemplates.value = pickupTemplates.value.filter(t => t.id !== id);
  saveTemplates(pickupTemplates.value);
};

const addTplPoint = (regionValue) => {
  const found = REGIONS.find(r => r.value === regionValue);
  editingTemplate.value.points.push({
    region: regionValue,
    region_label: found?.label || regionValue,
    pickup_location: '',
    notes: '',
    price: 0,
    pickup_time: '',
    map_url: '',
    image_url: '',
  });
};

const removeTplPoint = (regionValue, displayIndex) => {
  const regionPoints = editingTemplate.value.points.filter(p => p.region === regionValue);
  const target = regionPoints[displayIndex];
  const actualIndex = editingTemplate.value.points.indexOf(target);
  if (actualIndex >= 0) editingTemplate.value.points.splice(actualIndex, 1);
};

const saveCurrentAsTemplate = async () => {
  const name = prompt('ชื่อเทมเพลต:', `${pickupSchedule.value?.trip?.title || 'เทมเพลต'} - ${pickupSchedule.value?.departure_date || ''}`);
  if (!name) return;
  const points = pickupPoints.value.map(pt => ({
    region: pt.region,
    region_label: pt.region_label,
    pickup_location: pt.pickup_location,
    notes: pt.notes || '',
    price: pt.price,
    pickup_time: pt.pickup_time || '',
    map_url: pt.map_url || '',
    image_url: pt.image_url || '',
  }));
  const newTpl = { id: Date.now().toString(), name, points };
  pickupTemplates.value = loadTemplates();
  pickupTemplates.value.unshift(newTpl);
  saveTemplates(pickupTemplates.value);
  alert(`บันทึกเทมเพลต "${name}" สำเร็จ (${points.length} จุด)`);
};

// dropdown flag inside pickup manager
const showApplyTemplateDropdown = ref(false);

const applyTemplateToSchedule = async (tpl) => {
  showApplyTemplateDropdown.value = false;
  const mode = confirm(`ใช้เทมเพลต "${tpl.name}" กับรอบนี้\n\n[OK] = เพิ่มเข้าไป (จุดรับเดิมยังอยู่)\n[Cancel] = ยกเลิก`);
  if (!mode) return;
  pickupSubmitting.value = true;
  try {
    const scheduleId = pickupSchedule.value.id;
    // Build set of existing pickup keys to prevent duplicates
    const existingKeys = new Set(pickupPoints.value.map(p => `${p.region}::${p.pickup_location}`));
    let skippedCount = 0;
    for (const pt of tpl.points) {
      if (!pt.pickup_location) continue;
      const key = `${pt.region}::${pt.pickup_location}`;
      if (existingKeys.has(key)) {
        skippedCount++;
        continue; // skip duplicate
      }
      await api.post(`/admin/schedules/${scheduleId}/pickup-points`, {
        region: pt.region,
        region_label: pt.region_label,
        pickup_location: pt.pickup_location,
        price: pt.price,
        notes: pt.notes || null,
        pickup_time: pt.pickup_time || null,
        map_url: pt.map_url || null,
        image_url: pt.image_url || null,
      });
      existingKeys.add(key); // track newly added
    }
    await loadPickupPoints(scheduleId);
    if (skippedCount) alert(`เพิ่มจุดรับสำเร็จ (ข้ามจุดรับที่ซ้ำ ${skippedCount} จุด)`);
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  } finally {
    pickupSubmitting.value = false;
  }
};

// Apply template to many schedules at once
const showApplyTemplateModal = ref(false);
const applyTemplateIds = ref([]);     // เลือกได้หลาย template
const applyMode = ref('append');      // 'append' | 'replace'
const applySelectedScheduleIds = ref([]);
const applyTemplateSubmitting = ref(false);

const applyTotalPoints = computed(() =>
  applyTemplateIds.value.reduce((sum, id) => {
    const tpl = pickupTemplates.value.find(t => t.id === id);
    return sum + (tpl?.points?.length || 0);
  }, 0)
);

const openApplyTemplateModal = (tpl) => {
  applyTemplateIds.value = tpl ? [tpl.id] : [];
  applyMode.value = 'append';
  applySelectedScheduleIds.value = [];
  // showTemplateManager.value = false; // Don't close manager, let apply modal be on top
  showApplyTemplateModal.value = true;
};

const applySelectAll = () => {
  applySelectedScheduleIds.value = (admin.schedules.data || []).map(s => s.id);
};

const doApplyTemplate = async () => {
  const selectedTemplates = pickupTemplates.value.filter(t => applyTemplateIds.value.includes(t.id));
  const allPoints = selectedTemplates.flatMap(t => t.points);
  applyTemplateSubmitting.value = true;
  let totalSkipped = 0;
  try {
    for (const scheduleId of applySelectedScheduleIds.value) {
      if (applyMode.value === 'replace') {
        // In replace mode, delete everything first — no duplicate issue
        const ptRes = await api.get(`/admin/schedules/${scheduleId}/pickup-points`);
        for (const pt of ptRes.data.data) {
          await api.delete(`/admin/schedules/${scheduleId}/pickup-points/${pt.id}`);
        }
      }
      // Fetch existing to prevent duplicates (in append mode)
      let existingKeys = new Set();
      if (applyMode.value === 'append') {
        const existingRes = await api.get(`/admin/schedules/${scheduleId}/pickup-points`);
        existingKeys = new Set((existingRes.data.data || []).map(p => `${p.region}::${p.pickup_location}`));
      }
      for (const pt of allPoints) {
        if (!pt.pickup_location) continue;
        const key = `${pt.region}::${pt.pickup_location}`;
        if (existingKeys.has(key)) {
          totalSkipped++;
          continue; // skip duplicate
        }
        await api.post(`/admin/schedules/${scheduleId}/pickup-points`, {
          region: pt.region,
          region_label: pt.region_label,
          pickup_location: pt.pickup_location,
          price: pt.price,
          notes: pt.notes || null,
          pickup_time: pt.pickup_time || null,
          map_url: pt.map_url || null,
          image_url: pt.image_url || null,
        });
        existingKeys.add(key); // track newly added
      }
    }
    showApplyTemplateModal.value = false;
    fetchData();
    const base = `${applyMode.value === 'replace' ? 'เขียนทับ' : 'เพิ่มจุดรับ'}${allPoints.length} จุด (จาก ${selectedTemplates.length} เทมเพลต) ใน ${applySelectedScheduleIds.value.length} รอบสำเร็จ`;
    alert(totalSkipped ? `${base}\n(ข้ามจุดรับที่ซ้ำ ${totalSkipped} จุด)` : base);
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  } finally {
    applyTemplateSubmitting.value = false;
  }
};

// ─── Pickup Points Manager ───────────────────────────────
const showPickupManager = ref(false);
const pickupSchedule = ref(null);
const pickupPoints = ref([]);
const pickupLoading = ref(false);
const pickupSubmitting = ref(false);
const editingPickup = ref(null);
const addingInRegion = ref(null); // which region's inline-add form is open

// ─── ประเภทรถของรอบ (บัส/ตู้ คนละราคา) ─────────────────────
// ส่วนต่างคิดต่อคน บวกท้ายราคาที่ลูกค้าเห็น — ไม่ใช่ราคาเต็มที่ทับราคาโซนจุดรับ
const showRideManager = ref(false);
const rideSchedule = ref(null);
const rideOptions = ref([]);
const rideLoading = ref(false);
const rideSaving = ref(false);
const rideForm = reactive({ label: '', transport_type: null, vehicle_id: null, price_adjustment: 0, seats: null, seat_selection: true, note: '' });

const ridePriceLabel = (opt) => {
  const base = Number(rideSchedule.value?.price || 0);
  return (base + Number(opt.price_adjustment || 0)).toLocaleString();
};

const openRideManager = async (sch) => {
  rideSchedule.value = sch;
  Object.assign(rideForm, { label: '', transport_type: null, vehicle_id: null, price_adjustment: 0, seats: null, seat_selection: true, note: '' });
  showRideManager.value = true;
  await loadRideOptions(sch.id);
};

const loadRideOptions = async (scheduleId) => {
  rideLoading.value = true;
  try {
    const res = await api.get(`/admin/schedules/${scheduleId}/vehicle-options`);
    rideOptions.value = res.data.data;
  } catch {
    rideOptions.value = [];
  } finally {
    rideLoading.value = false;
  }
};

// ช่องว่าง = ไม่จำกัดโควตา ต้องส่ง null ไม่ใช่ '' ไม่งั้น validation ตีเป็นสตริง
const rideSeatsValue = (seats) => (seats === '' || seats === null || seats === undefined ? null : Number(seats));

const createRideOption = async () => {
  if (!rideForm.label) return;
  rideSaving.value = true;
  try {
    await api.post(`/admin/schedules/${rideSchedule.value.id}/vehicle-options`, {
      ...rideForm,
      vehicle_id: rideForm.vehicle_id || null,
      price_adjustment: Number(rideForm.price_adjustment || 0),
      seats: rideSeatsValue(rideForm.seats),
      seat_selection: !!rideForm.seat_selection,
    });
    Object.assign(rideForm, { label: '', transport_type: null, vehicle_id: null, price_adjustment: 0, seats: null, seat_selection: true, note: '' });
    await loadRideOptions(rideSchedule.value.id);
    fetchData();
  } catch (e) {
    alert(apiErrorMessage(e, 'เพิ่มประเภทรถไม่สำเร็จ'));
  } finally {
    rideSaving.value = false;
  }
};

const saveRideOption = async (opt) => {
  rideSaving.value = true;
  try {
    await api.put(`/admin/schedules/${rideSchedule.value.id}/vehicle-options/${opt.id}`, {
      label: opt.label,
      transport_type: opt.transport_type || null,
      vehicle_id: opt.vehicle_id || null,
      price_adjustment: Number(opt.price_adjustment || 0),
      seats: rideSeatsValue(opt.seats),
      seat_selection: !!opt.seat_selection,
      note: opt.note || null,
      is_active: !!opt.is_active,
    });
    await loadRideOptions(rideSchedule.value.id);
    fetchData();
  } catch (e) {
    alert(apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    rideSaving.value = false;
  }
};

const deleteRideOption = async (opt) => {
  if (!confirm(`ลบ "${opt.label}" ออกจากรอบนี้?`)) return;
  try {
    // ตัวเลือกที่มีคนจองอยู่จะถูกปิดแทนการลบ (ฝั่งเซิร์ฟเวอร์ตัดสิน) แล้วบอกกลับมา
    const res = await api.delete(`/admin/schedules/${rideSchedule.value.id}/vehicle-options/${opt.id}`);
    if (res.data?.data) alert(res.data.message);
    await loadRideOptions(rideSchedule.value.id);
    fetchData();
  } catch (e) {
    alert(apiErrorMessage(e, 'ลบไม่สำเร็จ'));
  }
};

// ─── Route Editor (วาดเส้นทางเดินรถเอง) ───────────────────
// เส้นที่วาดจะ override เส้นจาก Google Directions ในหน้าลูกค้าทั้งหมด
const showRouteEditor = ref(false);
const routeSchedule = ref(null);
const routePoints = ref([]); // [{lat,lng}] เรียงตามลำดับที่คลิก
const routeSaving = ref(false);
const routeMapEl = ref(null);
let routeMap = null;
let routeLeaflet = null;
let routeLine = null;
let routeVertexMarkers = [];
let routeRefMarkers = [];

async function loadLeaflet() {
  if (window.L) { routeLeaflet = window.L; return; }
  await new Promise(resolve => {
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
    document.head.appendChild(link);
    const script = document.createElement('script');
    script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
    script.onload = () => { routeLeaflet = window.L; resolve(); };
    document.head.appendChild(script);
  });
}

const routeDistanceText = computed(() => {
  const pts = routePoints.value;
  if (pts.length < 2) return '';
  let meters = 0;
  for (let i = 1; i < pts.length; i++) {
    const dLat = (pts[i].lat - pts[i - 1].lat) * Math.PI / 180;
    const dLng = (pts[i].lng - pts[i - 1].lng) * Math.PI / 180;
    const a = Math.sin(dLat / 2) ** 2
      + Math.cos(pts[i - 1].lat * Math.PI / 180) * Math.cos(pts[i].lat * Math.PI / 180) * Math.sin(dLng / 2) ** 2;
    meters += 2 * 6371000 * Math.asin(Math.sqrt(a));
  }
  const km = meters / 1000;
  return km >= 1 ? `${km >= 100 ? Math.round(km) : km.toFixed(1)} กม.` : `${Math.round(meters)} ม.`;
});

async function openRouteEditor(sch) {
  routeSchedule.value = sch;
  routePoints.value = (sch.custom_route || []).map(p => ({ lat: p.lat, lng: p.lng }));
  showRouteEditor.value = true;
  await loadLeaflet();
  await nextTick();
  initRouteMap();
}

function initRouteMap() {
  const L = routeLeaflet;
  if (!L || !routeMapEl.value) return;
  destroyRouteMap();

  routeMap = L.map(routeMapEl.value, { center: [13.7563, 100.5018], zoom: 6 });
  addBaseTiles(L, routeMap);

  // หมุดอ้างอิง (จุดรับ + ปลายทางทริป) — ไว้เล็งตอนวาด ไม่ใช่ส่วนหนึ่งของเส้น
  const refPts = [];
  (routeSchedule.value?.pickup_points || []).forEach((pt, i) => {
    if (pt.latitude == null || pt.longitude == null) return;
    const m = L.marker([pt.latitude, pt.longitude], {
      icon: L.divIcon({
        className: '',
        html: `<div class="route-ref-pin">${i + 1}</div>`,
        iconSize: [24, 24], iconAnchor: [12, 12],
      }),
      interactive: false,
    }).addTo(routeMap);
    routeRefMarkers.push(m);
    refPts.push([pt.latitude, pt.longitude]);
  });
  const trip = routeSchedule.value?.trip;
  if (trip?.latitude != null && trip?.longitude != null) {
    const m = L.marker([trip.latitude, trip.longitude], {
      icon: L.divIcon({
        className: '',
        html: '<div class="route-ref-pin route-ref-dest"><span class="material-symbols-rounded" style="font-size:14px;">flag</span></div>',
        iconSize: [26, 26], iconAnchor: [13, 13],
      }),
      interactive: false,
    }).addTo(routeMap);
    routeRefMarkers.push(m);
    refPts.push([trip.latitude, trip.longitude]);
  }

  routeMap.on('click', (e) => {
    routePoints.value.push({ lat: +e.latlng.lat.toFixed(6), lng: +e.latlng.lng.toFixed(6) });
    redrawRoute();
  });

  redrawRoute();

  const fitPts = routePoints.value.length >= 2
    ? routePoints.value.map(p => [p.lat, p.lng])
    : refPts;
  if (fitPts.length >= 2) routeMap.fitBounds(routeLeaflet.latLngBounds(fitPts), { padding: [50, 50] });
  else if (fitPts.length === 1) routeMap.setView(fitPts[0], 13);
}

function redrawRoute() {
  const L = routeLeaflet;
  if (!L || !routeMap) return;
  if (routeLine) { routeLine.remove(); routeLine = null; }
  routeVertexMarkers.forEach(m => m.remove());
  routeVertexMarkers = [];

  const pts = routePoints.value;
  if (pts.length >= 2) {
    routeLine = L.polyline(pts.map(p => [p.lat, p.lng]), { color: '#059669', weight: 4, opacity: 0.9 }).addTo(routeMap);
  }
  pts.forEach((p, i) => {
    const m = L.marker([p.lat, p.lng], {
      draggable: true,
      icon: L.divIcon({
        className: '',
        html: `<div class="route-vertex${i === 0 ? ' route-vertex-first' : ''}${i === pts.length - 1 && i > 0 ? ' route-vertex-last' : ''}"></div>`,
        iconSize: [14, 14], iconAnchor: [7, 7],
      }),
    }).addTo(routeMap);
    m.on('drag', (e) => {
      const ll = e.target.getLatLng();
      routePoints.value[i] = { lat: +ll.lat.toFixed(6), lng: +ll.lng.toFixed(6) };
      if (routeLine) routeLine.setLatLngs(routePoints.value.map(q => [q.lat, q.lng]));
    });
    m.on('contextmenu', () => {
      routePoints.value.splice(i, 1);
      redrawRoute();
    });
    routeVertexMarkers.push(m);
  });
}

function undoRoutePoint() {
  routePoints.value.pop();
  redrawRoute();
}

// วางโครงเส้นตั้งต้นตามจุดรับ (เรียงลำดับ) → ปลายทางทริป แล้วให้แอดมินดัดต่อ
function seedRouteFromStops() {
  const pts = [];
  (routeSchedule.value?.pickup_points || []).forEach(pt => {
    if (pt.latitude != null && pt.longitude != null) pts.push({ lat: +pt.latitude, lng: +pt.longitude });
  });
  const trip = routeSchedule.value?.trip;
  if (trip?.latitude != null && trip?.longitude != null) pts.push({ lat: +trip.latitude, lng: +trip.longitude });
  if (pts.length < 2) {
    toast.error('รอบนี้ยังไม่มีพิกัดจุดรับ/ปลายทางพอให้วางโครงเส้น');
    return;
  }
  routePoints.value = pts;
  redrawRoute();
  if (routeMap) routeMap.fitBounds(routeLeaflet.latLngBounds(pts.map(p => [p.lat, p.lng])), { padding: [50, 50] });
}

async function saveRoute() {
  if (routePoints.value.length < 2) return;
  routeSaving.value = true;
  try {
    await api.put(`/admin/schedules/${routeSchedule.value.id}/route`, { points: routePoints.value });
    routeSchedule.value.custom_route = [...routePoints.value];
    toast.success('บันทึกเส้นทางเดินรถแล้ว — หน้าลูกค้าใช้เส้นนี้แทนเส้นอัตโนมัติ');
    closeRouteEditor();
  } catch (e) {
    toast.error(apiErrorMessage(e, 'บันทึกเส้นทางไม่สำเร็จ'));
  } finally {
    routeSaving.value = false;
  }
}

async function clearSavedRoute() {
  if (!confirm('ลบเส้นทางที่วาดเอง แล้วกลับไปใช้เส้นทางอัตโนมัติจาก Google?')) return;
  routeSaving.value = true;
  try {
    await api.put(`/admin/schedules/${routeSchedule.value.id}/route`, { points: [] });
    routeSchedule.value.custom_route = null;
    routePoints.value = [];
    redrawRoute();
    toast.success('กลับไปใช้เส้นทางอัตโนมัติแล้ว');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ลบเส้นทางไม่สำเร็จ'));
  } finally {
    routeSaving.value = false;
  }
}

function destroyRouteMap() {
  routeVertexMarkers.forEach(m => m.remove());
  routeVertexMarkers = [];
  routeRefMarkers.forEach(m => m.remove());
  routeRefMarkers = [];
  if (routeLine) { routeLine.remove(); routeLine = null; }
  if (routeMap) { routeMap.remove(); routeMap = null; }
}

function closeRouteEditor() {
  destroyRouteMap();
  showRouteEditor.value = false;
  routeSchedule.value = null;
  routePoints.value = [];
}

onUnmounted(() => destroyRouteMap());

// ─── Manifest ──────────────────────────────────────────────
const showManifest = ref(false);
const manifestData = ref(null);
const manifestLoading = ref(false);
const selectedPassenger = ref(null);

const viewPassengerDetails = (p) => {
  selectedPassenger.value = p;
};

const printManifest = () => {
  window.print();
};

// ลายเซ็นบนแบบฟอร์มอุทยาน — นับเฉพาะคนที่ยังไป และเซ็นฟอร์มฉบับที่ทริปใช้อยู่
const hasSignedPermit = (p) => Boolean(p.permit_signed_at)
  && p.permit_signed_form_id === manifestData.value?.permit_form?.id;
const permitSignableCount = computed(() => (manifestData.value?.passengers || []).filter((p) => !p.not_going_at).length);
const permitSignedCount = computed(() => (manifestData.value?.passengers || []).filter((p) => !p.not_going_at && hasSignedPermit(p)).length);
const clearPermitSignature = async (p) => {
  if (!window.confirm(`ล้างลายเซ็นของ ${p.name}? เจ้าตัวต้องเซ็นใหม่ผ่านแอปหรือลิงก์`)) return;
  try {
    await api.delete(`/admin/bookings/${p.booking.booking_ref}/passengers/${p.id}/permit-signature`);
    p.permit_signed_at = null;
    p.permit_signed_form_id = null;
    toast.success('ล้างลายเซ็นแล้ว');
  } catch {
    toast.error('ล้างลายเซ็นไม่สำเร็จ');
  }
};

const copyText = async (text, okMessage) => {
  try {
    await navigator.clipboard.writeText(text);
    toast.success(okMessage);
  } catch {
    window.prompt('ก๊อปข้อความนี้', text);
  }
};
const copyPermitLink = (p) => {
  const link = manifestData.value?.permit_links?.[p.id];
  if (link) copyText(link.share_text, `ก๊อปลิงก์ของ ${p.name} แล้ว ส่งทางไลน์ได้เลย`);
};
const copyAllPermitLinks = () => {
  const links = manifestData.value?.permit_links || {};
  const people = (manifestData.value?.passengers || []).filter((p) => links[p.id]);
  if (!people.length) return;
  const sch = manifestData.value.schedule;
  const text = [
    `แบบฟอร์มอุทยาน ${sch?.trip?.title || ''} — ใครยังไม่เซ็น กดลิงก์ของตัวเองได้เลยครับ (ไม่ต้องสมัครสมาชิก)`,
    '',
    ...people.map((p) => `• ${p.name}: ${links[p.id].url}`),
  ].join('\n');
  copyText(text, `ก๊อปลิงก์ ${people.length} คนแล้ว แปะในกลุ่มไลน์ได้เลย`);
};
const remindingRef = ref(null);
const remindPermit = async (p) => {
  const ref_ = p.booking?.booking_ref;
  if (!ref_ || remindingRef.value) return;
  remindingRef.value = ref_;
  try {
    const res = await api.post(`/admin/bookings/${ref_}/permit-reminder`);
    toast.success(res.data?.message || 'ส่งแจ้งเตือนแล้ว');
  } catch (e) {
    toast.error(apiErrorMessage(e, 'ส่งแจ้งเตือนไม่สำเร็จ'));
  } finally {
    remindingRef.value = null;
  }
};

// แบบฟอร์มขออนุญาตของอุทยาน ทั้งรอบ — ดู /admin/permit-forms
const downloadingPermitForms = ref(false);
const downloadPermitForms = async (format = 'pdf') => {
  const sch = manifestData.value?.schedule;
  if (!sch || downloadingPermitForms.value) return;
  downloadingPermitForms.value = true;
  try {
    const zip = format === 'zip';
    const res = await api.get(`/admin/schedules/${sch.id}/permit-forms`, {
      params: zip ? { format: 'zip' } : {},
      responseType: 'blob',
    });
    const url = URL.createObjectURL(new Blob([res.data], { type: zip ? 'application/zip' : 'application/pdf' }));
    const link = document.createElement('a');
    link.href = url;
    link.download = `แบบฟอร์ม-${manifestData.value.permit_form.name}-${sch.departure_date || sch.id}.${zip ? 'zip' : 'pdf'}`;
    link.click();
    URL.revokeObjectURL(url);
  } catch {
    toast.error('สร้างแบบฟอร์มไม่สำเร็จ');
  } finally {
    downloadingPermitForms.value = false;
  }
};

const openManifest = async (sch) => {
  showManifest.value = true;
  manifestLoading.value = true;
  manifestData.value = null;
  try {
    const res = await admin.fetchManifest(sch.id);
    manifestData.value = res.data;
  } catch (e) {
    toast.error('ไม่สามารถดึงข้อมูลรายชื่อผู้โดยสารได้');
    showManifest.value = false;
  } finally {
    manifestLoading.value = false;
  }
};


const emptyMeetingGuide = () => ({ meeting_spot: '', meeting_map_url: '', meeting_steps: [], transit: [] });

const pickupForm = reactive({
  region: '', region_label: '', pickup_location: '',
  price: '', map_url: '', image_url: '', latitude: null, longitude: null,
  notes: '', pickup_time: '', sort_order: 0,
  ...emptyMeetingGuide(),
});

// ใช้คู่มือรอตรงไหนของจุดนี้กับจุดชื่อเดียวกันในทุกรอบที่ยังไม่ออก (ทุกทริป)
const meetingSyncingId = ref(null);
const syncMeetingGuide = async (pt) => {
  if (!confirm(`ใช้คู่มือรอตรงไหนของ "${pt.pickup_location}" กับจุดชื่อเดียวกันในทุกรอบที่ยังไม่ออก (รวมทริปอื่น) ใช่หรือไม่?`)) return;
  meetingSyncingId.value = pt.id;
  try {
    const res = await api.post(`/admin/schedules/${pickupSchedule.value.id}/pickup-points/${pt.id}/meeting-guide/sync`, { scope: 'all' });
    alert(res.data?.message || 'เรียบร้อย');
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  } finally {
    meetingSyncingId.value = null;
  }
};
const pickupImageUploading = ref(false);

const uploadPickupImage = async (event, target = pickupForm) => {
  const file = event.target.files?.[0];
  if (!file) return;
  pickupImageUploading.value = true;
  try {
    const fd = new FormData();
    fd.append('file', file);
    const res = await api.post('/admin/pickup-points/image', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    target.image_url = res.data.data.url;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดรูปไม่สำเร็จ'));
  } finally {
    pickupImageUploading.value = false;
    event.target.value = '';
  }
};

// ─── Existing image picker (reuse previously uploaded pickup images) ───
const showImagePicker = ref(false);
const imagePickerTarget = ref(null);
const existingImages = ref([]);
const imagePickerLoading = ref(false);
const imagePickerLoaded = ref(false);

const openImagePicker = async (target) => {
  imagePickerTarget.value = target;
  showImagePicker.value = true;
  if (imagePickerLoaded.value) return;
  imagePickerLoading.value = true;
  try {
    const res = await api.get('/admin/pickup-points/images');
    existingImages.value = res.data.data || [];
    imagePickerLoaded.value = true;
  } catch (e) {
    alert(apiErrorMessage(e, 'โหลดรูปไม่สำเร็จ'));
  } finally {
    imagePickerLoading.value = false;
  }
};

const pickExistingImage = (url) => {
  if (imagePickerTarget.value) imagePickerTarget.value.image_url = url;
  showImagePicker.value = false;
};

// Group pickup points by region value
const pickupPointsByRegion = computed(() => {
  const map = {};
  for (const pt of pickupPoints.value) {
    if (!map[pt.region]) map[pt.region] = [];
    map[pt.region].push(pt);
  }
  // เรียงตามเวลาขึ้นรถ (เวลาถึงก่อนอยู่บนสุด); จุดที่ยังไม่ใส่เวลาไปอยู่ล่างสุด
  const timeKey = (pt) => (pt.pickup_time && String(pt.pickup_time).trim()) || '99:99';
  for (const region of Object.keys(map)) {
    map[region].sort((a, b) => {
      const ta = timeKey(a);
      const tb = timeKey(b);
      if (ta !== tb) return ta < tb ? -1 : 1;
      return (a.sort_order || 0) - (b.sort_order || 0);
    });
  }
  return map;
});

const resetPickupForm = () => {
  Object.assign(pickupForm, {
    region: '', region_label: '', pickup_location: '',
    price: '', map_url: '', image_url: '', latitude: null, longitude: null,
    notes: '', pickup_time: '', sort_order: 0,
    ...emptyMeetingGuide(),
  });
  editingPickup.value = null;
};

const onRegionChange = () => {
  const found = REGIONS.find(r => r.value === pickupForm.region);
  if (found && !editingPickup.value) {
    pickupForm.region_label = found.label;
  }
};

const openPickupManager = async (sch) => {
  pickupSchedule.value = sch;
  resetPickupForm();
  addingInRegion.value = null;
  showPullDropdown.value = false;
  pullSources.value = [];
  showPickupManager.value = true;
  loadPickupRush(sch);
  await loadPickupPoints(sch.id);
};

// ── รถมารับช้าช่วงหยุดยาว (PickupArrivalStatsService) ──
// วันที่ถามคือวันที่รถออกไปรับจริง — รอบที่ออกคืนก่อนวันทริปคือวันก่อนหน้า
const pickupRush = ref(null);
const shiftMinutes = ref(15);
const shiftingPickups = ref(false);

const loadPickupRush = async (sch) => {
  pickupRush.value = null;
  if (!sch?.trip_id) return;
  const date = sch.departs_at ? sch.departs_at.slice(0, 10) : sch.departure_date;
  try {
    const res = await api.get('/admin/pickup-rush', { params: { trip_id: sch.trip_id, date } });
    if (pickupSchedule.value?.id !== sch.id) return;
    pickupRush.value = res.data.data;
    shiftMinutes.value = res.data.data?.suggest_shift_minutes || 15;
  } catch {
    // เตือนไม่ได้ก็จัดการจุดรับต่อได้ตามปกติ
  }
};

const shiftPickupTimes = async () => {
  const sch = pickupSchedule.value;
  const minutes = Number(shiftMinutes.value);
  if (!sch || !(minutes > 0)) return;
  if (!confirm(`เลื่อนเวลานัดทุกจุดของรอบนี้ให้เร็วขึ้น ${minutes} นาที (รวมเวลารถออก) ใช่หรือไม่?`)) return;

  shiftingPickups.value = true;
  try {
    const res = await api.post(`/admin/schedules/${sch.id}/pickup-points/shift`, { minutes: -minutes });
    const data = res.data.data || {};
    toast.success(data.bookings
      ? `${res.data.message} — มีลูกค้าจองแล้ว ${data.bookings} ใบ ส่งประกาศแจ้งเวลาใหม่ด้วย`
      : res.data.message);
    await loadPickupPoints(sch.id);
    fetchData();
  } catch (e) {
    toast.error(apiErrorMessage(e, 'เลื่อนเวลานัดไม่สำเร็จ'));
  } finally {
    shiftingPickups.value = false;
  }
};

// ฟอร์มเปิด/แก้รอบ — เตือนเมื่อวันรถรับตรงช่วงหยุดยาว
const formRush = ref(null);
let formRushSeq = 0;
watch(
  () => [form.trip_id, form.departure_date, form.departs_night_before, form.departs_time],
  async ([tripId, date, nightBefore, time]) => {
    const seq = ++formRushSeq;
    formRush.value = null;
    if (!tripId || !date) return;
    const pickupDay = nightBefore && time ? shiftDateStr(date, -1) : date;
    try {
      const res = await api.get('/admin/pickup-rush', { params: { trip_id: tripId, date: pickupDay } });
      if (seq === formRushSeq) formRush.value = res.data.data;
    } catch {
      // ไม่มีคำเตือนก็บันทึกรอบได้ตามปกติ
    }
  },
);

const loadPickupPoints = async (scheduleId) => {
  pickupLoading.value = true;
  try {
    const res = await api.get(`/admin/schedules/${scheduleId}/pickup-points`);
    pickupPoints.value = res.data.data;
  } catch {
    pickupPoints.value = [];
  } finally {
    pickupLoading.value = false;
  }
};

// Open inline-add form for a specific region
const startAddInRegion = (regionValue) => {
  editingPickup.value = null;
  const found = REGIONS.find(r => r.value === regionValue);
  Object.assign(pickupForm, {
    region: regionValue,
    region_label: found?.label || regionValue,
    pickup_location: '', price: '', map_url: '', image_url: '',
    latitude: null, longitude: null, notes: '', pickup_time: '', sort_order: 0,
    ...emptyMeetingGuide(),
  });
  addingInRegion.value = regionValue;
};

const submitPickupForm = async () => {
  if (!pickupForm.pickup_location || pickupForm.price === '') {
    alert('กรุณากรอกจุดขึ้นรถและราคา');
    return;
  }
  pickupSubmitting.value = true;
  try {
    const scheduleId = pickupSchedule.value.id;
    const payload = { ...pickupForm };
    if (!payload.map_url) payload.map_url = null;
    if (!payload.image_url) payload.image_url = null;
    if (!payload.latitude) payload.latitude = null;
    if (!payload.longitude) payload.longitude = null;
    if (!payload.pickup_time) payload.pickup_time = null;
    payload.meeting_spot = (payload.meeting_spot || '').trim() || null;
    payload.meeting_map_url = (payload.meeting_map_url || '').trim() || null;
    payload.meeting_steps = (payload.meeting_steps || [])
      .map((st) => ({ image_url: st.image_url || null, caption: (st.caption || '').trim() || null }))
      .filter((st) => st.image_url || st.caption);
    payload.transit = buildTransitPayload(payload.transit);
    // จุดใหม่ที่ไม่ได้กรอกคู่มือ — ไม่ส่งช่องคู่มือ ให้หลังบ้านเติมจากจุดชื่อเดียวกัน
    if (!editingPickup.value && !payload.meeting_spot && !payload.meeting_map_url && !payload.meeting_steps.length && !payload.transit.length) {
      delete payload.meeting_spot;
      delete payload.meeting_map_url;
      delete payload.meeting_steps;
      delete payload.transit;
    }

    if (editingPickup.value) {
      await api.put(`/admin/schedules/${scheduleId}/pickup-points/${editingPickup.value.id}`, payload);
    } else {
      await api.post(`/admin/schedules/${scheduleId}/pickup-points`, payload);
    }
    resetPickupForm();
    addingInRegion.value = null;
    await loadPickupPoints(scheduleId);
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  } finally {
    pickupSubmitting.value = false;
  }
};

const editPickupPoint = (pt) => {
  addingInRegion.value = null;
  editingPickup.value = pt;
  Object.assign(pickupForm, {
    region: pt.region,
    region_label: pt.region_label,
    pickup_location: pt.pickup_location,
    price: pt.price,
    map_url: pt.map_url || '',
    image_url: pt.image_url || '',
    latitude: pt.latitude || null,
    longitude: pt.longitude || null,
    notes: pt.notes || '',
    pickup_time: pt.pickup_time || '',
    sort_order: pt.sort_order || 0,
    meeting_spot: pt.meeting_spot || '',
    meeting_map_url: pt.meeting_map_url || '',
    meeting_steps: (pt.meeting_steps || []).map((st) => ({ image_url: st.image_url || '', caption: st.caption || '' })),
    transit: (pt.transit || []).map((st) => ({
      line: st.line, station: st.station || '', code: st.code || '', exit: st.exit || '', walk_minutes: st.walk_minutes || null,
    })),
  });
};

const cancelEditPickup = () => {
  resetPickupForm();
  addingInRegion.value = null;
};

const deletePickupPoint = async (pt) => {
  if (!confirm(`ลบจุดรับ "${pt.pickup_location}" ใช่หรือไม่?`)) return;
  try {
    await api.delete(`/admin/schedules/${pickupSchedule.value.id}/pickup-points/${pt.id}`);
    await loadPickupPoints(pickupSchedule.value.id);
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  }
};

const doDelete = async () => {
  submitting.value = true;
  try {
    await admin.deleteSchedule(deleting.value.id);
    showDeleteConfirm.value = false;
    fetchData();
  } catch (e) {
    alert(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  } finally {
    submitting.value = false;
  }
};
// ─── Bulk Join Trip ────────────────────────────────────────
const showBulkJoinTrip = ref(false);
const bulkJoinTripSubmitting = ref(false);
const bulkJoinTripSelectedIds = ref([]);
const bulkJoinTripForm = reactive({
  enabled: true,
  price: null,
  seats: null,
});

const openBulkJoinTripModal = () => {
  bulkJoinTripForm.enabled = true;
  bulkJoinTripForm.price = null;
  bulkJoinTripForm.seats = null;
  bulkJoinTripSelectedIds.value = [];
  showBulkJoinTrip.value = true;
};

const bulkJoinTripSelectAll = () => {
  bulkJoinTripSelectedIds.value = (admin.schedules.data || []).map(s => s.id);
};

const bulkJoinTripToggleGroup = (group) => {
  const ids = group.schedules.map(s => s.id);
  const allSelected = ids.every(id => bulkJoinTripSelectedIds.value.includes(id));
  if (allSelected) {
    bulkJoinTripSelectedIds.value = bulkJoinTripSelectedIds.value.filter(id => !ids.includes(id));
  } else {
    const set = new Set(bulkJoinTripSelectedIds.value);
    ids.forEach(id => set.add(id));
    bulkJoinTripSelectedIds.value = [...set];
  }
};

const doBulkJoinTrip = async () => {
  if (bulkJoinTripForm.enabled && !bulkJoinTripForm.price && bulkJoinTripForm.price !== 0) {
    alert('กรุณาระบุราคาจอยทริป');
    return;
  }
  bulkJoinTripSubmitting.value = true;
  try {
    await admin.bulkUpdateSchedules(bulkJoinTripSelectedIds.value, {
      join_trip_enabled: bulkJoinTripForm.enabled,
      join_trip_price: bulkJoinTripForm.enabled ? bulkJoinTripForm.price : null,
      join_trip_seats: bulkJoinTripForm.enabled ? (bulkJoinTripForm.seats || null) : null,
    });
    showBulkJoinTrip.value = false;
    fetchData();
    toast.success(`${bulkJoinTripForm.enabled ? 'เปิด' : 'ปิด'}จอยทริปใน ${bulkJoinTripSelectedIds.value.length} รอบสำเร็จ`);
  } catch (e) {
    toast.error(apiErrorMessage(e, 'เกิดข้อผิดพลาด'));
  } finally {
    bulkJoinTripSubmitting.value = false;
  }
};

/**
 * ป้ายจำนวนคนจอย: "จองแล้ว 3 / 10 · ว่าง 7" หรือ "จองแล้ว 3 · ไม่จำกัด"
 * เมื่อแอดมินยังไม่ได้กำหนดเพดาน (join_trip_seats = null)
 */
const joinTripSeatLabel = (sch) => {
  const booked = Number(sch.join_trip_booked_seats || 0);
  if (sch.join_trip_seats === null || sch.join_trip_seats === undefined) {
    return `จองแล้ว ${booked} · ไม่จำกัด`;
  }
  const total = Number(sch.join_trip_seats);
  return `จองแล้ว ${booked}/${total} · ว่าง ${Math.max(0, total - booked)}`;
};

const toggleJoinTrip = async (sch) => {
  try {
    await admin.updateSchedule(sch.id, {
      join_trip_enabled: !sch.join_trip_enabled,
      join_trip_price: !sch.join_trip_enabled ? (sch.join_trip_price || sch.price || 0) : null
    });
    fetchData();
    toast.success(`${!sch.join_trip_enabled ? 'เปิด' : 'ปิด'}จอยทริปสำเร็จ`);
  } catch (e) {
    toast.error('ไม่สามารถเปลี่ยนสถานะจอยทริปได้');
  }
};

const toggleCharter = async (sch) => {
  try {
    await admin.updateSchedule(sch.id, { is_charter: !sch.is_charter });
    fetchData();
    toast.success(`${!sch.is_charter ? 'ตั้งเป็น' : 'ยกเลิก'}รอบเหมาสำเร็จ`);
  } catch (e) {
    toast.error('ไม่สามารถเปลี่ยนสถานะรอบเหมาได้');
  }
};

onMounted(async () => {
  loadOptions();
  await fetchData();

  // มาจากหน้าจัดการทริป (?trip=) — เปิดรอบของทริปนั้นให้เลย ไม่ต้องมาค้นชื่อซ้ำ
  const tripId = Number(route.query.trip);
  const group = tripId ? groupedByTrip.value.find((g) => g.trip_id === tripId) : null;
  if (group) openTripSchedules(group);

  // มาจากปุ่มลัดบนแดชบอร์ด (?new=1) — เปิดฟอร์มรอบใหม่ให้เลย ปุ่มลัดที่พามาจอด
  // หน้ารายการเฉย ๆ ไม่ได้ประหยัดอะไร ยังต้องกวาดตาหาปุ่ม "เพิ่มรอบ" อยู่ดี
  if (route.query.new) openForm(tripId ? { trip_id: tripId } : null);
});
</script>

<style scoped>
@import url('./admin-shared.css');

.slot-pill { display: inline-block; margin-top: 3px; padding: 1px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; }
.slot-pill--morning { background: #fef3c7; color: #92400e; }
.slot-pill--afternoon { background: #e0f2fe; color: #075985; }
.slot-pill--evening { background: #ede9fe; color: #5b21b6; }
.hotel-pill { background: #e0f2fe !important; color: #075985 !important; display: inline-flex; align-items: center; gap: 3px; }
.batch-slot-row { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; flex-wrap: wrap; }
.batch-slot-no { font-size: 12px; font-weight: 700; color: #6b7280; min-width: 56px; }

.btn-active {
  color: #059669 !important;
  background: #ecfdf5 !important;
  border-color: #a7f3d0 !important;
}
.btn-charter-active {
  color: #7c3aed !important;
  background: #f5f3ff !important;
  border-color: #ddd6fe !important;
}
.btn-inactive {
  color: #9ca3af !important;
  background: #f9fafb !important;
  border-color: #e5e7eb !important;
}

.manifest-summary {
  display: grid;
  grid-template-columns: 1fr 1fr 1fr;
  gap: 12px;
  margin-bottom: 20px;
}
.ms-item {
  background: #f9fafb;
  padding: 12px;
  border-radius: 10px;
  text-align: center;
  border: 1px solid #f3f4f6;
}
.ms-label {
  display: block;
  font-size: 11px;
  color: #6b7280;
  font-weight: 600;
  margin-bottom: 2px;
}
.ms-value {
  font-size: 18px;
  font-weight: 700;
  color: #111827;
}
.ms-join { background: #ecfdf5; border-color: #d1fae5; }
.ms-join .ms-value { color: #059669; }
.ms-total { background: #eff6ff; border-color: #dbeafe; }
.ms-total .ms-value { color: #2563eb; }

.permit-sign-summary {
  display: flex; align-items: center; flex-wrap: wrap; gap: 6px;
  background: #fffbeb; border: 1px solid #fde68a; color: #92400e;
  border-radius: 10px; padding: 10px 14px; margin: -8px 0 16px; font-size: 13px;
}
.permit-sign-summary .material-symbols-rounded { font-size: 18px; }
.p-permit { display: flex; align-items: center; gap: 6px; margin-top: 3px; font-size: 12px; }
.permit-ok { color: #047857; font-weight: 600; }
.permit-missing { color: #b45309; font-weight: 600; }
.permit-clear { border: 0; background: none; color: #9ca3af; font-size: 12px; text-decoration: underline; cursor: pointer; padding: 0; }
.permit-action {
  border: 1px solid #e5e7eb; background: #fff; color: #0f766e; font-size: 11.5px; font-weight: 600;
  border-radius: 999px; padding: 1px 8px; cursor: pointer;
}
.permit-action:disabled { opacity: .5; cursor: wait; }
.permit-copy-all {
  margin-left: auto; display: inline-flex; align-items: center; gap: 4px;
  border: 1px solid #fcd34d; background: #fff; color: #92400e; font-weight: 600; font-size: 12.5px;
  border-radius: 8px; padding: 4px 10px; cursor: pointer;
}
.permit-copy-all .material-symbols-rounded { font-size: 16px; }

.manifest-table-wrap {
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  overflow: hidden;
}
.manifest-table th { padding: 10px 16px; background: #f9fafb; }
.manifest-table td { padding: 10px 16px; font-size: 13px; }

.btn-manifest-text {
  color: #6366f1 !important;
  border-color: #c7d2fe !important;
  background: #f5f3ff !important;
  white-space: nowrap;
}
.btn-manifest-text:hover {
  background: #eef2ff !important;
  border-color: #a5b4fc !important;
}

.btn-manifest { color: #6366f1; }
.btn-manifest:hover { background: #eef2ff; border-color: #c7d2fe; }

.passenger-name-cell {
  display: flex;
  flex-direction: column;
}
.p-name { font-weight: 700; color: var(--color-text-dark); }
.p-nickname { font-size: 11px; color: var(--color-text-muted); }

.p-seats-pickup {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.p-seats, .p-pickup {
  display: flex;
  align-items: center;
  gap: 4px;
  font-size: 12px;
}
.p-pickup { color: var(--color-accent); font-weight: 600; }

.p-payment-info {
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.p-amount { font-size: 11px; color: var(--color-text-muted); }

.btn-view-details { color: var(--color-accent); }
.btn-view-details:hover { background: #e8f5ec; }

.passenger-details-body {
  padding: 20px;
}
.pd-section {
  margin-bottom: 24px;
}
.pd-section:last-child { margin-bottom: 0; }
.pd-title {
  font-size: 13px;
  font-weight: 700;
  color: var(--color-text-muted);
  text-transform: uppercase;
  margin-bottom: 12px;
  padding-bottom: 6px;
  border-bottom: 1px solid #f3f4f6;
}
.pd-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
}
.pd-item { display: flex; flex-direction: column; gap: 4px; }
.pd-item.full { grid-column: span 2; }
.pd-label { font-size: 11px; color: #6b7280; font-weight: 600; }
.pd-value { font-size: 14px; color: var(--color-text-dark); font-weight: 600; }

@media print {
  .admin-page > *:not(.modal-overlay),
  .modal-overlay:not(.show-manifest-overlay), /* We need a specific class for the open manifest modal during print */
  .modal-header button,
  .modal-footer,
  .action-btns,
  .btn-icon,
  .btn-sm,
  .page-header {
    display: none !important;
  }
  .modal-overlay { position: static; background: none; }
  .modal-card { width: 100% !important; max-width: none !important; box-shadow: none !important; border: none !important; }
  .modal-body { padding: 0 !important; }
  .data-table { border: 1px solid #000 !important; }
  .data-table th, .data-table td { border: 1px solid #000 !important; color: #000 !important; }
}

/* ── Accordion loading / empty ── */
.accordion-loading {
  display: flex;
  justify-content: center;
  padding: 48px;
}

.empty-card {
  text-align: center;
  padding: 48px;
  color: var(--color-text-muted);
  font-size: 14px;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 16px;
}

/* ── Trip group ── */
/* ── Trip cards grid ── */
.trip-cards-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(240px, 100%), 1fr));
  gap: 16px;
}

.trip-card {
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 16px;
  overflow: hidden;
  cursor: pointer;
  box-shadow: 0 4px 6px rgba(0,0,0,0.02);
  transition: transform 0.15s, box-shadow 0.15s, border-color 0.15s;
  display: flex;
  flex-direction: column;
}

.trip-card:hover {
  transform: translateY(-3px);
  box-shadow: 0 12px 22px rgba(0,0,0,0.08);
  border-color: var(--color-accent);
}

.trip-card-img {
  position: relative;
  width: 100%;
  aspect-ratio: 16 / 10;
  background: var(--color-sand);
  overflow: hidden;
}

.trip-card-img img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  transition: transform 0.3s;
}

.trip-card:hover .trip-card-img img {
  transform: scale(1.05);
}

.trip-card-img--ph {
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--color-text-muted);
}

.trip-card-img--ph .material-symbols-rounded {
  font-size: 44px;
  opacity: 0.4;
}

.trip-card-count {
  position: absolute;
  top: 10px;
  right: 10px;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 4px 10px;
  border-radius: 999px;
  background: rgba(0,0,0,0.6);
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  backdrop-filter: blur(4px);
}

.trip-card-body {
  padding: 14px 16px 16px;
  display: flex;
  flex-direction: column;
  gap: 8px;
  flex: 1;
}

.trip-card-title {
  font-size: 15px;
  font-weight: 700;
  color: var(--color-text-dark);
  margin: 0;
  line-height: 1.35;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.trip-card-next {
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--color-accent);
}

.trip-card-stats {
  display: flex;
  gap: 6px;
  margin-top: auto;
}

.tc-stat {
  font-size: 11.5px;
  font-weight: 700;
  padding: 3px 9px;
  border-radius: 999px;
}

.tc-open { background: #dcfce7; color: #15803d; }
.tc-full { background: #fee2e2; color: #b91c1c; }

/* ── Schedules modal (per-trip) ── */
/* selector ต้องชนะ .modal-xl (max-width 960px) ที่ประกาศทีหลังในไฟล์นี้ */
.modal-card.schedules-modal {
  max-width: 1600px;
  width: 97vw;
}

.smh-left {
  display: flex;
  align-items: center;
  gap: 14px;
  min-width: 0;
}

.smh-thumb {
  width: 52px;
  height: 52px;
  border-radius: 12px;
  object-fit: cover;
  flex-shrink: 0;
  border: 1px solid var(--color-sand-dark);
}

.schedules-modal-toolbar {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  padding: 14px 24px;
  border-bottom: 1px solid var(--color-sand-dark);
  background: var(--color-sand);
}

.schedules-modal-toolbar .toolbar-end {
  margin-left: auto;
}

.schedules-modal-body {
  padding: 0 !important;
  max-height: 70vh;
  overflow-y: auto;
}

.schedule-empty-row {
  padding: 28px 24px;
  text-align: center;
  color: var(--color-text-muted);
  font-size: 13px;
}

.btn-danger-sm {
  padding: 5px 12px;
  font-size: 12px;
  border-radius: 6px;
  border: 1px solid #fecaca;
  cursor: pointer;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-weight: 600;
  background: var(--color-white);
  color: #dc2626;
}
.btn-danger-sm:hover {
  background: #fef2f2;
  border-color: #fca5a5;
}

/* ── Inner schedule table ── */
.schedule-table-wrap {
  overflow-x: auto;
}

.schedule-inner-table {
  margin: 0;
  border-radius: 0;
  box-shadow: none;
  border: none;
}

.schedule-inner-table thead tr {
  background: #f9fafb;
}

.schedule-inner-table thead th {
  font-size: 11px;
  padding: 8px 12px;
  color: var(--color-text-muted);
}

.schedule-inner-table tbody td {
  padding: 10px 12px;
  font-size: 13px;
}

.text-muted-sm {
  font-size: 12px;
  color: #d1d5db;
}

.region-pill {
  display: inline-block;
  font-size: 10px;
  font-weight: 700;
  color: var(--color-accent);
  background: #e8f5ec;
  border: 1px solid #b7dfc5;
  border-radius: 20px;
  padding: 1px 7px;
}

.btn-copy {
  color: #2563eb;
}
.btn-copy:hover {
  background: #eff6ff;
  border-color: #bfdbfe;
}

.btn-clone {
  color: #7c3aed;
}
.btn-clone:hover {
  background: #f5f3ff;
  border-color: #c4b5fd;
}

.btn-move {
  color: #f59e0b;
}
.btn-move:hover {
  background: #fffbeb;
  border-color: #fcd34d;
}

/* ค้นหาทริปปลายทาง */

/* กลุ่มทริปปลายทาง — ทริปต้นทางเน้นให้เห็นชัด */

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

.copy-target-item.disabled {
  opacity: 0.5;
  cursor: not-allowed;
  background: #f3f4f6;
}

.modal-xl {
  max-width: 960px;
  width: 96vw;
}

.batch-section {
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  padding: 18px;
  margin-bottom: 18px;
  background: var(--color-white);
}

.date-rows {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.date-row {
  display: flex;
  align-items: center;
  gap: 8px;
}

.date-row-num {
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: var(--color-sand-dark);
  color: var(--color-text-mid);
  font-size: 11px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

/* Month separator row inside schedule table */
.month-sep-row td {
  background: var(--color-sand);
  padding: 7px 14px !important;
  border-top: 2px solid var(--color-sand-dark);
}
.month-sep-icon {
  font-size: 16px;
  vertical-align: middle;
  color: var(--color-accent);
  margin-right: 6px;
}
.month-sep-label {
  font-size: 13px;
  font-weight: 800;
  color: var(--color-text-dark);
  letter-spacing: .2px;
}
.month-sep-count {
  font-size: 11px;
  font-weight: 700;
  color: var(--color-text-muted);
  margin-left: 8px;
}

/* รอบที่ผ่านไปแล้ว — ทำให้ทึบลง เพื่อให้หาวันปัจจุบันได้ง่าย */
.month-sep-row.is-past td {
  background: #e9e9e9;
  border-top-color: #d4d4d4;
}
.month-sep-row.is-past .month-sep-icon,
.month-sep-row.is-past .month-sep-label {
  color: #8a8a8a;
}
.month-sep-past {
  font-size: 10px;
  font-weight: 700;
  color: #8a8a8a;
  background: #dcdcdc;
  border-radius: 999px;
  padding: 1px 7px;
  margin-left: 8px;
}
.schedule-inner-table tbody tr.row-past > td {
  background: #f1f1f1;
  color: #9a9a9a;
}
.schedule-inner-table tbody tr.row-past .type-tag,
.schedule-inner-table tbody tr.row-past .status-badge,
.schedule-inner-table tbody tr.row-past .region-pill,
.schedule-inner-table tbody tr.row-past .daytrip-pill,
.schedule-inner-table tbody tr.row-past .seats-info,
.schedule-inner-table tbody tr.row-past .action-btns {
  filter: grayscale(1);
  opacity: .55;
}
.schedule-inner-table tbody tr.row-past:hover > td {
  background: #eaeaea;
}
.schedule-inner-table tbody tr.row-past:hover .type-tag,
.schedule-inner-table tbody tr.row-past:hover .status-badge,
.schedule-inner-table tbody tr.row-past:hover .region-pill,
.schedule-inner-table tbody tr.row-past:hover .daytrip-pill,
.schedule-inner-table tbody tr.row-past:hover .seats-info,
.schedule-inner-table tbody tr.row-past:hover .action-btns {
  filter: none;
  opacity: 1;
}

/* รอบวันนี้ — เน้นให้เห็นชัด */
.schedule-inner-table tbody tr.row-today > td {
  background: #fffbeb;
}
.schedule-inner-table tbody tr.row-today > td:first-child {
  border-left: 3px solid var(--color-accent);
}
.today-pill {
  display: inline-block;
  font-size: 10px;
  font-weight: 800;
  color: #fff;
  background: var(--color-accent);
  border-radius: 999px;
  padding: 1px 7px;
  margin-left: 6px;
  vertical-align: middle;
}

/* คิวรอที่นั่ง — กดเพื่อดูรายชื่อคนที่รออยู่ */
.waitlist-pill {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  margin-top: 4px;
  padding: 2px 8px;
  border-radius: 999px;
  background: #eff6ff;
  color: #1d4ed8;
  border: 1px solid #bfdbfe;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  cursor: pointer;
}

.waitlist-pill:hover {
  background: #dbeafe;
}

/* Day-trip pill & toggle */
.daytrip-pill {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  padding: 2px 8px;
  border-radius: 999px;
  background: #fff7ed;
  color: #c2410c;
  border: 1px solid #fed7aa;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
}
.daytrip-toggle {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  font-weight: 600;
  color: #c2410c;
  cursor: pointer;
}
.daytrip-toggle input { accent-color: #ea580c; }

/* Batch: months-covered chip, generator, per-row month label */
.batch-months-chip {
  font-size: 11px;
  font-weight: 700;
  color: var(--color-accent);
  background: var(--color-sand);
  border: 1px solid var(--color-sand-dark);
  padding: 1px 8px;
  border-radius: 999px;
  margin-left: 6px;
}
.date-gen {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  padding: 10px 12px;
  margin-bottom: 12px;
  background: var(--color-sand);
  border: 1px dashed var(--color-sand-dark);
  border-radius: 8px;
}
.date-gen-label {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 12px;
  font-weight: 800;
  color: var(--color-text-dark);
}
.date-gen-field {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 12px;
  color: var(--color-text-mid);
}
.date-gen-field input[type="date"] { padding: 5px 8px; }
.date-row-month {
  font-size: 11px;
  font-weight: 700;
  color: var(--color-text-muted);
  white-space: nowrap;
  min-width: 96px;
}

.pickup-inline-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.pickup-inline-row {
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 10px 12px;
  background: var(--color-white);
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.pickup-inline-left,
.pickup-inline-right {
  display: flex;
  gap: 8px;
  align-items: center;
}

.pickup-inline-left input,
.pickup-inline-right input {
  min-width: 0;
}

.pickup-inline-empty {
  text-align: center;
  padding: 20px;
  color: var(--color-text-muted);
  font-size: 13px;
  border: 1px dashed #e5e7eb;
  border-radius: 8px;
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

.copy-target-search {
  margin-bottom: 8px;
}

.copy-target-search input {
  padding-right: 38px;
}

.copy-search-clear {
  position: absolute;
  right: 6px;
  top: 50%;
  transform: translateY(-50%);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  border: none;
  border-radius: 6px;
  background: transparent;
  color: var(--color-text-muted);
  cursor: pointer;
}

.copy-search-clear:hover {
  background: var(--color-sand);
}

.copy-target-search .copy-search-clear .material-symbols-rounded {
  position: static;
  transform: none;
  font-size: 18px;
}

.copy-hidden-note {
  font-size: 12px;
  color: #b45309;
  font-weight: 600;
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

.checkbox-filter {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  color: var(--color-text-mid);
  cursor: pointer;
  padding: 0 4px;
}

.checkbox-filter input[type="checkbox"] {
  accent-color: var(--color-accent);
  width: 15px;
  height: 15px;
}

.seats-info {
  display: flex;
  align-items: center;
  gap: 10px;
}

.seats-bar {
  width: 60px;
  height: 5px;
  background: var(--color-sand-dark);
  border-radius: 3px;
  overflow: hidden;
}

.seats-fill {
  height: 100%;
  background: var(--color-accent);
  border-radius: 3px;
  transition: width 0.3s;
}

.seats-text {
  font-size: 13px;
  color: var(--color-text-muted);
  font-weight: 600;
}

.btn-pickup {
  color: #7c3aed;
}
.btn-pickup:hover {
  background: #f5f3ff;
  border-color: #c4b5fd;
}

.modal-lg {
  max-width: 860px;
}

.modal-subtitle {
  font-size: 13px;
  color: var(--color-text-muted);
  margin: 2px 0 0;
}

.section-label {
  font-size: 13px;
  font-weight: 700;
  color: var(--color-text-mid);
  text-transform: uppercase;
  letter-spacing: 0.5px;
  margin: 0 0 14px;
}

.pickup-loading {
  display: flex;
  justify-content: center;
  padding: 30px;
}

/* ── Region-grouped pickup manager ── */
.pickup-region-section {
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  overflow: hidden;
  margin-bottom: 12px;
}

.pickup-region-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 14px;
  background: var(--color-sand);
  border-bottom: 1px solid var(--color-sand-dark);
}

.pickup-region-title {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  font-weight: 700;
  color: var(--color-accent);
}

.region-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--color-accent);
  flex-shrink: 0;
}

.pickup-region-count {
  font-size: 11px;
  font-weight: 600;
  color: var(--color-text-muted);
  background: var(--color-sand-dark);
  border-radius: 20px;
  padding: 1px 7px;
}

.pickup-region-body {
  background: var(--color-white);
}

.pickup-region-list {
  display: flex;
  flex-direction: column;
}

.pickup-region-empty {
  padding: 12px 16px;
  font-size: 12px;
  color: var(--color-text-muted);
  display: flex;
  align-items: center;
  gap: 6px;
}

/* ── Pickup item display row ── */
.pickup-item {
  border-bottom: 1px solid #f3f4f6;
}
.pickup-item:last-child {
  border-bottom: none;
}

.pickup-item-display {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 14px;
  gap: 12px;
}

.pid-thumb {
  width: 44px;
  height: 44px;
  border-radius: 8px;
  object-fit: cover;
  flex-shrink: 0;
  border: 1px solid var(--color-border, #e5e7eb);
}

.pid-left {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 3px;
  min-width: 0;
}

/* Pickup point image upload */
.pif-image-row {
  align-items: center;
  gap: 10px;
}
.pif-image-preview {
  position: relative;
  width: 56px;
  height: 56px;
  flex-shrink: 0;
}
.pif-image-preview img {
  width: 56px;
  height: 56px;
  border-radius: 8px;
  object-fit: cover;
  border: 1px solid var(--color-border, #e5e7eb);
}
.pif-image-remove {
  position: absolute;
  top: -6px;
  right: -6px;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  border: none;
  background: #dc2626;
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  padding: 0;
}
.pif-image-remove .material-symbols-rounded { font-size: 14px; }
.pif-image-upload {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 8px 14px;
  border-radius: 8px;
  border: 1px dashed var(--color-accent, #2563eb);
  color: var(--color-accent, #2563eb);
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
  background: rgba(37, 99, 235, 0.04);
}
.pif-image-upload .material-symbols-rounded { font-size: 18px; }
.pif-image-pick { display: inline-flex; align-items: center; justify-content: center; width: 34px; height: 34px; flex-shrink: 0; border-radius: 8px; border: 1px dashed var(--color-accent, #2563eb); color: var(--color-accent, #2563eb); background: rgba(37, 99, 235, 0.04); cursor: pointer; padding: 0; }
.pif-image-pick .material-symbols-rounded { font-size: 18px; }

/* Existing image picker grid */
.img-picker-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(140px, 100%), 1fr)); gap: 12px; }
.img-picker-item { position: relative; display: flex; flex-direction: column; padding: 0; border: 2px solid var(--color-sand-dark, #e5e7eb); border-radius: 12px; overflow: hidden; cursor: pointer; background: #fff; transition: border-color 0.15s, transform 0.15s; }
.img-picker-item:hover { transform: translateY(-2px); border-color: var(--color-accent, #2563eb); }
.img-picker-item.active { border-color: var(--color-accent, #2563eb); box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15); }
.img-picker-item img { width: 100%; height: 100px; object-fit: cover; display: block; }
.img-picker-label { font-size: 12px; font-weight: 600; color: var(--color-text-dark, #374151); padding: 6px 8px; text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

.pid-location {
  font-size: 13px;
  font-weight: 600;
  color: var(--color-text-dark);
  display: flex;
  align-items: center;
  gap: 6px;
}
.pid-location i { color: #dc2626; font-size: 11px; flex-shrink: 0; }

.pid-notes {
  font-size: 12px;
  color: var(--color-text-muted);
  display: flex;
  align-items: center;
  gap: 5px;
}
.pid-notes i { color: #f59e0b; font-size: 11px; flex-shrink: 0; }

.pid-right {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

.pid-price {
  font-size: 13px;
  font-weight: 700;
  color: var(--color-text-dark);
  white-space: nowrap;
}

.pid-time {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  font-size: 12.5px;
  font-weight: 800;
  color: var(--color-accent);
  background: #ecfdf5;
  border: 1px solid #a7f3d0;
  padding: 2px 8px;
  border-radius: 999px;
  white-space: nowrap;
}
.pid-time .material-symbols-rounded { font-size: 15px; }

.pid-map {
  color: var(--color-accent);
  font-size: 13px;
  text-decoration: none;
  padding: 4px;
  border-radius: 4px;
  transition: background 0.1s;
}
.pid-map:hover { background: #e8f5ec; }

/* ── Inline add/edit form (inside region body) ── */
.pickup-item-edit {
  padding: 12px 14px;
  background: var(--color-white);
  border-top: 1px dashed #d1fae5;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.pickup-item-add {
  border-top: 1px dashed #d1fae5;
}

.pif-row {
  display: flex;
  gap: 8px;
  align-items: center;
  flex-wrap: wrap;
}

.pif-location {
  flex: 2;
  min-width: 160px;
}

.pif-notes {
  flex: 1.5;
  min-width: 130px;
}

.pif-price-wrap {
  display: flex;
  align-items: center;
  gap: 4px;
  flex-shrink: 0;
}

.pif-baht {
  font-size: 13px;
  color: var(--color-text-muted);
  font-weight: 600;
}

.pif-price {
  width: 90px;
}

.pickup-time-hint {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0 0 16px;
  padding: 10px 14px;
  border-radius: 10px;
  background: var(--color-sand);
  color: var(--color-text-muted);
  font-size: 12.5px;
  line-height: 1.6;
}
.pickup-time-hint .material-symbols-rounded {
  font-size: 18px;
  color: var(--color-accent);
  flex-shrink: 0;
}

.pif-time-wrap {
  display: flex;
  align-items: center;
  gap: 5px;
  padding: 0 10px;
  border: 1px solid var(--color-border, #d1d5db);
  border-radius: 8px;
  background: var(--color-white);
  flex-shrink: 0;
}
.pif-time-wrap .material-symbols-rounded {
  font-size: 17px;
  color: var(--color-accent);
}
.pif-time {
  border: none !important;
  padding: 7px 0 !important;
  width: 96px;
  background: transparent;
}

.pif-map {
  flex: 2;
  min-width: 160px;
}

.pif-order {
  width: 70px;
  flex-shrink: 0;
}

.pif-actions {
  display: flex;
  gap: 8px;
  justify-content: flex-end;
}

/* คู่มือ "รอตรงไหน" */
.mg-box { display: flex; flex-direction: column; gap: 8px; padding: 12px; border-radius: 10px; border: 1px solid var(--color-border, #e5e7eb); background: rgba(0, 101, 101, 0.04); }
.mg-head { display: flex; gap: 8px; align-items: flex-start; }
.mg-head > .material-symbols-rounded { font-size: 20px; color: #006565; }
.mg-head b { display: block; font-size: 13.5px; }
.mg-head small { display: block; font-size: 12px; color: var(--color-muted, #6b7280); line-height: 1.5; }
.mg-input { width: 100%; min-width: 0; }
.mg-steps { display: flex; flex-direction: column; gap: 8px; }
.mg-step { display: flex; gap: 8px; align-items: center; }
.mg-step-n { flex-shrink: 0; width: 22px; height: 22px; border-radius: 11px; background: #006565; color: #fff; font-size: 12px; font-weight: 700; display: flex; align-items: center; justify-content: center; }
.mg-caption { flex: 1; }
.mg-add { align-self: flex-start; }
.mg-transit { display: flex; flex-direction: column; gap: 8px; padding-top: 4px; border-top: 1px dashed var(--color-border, #e5e7eb); }
.mg-transit-head { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; }
.mg-transit-head b { font-size: 13px; }
.mg-transit-head small { flex-basis: 100%; font-size: 12px; color: var(--color-muted, #6b7280); }
.mg-transit-row { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; }
.mg-transit-line { flex: 0 1 190px; min-width: 150px; }
.mg-transit-station { flex: 1 1 140px; width: auto; }
.mg-transit-short { flex: 0 0 84px; width: 84px; min-width: 0; }
.mg-rail { display: inline-flex; align-items: center; gap: 3px; padding: 1px 6px; border-radius: 5px; font-size: 11px; font-weight: 800; letter-spacing: 0.3px; line-height: 1.6; }
.mg-rail b { background: rgba(255, 255, 255, 0.92); color: #1f2937; border-radius: 3px; padding: 0 3px; font-size: 10.5px; }
.pid-transit { display: inline-flex; align-items: center; gap: 4px; margin-right: 6px; color: var(--color-text, #1f2937); font-weight: 600; }
.pid-guide { display: inline-flex; align-items: center; flex-wrap: wrap; gap: 4px; font-size: 12.5px; color: #006565; }
.pid-guide .material-symbols-rounded { font-size: 16px; }
.pid-guide-empty { color: var(--color-muted, #9ca3af); }
.pid-guide-sync { display: inline-flex; align-items: center; gap: 2px; margin-left: 4px; padding: 2px 8px; border-radius: 999px; border: 1px solid rgba(0, 101, 101, 0.35); background: #fff; color: #006565; font-size: 11.5px; font-weight: 600; cursor: pointer; }
.pid-guide-sync:disabled { opacity: 0.6; cursor: default; }
.pid-guide-sync .material-symbols-rounded { font-size: 14px; }

/* ── Template dropdown inside pickup manager header ── */
.template-dropdown {
  position: absolute;
  top: 100%;
  right: 0;
  z-index: 200;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  box-shadow: 0 8px 24px rgba(0,0,0,0.1);
  min-width: 220px;
  margin-top: 4px;
  overflow: hidden;
}

.template-dropdown-item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  font-size: 13px;
  color: var(--color-text-mid);
  cursor: pointer;
  transition: background 0.15s;
}
.template-dropdown-item:hover {
  background: var(--color-sand);
}

/* ── Template manager modal ── */
.tpl-card {
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  overflow: hidden;
  margin-bottom: 12px;
}

.tpl-card-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 14px;
  background: var(--color-sand);
  border-bottom: 1px solid var(--color-sand-dark);
  gap: 12px;
}

.tpl-card-title {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  font-weight: 700;
  color: var(--color-text-dark);
  min-width: 0;
  flex: 1;
}

.tpl-name-input {
  flex: 1;
  min-width: 0;
  font-weight: 700;
  font-size: 14px;
}

.tpl-count {
  font-size: 11px;
  font-weight: 600;
  color: var(--color-text-muted);
  background: var(--color-sand-dark);
  border-radius: 20px;
  padding: 1px 7px;
}

.tpl-card-body {
  background: var(--color-white);
  padding: 12px 14px;
}

.tpl-region-section {
  margin-bottom: 10px;
}

.tpl-region-label {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  font-weight: 700;
  color: var(--color-accent);
  text-transform: uppercase;
  margin-bottom: 6px;
}

.tpl-point-row {
  display: flex;
  gap: 6px;
  align-items: center;
  margin-bottom: 6px;
  flex-wrap: wrap;
}

.tpl-region-empty {
  font-size: 12px;
  color: #9ca3af;
  padding: 4px 0 4px 16px;
}

.tpl-points-preview {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.tpl-preview-item {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 13px;
  color: var(--color-text-mid);
  padding: 6px 8px;
  border-radius: 6px;
  background: #f9fafb;
}

/* ── Apply Template Modal sections ── */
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

.apply-tpl-list {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.apply-tpl-item {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: var(--color-text-mid);
  padding: 8px 10px;
  border-radius: 7px;
  border: 1px solid var(--color-sand-dark);
  cursor: pointer;
  transition: background 0.15s, border-color 0.15s;
}
.apply-tpl-item:hover {
  background: var(--color-sand);
}
.apply-tpl-item.selected {
  background: #e8f5ec;
  border-color: #b7dfc5;
}

.apply-mode-wrap {
  display: flex;
  gap: 10px;
}

.apply-mode-option {
  flex: 1;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border-radius: 8px;
  border: 1px solid var(--color-sand-dark);
  cursor: pointer;
  transition: background 0.15s, border-color 0.15s;
  font-size: 13px;
}
.apply-mode-option input { display: none; }
.apply-mode-option:hover { background: var(--color-sand); }
.apply-mode-option.active {
  background: #e8f5ec;
  border-color: var(--color-accent);
}
.apply-mode-option .material-symbols-rounded {
  font-size: 20px;
  color: var(--color-accent);
}

/* ── Page header action groups ── */
.page-actions {
  display: flex;
  align-items: center;
  gap: 12px;
}

.page-actions-secondary {
  display: flex;
  gap: 8px;
  align-items: center;
  padding-right: 12px;
  border-right: 1px solid #e5e7eb;
}

.page-actions-secondary .btn-secondary { text-decoration: none; }

/* ── Named status badges ── */
.badge-charter {
  background: #f5f3ff;
  color: #7c3aed;
  border: 1px solid #ddd6fe;
  font-size: 9px;
}

.badge-join-trip {
  background: #ecfdf5;
  color: #059669;
  border: 1px solid #a7f3d0;
  font-size: 9px;
}

.badge-flash-sale {
  background: #fff7ed;
  color: #ea580c;
  border: 1px solid #fed7aa;
  font-size: 9px;
}

.badge-flash-inactive {
  background: #f3f4f6;
  color: #9ca3af;
  border-color: #e5e7eb;
}

.icon-xs {
  font-size: 11px !important;
}

/* ── Action column dividers ── */
.action-divider {
  width: 1px;
  height: 18px;
  background: #e5e7eb;
  display: inline-block;
  flex-shrink: 0;
  border-radius: 1px;
}

/* ── ฟอร์มเพิ่ม/แก้ไขรอบ (sf-*) ── */
/* หัวและท้ายค้างอยู่กับที่ เลื่อนเฉพาะเนื้อหา — ปุ่มบันทึกจึงเห็นเสมอแม้ฟอร์มยาว */
.modal-card.sf-modal {
  max-width: 760px;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  box-shadow: none;
}

.sf-header {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 18px 24px;
  border-bottom: 1px solid #eeeeee;
  flex-shrink: 0;
}

.sf-header-icon {
  width: 40px;
  height: 40px;
  border-radius: 10px;
  background: #ecf5ef;
  color: var(--color-accent);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.sf-header-icon .material-symbols-rounded { font-size: 22px; }

.sf-header-text {
  flex: 1;
  min-width: 0;
}

.sf-header-text h2 {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
  color: #111827;
}

.sf-header-text p {
  margin: 2px 0 0;
  font-size: 13px;
  color: #6b7280;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.sf-form {
  display: flex;
  flex-direction: column;
  flex: 1;
  min-height: 0;
}

.sf-body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 8px 24px 24px;
  background: #fafafa;
}

/* ── Section ── */
.sf-section {
  background: #ffffff;
  border: 1px solid #ebebeb;
  border-radius: 14px;
  padding: 18px 20px 20px;
  margin-top: 16px;
}

.sf-section-head {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding-bottom: 14px;
  margin-bottom: 16px;
  border-bottom: 1px solid #f1f1f1;
}

.sf-section-icon {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: #f3f4f6;
  color: #374151;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.sf-section-icon .material-symbols-rounded { font-size: 18px; }

.sf-section-head h3 {
  margin: 0;
  font-size: 15px;
  font-weight: 700;
  color: #111827;
}

.sf-section-head p {
  margin: 2px 0 0;
  font-size: 12.5px;
  line-height: 1.55;
  color: #6b7280;
}

/* ── Label extras ── */
.sf-req { color: #dc2626; }

.sf-optional {
  font-size: 11.5px;
  font-weight: 500;
  color: #9ca3af;
  margin-left: 4px;
}

.sf-label-chip {
  display: inline-block;
  margin-left: 6px;
  padding: 1px 8px;
  border-radius: 999px;
  background: #ecf5ef;
  color: var(--color-accent);
  font-size: 11px;
  font-weight: 700;
}

.sf-help {
  margin: 2px 0 0;
  font-size: 12px;
  line-height: 1.5;
  color: #9ca3af;
}

.sf-help--block { margin-top: 12px; color: #6b7280; }
.flight-leg-zone { margin-top: 6px; }

.sf-preview {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 4px 6px;
  margin: 4px 0 0;
  padding: 8px 12px;
  border-radius: 8px;
  background: #f3f4f6;
  font-size: 12.5px;
  color: #4b5563;
}

.sf-preview .material-symbols-rounded { font-size: 16px; color: #6b7280; }
.sf-preview strong { color: #111827; font-weight: 700; }
.sf-preview--warn { align-items: flex-start; background: #fffbeb; color: #92400e; }
.sf-preview--warn .material-symbols-rounded { color: #d97706; }
.sf-preview--warn strong { color: #78350f; }
.rush-card { display: flex; gap: 12px; align-items: flex-start; margin: 0 0 16px; padding: 14px 16px; border: 1px solid var(--color-border, #E3E6E1); border-radius: 12px; background: #fff; color: var(--color-text, #1F2A24); }
.rush-card__icon { color: #d97706; font-size: 22px; }
.rush-card__body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6px; font-size: 13px; }
.rush-card__body > strong { font-size: 14px; }
.rush-card__body p { margin: 0; color: var(--color-text-muted, #5F7366); line-height: 1.5; }
.rush-card__points { margin: 0; padding-left: 18px; color: var(--color-text-muted, #5F7366); }
.rush-card__actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; margin-top: 4px; }
.rush-card__actions label { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 6px; font-weight: 600; }
.rush-card__input { width: 72px; padding: 4px 8px; border: 1px solid var(--color-border, #CDD2CB); border-radius: 8px; background: #fff; font: inherit; }

/* ── Segmented control (radio) ── */
.sf-seg {
  display: flex;
  gap: 4px;
  padding: 4px;
  background: #f3f4f6;
  border-radius: 10px;
}

.sf-seg label {
  position: relative;
  flex: 1;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 8px 12px;
  border-radius: 7px;
  font-size: 13px;
  font-weight: 600;
  color: #6b7280;
  cursor: pointer;
  text-align: center;
  transition: background 0.15s, color 0.15s;
  user-select: none;
}

.sf-seg label:hover { color: #111827; }

.sf-seg label.on {
  background: #ffffff;
  color: #111827;
  outline: 1px solid #e5e7eb;
}

.sf-seg label .material-symbols-rounded { font-size: 18px; }

.sf-seg input,
.sf-tiles input {
  position: absolute;
  opacity: 0;
  width: 1px;
  height: 1px;
  padding: 0;
  pointer-events: none;
}

.sf-seg label:has(input:focus-visible),
.sf-tiles label:has(input:focus-visible) {
  outline: 2px solid var(--color-accent);
  outline-offset: 1px;
}

.sf-seg--sm { padding: 3px; }
.sf-seg--sm label { padding: 5px 10px; font-size: 12px; white-space: nowrap; }
.sf-seg--sm label .material-symbols-rounded { font-size: 15px; }

/* ── Transport tiles ── */
.sf-tiles {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 8px;
}

.sf-tiles label {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 12px 8px;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  background: #ffffff;
  font-size: 13px;
  font-weight: 600;
  color: #4b5563;
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s, color 0.15s;
  user-select: none;
}

.sf-tiles label:hover { border-color: #cbd5e1; }

.sf-tiles label .material-symbols-rounded { font-size: 24px; color: #9ca3af; }

.sf-tiles label.on {
  border-color: var(--color-accent);
  background: #f3faf6;
  color: var(--color-accent);
}

.sf-tiles label.on .material-symbols-rounded { color: var(--color-accent); }

/* ── Inputs with prefix/suffix ── */
.sf-affix {
  display: flex;
  align-items: center;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  background: #ffffff;
  transition: border-color 0.15s;
  overflow: hidden;
}

.sf-affix:focus-within {
  border-color: #2d7a4f;
  box-shadow: 0 0 0 3px rgba(45, 122, 79, 0.08);
}

.sf-affix input,
.sf-affix input:focus {
  flex: 1;
  min-width: 0;
  border: 0;
  border-radius: 0;
  box-shadow: none;
}

.sf-affix > span {
  padding: 0 12px;
  font-size: 13px;
  font-weight: 600;
  color: #6b7280;
  white-space: nowrap;
}

.sf-affix--pre > span { padding-right: 0; }

/* ── Inline row (time + night-before + clear) ── */
.sf-inline {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px 16px;
}

.sf-inline .sf-time { width: 140px; }

.sf-check {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  cursor: pointer;
  font-weight: 600;
  color: #374151;
}

.sf-check input {
  width: 16px;
  height: 16px;
  padding: 0;
  accent-color: var(--color-accent);
}

.sf-check .material-symbols-rounded { font-size: 16px; color: #6366f1; }

.sf-link-btn {
  border: 0;
  background: none;
  padding: 0;
  font-size: 13px;
  font-weight: 600;
  color: #6b7280;
  text-decoration: underline;
  text-underline-offset: 3px;
  cursor: pointer;
}

.sf-link-btn:hover { color: #dc2626; }

/* ── Callout ── */
.sf-callout {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 8px 0 0;
  padding: 10px 12px;
  border-radius: 8px;
  font-size: 12.5px;
  line-height: 1.55;
}

.sf-callout .material-symbols-rounded { font-size: 17px; flex-shrink: 0; }

.sf-callout--info {
  background: #eff6ff;
  color: #1e40af;
}

.sf-callout--warn {
  background: #fffbeb;
  color: #92400e;
}

/* ── Status select tinted by value ── */
.form-group .sf-status-select { font-weight: 600; }
.form-group .sf-status-select.is-open { color: #15803d; }
.form-group .sf-status-select.is-closed { color: #4b5563; }
.form-group .sf-status-select.is-full { color: #b45309; }
.form-group .sf-status-select.is-cancelled { color: #b91c1c; }

/* ── Option rows with switch ── */
.sf-options {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.sf-section .form-auto-note + .sf-option { margin-top: 12px; }

.sf-option {
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  background: #ffffff;
  transition: border-color 0.15s, background 0.15s;
}

.sf-option.on {
  border-color: color-mix(in srgb, var(--opt) 45%, #ffffff);
}

.sf-option-head {
  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px 16px;
  cursor: pointer;
  user-select: none;
}

.sf-option-icon {
  width: 36px;
  height: 36px;
  border-radius: 9px;
  background: #f3f4f6;
  color: #6b7280;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  transition: background 0.15s, color 0.15s;
}

.sf-option-icon .material-symbols-rounded { font-size: 20px; }

.sf-option.on .sf-option-icon {
  background: var(--opt-bg);
  color: var(--opt);
}

.sf-option-text {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.sf-option-text strong {
  font-size: 14px;
  font-weight: 700;
  color: #111827;
}

.sf-option-text small {
  font-size: 12px;
  line-height: 1.5;
  color: #6b7280;
}

.sf-option-body {
  padding: 16px;
  border-top: 1px dashed #e5e7eb;
  background: #fcfcfc;
  border-radius: 0 0 12px 12px;
}

/* Switch — checkbox จริงซ่อนไว้ให้ v-model/คีย์บอร์ดยังใช้ได้ */
.sf-switch-input {
  position: absolute;
  opacity: 0;
  width: 1px;
  height: 1px;
  pointer-events: none;
}

.sf-switch {
  position: relative;
  width: 40px;
  height: 22px;
  border-radius: 999px;
  background: #d1d5db;
  flex-shrink: 0;
  transition: background 0.18s;
}

.sf-switch::after {
  content: '';
  position: absolute;
  top: 3px;
  left: 3px;
  width: 16px;
  height: 16px;
  border-radius: 50%;
  background: #ffffff;
  transition: transform 0.18s;
}

.sf-switch-input:checked + .sf-switch { background: var(--opt, var(--color-accent)); }
.sf-switch-input:checked + .sf-switch::after { transform: translateX(18px); }
.sf-switch-input:focus-visible + .sf-switch {
  outline: 2px solid var(--opt, var(--color-accent));
  outline-offset: 2px;
}

/* ── Footer ── */
.sf-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 14px 24px;
  border-top: 1px solid #eeeeee;
  background: #ffffff;
  flex-shrink: 0;
}

.sf-summary {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
  font-size: 13px;
  font-weight: 600;
  color: #4b5563;
}

.sf-summary .material-symbols-rounded { font-size: 18px; color: #9ca3af; }

.sf-summary > span:last-child {
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.sf-footer-actions {
  display: flex;
  gap: 10px;
  margin-left: auto;
}

.sf-notify {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  font-weight: 600;
  color: var(--color-accent);
  cursor: pointer;
  user-select: none;
  white-space: nowrap;
}
.sf-notify input { accent-color: var(--color-accent); width: 15px; height: 15px; }
.sf-notify .material-symbols-rounded { font-size: 18px; }
.sf-notify.is-off { color: #9ca3af; }

.notify-choices {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
  gap: 10px;
}
.notify-choice {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  cursor: pointer;
}
.notify-choice.is-active {
  border-color: var(--color-accent);
  background: var(--color-sand);
}
.notify-choice input { accent-color: var(--color-accent); margin-top: 3px; }
.notify-choice-text { display: flex; flex-direction: column; gap: 2px; }
.notify-choice-text strong { font-size: 14px; }
.notify-choice-text small { font-size: 12px; color: #6b7280; line-height: 1.5; }

.sf-footer-actions .material-symbols-rounded { font-size: 18px; }

/* ── ฟีเจอร์ที่ระบบคิดให้เอง — บอกว่ามันทำงานอยู่ ไม่ใช่ช่องให้กรอก ── */
.form-auto-note {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  padding: 12px 14px;
  border-radius: 12px;
  background: #f0fdfa;
  border: 1px solid #99f6e4;
  color: #0f766e;
}

.form-auto-note strong {
  display: block;
  font-size: 13px;
  font-weight: 700;
}

.form-auto-note p {
  margin: 2px 0 0;
  font-size: 12px;
  line-height: 1.6;
  color: #115e59;
}

/* ── Batch form toggles ── */
.form-toggle-label {
  display: flex;
  align-items: center;
  gap: 10px;
  cursor: pointer;
  user-select: none;
}

.form-toggle-label span {
  font-weight: 600;
  font-size: 14px;
  color: #1a1c1c;
}

.form-toggle-label input[type="checkbox"] {
  width: 16px;
  height: 16px;
  flex-shrink: 0;
}

.form-toggle-label--sm span {
  font-size: 13px;
}

.check-deposit     { accent-color: #0d9488; }
.check-join-trip   { accent-color: #0f766e; }

/* ── แผนการบิน (ขาบินซ้ำหลายแถว) ── */
.flight-legs {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 20px;
}

.sf-subhead {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  font-weight: 700;
  color: #374151;
}

.sf-count {
  padding: 1px 8px;
  border-radius: 999px;
  background: #f3f4f6;
  font-size: 11px;
  color: #6b7280;
}

.sf-empty {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 16px;
  border: 1px dashed #d1d5db;
  border-radius: 10px;
  font-size: 13px;
  color: #6b7280;
}

.sf-empty .material-symbols-rounded { font-size: 22px; color: #9ca3af; }

.flight-leg {
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  background: #fcfcfc;
  overflow: hidden;
}

.flight-leg-head {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px 10px 16px;
  border-bottom: 1px solid #eeeeee;
  background: #ffffff;
}

.flight-leg-no {
  font-size: 13px;
  font-weight: 700;
  color: #111827;
  margin-right: auto;
}

.flight-leg-head .sf-seg { flex: 0 0 auto; }

.flight-leg-grid { padding: 14px 16px 16px; }

.sf-icon-btn {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  background: #ffffff;
  color: #6b7280;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all 0.15s;
}

.sf-icon-btn .material-symbols-rounded { font-size: 18px; }

.sf-icon-btn--danger:hover {
  background: #fef2f2;
  border-color: #fca5a5;
  color: #dc2626;
}

.sf-add-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  width: 100%;
  padding: 10px;
  border: 1px dashed #cbd5e1;
  border-radius: 10px;
  background: #ffffff;
  color: var(--color-accent);
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.15s, border-color 0.15s;
}

.sf-add-btn:hover {
  background: #f3faf6;
  border-color: var(--color-accent);
}

.sf-add-btn .material-symbols-rounded { font-size: 18px; }

@media (max-width: 640px) {
  .sf-header { padding: 14px 16px; }
  .sf-body { padding: 4px 12px 16px; }
  .sf-section { padding: 16px 14px; border-radius: 12px; }
  .sf-tiles { grid-template-columns: repeat(2, 1fr); }
  .sf-seg { flex-wrap: wrap; }
  .sf-footer { padding: 12px 16px; flex-wrap: wrap; }
  .sf-summary { display: none; }
  .sf-notify { width: 100%; }
  .sf-footer-actions { width: 100%; }
  .sf-footer-actions > button { flex: 1; justify-content: center; }
  .flight-leg-head { flex-wrap: wrap; }
}

/* ── Batch feature toggle cards ── */
.batch-features-row {
  display: flex;
  flex-wrap: wrap;
  margin-top: 14px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  overflow: hidden;
}

.batch-feature-item {
  flex: 1;
  min-width: 170px;
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px 14px;
  border-right: 1px solid var(--color-sand-dark);
  background: #fafafa;
}

.batch-feature-item:last-child {
  border-right: none;
}

.batch-feature-input {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.input-label-inline {
  font-size: 12px;
  color: #6b7280;
  white-space: nowrap;
}

.input-sm-100 { width: 100px; }
.input-sm-80  { width: 80px; }
.input-sm-60  { width: 60px; }

.select-sm {
  font-size: 12px;
  padding: 5px 8px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  color: #374151;
  background: #fff;
  outline: none;
}

.select-sm:focus {
  border-color: var(--color-accent);
}

.badge-normal {
  background: #f3f4f6;
  color: #374151;
  font-size: 10px;
}

/* ─── Route editor (วาดเส้นทางเดินรถเอง) ─── */
.route-editor-hint {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 20px;
  font-size: 12.5px;
  color: var(--color-text-muted);
  border-bottom: 1px solid var(--color-border);
}
.route-editor-map {
  height: 56vh;
  min-height: 380px;
  width: 100%;
  z-index: 0;
}
.route-editor-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  padding: 12px 20px;
  border-top: 1px solid var(--color-border);
}
.route-editor-stats {
  display: flex;
  align-items: center;
  gap: 14px;
  font-size: 13px;
  color: var(--color-text-muted);
}
.route-badge-custom,
.route-badge-auto {
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
}
.route-badge-custom {
  background: #ecfdf5;
  color: #059669;
}
.route-badge-auto {
  background: #f3f4f6;
  color: #6b7280;
}
.route-editor-map :deep(.route-ref-pin) {
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: #475569;
  color: #fff;
  border: 2px solid #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 11px;
  font-weight: 800;
  box-shadow: 0 1px 4px rgba(0, 0, 0, 0.35);
}
.route-editor-map :deep(.route-ref-dest) {
  width: 26px;
  height: 26px;
  background: #111111;
}
.route-editor-map :deep(.route-vertex) {
  width: 14px;
  height: 14px;
  border-radius: 50%;
  background: #059669;
  border: 2.5px solid #fff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.4);
  cursor: grab;
}
.route-editor-map :deep(.route-vertex-first) {
  background: #2563eb;
}
.route-editor-map :deep(.route-vertex-last) {
  background: #dc2626;
}
/* ── ประเภทรถของรอบ (บัส/ตู้ คนละราคา) ── */
.ride-hint {
  display: flex;
  gap: 8px;
  align-items: flex-start;
  padding: 10px 12px;
  margin-bottom: 14px;
  border: 1px solid var(--color-border, #e5e7eb);
  border-radius: 10px;
  font-size: 12px;
  line-height: 1.7;
  color: var(--color-text-muted);
  background: var(--color-surface-2, #f9fafb);
}

.ride-empty {
  padding: 16px;
  font-size: 12px;
  color: var(--color-text-muted);
  text-align: center;
}

.ride-item,
.ride-add {
  border: 1px solid var(--color-border, #e5e7eb);
  border-radius: 12px;
  padding: 12px;
  margin-bottom: 10px;
}

.ride-add {
  border-style: dashed;
}

.ride-item-off {
  opacity: 0.55;
}

.ride-item-grid {
  display: grid;
  grid-template-columns: 1.4fr 0.8fr 0.9fr 0.8fr 1fr 0.7fr 1.2fr 0.7fr;
  gap: 10px;
}

.ride-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.ride-field > span {
  font-size: 11px;
  font-weight: 700;
  color: var(--color-text-muted);
}

.ride-field input[type='text'],
.ride-field input[type='number'],
.ride-field select {
  width: 100%;
  padding: 7px 9px;
  border: 1px solid var(--color-border, #e5e7eb);
  border-radius: 8px;
  font-size: 13px;
  font-family: inherit;
}

.ride-field-toggle {
  align-items: flex-start;
}

.ride-field-toggle input[type='checkbox'] {
  width: 18px;
  height: 18px;
  margin-top: 5px;
}

.ride-item-foot {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-top: 10px;
}

.ride-price {
  font-size: 12px;
  color: var(--color-text-muted);
}

@media (max-width: 900px) {
  .ride-item-grid {
    grid-template-columns: 1fr 1fr;
  }
}

/* ── เหตุสุดวิสัย ── */
.badge-force-majeure {
  background: #fffbeb;
  color: #b45309;
  border: 1px solid #fde68a;
  font-size: 9px;
  cursor: pointer;
}
.btn-force-majeure {
  color: #d97706;
}
.btn-force-majeure:hover {
  background: #fffbeb;
  border-color: #fcd34d;
}
.btn-compensate {
  color: #2d7a4f;
}
.btn-compensate:hover {
  background: #f0f7f3;
  border-color: #a7d3b8;
}
/* มือถือ: ปุ่มเพิ่มรอบขึ้นก่อนเต็มแถว ปุ่มรองเรียงเป็นตารางสองช่อง
   (เดิมเรียงแถวเดียวจนตัวหนังสือแตกเป็นคำ ๆ และปุ่มหลักหลุดขอบจอ) */
@media (max-width: 640px) {
  .page-actions {
    flex-direction: column-reverse;
    align-items: stretch;
    width: 100%;
  }

  .page-actions > .btn-primary {
    justify-content: center;
  }

  .page-actions-secondary {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    padding-right: 0;
    border-right: none;
  }

  .page-actions-secondary .btn-secondary {
    justify-content: center;
    padding: 9px 10px;
    font-size: 13px;
  }
}
</style>
