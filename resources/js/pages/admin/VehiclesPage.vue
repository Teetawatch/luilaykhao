<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <span class="material-symbols-rounded heading-icon">airport_shuttle</span> ยานพาหนะ
        </h1>
        <p class="page-subtitle">จัดการรถตู้ รถบัส และเรือ พร้อมรอบทริปที่ได้รับมอบหมาย</p>
      </div>
      <button class="btn-primary" @click="openForm()">
        <span class="material-symbols-rounded">add</span> เพิ่มยานพาหนะ
      </button>
    </div>

    <!-- Stats -->
    <div class="vehicle-stats">
      <div class="stat-card">
        <div class="stat-icon stat-all"><span class="material-symbols-rounded">directions_car</span></div>
        <div class="stat-info">
          <span class="stat-value">{{ allVehicles.length }}</span>
          <span class="stat-label">ยานพาหนะทั้งหมด</span>
        </div>
      </div>
      <div class="stat-card" v-for="t in VEHICLE_TYPES" :key="t">
        <div class="stat-icon" :class="'stat-' + t"><span class="material-symbols-rounded">{{ vehicleTypeIcon(t) }}</span></div>
        <div class="stat-info">
          <span class="stat-value">{{ allVehicles.filter(v => v.type === t).length }}</span>
          <span class="stat-label">{{ vehicleTypeLabel(t) }}</span>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon stat-schedule"><span class="material-symbols-rounded">event</span></div>
        <div class="stat-info">
          <span class="stat-value">{{ upcomingSchedules.length }}</span>
          <span class="stat-label">รอบที่กำลังจะมาถึง</span>
        </div>
      </div>
    </div>

    <!-- Filters -->
    <div class="filters-bar">
      <div class="search-box">
        <span class="material-symbols-rounded">search</span>
        <input v-model="searchQuery" placeholder="ค้นหาชื่อ, ทะเบียน, คนขับ..." />
      </div>
      <div class="type-tabs">
        <button
          v-for="tab in typeTabs"
          :key="tab.value"
          class="type-tab"
          :class="{ active: filters.type === tab.value }"
          @click="filters.type = tab.value"
        >
          <span class="material-symbols-rounded">{{ tab.icon }}</span>
          {{ tab.label }}
          <span class="tab-count">{{ tab.count }}</span>
        </button>
      </div>
      <!-- แยกรถตามการใช้งาน (usage_status จาก backend) — ค่าตั้งต้นโชว์เฉพาะคันที่มีรอบที่ยังไม่จบ
           คันที่ยังไม่เคยใช้/ใช้ผ่านมาแล้วอยู่แท็บของตัวเอง และเคลียร์ทิ้งทีละหลายคันได้ -->
      <div class="type-tabs">
        <button
          v-for="tab in statusTabs"
          :key="tab.value"
          class="type-tab"
          :class="{ active: statusFilter === tab.value, 'tab-retired': tab.value !== 'active' && statusFilter === tab.value }"
          @click="setStatusFilter(tab.value)"
        >
          <span class="material-symbols-rounded">{{ tab.icon }}</span>
          {{ tab.label }}
          <span class="tab-count">{{ tab.count }}</span>
        </button>
      </div>
      <!-- เคลียร์ทั้งกองในแท็บนี้ทีเดียว (ตามประเภท/คำค้นที่กรองอยู่) หรือเลือกเองทีละคัน -->
      <div class="clear-actions" v-if="viewMode === 'vehicle' && statusFilter !== 'active' && !selectMode">
        <button class="btn-clear" :disabled="!deletableVehicles.length" @click="clearAll">
          <span class="material-symbols-rounded">delete_sweep</span>
          เคลียร์ทั้งหมด {{ deletableVehicles.length }} คัน
        </button>
        <button class="btn-clear btn-clear--ghost" :disabled="!deletableVehicles.length" @click="startSelect">
          <span class="material-symbols-rounded">checklist</span> เลือกเอง
        </button>
      </div>
      <div class="view-toggle">
        <button class="view-toggle-btn" :class="{ active: viewMode === 'vehicle' }" @click="viewMode = 'vehicle'">
          <span class="material-symbols-rounded">directions_car</span> ตามคันรถ
        </button>
        <button class="view-toggle-btn" :class="{ active: viewMode === 'trip' }" @click="viewMode = 'trip'">
          <span class="material-symbols-rounded">map</span> ตามทริป
        </button>
      </div>
    </div>

    <!-- Content -->
    <div class="loading-state" v-if="admin.loading"><div class="spinner"></div></div>
    <template v-else-if="viewMode === 'vehicle'">
      <!-- โหมดเลือกหลายคันเพื่อลบ — เลือกได้เฉพาะคันที่ไม่มีรอบที่ยังไม่จบ -->
      <div class="select-bar" v-if="selectMode">
        <span class="select-count">
          <span class="material-symbols-rounded">check_box</span>
          เลือกแล้ว {{ selectedIds.size }} คัน
        </span>
        <button class="select-link" @click="toggleSelectAll">
          {{ allDeletableSelected ? 'ไม่เลือกเลย' : `เลือกทั้งหมด (${deletableVehicles.length})` }}
        </button>
        <span class="select-hint" v-if="statusFilter === 'all'">รถที่ยังมีรอบอยู่เลือกไม่ได้</span>
        <div class="select-actions">
          <button class="btn-secondary" @click="exitSelect">ยกเลิก</button>
          <button class="btn-danger" :disabled="!selectedIds.size" @click="openBulkConfirm('selected')">
            <span class="material-symbols-rounded">delete</span> ลบที่เลือก
          </button>
        </div>
      </div>

      <!-- จัดกลุ่มตามประเภทเสมอ — ถ้ากรองประเภทไว้ ก็จะเหลือกลุ่มเดียวเอง -->
      <template v-for="group in vehicleGroups" :key="group.type">
        <div class="type-section" v-if="group.vehicles.length">
          <div class="type-section-header">
            <span class="material-symbols-rounded">{{ vehicleTypeIcon(group.type) }}</span>
            <span>{{ group.label }}</span>
            <span class="section-count">{{ group.vehicles.length }} คัน</span>
          </div>
          <div class="vehicles-grid">
            <div
              class="vehicle-card"
              :class="{
                'vc-retired': usageOf(v) !== 'active',
                'vc-selectable': selectMode && canDelete(v),
                'vc-locked': selectMode && !canDelete(v),
                'vc-selected': selectedIds.has(v.id),
              }"
              v-for="v in group.vehicles"
              :key="v.id"
              @click="selectMode && toggleSelect(v)"
            >
              <div class="vc-top" :class="'vtype-bg-' + v.type">
                <div class="vc-type-icon">
                  <span class="material-symbols-rounded">{{ vehicleTypeIcon(v.type) }}</span>
                </div>
                <div class="vc-header-info">
                  <h3>{{ v.name }}</h3>
                  <div class="vc-badges">
                    <span class="type-tag" :class="'vtype-tag-' + v.type">
                      {{ vehicleTypeLabel(v.type) }}
                    </span>
                    <span class="capacity-chip">
                      <span class="material-symbols-rounded">groups</span> {{ v.capacity }} ที่นั่ง
                    </span>
                    <span class="plate-chip" v-if="v.license_plate">{{ v.license_plate }}</span>
                  </div>
                </div>
                <div class="vc-check" v-if="selectMode">
                  <span class="material-symbols-rounded" v-if="canDelete(v)">
                    {{ selectedIds.has(v.id) ? 'check_box' : 'check_box_outline_blank' }}
                  </span>
                  <span class="material-symbols-rounded" v-else title="ยังมีรอบเดินทางอยู่ ลบไม่ได้">lock</span>
                </div>
                <div class="vc-actions" v-else>
                  <button class="btn-icon btn-edit" @click="openForm(v)" title="แก้ไข"><span class="material-symbols-rounded">edit</span></button>
                  <button class="btn-icon btn-layout" @click="openLayoutEditor(v)" title="ผังที่นั่ง"><span class="material-symbols-rounded">grid_view</span></button>
                  <button class="btn-icon btn-pickup" @click="openPickupManager(v)" title="จุดรับผู้โดยสาร"><span class="material-symbols-rounded">location_on</span></button>
                  <button class="btn-icon btn-delete" @click="confirmDelete(v)" title="ลบถาวร"><span class="material-symbols-rounded">delete</span></button>
                </div>
              </div>
              <div class="vc-body">
                <div class="driver-row" v-if="v.driver_name">
                  <div class="driver-avatar" v-if="v.driver_photo"><img :src="v.driver_photo" /></div>
                  <div class="driver-placeholder" v-else><span class="material-symbols-rounded">person</span></div>
                  <div class="driver-info">
                    <span class="driver-name">{{ v.driver_name }}</span>
                    <span class="driver-phone" v-if="v.driver_phone">
                      <span class="material-symbols-rounded">phone</span> {{ v.driver_phone }}
                    </span>
                    <span class="gps-pin-badge" :class="v.has_driver_pin ? 'on' : 'off'">
                      <span class="material-symbols-rounded">my_location</span>
                      {{ v.has_driver_pin ? 'รหัส GPS พร้อม' : 'ยังไม่ตั้งรหัส GPS' }}
                    </span>
                    <!-- คนขับที่พิมพ์ชื่อไว้เฉย ๆ ไม่ได้อยู่ในทะเบียน จะไม่ได้ประวัติ ใบขับขี่
                         และรหัส GPS ที่ใช้ร่วมกันได้ ต้องมองออกจากหน้ารายการว่าคันไหนยังค้าง -->
                    <span class="registry-warn" v-if="!v.driver_id">
                      <span class="material-symbols-rounded">link_off</span> ยังไม่ได้ผูกทะเบียนคนขับ
                    </span>
                    <span class="licence-warn" v-else-if="licenceWarning(v)" :class="licenceWarning(v).tone">
                      <span class="material-symbols-rounded">warning</span> {{ licenceWarning(v).label }}
                    </span>
                  </div>
                  <div class="color-dot" v-if="v.color"
                    :style="{ background: colorHex(v.color), border: v.color === 'ขาว' ? '1px solid #d1d5db' : 'none' }"
                    :title="v.color"
                  ></div>
                </div>
                <div class="driver-row driver-row-empty" v-else>
                  <div class="driver-placeholder"><span class="material-symbols-rounded">person_off</span></div>
                  <div class="driver-info">
                    <span class="driver-none">ยังไม่ได้กำหนดคนขับ</span>
                    <button type="button" class="driver-assign" @click="openForm(v)">เลือกจากทะเบียนคนขับ</button>
                  </div>
                </div>
                <div class="schedule-section" v-if="vehicleSchedules(v.id).length">
                  <div class="schedule-section-title">
                    <span class="material-symbols-rounded">event</span>
                    รอบที่กำลังจะมาถึง
                    <span class="schedule-count-badge">{{ vehicleSchedules(v.id).length }}</span>
                  </div>
                  <div class="schedule-list">
                    <div class="schedule-item" v-for="s in vehicleSchedules(v.id).slice(0, 3)" :key="s.id">
                      <div class="s-date-box">
                        <span class="s-month">{{ formatMonth(s.departure_date) }}</span>
                        <span class="s-day">{{ formatDay(s.departure_date) }}</span>
                      </div>
                      <div class="s-detail">
                        <span class="s-trip-name">{{ s.trip?.title || '—' }}</span>
                        <div class="s-meta">
                          <span class="s-seats" :class="seatClass(s)">
                            <span class="material-symbols-rounded">chair</span>
                            {{ s.booked_seats }}/{{ s.total_seats }}
                          </span>
                          <span class="s-status-badge" :class="'s-status-' + s.status">
                            {{ statusLabels[s.status] || s.status }}
                          </span>
                        </div>
                      </div>
                    </div>
                    <div class="schedule-more" v-if="vehicleSchedules(v.id).length > 3">
                      <span class="material-symbols-rounded">more_horiz</span>
                      อีก {{ vehicleSchedules(v.id).length - 3 }} รอบ
                    </div>
                  </div>
                </div>
                <div class="retired-note" v-else-if="usageOf(v) === 'past'">
                  <span class="material-symbols-rounded">history</span>
                  <div class="retired-text">
                    <span class="retired-title">ใช้ผ่านมาแล้ว — ไม่มีรอบที่ยังไม่จบ</span>
                    <span class="retired-meta">
                      ใช้ครั้งสุดท้าย {{ thaiDate(v.last_departure_date) }} · เคยวิ่ง {{ v.schedules_count }} รอบ
                    </span>
                  </div>
                </div>
                <div class="retired-note" v-else-if="usageOf(v) === 'never_used'">
                  <span class="material-symbols-rounded">new_releases</span>
                  <div class="retired-text">
                    <span class="retired-title">ยังไม่เคยถูกใช้ — ไม่เคยใส่ในรอบไหนเลย</span>
                    <span class="retired-meta" v-if="v.created_at">เพิ่มเข้าระบบเมื่อ {{ thaiDate(v.created_at) }}</span>
                  </div>
                </div>
                <!-- มีรอบที่ยังไม่จบ แต่ไม่อยู่ในรายการรอบข้างหน้า: รอบที่ออกไปแล้วแต่ยังไม่กลับ
                     หรือรอบที่ใช้รถคันนี้ผ่านตัวเลือกยานพาหนะ -->
                <div class="no-schedule" v-else>
                  <span class="material-symbols-rounded">event_available</span>
                  มีรอบที่ยังไม่จบ {{ v.upcoming_schedules_count }} รอบ
                </div>
                <div class="vc-footer">
                  <div class="footer-chip" v-if="v.pickup_points?.length" @click="openPickupManager(v)">
                    <span class="material-symbols-rounded">location_on</span>
                    {{ v.pickup_points.length }} จุดรับ
                  </div>
                  <div class="footer-chip" v-if="v.seat_layout" @click="openLayoutEditor(v)">
                    <span class="material-symbols-rounded">grid_view</span>
                    {{ v.seat_layout.rows }} แถว · {{ v.seat_layout.seats?.length || 0 }} ที่
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </template>

      <div class="empty-state-card" v-if="filteredVehicles.length === 0">
        <span class="material-symbols-rounded">{{ statusFilter === 'active' || statusFilter === 'all' ? 'directions_car' : 'inventory_2' }}</span>
        <p>{{ EMPTY_LABELS[statusFilter] }}</p>
      </div>
    </template>

    <!-- ─── Trip View ───────────────────────────────── -->
    <template v-else>
      <div v-if="tripGroups.length" class="trip-view">
        <div class="trip-section" v-for="g in tripGroups" :key="g.trip_id">
          <div class="trip-section-header">
            <div class="trip-title-block">
              <span class="material-symbols-rounded">hiking</span>
              <h3>{{ g.title }}</h3>
            </div>
            <div class="trip-summary">
              <span class="trip-summary-chip">
                <span class="material-symbols-rounded">event</span>
                {{ g.schedules.length }} รอบ
              </span>
              <span class="trip-summary-chip">
                <span class="material-symbols-rounded">groups</span>
                {{ g.totalBooked }}/{{ g.totalSeats }} ที่นั่ง
              </span>
            </div>
          </div>
          <div class="trip-departure-list">
            <div class="trip-departure-row" v-for="s in g.schedules" :key="s.id">
              <div class="s-date-box">
                <span class="s-month">{{ formatMonth(s.departure_date) }}</span>
                <span class="s-day">{{ formatDay(s.departure_date) }}</span>
              </div>
              <div class="td-vehicle" v-if="s.vehicle">
                <div class="td-vehicle-icon" :class="'vtype-bg-' + s.vehicle.type">
                  <span class="material-symbols-rounded">{{ vehicleTypeIcon(s.vehicle.type) }}</span>
                </div>
                <div class="td-vehicle-info">
                  <span class="td-vehicle-name">{{ s.vehicle.name }}</span>
                  <div class="td-vehicle-meta">
                    <span class="type-tag" :class="'vtype-tag-' + s.vehicle.type">
                      {{ vehicleTypeLabel(s.vehicle.type) }}
                    </span>
                    <span class="plate-chip" v-if="s.vehicle.license_plate">{{ s.vehicle.license_plate }}</span>
                    <span class="td-driver" v-if="s.vehicle.driver_name">
                      <span class="material-symbols-rounded">person</span>{{ s.vehicle.driver_name }}
                    </span>
                  </div>
                </div>
              </div>
              <div class="td-vehicle td-no-vehicle" v-else>
                <div class="td-vehicle-icon td-icon-empty">
                  <span class="material-symbols-rounded">no_transfer</span>
                </div>
                <span class="td-vehicle-name muted">ยังไม่กำหนดรถ</span>
              </div>
              <div class="td-status">
                <span class="s-seats" :class="seatClass(s)">
                  <span class="material-symbols-rounded">chair</span>
                  {{ s.booked_seats }}/{{ s.total_seats }}
                </span>
                <span class="s-status-badge" :class="'s-status-' + s.status">
                  {{ statusLabels[s.status] || s.status }}
                </span>
              </div>
              <div class="td-actions" v-if="s.vehicle">
                <button class="btn-icon btn-layout" @click="openLayoutEditor(findVehicle(s.vehicle.id) || s.vehicle)" title="ผังที่นั่ง"><span class="material-symbols-rounded">grid_view</span></button>
                <button class="btn-icon btn-pickup" @click="findVehicle(s.vehicle.id) && openPickupManager(findVehicle(s.vehicle.id))" title="จุดรับผู้โดยสาร"><span class="material-symbols-rounded">location_on</span></button>
                <button class="btn-icon btn-edit" @click="findVehicle(s.vehicle.id) && openForm(findVehicle(s.vehicle.id))" title="แก้ไขรถ"><span class="material-symbols-rounded">edit</span></button>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="empty-state-card" v-else>
        <span class="material-symbols-rounded">map</span>
        <p>ยังไม่มีรอบทริปที่กำลังจะมาถึง</p>
      </div>
    </template>

    <!-- ─── Vehicle Form Modal ─────────────────────── -->
    <div class="modal-overlay" v-if="showForm">
      <div class="modal-card modal-lg">
        <div class="modal-header">
          <h2>{{ editing ? 'แก้ไขยานพาหนะ' : 'เพิ่มยานพาหนะใหม่' }}</h2>
          <button class="modal-close" @click="showForm = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <form @submit.prevent="submitForm" class="modal-body">
          <div class="form-section-title">
            <span class="material-symbols-rounded">directions_car</span> ข้อมูลยานพาหนะ
          </div>
          <div class="form-grid">
            <div class="form-group full-width">
              <label>ชื่อ *</label>
              <input v-model="form.name" required placeholder="เช่น รถตู้ VIP-01" class="form-input" />
            </div>
            <div class="form-group">
              <label>ประเภท *</label>
              <select v-model="form.type" required class="form-input">
                <option v-for="t in VEHICLE_TYPES" :key="t" :value="t">{{ vehicleTypeLabel(t) }}</option>
              </select>
            </div>
            <div class="form-group">
              <label>ความจุ (ที่นั่ง) *</label>
              <input v-model.number="form.capacity" type="number" min="1" required class="form-input" />
            </div>
            <div class="form-group">
              <label>เลขทะเบียนรถ</label>
              <input v-model="form.license_plate" placeholder="เช่น กข 1234 กรุงเทพ" class="form-input" />
              <small class="field-hint">
                ป้ายทะเบียนของรถคันนี้ (ไม่บังคับ) — ลูกค้าเห็นตอนติดตามรถและในข้อความแจ้งเตือน
              </small>
            </div>
            <div class="form-group">
              <label>สีรถ</label>
              <input v-model="form.color" placeholder="เช่น ขาว, เทา, น้ำเงิน" class="form-input" />
            </div>
            <div class="form-group">
              <label>ยี่ห้อ / รุ่น</label>
              <input v-model="form.model" maxlength="100" placeholder="เช่น Toyota Commuter" class="form-input" />
              <small class="field-hint">
                ลูกค้าใช้มองหารถตอนรอรับ — ขึ้นบนการ์ดหน้าจอล็อกต่อจากทะเบียนและสี
              </small>
            </div>
          </div>
          <div class="form-section-title">
            <span class="material-symbols-rounded">verified</span> ใบอนุญาตและประกัน (งานรถรับส่ง/เหมารถตู้)
          </div>
          <div class="form-grid">
            <div class="form-group">
              <label>เลขใบอนุญาตประกอบการขนส่ง (ป้ายเหลือง)</label>
              <input v-model="form.transport_license_no" maxlength="80" placeholder="เช่น ขนส่งไม่ประจำทาง 50/2566" class="form-input" />
              <small class="field-hint">ไม่กรอก = จัดรถคันนี้ให้งานรถรับส่งและเหมารถตู้รายวันไม่ได้</small>
            </div>
            <div class="form-group">
              <label>ใบอนุญาตหมดอายุ</label>
              <input v-model="form.transport_license_expires_at" type="date" class="form-input" />
            </div>
            <div class="form-group">
              <label>ประกันภัยหมดอายุ</label>
              <input v-model="form.insurance_expires_at" type="date" class="form-input" />
            </div>
          </div>
          <div class="form-section-title">
            <span class="material-symbols-rounded">person</span> ข้อมูลคนขับ
          </div>
          <div class="form-grid">
            <div class="form-group full-width">
              <label>เลือกจากทะเบียนคนขับ</label>
              <div class="select-with-icon">
                <span class="material-symbols-rounded">badge</span>
                <select v-model="form.driver_id" @change="onRegistryDriverSelect" class="form-input">
                  <option value="">-- กรอกเอง / ไม่ผูกทะเบียน --</option>
                  <option v-for="d in registryDrivers" :key="d.id" :value="d.id">
                    {{ d.name }} {{ d.phone ? `(${d.phone})` : '' }}
                  </option>
                </select>
              </div>
              <p class="registry-hint">
                <span class="material-symbols-rounded">info</span>
                เก็บคนขับไว้ในทะเบียนครั้งเดียว แล้วเลือกซ้ำได้ทุกคัน —
                <router-link to="/admin/drivers" target="_blank">จัดการทะเบียนคนขับ</router-link>
              </p>
            </div>
            <div class="form-group full-width" v-if="form.driver_id">
              <div class="driver-linked-badge">
                <span class="material-symbols-rounded">link</span>
                ผูกกับทะเบียนคนขับ: <strong>{{ form.driver_name }}</strong>
                <button type="button" class="unlink-btn" @click="unlinkRegistryDriver">
                  <span class="material-symbols-rounded">link_off</span> ยกเลิกการผูก
                </button>
              </div>

              <!-- ข้อมูลทั้งหมดมาจากทะเบียนคนขับ ไม่ต้องกรอกอะไรของ "คน" ซ้ำที่นี่อีก -->
              <div class="driver-card" v-if="selectedRegistryDriver">
                <div class="driver-card-photo">
                  <img v-if="selectedRegistryDriver.photo" :src="selectedRegistryDriver.photo" :alt="selectedRegistryDriver.name" />
                  <span v-else class="material-symbols-rounded">person</span>
                </div>
                <dl class="driver-card-facts">
                  <dt>เบอร์โทร</dt>
                  <dd>{{ selectedRegistryDriver.phone || '—' }}</dd>
                  <dt v-if="selectedRegistryDriver.line_id">LINE</dt>
                  <dd v-if="selectedRegistryDriver.line_id">{{ selectedRegistryDriver.line_id }}</dd>
                  <dt>ใบขับขี่</dt>
                  <dd>
                    {{ selectedRegistryDriver.license_number || 'ยังไม่ได้กรอก' }}
                    <span v-if="selectedRegistryDriver.license_type"> · {{ selectedRegistryDriver.license_type }}</span>
                    <span class="licence-chip" v-if="driverLicenceWarning" :class="driverLicenceWarning.tone">
                      {{ driverLicenceWarning.label }}
                    </span>
                  </dd>
                  <dt v-if="selectedRegistryDriver.emergency_phone">ติดต่อฉุกเฉิน</dt>
                  <dd v-if="selectedRegistryDriver.emergency_phone">
                    {{ selectedRegistryDriver.emergency_contact || '—' }} · {{ selectedRegistryDriver.emergency_phone }}
                  </dd>
                  <dt>รหัสส่ง GPS</dt>
                  <dd :class="{ 'text-warn': !selectedRegistryDriver.has_pin }">
                    {{ selectedRegistryDriver.has_pin ? 'ตั้งไว้แล้ว — ใช้ได้กับรถทุกคันที่เขาขับ' : 'ยังไม่ได้ตั้ง' }}
                  </dd>
                </dl>
              </div>

              <p class="registry-hint">
                ข้อมูลคนขับทั้งหมดมาจากทะเบียน แก้ที่หน้าทะเบียนคนขับแล้วอัปเดตทุกคันที่ผูกไว้ —
                ส่วนทะเบียนรถกรอกที่นี่เสมอ เพราะคนขับหนึ่งคนสลับขับได้หลายคัน
              </p>
            </div>
            <template v-else>
              <div class="form-group full-width">
                <label>เลือกจากผู้ใช้งาน (ถ้ามี)</label>
                <div class="select-with-icon">
                  <span class="material-symbols-rounded">person_search</span>
                  <select @change="onDriverSelect" class="form-input">
                    <option value="">-- เลือกผู้ใช้งานเพื่อดึงข้อมูล --</option>
                    <option v-for="u in staffUsers" :key="u.id" :value="u.id">
                      {{ u.name }} {{ u.phone ? `(${u.phone})` : '' }}
                    </option>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label>ชื่อคนขับ</label>
                <input v-model="form.driver_name" placeholder="ชื่อ-นามสกุลคนขับ" class="form-input" />
              </div>
              <div class="form-group">
                <label>เบอร์โทรศัพท์คนขับ</label>
                <input v-model="form.driver_phone" placeholder="08x-xxx-xxxx" class="form-input" />
              </div>
            </template>
            <div class="form-group full-width gps-pin-box">
              <label>
                <span class="material-symbols-rounded">my_location</span>
                รหัสส่ง GPS (PIN) — สำหรับหน้า /driver/track
              </label>
              <p class="gps-pin-inherited" v-if="!editing?.has_driver_pin && selectedRegistryDriver?.has_pin">
                <span class="material-symbols-rounded">check_circle</span>
                {{ selectedRegistryDriver.name }} มีรหัสส่ง GPS อยู่แล้ว — รถคันนี้จะใช้รหัสเดิมทันทีหลังบันทึก
                ไม่ต้องตั้งใหม่ (กรอกด้านล่างเฉพาะตอนที่อยากเปลี่ยนรหัสของเขา)
              </p>
              <div v-if="editing && editing.has_driver_pin" class="gps-pin-status">
                <span class="pin-set"><span class="material-symbols-rounded">check_circle</span> ตั้งรหัสไว้แล้ว</span>
                <button type="button" class="btn-login-qr" @click="openLoginQr" :disabled="qrBusy">
                  <span class="material-symbols-rounded">qr_code_2</span>
                  {{ qrBusy ? 'กำลังสร้าง…' : 'QR เข้าแอป' }}
                </button>
                <button type="button" class="btn-clear-pin" @click="clearDriverPin" :disabled="pinBusy">ลบรหัส</button>
              </div>
              <input
                v-model="form.driver_pin"
                type="text" inputmode="numeric" maxlength="8" autocomplete="off"
                :placeholder="pinPlaceholder"
                class="form-input"
                @input="form.driver_pin = form.driver_pin.replace(/\D/g, '')"
              />
              <p class="gps-pin-hint">
                คนขับนำรหัสนี้ไปกรอกที่หน้า
                <a href="/driver/track" target="_blank" rel="noopener">/driver/track</a>
                เพื่อส่งพิกัด GPS ของรถคันนี้ — รหัสคนขับแยกต่างหากจากบัญชีผู้ใช้งานระบบ
              </p>
              <p class="gps-pin-hint is-shared" v-if="form.driver_id">
                <span class="material-symbols-rounded">group</span>
                รหัสนี้เป็นของ <strong>{{ form.driver_name }}</strong> ไม่ใช่ของรถคันนี้ —
                ตั้งครั้งเดียวใช้ได้กับรถทุกคันที่เขาขับ และถ้าลบก็หายไปจากทุกคันพร้อมกัน
              </p>
            </div>
            <div class="form-group full-width">
              <label>รูปคนขับประจำรถ</label>
              <div class="media-upload-row">
                <div class="media-preview-sm" v-if="form.driver_photo">
                  <img :src="form.driver_photo" />
                  <button type="button" class="remove-btn" v-if="!form.driver_id" @click="form.driver_photo = ''">
                    <span class="material-symbols-rounded">close</span>
                  </button>
                </div>
                <div class="upload-placeholder" v-else-if="!form.driver_id" @click="triggerUpload(driverPhotoInput)">
                  <span class="material-symbols-rounded animate-spin" v-if="uploadState.driver">sync</span>
                  <span class="material-symbols-rounded" v-else>photo_camera</span>
                  <span>อัปโหลดรูปคนขับ</span>
                </div>
                <input ref="driverPhotoInput" type="file" hidden accept="image/*" @change="handleMediaUpload($event, 'driver')" />
              </div>
              <button type="button" class="media-library-btn" v-if="!form.driver_id" @click="openVehicleMedia('driver')">
                <span class="material-symbols-rounded">photo_library</span> เลือกจากคลังสื่อ
              </button>
            </div>
          </div>
          <div class="form-section-title">
            <span class="material-symbols-rounded">photo_library</span> รูปภาพและวิดีโอ
          </div>
          <div class="form-grid">
            <div class="form-group full-width">
              <label>รูปรถเฉพาะคันนี้ (ไม่บังคับ)</label>
              <div class="media-upload-row">
                <div class="media-preview-sm cutout-preview" v-if="form.cutout_image">
                  <img :src="form.cutout_image" />
                  <button type="button" class="remove-btn" @click="form.cutout_image = ''">
                    <span class="material-symbols-rounded">close</span>
                  </button>
                </div>
                <div class="upload-placeholder" v-else @click="triggerUpload(cutoutInput)">
                  <span class="material-symbols-rounded animate-spin" v-if="uploadState.cutout">sync</span>
                  <span class="material-symbols-rounded" v-else>airport_shuttle</span>
                  <span>อัปโหลดรูปรถ</span>
                </div>
                <input ref="cutoutInput" type="file" hidden accept="image/png,image/webp" @change="handleMediaUpload($event, 'cutout')" />
              </div>
              <small class="field-hint">
                ปกติไม่ต้องใส่ — รถตู้ทุกคันใช้รูปกลางจากหน้า "ตั้งค่าระบบ" อยู่แล้ว
                ใส่เฉพาะคันที่หน้าตาต่างจากคันอื่น (PNG พื้นหลังโปร่งใส)
              </small>
              <button type="button" class="media-library-btn" @click="openVehicleMedia('cutout')">
                <span class="material-symbols-rounded">photo_library</span> เลือกจากคลังสื่อ
              </button>
            </div>
            <div class="form-group full-width">
              <label>รูปภาพภายในรถ (สูงสุด 10 รูป)</label>
              <div class="gallery-grid-editor">
                <div v-for="(img, idx) in form.images" :key="idx" class="gallery-item-preview">
                  <img :src="img" />
                  <button type="button" class="remove-btn" @click="removeItem('images', idx)">
                    <span class="material-symbols-rounded">close</span>
                  </button>
                </div>
                <div class="gallery-add-btn" v-if="form.images.length < 10" @click="triggerUpload(galleryInput)">
                  <span class="material-symbols-rounded animate-spin" v-if="uploadState.gallery">sync</span>
                  <span class="material-symbols-rounded" v-else>add</span>
                  <span>เพิ่มรูป</span>
                </div>
              </div>
              <input ref="galleryInput" type="file" hidden multiple accept="image/*" @change="handleMediaUpload($event, 'gallery')" />
              <button type="button" class="media-library-btn" v-if="form.images.length < 10" @click="openVehicleMedia('gallery')">
                <span class="material-symbols-rounded">photo_library</span> เลือกจากคลังสื่อ
              </button>
            </div>
            <div class="form-group full-width">
              <label>วิดีโอภายในรถ</label>
              <div class="media-upload-row">
                <div class="video-preview" v-if="form.interior_video">
                  <video :src="form.interior_video" controls></video>
                  <button type="button" class="remove-btn" @click="form.interior_video = ''">
                    <span class="material-symbols-rounded">close</span>
                  </button>
                </div>
                <div class="upload-placeholder" v-else @click="triggerUpload(videoInput)">
                  <span class="material-symbols-rounded animate-spin" v-if="uploadState.video">sync</span>
                  <span class="material-symbols-rounded" v-else>videocam</span>
                  <span>อัปโหลดวิดีโอ</span>
                </div>
                <input ref="videoInput" type="file" hidden accept="video/*" @change="handleMediaUpload($event, 'video')" />
              </div>
              <button type="button" class="media-library-btn" @click="openVehicleMedia('video')">
                <span class="material-symbols-rounded">video_library</span> เลือกจากคลังสื่อ
              </button>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn-secondary" @click="showForm = false">ยกเลิก</button>
            <button type="submit" class="btn-primary" :disabled="submitting">
              <span class="material-symbols-rounded animate-spin" v-if="submitting">sync</span>
              {{ editing ? 'บันทึก' : 'สร้าง' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- ─── Pickup Points Manager Modal ─────────────── -->
    <div class="modal-overlay" v-if="showPickupManager">
      <div class="modal-card modal-xl">
        <div class="modal-header">
          <h2>
            <span class="material-symbols-rounded heading-icon">location_on</span>
            จุดรับผู้โดยสาร — {{ pickupVehicle?.name }}
          </h2>
          <button class="modal-close" @click="closePickupManager"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="pickup-manager-list" v-if="pickupPoints.length">
            <div v-for="group in groupedPickups(pickupPoints)" :key="group.region" class="pickup-region-group">
              <div class="pickup-region-header">
                <span class="region-chip-lg">{{ group.region_label }}</span>
                <span class="region-code">({{ group.region }})</span>
              </div>
              <div class="pickup-manager-items">
                <div v-for="pt in group.locations" :key="pt.id" class="pickup-manager-item">
                  <img v-if="pt.image_url" :src="pt.image_url" class="pickup-item-thumb" alt="รูปจุดรับ" />
                  <div class="pickup-manager-item-info">
                    <span class="pickup-loc-name">
                      <span class="material-symbols-rounded">location_on</span> {{ pt.pickup_location }}
                    </span>
                    <span v-if="pt.notes" class="pickup-notes-text">
                      <span class="material-symbols-rounded">notes</span> {{ pt.notes }}
                    </span>
                    <a v-if="pt.map_url" :href="pt.map_url" target="_blank" class="map-link">
                      <span class="material-symbols-rounded">open_in_new</span> แผนที่
                    </a>
                  </div>
                  <div class="pickup-manager-item-actions">
                    <button class="btn-icon btn-edit btn-sm" @click="openPickupForm(pt)" title="แก้ไข">
                      <span class="material-symbols-rounded">edit</span>
                    </button>
                    <button class="btn-icon btn-delete btn-sm" @click="confirmDeletePickup(pt)" title="ลบ">
                      <span class="material-symbols-rounded">delete</span>
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div class="pickup-empty" v-else>
            <span class="material-symbols-rounded">map</span>
            <p>ยังไม่มีจุดรับผู้โดยสาร</p>
          </div>

          <div class="pickup-add-section">
            <div class="form-section-title">
              {{ editingPickup ? 'แก้ไขจุดรับผู้โดยสาร' : 'เพิ่มจุดรับผู้โดยสาร' }}
            </div>
            <div class="form-grid">
              <div class="form-group">
                <label>ภูมิภาค *</label>
                <select v-model="pickupForm.region" @change="onRegionChange" class="form-input">
                  <option value="">-- เลือกภูมิภาค --</option>
                  <option value="north">north — ภาคเหนือ</option>
                  <option value="northeast">northeast — ภาคอีสาน</option>
                  <option value="central">central — ภาคกลาง</option>
                  <option value="east">east — ภาคตะวันออก</option>
                  <option value="west">west — ภาคตะวันตก</option>
                  <option value="south">south — ภาคใต้</option>
                </select>
              </div>
              <div class="form-group">
                <label>ชื่อภูมิภาค (ไทย) *</label>
                <input v-model="pickupForm.region_label" placeholder="เช่น ภาคเหนือ" required class="form-input" />
              </div>
              <div class="form-group full-width">
                <label>ชื่อจุดขึ้นรถ *</label>
                <input v-model="pickupForm.pickup_location" placeholder="เช่น ปั๊มน้ำมัน ปตท. แยกลาดพร้าว" required class="form-input" />
              </div>
              <div class="form-group full-width">
                <label>หมายเหตุ / เวลานัดพบ</label>
                <input v-model="pickupForm.notes" placeholder="เช่น นัดพบ 05:30 น." class="form-input" />
              </div>
              <div class="form-group full-width">
                <label>ลิงก์ Google Maps</label>
                <input v-model="pickupForm.map_url" placeholder="https://maps.google.com/..." class="form-input" />
              </div>
              <div class="form-group full-width">
                <label>รูปภาพประจำจุดรับ</label>
                <div class="pickup-image-field">
                  <div class="pickup-image-preview" v-if="pickupForm.image_url">
                    <img :src="pickupForm.image_url" alt="รูปจุดรับ" />
                    <button type="button" class="pickup-image-remove" @click="pickupForm.image_url = ''" title="ลบรูป">
                      <span class="material-symbols-rounded">close</span>
                    </button>
                  </div>
                  <label class="pickup-image-upload">
                    <input type="file" accept="image/*" @change="uploadPickupImage" hidden :disabled="pickupImageUploading" />
                    <span class="material-symbols-rounded" :class="{ 'animate-spin': pickupImageUploading }">{{ pickupImageUploading ? 'sync' : 'add_photo_alternate' }}</span>
                    {{ pickupForm.image_url ? 'เปลี่ยนรูป' : 'อัปโหลดรูป' }}
                  </label>
                </div>
              </div>
            </div>
            <div class="pickup-form-actions">
              <button v-if="editingPickup" type="button" class="btn-secondary btn-sm" @click="cancelPickupEdit">ยกเลิก</button>
              <button type="button" class="btn-primary btn-sm" @click="submitPickupForm" :disabled="pickupSubmitting">
                <span class="material-symbols-rounded animate-spin" v-if="pickupSubmitting">sync</span>
                {{ editingPickup ? 'บันทึกการแก้ไข' : 'เพิ่มจุดรับ' }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ─── Delete Pickup Confirm ─────────────────── -->
    <div class="modal-overlay" v-if="showDeletePickupConfirm">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h2>ยืนยันการลบจุดรับ</h2>
          <button class="modal-close" @click="showDeletePickupConfirm = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <p class="confirm-text">ลบจุดรับ <strong>{{ deletingPickup?.pickup_location }}</strong>?</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="showDeletePickupConfirm = false">ยกเลิก</button>
          <button class="btn-danger" @click="doDeletePickup" :disabled="pickupSubmitting">ลบ</button>
        </div>
      </div>
    </div>

    <!-- ─── Delete Vehicle Confirm ────────────────── -->
    <div class="modal-overlay" v-if="showDeleteConfirm">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h2>ยืนยันการลบ</h2>
          <button class="modal-close" @click="showDeleteConfirm = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <p class="confirm-text">คุณต้องการลบ <strong>{{ deleting?.name }}</strong> ใช่หรือไม่?</p>
          <p class="confirm-warning">
            <span class="material-symbols-rounded" style="color:var(--color-gold);">warning</span>
            การดำเนินการนี้ไม่สามารถย้อนกลับได้
          </p>
          <!-- บอกให้ชัดว่าลบถาวรแล้วเสียอะไรบ้าง — ถ้าแค่อยากให้พ้นสายตา แท็บ "เลิกใช้แล้ว" ซ่อนให้อยู่แล้ว -->
          <ul class="delete-impact" v-if="deleting?.schedules_count">
            <li>รอบที่ผ่านมา {{ deleting.schedules_count }} รอบ จะไม่เหลือข้อมูลว่าใช้รถคันนี้ (มีผลกับรายงานย้อนหลัง)</li>
            <li v-if="deleting.pickup_points?.length">จุดรับผู้โดยสาร {{ deleting.pickup_points.length }} จุดของรถคันนี้จะถูกลบด้วย</li>
            <li>ประวัติพิกัด GPS และประวัติซ่อมบำรุงของรถคันนี้จะถูกลบด้วย</li>
          </ul>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="showDeleteConfirm = false">ยกเลิก</button>
          <button class="btn-danger" @click="doDelete" :disabled="submitting">ลบ</button>
        </div>
      </div>
    </div>

    <!-- ─── Bulk Delete Confirm ───────────────────── -->
    <div class="modal-overlay" v-if="showBulkDeleteConfirm">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h2 v-if="bulkMode === 'all'">เคลียร์ “{{ currentTabLabel }}” ทั้งหมด</h2>
          <h2 v-else>ลบยานพาหนะ {{ bulkTargets.length }} คัน</h2>
          <button class="modal-close" @click="showBulkDeleteConfirm = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <p class="confirm-text">
            ลบ <strong>{{ bulkTargets.length }} คัน</strong>
            <span v-if="bulkSummary.neverUsed"> · ยังไม่เคยใช้ {{ bulkSummary.neverUsed }} คัน</span>
            <span v-if="bulkSummary.past"> · ใช้ผ่านมาแล้ว {{ bulkSummary.past }} คัน</span>
          </p>
          <ul class="bulk-names">
            <li v-for="v in bulkTargets.slice(0, 8)" :key="v.id">
              {{ v.name }}<span v-if="v.license_plate"> · {{ v.license_plate }}</span>
            </li>
            <li v-if="bulkTargets.length > 8" class="muted">และอีก {{ bulkTargets.length - 8 }} คัน</li>
          </ul>
          <p class="confirm-warning">
            <span class="material-symbols-rounded" style="color:var(--color-gold);">warning</span>
            การดำเนินการนี้ไม่สามารถย้อนกลับได้
          </p>
          <ul class="delete-impact">
            <li v-if="bulkSummary.rounds">รอบที่ผ่านมา {{ bulkSummary.rounds }} รอบ จะไม่เหลือข้อมูลว่าใช้รถคันไหน (มีผลกับรายงานย้อนหลัง)</li>
            <li v-if="bulkSummary.pickups">จุดรับผู้โดยสาร {{ bulkSummary.pickups }} จุดของรถเหล่านี้จะถูกลบด้วย</li>
            <li>ประวัติพิกัด GPS และประวัติซ่อมบำรุงของรถเหล่านี้จะถูกลบด้วย</li>
          </ul>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="showBulkDeleteConfirm = false">ยกเลิก</button>
          <button class="btn-danger" @click="doBulkDelete" :disabled="submitting">
            {{ submitting ? 'กำลังลบ...' : `ลบ ${bulkTargets.length} คัน` }}
          </button>
        </div>
      </div>
    </div>

    <!-- ─── Driver Login QR Modal ─────────────────── -->
    <div class="modal-overlay" v-if="showLoginQr">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h2><span class="material-symbols-rounded heading-icon">qr_code_2</span> QR เข้าแอปคนขับ</h2>
          <button class="modal-close" @click="closeLoginQr"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body login-qr-body">
          <img v-if="qrImage" :src="qrImage" alt="QR เข้าสู่ระบบคนขับ" class="qr-image" />
          <p class="qr-driver">{{ qrInfo?.driver_name }} · {{ qrInfo?.vehicle_name }}</p>
          <p class="qr-countdown">
            <span class="material-symbols-rounded">schedule</span>
            ใช้ได้ถึง {{ qrInfo?.expires_at_label }}
          </p>
          <p class="qr-hint">
            ให้คนขับเปิดแอป Luilaykhao Driver แล้วกด “สแกน QR แทนการกรอกรหัส”
            — สแกนจากหน้าจอนี้ หรือส่งรูป QR ให้คนขับไปเลือกจากคลังภาพก็ได้
            <br />ใช้ได้ครั้งเดียวเท่านั้น
          </p>
          <button class="btn-secondary qr-regen" @click="openLoginQr" :disabled="qrBusy">
            {{ qrBusy ? 'กำลังสร้าง…' : 'สร้าง QR ใหม่' }}
          </button>
        </div>
      </div>
    </div>

    <!-- ─── Seat Layout Editor Modal ──────────────── -->
    <div class="modal-overlay" v-if="showLayoutEditor">
      <div class="modal-card modal-lg">
        <div class="modal-header">
          <h2><span class="material-symbols-rounded heading-icon">grid_view</span> ผังที่นั่ง — {{ layoutVehicle?.name }}</h2>
          <button class="modal-close" @click="showLayoutEditor = false"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body p-0">
          <SeatMapEditor v-model="layoutForm" />
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="showLayoutEditor = false">ยกเลิก</button>
          <button class="btn-primary" @click="saveLayout" :disabled="submittingLayout">
            <span class="material-symbols-rounded animate-spin" v-if="submittingLayout">sync</span>
            บันทึกผังที่นั่ง
          </button>
        </div>
      </div>
    </div>

    <!-- ─── Media Library Picker ──────────────────── -->
    <MediaLibrary
      :key="mediaTarget"
      :show="showMediaLibrary"
      :multiple="mediaTarget === 'gallery'"
      :media-type="mediaTarget === 'video' ? 'video' : 'image'"
      :initial-selection="mediaInitialSelection"
      @close="showMediaLibrary = false"
      @select="handleVehicleMediaSelect"
    />
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import QRCode from 'qrcode';
import { useAdminStore } from '../../stores/admin';
import SeatMapEditor from '../../components/SeatMapEditor.vue';
import MediaLibrary from '../../components/MediaLibrary.vue';
import api from '../../lib/axios';
import { colorHex, vehicleTypeIcon, vehicleTypeLabel, VEHICLE_TYPES } from '../../lib/vehicleDisplay';

const admin = useAdminStore();
const filters = reactive({ type: '' });
const statusFilter = ref('active'); // 'active' | 'never_used' | 'past' | 'all' — ค่าตั้งต้นโชว์เฉพาะคันที่มีรอบ
const searchQuery = ref('');
const viewMode = ref('vehicle'); // 'vehicle' | 'trip'
const showForm = ref(false);
const showDeleteConfirm = ref(false);
const editing = ref(null);
const deleting = ref(null);
const submitting = ref(false);
const expandedPickups = ref(new Set());
const staffUsers = ref([]);
const upcomingSchedules = ref([]);

const form = reactive({
  name: '', type: 'van', capacity: 10,
  license_plate: '', color: '', model: '', driver_id: '', driver_name: '', driver_phone: '',
  driver_photo: '', interior_video: '', images: [], cutout_image: '', driver_pin: '',
  transport_license_no: '', transport_license_expires_at: '', insurance_expires_at: '',
});
const pinBusy = ref(false);
const registryDrivers = ref([]);

const driverPhotoInput = ref(null);
const galleryInput = ref(null);
const videoInput = ref(null);
const cutoutInput = ref(null);
const uploadState = reactive({ driver: false, gallery: false, video: false, cutout: false });

// ── Media library picker ─────────────────────────────
const showMediaLibrary = ref(false);
const mediaTarget = ref('driver'); // 'driver' | 'gallery' | 'video' | 'cutout'
const mediaInitialSelection = computed(() => {
  if (mediaTarget.value === 'gallery') return form.images;
  if (mediaTarget.value === 'video') return form.interior_video;
  if (mediaTarget.value === 'cutout') return form.cutout_image;
  return form.driver_photo;
});

const openVehicleMedia = (target) => {
  mediaTarget.value = target;
  showMediaLibrary.value = true;
};

const handleVehicleMediaSelect = (data) => {
  if (mediaTarget.value === 'driver') {
    form.driver_photo = data || '';
  } else if (mediaTarget.value === 'video') {
    form.interior_video = data || '';
  } else if (mediaTarget.value === 'cutout') {
    form.cutout_image = data || '';
  } else if (mediaTarget.value === 'gallery' && Array.isArray(data)) {
    form.images = [...new Set(data.filter(Boolean))].slice(0, 10);
  }
};

const showPickupManager = ref(false);
const pickupVehicle = ref(null);
const pickupPoints = ref([]);
const editingPickup = ref(null);
const deletingPickup = ref(null);
const showDeletePickupConfirm = ref(false);
const pickupSubmitting = ref(false);
const pickupForm = reactive({
  region: '', region_label: '', pickup_location: '', notes: '', map_url: '', image_url: '',
});
const pickupImageUploading = ref(false);

const uploadPickupImage = async (event) => {
  const file = event.target.files?.[0];
  if (!file) return;
  pickupImageUploading.value = true;
  try {
    const fd = new FormData();
    fd.append('file', file);
    const res = await api.post('/admin/pickup-points/image', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    pickupForm.image_url = res.data.data.url;
  } catch (e) {
    alert(e.response?.data?.message || 'อัปโหลดรูปไม่สำเร็จ');
  } finally {
    pickupImageUploading.value = false;
    event.target.value = '';
  }
};

const showLayoutEditor = ref(false);
const layoutVehicle = ref(null);
const layoutForm = ref({ rows: 4, columns: ['A','B','C','','D','E'], seats: [] });
const submittingLayout = ref(false);

const REGION_LABELS = {
  north: 'ภาคเหนือ', northeast: 'ภาคอีสาน', central: 'ภาคกลาง',
  east: 'ภาคตะวันออก', west: 'ภาคตะวันตก', south: 'ภาคใต้',
};

const statusLabels = {
  open: 'รับสมัคร', full: 'เต็ม', closed: 'ปิด', cancelled: 'ยกเลิก', completed: 'จบแล้ว',
};

// ตรงกับ Vehicle::DORMANT_SCHEDULE_STATUSES ฝั่ง backend ที่ใช้ตัดสินว่ารถเลิกใช้แล้ว
const DORMANT_STATUSES = ['cancelled', 'completed'];

const allVehicles = computed(() => admin.vehicles.data || []);

// active = มีรอบที่ยังไม่จบ · never_used = ไม่เคยใส่ในรอบไหน · past = เคยวิ่ง แต่จบหมดแล้ว
// backend ตัดสินให้ (Vehicle::usageStatus) — นับรอบที่ใช้รถผ่านตัวเลือกยานพาหนะด้วย
const usageOf = (v) => v.usage_status || (v.is_retired ? 'past' : 'active');
// เกณฑ์เดียวกับ guard ของการลบฝั่ง backend — คันที่ยังมีรอบอยู่ลบไม่ได้
const canDelete = (v) => usageOf(v) !== 'active';

const EMPTY_LABELS = {
  active: 'ไม่มีรถที่มีรอบเดินทางอยู่',
  never_used: 'ไม่มีรถที่ยังไม่เคยใช้',
  past: 'ไม่มีรถที่ใช้ผ่านมาแล้ว',
  all: 'ไม่พบยานพาหนะ',
};

const searchedVehicles = computed(() => {
  if (!searchQuery.value) return allVehicles.value;
  const q = searchQuery.value.toLowerCase();
  return allVehicles.value.filter(v =>
    v.name.toLowerCase().includes(q) ||
    (v.license_plate || '').toLowerCase().includes(q) ||
    (v.driver_name || '').toLowerCase().includes(q)
  );
});

const byType = (list) => (filters.type ? list.filter(v => v.type === filters.type) : list);
const byStatus = (list) => (statusFilter.value === 'all' ? list : list.filter(v => usageOf(v) === statusFilter.value));

const filteredVehicles = computed(() => byStatus(byType(searchedVehicles.value)));

const vehicleGroups = computed(() => VEHICLE_TYPES.map(type => ({
  type,
  label: vehicleTypeLabel(type),
  vehicles: filteredVehicles.value.filter(v => v.type === type),
})));

// ── Trip-centric view ────────────────────────────────
// กรองรอบทริปที่กำลังจะมาถึงตามประเภทรถ + คำค้นหา (ชื่อทริป/ชื่อรถ/ทะเบียน/คนขับ)
const filteredSchedules = computed(() => {
  let data = upcomingSchedules.value;
  if (filters.type) data = data.filter(s => s.vehicle?.type === filters.type);
  if (searchQuery.value) {
    const q = searchQuery.value.toLowerCase();
    data = data.filter(s =>
      (s.trip?.title || '').toLowerCase().includes(q) ||
      (s.vehicle?.name || '').toLowerCase().includes(q) ||
      (s.vehicle?.license_plate || '').toLowerCase().includes(q) ||
      (s.vehicle?.driver_name || '').toLowerCase().includes(q)
    );
  }
  return data;
});

// จัดกลุ่มรอบตามทริป — แต่ละทริปคือหนึ่งกล่อง เรียงรอบตามวันออกเดินทาง
const tripGroups = computed(() => {
  const map = {};
  for (const s of filteredSchedules.value) {
    const key = s.trip?.id ?? s.trip_id ?? 'unknown';
    if (!map[key]) {
      map[key] = { trip_id: key, title: s.trip?.title || 'ไม่ระบุทริป', schedules: [] };
    }
    map[key].schedules.push(s);
  }
  const groups = Object.values(map);
  for (const g of groups) {
    g.schedules.sort((a, b) => new Date(a.departure_date) - new Date(b.departure_date));
    g.earliest = g.schedules[0]?.departure_date;
    g.totalBooked = g.schedules.reduce((n, s) => n + (s.booked_seats || 0), 0);
    g.totalSeats = g.schedules.reduce((n, s) => n + (s.total_seats || 0), 0);
  }
  groups.sort((a, b) => new Date(a.earliest) - new Date(b.earliest));
  return groups;
});

// รถบนรอบทริปเป็น resource แบบย่อ — ดึงข้อมูลรถฉบับเต็ม (จุดรับ/ผังที่นั่ง) มาใช้กับปุ่มจัดการ
const findVehicle = (id) => allVehicles.value.find(v => v.id === id) || null;

// ตัวเลขบนแท็บนับเฉพาะรถที่มองเห็นได้จากแท็บอีกฝั่ง เพื่อให้ยอดตรงกับการ์ดที่แสดงจริง
const typeTabs = computed(() => {
  const data = byStatus(searchedVehicles.value);
  return [
    { value: '', icon: 'directions_car', label: 'ทั้งหมด', count: data.length },
    ...VEHICLE_TYPES.map(type => ({
      value: type,
      icon: vehicleTypeIcon(type),
      label: vehicleTypeLabel(type),
      count: data.filter(v => v.type === type).length,
    })),
  ];
});

const statusTabs = computed(() => {
  const data = byType(searchedVehicles.value);
  const count = (status) => data.filter(v => usageOf(v) === status).length;
  return [
    { value: 'active', icon: 'check_circle', label: 'มีรอบอยู่', count: count('active') },
    { value: 'never_used', icon: 'new_releases', label: 'ยังไม่เคยใช้', count: count('never_used') },
    { value: 'past', icon: 'history', label: 'ใช้ผ่านมาแล้ว', count: count('past') },
    { value: 'all', icon: 'select_all', label: 'ทั้งหมด', count: data.length },
  ];
});

// ── เคลียร์ข้อมูล (ลบทีละหลายคัน) ─────────────────────
const selectMode = ref(false);
const selectedIds = ref(new Set());
const showBulkDeleteConfirm = ref(false);

// เลือกได้เฉพาะคันที่มองเห็นอยู่ในแท็บ/คำค้นตอนนี้ — "เลือกทั้งหมด" จะได้ไม่ไปโดนคันที่ซ่อนอยู่
const deletableVehicles = computed(() => filteredVehicles.value.filter(canDelete));
const selectedVehicles = computed(() => deletableVehicles.value.filter(v => selectedIds.value.has(v.id)));
const allDeletableSelected = computed(
  () => deletableVehicles.value.length > 0 && selectedVehicles.value.length === deletableVehicles.value.length,
);

// 'all' = เคลียร์ทั้งกองของแท็บนี้ · 'selected' = เฉพาะคันที่ติ๊กไว้
const bulkMode = ref('selected');
const bulkTargets = computed(() => (bulkMode.value === 'all' ? deletableVehicles.value : selectedVehicles.value));
const currentTabLabel = computed(() => statusTabs.value.find(t => t.value === statusFilter.value)?.label || '');

const bulkSummary = computed(() => ({
  neverUsed: bulkTargets.value.filter(v => usageOf(v) === 'never_used').length,
  past: bulkTargets.value.filter(v => usageOf(v) === 'past').length,
  rounds: bulkTargets.value.reduce((n, v) => n + (v.schedules_count || 0), 0),
  pickups: bulkTargets.value.reduce((n, v) => n + (v.pickup_points?.length || 0), 0),
}));

const openBulkConfirm = (mode) => { bulkMode.value = mode; showBulkDeleteConfirm.value = true; };
const clearAll = () => openBulkConfirm('all');

const startSelect = () => { selectMode.value = true; selectedIds.value = new Set(); };
const exitSelect = () => { selectMode.value = false; selectedIds.value = new Set(); };

const setStatusFilter = (value) => {
  statusFilter.value = value;
  // เปลี่ยนแท็บแล้วล้างที่เลือกไว้ — ไม่ให้ลบคันที่มองไม่เห็นแล้ว
  selectedIds.value = new Set();
  if (value === 'active') selectMode.value = false;
};

const toggleSelect = (v) => {
  if (!canDelete(v)) return;
  const next = new Set(selectedIds.value);
  next.has(v.id) ? next.delete(v.id) : next.add(v.id);
  selectedIds.value = next;
};

const toggleSelectAll = () => {
  selectedIds.value = allDeletableSelected.value
    ? new Set()
    : new Set(deletableVehicles.value.map(v => v.id));
};

const doBulkDelete = async () => {
  submitting.value = true;
  try {
    let message;
    if (bulkMode.value === 'all' && !searchQuery.value) {
      // ไม่ได้ค้นหาอยู่ = ทั้งกองของแท็บ — ให้เซิร์ฟเวอร์เคลียร์ตามสถานะเอง ไม่ต้องไล่ส่ง id
      const res = await admin.bulkDeleteVehicles({
        status: statusFilter.value === 'all' ? 'inactive' : statusFilter.value,
        type: filters.type || null,
      });
      message = res.message;
    } else {
      // เคลียร์เฉพาะคันที่เห็นจากคำค้น/ที่ติ๊กไว้ — ส่งทีละไม่เกิน 200 คัน (เพดานของ endpoint)
      const ids = bulkTargets.value.map(v => v.id);
      let deleted = 0;
      let skipped = 0;
      for (let i = 0; i < ids.length; i += 200) {
        const res = await admin.bulkDeleteVehicles({ ids: ids.slice(i, i + 200) });
        deleted += res.data?.deleted || 0;
        skipped += res.data?.skipped?.length || 0;
      }
      message = `ลบยานพาหนะแล้ว ${deleted} คัน` + (skipped ? ` · ข้าม ${skipped} คันที่ยังมีรอบเดินทางอยู่` : '');
    }
    showBulkDeleteConfirm.value = false;
    exitSelect();
    alert(message);
    fetchData();
  } catch (e) {
    alert(e.response?.data?.message || 'เกิดข้อผิดพลาด');
  } finally {
    submitting.value = false;
  }
};

const vehicleSchedulesMap = computed(() => {
  const map = {};
  for (const s of upcomingSchedules.value) {
    const vid = s.vehicle?.id;
    if (!vid) continue;
    if (!map[vid]) map[vid] = [];
    map[vid].push(s);
  }
  return map;
});

const vehicleSchedules = (vehicleId) => vehicleSchedulesMap.value[vehicleId] || [];

const groupedPickups = (points) => {
  const map = {};
  for (const pt of points) {
    if (!map[pt.region]) {
      map[pt.region] = { region: pt.region, region_label: pt.region_label, locations: [] };
    }
    map[pt.region].locations.push(pt);
  }
  return Object.values(map);
};

const MONTHS_TH = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
const formatMonth = (d) => MONTHS_TH[new Date(d).getMonth()];
const formatDay = (d) => new Date(d).getDate();
const thaiDate = (d) => {
  if (!d) return '—';
  const dt = new Date(d);
  return `${dt.getDate()} ${MONTHS_TH[dt.getMonth()]} ${dt.getFullYear() + 543}`;
};

const seatClass = (s) => {
  const ratio = s.booked_seats / (s.total_seats || 1);
  if (ratio >= 1) return 'seats-full';
  if (ratio >= 0.8) return 'seats-almost';
  return 'seats-ok';
};

const fetchData = () => {
  // per_page สูงเพื่อดึงรถมาครบทุกคัน — หน้านี้ไม่มี pagination UI (และยอดบนแท็บ/ปุ่มเคลียร์ต้องตรงจริง)
  // ถ้าไม่ส่ง backend จะ default ที่ 15 ทำให้รถที่เพิ่มใหม่ไม่ขึ้น และสถิติ/รายการนับไม่ครบ
  admin.fetchVehicles({ ...filters, per_page: 1000 });
  fetchStaff();
  fetchRegistryDrivers();
  fetchUpcomingSchedules();
};

const fetchRegistryDrivers = async () => {
  try {
    const res = await admin.fetchDrivers({ per_page: 200, active_only: 1 });
    registryDrivers.value = res.data || [];
  } catch (e) {
    console.error('Failed to fetch drivers:', e);
  }
};

const fetchStaff = async () => {
  try {
    const res = await api.get('/admin/users', { params: { per_page: 100 } });
    staffUsers.value = res.data.data.filter(u =>
      u.roles.includes('staff') || u.roles.includes('operator') || u.roles.includes('admin')
    );
  } catch (e) {
    console.error('Failed to fetch staff:', e);
  }
};

const fetchUpcomingSchedules = async () => {
  try {
    const res = await api.get('/admin/schedules', {
      params: { per_page: 200, upcoming: 1 },
    });
    // รอบที่ยกเลิก/จบแล้วไม่ต้องรกหน้านี้ — หน้านี้ดูเพื่อวางแผนรถรอบข้างหน้าเท่านั้น
    const data = (res.data.data || []).filter(s => !DORMANT_STATUSES.includes(s.status));
    upcomingSchedules.value = data.sort((a, b) =>
      new Date(a.departure_date) - new Date(b.departure_date)
    );
  } catch (e) {
    console.error('Failed to fetch schedules:', e);
  }
};

const onDriverSelect = (e) => {
  const userId = e.target.value;
  if (!userId) return;
  const user = staffUsers.value.find(u => u.id == userId);
  if (user) {
    form.driver_name = user.name;
    form.driver_phone = user.phone || '';
    form.driver_photo = user.avatar_url || '';
    e.target.value = '';
  }
};

// คนขับในทะเบียนที่เลือกอยู่ — ใช้แสดงข้อมูลเต็มใบในฟอร์มรถ
// ข้อความในช่องรหัส GPS ต่างกันสามกรณี: รถคันนี้มีรหัสแล้ว / คนขับมีรหัสอยู่แล้ว / ยังไม่มีเลย
const pinPlaceholder = computed(() => {
  if (editing.value?.has_driver_pin) return 'กรอกรหัสใหม่เพื่อเปลี่ยน (เว้นว่างถ้าไม่เปลี่ยน)';
  if (selectedRegistryDriver.value?.has_pin) return 'เว้นว่างไว้เพื่อใช้รหัสเดิมของคนขับ';
  return 'ตั้งรหัส 4-8 หลัก';
});

// ป้ายเตือนใบขับขี่บนการ์ดรถ — อ่านจากทะเบียนคนขับที่ผูกไว้ (VehicleResource ส่งมาให้ครบ)
const licenceWarning = (vehicle) => {
  const driver = vehicle?.driver;
  if (!driver) return null;
  return {
    expired: { label: 'ใบขับขี่หมดอายุแล้ว', tone: 'is-expired' },
    expiring: { label: `ใบขับขี่เหลืออีก ${driver.license_days_left} วัน`, tone: 'is-expiring' },
  }[driver.license_status] || null;
};

const selectedRegistryDriver = computed(
  () => registryDrivers.value.find(d => d.id == form.driver_id) || null,
);

const driverLicenceWarning = computed(() => {
  const driver = selectedRegistryDriver.value;
  if (!driver) return null;
  return {
    expired: { label: 'ใบขับขี่หมดอายุแล้ว', tone: 'is-expired' },
    expiring: { label: `อีก ${driver.license_days_left} วันหมดอายุ`, tone: 'is-expiring' },
  }[driver.license_status] || null;
});

// เลือกคนขับจากทะเบียน — ดึงชื่อ/เบอร์/รูปมาเติมให้อัตโนมัติ
const onRegistryDriverSelect = () => {
  const d = registryDrivers.value.find(x => x.id == form.driver_id);
  if (d) {
    form.driver_name = d.name;
    form.driver_phone = d.phone || '';
    form.driver_photo = d.photo || '';
  }
};

// ยกเลิกการผูกทะเบียน — กลับไปกรอกเอง (ไม่ล้างข้อมูลที่เติมไว้)
const unlinkRegistryDriver = () => {
  form.driver_id = '';
};

const openForm = (v = null) => {
  editing.value = v;
  if (v) {
    Object.assign(form, {
      name: v.name, type: v.type, capacity: v.capacity,
      license_plate: v.license_plate || '', color: v.color || '', model: v.model || '',
      driver_id: v.driver_id || '',
      driver_name: v.driver_name || '', driver_phone: v.driver_phone || '',
      driver_photo: v.driver_photo || '', interior_video: v.interior_video || '',
      images: v.images || [], cutout_image: v.cutout_image || '', driver_pin: '',
      transport_license_no: v.transport_license_no || '',
      transport_license_expires_at: v.transport_license_expires_at || '',
      insurance_expires_at: v.insurance_expires_at || '',
    });
  } else {
    Object.assign(form, {
      name: '', type: 'van', capacity: 10, license_plate: '', color: '', model: '',
      driver_id: '', driver_name: '', driver_phone: '', driver_photo: '', interior_video: '',
      images: [], cutout_image: '', driver_pin: '',
      transport_license_no: '', transport_license_expires_at: '', insurance_expires_at: '',
    });
  }
  showForm.value = true;
};

const submitForm = async () => {
  submitting.value = true;
  try {
    const { driver_pin, ...data } = form;

    let vehicleId = editing.value?.id;
    if (editing.value) {
      await admin.updateVehicle(editing.value.id, data);
    } else {
      const created = await admin.createVehicle(data);
      vehicleId = created?.data?.id;
    }

    // ตั้ง/เปลี่ยนรหัสส่ง GPS (ถ้ากรอกมา) — เป็น endpoint แยกต่างหาก
    const pin = (driver_pin || '').trim();
    if (pin && vehicleId) {
      if (pin.length < 4 || pin.length > 8) {
        alert('รหัสส่ง GPS ต้องเป็นตัวเลข 4-8 หลัก');
        submitting.value = false;
        return;
      }
      await api.put(`/admin/vehicles/${vehicleId}/driver-pin`, { driver_pin: pin });
    }

    showForm.value = false;
    // รถใหม่ยังไม่อยู่ในรอบไหน จึงไปอยู่แท็บ "ยังไม่เคยใช้" — พาไปที่นั่นจะได้ไม่หายจากหน้าจอ
    if (!editing.value && statusFilter.value === 'active') setStatusFilter('never_used');
    fetchData();
  } catch (e) {
    alert(e.response?.data?.message || 'เกิดข้อผิดพลาด');
  } finally {
    submitting.value = false;
  }
};

const clearDriverPin = async () => {
  if (!editing.value?.id) return;
  // รถที่ผูกทะเบียนคนขับใช้รหัสร่วมกันทุกคัน ต้องบอกก่อนกด ไม่ใช่รู้ทีหลังตอนรถอีกคันส่ง GPS ไม่ได้
  const message = form.driver_id
    ? `ลบรหัสส่ง GPS ของ ${form.driver_name}? รถทุกคันที่เขาขับจะใช้รหัสนี้ไม่ได้อีก`
    : 'ลบรหัสส่ง GPS ของรถคันนี้?';
  if (!confirm(message)) return;
  pinBusy.value = true;
  try {
    await api.delete(`/admin/vehicles/${editing.value.id}/driver-pin`);
    editing.value.has_driver_pin = false;
    form.driver_pin = '';
    fetchData();
  } catch (e) {
    alert(e.response?.data?.message || 'ลบรหัสไม่สำเร็จ');
  } finally {
    pinBusy.value = false;
  }
};

// ─── Driver login QR ───────────────────────────────
// Admin issues a single-use code; the driver scans it instead of typing the PIN.
const showLoginQr = ref(false);
const qrBusy = ref(false);
const qrImage = ref('');
const qrInfo = ref(null);

const openLoginQr = async () => {
  if (!editing.value?.id) return;
  qrBusy.value = true;
  try {
    const res = await api.post(`/admin/vehicles/${editing.value.id}/login-qr`);
    const data = res.data.data;
    qrInfo.value = data;
    qrImage.value = await QRCode.toDataURL(data.code, { width: 320, margin: 1 });
    showLoginQr.value = true;
  } catch (e) {
    alert(e.response?.data?.message || 'สร้าง QR ไม่สำเร็จ');
  } finally {
    qrBusy.value = false;
  }
};

const closeLoginQr = () => {
  showLoginQr.value = false;
  // Don't leave a scannable code sitting in the DOM after closing.
  qrImage.value = '';
  qrInfo.value = null;
};

const triggerUpload = (input) => input?.click();

const handleMediaUpload = async (event, type) => {
  const file = event.target.files?.[0];
  if (!file) return;
  if (type === 'gallery') { handleGalleryUpload(Array.from(event.target.files)); return; }
  const maxSize = type === 'video' ? 50 * 1024 * 1024 : 10 * 1024 * 1024;
  if (file.size > maxSize) { alert(`ไฟล์มีขนาดเกินกำหนด (${type === 'video' ? '50MB' : '10MB'})`); return; }
  uploadState[type] = true;
  try {
    const formData = new FormData();
    formData.append('file', file);
    const res = await api.post('/admin/upload-image', formData);
    if (type === 'driver') form.driver_photo = res.data.data.url;
    else if (type === 'video') form.interior_video = res.data.data.url;
    else if (type === 'cutout') form.cutout_image = res.data.data.url;
  } catch (e) {
    alert('อัปโหลดล้มเหลว');
  } finally {
    uploadState[type] = false;
    if (event.target) event.target.value = '';
  }
};

const handleGalleryUpload = async (files) => {
  const remaining = 10 - form.images.length;
  if (remaining <= 0) { alert('ครบโควตารูปภาพแล้ว (สูงสุด 10 รูป)'); return; }
  const filesToUpload = files.slice(0, remaining);
  uploadState.gallery = true;
  let errorCount = 0;
  try {
    for (const file of filesToUpload) {
      if (file.size > 10 * 1024 * 1024) { errorCount++; continue; }
      const formData = new FormData();
      formData.append('file', file);
      try {
        const res = await api.post('/admin/upload-image', formData);
        form.images.push(res.data.data.url);
      } catch { errorCount++; }
    }
    if (errorCount > 0) alert(`อัปโหลดล้มเหลว ${errorCount} รูป`);
  } finally {
    uploadState.gallery = false;
    if (galleryInput.value) galleryInput.value.value = '';
  }
};

const removeItem = (field, index) => {
  if (field === 'images') form.images.splice(index, 1);
};

const confirmDelete = (v) => { deleting.value = v; showDeleteConfirm.value = true; };

const doDelete = async () => {
  submitting.value = true;
  try {
    await admin.deleteVehicle(deleting.value.id);
    showDeleteConfirm.value = false;
    fetchData();
  } catch (e) {
    alert(e.response?.data?.message || 'เกิดข้อผิดพลาด');
  } finally {
    submitting.value = false;
  }
};

const openPickupManager = async (v) => {
  pickupVehicle.value = v;
  pickupPoints.value = v.pickup_points || [];
  resetPickupForm();
  showPickupManager.value = true;
};

const closePickupManager = () => {
  showPickupManager.value = false;
  pickupVehicle.value = null;
  pickupPoints.value = [];
  resetPickupForm();
  fetchData();
};

const resetPickupForm = () => {
  editingPickup.value = null;
  Object.assign(pickupForm, { region: '', region_label: '', pickup_location: '', notes: '', map_url: '', image_url: '' });
};

const onRegionChange = () => {
  if (pickupForm.region && REGION_LABELS[pickupForm.region]) {
    pickupForm.region_label = REGION_LABELS[pickupForm.region];
  }
};

const openPickupForm = (pt) => {
  editingPickup.value = pt;
  Object.assign(pickupForm, {
    region: pt.region, region_label: pt.region_label,
    pickup_location: pt.pickup_location, notes: pt.notes || '', map_url: pt.map_url || '',
    image_url: pt.image_url || '',
  });
};

const cancelPickupEdit = () => resetPickupForm();

const submitPickupForm = async () => {
  if (!pickupForm.region || !pickupForm.region_label || !pickupForm.pickup_location) {
    alert('กรุณากรอกภูมิภาคและชื่อจุดรับให้ครบ');
    return;
  }
  pickupSubmitting.value = true;
  try {
    const data = { ...pickupForm };
    if (editingPickup.value) {
      await admin.updateVehiclePickupPoint(pickupVehicle.value.id, editingPickup.value.id, data);
    } else {
      await admin.createVehiclePickupPoint(pickupVehicle.value.id, data);
    }
    const res = await admin.fetchVehiclePickupPoints(pickupVehicle.value.id);
    pickupPoints.value = res.data;
    resetPickupForm();
  } catch (e) {
    alert(e.response?.data?.message || 'เกิดข้อผิดพลาด');
  } finally {
    pickupSubmitting.value = false;
  }
};

const confirmDeletePickup = (pt) => { deletingPickup.value = pt; showDeletePickupConfirm.value = true; };

const doDeletePickup = async () => {
  pickupSubmitting.value = true;
  try {
    await admin.deleteVehiclePickupPoint(pickupVehicle.value.id, deletingPickup.value.id);
    const res = await admin.fetchVehiclePickupPoints(pickupVehicle.value.id);
    pickupPoints.value = res.data;
    showDeletePickupConfirm.value = false;
  } catch (e) {
    alert(e.response?.data?.message || 'เกิดข้อผิดพลาด');
  } finally {
    pickupSubmitting.value = false;
  }
};

const openLayoutEditor = (v) => {
  layoutVehicle.value = v;
  layoutForm.value = v.seat_layout?.seats
    ? JSON.parse(JSON.stringify(v.seat_layout))
    : { rows: 4, columns: ['A','B','C','','D','E'], seats: [] };
  showLayoutEditor.value = true;
};

const saveLayout = async () => {
  submittingLayout.value = true;
  try {
    await admin.updateVehicle(layoutVehicle.value.id, {
      name: layoutVehicle.value.name,
      type: layoutVehicle.value.type,
      capacity: layoutVehicle.value.capacity,
      seat_layout: layoutForm.value,
      license_plate: layoutVehicle.value.license_plate,
      color: layoutVehicle.value.color,
      driver_name: layoutVehicle.value.driver_name,
      driver_phone: layoutVehicle.value.driver_phone,
    });
    showLayoutEditor.value = false;
    fetchData();
    alert('บันทึกผังที่นั่งสำเร็จ');
  } catch (e) {
    alert(e.response?.data?.message || 'เกิดข้อผิดพลาดในการบันทึกผังที่นั่ง');
  } finally {
    submittingLayout.value = false;
  }
};

onMounted(() => fetchData());
</script>

<style scoped>
/* บรรทัดนำเข้าไฟล์กลางต้องอยู่บนสุดของ style block เสมอ — ถ้ามีกฎ CSS อื่นนำหน้า
   ตัว build จะทิ้งการนำเข้าไปเงียบ ๆ แล้วสไตล์กลางของหน้าแอดมิน (ปุ่ม ตาราง โมดัล)
   จะหายไปทั้งหน้า หน้าจะยังโหลดขึ้นแต่กดปุ่มอะไรไม่ได้ */
@import url('./admin-shared.css');

.registry-warn,
.licence-warn {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  margin-top: 4px;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
  width: fit-content;
}

.registry-warn { background: #f1f5f9; color: #64748b; }
.registry-warn .material-symbols-rounded,
.licence-warn .material-symbols-rounded { font-size: 13px; }
.licence-warn.is-expiring { background: #fef3c7; color: #b45309; }
.licence-warn.is-expired { background: #fee2e2; color: #b91c1c; }

.driver-row-empty .driver-none {
  font-size: 13px;
  font-weight: 700;
  color: #9ca3af;
}

.driver-assign {
  margin-top: 2px;
  padding: 0;
  border: none;
  background: none;
  font-size: 12px;
  font-weight: 700;
  color: var(--color-accent, #2d7a4f);
  cursor: pointer;
  width: fit-content;
}

.driver-assign:hover { text-decoration: underline; }

.gps-pin-inherited {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  margin: 0 0 8px;
  padding: 10px 12px;
  border-radius: 8px;
  background: #ecfdf5;
  color: #065f46;
  font-size: 12px;
  font-weight: 600;
  line-height: 1.6;
}

.gps-pin-inherited .material-symbols-rounded { font-size: 16px; margin-top: 1px; }
.gps-pin-hint.is-shared {
  display: flex;
  align-items: flex-start;
  gap: 6px;
  color: #b45309;
}

.gps-pin-hint.is-shared .material-symbols-rounded { font-size: 15px; margin-top: 1px; }
.driver-card {
  display: flex;
  gap: 14px;
  align-items: flex-start;
  margin-top: 10px;
  padding: 12px 14px;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  background: #fafafa;
}

.driver-card-photo {
  width: 56px;
  height: 56px;
  flex: none;
  border-radius: 10px;
  overflow: hidden;
  background: #e5e7eb;
  display: grid;
  place-items: center;
  color: #9ca3af;
}

.driver-card-photo img { width: 100%; height: 100%; object-fit: cover; }

.driver-card-facts {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 4px 12px;
  margin: 0;
  font-size: 12px;
  min-width: 0;
}

.driver-card-facts dt { color: #9ca3af; font-weight: 600; white-space: nowrap; }
.driver-card-facts dd { margin: 0; color: #374151; }
.driver-card-facts .text-warn { color: #b45309; font-weight: 700; }

.licence-chip {
  display: inline-block;
  margin-left: 6px;
  padding: 1px 8px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 700;
}

.licence-chip.is-expiring { background: #fef3c7; color: #b45309; }
.licence-chip.is-expired { background: #fee2e2; color: #b91c1c; }
.field-hint {
  display: block;
  margin-top: 4px;
  font-size: 11px;
  color: #9ca3af;
  line-height: 1.5;
}

/* ─── Stats ───────────────────────────────────────── */
.vehicle-stats {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 14px;
  margin-bottom: 22px;
}
@media (max-width: 768px) { .vehicle-stats { grid-template-columns: repeat(2, 1fr); } }

.stat-card {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 18px 20px;
  background: var(--color-white);
  border-radius: 14px;
  border: 1px solid var(--color-sand-dark);
  transition: transform 0.2s, box-shadow 0.2s;
}
.stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(0,0,0,0.06); }

.stat-icon {
  width: 44px; height: 44px;
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.stat-icon .material-symbols-rounded { font-size: 22px; }
.stat-all  { background: linear-gradient(135deg, #f0f9ff, #e0f2fe); color: #0369a1; }
.stat-van  { background: linear-gradient(135deg, #fef9ee, #fef3c7); color: #b45309; }
.stat-boat { background: linear-gradient(135deg, #eff6ff, #dbeafe); color: #1d4ed8; }
.stat-bus  { background: linear-gradient(135deg, #f5f3ff, #ede9fe); color: #6d28d9; }
.stat-schedule { background: linear-gradient(135deg, #f0fdf4, #dcfce7); color: #15803d; }

.stat-info { display: flex; flex-direction: column; }
.stat-value { font-size: 26px; font-weight: 800; color: #111827; line-height: 1; }
.stat-label { font-size: 12px; color: #6b7280; margin-top: 2px; }

/* ─── Filters & Type Tabs ─────────────────────────── */
.filters-bar { display: flex; align-items: center; gap: 14px; margin-bottom: 20px; flex-wrap: wrap; }

.type-tabs { display: flex; gap: 6px; }

.type-tab {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 7px 14px;
  border: 1px solid var(--color-sand-dark);
  border-radius: 8px;
  background: var(--color-white);
  font-size: 13px;
  font-weight: 500;
  color: var(--color-text-mid);
  cursor: pointer;
  transition: all 0.15s;
  font-family: 'DB Heavent', 'Anuphan', sans-serif;
}
.type-tab .material-symbols-rounded { font-size: 16px; }
.type-tab:hover { border-color: var(--color-accent); color: var(--color-accent); }
.type-tab.active { background: var(--color-accent); color: white; border-color: var(--color-accent); }

.tab-count {
  background: rgba(255,255,255,0.25);
  border-radius: 10px;
  padding: 1px 7px;
  font-size: 11px;
  font-weight: 700;
  min-width: 20px;
  text-align: center;
}
.type-tab:not(.active) .tab-count { background: var(--color-sand); color: var(--color-text-mid); }

/* ─── View toggle (vehicle / trip) ────────────────── */
.view-toggle {
  display: inline-flex;
  margin-left: auto;
  background: var(--color-sand);
  border: 1px solid var(--color-sand-dark);
  border-radius: 10px;
  padding: 3px;
  gap: 2px;
}
.view-toggle-btn {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 6px 14px;
  border: none; background: transparent;
  font-size: 13px; font-weight: 600;
  color: var(--color-text-mid);
  border-radius: 8px; cursor: pointer;
  transition: all 0.15s;
  font-family: 'DB Heavent', 'Anuphan', sans-serif;
}
.view-toggle-btn .material-symbols-rounded { font-size: 17px; }
.view-toggle-btn:hover { color: var(--color-accent); }
.view-toggle-btn.active {
  background: var(--color-white);
  color: var(--color-accent);
  box-shadow: 0 1px 4px rgba(0,0,0,0.08);
}

/* ─── Trip View ───────────────────────────────────── */
.trip-view { display: flex; flex-direction: column; gap: 18px; }

.trip-section {
  background: var(--color-white);
  border: 1px solid var(--color-sand-dark);
  border-radius: 16px;
  overflow: hidden;
  box-shadow: 0 2px 8px rgba(0,0,0,0.03);
}
.trip-section-header {
  display: flex; align-items: center; justify-content: space-between;
  gap: 12px; flex-wrap: wrap;
  padding: 14px 18px;
  background: linear-gradient(135deg, #f0fdf4, #f7fdf9);
  border-bottom: 1px solid var(--color-sand-dark);
}
.trip-title-block { display: flex; align-items: center; gap: 10px; min-width: 0; }
.trip-title-block .material-symbols-rounded { font-size: 22px; color: var(--color-accent); flex-shrink: 0; }
.trip-title-block h3 {
  margin: 0; font-size: 16px; font-weight: 800; color: var(--color-text-dark);
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.trip-summary { display: flex; gap: 8px; flex-shrink: 0; }
.trip-summary-chip {
  display: inline-flex; align-items: center; gap: 4px;
  font-size: 12px; font-weight: 600; color: var(--color-text-mid);
  background: rgba(255,255,255,0.7);
  border: 1px solid var(--color-sand-dark);
  padding: 3px 10px; border-radius: 999px;
}
.trip-summary-chip .material-symbols-rounded { font-size: 14px; color: var(--color-accent); }

.trip-departure-list { display: flex; flex-direction: column; }
.trip-departure-row {
  display: flex; align-items: center; gap: 14px;
  padding: 12px 18px;
  border-bottom: 1px solid var(--color-sand);
  transition: background 0.15s;
  flex-wrap: wrap;
}
.trip-departure-row:last-child { border-bottom: none; }
.trip-departure-row:hover { background: #f7fdf9; }

.td-vehicle { display: flex; align-items: center; gap: 10px; flex: 1; min-width: 200px; }
.td-vehicle-icon {
  width: 40px; height: 40px; border-radius: 10px;
  display: flex; align-items: center; justify-content: center; flex-shrink: 0;
}
.td-vehicle-icon .material-symbols-rounded { font-size: 21px; }
.vtype-bg-van.td-vehicle-icon  { background: #fef3c7; color: #b45309; }
.vtype-bg-boat.td-vehicle-icon { background: #dbeafe; color: #1d4ed8; }
.vtype-bg-bus.td-vehicle-icon  { background: #ede9fe; color: #6d28d9; }
.td-icon-empty { background: var(--color-sand); color: var(--color-text-muted); }
.td-vehicle-info { min-width: 0; }
.td-vehicle-name { display: block; font-size: 14px; font-weight: 700; color: var(--color-text-dark); }
.td-vehicle-name.muted { color: var(--color-text-muted); font-weight: 600; }
.td-vehicle-meta { display: flex; align-items: center; gap: 6px; margin-top: 3px; flex-wrap: wrap; }
.td-driver {
  display: inline-flex; align-items: center; gap: 2px;
  font-size: 12px; color: var(--color-text-mid);
}
.td-driver .material-symbols-rounded { font-size: 13px; }

.td-status { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
.td-actions { display: flex; gap: 4px; flex-shrink: 0; }

@media (max-width: 600px) {
  .filters-bar { align-items: stretch; gap: 10px; }
  /* แท็บประเภทรถยาวเกินจอ — เลื่อนนิ้วในแถวเอา ไม่ดันทั้งหน้าให้กว้าง */
  .type-tabs { max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; scrollbar-width: none; }
  .type-tabs::-webkit-scrollbar { display: none; }
  .type-tab { flex-shrink: 0; white-space: nowrap; }
  .view-toggle { margin-left: 0; align-self: flex-start; }
  .vehicle-stats { gap: 8px; }
  .vehicle-stats .stat-card { padding: 12px; gap: 10px; }
  .trip-departure-row { gap: 10px; }
  .td-status { width: 100%; }
}

/* ─── Type Section Headers ────────────────────────── */
.type-section { margin-bottom: 28px; }

.type-section-header {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 14px;
  font-size: 16px;
  font-weight: 700;
  color: var(--color-text-dark);
}
.type-section-header .material-symbols-rounded { font-size: 20px; color: var(--color-accent); }
.section-count {
  margin-left: 4px;
  font-size: 13px;
  font-weight: 500;
  color: var(--color-text-muted);
  background: var(--color-sand);
  padding: 2px 10px;
  border-radius: 10px;
}

/* ─── Vehicles Grid ───────────────────────────────── */
.vehicles-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(360px, 100%), 1fr));
  gap: 16px;
}

/* ─── Vehicle Card ────────────────────────────────── */
.vehicle-card {
  background: var(--color-white);
  border-radius: 16px;
  border: 1px solid var(--color-sand-dark);
  overflow: hidden;
  transition: box-shadow 0.2s, transform 0.2s;
  box-shadow: 0 2px 8px rgba(0,0,0,0.03);
}
.vehicle-card:hover { box-shadow: 0 8px 24px rgba(0,0,0,0.07); transform: translateY(-2px); }

/* Card top strip */
.vc-top {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px 16px;
  border-bottom: 1px solid var(--color-sand-dark);
}
.vtype-bg-van  { background: linear-gradient(135deg, #fffbeb, #fef9ee); }
.vtype-bg-boat { background: linear-gradient(135deg, #eff6ff, #f0f9ff); }
.vtype-bg-bus  { background: linear-gradient(135deg, #faf5ff, #f5f3ff); }

.vc-type-icon {
  width: 44px; height: 44px;
  border-radius: 12px;
  display: flex; align-items: center; justify-content: center;
  flex-shrink: 0;
}
.vtype-bg-van  .vc-type-icon { background: #fef3c7; color: #b45309; }
.vtype-bg-boat .vc-type-icon { background: #dbeafe; color: #1d4ed8; }
.vtype-bg-bus  .vc-type-icon { background: #ede9fe; color: #6d28d9; }

/* ป้ายประเภทบนการ์ด — สีเดียวกับหัวการ์ดของประเภทนั้น */
.vtype-tag-van  { background: #F5F5F5; color: #15803d; }
.vtype-tag-boat { background: #dbeafe; color: #1d4ed8; }
.vtype-tag-bus  { background: #ede9fe; color: #6d28d9; }
.vc-type-icon .material-symbols-rounded { font-size: 24px; }

.vc-header-info { flex: 1; min-width: 0; }
.vc-header-info h3 {
  margin: 0 0 5px;
  font-size: 15px;
  font-weight: 700;
  color: var(--color-text-dark);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.vc-badges { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; }

.capacity-chip {
  display: inline-flex; align-items: center; gap: 3px;
  font-size: 12px; color: var(--color-text-mid); font-weight: 500;
}
.capacity-chip .material-symbols-rounded { font-size: 14px; }

.plate-chip {
  font-size: 11px; font-weight: 700;
  background: rgba(255,255,255,0.7); color: var(--color-text-mid);
  padding: 2px 8px; border-radius: 6px;
  border: 1px solid var(--color-sand-dark);
  letter-spacing: 0.3px;
}

.vc-actions { display: flex; gap: 4px; flex-shrink: 0; }

/* Card body */
.vc-body { padding: 14px 16px; }

/* Driver row */
.driver-row {
  display: flex; align-items: center; gap: 10px;
  padding: 10px 12px;
  background: var(--color-sand);
  border-radius: 10px;
  margin-bottom: 14px;
}
.driver-avatar {
  width: 32px; height: 32px;
  border-radius: 50%; overflow: hidden;
  border: 2px solid white;
  box-shadow: 0 1px 4px rgba(0,0,0,0.1);
  flex-shrink: 0;
}
.driver-avatar img { width: 100%; height: 100%; object-fit: cover; }
.driver-placeholder {
  width: 32px; height: 32px; border-radius: 50%;
  background: white; display: flex; align-items: center; justify-content: center;
  color: var(--color-text-mid); flex-shrink: 0;
}
.driver-placeholder .material-symbols-rounded { font-size: 18px; }
.driver-info { flex: 1; min-width: 0; }
.driver-name { display: block; font-size: 13px; font-weight: 600; color: var(--color-text-dark); }
.driver-phone {
  display: flex; align-items: center; gap: 3px;
  font-size: 12px; color: var(--color-ocean); margin-top: 2px;
}
.driver-phone .material-symbols-rounded { font-size: 13px; }
.gps-pin-badge {
  display: inline-flex; align-items: center; gap: 3px;
  font-size: 11px; font-weight: 600; margin-top: 4px;
  padding: 2px 8px; border-radius: 999px;
}
.gps-pin-badge .material-symbols-rounded { font-size: 13px; }
.gps-pin-badge.on { background: #dcfce7; color: #15803d; }
.gps-pin-badge.off { background: #f1f5f9; color: #94a3b8; }
/* ── GPS PIN box in form ── */
.gps-pin-box { background: #f0fdfa; border: 1px solid #99f6e4; border-radius: 12px; padding: 12px 14px; }
.gps-pin-box > label { display: flex; align-items: center; gap: 5px; }
.gps-pin-box > label .material-symbols-rounded { font-size: 16px; color: #0d9488; }
.gps-pin-status {
  display: flex; align-items: center; gap: 8px;
  margin-bottom: 8px;
}
.gps-pin-status .pin-set { margin-right: auto; }
.gps-pin-status .pin-set {
  display: inline-flex; align-items: center; gap: 4px;
  color: #15803d; font-size: 13px; font-weight: 600;
}
.gps-pin-status .pin-set .material-symbols-rounded { font-size: 16px; }
.btn-clear-pin {
  border: 1px solid #fca5a5; background: #fef2f2; color: #dc2626;
  border-radius: 8px; padding: 4px 10px; font-size: 12px; cursor: pointer;
}
.btn-clear-pin:disabled { opacity: 0.6; cursor: default; }
.btn-login-qr {
  display: inline-flex; align-items: center; gap: 4px;
  border: 1px solid #99f6e4; background: #f0fdfa; color: #0d9488;
  border-radius: 8px; padding: 4px 10px; font-size: 12px; font-weight: 600;
  cursor: pointer; white-space: nowrap;
}
.btn-login-qr:disabled { opacity: 0.6; cursor: default; }
.btn-login-qr .material-symbols-rounded { font-size: 16px; }

.login-qr-body { text-align: center; }
.qr-image {
  width: 240px; height: 240px; display: block; margin: 0 auto 12px;
  border: 1px solid var(--color-border, #e5e7eb); border-radius: 12px;
}
.qr-driver { font-weight: 700; font-size: 14px; margin-bottom: 4px; }
.qr-countdown {
  display: inline-flex; align-items: center; gap: 4px;
  font-size: 13px; color: #0d9488; font-weight: 600; margin-bottom: 8px;
}
.qr-countdown .material-symbols-rounded { font-size: 16px; }
.qr-hint { font-size: 11.5px; color: #64748b; line-height: 1.5; }
.qr-regen { margin-top: 14px; }
.gps-pin-hint { font-size: 11.5px; color: #64748b; margin-top: 6px; line-height: 1.5; }
.gps-pin-hint a { color: #0d9488; font-weight: 600; text-decoration: none; }
.color-dot {
  width: 18px; height: 18px; border-radius: 50%;
  flex-shrink: 0; box-shadow: 0 1px 3px rgba(0,0,0,0.15);
}

/* Schedule section */
.schedule-section { margin-bottom: 12px; }

.schedule-section-title {
  display: flex; align-items: center; gap: 6px;
  font-size: 11px; font-weight: 700; color: var(--color-text-mid);
  text-transform: uppercase; letter-spacing: 0.5px;
  margin-bottom: 8px;
}
.schedule-section-title .material-symbols-rounded { font-size: 15px; color: var(--color-accent); }

.schedule-count-badge {
  margin-left: auto;
  background: var(--color-accent); color: white;
  font-size: 11px; font-weight: 700;
  padding: 1px 8px; border-radius: 10px;
  text-transform: none; letter-spacing: 0;
}

.schedule-list { display: flex; flex-direction: column; gap: 6px; }

.schedule-item {
  display: flex; align-items: center; gap: 10px;
  padding: 8px 10px;
  background: var(--color-sand);
  border-radius: 8px;
  border: 1px solid var(--color-sand-dark);
  transition: background 0.15s;
}
.schedule-item:hover { background: #f0fdf4; border-color: #bbf7d0; }

.s-date-box {
  display: flex; flex-direction: column; align-items: center;
  width: 34px; flex-shrink: 0;
}
.s-month { font-size: 10px; font-weight: 700; color: var(--color-accent); text-transform: uppercase; }
.s-day { font-size: 18px; font-weight: 800; color: var(--color-text-dark); line-height: 1.1; }

.s-detail { flex: 1; min-width: 0; }
.s-trip-name {
  display: block; font-size: 13px; font-weight: 600; color: var(--color-text-dark);
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.s-meta { display: flex; align-items: center; gap: 6px; margin-top: 3px; }

.s-seats {
  display: inline-flex; align-items: center; gap: 3px;
  font-size: 11px; font-weight: 600; padding: 1px 6px; border-radius: 6px;
}
.s-seats .material-symbols-rounded { font-size: 12px; }
.seats-ok     { background: #dcfce7; color: #15803d; }
.seats-almost { background: #fef3c7; color: #b45309; }
.seats-full   { background: #fee2e2; color: #dc2626; }

.s-status-badge {
  font-size: 10px; font-weight: 700;
  padding: 1px 7px; border-radius: 6px;
  letter-spacing: 0.3px;
}
.s-status-open      { background: #dcfce7; color: #15803d; }
.s-status-full      { background: #fee2e2; color: #dc2626; }
.s-status-closed    { background: #f3f4f6; color: #6b7280; }
.s-status-cancelled { background: #fef2f2; color: #991b1b; }
.s-status-completed { background: #f3f4f6; color: #6b7280; }

.schedule-more {
  display: flex; align-items: center; gap: 4px;
  font-size: 12px; color: var(--color-text-muted);
  padding: 4px 10px; font-style: italic;
}
.schedule-more .material-symbols-rounded { font-size: 16px; }

.no-schedule {
  display: flex; align-items: center; gap: 6px;
  font-size: 12px; color: var(--color-text-muted);
  padding: 10px; background: var(--color-sand);
  border-radius: 8px; border: 1px dashed var(--color-sand-dark);
  margin-bottom: 12px;
}
.no-schedule .material-symbols-rounded { font-size: 16px; }

/* ─── รถที่เลิกใช้แล้ว ─────────────────────────────── */
.retired-note {
  display: flex; align-items: flex-start; gap: 8px;
  padding: 10px; background: var(--color-sand);
  border-radius: 8px; border: 1px dashed var(--color-sand-dark);
  margin-bottom: 12px;
}
.retired-note .material-symbols-rounded { font-size: 16px; color: var(--color-text-muted); }
.retired-text { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.retired-title { font-size: 12px; font-weight: 700; color: var(--color-text-mid); }
.retired-meta { font-size: 11px; color: var(--color-text-muted); }

.vc-retired { opacity: 0.78; }
.vc-retired:hover { opacity: 1; }
.vc-retired .vc-top { filter: grayscale(0.6); }

.type-tab.tab-retired {
  background: var(--color-text-mid);
  border-color: var(--color-text-mid);
}

.delete-impact {
  margin: 10px 0 0; padding-left: 18px;
  font-size: 12px; line-height: 1.7; color: var(--color-text-mid);
}

/* ─── เคลียร์ข้อมูล (เลือกหลายคัน) ───────────────────── */
.btn-clear {
  display: inline-flex; align-items: center; gap: 6px;
  padding: 7px 14px; border-radius: 8px;
  border: 1px solid #fecaca; background: #fef2f2; color: #b91c1c;
  font-size: 13px; font-weight: 600; cursor: pointer;
  font-family: 'DB Heavent', 'Anuphan', sans-serif;
}
.btn-clear .material-symbols-rounded { font-size: 16px; }
.btn-clear:hover:not(:disabled) { background: #fee2e2; }
.btn-clear:disabled { opacity: 0.5; cursor: not-allowed; }
.btn-clear--ghost { background: var(--color-white); border-color: var(--color-sand-dark); color: var(--color-text-mid); }
.btn-clear--ghost:hover:not(:disabled) { background: var(--color-sand); }
.clear-actions { display: flex; gap: 6px; flex-wrap: wrap; }

.select-bar {
  position: sticky; top: 8px; z-index: 5;
  display: flex; align-items: center; gap: 12px; flex-wrap: wrap;
  padding: 10px 14px; margin-bottom: 18px;
  background: var(--color-white);
  border: 1px solid var(--color-accent); border-radius: 12px;
}
.select-count { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 700; color: var(--color-text-dark); }
.select-count .material-symbols-rounded { font-size: 18px; color: var(--color-accent); }
.select-link {
  background: none; border: none; padding: 0; cursor: pointer;
  font-size: 13px; font-weight: 600; color: var(--color-accent);
  font-family: inherit;
}
.select-hint { font-size: 12px; color: var(--color-text-muted); }
.select-actions { display: flex; gap: 8px; margin-left: auto; }
.select-actions .btn-danger { display: inline-flex; align-items: center; gap: 4px; }
.select-actions .btn-danger .material-symbols-rounded { font-size: 16px; }

.vc-check { margin-left: auto; flex-shrink: 0; display: flex; }
.vc-check .material-symbols-rounded { font-size: 24px; color: var(--color-text-muted); }
.vehicle-card.vc-selectable { cursor: pointer; }
.vehicle-card.vc-selectable:hover { transform: none; }
.vehicle-card.vc-locked { opacity: 0.5; cursor: not-allowed; }
.vehicle-card.vc-locked:hover { transform: none; box-shadow: none; }
.vehicle-card.vc-selected { border-color: var(--color-accent); opacity: 1; }
.vehicle-card.vc-selected .vc-top { filter: none; }
.vehicle-card.vc-selected .vc-check .material-symbols-rounded { color: var(--color-accent); }

.bulk-names {
  margin: 8px 0 0; padding-left: 18px;
  font-size: 13px; line-height: 1.7; color: var(--color-text-dark);
}
.bulk-names .muted { color: var(--color-text-muted); }

@media (max-width: 600px) {
  .select-actions { width: 100%; margin-left: 0; }
  .select-actions button { flex: 1; justify-content: center; }
}

/* Footer chips */
.vc-footer {
  display: flex; gap: 8px;
  margin-top: 10px; padding-top: 10px;
  border-top: 1px solid var(--color-sand-dark);
  flex-wrap: wrap;
}
.footer-chip {
  display: inline-flex; align-items: center; gap: 4px;
  font-size: 12px; color: var(--color-text-mid);
  background: var(--color-sand); border: 1px solid var(--color-sand-dark);
  padding: 3px 10px; border-radius: 8px;
  cursor: pointer; transition: all 0.15s; font-weight: 500;
  font-family: 'DB Heavent', 'Anuphan', sans-serif;
}
.footer-chip:hover { border-color: var(--color-accent); color: var(--color-accent); background: #f0fdf4; }
.footer-chip .material-symbols-rounded { font-size: 14px; }

/* ─── Action Buttons ─────────────────────────────── */
.btn-icon {
  width: 32px; height: 32px;
  border-radius: 8px; transition: all 0.15s;
  display: flex; align-items: center; justify-content: center;
}
.btn-icon .material-symbols-rounded { font-size: 15px; }

.btn-pickup { background: #f3e8ff; color: #7e22ce; border: none; }
.btn-pickup:hover { background: #e9d5ff; }
.btn-layout { background: #fce7f3; color: #be185d; border: none; }
.btn-layout:hover { background: #fbcfe8; }

/* ─── Empty state ─────────────────────────────────── */
.empty-state-card {
  text-align: center; padding: 80px 20px;
  color: var(--color-text-muted);
  background: var(--color-white);
  border-radius: 16px; border: 1px dashed var(--color-sand-dark);
}
.empty-state-card .material-symbols-rounded { font-size: 48px; }
.empty-state-card p { margin-top: 12px; font-size: 15px; }

/* ─── Modals ──────────────────────────────────────── */
.modal-lg { max-width: 620px; }
.modal-xl { max-width: 760px; }

.form-section-title {
  font-size: 14px; font-weight: 700; color: var(--color-text-dark);
  margin: 20px 0 12px;
  display: flex; align-items: center; gap: 8px;
}
.form-section-title .material-symbols-rounded { font-size: 16px; color: var(--color-accent); }

/* ─── Pickup Manager ─────────────────────────────── */
.pickup-manager-list { margin-bottom: 20px; }
.pickup-region-group { margin-bottom: 20px; }
.pickup-region-header { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; }
.region-chip-lg {
  display: inline-block; background: #f3e8ff; color: #7e22ce;
  font-size: 13px; font-weight: 700; padding: 4px 14px; border-radius: 16px;
}
.region-code { font-size: 12px; color: var(--color-text-mid); }
.pickup-manager-items { display: flex; flex-direction: column; gap: 8px; }
.pickup-manager-item {
  display: flex; align-items: center; justify-content: space-between;
  background: var(--color-white); border: 1px solid var(--color-sand-dark);
  border-radius: 10px; padding: 12px 14px;
}
.pickup-item-thumb { width: 46px; height: 46px; border-radius: 8px; object-fit: cover; flex-shrink: 0; border: 1px solid var(--color-sand-dark); margin-right: 10px; }
.pickup-manager-item-info { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; flex: 1; }
.pickup-image-field { display: flex; align-items: center; gap: 12px; }
.pickup-image-preview { position: relative; width: 64px; height: 64px; flex-shrink: 0; }
.pickup-image-preview img { width: 64px; height: 64px; border-radius: 8px; object-fit: cover; border: 1px solid var(--color-sand-dark); }
.pickup-image-remove { position: absolute; top: -6px; right: -6px; width: 22px; height: 22px; border-radius: 50%; border: none; background: #dc2626; color: #fff; display: flex; align-items: center; justify-content: center; cursor: pointer; padding: 0; }
.pickup-image-remove .material-symbols-rounded { font-size: 15px; }
.pickup-image-upload { display: inline-flex; align-items: center; gap: 6px; padding: 9px 16px; border-radius: 8px; border: 1px dashed var(--color-accent, #2563eb); color: var(--color-accent, #2563eb); font-size: 13px; font-weight: 600; cursor: pointer; background: rgba(37, 99, 235, 0.04); }
.pickup-image-upload .material-symbols-rounded { font-size: 18px; }
.pickup-loc-name { display: flex; align-items: center; gap: 4px; font-size: 14px; color: var(--color-text-dark); font-weight: 600; }
.pickup-loc-name .material-symbols-rounded { font-size: 14px; }
.pickup-notes-text { display: flex; align-items: center; gap: 4px; font-size: 13px; color: var(--color-text-muted); }
.pickup-notes-text .material-symbols-rounded { font-size: 14px; }
.map-link { display: flex; align-items: center; gap: 4px; font-size: 13px; color: var(--color-ocean); text-decoration: none; }
.map-link:hover { text-decoration: underline; }
.map-link .material-symbols-rounded { font-size: 14px; }
.pickup-manager-item-actions { display: flex; gap: 6px; }
.btn-sm { padding: 6px 12px !important; font-size: 13px !important; height: auto !important; border-radius: 8px; width: auto !important; }
.pickup-empty { text-align: center; padding: 40px; color: var(--color-text-muted); }
.pickup-empty .material-symbols-rounded { font-size: 40px; }
.pickup-empty p { margin-top: 12px; font-size: 15px; }
.pickup-add-section { border-top: 1px solid var(--color-sand-dark); padding-top: 20px; }
.pickup-form-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 16px; }

/* ─── Select with icon ───────────────────────────── */
.select-with-icon { position: relative; display: flex; align-items: center; }
.select-with-icon .material-symbols-rounded { position: absolute; left: 12px; color: var(--color-text-muted); pointer-events: none; font-size: 20px; }
.select-with-icon .form-input { padding-left: 40px; }

/* ─── Driver registry picker ─────────────────────── */
.registry-hint { display: flex; align-items: center; gap: 5px; margin-top: 6px; font-size: 12px; color: var(--color-text-muted); }
.registry-hint .material-symbols-rounded { font-size: 15px; }
.registry-hint a, .registry-hint :deep(a) { color: var(--color-primary, #0f766e); font-weight: 700; }
.driver-linked-badge { display: flex; align-items: center; gap: 8px; padding: 10px 14px; background: #ecfdf5; color: #065f46; border-radius: 10px; font-size: 14px; }
.driver-linked-badge .material-symbols-rounded { font-size: 18px; }
.driver-linked-badge .unlink-btn { margin-left: auto; display: inline-flex; align-items: center; gap: 4px; border: none; background: transparent; color: #b91c1c; font-weight: 700; cursor: pointer; font-size: 13px; }
.driver-linked-badge .unlink-btn .material-symbols-rounded { font-size: 16px; }

/* ─── Media Upload ───────────────────────────────── */
.media-upload-row { display: flex; gap: 12px; margin-top: 8px; }
.media-preview-sm { position: relative; width: 120px; height: 120px; border-radius: 12px; overflow: hidden; border: 1px solid var(--color-sand-dark); }
.media-preview-sm img { width: 100%; height: 100%; object-fit: cover; }
/* พื้นเข้มเท่าการ์ดหน้าจอล็อก — เห็นทันทีว่ารูปตัดพื้นหลังออกแล้วหรือยังเป็นกรอบขาว */
.cutout-preview { width: 200px; background: #0b1220; }
.cutout-preview img { object-fit: contain; padding: 8px; }
.video-preview { position: relative; width: 100%; max-width: 320px; border-radius: 12px; overflow: hidden; border: 1px solid var(--color-sand-dark); }
.video-preview video { width: 100%; display: block; }
.upload-placeholder {
  width: 140px; height: 120px;
  border: 2px dashed var(--color-sand-dark); border-radius: 12px;
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  cursor: pointer; color: var(--color-text-mid); font-size: 13px;
  transition: all 0.2s; background: var(--color-white);
}
.upload-placeholder:hover { border-color: var(--color-ocean); color: var(--color-ocean); background: #eff6ff; }
.upload-placeholder .material-symbols-rounded { font-size: 28px; margin-bottom: 6px; }
.gallery-grid-editor { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(110px, 100%), 1fr)); gap: 12px; margin-top: 8px; }
.gallery-item-preview { position: relative; height: 110px; border-radius: 10px; overflow: hidden; border: 1px solid var(--color-sand-dark); }
.gallery-item-preview img { width: 100%; height: 100%; object-fit: cover; }
.gallery-add-btn {
  height: 110px; border: 2px dashed var(--color-sand-dark); border-radius: 10px;
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  cursor: pointer; color: var(--color-text-mid); font-size: 12px; background: var(--color-white);
}
.gallery-add-btn:hover { border-color: var(--color-ocean); color: var(--color-ocean); background: #eff6ff; }
.gallery-add-btn .material-symbols-rounded { font-size: 24px; margin-bottom: 4px; }
.remove-btn {
  position: absolute; top: 6px; right: 6px;
  width: 22px; height: 22px;
  border-radius: 50%; background: rgba(255,255,255,0.95); color: #ef4444;
  border: 1px solid #fee2e2; display: flex; align-items: center; justify-content: center;
  cursor: pointer; box-shadow: 0 1px 4px rgba(0,0,0,0.1); transition: transform 0.15s;
}
.remove-btn:hover { transform: scale(1.1); }
.remove-btn .material-symbols-rounded { font-size: 12px; }

.media-library-btn {
  margin-top: 10px;
  display: inline-flex; align-items: center; gap: 6px;
  padding: 7px 14px; border-radius: 9px;
  background: #fff; border: 1px solid var(--color-sand-dark);
  color: var(--color-text-mid); font-weight: 700; font-size: 13px;
  cursor: pointer; transition: all 0.15s;
}
.media-library-btn:hover { border-color: var(--color-ocean); color: var(--color-ocean); background: #eff6ff; }
.media-library-btn .material-symbols-rounded { font-size: 18px; }
</style>
