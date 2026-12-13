<template>
  <div class="admin-page van-hires-page">
    <div class="page-header">
      <div>
        <h1 class="page-title"><span class="material-symbols-rounded">airport_shuttle</span> เหมารถตู้รายวัน</h1>
        <p class="page-subtitle">
          ลูกค้าส่งคำขอ → เช็กรถว่างแล้วยืนยันราคา (ปรับได้) → ลูกค้าจ่ายภายใน 24 ชม. (สลิปรอตรวจ / Beam ยืนยันเอง) → จัดรถ
          · จัดได้เฉพาะรถที่มีใบอนุญาตขนส่งและประกันครบ และไม่ติดงานอื่นในวันเดียวกัน
        </p>
      </div>
      <div class="head-actions">
        <button v-if="tab === 'packages'" class="btn-primary" @click="openPackage()">
          <span class="material-symbols-rounded">add</span> เพิ่มแพ็กเกจ
        </button>
      </div>
    </div>

    <div class="tab-row">
      <button :class="{ active: tab === 'hires' }" @click="tab = 'hires'">
        คำขอเหมารถ <span v-if="summary.attention" class="tab-badge">{{ summary.attention }}</span>
      </button>
      <button :class="{ active: tab === 'packages' }" @click="tab = 'packages'">แพ็กเกจที่ขาย</button>
    </div>

    <!-- ─── คำขอ ─── -->
    <template v-if="tab === 'hires'">
      <div class="summary-row">
        <button v-for="tile in tiles" :key="tile.key" class="summary-tile" :class="[`tone-${tile.tone}`, { active: filters.status === tile.key }]"
          @click="filters.status = tile.key; loadHires()">
          <span class="summary-label">{{ tile.label }}</span>
          <span class="summary-value">{{ tile.count }}</span>
        </button>
      </div>

      <div class="filters-bar">
        <select v-model="filters.status" @change="loadHires">
          <option value="attention">ต้องทำ</option>
          <option value="requested">รอยืนยันรถ</option>
          <option value="awaiting_payment">รอลูกค้าจ่าย</option>
          <option value="payment_review">สลิปรอตรวจ</option>
          <option value="unassigned">จ่ายแล้ว ยังไม่จัดรถ</option>
          <option value="upcoming">ยืนยันแล้ว (ยังไม่จบ)</option>
          <option value="completed">เสร็จแล้ว</option>
          <option value="closed">ปฏิเสธ/หมดเวลา/ยกเลิก</option>
          <option value="all">ทั้งหมด</option>
        </select>
        <div class="search-box">
          <span class="material-symbols-rounded">search</span>
          <input v-model="filters.q" placeholder="เลขใบ / ชื่อ / เบอร์ / ทะเบียน" @input="debouncedLoad" />
        </div>
      </div>

      <div v-if="loadingHires" class="loading-state"><div class="spinner"></div></div>
      <div v-else-if="!hires.length" class="empty-state">
        <span class="material-symbols-rounded">airport_shuttle</span>
        <p>ไม่มีคำขอในตัวกรองนี้</p>
      </div>

      <div v-else class="job-list">
        <article v-for="h in hires" :key="h.id" class="job-card" :class="{ urgent: needsAction(h) }">
          <header class="job-head">
            <span class="status-pill" :class="statusClass(h.status)">{{ statusLabel(h.status) }}</span>
            <span v-if="h.status === 'confirmed' && !h.assigned" class="status-pill st-warn">ยังไม่จัดรถ</span>
            <span v-if="h.refund_status === 'pending'" class="status-pill st-warn">รอโอนคืน ฿{{ money(h.refund_amount) }}</span>
            <span class="job-ref">{{ h.ref }}</span>
            <span class="job-when"><span class="material-symbols-rounded">event</span>{{ dateRange(h) }} · {{ h.start_time }} น.</span>
            <span class="job-price">฿{{ money(h.total_amount) }}<template v-if="h.total_amount_max">–{{ money(h.total_amount_max) }}</template></span>
          </header>

          <div class="job-route">
            <strong>{{ h.package_title }}</strong>
            <span>{{ h.vehicle_label }} × {{ h.days }} วัน (฿{{ money(h.price_per_day) }}<template v-if="h.price_per_day_max">–{{ money(h.price_per_day_max) }}</template>/วัน)<template v-if="h.overnight_nights"> + คนขับค้างคืน {{ h.overnight_nights }} คืน × ฿{{ money(h.overnight_fee) }}</template></span>
            <a v-if="h.pickup_lat" :href="`https://maps.google.com/?q=${h.pickup_lat},${h.pickup_lng}`" target="_blank" rel="noopener" class="map-link">
              <span class="material-symbols-rounded">map</span> {{ h.pickup_name }}
            </a>
          </div>
          <div class="job-meta">
            <span><span class="material-symbols-rounded">group</span>{{ h.passengers }} คน · กระเป๋า {{ h.luggage }}</span>
            <span><span class="material-symbols-rounded">call</span>{{ h.contact_name }} {{ h.contact_phone }}</span>
            <span v-if="h.customer"><span class="material-symbols-rounded">person</span>{{ h.customer.name }} {{ h.customer.email }}</span>
            <span v-if="h.payment_due_at && ['awaiting_payment'].includes(h.status)"><span class="material-symbols-rounded">timer</span>จ่ายภายใน {{ dateTime(h.payment_due_at) }}</span>
            <span v-if="h.payment_method"><span class="material-symbols-rounded">payments</span>{{ h.payment_method }}</span>
          </div>
          <p v-if="h.itinerary" class="job-note">แผนเที่ยว: {{ h.itinerary }}</p>
          <p v-if="h.note" class="job-note">หมายเหตุลูกค้า: {{ h.note }}</p>
          <p v-if="h.quote_note" class="job-note">โน้ตตอนยืนยันราคา: {{ h.quote_note }}</p>
          <p v-if="h.admin_note" class="job-note">โน้ตทีมงาน: {{ h.admin_note }}</p>
          <a v-if="h.status === 'payment_review' && h.slip_url" :href="h.slip_url" target="_blank" rel="noopener" class="slip-link">
            <img :src="h.slip_url" alt="สลิป" />
            <span>สลิป ฿{{ money(h.total_amount) }} · กดดูเต็ม</span>
          </a>

          <div v-if="h.assigned" class="job-assigned">
            <img v-if="h.vehicle_photos?.length" :src="h.vehicle_photos[0]" alt="รถ" class="assigned-thumb" />
            <img v-if="h.driver_photo" :src="h.driver_photo" alt="คนขับ" class="assigned-thumb round" />
            <span v-if="!h.vehicle_photos?.length && !h.driver_photo" class="material-symbols-rounded">airport_shuttle</span>
            {{ h.vehicle_plate }}<template v-if="h.vehicle_desc"> ({{ h.vehicle_desc }})</template> · {{ h.driver_name }} {{ h.driver_phone }}
            <template v-if="h.provider_name"> · {{ h.provider_name }}</template>
            <template v-if="h.provider_license_no"> · ใบอนุญาต {{ h.provider_license_no }}</template>
          </div>
          <p v-if="h.decline_reason" class="job-note">ปฏิเสธ: {{ h.decline_reason }}</p>
          <p v-if="h.cancel_reason && ['cancelled', 'expired'].includes(h.status)" class="job-note">ปิด: {{ h.cancel_reason }}</p>

          <footer class="job-actions">
            <template v-if="h.status === 'requested'">
              <button class="btn-primary sm" @click="openAccept(h)"><span class="material-symbols-rounded">check</span> รถว่าง ยืนยันราคา</button>
              <button class="btn-danger sm" @click="openReason(h, 'decline')">รถไม่ว่าง</button>
            </template>
            <template v-if="h.status === 'payment_review'">
              <button class="btn-primary sm" @click="act(h, 'approve-slip')"><span class="material-symbols-rounded">verified</span> เงินเข้าแล้ว</button>
              <button class="btn-danger sm" @click="openReason(h, 'reject-slip')">สลิปไม่ผ่าน</button>
            </template>
            <button v-if="h.status === 'awaiting_payment'" class="btn-secondary sm" @click="openReason(h, 'decline')">ยกเลิกราคา (รถไม่ว่างแล้ว)</button>
            <button v-if="h.status === 'confirmed'" class="btn-primary sm" @click="openAssign(h)">
              <span class="material-symbols-rounded">airport_shuttle</span> {{ h.assigned ? 'เปลี่ยนรถ' : 'จัดรถ' }}
            </button>
            <button class="btn-secondary sm" @click="copyShare(h)"><span class="material-symbols-rounded">content_copy</span> คัดลอกส่งคนขับ</button>
            <button class="btn-secondary sm" @click="openNote(h)">
              <span class="material-symbols-rounded">edit_note</span> ต้นทุน/โน้ต<template v-if="h.cost != null"> (฿{{ money(h.cost) }})</template>
            </button>
            <button v-if="h.status === 'confirmed' && h.assigned" class="btn-secondary sm" @click="act(h, 'complete')"><span class="material-symbols-rounded">task_alt</span> จบงาน</button>
            <button v-if="h.refund_status === 'pending'" class="btn-secondary sm" @click="openRefunded(h)"><span class="material-symbols-rounded">currency_exchange</span> โอนคืนแล้ว</button>
            <button v-if="['payment_review', 'confirmed'].includes(h.status)" class="btn-danger sm" @click="openCancel(h)">ยกเลิก</button>
            <button v-if="isAdmin && !h.deletion_problem" class="btn-danger sm" :disabled="saving" @click="removeHire(h)">
              <span class="material-symbols-rounded">delete</span> ลบ
            </button>
          </footer>
        </article>
      </div>
    </template>

    <!-- ─── แพ็กเกจ ─── -->
    <template v-else>
      <div v-if="loadingPackages" class="loading-state"><div class="spinner"></div></div>
      <div v-else-if="!packages.length" class="empty-state">
        <span class="material-symbols-rounded">add_road</span>
        <p>ยังไม่มีแพ็กเกจเหมารถ — เพิ่มแพ็กเกจแล้วลูกค้าเห็นที่หน้า /van-hire ทันที</p>
      </div>
      <div v-else class="service-list">
        <article v-for="p in packages" :key="p.id" class="service-card" :class="{ off: !p.is_active }">
          <img v-if="p.cover_image || p.vehicle_photos?.[0]" :src="p.cover_image || p.vehicle_photos[0]" alt="" class="pkg-thumb" />
          <div class="service-main">
            <h3>{{ p.title }}</h3>
            <p class="muted">{{ p.area || 'ทุกพื้นที่' }} · วันละ {{ p.hours_per_day }} ชม. · เหมา {{ p.min_days }}–{{ p.max_days }} วัน
              · ขอล่วงหน้า {{ p.min_days_ahead }} วัน<template v-if="p.overtime_per_hour"> · เกินเวลา ฿{{ money(p.overtime_per_hour) }}/ชม.</template>
              · <template v-if="p.driver_overnight_fee">คนขับค้างคืน ฿{{ money(p.driver_overnight_fee) }}/คืน</template><template v-else>ไม่คิดค่าค้างคืน</template>
              <template v-if="p.service_zone"> · มีเขตให้บริการ</template></p>
            <p class="muted">
              <span v-for="t in p.vehicle_tiers" :key="t.key" class="tier-chip">{{ t.label }} ≤{{ t.max_passengers }} คน ฿{{ money(t.price) }}<template v-if="t.price_max">–{{ money(t.price_max) }}</template>/วัน</span>
            </p>
            <p class="muted">
              รูปรถ {{ p.vehicle_photos?.length || 0 }} รูป · คนขับที่โชว์ {{ p.driver_ids?.length || 0 }} คน
              <template v-if="!p.vehicle_photos?.length"> — ยังไม่มีรูปรถ ลูกค้าจะไม่เห็นหน้าตารถ</template>
            </p>
          </div>
          <div class="service-side">
            <span v-if="!p.is_active" class="status-badge status-inactive">ปิดขาย</span>
            <span v-if="p.open_count" class="muted">{{ p.open_count }} ใบเปิดอยู่</span>
            <button class="btn-secondary sm" @click="openPackage(p)">แก้ไข</button>
            <button class="btn-danger sm" @click="removePackage(p)">ลบ</button>
          </div>
        </article>
      </div>
    </template>

    <!-- ─── ฟอร์มแพ็กเกจ ─── -->
    <div v-if="pkgForm" class="modal-overlay" @click.self="pkgForm = null">
      <div class="modal-card wide">
        <div class="modal-header">
          <h3>{{ pkgForm.id ? 'แก้ไขแพ็กเกจ' : 'เพิ่มแพ็กเกจเหมารถ' }}</h3>
          <button class="modal-close" @click="pkgForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-grid">
            <div class="form-group full-width"><label>ชื่อแพ็กเกจ (ลูกค้าเห็น)</label><input v-model="pkgForm.title" placeholder="เหมารถตู้เที่ยวเชียงใหม่ พร้อมคนขับ" /></div>
            <div class="form-group"><label>พื้นที่</label><input v-model="pkgForm.area" placeholder="เชียงใหม่" /></div>
            <div class="form-group"><label>จุดกลางแผนที่ (lat, lng)</label><input v-model="pkgForm.base_latlng" placeholder="18.7883, 98.9853" /></div>
            <div class="form-group"><label>ชั่วโมงต่อวัน</label><input v-model.number="pkgForm.hours_per_day" type="number" min="1" max="24" /></div>
            <div class="form-group"><label>ค่าเกินเวลา ฿/ชม. (จ่ายคนขับหน้างาน)</label><input v-model.number="pkgForm.overtime_per_hour" type="number" min="0" /></div>
            <div class="form-group"><label>ค่าค้างคืนคนขับ ฿/คืน (ว่าง = ไม่คิด)</label><input v-model.number="pkgForm.driver_overnight_fee" type="number" min="0" placeholder="500" /></div>
            <div class="form-group"><label>เหมาได้ตั้งแต่ (วัน)</label><input v-model.number="pkgForm.min_days" type="number" min="1" max="30" /></div>
            <div class="form-group"><label>ถึง (วัน)</label><input v-model.number="pkgForm.max_days" type="number" min="1" max="30" /></div>
            <div class="form-group"><label>ขอล่วงหน้าอย่างน้อย (วัน)</label><input v-model.number="pkgForm.min_days_ahead" type="number" min="0" max="60" /></div>
            <div class="form-group"><label>ลำดับ</label><input v-model.number="pkgForm.sort_order" type="number" min="0" /></div>
            <div class="form-group full-width">
              <label>รูปปก</label>
              <div class="url-upload">
                <input v-model="pkgForm.cover_image" placeholder="https://… หรือกดอัปโหลด" />
                <label class="btn-secondary sm upload-btn">
                  <span class="material-symbols-rounded">upload</span> {{ uploading.cover ? 'กำลังอัปโหลด...' : 'อัปโหลด' }}
                  <input type="file" accept="image/*" hidden :disabled="uploading.cover" @change="uploadCover" />
                </label>
              </div>
            </div>

            <div class="form-group full-width">
              <label>รูปรถ (ลูกค้าเห็นก่อนขอเหมา — ภายนอก ภายใน ที่นั่ง ที่วางกระเป๋า สูงสุด 12 รูป)</label>
              <div class="photo-grid">
                <div v-for="(url, i) in pkgForm.vehicle_photos" :key="url + i" class="photo-cell">
                  <img :src="url" alt="" />
                  <div class="photo-actions">
                    <button v-if="i > 0" type="button" title="เลื่อนขึ้นก่อน" @click="movePhoto(i, -1)"><span class="material-symbols-rounded">arrow_back</span></button>
                    <button type="button" title="ลบ" @click="pkgForm.vehicle_photos.splice(i, 1)"><span class="material-symbols-rounded">close</span></button>
                  </div>
                </div>
                <label v-if="pkgForm.vehicle_photos.length < 12" class="photo-add">
                  <span class="material-symbols-rounded">{{ uploading.vehicle ? 'hourglass_top' : 'add_photo_alternate' }}</span>
                  <span>{{ uploading.vehicle ? 'กำลังอัปโหลด...' : 'เพิ่มรูปรถ' }}</span>
                  <input type="file" accept="image/*" multiple hidden :disabled="uploading.vehicle" @change="uploadVehiclePhotos" />
                </label>
              </div>
            </div>

            <div class="form-group full-width">
              <label>คนขับที่โชว์ให้ลูกค้าเห็น (ลูกค้าเห็นแค่ชื่อต้น + รูป ไม่เห็นเบอร์ · รูปดึงจากทะเบียนคนขับ)</label>
              <p v-if="!options.drivers.length" class="muted">ยังไม่มีคนขับในทะเบียน</p>
              <div v-else class="driver-pick">
                <label v-for="d in options.drivers" :key="d.id" class="driver-chip"
                  :class="{ on: pkgForm.driver_ids.includes(d.id), off: !d.photo || d.is_active === false }"
                  :title="!d.photo ? 'ยังไม่มีรูป — เพิ่มรูปที่หน้าคนขับก่อน' : (d.is_active === false ? 'คนขับคนนี้ปิดใช้งานอยู่' : '')">
                  <input type="checkbox" :value="d.id" v-model="pkgForm.driver_ids" :disabled="!d.photo || d.is_active === false" />
                  <img v-if="d.photo" :src="d.photo" alt="" />
                  <span v-else class="material-symbols-rounded">person</span>
                  <span>{{ d.name }}</span>
                </label>
              </div>
            </div>
            <div class="form-group full-width"><label>รายละเอียด</label><textarea v-model="pkgForm.description" rows="2"></textarea></div>
            <div class="form-group"><label>ราคารวม (บรรทัดละข้อ)</label><textarea v-model="pkgForm.includes_text" rows="4" placeholder="น้ำมัน&#10;คนขับ&#10;ค่าทางด่วน"></textarea></div>
            <div class="form-group"><label>ไม่รวม (บรรทัดละข้อ)</label><textarea v-model="pkgForm.excludes_text" rows="4" placeholder="ค่าเข้าสถานที่&#10;ค่าอาหารคนขับ"></textarea></div>

            <div class="form-group full-width">
              <label>ราคาต่อวันตามขนาดรถ (ใส่ "ถึง ฿" ด้วยถ้าอยากโชว์เป็นช่วง เช่น 2,000–2,500 · ทีมงานยืนยันราคาสุดท้ายตอนรับคำขอ)</label>
              <div v-for="(t, i) in pkgForm.vehicle_tiers" :key="i" class="tier-row">
                <input v-model="t.label" placeholder="รถตู้ VIP 9 ที่นั่ง" />
                <input v-model.number="t.max_passengers" type="number" min="1" placeholder="นั่งได้ (คน)" />
                <input v-model.number="t.max_luggage" type="number" min="0" placeholder="กระเป๋าใหญ่ (ใบ)" />
                <input v-model.number="t.price" type="number" min="0" placeholder="฿/วัน" />
                <input v-model.number="t.price_max" type="number" min="0" placeholder="ถึง ฿ (ไม่บังคับ)" />
                <button class="btn-icon" @click="pkgForm.vehicle_tiers.splice(i, 1)"><span class="material-symbols-rounded">delete</span></button>
              </div>
              <button class="btn-secondary sm" @click="pkgForm.vehicle_tiers.push({ label: '', max_passengers: null, max_luggage: null, price: null, price_max: null })">
                <span class="material-symbols-rounded">add</span> เพิ่มขนาดรถ
              </button>
            </div>

            <div class="form-group full-width">
              <label>เขตที่รับลูกค้าได้ (ไม่วาด = รับทุกที่ ทีมงานดูเองตอนยืนยัน)</label>
              <AdminPickupZoneEditor v-model="pkgForm.service_zone" :center="baseCenter" />
            </div>
            <div class="form-group"><label class="inline"><input v-model="pkgForm.is_active" type="checkbox" /> เปิดขาย</label></div>
          </div>
          <p v-if="formError" class="form-error">{{ formError }}</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="pkgForm = null">ยกเลิก</button>
          <button class="btn-primary" :disabled="saving" @click="savePackage">{{ saving ? 'กำลังบันทึก...' : 'บันทึก' }}</button>
        </div>
      </div>
    </div>

    <!-- ─── ยืนยันราคา ─── -->
    <div v-if="acceptForm" class="modal-overlay" @click.self="acceptForm = null">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h3>ยืนยันรถว่าง {{ acceptForm.hire.ref }}</h3>
          <button class="modal-close" @click="acceptForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group">
            <label>ราคารวม ฿ (ตั้งต้น {{ acceptForm.hire.vehicle_label }} × {{ acceptForm.hire.days }} วัน<template v-if="acceptForm.hire.overnight_nights"> + ค่าค้างคืนคนขับ {{ acceptForm.hire.overnight_nights }} คืน</template><template v-if="acceptForm.hire.total_amount_max"> · ลูกค้าเห็นช่วง ฿{{ money(acceptForm.hire.total_amount) }}–{{ money(acceptForm.hire.total_amount_max) }}</template>)</label>
            <input v-model.number="acceptForm.total_amount" type="number" min="1" />
          </div>
          <div class="form-group">
            <label>โน้ตถึงลูกค้า (ถ้าปรับราคา บอกเหตุผล)</label>
            <textarea v-model="acceptForm.quote_note" rows="2" placeholder="รวมค่าทางด่วนและที่พักคนขับแล้ว"></textarea>
          </div>
          <p class="muted">ลูกค้าได้รับแจ้งทันที และมีเวลาจ่าย 24 ชม. (ไม่เกิน 6 ชม. ก่อนเวลารับ) เช็กว่ามีรถที่มีใบอนุญาตว่างจริงก่อนกด</p>
          <p v-if="formError" class="form-error">{{ formError }}</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="acceptForm = null">ยกเลิก</button>
          <button class="btn-primary" :disabled="saving" @click="saveAccept">ยืนยันและแจ้งลูกค้า</button>
        </div>
      </div>
    </div>

    <!-- ─── เหตุผล (ปฏิเสธ / สลิปไม่ผ่าน) ─── -->
    <div v-if="reasonForm" class="modal-overlay" @click.self="reasonForm = null">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h3>{{ reasonForm.action === 'decline' ? 'รถไม่ว่าง' : 'สลิปไม่ผ่าน' }} · {{ reasonForm.hire.ref }}</h3>
          <button class="modal-close" @click="reasonForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group">
            <label>เหตุผล (ลูกค้าเห็น)</label>
            <input v-model="reasonForm.reason" :placeholder="reasonForm.action === 'decline' ? 'รถเต็มช่วงวันที่ขอ ลองเลื่อนวันได้' : 'ยอดในสลิปไม่ตรง / สลิปซ้ำ'" />
          </div>
          <p v-if="formError" class="form-error">{{ formError }}</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="reasonForm = null">ยกเลิก</button>
          <button class="btn-danger" :disabled="saving || !reasonForm.reason.trim()" @click="saveReason">ยืนยัน</button>
        </div>
      </div>
    </div>

    <!-- ─── จัดรถ ─── -->
    <div v-if="assignForm" class="modal-overlay" @click.self="assignForm = null">
      <div class="modal-card">
        <div class="modal-header">
          <h3>จัดรถ {{ assignForm.hire.ref }}</h3>
          <button class="modal-close" @click="assignForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="check-row mb">
            <label><input v-model="assignForm.mode" type="radio" value="fleet" /> รถในทะเบียน</label>
            <label><input v-model="assignForm.mode" type="radio" value="partner" /> รถพาร์ทเนอร์</label>
          </div>
          <div v-if="assignForm.mode === 'fleet'" class="form-grid">
            <div class="form-group full-width">
              <label>รถ</label>
              <select v-model="assignForm.vehicle_id" @change="onVehicle">
                <option :value="null">— เลือกรถ —</option>
                <option v-for="v in options.vehicles" :key="v.id" :value="v.id" :disabled="!!v.problem">
                  {{ v.license_plate || v.name }} · {{ v.name }} ({{ v.capacity }} ที่){{ v.problem ? ' — ใช้ไม่ได้' : '' }}
                </option>
              </select>
              <small v-if="selectedVehicleProblem" class="warn">{{ selectedVehicleProblem }}</small>
            </div>
            <div class="form-group full-width">
              <label>คนขับ</label>
              <select v-model="assignForm.driver_id">
                <option :value="null">— คนขับประจำรถ —</option>
                <option v-for="d in options.drivers" :key="d.id" :value="d.id" :disabled="!!d.problem">
                  {{ d.name }} {{ d.phone }}{{ d.problem ? ' — ใบขับขี่ไม่ครบ' : '' }}
                </option>
              </select>
            </div>
            <p class="muted full-width">ระบบเช็กใบอนุญาต/ประกันถึงวันสุดท้ายของงาน และกันรถที่วิ่งทริป เหมา หรือรถรับส่งในช่วงเดียวกัน</p>
          </div>
          <div v-else class="form-grid">
            <div class="form-group"><label>ผู้ประกอบการรถ</label><input v-model="assignForm.provider_name" /></div>
            <div class="form-group"><label>เลขใบอนุญาตประกอบการขนส่ง</label><input v-model="assignForm.provider_license_no" /></div>
            <div class="form-group"><label>ทะเบียนรถ</label><input v-model="assignForm.vehicle_plate" /></div>
            <div class="form-group"><label>สี/รุ่นรถ</label><input v-model="assignForm.vehicle_desc" placeholder="ขาว · Toyota Commuter" /></div>
            <div class="form-group"><label>ชื่อคนขับ</label><input v-model="assignForm.driver_name" /></div>
            <div class="form-group"><label>เบอร์คนขับ</label><input v-model="assignForm.driver_phone" /></div>
          </div>
          <div class="form-grid photo-pair">
            <div class="form-group">
              <label>รูปรถคันนี้ {{ assignForm.mode === 'fleet' ? '(ไม่ใส่ = ใช้รูปในทะเบียนรถ)' : '(ลูกค้าเห็นรูปนี้)' }}</label>
              <div class="single-photo">
                <img v-if="assignForm.vehicle_photo" :src="assignForm.vehicle_photo" alt="" />
                <label class="btn-secondary sm upload-btn">
                  <span class="material-symbols-rounded">upload</span> {{ uploading.assignVehicle ? 'กำลังอัปโหลด...' : (assignForm.vehicle_photo ? 'เปลี่ยน' : 'อัปโหลด') }}
                  <input type="file" accept="image/*" hidden :disabled="uploading.assignVehicle" @change="(e) => uploadAssignPhoto(e, 'vehicle_photo', 'assignVehicle')" />
                </label>
                <button v-if="assignForm.vehicle_photo" type="button" class="btn-icon" title="เอาออก" @click="assignForm.vehicle_photo = ''"><span class="material-symbols-rounded">close</span></button>
              </div>
            </div>
            <div class="form-group">
              <label>รูปคนขับ {{ assignForm.mode === 'fleet' ? '(ไม่ใส่ = ใช้รูปในทะเบียนคนขับ)' : '(ลูกค้าเห็นรูปนี้)' }}</label>
              <div class="single-photo">
                <img v-if="assignForm.driver_photo" :src="assignForm.driver_photo" alt="" class="round" />
                <label class="btn-secondary sm upload-btn">
                  <span class="material-symbols-rounded">upload</span> {{ uploading.assignDriver ? 'กำลังอัปโหลด...' : (assignForm.driver_photo ? 'เปลี่ยน' : 'อัปโหลด') }}
                  <input type="file" accept="image/*" hidden :disabled="uploading.assignDriver" @change="(e) => uploadAssignPhoto(e, 'driver_photo', 'assignDriver')" />
                </label>
                <button v-if="assignForm.driver_photo" type="button" class="btn-icon" title="เอาออก" @click="assignForm.driver_photo = ''"><span class="material-symbols-rounded">close</span></button>
              </div>
            </div>
          </div>
          <p class="muted">ลูกค้าจะได้รับแจ้งทะเบียนรถและเบอร์คนขับทันที พร้อมเห็นรูปรถและรูปคนขับในใบเหมา</p>
          <p v-if="formError" class="form-error">{{ formError }}</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="assignForm = null">ยกเลิก</button>
          <button class="btn-primary" :disabled="saving" @click="saveAssign">บันทึกและแจ้งลูกค้า</button>
        </div>
      </div>
    </div>

    <!-- ─── ยกเลิก ─── -->
    <div v-if="cancelForm" class="modal-overlay" @click.self="cancelForm = null">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h3>ยกเลิก {{ cancelForm.hire.ref }}</h3>
          <button class="modal-close" @click="cancelForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group"><label>เหตุผล (ลูกค้าเห็น)</label><input v-model="cancelForm.reason" placeholder="รถเสีย หาคันแทนไม่ได้" /></div>
          <div class="form-group">
            <label>ยอดโอนคืน ฿ (ทีมงานยกเลิก = คืนเต็มเป็นค่าตั้งต้น)</label>
            <input v-model.number="cancelForm.refund_amount" type="number" min="0" />
          </div>
          <p class="muted">เงินอยู่ในบัญชีบริษัท — โอนคืนเองแล้วกด "โอนคืนแล้ว" ที่ใบนี้</p>
          <p v-if="formError" class="form-error">{{ formError }}</p>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="cancelForm = null">ไม่ยกเลิก</button>
          <button class="btn-danger" :disabled="saving || !cancelForm.reason.trim()" @click="saveCancel">ยืนยันยกเลิก</button>
        </div>
      </div>
    </div>

    <!-- ─── ต้นทุน/โน้ต ─── -->
    <div v-if="noteForm" class="modal-overlay" @click.self="noteForm = null">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h3>ต้นทุนและโน้ตทีมงาน</h3>
          <button class="modal-close" @click="noteForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group"><label>ต้นทุน (ค่าเช่าพาร์ทเนอร์/น้ำมัน/คนขับ) ฿</label><input v-model.number="noteForm.cost" type="number" min="0" /></div>
          <div class="form-group"><label>โน้ต (ลูกค้าไม่เห็น)</label><textarea v-model="noteForm.admin_note" rows="3"></textarea></div>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="noteForm = null">ยกเลิก</button>
          <button class="btn-primary" :disabled="saving" @click="saveNote">บันทึก</button>
        </div>
      </div>
    </div>

    <!-- ─── โอนคืนแล้ว ─── -->
    <div v-if="refundForm" class="modal-overlay" @click.self="refundForm = null">
      <div class="modal-card modal-sm">
        <div class="modal-header">
          <h3>โอนคืน ฿{{ money(refundForm.hire.refund_amount) }} แล้ว</h3>
          <button class="modal-close" @click="refundForm = null"><span class="material-symbols-rounded">close</span></button>
        </div>
        <div class="modal-body">
          <div class="form-group"><label>โน้ต (ธนาคาร/เวลาโอน)</label><input v-model="refundForm.note" placeholder="โอนเข้า กสิกร 14:20" /></div>
        </div>
        <div class="modal-footer">
          <button class="btn-secondary" @click="refundForm = null">ยกเลิก</button>
          <button class="btn-primary" :disabled="saving" @click="saveRefunded">บันทึกและแจ้งลูกค้า</button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../../lib/axios';
import { useAuthStore } from '../../stores/auth';
import { useToast } from '../../lib/toast';
import AdminPickupZoneEditor from '../../components/AdminPickupZoneEditor.vue';
import './admin-shared.css';

/**
 * เหมารถตู้พร้อมคนขับรายวัน (VanHireService)
 * แท็บคำขอ = ยืนยันราคา/ปฏิเสธ/ตรวจสลิป/จัดรถ/ยกเลิก/โอนคืน · แท็บแพ็กเกจ = ราคาต่อวันตามขนาดรถ เขตให้บริการ
 */
const toast = useToast();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
// ลบคำขอได้เฉพาะแอดมิน (เซิร์ฟเวอร์กันด้วย role:admin) และเฉพาะใบที่จบแล้ว — h.deletion_problem = null
const isAdmin = computed(() => (auth.user?.roles || []).map((r) => (typeof r === 'string' ? r : r.name)).includes('admin'));

const tab = ref('hires');
const hires = ref([]);
const packages = ref([]);
const summary = ref({});
const options = ref({ vehicles: [], drivers: [] });
const loadingHires = ref(true);
const loadingPackages = ref(true);
const filters = reactive({ status: 'attention', q: '' });

const pkgForm = ref(null);
const acceptForm = ref(null);
const reasonForm = ref(null);
const assignForm = ref(null);
const uploading = reactive({ cover: false, vehicle: false, assignVehicle: false, assignDriver: false });
const cancelForm = ref(null);
const noteForm = ref(null);
const refundForm = ref(null);
const saving = ref(false);
const formError = ref('');

const tiles = computed(() => [
  { key: 'attention', label: 'ต้องทำทั้งหมด', tone: 'amber', count: summary.value.attention ?? 0 },
  { key: 'requested', label: 'รอยืนยันรถ', tone: 'amber', count: summary.value.requested ?? 0 },
  { key: 'payment_review', label: 'สลิปรอตรวจ', tone: 'amber', count: summary.value.payment_review ?? 0 },
  { key: 'unassigned', label: 'จ่ายแล้ว ยังไม่จัดรถ', tone: 'green', count: summary.value.unassigned ?? 0 },
]);

const baseCenter = computed(() => {
  const [lat, lng] = parseLatLng(pkgForm.value?.base_latlng);
  return lat != null ? [lat, lng] : null;
});

const selectedVehicleProblem = computed(() => {
  const v = options.value.vehicles.find((x) => x.id === assignForm.value?.vehicle_id);
  return v?.problem || '';
});

function money(n) {
  return Number(n || 0).toLocaleString();
}

function fmtDate(d) {
  return d ? new Date(`${d}T12:00:00`).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' }) : '';
}

function dateRange(h) {
  return h.days > 1 ? `${fmtDate(h.start_date)} – ${fmtDate(h.end_date)}` : fmtDate(h.start_date);
}

function dateTime(iso) {
  return iso ? new Date(iso).toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';
}

function statusLabel(s) {
  return {
    requested: 'รอยืนยันรถ', awaiting_payment: 'รอลูกค้าจ่าย', payment_review: 'สลิปรอตรวจ', confirmed: 'ยืนยันแล้ว',
    completed: 'เสร็จแล้ว', declined: 'ปฏิเสธ', expired: 'หมดเวลา', cancelled: 'ยกเลิก',
  }[s] || s;
}

function statusClass(s) {
  return {
    requested: 'st-warn', payment_review: 'st-warn', awaiting_payment: 'st-wait', confirmed: 'st-ok', completed: 'st-done',
  }[s] || 'st-off';
}

function needsAction(h) {
  return ['requested', 'payment_review'].includes(h.status) || (h.status === 'confirmed' && !h.assigned) || h.refund_status === 'pending';
}

function parseLatLng(text) {
  const parts = String(text || '').split(',').map((p) => Number(p.trim()));
  return parts.length === 2 && parts.every((n) => Number.isFinite(n)) && String(text).trim() ? parts : [null, null];
}

let timer = null;
function debouncedLoad() {
  clearTimeout(timer);
  timer = setTimeout(loadHires, 350);
}

async function loadHires() {
  loadingHires.value = true;
  try {
    const res = await api.get('/admin/van-hires', { params: { status: filters.status, q: filters.q } });
    hires.value = res.data.data.items;
    summary.value = res.data.data.summary;
  } catch (e) {
    toast.error(e?.response?.data?.message || 'โหลดคำขอไม่สำเร็จ');
  } finally {
    loadingHires.value = false;
  }
}

async function loadPackages() {
  loadingPackages.value = true;
  try {
    const res = await api.get('/admin/van-hire-packages');
    packages.value = res.data.data;
  } catch (e) {
    toast.error(e?.response?.data?.message || 'โหลดแพ็กเกจไม่สำเร็จ');
  } finally {
    loadingPackages.value = false;
  }
}

function openPackage(p = null) {
  formError.value = '';
  pkgForm.value = p
    ? {
      ...p,
      base_latlng: p.base_lat != null ? `${p.base_lat}, ${p.base_lng}` : '',
      vehicle_tiers: p.vehicle_tiers.map((t) => ({ ...t })),
      includes_text: (p.includes || []).join('\n'),
      excludes_text: (p.excludes || []).join('\n'),
      service_zone: p.service_zone || [],
      vehicle_photos: [...(p.vehicle_photos || [])],
      driver_ids: [...(p.driver_ids || [])],
    }
    : {
      title: '', description: '', area: '', base_latlng: '', hours_per_day: 10, overtime_per_hour: null, driver_overnight_fee: 500,
      min_days: 1, max_days: 7, min_days_ahead: 2, sort_order: 0, cover_image: '', is_active: true,
      includes_text: 'น้ำมัน\nคนขับ', excludes_text: 'ค่าทางด่วน\nค่าเข้าสถานที่', service_zone: [],
      vehicle_tiers: [{ label: 'รถตู้ VIP 9 ที่นั่ง', max_passengers: 9, max_luggage: 8, price: null, price_max: null }],
      vehicle_photos: [], driver_ids: [],
    };
  loadOptions();
}

/** ตัวเลือกรถ/คนขับจากทะเบียน (ใช้ทั้งฟอร์มแพ็กเกจและฟอร์มจัดรถ) */
async function loadOptions(date = null) {
  try {
    const res = await api.get('/admin/transfers/options', { params: date ? { date } : {} });
    options.value = res.data.data;
  } catch {
    // ฟอร์มยังใช้ได้ แค่ไม่มีตัวเลือก
  }
}

async function uploadImage(file) {
  const fd = new FormData();
  fd.append('file', file);
  const res = await api.post('/admin/upload-image', fd);
  return res.data.data.url;
}

async function uploadCover(e) {
  const file = e.target.files?.[0];
  if (!file) return;
  uploading.cover = true;
  try {
    pkgForm.value.cover_image = await uploadImage(file);
  } catch (err) {
    toast.error(err?.response?.data?.message || 'อัปโหลดรูปไม่สำเร็จ');
  } finally {
    uploading.cover = false;
    e.target.value = '';
  }
}

async function uploadVehiclePhotos(e) {
  const files = Array.from(e.target.files || []);
  if (!files.length) return;
  uploading.vehicle = true;
  let failed = 0;
  try {
    for (const file of files) {
      if (pkgForm.value.vehicle_photos.length >= 12) break;
      try {
        pkgForm.value.vehicle_photos.push(await uploadImage(file));
      } catch {
        failed++;
      }
    }
    if (failed) toast.error(`อัปโหลดไม่สำเร็จ ${failed} รูป`);
  } finally {
    uploading.vehicle = false;
    e.target.value = '';
  }
}

function movePhoto(i, dir) {
  const list = pkgForm.value.vehicle_photos;
  const j = i + dir;
  if (j < 0 || j >= list.length) return;
  [list[i], list[j]] = [list[j], list[i]];
}

async function uploadAssignPhoto(e, field, flag) {
  const file = e.target.files?.[0];
  if (!file) return;
  uploading[flag] = true;
  try {
    assignForm.value[field] = await uploadImage(file);
  } catch (err) {
    toast.error(err?.response?.data?.message || 'อัปโหลดรูปไม่สำเร็จ');
  } finally {
    uploading[flag] = false;
    e.target.value = '';
  }
}

async function savePackage() {
  const f = pkgForm.value;
  const [lat, lng] = parseLatLng(f.base_latlng);
  const lines = (text) => String(text || '').split('\n').map((l) => l.trim()).filter(Boolean);
  saving.value = true;
  formError.value = '';
  try {
    const payload = {
      title: f.title, description: f.description || null, area: f.area || null,
      base_lat: lat, base_lng: lng, hours_per_day: f.hours_per_day,
      overtime_per_hour: f.overtime_per_hour === '' ? null : f.overtime_per_hour,
      driver_overnight_fee: f.driver_overnight_fee === '' || f.driver_overnight_fee == null ? null : f.driver_overnight_fee,
      min_days: f.min_days, max_days: f.max_days, min_days_ahead: f.min_days_ahead, sort_order: f.sort_order || 0,
      cover_image: f.cover_image || null, is_active: f.is_active,
      vehicle_photos: f.vehicle_photos, driver_ids: f.driver_ids,
      includes: lines(f.includes_text), excludes: lines(f.excludes_text),
      vehicle_tiers: f.vehicle_tiers
        .filter((t) => t.label && t.max_passengers && t.price !== null && t.price !== '')
        .map((t) => ({ ...t, price_max: t.price_max === '' || t.price_max == null ? null : t.price_max })),
      service_zone: f.service_zone?.length >= 3 ? f.service_zone : null,
    };
    if (f.id) await api.put(`/admin/van-hire-packages/${f.id}`, payload);
    else await api.post('/admin/van-hire-packages', payload);
    pkgForm.value = null;
    toast.success('บันทึกแพ็กเกจแล้ว');
    loadPackages();
  } catch (e) {
    formError.value = e?.response?.data?.message || 'บันทึกไม่สำเร็จ';
  } finally {
    saving.value = false;
  }
}

async function removePackage(p) {
  if (!confirm(`ลบแพ็กเกจ "${p.title}"? (มีคำขอแล้วจะปิดขายแทน)`)) return;
  try {
    const res = await api.delete(`/admin/van-hire-packages/${p.id}`);
    toast.success(res.data.message);
    loadPackages();
  } catch (e) {
    toast.error(e?.response?.data?.message || 'ลบไม่สำเร็จ');
  }
}

async function removeHire(h) {
  if (!confirm(`ลบคำขอ ${h.ref} (${h.contact_name}) ทิ้งถาวร? ข้อมูลและสลิปของใบนี้จะหายไป กู้คืนไม่ได้`)) return;
  saving.value = true;
  try {
    const res = await api.delete(`/admin/van-hires/${h.id}`);
    toast.success(res.data.message);
    loadHires();
  } catch (e) {
    toast.error(e?.response?.data?.message || 'ลบไม่สำเร็จ');
  } finally {
    saving.value = false;
  }
}

async function post(h, action, body = {}, done = '') {
  saving.value = true;
  formError.value = '';
  try {
    const res = await api.post(`/admin/van-hires/${h.id}/${action}`, body);
    toast.success(done || res.data.message);
    loadHires();
    return true;
  } catch (e) {
    formError.value = e?.response?.data?.message || 'ทำรายการไม่สำเร็จ';
    toast.error(formError.value);
    return false;
  } finally {
    saving.value = false;
  }
}

async function act(h, action) {
  await post(h, action);
}

function openAccept(h) {
  formError.value = '';
  acceptForm.value = { hire: h, total_amount: h.total_amount, quote_note: '' };
}

async function saveAccept() {
  const f = acceptForm.value;
  if (await post(f.hire, 'accept', { total_amount: f.total_amount, quote_note: f.quote_note || null })) acceptForm.value = null;
}

function openReason(h, action) {
  formError.value = '';
  reasonForm.value = { hire: h, action, reason: '' };
}

async function saveReason() {
  const f = reasonForm.value;
  if (await post(f.hire, f.action, { reason: f.reason })) reasonForm.value = null;
}

async function openAssign(h) {
  formError.value = '';
  await loadOptions(h.end_date);
  assignForm.value = {
    hire: h,
    mode: h.provider_name ? 'partner' : 'fleet',
    vehicle_id: h.vehicle_id,
    driver_id: h.driver_id,
    provider_name: h.provider_name || '',
    provider_license_no: h.provider_license_no || '',
    vehicle_plate: h.vehicle_id ? '' : (h.vehicle_plate || ''),
    vehicle_desc: h.vehicle_id ? '' : (h.vehicle_desc || ''),
    driver_name: h.vehicle_id ? '' : (h.driver_name || ''),
    driver_phone: h.vehicle_id ? '' : (h.driver_phone || ''),
    vehicle_photo: h.assigned_vehicle_photo || '',
    driver_photo: h.assigned_driver_photo || '',
  };
}

function onVehicle() {
  const v = options.value.vehicles.find((x) => x.id === assignForm.value.vehicle_id);
  if (v?.driver_id && !assignForm.value.driver_id) assignForm.value.driver_id = v.driver_id;
}

async function saveAssign() {
  const f = assignForm.value;
  const photos = { vehicle_photo: f.vehicle_photo || null, driver_photo: f.driver_photo || null };
  const payload = f.mode === 'fleet'
    ? { vehicle_id: f.vehicle_id, driver_id: f.driver_id, ...photos }
    : {
      provider_name: f.provider_name, provider_license_no: f.provider_license_no, vehicle_plate: f.vehicle_plate,
      vehicle_desc: f.vehicle_desc, driver_name: f.driver_name, driver_phone: f.driver_phone, ...photos,
    };
  if (await post(f.hire, 'assign', payload)) assignForm.value = null;
}

function openCancel(h) {
  formError.value = '';
  const paid = h.paid_amount > 0 ? h.paid_amount : h.total_amount;
  cancelForm.value = { hire: h, reason: '', refund_amount: paid };
}

async function saveCancel() {
  const f = cancelForm.value;
  if (await post(f.hire, 'cancel', { reason: f.reason, refund_amount: f.refund_amount })) cancelForm.value = null;
}

function openRefunded(h) {
  refundForm.value = { hire: h, note: '' };
}

async function saveRefunded() {
  const f = refundForm.value;
  if (await post(f.hire, 'refunded', { note: f.note || null })) refundForm.value = null;
}

function openNote(h) {
  noteForm.value = { hire: h, cost: h.cost, admin_note: h.admin_note || '' };
}

async function saveNote() {
  saving.value = true;
  try {
    await api.put(`/admin/van-hires/${noteForm.value.hire.id}`, { cost: noteForm.value.cost === '' ? null : noteForm.value.cost, admin_note: noteForm.value.admin_note });
    noteForm.value = null;
    loadHires();
  } catch (e) {
    toast.error(e?.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    saving.value = false;
  }
}

async function copyShare(h) {
  try {
    await navigator.clipboard.writeText(h.share_text);
    toast.success('คัดลอกแล้ว — วางใน LINE ส่งคนขับได้เลย');
  } catch {
    toast.error('คัดลอกไม่สำเร็จ');
  }
}

watch(tab, (t) => {
  if (t === 'packages' && loadingPackages.value) loadPackages();
});

onMounted(async () => {
  loadHires();
  await loadPackages();
  if (route.query.tab === 'packages') tab.value = 'packages';
  // ลิงก์จากหน้า "บริการรถตู้": ?tab=packages&new=1 เปิดฟอร์มเพิ่ม, &edit=<id> เปิดฟอร์มแก้ไข
  if (route.query.new) openPackage();
  else if (route.query.edit) {
    const hit = packages.value.find((x) => String(x.id) === String(route.query.edit));
    if (hit) openPackage(hit);
  }
  if (route.query.new || route.query.edit) {
    const { new: _n, edit: _e, ...rest } = route.query;
    router.replace({ query: rest });
  }
});
</script>

<style scoped>
.head-actions { display: flex; gap: 8px; }
.tab-row { display: flex; gap: 6px; margin-bottom: 16px; border-bottom: 1px solid #e5e7eb; }
.tab-row button { padding: 10px 16px; font-weight: 700; color: #6b7280; border-bottom: 2px solid transparent; display: flex; align-items: center; gap: 6px; }
.tab-row button.active { color: #2d7a4f; border-color: #2d7a4f; }
.tab-badge { background: #f59e0b; color: #fff; border-radius: 999px; font-size: 11px; padding: 1px 7px; }
.summary-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 10px; margin-bottom: 14px; }
.summary-tile { text-align: left; padding: 12px 14px; border-radius: 12px; border: 1px solid #e5e7eb; background: #fff; display: flex; flex-direction: column; gap: 2px; }
.summary-tile.active { border-color: #2d7a4f; box-shadow: 0 0 0 2px rgba(45, 122, 79, 0.15); }
.summary-label { font-size: 12px; color: #6b7280; font-weight: 600; }
.summary-value { font-size: 18px; font-weight: 800; color: #111827; }
.tone-amber .summary-value { color: #b45309; }
.tone-green .summary-value { color: #15803d; }
.filters-bar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.filters-bar select { padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; }
.job-list, .service-list { display: flex; flex-direction: column; gap: 10px; margin-top: 12px; }
.job-card, .service-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 14px 16px; }
.job-card.urgent { border-left: 4px solid #f59e0b; }
.job-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.job-ref { font-weight: 800; font-family: ui-monospace, monospace; font-size: 13px; }
.job-when { display: inline-flex; align-items: center; gap: 4px; font-weight: 700; }
.job-when .material-symbols-rounded { font-size: 18px; color: #2d7a4f; }
.job-price { margin-left: auto; font-weight: 800; }
.job-route { margin-top: 8px; display: flex; flex-wrap: wrap; gap: 4px 12px; align-items: center; font-size: 14px; }
.map-link { display: inline-flex; align-items: center; gap: 2px; color: #2563eb; font-size: 13px; }
.map-link .material-symbols-rounded { font-size: 16px; }
.job-meta { margin-top: 6px; display: flex; flex-wrap: wrap; gap: 4px 16px; font-size: 13px; color: #4b5563; }
.job-meta span { display: inline-flex; align-items: center; gap: 4px; }
.job-meta .material-symbols-rounded { font-size: 16px; color: #9ca3af; }
.job-note { margin-top: 6px; font-size: 13px; color: #6b7280; white-space: pre-line; }
.slip-link { margin-top: 8px; display: inline-flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 700; color: #2563eb; }
.slip-link img { width: 64px; height: 84px; object-fit: cover; border-radius: 8px; border: 1px solid #e5e7eb; }
.pkg-thumb { width: 84px; height: 64px; border-radius: 10px; object-fit: cover; flex: none; }
.assigned-thumb { width: 28px; height: 28px; border-radius: 6px; object-fit: cover; flex: none; }
.assigned-thumb.round { border-radius: 999px; }
.url-upload { display: flex; gap: 8px; align-items: center; }
.url-upload input { flex: 1; }
.upload-btn { display: inline-flex; align-items: center; gap: 4px; cursor: pointer; white-space: nowrap; }
.photo-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(110px, 1fr)); gap: 8px; }
.photo-cell { position: relative; aspect-ratio: 4 / 3; border-radius: 10px; overflow: hidden; border: 1px solid #e5e7eb; }
.photo-cell img { width: 100%; height: 100%; object-fit: cover; display: block; }
.photo-actions { position: absolute; top: 4px; right: 4px; display: flex; gap: 4px; }
.photo-actions button { width: 24px; height: 24px; border-radius: 999px; background: rgba(17, 24, 39, 0.65); color: #fff; display: flex; align-items: center; justify-content: center; }
.photo-actions .material-symbols-rounded { font-size: 16px; }
.photo-add { aspect-ratio: 4 / 3; border: 1.5px dashed #cbd5e1; border-radius: 10px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 2px; color: #6b7280; font-size: 12px; font-weight: 700; cursor: pointer; }
.photo-add:hover { border-color: #2d7a4f; color: #2d7a4f; }
.driver-pick { display: flex; flex-wrap: wrap; gap: 8px; }
.driver-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px 4px 4px; border: 1px solid #e5e7eb; border-radius: 999px; font-size: 13px; font-weight: 600; cursor: pointer; background: #fff; }
.driver-chip input { display: none; }
.driver-chip img, .driver-chip .material-symbols-rounded { width: 28px; height: 28px; border-radius: 999px; object-fit: cover; background: #f3f4f6; display: flex; align-items: center; justify-content: center; font-size: 18px; color: #9ca3af; }
.driver-chip.on { border-color: #2d7a4f; background: #f0fdf4; color: #166534; }
.driver-chip.off { opacity: 0.5; cursor: not-allowed; }
.photo-pair { margin-top: 12px; }
.single-photo { display: flex; align-items: center; gap: 8px; }
.single-photo img { width: 56px; height: 56px; border-radius: 10px; object-fit: cover; border: 1px solid #e5e7eb; }
.single-photo img.round { border-radius: 999px; }
.job-assigned { margin-top: 8px; display: flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 700; color: #166534; background: #f0fdf4; border-radius: 8px; padding: 6px 10px; }
.job-actions { margin-top: 10px; display: flex; flex-wrap: wrap; gap: 6px; }
.sm { padding: 6px 10px !important; font-size: 13px !important; }
.status-pill { font-size: 12px; font-weight: 800; padding: 3px 10px; border-radius: 999px; background: #f3f4f6; color: #4b5563; }
.st-warn { background: #fef3c7; color: #92400e; }
.st-wait { background: #e0f2fe; color: #075985; }
.st-ok { background: #dcfce7; color: #166534; }
.st-done { background: #f3f4f6; color: #4b5563; }
.st-off { background: #fee2e2; color: #991b1b; }
.service-card { display: flex; gap: 12px; justify-content: space-between; }
.service-card.off { opacity: 0.6; }
.service-card h3 { font-size: 16px; font-weight: 800; margin: 4px 0; }
.service-side { display: flex; flex-direction: column; gap: 6px; align-items: flex-end; }
.tier-chip { display: inline-block; margin: 2px 6px 2px 0; padding: 1px 8px; background: #f3f4f6; border-radius: 6px; }
.muted { font-size: 13px; color: #6b7280; }
.modal-card.wide { max-width: 860px; }
.tier-row { display: grid; grid-template-columns: 2fr 1fr 1fr 1fr 1fr auto; gap: 6px; margin-bottom: 6px; }
.check-row label, label.inline { font-weight: 500; display: inline-flex; gap: 6px; align-items: center; font-size: 14px; }
.check-row { display: flex; gap: 14px; flex-wrap: wrap; }
.mb { margin-bottom: 12px; }
.warn { color: #b45309; font-size: 12px; }
.form-error { margin-top: 10px; color: #dc2626; font-size: 13px; font-weight: 600; }
.full-width { grid-column: 1 / -1; }
@media (max-width: 640px) {
  .tier-row { grid-template-columns: 1fr 1fr; }
  .service-card { flex-direction: column; }
  .service-side { align-items: flex-start; flex-direction: row; flex-wrap: wrap; }
  .job-price { margin-left: 0; }
}
</style>
