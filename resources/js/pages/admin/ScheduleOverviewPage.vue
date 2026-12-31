<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <span class="material-symbols-rounded">event_seat</span>
          ตารางรอบและที่นั่งว่าง
        </h1>
        <p class="page-subtitle">
          ดูภาพรวมรอบเดินทาง สถานะการจอง ที่นั่งว่าง จุดรับ และผังที่นั่งสำหรับแจ้งลูกค้า
        </p>
      </div>
      <div class="header-actions">
        <span v-if="lastUpdated" class="last-updated">อัปเดตล่าสุด {{ lastUpdated }}</span>
        <button class="btn-secondary" :disabled="!visibleManifestCount" @click="exportVisibleInsurancePdf">
          <span class="material-symbols-rounded">picture_as_pdf</span>
          PDF รายชื่อประกัน
        </button>
        <button class="btn-secondary" :disabled="!visibleManifestCount" @click="exportVisibleCsv">
          <span class="material-symbols-rounded">table_view</span>
          Excel รายชื่อ
        </button>
        <button class="btn-secondary" :disabled="admin.loading" @click="fetchData">
          <span class="material-symbols-rounded" :class="{ 'animate-spin': admin.loading }">refresh</span>
          {{ admin.loading ? 'กำลังโหลด' : 'รีเฟรช' }}
        </button>
      </div>
    </div>

    <div class="summary-grid">
      <div class="summary-card">
        <span class="summary-icon material-symbols-rounded">calendar_month</span>
        <div>
          <span class="summary-label">รอบที่แสดง</span>
          <strong class="summary-value">{{ visibleStats.totalSchedules }}</strong>
        </div>
      </div>
      <div class="summary-card">
        <span class="summary-icon people material-symbols-rounded">groups</span>
        <div>
          <span class="summary-label">ผู้เดินทางรวม</span>
          <strong class="summary-value">{{ visibleStats.totalPassengers }} คน</strong>
          <span class="summary-subvalue">{{ formatCurrency(visibleStats.totalAmount) }}</span>
        </div>
      </div>
      <div class="summary-card">
        <span class="summary-icon seats material-symbols-rounded">airline_seat_recline_normal</span>
        <div>
          <span class="summary-label">ที่นั่งว่างรวม</span>
          <strong class="summary-value">{{ visibleStats.availableSeats }}</strong>
        </div>
      </div>
      <div class="summary-card">
        <span class="summary-icon warning material-symbols-rounded">priority_high</span>
        <div>
          <span class="summary-label">ต้องติดตาม</span>
          <strong class="summary-value">{{ visibleStats.attentionSchedules }}</strong>
          <span class="summary-subvalue">ใกล้เต็มหรือเต็ม</span>
        </div>
      </div>
      <div class="summary-card">
        <span class="summary-icon money material-symbols-rounded">payments</span>
        <div>
          <span class="summary-label">ทริปปกติ</span>
          <strong class="summary-value">{{ visibleStats.regularPassengers }} คน</strong>
          <span class="summary-subvalue">{{ formatCurrency(visibleStats.regularAmount) }}</span>
        </div>
      </div>
      <div class="summary-card">
        <span class="summary-icon join material-symbols-rounded">group_add</span>
        <div>
          <span class="summary-label">จอยทริป</span>
          <strong class="summary-value">{{ visibleStats.joinTripPassengers }} คน</strong>
          <span class="summary-subvalue">{{ formatCurrency(visibleStats.joinTripAmount) }}</span>
        </div>
      </div>
    </div>

    <div class="filters-panel">
      <div class="filters-bar overview-filters">
        <div class="filter-field search-field">
          <span class="filter-label">ค้นหา</span>
          <div class="search-box wide">
          <span class="material-symbols-rounded">search</span>
          <input v-model.trim="filters.search" placeholder="ค้นหาชื่อทริป ยานพาหนะ หรือจุดรับ..." />
          </div>
        </div>

        <label class="filter-field">
          <span class="filter-label">สถานะ</span>
          <select v-model="filters.status" aria-label="สถานะรอบเดินทาง">
            <option value="">ทุกสถานะ</option>
            <option value="open">เปิดรับจอง</option>
            <option value="full">เต็ม</option>
            <option value="closed">ปิด</option>
            <option value="cancelled">ยกเลิก</option>
          </select>
        </label>

        <label class="filter-field">
          <span class="filter-label">ภูมิภาค</span>
          <select v-model="filters.region" aria-label="ภูมิภาค">
            <option value="">ทุกภูมิภาค</option>
            <option v-for="region in regionOptions" :key="region.value" :value="region.value">
              {{ region.label }}
            </option>
          </select>
        </label>

        <label class="filter-field">
          <span class="filter-label">ช่วงวันที่</span>
          <select v-model="filters.dateRange" aria-label="ช่วงวันที่">
            <option value="upcoming">กำลังจะถึง</option>
            <option value="today">วันนี้</option>
            <option value="week">7 วันข้างหน้า</option>
            <option value="month">30 วันข้างหน้า</option>
            <option value="all">ทั้งหมดที่โหลดมา</option>
          </select>
        </label>

        <label class="filter-field">
          <span class="filter-label">เรียงตาม</span>
          <select v-model="filters.sortBy" aria-label="เรียงลำดับ">
            <option value="date">วันเดินทางเร็วสุด</option>
            <option value="available">ที่นั่งว่างน้อยสุด</option>
            <option value="booked">จองมากสุด</option>
            <option value="price">ราคาต่ำสุด</option>
          </select>
        </label>

        <label class="toggle-filter" :class="{ active: filters.attentionOnly }">
          <input v-model="filters.attentionOnly" type="checkbox" />
          <span class="material-symbols-rounded">priority_high</span>
          ต้องติดตาม
        </label>

        <label class="toggle-filter" :class="{ active: filters.withPassengersOnly }">
          <input v-model="filters.withPassengersOnly" type="checkbox" />
          <span class="material-symbols-rounded">shield_person</span>
          มีรายชื่อ
        </label>

        <button class="btn-secondary compact" :disabled="!hasActiveFilters" @click="resetFilters">
          <span class="material-symbols-rounded">filter_alt_off</span>
          ล้างตัวกรอง
        </button>
      </div>

      <div class="filter-footnote">
        แสดง {{ visibleStats.totalSchedules }} จาก {{ allStats.totalSchedules }} รอบ
        <span v-if="visibleStats.totalSchedules">
          รวม {{ visibleStats.totalTrips }} ทริปใน {{ visibleStats.totalRegions }} ภูมิภาค · เปิดรับจอง {{ visibleStats.openSchedules }} รอบ
        </span>
      </div>

      <div v-if="activeFilterChips.length" class="active-filter-list" aria-label="ตัวกรองที่ใช้งานอยู่">
        <button
          v-for="chip in activeFilterChips"
          :key="chip.key"
          class="filter-chip"
          type="button"
          @click="removeFilter(chip.key)"
        >
          <span>{{ chip.label }}</span>
          <span class="material-symbols-rounded">close</span>
        </button>
      </div>
    </div>

    <div v-if="admin.loading && !schedules.length" class="loading-state">
      <div class="spinner"></div>
    </div>

    <div v-else class="overview-container">
      <div v-if="admin.error" class="alert-card">
        <span class="material-symbols-rounded">error</span>
        <span>{{ admin.error }}</span>
      </div>

      <div v-if="!groupedDaySchedules.length" class="empty-card overview-empty">
        <span class="material-symbols-rounded">event_busy</span>
        <p v-if="hasActiveFilters">ไม่พบรอบเดินทางที่ตรงกับเงื่อนไข</p>
        <p v-else>ไม่พบข้อมูลรอบเดินทางในระบบขณะนี้</p>
        <button v-if="hasActiveFilters" class="btn-secondary compact" type="button" @click="resetFilters">
          <span class="material-symbols-rounded">filter_alt_off</span>
          ล้างตัวกรอง
        </button>
      </div>

      <section v-for="day in groupedDaySchedules" :key="day.date_key" class="day-block">
        <div class="day-header">
          <div class="day-title">
            <span class="material-symbols-rounded">calendar_month</span>
            <div>
              <h2>{{ day.date_label }}</h2>
              <p>{{ day.trips.length }} ทริป, {{ day.schedule_count }} รอบ, {{ day.region_count }} ภูมิภาค</p>
            </div>
          </div>
          <div class="day-metrics">
            <span>รวม {{ day.total_passengers }} คน</span>
            <span>ปกติ {{ day.regular_passengers }} คน</span>
            <span>จอยทริป {{ day.join_trip_passengers }} คน</span>
            <span>ว่าง {{ day.available_seats }} ที่</span>
          </div>
        </div>

        <div v-for="trip in day.trips" :key="`${day.date_key}-${trip.trip_id}`" class="trip-section">
          <div class="trip-section-header">
            <div class="tsh-info">
              <h3 class="tsh-title">{{ trip.trip_title }}</h3>
              <span class="tsh-badge" :class="`badge-${trip.trip_type || 'other'}`">
                {{ trip.trip_type_label }}
              </span>
            </div>
            <div class="tsh-count">
              {{ trip.schedules.length }} รอบ
              <span>ว่าง {{ trip.available_seats }}/{{ trip.total_seats }}</span>
              <span>ไป {{ trip.total_passengers }} คน · {{ formatCurrency(trip.total_amount) }}</span>
              <button
                class="btn-export-mini"
                :disabled="!trip.total_passengers"
                title="ส่งออกรายชื่อทุกรอบของทริปนี้เป็น Excel"
                @click="exportTripCsv(trip)"
              >
                <span class="material-symbols-rounded">table_view</span>
                Excel
              </button>
            </div>
          </div>

          <div class="schedule-grid">
            <article
              v-for="sch in trip.schedules"
              :key="sch.id"
              class="schedule-card"
              :class="cardClasses(sch)"
            >
              <div class="card-header">
                <div class="card-badges">
                  <span class="status-badge" :class="`status-${sch.status}`">
                    {{ statusLabels[sch.status] || sch.status || '-' }}
                  </span>
                  <span class="availability-badge" :class="availabilityClass(sch)">
                    {{ availabilityLabel(sch) }}
                  </span>
                </div>
                <span class="sch-price">{{ formatCurrency(sch.price) }}</span>
              </div>

              <div class="sch-dates">
                <div class="date-item">
                  <span class="material-symbols-rounded">calendar_today</span>
                  <div class="date-info">
                    <span class="d-label">วันเดินทาง</span>
                    <span class="d-value">{{ formatDate(sch.start) }}</span>
                  </div>
                </div>
                <div class="date-item">
                  <span class="material-symbols-rounded">event_repeat</span>
                  <div class="date-info">
                    <span class="d-label">วันกลับ</span>
                    <span class="d-value">{{ sch.end && sch.end !== sch.start ? formatDate(sch.end) : 'วันเดียวกัน' }}</span>
                  </div>
                </div>
              </div>

              <div class="info-row">
                <span class="material-symbols-rounded">{{ transportIcon(sch.transport_type) }}</span>
                <span>{{ sch.vehicle || transportLabels[sch.transport_type] || 'ไม่ระบุพาหนะ' }}</span>
              </div>

              <div class="staff-row" :class="{ empty: !scheduleStaff(sch).length }">
                <span class="material-symbols-rounded">badge</span>
                <div v-if="scheduleStaff(sch).length" class="staff-chips">
                  <span v-for="st in scheduleStaff(sch)" :key="st.id" class="staff-chip" :title="st.phone || st.name">
                    {{ staffDisplayName(st) }}
                  </span>
                </div>
                <span v-else class="staff-empty-text">ยังไม่มีสตาฟประจำรอบ</span>
              </div>

              <div class="seats-box">
                <div class="seats-header">
                  <span>ที่นั่ง</span>
                  <strong :class="seatTextClass(sch)">
                    ว่าง {{ safeNumber(sch.available_seats) }} / {{ safeNumber(sch.total_seats) }}
                  </strong>
                </div>
                <div class="progress-track" :aria-label="`จองแล้ว ${safeNumber(sch.booked_seats)} จาก ${safeNumber(sch.total_seats)} ที่นั่ง`">
                  <div class="progress-fill" :class="progressClass(sch)" :style="{ width: seatFillWidth(sch) }"></div>
                </div>
                <div class="seat-breakdown">
                  <span>จองแล้ว {{ safeNumber(sch.booked_seats) }}</span>
                  <span>ยืนยัน {{ safeNumber(sch.confirmed_bookings) }}</span>
                  <span>รอดำเนินการ {{ safeNumber(sch.pending_bookings) }}</span>
                </div>
              </div>

              <div class="booking-summary-grid">
                <div class="booking-summary-card">
                  <span class="booking-summary-label">ทริปปกติ</span>
                  <strong>{{ getRegularPassengers(sch) }} คน</strong>
                  <span>{{ formatCurrency(getRegularAmount(sch)) }}</span>
                </div>
                <div class="booking-summary-card join">
                  <span class="booking-summary-label">จอยทริป</span>
                  <strong>{{ getJoinTripPassengers(sch) }} คน</strong>
                  <span>{{ formatCurrency(getJoinTripAmount(sch)) }}</span>
                </div>
              </div>

              <div class="manifest-preview">
                <div class="manifest-preview-head">
                  <div>
                    <span class="manifest-kicker">รายชื่อผู้เดินทาง</span>
                    <strong>{{ schedulePassengerCount(sch) }} คน</strong>
                  </div>
                  <div class="manifest-preview-actions">
                    <button
                      class="btn-export-mini"
                      :disabled="!schedulePassengerCount(sch)"
                      @click="exportScheduleInsurancePdf(sch)"
                    >
                      <span class="material-symbols-rounded">picture_as_pdf</span>
                      PDF ประกัน
                    </button>
                    <button
                      class="btn-export-mini"
                      :disabled="!schedulePassengerCount(sch)"
                      @click="exportScheduleCsv(sch)"
                    >
                      <span class="material-symbols-rounded">table_view</span>
                      Excel
                    </button>
                    <button v-if="sch.border_pass_count" class="btn-export-mini" @click="openBorderPass(sch)">
                      <span class="material-symbols-rounded">badge</span>
                      Border Pass {{ sch.border_pass_count }}
                    </button>
                    <button v-if="hasRoundDocuments(sch)" class="btn-export-mini docs" @click="openRoundDocs(sch)">
                      <span class="material-symbols-rounded">folder_open</span>
                      เอกสาร
                      <span v-if="sch.permit_unsigned_count" class="docs-badge">ยังไม่เซ็น {{ sch.permit_unsigned_count }}</span>
                    </button>
                  </div>
                </div>

                <div v-if="schedulePassengers(sch).length" class="manifest-name-list">
                  <div v-for="person in schedulePassengers(sch).slice(0, 6)" :key="person.id" class="manifest-name-row">
                    <span class="manifest-type-dot" :class="{ join: person.booking_type === 'join_trip' }"></span>
                    <span class="manifest-person-name">{{ fullPassengerName(person) }}</span>
                    <span class="manifest-person-meta">
                      {{ person.booking_type_label }}
                      <template v-if="person.seat_labels?.length"> · ที่นั่ง {{ person.seat_labels.join(', ') }}</template>
                    </span>
                  </div>
                  <div v-if="schedulePassengerCount(sch) > 6" class="manifest-more">
                    และอีก {{ schedulePassengerCount(sch) - 6 }} คน
                  </div>
                </div>
                <div v-else class="manifest-empty">
                  ยังไม่มีรายชื่อผู้เดินทางในรอบนี้
                </div>
              </div>

              <div v-if="sch.pickup_points?.length" class="pickup-preview">
                <div class="pickup-title">
                  <span class="material-symbols-rounded">location_on</span>
                  จุดรับ {{ sch.pickup_points.length }} จุด
                </div>
                <div class="pickup-list">
                  <span v-for="pt in sch.pickup_points.slice(0, 3)" :key="pt.id" class="pickup-pill">
                    {{ pt.region_label || regionLabels[pt.region] || pt.pickup_location }}
                  </span>
                  <span v-if="sch.pickup_points.length > 3" class="pickup-more">
                    +{{ sch.pickup_points.length - 3 }}
                  </span>
                </div>
              </div>

              <div v-else class="pickup-preview muted">
                <span class="material-symbols-rounded">location_off</span>
                ยังไม่มีจุดรับ
              </div>

              <div class="card-actions">
                <button class="btn-view-details" @click="openDetails(sch)">
                  <span class="material-symbols-rounded">info</span>
                  ดูรายละเอียด
                </button>
                <button class="btn-view-seats" :disabled="sch.status === 'cancelled'" @click="viewSeatLayout(sch)">
                  <span class="material-symbols-rounded">grid_view</span>
                  ดูผัง
                </button>
              </div>
            </article>
          </div>
        </div>
      </section>
    </div>

    <div class="modal-overlay" v-if="selectedSchedule && activeModal === 'details'" @click.self="closeModal">
      <div class="modal-card detail-modal">
        <div class="detail-header">
          <div class="detail-heading">
            <div class="detail-badges">
              <span class="status-badge" :class="`status-${selectedSchedule.status}`">
                {{ statusLabels[selectedSchedule.status] || '-' }}
              </span>
              <span class="availability-badge" :class="availabilityClass(selectedSchedule)">
                {{ availabilityLabel(selectedSchedule) }}
              </span>
              <span class="tsh-badge" :class="`badge-${selectedSchedule.trip_type || 'other'}`">
                {{ tripTypeLabels[selectedSchedule.trip_type] || 'อื่น ๆ' }}
              </span>
            </div>
            <h2 class="modal-title">{{ selectedSchedule.trip_title }}</h2>
            <div class="detail-meta">
              <span>
                <span class="material-symbols-rounded">calendar_month</span>
                {{ scheduleDateRange(selectedSchedule) }}
              </span>
              <span>
                <span class="material-symbols-rounded">{{ transportIcon(selectedSchedule.transport_type) }}</span>
                {{ selectedSchedule.vehicle || transportLabels[selectedSchedule.transport_type] || 'ไม่ระบุพาหนะ' }}
              </span>
              <span>
                <span class="material-symbols-rounded">public</span>
                {{ regionLabels[selectedSchedule.trip_region] || 'ไม่ระบุภาค' }}
              </span>
              <span>
                <span class="material-symbols-rounded">sell</span>
                {{ formatCurrency(selectedSchedule.price) }} / คน
              </span>
              <span class="detail-meta-id">รหัสรอบ #{{ selectedSchedule.id }}</span>
            </div>
          </div>
          <button class="modal-close" @click="closeModal">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>

        <div class="detail-kpis">
          <div class="kpi-tile">
            <span class="kpi-label">ที่นั่งว่าง</span>
            <strong class="kpi-value" :class="seatTextClass(selectedSchedule)">
              {{ safeNumber(selectedSchedule.available_seats) }}<em>/ {{ safeNumber(selectedSchedule.total_seats) }}</em>
            </strong>
            <div class="progress-track">
              <div class="progress-fill" :class="progressClass(selectedSchedule)" :style="{ width: seatFillWidth(selectedSchedule) }"></div>
            </div>
          </div>
          <div class="kpi-tile">
            <span class="kpi-label">ผู้เดินทาง</span>
            <strong class="kpi-value">{{ getTotalPassengers(selectedSchedule) }}<em>คน</em></strong>
            <span class="kpi-sub">
              ปกติ {{ getRegularPassengers(selectedSchedule) }} · จอยทริป {{ getJoinTripPassengers(selectedSchedule) }}
            </span>
          </div>
          <div class="kpi-tile">
            <span class="kpi-label">การจอง</span>
            <strong class="kpi-value">
              {{ safeNumber(selectedSchedule.confirmed_bookings) + safeNumber(selectedSchedule.pending_bookings) }}<em>รายการ</em>
            </strong>
            <span class="kpi-sub">
              ยืนยัน {{ safeNumber(selectedSchedule.confirmed_bookings) }} · รอ {{ safeNumber(selectedSchedule.pending_bookings) }}
            </span>
          </div>
          <div class="kpi-tile">
            <span class="kpi-label">ยอดเงินรวม</span>
            <strong class="kpi-value money-value">{{ formatCurrency(getTotalAmount(selectedSchedule)) }}</strong>
            <span class="kpi-sub">ค่าทริป {{ formatCurrency(getTripOnlyAmount(selectedSchedule)) }}</span>
          </div>
          <div class="kpi-tile">
            <span class="kpi-label">ค่าเช่าอุปกรณ์</span>
            <strong class="kpi-value rental-value">{{ formatCurrency(getRentalsAmount(selectedSchedule)) }}</strong>
            <span class="kpi-sub">
              {{ scheduleRentalsItemCount(selectedSchedule) }} ชิ้น · กำไรเต็มจำนวน
            </span>
          </div>
          <div class="kpi-tile">
            <span class="kpi-label">ค้างชำระ</span>
            <strong class="kpi-value" :class="{ 'text-low': detailPayments.outstanding > 0 }">
              {{ formatCurrency(detailPayments.outstanding) }}
            </strong>
            <span class="kpi-sub">
              {{ detailPayments.unpaidBookings ? `${detailPayments.unpaidBookings} รายการยังไม่ครบ` : 'ชำระครบทุกรายการ' }}
            </span>
          </div>
        </div>

        <nav class="detail-tabs" role="tablist">
          <button
            v-for="tab in detailTabs"
            :key="tab.key"
            class="detail-tab"
            :class="{ active: detailTab === tab.key }"
            type="button"
            role="tab"
            :aria-selected="detailTab === tab.key"
            @click="detailTab = tab.key"
          >
            <span class="material-symbols-rounded">{{ tab.icon }}</span>
            {{ tab.label }}
            <span v-if="tab.count !== null" class="tab-count">{{ tab.count }}</span>
          </button>
        </nav>

        <div class="detail-body">
          <!-- ── ภาพรวม ─────────────────────────────────────────── -->
          <section v-if="detailTab === 'overview'" class="detail-panel overview-panel">
            <div class="panel-card">
              <h3 class="panel-title">
                <span class="material-symbols-rounded">info</span>
                ข้อมูลรอบเดินทาง
              </h3>
              <dl class="spec-list">
                <div class="spec-row">
                  <dt>ทริป</dt>
                  <dd>{{ selectedSchedule.trip_title }}</dd>
                </div>
                <div class="spec-row">
                  <dt>ประเภททริป</dt>
                  <dd>{{ tripTypeLabels[selectedSchedule.trip_type] || 'อื่น ๆ' }}</dd>
                </div>
                <div class="spec-row">
                  <dt>ภูมิภาค</dt>
                  <dd>{{ regionLabels[selectedSchedule.trip_region] || 'ไม่ระบุภาค' }}</dd>
                </div>
                <div class="spec-row">
                  <dt>สถานะรอบ</dt>
                  <dd>
                    <span class="status-badge" :class="`status-${selectedSchedule.status}`">
                      {{ statusLabels[selectedSchedule.status] || '-' }}
                    </span>
                  </dd>
                </div>
                <div class="spec-row">
                  <dt>วันเดินทาง</dt>
                  <dd>{{ formatDate(selectedSchedule.start, 'long') }}</dd>
                </div>
                <div class="spec-row">
                  <dt>วันกลับ</dt>
                  <dd>{{ selectedSchedule.end ? formatDate(selectedSchedule.end, 'long') : '-' }}</dd>
                </div>
                <div class="spec-row">
                  <dt>ระยะเวลา</dt>
                  <dd>{{ tripDurationDays(selectedSchedule) }} วัน</dd>
                </div>
                <div class="spec-row">
                  <dt>ประเภทยานพาหนะ</dt>
                  <dd>{{ transportLabels[selectedSchedule.transport_type] || '-' }}</dd>
                </div>
                <div class="spec-row">
                  <dt>ยานพาหนะ</dt>
                  <dd>{{ selectedSchedule.vehicle || 'ยังไม่กำหนด' }}</dd>
                </div>
                <div class="spec-row">
                  <dt>ราคาต่อคน</dt>
                  <dd class="money-value">{{ formatCurrency(selectedSchedule.price) }}</dd>
                </div>
                <div class="spec-row">
                  <dt>จอยทริป</dt>
                  <dd v-if="selectedSchedule.join_trip_enabled">
                    เปิดรับ ·
                    {{ selectedSchedule.join_trip_price ? `${formatCurrency(selectedSchedule.join_trip_price)} / คน` : 'ใช้ราคาปกติ' }}
                    · {{ joinTripSeatLabel(selectedSchedule) }}
                  </dd>
                  <dd v-else class="muted-value">ปิดรับ</dd>
                </div>
                <div class="spec-row">
                  <dt>รหัสรอบ</dt>
                  <dd class="muted-value">#{{ selectedSchedule.id }}</dd>
                </div>
              </dl>
            </div>

            <div class="panel-card">
              <h3 class="panel-title">
                <span class="material-symbols-rounded">event_seat</span>
                ที่นั่งและการจอง
              </h3>
              <div class="seat-figure">
                <div class="seat-figure-head">
                  <strong :class="seatTextClass(selectedSchedule)">
                    ว่าง {{ safeNumber(selectedSchedule.available_seats) }} ที่
                  </strong>
                  <span>จองแล้ว {{ seatFillPercent(selectedSchedule) }}% ของความจุ</span>
                </div>
                <div class="progress-track tall">
                  <div class="progress-fill" :class="progressClass(selectedSchedule)" :style="{ width: seatFillWidth(selectedSchedule) }"></div>
                </div>
              </div>
              <div class="mini-stats">
                <div class="mini-stat">
                  <span>ที่นั่งทั้งหมด</span>
                  <strong>{{ safeNumber(selectedSchedule.total_seats) }}</strong>
                </div>
                <div class="mini-stat">
                  <span>จองแล้ว</span>
                  <strong>{{ safeNumber(selectedSchedule.booked_seats) }}</strong>
                </div>
                <div class="mini-stat">
                  <span>ที่นั่งว่าง</span>
                  <strong class="seats-avail">{{ safeNumber(selectedSchedule.available_seats) }}</strong>
                </div>
                <div class="mini-stat">
                  <span>ยืนยันแล้ว</span>
                  <strong>{{ safeNumber(selectedSchedule.confirmed_bookings) }} รายการ</strong>
                </div>
                <div class="mini-stat">
                  <span>รอดำเนินการ</span>
                  <strong :class="{ 'text-low': safeNumber(selectedSchedule.pending_bookings) > 0 }">
                    {{ safeNumber(selectedSchedule.pending_bookings) }} รายการ
                  </strong>
                </div>
                <div class="mini-stat">
                  <span>เช็คอินแล้ว</span>
                  <strong>{{ detailCheckedInCount }} รายการ</strong>
                </div>
              </div>
            </div>

            <div class="panel-card span-full">
              <h3 class="panel-title">
                <span class="material-symbols-rounded">badge</span>
                สตาฟประจำรอบ
                <span class="tab-count">{{ scheduleStaff(selectedSchedule).length }}</span>
              </h3>
              <div v-if="scheduleStaff(selectedSchedule).length" class="staff-card-grid">
                <div v-for="st in scheduleStaff(selectedSchedule)" :key="st.id" class="staff-card">
                  <img v-if="st.avatar_url" :src="st.avatar_url" :alt="st.name" class="staff-avatar" />
                  <div v-else class="staff-avatar fallback">{{ staffInitial(st) }}</div>
                  <div class="staff-card-info">
                    <strong>
                      {{ st.name }}
                      <em v-if="st.nickname" class="cell-nickname">({{ st.nickname }})</em>
                    </strong>
                    <a v-if="st.phone" class="staff-phone" :href="`tel:${st.phone}`">
                      <span class="material-symbols-rounded">call</span>
                      {{ st.phone }}
                    </a>
                    <span v-else class="muted-value">ไม่มีเบอร์ติดต่อ</span>
                  </div>
                </div>
              </div>
              <div v-else class="panel-note">
                <span class="material-symbols-rounded">person_off</span>
                ยังไม่ได้มอบหมายสตาฟให้รอบนี้ —
                <router-link to="/admin/staff-assignments" class="panel-note-link">ไปหน้าจัดการสตาฟ</router-link>
              </div>
            </div>

            <div class="panel-card span-full">
              <h3 class="panel-title">
                <span class="material-symbols-rounded">payments</span>
                สรุปยอดเงิน
              </h3>
              <table class="money-table">
                <thead>
                  <tr>
                    <th>ประเภทการจอง</th>
                    <th>ผู้เดินทาง</th>
                    <th>ยอดเงิน</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <td><span class="manifest-type-dot"></span>จองปกติ</td>
                    <td>{{ getRegularPassengers(selectedSchedule) }} คน</td>
                    <td>{{ formatCurrency(getRegularAmount(selectedSchedule)) }}</td>
                  </tr>
                  <tr>
                    <td><span class="manifest-type-dot join"></span>จอยทริป</td>
                    <td>{{ getJoinTripPassengers(selectedSchedule) }} คน</td>
                    <td>{{ formatCurrency(getJoinTripAmount(selectedSchedule)) }}</td>
                  </tr>
                </tbody>
                <tfoot>
                  <tr>
                    <td>รวมทั้งหมด</td>
                    <td>{{ getTotalPassengers(selectedSchedule) }} คน</td>
                    <td class="money-value">{{ formatCurrency(getTotalAmount(selectedSchedule)) }}</td>
                  </tr>
                </tfoot>
              </table>
              <div class="pay-split two">
                <div class="pay-chip paid">
                  <span>ชำระแล้ว</span>
                  <strong>{{ formatCurrency(detailPayments.paid) }}</strong>
                  <em>จาก {{ detailBookings.length }} การจอง</em>
                </div>
                <div class="pay-chip" :class="detailPayments.outstanding > 0 ? 'due' : 'paid'">
                  <span>ค้างชำระ</span>
                  <strong>{{ formatCurrency(detailPayments.outstanding) }}</strong>
                  <em>
                    {{ detailPayments.unpaidBookings ? `${detailPayments.unpaidBookings} การจองยังชำระไม่ครบ` : 'ไม่มียอดค้าง' }}
                  </em>
                </div>
              </div>

              <div class="split-heading">
                <span class="manifest-kicker">แยกที่มาของเงินที่ลูกค้าจ่าย</span>
                <em>ทั้งสามก้อนรวมอยู่ในยอดจองแล้ว</em>
              </div>
              <div class="pay-split">
                <div class="pay-chip">
                  <span>ค่าทริป</span>
                  <strong>{{ formatCurrency(getTripOnlyAmount(selectedSchedule)) }}</strong>
                  <em>ค่าเดินทาง ที่พัก อาหาร ทีมงาน</em>
                </div>
                <div class="pay-chip">
                  <span>รายการเสริม</span>
                  <strong>{{ formatCurrency(scheduleAddonsTotal(selectedSchedule)) }}</strong>
                  <em>{{ scheduleAddonsItemCount(selectedSchedule) }} ชิ้น</em>
                </div>
                <div class="pay-chip rental">
                  <span>อุปกรณ์เช่า</span>
                  <strong>{{ formatCurrency(getRentalsAmount(selectedSchedule)) }}</strong>
                  <em>
                    {{ scheduleRentalsItemCount(selectedSchedule) }} ชิ้น · ไม่มีต้นทุนต่อรอบ
                  </em>
                </div>
              </div>
            </div>
          </section>

          <!-- ── ผู้เดินทาง ─────────────────────────────────────── -->
          <section v-else-if="detailTab === 'passengers'" class="detail-panel">
            <div class="manifest-toolbar">
              <div class="search-box">
                <span class="material-symbols-rounded">search</span>
                <input v-model.trim="manifestSearch" placeholder="ค้นหาชื่อ เลขจอง เบอร์โทร หรือเลขบัตร..." />
              </div>
              <div class="segmented">
                <button
                  v-for="option in manifestTypeOptions"
                  :key="option.value"
                  class="segment"
                  :class="{ active: manifestType === option.value }"
                  type="button"
                  @click="manifestType = option.value"
                >
                  {{ option.label }}
                  <span class="tab-count">{{ option.count }}</span>
                </button>
              </div>
              <div class="manifest-toolbar-actions">
                <button
                  class="btn-secondary compact"
                  :disabled="!schedulePassengerCount(selectedSchedule)"
                  @click="exportScheduleInsurancePdf(selectedSchedule)"
                >
                  <span class="material-symbols-rounded">picture_as_pdf</span>
                  PDF ประกัน
                </button>
                <button
                  class="btn-secondary compact"
                  :disabled="!schedulePassengerCount(selectedSchedule)"
                  @click="exportScheduleCsv(selectedSchedule)"
                >
                  <span class="material-symbols-rounded">table_view</span>
                  Excel รายชื่อ
                </button>
                <button v-if="selectedSchedule.border_pass_count" class="btn-secondary compact" @click="openBorderPass(selectedSchedule)">
                  <span class="material-symbols-rounded">badge</span>
                  รายชื่อทำ Border Pass ({{ selectedSchedule.border_pass_count }})
                </button>
                <button v-if="hasRoundDocuments(selectedSchedule)" class="btn-secondary compact" @click="openRoundDocs(selectedSchedule)">
                  <span class="material-symbols-rounded">folder_open</span>
                  เอกสารของรอบ
                  <template v-if="selectedSchedule.permit_unsigned_count">(ยังไม่เซ็น {{ selectedSchedule.permit_unsigned_count }})</template>
                </button>
              </div>
            </div>

            <div v-if="filteredManifest.length" class="data-table-wrap">
              <table class="data-table">
                <thead>
                  <tr>
                    <th class="col-index">#</th>
                    <th class="col-person">ผู้เดินทาง</th>
                    <th>ประเภท / ที่นั่ง</th>
                    <th>เลขบัตร/พาสปอร์ต</th>
                    <th>วันเกิด / อายุ</th>
                    <th>ติดต่อ</th>
                    <th>เลือด / น้ำหนัก</th>
                    <th v-if="showDiveColumn">ใบรับรองดำน้ำ</th>
                    <th>แพ้อาหาร / โรคประจำตัว</th>
                    <th>ติดต่อฉุกเฉิน</th>
                    <th>จุดรับ</th>
                    <th>การชำระเงิน</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(person, index) in filteredManifest" :key="person.id">
                    <td class="col-index">{{ index + 1 }}</td>
                    <td class="col-person">
                      <strong>
                        {{ fullPassengerName(person) }}
                        <em v-if="person.nickname" class="cell-nickname">({{ person.nickname }})</em>
                      </strong>
                      <div class="cell-chips">
                        <span class="ref-chip">{{ person.booking_ref }}</span>
                        <span class="status-badge" :class="`status-${person.booking_status}`">
                          {{ bookingStatusLabels[person.booking_status] || person.booking_status }}
                        </span>
                        <span v-if="person.checked_in" class="tiny-chip check">เช็คอินแล้ว</span>
                        <span v-if="person.travel_document === 'border_pass'" class="tiny-chip border-pass">ทำ Border Pass{{ person.border_pass_submitted ? ' · ยื่นแล้ว' : '' }}</span>
                      </div>
                      <span v-if="person.customer_name" class="cell-owner">ผู้จอง: {{ person.customer_name }}</span>
                      <span v-for="option in person.options || []" :key="option.group_name" class="cell-owner">{{ option.group_name }}: {{ option.choice_name }}</span>
                    </td>
                    <td>
                      <strong :class="{ 'join-text': person.booking_type === 'join_trip' }">{{ person.booking_type_label }}</strong>
                      <span v-if="person.seat_labels?.length">ที่นั่ง {{ person.seat_labels.join(', ') }}</span>
                      <span v-else-if="person.booking_type === 'join_trip'">ไม่ระบุที่นั่ง</span>
                      <span v-else>ยังไม่เลือกที่นั่ง</span>
                    </td>
                    <td>{{ person.id_card || '-' }}</td>
                    <td>
                      <template v-if="person.birth_date">
                        <strong>{{ formatBirthDate(person.birth_date) }}</strong>
                        <span v-if="person.age != null" class="age-pill">{{ person.age }} ปี</span>
                      </template>
                      <input
                        v-else
                        type="date"
                        class="birth-date-input"
                        :disabled="savingBirthId === person.id"
                        @change="saveBirthDate(person, $event)"
                      />
                    </td>
                    <td>
                      <strong>{{ person.phone || '-' }}</strong>
                      <span v-if="person.customer_phone && person.customer_phone !== person.phone">
                        ผู้จอง {{ person.customer_phone }}
                      </span>
                    </td>
                    <td>
                      <strong>{{ person.blood_group || '-' }}</strong>
                      <span>{{ person.weight ? `${person.weight} กก.` : 'ไม่ระบุน้ำหนัก' }}</span>
                    </td>
                    <td v-if="showDiveColumn">
                      <strong>{{ person.dive_cert_level || '-' }}</strong>
                      <span v-if="person.cert_number">เลขที่ {{ person.cert_number }}</span>
                    </td>
                    <td>
                      <span class="wrap-text">{{ healthSummary(person) }}</span>
                      <span v-if="person.halal_food" class="tiny-chip halal">อาหารฮาลาล</span>
                    </td>
                    <td><span class="wrap-text">{{ emergencySummary(person) }}</span></td>
                    <td>
                      <strong>{{ person.pickup_region || 'ยังไม่เลือกจุดรับ' }}</strong>
                      <span class="wrap-text">{{ person.pickup_location || '-' }}</span>
                      <span v-if="person.custom_pickup_note" class="wrap-text">หมายเหตุ: {{ person.custom_pickup_note }}</span>
                      <a
                        v-if="person.custom_pickup_map_url"
                        class="map-link"
                        :href="person.custom_pickup_map_url"
                        target="_blank"
                        rel="noopener"
                      >
                        <span class="material-symbols-rounded">map</span>
                        เปิดแผนที่
                      </a>
                    </td>
                    <td>
                      <strong>{{ paymentTypeLabels[person.payment_type] || person.payment_type || '-' }}</strong>
                      <span>{{ person.payment_method ? paymentMethodLabel(person.payment_method) : 'ยังไม่ระบุช่องทาง' }}</span>
                      <span :class="{ 'text-low': safeNumber(person.total_amount) - safeNumber(person.paid_amount) > 0 }">
                        {{ formatCurrency(person.paid_amount) }} / {{ formatCurrency(person.total_amount) }}
                      </span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <div v-else class="panel-empty">
              <span class="material-symbols-rounded">person_off</span>
              <p v-if="schedulePassengerCount(selectedSchedule)">ไม่พบผู้เดินทางที่ตรงกับเงื่อนไข</p>
              <p v-else>ยังไม่มีรายชื่อผู้เดินทางสำหรับรอบนี้</p>
            </div>
          </section>

          <!-- ── จุดรับ ─────────────────────────────────────────── -->
          <section v-else-if="detailTab === 'pickups'" class="detail-panel">
            <div v-if="detailPickupPoints.length" class="pickup-card-grid">
              <article v-for="pt in detailPickupPoints" :key="pt.id" class="pickup-card">
                <div class="pickup-card-head">
                  <div>
                    <span class="pickup-card-region">{{ pt.region_label || regionLabels[pt.region] || 'ไม่ระบุภาค' }}</span>
                    <strong class="pickup-card-loc">{{ pt.pickup_location || '-' }}</strong>
                  </div>
                  <span class="pickup-card-price">{{ formatCurrency(pt.price) }}</span>
                </div>
                <div class="pickup-card-facts">
                  <span v-if="pt.pickup_time">
                    <span class="material-symbols-rounded">schedule</span>
                    {{ formatTime(pt.pickup_time) }} น.
                  </span>
                  <span>
                    <span class="material-symbols-rounded">group</span>
                    {{ pt.passengers.length }} คน
                  </span>
                  <a v-if="pt.map_url" class="map-link" :href="pt.map_url" target="_blank" rel="noopener">
                    <span class="material-symbols-rounded">map</span>
                    เปิดแผนที่
                  </a>
                </div>
                <p v-if="pt.notes" class="pickup-card-notes">{{ pt.notes }}</p>
                <div v-if="pt.passengers.length" class="pickup-card-people">
                  <span v-for="person in pt.passengers" :key="person.id" class="people-chip">
                    {{ fullPassengerName(person) }}
                  </span>
                </div>
                <p v-else class="pickup-card-empty">ยังไม่มีผู้เดินทางเลือกจุดรับนี้</p>
              </article>
            </div>
            <div v-else class="panel-empty">
              <span class="material-symbols-rounded">location_off</span>
              <p>ยังไม่มีข้อมูลจุดรับสำหรับรอบนี้</p>
            </div>

            <div v-if="customPickupPassengers.length" class="panel-card span-full">
              <h3 class="panel-title">
                <span class="material-symbols-rounded">where_to_vote</span>
                จุดรับที่ลูกค้าปักหมุดเอง
                <span class="tab-count">{{ customPickupPassengers.length }}</span>
              </h3>
              <div class="custom-pickup-list">
                <div v-for="person in customPickupPassengers" :key="person.id" class="custom-pickup-item">
                  <div>
                    <strong>{{ fullPassengerName(person) }}</strong>
                    <span class="ref-chip">{{ person.booking_ref }}</span>
                  </div>
                  <span class="custom-pickup-loc">{{ person.pickup_location }}</span>
                  <span v-if="person.custom_pickup_note" class="custom-pickup-note">{{ person.custom_pickup_note }}</span>
                  <a class="map-link" :href="person.custom_pickup_map_url" target="_blank" rel="noopener">
                    <span class="material-symbols-rounded">map</span>
                    {{ person.custom_pickup_lat }}, {{ person.custom_pickup_lng }}
                  </a>
                </div>
              </div>
            </div>

            <div v-if="noPickupPassengers.length" class="panel-note">
              <span class="material-symbols-rounded">help</span>
              มีผู้เดินทาง {{ noPickupPassengers.length }} คนที่ยังไม่ได้เลือกจุดรับ
            </div>
          </section>

          <!-- ── การชำระเงิน ────────────────────────────────────── -->
          <section v-else-if="detailTab === 'payments'" class="detail-panel">
            <div v-if="loadingPayments" class="panel-empty">
              <div class="spinner"></div>
              <p>กำลังโหลดข้อมูลการชำระเงิน...</p>
            </div>

            <div v-else-if="paymentsError" class="alert-card">
              <span class="material-symbols-rounded">error</span>
              <span>{{ paymentsError }}</span>
            </div>

            <div v-else-if="!schedulePaymentBookings.length" class="panel-empty">
              <span class="material-symbols-rounded">receipt_long</span>
              <p>ยังไม่มีการจองในรอบนี้</p>
            </div>

            <template v-else>
              <article v-for="booking in schedulePaymentBookings" :key="booking.id" class="payment-card">
                <div class="payment-card-head">
                  <div class="payment-card-who">
                    <strong>{{ booking.customer_name || 'ไม่ระบุชื่อผู้จอง' }}</strong>
                    <div class="cell-chips">
                      <span class="ref-chip">{{ booking.booking_ref }}</span>
                      <span class="status-badge" :class="`status-${booking.status}`">
                        {{ bookingStatusLabels[booking.status] || booking.status }}
                      </span>
                      <span class="tiny-chip type">{{ paymentTypeLabels[booking.payment_type] || booking.payment_type }}</span>
                      <span v-if="booking.is_join_trip" class="tiny-chip join">จอยทริป</span>
                    </div>
                    <span v-if="booking.customer_phone" class="payment-card-phone">{{ booking.customer_phone }}</span>
                  </div>
                  <div class="payment-card-figures">
                    <div>
                      <span>ยอดรวม</span>
                      <strong>{{ formatCurrency(booking.total_amount) }}</strong>
                    </div>
                    <div>
                      <span>ชำระแล้ว</span>
                      <strong class="money-value">{{ formatCurrency(booking.paid_amount) }}</strong>
                    </div>
                    <div>
                      <span>ค้างชำระ</span>
                      <strong :class="{ 'text-low': booking.outstanding_amount > 0 }">
                        {{ formatCurrency(booking.outstanding_amount) }}
                      </strong>
                    </div>
                  </div>
                </div>

                <div v-if="safeNumber(booking.rentals_total) > 0 || safeNumber(booking.addons_total) > 0 || safeNumber(booking.options_total) > 0" class="payment-split-strip">
                  <span class="split-pill">
                    ค่าทริป
                    <strong>{{ formatCurrency(bookingTripAmount(booking)) }}</strong>
                  </span>
                  <span v-if="safeNumber(booking.options_total) > 0" class="split-pill">
                    ตัวเลือก
                    <strong>{{ formatCurrency(booking.options_total) }}</strong>
                  </span>
                  <span v-if="safeNumber(booking.addons_total) > 0" class="split-pill">
                    รายการเสริม
                    <strong>{{ formatCurrency(booking.addons_total) }}</strong>
                  </span>
                  <span v-if="safeNumber(booking.rentals_total) > 0" class="split-pill rental">
                    อุปกรณ์เช่า
                    <strong>{{ formatCurrency(booking.rentals_total) }}</strong>
                  </span>
                  <span v-if="booking.rentals?.length" class="split-pill-note">
                    {{ booking.rentals.map((r) => `${r.name} × ${r.quantity}`).join(' · ') }}
                  </span>
                </div>

                <div class="slip-row-list">
                  <div v-for="entry in booking.entries" :key="entry.key" class="slip-row">
                    <button
                      v-if="entry.slip_url"
                      class="slip-thumb"
                      type="button"
                      title="ดูสลิปขนาดเต็ม"
                      @click="openSlip(entry, booking)"
                    >
                      <img :src="entry.slip_url" :alt="`สลิป${entry.label}`" loading="lazy" />
                    </button>
                    <div v-else class="slip-thumb empty">
                      <span class="material-symbols-rounded">image_not_supported</span>
                    </div>

                    <div class="slip-row-info">
                      <div class="slip-row-title">
                        <strong>{{ entry.label }}</strong>
                        <span class="tiny-chip" :class="entry.status === 'paid' ? 'check' : 'wait'">
                          {{ entry.status === 'paid' ? 'ชำระแล้ว' : 'รอชำระ' }}
                        </span>
                        <span v-if="entry.slip_url" class="ocr-badge" :class="`ocr-${entry.slip_ocr_status || 'none'}`">
                          {{ ocrLabel(entry.slip_ocr_status) }}
                        </span>
                      </div>
                      <div class="slip-row-meta">
                        <span v-if="entry.due_date">ครบกำหนด {{ formatDate(entry.due_date) }}</span>
                        <span v-if="entry.transfer_datetime">โอนเมื่อ {{ formatDateTime(entry.transfer_datetime) }}</span>
                        <span v-else-if="entry.paid_at">บันทึกเมื่อ {{ formatDateTime(entry.paid_at) }}</span>
                        <span v-if="entry.payment_method">
                          {{ paymentMethodLabel(entry.payment_method) }}
                        </span>
                        <span v-if="!entry.slip_url" class="slip-missing">ไม่มีสลิปแนบ</span>
                      </div>
                    </div>

                    <div class="slip-row-actions">
                      <strong class="slip-row-amount">{{ formatCurrency(entry.amount) }}</strong>
                      <button v-if="entry.slip_url" class="btn-secondary compact" @click="openSlip(entry, booking)">
                        <span class="material-symbols-rounded">visibility</span>
                        ดูสลิป
                      </button>
                    </div>
                  </div>
                </div>
              </article>
            </template>
          </section>

          <!-- ── รายการเสริม ────────────────────────────────────── -->
          <section v-else-if="detailTab === 'addons'" class="detail-panel">
            <div v-if="scheduleAddons(selectedSchedule).length" class="addons-summary-block">
              <div class="addons-summary-head">
                <span class="material-symbols-rounded">add_shopping_cart</span>
                <div>
                  <span class="manifest-kicker">รายการเสริมที่ลูกค้าเลือก</span>
                  <strong>{{ scheduleAddonsItemCount(selectedSchedule) }} ชิ้น · รวม {{ formatCurrency(scheduleAddonsTotal(selectedSchedule)) }}</strong>
                </div>
              </div>
              <div class="addons-summary-list">
                <div v-for="addon in selectedSchedule.addons_summary" :key="addon.name" class="addons-summary-item">
                  <div class="addons-summary-row">
                    <div class="addons-summary-info">
                      <strong>{{ addon.name }}</strong>
                      <span class="addons-summary-meta">
                        {{ formatCurrency(addon.unit_price) }}
                        {{ addon.price_type === 'per_person' ? '/ คน' : '/ การจอง' }}
                      </span>
                    </div>
                    <span class="addons-summary-qty">× {{ addon.total_quantity }}</span>
                    <strong class="addons-summary-price">{{ formatCurrency(addon.total_price) }}</strong>
                  </div>
                  <div v-if="addon.customers?.length" class="addons-summary-customers">
                    <span
                      v-for="c in addon.customers"
                      :key="`${addon.name}-${c.booking_ref}`"
                      class="addons-customer-chip"
                    >
                      <span class="addons-customer-name">{{ c.name || '-' }}</span>
                      <span class="addons-customer-ref">{{ c.booking_ref }}</span>
                      <span v-if="c.quantity > 1" class="addons-customer-qty">× {{ c.quantity }}</span>
                    </span>
                  </div>
                </div>
              </div>
            </div>
            <div v-else class="panel-empty">
              <span class="material-symbols-rounded">remove_shopping_cart</span>
              <p>ยังไม่มีลูกค้าเลือกรายการเสริมในรอบนี้</p>
            </div>
          </section>

          <!-- ── อุปกรณ์เช่า ─────────────────────────────────────── -->
          <section v-else class="detail-panel">
            <div v-if="scheduleRentals(selectedSchedule).length" class="addons-summary-block">
              <div class="addons-summary-head rental">
                <span class="material-symbols-rounded">backpack</span>
                <div>
                  <span class="manifest-kicker">อุปกรณ์ที่ลูกค้าเช่า</span>
                  <strong>
                    {{ scheduleRentalsItemCount(selectedSchedule) }} ชิ้น · รวม {{ formatCurrency(getRentalsAmount(selectedSchedule)) }}
                  </strong>
                </div>
              </div>
              <div class="panel-note rental-note">
                <span class="material-symbols-rounded">savings</span>
                ยอดนี้แยกออกจากค่าทริปแล้ว — อุปกรณ์เป็นของบริษัท ไม่มีต้นทุนต่อรอบ
                จึงนับเป็นกำไรเต็มจำนวน
              </div>
              <div class="addons-summary-list">
                <div v-for="item in scheduleRentals(selectedSchedule)" :key="item.key || item.name" class="addons-summary-item">
                  <div class="addons-summary-row">
                    <div class="addons-summary-info">
                      <strong>{{ item.name }}</strong>
                      <span class="addons-summary-meta">{{ formatCurrency(item.unit_price) }} / ชิ้น</span>
                    </div>
                    <span class="addons-summary-qty">× {{ item.total_quantity }}</span>
                    <strong class="addons-summary-price">{{ formatCurrency(item.total_price) }}</strong>
                  </div>
                  <div v-if="item.customers?.length" class="addons-summary-customers">
                    <span
                      v-for="c in item.customers"
                      :key="`${item.key || item.name}-${c.booking_ref}`"
                      class="addons-customer-chip"
                    >
                      <span class="addons-customer-name">{{ c.name || '-' }}</span>
                      <span class="addons-customer-ref">{{ c.booking_ref }}</span>
                      <span v-if="c.quantity > 1" class="addons-customer-qty">× {{ c.quantity }}</span>
                    </span>
                  </div>
                </div>
              </div>
            </div>
            <div v-else class="panel-empty">
              <span class="material-symbols-rounded">backpack</span>
              <p>ยังไม่มีลูกค้าเช่าอุปกรณ์ในรอบนี้</p>
            </div>
          </section>
        </div>

        <div class="detail-actions">
          <span class="detail-actions-hint">
            ข้อมูลอัปเดตล่าสุด {{ lastUpdated || '-' }}
          </span>
          <div class="detail-actions-buttons">
            <button class="btn-secondary" @click="viewSeatLayout(selectedSchedule)">
              <span class="material-symbols-rounded">grid_view</span>
              ดูผังที่นั่ง
            </button>
            <router-link to="/admin/schedules" class="btn-primary">
              <span class="material-symbols-rounded">edit</span>
              จัดการรอบเดินทาง
            </router-link>
          </div>
        </div>
      </div>
    </div>

    <div class="modal-overlay slip-overlay" v-if="slipPreview" @click.self="closeSlip">
      <div class="modal-card slip-viewer">
        <div class="modal-header">
          <div>
            <h2 class="modal-title">สลิป{{ slipPreview.label }}</h2>
            <p class="modal-subtitle">
              {{ slipPreview.booking_ref }} · {{ slipPreview.customer_name || 'ไม่ระบุชื่อผู้จอง' }} · {{ formatCurrency(slipPreview.amount) }}
            </p>
          </div>
          <button class="modal-close" @click="closeSlip">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>

        <div class="slip-viewer-body">
          <img :src="slipPreview.slip_url" :alt="`สลิป${slipPreview.label}`" />
        </div>

        <div class="detail-actions">
          <span class="detail-actions-hint">
            <span v-if="slipPreview.transfer_datetime">โอนเมื่อ {{ formatDateTime(slipPreview.transfer_datetime) }}</span>
            <span v-else>ไม่ระบุเวลาโอน</span>
          </span>
          <div class="detail-actions-buttons">
            <a :href="slipPreview.slip_url" target="_blank" rel="noopener" class="btn-secondary">
              <span class="material-symbols-rounded">open_in_new</span>
              เปิดในแท็บใหม่
            </a>
            <button class="btn-primary" @click="closeSlip">ปิด</button>
          </div>
        </div>
      </div>
    </div>

    <div class="modal-overlay" v-if="selectedSchedule && activeModal === 'seats'" @click.self="closeModal">
      <div class="modal-card modal-xl">
        <div class="modal-header">
          <div>
            <h2 class="modal-title">ผังที่นั่ง: {{ selectedSchedule.trip_title }}</h2>
            <p class="modal-subtitle">
              {{ formatDate(selectedSchedule.start) }} | {{ selectedSchedule.vehicle || transportLabels[selectedSchedule.transport_type] || 'ไม่ระบุพาหนะ' }}
            </p>
          </div>
          <button class="modal-close" @click="closeModal">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>

        <div class="modal-body seat-map-body">
          <div class="seat-modal-summary">
            <span>ทั้งหมด {{ safeNumber(selectedSchedule.total_seats) }}</span>
            <span>จองแล้ว {{ safeNumber(selectedSchedule.booked_seats) }}</span>
            <strong>ว่าง {{ safeNumber(selectedSchedule.available_seats) }}</strong>
            <span>จอยทริป {{ getJoinTripPassengers(selectedSchedule) }} คน</span>
          </div>

          <div v-if="loadingSeats" class="loading-seats">
            <div class="spinner"></div>
            <span>กำลังโหลดผังที่นั่ง...</span>
          </div>

          <template v-else>
            <div v-if="seatError" class="alert-card">
              <span class="material-symbols-rounded">error</span>
              <span>{{ seatError }}</span>
            </div>

            <div v-else-if="!seatData" class="no-seat-map">
              <span class="material-symbols-rounded">info</span>
              <p>รอบนี้ไม่มีข้อมูลผังที่นั่งแบบกราฟิก</p>
            </div>

            <div v-else class="seat-map-container">
              <SeatMap :seat-map="seatData" :show-names="true" readonly />
            </div>
          </template>
        </div>
      </div>
    </div>

    <!-- รายชื่อ + รูปบัตรประชาชนของคนทำ Border Pass — ทีมงานใช้ยื่นด่าน -->
    <div class="modal-overlay" v-if="borderPass.open" @click.self="borderPass.open = false">
      <div class="modal-card" style="max-width: 760px">
        <div class="modal-header">
          <div>
            <h2 class="modal-title">
              <span class="material-symbols-rounded" style="vertical-align:-4px;">badge</span>
              รายชื่อทำ Border Pass
            </h2>
            <p class="modal-subtitle">
              {{ borderPass.data?.trip_title || '' }} · {{ formatDate(borderPass.data?.departure_date) }}
              · {{ borderPass.data?.passengers?.length || 0 }} คน
              <template v-if="borderPass.data?.missing_count"> · ยังไม่ส่งรูปบัตร {{ borderPass.data.missing_count }} คน</template>
              <template v-if="borderPass.data"> · ยื่นแล้ว {{ borderPass.data.submitted_count || 0 }} คน</template>
              <template v-if="borderPass.data?.fee"> · ค่าทำ {{ formatCurrency(borderPass.data.fee) }}/คน</template>
            </p>
          </div>
          <button class="modal-close" @click="borderPass.open = false">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>
        <div class="modal-body">
          <p v-if="borderPass.loading" class="export-note">กำลังโหลด…</p>
          <template v-else-if="borderPass.data">
            <p class="export-note" style="margin-top:0">
              🔒 สำเนาบัตรประชาชนใช้ยื่นด่านเท่านั้น ห้ามส่งต่อในแชท — ระบบลบไฟล์ทิ้งอัตโนมัติ
              {{ borderPass.data.retention_days }} วันหลังจบทริป · ลิงก์รูปหมดอายุในไม่กี่นาที เปิดหน้านี้ใหม่ถ้าเปิดไม่ขึ้น
            </p>
            <p class="export-note" style="margin-top:0">
              กด <strong>ยื่นทำแล้ว</strong> หลังยื่นด่าน = ลูกค้าเปลี่ยนเป็นพาสปอร์ตเองไม่ได้ และค่าทำไม่คืน
              (ระบบล็อกเองด้วยเมื่อถึง {{ borderPass.data.lock_days }} วันก่อนเดินทาง)
              <button
                v-if="borderPassPending.length"
                class="bp-action"
                :disabled="borderPass.busy"
                @click="markBorderPassSubmitted(borderPassPending, true)"
              >ยื่นทำแล้วทั้งหมด ({{ borderPassPending.length }})</button>
            </p>
            <div v-for="(person, index) in borderPass.data.passengers" :key="person.passenger_id" class="border-pass-row">
              <div class="border-pass-info">
                <strong>{{ index + 1 }}. {{ [person.title, person.name].filter(Boolean).join(' ') }}</strong>
                <span>บัตร {{ person.id_card || '—' }} · เกิด {{ person.birth_date ? formatBirthDate(person.birth_date) : '—' }}</span>
                <span class="ref-chip">{{ person.booking_ref }}</span>
                <span class="bp-chips">
                  <span v-if="person.switched_to_passport" class="bp-chip warn">เปลี่ยนเป็นพาสปอร์ตแล้ว</span>
                  <span v-if="person.submitted_at" class="bp-chip ok">ยื่นทำแล้ว {{ formatDateTime(person.submitted_at) }}</span>
                  <span v-if="person.fee > 0" class="bp-chip" :class="person.booking_extra_due > 0 ? 'warn' : 'ok'">
                    ค่าทำ {{ formatCurrency(person.fee) }} · {{ person.booking_extra_due > 0 ? `ใบนี้ค้าง ${formatCurrency(person.booking_extra_due)}` : 'จ่ายครบแล้ว' }}
                  </span>
                  <span v-else class="bp-chip warn">ยังไม่มีค่าทำในยอดจอง</span>
                </span>
                <span class="bp-actions">
                  <button
                    v-if="!person.submitted_at && !person.switched_to_passport"
                    class="bp-action"
                    :disabled="borderPass.busy"
                    @click="markBorderPassSubmitted([person], true)"
                  >ยื่นทำแล้ว</button>
                  <button
                    v-else-if="person.submitted_at"
                    class="bp-action ghost"
                    :disabled="borderPass.busy"
                    @click="markBorderPassSubmitted([person], false)"
                  >เอาเครื่องหมายออก</button>
                  <button
                    v-if="!(person.fee > 0)"
                    class="bp-action"
                    :disabled="borderPass.busy"
                    @click="chargeBorderPassFee(person)"
                  >เรียกเก็บค่าทำ</button>
                </span>
              </div>
              <div class="border-pass-files">
                <template v-for="side in [['front', 'ด้านหน้า'], ['back', 'ด้านหลัง']]" :key="side[0]">
                  <a v-if="person[side[0]]" :href="person[side[0]].url" target="_blank" rel="noopener" class="border-pass-file">
                    <img v-if="person[side[0]].is_image" :src="person[side[0]].url" :alt="side[1]" />
                    <span v-else class="material-symbols-rounded">picture_as_pdf</span>
                    <small>{{ side[1] }}</small>
                  </a>
                  <span v-else class="border-pass-file missing"><small>ยังไม่ส่ง{{ side[1] }}</small></span>
                </template>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>

    <!-- เอกสารทั้งรอบ — แบบฟอร์มอุทยาน (ใครยังไม่เซ็น + ลิงก์ส่งให้เจ้าตัว) และไฟล์ที่ลูกค้าแนบ -->
    <div class="modal-overlay" v-if="roundDocs.open" @click.self="roundDocs.open = false">
      <div class="modal-card" style="max-width: 860px">
        <div class="modal-header">
          <div>
            <h2 class="modal-title">
              <span class="material-symbols-rounded" style="vertical-align:-4px;">folder_open</span>
              เอกสารของรอบ
            </h2>
            <p class="modal-subtitle">
              {{ roundDocs.data?.trip_title || roundDocs.schedule?.trip_title || '' }}
              · {{ formatDate(roundDocs.data?.departure_date || roundDocs.schedule?.start) }}
              <template v-if="roundDocs.data"> · {{ roundDocs.data.total }} คน</template>
              <template v-if="roundDocsStaff.length"> · ทีมงาน {{ roundDocsStaff.length }} คน</template>
            </p>
          </div>
          <button class="modal-close" @click="roundDocs.open = false">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>
        <div class="modal-body">
          <p v-if="roundDocs.loading" class="export-note">กำลังโหลด…</p>
          <template v-else-if="roundDocs.data">
            <div class="docs-stats">
              <div v-if="roundDocs.data.permit_form" class="docs-stat">
                <span>แบบฟอร์มอุทยาน · {{ roundDocs.data.permit_form.name }}</span>
                <strong v-if="roundDocs.data.permit_form.requires_signature" :class="{ 'text-low': roundDocs.data.unsigned_count }">
                  เซ็นแล้ว {{ roundDocs.data.signed_count }}/{{ roundDocs.data.total }} คน
                </strong>
                <strong v-else>ไม่มีช่องลายเซ็น</strong>
                <small
                  v-if="roundDocs.data.permit_form.requires_signature && roundDocsStaff.length"
                  :class="{ 'text-low': roundDocs.data.staff_unsigned_count }"
                >
                  ทีมงานเซ็นแล้ว {{ roundDocs.data.staff_signed_count }}/{{ roundDocsStaff.length }} คน
                </small>
                <small v-if="roundDocs.data.permit_form.deadline_label">ควรเซ็นภายใน {{ roundDocs.data.permit_form.deadline_label }}</small>
              </div>
              <div v-else class="docs-stat muted">
                <span>แบบฟอร์มอุทยาน</span>
                <strong>ทริปนี้ไม่ได้ผูกแบบฟอร์ม</strong>
              </div>
              <div class="docs-stat">
                <span>ไฟล์ที่ลูกค้าแนบ</span>
                <strong>{{ roundDocs.data.file_count }} ไฟล์</strong>
                <small v-if="roundDocs.data.missing_documents_count" class="text-low">
                  ยังขาดเอกสารบังคับ {{ roundDocs.data.missing_documents_count }} คน
                </small>
              </div>
            </div>

            <div class="docs-actions">
              <button class="btn-primary" :disabled="!!roundDocs.downloading" @click="downloadRoundDocs()">
                <span class="material-symbols-rounded">{{ roundDocs.downloading === 'all' ? 'hourglass_top' : 'folder_zip' }}</span>
                ดาวน์โหลดทั้งรอบ (ZIP โฟลเดอร์ละคน)
              </button>
              <button
                v-if="roundDocs.data.permit_form"
                class="btn-secondary"
                :disabled="!!roundDocs.downloading"
                @click="downloadRoundPermitPdf"
              >
                <span class="material-symbols-rounded">{{ roundDocs.downloading === 'permit' ? 'hourglass_top' : 'picture_as_pdf' }}</span>
                แบบฟอร์มอุทยานรวมไฟล์เดียว
              </button>
              <button
                v-if="roundDocs.data.total"
                class="btn-secondary"
                :class="{ active: formFill.open }"
                title="data.json (ลูกทริป + ทีมงาน) + รูปบัตรประชาชน + แบบฟอร์มอุทยาน โฟลเดอร์ละคน + autofill.js กรอกหน้าลงทะเบียนที่เปิดอยู่ให้อัตโนมัติ (Google Form หรือเว็บอื่น)"
                @click="toggleFormFill"
              >
                <span class="material-symbols-rounded">data_object</span>
                ข้อมูลกรอกฟอร์ม (data.json)
                <span class="material-symbols-rounded">{{ formFill.open ? 'expand_less' : 'expand_more' }}</span>
              </button>
              <button v-if="roundDocsUnsignedTotal" class="btn-secondary" @click="copyAllSignLinks">
                <span class="material-symbols-rounded">{{ roundDocs.copied === 'all' ? 'check' : 'content_copy' }}</span>
                {{ roundDocs.copied === 'all' ? 'ก๊อปแล้ว' : `ก๊อปลิงก์ทุกคนที่ยังไม่เซ็น (${roundDocsUnsignedTotal})` }}
              </button>
              <!-- ห้องแชทของรอบ: "ยังไม่ได้เซ็น: คุณ…" + push ถึงคนจองทุกใบที่ยังค้าง -->
              <button
                v-if="roundDocs.data.permit_form?.requires_signature && roundDocs.data.unsigned_count"
                class="btn-secondary"
                :disabled="roundDocs.busy === 'remind-round'"
                @click="remindRoundPermit"
              >
                <span class="material-symbols-rounded">{{ roundDocs.busy === 'remind-round' ? 'hourglass_top' : 'campaign' }}</span>
                เตือนทั้งรอบ (ห้องแชท + แจ้งเตือน)
              </button>
            </div>

            <!-- เลือกข้อมูลที่จะใส่ใน data.json — ช่องมาจาก config/form_fill.php ค่าที่ติ๊กจำไว้ในเครื่อง -->
            <div v-if="formFill.open" class="ff-panel">
              <div class="ff-head">
                <strong>เลือกข้อมูลที่จะส่งออก</strong>
                <small>ZIP มี data.json ทั้งรอบ (ลูกทริป + ทีมงาน) + โฟลเดอร์ละคน (ส่งต่อให้คนช่วยลงทะเบียนได้) + autofill.js ใช้กับ Google Form หรือเว็บลงทะเบียนอื่นก็ได้</small>
              </div>
              <p v-if="formFill.loading" class="ff-muted">กำลังโหลดรายการ...</p>
              <p v-else-if="formFill.error" class="ff-error">{{ formFill.error }}</p>
              <template v-else>
                <div class="ff-groups">
                  <fieldset v-for="group in formFill.groups" :key="group.key" class="ff-group">
                    <legend>{{ group.label }}</legend>
                    <label
                      v-for="item in group.items"
                      :key="item.id"
                      class="ff-item"
                      :class="{ disabled: formFillDisabled(item.id) }"
                    >
                      <input
                        type="checkbox"
                        :value="item.id"
                        v-model="formFill.selected"
                        :disabled="formFillDisabled(item.id)"
                      />
                      <span>
                        {{ item.label }}
                        <small v-if="formFillDisabled(item.id)">ทริปนี้ไม่ได้ผูกแบบฟอร์ม</small>
                        <small v-else-if="item.keyword">หาคำถาม “{{ item.keyword }}”</small>
                      </span>
                    </label>
                  </fieldset>
                </div>
                <div class="ff-actions">
                  <button class="btn-link" type="button" @click="setFormFillSelection('default')">ค่าเริ่มต้น</button>
                  <button class="btn-link" type="button" @click="setFormFillSelection('all')">เลือกทั้งหมด</button>
                  <button class="btn-link" type="button" @click="setFormFillSelection('none')">ไม่เลือกเลย</button>
                  <button
                    class="btn-primary ff-download"
                    :disabled="!!roundDocs.downloading || !formFillChosen.length"
                    @click="downloadFormFill"
                  >
                    <span class="material-symbols-rounded">{{ roundDocs.downloading === 'form-fill' ? 'hourglass_top' : 'download' }}</span>
                    {{ formFillChosen.length ? `ดาวน์โหลด ZIP (${formFillChosen.length} ช่อง)` : 'เลือกอย่างน้อย 1 ช่อง' }}
                  </button>
                </div>
              </template>
            </div>
            <p v-if="roundDocs.remindNote" class="docs-remind-note">
              <span class="material-symbols-rounded">check_circle</span>{{ roundDocs.remindNote }}
            </p>
            <p class="export-note">
              🔒 ไฟล์มีเลขบัตรและเอกสารส่วนตัว ใช้ยื่นอุทยาน/หน่วยงานเท่านั้น · ไฟล์แบบฟอร์มของคนที่ยังไม่เซ็นจะมีคำว่า
              "(ยังไม่เซ็น)" ในชื่อ · ลิงก์เซ็นเปิดได้โดยไม่ต้องล็อกอิน ส่งให้เจ้าตัวทางไลน์ได้เลย
            </p>

            <div class="segmented docs-filter">
              <button
                v-for="option in roundDocsFilterOptions"
                :key="option.value"
                type="button"
                class="segment"
                :class="{ active: roundDocs.filter === option.value }"
                @click="roundDocs.filter = option.value"
              >
                {{ option.label }}
                <span class="tab-count">{{ option.count }}</span>
              </button>
            </div>

            <p v-if="!filteredRoundDocs.length && !filteredRoundDocsStaff.length" class="export-note">ไม่มีรายชื่อในกลุ่มนี้</p>
            <div v-for="person in filteredRoundDocs" :key="person.passenger_id" class="docs-row">
              <div class="docs-person">
                <strong>
                  {{ person.index }}. {{ [person.title, person.name].filter(Boolean).join(' ') }}
                  <em v-if="person.nickname" class="cell-nickname">({{ person.nickname }})</em>
                </strong>
                <div class="cell-chips">
                  <span class="ref-chip">{{ person.booking_ref }}</span>
                  <span v-if="person.permit_signed === true" class="tiny-chip check">เซ็นแบบฟอร์มแล้ว</span>
                  <span v-else-if="person.permit_signed === false" class="tiny-chip unsigned">ยังไม่เซ็นแบบฟอร์ม</span>
                </div>
                <span v-if="person.customer_name" class="cell-owner">ผู้จอง: {{ person.customer_name }}</span>
                <span v-if="person.missing_labels.length" class="docs-missing">ยังขาด: {{ person.missing_labels.join(', ') }}</span>
              </div>
              <div class="docs-files">
                <template v-for="doc in person.documents" :key="doc.key">
                  <a
                    v-for="(file, n) in doc.files"
                    :key="file.id"
                    :href="file.url"
                    target="_blank"
                    rel="noopener"
                    class="border-pass-file"
                    :title="file.original_name"
                  >
                    <img v-if="file.is_image && file.url" :src="file.url" :alt="doc.label" />
                    <span v-else class="material-symbols-rounded">description</span>
                    <small>{{ doc.label }}<template v-if="doc.files.length > 1"> {{ n + 1 }}</template></small>
                  </a>
                  <span v-if="doc.is_missing" class="border-pass-file missing"><small>ยังไม่ส่ง{{ doc.label }}</small></span>
                </template>
              </div>
              <div class="docs-row-actions">
                <button v-if="person.sign_url" class="btn-export-mini docs" @click="copySignLink(person)">
                  <span class="material-symbols-rounded">{{ roundDocs.copied === person.passenger_id ? 'check' : 'content_copy' }}</span>
                  {{ roundDocs.copied === person.passenger_id ? 'ก๊อปแล้ว' : 'ก๊อปลิงก์เซ็น' }}
                </button>
                <button
                  class="btn-export-mini docs"
                  :disabled="!!roundDocs.downloading || (!roundDocs.data.permit_form && !person.file_count)"
                  @click="downloadRoundDocs(person)"
                >
                  <span class="material-symbols-rounded">{{ roundDocs.downloading === person.passenger_id ? 'hourglass_top' : 'download' }}</span>
                  ดาวน์โหลดของคนนี้
                </button>
              </div>
            </div>

            <!-- สตาฟประจำรอบ — อุทยานลงทะเบียนทีมงานด้วย ข้อมูลเติมจากโปรไฟล์ของสตาฟ -->
            <template v-if="filteredRoundDocsStaff.length">
              <h3 class="docs-section-title">
                ทีมงานประจำรอบ
                <small>ข้อมูลในแบบฟอร์มมาจากโปรไฟล์ของสตาฟ · สตาฟเซ็นเองในแอปเมนูงานสตาฟ หรือลิงก์</small>
              </h3>
              <div v-for="member in filteredRoundDocsStaff" :key="`staff-${member.user_id}`" class="docs-row">
                <div class="docs-person">
                  <strong>
                    {{ member.index }}. {{ [member.title, member.name].filter(Boolean).join(' ') }}
                    <em v-if="member.nickname" class="cell-nickname">({{ member.nickname }})</em>
                  </strong>
                  <div class="cell-chips">
                    <span class="tiny-chip staff">ทีมงาน</span>
                    <span v-if="member.permit_signed === true" class="tiny-chip check">เซ็นแบบฟอร์มแล้ว</span>
                    <span v-else-if="member.permit_signed === false" class="tiny-chip unsigned">ยังไม่เซ็นแบบฟอร์ม</span>
                  </div>
                  <span v-if="member.missing_profile.length" class="docs-missing">
                    โปรไฟล์ยังขาด: {{ member.missing_profile.join(', ') }} (ช่องนี้ในฟอร์มจะว่าง)
                  </span>
                </div>
                <div class="docs-files"></div>
                <div class="docs-row-actions">
                  <button v-if="member.sign_url" class="btn-export-mini docs" @click="copyStaffSignLink(member)">
                    <span class="material-symbols-rounded">{{ roundDocs.copied === `staff-${member.user_id}` ? 'check' : 'content_copy' }}</span>
                    {{ roundDocs.copied === `staff-${member.user_id}` ? 'ก๊อปแล้ว' : 'ก๊อปลิงก์เซ็น' }}
                  </button>
                  <button
                    v-if="member.permit_signed === false && !member.released"
                    class="btn-export-mini docs"
                    :disabled="member.reminded_today || roundDocs.busy === `remind-${member.user_id}`"
                    @click="remindStaffPermit(member)"
                  >
                    <span class="material-symbols-rounded">{{ member.reminded_today ? 'check' : 'notifications' }}</span>
                    {{ member.reminded_today ? 'เตือนแล้ววันนี้' : 'เตือนในแอป' }}
                  </button>
                  <button
                    v-if="member.permit_signed === true"
                    class="btn-export-mini docs"
                    :disabled="roundDocs.busy === `clear-${member.user_id}`"
                    @click="clearStaffPermit(member)"
                  >
                    <span class="material-symbols-rounded">ink_eraser</span>
                    ล้างลายเซ็น
                  </button>
                  <button
                    class="btn-export-mini docs"
                    :disabled="!!roundDocs.downloading"
                    @click="downloadRoundDocs(member)"
                  >
                    <span class="material-symbols-rounded">{{ roundDocs.downloading === `staff-${member.user_id}` ? 'hourglass_top' : 'download' }}</span>
                    ดาวน์โหลดของคนนี้
                  </button>
                </div>
              </div>
            </template>
          </template>
        </div>
      </div>
    </div>

    <div class="modal-overlay" v-if="exportPicker.open" @click.self="closeExportPicker">
      <div class="modal-card" style="max-width: 520px">
        <div class="modal-header">
          <div>
            <h2 class="modal-title">
              <span class="material-symbols-rounded" style="vertical-align:-4px;">table_view</span>
              ส่งออกรายชื่อเป็น Excel
            </h2>
            <p class="modal-subtitle">
              {{ exportPicker.title }} · {{ exportPickerPassengerCount() }} คน · ติ๊กเลือกคอลัมน์ที่ต้องการ
            </p>
          </div>
          <button class="modal-close" @click="closeExportPicker">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>

        <div class="modal-body">
          <div class="export-col-actions">
            <span class="export-col-count">เลือกแล้ว {{ selectedExportCount }} คอลัมน์</span>
            <div class="export-col-buttons">
              <button type="button" class="export-chip-btn" @click="setAllExportColumns(true)">เลือกทั้งหมด</button>
              <button type="button" class="export-chip-btn" @click="setAllExportColumns(false)">ล้างทั้งหมด</button>
            </div>
          </div>
          <div class="export-col-grid">
            <label
              v-for="col in exportColumns"
              :key="col.key"
              class="export-col-option"
              :class="{ active: exportPicker.selected[col.key] }"
            >
              <input type="checkbox" v-model="exportPicker.selected[col.key]" />
              <span>{{ col.label }}</span>
            </label>
          </div>
          <p class="export-note">
            หมายเหตุ: คอลัมน์ “ลำดับ” จะถูกใส่ให้อัตโนมัติ · เรียงคอลัมน์ตามลำดับด้านบน ·
            วันเกิด/อายุ จะเว้นว่างสำหรับผู้เดินทางที่ยังไม่มีข้อมูล
          </p>
        </div>

        <div class="modal-footer">
          <button class="btn-secondary" @click="closeExportPicker">ยกเลิก</button>
          <button
            class="btn-primary"
            :disabled="!exportPickerPassengerCount() || !selectedExportCount"
            @click="exportSelectedCsv"
          >
            <span class="material-symbols-rounded">download</span>
            ดาวน์โหลด CSV
          </button>
        </div>
      </div>
    </div>

    <div class="modal-overlay" v-if="insurancePicker.open" @click.self="closeInsurancePicker">
      <div class="modal-card" style="max-width: 560px">
        <div class="modal-header">
          <div>
            <h2 class="modal-title">
              <span class="material-symbols-rounded" style="vertical-align:-4px;">picture_as_pdf</span>
              รายชื่อส่งประกัน (PDF / Excel)
            </h2>
            <p class="modal-subtitle">
              {{ insurancePicker.schedules.length }} รอบ · ผู้เดินทาง {{ insurancePickerPassengerCount }} คน
              <template v-if="insurancePicker.includeStaff"> · สตาฟ {{ insurancePickerStaffCount }} คน</template>
            </p>
          </div>
          <button class="modal-close" @click="closeInsurancePicker">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>

        <div class="modal-body">
          <label class="pdf-field">
            <span class="pdf-field-label">หัวข้อเอกสาร</span>
            <input v-model="insurancePicker.title" class="pdf-field-input" placeholder="รายชื่อส่งประกัน" />
          </label>
          <label class="pdf-field">
            <span class="pdf-field-label">ข้อความใต้หัวข้อ <em>(ไม่บังคับ)</em></span>
            <textarea
              v-model="insurancePicker.note"
              class="pdf-field-input"
              rows="2"
              placeholder="เช่น เลขกรมธรรม์ ชื่อบริษัทประกัน หรือช่วงวันคุ้มครอง"
            ></textarea>
          </label>

          <div class="pdf-section-label">ส่วนประกอบ</div>
          <div class="export-col-grid pdf-option-grid">
            <label class="export-col-option" :class="{ active: insurancePicker.includeStaff }">
              <input type="checkbox" v-model="insurancePicker.includeStaff" />
              <span>รวมรายชื่อสตาฟประจำรอบ ({{ insurancePickerStaffCount }} คน)</span>
            </label>
            <label class="export-col-option" :class="{ active: insurancePicker.showSummary }">
              <input type="checkbox" v-model="insurancePicker.showSummary" />
              <span>สรุปจำนวนใต้หัวข้อ</span>
            </label>
            <label class="export-col-option" :class="{ active: insurancePicker.showRoundInfo }">
              <input type="checkbox" v-model="insurancePicker.showRoundInfo" />
              <span>ป้ายรถ/จำนวนคนของแต่ละรอบ</span>
            </label>
          </div>

          <div class="export-col-actions" style="margin-top: 16px">
            <span class="export-col-count">คอลัมน์ในตาราง · เลือกแล้ว {{ selectedInsuranceColumns.length }}</span>
            <div class="export-col-buttons">
              <button type="button" class="export-chip-btn" @click="setAllInsuranceColumns(true)">เลือกทั้งหมด</button>
              <button type="button" class="export-chip-btn" @click="setAllInsuranceColumns(false)">ล้างทั้งหมด</button>
            </div>
          </div>
          <div class="export-col-grid">
            <label
              v-for="col in insuranceColumns"
              :key="col.key"
              class="export-col-option"
              :class="{ active: insurancePicker.selected[col.key] }"
            >
              <input type="checkbox" v-model="insurancePicker.selected[col.key]" />
              <span>{{ col.label }}</span>
            </label>
          </div>
          <p class="export-note">
            คอลัมน์ “#” ใส่ให้อัตโนมัติ · สตาฟต่อท้ายตารางของแต่ละรอบ เลขลำดับต่อกัน
            ช่องที่ไม่มีข้อมูลของสตาฟ (เช่น เลขจอง ที่นั่ง จุดรับ) จะเป็น “-” ·
            ระบบจำคอลัมน์ที่เลือกไว้ใช้ครั้งหน้า
          </p>
        </div>

        <div class="modal-footer">
          <button class="btn-secondary" @click="closeInsurancePicker">ยกเลิก</button>
          <button
            class="btn-secondary"
            :disabled="!insurancePickerPassengerCount || !selectedInsuranceColumns.length || buildingInsuranceXlsx"
            @click="downloadInsuranceXlsx"
          >
            <span class="material-symbols-rounded">table_view</span>
            {{ buildingInsuranceXlsx ? 'กำลังสร้าง…' : 'ดาวน์โหลด Excel' }}
          </button>
          <button
            class="btn-primary"
            :disabled="!insurancePickerPassengerCount || !selectedInsuranceColumns.length"
            @click="printInsurancePdf"
          >
            <span class="material-symbols-rounded">print</span>
            สร้าง PDF
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { useAdminStore } from '../../stores/admin';
import api from '../../lib/axios';
import SeatMap from '../../components/SeatMap.vue';
import { escapeHtml } from '../../lib/html';
import { apiErrorMessage } from '../../lib/apiError';
import { openPendingTab } from '../../lib/openTab';
import { paymentMethodLabel } from '../../lib/bookingPayment';

const admin = useAdminStore();

const schedules = computed(() => Array.isArray(admin.calendarEvents) ? admin.calendarEvents : []);
const filters = reactive({
  search: '',
  status: '',
  region: '',
  dateRange: 'upcoming',
  sortBy: 'date',
  attentionOnly: false,
  withPassengersOnly: false,
});

const selectedSchedule = ref(null);
const activeModal = ref(null);
const seatData = ref(null);
const seatError = ref('');
const loadingSeats = ref(false);
const lastUpdated = ref('');

// Detail modal — tabbed so the full manifest can be shown without a scroll marathon.
const detailTab = ref('overview');
const manifestSearch = ref('');
const manifestType = ref('all');

// Payments tab — slip URLs are signed and short-lived, so they are fetched when
// the tab is first opened rather than shipped with the calendar payload.
const schedulePaymentBookings = ref([]);
const loadingPayments = ref(false);
const paymentsError = ref('');
const slipPreview = ref(null);

function scheduleStaff(schedule) {
  return Array.isArray(schedule?.staff) ? schedule.staff : [];
}

function staffDisplayName(staff) {
  return staff.nickname || staff.name || '-';
}

function staffInitial(staff) {
  return (staff.name || '?').charAt(0).toUpperCase();
}

const statusLabels = {
  open: 'เปิดรับจอง',
  closed: 'ปิด',
  full: 'เต็ม',
  cancelled: 'ยกเลิก',
};

const bookingStatusLabels = {
  pending: 'รอดำเนินการ',
  confirmed: 'ยืนยันแล้ว',
  cancelled: 'ยกเลิก',
  refunded: 'คืนเงินแล้ว',
};

const paymentTypeLabels = {
  full: 'ชำระเต็มจำนวน',
  deposit: 'มัดจำ',
  installment: 'ผ่อนชำระ',
};

const tripTypeLabels = {
  trekking: 'เดินป่า',
  diving: 'ดำน้ำ',
  snorkeling: 'ดำน้ำตื้น',
  climbing: 'ปีนผา',
};

const transportLabels = {
  van: 'รถตู้',
  boat: 'เรือ',
  bus: 'รถบัส',
  flight: 'เครื่องบิน',
};

const regionLabels = {
  bangkok: 'กรุงเทพมหานคร',
  north: 'ภาคเหนือ',
  central: 'ภาคกลาง',
  south: 'ภาคใต้',
  east: 'ภาคตะวันออก',
  northeast: 'ภาคอีสาน',
  west: 'ภาคตะวันตก',
  other: 'ไม่ระบุภาค',
};

const regionOrder = ['bangkok', 'central', 'north', 'northeast', 'east', 'west', 'south', 'other'];

const regionOptions = computed(() => {
  const keys = new Set(schedules.value.map((sch) => sch.trip_region || 'other'));
  return [...keys]
    .sort((a, b) => regionSortValue(a) - regionSortValue(b))
    .map((key) => ({ value: key, label: regionLabels[key] || key }));
});

const hasActiveFilters = computed(() => {
  return Boolean(
    filters.search ||
    filters.status ||
    filters.region ||
    filters.dateRange !== 'upcoming' ||
    filters.sortBy !== 'date' ||
    filters.attentionOnly ||
    filters.withPassengersOnly
  );
});

const allStats = computed(() => buildStats(schedules.value));
const visibleManifestCount = computed(() => filteredSchedules.value.reduce((total, sch) => total + schedulePassengerCount(sch), 0));
const activeFilterChips = computed(() => {
  const chips = [];

  if (filters.search) chips.push({ key: 'search', label: `ค้นหา: ${filters.search}` });
  if (filters.status) chips.push({ key: 'status', label: `สถานะ: ${statusLabels[filters.status] || filters.status}` });
  if (filters.region) chips.push({ key: 'region', label: `ภูมิภาค: ${regionLabels[filters.region] || filters.region}` });
  if (filters.dateRange !== 'upcoming') chips.push({ key: 'dateRange', label: `ช่วงวันที่: ${dateRangeLabels[filters.dateRange] || filters.dateRange}` });
  if (filters.sortBy !== 'date') chips.push({ key: 'sortBy', label: `เรียงตาม: ${sortLabels[filters.sortBy] || filters.sortBy}` });
  if (filters.attentionOnly) chips.push({ key: 'attentionOnly', label: 'ต้องติดตาม' });
  if (filters.withPassengersOnly) chips.push({ key: 'withPassengersOnly', label: 'มีรายชื่อผู้เดินทาง' });

  return chips;
});

const filteredSchedules = computed(() => {
  const query = normalizeText(filters.search);
  const today = startOfDay(new Date());

  return schedules.value
    .filter((sch) => {
      if (filters.status && sch.status !== filters.status) return false;
      if (filters.region && (sch.trip_region || 'other') !== filters.region) return false;
      if (filters.attentionOnly && !needsAttention(sch)) return false;
      if (filters.withPassengersOnly && !schedulePassengerCount(sch)) return false;

      if (query) {
        const pickupText = (sch.pickup_points || [])
          .map((pt) => `${pt.region_label || ''} ${pt.pickup_location || ''} ${pt.notes || ''}`)
          .join(' ');
        const haystack = normalizeText(`${sch.trip_title || ''} ${sch.vehicle || ''} ${transportLabels[sch.transport_type] || ''} ${pickupText}`);
        if (!haystack.includes(query)) return false;
      }

      return inSelectedDateRange(sch, today);
    })
    .sort(sortSchedules);
});

const visibleStats = computed(() => buildStats(filteredSchedules.value));

const groupedDaySchedules = computed(() => {
  const dayMap = {};

  filteredSchedules.value.forEach((sch) => {
    const dayKey = sch.start || 'unknown';
    const tripId = sch.trip_id || `trip-${sch.trip_title || 'unknown'}`;
    const regionKey = sch.trip_region || 'other';

    if (!dayMap[dayKey]) {
      dayMap[dayKey] = {
        date_key: dayKey,
        date_label: formatDate(dayKey, 'long'),
        trips: {},
        regions: new Set(),
        schedule_count: 0,
        available_seats: 0,
        booked_seats: 0,
        regular_passengers: 0,
        join_trip_passengers: 0,
        total_passengers: 0,
        total_amount: 0,
      };
    }

    if (!dayMap[dayKey].trips[tripId]) {
      dayMap[dayKey].trips[tripId] = {
        trip_id: tripId,
        trip_title: sch.trip_title || 'ไม่ระบุชื่อทริป',
        trip_type: sch.trip_type || 'other',
        trip_type_label: tripTypeLabels[sch.trip_type] || sch.trip_type || 'อื่น ๆ',
        schedules: [],
        available_seats: 0,
        booked_seats: 0,
        total_seats: 0,
        regular_passengers: 0,
        regular_amount: 0,
        join_trip_passengers: 0,
        join_trip_amount: 0,
        total_passengers: 0,
        total_amount: 0,
      };
    }

    const regularPassengers = getRegularPassengers(sch);
    const joinTripPassengers = getJoinTripPassengers(sch);
    const regularAmount = getRegularAmount(sch);
    const joinTripAmount = getJoinTripAmount(sch);

    const trip = dayMap[dayKey].trips[tripId];
    trip.schedules.push(sch);
    trip.available_seats += safeNumber(sch.available_seats);
    trip.booked_seats += safeNumber(sch.booked_seats);
    trip.total_seats += safeNumber(sch.total_seats);
    trip.regular_passengers += regularPassengers;
    trip.regular_amount += regularAmount;
    trip.join_trip_passengers += joinTripPassengers;
    trip.join_trip_amount += joinTripAmount;
    trip.total_passengers += regularPassengers + joinTripPassengers;
    trip.total_amount += regularAmount + joinTripAmount;

    dayMap[dayKey].regions.add(regionKey);
    dayMap[dayKey].schedule_count += 1;
    dayMap[dayKey].available_seats += safeNumber(sch.available_seats);
    dayMap[dayKey].booked_seats += safeNumber(sch.booked_seats);
    dayMap[dayKey].regular_passengers += regularPassengers;
    dayMap[dayKey].join_trip_passengers += joinTripPassengers;
    dayMap[dayKey].total_passengers += regularPassengers + joinTripPassengers;
    dayMap[dayKey].total_amount += regularAmount + joinTripAmount;
  });

  return Object.values(dayMap)
    .map((day) => ({
      ...day,
      region_count: day.regions.size,
      regions: [...day.regions],
      trips: Object.values(day.trips)
        .map((trip) => ({
          ...trip,
          schedules: [...trip.schedules].sort(sortSchedules),
        }))
        .sort((a, b) => a.trip_title.localeCompare(b.trip_title, 'th')),
    }))
    .sort((a, b) => dateValue(a.date_key) - dateValue(b.date_key));
});

/* ───── Detail modal derivations ──────────────────────────────────────────
   The manifest is one row per passenger, so booking-level figures (paid,
   total, check-in) must be de-duplicated by booking before being summed. */

const detailPassengers = computed(() => schedulePassengers(selectedSchedule.value));

const detailBookings = computed(() => {
  const bookings = new Map();

  detailPassengers.value.forEach((person) => {
    if (!bookings.has(person.booking_id)) {
      bookings.set(person.booking_id, person);
    }
  });

  return [...bookings.values()];
});

const detailCheckedInCount = computed(() => detailBookings.value.filter((booking) => booking.checked_in).length);

const detailPayments = computed(() => {
  return detailBookings.value.reduce((totals, booking) => {
    const total = safeNumber(booking.total_amount);
    const paid = safeNumber(booking.paid_amount);
    const addons = safeNumber(booking.addons_total);
    const rentals = safeNumber(booking.rentals_total);

    totals.total += total;
    totals.paid += paid;
    totals.outstanding += Math.max(0, total - paid);
    totals.unpaidBookings += total - paid > 0 ? 1 : 0;
    // ค่าเช่าอุปกรณ์แยกไว้ต่างหาก — ของอยู่ในมือเราแล้ว เงินก้อนนี้จึงเป็นกำไรล้วน
    totals.addons += addons;
    totals.rentals += rentals;
    totals.trip += booking.trip_amount !== undefined && booking.trip_amount !== null
      ? safeNumber(booking.trip_amount)
      : total - addons - rentals - safeNumber(booking.options_total);
    totals.options += safeNumber(booking.options_total);
    totals.rentalBookings += rentals > 0 ? 1 : 0;

    return totals;
  }, { total: 0, paid: 0, outstanding: 0, unpaidBookings: 0, trip: 0, addons: 0, options: 0, rentals: 0, rentalBookings: 0 });
});

const manifestTypeOptions = computed(() => [
  { value: 'all', label: 'ทั้งหมด', count: detailPassengers.value.length },
  { value: 'regular', label: 'จองปกติ', count: detailPassengers.value.filter((p) => p.booking_type === 'regular').length },
  { value: 'join_trip', label: 'จอยทริป', count: detailPassengers.value.filter((p) => p.booking_type === 'join_trip').length },
]);

const filteredManifest = computed(() => {
  const query = normalizeText(manifestSearch.value);

  return detailPassengers.value.filter((person) => {
    if (manifestType.value !== 'all' && person.booking_type !== manifestType.value) return false;
    if (!query) return true;

    const haystack = normalizeText([
      person.title,
      person.name,
      person.nickname,
      person.booking_ref,
      person.phone,
      person.customer_name,
      person.id_card,
      person.pickup_location,
    ].filter(Boolean).join(' '));

    return haystack.includes(query);
  });
});

const showDiveColumn = computed(() => detailPassengers.value.some((p) => p.dive_cert_level || p.cert_number));

const detailPickupPoints = computed(() => {
  const points = selectedSchedule.value?.pickup_points || [];

  return points.map((point) => ({
    ...point,
    passengers: detailPassengers.value.filter((p) => !p.is_custom_pickup && p.pickup_location === point.pickup_location),
  }));
});

const customPickupPassengers = computed(() => detailPassengers.value.filter((p) => p.is_custom_pickup));
const noPickupPassengers = computed(() => detailPassengers.value.filter((p) => !p.is_custom_pickup && !p.pickup_location));

const detailTabs = computed(() => [
  { key: 'overview', label: 'ภาพรวม', icon: 'dashboard', count: null },
  { key: 'passengers', label: 'ผู้เดินทาง', icon: 'groups', count: detailPassengers.value.length },
  { key: 'payments', label: 'การชำระเงิน', icon: 'receipt_long', count: detailBookings.value.length },
  { key: 'pickups', label: 'จุดรับ', icon: 'location_on', count: detailPickupPoints.value.length + customPickupPassengers.value.length },
  { key: 'addons', label: 'รายการเสริม', icon: 'add_shopping_cart', count: scheduleAddons(selectedSchedule.value).length },
  { key: 'rentals', label: 'อุปกรณ์เช่า', icon: 'backpack', count: scheduleRentals(selectedSchedule.value).length },
]);

function buildStats(items) {
  const tripIds = new Set();
  const regionIds = new Set();

  return items.reduce((stats, sch) => {
    tripIds.add(sch.trip_id || sch.trip_title);
    regionIds.add(sch.trip_region || 'other');

    const availableSeats = safeNumber(sch.available_seats);

    stats.totalSchedules += 1;
    stats.openSchedules += sch.status === 'open' ? 1 : 0;
    stats.availableSeats += availableSeats;
    stats.bookedSeats += safeNumber(sch.booked_seats);
    stats.attentionSchedules += needsAttention(sch) ? 1 : 0;
    stats.regularPassengers += getRegularPassengers(sch);
    stats.regularAmount += getRegularAmount(sch);
    stats.joinTripPassengers += getJoinTripPassengers(sch);
    stats.joinTripAmount += getJoinTripAmount(sch);
    stats.totalPassengers += getTotalPassengers(sch);
    stats.totalAmount += getTotalAmount(sch);
    stats.totalTrips = tripIds.size;
    stats.totalRegions = regionIds.size;

    return stats;
  }, {
    totalSchedules: 0,
    openSchedules: 0,
    availableSeats: 0,
    bookedSeats: 0,
    attentionSchedules: 0,
    regularPassengers: 0,
    regularAmount: 0,
    joinTripPassengers: 0,
    joinTripAmount: 0,
    totalPassengers: 0,
    totalAmount: 0,
    totalTrips: 0,
    totalRegions: 0,
  });
}

function inSelectedDateRange(sch, today) {
  if (filters.dateRange === 'all') return true;

  const start = startOfDay(scheduleDate(sch.start));
  if (!start) return false;

  if (filters.dateRange === 'today') {
    return start.getTime() === today.getTime();
  }

  if (filters.dateRange === 'week') {
    return start >= today && start <= addDays(today, 7);
  }

  if (filters.dateRange === 'month') {
    return start >= today && start <= addDays(today, 30);
  }

  return start >= today;
}

function sortSchedules(a, b) {
  if (filters.sortBy === 'available') {
    return safeNumber(a.available_seats) - safeNumber(b.available_seats) || dateValue(a.start) - dateValue(b.start);
  }

  if (filters.sortBy === 'booked') {
    return safeNumber(b.booked_seats) - safeNumber(a.booked_seats) || dateValue(a.start) - dateValue(b.start);
  }

  if (filters.sortBy === 'price') {
    return safeNumber(a.price) - safeNumber(b.price) || dateValue(a.start) - dateValue(b.start);
  }

  return dateValue(a.start) - dateValue(b.start);
}

function resetFilters() {
  filters.search = '';
  filters.status = '';
  filters.region = '';
  filters.dateRange = 'upcoming';
  filters.sortBy = 'date';
  filters.attentionOnly = false;
  filters.withPassengersOnly = false;
}

async function fetchData() {
  try {
    admin.error = null;
    const start = new Date();
    start.setMonth(start.getMonth() - 1);

    const end = new Date();
    end.setFullYear(end.getFullYear() + 1);

    await admin.fetchCalendarSchedules({
      start: toDateKey(start),
      end: toDateKey(end),
    });

    lastUpdated.value = new Date().toLocaleTimeString('th-TH', {
      hour: '2-digit',
      minute: '2-digit',
    });
  } catch (e) {
    console.error('Failed to fetch schedules', e);
  }
}

function removeFilter(key) {
  if (key === 'search') filters.search = '';
  if (key === 'status') filters.status = '';
  if (key === 'region') filters.region = '';
  if (key === 'dateRange') filters.dateRange = 'upcoming';
  if (key === 'sortBy') filters.sortBy = 'date';
  if (key === 'attentionOnly') filters.attentionOnly = false;
  if (key === 'withPassengersOnly') filters.withPassengersOnly = false;
}

function openDetails(sch) {
  selectedSchedule.value = sch;
  activeModal.value = 'details';
  detailTab.value = 'overview';
  manifestSearch.value = '';
  manifestType.value = 'all';
  schedulePaymentBookings.value = [];
  paymentsError.value = '';
  seatData.value = null;
  seatError.value = '';
}

async function loadSchedulePayments(scheduleId) {
  loadingPayments.value = true;
  paymentsError.value = '';

  try {
    const res = await api.get(`/admin/calendar/schedules/${scheduleId}/payments`);
    schedulePaymentBookings.value = res.data?.data || [];
  } catch (e) {
    console.error('Failed to fetch schedule payments', e);
    paymentsError.value = apiErrorMessage(e, 'ไม่สามารถโหลดข้อมูลการชำระเงินได้');
  } finally {
    loadingPayments.value = false;
  }
}

function openSlip(entry, booking) {
  slipPreview.value = {
    ...entry,
    booking_ref: booking.booking_ref,
    customer_name: booking.customer_name,
  };
}

function closeSlip() {
  slipPreview.value = null;
}

function ocrLabel(status) {
  const labels = {
    pending: '⏳ รอตรวจยอด',
    verified: '✅ ผ่านอัตโนมัติ (เดิม)',
    failed: '❌ ต้องตรวจสอบ',
    manually_approved: '✅ อนุมัติแล้ว',
    rejected: '🚫 ปฏิเสธแล้ว',
  };

  return labels[status] || '— ยังไม่ตรวจ';
}

async function viewSeatLayout(sch) {
  selectedSchedule.value = sch;
  activeModal.value = 'seats';
  loadingSeats.value = true;
  seatData.value = null;
  seatError.value = '';

  try {
    const res = await api.get(`/schedules/${sch.id}/seats`);
    seatData.value = res.data?.data || null;
  } catch (e) {
    console.error('Failed to fetch seat layout', e);
    seatError.value = apiErrorMessage(e, 'ไม่สามารถโหลดผังที่นั่งได้');
  } finally {
    loadingSeats.value = false;
  }
}

function closeModal() {
  selectedSchedule.value = null;
  activeModal.value = null;
  slipPreview.value = null;
  schedulePaymentBookings.value = [];
  seatData.value = null;
  seatError.value = '';
}

function cardClasses(sch) {
  return {
    'card-full': safeNumber(sch.available_seats) === 0 || sch.status === 'full',
    'card-low': safeNumber(sch.available_seats) > 0 && safeNumber(sch.available_seats) <= 3,
    'card-closed': ['closed', 'cancelled'].includes(sch.status),
  };
}

function needsAttention(sch) {
  const availableSeats = safeNumber(sch.available_seats);
  const totalSeats = safeNumber(sch.total_seats);
  const activeStatus = ['open', 'full'].includes(sch?.status);

  return activeStatus && totalSeats > 0 && (availableSeats <= 3 || sch.status === 'full');
}

function availabilityLabel(sch) {
  if (sch?.status === 'cancelled') return 'ยกเลิกแล้ว';
  if (sch?.status === 'closed') return 'ปิดรับจอง';
  if (sch?.status === 'full' || safeNumber(sch.available_seats) === 0) return 'เต็มแล้ว';
  if (safeNumber(sch.available_seats) <= 3) return 'ใกล้เต็ม';
  return 'พร้อมขาย';
}

function availabilityClass(sch) {
  return {
    'availability-full': sch?.status === 'full' || safeNumber(sch.available_seats) === 0,
    'availability-low': sch?.status === 'open' && safeNumber(sch.available_seats) > 0 && safeNumber(sch.available_seats) <= 3,
    'availability-open': sch?.status === 'open' && safeNumber(sch.available_seats) > 3,
    'availability-muted': ['closed', 'cancelled'].includes(sch?.status),
  };
}

function progressClass(sch) {
  return {
    'progress-full': sch?.status === 'full' || safeNumber(sch.available_seats) === 0,
    'progress-low': sch?.status === 'open' && safeNumber(sch.available_seats) > 0 && safeNumber(sch.available_seats) <= 3,
  };
}

function seatTextClass(sch) {
  const availableSeats = safeNumber(sch.available_seats);
  return {
    'text-full': availableSeats === 0,
    'text-low': availableSeats > 0 && availableSeats <= 3,
    'text-accent': availableSeats > 3,
  };
}

function seatFillWidth(sch) {
  const totalSeats = safeNumber(sch.total_seats);
  if (!totalSeats) return '0%';
  return `${Math.min(100, (safeNumber(sch.booked_seats) / totalSeats) * 100)}%`;
}

function seatFillPercent(sch) {
  const totalSeats = safeNumber(sch.total_seats);
  if (!totalSeats) return 0;
  return Math.min(100, Math.round((safeNumber(sch.booked_seats) / totalSeats) * 100));
}

function getRegularPassengers(sch) {
  if (sch?.regular_passengers_count !== undefined && sch?.regular_passengers_count !== null) {
    return safeNumber(sch.regular_passengers_count);
  }

  return safeNumber(sch?.booked_seats);
}

function getRegularAmount(sch) {
  if (sch?.regular_total_amount !== undefined && sch?.regular_total_amount !== null) {
    return safeNumber(sch.regular_total_amount);
  }

  return getRegularPassengers(sch) * safeNumber(sch?.price);
}

function getJoinTripPassengers(sch) {
  return safeNumber(sch?.join_trip_passengers_count);
}

function getJoinTripAmount(sch) {
  return safeNumber(sch?.join_trip_total_amount);
}

/**
 * "จองแล้ว 3/10 · ว่าง 7" — join_trip_seats = null คือแอดมินยังไม่ได้กำหนดเพดาน
 * (รับไม่จำกัด) จึงบอกได้แค่จำนวนที่จองมาแล้ว
 */
function joinTripSeatLabel(sch) {
  const booked = getJoinTripPassengers(sch);
  const total = sch?.join_trip_seats;
  if (total === null || total === undefined) {
    return `จองแล้ว ${booked} คน · ไม่จำกัด`;
  }

  return `จองแล้ว ${booked}/${total} · ว่าง ${Math.max(0, Number(total) - booked)}`;
}

function getTotalPassengers(sch) {
  if (sch?.total_passengers !== undefined && sch?.total_passengers !== null) {
    return safeNumber(sch.total_passengers);
  }

  return getRegularPassengers(sch) + getJoinTripPassengers(sch);
}

function getTotalAmount(sch) {
  if (sch?.total_amount !== undefined && sch?.total_amount !== null) {
    return safeNumber(sch.total_amount);
  }

  return getRegularAmount(sch) + getJoinTripAmount(sch);
}

function schedulePassengers(sch) {
  return Array.isArray(sch?.passenger_manifest) ? sch.passenger_manifest : [];
}

function schedulePassengerCount(sch) {
  return schedulePassengers(sch).length;
}

function scheduleAddons(sch) {
  return Array.isArray(sch?.addons_summary) ? sch.addons_summary : [];
}

function scheduleAddonsItemCount(sch) {
  return scheduleAddons(sch).reduce((sum, addon) => sum + (Number(addon?.total_quantity) || 0), 0);
}

function scheduleAddonsTotal(sch) {
  return scheduleAddons(sch).reduce((sum, addon) => sum + (Number(addon?.total_price) || 0), 0);
}

function scheduleRentals(sch) {
  return Array.isArray(sch?.rentals_summary) ? sch.rentals_summary : [];
}

function scheduleRentalsItemCount(sch) {
  return scheduleRentals(sch).reduce((sum, item) => sum + (Number(item?.total_quantity) || 0), 0);
}

/* ยอดค่าเช่าอุปกรณ์ของรอบ — อ่านยอดที่เซิร์ฟเวอร์รวมมาให้ก่อน แล้วค่อยถอยไป
   บวกจากรายการ เผื่อ payload รุ่นเก่าที่ยังไม่มีฟิลด์นี้ */
function getRentalsAmount(sch) {
  if (sch?.rentals_total_amount !== undefined && sch?.rentals_total_amount !== null) {
    return safeNumber(sch.rentals_total_amount);
  }

  return scheduleRentals(sch).reduce((sum, item) => sum + (Number(item?.total_price) || 0), 0);
}

/* ค่าทริปล้วนของใบจองเดียว — ใช้ยอดที่เซิร์ฟเวอร์แกะมาให้ถ้ามี */
function bookingTripAmount(booking) {
  if (booking?.trip_amount !== undefined && booking?.trip_amount !== null) {
    return safeNumber(booking.trip_amount);
  }

  return safeNumber(booking?.total_amount) - safeNumber(booking?.addons_total) - safeNumber(booking?.rentals_total)
    - safeNumber(booking?.options_total);
}

/* ค่าทริปล้วน = ยอดรวม − ของเสริม − ค่าเช่าอุปกรณ์ */
function getTripOnlyAmount(sch) {
  if (sch?.trip_total_amount !== undefined && sch?.trip_total_amount !== null) {
    return safeNumber(sch.trip_total_amount);
  }

  return getTotalAmount(sch) - scheduleAddonsTotal(sch) - getRentalsAmount(sch) - safeNumber(sch?.options_total_amount);
}

function fullPassengerName(person) {
  return [person?.title, person?.name].filter(Boolean).join(' ') || '-';
}

function healthSummary(person) {
  return [
    person?.allergies ? `แพ้: ${person.allergies}` : '',
    person?.health_notes ? `สุขภาพ: ${person.health_notes}` : '',
    person?.halal_food ? 'อาหารฮาลาล' : '',
  ].filter(Boolean).join(' / ') || '-';
}

function emergencySummary(person) {
  const name = [person?.emergency_contact, person?.emergency_relation && `(${person.emergency_relation})`].filter(Boolean).join(' ');
  return [name, person?.emergency_phone].filter(Boolean).join(' / ') || '-';
}

/* ───── PDF รายชื่อส่งประกัน ──────────────────────────────────────────────
   กดปุ่มแล้วเปิดหน้าต่างให้แอดมินพิมพ์หัวข้อเอง ติ๊กคอลัมน์ที่จะโชว์ และเลือก
   รวมสตาฟประจำรอบเข้าไปได้ — สตาฟต่อท้ายตารางเดียวกัน เลขลำดับต่อกัน เพราะ
   บริษัทประกันนับรวมทุกคนที่ไปในรอบ ค่าที่เลือกจำไว้ในเครื่อง (localStorage)
   รอบหน้ากดแล้วได้แบบเดิม ส่วนหัวข้อขึ้นตามรอบทุกครั้ง */

function pickupText(person) {
  return [person?.pickup_region, person?.pickup_location].filter(Boolean).join(' / ') || '-';
}

function travelDocumentNo(person) {
  return person?.id_card || person?.passport_no || '-';
}

// value(person, sch) สำหรับผู้เดินทาง, staff(st) สำหรับสตาฟ — ไม่มี staff = ช่องนั้นเป็น "-"
// html: true คือคืน HTML ที่ escape แล้วเอง (ไฟล์ Excel ใช้ text/staffText แทน);
// width คือสัดส่วนความกว้างคอลัมน์ ใช้ทั้ง PDF และ Excel
const insuranceColumns = [
  {
    key: 'name',
    label: 'ชื่อผู้เดินทาง',
    width: 2.2,
    html: true,
    value: (p) => `<strong>${escapeHtml(fullPassengerName(p))}</strong>${p.name_issue ? '<span class="name-issue">⚠ ต้องขอชื่อไทยตามบัตร</span>' : ''}`,
    staff: (st) => `<strong>${escapeHtml(fullPassengerName(st))}</strong>`,
    text: fullPassengerName,
    staffText: fullPassengerName,
  },
  { key: 'nickname', label: 'ชื่อเล่น', width: 1, value: (p) => p.nickname, staff: (st) => st.nickname },
  { key: 'name_en', label: 'ชื่อภาษาอังกฤษ', width: 1.8, value: (p) => p.name_en, staff: (st) => st.name_en },
  { key: 'booking_type', label: 'ประเภท', width: 0.9, value: (p) => p.booking_type_label, staff: () => 'สตาฟ' },
  { key: 'booking_ref', label: 'เลขจอง', width: 1.4, value: (p) => p.booking_ref },
  { key: 'id_card', label: 'เลขบัตร/พาสปอร์ต', width: 1.5, value: travelDocumentNo, staff: travelDocumentNo },
  { key: 'birth_date', label: 'วันเกิด', width: 1.1, value: (p) => p.birth_date && formatBirthDate(p.birth_date), staff: (st) => st.birth_date && formatBirthDate(st.birth_date) },
  { key: 'age', label: 'อายุ', width: 0.6, value: (p) => p.age, staff: (st) => st.age },
  { key: 'phone', label: 'โทรศัพท์', width: 1.2, value: (p) => p.phone, staff: (st) => st.phone },
  { key: 'blood_group', label: 'เลือด', width: 0.6, value: (p) => p.blood_group, staff: (st) => st.blood_group },
  { key: 'weight', label: 'น้ำหนัก', width: 0.7, value: (p) => p.weight },
  { key: 'health', label: 'แพ้/สุขภาพ/อาหาร', width: 1.8, value: healthSummary, staff: healthSummary },
  { key: 'emergency', label: 'ติดต่อฉุกเฉิน', width: 1.6, value: emergencySummary, staff: emergencySummary },
  {
    key: 'seat',
    label: 'ที่นั่ง',
    width: 0.9,
    value: (p) => (p.seat_labels || []).join(', ') || (p.booking_type === 'join_trip' ? 'จอยทริป' : '-'),
  },
  {
    key: 'pickup',
    label: 'จุดรับ',
    width: 1.8,
    html: true,
    value: (p) => `${escapeHtml(pickupText(p))}${p.is_custom_pickup && p.custom_pickup_lat != null ? `<span>${escapeHtml(`${p.custom_pickup_lat}, ${p.custom_pickup_lng}`)}</span>` : ''}`,
    text: (p) => [pickupText(p), p.is_custom_pickup && p.custom_pickup_lat != null ? `${p.custom_pickup_lat}, ${p.custom_pickup_lng}` : ''].filter(Boolean).join('\n'),
  },
];

// ชุดเริ่มต้น = คอลัมน์ที่ PDF เดิมเคยโชว์ทั้งหมด
const DEFAULT_INSURANCE_KEYS = ['name', 'booking_type', 'booking_ref', 'id_card', 'phone', 'blood_group', 'weight', 'health', 'emergency', 'seat', 'pickup'];
const INSURANCE_PREFS_KEY = 'admin.insurancePdf.v1';

function loadInsurancePrefs() {
  try {
    return JSON.parse(localStorage.getItem(INSURANCE_PREFS_KEY) || 'null') || {};
  } catch {
    return {};
  }
}

const insurancePrefs = loadInsurancePrefs();
const insurancePicker = reactive({
  open: false,
  schedules: [],
  title: '',
  note: '',
  includeStaff: insurancePrefs.includeStaff ?? false,
  showSummary: insurancePrefs.showSummary ?? true,
  showRoundInfo: insurancePrefs.showRoundInfo ?? true,
  selected: Object.fromEntries(insuranceColumns.map((c) => [
    c.key,
    Array.isArray(insurancePrefs.columns) ? insurancePrefs.columns.includes(c.key) : DEFAULT_INSURANCE_KEYS.includes(c.key),
  ])),
});

const selectedInsuranceColumns = computed(() => insuranceColumns.filter((c) => insurancePicker.selected[c.key]));

const insurancePickerStaffCount = computed(
  () => insurancePicker.schedules.reduce((total, sch) => total + scheduleStaff(sch).length, 0),
);

const insurancePickerPassengerCount = computed(
  () => insurancePicker.schedules.reduce((total, sch) => total + schedulePassengerCount(sch), 0),
);

function saveInsurancePrefs() {
  try {
    localStorage.setItem(INSURANCE_PREFS_KEY, JSON.stringify({
      columns: selectedInsuranceColumns.value.map((c) => c.key),
      includeStaff: insurancePicker.includeStaff,
      showSummary: insurancePicker.showSummary,
      showRoundInfo: insurancePicker.showRoundInfo,
    }));
  } catch {
    // โหมดส่วนตัว/ปิด storage — แค่จำค่าไม่ได้ ไม่กระทบการพิมพ์
  }
}

function openInsurancePicker(scheduleItems, title) {
  const withPassengers = scheduleItems.filter((sch) => schedulePassengerCount(sch));
  if (!withPassengers.length) return;
  insurancePicker.schedules = withPassengers;
  insurancePicker.title = title;
  insurancePicker.note = '';
  insurancePicker.open = true;
}

function closeInsurancePicker() {
  insurancePicker.open = false;
  insurancePicker.schedules = [];
}

function setAllInsuranceColumns(value) {
  insuranceColumns.forEach((c) => {
    insurancePicker.selected[c.key] = value;
  });
}

function exportScheduleInsurancePdf(sch) {
  if (!sch || !schedulePassengerCount(sch)) return;
  openInsurancePicker([sch], `รายชื่อส่งประกัน - ${sch.trip_title || 'ทริป'} - ${formatDate(sch.start)}`);
}

function exportVisibleInsurancePdf() {
  openInsurancePicker(filteredSchedules.value, 'รายชื่อส่งประกันตามรอบที่แสดง');
}

function insuranceOptions() {
  return {
    title: insurancePicker.title.trim() || 'รายชื่อส่งประกัน',
    note: insurancePicker.note.trim(),
    cols: selectedInsuranceColumns.value,
    includeStaff: insurancePicker.includeStaff,
    showSummary: insurancePicker.showSummary,
    showRoundInfo: insurancePicker.showRoundInfo,
  };
}

function printInsurancePdf() {
  if (!selectedInsuranceColumns.value.length) return;
  saveInsurancePrefs();
  exportInsurancePdf(insurancePicker.schedules, insuranceOptions());
  closeInsurancePicker();
}

const buildingInsuranceXlsx = ref(false);

async function downloadInsuranceXlsx() {
  if (!selectedInsuranceColumns.value.length || buildingInsuranceXlsx.value) return;
  saveInsurancePrefs();
  buildingInsuranceXlsx.value = true;
  try {
    await exportInsuranceXlsx(insurancePicker.schedules, insuranceOptions());
    closeInsurancePicker();
  } catch (e) {
    console.error(e);
    alert('สร้างไฟล์ Excel ไม่สำเร็จ ลองใหม่อีกครั้ง');
  } finally {
    buildingInsuranceXlsx.value = false;
  }
}

function insuranceCell(col, raw) {
  if (col.html) return raw || '-';
  return escapeHtml(raw === null || raw === undefined || raw === '' ? '-' : raw);
}

function exportInsurancePdf(scheduleItems, { title, note, cols, includeStaff, showSummary, showRoundInfo }) {
  const generatedAt = new Date().toLocaleString('th-TH');
  const staffOf = (sch) => (includeStaff ? scheduleStaff(sch) : []);
  const totalPassengers = scheduleItems.reduce((total, sch) => total + schedulePassengerCount(sch), 0);
  const totalStaff = scheduleItems.reduce((total, sch) => total + staffOf(sch).length, 0);
  const nameIssues = cols.some((c) => c.key === 'name')
    ? scheduleItems.reduce((total, sch) => total + schedulePassengers(sch).filter((p) => p.name_issue).length, 0)
    : 0;

  // # กว้างคงที่ ที่เหลือแบ่งตามสัดส่วน width ของคอลัมน์ที่เลือก
  const totalWidth = cols.reduce((sum, c) => sum + c.width, 0);
  const colgroup = `<colgroup><col style="width:28px">${cols.map((c) => `<col style="width:${((c.width / totalWidth) * 100).toFixed(2)}%">`).join('')}</colgroup>`;
  const headRow = `<tr><th>#</th>${cols.map((c) => `<th>${escapeHtml(c.label)}</th>`).join('')}</tr>`;

  const scheduleSections = scheduleItems.map((sch) => {
    const passengers = schedulePassengers(sch);
    const staff = staffOf(sch);
    const passengerRows = passengers.map((person, index) => `
      <tr>
        <td>${index + 1}</td>
        ${cols.map((c) => `<td>${insuranceCell(c, c.value(person, sch))}</td>`).join('')}
      </tr>
    `).join('');
    const staffRows = staff.length
      ? `<tr class="group-row"><td colspan="${cols.length + 1}">สตาฟประจำรอบ ${staff.length} คน</td></tr>`
        + staff.map((st, index) => `
          <tr class="staff-row">
            <td>${passengers.length + index + 1}</td>
            ${cols.map((c) => `<td>${insuranceCell(c, c.staff ? c.staff(st) : null)}</td>`).join('')}
          </tr>
        `).join('')
      : '';

    const roundMeta = showRoundInfo
      ? `<div class="schedule-meta">
          <span>${escapeHtml(sch.vehicle || transportLabels[sch.transport_type] || '-')}</span>
          <span>ผู้เดินทาง ${passengers.length} คน</span>
          <span>ปกติ ${getRegularPassengers(sch)} / จอยทริป ${getJoinTripPassengers(sch)}</span>
          ${staff.length ? `<span>สตาฟ ${staff.length} คน</span>` : ''}
        </div>`
      : '';

    return `
      <section class="schedule-section">
        <div class="schedule-head">
          <div>
            <h2>${escapeHtml(sch.trip_title || '-')}</h2>
            <p>${escapeHtml(formatDate(sch.start, 'long'))}${sch.end && sch.end !== sch.start ? ` - ${escapeHtml(formatDate(sch.end, 'long'))}` : ''}</p>
          </div>
          ${roundMeta}
        </div>
        <table>
          ${colgroup}
          <thead>${headRow}</thead>
          <tbody>${passengerRows}${staffRows}</tbody>
        </table>
      </section>
    `;
  }).join('');

  const summary = showSummary
    ? `<div class="doc-meta">
        <span>สร้างเมื่อ ${escapeHtml(generatedAt)}</span>
        <span>จำนวนรอบ ${scheduleItems.length}</span>
        <span>ผู้เดินทางทั้งหมด ${totalPassengers} คน</span>
        ${includeStaff ? `<span>สตาฟ ${totalStaff} คน · รวม ${totalPassengers + totalStaff} คน</span>` : '<span>รวมทั้งจองปกติและจอยทริป</span>'}
        ${nameIssues ? `<span class="name-issue-count">⚠ ชื่อยังไม่ใช่ภาษาไทย ${nameIssues} คน</span>` : ''}
      </div>`
    : '';

  // ฟอนต์เดียวกับเว็บ — DB Heavent โฮสต์เองบนโดเมนนี้ (ต้องเป็น URL เต็ม เพราะหน้าต่างพิมพ์
  // เป็น about:blank)
  const origin = window.location.origin;
  const html = `<!DOCTYPE html>
    <html>
      <head>
        <meta charset="utf-8">
        <title>${escapeHtml(title)}</title>
        <link rel="stylesheet" href="${origin}/fonts/db-heavent/db-heavent.css">
        <style>
          @page { size: A4 landscape; margin: 10mm; }
          * { box-sizing: border-box; }
          body { font-family: 'DB Heavent', sans-serif; color: #111827; margin: 0; }
          h1 { color: #166534; font-size: 22px; margin: 0 0 6px; }
          h2 { color: #111827; font-size: 15px; margin: 0 0 4px; }
          p { margin: 0; }
          .doc-head { border-bottom: 2px solid #166534; padding-bottom: 10px; margin-bottom: 14px; }
          .doc-note { color: #374151; font-size: 12px; margin: 0 0 8px; white-space: pre-line; }
          .doc-meta { display: flex; gap: 8px; flex-wrap: wrap; color: #4b5563; font-size: 11px; font-weight: 700; }
          .doc-meta span { border: 1px solid #d1d5db; border-radius: 999px; padding: 4px 8px; }
          .schedule-section { break-inside: avoid; margin-top: 16px; }
          .schedule-head { display: flex; justify-content: space-between; gap: 16px; background: #f8fafc; border: 1px solid #d1d5db; padding: 8px; }
          .schedule-head p { color: #4b5563; font-size: 11px; font-weight: 700; }
          .schedule-meta { display: flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end; align-content: flex-start; }
          .schedule-meta span { background: #ecfdf5; border: 1px solid #a7f3d0; color: #047857; border-radius: 999px; padding: 3px 7px; font-size: 10px; font-weight: 700; }
          table { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 8px; }
          th { background: #166534; color: #fff; padding: 5px; text-align: left; font-size: 9px; }
          td { border: 1px solid #d1d5db; padding: 5px; vertical-align: top; font-size: 9px; overflow-wrap: anywhere; }
          td strong, td span { display: block; }
          td span { color: #6b7280; margin-top: 2px; }
          tr:nth-child(even) td { background: #f9fafb; }
          tr.group-row td { background: #fef3c7; color: #92400e; font-weight: 700; }
          tr.staff-row td { background: #fffbeb; }
          td span.name-issue { color: #b91c1c; font-weight: 700; }
          .doc-meta span.name-issue-count { color: #b91c1c; border-color: #fca5a5; }
          .footer { color: #9ca3af; font-size: 9px; margin-top: 18px; text-align: center; }
          * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        </style>
      </head>
      <body>
        <div class="doc-head">
          <h1>${escapeHtml(title)}</h1>
          ${note ? `<p class="doc-note">${escapeHtml(note)}</p>` : ''}
          ${summary}
        </div>
        ${scheduleSections}
        <div class="footer">Luilaykhao Admin - รายชื่อสำหรับส่งประกัน</div>
      </body>
    </html>`;

  const printWindow = openPendingTab();
  if (!printWindow) return;
  printWindow.document.write(html);
  printWindow.document.close();
  // รอฟอนต์โหลดเสร็จก่อนสั่งพิมพ์ ไม่งั้น PDF ออกมาเป็นฟอนต์สำรอง
  printWindow.onload = () => {
    const fonts = printWindow.document.fonts;
    (fonts ? fonts.ready : Promise.resolve()).then(() => printWindow.print());
  };
}

/* ไฟล์ .xlsx หน้าตาเดียวกับ PDF — หัวข้อ/ข้อความ/สรุป แล้วตารางของแต่ละรอบเรียงลงมา
   ในชีตเดียว สตาฟต่อท้ายแต่ละรอบ ExcelJS โหลดตอนกดเท่านั้น (ไลบรารีใหญ่ ไม่ควร
   ติดไปกับหน้านี้ทุกครั้ง) ฟอนต์ฝังในไฟล์ไม่ได้ จึงใช้ Tahoma ที่ทุกเครื่องมีและ
   แสดงภาษาไทยได้ — DB Heavent จะไปโผล่เฉพาะเครื่องที่ลงฟอนต์ไว้ */
const XLSX_FONT = 'Tahoma';
const XLSX_GREEN = 'FF166534';

function insuranceText(col, kind, row, sch) {
  const fn = kind === 'staff'
    ? (col.staffText || (col.html ? null : col.staff))
    : (col.text || col.value);
  const raw = fn ? fn(row, sch) : null;
  return raw === null || raw === undefined || raw === '' ? '-' : raw;
}

async function exportInsuranceXlsx(scheduleItems, { title, note, cols, includeStaff, showSummary, showRoundInfo }) {
  const { default: ExcelJS } = await import('exceljs');
  const staffOf = (sch) => (includeStaff ? scheduleStaff(sch) : []);
  const totalPassengers = scheduleItems.reduce((total, sch) => total + schedulePassengerCount(sch), 0);
  const totalStaff = scheduleItems.reduce((total, sch) => total + staffOf(sch).length, 0);
  const nameIssues = cols.some((c) => c.key === 'name')
    ? scheduleItems.reduce((total, sch) => total + schedulePassengers(sch).filter((p) => p.name_issue).length, 0)
    : 0;

  const workbook = new ExcelJS.Workbook();
  workbook.creator = 'Luilaykhao Admin';
  workbook.created = new Date();
  const sheet = workbook.addWorksheet('รายชื่อส่งประกัน', {
    pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },
  });

  const lastCol = cols.length + 1;
  sheet.columns = [{ width: 5 }, ...cols.map((c) => ({ width: Math.round(c.width * 10) }))];
  const font = (extra = {}) => ({ name: XLSX_FONT, size: 10, ...extra });
  const thin = { style: 'thin', color: { argb: 'FFD1D5DB' } };
  const border = { top: thin, left: thin, bottom: thin, right: thin };
  const fill = (argb) => ({ type: 'pattern', pattern: 'solid', fgColor: { argb } });

  // แถวที่ข้อความยาวคลุมทั้งความกว้างตาราง
  const addBanner = (text, style = {}) => {
    const row = sheet.addRow([text]);
    sheet.mergeCells(row.number, 1, row.number, lastCol);
    const cell = row.getCell(1);
    cell.font = font(style.font);
    cell.alignment = { vertical: 'middle', wrapText: true };
    if (style.fill) cell.fill = fill(style.fill);
    if (style.height) row.height = style.height;
    return row;
  };

  addBanner(title, { font: { size: 16, bold: true, color: { argb: XLSX_GREEN } }, height: 28 });
  if (note) {
    addBanner(note, { font: { color: { argb: 'FF374151' } }, height: Math.max(18, note.split('\n').length * 16) });
  }
  if (showSummary) {
    const parts = [
      `สร้างเมื่อ ${new Date().toLocaleString('th-TH')}`,
      `จำนวนรอบ ${scheduleItems.length}`,
      `ผู้เดินทางทั้งหมด ${totalPassengers} คน`,
      includeStaff ? `สตาฟ ${totalStaff} คน · รวม ${totalPassengers + totalStaff} คน` : 'รวมทั้งจองปกติและจอยทริป',
    ];
    addBanner(parts.join('   ·   '), { font: { size: 9, bold: true, color: { argb: 'FF4B5563' } } });
    if (nameIssues) {
      addBanner(`⚠ ชื่อยังไม่ใช่ภาษาไทย ${nameIssues} คน`, { font: { size: 9, bold: true, color: { argb: 'FFB91C1C' } } });
    }
  }

  scheduleItems.forEach((sch) => {
    const passengers = schedulePassengers(sch);
    const staff = staffOf(sch);
    sheet.addRow([]);

    const dates = `${formatDate(sch.start, 'long')}${sch.end && sch.end !== sch.start ? ` - ${formatDate(sch.end, 'long')}` : ''}`;
    const roundInfo = showRoundInfo
      ? [
          sch.vehicle || transportLabels[sch.transport_type] || '-',
          `ผู้เดินทาง ${passengers.length} คน`,
          `ปกติ ${getRegularPassengers(sch)} / จอยทริป ${getJoinTripPassengers(sch)}`,
          staff.length ? `สตาฟ ${staff.length} คน` : '',
        ].filter(Boolean).join(' · ')
      : '';
    const head = addBanner(`${sch.trip_title || '-'}\n${dates}${roundInfo ? `   ·   ${roundInfo}` : ''}`, {
      font: { bold: true, color: { argb: 'FF111827' } },
      fill: 'FFF8FAFC',
      height: 34,
    });
    head.getCell(1).border = border;

    const headerRow = sheet.addRow(['#', ...cols.map((c) => c.label)]);
    headerRow.eachCell((cell) => {
      cell.font = font({ size: 9, bold: true, color: { argb: 'FFFFFFFF' } });
      cell.fill = fill(XLSX_GREEN);
      cell.border = border;
      cell.alignment = { vertical: 'middle', wrapText: true };
    });
    headerRow.getCell(1).alignment = { vertical: 'middle', horizontal: 'center' };

    const addPerson = (index, values, rowFill, issue) => {
      const row = sheet.addRow([index, ...values]);
      row.eachCell({ includeEmpty: true }, (cell) => {
        cell.font = font({ size: 9 });
        cell.border = border;
        cell.alignment = { vertical: 'top', wrapText: true };
        if (rowFill) cell.fill = fill(rowFill);
      });
      row.getCell(1).alignment = { vertical: 'top', horizontal: 'center' };
      // ⚠ ชื่อไม่ใช่ภาษาไทย — ให้ช่องชื่อเป็นตัวแดงแทนบรรทัดเตือนใน PDF
      const nameIndex = cols.findIndex((c) => c.key === 'name');
      if (issue && nameIndex >= 0) {
        row.getCell(nameIndex + 2).font = font({ size: 9, bold: true, color: { argb: 'FFB91C1C' } });
        row.getCell(nameIndex + 2).note = 'ต้องขอชื่อไทยตามบัตร';
      }
    };

    passengers.forEach((person, index) => {
      addPerson(
        index + 1,
        cols.map((c) => insuranceText(c, 'passenger', person, sch)),
        index % 2 === 1 ? 'FFF9FAFB' : null,
        person.name_issue,
      );
    });

    if (staff.length) {
      const group = addBanner(`สตาฟประจำรอบ ${staff.length} คน`, {
        font: { size: 9, bold: true, color: { argb: 'FF92400E' } },
        fill: 'FFFEF3C7',
      });
      group.getCell(1).border = border;
      staff.forEach((st, index) => {
        addPerson(passengers.length + index + 1, cols.map((c) => insuranceText(c, 'staff', st, sch)), 'FFFFFBEB', false);
      });
    }
  });

  const buffer = await workbook.xlsx.writeBuffer();
  const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = `${title.replace(/[\\/:*?"<>|]+/g, '-')}.xlsx`;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

/* ───── Excel (CSV) export of the passenger name list ─────────────────────
   The admin ticks exactly which columns they need in a small modal, so the
   same export serves parks, insurers, hotels, etc. Column order in the file
   follows the order defined here. CSV with a UTF-8 BOM opens cleanly in Excel
   with Thai text intact (same approach as ReportsPage). */

const exportColumns = [
  { key: 'title', label: 'คำนำหน้า', value: (p) => p.title || '' },
  { key: 'name', label: 'ชื่อ-นามสกุล', value: (p) => p.name || '' },
  { key: 'nickname', label: 'ชื่อเล่น', value: (p) => p.nickname || '' },
  { key: 'id_card', label: 'เลขบัตรประชาชน', value: (p) => p.id_card || '' },
  { key: 'travel_document', label: 'เอกสารเดินทาง', value: (p) => ({ border_pass: 'Border Pass', passport: 'พาสปอร์ต' }[p.travel_document] || (p.passport_no ? 'พาสปอร์ต' : '')) },
  { key: 'name_en', label: 'ชื่อภาษาอังกฤษ', value: (p) => p.name_en || '' },
  { key: 'passport_no', label: 'เลขพาสปอร์ต', value: (p) => p.passport_no || '' },
  { key: 'passport_expires_at', label: 'พาสปอร์ตหมดอายุ', value: (p) => p.passport_expires_at || '' },
  { key: 'birth_date', label: 'วันเกิด', value: (p) => p.birth_date || '' },
  { key: 'age', label: 'อายุ', value: (p) => p.age ?? '' },
  { key: 'phone', label: 'เบอร์โทร', value: (p) => p.phone || '' },
  { key: 'blood_group', label: 'กลุ่มเลือด', value: (p) => p.blood_group || '' },
  { key: 'weight', label: 'น้ำหนัก (กก.)', value: (p) => p.weight ?? '' },
  { key: 'allergies', label: 'แพ้อาหาร', value: (p) => p.allergies || '' },
  { key: 'health_notes', label: 'โรคประจำตัว', value: (p) => p.health_notes || '' },
  { key: 'seat_labels', label: 'ที่นั่ง', value: (p) => (p.seat_labels || []).join(' ') },
  { key: 'pickup', label: 'จุดรับ', value: (p) => [p.pickup_region, p.pickup_location].filter(Boolean).join(' - ') },
  { key: 'options', label: 'ตัวเลือก', value: (p) => (p.options || []).map((o) => `${o.group_name}: ${o.choice_name}`).join(', ') },
  { key: 'booking_ref', label: 'รหัสจอง', value: (p) => p.booking_ref || '' },
  { key: 'booking_type_label', label: 'ประเภท', value: (p) => p.booking_type_label || '' },
  { key: 'trip', label: 'ทริป', value: (p, sch) => sch.trip_title || '' },
  { key: 'start', label: 'วันเดินทาง', value: (p, sch) => formatDate(sch.start) },
  { key: 'payment', label: 'ชำระ / ยอดรวม', value: (p) => `${formatCurrency(p.paid_amount)} / ${formatCurrency(p.total_amount)}` },
];

const DEFAULT_EXPORT_KEYS = ['title', 'name', 'id_card'];

const exportPicker = reactive({
  open: false,
  schedules: [],
  title: '',
  // key → boolean; kept across opens so the admin's last choice sticks.
  selected: Object.fromEntries(exportColumns.map((c) => [c.key, DEFAULT_EXPORT_KEYS.includes(c.key)])),
});
const savingBirthId = ref(null);

const selectedExportCount = computed(
  () => exportColumns.filter((c) => exportPicker.selected[c.key]).length,
);

function openExportPicker(scheduleItems, title) {
  const withPassengers = scheduleItems.filter((sch) => schedulePassengerCount(sch));
  if (!withPassengers.length) return;
  exportPicker.schedules = withPassengers;
  exportPicker.title = title;
  exportPicker.open = true;
}

function closeExportPicker() {
  exportPicker.open = false;
  exportPicker.schedules = [];
}

function setAllExportColumns(value) {
  exportColumns.forEach((c) => {
    exportPicker.selected[c.key] = value;
  });
}

function exportPickerPassengerCount() {
  return exportPicker.schedules.reduce((total, sch) => total + schedulePassengerCount(sch), 0);
}

function exportSelectedCsv() {
  const cols = exportColumns.filter((c) => exportPicker.selected[c.key]);
  if (!cols.length) return;

  const headers = ['ลำดับ', ...cols.map((c) => c.label)];
  const rows = [];
  let index = 0;
  exportPicker.schedules.forEach((sch) => {
    schedulePassengers(sch).forEach((person) => {
      index += 1;
      rows.push([index, ...cols.map((c) => c.value(person, sch))]);
    });
  });

  downloadCsv(headers, rows, exportPicker.title || 'รายชื่อผู้เดินทาง');
  closeExportPicker();
}

function downloadCsv(headers, rows, filename) {
  const BOM = '﻿';
  const esc = (value) => `"${String(value ?? '').replaceAll('"', '""')}"`;
  const csv = BOM + [headers.map(esc).join(','), ...rows.map((row) => row.map(esc).join(','))].join('\n');
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = `${filename}.csv`;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

// รายชื่อทำ Border Pass ของรอบ — โหลดตอนกดเปิดเท่านั้น (ลิงก์รูปบัตรเป็น signed URL
// อายุสั้น และไม่ควรติดไปกับข้อมูลปฏิทินที่โหลดทุกรอบ)
const borderPass = reactive({ open: false, loading: false, busy: false, data: null });

const borderPassPending = computed(() => (borderPass.data?.passengers || [])
  .filter((person) => !person.submitted_at && !person.switched_to_passport));

async function reloadBorderPass() {
  if (!borderPass.data?.schedule_id) return;
  const res = await api.get(`/admin/calendar/schedules/${borderPass.data.schedule_id}/border-pass`);
  borderPass.data = res.data.data;
}

// ยื่นด่านแล้ว = ล็อกไม่ให้ลูกค้าเปลี่ยนเป็นพาสปอร์ตเอง และค่าทำไม่คืน (BorderPassFeeService)
async function markBorderPassSubmitted(people, submitted) {
  if (!submitted && !confirm('เอาเครื่องหมาย "ยื่นทำแล้ว" ออก? ลูกค้าจะเปลี่ยนเป็นพาสปอร์ตเองได้อีก')) return;
  borderPass.busy = true;
  try {
    await api.post(`/admin/calendar/schedules/${borderPass.data.schedule_id}/border-pass/submitted`, {
      passenger_ids: people.map((person) => person.passenger_id),
      submitted,
    });
    await reloadBorderPass();
  } catch (e) {
    alert(apiErrorMessage(e, 'บันทึกไม่สำเร็จ'));
  } finally {
    borderPass.busy = false;
  }
}

// เรียกเก็บค่าทำย้อนหลัง (ยอดจองไม่เคยมีค่าทำ / ลูกค้าเปลี่ยนเป็นพาสปอร์ตหลังทีมงานยื่นแล้ว)
// ยอดเข้าใบจองเป็น "ยอดเพิ่มเติม" ลูกค้าได้ push และจ่ายในแอปได้
async function chargeBorderPassFee(person) {
  const fallback = borderPass.data?.fee || 100;
  const input = prompt(
    `เรียกเก็บค่าทำ Border Pass ของ ${person.name} (${person.booking_ref}) เข้ายอดจอง\nจำนวนเงิน (บาท):`,
    String(fallback),
  );
  if (input === null) return;
  const amount = Number(input);
  if (!Number.isFinite(amount) || amount <= 0) {
    alert('จำนวนเงินไม่ถูกต้อง');
    return;
  }
  borderPass.busy = true;
  try {
    const res = await api.post(`/admin/bookings/${person.booking_ref}/border-pass-fee`, {
      passenger_ids: [person.passenger_id],
      amount,
    });
    alert(`${res.data.message} · ใบนี้ค้างจ่าย ${formatCurrency(res.data.data.extra_due)}`);
    await reloadBorderPass();
  } catch (e) {
    alert(apiErrorMessage(e, 'เรียกเก็บไม่สำเร็จ'));
  } finally {
    borderPass.busy = false;
  }
}

async function openBorderPass(sch) {
  borderPass.open = true;
  borderPass.loading = true;
  borderPass.data = null;
  try {
    const res = await api.get(`/admin/calendar/schedules/${sch.id}/border-pass`);
    borderPass.data = res.data.data;
  } catch (e) {
    borderPass.open = false;
    alert(apiErrorMessage(e, 'โหลดรายชื่อ Border Pass ไม่สำเร็จ'));
  } finally {
    borderPass.loading = false;
  }
}

// เอกสารของรอบ — แบบฟอร์มอุทยาน + ไฟล์ที่ลูกค้าแนบ โหลดตอนกดเปิดเท่านั้นเหมือน Border Pass
// (ลิงก์ไฟล์เป็น signed URL อายุสั้น) ZIP สร้างที่เซิร์ฟเวอร์ทุกครั้ง ไม่มีไฟล์ค้าง
const roundDocs = reactive({ open: false, loading: false, data: null, schedule: null, filter: 'all', downloading: null, copied: null, busy: null, remindNote: '' });

function hasRoundDocuments(sch) {
  return Boolean(sch?.permit_form_name || sch?.document_requirement_count || sch?.border_pass_count);
}

const roundDocsPeople = computed(() => (roundDocs.data?.passengers || []).map((p, i) => ({ ...p, index: i + 1 })));

// สตาฟประจำรอบต่อท้ายลูกทริป — เลขลำดับต่อจากลูกทริป ตรงกับชื่อโฟลเดอร์ใน ZIP
const roundDocsStaff = computed(() => (roundDocs.data?.staff || []).map((m, i) => ({
  ...m,
  index: roundDocsPeople.value.length + i + 1,
})));

const roundDocsUnsignedTotal = computed(() => (roundDocs.data?.unsigned_count || 0) + (roundDocs.data?.staff_unsigned_count || 0));

const roundDocsFilterOptions = computed(() => {
  const people = roundDocsPeople.value;
  const staff = roundDocsStaff.value;
  const options = [{ value: 'all', label: 'ทั้งหมด', count: people.length + staff.length }];
  if (roundDocs.data?.permit_form?.requires_signature) {
    options.push({
      value: 'unsigned',
      label: 'ยังไม่เซ็น',
      count: people.filter((p) => p.permit_signed === false).length + staff.filter((m) => m.permit_signed === false).length,
    });
  }
  options.push({ value: 'missing', label: 'ขาดเอกสาร', count: people.filter((p) => p.missing_labels.length).length });
  return options;
});

const filteredRoundDocs = computed(() => roundDocsPeople.value.filter((p) => {
  if (roundDocs.filter === 'unsigned') return p.permit_signed === false;
  if (roundDocs.filter === 'missing') return p.missing_labels.length > 0;
  return true;
}));

// "ขาดเอกสาร" คือไฟล์ที่ลูกค้าแนบ สตาฟไม่มี — ซ่อนทีมงานในแท็บนั้น
const filteredRoundDocsStaff = computed(() => roundDocsStaff.value.filter((m) => {
  if (roundDocs.filter === 'unsigned') return m.permit_signed === false;
  return roundDocs.filter !== 'missing';
}));

async function openRoundDocs(sch) {
  Object.assign(roundDocs, { open: true, loading: true, data: null, schedule: sch, filter: 'all', copied: null, remindNote: '' });
  // ช่องติ๊กของรอบก่อนไม่ต้องค้างเปิด (ค่าที่ติ๊กยังจำไว้)
  formFill.open = false;
  try {
    const res = await api.get(`/admin/calendar/schedules/${sch.id}/documents`);
    roundDocs.data = res.data.data;
    // ตัวเลขบนการ์ดมาจากตอนโหลดปฏิทิน — ให้ตรงกับที่เพิ่งเห็นในโมดัล
    if (roundDocs.data.permit_form?.requires_signature) sch.permit_unsigned_count = roundDocsUnsignedTotal.value;
  } catch (e) {
    roundDocs.open = false;
    alert(apiErrorMessage(e, 'โหลดเอกสารของรอบไม่สำเร็จ'));
  } finally {
    roundDocs.loading = false;
  }
}

function saveBlob(data, type, filename) {
  const url = URL.createObjectURL(new Blob([data], { type }));
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);
  URL.revokeObjectURL(url);
}

// คำตอบ error ของคำขอแบบ blob เป็น Blob — แกะข้อความภาษาไทยจาก JSON ข้างใน
async function blobErrorMessage(e, fallback) {
  try {
    const body = JSON.parse(await e.response.data.text());
    return body.message || fallback;
  } catch {
    return fallback;
  }
}

function safeFileName(name) {
  return String(name || '').replace(/[\\/:*?"<>|]+/g, ' ').trim() || 'เอกสาร';
}

// ไม่ส่ง person = ทั้งรอบ (โฟลเดอร์ละคน) · ส่ง person = เฉพาะคนนั้น (ลูกทริปหรือสตาฟ)
async function downloadRoundDocs(person = null) {
  const data = roundDocs.data;
  if (!data || roundDocs.downloading) return;
  const isStaff = Boolean(person?.user_id);
  roundDocs.downloading = person ? (isStaff ? `staff-${person.user_id}` : person.passenger_id) : 'all';
  try {
    const res = await api.get(`/admin/calendar/schedules/${data.schedule_id}/documents/download`, {
      params: person ? (isStaff ? { staff_user_id: person.user_id } : { passenger_id: person.passenger_id }) : {},
      responseType: 'blob',
    });
    const who = person ? `${isStaff ? 'ทีมงาน-' : ''}${person.name}` : data.trip_title;
    saveBlob(res.data, 'application/zip', `เอกสาร-${safeFileName(who)}-${data.departure_date || data.schedule_id}.zip`);
  } catch (e) {
    alert(await blobErrorMessage(e, 'ดาวน์โหลดเอกสารไม่สำเร็จ'));
  } finally {
    roundDocs.downloading = null;
  }
}

async function downloadRoundPermitPdf() {
  const data = roundDocs.data;
  if (!data?.permit_form || roundDocs.downloading) return;
  roundDocs.downloading = 'permit';
  try {
    const res = await api.get(`/admin/schedules/${data.schedule_id}/permit-forms`, { responseType: 'blob' });
    saveBlob(res.data, 'application/pdf', `แบบฟอร์ม-${safeFileName(data.permit_form.name)}-${data.departure_date || data.schedule_id}.pdf`);
  } catch (e) {
    alert(await blobErrorMessage(e, 'สร้างแบบฟอร์มไม่สำเร็จ'));
  } finally {
    roundDocs.downloading = null;
  }
}

// ข้อมูลกรอกฟอร์ม: ติ๊กเลือกช่อง → ZIP (data.json ทั้งรอบ + โฟลเดอร์ละคน + autofill.js)
// รายการช่องมาจาก config/form_fill.php · ค่าที่ติ๊กจำไว้ในเครื่องนี้ (localStorage)
const FORM_FILL_PREFS_KEY = 'admin.formFill.fields';
const formFill = reactive({ open: false, loading: false, error: '', groups: [], selected: [] });

const formFillItems = computed(() => formFill.groups.flatMap((g) => g.items));
// แบบฟอร์มอุทยานติ๊กไม่ได้ในรอบที่ทริปไม่ได้ผูกแบบฟอร์ม — ไม่ส่งไป ไม่นับ
const formFillChosen = computed(() => formFill.selected.filter((id) => !formFillDisabled(id)));

function formFillDisabled(id) {
  return id === 'permit_file' && !roundDocs.data?.permit_form;
}

function setFormFillSelection(mode) {
  const items = formFillItems.value;
  formFill.selected = mode === 'all'
    ? items.map((i) => i.id)
    : mode === 'none' ? [] : items.filter((i) => i.default).map((i) => i.id);
}

async function toggleFormFill() {
  formFill.open = !formFill.open;
  if (!formFill.open || formFill.groups.length || formFill.loading) return;
  formFill.loading = true;
  formFill.error = '';
  try {
    const res = await api.get('/admin/form-fill/options');
    formFill.groups = res.data?.data?.groups || [];
    let saved = null;
    try {
      saved = JSON.parse(localStorage.getItem(FORM_FILL_PREFS_KEY) || 'null');
    } catch {
      saved = null;
    }
    const known = new Set(formFillItems.value.map((i) => i.id));
    if (Array.isArray(saved)) formFill.selected = saved.filter((id) => known.has(id));
    else setFormFillSelection('default');
  } catch (e) {
    formFill.error = apiErrorMessage(e, 'โหลดรายการข้อมูลไม่สำเร็จ');
  } finally {
    formFill.loading = false;
  }
}

watch(() => [...formFill.selected], (ids) => {
  if (!formFill.groups.length) return;
  try {
    localStorage.setItem(FORM_FILL_PREFS_KEY, JSON.stringify(ids));
  } catch {
    // โหมดส่วนตัว/ปิด storage — ไม่จำก็ได้
  }
});

async function downloadFormFill() {
  const data = roundDocs.data;
  if (!data || roundDocs.downloading || !formFillChosen.value.length) return;
  roundDocs.downloading = 'form-fill';
  try {
    const res = await api.get(`/admin/calendar/schedules/${data.schedule_id}/form-fill`, {
      params: { fields: formFillChosen.value.join(',') },
      responseType: 'blob',
    });
    saveBlob(res.data, 'application/zip', `data-json-${safeFileName(data.trip_title)}-${data.departure_date || data.schedule_id}.zip`);
  } catch (e) {
    alert(await blobErrorMessage(e, 'ส่งออกข้อมูลไม่สำเร็จ'));
  } finally {
    roundDocs.downloading = null;
  }
}

async function copyRoundDocsText(text, key) {
  try {
    await navigator.clipboard.writeText(text);
    roundDocs.copied = key;
    setTimeout(() => {
      if (roundDocs.copied === key) roundDocs.copied = null;
    }, 2000);
  } catch {
    window.prompt('ก๊อปข้อความนี้', text);
  }
}

function copySignLink(person) {
  if (person.share_text) copyRoundDocsText(person.share_text, person.passenger_id);
}

function copyStaffSignLink(member) {
  if (member.share_text) copyRoundDocsText(member.share_text, `staff-${member.user_id}`);
}

// เตือนทั้งรอบ — ห้องแชทวันละครั้ง ใบที่เตือนไปแล้ววันนี้เซิร์ฟเวอร์ข้ามให้เอง กดซ้ำได้ไม่สแปม
async function remindRoundPermit() {
  const data = roundDocs.data;
  if (!confirm(`เตือนลูกทริปที่ยังไม่เซ็น ${data.unsigned_count} คน?\nโพสต์รายชื่อในห้องแชทของรอบ และส่งแจ้งเตือนถึงคนจองของแต่ละใบ`)) return;
  roundDocs.busy = 'remind-round';
  roundDocs.remindNote = '';
  try {
    const res = await api.post(`/admin/schedules/${data.schedule_id}/permit-reminder`);
    roundDocs.remindNote = res.data.message || 'ส่งแจ้งเตือนแล้ว';
  } catch (e) {
    alert(apiErrorMessage(e, 'ส่งแจ้งเตือนไม่สำเร็จ'));
  } finally {
    roundDocs.busy = null;
  }
}

async function remindStaffPermit(member) {
  const data = roundDocs.data;
  roundDocs.busy = `remind-${member.user_id}`;
  try {
    await api.post(`/admin/schedules/${data.schedule_id}/staff/${member.user_id}/permit-reminder`);
    member.reminded_today = true;
    const row = data.staff.find((m) => m.user_id === member.user_id);
    if (row) row.reminded_today = true;
  } catch (e) {
    alert(apiErrorMessage(e, 'ส่งแจ้งเตือนไม่สำเร็จ'));
  } finally {
    roundDocs.busy = null;
  }
}

async function clearStaffPermit(member) {
  if (!confirm(`ล้างลายเซ็นของ ${member.nickname || member.name}? สตาฟต้องเซ็นใหม่อีกครั้ง`)) return;
  roundDocs.busy = `clear-${member.user_id}`;
  try {
    await api.delete(`/admin/schedules/${roundDocs.data.schedule_id}/staff/${member.user_id}/permit-signature`);
    await openRoundDocs(roundDocs.schedule);
  } catch (e) {
    alert(apiErrorMessage(e, 'ล้างลายเซ็นไม่สำเร็จ'));
  } finally {
    roundDocs.busy = null;
  }
}

function copyAllSignLinks() {
  const people = [...roundDocsPeople.value, ...roundDocsStaff.value].filter((p) => p.sign_url);
  if (!people.length) return;
  const data = roundDocs.data;
  const text = [
    `แบบฟอร์มอุทยาน ${data.trip_title || ''}${data.permit_form?.deadline_label ? ` (เซ็นภายใน ${data.permit_form.deadline_label})` : ''} — ใครยังไม่เซ็น กดลิงก์ของตัวเองได้เลยครับ (ไม่ต้องสมัครสมาชิก)`,
    '',
    ...people.map((p) => `• ${p.nickname || p.name}: ${p.sign_url}`),
  ].join('\n');
  copyRoundDocsText(text, 'all');
}

// Scope helpers — a round, a whole trip, or everything currently shown.
function exportScheduleCsv(sch) {
  openExportPicker([sch], `รายชื่อ - ${sch.trip_title || 'ทริป'} - ${formatDate(sch.start)}`);
}

function exportTripCsv(trip) {
  openExportPicker(trip.schedules, `รายชื่อ - ${trip.trip_title || 'ทริป'}`);
}

function exportVisibleCsv() {
  openExportPicker(filteredSchedules.value, 'รายชื่อผู้เดินทางตามรอบที่แสดง');
}

// Backfill / correct a passenger's birth date from the manifest table.
async function saveBirthDate(person, event) {
  const value = event?.target?.value;
  if (!value) return;
  savingBirthId.value = person.id;
  try {
    const res = await api.patch(`/admin/passengers/${person.id}`, { birth_date: value });
    person.birth_date = res.data?.data?.birth_date ?? value;
    person.age = res.data?.data?.age ?? null;
  } catch (e) {
    alert(e.response?.data?.message ?? 'บันทึกวันเกิดไม่สำเร็จ');
  } finally {
    savingBirthId.value = null;
  }
}

function transportIcon(type) {
  if (type === 'van') return 'airport_shuttle';
  if (type === 'boat') return 'directions_boat';
  if (type === 'bus') return 'directions_bus';
  if (type === 'flight') return 'flight';
  return 'commute';
}

function formatDate(value, style = 'short') {
  const date = scheduleDate(value);
  if (!date) return '-';

  return date.toLocaleDateString('th-TH', {
    day: 'numeric',
    month: style === 'long' ? 'long' : 'short',
    year: 'numeric',
    weekday: style === 'long' ? 'long' : 'short',
  });
}

function formatBirthDate(value) {
  const date = scheduleDate(value);
  if (!date) return '-';

  return date.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: 'numeric' });
}

function formatTime(value) {
  return String(value ?? '').slice(0, 5);
}

function formatDateTime(value) {
  if (!value) return '-';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '-';

  return date.toLocaleString('th-TH', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function scheduleDateRange(sch) {
  const start = formatDate(sch?.start);
  if (!sch?.end || sch.end === sch.start) return start;
  return `${start} - ${formatDate(sch.end)}`;
}

function tripDurationDays(sch) {
  const start = scheduleDate(sch?.start);
  const end = scheduleDate(sch?.end);
  if (!start) return 0;
  if (!end) return 1;
  return Math.max(1, Math.round((end - start) / 86400000) + 1);
}

function formatCurrency(value) {
  return new Intl.NumberFormat('th-TH', {
    style: 'currency',
    currency: 'THB',
    maximumFractionDigits: 0,
  }).format(safeNumber(value));
}

function safeNumber(value) {
  const number = Number(value);
  return Number.isFinite(number) ? number : 0;
}

function normalizeText(value) {
  return String(value || '').trim().toLowerCase();
}

function scheduleDate(value) {
  if (!value) return null;
  const date = new Date(`${value}T00:00:00`);
  return Number.isNaN(date.getTime()) ? null : date;
}

function startOfDay(value) {
  if (!value) return null;
  const date = new Date(value);
  date.setHours(0, 0, 0, 0);
  return date;
}

function addDays(value, days) {
  const date = new Date(value);
  date.setDate(date.getDate() + days);
  return date;
}

function dateValue(value) {
  return scheduleDate(value)?.getTime() || Number.MAX_SAFE_INTEGER;
}

function toDateKey(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function regionSortValue(key) {
  const index = regionOrder.indexOf(key);
  return index === -1 ? 99 : index;
}

const dateRangeLabels = {
  upcoming: 'กำลังจะถึง',
  today: 'วันนี้',
  week: '7 วันข้างหน้า',
  month: '30 วันข้างหน้า',
  all: 'ทั้งหมดที่โหลดมา',
};

const sortLabels = {
  date: 'วันเดินทางเร็วสุด',
  available: 'ที่นั่งว่างน้อยสุด',
  booked: 'จองมากสุด',
  price: 'ราคาต่ำสุด',
};

function handleKeyDown(event) {
  if (event.key !== 'Escape') return;
  if (slipPreview.value) return closeSlip();
  if (activeModal.value) closeModal();
}

watch(activeModal, (modal) => {
  document.body.style.overflow = modal ? 'hidden' : '';
});

// Fetch slips the first time the payments tab is opened for a schedule.
watch(detailTab, (tab) => {
  if (tab !== 'payments' || !selectedSchedule.value) return;
  if (schedulePaymentBookings.value.length || loadingPayments.value) return;
  loadSchedulePayments(selectedSchedule.value.id);
});

onMounted(fetchData);
onMounted(() => window.addEventListener('keydown', handleKeyDown));
onUnmounted(() => {
  window.removeEventListener('keydown', handleKeyDown);
  document.body.style.overflow = '';
});
</script>

<style scoped>
@import url('./admin-shared.css');

.header-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  justify-content: flex-end;
}

.last-updated {
  color: var(--color-text-muted);
  font-size: 12px;
}

.summary-grid {
  display: grid;
  grid-template-columns: repeat(6, minmax(0, 1fr));
  gap: 12px;
  margin-bottom: 18px;
}

.summary-card {
  display: flex;
  align-items: center;
  gap: 12px;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 14px;
}

.summary-icon {
  width: 38px;
  height: 38px;
  border-radius: 8px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #f3f4f6;
  color: #4b5563;
  flex-shrink: 0;
}

.summary-icon.open {
  background: #ecfdf5;
  color: #059669;
}

.summary-icon.people {
  background: #eef2ff;
  color: #4f46e5;
}

.summary-icon.seats {
  background: #eff6ff;
  color: #2563eb;
}

.summary-icon.warning {
  background: #fffbeb;
  color: #d97706;
}

.summary-icon.money {
  background: #f0fdf4;
  color: #15803d;
}

.summary-icon.join {
  background: #ecfdf5;
  color: #059669;
}

.summary-label {
  display: block;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 600;
}

.summary-value {
  display: block;
  color: var(--color-text-dark);
  font-size: 20px;
  line-height: 1.2;
}

.summary-subvalue {
  display: block;
  color: var(--color-accent);
  font-size: 12px;
  font-weight: 800;
  margin-top: 2px;
}

.filters-panel {
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 12px;
  margin-bottom: 20px;
}

.overview-filters {
  align-items: flex-end;
  margin-bottom: 8px;
}

.filter-field {
  display: grid;
  gap: 5px;
  min-width: 132px;
}

.filter-field select {
  width: 100%;
}

.filter-label {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 800;
}

.search-field {
  flex: 1 1 280px;
  min-width: 260px;
}

.search-box.wide {
  min-width: 0;
}

.compact {
  padding-inline: 12px;
  white-space: nowrap;
}

.filter-footnote {
  color: var(--color-text-muted);
  font-size: 12px;
}

.toggle-filter {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 38px;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  background: #ffffff;
  color: var(--color-text-mid);
  cursor: pointer;
  font-size: 13px;
  font-weight: 800;
  padding: 8px 12px;
  white-space: nowrap;
}

.toggle-filter input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}

.toggle-filter .material-symbols-rounded {
  color: var(--color-text-muted);
  font-size: 18px;
}

.toggle-filter.active {
  background: #e8f5ec;
  border-color: #b7dfc5;
  color: var(--color-accent);
}

.toggle-filter.active .material-symbols-rounded {
  color: var(--color-accent);
}

.active-filter-list {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 10px;
}

.filter-chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  border: 1px solid #b7dfc5;
  border-radius: 999px;
  background: #f0faf4;
  color: var(--color-accent);
  cursor: pointer;
  font-size: 12px;
  font-weight: 800;
  padding: 4px 8px 4px 10px;
}

.filter-chip .material-symbols-rounded {
  font-size: 15px;
}

.filter-chip:hover {
  background: #e8f5ec;
}

.overview-container {
  display: block;
}

.alert-card {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 12px 14px;
  margin-bottom: 16px;
  border-radius: 8px;
  border: 1px solid #fecaca;
  background: #fef2f2;
  color: #b91c1c;
  font-size: 13px;
  font-weight: 600;
}

.overview-empty {
  text-align: center;
  padding: 48px;
  color: var(--color-text-muted);
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
}

.overview-empty .btn-secondary {
  margin-top: 12px;
}

.overview-empty .material-symbols-rounded {
  display: block;
  font-size: 48px;
  color: #cbd5e1;
  margin-bottom: 12px;
}

.day-block {
  margin-bottom: 30px;
}

.day-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 14px;
  padding: 14px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  background: var(--color-white);
}

.day-title {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
}

.day-title .material-symbols-rounded {
  width: 38px;
  height: 38px;
  border-radius: 8px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: #e8f5ec;
  color: var(--color-accent);
  flex-shrink: 0;
}

.day-title h2 {
  margin: 0;
  color: var(--color-primary);
  font-size: 20px;
  font-weight: 900;
}

.day-title p {
  margin: 2px 0 0;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
}

.day-metrics {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
  flex-wrap: wrap;
  justify-content: flex-end;
}

.day-metrics span {
  background: var(--color-sand);
  border: 1px solid var(--color-sand-dark);
  border-radius: 999px;
  padding: 4px 10px;
}

.region-block {
  margin-bottom: 30px;
}

.region-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 14px;
  padding-bottom: 12px;
  border-bottom: 2px solid var(--color-sand-dark);
}

.region-title {
  display: flex;
  align-items: center;
  gap: 12px;
}

.region-title .material-symbols-rounded {
  color: var(--color-accent);
}

.region-title h2 {
  margin: 0;
  color: var(--color-primary);
  font-size: 20px;
  font-weight: 800;
}

.region-title p {
  margin: 2px 0 0;
  color: var(--color-text-muted);
  font-size: 12px;
}

.region-metrics {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 600;
  flex-wrap: wrap;
  justify-content: flex-end;
}

.region-metrics span {
  background: var(--color-sand);
  border: 1px solid var(--color-sand-dark);
  border-radius: 999px;
  padding: 4px 10px;
}

.trip-section {
  margin-bottom: 22px;
}

.trip-section-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
  margin-bottom: 12px;
}

.tsh-info {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.tsh-title {
  color: var(--color-text-dark);
  font-size: 17px;
  font-weight: 800;
  margin: 0;
  overflow-wrap: anywhere;
}

.tsh-badge {
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
  padding: 3px 9px;
  white-space: nowrap;
}

.badge-trekking { background: #dcfce7; color: #166534; }
.badge-diving { background: #dbeafe; color: #1e40af; }
.badge-snorkeling { background: #e0f2fe; color: #075985; }
.badge-climbing { background: #fef3c7; color: #92400e; }
.badge-other { background: #f3f4f6; color: #4b5563; }

.tsh-count {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 2px;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
}

.schedule-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(310px, 100%), 1fr));
  gap: 14px;
}

.schedule-card {
  display: flex;
  flex-direction: column;
  gap: 12px;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 14px;
  transition: box-shadow 0.15s, transform 0.15s, border-color 0.15s;
}

.schedule-card:hover {
  transform: translateY(-1px);
  border-color: #b7dfc5;
  box-shadow: 0 8px 20px rgba(17, 24, 39, 0.05);
}

.card-full {
  border-left: 4px solid #ef4444;
}

.card-low {
  border-left: 4px solid #f59e0b;
}

.card-closed {
  opacity: 0.75;
}

.card-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.card-badges {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
  min-width: 0;
}

.availability-badge {
  display: inline-flex;
  align-items: center;
  min-height: 22px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 900;
  padding: 3px 9px;
  white-space: nowrap;
}

.availability-open {
  background: #ecfdf5;
  color: #047857;
}

.availability-low {
  background: #fffbeb;
  color: #b45309;
}

.availability-full {
  background: #fef2f2;
  color: #b91c1c;
}

.availability-muted {
  background: #f3f4f6;
  color: #6b7280;
}

.sch-price {
  color: var(--color-accent);
  font-weight: 800;
  white-space: nowrap;
}

.sch-dates {
  display: grid;
  gap: 8px;
  background: var(--color-sand);
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 10px;
}

.date-item,
.info-row {
  display: flex;
  align-items: center;
  gap: 9px;
  min-width: 0;
}

.date-item .material-symbols-rounded,
.info-row .material-symbols-rounded {
  color: var(--color-text-muted);
  font-size: 19px;
  flex-shrink: 0;
}

.date-info {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.d-label {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 700;
}

.d-value {
  color: var(--color-text-dark);
  font-size: 14px;
  font-weight: 700;
}

.info-row {
  color: var(--color-text-mid);
  font-size: 13px;
  font-weight: 600;
}

/* ── สตาฟประจำรอบ (การ์ด) ─────────────────────────────── */
.staff-row {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  min-width: 0;
}

.staff-row > .material-symbols-rounded {
  color: var(--color-text-muted);
  font-size: 19px;
  flex-shrink: 0;
}

.staff-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  min-width: 0;
}

.staff-chip {
  padding: 2px 9px;
  border: 1px solid #a7f3d0;
  border-radius: 999px;
  background: #ecfdf5;
  color: #047857;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
}

.staff-row.empty > .material-symbols-rounded { color: #f59e0b; }

.staff-empty-text {
  color: #b45309;
  font-size: 12px;
  font-weight: 600;
}

/* ── สตาฟประจำรอบ (โมดัลรายละเอียด) ───────────────────── */
.staff-card-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(220px, 100%), 1fr));
  gap: 10px;
}

.staff-card {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 12px;
  background: var(--color-white);
}

.staff-avatar {
  width: 38px;
  height: 38px;
  border-radius: 10px;
  object-fit: cover;
  border: 1px solid var(--color-sand-dark);
  flex-shrink: 0;
}

.staff-avatar.fallback {
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--color-accent);
  color: #fff;
  font-size: 15px;
  font-weight: 800;
  border-color: transparent;
}

.staff-card-info {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.staff-card-info strong {
  font-size: 13px;
  font-weight: 800;
  color: var(--color-text-dark);
}

.staff-phone {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 12px;
  font-weight: 700;
  color: var(--color-accent);
  text-decoration: none;
}

.staff-phone:hover { text-decoration: underline; }
.staff-phone .material-symbols-rounded { font-size: 14px; }

.panel-note-link {
  color: var(--color-accent);
  font-weight: 800;
  text-decoration: none;
}

.panel-note-link:hover { text-decoration: underline; }

.seats-box {
  display: grid;
  gap: 7px;
}

.seats-header {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
}

.progress-track {
  height: 7px;
  background: var(--color-sand-dark);
  border-radius: 999px;
  overflow: hidden;
}

.progress-fill {
  height: 100%;
  background: var(--color-accent);
  border-radius: inherit;
  transition: width 0.25s;
}

.progress-fill.progress-low {
  background: #f59e0b;
}

.progress-fill.progress-full {
  background: #ef4444;
}

.seat-breakdown {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
  color: var(--color-text-muted);
  font-size: 11px;
  flex-wrap: wrap;
}

.booking-summary-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}

.booking-summary-card {
  display: grid;
  gap: 2px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 10px;
  background: #fafafa;
}

.booking-summary-card.join {
  background: #ecfdf5;
  border-color: #a7f3d0;
}

.booking-summary-label {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 800;
}

.booking-summary-card strong {
  color: var(--color-text-dark);
  font-size: 17px;
  line-height: 1.1;
}

.booking-summary-card span:last-child {
  color: var(--color-accent);
  font-size: 12px;
  font-weight: 800;
}

.manifest-preview {
  display: grid;
  gap: 8px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 10px;
  background: #f8fafc;
}

.manifest-preview-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}

.manifest-preview-head > div {
  display: grid;
  gap: 2px;
}

.manifest-kicker {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 800;
}

.manifest-preview-head strong {
  color: var(--color-text-dark);
  font-size: 14px;
  font-weight: 900;
}

.btn-export-mini {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-height: 30px;
  border: 1px solid #fecaca;
  border-radius: 8px;
  background: #fef2f2;
  color: #b91c1c;
  cursor: pointer;
  font-size: 12px;
  font-weight: 900;
  padding: 6px 9px;
  white-space: nowrap;
}

.btn-export-mini:hover {
  background: #fee2e2;
}

.btn-export-mini:disabled {
  cursor: not-allowed;
  opacity: 0.45;
}

.btn-export-mini .material-symbols-rounded {
  font-size: 16px;
}

.manifest-name-list {
  display: grid;
  gap: 5px;
}

.manifest-name-row {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: 7px;
  min-width: 0;
  color: var(--color-text-mid);
  font-size: 12px;
}

.manifest-type-dot {
  width: 8px;
  height: 8px;
  border-radius: 999px;
  background: #9ca3af;
}

.manifest-type-dot.join {
  background: #059669;
}

.manifest-person-name {
  color: var(--color-text-dark);
  font-weight: 800;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.manifest-person-meta {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 700;
  text-align: right;
}

.manifest-more,
.manifest-empty {
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
}

.text-accent { color: var(--color-accent); }
.text-full { color: #dc2626; }
.text-low { color: #d97706; }

.pickup-preview {
  display: grid;
  gap: 7px;
  color: var(--color-text-mid);
  font-size: 12px;
}

.pickup-preview.muted {
  display: flex;
  align-items: center;
  gap: 6px;
  color: var(--color-text-muted);
}

.pickup-preview .material-symbols-rounded {
  color: var(--color-accent);
  font-size: 16px;
}

.pickup-title {
  display: flex;
  align-items: center;
  gap: 5px;
  font-weight: 700;
}

.pickup-list {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.pickup-pill,
.pickup-more {
  border: 1px solid #b7dfc5;
  background: #e8f5ec;
  color: var(--color-accent);
  border-radius: 999px;
  padding: 2px 8px;
  font-size: 11px;
  font-weight: 700;
}

.card-actions {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  margin-top: auto;
}

.btn-view-details,
.btn-view-seats {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  width: 100%;
  min-height: 36px;
  border-radius: 8px;
  border: 1px solid var(--color-sand-dark);
  background: var(--color-white);
  color: var(--color-text-mid);
  cursor: pointer;
  font-size: 13px;
  font-weight: 700;
  transition: all 0.15s;
}

.btn-view-details:hover,
.btn-view-seats:hover {
  background: var(--color-sand);
  border-color: var(--color-accent);
  color: var(--color-accent);
}

.btn-view-seats:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.modal-xl {
  max-width: 980px;
}

.modal-title {
  margin: 0;
}

.modal-subtitle {
  margin: 4px 0 0;
  color: var(--color-text-muted);
  font-size: 13px;
}

.money-value {
  color: var(--color-accent);
}

.seats-avail {
  color: var(--color-accent);
}

/* ─── Detail modal shell ──────────────────────────────────────────────── */
.detail-modal {
  display: flex;
  flex-direction: column;
  max-width: 1180px;
  max-height: 92vh;
  overflow: hidden;
}

.detail-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  padding: 20px 24px 16px;
  border-bottom: 1px solid #eeeeee;
}

.detail-heading {
  display: grid;
  gap: 8px;
  min-width: 0;
}

.detail-badges {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.detail-modal .modal-title {
  color: var(--color-text-dark);
  font-size: 21px;
  font-weight: 900;
  line-height: 1.25;
  overflow-wrap: anywhere;
}

.detail-meta {
  display: flex;
  align-items: center;
  gap: 6px 16px;
  flex-wrap: wrap;
  color: var(--color-text-muted);
  font-size: 13px;
  font-weight: 700;
}

.detail-meta > span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.detail-meta .material-symbols-rounded {
  font-size: 17px;
  color: var(--color-accent);
}

.detail-meta-id {
  color: #9ca3af;
  font-weight: 600;
}

/* ─── KPI strip ───────────────────────────────────────────────────────── */
.detail-kpis {
  display: grid;
  grid-template-columns: repeat(6, minmax(0, 1fr));
  gap: 10px;
  padding: 16px 24px;
  background: #fafafa;
  border-bottom: 1px solid #eeeeee;
}

.kpi-tile {
  display: grid;
  align-content: start;
  gap: 5px;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  padding: 12px;
  min-width: 0;
}

.kpi-label {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 800;
}

.kpi-value {
  display: flex;
  align-items: baseline;
  gap: 4px;
  color: var(--color-text-dark);
  font-size: 22px;
  font-weight: 900;
  line-height: 1.1;
  overflow-wrap: anywhere;
}

.kpi-value em {
  color: var(--color-text-muted);
  font-size: 12px;
  font-style: normal;
  font-weight: 700;
}

.kpi-sub {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 700;
}

.kpi-tile .progress-track {
  margin-top: 3px;
}

.progress-track.tall {
  height: 10px;
}

/* ─── Tabs ────────────────────────────────────────────────────────────── */
.detail-tabs {
  display: flex;
  flex-shrink: 0;
  gap: 4px;
  padding: 0 24px;
  border-bottom: 1px solid #eeeeee;
  overflow-x: auto;
  background: var(--color-white);
}

/* ส่วนหัว/KPI/แท็บ/ปุ่มล่างต้องไม่ถูกบีบ — แถบแท็บเป็น scroll container
   เลยหดได้ถึง 0 และหายไปทั้งแถบ (เปลี่ยนแท็บบนมือถือไม่ได้) */
.detail-header,
.detail-kpis,
.detail-actions {
  flex-shrink: 0;
}

/* จอแคบหรือเตี้ย: หัว + KPI 6 ช่องกินจอเกือบหมด ถ้าเลื่อนแค่ .detail-body
   เนื้อหาจะเหลือช่องไม่กี่สิบพิกเซล — ให้เลื่อนทั้งโมดัลแทน
   โดยแถบแท็บติดบน ปุ่มล่างติดล่าง */
@media (max-width: 768px), (max-height: 760px) {
  .detail-modal {
    overflow-y: auto;
    overscroll-behavior: contain;
  }

  .detail-modal .detail-body {
    flex: none;
    min-height: auto;
    overflow: visible;
  }

  .detail-modal .detail-tabs {
    position: sticky;
    top: 0;
    z-index: 3;
  }

  .detail-modal .detail-actions {
    position: sticky;
    bottom: 0;
    z-index: 3;
  }
}

.detail-tab {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: none;
  border-bottom: 2px solid transparent;
  background: transparent;
  color: var(--color-text-muted);
  cursor: pointer;
  font-size: 13px;
  font-weight: 800;
  padding: 12px 12px 10px;
  white-space: nowrap;
  transition: color 0.15s, border-color 0.15s;
}

.detail-tab .material-symbols-rounded {
  font-size: 18px;
}

.detail-tab:hover {
  color: var(--color-text-dark);
}

.detail-tab.active {
  color: var(--color-accent);
  border-bottom-color: var(--color-accent);
}

.tab-count {
  border-radius: 999px;
  background: var(--color-sand);
  border: 1px solid var(--color-sand-dark);
  color: var(--color-text-mid);
  font-size: 11px;
  font-weight: 800;
  padding: 1px 7px;
}

.detail-tab.active .tab-count {
  background: #e8f5ec;
  border-color: #b7dfc5;
  color: var(--color-accent);
}

/* ─── Panels ──────────────────────────────────────────────────────────── */
.detail-body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 20px 24px;
  background: #fafafa;
}

.detail-panel {
  display: grid;
  gap: 14px;
}

.overview-panel {
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-items: start;
}

.panel-card {
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  padding: 14px 16px;
}

.panel-card.span-full {
  grid-column: 1 / -1;
}

.panel-title {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0 0 12px;
  color: var(--color-text-dark);
  font-size: 13px;
  font-weight: 900;
}

.panel-title .material-symbols-rounded {
  color: var(--color-accent);
  font-size: 18px;
}

.spec-list {
  display: grid;
  margin: 0;
}

.spec-row {
  display: grid;
  grid-template-columns: 130px minmax(0, 1fr);
  gap: 12px;
  align-items: baseline;
  padding: 8px 0;
  border-bottom: 1px solid #f3f4f6;
}

.spec-row:last-child {
  border-bottom: none;
}

.spec-row dt {
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
}

.spec-row dd {
  margin: 0;
  color: var(--color-text-dark);
  font-size: 13px;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.muted-value {
  color: var(--color-text-muted) !important;
  font-weight: 600 !important;
}

.seat-figure {
  display: grid;
  gap: 6px;
  margin-bottom: 14px;
}

.seat-figure-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 10px;
  font-size: 12px;
  font-weight: 700;
  color: var(--color-text-muted);
}

.seat-figure-head strong {
  font-size: 16px;
  font-weight: 900;
}

.mini-stats {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
}

.mini-stat {
  display: grid;
  gap: 2px;
  background: #fafafa;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 9px 10px;
}

.mini-stat span {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 700;
}

.mini-stat strong {
  color: var(--color-text-dark);
  font-size: 15px;
  font-weight: 900;
}

.money-table {
  width: 100%;
  border-collapse: collapse;
}

.money-table th {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 800;
  text-align: left;
  padding: 6px 8px;
  border-bottom: 1px solid var(--color-sand-dark);
}

.money-table th:not(:first-child),
.money-table td:not(:first-child) {
  text-align: right;
}

.money-table td {
  color: var(--color-text-mid);
  font-size: 13px;
  font-weight: 700;
  padding: 9px 8px;
  border-bottom: 1px solid #f3f4f6;
}

.money-table td:first-child {
  display: flex;
  align-items: center;
  gap: 7px;
  color: var(--color-text-dark);
}

.money-table tfoot td {
  border-bottom: none;
  border-top: 1px solid var(--color-sand-dark);
  color: var(--color-text-dark);
  font-weight: 900;
}

.pay-split {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 8px;
  margin-top: 12px;
}

.pay-split.two {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

.split-heading {
  display: flex;
  align-items: baseline;
  gap: 8px;
  margin-top: 14px;
}

.split-heading em {
  color: var(--color-text-muted);
  font-size: 11px;
  font-style: normal;
  font-weight: 600;
}

/* ค่าเช่าอุปกรณ์ใช้สีคนละโทนกับเงินที่ชำระ/ค้าง — เป็นการแยกที่มาของเงิน
   ไม่ใช่สถานะการจ่าย */
.pay-chip.rental {
  background: #eef2ff;
  border-color: #c7d2fe;
}

.pay-chip.rental strong {
  color: #3730a3;
}

.pay-chip.rental span,
.pay-chip.rental em {
  color: #4f46e5;
}

.kpi-value.rental-value {
  color: #3730a3;
}

.payment-split-strip {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin: 0 0 10px;
}

.split-pill {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: 999px;
  background: #fafafa;
  border: 1px solid var(--color-sand-dark);
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 800;
}

.split-pill strong {
  color: var(--color-text-dark);
  font-size: 12px;
  font-weight: 900;
}

.split-pill.rental {
  background: #eef2ff;
  border-color: #c7d2fe;
  color: #4f46e5;
}

.split-pill.rental strong {
  color: #3730a3;
}

.split-pill-note {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 600;
}

.pay-chip {
  display: grid;
  gap: 2px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  background: #fafafa;
  padding: 10px;
}

.pay-chip span {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 800;
}

.pay-chip strong {
  color: var(--color-text-dark);
  font-size: 16px;
  font-weight: 900;
}

.pay-chip em {
  color: var(--color-text-muted);
  font-size: 11px;
  font-style: normal;
  font-weight: 600;
}

.pay-chip.paid {
  background: #f0fdf4;
  border-color: #bbf7d0;
}

.pay-chip.paid strong {
  color: #166534;
}

.pay-chip.due {
  background: #fffbeb;
  border-color: #fde68a;
}

.pay-chip.due strong {
  color: #b45309;
}

.panel-empty {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 48px 16px;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  color: var(--color-text-muted);
  font-size: 13px;
  font-weight: 700;
  text-align: center;
}

.panel-empty p {
  margin: 0;
}

.panel-empty .material-symbols-rounded {
  color: #cbd5e1;
  font-size: 42px;
}

.panel-note {
  display: flex;
  align-items: center;
  gap: 8px;
  border: 1px solid #fde68a;
  background: #fffbeb;
  border-radius: 8px;
  color: #92400e;
  font-size: 12px;
  font-weight: 700;
  padding: 10px 12px;
}

.panel-note .material-symbols-rounded {
  font-size: 18px;
}

/* ─── Manifest table ──────────────────────────────────────────────────── */
.manifest-toolbar {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
}

.manifest-toolbar .search-box {
  flex: 1 1 260px;
  min-width: 0;
}

.manifest-toolbar-actions {
  display: flex;
  gap: 8px;
  margin-left: auto;
}

.segmented {
  display: inline-flex;
  gap: 2px;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 3px;
}

.segment {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  border: none;
  border-radius: 6px;
  background: transparent;
  color: var(--color-text-muted);
  cursor: pointer;
  font-size: 12px;
  font-weight: 800;
  padding: 6px 10px;
  white-space: nowrap;
}

.segment:hover {
  color: var(--color-text-dark);
}

.segment.active {
  background: #e8f5ec;
  color: var(--color-accent);
}

.data-table-wrap {
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  overflow: auto;
  max-height: 58vh;
}

.data-table {
  width: 100%;
  min-width: 1280px;
  border-collapse: separate;
  border-spacing: 0;
}

.data-table th {
  position: sticky;
  top: 0;
  z-index: 2;
  background: #f8fafc;
  color: var(--color-text-dark);
  font-size: 11px;
  font-weight: 900;
  padding: 10px;
  text-align: left;
  white-space: nowrap;
  border-bottom: 1px solid var(--color-sand-dark);
}

.data-table td {
  color: var(--color-text-mid);
  font-size: 12px;
  font-weight: 700;
  padding: 10px;
  border-bottom: 1px solid #f3f4f6;
  vertical-align: top;
}

.data-table tbody tr:hover td {
  background: #fafafa;
}

.data-table td > strong,
.data-table td > span {
  display: block;
}

.data-table td > strong {
  color: var(--color-text-dark);
}

.data-table td > span {
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 600;
  margin-top: 2px;
}

.col-index {
  width: 40px;
  color: var(--color-text-muted);
}

.col-person {
  position: sticky;
  left: 0;
  z-index: 1;
  background: var(--color-white);
  min-width: 210px;
  box-shadow: 1px 0 0 #f3f4f6;
}

.data-table thead .col-person {
  z-index: 3;
  background: #f8fafc;
}

.data-table tbody tr:hover .col-person {
  background: #fafafa;
}

.cell-chips {
  display: flex;
  align-items: center;
  gap: 4px;
  flex-wrap: wrap;
  margin-top: 5px;
}

.cell-chips .status-badge {
  font-size: 10px;
  padding: 2px 8px;
}

.cell-owner {
  margin-top: 4px;
}

.ref-chip {
  border-radius: 6px;
  background: var(--color-sand);
  border: 1px solid var(--color-sand-dark);
  color: var(--color-text-mid);
  font-size: 10px;
  font-weight: 800;
  padding: 2px 6px;
}

.tiny-chip,
.data-table td > .tiny-chip {
  display: inline-block;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 800;
  padding: 2px 7px;
  margin-top: 3px;
}

.cell-nickname {
  color: var(--color-text-muted);
  font-size: 11px;
  font-style: normal;
  font-weight: 700;
}

.tiny-chip.check {
  background: #dcfce7;
  color: #166534;
}

.tiny-chip.halal {
  background: #eef2ff;
  color: #4338ca;
}

.border-pass-row {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 12px 0;
  border-bottom: 1px solid var(--color-border, #e5e7eb);
}
.border-pass-info { display: flex; flex-direction: column; gap: 4px; min-width: 0; font-size: 13px; }
.bp-chips, .bp-actions { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 2px; }
.bp-chip { font-size: 11.5px; font-weight: 700; border-radius: 999px; padding: 2px 9px; background: #f1f5f9; color: #334155; }
.bp-chip.ok { background: #dcfce7; color: #166534; }
.bp-chip.warn { background: #fef3c7; color: #92400e; }
.bp-action {
  font-size: 12px; font-weight: 700; border-radius: 8px; padding: 5px 10px; cursor: pointer;
  border: 1px solid #0f766e; background: #0f766e; color: #fff; margin-left: 4px;
}
.bp-action.ghost { background: #fff; color: #0f766e; }
.bp-action:disabled { opacity: .5; cursor: default; }
.border-pass-files { display: flex; gap: 8px; flex-shrink: 0; }
.border-pass-file {
  width: 96px;
  height: 64px;
  border-radius: 8px;
  border: 1px solid var(--color-border, #e5e7eb);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  position: relative;
  text-decoration: none;
  color: inherit;
}
.border-pass-file img { width: 100%; height: 100%; object-fit: cover; }
.border-pass-file small {
  position: absolute;
  bottom: 0;
  left: 0;
  right: 0;
  background: rgba(0, 0, 0, 0.55);
  color: #fff;
  font-size: 10px;
  text-align: center;
}
.border-pass-file.missing { border-style: dashed; background: #fef2f2; }
.border-pass-file.missing small { position: static; background: none; color: #b91c1c; }
@media (max-width: 640px) {
  .border-pass-row { flex-direction: column; }
}

.btn-export-mini.docs {
  border-color: #c7d2fe;
  background: #eef2ff;
  color: #3730a3;
}
.btn-export-mini.docs:hover { background: #e0e7ff; }
.docs-badge {
  border-radius: 999px;
  background: #fef3c7;
  color: #92400e;
  font-size: 10px;
  padding: 1px 6px;
}
.docs-stats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 10px;
}
.docs-stat {
  display: flex;
  flex-direction: column;
  gap: 2px;
  border: 1px solid var(--color-border, #e5e7eb);
  border-radius: 10px;
  padding: 10px 12px;
  font-size: 12px;
  color: #6b7280;
}
.docs-stat strong { font-size: 15px; color: #111827; }
.docs-stat strong.text-low, .docs-stat small.text-low { color: #b45309; }
.docs-stat.muted strong { color: #9ca3af; font-size: 13px; }
.docs-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
.docs-actions .btn-secondary.active { border-color: #2f6f4f; color: #2f6f4f; background: #f0f7f3; }
.ff-panel {
  margin-top: 10px; padding: 14px; border: 1px solid #e5e7eb; border-radius: 12px; background: #fafaf9;
}
.ff-head { display: flex; flex-direction: column; gap: 2px; margin-bottom: 10px; }
.ff-head strong { font-size: 14px; color: #111827; }
.ff-head small, .ff-muted { font-size: 12px; color: #6b7280; margin: 0; }
.ff-error { font-size: 13px; color: #b91c1c; margin: 0; }
.ff-groups { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; }
.ff-group { margin: 0; padding: 8px 10px 10px; border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; min-width: 0; }
.ff-group legend { padding: 0 4px; font-size: 12px; font-weight: 600; color: #374151; }
.ff-item { display: flex; align-items: flex-start; gap: 8px; padding: 4px 0; font-size: 13px; color: #111827; cursor: pointer; }
.ff-item input { margin-top: 3px; flex-shrink: 0; }
.ff-item span { display: flex; flex-direction: column; min-width: 0; }
.ff-item small { font-size: 11px; color: #9ca3af; overflow-wrap: anywhere; }
.ff-item.disabled { color: #9ca3af; cursor: not-allowed; }
.ff-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; margin-top: 12px; }
.ff-actions .btn-link {
  border: 0; background: none; padding: 4px 0; font-size: 13px; color: #2f6f4f; cursor: pointer; text-decoration: underline;
}
.ff-download { margin-left: auto; }
@media (max-width: 520px) {
  .ff-download { margin-left: 0; width: 100%; justify-content: center; }
}
.docs-remind-note {
  display: flex; align-items: center; gap: 6px; margin: 10px 0 0; padding: 8px 12px;
  border-radius: 10px; background: #ecfdf5; color: #047857; font-size: 13px;
}
.docs-remind-note .material-symbols-rounded { font-size: 18px; }
.docs-filter { margin: 12px 0 4px; }
.docs-row {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto auto;
  align-items: center;
  gap: 12px;
  padding: 12px 0;
  border-bottom: 1px solid var(--color-border, #e5e7eb);
}
.docs-person { display: flex; flex-direction: column; gap: 3px; min-width: 0; font-size: 13px; }
.docs-missing { color: #b45309; font-size: 12px; font-weight: 700; }
.docs-files { display: flex; flex-wrap: wrap; gap: 6px; justify-content: flex-end; }
.docs-files .border-pass-file { width: 76px; height: 54px; }
.docs-row-actions { display: flex; flex-direction: column; gap: 6px; }
.tiny-chip.unsigned { background: #fef3c7; color: #92400e; }
.tiny-chip.staff { background: #e0e7ff; color: #3730a3; }
.docs-section-title {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 4px 10px;
  margin: 18px 0 4px;
  font-size: 14px;
  font-weight: 700;
  color: #111827;
}
.docs-section-title small { font-size: 12px; font-weight: 500; color: #6b7280; }
@media (max-width: 640px) {
  .docs-row { grid-template-columns: minmax(0, 1fr); }
  .docs-files { justify-content: flex-start; }
  .docs-row-actions { flex-direction: row; flex-wrap: wrap; }
}

.tiny-chip.border-pass {
  background: #fef3c7;
  color: #92400e;
}

.join-text {
  color: #047857 !important;
}

.wrap-text {
  display: block;
  min-width: 150px;
  white-space: normal;
  overflow-wrap: anywhere;
}

.map-link {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-top: 4px;
  color: var(--color-accent);
  font-size: 11px;
  font-weight: 800;
  text-decoration: none;
}

.map-link:hover {
  text-decoration: underline;
}

.map-link .material-symbols-rounded {
  font-size: 15px;
}

/* ─── Payments panel ──────────────────────────────────────────────────── */
.payment-card {
  display: grid;
  gap: 12px;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  padding: 14px 16px;
}

.payment-card-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 16px;
  flex-wrap: wrap;
}

.payment-card-who strong {
  color: var(--color-text-dark);
  font-size: 14px;
  font-weight: 900;
}

.payment-card-phone {
  display: block;
  margin-top: 4px;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 600;
}

.payment-card-figures {
  display: flex;
  gap: 20px;
  margin-left: auto;
  text-align: right;
}

.payment-card-figures span {
  display: block;
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 800;
}

.payment-card-figures strong {
  display: block;
  margin-top: 2px;
  color: var(--color-text-dark);
  font-size: 15px;
  font-weight: 900;
}

.slip-row-list {
  display: grid;
  gap: 8px;
}

.slip-row {
  display: flex;
  align-items: center;
  gap: 12px;
  background: #fafafa;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 10px 12px;
}

.slip-thumb {
  width: 52px;
  height: 52px;
  flex-shrink: 0;
  border: 1px solid var(--color-sand-dark);
  border-radius: 6px;
  background: var(--color-white);
  overflow: hidden;
  padding: 0;
  cursor: pointer;
  transition: border-color 0.15s, transform 0.15s;
}

.slip-thumb:hover {
  border-color: var(--color-accent);
  transform: scale(1.04);
}

.slip-thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.slip-thumb.empty {
  display: flex;
  align-items: center;
  justify-content: center;
  background: #f3f4f6;
  cursor: default;
}

.slip-thumb.empty .material-symbols-rounded {
  color: #cbd5e1;
  font-size: 22px;
}

.slip-row-info {
  display: grid;
  gap: 4px;
  min-width: 0;
  flex: 1;
}

.slip-row-title {
  display: flex;
  align-items: center;
  gap: 6px;
  flex-wrap: wrap;
}

.slip-row-title strong {
  color: var(--color-text-dark);
  font-size: 13px;
  font-weight: 900;
}

.slip-row-meta {
  display: flex;
  align-items: center;
  gap: 4px 14px;
  flex-wrap: wrap;
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 700;
}

.slip-missing {
  color: #b45309;
}

.slip-row-actions {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-left: auto;
}

.slip-row-amount {
  color: var(--color-text-dark);
  font-size: 14px;
  font-weight: 900;
  white-space: nowrap;
}

.tiny-chip.type {
  background: var(--color-sand);
  color: var(--color-text-mid);
}

.tiny-chip.join {
  background: #ecfdf5;
  color: #047857;
}

.tiny-chip.wait {
  background: #fef3c7;
  color: #92400e;
}

.ocr-badge {
  display: inline-flex;
  align-items: center;
  border-radius: 999px;
  font-size: 10px;
  font-weight: 800;
  padding: 2px 8px;
  white-space: nowrap;
}

.ocr-pending { background: #fef3c7; color: #92400e; }
.ocr-verified { background: #d1fae5; color: #065f46; }
.ocr-failed { background: #fee2e2; color: #991b1b; }
.ocr-manually_approved { background: #d1fae5; color: #065f46; }
.ocr-rejected { background: #f3f4f6; color: #6b7280; }
.ocr-none { background: #f3f4f6; color: #6b7280; }

/* ─── Slip viewer ─────────────────────────────────────────────────────── */
.slip-overlay {
  z-index: 260;
  background: rgba(17, 24, 39, 0.66);
}

.slip-viewer {
  display: flex;
  flex-direction: column;
  max-width: 640px;
  max-height: 92vh;
  overflow: hidden;
}

.slip-viewer-body {
  flex: 1;
  min-height: 0;
  overflow: auto;
  padding: 16px;
  background: #fafafa;
  text-align: center;
}

.slip-viewer-body img {
  max-width: 100%;
  border-radius: 8px;
  border: 1px solid var(--color-sand-dark);
}

/* ─── Pickup panel ────────────────────────────────────────────────────── */
.pickup-card-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(300px, 100%), 1fr));
  gap: 12px;
}

.pickup-card {
  display: grid;
  align-content: start;
  gap: 10px;
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  padding: 14px;
}

.pickup-card-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.pickup-card-region {
  display: block;
  color: var(--color-text-muted);
  font-size: 11px;
  font-weight: 800;
}

.pickup-card-loc {
  display: block;
  color: var(--color-text-dark);
  font-size: 14px;
  font-weight: 800;
  margin-top: 2px;
  overflow-wrap: anywhere;
}

.pickup-card-price {
  color: var(--color-accent);
  font-size: 14px;
  font-weight: 900;
  white-space: nowrap;
}

.pickup-card-facts {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
}

.pickup-card-facts > span {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.pickup-card-facts .material-symbols-rounded {
  font-size: 16px;
}

.pickup-card-notes {
  margin: 0;
  background: var(--color-sand);
  border-radius: 6px;
  color: var(--color-text-mid);
  font-size: 12px;
  padding: 8px 10px;
}

.pickup-card-people {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.people-chip {
  border-radius: 999px;
  background: #f0faf4;
  border: 1px solid #b7dfc5;
  color: var(--color-accent);
  font-size: 11px;
  font-weight: 700;
  padding: 3px 9px;
}

.pickup-card-empty {
  margin: 0;
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 700;
}

.custom-pickup-list {
  display: grid;
  gap: 8px;
}

.custom-pickup-item {
  display: grid;
  gap: 4px;
  background: #fafafa;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  padding: 10px 12px;
}

.custom-pickup-item > div {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.custom-pickup-item strong {
  color: var(--color-text-dark);
  font-size: 13px;
  font-weight: 800;
}

.custom-pickup-loc,
.custom-pickup-note {
  color: var(--color-text-mid);
  font-size: 12px;
  font-weight: 600;
}

.custom-pickup-note {
  color: var(--color-text-muted);
}

/* ─── Detail footer ───────────────────────────────────────────────────── */
.detail-actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
  padding: 14px 24px;
  border-top: 1px solid #eeeeee;
  background: var(--color-white);
}

.detail-actions-hint {
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 600;
}

.detail-actions-buttons {
  display: flex;
  gap: 10px;
  margin-left: auto;
}

.addons-summary-block {
  border: 1px solid #bbf7d0;
  border-radius: 8px;
  overflow: hidden;
  background: var(--color-white);
}

.addons-summary-head {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  background: #f0fdf4;
  border-bottom: 1px solid #bbf7d0;
  color: #166534;
}

.addons-summary-head .material-symbols-rounded {
  font-size: 20px;
}

.addons-summary-head > div {
  display: flex;
  flex-direction: column;
  gap: 1px;
}

.addons-summary-head strong {
  font-size: 13px;
  color: #14532d;
}

.addons-summary-list {
  display: grid;
}

.addons-summary-item {
  border-bottom: 1px solid #eeeeee;
}

.addons-summary-item:last-child {
  border-bottom: none;
}

.addons-summary-row {
  display: grid;
  grid-template-columns: 1fr auto auto;
  gap: 12px;
  align-items: center;
  padding: 10px 12px;
  font-size: 13px;
}

.addons-summary-customers {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  padding: 0 12px 10px;
}

.addons-customer-chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: 999px;
  background: #ecfdf5;
  border: 1px solid #bbf7d0;
  color: #166534;
  font-size: 12px;
  font-weight: 700;
}

.addons-customer-ref {
  color: #15803d;
  font-weight: 600;
  font-size: 11px;
  opacity: 0.8;
}

.addons-customer-qty {
  color: #14532d;
  font-weight: 900;
}

.addons-summary-head.rental {
  background: #eef2ff;
  border-bottom-color: #c7d2fe;
  color: #3730a3;
}

.addons-summary-head.rental strong {
  color: #312e81;
}

.panel-note.rental-note {
  border-radius: 0;
  border: none;
  border-bottom: 1px solid #eeeeee;
  background: var(--color-white);
  color: var(--color-text-mid);
}

.addons-summary-info {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}

.addons-summary-info strong {
  color: var(--color-text-dark);
  font-weight: 800;
}

.addons-summary-meta {
  font-size: 12px;
  color: var(--color-text-muted);
}

.addons-summary-qty {
  font-size: 12px;
  color: var(--color-text-mid);
  font-weight: 800;
}

.addons-summary-price {
  color: #166534;
  font-weight: 800;
  white-space: nowrap;
}

.seat-map-body {
  min-height: 320px;
}

.seat-modal-summary {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 16px;
}

.seat-modal-summary span,
.seat-modal-summary strong {
  border-radius: 999px;
  background: var(--color-sand);
  border: 1px solid var(--color-sand-dark);
  color: var(--color-text-mid);
  padding: 5px 10px;
  font-size: 12px;
  font-weight: 700;
}

.seat-modal-summary strong {
  color: var(--color-accent);
  background: #e8f5ec;
  border-color: #b7dfc5;
}

.loading-seats,
.no-seat-map {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
  min-height: 260px;
  color: var(--color-text-muted);
  text-align: center;
}

.no-seat-map .material-symbols-rounded {
  color: #cbd5e1;
  font-size: 44px;
}

.seat-map-container {
  overflow-x: auto;
}

@media (max-width: 1024px) {
  .summary-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .detail-kpis {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .overview-panel {
    grid-template-columns: 1fr;
  }
}

@media (max-width: 768px) {
  .header-actions {
    justify-content: flex-start;
    width: 100%;
  }

  .filter-field,
  .toggle-filter,
  .filters-panel .btn-secondary {
    width: 100%;
  }

  /* แถบตัวกรองเรียงแนวตั้งแล้ว — flex-basis 280px จะกลายเป็นความสูง ช่องค้นหาเลยสูงโล่ง */
  .search-field {
    flex: none;
    min-width: 0;
  }

  .card-header {
    align-items: flex-start;
  }

  .summary-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .day-header,
  .region-header,
  .trip-section-header {
    align-items: stretch;
    flex-direction: column;
  }

  .day-metrics,
  .region-metrics,
  .tsh-count {
    align-items: flex-start;
    justify-content: flex-start;
  }

  .manifest-name-row {
    grid-template-columns: auto minmax(0, 1fr);
  }

  .manifest-person-meta {
    grid-column: 2;
    text-align: left;
  }

  .detail-header,
  .detail-kpis,
  .detail-body,
  .detail-actions {
    padding-inline: 16px;
  }

  .detail-tabs {
    padding-inline: 8px;
  }

  .spec-row {
    grid-template-columns: 1fr;
    gap: 2px;
  }

  .mini-stats,
  .pay-split {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .manifest-toolbar-actions {
    margin-left: 0;
    width: 100%;
  }

  .col-person {
    position: static;
    box-shadow: none;
  }
}

@media (max-width: 640px) {
  .schedule-grid,
  .card-actions,
  .booking-summary-grid {
    grid-template-columns: 1fr;
  }

  .detail-kpis {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.manifest-preview-actions {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
  justify-content: flex-end;
}

/* Birth-date / age cell in the manifest table */
.age-pill {
  display: inline-block;
  margin-left: 4px;
  padding: 1px 6px;
  border-radius: 999px;
  background: #dbeafe;
  color: #1e40af;
  font-size: 10px;
  font-weight: 800;
}

.birth-date-input {
  border: 1px solid #d1d5db;
  border-radius: 6px;
  padding: 4px 6px;
  font-size: 12px;
  font-family: inherit;
}

.birth-date-input:disabled {
  opacity: 0.5;
  cursor: progress;
}

/* Export column chooser */
.export-col-actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 12px;
}

.export-col-count {
  font-size: 13px;
  font-weight: 600;
  color: #374151;
}

.export-col-buttons {
  display: flex;
  gap: 8px;
}

.export-chip-btn {
  font-size: 12px;
  padding: 5px 12px;
  border: 1px solid #d1d5db;
  border-radius: 999px;
  background: #fff;
  color: #374151;
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s, color 0.15s;
}

.export-chip-btn:hover {
  border-color: var(--color-accent, #2d7a4f);
  color: var(--color-accent, #2d7a4f);
  background: #f0fdf4;
}

.export-col-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 8px;
}

@media (max-width: 480px) {
  .export-col-grid {
    grid-template-columns: 1fr;
  }
}

.export-col-option {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s;
}

.export-col-option:hover {
  border-color: var(--color-accent, #2d7a4f);
  background: #f0fdf4;
}

.export-col-option.active {
  border-color: var(--color-accent, #2d7a4f);
  background: #f0fdf4;
}

.export-col-option input {
  width: 16px;
  height: 16px;
  accent-color: var(--color-accent, #2d7a4f);
  flex-shrink: 0;
}

.export-col-option span {
  font-size: 13px;
  color: #111827;
}

.export-note {
  font-size: 12px;
  color: #6b7280;
  line-height: 1.5;
  margin: 4px 0 0;
}

/* Insurance PDF options */
.pdf-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin-bottom: 12px;
}

.pdf-field-label,
.pdf-section-label {
  font-size: 13px;
  font-weight: 600;
  color: #374151;
}

.pdf-field-label em {
  font-style: normal;
  font-weight: 400;
  color: #9ca3af;
}

.pdf-section-label {
  margin: 4px 0 8px;
}

.pdf-field-input {
  width: 100%;
  border: 1px solid #d1d5db;
  border-radius: 10px;
  padding: 9px 12px;
  font-size: 14px;
  font-family: inherit;
  color: #111827;
  resize: vertical;
}

.pdf-field-input:focus {
  outline: none;
  border-color: var(--color-accent, #2d7a4f);
}

.pdf-option-grid {
  grid-template-columns: 1fr;
}
</style>
