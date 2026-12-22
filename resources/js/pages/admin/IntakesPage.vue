<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title">
          <span class="material-symbols-rounded heading-icon">contact_mail</span>
          ข้อมูลลูกค้าจากลิงก์
        </h1>
        <p class="page-subtitle">
          ลูกค้าที่ทักมาทางไลน์/เฟส/ไอจี กรอกข้อมูลเองผ่านลิงก์ แล้วดึงมาเปิดการจองได้เลย
          ไม่ต้องพิมพ์ตามในแชท
        </p>
      </div>
      <div class="header-actions">
        <button class="btn-secondary" :disabled="loading" @click="fetchAll">
          <span class="material-symbols-rounded" :class="{ 'animate-spin': loading }">refresh</span>
          {{ loading ? 'กำลังโหลด' : 'รีเฟรช' }}
        </button>
      </div>
    </div>

    <!-- งานประจำวันคือ "ดูของที่กรอกเข้ามา" ส่วนลิงก์เป็นงานตั้งค่าที่ทำครั้งเดียว
         แยกเป็นสองแท็บ หน้าจะได้ไม่ยาวลงไปเรื่อย ๆ ตามจำนวนลิงก์ที่ออกไว้ -->
    <div class="section-tabs">
      <button class="section-tab" :class="{ active: view === 'intakes' }" @click="view = 'intakes'">
        <span class="material-symbols-rounded">inbox</span>
        ข้อมูลที่กรอกเข้ามา
        <span class="tab-count" v-if="newCount">{{ newCount }}</span>
      </button>
      <button class="section-tab" :class="{ active: view === 'links' }" @click="view = 'links'">
        <span class="material-symbols-rounded">link</span>
        ลิงก์ที่ส่งให้ลูกค้า
        <span class="tab-num" v-if="activeLinkCount">{{ activeLinkCount }}</span>
      </button>
    </div>

    <!-- ── ลิงก์ที่ส่งให้ลูกค้า ─────────────────────────────────────── -->
    <section class="panel" v-if="view === 'links'">
      <header class="panel-head">
        <div>
          <h2>ลิงก์สำหรับส่งให้ลูกค้า</h2>
          <p>สร้างครั้งเดียว ใช้ซ้ำได้ไม่จำกัดคน แปะไว้ใน auto-reply ของไลน์หรือไบโอไอจีได้</p>
        </div>
        <div class="head-actions">
          <!-- ลิงก์ที่ปิดแล้วเก็บไว้เป็นประวัติ ไม่ได้ใช้ต่อ — ซ่อนไว้ก่อน
               ตารางจะได้เหลือเฉพาะลิงก์ที่ยังส่งให้ลูกค้าได้จริง -->
          <button
            v-if="inactiveLinkCount"
            class="btn-secondary btn-sm"
            @click="showInactiveLinks = !showInactiveLinks"
          >
            {{ showInactiveLinks ? 'ซ่อนลิงก์ที่ปิดแล้ว' : `ลิงก์ที่ปิดแล้ว (${inactiveLinkCount})` }}
          </button>
          <button class="btn-primary btn-sm" @click="showLinkForm = !showLinkForm">
            <span class="material-symbols-rounded" style="font-size:16px">{{ showLinkForm ? 'close' : 'add_link' }}</span>
            {{ showLinkForm ? 'ปิด' : 'สร้างลิงก์ใหม่' }}
          </button>
        </div>
      </header>

      <div v-if="showLinkForm" class="link-form">
        <div class="form-block">
          <label class="block-label">ลิงก์นี้ใช้กับอะไร</label>
          <div class="mode-cards">
            <button
              type="button"
              class="mode-card"
              :class="{ active: linkMode === 'general' }"
              @click="linkMode = 'general'; newLink.trip_schedule_id = ''"
            >
              <span class="material-symbols-rounded">public</span>
              <span class="mode-text">
                <strong>ลิงก์กลาง</strong>
                <small>ลูกค้าเลือกรอบเอง — แปะไบโอไอจี/auto-reply ได้ยาว ๆ</small>
              </span>
            </button>
            <button
              type="button"
              class="mode-card"
              :class="{ active: linkMode === 'schedule' }"
              @click="linkMode = 'schedule'"
            >
              <span class="material-symbols-rounded">event_available</span>
              <span class="mode-text">
                <strong>เจาะจงรอบเดินทาง</strong>
                <small>ลูกค้ากรอกเข้ารอบนี้เลย ไม่ต้องเลือกวันเอง</small>
              </span>
            </button>
          </div>
        </div>

        <!-- รอบเยอะเกินกว่าจะไล่อ่านใน dropdown — เลือกจากรูป + วันที่ + ที่นั่งที่เหลือ -->
        <div v-if="linkMode === 'schedule'" class="form-block">
          <div class="picker-head">
            <label class="block-label">เลือกรอบเดินทาง</label>
            <span class="picker-count">{{ filteredSchedules.length }} รอบข้างหน้า</span>
          </div>

          <div class="picker-filters">
            <div class="search-box">
              <span class="material-symbols-rounded">search</span>
              <input v-model.trim="scheduleSearch" type="text" placeholder="พิมพ์ชื่อทริป เช่น ภูกระดึง" />
              <button v-if="scheduleSearch" class="btn-icon clear-search" @click="scheduleSearch = ''">
                <span class="material-symbols-rounded">close</span>
              </button>
            </div>
            <div v-if="scheduleMonths.length > 1" class="month-strip">
              <button class="month-chip" :class="{ active: !monthFilter }" @click="monthFilter = ''">
                ทุกเดือน
              </button>
              <button
                v-for="month in scheduleMonths"
                :key="month.key"
                class="month-chip"
                :class="{ active: monthFilter === month.key }"
                @click="monthFilter = monthFilter === month.key ? '' : month.key"
              >
                {{ month.label }} <span class="month-count">{{ month.count }}</span>
              </button>
            </div>
          </div>

          <div v-if="!scheduleOptions.length" class="empty-inline">ยังไม่มีรอบเดินทางข้างหน้า</div>
          <div v-else-if="!filteredSchedules.length" class="empty-inline">ไม่พบรอบที่ตรงกับที่ค้นหา</div>
          <div v-else class="schedule-grid">
            <button
              v-for="option in filteredSchedules"
              :key="option.id"
              type="button"
              class="sched-card"
              :class="{ active: newLink.trip_schedule_id === option.id }"
              @click="newLink.trip_schedule_id = option.id"
            >
              <img v-if="option.image" :src="option.image" alt="" class="sched-thumb" />
              <span v-else class="sched-thumb fallback material-symbols-rounded">hiking</span>
              <span class="sched-body">
                <strong>{{ option.tripTitle }}</strong>
                <span class="sched-date">
                  <span class="material-symbols-rounded">calendar_month</span>
                  {{ option.dateLabel }}
                </span>
                <span class="sched-meta">
                  <span class="status-badge" :class="`status-${option.status}`">
                    {{ statusLabels[option.status] || option.status }}
                  </span>
                  <span class="seat-note" :class="{ tight: option.seatsTight }">{{ option.seatLabel }}</span>
                </span>
              </span>
              <span class="material-symbols-rounded tick">
                {{ newLink.trip_schedule_id === option.id ? 'check_circle' : 'radio_button_unchecked' }}
              </span>
            </button>
          </div>
        </div>

        <!-- ใบจองหนึ่งใบเป็นได้ประเภทเดียว ลิงก์จึงควรตัดสินตั้งแต่ต้นทาง —
             คนกดลิงก์จอยจะไม่ถูกถามจุดขึ้นรถ และตอนดึงไปจองสวิตช์จอยติ๊กมาให้เอง -->
        <div class="form-block">
          <label class="block-label">ลิงก์นี้ใช้กับการจองแบบไหน</label>
          <div class="mode-cards">
            <button
              v-for="option in bookingTypeOptions"
              :key="option.value"
              type="button"
              class="mode-card"
              :class="{ active: newLink.booking_type === option.value, disabled: option.disabled }"
              :disabled="option.disabled"
              :title="option.disabled ? 'รอบนี้ยังไม่ได้เปิดจอยทริป' : ''"
              @click="newLink.booking_type = option.value"
            >
              <span class="material-symbols-rounded">{{ option.icon }}</span>
              <span class="mode-text">
                <strong>{{ option.label }}</strong>
                <small>{{ option.disabled ? 'รอบนี้ยังไม่ได้เปิดจอยทริป' : option.note }}</small>
              </span>
            </button>
          </div>
        </div>

        <div class="form-block form-foot">
          <div class="filter-field" style="flex:1;min-width:200px;">
            <label>ป้ายกำกับ (ไว้ให้เรารู้เอง)</label>
            <input v-model.trim="newLink.label" type="text" placeholder="เช่น ไลน์ OA, ไอจี" />
          </div>
          <button
            class="btn-primary"
            :disabled="creatingLink || (linkMode === 'schedule' && !newLink.trip_schedule_id)"
            @click="createLink"
          >
            {{ creatingLink ? 'กำลังสร้าง…' : 'สร้างลิงก์' }}
          </button>
        </div>
      </div>

      <div v-if="loading" class="loading-state"><div class="spinner"></div></div>
      <div v-else-if="!visibleLinks.length" class="empty-inline">
        {{ links.length ? 'ลิงก์ที่เปิดอยู่ไม่มีแล้ว — กด "ลิงก์ที่ปิดแล้ว" เพื่อดูของเก่า' : 'ยังไม่มีลิงก์ — กด "สร้างลิงก์ใหม่" เพื่อเริ่ม' }}
      </div>

      <div v-else class="table-container">
      <table class="data-table">
        <thead>
          <tr>
            <th>ลิงก์</th>
            <th>รอบเดินทาง</th>
            <th>ใช้ไปแล้ว</th>
            <th style="text-align:right;">จัดการ</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="link in visibleLinks" :key="link.id" :class="{ inactive: !link.is_active }">
            <td>
              <div class="link-name">
                <strong>{{ link.label || 'ลิงก์เก็บข้อมูล' }}</strong>
                <span class="type-chip" :class="link.booking_type">{{ bookingTypeLabel(link.booking_type) }}</span>
              </div>
              <div class="cell-sub link-url">{{ link.url }}</div>
            </td>
            <td>
              <div v-if="link.trip_schedule_id" class="sched-chip">
                <img v-if="link.schedule_image" :src="link.schedule_image" alt="" class="chip-thumb" />
                <span v-else class="chip-thumb fallback material-symbols-rounded">hiking</span>
                <span class="chip-text">
                  <strong>{{ link.schedule_trip_title || 'รอบเดินทาง' }}</strong>
                  <span class="cell-sub">{{ thaiShort(link.schedule_departure_date) || link.schedule_label }}</span>
                </span>
              </div>
              <div v-else class="sched-chip general">
                <span class="chip-thumb fallback material-symbols-rounded">public</span>
                <span class="chip-text">
                  <strong>ลิงก์กลาง</strong>
                  <span class="cell-sub">ลูกค้าเลือกรอบเอง</span>
                </span>
              </div>
            </td>
            <td>
              <span class="progress-pill">{{ link.intakes_count }} กลุ่ม</span>
              <div class="cell-sub">{{ link.last_used_at ? formatDateTime(link.last_used_at) : 'ยังไม่มีใครกรอก' }}</div>
            </td>
            <td class="link-actions">
              <!-- ปุ่มที่ใช้บ่อยที่สุดคือ "ข้อความ" ไม่ใช่ "ลิงก์" — วางในแชทได้ทั้งก้อน
                   ไม่ต้องพิมพ์คำอธิบายเองใหม่ทุกครั้ง ที่เหลือเป็นไอคอนล้วน
                   แถวจะได้ไม่ยาวจนตารางต้องเลื่อนข้าง -->
              <button class="btn-primary btn-sm" @click="copy(linkMessage(link), `msg-${link.id}`)">
                <span class="material-symbols-rounded" style="font-size:16px">
                  {{ copiedKey === `msg-${link.id}` ? 'check' : 'chat' }}
                </span>
                {{ copiedKey === `msg-${link.id}` ? 'คัดลอกแล้ว' : 'ข้อความ' }}
              </button>
              <button class="btn-secondary btn-sm icon-only" title="คัดลอกเฉพาะลิงก์" @click="copy(link.url, `link-${link.id}`)">
                <span class="material-symbols-rounded" style="font-size:16px">
                  {{ copiedKey === `link-${link.id}` ? 'check' : 'link' }}
                </span>
              </button>
              <button class="btn-secondary btn-sm icon-only" title="QR สำหรับ rich menu / ป้าย" @click="openQr(link)">
                <span class="material-symbols-rounded" style="font-size:16px">qr_code_2</span>
              </button>
              <button
                class="btn-secondary btn-sm icon-only"
                :title="link.is_active ? 'ปิดลิงก์ — คนที่กดจะใช้ไม่ได้ทันที' : 'เปิดลิงก์ให้ใช้ได้อีกครั้ง'"
                @click="toggleLink(link)"
              >
                <span class="material-symbols-rounded" style="font-size:18px">
                  {{ link.is_active ? 'toggle_on' : 'toggle_off' }}
                </span>
              </button>
              <button class="btn-danger btn-sm icon-only" title="ลบลิงก์" @click="deleteLink(link)">
                <span class="material-symbols-rounded" style="font-size:16px">delete</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
      </div>
    </section>

    <!-- ── ข้อมูลที่กรอกเข้ามา ──────────────────────────────────────── -->
    <div class="table-card" v-if="view === 'intakes'">
      <!-- ตัวกรองอยู่บนหัวการ์ดเดียวกับตาราง ไม่แยกเป็นอีกกล่อง — สายตาไล่จาก
           "ดูหมวดไหนอยู่" ลงไปที่รายการได้ทันที ไม่ต้องข้ามช่องว่างระหว่างกล่อง -->
      <header class="card-toolbar">
        <div class="status-tabs">
          <button
            v-for="tab in statusTabs"
            :key="tab.value"
            class="status-tab"
            :class="{ active: status === tab.value }"
            @click="selectStatus(tab.value)"
          >
            {{ tab.label }}
            <span v-if="tab.value === 'new' && newCount" class="tab-count">{{ newCount }}</span>
          </button>
        </div>
        <select v-model="bookingType" class="type-filter" @change="applySearch">
          <option value="">ทุกประเภท</option>
          <option value="normal">จองปกติ</option>
          <option value="join">จอยทริป</option>
        </select>
        <div class="search-box toolbar-search">
          <span class="material-symbols-rounded">search</span>
          <input
            v-model.trim="search"
            type="text"
            placeholder="ค้นหาชื่อลูกค้า หรือเบอร์โทร"
            @input="onSearch"
            @keyup.enter="applySearch"
          />
          <button v-if="search" class="btn-icon clear-search" title="ล้างคำค้น" @click="clearSearch">
            <span class="material-symbols-rounded">close</span>
          </button>
        </div>
      </header>

      <!-- ลูกค้าที่มาด้วยกันมักกดลิงก์คนละครั้งจนกลายเป็นคนละกลุ่ม แต่ต้องขึ้นรถคันเดียวกัน
           เลือกหลายกลุ่มแล้วดึงไปเปิดเป็นการจองใบเดียว จะได้เลือกที่นั่งพร้อมกัน -->
      <div v-if="selectedIntakes.length" class="bulk-bar">
        <div class="bulk-info">
          <strong>เลือกไว้ {{ selectedIntakes.length }} กลุ่ม · {{ selectedPeopleCount }} คน</strong>
          <span v-if="selectedScheduleLabel">{{ selectedScheduleLabel }}</span>
          <span v-if="mixedSchedules" class="bulk-warn">
            <span class="material-symbols-rounded">warning</span>
            กลุ่มที่เลือกอยู่คนละรอบเดินทาง — จะใช้รอบของกลุ่มแรกให้
          </span>
          <!-- จองปกติกับจอยทริปรวมเป็นใบเดียวไม่ได้ (is_join_trip อยู่บนใบจอง
               ไม่ใช่รายคน) จึงหยุดตั้งแต่ตรงนี้ ไม่ใช่ปล่อยให้ไปพังในหน้าจอง -->
          <span v-if="mixedBookingTypes" class="bulk-warn">
            <span class="material-symbols-rounded">warning</span>
            เลือกปนกันทั้งจองปกติและจอยทริป — ต้องแยกเป็นคนละใบจอง เลือกทีละประเภท
          </span>
        </div>
        <button class="btn-secondary btn-sm" @click="selectedIds = []">ล้างที่เลือก</button>
        <button class="btn-primary btn-sm" :disabled="mixedBookingTypes" @click="pullSelectedIntoBooking">
          <span class="material-symbols-rounded" style="font-size:16px">event_seat</span>
          ดึงไปจองรวมกัน ({{ selectedPeopleCount }} คน)
        </button>
      </div>

      <div class="loading-state" v-if="loading"><div class="spinner"></div></div>
      <template v-else>
        <div v-if="!intakes.length" class="empty-state">
          <span class="material-symbols-rounded" style="font-size:48px;color:#d1d5db;display:block;margin-bottom:12px;">
            inbox
          </span>
          {{ search ? `ไม่พบกลุ่มที่ตรงกับ "${search}"` : 'ยังไม่มีข้อมูลลูกค้าในหมวดนี้' }}
        </div>

        <!-- กลุ่มที่กรอกเข้ามาสะสมทุกวัน — ให้ตารางเลื่อนอยู่ในกรอบของมันเอง หัวตารางค้างไว้
             หน้าจะได้ไม่ยาวลงไปเรื่อย ๆ จนต้องเลื่อนหาปุ่มเปลี่ยนหน้าที่ก้นหน้า -->
        <div v-else ref="intakeScroll" class="table-container intake-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th class="pick-col">
                  <input
                    type="checkbox"
                    :checked="allPickableSelected"
                    :disabled="!pickableIntakes.length"
                    @change="toggleSelectAll($event.target.checked)"
                  />
                </th>
                <th>ลูกค้า</th>
                <th>ทริปที่สนใจ</th>
                <th>กรอกแล้ว</th>
                <th>เข้ามาเมื่อ</th>
                <th style="text-align:right;">จัดการ</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="intake in intakes" :key="intake.id" :class="{ picked: selectedIds.includes(intake.id) }">
                <td class="pick-col">
                  <input
                    type="checkbox"
                    :disabled="intake.status !== 'new'"
                    :checked="selectedIds.includes(intake.id)"
                    @change="toggleSelect(intake)"
                  />
                </td>
                <td>
                  <strong>{{ intake.contact_name }}</strong>
                  <div class="cell-sub">
                    {{ intake.contact_phone || 'ไม่มีเบอร์' }}
                    <template v-if="intake.source"><span class="dot">·</span>{{ sourceLabel(intake.source) }}</template>
                  </div>
                  <div v-if="intake.note_excerpt" class="note-line" :title="intake.note_excerpt">“{{ intake.note_excerpt }}”</div>
                  <div v-if="failedBookingLabel(intake)" class="failed-line">
                    <span class="material-symbols-rounded">error</span>
                    {{ failedBookingLabel(intake) }}
                  </div>
                </td>
                <td>
                  <div class="link-name">
                    <span>{{ intake.schedule_label || 'ยังไม่ระบุรอบ' }}</span>
                    <span v-if="intake.booking_type === 'join'" class="type-chip join">จอยทริป</span>
                  </div>
                  <div v-if="intake.link_label" class="cell-sub">มาจาก {{ intake.link_label }}</div>
                </td>
                <td>
                  <span class="progress-pill" :class="{ done: intake.filled_count >= intake.party_size }">
                    {{ intake.filled_count }}/{{ intake.party_size }} คน
                  </span>
                  <div v-if="intake.filled_count < intake.party_size" class="cell-sub waiting">
                    รอเพื่อนอีก {{ intake.party_size - intake.filled_count }} คน
                  </div>
                </td>
                <td>
                  {{ formatDateTime(intake.created_at) }}
                  <div v-if="intake.last_activity_at !== intake.created_at" class="cell-sub">
                    อัปเดต {{ formatDateTime(intake.last_activity_at) }}
                  </div>
                </td>
                <td class="intake-actions">
                  <button class="btn-secondary btn-sm" @click="openDetail(intake)">
                    <span class="material-symbols-rounded" style="font-size:16px">visibility</span>
                    ดูข้อมูล
                  </button>
                  <button
                    v-if="intake.status === 'new'"
                    class="btn-primary btn-sm"
                    @click="pullIntoBooking(intake)"
                  >
                    <span class="material-symbols-rounded" style="font-size:16px">event_seat</span>
                    ดึงไปจอง
                  </button>
                  <template v-else>
                    <span class="status-chip" :class="statusChipClass(intake)">
                      {{ statusChipLabel(intake) }}
                    </span>
                    <button class="btn-secondary btn-sm" @click="reopenAndPull(intake)">
                      <span class="material-symbols-rounded" style="font-size:16px">restart_alt</span>
                      ดึงไปจองใหม่
                    </button>
                  </template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- หน้าหลังยังโหลดไม่เคยถูกเรียกมาก่อน — API ตัดมาให้ทีละ 20 กลุ่มอยู่แล้ว
             ถ้าไม่มีปุ่มนี้ กลุ่มที่ 21 เป็นต้นไปจะหายไปเงียบ ๆ -->
        <div class="pagination" v-if="meta.last_page > 1">
          <button :disabled="meta.current_page <= 1" @click="goPage(meta.current_page - 1)">
            <span class="material-symbols-rounded">chevron_left</span>
          </button>
          <span class="page-info">หน้า {{ meta.current_page }} / {{ meta.last_page }} · ทั้งหมด {{ meta.total }} กลุ่ม</span>
          <button :disabled="meta.current_page >= meta.last_page" @click="goPage(meta.current_page + 1)">
            <span class="material-symbols-rounded">chevron_right</span>
          </button>
        </div>
      </template>
    </div>

    <!-- ── QR ของลิงก์ ──────────────────────────────────────────────── -->
    <div v-if="qr" class="drawer-backdrop qr-backdrop" @click.self="qr = null">
      <div class="qr-modal">
        <header class="qr-head">
          <div>
            <h2>QR ของลิงก์</h2>
            <p>{{ qr.label || 'ลิงก์เก็บข้อมูล' }}</p>
          </div>
          <button class="btn-icon" @click="qr = null">
            <span class="material-symbols-rounded">close</span>
          </button>
        </header>

        <div class="qr-body">
          <div v-if="qr.loading" class="spinner"></div>
          <!-- SVG มาจาก QrCodeService ของเราเอง ไม่ใช่ข้อความที่ผู้ใช้กรอก -->
          <div v-else class="qr-art" v-html="qr.svg"></div>
          <p class="qr-url">{{ qr.url }}</p>
        </div>

        <footer class="qr-foot">
          <button class="btn-secondary btn-sm" :disabled="qr.loading" @click="downloadQr">
            <span class="material-symbols-rounded" style="font-size:16px">download</span>
            ดาวน์โหลด SVG
          </button>
          <button class="btn-secondary btn-sm" :disabled="qr.loading" @click="printQr">
            <span class="material-symbols-rounded" style="font-size:16px">print</span>
            พิมพ์
          </button>
          <button class="btn-primary btn-sm" @click="copy(qr.url, 'qr-url')">
            {{ copiedKey === 'qr-url' ? 'คัดลอกแล้ว' : 'คัดลอกลิงก์' }}
          </button>
        </footer>
      </div>
    </div>

    <!-- ── รายละเอียดกลุ่ม ──────────────────────────────────────────── -->
    <div v-if="detail" class="drawer-backdrop" @click.self="detail = null">
      <aside class="drawer">
        <header class="drawer-head">
          <div>
            <div class="link-name">
              <h2>{{ detail.contact_name }}</h2>
              <span v-if="detail.booking_type === 'join'" class="type-chip join">จอยทริป</span>
            </div>
            <p>{{ detail.schedule_label || 'ยังไม่ระบุรอบ' }}</p>
            <p v-if="detail.booking_type === 'join'" class="drawer-note">
              เดินทางไปเอง ไม่มีรถรับ — ตอนดึงไปจองจะติ๊ก "จองแบบจอยทริป" ให้อัตโนมัติ
            </p>
          </div>
          <button class="btn-icon" @click="detail = null">
            <span class="material-symbols-rounded">close</span>
          </button>
        </header>

        <div class="drawer-body">
          <div class="drawer-row">
            <label>ลิงก์ของกลุ่ม (ให้ลูกค้าส่งต่อให้เพื่อน)</label>
            <div class="copy-row">
              <input type="text" readonly :value="detail.group_url" @focus="$event.target.select()" />
              <button class="btn-secondary btn-sm" @click="copy(detail.group_url, 'group')">
                {{ copiedKey === 'group' ? 'คัดลอกแล้ว' : 'คัดลอก' }}
              </button>
            </div>
          </div>

          <div v-if="detail.note" class="drawer-row">
            <label>ลูกค้าฝากบอก</label>
            <p class="note-box">{{ detail.note }}</p>
          </div>

          <!-- อุปกรณ์เช่าที่ลูกค้าเลือกมาเอง — รวมทั้งกลุ่มเป็นชุดเดียว เพราะใบจอง
               มีรายการเช่าชุดเดียวต่อใบ ปุ่มดึงไปจองส่งชุดนี้ไปตั้งให้บนฟอร์มแล้ว -->
          <div v-if="detail.rentals?.length" class="drawer-row">
            <label>อุปกรณ์ที่ขอเช่า (รวมทั้งกลุ่ม)</label>
            <ul class="rentals">
              <li v-for="item in detail.rentals" :key="item.key || item.name">
                <span class="material-symbols-rounded">backpack</span>
                <span class="rental-name">{{ item.name }}</span>
                <span class="rental-qty">×{{ item.quantity }}</span>
                <span class="rental-money">{{ formatMoney(item.total_price) }}</span>
              </li>
            </ul>
            <div class="rentals-total">
              <span>ค่าเช่ารวม (ตามราคาที่ลูกค้าเห็นตอนกรอก)</span>
              <strong>{{ formatMoney(detail.rentals_total) }}</strong>
            </div>
          </div>

          <div class="drawer-row">
            <label>ผู้เดินทางที่กรอกแล้ว ({{ detail.people.length }}/{{ detail.party_size }})</label>
            <ul class="people">
              <li v-for="person in detail.people" :key="person.id">
                <div>
                  <strong>{{ person.name }}</strong>
                  <span v-if="person.is_lead" class="lead-chip">คนติดต่อ</span>
                  <div class="cell-sub">{{ person.phone || 'ไม่มีเบอร์' }}</div>
                  <div v-if="person.pickup_label" class="cell-sub pickup">
                    <span class="material-symbols-rounded">pin_drop</span>
                    {{ person.pickup_label }}
                  </div>
                  <!-- ที่นั่งที่ลูกค้าเลือกเอง ยังไม่ถูกล็อก — ถ้าถูกใช้ไปแล้วต้องเห็น
                       ตั้งแต่ตรงนี้ ไม่ใช่ไปเจอตอนเปิดผังในหน้าจองแทนลูกค้า -->
                  <div v-if="person.seat_id" class="cell-sub seat" :class="{ lost: person.seat_lost }">
                    <span class="material-symbols-rounded">event_seat</span>
                    ที่นั่ง {{ person.seat_id }}
                    <template v-if="person.seat_lost">· ถูกใช้ไปแล้ว ต้องเลือกใหม่</template>
                  </div>
                  <!-- ของใครบ้าง — ยอดรวมอยู่ด้านบนแล้ว บรรทัดนี้ไว้ตอบตอนแจกของหน้างาน -->
                  <!-- ชาวต่างชาติไม่มีเลขบัตรประชาชน กรอกพาสปอร์ตแทน — ต้องเห็นก่อนดึงไปจอง -->
                  <div v-if="person.nationality_label" class="cell-sub doc">
                    <span class="material-symbols-rounded">public</span>
                    ชาวต่างชาติ · {{ person.nationality_label }}
                  </div>
                  <!-- ทริปที่ให้เลือก Border Pass — รายชื่อคนที่ทีมงานต้องยื่นทำให้ -->
                  <div v-if="person.travel_document === 'border_pass'" class="cell-sub doc">
                    <span class="material-symbols-rounded">badge</span>
                    ทีมงานทำ Border Pass ให้
                  </div>
                  <div v-else-if="person.has_passport" class="cell-sub doc">
                    <span class="material-symbols-rounded">menu_book</span>
                    กรอกพาสปอร์ตแล้ว
                  </div>
                  <div v-if="person.rentals?.length" class="cell-sub rental">
                    <span class="material-symbols-rounded">backpack</span>
                    {{ person.rentals.map((item) => `${item.name} ×${item.quantity}`).join(' · ') }}
                  </div>
                  <div class="cell-sub consent">
                    <span class="material-symbols-rounded">verified_user</span>
                    {{ person.consent_at ? `ยินยอมเมื่อ ${formatDateTime(person.consent_at)}` : 'ไม่มีบันทึกความยินยอม' }}
                  </div>
                </div>
                <button class="btn-danger btn-sm" @click="removePerson(person)">
                  <span class="material-symbols-rounded" style="font-size:16px">delete</span>
                </button>
              </li>
            </ul>
          </div>
        </div>

        <footer class="drawer-foot">
          <button v-if="detail.status === 'new'" class="btn-primary" @click="pullIntoBooking(detail)">
            <span class="material-symbols-rounded" style="font-size:18px">event_seat</span>
            ดึงไปเปิดการจอง
          </button>
          <button v-if="detail.status === 'new'" class="btn-secondary" @click="archive(detail)">เก็บเข้ากรุ</button>
          <!-- กลุ่มที่ปิดไปแล้วต้องเปิดใหม่ได้ — การจองที่ดึงไปเปิดอาจล่มไปตั้งแต่
               ยังไม่ได้เงิน แล้วข้อมูลชุดนี้คือสิ่งเดียวที่ลูกค้ากรอกให้เรา -->
          <template v-else>
            <button class="btn-primary" @click="reopenAndPull(detail)">
              <span class="material-symbols-rounded" style="font-size:18px">restart_alt</span>
              ดึงไปเปิดการจองใหม่
            </button>
            <button class="btn-secondary" @click="reopen(detail)">คืนไปหมวดยังไม่ได้จอง</button>
          </template>
          <button class="btn-danger" @click="destroy(detail)">ลบข้อมูลกลุ่มนี้</button>
        </footer>
      </aside>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../lib/axios';
import { thaiShort, thaiDayMonth, THAI_MONTHS_SHORT } from '../../lib/thaiDate';
import { escapeHtml } from '../../lib/html';
import { openPendingTab } from '../../lib/openTab';

const router = useRouter();
const route = useRoute();

const statusLabels = { open: 'เปิด', closed: 'ปิด', full: 'เต็ม', cancelled: 'ยกเลิก' };

const statusTabs = [
  { value: 'new', label: 'ยังไม่ได้จอง' },
  { value: 'booked', label: 'จองแล้ว' },
  { value: 'archived', label: 'เก็บเข้ากรุ' },
];

const loading = ref(true);
const view = ref('intakes');
const links = ref([]);
const intakes = ref([]);
const meta = ref({ current_page: 1, last_page: 1, total: 0 });
let searchTimer = null;
const scheduleOptions = ref([]);
const detail = ref(null);
const status = ref('new');
const search = ref('');
const page = ref(1);
const newCount = ref(0);
const copiedKey = ref(null);
const selectedIds = ref([]);
const showLinkForm = ref(false);
const showInactiveLinks = ref(false);
const creatingLink = ref(false);
const newLink = ref({ trip_schedule_id: '', booking_type: 'normal', label: '' });
const bookingType = ref('');
const qr = ref(null);
const linkMode = ref('general');
const scheduleSearch = ref('');
const monthFilter = ref('');

// เดือนที่มีรอบจริง เรียงตามปฏิทิน — คีย์เป็น 'YYYY-MM' ตัดจากสตริงวันที่ตรง ๆ
// ไม่ผ่าน Date เพื่อไม่ให้ timezone ดันวันที่ข้ามเดือน
const scheduleMonths = computed(() => {
  const buckets = new Map();
  scheduleOptions.value.forEach((option) => {
    if (!option.monthKey) return;
    buckets.set(option.monthKey, (buckets.get(option.monthKey) ?? 0) + 1);
  });

  return [...buckets.entries()]
    .sort(([a], [b]) => a.localeCompare(b))
    .map(([key, count]) => ({ key, count, label: monthLabel(key) }));
});

const filteredSchedules = computed(() => {
  const term = scheduleSearch.value.toLowerCase();

  return scheduleOptions.value.filter((option) => {
    if (monthFilter.value && option.monthKey !== monthFilter.value) return false;
    return !term || option.tripTitle.toLowerCase().includes(term);
  });
});

/** รอบที่เลือกอยู่ในฟอร์มสร้างลิงก์ — ใช้ตัดสินว่าจอยทริปเลือกได้ไหม */
const newLinkSchedule = computed(
  () => scheduleOptions.value.find((option) => option.id === newLink.value.trip_schedule_id) || null,
);

/**
 * ลิงก์เจาะจงรอบที่ไม่ได้เปิดจอยทริป จะเลือกประเภทจอยไม่ได้ — ออกไปก็เป็นลิงก์
 * ที่พาลูกค้าไปสู่สิ่งที่รอบนั้นไม่ได้ขาย (ฝั่งเซิร์ฟเวอร์ปฏิเสธซ้ำอีกชั้น)
 */
const joinLocked = computed(
  () => linkMode.value === 'schedule' && !(newLinkSchedule.value?.joinEnabled ?? false),
);

const bookingTypeOptions = computed(() => [
  {
    value: 'normal',
    icon: 'directions_bus',
    label: 'จองปกติ',
    note: 'ไปกับรถของทริป — ฟอร์มให้เลือกจุดขึ้นรถ',
    disabled: false,
  },
  {
    value: 'join',
    icon: 'hiking',
    label: 'จอยทริป',
    note: 'ลูกค้าเดินทางไปเอง — ฟอร์มข้ามจุดขึ้นรถ',
    disabled: joinLocked.value,
  },
  {
    value: 'ask',
    icon: 'help',
    label: 'ให้ลูกค้าเลือกเอง',
    note: 'ฟอร์มถามเองว่าไปกับรถหรือไปเอง',
    disabled: joinLocked.value,
  },
]);

// เปลี่ยนไปรอบที่ไม่มีจอยทริป แล้วปล่อยให้ค่าเดิมค้างไว้ = กดสร้างแล้วโดน
// เซิร์ฟเวอร์ปฏิเสธโดยไม่รู้ว่าเพราะอะไร ดึงกลับมาเป็นจองปกติให้ตรงนั้นเลย
watch(joinLocked, (locked) => {
  if (locked && newLink.value.booking_type !== 'normal') {
    newLink.value.booking_type = 'normal';
  }
});

const bookingTypeLabel = (type) => ({
  join: 'จอยทริป',
  ask: 'ลูกค้าเลือกเอง',
}[type] || 'จองปกติ');

const activeLinkCount = computed(() => links.value.filter((link) => link.is_active).length);
const inactiveLinkCount = computed(() => links.value.length - activeLinkCount.value);
const visibleLinks = computed(
  () => (showInactiveLinks.value ? links.value : links.value.filter((link) => link.is_active)),
);

// เลือกได้เฉพาะกลุ่มที่ยังไม่ถูกดึงไปจอง — กลุ่มที่จองแล้ว/เก็บเข้ากรุ ดึงซ้ำไม่ได้
const pickableIntakes = computed(() => intakes.value.filter((row) => row.status === 'new'));
const selectedIntakes = computed(() => intakes.value.filter((row) => selectedIds.value.includes(row.id)));
const allPickableSelected = computed(
  () => pickableIntakes.value.length > 0 && pickableIntakes.value.every((row) => selectedIds.value.includes(row.id)),
);
// นับ "คนที่กรอกมาแล้ว" ไม่ใช่จำนวนที่แจ้งไว้ — ที่นั่งที่ต้องเลือกคือเท่าที่มีข้อมูลจริง
const selectedPeopleCount = computed(
  () => selectedIntakes.value.reduce((sum, row) => sum + (row.filled_count || 0), 0),
);
const selectedScheduleLabel = computed(() => selectedIntakes.value.find((row) => row.schedule_label)?.schedule_label || '');
const mixedSchedules = computed(
  () => new Set(selectedIntakes.value.map((row) => row.trip_schedule_id ?? null)).size > 1,
);
const mixedBookingTypes = computed(
  () => new Set(selectedIntakes.value.map((row) => row.booking_type ?? 'normal')).size > 1,
);

const toggleSelect = (intake) => {
  if (intake.status !== 'new') return;
  selectedIds.value = selectedIds.value.includes(intake.id)
    ? selectedIds.value.filter((id) => id !== intake.id)
    : [...selectedIds.value, intake.id];
};

const toggleSelectAll = (checked) => {
  selectedIds.value = checked ? pickableIntakes.value.map((row) => row.id) : [];
};

const fetchAll = async () => {
  loading.value = true;
  try {
    await Promise.all([fetchLinks(), fetchIntakes(false), fetchSchedules()]);
  } finally {
    loading.value = false;
  }
};

const fetchLinks = async () => {
  const res = await api.get('/admin/intake-links');
  links.value = res.data?.data ?? [];
};

const fetchIntakes = async (toggleLoading = true) => {
  if (toggleLoading) loading.value = true;
  try {
    const res = await api.get('/admin/intakes', {
      params: {
        status: status.value,
        search: search.value || undefined,
        booking_type: bookingType.value || undefined,
        page: page.value,
      },
    });
    intakes.value = res.data?.data ?? [];
    newCount.value = res.data?.meta?.new_count ?? 0;
    meta.value = {
      current_page: res.data?.meta?.current_page ?? 1,
      last_page: res.data?.meta?.last_page ?? 1,
      total: res.data?.meta?.total ?? intakes.value.length,
    };
    // แถวที่หายไปจากรายการใหม่ต้องไม่ค้างอยู่ในสิ่งที่เลือกไว้
    selectedIds.value = selectedIds.value.filter((id) => intakes.value.some((row) => row.id === id));
  } catch (e) {
    intakes.value = [];
    alert(e.response?.data?.message ?? 'โหลดข้อมูลไม่สำเร็จ');
  } finally {
    if (toggleLoading) loading.value = false;
  }
};

/** เปลี่ยนหมวดหรือคำค้นแล้วต้องกลับหน้าแรกเสมอ ไม่งั้นจะค้างอยู่หน้า 3 ของผลชุดเก่า */
const selectStatus = (value) => {
  if (status.value === value) return;
  status.value = value;
  page.value = 1;
  fetchIntakes();
};

const onSearch = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(applySearch, 300);
};

const applySearch = () => {
  clearTimeout(searchTimer);
  page.value = 1;
  fetchIntakes();
};

const clearSearch = () => {
  search.value = '';
  applySearch();
};

const intakeScroll = ref(null);

const goPage = async (next) => {
  page.value = next;
  await fetchIntakes();
  // หน้าใหม่ต้องเริ่มที่แถวบนสุด ไม่ใช่ค้างตำแหน่งเลื่อนของหน้าเดิมไว้กลางตาราง
  intakeScroll.value?.scrollTo?.({ top: 0 });
};

/**
 * รอบข้างหน้าเรียงจากใกล้ที่สุดไปไกล — order=asc สำคัญ เพราะถ้าปล่อยให้เรียง
 * ใหม่→เก่าตามค่าเริ่มต้น การตัดหน้าแรกจะได้รอบที่ไกลที่สุดมาแทนรอบที่ใกล้จะถึง
 */
const fetchSchedules = async () => {
  const res = await api.get('/admin/schedules', { params: { upcoming: 1, per_page: 200, order: 'asc' } });
  scheduleOptions.value = (res.data?.data ?? []).map((schedule) => {
    const available = Number(schedule.available_seats ?? 0);

    return {
      id: schedule.id,
      tripTitle: schedule.trip?.title ?? 'ทริป',
      image: schedule.trip?.thumbnail_image || schedule.trip?.cover_image || null,
      status: schedule.status,
      monthKey: (schedule.departure_date ?? '').slice(0, 7),
      dateLabel: dateRangeLabel(schedule.departure_date, schedule.return_date),
      seatLabel: seatLabel(schedule, available),
      seatsTight: !schedule.is_charter && available <= 3,
      joinEnabled: Boolean(schedule.join_trip_enabled),
    };
  });
};

const seatLabel = (schedule, available) => {
  if (schedule.is_charter) return 'รอบเหมา';
  if (available <= 0) return 'เต็มแล้ว';

  return `ว่าง ${available}/${schedule.total_seats ?? available} ที่`;
};

/** 'ศ. 5 ก.ย. 2569' หรือ 'ศ. 5 – 7 ก.ย. 2569' เมื่อค้างคืน */
const dateRangeLabel = (departure, returnDate) => {
  if (!departure) return 'ยังไม่ระบุวัน';

  const weekday = new Date(departure).toLocaleDateString('th-TH', { weekday: 'short' });
  if (!returnDate || returnDate === departure) return `${weekday} ${thaiShort(departure)}`;

  return `${weekday} ${thaiDayMonth(departure)} – ${thaiShort(returnDate)}`;
};

/** 'ก.ย. 69' จากคีย์ 'YYYY-MM' */
const monthLabel = (key) => {
  const [year, month] = key.split('-');

  return `${THAI_MONTHS_SHORT[Number(month) - 1]} ${String(Number(year) + 543).slice(2)}`;
};

const createLink = async () => {
  creatingLink.value = true;
  try {
    const res = await api.post('/admin/intake-links', {
      trip_schedule_id: newLink.value.trip_schedule_id || null,
      booking_type: newLink.value.booking_type,
      label: newLink.value.label || null,
    });
    links.value.unshift(res.data.data);
    newLink.value = { trip_schedule_id: '', booking_type: 'normal', label: '' };
    linkMode.value = 'general';
    scheduleSearch.value = '';
    monthFilter.value = '';
    showLinkForm.value = false;
    // คัดลอกให้เลย เพราะสร้างเสร็จก็ต้องเอาไปวางในแชทอยู่ดี
    await copy(res.data.data.url, `link-${res.data.data.id}`);
  } catch (e) {
    alert(e.response?.data?.message ?? 'สร้างลิงก์ไม่สำเร็จ');
  } finally {
    creatingLink.value = false;
  }
};

const toggleLink = async (link) => {
  const res = await api.put(`/admin/intake-links/${link.id}`, { is_active: !link.is_active });
  Object.assign(link, res.data.data);
  // ปิดลิงก์แล้วแถวจะหลุดออกจากรายการที่กรองไว้ทันที ดูเหมือนเพิ่งลบทิ้ง —
  // เปิดโซนลิงก์ที่ปิดแล้วให้เห็นว่ามันย้ายไปอยู่ตรงไหน
  if (!link.is_active) showInactiveLinks.value = true;
};

const deleteLink = async (link) => {
  if (!confirm('ลบลิงก์นี้? ข้อมูลลูกค้าที่กรอกมาแล้วจะยังอยู่ครบ')) return;
  await api.delete(`/admin/intake-links/${link.id}`);
  links.value = links.value.filter((row) => row.id !== link.id);
};

const openDetail = async (intake) => {
  const res = await api.get(`/admin/intakes/${intake.id}`);
  detail.value = res.data.data;
};

const removePerson = async (person) => {
  if (!confirm(`ลบ ${person.name} ออกจากกลุ่มนี้?`)) return;
  await api.delete(`/admin/intakes/${detail.value.id}/people/${person.id}`);
  detail.value.people = detail.value.people.filter((row) => row.id !== person.id);
  detail.value.passengers = detail.value.passengers.filter((row) => row.name !== person.name);
  await fetchIntakes();
};

/**
 * "จองแล้ว" หมายถึงถูกดึงไปเปิดใบจองแล้ว ซึ่งยังไม่ใช่การจองที่จบ — ใบที่ยังรอ
 * ลูกค้าโอนต้องพูดตามจริง ไม่งั้นทีมงานจะนึกว่าปิดการขายไปแล้วทั้งที่ยังไม่ได้เงิน
 */
const statusChipLabel = (intake) => {
  if (intake.status !== 'booked') return 'เก็บเข้ากรุ';
  if (intake.booking_status === 'pending') return intake.self_booked ? 'ลูกค้ากดจองเอง · รอชำระ' : 'รอลูกค้าชำระเงิน';
  if (['cancelled', 'refunded'].includes(intake.booking_status)) return 'การจองถูกยกเลิก';

  return intake.self_booked ? 'ลูกค้าจองเองแล้ว' : 'จองแล้ว';
};

const statusChipClass = (intake) => {
  if (intake.status !== 'booked') return 'archived';
  if (intake.booking_status === 'pending') return 'awaiting';
  if (['cancelled', 'refunded'].includes(intake.booking_status)) return 'dead';

  return 'booked';
};

/**
 * ใบจองที่ดึงกลุ่มนี้ไปเปิดไม่ได้แปลว่าจองสำเร็จ — ลูกค้าสแกนจ่ายไม่ทันแล้วระบบ
 * ยกเลิกใบนั้นทิ้งเป็นเรื่องปกติ ข้อความบอกให้เห็นตั้งแต่ในตารางว่ากลุ่มนี้ยังรออยู่
 */
const failedBookingLabel = (intake) => {
  if (!intake.booking_ref) return null;

  // อยู่ในหมวด "ยังไม่ได้จอง" ทั้งที่มีเลขใบจองติดอยู่ = ใบนั้นล่มแล้วระบบคืนกลุ่มมาให้
  if (intake.reopened && intake.self_booked) {
    // ลูกค้ากดจองเองแล้วจ่ายไม่ทัน = อยากไปจริง แค่ติดขัดตอนโอน คือสายที่ควรโทรก่อน
    return `ลูกค้ากดจอง ${intake.booking_ref} เองแต่ชำระไม่ทัน (${intake.self_booking_attempts} ครั้ง) — โทรตามได้เลย`;
  }
  if (intake.reopened) return `การจอง ${intake.booking_ref} ไม่สำเร็จ — ดึงไปจองใหม่ได้เลย`;

  return ['cancelled', 'refunded'].includes(intake.booking_status)
    ? `การจอง ${intake.booking_ref} ถูกยกเลิกแล้ว`
    : null;
};

/** คืนกลุ่มกลับไปหมวด "ยังไม่ได้จอง" เฉย ๆ ยังไม่เปิดการจองใหม่ตอนนี้ */
const reopen = async (intake) => {
  await api.put(`/admin/intakes/${intake.id}`, { status: 'new' });
  detail.value = null;
  status.value = 'new';
  page.value = 1;
  await fetchIntakes();
};

/** คืนกลุ่มกลับมาแล้วพาไปเปิดการจองใหม่ต่อทันที — ปุ่มที่ใช้บ่อยที่สุดของสองอัน */
const reopenAndPull = async (intake) => {
  try {
    await api.put(`/admin/intakes/${intake.id}`, { status: 'new' });
  } catch (e) {
    alert(e.response?.data?.message ?? 'เปิดกลุ่มนี้กลับมาไม่สำเร็จ');
    return;
  }
  detail.value = null;
  router.push({ name: 'admin-manual-booking', query: { intake: String(intake.id) } });
};

const archive = async (intake) => {
  await api.put(`/admin/intakes/${intake.id}`, { status: 'archived' });
  detail.value = null;
  await fetchIntakes();
};

const destroy = async (intake) => {
  if (!confirm('ลบข้อมูลลูกค้ากลุ่มนี้ทั้งหมด? กู้คืนไม่ได้')) return;
  await api.delete(`/admin/intakes/${intake.id}`);
  detail.value = null;
  await fetchIntakes();
};

/**
 * ส่งต่อไปหน้า "จองแทนลูกค้า" พร้อม id ของกลุ่ม — หน้านั้นดึงข้อมูลไปเติมฟอร์ม
 * ผู้โดยสารเอง แล้วส่ง intake_id กลับมาตอนบันทึกเพื่อปิดกลุ่มนี้ให้อัตโนมัติ
 */
const pullIntoBooking = (intake) => {
  router.push({ name: 'admin-manual-booking', query: { intake: String(intake.id) } });
};

/** หลายกลุ่ม = การจองใบเดียว ผู้โดยสารรวมกันทุกคน (หน้าปลายทางกรองชื่อซ้ำให้เอง) */
const pullSelectedIntoBooking = () => {
  if (!selectedIds.value.length) return;
  router.push({ name: 'admin-manual-booking', query: { intake: selectedIds.value.join(',') } });
};

/**
 * ข้อความพร้อมวางในแชท — ทีมงานส่งลิงก์นี้วันละหลายรอบ ถ้าคัดลอกได้แค่ URL
 * ก็ต้องพิมพ์คำอธิบายเองใหม่ทุกครั้ง
 *
 * ตั้งแต่ลิงก์กลุ่มจองและจ่ายเองได้ (IntakeBookingService) ข้อความต้องบอกว่า
 * "กรอกแล้วจองและชำระเงินต่อได้ทันที" ไม่ใช่ "ยังไม่ใช่การจอง รอทีมงานติดต่อกลับ"
 * แบบเดิม — ลูกค้าที่เชื่อข้อความเก่าจะนั่งรอทีมงานทั้งที่กดจองเองได้ แล้วที่นั่ง
 * ก็ถูกคนที่จองในแอปจ่ายตัดหน้าไป ถ้อยคำให้ตรงกับหน้าฟอร์ม (intake/form.blade.php)
 */
const linkMessage = (link) => {
  const lines = ['สวัสดีครับ 🙏'];

  if (link.trip_schedule_id) {
    lines.push('จองทริปนี้ได้ที่ลิงก์ด้านล่างเลยครับ กรอกข้อมูลผู้เดินทางแล้วชำระเงินต่อได้ทันที');
    lines.push('');
    lines.push(`🏔️ ${link.schedule_trip_title || 'ทริป'}`);
    const date = thaiShort(link.schedule_departure_date);
    if (date) lines.push(`📅 วันเดินทาง ${date}`);
  } else {
    lines.push('จองทริปได้ที่ลิงก์ด้านล่างเลยครับ เลือกทริปและวันเดินทางที่สนใจ กรอกข้อมูลผู้เดินทาง แล้วชำระเงินต่อได้ทันที');
  }

  // ลิงก์จอยทริปต้องพูดเรื่อง "ไม่มีรถรับ" ตั้งแต่ในแชท ไม่ใช่ให้ไปเจอในฟอร์ม —
  // ลูกค้าที่เข้าใจว่ามีรถมารับคือปัญหาที่แก้ตอนวันเดินทางไม่ได้แล้ว
  if (link.booking_type === 'join') {
    lines.push('🚗 รอบนี้เป็นแบบจอยทริป เดินทางไปเอง ไปเจอกันที่จุดหมาย ไม่มีรถของทริปไปรับนะครับ');
    if (link.schedule_join_trip_price) {
      lines.push(`💸 ค่าจอยทริป ${Number(link.schedule_join_trip_price).toLocaleString('th-TH')} บาท/ท่าน`);
    }
  } else if (link.booking_type === 'ask') {
    lines.push('🚐 ในลิงก์เลือกได้เลยว่าจะไปกับรถของทริป หรือจอยทริป (ขับไปเอง) ครับ');
  }

  lines.push('');
  lines.push(`👉 ${link.url}`);
  lines.push('');
  lines.push('วิธีจอง');
  lines.push('1. กรอกข้อมูลผู้เดินทาง ใช้เวลาประมาณ 2 นาที');
  lines.push('2. กด "จองและชำระเงิน" สแกน QR พร้อมเพย์ แล้วแนบสลิป');
  lines.push('3. ชำระเงินเรียบร้อย โหลดแอปลุยเลเขาเพื่อดูใบจองและ QR ขึ้นรถได้เลย');
  lines.push('');
  lines.push('👥 มากันหลายคน? กรอกเสร็จจะได้ลิงก์ไว้ส่งให้เพื่อนกรอกข้อมูลของตัวเอง รอให้ทุกคนกรอกครบก่อนแล้วค่อยกดจองครั้งเดียว ที่นั่งจะได้อยู่ด้วยกันครับ');

  return lines.join('\n');
};

const openQr = async (link) => {
  qr.value = { loading: true, url: link.url, label: link.label, svg: '' };
  try {
    const res = await api.get(`/admin/intake-links/${link.id}/qr`);
    qr.value = { loading: false, ...res.data.data };
  } catch (e) {
    qr.value = null;
    alert(e.response?.data?.message ?? 'สร้าง QR ไม่สำเร็จ');
  }
};

const qrFileName = () => `qr-${(qr.value.label || 'intake-link').replace(/\s+/g, '-')}.svg`;

const downloadQr = () => {
  const blob = new Blob([qr.value.svg], { type: 'image/svg+xml' });
  const href = URL.createObjectURL(blob);
  const anchor = document.createElement('a');
  anchor.href = href;
  anchor.download = qrFileName();
  anchor.click();
  URL.revokeObjectURL(href);
};

/** หน้าต่างแยกเพื่อไม่ให้ CSS ของหน้าแอดมินติดไปกับกระดาษ */
const printQr = () => {
  const win = openPendingTab('width=520,height=680');
  if (!win) {
    alert('เบราว์เซอร์บล็อกหน้าต่างใหม่ไว้ — อนุญาต popup ของเว็บนี้ก่อนนะครับ');
    return;
  }

  // ชื่อลิงก์/URL เป็นข้อความที่คนพิมพ์มา — escape ก่อนเขียนลงหน้าต่าง ส่วน svg เป็นรูป QR ที่หลังบ้านสร้าง
  win.document.write(`<!DOCTYPE html><html lang="th"><head><meta charset="utf-8">
    <title>${escapeHtml(qr.value.label || 'ลิงก์เก็บข้อมูลลูกค้า')}</title>
    <style>
      body { font-family: sans-serif; text-align: center; padding: 32px; }
      h1 { font-size: 20px; margin-bottom: 4px; }
      p { font-size: 12px; color: #555; word-break: break-all; }
      svg { width: 320px; height: 320px; }
    </style></head><body>
    <h1>${escapeHtml(qr.value.label || 'กรอกข้อมูลผู้เดินทาง')}</h1>
    <p>สแกนเพื่อกรอกข้อมูลผู้เดินทาง</p>
    ${qr.value.svg}
    <p>${escapeHtml(qr.value.url)}</p>
    </body></html>`);
  win.document.close();
  win.focus();
  win.print();
};

const copy = async (text, key) => {
  try {
    await navigator.clipboard.writeText(text);
    copiedKey.value = key;
    setTimeout(() => {
      if (copiedKey.value === key) copiedKey.value = null;
    }, 1800);
  } catch {
    prompt('คัดลอกลิงก์นี้:', text);
  }
};

const sourceLabel = (source) =>
  ({ line: 'LINE', facebook: 'Facebook', instagram: 'Instagram', other: 'อื่น ๆ' }[source] ?? source);

const formatMoney = (value) => `${Number(value || 0).toLocaleString('th-TH')} บาท`;

const formatDateTime = (value) => {
  if (!value) return '—';
  try {
    return new Date(value).toLocaleString('th-TH', {
      day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
    });
  } catch {
    return value;
  }
};

onMounted(() => {
  fetchAll();
  // มาจากปุ่มลัดบนแดชบอร์ด (?new=1) — กางฟอร์มสร้างลิงก์ไว้เลย
  if (route.query.new) showLinkForm.value = true;
});
</script>

<style scoped>
@import url('./admin-shared.css');

.heading-icon { color: var(--color-accent); font-size: 28px; }

/* คลาสตารางชุดเดียวกับหน้าตามเก็บวันเกิด — ยังไม่ได้อยู่ใน admin-shared.css */
.cell-sub { font-size: 12px; color: #6b7280; margin-top: 2px; }
.cell-sub .dot, .dot { margin: 0 5px; color: #d1d5db; }
.progress-pill {
  display: inline-block; font-size: 12px; font-weight: 800;
  color: #b45309; background: #fef3c7; padding: 3px 10px; border-radius: 999px;
}
.progress-pill.done { color: #065f46; background: #d1fae5; }
.btn-sm { font-size: 13px; padding: 7px 12px; }
.btn-secondary.btn-sm, .btn-danger.btn-sm, .btn-primary.btn-sm { margin-left: 6px; }
.btn-sm.icon-only { padding: 7px 9px; }
.link-actions, .intake-actions { text-align: right; white-space: nowrap; }
.link-actions .btn-sm, .intake-actions .btn-sm { vertical-align: middle; }

/* ── สลับระหว่าง "ของที่กรอกเข้ามา" กับ "ลิงก์" ─────────────────── */
.section-tabs {
  display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 16px; padding: 4px;
  background: #fff; border: 1px solid #e5e7eb; border-radius: 12px; width: fit-content; max-width: 100%;
}
.section-tab {
  display: inline-flex; align-items: center; gap: 7px; cursor: pointer;
  border: none; background: transparent; border-radius: 9px;
  padding: 9px 15px; font-size: 13.5px; font-weight: 700; color: #6b7280;
}
.section-tab:hover { color: #111827; }
.section-tab .material-symbols-rounded { font-size: 19px; }
.section-tab.active { background: #0f172a; color: #fff; }
.tab-num {
  display: inline-block; background: #f3f4f6; color: #4b5563;
  border-radius: 999px; padding: 0 7px; font-size: 11.5px; font-weight: 700;
}
.section-tab.active .tab-num { background: rgba(255, 255, 255, .18); color: #fff; }
.section-tab .tab-count { margin-left: 0; }

/* ── หัวการ์ดตาราง: หมวด + ค้นหา อยู่ในกล่องเดียวกับรายการ ─────── */
.card-toolbar {
  display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between;
  gap: 12px; padding: 14px 16px; border-bottom: 1px solid #f1f5f9;
}
.toolbar-search { flex: 0 1 300px; min-width: 200px; }

.panel {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 16px;
  margin-bottom: 16px;
}
.panel-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
.panel-head h2 { font-size: 15px; font-weight: 700; }
.panel-head p { font-size: 12.5px; color: #6b7280; margin-top: 2px; }
.head-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.head-actions .btn-sm { margin-left: 0; }

.link-form {
  display: flex; flex-direction: column; gap: 16px;
  background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px;
  padding: 14px; margin-bottom: 14px;
}
.form-block { display: flex; flex-direction: column; gap: 8px; }
.form-foot { flex-direction: row; flex-wrap: wrap; align-items: flex-end; gap: 12px; }
.block-label { font-size: 11px; font-weight: 700; color: #6b7280; }

/* ── เลือกชนิดลิงก์ ─────────────────────────────────────────────── */
.mode-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(240px, 100%), 1fr)); gap: 10px; }
.mode-card {
  display: flex; align-items: flex-start; gap: 10px; text-align: left; cursor: pointer;
  background: #fff; border: 1.5px solid #e5e7eb; border-radius: 10px; padding: 12px;
}
.mode-card:hover { border-color: #d1d5db; }
.mode-card.active { border-color: var(--color-accent); background: #f0fdf4; }
.mode-card > .material-symbols-rounded { font-size: 22px; color: #9ca3af; }
.mode-card.active > .material-symbols-rounded { color: var(--color-accent); }
.mode-text { display: flex; flex-direction: column; gap: 2px; }
.mode-text strong { font-size: 13.5px; color: #111827; }
.mode-text small { font-size: 11.5px; color: #6b7280; line-height: 1.4; }

/* ── ตัวเลือกรอบเดินทางแบบเห็นภาพ ───────────────────────────────── */
.picker-head { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
.picker-count { font-size: 11.5px; color: #9ca3af; }
.picker-filters { display: flex; flex-direction: column; gap: 8px; }
.search-box { position: relative; display: flex; align-items: center; }
.search-box > .material-symbols-rounded {
  position: absolute; left: 10px; font-size: 18px; color: #9ca3af; pointer-events: none;
}
.search-box input { width: 100%; padding-left: 34px; padding-right: 34px; }
.clear-search { position: absolute; right: 4px; }
.clear-search .material-symbols-rounded { font-size: 18px; color: #9ca3af; }

.month-strip { display: flex; flex-wrap: wrap; gap: 6px; }
.month-chip {
  display: inline-flex; align-items: center; gap: 5px; cursor: pointer;
  background: #fff; border: 1px solid #e5e7eb; border-radius: 999px;
  padding: 5px 11px; font-size: 12.5px; font-weight: 600; color: #4b5563;
}
.month-chip.active { background: var(--color-accent); border-color: var(--color-accent); color: #fff; }
.month-count { font-size: 11px; color: #9ca3af; }
.month-chip.active .month-count { color: rgba(255, 255, 255, .75); }

.schedule-grid {
  display: grid; grid-template-columns: repeat(auto-fill, minmax(min(268px, 100%), 1fr)); gap: 8px;
  max-height: 340px; overflow-y: auto; padding: 2px;
}
.sched-card {
  display: flex; align-items: center; gap: 10px; text-align: left; cursor: pointer;
  background: #fff; border: 1.5px solid #e5e7eb; border-radius: 10px; padding: 8px;
}
.sched-card:hover { border-color: #d1d5db; }
.sched-card.active { border-color: var(--color-accent); background: #f0fdf4; }
.sched-thumb {
  width: 46px; height: 46px; flex-shrink: 0; border-radius: 8px;
  object-fit: cover; background: #f3f4f6;
}
.sched-thumb.fallback {
  display: flex; align-items: center; justify-content: center; font-size: 22px; color: #9ca3af;
}
.sched-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.sched-body strong {
  font-size: 13px; color: #111827;
  overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.sched-date { display: flex; align-items: center; gap: 4px; font-size: 12px; color: var(--color-accent); font-weight: 600; }
.sched-date .material-symbols-rounded { font-size: 14px; }
.sched-meta { display: flex; align-items: center; gap: 6px; }
.seat-note { font-size: 11.5px; color: #6b7280; }
.seat-note.tight { color: #b45309; font-weight: 600; }
.sched-card .tick { font-size: 20px; color: #d1d5db; flex-shrink: 0; }
.sched-card.active .tick { color: var(--color-accent); }

/* ── รอบที่ลิงก์ผูกอยู่ ในตาราง ─────────────────────────────────── */
.sched-chip { display: flex; align-items: center; gap: 8px; }
.chip-thumb { width: 34px; height: 34px; flex-shrink: 0; border-radius: 7px; object-fit: cover; background: #f3f4f6; }
.chip-thumb.fallback { display: flex; align-items: center; justify-content: center; font-size: 18px; color: #9ca3af; }
.chip-text { display: flex; flex-direction: column; }
.sched-chip strong { font-size: 13px; }
.sched-chip.general strong { color: #6b7280; font-weight: 600; }
.link-url { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 11.5px; word-break: break-all; }
.link-name { display: flex; align-items: center; gap: 7px; flex-wrap: wrap; }
.type-chip {
  display: inline-block; padding: 2px 8px; border-radius: 999px;
  font-size: 11px; font-weight: 800; letter-spacing: .1px;
  background: #f1f5f9; color: #475569;
}
.type-chip.join { background: #fef3c7; color: #b45309; }
.type-chip.ask { background: #e0e7ff; color: #4338ca; }
.type-filter {
  border: 1px solid #e5e7eb; border-radius: 10px; background: #fff;
  padding: 9px 12px; font-size: 13px; font-weight: 600; color: #4b5563; cursor: pointer;
}
.mode-card.disabled { opacity: .5; cursor: not-allowed; }
.mode-card.disabled:hover { border-color: #e5e7eb; }
tr.inactive { opacity: .5; }

.filter-field { display: flex; flex-direction: column; gap: 4px; }
.filter-field label { font-size: 11px; font-weight: 700; color: #6b7280; }

.status-tabs { display: flex; gap: 6px; }
.status-tab {
  border: 1px solid #e5e7eb; background: #fff; border-radius: 999px;
  padding: 7px 14px; font-size: 13px; font-weight: 600; color: #4b5563; cursor: pointer;
}
.status-tab.active { background: var(--color-accent); border-color: var(--color-accent); color: #fff; }
.tab-count {
  display: inline-block; margin-left: 6px; background: #ef4444; color: #fff;
  border-radius: 999px; padding: 0 6px; font-size: 11px;
}

/* โน้ตยาวทำให้แถวสูงจนตารางยืด — เหลือบรรทัดเดียว เต็ม ๆ อยู่ใน "ดูข้อมูล" */
.note-line {
  font-size: 12px; color: #6b7280; margin-top: 4px; font-style: italic;
  max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}

.intake-scroll {
  max-height: min(68vh, 760px);
  overflow-y: auto;
  overscroll-behavior: contain;
}
.intake-scroll thead th {
  position: sticky;
  top: 0;
  z-index: 2;
  background: #FAFAFA;
  box-shadow: inset 0 -1px 0 #e5e7eb;
}
.failed-line {
  display: flex; align-items: center; gap: 4px; margin-top: 4px;
  font-size: 12px; font-weight: 600; color: #b45309;
}
.failed-line .material-symbols-rounded { font-size: 14px; }
.waiting { color: #b45309; }
.status-chip { font-size: 12px; font-weight: 600; color: #6b7280; }
.status-chip.booked { color: #047857; }
.status-chip.awaiting { color: #b45309; }
.status-chip.dead { color: #b91c1c; }
.empty-inline { font-size: 13px; color: #9ca3af; padding: 12px 2px; }

.drawer-backdrop {
  position: fixed; inset: 0; background: rgba(15, 23, 42, .45);
  display: flex; justify-content: flex-end; z-index: 60;
}
.drawer { width: min(460px, 100%); background: #fff; display: flex; flex-direction: column; }
.drawer-head {
  display: flex; align-items: flex-start; justify-content: space-between;
  gap: 12px; padding: 18px; border-bottom: 1px solid #e5e7eb;
}
.drawer-head h2 { font-size: 17px; font-weight: 700; }
.drawer-note { color: #b45309 !important; margin-top: 4px; }
.drawer-head p { font-size: 12.5px; color: #6b7280; margin-top: 2px; }
.drawer-body { flex: 1; overflow-y: auto; padding: 18px; }
.drawer-row { margin-bottom: 20px; }
.drawer-row > label { display: block; font-size: 11px; font-weight: 700; color: #6b7280; margin-bottom: 6px; }
.copy-row { display: flex; gap: 8px; }
.copy-row input { flex: 1; font-size: 12px; }
.note-box { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px; font-size: 13px; white-space: pre-wrap; }
.people { list-style: none; }
.people li {
  display: flex; align-items: center; justify-content: space-between; gap: 10px;
  padding: 10px 0; border-bottom: 1px solid #f3f4f6;
}
.consent { display: flex; align-items: center; gap: 4px; color: #047857; }
.consent .material-symbols-rounded { font-size: 14px; }
.pickup { display: flex; align-items: center; gap: 4px; color: #4b5563; }
.pickup .material-symbols-rounded { font-size: 14px; }
.seat { display: flex; align-items: center; gap: 4px; color: #4b5563; }
.seat .material-symbols-rounded { font-size: 14px; }
.seat.lost { color: #b91c1c; font-weight: 600; }
.rental { display: flex; align-items: center; gap: 4px; color: #0369a1; }
.rental .material-symbols-rounded { font-size: 14px; }
.doc { display: flex; align-items: center; gap: 4px; color: #92400e; }
.doc .material-symbols-rounded { font-size: 14px; }
.rentals { list-style: none; border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; }
.rentals li {
  display: flex; align-items: center; gap: 8px;
  padding: 9px 12px; font-size: 13px; border-bottom: 1px solid #f3f4f6;
}
.rentals li:last-child { border-bottom: none; }
.rentals .material-symbols-rounded { font-size: 16px; color: #0369a1; }
.rentals .rental-name { flex: 1; min-width: 0; }
.rentals .rental-qty { font-weight: 700; color: #0369a1; }
.rentals .rental-money { color: #6b7280; min-width: 72px; text-align: right; }
.rentals-total {
  display: flex; align-items: baseline; justify-content: space-between; gap: 10px;
  margin-top: 6px; font-size: 12px; color: #6b7280;
}
.rentals-total strong { font-size: 14px; color: #111827; }
.lead-chip {
  margin-left: 6px; font-size: 10.5px; font-weight: 700; color: #047857;
  background: #ecfdf5; border-radius: 999px; padding: 2px 7px;
}
.drawer-foot { display: flex; flex-wrap: wrap; gap: 8px; padding: 16px 18px; border-top: 1px solid #e5e7eb; }

/* ── QR ของลิงก์ ───────────────────────────────────────────────── */
.qr-backdrop { align-items: center; justify-content: center; }
.qr-modal { width: min(360px, 92vw); background: #fff; border-radius: 14px; overflow: hidden; }
.qr-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 16px; border-bottom: 1px solid #e5e7eb; }
.qr-head h2 { font-size: 16px; font-weight: 700; }
.qr-head p { font-size: 12.5px; color: #6b7280; margin-top: 2px; }
.qr-body { padding: 18px 16px; text-align: center; }
.qr-art { display: flex; justify-content: center; }
.qr-art :deep(svg) { width: 240px; height: 240px; }
.qr-url { margin-top: 10px; font-size: 11.5px; color: #6b7280; word-break: break-all; }
.qr-foot { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; padding: 14px 16px; border-top: 1px solid #e5e7eb; }
.qr-foot .btn-secondary.btn-sm, .qr-foot .btn-primary.btn-sm { margin-left: 0; }

/* ── แถบ "เลือกไว้กี่กลุ่ม" เหนือตาราง ─────────────────────────── */
.bulk-bar {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  padding: 12px 16px;
  border-bottom: 1px solid #bbf7d0;
  background: #f0fdf4;
}
.bulk-info { flex: 1; min-width: 220px; display: flex; flex-direction: column; gap: 2px; }
.bulk-info strong { font-size: 14px; color: #065f46; }
.bulk-info span { font-size: 12.5px; color: #047857; }
.bulk-warn { display: flex; align-items: center; gap: 4px; color: #b45309; }
.bulk-warn .material-symbols-rounded { font-size: 16px; }
.pick-col { width: 36px; text-align: center; }
.pick-col input { width: 16px; height: 16px; accent-color: #059669; cursor: pointer; }
.data-table tr.picked { background: #f0fdf4; }
</style>