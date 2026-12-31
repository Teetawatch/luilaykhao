<template>
  <div class="admin-page edit-trip-page">
    <div class="page-header">
      <div class="header-left">
        <button class="btn-back" @click="router.push({ name: backRouteName })">
          <span class="material-symbols-rounded">arrow_back</span>
        </button>
        <div>
          <h1 class="page-title">
            <span class="material-symbols-rounded heading-icon">{{ isEdit ? 'edit_square' : 'add_circle' }}</span>
            {{ isEdit ? 'แก้ไขทริป' : 'เพิ่มทริปใหม่' }}
          </h1>
          <p class="page-subtitle">{{ form.title || (isEdit ? 'กำลังโหลด...' : 'ระบุรายละเอียดทริปของคุณ') }}</p>
        </div>
      </div>
      <div class="header-actions">
        <button class="btn-secondary" @click="router.push({ name: backRouteName })">ยกเลิก</button>
        <button class="btn-primary" @click="submitForm" :disabled="submitting || uploading">
          <span class="material-symbols-rounded animate-spin" v-if="submitting">sync</span>
          <span class="material-symbols-rounded" v-else>save</span>
          {{ isEdit ? 'บันทึกการเปลี่ยนแปลง' : 'สร้างทริป' }}
        </button>
      </div>
    </div>

    <div v-if="submitError" class="form-error-banner">
      <span class="material-symbols-rounded">error</span>
      <span>{{ submitError }}</span>
    </div>

    <!-- ต้นฉบับไทย / คำแปลภาษาอังกฤษ (หน้าเว็บ /en) — แท็บคำแปลมีเฉพาะทริปที่บันทึกแล้ว -->
    <div v-if="isEdit && !loading" class="content-tabs" role="tablist">
      <button type="button" role="tab" :aria-selected="contentTab === 'thai'" :class="['content-tab', { on: contentTab === 'thai' }]" @click="contentTab = 'thai'">
        <span class="material-symbols-rounded">edit_note</span> เนื้อหา (ไทย)
      </button>
      <button type="button" role="tab" :aria-selected="contentTab === 'english'" :class="['content-tab', { on: contentTab === 'english' }]" @click="contentTab = 'english'">
        <span class="material-symbols-rounded">translate</span> English
      </button>
      <button type="button" role="tab" :aria-selected="contentTab === 'reviews'" :class="['content-tab', { on: contentTab === 'reviews' }]" @click="contentTab = 'reviews'">
        <span class="material-symbols-rounded">auto_awesome</span> สรุปรีวิว AI
      </button>
      <button type="button" role="tab" :aria-selected="contentTab === 'lessons'" :class="['content-tab', { on: contentTab === 'lessons' }]" @click="contentTab = 'lessons'">
        <span class="material-symbols-rounded">menu_book</span> บทเรียน
      </button>
      <button type="button" role="tab" :aria-selected="contentTab === 'options'" :class="['content-tab', { on: contentTab === 'options' }]" @click="contentTab = 'options'">
        <span class="material-symbols-rounded">rule</span> ตัวเลือก
      </button>
    </div>

    <div v-if="isEdit && !loading && contentTab === 'english'" class="card section-card">
      <AdminContentTranslationPanel type="trip" :id="Number(route.params.id)" />
    </div>

    <div v-if="isEdit && !loading && contentTab === 'reviews'" class="card section-card">
      <AdminReviewSummaryPanel :trip-id="Number(route.params.id)" />
    </div>

    <div v-if="isEdit && !loading && contentTab === 'lessons'" class="card section-card">
      <AdminTripLessonsPanel :trip-id="Number(route.params.id)" />
    </div>

    <!-- v-show: สลับแท็บไปดูเนื้อหาแล้วกลับมา สิ่งที่พิมพ์ค้างไว้ต้องยังอยู่ -->
    <div v-if="isEdit && !loading" v-show="contentTab === 'options'" class="card section-card">
      <AdminTripOptionsPanel ref="optionsPanel" :trip-id="Number(route.params.id)" />
    </div>

    <div class="edit-grid" v-if="!loading" v-show="contentTab === 'thai'">
      <!-- Main Content -->
      <div class="edit-main">
        <!-- Title Section -->
        <div class="card section-card">
          <div class="form-group full-width">
            <label>ชื่อทริป *</label>
            <input v-model.trim="form.title" required placeholder="เช่น เดินป่าดอยอินทนนท์ 2 วัน 1 คืน" class="title-input" data-required-field="title" :class="{ 'is-missing': isMissing('title') }" />
          </div>
          <div class="form-group full-width mt-4">
            <label>รายละเอียด</label>
            <textarea v-model="form.description" rows="6" placeholder="อธิบายทริปให้น่าสนใจ..."></textarea>
          </div>
        </div>

        <!-- Location Section -->
        <div class="card section-card">
          <h3 class="section-title"><span class="material-symbols-rounded">location_on</span> สถานที่และจุดนัดพบ</h3>
          <div class="form-grid pt-2">
            <div class="form-group">
              <label>ปลายทาง *</label>
              <select v-model="form.destination_type">
                <option value="domestic">ในประเทศ</option>
                <option value="international">ต่างประเทศ</option>
              </select>
              <p class="field-hint">ทริปต่างประเทศเก็บเอกสารเดินทางตามที่ตั้งด้านล่าง — จุดขึ้นรถขึ้นกับรอบ (รอบที่บินไปไม่มีจุดรับ รอบรถตู้เลือกจุดรับเหมือนในประเทศ)</p>
            </div>
            <div class="form-group">
              <label>สถานที่ *</label>
              <input v-model.trim="form.location" required placeholder="เช่น เชียงใหม่" data-required-field="location" :class="{ 'is-missing': isMissing('location') }" />
            </div>
            <div class="form-group" v-if="!isInternational">
              <label>จังหวัด</label>
              <select v-model="form.province" @change="applyProvinceRegion">
                <option value="">— ให้ระบบเดาจากช่องสถานที่ —</option>
                <optgroup v-for="group in provinceGroups" :key="group.region" :label="group.label">
                  <option v-for="p in group.items" :key="p.key" :value="p.key">{{ p.name_th }}</option>
                </optgroup>
              </select>
              <p class="field-hint">ลูกค้ากรอง "เลือกตามจังหวัด" ในแอปด้วยค่านี้ · เลือกแล้วระบบเติมภาคให้</p>
            </div>
            <div class="form-group" v-if="!isInternational">
              <label>ภูมิภาค (ภาค) *</label>
              <select v-model="form.region" required data-required-field="region" :class="{ 'is-missing': isMissing('region') }">
                <option value="" disabled>เลือกภาค</option>
                <option value="bangkok">กรุงเทพมหานคร</option>
                <option value="north">ภาคเหนือ</option>
                <option value="central">ภาคกลาง</option>
                <option value="south">ภาคใต้</option>
                <option value="east">ภาคตะวันออก</option>
                <option value="northeast">ภาคอีสาน</option>
                <option value="west">ภาคตะวันตก</option>
              </select>
            </div>
            <template v-else>
              <div class="form-group">
                <label>ประเทศ *</label>
                <select v-model="form.country_code" required data-required-field="country_code" :class="{ 'is-missing': isMissing('country_code') }" @change="applyCountryTimezone">
                  <option value="" disabled>เลือกประเทศ</option>
                  <option v-for="c in countries" :key="c.code" :value="c.code">{{ c.flag }} {{ c.name }}</option>
                </select>
              </div>
              <div class="form-group">
                <label>เอกสารเดินทางตอนจอง</label>
                <select v-model="form.travel_document_mode">
                  <option value="passport">กรอกพาสปอร์ตตอนจอง</option>
                  <option value="passport_or_border_pass">ให้เลือก: มีพาสปอร์ต หรือให้ทีมงานทำ Border Pass</option>
                  <option value="on_site">ไม่ต้องกรอก ใช้ฉบับจริงหน้างาน</option>
                </select>
                <p class="field-hint">{{ travelDocumentHint }}</p>
              </div>
              <div v-if="form.travel_document_mode === 'passport_or_border_pass'" class="form-group">
                <label>ค่าทำ Border Pass (บาท/คน)</label>
                <input v-model.number="form.border_pass_fee" type="number" min="0" step="1" placeholder="เช่น 100" />
                <p class="field-hint">
                  บวกเข้ายอดจองอัตโนมัติเมื่อลูกค้าเลือก Border Pass (ไม่ร่วมส่วนลด) · เปลี่ยนมาเลือกทีหลัง = เป็นยอดเพิ่มเติมให้จ่ายในแอป
                  · เว้นว่าง = ไม่เก็บ · กด "ยื่นทำแล้ว" ในรายชื่อ Border Pass ของรอบ = ลูกค้าเปลี่ยนเป็นพาสปอร์ตเองไม่ได้ และค่าทำไม่คืน
                </p>
              </div>
              <div class="form-group">
                <label>เขตเวลาปลายทาง</label>
                <input v-model.trim="form.timezone" placeholder="เช่น Asia/Kathmandu" />
                <p class="field-hint">เว้นไว้ได้ ระบบจะใช้เขตเวลามาตรฐานของประเทศที่เลือก — กรอกเองเมื่อประเทศนั้นมีหลายเขตเวลา</p>
              </div>
            </template>
            <div class="form-group">
              <label>จุดขึ้นรถ/เรือ</label>
              <input v-model="form.departure_point" placeholder="เช่น ประตูท่าแพ เชียงใหม่" />
            </div>
            <div class="form-group">
              <label>Latitude</label>
              <input v-model.number="form.latitude" type="number" step="any" placeholder="8.0863" />
            </div>
            <div class="form-group">
              <label>Longitude</label>
              <input v-model.number="form.longitude" type="number" step="any" placeholder="98.3706" />
            </div>
          </div>
          <div class="map-preview-container mt-4" v-if="form.latitude && form.longitude">
            <iframe
              :src="mapEmbedUrl"
              width="100%"
              height="300"
              style="border:0; border-radius: 12px;"
              allowfullscreen
              loading="lazy"
              referrerpolicy="no-referrer-when-downgrade"
            ></iframe>
          </div>
        </div>

        <!-- การรับผู้เดินทาง: จุดรับตามรอบ (เดิม) หรือรับที่โรงแรม + โซนรับฟรีที่วาดเอง -->
        <div class="card section-card">
          <h3 class="section-title"><span class="material-symbols-rounded">hail</span> การรับผู้เดินทาง</h3>
          <div class="form-grid">
            <div class="form-group full-width">
              <label>รูปแบบการรับ</label>
              <select v-model="form.pickup_mode">
                <option value="points">จุดรับที่ตั้งไว้ในแต่ละรอบ (แบบเดิม)</option>
                <option value="hotel">รับที่โรงแรม — ลูกค้าค้นหา/ปักหมุดที่พักเอง</option>
              </select>
              <p class="field-hint" v-if="form.pickup_mode === 'hotel'">ทุกการจองต้องมีหมุดที่พัก (จองแทนจากหลังบ้านไม่บังคับ) ทีมงานเห็นหมุดพร้อมลิงก์ Google Maps ในรายชื่อรับ</p>
            </div>
          </div>
          <template v-if="form.pickup_mode === 'hotel'">
            <div class="form-group mt-2">
              <label>โซนรับฟรี</label>
              <AdminPickupZoneEditor v-model="form.pickup_zone" :center="form.latitude && form.longitude ? [form.latitude, form.longitude] : null" />
              <p class="field-hint">ไม่วาดโซน = รับฟรีทุกที่</p>
            </div>
            <div class="form-group mt-2">
              <label>ค่ารับนอกโซน (บาท / การจอง)</label>
              <input v-model.number="form.pickup_outside_fee" type="number" min="0" step="1" placeholder="เว้นว่าง = ไม่รับนอกโซน" />
              <p class="field-hint">เว้นว่าง = ลูกค้าที่พักนอกโซนจองไม่ได้ (ระบบบอกให้เลือกที่พักในโซนหรือทักทีมงาน) · ใส่ 0 = รับนอกโซนฟรี</p>
            </div>
          </template>
        </div>

        <!-- รถไม่รอคนมาสาย: เลือกเป็นรายทริป (App\Support\PickupWaitPolicy::appliesTo) -->
        <div class="card section-card" data-section="pickup-wait">
          <div class="section-header-flex">
            <h3 class="section-title"><span class="material-symbols-rounded">timer</span> รถไม่รอคนมาสาย</h3>
            <div class="section-actions-mini">
              <button type="button" @click="openCopyModal('pickup_wait_enabled')" title="ใช้ค่าเดียวกันกับทริปอื่น">
                <span class="material-symbols-rounded">move_to_inbox</span>
              </button>
            </div>
          </div>
          <div class="toggles-list">
            <label class="toggle-item">
              <input type="checkbox" v-model="form.pickup_wait_enabled" />
              <span class="toggle-content">
                <span class="material-symbols-rounded text-amber-600">timer</span>
                แสดงและใช้กติกา "รถรอที่จุดรับได้ไม่เกิน 15 นาที" กับทริปนี้
              </span>
            </label>
          </div>
          <p class="field-hint">
            {{ form.pickup_wait_enabled
              ? 'ลูกค้าเห็นกติกานี้บนหน้าทริป หน้าสรุปก่อนจ่ายเงิน ใบเดินทาง และข้อความเตือน และระบบนับเวลารอให้สตาฟที่จุดรับ'
              : 'ลูกค้าไม่เห็นกติกานี้ และไม่มีการนับถอยหลัง หลังเวลานัดสตาฟตัดสินใจเองว่าจะรอหรือออกรถ (ต้องกดยืนยัน) ข้อความถึงคนที่มาไม่ทันจะไม่อ้างเรื่องเวลารอหรือการไม่คืนเงิน' }}
          </p>
        </div>

        <!-- ทัวร์ส่วนตัว: ลูกค้าเลือกวัน เวลา จำนวนคน แล้วจองได้ทันที (ระบบเปิดรอบเหมาให้กลุ่มเดียว) -->
        <div class="card section-card">
          <h3 class="section-title"><span class="material-symbols-rounded">groups</span> ทัวร์ส่วนตัว</h3>
          <div class="toggles-list">
            <label class="toggle-item">
              <input type="checkbox" v-model="form.private_enabled" />
              <span class="toggle-content">
                <span class="material-symbols-rounded text-violet-500">airport_shuttle</span>
                เปิดขายแบบส่วนตัว (รถทั้งคันเป็นของกลุ่มลูกค้า)
              </span>
            </label>
          </div>
          <template v-if="form.private_enabled">
            <div class="form-group mt-3">
              <label>ราคาต่อคนตามขนาดกลุ่ม</label>
              <div class="space-y-2">
                <div v-for="(tier, idx) in form.private_price_tiers" :key="idx" class="flex flex-wrap items-center gap-2">
                  <span class="text-sm text-gray-500">ตั้งแต่</span>
                  <input v-model.number="tier.min_people" type="number" min="1" max="60" class="w-20" />
                  <span class="text-sm text-gray-500">คนขึ้นไป · คนละ</span>
                  <input v-model.number="tier.price" type="number" min="1" step="1" class="w-28" />
                  <span class="text-sm text-gray-500">บาท</span>
                  <button type="button" class="text-red-400 hover:text-red-600 p-1" @click="form.private_price_tiers.splice(idx, 1)">
                    <span class="material-symbols-rounded">delete</span>
                  </button>
                </div>
                <button type="button" class="btn-add-dashed" @click="form.private_price_tiers.push({ min_people: null, price: null })">
                  <span class="material-symbols-rounded">add_circle</span> เพิ่มขั้นราคา
                </button>
              </div>
              <p class="field-hint">ขั้นแรก = กลุ่มเล็กสุดที่รับ เช่น "2 คนขึ้นไป คนละ 1,500" และ "4 คนขึ้นไป คนละ 1,100" (กลุ่มใหญ่ได้ราคาต่อคนถูกลง)</p>
            </div>
            <div class="form-grid mt-2">
              <div class="form-group">
                <label>รับสูงสุดต่อกลุ่ม (คน)</label>
                <input v-model.number="form.private_max_people" type="number" min="1" max="60" placeholder="เช่น 8" />
              </div>
              <div class="form-group">
                <label>รับได้กี่กลุ่มต่อวัน</label>
                <input v-model.number="form.private_daily_limit" type="number" min="1" max="50" />
                <p class="field-hint">ตามจำนวนรถและไกด์ที่มี</p>
              </div>
              <div class="form-group">
                <label>ต้องจองล่วงหน้าอย่างน้อย (วัน)</label>
                <input v-model.number="form.private_min_days_ahead" type="number" min="0" max="60" />
              </div>
              <div class="form-group">
                <label>เวลาออกที่ให้เลือก</label>
                <div class="flex flex-wrap items-center gap-2">
                  <span v-for="(time, idx) in form.private_departure_times" :key="time" class="inline-flex items-center gap-1 rounded-full bg-violet-50 text-violet-700 px-3 py-1 text-sm font-bold">
                    {{ time }}
                    <button type="button" class="leading-none" @click="form.private_departure_times.splice(idx, 1)">
                      <span class="material-symbols-rounded text-base">close</span>
                    </button>
                  </span>
                  <input v-model="privateTimeDraft" type="time" class="w-32" />
                  <button type="button" class="btn-secondary" @click="addPrivateTime">เพิ่มเวลา</button>
                </div>
              </div>
            </div>
            <p class="field-hint mt-2">ลูกค้ากดจองแล้วระบบเปิด "รอบเหมา" ให้กลุ่มนั้นทันทีในหน้ารอบเดินทาง — จัดรถ คนขับ และสตาฟได้จากปุ่ม "รถ &amp; ทีม" ตามปกติ · รับที่โรงแรมตามการตั้งค่าด้านบน</p>
            <p v-if="privateTourProblem" class="field-hint text-amber-600 font-bold">{{ privateTourProblem }}</p>
          </template>
        </div>

        <!-- Highlights Section -->
        <div class="card section-card">
          <div class="section-header-flex">
            <h3 class="section-title text-[var(--color-primary)]">
              <span class="material-symbols-rounded">star</span> จุดเด่นของทริป
            </h3>
            <div class="section-actions-mini">
              <button type="button" @click="openCopyModal('highlights')" title="คัดลอกไปยังทริปอื่น">
                <span class="material-symbols-rounded">move_to_inbox</span>
              </button>
              <button type="button" @click="copySection('highlights')" title="คัดลอกส่วนนี้">
                <span class="material-symbols-rounded">content_copy</span>
              </button>
              <button type="button" @click="pasteSection('highlights')" title="วางข้อมูล">
                <span class="material-symbols-rounded">content_paste</span>
              </button>
            </div>
          </div>
          <div class="highlights-editor space-y-4">
            <div v-for="(hi, idx) in form.highlights" :key="idx" class="highlight-item bg-gray-50 p-5 rounded-2xl border border-gray-100 flex gap-4 items-start relative group">
              <div class="highlight-icon-selector">
                <div class="w-12 h-12 rounded-xl bg-white border border-gray-200 flex items-center justify-center text-[var(--color-accent)] cursor-pointer hover:bg-gray-50 transition-colors"
                  @click="toggleIconPicker(idx)">
                  <span class="material-symbols-rounded text-2xl">{{ hi.icon || 'star' }}</span>
                </div>
                <div v-if="activeIconPicker === idx" class="icon-picker-dropdown absolute top-full left-0 z-50 bg-white border border-gray-200 shadow-xl rounded-xl p-3 grid grid-cols-5 gap-2 mt-2 w-64">
                  <button v-for="icon in commonIcons" :key="icon" type="button" @click="selectIcon(idx, icon)"
                    class="w-10 h-10 rounded-lg hover:bg-[var(--color-sand)] flex items-center justify-center transition-colors">
                    <span class="material-symbols-rounded text-xl">{{ icon }}</span>
                  </button>
                  <div class="col-span-5 pt-2 border-t mt-1">
                    <input v-model="hi.icon" placeholder="ระบุชื่อไอคอน (Google)" class="text-xs p-2 w-full border rounded-md" />
                  </div>
                </div>
              </div>
              <div class="flex-1 space-y-3">
                <input v-model="hi.title" placeholder="หัวข้อจุดเด่น (เช่น ประกันภัยการเดินทาง)" class="font-bold w-full bg-white px-3 py-2 border rounded-lg focus:ring-2 ring-[var(--color-accent)]/20" />
                <textarea v-model="hi.desc" rows="2" placeholder="คำอธิบาย (เช่น คุ้มครองอุบัติเหตุตลอดการเดินทาง...)" class="text-sm w-full bg-white px-3 py-2 border rounded-lg focus:ring-2 ring-[var(--color-accent)]/20"></textarea>
              </div>
              <button type="button" class="remove-highlight-btn text-red-400 hover:text-red-600 p-2" @click="removeItem('highlights', idx)">
                <span class="material-symbols-rounded">delete</span>
              </button>
            </div>
            <button type="button" class="btn-add-dashed" @click="addItem('highlights')">
              <span class="material-symbols-rounded">add_circle</span> เพิ่มจุดเด่นใหม่
            </button>
          </div>
        </div>

        <!-- Itinerary Section -->
        <div class="card section-card">
          <div class="section-header-flex">
            <h3 class="section-title text-[var(--color-primary)]">
              <span class="material-symbols-rounded">event_note</span> กำหนดการเดินทาง (Itinerary)
            </h3>
            <div class="section-actions-mini">
              <button type="button" @click="openCopyModal('itinerary')" title="คัดลอกไปยังทริปอื่น">
                <span class="material-symbols-rounded">move_to_inbox</span>
              </button>
              <button type="button" @click="copySection('itinerary')" title="คัดลอกส่วนนี้">
                <span class="material-symbols-rounded">content_copy</span>
              </button>
              <button type="button" @click="pasteSection('itinerary')" title="วางข้อมูล">
                <span class="material-symbols-rounded">content_paste</span>
              </button>
            </div>
          </div>
          <div class="itinerary-editor space-y-8">
            <div v-for="(sector, sIdx) in form.itinerary" :key="sIdx" class="itinerary-sector-card bg-white p-6 rounded-[2rem] border-2 border-gray-100 relative group transition-all hover:border-[var(--color-accent)]/20 shadow-sm">
              <div class="flex items-center gap-4 mb-6">
                <div class="flex-1">
                  <label class="text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1 block">ชื่อภาค / ช่วงการเดินทาง</label>
                  <input v-model="sector.sector" placeholder="เช่น ภาคใต้ (ภูเก็ต-กระบี่) หรือ วันที่ 1-3" class="w-full font-black text-xl bg-gray-50 px-5 py-3 rounded-2xl border-none focus:ring-2 ring-[var(--color-accent)]/20" />
                </div>
                <button type="button" class="text-red-400 hover:text-red-600 p-2 mt-6" @click="removeItem('itinerary_sector', sIdx)" title="ลบทั้งภาค">
                  <span class="material-symbols-rounded">delete_sweep</span>
                </button>
              </div>

              <div class="space-y-4 ml-4 md:ml-8 border-l-2 border-dashed border-gray-100 pl-4 md:pl-8">
                <div v-for="(item, idx) in sector.items" :key="idx" class="itinerary-item bg-gray-50 p-6 rounded-2xl border border-gray-100 relative group">
                  <div class="flex items-center gap-4 mb-4">
                    <!-- วันที่ 0 = คืนก่อนวันเดินทาง (ทริปที่รถออกตั้งแต่คืนก่อน) -->
                    <select
                      v-model.number="item.day"
                      class="day-badge bg-[var(--color-accent)] text-white pl-4 pr-8 py-1 rounded-full font-bold text-sm shrink-0 border-none cursor-pointer"
                      title="เลือกว่าเป็นวันไหนของทริป"
                    >
                      <option v-for="d in itineraryDayOptions(item.day)" :key="d" :value="d" class="text-gray-800 bg-white">
                        {{ d === 0 ? 'คืนก่อนเดินทาง' : `วันที่ ${d}` }}
                      </option>
                    </select>
                    <input v-model="item.title" placeholder="หัวข้อของวันนี้ (เช่น เดินทางถึงจุดหมาย)" class="flex-1 font-bold bg-white px-4 py-2 border rounded-xl focus:ring-2 ring-[var(--color-accent)]/20" />
                    <button type="button" class="text-red-400 hover:text-red-600 p-2" @click="removeItem('itinerary_item', { sIdx, idx })">
                      <span class="material-symbols-rounded">delete</span>
                    </button>
                  </div>
                  <!-- ตรงกับ ScheduleItineraryService::eveItemDate() -->
                  <p v-if="item.day === 0" class="text-xs text-gray-500 -mt-2 mb-3 flex items-start gap-1.5">
                    <span class="material-symbols-rounded text-base leading-none text-[var(--color-accent)]">bedtime</span>
                    <span>ลงวันที่ตามวันที่รถออกจริงของแต่ละรอบ (ติ๊ก "รถออกคืนก่อนวันทริป" ในหน้ารอบเดินทาง) — เวลาก่อนเที่ยง เช่น 04:00 นับเป็นหลังเที่ยงคืน คือเช้าวันเดินทาง</span>
                  </p>
                  <textarea v-model="item.description" rows="3" placeholder="ภาพรวมของวันนี้ (ไม่ต้องกรอกก็ได้ถ้าลงเป็นจุดแวะด้านล่าง)" class="text-sm w-full bg-white px-4 py-3 border rounded-xl focus:ring-2 ring-[var(--color-accent)]/20"></textarea>

                  <!-- จุดแวะของวันนี้: เวลา + สถานที่ + รายละเอียด + รูปของสถานที่ -->
                  <div class="itin-stops mt-4">
                    <p class="text-[11px] font-black text-gray-400 tracking-wide mb-2">จุดแวะในวันนี้ <span class="font-bold">({{ (item.stops || []).length }})</span></p>
                    <div v-for="(stop, stIdx) in (item.stops || [])" :key="stIdx" class="itin-stop bg-white border border-gray-200 rounded-xl p-3 mb-2">
                      <div class="flex gap-2 items-start">
                        <input v-model="stop.time" type="time" class="itin-stop-time w-[7.5rem] shrink-0 px-3 py-2 border rounded-lg text-sm font-bold" title="เวลา (ไม่บังคับ)" />
                        <input v-model="stop.title" placeholder="ชื่อสถานที่ / กิจกรรม (เช่น จุดชมวิวกิ่วแม่ปาน)" class="flex-1 min-w-0 px-3 py-2 border rounded-lg text-sm font-bold" />
                        <div class="flex shrink-0">
                          <button type="button" class="p-1.5 text-gray-400 hover:text-[var(--color-accent)] disabled:opacity-30" :disabled="stIdx === 0" @click="moveStop(item, stIdx, -1)" title="เลื่อนขึ้น">
                            <span class="material-symbols-rounded" style="font-size:18px;">arrow_upward</span>
                          </button>
                          <button type="button" class="p-1.5 text-gray-400 hover:text-[var(--color-accent)] disabled:opacity-30" :disabled="stIdx === item.stops.length - 1" @click="moveStop(item, stIdx, 1)" title="เลื่อนลง">
                            <span class="material-symbols-rounded" style="font-size:18px;">arrow_downward</span>
                          </button>
                          <button type="button" class="p-1.5 text-red-400 hover:text-red-600" @click="item.stops.splice(stIdx, 1)" title="ลบจุดนี้">
                            <span class="material-symbols-rounded" style="font-size:18px;">delete</span>
                          </button>
                        </div>
                      </div>
                      <textarea v-model="stop.detail" rows="2" placeholder="รายละเอียดของจุดนี้ เช่น ทำอะไร อยู่นานแค่ไหน ควรเตรียมอะไร" class="mt-2 w-full px-3 py-2 border rounded-lg text-sm"></textarea>
                      <div class="flex flex-wrap gap-2 mt-2">
                        <div v-for="(url, imgIdx) in (stop.images || [])" :key="url + imgIdx" class="relative w-16 h-16 rounded-lg overflow-hidden border border-gray-200 bg-gray-50">
                          <img :src="url" alt="" class="w-full h-full object-cover" />
                          <button type="button" @click="stop.images.splice(imgIdx, 1)" class="absolute top-0.5 right-0.5 w-5 h-5 rounded-full bg-black/55 text-white flex items-center justify-center" title="ลบรูป">
                            <span class="material-symbols-rounded" style="font-size:13px;">close</span>
                          </button>
                        </div>
                        <button
                          v-if="(stop.images || []).length < ITINERARY_STOP_MAX_IMAGES"
                          type="button"
                          class="w-16 h-16 rounded-lg border-2 border-dashed border-gray-200 text-gray-400 hover:border-[var(--color-accent)] hover:text-[var(--color-accent)] flex flex-col items-center justify-center text-[10px] font-bold"
                          :disabled="itineraryImageUploading"
                          @click="triggerItineraryImages(stop)"
                        >
                          <span class="material-symbols-rounded" style="font-size:20px;">{{ itineraryImageUploading && itineraryImageTarget === stop ? 'hourglass_top' : 'add_photo_alternate' }}</span>
                          รูปสถานที่
                        </button>
                      </div>
                    </div>
                    <button type="button" class="w-full py-2.5 border border-dashed border-gray-300 rounded-xl text-gray-500 text-sm font-bold hover:border-[var(--color-accent)] hover:text-[var(--color-accent)] hover:bg-white flex items-center justify-center gap-1.5" @click="addStop(item)">
                      <span class="material-symbols-rounded" style="font-size:18px;">add_location</span> เพิ่มจุดแวะ (เวลา · สถานที่ · รูป)
                    </button>
                  </div>
                </div>
                
                <button type="button" class="w-full py-4 border-2 border-dashed border-gray-200 rounded-2xl text-gray-400 font-bold hover:bg-white hover:border-[var(--color-accent)] hover:text-[var(--color-accent)] transition-all flex items-center justify-center gap-2 group" @click="addItem('itinerary_item', sIdx)">
                  <span class="material-symbols-rounded group-hover:scale-110 transition-transform">add_circle</span> เพิ่มวันเดินทางในส่วนนี้
                </button>
              </div>
            </div>

            <button type="button" class="btn-add-sector w-full py-6 bg-[var(--color-sand)] rounded-[2rem] border-2 border-dashed border-[var(--color-accent)]/30 text-[var(--color-accent)] font-black flex items-center justify-center gap-3 hover:bg-[var(--color-accent)]/5 hover:border-[var(--color-accent)] transition-all" @click="addItem('itinerary_sector')">
              <span class="material-symbols-rounded text-3xl">add_location_alt</span>
              เพิ่มภาค / ช่วงการเดินทางใหม่
            </button>
          </div>
        </div>

        <!-- Preparations Section -->
        <div class="card section-card">
          <div class="section-header-flex">
            <h3 class="section-title text-[var(--color-primary)]">
              <span class="material-symbols-rounded">backpack</span> การเตรียมตัว และสิ่งที่สมาชิกต้องเตรียม
            </h3>
            <div class="section-actions-mini">
              <button type="button" @click="openCopyModal('preparations')" title="คัดลอกไปยังทริปอื่น">
                <span class="material-symbols-rounded">move_to_inbox</span>
              </button>
              <button type="button" @click="copySection('preparations')" title="คัดลอกส่วนนี้">
                <span class="material-symbols-rounded">content_copy</span>
              </button>
              <button type="button" @click="pasteSection('preparations')" title="วางข้อมูล">
                <span class="material-symbols-rounded">content_paste</span>
              </button>
            </div>
          </div>
          <div class="preparations-editor space-y-3">
            <div v-for="(item, idx) in form.preparations" :key="idx" class="flex gap-3 items-center">
              <span class="material-symbols-rounded text-[var(--color-accent)]">check_circle</span>
              <input v-model="form.preparations[idx]" placeholder="เช่น เสื้อกันหนาว, รองเท้าเดินป่า" class="flex-1 px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 ring-[var(--color-accent)]/20" />
              <button type="button" @click="removeItem('preparations', idx)" class="text-red-400 hover:text-red-600 p-2">
                <span class="material-symbols-rounded">delete</span>
              </button>
            </div>
            <button type="button" class="btn-add-dashed" @click="addItem('preparations')">
              <span class="material-symbols-rounded">add_circle</span> เพิ่มรายการเตรียมตัว
            </button>
          </div>
        </div>

        <!-- FAQ -->
        <div class="card section-card">
          <div class="section-header-flex">
            <h3 class="section-title text-[var(--color-primary)]">
              <span class="material-symbols-rounded">quiz</span> คำถามที่พบบ่อย (FAQ)
            </h3>
          </div>
          <p class="text-sm text-gray-400 mb-4 font-medium">แสดงบนหน้าทริป และส่งเป็น FAQ schema ให้ Google เพื่อช่วย SEO</p>
          <div class="faqs-editor space-y-4">
            <div v-for="(faq, idx) in form.faqs" :key="idx" class="faq-item bg-gray-50 p-5 rounded-2xl border border-gray-100 relative">
              <div class="space-y-3">
                <input v-model="faq.question" placeholder="คำถาม เช่น ต้องเตรียมเงินสดไปเท่าไหร่?" class="w-full px-4 py-3 rounded-xl border border-gray-200 font-bold focus:ring-2 ring-[var(--color-accent)]/20" />
                <textarea v-model="faq.answer" rows="3" placeholder="คำตอบ" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 ring-[var(--color-accent)]/20"></textarea>
              </div>
              <button type="button" @click="removeItem('faqs', idx)" class="absolute top-3 right-3 text-red-400 hover:text-red-600 p-2">
                <span class="material-symbols-rounded">delete</span>
              </button>
            </div>
            <button type="button" class="btn-add-dashed" @click="addItem('faqs')">
              <span class="material-symbols-rounded">add_circle</span> เพิ่มคำถาม
            </button>
          </div>
        </div>

        <!-- Inclusions / Exclusions -->
        <div class="card section-card">
          <div class="section-header-flex !mb-2">
            <h3 class="section-title text-[var(--color-primary)]">
              <span class="material-symbols-rounded">fact_check</span> ราคานี้รวม / ไม่รวมอะไร
            </h3>
          </div>
          <p class="text-sm text-gray-400 mb-5 font-medium">
            แสดงบนหน้าทริปให้ลูกค้าเห็นก่อนจอง · กด <kbd class="incl-kbd">Enter</kbd> เพื่อเพิ่มบรรทัดถัดไป · กด <kbd class="incl-kbd">⌫</kbd> ในช่องว่างเพื่อลบ
          </p>
          <div class="incl-grid">
            <section
              v-for="col in inclusionColumns"
              :key="col.field"
              class="incl-panel"
              :class="`incl-panel--${col.tone}`"
              :data-list-field="col.field"
            >
              <header class="incl-head">
                <div class="incl-head-title">
                  <span class="incl-head-icon material-symbols-rounded">{{ col.icon }}</span>
                  <span>{{ col.title }}</span>
                  <span class="incl-count">{{ filledCount(col.field) }}</span>
                </div>
                <div class="incl-actions">
                  <button type="button" @click="openCopyModal(col.field)" title="คัดลอกไปยังทริปอื่น" :aria-label="`คัดลอก${col.title}ไปยังทริปอื่น`">
                    <span class="material-symbols-rounded">move_to_inbox</span>
                  </button>
                  <button type="button" @click="copySection(col.field)" title="คัดลอก" :aria-label="`คัดลอก${col.title}`">
                    <span class="material-symbols-rounded">content_copy</span>
                  </button>
                  <button type="button" @click="pasteSection(col.field)" title="วาง" :aria-label="`วาง${col.title}`">
                    <span class="material-symbols-rounded">content_paste</span>
                  </button>
                </div>
              </header>

              <div class="incl-body">
                <ul v-if="form[col.field]?.length" class="incl-list">
                  <li v-for="(item, idx) in form[col.field]" :key="idx" class="incl-row">
                    <span class="incl-bullet material-symbols-rounded">{{ col.bullet }}</span>
                    <input
                      v-model="form[col.field][idx]"
                      :placeholder="col.placeholder"
                      :aria-label="`${col.title} รายการที่ ${idx + 1}`"
                      @keydown.enter="onListEnter(col.field, idx, $event)"
                      @keydown.backspace="onListBackspace(col.field, idx, $event)"
                    />
                    <button type="button" class="incl-remove" title="ลบรายการ" @click="removeListItem(col.field, idx)">
                      <span class="material-symbols-rounded">close</span>
                    </button>
                  </li>
                </ul>
                <button v-else type="button" class="incl-empty" @click="appendListItem(col.field)">
                  <span class="material-symbols-rounded">{{ col.icon }}</span>
                  <span>{{ col.empty }}</span>
                  <small>คลิกเพื่อเพิ่มรายการแรก</small>
                </button>

                <button v-if="form[col.field]?.length" type="button" class="incl-add" @click="appendListItem(col.field)">
                  <span class="material-symbols-rounded">add</span> เพิ่มรายการ
                </button>
              </div>
            </section>
          </div>
        </div>

        <!-- ที่พักรายคืน — "คืนแรกนอนที่ไหน" (ดู App\Support\TripLodgingPlan) -->
        <div class="card section-card" data-section="lodging-plan">
          <div class="section-header-flex">
            <h3 class="section-title text-[var(--color-primary)]">
              <span class="material-symbols-rounded">hotel</span> ที่พักรายคืน
            </h3>
            <div class="section-actions-mini">
              <button type="button" @click="openCopyModal('lodging_plan')" title="คัดลอกไปยังทริปอื่น">
                <span class="material-symbols-rounded">move_to_inbox</span>
              </button>
              <button type="button" @click="copySection('lodging_plan')" title="คัดลอกส่วนนี้">
                <span class="material-symbols-rounded">content_copy</span>
              </button>
              <button type="button" @click="pasteSection('lodging_plan')" title="วางข้อมูล">
                <span class="material-symbols-rounded">content_paste</span>
              </button>
            </div>
          </div>
          <p class="text-sm text-gray-400 mb-5 font-medium">
            ลูกค้าเห็นบนหน้าทริป หน้าสรุปก่อนจ่ายเงิน ใบจอง และใบเดินทาง ทั้งเว็บและแอป
            รอบไหนพักที่อื่น แก้เฉพาะรอบได้ที่หน้ารอบเดินทาง
          </p>
          <AdminLodgingPlanEditor
            v-model="form.lodging_plan"
            :expected-nights="Math.max(0, (Number(form.duration_days) || 1) - 1)"
            toggle-label="ระบุที่พักของทริปนี้"
            :off-hint="Number(form.duration_days) > 1
              ? `ทริปนี้ค้าง ${Number(form.duration_days) - 1} คืน แต่ยังไม่ได้ระบุที่พัก ลูกค้าจึงไม่เห็นข้อมูลนี้`
              : 'ทริปไปเช้าเย็นกลับไม่ต้องระบุ'"
          />
        </div>

        <!-- มื้ออาหาร — ตอบ "กี่มื้อ มื้อไหน จ่ายเองไหม" (ดู App\Support\TripMealPlan) -->
        <div class="card section-card" data-section="meal-plan">
          <div class="section-header-flex">
            <h3 class="section-title text-[var(--color-primary)]">
              <span class="material-symbols-rounded">restaurant</span> มื้ออาหาร
            </h3>
            <div class="section-actions-mini">
              <button type="button" @click="openCopyModal('meal_plan')" title="คัดลอกไปยังทริปอื่น">
                <span class="material-symbols-rounded">move_to_inbox</span>
              </button>
              <button type="button" @click="copySection('meal_plan')" title="คัดลอกส่วนนี้">
                <span class="material-symbols-rounded">content_copy</span>
              </button>
              <button type="button" @click="pasteSection('meal_plan')" title="วางข้อมูล">
                <span class="material-symbols-rounded">content_paste</span>
              </button>
            </div>
          </div>
          <p class="text-sm text-gray-400 mb-5 font-medium">
            ลูกค้าเห็นบนหน้าทริป หน้าสรุปก่อนจ่ายเงิน ใบเดินทาง และบอทในห้องแชทตอบให้เมื่อมีคนถาม "อาหารกี่มื้อ"
          </p>

          <label class="meal-toggle">
            <input type="checkbox" :checked="!!form.meal_plan" @change="toggleMealPlan($event.target.checked)" />
            <span>ระบุมื้ออาหารของทริปนี้</span>
          </label>
          <p v-if="!form.meal_plan" class="text-sm text-gray-500 mt-2">
            ปิดไว้ = หน้าทริปไม่แสดงเรื่องอาหาร (ต่างจาก "ไม่รวมอาหาร" ซึ่งต้องเปิดแล้วเลือก "ไม่มี" ทุกมื้อ)
          </p>

          <template v-if="form.meal_plan">
            <div class="meal-toolbar">
              <div class="meal-preview">
                <span class="meal-preview-label">ลูกค้าจะเห็น</span>
                <span class="meal-preview-value">{{ mealSummary }}</span>
              </div>
              <button type="button" class="meal-guess-btn" :disabled="mealGuessing" @click="guessMealPlan">
                <span class="material-symbols-rounded">auto_fix_high</span>
                {{ mealGuessing ? 'กำลังอ่านกำหนดการ…' : 'เติมจากกำหนดการ' }}
              </button>
            </div>

            <p v-if="mealInclusionMismatch" class="meal-warning">
              <span class="material-symbols-rounded">warning</span>
              <span>{{ mealInclusionMismatch }}</span>
            </p>

            <div class="meal-days">
              <div v-for="(day, dIdx) in visibleMealDays" :key="dIdx" class="meal-day">
                <div class="meal-day-head">วันที่ {{ dIdx + 1 }}</div>
                <div class="meal-day-cells">
                  <div v-for="meal in mealKinds" :key="meal.key" class="meal-cell">
                    <div class="meal-cell-label">{{ meal.label }}</div>
                    <div class="meal-status" role="radiogroup" :aria-label="`วันที่ ${dIdx + 1} มื้อ${meal.label}`">
                      <button
                        v-for="opt in mealStatusOptions"
                        :key="opt.value"
                        type="button"
                        role="radio"
                        :aria-checked="day[meal.key].status === opt.value"
                        class="meal-status-btn"
                        :class="[`meal-status-btn--${opt.value}`, { 'is-active': day[meal.key].status === opt.value }]"
                        :title="opt.label"
                        @click="day[meal.key].status = opt.value"
                      >{{ opt.short }}</button>
                    </div>
                    <input
                      v-if="day[meal.key].status !== 'none'"
                      v-model="day[meal.key].note"
                      maxlength="80"
                      :placeholder="day[meal.key].status === 'self' ? 'เช่น แวะร้านริมทาง ~150 บาท' : 'เมนู/ร้าน เช่น หมูกระทะ'"
                      class="meal-note"
                    />
                  </div>
                </div>
              </div>
            </div>

            <label class="block font-bold text-gray-700 mt-5 mb-2">หมายเหตุเรื่องอาหาร (ไม่บังคับ)</label>
            <textarea
              v-model="form.meal_plan.note"
              rows="2"
              maxlength="300"
              placeholder="เช่น มีเมนูมังสวิรัติ/ฮาลาล แจ้งทีมงานล่วงหน้า"
              class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 ring-[var(--color-accent)]/20 text-sm"
            ></textarea>
          </template>
        </div>

        <!-- น้ำดื่ม — "ให้กี่ขวด ขวดละกี่ ml แจกตอนไหน" (ดู App\Support\TripWaterPlan) -->
        <div class="card section-card" data-section="water-plan">
          <div class="section-header-flex">
            <h3 class="section-title text-sky-700">
              <span class="material-symbols-rounded">water_drop</span> น้ำดื่มที่แจก
            </h3>
          </div>
          <p class="text-sm text-gray-400 mb-5 font-medium">
            ค่าเริ่มต้นของทุกรอบ (แก้เฉพาะรอบได้ที่หน้ารอบเดินทาง) ลูกค้าเห็นในหน้าสรุปก่อนจ่ายเงิน ใบจอง คู่มือวันเดินทาง ใบเดินทาง
            และบอทในห้องแชท พร้อมคำว่า "ไม่ได้มีให้ไม่จำกัด" — หน้าทริปไม่แสดง
          </p>
          <AdminWaterPlanEditor
            v-model="form.water_plan"
            toggle-label="ระบุน้ำดื่มที่แจกในทริปนี้"
            off-hint="ปิดไว้ = ไม่บอกลูกค้าเรื่องน้ำเลย (ถ้าไม่ได้แจกน้ำ ให้เปิดแล้วลบทุกแถว ลูกค้าจะเห็นว่า &quot;กรุณาเตรียมมาเอง&quot;)"
          />
        </div>

        <!-- Must Know -->
        <div class="card section-card">
          <div class="section-header-flex">
            <h3 class="section-title text-amber-600">
              <span class="material-symbols-rounded">campaign</span> ข้อควรรู้สำหรับทริปนี้
            </h3>
            <div class="section-actions-mini">
              <button type="button" @click="openCopyModal('must_know')" title="คัดลอกไปยังทริปอื่น">
                <span class="material-symbols-rounded">move_to_inbox</span>
              </button>
              <button type="button" @click="copySection('must_know')" title="คัดลอกส่วนนี้">
                <span class="material-symbols-rounded">content_copy</span>
              </button>
              <button type="button" @click="pasteSection('must_know')" title="วางข้อมูล">
                <span class="material-symbols-rounded">content_paste</span>
              </button>
            </div>
          </div>
          <div class="must-know-editor bg-amber-50 p-6 rounded-[2rem] border border-amber-100 space-y-6">
            <div class="space-y-4">
              <label class="text-sm font-black text-amber-700 uppercase tracking-widest pl-1 mb-1 block">ตัวเลือกเสริมให้ลูกค้าติ๊กเลือก / ราคาพิเศษ</label>
              <div class="space-y-3">
                <div v-for="(item, idx) in form.must_know.items" :key="idx" class="flex gap-3 items-start bg-white rounded-2xl border border-amber-100 p-3">
                  <!-- per-item image: upload or reuse from library -->
                  <div class="shrink-0 w-16">
                    <div class="relative w-16 h-16 rounded-xl overflow-hidden border border-amber-200 bg-amber-50 flex items-center justify-center">
                      <img v-if="item.image_url" :src="item.image_url" alt="" class="w-full h-full object-cover" />
                      <span v-else class="material-symbols-rounded text-amber-300" style="font-size:26px;">image</span>
                      <button v-if="item.image_url" type="button" @click="removeMustKnowImage(idx)" class="absolute top-0.5 right-0.5 w-5 h-5 rounded-full bg-black/55 text-white flex items-center justify-center" title="ลบรูป">
                        <span class="material-symbols-rounded" style="font-size:13px;">close</span>
                      </button>
                    </div>
                    <div class="flex gap-1 mt-1">
                      <button type="button" @click="triggerMustKnowImage(idx)" :disabled="mustKnowImageUploading" class="flex-1 py-1 rounded-lg text-amber-600 hover:text-amber-700 hover:bg-amber-50" title="อัปโหลดรูปใหม่">
                        <span class="material-symbols-rounded align-middle" style="font-size:16px;">{{ mustKnowImageUploading && mustKnowImageTargetIdx === idx ? 'hourglass_top' : 'upload' }}</span>
                      </button>
                      <button type="button" @click="openMustKnowLibrary(idx)" class="flex-1 py-1 rounded-lg text-amber-600 hover:text-amber-700 hover:bg-amber-50" title="เลือกจากคลังรูป (ใช้ซ้ำได้หลายทริป)">
                        <span class="material-symbols-rounded align-middle" style="font-size:16px;">photo_library</span>
                      </button>
                    </div>
                  </div>
                  <!-- fields -->
                  <div class="flex-1 space-y-2 min-w-0">
                    <input v-model="item.name" placeholder="ชื่อรายการ (เช่น ข้าวไข่เจียว)" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 ring-amber-500/20" />
                    <div class="flex gap-2 items-center flex-wrap">
                      <select v-model="item.price_type" class="w-32 px-3 py-2.5 rounded-xl border border-gray-200 focus:ring-2 ring-amber-500/20 text-sm font-bold">
                        <option value="per_booking">คิดครั้งเดียว</option>
                        <option value="per_person">คิดต่อคน</option>
                      </select>
                      <div class="flex items-center gap-2">
                        <span class="text-gray-400 font-bold">฿</span>
                        <input v-model.number="item.price" type="number" placeholder="ราคา" class="w-24 px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 ring-amber-500/20" />
                      </div>
                    </div>
                  </div>
                  <button type="button" @click="removeItem('must_know_items', idx)" class="text-red-400 hover:text-red-600 p-2 mt-1">
                    <span class="material-symbols-rounded">delete</span>
                  </button>
                </div>
                <button type="button" @click="addItem('must_know_items')" class="w-full py-4 border-2 border-dashed border-amber-200 rounded-2xl text-amber-600 font-bold hover:bg-white hover:border-amber-400 transition-all flex items-center justify-center gap-2 group">
                  <span class="material-symbols-rounded group-hover:scale-110 transition-transform">add_circle</span> เพิ่มรายการใหม่
                </button>
              </div>
            </div>
            <div class="pt-4 border-t border-amber-200 space-y-3">
              <label class="text-sm font-black text-amber-700 uppercase tracking-widest pl-1 mb-1 block">หมายเหตุเพิ่มเติม</label>
              <textarea v-model="form.must_know.remarks" rows="2" placeholder="เช่น กรุณาแจ้งล่วงหน้า 1 วันหากต้องการสั่งอาหารเพิ่มเติม" class="w-full px-4 py-4 rounded-xl border border-gray-200 focus:ring-2 ring-amber-500/20 resize-none font-bold text-gray-700"></textarea>
            </div>

            <input ref="mustKnowImageInput" type="file" accept="image/*" class="hidden-file-input" @change="handleMustKnowImageSelect" />
            <input ref="itineraryImageInput" type="file" accept="image/*" multiple class="hidden-file-input" @change="handleItineraryImageSelect" />
          </div>

          <!-- Reusable image library picker -->
          <div v-if="showMustKnowLibrary" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="showMustKnowLibrary = false">
            <div class="bg-white rounded-3xl w-full max-w-2xl max-h-[80vh] overflow-hidden flex flex-col">
              <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <h3 class="font-black text-gray-800">เลือกรูปจากคลัง (ใช้ซ้ำได้หลายทริป)</h3>
                <button type="button" @click="showMustKnowLibrary = false" class="text-gray-400 hover:text-gray-600">
                  <span class="material-symbols-rounded">close</span>
                </button>
              </div>
              <div class="p-6 overflow-y-auto">
                <div v-if="mustKnowLibraryLoading" class="text-center text-gray-400 py-12 font-bold">กำลังโหลด...</div>
                <div v-else-if="!mustKnowLibrary.length" class="text-center text-gray-400 py-12 font-bold">ยังไม่มีรูปในคลัง — อัปโหลดรูปแรกได้เลย</div>
                <div v-else class="grid grid-cols-3 sm:grid-cols-4 gap-3">
                  <button v-for="(img, i) in mustKnowLibrary" :key="i" type="button" @click="pickMustKnowLibrary(img.url)" class="relative rounded-xl overflow-hidden border border-gray-200 hover:border-amber-400 aspect-square">
                    <img :src="img.url" alt="" class="w-full h-full object-cover" />
                    <span v-if="img.label" class="absolute bottom-0 inset-x-0 bg-black/55 text-white text-[10px] font-bold px-1.5 py-1 truncate text-left">{{ img.label }}</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Equipment rentals — ของที่ลูกค้าเช่าเพิ่มตอนจอง (คนละส่วนกับตัวเลือกเสริม) -->
        <div class="card section-card">
          <div class="section-header-flex">
            <h3 class="section-title text-sky-600">
              <span class="material-symbols-rounded">backpack</span> อุปกรณ์ให้เช่า
            </h3>
            <div class="section-actions-mini">
              <button type="button" @click="copySection('rental_items')" title="คัดลอกส่วนนี้">
                <span class="material-symbols-rounded">content_copy</span>
              </button>
              <button type="button" @click="pasteSection('rental_items')" title="วางข้อมูล">
                <span class="material-symbols-rounded">content_paste</span>
              </button>
            </div>
          </div>
          <div class="rental-editor bg-sky-50 p-6 rounded-[2rem] border border-sky-100 space-y-4">
            <p class="text-sm font-bold text-sky-700 pl-1">
              ลูกค้าเลือกจำนวนเองได้ตอนจอง (เช่น ถุงนอน 2 ใบ) — ราคาคิดต่อชิ้น
              ถ้าเป็นชุด ใส่ "ของในชุด" ไว้ด้วย (เช่น ชุดเต็นท์ = เต็นท์ 1 + ถุงนอน 1 + แผ่นรองนอน 1)
              แล้วใบเตรียมของจะแตกเป็นชิ้นให้เอง ดูได้ที่เมนู "อุปกรณ์เช่าที่ต้องเตรียม"
            </p>

            <div class="space-y-3">
              <div v-for="(item, idx) in form.rental_items" :key="idx" class="flex gap-3 items-start bg-white rounded-2xl border border-sky-100 p-3">
                <!-- รูปอุปกรณ์: อัปโหลดใหม่หรือหยิบจากคลังรูปเดิม -->
                <div class="shrink-0 w-16">
                  <div class="relative w-16 h-16 rounded-xl overflow-hidden border border-sky-200 bg-sky-50 flex items-center justify-center">
                    <img v-if="item.image_url" :src="item.image_url" alt="" class="w-full h-full object-cover" />
                    <span v-else class="material-symbols-rounded text-sky-300" style="font-size:26px;">backpack</span>
                    <button v-if="item.image_url" type="button" @click="removeRentalImage(idx)" class="absolute top-0.5 right-0.5 w-5 h-5 rounded-full bg-black/55 text-white flex items-center justify-center" title="ลบรูป">
                      <span class="material-symbols-rounded" style="font-size:13px;">close</span>
                    </button>
                  </div>
                  <div class="flex gap-1 mt-1">
                    <button type="button" @click="triggerRentalImage(idx)" :disabled="rentalImageUploading" class="flex-1 py-1 rounded-lg text-sky-600 hover:text-sky-700 hover:bg-sky-50" title="อัปโหลดรูปใหม่">
                      <span class="material-symbols-rounded align-middle" style="font-size:16px;">{{ rentalImageUploading && rentalImageTargetIdx === idx ? 'hourglass_top' : 'upload' }}</span>
                    </button>
                    <button type="button" @click="openRentalLibrary(idx)" class="flex-1 py-1 rounded-lg text-sky-600 hover:text-sky-700 hover:bg-sky-50" title="เลือกจากคลังรูป">
                      <span class="material-symbols-rounded align-middle" style="font-size:16px;">photo_library</span>
                    </button>
                  </div>
                </div>

                <div class="flex-1 space-y-2 min-w-0">
                  <input v-model="item.name" placeholder="ชื่ออุปกรณ์ (เช่น ถุงนอน, เต็นท์ 2 คน)" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 ring-sky-500/20" />
                  <textarea v-model="item.description" rows="2" maxlength="1000" placeholder="รายละเอียด (ไม่บังคับ เช่น เต็นท์โดม 2 ชั้น กางง่าย มีมุ้งกันแมลง)" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 ring-sky-500/20 text-sm resize-y"></textarea>

                  <!-- สเปกที่ลูกค้าชอบถามก่อนเช่า — แสดงเป็นป้ายบนการ์ดและในหน้ารายละเอียด -->
                  <div class="rounded-2xl bg-sky-50/70 border border-sky-100 p-3 space-y-2">
                    <span class="text-xs font-bold text-sky-700">
                      สเปกที่ลูกค้าเห็น <span class="text-gray-400 font-medium">(ไม่บังคับ ช่องไหนว่างไม่แสดง)</span>
                    </span>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                      <label class="block">
                        <span class="block text-[11px] font-bold text-gray-500 mb-1">นอนได้ (คน)</span>
                        <input v-model.number="item.sleeps" type="number" min="0" max="99" placeholder="เช่น 2" class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm focus:ring-2 ring-sky-500/20" />
                      </label>
                      <label class="block">
                        <span class="block text-[11px] font-bold text-gray-500 mb-1">น้ำหนัก</span>
                        <input v-model="item.weight" maxlength="60" placeholder="เช่น 2.3 กก." class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm focus:ring-2 ring-sky-500/20" />
                      </label>
                      <label class="block">
                        <span class="block text-[11px] font-bold text-gray-500 mb-1">ขนาด</span>
                        <input v-model="item.size" maxlength="120" placeholder="เช่น กาง 210×140×110 ซม." class="w-full px-3 py-2 rounded-xl border border-gray-200 text-sm focus:ring-2 ring-sky-500/20" />
                      </label>
                    </div>

                    <div v-for="(spec, sIdx) in item.specs || []" :key="`spec-${sIdx}`" class="flex items-center gap-2">
                      <input v-model="spec.label" maxlength="40" placeholder="หัวข้อ (เช่น กันหนาว)" class="w-36 shrink-0 px-3 py-2 rounded-xl border border-gray-200 text-sm focus:ring-2 ring-sky-500/20" />
                      <input v-model="spec.value" maxlength="120" placeholder="ค่า (เช่น ถึง 5°C)" class="flex-1 min-w-0 px-3 py-2 rounded-xl border border-gray-200 text-sm focus:ring-2 ring-sky-500/20" />
                      <button type="button" @click="removeRentalSpec(idx, sIdx)" class="text-red-300 hover:text-red-500 shrink-0">
                        <span class="material-symbols-rounded" style="font-size:18px;">close</span>
                      </button>
                    </div>
                    <button v-if="(item.specs || []).length < RENTAL_SPEC_MAX" type="button" @click="addRentalSpec(idx)" class="text-xs font-bold text-sky-600 hover:text-sky-700 flex items-center gap-1">
                      <span class="material-symbols-rounded" style="font-size:16px;">add_circle</span> เพิ่มสเปกอื่น (อุณหภูมิ วัสดุ กันน้ำ …)
                    </button>
                  </div>
                  <div class="flex items-center gap-2">
                    <span class="text-gray-400 font-bold">฿</span>
                    <input v-model.number="item.price" type="number" min="0" placeholder="ราคาต่อชิ้น" class="w-32 px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 ring-sky-500/20" />
                    <span class="text-gray-400 text-sm font-bold">/ ชิ้น</span>
                  </div>

                  <!-- ชุดนี้ประกอบด้วยอะไร — ใบเตรียมของแตกเป็นชิ้นตามนี้ ไม่กระทบราคา -->
                  <div class="rounded-2xl bg-sky-50/70 border border-sky-100 p-3 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                      <span class="text-xs font-bold text-sky-700">
                        ของในชุด
                        <span v-if="item.parts?.length" class="text-sky-500">
                          · {{ item.parts.length }} อย่าง รวม {{ setPieces(item) }} ชิ้น/ชุด
                        </span>
                        <span v-else class="text-gray-400 font-medium">(ไม่ใส่ก็ได้ ถ้าเป็นของชิ้นเดียว)</span>
                      </span>
                      <button type="button" @click="addRentalPart(idx)" class="text-xs font-bold text-sky-600 hover:text-sky-700 flex items-center gap-1">
                        <span class="material-symbols-rounded" style="font-size:16px;">add_circle</span> เพิ่มของในชุด
                      </button>
                    </div>

                    <div v-for="(part, pIdx) in item.parts || []" :key="pIdx" class="flex items-center gap-2">
                      <input v-model="part.name" placeholder="ชื่อของ (เช่น ถุงนอน)" class="flex-1 min-w-0 px-3 py-2 rounded-xl border border-gray-200 text-sm focus:ring-2 ring-sky-500/20" />
                      <input v-model.number="part.quantity" type="number" min="1" max="99" class="w-16 px-3 py-2 rounded-xl border border-gray-200 text-sm text-center focus:ring-2 ring-sky-500/20" />
                      <span class="text-gray-400 text-xs font-bold shrink-0">ชิ้น/ชุด</span>
                      <button type="button" @click="removeRentalPart(idx, pIdx)" class="text-red-300 hover:text-red-500 shrink-0">
                        <span class="material-symbols-rounded" style="font-size:18px;">close</span>
                      </button>
                    </div>
                  </div>
                </div>

                <button type="button" @click="removeItem('rental_items', idx)" class="text-red-400 hover:text-red-600 p-2 mt-1">
                  <span class="material-symbols-rounded">delete</span>
                </button>
              </div>

              <button type="button" @click="addItem('rental_items')" class="w-full py-4 border-2 border-dashed border-sky-200 rounded-2xl text-sky-600 font-bold hover:bg-white hover:border-sky-400 transition-all flex items-center justify-center gap-2 group">
                <span class="material-symbols-rounded group-hover:scale-110 transition-transform">add_circle</span> เพิ่มอุปกรณ์ให้เช่า
              </button>
            </div>

            <input ref="rentalImageInput" type="file" accept="image/*" class="hidden-file-input" @change="handleRentalImageSelect" />
          </div>

          <div v-if="showRentalLibrary" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="showRentalLibrary = false">
            <div class="bg-white rounded-3xl w-full max-w-2xl max-h-[80vh] overflow-hidden flex flex-col">
              <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
                <h3 class="font-black text-gray-800">เลือกรูปจากคลัง</h3>
                <button type="button" @click="showRentalLibrary = false" class="text-gray-400 hover:text-gray-600">
                  <span class="material-symbols-rounded">close</span>
                </button>
              </div>
              <div class="p-6 overflow-y-auto">
                <div v-if="rentalLibraryLoading" class="text-center text-gray-400 py-12 font-bold">กำลังโหลด...</div>
                <div v-else-if="!rentalLibrary.length" class="text-center text-gray-400 py-12 font-bold">ยังไม่มีรูปในคลัง — อัปโหลดรูปแรกได้เลย</div>
                <div v-else class="grid grid-cols-3 sm:grid-cols-4 gap-3">
                  <button v-for="(img, i) in rentalLibrary" :key="i" type="button" @click="pickRentalLibrary(img.url)" class="relative rounded-xl overflow-hidden border border-gray-200 hover:border-sky-400 aspect-square">
                    <img :src="img.url" alt="" class="w-full h-full object-cover" />
                    <span v-if="img.label" class="absolute bottom-0 inset-x-0 bg-black/55 text-white text-[10px] font-bold px-1.5 py-1 truncate text-left">{{ img.label }}</span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- เอกสารที่ต้องแนบ — ทริปไหนต้องใช้อะไร แอดมินกำหนดเองตรงนี้ -->
        <div class="card section-card">
          <div class="section-header-flex">
            <h3 class="section-title text-violet-600">
              <span class="material-symbols-rounded">attach_file</span> เอกสารที่ต้องแนบตอนจอง
            </h3>
            <div class="section-actions-mini">
              <button type="button" @click="copySection('document_requirements')" title="คัดลอกส่วนนี้">
                <span class="material-symbols-rounded">content_copy</span>
              </button>
              <button type="button" @click="pasteSection('document_requirements')" title="วางข้อมูล">
                <span class="material-symbols-rounded">content_paste</span>
              </button>
            </div>
          </div>
          <div class="bg-violet-50 p-6 rounded-[2rem] border border-violet-100 space-y-4">
            <p class="text-sm font-bold text-violet-700 pl-1">
              เว้นว่างไว้ = ทริปนี้ไม่ต้องแนบเอกสาร · ลูกค้าจะเห็นช่องแนบไฟล์รายคนในหน้าจอง
              ทั้งบนเว็บและในแอป และตามมาแนบทีหลังได้จากหน้ารายละเอียดการจอง
            </p>

            <div class="space-y-3">
              <div v-for="(doc, idx) in form.document_requirements" :key="idx" class="bg-white rounded-2xl border border-violet-100 p-3 flex gap-3 items-start">
                <div class="flex-1 space-y-2 min-w-0">
                  <input v-model="doc.label" placeholder="ชื่อเอกสาร (เช่น ใบรับรองแพทย์, บัตรดำน้ำ)" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 ring-violet-500/20 font-bold" />
                  <input v-model="doc.note" placeholder="หมายเหตุ เช่น ใช้สำหรับยื่นขออนุญาตเข้าเขตอุทยาน" class="w-full px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 ring-violet-500/20 text-sm" />
                  <!-- วิธีกรอก/แนบ — ลูกค้ากด "ดูวิธีแนบ" ข้างช่องแนบไฟล์แล้วเห็นเป็นข้อ ๆ พร้อมรูปตัวอย่าง -->
                  <textarea v-model="doc.guide" rows="3" maxlength="1000"
                    placeholder="วิธีกรอก/แนบ บรรทัดละข้อ (ไม่บังคับ) เช่น&#10;ถ่ายหน้าที่มีชื่อและเลขบัตร&#10;เซ็นรับรองสำเนาถูกต้องก่อนถ่าย"
                    class="w-full px-4 py-2.5 rounded-xl border border-gray-200 focus:ring-2 ring-violet-500/20 text-sm resize-y"></textarea>
                  <div class="flex items-center gap-3">
                    <div class="relative w-16 h-16 shrink-0 rounded-xl overflow-hidden border border-violet-200 bg-violet-50 flex items-center justify-center">
                      <img v-if="doc.example_image_url" :src="doc.example_image_url" alt="" class="w-full h-full object-cover" />
                      <span v-else class="material-symbols-rounded text-violet-300" style="font-size:26px;">image</span>
                      <button v-if="doc.example_image_url" type="button" @click="doc.example_image_url = ''" class="absolute top-0.5 right-0.5 w-5 h-5 rounded-full bg-black/55 text-white flex items-center justify-center" title="ลบรูป">
                        <span class="material-symbols-rounded" style="font-size:13px;">close</span>
                      </button>
                    </div>
                    <div class="min-w-0">
                      <button type="button" @click="triggerDocExample(idx)" :disabled="docExampleUploading" class="text-sm font-bold text-violet-600 hover:text-violet-700 flex items-center gap-1 disabled:opacity-50">
                        <span class="material-symbols-rounded" style="font-size:18px;">{{ docExampleUploading && docExampleTargetIdx === idx ? 'hourglass_top' : 'upload' }}</span>
                        {{ doc.example_image_url ? 'เปลี่ยนรูปตัวอย่าง' : 'อัปโหลดรูปตัวอย่าง' }}
                      </button>
                      <p class="text-xs text-gray-400 mt-0.5">รูปเอกสารที่แนบถูกต้อง (ปิดข้อมูลส่วนตัวในรูปก่อน) — ไม่บังคับ</p>
                    </div>
                  </div>
                  <label class="flex items-center gap-2 text-sm font-bold text-gray-600 pl-1 cursor-pointer select-none">
                    <input type="checkbox" v-model="doc.required" class="w-4 h-4 accent-violet-600" />
                    บังคับแนบ — ต้องแนบครบทุกคนก่อนวันเดินทาง (ลูกค้าจองก่อนแล้วแนบทีหลังได้)
                  </label>
                </div>
                <button type="button" @click="removeItem('document_requirements', idx)" class="text-red-400 hover:text-red-600 p-2 mt-1">
                  <span class="material-symbols-rounded">delete</span>
                </button>
              </div>

              <button type="button" @click="addItem('document_requirements')" class="w-full py-4 border-2 border-dashed border-violet-200 rounded-2xl text-violet-600 font-bold hover:bg-white hover:border-violet-400 transition-all flex items-center justify-center gap-2 group">
                <span class="material-symbols-rounded group-hover:scale-110 transition-transform">add_circle</span> เพิ่มเอกสารที่ต้องแนบ
              </button>
              <input ref="docExampleInput" type="file" accept="image/*" class="hidden-file-input" @change="handleDocExampleSelect" />
            </div>

            <!-- สิ่งที่ต้องพกติดตัว — เข้าไปอยู่ในข้อความห้องแชทคืนก่อนเดินทาง -->
            <div class="bg-white rounded-2xl border border-violet-100 p-4 space-y-2">
              <label class="block font-bold text-gray-700">สิ่งที่ต้องพกไปวันเดินทาง</label>
              <input v-model="form.checkin_bring" maxlength="255" placeholder="เช่น บัตรประชาชน (เว้นว่าง = ไม่ต้องพกอะไรเป็นพิเศษ)" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:ring-2 ring-violet-500/20 font-bold" />
              <div class="flex flex-wrap gap-2">
                <button v-for="preset in checkinBringPresets" :key="preset" type="button" @click="form.checkin_bring = preset"
                        class="px-3 py-1.5 rounded-full border border-violet-200 text-violet-600 text-sm font-bold hover:bg-violet-50">
                  {{ preset }}
                </button>
                <button type="button" @click="form.checkin_bring = ''" class="px-3 py-1.5 rounded-full border border-gray-200 text-gray-500 text-sm font-bold hover:bg-gray-50">
                  ไม่ต้องพก
                </button>
              </div>
              <p class="text-sm text-gray-500">
                ข้อความคืนก่อนเดินทางในห้องแชทจะเป็น
                <span class="font-bold text-gray-700">“{{ checkinBringPreview }}”</span>
              </p>
            </div>
          </div>
        </div>

        <!-- Gallery -->
        <div class="card section-card">
          <div class="section-header-flex">
            <h3 class="section-title"><span class="material-symbols-rounded">photo_library</span> รูปภาพเพิ่มเติมในแกลเลอรี่</h3>
            <span class="media-count" v-if="form.gallery.length">{{ form.gallery.length }} รูป</span>
          </div>
          <p class="media-hint">ลากการ์ดเพื่อสลับลำดับ หรือกดปุ่มบนรูปเพื่อเปลี่ยน/ลบ — สูงสุด 10MB ต่อไฟล์</p>

          <div class="gallery-grid-editor mt-4" v-if="form.gallery.length">
            <div
              v-for="(img, idx) in form.gallery"
              :key="`gallery-${idx}-${img}`"
              class="gallery-item-preview"
              :class="{ 'is-dragging': dragField === 'gallery' && dragIndex === idx }"
              draggable="true"
              @dragstart="startDrag('gallery', idx)"
              @dragover.prevent
              @drop.prevent="dropOnItem('gallery', idx)"
              @dragend="endDrag"
            >
              <img :src="img" alt="" />
              <span class="media-index">{{ idx + 1 }}</span>
              <div class="media-actions">
                <button type="button" title="เลื่อนไปทางซ้าย" :disabled="idx === 0" @click="moveItem('gallery', idx, -1)">
                  <span class="material-symbols-rounded">chevron_left</span>
                </button>
                <button type="button" title="เปลี่ยนรูปนี้" @click="triggerGalleryReplace(idx)">
                  <span class="material-symbols-rounded">{{ galleryReplacingIdx === idx ? 'sync' : 'edit' }}</span>
                </button>
                <button type="button" class="danger" title="ลบรูปนี้" @click="removeItem('gallery', idx)">
                  <span class="material-symbols-rounded">delete</span>
                </button>
                <button type="button" title="เลื่อนไปทางขวา" :disabled="idx === form.gallery.length - 1" @click="moveItem('gallery', idx, 1)">
                  <span class="material-symbols-rounded">chevron_right</span>
                </button>
              </div>
            </div>
          </div>
          <p v-else class="media-empty">ยังไม่มีรูปในแกลเลอรี่</p>

          <div class="media-add-row">
            <button type="button" class="gallery-add-btn" :disabled="galleryUploading" @click="triggerGalleryUpload">
              <span class="material-symbols-rounded animate-spin" v-if="galleryUploading">sync</span>
              <span class="material-symbols-rounded" v-else>add_photo_alternate</span>
              <span>{{ galleryUploading ? 'กำลังอัปโหลด...' : 'อัปโหลดใหม่' }}</span>
            </button>
            <button type="button" class="gallery-add-btn ghost" @click="openMediaLibrary('gallery')">
              <span class="material-symbols-rounded">photo_library</span>
              <span>เลือกจากคลัง</span>
            </button>
          </div>
          <input ref="galleryInput" type="file" multiple accept="image/*" class="hidden-file-input" @change="handleGallerySelect" />
          <input ref="galleryReplaceInput" type="file" accept="image/*" class="hidden-file-input" @change="handleGalleryReplaceSelect" />
        </div>

        <!-- Videos -->
        <div class="card section-card">
          <div class="section-header-flex">
            <h3 class="section-title"><span class="material-symbols-rounded">videocam</span> วิดีโอทริป</h3>
            <span class="media-count" v-if="form.videos.length">{{ form.videos.length }} คลิป</span>
          </div>
          <p class="media-hint">แสดงในแอปถัดจากรูปภาพ — ลากการ์ดเพื่อสลับลำดับ, รองรับ mp4, mov (สูงสุด 200MB ต่อไฟล์)</p>
          <p class="media-hint">กด <span class="material-symbols-rounded inline-icon">star</span> ที่คลิปเพื่อใช้เป็น<b>วิดีโอหน้าปก</b> — แอปจะเล่นวนแบบปิดเสียงแทนรูปปก แนะนำคลิปสั้น 10–30 วินาที ไม่เกิน ~20MB เพราะลูกค้าส่วนใหญ่ดูผ่านเน็ตมือถือ</p>

          <div class="gallery-grid-editor mt-4" v-if="form.videos.length">
            <div
              v-for="(vid, idx) in form.videos"
              :key="`video-${idx}-${vid}`"
              class="gallery-item-preview"
              :class="{ 'is-dragging': dragField === 'videos' && dragIndex === idx }"
              draggable="true"
              @dragstart="startDrag('videos', idx)"
              @dragover.prevent
              @drop.prevent="dropOnItem('videos', idx)"
              @dragend="endDrag"
            >
              <video :src="vid" muted playsinline preload="metadata"></video>
              <span class="video-play-badge"><span class="material-symbols-rounded">play_arrow</span></span>
              <span class="media-index">{{ idx + 1 }}</span>
              <span v-if="form.cover_video === vid" class="cover-video-badge">หน้าปก</span>
              <div class="media-actions">
                <button type="button" title="เลื่อนไปทางซ้าย" :disabled="idx === 0" @click="moveItem('videos', idx, -1)">
                  <span class="material-symbols-rounded">chevron_left</span>
                </button>
                <button
                  type="button"
                  :class="{ 'is-cover': form.cover_video === vid }"
                  :title="form.cover_video === vid ? 'เลิกใช้เป็นวิดีโอหน้าปก' : 'ใช้เป็นวิดีโอหน้าปก'"
                  @click="toggleCoverVideo(vid)"
                >
                  <span class="material-symbols-rounded">{{ form.cover_video === vid ? 'star' : 'star_outline' }}</span>
                </button>
                <button type="button" class="danger" title="ลบวิดีโอนี้" @click="removeItem('videos', idx)">
                  <span class="material-symbols-rounded">delete</span>
                </button>
                <button type="button" title="เลื่อนไปทางขวา" :disabled="idx === form.videos.length - 1" @click="moveItem('videos', idx, 1)">
                  <span class="material-symbols-rounded">chevron_right</span>
                </button>
              </div>
            </div>
          </div>
          <p v-else class="media-empty">ยังไม่มีวิดีโอ</p>
          <p v-if="coverVideoIndex >= 0" class="cover-video-note">
            <span class="material-symbols-rounded">star</span>
            วิดีโอหน้าปก: คลิปที่ {{ coverVideoIndex + 1 }}
            <button type="button" class="link-btn" @click="form.cover_video = ''">เลิกใช้</button>
          </p>

          <div class="video-upload-panel" v-if="videoUploading && videoUploads.length">
            <div class="video-upload-head">
              <span class="material-symbols-rounded animate-spin">progress_activity</span>
              <span>กำลังอัปโหลด {{ videoUploads.length }} ไฟล์ — {{ videoUploadPercent }}%</span>
            </div>
            <div class="video-upload-file" v-for="(up, i) in videoUploads" :key="`up-${i}`">
              <div class="video-upload-file-head">
                <span class="video-upload-name">{{ up.name }}</span>
                <span class="video-upload-meta" :class="{ 'is-failed': up.failed }">
                  {{ up.failed ? 'ล้มเหลว' : up.done ? 'เสร็จแล้ว' : `${formatBytes(up.loaded)} / ${formatBytes(up.size)}` }}
                </span>
              </div>
              <div class="upload-progress">
                <div
                  class="progress-bar"
                  :class="{ 'is-failed': up.failed }"
                  :style="{ width: Math.round((up.loaded / up.size) * 100) + '%' }"
                ></div>
              </div>
            </div>
            <p class="video-upload-hint">อย่าปิดหน้านี้จนกว่าจะอัปโหลดเสร็จ</p>
          </div>

          <div class="media-add-row">
            <button type="button" class="gallery-add-btn" :disabled="videoUploading" @click="triggerVideoUpload">
              <span class="material-symbols-rounded animate-spin" v-if="videoUploading">sync</span>
              <span class="material-symbols-rounded" v-else>video_call</span>
              <span>{{ videoUploading ? `กำลังอัปโหลด ${videoUploadPercent}%` : 'อัปโหลดวิดีโอ' }}</span>
            </button>
            <button type="button" class="gallery-add-btn ghost" @click="openMediaLibrary('videos')">
              <span class="material-symbols-rounded">video_library</span>
              <span>เลือกจากคลัง</span>
            </button>
          </div>
          <input ref="videoInput" type="file" multiple accept="video/mp4,video/quicktime,video/x-m4v" class="hidden-file-input" @change="handleVideoSelect" />
        </div>
      </div>

      <!-- Sidebar Content -->
      <div class="edit-sidebar">
        <!-- ข้อมูลที่ต้องกรอก — กดรายการที่ยังขาดเพื่อเลื่อนไปที่ช่องนั้น -->
        <div class="card sidebar-card required-card" :class="{ 'is-complete': requiredDone === requiredChecklist.length }">
          <h3 class="sidebar-title required-title">
            <span>ข้อมูลที่ต้องกรอก</span>
            <span class="required-count">{{ requiredDone }}/{{ requiredChecklist.length }}</span>
          </h3>
          <div class="sidebar-body">
            <div class="required-progress"><span :style="{ width: `${requiredPercent}%` }"></span></div>
            <p class="required-summary">
              {{ requiredDone === requiredChecklist.length
                ? 'กรอกครบแล้ว พร้อมบันทึก'
                : `ยังขาดอีก ${requiredChecklist.length - requiredDone} ช่อง — ช่องที่มี * ต้องกรอก` }}
            </p>
            <ul class="required-list">
              <li v-for="item in requiredChecklist" :key="item.field">
                <button type="button" class="required-item" :class="{ done: item.done }" @click="scrollToField(item.field)">
                  <span class="material-symbols-rounded">{{ item.done ? 'check_circle' : 'radio_button_unchecked' }}</span>
                  <span class="required-label">{{ item.label }}</span>
                  <span v-if="item.note" class="required-note">{{ item.note }}</span>
                </button>
              </li>
            </ul>
          </div>
        </div>

        <!-- Publish Card -->
        <div class="card sidebar-card publish-card">
          <h3 class="sidebar-title">การเผยแพร่</h3>
          <div class="sidebar-body">
            <div class="form-group mb-4">
              <label>สถานะ</label>
              <select v-model="form.status" class="status-select" :class="`status-${form.status}`">
                <option value="active">ใช้งาน</option>
                <option value="inactive">ปิด</option>
                <option value="full">เต็ม</option>
              </select>
            </div>
            <div class="toggles-list">
              <label class="toggle-item">
                <input type="checkbox" v-model="form.is_featured" />
                <span class="toggle-content">
                  <span class="material-symbols-rounded text-amber-500">star</span>
                  แนะนำบนหน้าหลัก
                </span>
              </label>
              <label class="toggle-item">
                <input type="checkbox" v-model="form.is_women_only" />
                <span class="toggle-content">
                  <span class="material-symbols-rounded text-pink-500">woman</span>
                  ทริปสำหรับผู้หญิงเท่านั้น
                </span>
              </label>
            </div>

            <!-- แจ้งเตือน "ทริปใหม่เปิดให้จองแล้ว" ถึงลูกค้าทุกคน -->
            <div class="notify-box">
              <template v-if="newTripNoticeApplies">
                <label class="toggle-item">
                  <input type="checkbox" v-model="notifyCustomers" />
                  <span class="toggle-content">
                    <span class="material-symbols-rounded text-sky-600">{{ notifyCustomers ? 'notifications_active' : 'notifications_off' }}</span>
                    แจ้งเตือนลูกค้าว่ามีทริปใหม่
                  </span>
                </label>
                <p class="field-hint">
                  {{ notifyCustomers
                    ? `บันทึกแล้วส่งแจ้งเตือน "ทริปใหม่เปิดให้จองแล้ว" ถึงลูกค้าทุกคนที่เปิดรับข่าวโปรโมชัน (ครั้งเดียวต่อทริป) · ถ้าตรงช่วงเวลาเงียบ ระบบรอส่งตอนเช้า`
                    : 'บันทึกแบบเงียบ ไม่แจ้งลูกค้า — กดแจ้งทีหลังได้ในหน้าแก้ไขทริปนี้' }}
                </p>
              </template>
              <template v-else-if="isEdit && announcement">
                <div v-if="announcement.announced" class="notify-state done">
                  <span class="material-symbols-rounded">notifications_active</span>
                  <span>แจ้งลูกค้าว่ามีทริปใหม่แล้ว · {{ formatAnnouncedAt(announcement.announced_at) }}</span>
                </div>
                <template v-else-if="originalStatus === 'active'">
                  <div class="notify-state">
                    <span class="material-symbols-rounded">notifications_off</span>
                    <span>ยังไม่ได้แจ้งลูกค้าว่ามีทริปใหม่</span>
                  </div>
                  <button type="button" class="btn-secondary notify-btn" :disabled="announcing" @click="announceNow">
                    <span class="material-symbols-rounded" :class="{ 'animate-spin': announcing }">{{ announcing ? 'sync' : 'campaign' }}</span>
                    แจ้งลูกค้าตอนนี้
                  </button>
                  <p class="field-hint">
                    ส่งได้ครั้งเดียวต่อทริป{{ announcement.quiet_until ? ` · ตอนนี้อยู่ในช่วงเวลาเงียบ ระบบจะรอส่ง ${formatAnnouncedAt(announcement.quiet_until)}` : '' }}
                  </p>
                </template>
                <p v-else class="field-hint">ทริปปิดอยู่ — ตอนเปลี่ยนเป็น "ใช้งาน" จะเลือกได้ว่าจะแจ้งลูกค้าหรือไม่</p>
              </template>
              <p v-else-if="!isEdit" class="field-hint">ทริปที่ยังไม่ "ใช้งาน" จะไม่แจ้งลูกค้า — เลือกแจ้งได้ตอนเปิดใช้งานทริป</p>
            </div>
          </div>
          <div class="sidebar-footer">
            <button class="btn-primary w-full" @click="submitForm" :disabled="submitting">
              <span class="material-symbols-rounded animate-spin" v-if="submitting">sync</span>
              {{ isEdit ? 'บันทึกการเปลี่ยนแปลง' : 'สร้างทริป' }}
            </button>
          </div>
        </div>

        <!-- Details Card -->
        <div class="card sidebar-card">
          <h3 class="sidebar-title">ข้อมูลพื้นฐาน</h3>
          <div class="sidebar-body space-y-4">
            <div class="form-group">
              <label>ประเภท *</label>
              <select v-model="form.type" required data-required-field="type" :class="{ 'is-missing': isMissing('type') }">
                <option v-for="cat in categoriesStore.categories" :key="cat.id" :value="cat.slug">
                  {{ cat.name }}
                </option>
              </select>
            </div>
            <div class="form-group">
              <label>ระดับความยาก *</label>
              <select v-model="form.difficulty" required data-required-field="difficulty" :class="{ 'is-missing': isMissing('difficulty') }">
                <option value="easy">ง่าย</option>
                <option value="medium">ปานกลาง</option>
                <option value="hard">ยาก</option>
              </select>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div class="form-group">
                <label>จำนวนวัน *</label>
                <input v-model.number="form.duration_days" type="number" min="1" required data-required-field="duration_days" :class="{ 'is-missing': isMissing('duration_days') }" />
              </div>
              <div class="form-group">
                <label>จำนวนคนสูงสุด *</label>
                <input v-model.number="form.max_participants" type="number" min="1" required data-required-field="max_participants" :class="{ 'is-missing': isMissing('max_participants') }" />
              </div>
            </div>
            <!-- ทัวร์ครึ่งวัน/เดย์ทริป: กรอกชั่วโมงแล้วลูกค้าเห็น "6–8 ชม." แทน "1 วัน" -->
            <div class="form-group">
              <label>ระยะเวลาเป็นชั่วโมง (ทัวร์ครึ่งวัน)</label>
              <div class="grid grid-cols-2 gap-3">
                <input v-model.number="form.duration_hours_min" type="number" min="1" max="24" placeholder="ตั้งแต่ เช่น 6" />
                <input v-model.number="form.duration_hours_max" type="number" min="1" max="24" placeholder="ถึง เช่น 8" />
              </div>
              <p class="text-xs text-gray-500 mt-1">เว้นว่าง = ทริปปกติ แสดงเป็นจำนวนวัน · ใส่ช่องเดียว = "5 ชม."</p>
            </div>
            <div class="form-group">
              <label>ภาษาที่ไกด์พูดได้</label>
              <div class="flex flex-wrap gap-2">
                <label
                  v-for="lang in GUIDE_LANGUAGE_OPTIONS"
                  :key="lang.code"
                  class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border text-sm cursor-pointer"
                  :class="form.guide_languages.includes(lang.code) ? 'border-[var(--color-accent)] bg-[var(--color-accent)]/10 font-bold' : 'border-gray-200'"
                >
                  <input v-model="form.guide_languages" type="checkbox" :value="lang.code" class="sr-only" />
                  {{ lang.label }}
                </label>
              </div>
              <p class="text-xs text-gray-500 mt-1">ไม่ติ๊ก = ไม่แสดงบนหน้าทริป</p>
            </div>
            <!-- แพ็กเกจแบบ Klook: ทริปที่ใส่กลุ่มเดียวกันขึ้นเป็นปุ่มสลับกันในหน้าตัวเลือกทัวร์ครึ่งวัน -->
            <div class="form-group">
              <label>แพ็กเกจ (ทัวร์ครึ่งวัน)</label>
              <div class="grid grid-cols-1 sm:grid-cols-[1fr_1.4fr_90px] gap-3">
                <input v-model.trim="form.package_group" type="text" maxlength="60" placeholder="รหัสกลุ่ม เช่น cm-raintree" />
                <input v-model.trim="form.package_label" type="text" maxlength="120" placeholder="ชื่อบนปุ่ม เช่น ทัวร์ชมต้นจามจุรียักษ์" />
                <input v-model.number="form.package_sort" type="number" min="0" max="999" placeholder="ลำดับ" />
              </div>
              <p class="text-xs text-gray-500 mt-1">
                ทริปที่ใส่รหัสกลุ่มเดียวกันจะขึ้นเป็นปุ่มแพ็กเกจให้ลูกค้าสลับกันในหน้าเลือกตัวเลือก
                แต่ละแพ็กเกจมีราคาและรอบของตัวเอง · ชื่อบนปุ่มว่าง = ใช้ชื่อทริป · ลำดับน้อยขึ้นก่อน
              </p>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div class="form-group">
                <label>ระยะทางรวม (กม.)</label>
                <input v-model.number="form.distance_km" type="number" min="0" step="0.1" placeholder="เช่น 12.5" />
              </div>
              <div class="form-group">
                <label>ความสูงสะสม (ม.)</label>
                <input v-model.number="form.elevation_gain_m" type="number" min="0" step="1" placeholder="เช่น 900" />
              </div>
            </div>
            <p class="text-xs text-gray-400 mt-1">ใช้โชว์ในการ์ดสรุปทริป (Recap) ของลูกค้า — เว้นว่างได้</p>
          </div>
        </div>

        <!-- Medal Card — เหรียญพิชิตที่ลูกค้าได้ในแอปหลังเดินทริปนี้จบ -->
        <div class="card sidebar-card">
          <h3 class="sidebar-title">เหรียญพิชิต</h3>
          <div class="sidebar-body">
            <p class="field-hint medal-intro">
              ลูกค้าที่เดินทริปนี้จบ (เช็คอินแล้ว) ได้เหรียญนี้ในแอป พร้อมเลข Finisher และแชร์ลงโซเชียลได้
              — เว้นว่างทุกช่องได้ ระบบเดาจากชื่อและประเภททริปให้
            </p>

            <div class="medal-preview" :class="{ 'medal-preview--dark': medalPreviewDark }">
              <MedalArt :design="medalPreview" :geometry="medalOptions.geometry" :year="currentBuddhistYear" :size="170" />
              <button type="button" class="medal-preview-toggle" @click="medalPreviewDark = !medalPreviewDark">
                <span class="material-symbols-rounded">{{ medalPreviewDark ? 'light_mode' : 'dark_mode' }}</span>
                {{ medalPreviewDark ? 'พื้นสว่าง' : 'พื้นเข้ม' }}
              </button>
            </div>

            <div class="form-group">
              <label>ชื่อบนเหรียญ</label>
              <input v-model="form.medal_name" type="text" maxlength="40" :placeholder="defaultMedalName || 'เช่น พิชิตโบลาเวน'" />
              <p class="field-hint">เว้นว่าง = ใช้ชื่อทริปโดยตัดจำนวนวันออก</p>
            </div>

            <div class="form-group">
              <label>ไอคอน <span v-if="!form.medal_icon" class="medal-auto">อัตโนมัติ</span></label>
              <div class="medal-icon-grid">
                <button
                  v-for="opt in medalOptions.icons"
                  :key="opt.value"
                  type="button"
                  class="medal-icon-btn"
                  :class="{ active: medalPreview.icon === opt.value }"
                  :title="opt.label"
                  @click="form.medal_icon = form.medal_icon === opt.value ? '' : opt.value"
                >
                  <span class="material-symbols-rounded">{{ opt.value }}</span>
                </button>
              </div>
            </div>

            <div class="form-group">
              <label>สีเหรียญ <span v-if="!form.medal_color" class="medal-auto">อัตโนมัติ</span></label>
              <div class="medal-swatches">
                <button
                  v-for="opt in medalOptions.colors"
                  :key="opt.value"
                  type="button"
                  class="medal-swatch"
                  :class="{ active: medalPreview.color === opt.value }"
                  :style="{ background: opt.value }"
                  :title="opt.label"
                  @click="form.medal_color = form.medal_color === opt.value ? '' : opt.value"
                ></button>
                <label class="medal-swatch medal-swatch--custom" title="เลือกสีเอง">
                  <input type="color" :value="medalPreview.color" @input="form.medal_color = $event.target.value.toUpperCase()" />
                  <span class="material-symbols-rounded">colorize</span>
                </label>
              </div>
            </div>

            <div class="form-group">
              <label>ภาพเหรียญที่ออกแบบเอง (ถ้ามี)</label>
              <div class="medal-image-actions">
                <button type="button" class="medal-upload-btn" :disabled="medalImageUploading" @click="medalImageInput?.click()">
                  <span class="material-symbols-rounded">{{ medalImageUploading ? 'hourglass_top' : 'upload' }}</span>
                  {{ form.medal_image ? 'เปลี่ยนภาพ' : 'อัปโหลดภาพเหรียญ' }}
                </button>
                <button v-if="form.medal_image" type="button" class="medal-remove-btn" @click="form.medal_image = ''">
                  <span class="material-symbols-rounded">close</span>
                  ใช้เหรียญแม่แบบ
                </button>
              </div>
              <input ref="medalImageInput" type="file" accept="image/png,image/webp" class="hidden-file-input" @change="handleMedalImageSelect" />
              <p class="field-hint">PNG/WebP พื้นหลังโปร่ง ทรงจัตุรัส (มีริบบิ้นได้ สูงกว่ากว้างไม่เกิน 1.3 เท่า) แนะนำ 1200×1200 px ขั้นต่ำ 600 px — ใส่แล้วจะแทนเหรียญแม่แบบทั้งดวง ชื่อ/ไอคอน/สีด้านบนไม่ถูกใช้ ดังนั้นใส่ชื่อทริปไว้ในภาพด้วย</p>
            </div>
          </div>
        </div>

        <!-- Pricing Card -->
        <div class="card sidebar-card bg-green-50/30 border-green-100">
          <h3 class="sidebar-title text-green-800">ราคา</h3>
          <div class="sidebar-body">
            <div class="form-group">
              <label>ราคาต่อคน (฿) *</label>
              <div class="price-input-wrapper">
                <span class="currency-symbol">฿</span>
                <input v-model.number="form.price_per_person" type="number" min="0" required class="price-input" data-required-field="price_per_person" :class="{ 'is-missing': isMissing('price_per_person') }" />
              </div>
            </div>
          </div>
        </div>

        <!-- Thumbnail Image Card -->
        <div class="card sidebar-card">
          <h3 class="sidebar-title">รูปประจำทริป (Thumbnail)</h3>
          <div class="sidebar-body">
            <div class="cover-upload-area">
              <div class="cover-preview" v-if="thumbnailPreview || form.thumbnail_image" @click="triggerThumbnailInput">
                <img :src="thumbnailPreview || form.thumbnail_image" alt="Thumbnail preview" />
                <div class="cover-overlay">
                  <span class="material-symbols-rounded">change_circle</span>
                  เปลี่ยนรูป
                </div>
                <button type="button" class="remove-cover-btn" @click.stop="removeThumbnail">
                  <span class="material-symbols-rounded">close</span>
                </button>
              </div>
              <div class="cover-dropzone" v-else @click="triggerThumbnailInput">
                <span class="material-symbols-rounded">image</span>
                <p>คลิกเพื่อเลือกรูปประจำทริป</p>
              </div>
              <div class="mt-3">
                <button type="button" @click="openMediaLibrary('thumbnail')" class="w-full py-2.5 bg-white border border-[var(--color-accent)] text-[var(--color-accent)] rounded-xl font-bold text-sm hover:bg-[var(--color-accent)]/5 transition-all flex items-center justify-center gap-2">
                  <span class="material-symbols-rounded">photo_library</span>
                  เลือกจากคลังสื่อ
                </button>
              </div>
              <input ref="thumbnailInput" type="file" accept="image/*" class="hidden-file-input" @change="handleThumbnailSelect" />
            </div>
          </div>
        </div>

        <!-- Cover Image Card -->
        <div class="card sidebar-card">
          <h3 class="sidebar-title">รูปปกทริป</h3>
          <div class="sidebar-body">
            <div class="cover-upload-area">
              <div class="cover-preview" v-if="imagePreview || form.cover_image" @click="triggerFileInput">
                <img :src="imagePreview || form.cover_image" alt="Cover preview" />
                <div class="cover-overlay">
                  <span class="material-symbols-rounded">change_circle</span>
                  เปลี่ยนรูป
                </div>
                <button type="button" class="remove-cover-btn" @click.stop="removeImage">
                  <span class="material-symbols-rounded">close</span>
                </button>
              </div>
              <div class="cover-dropzone" v-else @click="triggerFileInput" :class="{ dragging: isDragging }"
                @dragover.prevent="isDragging = true" @dragleave.prevent="isDragging = false" @drop.prevent="handleDrop">
                <span class="material-symbols-rounded">cloud_upload</span>
                <p>คลิกเพื่อเลือกรูป</p>
              </div>
              <div class="mt-3">
                <button type="button" @click="openMediaLibrary('cover')" class="w-full py-2.5 bg-white border border-[var(--color-primary)] text-[var(--color-primary)] rounded-xl font-bold text-sm hover:bg-[var(--color-primary)]/5 transition-all flex items-center justify-center gap-2">
                  <span class="material-symbols-rounded">photo_library</span>
                  เลือกจากคลังสื่อ
                </button>
              </div>
              <input ref="fileInput" type="file" accept="image/*" class="hidden-file-input" @change="handleFileSelect" />
            </div>
            <div class="upload-progress mt-2" v-if="uploading">
              <div class="upload-progress-bar"><div class="upload-progress-fill"></div></div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Loading State -->
    <div class="loading-state" v-else>
      <div class="spinner"></div>
      <p>กำลังโหลดข้อมูลทริป...</p>
    </div>
  </div>

  <!-- Copy to Other Trips Modal -->
  <div v-if="showCopyModal" class="modal-overlay">
    <div class="modal-container copy-trips-modal">
      <div class="modal-header">
        <h3 class="modal-title">คัดลอกข้อมูลไปยังทริปอื่น</h3>
        <button class="btn-close" @click="showCopyModal = false">
          <span class="material-symbols-rounded">close</span>
        </button>
      </div>
      <div class="modal-body">
        <p class="text-sm text-gray-500 mb-4">
          เลือกทริปที่ต้องการนำข้อมูล <strong class="text-[var(--color-primary)]">"{{ targetField }}"</strong> ไปวางทับ
        </p>
        
        <div class="search-box mb-4">
          <span class="material-symbols-rounded">search</span>
          <input v-model="searchTripQuery" placeholder="ค้นหาทริป..." />
        </div>

        <div class="trips-selection-list">
          <label v-for="trip in filteredTrips" :key="trip.id" class="trip-selection-item" :class="{ active: selectedTripsIds.includes(trip.id) }">
            <input type="checkbox" v-model="selectedTripsIds" :value="trip.id" class="hidden" />
            <div class="item-content">
              <div class="trip-thumb" v-if="trip.cover_image">
                <img :src="trip.cover_image" />
              </div>
              <div class="trip-info">
                <div class="trip-title">{{ trip.title }}</div>
                <div class="trip-meta">{{ trip.location }} • {{ trip.duration_days }} วัน</div>
              </div>
              <div class="selection-status">
                <span class="material-symbols-rounded">{{ selectedTripsIds.includes(trip.id) ? 'check_circle' : 'radio_button_unchecked' }}</span>
              </div>
            </div>
          </label>
        </div>
      </div>
      <div class="modal-footer">
        <div class="selected-count">เลือกแล้ว {{ selectedTripsIds.length }} ทริป</div>
        <div class="modal-actions">
          <button class="btn-secondary" @click="showCopyModal = false">ยกเลิก</button>
          <button class="btn-primary" @click="confirmBulkCopy" :disabled="bulkCopying || selectedTripsIds.length === 0">
            <span class="material-symbols-rounded animate-spin" v-if="bulkCopying">sync</span>
            <span class="material-symbols-rounded" v-else>content_paste_go</span>
            วางข้อมูลทันที
          </button>
        </div>
      </div>
    </div>

  </div>

  <!-- Media Library Modal -->
  <MediaLibrary 
    :key="mediaLibraryTarget"
    :show="showMediaLibrary" 
    @close="showMediaLibrary = false" 
    @select="handleMediaSelect"
    :multiple="isMultiMediaPicker"
    :initial-selection="mediaPickerInitial"
    :media-type="mediaPickerType"
  />
</template>

<script setup>
import { ref, reactive, computed, onMounted, nextTick, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAdminStore } from '../../stores/admin';
import { useCategoriesStore } from '../../stores/categories';
import api from '../../lib/axios';
import { uploadMedia } from '../../lib/mediaUpload';
import MedalArt from '../../components/MedalArt.vue';
import MediaLibrary from '../../components/MediaLibrary.vue';
import AdminContentTranslationPanel from '../../components/AdminContentTranslationPanel.vue';
import AdminReviewSummaryPanel from '../../components/AdminReviewSummaryPanel.vue';
import AdminTripLessonsPanel from '../../components/AdminTripLessonsPanel.vue';
import AdminTripOptionsPanel from '../../components/AdminTripOptionsPanel.vue';
import AdminPickupZoneEditor from '../../components/AdminPickupZoneEditor.vue';
import AdminWaterPlanEditor, { cloneWaterPlan, buildWaterPlanPayload } from '../../components/AdminWaterPlanEditor.vue';
import AdminLodgingPlanEditor, { cloneLodgingPlan, buildLodgingPlanPayload } from '../../components/AdminLodgingPlanEditor.vue';
import { apiErrorMessage } from '../../lib/apiError';

const route = useRoute();
const router = useRouter();
const admin = useAdminStore();
const categoriesStore = useCategoriesStore();

const isEdit = computed(() => !!route.params.id);
// แท็บ English โหลดคำแปลล่าสุดทุกครั้งที่เปิด (บันทึกไทยแล้วงานแปลวิ่งในคิว)
const contentTab = ref(['english', 'reviews', 'lessons', 'options'].includes(route.query.tab) ? route.query.tab : 'thai');
const backRouteName = 'admin-trips';
const loading = ref(false);
const submitting = ref(false);
const submitError = ref('');

// Media Library State
const showMediaLibrary = ref(false);
const mediaLibraryTarget = ref('cover'); // 'cover', 'thumbnail', 'gallery', or 'videos'
const isGalleryMediaPicker = computed(() => mediaLibraryTarget.value === 'gallery');
const isVideoMediaPicker = computed(() => mediaLibraryTarget.value === 'videos');
// Both gallery and videos pick multiple files; cover/thumbnail pick a single one.
const isMultiMediaPicker = computed(() => isGalleryMediaPicker.value || isVideoMediaPicker.value);
const mediaPickerInitial = computed(() => {
  if (isVideoMediaPicker.value) return form.videos;
  if (isGalleryMediaPicker.value) return form.gallery;
  return form.cover_image;
});
const mediaPickerType = computed(() => (isVideoMediaPicker.value ? 'video' : 'image'));

const openMediaLibrary = (target) => {
  mediaLibraryTarget.value = target;
  if (target === 'gallery' && !Array.isArray(form.gallery)) {
    form.gallery = normalizeArray(form.gallery);
  }
  if (target === 'videos' && !Array.isArray(form.videos)) {
    form.videos = normalizeArray(form.videos);
  }
  showMediaLibrary.value = true;
};

const handleMediaSelect = (data) => {
  if (mediaLibraryTarget.value === 'cover') {
    form.cover_image = data;
  } else if (mediaLibraryTarget.value === 'thumbnail') {
    form.thumbnail_image = data;
  } else if (mediaLibraryTarget.value === 'gallery') {
    if (Array.isArray(data)) {
      form.gallery = [...new Set(data.filter(Boolean))];
    }
  } else if (mediaLibraryTarget.value === 'videos') {
    if (Array.isArray(data)) {
      form.videos = [...new Set(data.filter(Boolean))];
    }
  }
};

// ภาษาไกด์ — รหัสต้องตรงกับ Trip::GUIDE_LANGUAGES
// ทัวร์ส่วนตัว — เวลาออกที่จะเพิ่ม + เตือนเมื่อเปิดสวิตช์แต่ข้อมูลยังไม่พอให้ขาย
const privateTimeDraft = ref('');
function addPrivateTime() {
  const time = String(privateTimeDraft.value || '').slice(0, 5);
  if (!/^\d{2}:\d{2}$/.test(time)) return;
  if (!form.private_departure_times.includes(time)) {
    form.private_departure_times = [...form.private_departure_times, time].sort();
  }
  privateTimeDraft.value = '';
}
const privateTourProblem = computed(() => {
  if (!form.private_enabled) return '';
  const tiers = normalizeArray(form.private_price_tiers).filter(t => Number(t?.min_people) > 0 && Number(t?.price) > 0);
  if (!tiers.length) return 'ยังไม่ได้ตั้งราคา — ลูกค้าจะยังไม่เห็นตัวเลือกทัวร์ส่วนตัว';
  if (!form.private_departure_times.length) return 'ยังไม่ได้เพิ่มเวลาออก — ลูกค้าจะยังไม่เห็นตัวเลือกทัวร์ส่วนตัว';
  const minPeople = Math.min(...tiers.map(t => Number(t.min_people)));
  if (!(Number(form.private_max_people) >= minPeople)) return `รับสูงสุดต่อกลุ่มต้องไม่น้อยกว่า ${minPeople} คน (ขั้นราคาแรก)`;
  return '';
});

const GUIDE_LANGUAGE_OPTIONS = [
  { code: 'th', label: 'ไทย' },
  { code: 'en', label: 'อังกฤษ' },
  { code: 'zh', label: 'จีน' },
  { code: 'ja', label: 'ญี่ปุ่น' },
  { code: 'ko', label: 'เกาหลี' },
];

const form = reactive({
  title: '', type: 'trekking', location: '', region: '', province: '', description: '',
  destination_type: 'domestic', country_code: '', timezone: '', travel_document_mode: 'passport', border_pass_fee: null,
  difficulty: 'medium', duration_days: 1, duration_hours_min: null, duration_hours_max: null, guide_languages: [],
  package_group: '', package_label: '', package_sort: 0,
  pickup_mode: 'points', pickup_zone: [], pickup_outside_fee: null,
  // รถไม่รอคนมาสาย — ค่าตั้งต้นเปิด แอดมินปิดเป็นรายทริป
  pickup_wait_enabled: true,
  private_enabled: false, private_price_tiers: [], private_max_people: null,
  private_departure_times: [], private_daily_limit: 1, private_min_days_ahead: 1,
  distance_km: null, elevation_gain_m: null, max_participants: 10,
  medal_name: '', medal_icon: '', medal_color: '', medal_image: '',
  price_per_person: 0, departure_point: '', status: 'active', cover_image: '', cover_video: '', thumbnail_image: '',
  latitude: null, longitude: null, is_featured: false, is_women_only: false,
  gallery: [], videos: [], inclusions: [], exclusions: [],
  highlights: [],
  must_know: { items: [], remarks: '' },
  rental_items: [],
  document_requirements: [],
  checkin_bring: 'บัตรประชาชน',
  // null = ยังไม่ระบุมื้ออาหาร (หน้าทริปไม่โชว์)
  meal_plan: null,
  // null = ยังไม่ระบุน้ำดื่ม (ไม่บอกลูกค้า) ดู AdminWaterPlanEditor
  water_plan: null,
  // null = ยังไม่ระบุที่พัก (หน้าทริปไม่โชว์) ดู AdminLodgingPlanEditor
  lodging_plan: null,
  itinerary: [],
  preparations: [],
  faqs: [],
});

// ตัวอย่างที่กดเติมได้เร็ว ๆ — พิมพ์เองก็ได้ ไม่ใช่ตัวเลือกตายตัว
const checkinBringPresets = ['บัตรประชาชน', 'พาสปอร์ต', 'บัตรประชาชนและใบขับขี่'];

// ตัวอย่างประโยคจริงที่ลูกค้าจะเห็น — ต้องตรงกับ TripChatTimelineService::pickupBody()
const checkinBringPreview = computed(() => {
  const bring = String(form.checkin_bring || '').trim();

  return bring
    ? `รบกวนมาถึงก่อนเวลานัด 10–15 นาที และพก${bring}ไปด้วยนะครับ (ใช้ตอนเช็คอิน)`
    : 'รบกวนมาถึงก่อนเวลานัด 10–15 นาทีนะครับ';
});

const normalizeArray = (value) => {
  if (Array.isArray(value)) return value.filter(Boolean);
  if (!value) return [];

  if (typeof value === 'string') {
    try {
      const parsed = JSON.parse(value);
      return Array.isArray(parsed) ? parsed.filter(Boolean) : [value].filter(Boolean);
    } catch (e) {
      return [value].filter(Boolean);
    }
  }

  return [];
};

const isInternational = computed(() => form.destination_type === 'international');

const travelDocumentHint = computed(() => ({
  passport: 'ลูกค้าต้องกรอกชื่ออังกฤษ เลขพาสปอร์ต และวันหมดอายุ (เหลือ ≥ 6 เดือน) ก่อนจองได้',
  passport_or_border_pass: 'เหมาะกับลาว/กัมพูชาทางบก — คนที่ไม่มีพาสปอร์ตเลือกให้ทีมงานทำ Border Pass จากเลขบัตรประชาชน รายชื่อขึ้นในหน้าภาพรวมรอบ',
  on_site: 'ฟอร์มจองไม่ถามพาสปอร์ตเลย ระบบไม่ตามขอเอกสาร — ทีมงานตรวจฉบับจริงในวันเดินทาง',
}[form.travel_document_mode] || ''));

// ทะเบียนประเทศมาจาก backend เพื่อให้แอดมิน เว็บ และแอปเห็นรายการเดียวกัน
const countries = ref([]);
const loadCountries = async () => {
  try {
    const res = await api.get('/countries');
    countries.value = res.data.data || [];
  } catch {
    countries.value = []; // เลือกประเทศไม่ได้ชั่วคราว ดีกว่าหน้าพัง
  }
};

// ทริปต่างประเทศไม่มี "ภาค" ให้เลือก — บังคับประเทศแทน ไม่งั้นฟอร์มจะฟ้องหา
// ช่องที่ซ่อนอยู่แล้วผู้ใช้หาไม่เจอว่าต้องกรอกอะไร
const requiredFieldLabels = computed(() => ({
  title: 'ชื่อทริป',
  type: 'ประเภท',
  location: 'สถานที่',
  ...(isInternational.value ? { country_code: 'ประเทศ' } : { region: 'ภูมิภาค' }),
  difficulty: 'ระดับความยาก',
  duration_days: 'จำนวนวัน',
  max_participants: 'จำนวนคนสูงสุด',
  price_per_person: 'ราคาต่อคน',
}));

// เลือกประเทศแล้วเติมเขตเวลาให้อัตโนมัติ แต่ไม่ทับค่าที่แอดมินตั้งเอง
const applyCountryTimezone = () => {
  const picked = countries.value.find((c) => c.code === form.country_code);
  if (picked && !form.timezone) form.timezone = picked.timezone;
};

const hasRequiredValue = (value) => {
  if (value === 0) return true;
  return value !== null && value !== undefined && String(value).trim() !== '';
};

// ตัวเลข "อย่างน้อย 1" ต้องเป็น 1 ขึ้นไปจริง ๆ — ช่องว่าง/0 เซิร์ฟเวอร์ตีกลับ
const minOneFields = ['duration_days', 'max_participants'];

// ประเภทต้องเป็นหมวดที่ยังมีอยู่ (ค่าตั้งต้น trekking อาจไม่มีในระบบ) — เช็คเมื่อโหลดหมวดแล้ว
const typeIsKnown = (slug) => {
  const cats = categoriesStore.categories || [];
  return !cats.length || cats.some((c) => c.slug === slug);
};

const isFieldFilled = (field, source = form) => {
  const value = source[field];
  if (!hasRequiredValue(value)) return false;
  if (minOneFields.includes(field)) return Number(value) >= 1;
  if (field === 'price_per_person') return Number(value) >= 0;
  if (field === 'type') return typeIsKnown(value);
  return true;
};

const getClientValidationErrors = (payload) => {
  return Object.keys(requiredFieldLabels.value)
    .filter((field) => !isFieldFilled(field, payload))
    .map((field) => requiredFieldLabels.value[field]);
};

const scrollToField = (field) => {
  const el = document.querySelector(`[data-required-field="${field}"]`);
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    setTimeout(() => el.focus?.(), 250);
  }
};

const focusFirstMissingField = (payload) => {
  const field = Object.keys(requiredFieldLabels.value).find((key) => !isFieldFilled(key, payload));
  if (field) scrollToField(field);
};

// รายการ "ข้อมูลที่ต้องกรอก" บนแถบข้าง — ติ๊กตามฟอร์มแบบสด ๆ
const requiredChecklist = computed(() => Object.entries(requiredFieldLabels.value).map(([field, label]) => ({
  field,
  label,
  done: isFieldFilled(field),
  note: field === 'price_per_person' && Number(form.price_per_person) === 0 ? 'ตอนนี้ ฿0 = ฟรี' : '',
})));
const requiredDone = computed(() => requiredChecklist.value.filter((i) => i.done).length);
const requiredPercent = computed(() => (requiredChecklist.value.length
  ? Math.round((requiredDone.value / requiredChecklist.value.length) * 100)
  : 0));

// กรอบแดงขึ้นหลังกดบันทึกแล้วยังขาด — ไม่ฟ้องตั้งแต่ยังไม่เริ่มกรอก
const showMissing = ref(false);
const isMissing = (field) => showMissing.value && !isFieldFilled(field);

// ── แจ้งเตือน "ทริปใหม่" ─────────────────────────────────────────────────────
// เซิร์ฟเวอร์ประกาศเองเมื่อสร้างทริปเป็น "ใช้งาน" หรือเปลี่ยนทริปที่ปิดอยู่เป็น "ใช้งาน"
// (TripObserver) — สวิตช์นี้ส่ง notify_customers=false เพื่อบันทึกแบบเงียบ
const notifyCustomers = ref(true);
const originalStatus = ref(null);
const announcement = ref(null);
const announcing = ref(false);

const newTripNoticeApplies = computed(() => {
  if (form.status !== 'active') return false;
  if (!isEdit.value) return true;
  return originalStatus.value !== null
    && originalStatus.value !== 'active'
    && !announcement.value?.announced;
});

const formatAnnouncedAt = (iso) => {
  if (!iso) return '';
  return new Date(iso).toLocaleString('th-TH', {
    timeZone: 'Asia/Bangkok', day: 'numeric', month: 'short', year: '2-digit', hour: '2-digit', minute: '2-digit',
  }) + ' น.';
};

const announceNow = async () => {
  if (!confirm('ส่งแจ้งเตือน "ทริปใหม่เปิดให้จองแล้ว" ถึงลูกค้าทุกคนตอนนี้? ส่งได้ครั้งเดียวต่อทริป')) return;
  announcing.value = true;
  try {
    const res = await api.post(`/admin/trips/${route.params.id}/announce`);
    announcement.value = res.data.data?.new_trip_announcement || { announced: true };
  } catch (e) {
    alert(apiErrorMessage(e, 'ส่งแจ้งเตือนไม่สำเร็จ'));
  } finally {
    announcing.value = false;
  }
};

const compactStringArray = (value) => normalizeArray(value)
  .map((item) => String(item || '').trim())
  .filter(Boolean);

// ── มื้ออาหาร ───────────────────────────────────────────────────────────────
// ลำดับ/ชื่อมื้อและสถานะต้องตรงกับ App\Support\TripMealPlan
const mealKinds = [
  { key: 'breakfast', label: 'เช้า' },
  { key: 'lunch', label: 'กลางวัน' },
  { key: 'dinner', label: 'เย็น' },
];
// `short` อยู่บนปุ่ม (ช่องแคบ) — ลูกค้าเห็น `label` เต็ม
const mealStatusOptions = [
  { value: 'included', label: 'รวมในราคา', short: 'รวม' },
  { value: 'self', label: 'จ่ายเอง', short: 'จ่ายเอง' },
  { value: 'none', label: 'ไม่มี', short: 'ไม่มี' },
];
const MEAL_MAX_DAYS = 30;
const mealGuessing = ref(false);

const emptyMealDay = () => Object.fromEntries(
  mealKinds.map((m) => [m.key, { status: 'none', note: '' }]),
);

const tripDayCount = () => Math.min(MEAL_MAX_DAYS, Math.max(1, Number(form.duration_days) || 1));

// แปลงค่าจากเซิร์ฟเวอร์/คลิปบอร์ดเป็นสำเนาที่แก้ได้ — ไม่ผูกกับออบเจกต์เดิม
const cloneMealPlan = (raw) => {
  if (!raw || !Array.isArray(raw.days)) return null;
  const allowed = mealStatusOptions.map((o) => o.value);
  return {
    days: raw.days.slice(0, MEAL_MAX_DAYS).map((day) => Object.fromEntries(
      mealKinds.map((m) => {
        const cell = day?.[m.key] || {};
        return [m.key, {
          status: allowed.includes(cell.status) ? cell.status : 'none',
          note: String(cell.note || ''),
        }];
      }),
    )),
    note: String(raw.note || ''),
  };
};

// จำนวนแถวตามจำนวนวันของทริป — วันที่เกินไว้ในฟอร์มก่อน (ลดวันแล้วเพิ่มกลับ
// ข้อมูลไม่หาย) แต่ไม่วาดและไม่ส่ง
watch(
  () => [form.meal_plan, form.duration_days],
  () => {
    if (!form.meal_plan) return;
    const count = tripDayCount();
    while (form.meal_plan.days.length < count) form.meal_plan.days.push(emptyMealDay());
  },
  { immediate: true },
);
const visibleMealDays = computed(() => (form.meal_plan ? form.meal_plan.days.slice(0, tripDayCount()) : []));

const toggleMealPlan = (on) => {
  form.meal_plan = on ? { days: Array.from({ length: tripDayCount() }, emptyMealDay), note: '' } : null;
};

const mealCounts = computed(() => {
  let included = 0;
  let selfPay = 0;
  for (const day of visibleMealDays.value) {
    for (const m of mealKinds) {
      if (day[m.key].status === 'included') included += 1;
      if (day[m.key].status === 'self') selfPay += 1;
    }
  }
  return { included, selfPay };
});

// ต้องตรงกับ TripMealPlan::summary()
const mealSummary = computed(() => {
  const { included, selfPay } = mealCounts.value;
  const head = included > 0 ? `รวมอาหาร ${included} มื้อ` : 'ไม่รวมอาหาร';
  return selfPay > 0 ? `${head} · จ่ายเอง ${selfPay} มื้อ` : head;
});

// "รวมในราคา" เขียนว่า "อาหาร 5 มื้อ" แต่ตารางนับได้ 4 — ลูกค้าจะเห็นสองตัวเลขขัดกัน
const mealInclusionMismatch = computed(() => {
  if (!form.meal_plan) return '';
  for (const line of compactStringArray(form.inclusions)) {
    const match = line.match(/อาหาร\s*(?:ครบ\s*)?(\d+)\s*มื้อ/u);
    if (match && Number(match[1]) !== mealCounts.value.included) {
      return `ช่อง "รวมในราคา" เขียนว่า "${line}" แต่ตารางนี้รวมในราคา ${mealCounts.value.included} มื้อ — แก้ให้ตรงกันก่อนบันทึก`;
    }
  }
  return '';
});

const buildMealPlanPayload = () => {
  if (!form.meal_plan) return null;
  return {
    // เติมวันที่ยังไม่มีแถวเป็น "ไม่มี" — กดบันทึกทันทีหลังวาง/เพิ่มวันก็ได้ตารางครบ
    days: Array.from({ length: tripDayCount() }, (_, i) => form.meal_plan.days[i] || emptyMealDay()).map((day) => Object.fromEntries(
      mealKinds.map((m) => [m.key, {
        status: day[m.key].status,
        note: day[m.key].status === 'none' ? '' : String(day[m.key].note || '').trim(),
      }]),
    )),
    note: String(form.meal_plan.note || '').trim(),
  };
};

const guessMealPlan = async () => {
  const hasAny = visibleMealDays.value.some((day) => mealKinds.some((m) => day[m.key].status !== 'none'));
  if (hasAny && !confirm('ตารางมื้ออาหารที่กรอกไว้จะถูกแทนด้วยค่าที่อ่านจากกำหนดการ ทำต่อไหม?')) return;

  mealGuessing.value = true;
  try {
    const res = await api.post('/admin/trips/meal-plan/guess', {
      itinerary: buildTripPayload().itinerary,
      duration_days: tripDayCount(),
    });
    const { meal_plan: guessed, found } = res.data.data || {};
    if (!found) {
      alert('ไม่พบคำว่า "อาหารเช้า / กลางวัน / เย็น" ในกำหนดการ — กรอกตารางเองได้เลย');
      return;
    }
    const note = form.meal_plan?.note || '';
    form.meal_plan = { ...cloneMealPlan(guessed), note };
    alert(`เติมให้ ${found} มื้อจากกำหนดการแล้ว — ตรวจทุกช่องก่อนบันทึก โดยเฉพาะมื้อที่ "จ่ายเอง"`);
  } catch (e) {
    alert(apiErrorMessage(e, 'อ่านกำหนดการไม่สำเร็จ'));
  } finally {
    mealGuessing.value = false;
  }
};

const buildTripPayload = () => {
  const payload = {
    ...form,
    title: String(form.title || '').trim(),
    location: String(form.location || '').trim(),
    // ส่งเฉพาะฝั่งที่ตรงกับปลายทาง ไม่งั้นค่าที่ค้างจากการสลับตัวเลือกจะติดไปด้วย
    // แล้วทริปต่างประเทศจะโผล่ในตัวกรอง "ภาคเหนือ" ของหน้าเว็บ
    region: isInternational.value ? '' : String(form.region || '').trim(),
    province: isInternational.value ? null : (form.province || null),
    country_code: isInternational.value ? String(form.country_code || '').trim() : '',
    timezone: isInternational.value ? String(form.timezone || '').trim() : '',
    travel_document_mode: isInternational.value ? (form.travel_document_mode || 'passport') : null,
    border_pass_fee: isInternational.value && form.travel_document_mode === 'passport_or_border_pass'
      && form.border_pass_fee !== '' && form.border_pass_fee !== null && form.border_pass_fee !== undefined
      ? Number(form.border_pass_fee)
      : null,
    description: form.description ?? '',
    // ช่องชั่วโมงที่ลบทิ้งเป็น '' — ส่ง null ไม่งั้นไม่ผ่าน integer
    duration_hours_min: Number(form.duration_hours_min) > 0 ? Number(form.duration_hours_min) : null,
    duration_hours_max: Number(form.duration_hours_max) > 0 ? Number(form.duration_hours_max) : null,
    guide_languages: normalizeArray(form.guide_languages),
    package_group: String(form.package_group || '').trim() || null,
    package_label: String(form.package_label || '').trim() || null,
    package_sort: Number(form.package_sort) > 0 ? Number(form.package_sort) : 0,
    pickup_mode: form.pickup_mode === 'hotel' ? 'hotel' : 'points',
    // โซนไม่ถึง 3 จุด = ไม่มีโซน (รับฟรีทุกที่) — ส่ง null แทนรายการครึ่ง ๆ กลาง ๆ
    pickup_zone: normalizeArray(form.pickup_zone).length >= 3 ? normalizeArray(form.pickup_zone) : null,
    pickup_outside_fee: form.pickup_outside_fee === '' || form.pickup_outside_fee === null || form.pickup_outside_fee === undefined
      ? null
      : Number(form.pickup_outside_fee),
    pickup_wait_enabled: form.pickup_wait_enabled !== false,
    private_enabled: !!form.private_enabled,
    // แถวที่กรอกไม่ครบถูกทิ้ง — เซิร์ฟเวอร์จัดเรียงตามจำนวนคนให้อีกชั้น
    private_price_tiers: normalizeArray(form.private_price_tiers)
      .filter(t => Number(t?.min_people) > 0 && Number(t?.price) > 0)
      .map(t => ({ min_people: Number(t.min_people), price: Number(t.price) })),
    private_max_people: Number(form.private_max_people) > 0 ? Number(form.private_max_people) : null,
    private_departure_times: normalizeArray(form.private_departure_times),
    private_daily_limit: Number(form.private_daily_limit) > 0 ? Number(form.private_daily_limit) : 1,
    private_min_days_ahead: Number(form.private_min_days_ahead) >= 0 && form.private_min_days_ahead !== '' && form.private_min_days_ahead !== null
      ? Number(form.private_min_days_ahead)
      : 1,
    departure_point: String(form.departure_point || '').trim(),
    cover_image: form.cover_image || '',
    // ส่งเฉพาะคลิปที่ยังอยู่ในรายการ — ลบคลิปไปแล้วหน้าปกต้องกลับเป็นรูป
    cover_video: normalizeArray(form.videos).includes(form.cover_video) ? form.cover_video : '',
    thumbnail_image: form.thumbnail_image || '',
    gallery: compactStringArray(form.gallery),
    videos: compactStringArray(form.videos),
    inclusions: compactStringArray(form.inclusions),
    exclusions: compactStringArray(form.exclusions),
    preparations: compactStringArray(form.preparations),
    faqs: normalizeArray(form.faqs)
      .map((f) => ({
        question: String(f?.question || '').trim(),
        answer: String(f?.answer || '').trim(),
      }))
      .filter((f) => f.question && f.answer),
    highlights: normalizeArray(form.highlights)
      .map((hi) => ({
        title: String(hi?.title || '').trim(),
        desc: String(hi?.desc || '').trim(),
        icon: String(hi?.icon || 'star').trim(),
      }))
      .filter((hi) => hi.title && hi.desc),
    must_know: {
      items: normalizeArray(form.must_know?.items)
        .map((item) => ({
          name: String(item?.name || '').trim(),
          price: Number(item?.price || 0),
          price_type: item?.price_type === 'per_person' ? 'per_person' : 'per_booking',
          image_url: String(item?.image_url || '').trim(),
        }))
        .filter((item) => item.name),
      remarks: String(form.must_know?.remarks || '').trim(),
    },
    rental_items: normalizeArray(form.rental_items)
      .map((item) => ({
        key: String(item?.key || '').trim(),
        name: String(item?.name || '').trim(),
        price: Number(item?.price || 0),
        description: String(item?.description || '').trim(),
        image_url: String(item?.image_url || '').trim(),
        // สเปกที่ลูกค้าชอบถาม — ว่าง/0 = ไม่แสดง
        sleeps: Number(item?.sleeps) > 0 ? Math.min(99, Math.round(Number(item.sleeps))) : null,
        weight: String(item?.weight || '').trim(),
        size: String(item?.size || '').trim(),
        specs: normalizeArray(item?.specs)
          .map((spec) => ({ label: String(spec?.label || '').trim(), value: String(spec?.value || '').trim() }))
          .filter((spec) => spec.value),
        // ของที่อยู่ในชุด — ใช้แตกเป็นชิ้นในใบเตรียมของ ไม่มีผลกับราคา
        parts: normalizeArray(item?.parts)
          .map((part) => ({
            name: String(part?.name || '').trim(),
            quantity: Math.max(1, Number(part?.quantity || 1)),
          }))
          .filter((part) => part.name),
      }))
      .filter((item) => item.name),
    // key เดิมต้องส่งกลับไปด้วยเสมอ — ไฟล์ที่ลูกค้าแนบไว้แล้วผูกกับ key ไม่ใช่ชื่อ
    // เอกสาร แก้ชื่อแล้ว key หายเมื่อไหร่ ไฟล์เก่าจะหลุดจากช่องของมันทันที
    document_requirements: normalizeArray(form.document_requirements)
      .map((doc) => ({
        key: String(doc?.key || '').trim(),
        label: String(doc?.label || '').trim(),
        note: String(doc?.note || '').trim(),
        guide: String(doc?.guide || '').trim(),
        example_image_url: String(doc?.example_image_url || '').trim(),
        required: !!doc?.required,
      }))
      .filter((doc) => doc.label),
    checkin_bring: String(form.checkin_bring || '').trim(),
    meal_plan: buildMealPlanPayload(),
    water_plan: buildWaterPlanPayload(form.water_plan),
    lodging_plan: buildLodgingPlanPayload(form.lodging_plan),
    medal_name: String(form.medal_name || '').trim(),
    medal_icon: String(form.medal_icon || '').trim(),
    medal_color: String(form.medal_color || '').trim(),
    medal_image: String(form.medal_image || '').trim(),
    itinerary: normalizeArray(form.itinerary)
      .map((sector) => ({
        sector: String(sector?.sector || '').trim(),
        items: normalizeArray(sector?.items)
          .map((item) => ({
            day: Number(item?.day || 0),
            title: String(item?.title || '').trim(),
            description: String(item?.description || '').trim(),
            // จุดแวะ — ทิ้งแถวที่เพิ่มไว้แต่ไม่ได้กรอกอะไร ไม่ให้ติด validation ตอนบันทึก
            stops: normalizeArray(item?.stops)
              .map((stop) => ({
                time: String(stop?.time || '').trim().slice(0, 5) || null,
                title: String(stop?.title || '').trim(),
                detail: String(stop?.detail || '').trim(),
                images: normalizeArray(stop?.images).map((url) => String(url || '').trim()).filter(Boolean),
              }))
              .filter((stop) => stop.title || stop.detail || stop.images.length),
          }))
          // วันที่ลงเป็นจุดแวะแล้วไม่ต้องมีย่อหน้าบรรยาย
          .filter((item) => item.title && (item.description || item.stops.length)),
      }))
      .filter((sector) => sector.sector || sector.items.length),
  };

  if (payload.latitude === '') payload.latitude = null;
  if (payload.longitude === '') payload.longitude = null;

  return payload;
};

const formatApiValidationErrors = (error) => {
  const errors = error.response?.data?.errors;
  if (!errors) return apiErrorMessage(error, 'เกิดข้อผิดพลาด');

  return Object.entries(errors)
    .map(([field, messages]) => {
      const label = requiredFieldLabels.value[field] || field;
      return `${label}: ${Array.isArray(messages) ? messages[0] : messages}`;
    })
    .join('\n');
};

// ── เหรียญพิชิต ─────────────────────────────────────────────────────────────
// ตัวเลือกและค่าตั้งต้นมาจากเซิร์ฟเวอร์ (MedalDesign) — พรีวิวจึงตรงกับที่แอปวาดจริง
const medalOptions = reactive({
  icons: [],
  colors: [],
  defaults: { type_icons: {}, icon: 'landscape', type_colors: {}, color: '#15803D' },
  geometry: null,
});
const medalImageInput = ref(null);
const medalImageUploading = ref(false);
// ภาพเหรียญที่ออกแบบเองต้องดูดีทั้งบนพื้นเข้ม (การ์ดแชร์/หน้ารายละเอียด) และพื้นสว่าง
const medalPreviewDark = ref(true);
const currentBuddhistYear = new Date().getFullYear() + 543;

const loadMedalOptions = async () => {
  try {
    const res = await api.get('/admin/medal-options');
    Object.assign(medalOptions, res.data.data || {});
  } catch (e) {
    // ไม่มีตัวเลือกก็ยังกรอกชื่อ/อัปโหลดภาพได้ พรีวิวใช้ค่าตั้งต้น
  }
};

// ต้องตรงกับ MedalDesign::nameFromTitle — ตัด "2 วัน 1 คืน" ท้ายชื่อทริปออก
const defaultMedalName = computed(() => {
  const title = String(form.title || '').replace(/\s+/g, ' ').trim();
  const trimmed = title.replace(/[\s\-–(]*\d+\s*วัน(\s*\d+\s*คืน)?\)?\s*$/u, '').trim();
  return (trimmed || title).slice(0, 40);
});

const medalPreview = computed(() => {
  const d = medalOptions.defaults || {};
  const color = /^#[0-9A-Fa-f]{6}$/.test(form.medal_color || '')
    ? form.medal_color.toUpperCase()
    : (d.type_colors?.[form.type] || d.color || '#15803D');
  return {
    name: String(form.medal_name || '').trim() || defaultMedalName.value || 'ชื่อทริป',
    icon: form.medal_icon || d.type_icons?.[form.type] || d.icon || 'landscape',
    color,
    image: form.medal_image || '',
  };
});

// อ่านขนาดภาพก่อนอัปโหลด — ภาพเล็กจะแตกบนการ์ดแชร์ 1080×1920 ส่วนภาพที่ไม่ใช่
// ทรงเหรียญ (เช่น แบนเนอร์แนวนอน) จะดูเล็กจิ๋วเมื่อถูกย่อให้พอดีกรอบเหรียญ
const readImageSize = (file) => new Promise((resolve) => {
  const url = URL.createObjectURL(file);
  const img = new Image();
  img.onload = () => { resolve({ width: img.naturalWidth, height: img.naturalHeight }); URL.revokeObjectURL(url); };
  img.onerror = () => { resolve(null); URL.revokeObjectURL(url); };
  img.src = url;
});

const MEDAL_MIN_PX = 600;

const handleMedalImageSelect = async (event) => {
  const file = event.target.files?.[0];
  if (!file) return;
  const resetInput = () => { if (medalImageInput.value) medalImageInput.value.value = ''; };

  if (!['image/png', 'image/webp'].includes(file.type)) {
    alert('ใช้ไฟล์ PNG หรือ WebP ที่พื้นหลังโปร่งใส — JPG ไม่มีพื้นหลังโปร่ง จะเห็นเป็นกล่องสี่เหลี่ยมบนการ์ด');
    resetInput();
    return;
  }
  if (file.size > 10 * 1024 * 1024) { alert('ไฟล์มีขนาดเกิน 10MB'); resetInput(); return; }

  const dims = await readImageSize(file);
  if (!dims) { alert('เปิดภาพนี้ไม่ได้ ลองบันทึกเป็น PNG ใหม่อีกครั้ง'); resetInput(); return; }
  if (Math.min(dims.width, dims.height) < MEDAL_MIN_PX) {
    alert(`ภาพเล็กเกินไป (${dims.width}×${dims.height} px) — ต้องอย่างน้อย ${MEDAL_MIN_PX}×${MEDAL_MIN_PX} px เพื่อให้คมชัดบนการ์ดแชร์`);
    resetInput();
    return;
  }
  const ratio = dims.height / dims.width;
  if (ratio < 0.8 || ratio > 1.3) {
    alert(`สัดส่วนภาพ ${dims.width}×${dims.height} ไม่ใช่ทรงเหรียญ — ใช้ภาพจัตุรัส หรือสูงกว่ากว้างเล็กน้อยถ้ามีริบบิ้น (สูง:กว้าง ไม่เกิน 1.3)`);
    resetInput();
    return;
  }

  medalImageUploading.value = true;
  try {
    const formData = new FormData();
    formData.append('file', file);
    const res = await api.post('/admin/upload-image', formData);
    form.medal_image = res.data.data.url;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดภาพเหรียญไม่สำเร็จ'));
  } finally {
    medalImageUploading.value = false;
    if (medalImageInput.value) medalImageInput.value.value = '';
  }
};

// Image upload state
const fileInput = ref(null);
const imagePreview = ref(null);
const uploading = ref(false);
const isDragging = ref(false);
const galleryInput = ref(null);
const galleryUploading = ref(false);
const galleryReplaceInput = ref(null);
const galleryReplacingIdx = ref(null);
const dragField = ref(null);
const dragIndex = ref(null);
const videoInput = ref(null);
const videoUploading = ref(false);
// One entry per file being uploaded: { name, size, loaded, done, failed }.
// A 200MB clip takes a while, so the panel reports each file's own progress.
const videoUploads = ref([]);
const thumbnailInput = ref(null);
const thumbnailPreview = ref(null);
const activeIconPicker = ref(null);

// Must-know item image state (upload + reusable library)
const mustKnowImageInput = ref(null);
const mustKnowImageTargetIdx = ref(null);
const mustKnowImageUploading = ref(false);
const showMustKnowLibrary = ref(false);
const mustKnowLibrary = ref([]);
const mustKnowLibraryLoading = ref(false);
const mustKnowLibraryTargetIdx = ref(null);

const triggerMustKnowImage = (idx) => {
  mustKnowImageTargetIdx.value = idx;
  mustKnowImageInput.value?.click();
};

const handleMustKnowImageSelect = async (event) => {
  const file = event.target.files?.[0];
  const idx = mustKnowImageTargetIdx.value;
  if (!file || idx == null) return;
  if (file.size > 10 * 1024 * 1024) {
    alert('ไฟล์มีขนาดเกิน 10MB');
    if (mustKnowImageInput.value) mustKnowImageInput.value.value = '';
    return;
  }
  mustKnowImageUploading.value = true;
  try {
    const formData = new FormData();
    formData.append('file', file);
    const res = await api.post('/admin/upload-image', formData);
    if (form.must_know.items[idx]) form.must_know.items[idx].image_url = res.data.data.url;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดรูปไม่สำเร็จ'));
  } finally {
    mustKnowImageUploading.value = false;
    mustKnowImageTargetIdx.value = null;
    if (mustKnowImageInput.value) mustKnowImageInput.value.value = '';
  }
};

// ─── จุดแวะในแผนการเดินทาง ───────────────────────────────
// ตรงกับ TripItinerary::MAX_IMAGES ฝั่งเซิร์ฟเวอร์
const ITINERARY_STOP_MAX_IMAGES = 6;
const itineraryImageInput = ref(null);
const itineraryImageTarget = ref(null);
const itineraryImageUploading = ref(false);

const addStop = (item) => {
  if (!Array.isArray(item.stops)) item.stops = [];
  item.stops.push({ time: '', title: '', detail: '', images: [] });
};

const moveStop = (item, idx, delta) => {
  const to = idx + delta;
  if (!Array.isArray(item.stops) || to < 0 || to >= item.stops.length) return;
  const [stop] = item.stops.splice(idx, 1);
  item.stops.splice(to, 0, stop);
};

const triggerItineraryImages = (stop) => {
  itineraryImageTarget.value = stop;
  itineraryImageInput.value?.click();
};

const handleItineraryImageSelect = async (event) => {
  const stop = itineraryImageTarget.value;
  const files = Array.from(event.target.files || []);
  if (itineraryImageInput.value) itineraryImageInput.value.value = '';
  if (!stop || files.length === 0) return;
  if (!Array.isArray(stop.images)) stop.images = [];

  const room = ITINERARY_STOP_MAX_IMAGES - stop.images.length;
  const picked = files.filter((file) => file.size <= 10 * 1024 * 1024).slice(0, Math.max(0, room));
  if (picked.length < files.length) {
    alert(`ใส่รูปได้สูงสุด ${ITINERARY_STOP_MAX_IMAGES} รูปต่อจุด และไฟล์ละไม่เกิน 10MB — บางไฟล์ถูกข้ามไป`);
  }

  itineraryImageUploading.value = true;
  try {
    for (const file of picked) {
      const formData = new FormData();
      formData.append('file', file);
      const res = await api.post('/admin/upload-image', formData);
      stop.images.push(res.data.data.url);
    }
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดรูปไม่สำเร็จ'));
  } finally {
    itineraryImageUploading.value = false;
    itineraryImageTarget.value = null;
  }
};

const removeMustKnowImage = (idx) => {
  if (form.must_know.items[idx]) form.must_know.items[idx].image_url = '';
};

const openMustKnowLibrary = async (idx) => {
  mustKnowLibraryTargetIdx.value = idx;
  showMustKnowLibrary.value = true;
  mustKnowLibraryLoading.value = true;
  try {
    const res = await api.get('/admin/must-know/images');
    mustKnowLibrary.value = res.data.data || [];
  } catch (e) {
    mustKnowLibrary.value = [];
  } finally {
    mustKnowLibraryLoading.value = false;
  }
};

const pickMustKnowLibrary = (url) => {
  const idx = mustKnowLibraryTargetIdx.value;
  if (idx != null && form.must_know.items[idx]) form.must_know.items[idx].image_url = url;
  showMustKnowLibrary.value = false;
};

// ─── ของในชุดอุปกรณ์เช่า ───────────────────────────────
const setPieces = (item) =>
  (item.parts || []).reduce((sum, part) => sum + Math.max(1, Number(part?.quantity || 1)), 0);

const addRentalPart = (idx) => {
  const item = form.rental_items[idx];
  if (!item) return;
  if (!Array.isArray(item.parts)) item.parts = [];
  item.parts.push({ name: '', quantity: 1 });
};

const removeRentalPart = (idx, partIdx) => {
  form.rental_items[idx]?.parts?.splice(partIdx, 1);
};

// ─── สเปกอื่น ๆ ของอุปกรณ์เช่า (อุณหภูมิ วัสดุ กันน้ำ …) ───────────
const RENTAL_SPEC_MAX = 8;

const addRentalSpec = (idx) => {
  const item = form.rental_items[idx];
  if (!item) return;
  if (!Array.isArray(item.specs)) item.specs = [];
  if (item.specs.length >= RENTAL_SPEC_MAX) return;
  item.specs.push({ label: '', value: '' });
};

const removeRentalSpec = (idx, specIdx) => {
  form.rental_items[idx]?.specs?.splice(specIdx, 1);
};

// ─── Equipment rental images ───────────────────────────────
// เดินตามรูปแบบเดียวกับ must-know ด้านบน (อัปโหลดใหม่ หรือหยิบจากคลังรูปเดิม)
const rentalImageInput = ref(null);
const rentalImageTargetIdx = ref(null);
const rentalImageUploading = ref(false);
const showRentalLibrary = ref(false);
const rentalLibrary = ref([]);
const rentalLibraryLoading = ref(false);
const rentalLibraryTargetIdx = ref(null);

const triggerRentalImage = (idx) => {
  rentalImageTargetIdx.value = idx;
  rentalImageInput.value?.click();
};

const handleRentalImageSelect = async (event) => {
  const file = event.target.files?.[0];
  const idx = rentalImageTargetIdx.value;
  if (!file || idx == null) return;
  if (file.size > 10 * 1024 * 1024) {
    alert('ไฟล์มีขนาดเกิน 10MB');
    if (rentalImageInput.value) rentalImageInput.value.value = '';
    return;
  }
  rentalImageUploading.value = true;
  try {
    const formData = new FormData();
    formData.append('file', file);
    const res = await api.post('/admin/upload-image', formData);
    if (form.rental_items[idx]) form.rental_items[idx].image_url = res.data.data.url;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดรูปไม่สำเร็จ'));
  } finally {
    rentalImageUploading.value = false;
    rentalImageTargetIdx.value = null;
    if (rentalImageInput.value) rentalImageInput.value.value = '';
  }
};

// รูปตัวอย่างของเอกสารแนบ — ลูกค้าเห็นในหน้า "ดูวิธีแนบ"
const docExampleInput = ref(null);
const docExampleTargetIdx = ref(null);
const docExampleUploading = ref(false);

const triggerDocExample = (idx) => {
  docExampleTargetIdx.value = idx;
  docExampleInput.value?.click();
};

const handleDocExampleSelect = async (event) => {
  const file = event.target.files?.[0];
  const idx = docExampleTargetIdx.value;
  if (!file || idx == null) return;
  if (file.size > 10 * 1024 * 1024) {
    alert('ไฟล์มีขนาดเกิน 10MB');
    if (docExampleInput.value) docExampleInput.value.value = '';
    return;
  }
  docExampleUploading.value = true;
  try {
    const formData = new FormData();
    formData.append('file', file);
    const res = await api.post('/admin/upload-image', formData);
    if (form.document_requirements[idx]) form.document_requirements[idx].example_image_url = res.data.data.url;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดรูปไม่สำเร็จ'));
  } finally {
    docExampleUploading.value = false;
    docExampleTargetIdx.value = null;
    if (docExampleInput.value) docExampleInput.value.value = '';
  }
};

const removeRentalImage = (idx) => {
  if (form.rental_items[idx]) form.rental_items[idx].image_url = '';
};

const openRentalLibrary = async (idx) => {
  rentalLibraryTargetIdx.value = idx;
  showRentalLibrary.value = true;
  rentalLibraryLoading.value = true;
  try {
    const res = await api.get('/admin/must-know/images');
    rentalLibrary.value = res.data.data || [];
  } catch (e) {
    rentalLibrary.value = [];
  } finally {
    rentalLibraryLoading.value = false;
  }
};

const pickRentalLibrary = (url) => {
  const idx = rentalLibraryTargetIdx.value;
  if (idx != null && form.rental_items[idx]) form.rental_items[idx].image_url = url;
  showRentalLibrary.value = false;
};

// Bulk Copy state
const showCopyModal = ref(false);
const allTrips = ref([]);
const targetField = ref('');
const selectedTripsIds = ref([]);
const searchTripQuery = ref('');
const bulkCopying = ref(false);

const commonIcons = [
  'shield_person', 'restaurant', 'scuba_diving', 'directions_boat', 'photo_camera',
  'hiking', 'camping', 'airport_shuttle', 'badge', 'hotel', 'explore', 'terrain',
  'schedule', 'verified_user', 'map', 'stars', 'local_taxi', 'groups', 'eco', 'waves'
];

const mapEmbedUrl = computed(() => {
  if (!form.latitude || !form.longitude) return '';
  return `https://www.google.com/maps?q=${form.latitude},${form.longitude}&z=14&output=embed`;
});

const toggleIconPicker = (idx) => {
  activeIconPicker.value = activeIconPicker.value === idx ? null : idx;
};

const selectIcon = (idx, icon) => {
  form.highlights[idx].icon = icon;
  activeIconPicker.value = null;
};

/** ตัวเลือกวันของกำหนดการ: 0 (คืนก่อนเดินทาง) ถึงจำนวนวันของทริป — รวมค่าที่ตั้งไว้แล้วเสมอ */
const itineraryDayOptions = (current) => {
  const last = Math.max(Number(form.duration_days) || 1, Number(current) || 0, 1);
  return Array.from({ length: last + 1 }, (_, i) => i);
};

const addItem = (field, extra = null) => {
  if (field === 'highlights') {
    if (!form.highlights) form.highlights = [];
    form.highlights.push({ title: '', desc: '', icon: 'star' });
  } else if (field === 'itinerary_sector') {
    if (!form.itinerary) form.itinerary = [];
    form.itinerary.push({ sector: '', items: [] });
  } else if (field === 'itinerary_item') {
    const sIdx = extra;
    const sector = form.itinerary[sIdx];
    // เริ่มวันที่ 1 — วันที่ 0 สงวนไว้ให้ "คืนก่อนเดินทาง" ที่แอดมินเลือกเองจากช่องวัน
    let nextDay = 1;
    // Calculate next day based only on this sector
    sector.items.forEach(item => {
      if (item.day >= nextDay) nextDay = item.day + 1;
    });
    sector.items.push({ day: nextDay, title: '', description: '' });
  } else if (field === 'preparations') {
    if (!form.preparations) form.preparations = [];
    form.preparations.push('');
  } else if (field === 'faqs') {
    if (!form.faqs) form.faqs = [];
    form.faqs.push({ question: '', answer: '' });
  } else if (field === 'must_know_items') {
    if (!form.must_know.items) form.must_know.items = [];
    form.must_know.items.push({ name: '', price: 0, price_type: 'per_booking', image_url: '' });
  } else if (field === 'rental_items') {
    if (!form.rental_items) form.rental_items = [];
    form.rental_items.push({ key: '', name: '', price: 0, description: '', image_url: '', sleeps: null, weight: '', size: '', specs: [], parts: [] });
  } else if (field === 'document_requirements') {
    if (!form.document_requirements) form.document_requirements = [];
    // key ปล่อยว่าง — backend เป็นคนตั้งให้ตอนบันทึก แล้วส่งกลับมาคาไว้ในฟอร์ม
    form.document_requirements.push({ key: '', label: '', note: '', guide: '', example_image_url: '', required: false });
  } else {
    if (!form[field]) form[field] = [];
    form[field].push('');
  }
};

// ── รวม / ไม่รวม — รายการบรรทัดเดียว พิมพ์ต่อกันได้ด้วยคีย์บอร์ด ──
// บรรทัดว่างไม่ต้องกันไว้ — compactStringArray ตัดทิ้งตอนบันทึกอยู่แล้ว
const inclusionColumns = [
  { field: 'inclusions', title: 'รวมในราคา', icon: 'check_circle', bullet: 'check', tone: 'in', placeholder: 'เช่น ค่าธรรมเนียมเข้าอุทยาน', empty: 'ยังไม่มีรายการที่รวมในราคา' },
  { field: 'exclusions', title: 'ไม่รวมในราคา', icon: 'cancel', bullet: 'remove', tone: 'out', placeholder: 'เช่น ค่าใช้จ่ายส่วนตัว', empty: 'ยังไม่มีรายการที่ไม่รวม' },
];

const filledCount = (field) => (form[field] || []).filter((v) => String(v ?? '').trim() !== '').length;

const focusListInput = async (field, idx) => {
  await nextTick();
  document.querySelectorAll(`[data-list-field="${field}"] .incl-row input`)[idx]?.focus();
};

const insertListItem = (field, idx) => {
  if (!form[field]) form[field] = [];
  form[field].splice(idx, 0, '');
  focusListInput(field, idx);
};

const appendListItem = (field) => insertListItem(field, form[field]?.length ?? 0);

const removeListItem = (field, idx, refocus = false) => {
  form[field].splice(idx, 1);
  if (refocus && form[field].length) focusListInput(field, Math.max(idx - 1, 0));
};

const onListEnter = (field, idx, event) => {
  if (event.isComposing) return;
  event.preventDefault();
  insertListItem(field, idx + 1);
};

const onListBackspace = (field, idx, event) => {
  if (form[field][idx] !== '') return;
  event.preventDefault();
  removeListItem(field, idx, true);
};

// วิดีโอหน้าปก = หนึ่งในคลิปของทริป กดซ้ำที่คลิปเดิมเพื่อเลิกใช้
const coverVideoIndex = computed(() =>
  form.cover_video ? normalizeArray(form.videos).indexOf(form.cover_video) : -1,
);
const toggleCoverVideo = (url) => {
  form.cover_video = form.cover_video === url ? '' : url;
};

const removeItem = (field, index) => {
  if (field === 'must_know_items') {
    form.must_know.items.splice(index, 1);
  } else if (field === 'itinerary_sector') {
    form.itinerary.splice(index, 1);
  } else if (field === 'itinerary_item') {
    const { sIdx, idx } = index;
    form.itinerary[sIdx].items.splice(idx, 1);
  } else {
    form[field].splice(index, 1);
  }
};

const triggerFileInput = () => fileInput.value?.click();
const handleFileSelect = (event) => {
  const file = event.target.files?.[0];
  if (file) uploadFile(file);
};
const handleDrop = (event) => {
  isDragging.value = false;
  const file = event.dataTransfer?.files?.[0];
  if (file && file.type.startsWith('image/')) uploadFile(file);
};

const uploadFile = async (file) => {
  if (file.size > 10 * 1024 * 1024) { alert('ไฟล์มีขนาดเกิน 10MB'); return; }
  const reader = new FileReader();
  reader.onload = (e) => { imagePreview.value = e.target.result; };
  reader.readAsDataURL(file);

  uploading.value = true;
  try {
    const formData = new FormData();
    formData.append('file', file);
    const res = await api.post('/admin/upload-image', formData);
    form.cover_image = res.data.data.url;
    imagePreview.value = null;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดรูปไม่สำเร็จ'));
    imagePreview.value = null;
  } finally {
    uploading.value = false;
    if (fileInput.value) fileInput.value.value = '';
  }
};

const removeImage = () => {
  form.cover_image = '';
  imagePreview.value = null;
  if (fileInput.value) fileInput.value.value = '';
};

const triggerThumbnailInput = () => thumbnailInput.value?.click();
const handleThumbnailSelect = (event) => {
  const file = event.target.files?.[0];
  if (file) uploadThumbnail(file);
};

const uploadThumbnail = async (file) => {
  if (file.size > 10 * 1024 * 1024) { alert('ไฟล์มีขนาดเกิน 10MB'); return; }
  const reader = new FileReader();
  reader.onload = (e) => { thumbnailPreview.value = e.target.result; };
  reader.readAsDataURL(file);

  uploading.value = true;
  try {
    const formData = new FormData();
    formData.append('file', file);
    const res = await api.post('/admin/upload-image', formData);
    form.thumbnail_image = res.data.data.url;
    thumbnailPreview.value = null;
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดรูปไม่สำเร็จ'));
    thumbnailPreview.value = null;
  } finally {
    uploading.value = false;
    if (thumbnailInput.value) thumbnailInput.value.value = '';
  }
};

const removeThumbnail = () => {
  form.thumbnail_image = '';
  thumbnailPreview.value = null;
  if (thumbnailInput.value) thumbnailInput.value.value = '';
};

const triggerGalleryUpload = () => galleryInput.value?.click();
const handleGallerySelect = async (event) => {
  const files = Array.from(event.target.files);
  if (!files.length) return;
  galleryUploading.value = true;
  try {
    const validFiles = files.filter(file => file.size <= 10 * 1024 * 1024);
    if (validFiles.length < files.length) alert('มีบางไฟล์ขนาดเกิน 10MB และจะถูกข้ามไป');
    if (!validFiles.length) { galleryUploading.value = false; return; }

    const uploadPromises = validFiles.map(async (file) => {
      const formData = new FormData();
      formData.append('file', file);
      const res = await api.post('/admin/upload-image', formData);
      return res.data.data.url;
    });

    const urls = await Promise.all(uploadPromises);
    form.gallery = [...normalizeArray(form.gallery), ...urls];
  } catch (e) {
    alert('อัปโหลดรูปภาพแกลเลอรี่บางส่วนล้มเหลว');
  } finally {
    galleryUploading.value = false;
    if (galleryInput.value) galleryInput.value.value = '';
  }
};

const triggerGalleryReplace = (idx) => {
  galleryReplacingIdx.value = idx;
  galleryReplaceInput.value?.click();
};

const handleGalleryReplaceSelect = async (event) => {
  const file = event.target.files?.[0];
  const idx = galleryReplacingIdx.value;
  if (!file || idx === null) return;
  if (file.size > 10 * 1024 * 1024) {
    alert('ไฟล์มีขนาดเกิน 10MB');
    galleryReplacingIdx.value = null;
    if (galleryReplaceInput.value) galleryReplaceInput.value.value = '';
    return;
  }
  try {
    const formData = new FormData();
    formData.append('file', file);
    const res = await api.post('/admin/upload-image', formData);
    form.gallery.splice(idx, 1, res.data.data.url);
  } catch (e) {
    alert(apiErrorMessage(e, 'อัปโหลดรูปไม่สำเร็จ'));
  } finally {
    galleryReplacingIdx.value = null;
    if (galleryReplaceInput.value) galleryReplaceInput.value.value = '';
  }
};

const moveItem = (field, idx, offset) => {
  const list = form[field];
  const target = idx + offset;
  if (target < 0 || target >= list.length) return;
  const [moved] = list.splice(idx, 1);
  list.splice(target, 0, moved);
};

const startDrag = (field, idx) => {
  dragField.value = field;
  dragIndex.value = idx;
};

const endDrag = () => {
  dragField.value = null;
  dragIndex.value = null;
};

const dropOnItem = (field, idx) => {
  if (dragField.value !== field || dragIndex.value === null || dragIndex.value === idx) return endDrag();
  const list = form[field];
  const [moved] = list.splice(dragIndex.value, 1);
  list.splice(idx, 0, moved);
  endDrag();
};

const triggerVideoUpload = () => videoInput.value?.click();

// Overall progress across every file in this batch, weighted by size so one
// large clip doesn't get averaged away by a handful of small ones.
const videoUploadPercent = computed(() => {
  const total = videoUploads.value.reduce((sum, u) => sum + u.size, 0);
  if (!total) return 0;
  const loaded = videoUploads.value.reduce((sum, u) => sum + u.loaded, 0);
  return Math.min(100, Math.round((loaded / total) * 100));
});

const formatBytes = (bytes) => {
  if (bytes >= 1024 * 1024 * 1024) return `${(bytes / 1024 / 1024 / 1024).toFixed(1)} GB`;
  if (bytes >= 1024 * 1024) return `${Math.round(bytes / 1024 / 1024)} MB`;
  return `${Math.max(1, Math.round(bytes / 1024))} KB`;
};

const handleVideoSelect = async (event) => {
  const files = Array.from(event.target.files);
  if (!files.length) return;
  videoUploading.value = true;
  try {
    const validFiles = files.filter(file => file.size <= 200 * 1024 * 1024);
    if (validFiles.length < files.length) alert('มีบางไฟล์ขนาดเกิน 200MB และจะถูกข้ามไป');
    if (!validFiles.length) { videoUploading.value = false; return; }

    videoUploads.value = validFiles.map(file => ({
      name: file.name,
      size: file.size,
      loaded: 0,
      done: false,
      failed: false,
    }));

    const uploadPromises = validFiles.map(async (file, idx) => {
      const entry = videoUploads.value[idx];
      try {
        const url = await uploadMedia(file, (loaded, total) => {
          entry.loaded = Math.min(loaded, total);
        });
        entry.loaded = entry.size;
        entry.done = true;
        return url;
      } catch (e) {
        entry.failed = true;
        throw e;
      }
    });

    // settled, not all — one bad file shouldn't discard the clips that made it.
    const results = await Promise.allSettled(uploadPromises);
    const urls = results.filter(r => r.status === 'fulfilled').map(r => r.value);
    if (urls.length) form.videos = [...normalizeArray(form.videos), ...urls];
    if (urls.length < results.length) {
      alert(`อัปโหลดวิดีโอล้มเหลว ${results.length - urls.length} ไฟล์`);
    }
  } finally {
    videoUploading.value = false;
    videoUploads.value = [];
    if (videoInput.value) videoInput.value.value = '';
  }
};

const optionsPanel = ref(null);

const submitForm = async () => {
  const payload = buildTripPayload();
  if (newTripNoticeApplies.value) payload.notify_customers = notifyCustomers.value;
  const missingFields = getClientValidationErrors(payload);
  if (missingFields.length) {
    showMissing.value = true;
    submitError.value = `กรุณากรอกข้อมูลให้ครบ: ${missingFields.join(', ')}`;
    focusFirstMissingField(payload);
    return;
  }

  submitting.value = true;
  submitError.value = '';
  try {
    // ปุ่มนี้ออกจากหน้าเมื่อเสร็จ — ตัวเลือกที่แก้ค้างไว้ต้องบันทึกไปด้วย ไม่ผ่านก็อยู่หน้าเดิมให้แก้
    if (optionsPanel.value?.dirty && !(await optionsPanel.value.save())) {
      contentTab.value = 'options';
      return;
    }
    if (isEdit.value) {
      await admin.updateTrip(route.params.id, payload);
    } else {
      await admin.createTrip(payload);
    }
    router.push({ name: backRouteName });
  } catch (e) {
    submitError.value = formatApiValidationErrors(e);
    alert(submitError.value);
  } finally {
    submitting.value = false;
  }
};

// ค่าของส่วนหนึ่งในรูปที่ส่งให้เซิร์ฟเวอร์ — ใช้ทั้งคัดลอกในเครื่องและคัดลอกไปทริปอื่น
const sectionPayload = (field) => {
  if (field === 'meal_plan') return buildMealPlanPayload();
  if (field === 'lodging_plan') return buildLodgingPlanPayload(form.lodging_plan);
  return form[field];
};

const copySection = (field) => {
  const data = sectionPayload(field);
  localStorage.setItem(`copied_trip_${field}`, JSON.stringify(data));
};

const pasteSection = (field) => {
  const data = localStorage.getItem(`copied_trip_${field}`);
  if (data) {
    try {
      const parsedData = JSON.parse(data);
      if (field === 'must_know') {
        form.must_know = { ...parsedData };
      } else if (field === 'meal_plan') {
        form.meal_plan = cloneMealPlan(parsedData);
      } else if (field === 'lodging_plan') {
        form.lodging_plan = cloneLodgingPlan(parsedData);
      } else {
        form[field] = [...parsedData];
      }
    } catch (e) {
      console.error('Failed to paste data', e);
    }
  }
};

const openCopyModal = async (field) => {
  targetField.value = field;
  showCopyModal.value = true;
  selectedTripsIds.value = [];
  if (allTrips.value.length === 0) {
    try {
      const res = await api.get('/admin/trips?per_page=100');
      allTrips.value = res.data.data.filter(t => t.id !== Number(route.params.id));
    } catch (e) {
      alert('โหลดข้อมูลทริปอื่นๆ ไม่สำเร็จ');
    }
  }
};

const confirmBulkCopy = async () => {
  if (selectedTripsIds.value.length === 0) {
    alert('กรุณาเลือกทริปที่ต้องการวางข้อมูล');
    return;
  }
  
  if (!confirm(`ยืนยันการวางข้อมูลลงใน ${selectedTripsIds.value.length} ทริปที่เลือก? (ข้อมูลเดิมในทริปเหล่านั้นจะถูกเขียนทับ)`)) {
    return;
  }

  bulkCopying.value = true;
  try {
    await api.patch('/admin/trips/bulk-update-field', {
      trip_ids: selectedTripsIds.value,
      field: targetField.value,
      value: sectionPayload(targetField.value)
    });
    alert('อัปเดตข้อมูลทริปที่เลือกเรียบร้อยแล้ว');
    showCopyModal.value = false;
  } catch (e) {
    alert('เกิดข้อผิดพลาดในการอัปเดตข้อมูล');
  } finally {
    bulkCopying.value = false;
  }
};

const filteredTrips = computed(() => {
  if (!searchTripQuery.value) return allTrips.value;
  const q = searchTripQuery.value.toLowerCase();
  return allTrips.value.filter(t => t.title.toLowerCase().includes(q) || t.location.toLowerCase().includes(q));
});

// ทะเบียน 77 จังหวัดจาก backend (ThaiProvinces) — จัดกลุ่มตามภาคใน <optgroup>
const provinces = ref([]);
const REGION_LABELS = {
  north: 'ภาคเหนือ',
  central: 'ภาคกลาง',
  east: 'ภาคตะวันออก',
  west: 'ภาคตะวันตก',
  northeast: 'ภาคอีสาน',
  south: 'ภาคใต้',
};
const provinceGroups = computed(() => Object.entries(REGION_LABELS)
  .map(([region, label]) => ({
    region,
    label,
    items: provinces.value.filter((p) => p.region === region),
  }))
  .filter((group) => group.items.length));
const loadProvinces = async () => {
  try {
    const res = await api.get('/trips/provinces');
    provinces.value = res.data.data || [];
  } catch {
    provinces.value = []; // เลือกจังหวัดไม่ได้ชั่วคราว ระบบยังเดาจากช่องสถานที่ให้
  }
};
// เลือกจังหวัดแล้วเติมภาคให้ — กรุงเทพฯ มีตัวเลือกภาคของตัวเอง
const applyProvinceRegion = () => {
  const picked = provinces.value.find((p) => p.key === form.province);
  if (!picked) return;
  form.region = picked.key === 'bangkok' ? 'bangkok' : picked.region;
};

const initData = async () => {
  if (isEdit.value) {
    loading.value = true;
    try {
      const res = await api.get(`/admin/trips/${route.params.id}`);
      const trip = res.data.data;
      Object.assign(form, { ...trip });
      originalStatus.value = trip.status || null;
      announcement.value = res.data.meta?.new_trip_announcement || null;
      // ทริปที่สร้างก่อนมีฟีเจอร์นี้ไม่มีสามค่านี้ — เติมค่าเริ่มต้นให้ v-model
      // ไม่ผูกกับ undefined ซึ่งจะทำให้ select ว่างเปล่าแทนที่จะเป็น "ในประเทศ"
      form.destination_type = trip.destination_type || 'domestic';
      form.country_code = trip.country_code || '';
      form.province = trip.province || '';
      form.timezone = trip.timezone || '';
      form.travel_document_mode = trip.travel_document_mode || 'passport';
      form.border_pass_fee = trip.border_pass_fee ?? null;
      form.duration_hours_min = trip.duration_hours_min ?? null;
      form.duration_hours_max = trip.duration_hours_max ?? null;
      form.guide_languages = Array.isArray(trip.guide_languages) ? [...trip.guide_languages] : [];
      form.package_group = trip.package_group || '';
      form.package_label = trip.package_label || '';
      form.package_sort = trip.package_sort ?? 0;
      form.pickup_mode = trip.pickup_mode || 'points';
      form.pickup_zone = Array.isArray(trip.pickup_zone) ? trip.pickup_zone : [];
      form.pickup_outside_fee = trip.pickup_outside_fee ?? null;
      form.pickup_wait_enabled = trip.pickup_wait_enabled !== false;
      form.private_enabled = !!trip.private_enabled;
      form.private_price_tiers = Array.isArray(trip.private_price_tiers) ? trip.private_price_tiers.map(t => ({ ...t })) : [];
      form.private_max_people = trip.private_max_people ?? null;
      form.private_departure_times = Array.isArray(trip.private_departure_times) ? [...trip.private_departure_times] : [];
      form.private_daily_limit = trip.private_daily_limit ?? 1;
      form.private_min_days_ahead = trip.private_min_days_ahead ?? 1;
      form.latitude = trip.latitude || null;
      form.longitude = trip.longitude || null;
      form.gallery = normalizeArray(trip.gallery);
      form.videos = normalizeArray(trip.videos);
      form.cover_video = trip.cover_video || '';
      form.inclusions = normalizeArray(trip.inclusions);
      form.exclusions = normalizeArray(trip.exclusions);
      form.highlights = normalizeArray(trip.highlights);
      form.must_know = trip.must_know || { items: [], remarks: '' };
      form.must_know.items = normalizeArray(form.must_know.items).map((item) => ({
        ...item,
        price_type: item?.price_type === 'per_person' ? 'per_person' : 'per_booking',
      }));
      
      // Transform old itinerary format to new sector-based format
      const rawItinerary = normalizeArray(trip.itinerary);
      if (rawItinerary.length > 0 && !rawItinerary[0].hasOwnProperty('sector')) {
        form.itinerary = [{
          sector: 'กำหนดการเดินทาง',
          items: rawItinerary
        }];
      } else {
        form.itinerary = rawItinerary;
      }

      form.preparations = normalizeArray(trip.preparations);
      form.faqs = normalizeArray(trip.faqs);
      form.rental_items = normalizeArray(trip.rental_items).map((item) => ({
        // key มาจากเซิร์ฟเวอร์ ส่งกลับไปเหมือนเดิมเสมอ — ถ้าทำหาย ใบจองเก่าจะหลุดจากชุด
        key: item?.key || '',
        name: item?.name || '',
        price: Number(item?.price || 0),
        description: item?.description || '',
        image_url: item?.image_url || '',
        sleeps: Number(item?.sleeps) > 0 ? Number(item.sleeps) : null,
        weight: item?.weight || '',
        size: item?.size || '',
        specs: normalizeArray(item?.specs).map((spec) => ({ label: spec?.label || '', value: spec?.value || '' })),
        parts: normalizeArray(item?.parts).map((part) => ({
          name: part?.name || '',
          quantity: Number(part?.quantity || 1),
        })),
      }));
      form.document_requirements = normalizeArray(trip.document_requirements).map((doc) => ({
        key: doc?.key || '',
        label: doc?.label || '',
        note: doc?.note || '',
        guide: doc?.guide || '',
        example_image_url: doc?.example_image_url || '',
        required: !!doc?.required,
      }));
      form.checkin_bring = trip.checkin_bring || '';
      form.meal_plan = cloneMealPlan(trip.meal_plan);
      form.water_plan = cloneWaterPlan(trip.water_plan);
      form.lodging_plan = cloneLodgingPlan(trip.lodging_plan);
      form.medal_name = trip.medal_name || '';
      form.medal_icon = trip.medal_icon || '';
      form.medal_color = trip.medal_color || '';
      form.medal_image = trip.medal_image || '';
    } catch (e) {
      alert('ไม่พบข้อมูลทริป');
      router.push({ name: backRouteName });
    } finally {
      loading.value = false;
    }
  } else if (route.query.duplicate) {
     // Handle duplication logic if needed, or just let TripsPage handle it via navigation
  }
};

onMounted(() => {
  initData();
  loadCountries();
  loadProvinces();
  loadMedalOptions();
  categoriesStore.fetchAdminCategories();
});
</script>

<style scoped>
@import url('./admin-shared.css');

.edit-trip-page {
  padding-bottom: 80px;
}

.content-tabs { display: flex; gap: 6px; margin-bottom: 16px; border-bottom: 1px solid #e5e7eb; }
.content-tab {
  display: inline-flex; align-items: center; gap: 6px; padding: 10px 16px; margin-bottom: -1px;
  border: 0; border-bottom: 2px solid transparent; background: none; color: #6b7280;
  font-size: 16px; font-weight: 600; cursor: pointer;
}
.content-tab .material-symbols-rounded { font-size: 20px; }
.content-tab.on { color: var(--color-accent); border-bottom-color: var(--color-accent); }
@media (max-width: 720px) {
  .content-tabs { gap: 0; overflow-x: auto; }
  .content-tab { flex: none; margin-bottom: 0; padding: 10px 12px; white-space: nowrap; }
}

.field-hint {
  margin-top: 6px;
  font-size: 12px;
  line-height: 1.5;
  color: #6b7280;
}

.header-left {
  display: flex;
  align-items: center;
  gap: 16px;
}

.btn-back {
  width: 42px;
  height: 42px;
  border-radius: 12px;
  border: 1px solid #e5e7eb;
  background: white;
  color: #374151;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all 0.2s;
}
.btn-back:hover {
  background: #f9fafb;
  border-color: #d1d5db;
  transform: translateX(-2px);
}

.header-actions {
  display: flex;
  gap: 12px;
}

.form-error-banner {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin-bottom: 18px;
  padding: 14px 16px;
  border-radius: 14px;
  border: 1px solid #fecaca;
  background: #fef2f2;
  color: #b91c1c;
  font-size: 14px;
  font-weight: 700;
  white-space: pre-line;
}

.form-error-banner .material-symbols-rounded {
  font-size: 20px;
  flex-shrink: 0;
}

.edit-grid {
  display: grid;
  grid-template-columns: 1fr 340px;
  gap: 24px;
}

.edit-main {
  display: flex;
  flex-direction: column;
  gap: 24px;
}

.edit-sidebar {
  display: flex;
  flex-direction: column;
  gap: 24px;
}

.card {
  background: white;
  border-radius: 16px;
  border: 1px solid #e5e7eb;
  overflow: hidden;
}

.section-card {
  padding: 24px;
}

.section-title {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: 18px;
  font-weight: 700;
  margin: 0 0 20px;
  color: #111827;
}
.section-title .material-symbols-rounded {
  font-size: 24px;
}

.title-input {
  font-size: 24px !important;
  font-weight: 700 !important;
  padding: 12px 16px !important;
}

.sidebar-card {
  padding: 0;
}

.sidebar-title {
  padding: 16px 20px;
  font-size: 15px;
  font-weight: 700;
  border-bottom: 1px solid #f3f4f6;
  margin: 0;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.sidebar-body {
  padding: 20px;
}

.sidebar-footer {
  padding: 16px 20px;
  background: #f9fafb;
  border-top: 1px solid #f3f4f6;
}

/* ─── Publish Sidebar ────────────────── */
.status-select {
  width: 100%;
  font-weight: 700;
}
.status-active { color: #15803d; border-color: #bcf0da; background: #f3faf7; }
.status-inactive { color: #6b7280; border-color: #e5e7eb; background: #f9fafb; }
.status-full { color: #b45309; border-color: #fde68a; background: #fffbeb; }

/* ── ข้อมูลที่ต้องกรอก ── */
.required-title { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.required-count { font-size: 13px; font-weight: 800; color: #b45309; background: #fffbeb; border: 1px solid #fde68a; border-radius: 999px; padding: 2px 10px; }
.required-card.is-complete .required-count { color: #047857; background: #ecfdf5; border-color: #a7f3d0; }
.required-progress { height: 6px; border-radius: 999px; background: #f3f4f6; overflow: hidden; }
.required-progress span { display: block; height: 100%; background: #f59e0b; border-radius: inherit; transition: width .25s ease; }
.required-card.is-complete .required-progress span { background: #059669; }
.required-summary { margin: 10px 0 8px; font-size: 13px; color: #6b7280; }
.required-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 2px; }
.required-item { width: 100%; display: flex; align-items: center; gap: 8px; padding: 6px 8px; border: 0; border-radius: 8px; background: transparent; text-align: left; font-size: 14px; color: #b45309; font-weight: 700; cursor: pointer; }
.required-item:hover { background: #fffbeb; }
.required-item .material-symbols-rounded { font-size: 18px; }
.required-item.done { color: #374151; font-weight: 500; }
.required-item.done .material-symbols-rounded { color: #059669; }
.required-item.done:hover { background: #f9fafb; }
.required-label { flex: 1; min-width: 0; }
.required-note { font-size: 12px; font-weight: 600; color: #b45309; }
.edit-trip-page .is-missing { border-color: #ef4444 !important; background: #fef2f2 !important; box-shadow: 0 0 0 3px rgba(239, 68, 68, .12); }

/* ── แจ้งเตือนทริปใหม่ ── */
.notify-box { margin-top: 16px; padding-top: 14px; border-top: 1px dashed #e5e7eb; }
.notify-box:empty { display: none; }
.notify-state { display: flex; align-items: flex-start; gap: 8px; font-size: 14px; color: #6b7280; }
.notify-state .material-symbols-rounded { font-size: 18px; }
.notify-state.done { color: #047857; }
.notify-btn { margin-top: 10px; width: 100%; display: inline-flex; align-items: center; justify-content: center; gap: 6px; }

.toggles-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.toggle-item {
  display: flex;
  align-items: center;
  gap: 12px;
  cursor: pointer;
  font-size: 14px;
  font-weight: 500;
  color: #374151;
}

.toggle-item input[type="checkbox"] {
  width: 18px;
  height: 18px;
  accent-color: var(--color-accent);
}

.toggle-content {
  display: flex;
  align-items: center;
  gap: 8px;
}

/* ─── Pricing ─────────────────────────── */
.price-input-wrapper {
  position: relative;
  display: flex;
  align-items: center;
}
.currency-symbol {
  position: absolute;
  left: 14px;
  font-weight: 700;
  color: #6b7280;
}
.price-input {
  padding-left: 32px !important;
  font-size: 18px !important;
  font-weight: 700 !important;
  color: #15803d !important;
}

/* ─── Cover Image ──────────────────────── */
.cover-upload-area {
  border-radius: 12px;
  overflow: hidden;
  position: relative;
}

.cover-preview {
  aspect-ratio: 16/9;
  cursor: pointer;
  position: relative;
}
.cover-preview img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.cover-overlay {
  position: absolute;
  inset: 0;
  background: rgba(0,0,0,0.4);
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 8px;
  color: white;
  font-size: 13px;
  font-weight: 600;
  opacity: 0;
  transition: opacity 0.2s;
}
.cover-preview:hover .cover-overlay {
  opacity: 1;
}

.remove-cover-btn {
  position: absolute;
  top: 8px;
  right: 8px;
  width: 28px;
  height: 28px;
  border-radius: 6px;
  background: white;
  border: none;
  color: #ef4444;
  display: flex;
  align-items: center;
  justify-content: center;
  box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1);
  cursor: pointer;
}

.cover-dropzone {
  aspect-ratio: 16/9;
  border: 2px dashed #d1d5db;
  border-radius: 12px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 10px;
  color: #6b7280;
  cursor: pointer;
  transition: all 0.2s;
}
.cover-dropzone:hover {
  background: #f9fafb;
  border-color: #9ca3af;
}
.cover-dropzone .material-symbols-rounded { font-size: 32px; }

/* ─── Highlights ─── */
.btn-add-dashed {
  width: 100%;
  padding: 16px;
  border: 2px dashed #e2e8f0;
  border-radius: 16px;
  background: transparent;
  color: #64748b;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  cursor: pointer;
  transition: all 0.2s;
}
.btn-add-dashed:hover {
  border-color: var(--color-accent);
  color: var(--color-accent);
  background: #f0faf4;
}

.section-header-flex {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}
.section-header-flex .section-title {
  margin-bottom: 0;
}

.section-actions-mini {
  display: flex;
  gap: 8px;
}
.section-actions-mini button {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  border: 1px solid #e5e7eb;
  background: white;
  color: #6b7280;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all 0.2s;
}
.section-actions-mini button:hover {
  border-color: var(--color-accent);
  color: var(--color-accent);
  background: #f0faf4;
}
.section-actions-mini button .material-symbols-rounded {
  font-size: 18px;
}

.remove-highlight-btn {
  display: flex;
}

/* ─── รวม / ไม่รวม ─── */
.incl-kbd {
  display: inline-block;
  padding: 0 6px;
  border: 1px solid #e5e7eb;
  border-bottom-width: 2px;
  border-radius: 6px;
  background: #f9fafb;
  color: #4b5563;
  font-family: inherit;
  font-size: 11px;
  font-weight: 700;
  line-height: 18px;
}
.incl-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}
.incl-panel {
  --tone: #15803d;
  --tone-soft: #f0fdf4;
  --tone-line: #bbf7d0;
  display: flex;
  flex-direction: column;
  border: 1px solid #e5e7eb;
  border-radius: 14px;
  overflow: hidden;
  background: #fff;
}
.incl-panel--out {
  --tone: #dc2626;
  --tone-soft: #fef2f2;
  --tone-line: #fecaca;
}
.incl-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 12px 12px 12px 16px;
  background: var(--tone-soft);
  border-bottom: 1px solid var(--tone-line);
}
.incl-head-title {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  font-size: 15px;
  font-weight: 800;
  color: var(--tone);
}
.incl-head-icon {
  font-size: 22px;
  font-variation-settings: 'FILL' 1;
}
.incl-count {
  min-width: 24px;
  padding: 0 8px;
  border-radius: 999px;
  background: var(--tone);
  color: #fff;
  font-size: 12px;
  font-weight: 800;
  line-height: 22px;
  text-align: center;
}
.incl-actions {
  display: flex;
  gap: 2px;
  flex-shrink: 0;
}
.incl-actions button {
  width: 32px;
  height: 32px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #6b7280;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: background 0.15s, color 0.15s;
}
.incl-actions button:hover {
  background: #fff;
  color: var(--tone);
}
.incl-actions .material-symbols-rounded {
  font-size: 18px;
}
.incl-body {
  display: flex;
  flex-direction: column;
  flex: 1;
  padding: 8px;
}
.incl-list {
  margin: 0;
  padding: 0;
  list-style: none;
}
.incl-row {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 2px 4px 2px 10px;
  border: 1px solid transparent;
  border-radius: 10px;
  transition: background 0.15s, border-color 0.15s;
}
.incl-row:hover {
  background: #f9fafb;
}
.incl-row:focus-within {
  background: #fff;
  border-color: var(--tone-line);
}
.incl-bullet {
  flex-shrink: 0;
  width: 22px;
  height: 22px;
  border-radius: 999px;
  background: var(--tone-soft);
  color: var(--tone);
  font-size: 16px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
}
.incl-row input {
  flex: 1;
  min-width: 0;
  padding: 10px 2px;
  border: 0;
  outline: none;
  background: transparent;
  color: #111827;
  font-size: 14px;
  font-weight: 500;
}
.incl-row input::placeholder {
  color: #c4c9d1;
  font-weight: 400;
}
.incl-remove {
  flex-shrink: 0;
  width: 30px;
  height: 30px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #9ca3af;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  opacity: 0;
  transition: opacity 0.15s, background 0.15s, color 0.15s;
}
.incl-row:hover .incl-remove,
.incl-row:focus-within .incl-remove,
.incl-remove:focus-visible {
  opacity: 1;
}
.incl-remove:hover {
  background: #fef2f2;
  color: #dc2626;
}
.incl-remove .material-symbols-rounded {
  font-size: 18px;
}
@media (hover: none) {
  .incl-remove { opacity: 1; }
}
.incl-add {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 4px;
  padding: 8px 10px;
  border: 0;
  border-radius: 10px;
  background: transparent;
  color: var(--tone);
  font-size: 13px;
  font-weight: 700;
  cursor: pointer;
  align-self: flex-start;
  transition: background 0.15s;
}
.incl-add:hover {
  background: var(--tone-soft);
}
.incl-add .material-symbols-rounded {
  font-size: 18px;
}
.incl-empty {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 4px;
  min-height: 140px;
  padding: 20px;
  border: 1.5px dashed #e5e7eb;
  border-radius: 10px;
  background: transparent;
  color: #6b7280;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s, color 0.15s;
}
.incl-empty .material-symbols-rounded {
  font-size: 28px;
  color: #d1d5db;
  transition: color 0.15s;
}
.incl-empty small {
  font-size: 12px;
  font-weight: 500;
  color: #9ca3af;
}
.incl-empty:hover {
  border-color: var(--tone-line);
  background: var(--tone-soft);
  color: var(--tone);
}
.incl-empty:hover .material-symbols-rounded {
  color: var(--tone);
}
@media (max-width: 768px) {
  .incl-grid { grid-template-columns: 1fr; }
}

/* ─── Modal Styles ───────────────────── */
.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.5);
  backdrop-filter: blur(4px);
  z-index: 1000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 20px;
}

.modal-container {
  background: white;
  border-radius: 24px;
  width: 100%;
  max-width: 600px;
  max-height: 90vh;
  display: flex;
  flex-direction: column;
  box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
}

.modal-header {
  padding: 20px 24px;
  border-bottom: 1px solid #f3f4f6;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.modal-title {
  margin: 0;
  font-size: 18px;
  font-weight: 800;
  color: #111827;
}

.btn-close {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  border: none;
  background: #f3f4f6;
  color: #6b7280;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all 0.2s;
}
.btn-close:hover {
  background: #e5e7eb;
  color: #111827;
}

.modal-body {
  padding: 24px;
  overflow-y: auto;
  flex: 1;
}

.search-box {
  position: relative;
  display: flex;
  align-items: center;
}
.search-box .material-symbols-rounded {
  position: absolute;
  left: 12px;
  color: #9ca3af;
}
.search-box input {
  width: 100%;
  padding: 10px 12px 10px 40px !important;
  border-radius: 12px !important;
  border: 1px solid #e5e7eb !important;
  font-size: 14px !important;
}

.trips-selection-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.trip-selection-item {
  cursor: pointer;
}

.trip-selection-item .item-content {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px;
  border-radius: 16px;
  border: 1px solid #f3f4f6;
  transition: all 0.2s;
}

.trip-selection-item:hover .item-content {
  background: #f9fafb;
  border-color: #e5e7eb;
}

.trip-selection-item.active .item-content {
  background: #f0faf4;
  border-color: var(--color-accent);
}

.trip-thumb {
  width: 48px;
  height: 48px;
  border-radius: 10px;
  overflow: hidden;
  flex-shrink: 0;
}
.trip-thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.trip-info {
  flex: 1;
}
.trip-title {
  font-size: 14px;
  font-weight: 700;
  color: #111827;
  line-height: 1.2;
}
.trip-meta {
  font-size: 12px;
  color: #6b7280;
  margin-top: 2px;
}

.selection-status .material-symbols-rounded {
  font-size: 20px;
  color: #d1d5db;
}
.trip-selection-item.active .selection-status .material-symbols-rounded {
  color: var(--color-accent);
}

.modal-footer {
  padding: 20px 24px;
  border-top: 1px solid #f3f4f6;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.selected-count {
  font-size: 14px;
  font-weight: 700;
  color: var(--color-accent);
}

.modal-actions {
  display: flex;
  gap: 12px;
}

.animate-spin {
  animation: spin 1s linear infinite;
}
@keyframes spin {
  from { transform: rotate(0deg); }
  to { transform: rotate(360deg); }
}

/* ─── Gallery ─── */
.hidden-file-input {
  display: none;
}

.media-hint {
  font-size: 13px;
  color: #6b7280;
  margin: -12px 0 0;
}

.media-count {
  font-size: 13px;
  font-weight: 700;
  color: #6b7280;
  background: #f3f4f6;
  border-radius: 999px;
  padding: 4px 12px;
}

.media-empty {
  margin: 16px 0 0;
  padding: 24px;
  border: 1px dashed #e5e7eb;
  border-radius: 14px;
  text-align: center;
  font-size: 14px;
  color: #9ca3af;
}

.gallery-grid-editor {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(120px, 100%), 1fr));
  gap: 12px;
}
.gallery-item-preview {
  aspect-ratio: 1/1;
  position: relative;
  overflow: hidden;
  border-radius: 14px;
  border: 1px solid #e5e7eb;
  background: #f9fafb;
  cursor: grab;
}
.gallery-item-preview.is-dragging {
  opacity: 0.4;
  border-color: var(--color-primary);
}
.gallery-item-preview img,
.gallery-item-preview video {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  pointer-events: none;
}

.media-index {
  position: absolute;
  top: 6px;
  left: 6px;
  min-width: 22px;
  height: 22px;
  padding: 0 6px;
  border-radius: 999px;
  background: rgba(17, 24, 39, 0.75);
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
}

.media-actions {
  position: absolute;
  inset: auto 0 0 0;
  display: flex;
  justify-content: center;
  /* 0 ไม่ใช่ 2 — การ์ดวิดีโอมี 4 ปุ่ม (รวมดาวหน้าปก) ต้องพอดีการ์ดกว้าง 120 */
  gap: 0;
  padding: 6px 4px;
  background: rgba(17, 24, 39, 0.72);
  opacity: 0;
  transition: opacity 0.2s;
}
.gallery-item-preview:hover .media-actions,
.gallery-item-preview:focus-within .media-actions {
  opacity: 1;
}
.media-actions button {
  border: none;
  background: transparent;
  color: #fff;
  width: 28px;
  height: 28px;
  border-radius: 8px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: background 0.15s;
}
.media-actions button:hover:not(:disabled) {
  background: rgba(255, 255, 255, 0.18);
}
.media-actions button.danger:hover:not(:disabled) {
  background: #dc2626;
}
.media-actions button:disabled {
  opacity: 0.35;
  cursor: default;
}
.media-actions button .material-symbols-rounded {
  font-size: 18px;
}

.media-add-row {
  display: flex;
  gap: 12px;
  margin-top: 16px;
}

.video-upload-panel {
  margin-top: 16px;
  padding: 16px;
  border: 1px solid #e5e7eb;
  border-radius: 14px;
  background: #f9fafb;
}

.video-upload-head {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  font-weight: 700;
  color: #374151;
  margin-bottom: 12px;
}

.video-upload-file + .video-upload-file { margin-top: 12px; }

.video-upload-file-head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 6px;
}

.video-upload-name {
  font-size: 13px;
  color: #374151;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.video-upload-meta {
  flex-shrink: 0;
  font-size: 12px;
  color: #6b7280;
  font-variant-numeric: tabular-nums;
}
.video-upload-meta.is-failed { color: #dc2626; font-weight: 700; }

.upload-progress {
  height: 4px;
  background: #e5e7eb;
  border-radius: 4px;
  overflow: hidden;
}
.progress-bar {
  height: 100%;
  background: var(--color-accent);
  transition: width 0.25s;
}
.progress-bar.is-failed { background: #dc2626; }

.video-upload-hint {
  margin: 12px 0 0;
  font-size: 12px;
  color: #9ca3af;
}

.gallery-add-btn {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 12px 16px;
  border-radius: 12px;
  border: 1px dashed #d1d5db;
  background: #f9fafb;
  color: #374151;
  font-size: 14px;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.2s;
}
.gallery-add-btn:hover:not(:disabled) {
  border-color: var(--color-primary);
  color: var(--color-primary);
  background: #fff;
}
.gallery-add-btn:disabled {
  opacity: 0.6;
  cursor: default;
}
.gallery-add-btn.ghost {
  border-style: solid;
  border-color: var(--color-primary);
  color: var(--color-primary);
  background: #fff;
}
.gallery-add-btn .material-symbols-rounded {
  font-size: 20px;
}

@media (max-width: 640px) {
  .media-add-row {
    flex-direction: column;
  }
}

.cover-video-badge {
  position: absolute;
  top: 6px;
  right: 6px;
  height: 22px;
  padding: 0 8px;
  border-radius: 999px;
  background: #047857;
  color: #fff;
  font-size: 12px;
  font-weight: 700;
  display: flex;
  align-items: center;
}
.media-actions button.is-cover {
  color: #fbbf24;
}
.cover-video-note {
  margin-top: 10px;
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 13px;
  color: #374151;
}
.cover-video-note .material-symbols-rounded {
  font-size: 18px;
  color: #f59e0b;
}
.cover-video-note .link-btn {
  border: none;
  background: none;
  padding: 0;
  color: #b91c1c;
  font-weight: 600;
  cursor: pointer;
}
.media-hint .inline-icon {
  font-size: 15px;
  vertical-align: -3px;
}

.video-play-badge {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  pointer-events: none;
  background: rgba(0, 0, 0, 0.25);
}

.video-play-badge .material-symbols-rounded {
  color: #fff;
  font-size: 36px;
  background: rgba(0, 0, 0, 0.45);
  border-radius: 9999px;
  padding: 4px;
}

@media (max-width: 1024px) {
  .edit-grid {
    grid-template-columns: 1fr;
  }
}

/* ── เหรียญพิชิต — หน้าตาตรงกับ partials/medal-art.blade.php และแอป ── */
.medal-intro { margin-top: 0; margin-bottom: 12px; }
.medal-auto {
  margin-left: 6px;
  font-size: 11px;
  font-weight: 600;
  color: #6b7280;
}
.medal-preview {
  position: relative;
  display: flex;
  justify-content: center;
  padding: 18px 0 34px;
  margin-bottom: 14px;
  border-radius: 14px;
  background: #f3f4f6;
}
.medal-preview--dark { background: #1f2a24; }
.medal-preview-toggle {
  position: absolute;
  right: 8px;
  bottom: 8px;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 4px 8px;
  border-radius: 999px;
  border: 1px solid #e5e7eb;
  background: #fff;
  font-size: 11px;
  font-weight: 700;
  color: #374151;
  cursor: pointer;
}
.medal-preview-toggle .material-symbols-rounded { font-size: 14px; }
.medal-icon-grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 6px;
}
.medal-icon-btn {
  aspect-ratio: 1;
  border-radius: 10px;
  border: 1px solid #e5e7eb;
  background: #fff;
  color: #374151;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}
.medal-icon-btn .material-symbols-rounded { font-size: 20px; }
.medal-icon-btn.active {
  border-color: var(--color-primary);
  background: var(--color-primary);
  color: #fff;
}
.medal-swatches { display: flex; flex-wrap: wrap; gap: 8px; }
.medal-swatch {
  position: relative;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  border: 2px solid #fff;
  outline: 1px solid #e5e7eb;
  cursor: pointer;
}
.medal-swatch.active { outline: 2px solid #111827; }
.medal-swatch--custom {
  display: flex;
  align-items: center;
  justify-content: center;
  background: #fff;
  color: #374151;
  overflow: hidden;
}
.medal-swatch--custom .material-symbols-rounded { font-size: 16px; pointer-events: none; }
.medal-swatch--custom input {
  position: absolute;
  inset: 0;
  opacity: 0;
  cursor: pointer;
}
.medal-image-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.medal-upload-btn,
.medal-remove-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 8px 12px;
  border-radius: 10px;
  border: 1px solid #e5e7eb;
  background: #fff;
  font-size: 13px;
  font-weight: 700;
  color: #374151;
  cursor: pointer;
}
.medal-upload-btn .material-symbols-rounded,
.medal-remove-btn .material-symbols-rounded { font-size: 16px; }
.medal-upload-btn:disabled { opacity: .6; cursor: wait; }

/* ── มื้ออาหาร ── */
.meal-toggle { display: inline-flex; align-items: center; gap: 10px; font-weight: 800; color: #1f2937; cursor: pointer; user-select: none; }
.meal-toggle input { width: 18px; height: 18px; accent-color: var(--color-primary); }
.meal-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin: 18px 0 12px; }
.meal-preview { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.meal-preview-label { font-size: 11px; font-weight: 800; color: #9ca3af; letter-spacing: .04em; }
.meal-preview-value { font-size: 16px; font-weight: 900; color: #065f46; }
.meal-guess-btn { display: inline-flex; align-items: center; gap: 6px; padding: 9px 14px; border-radius: 12px; border: 1px solid #d1d5db; background: #fff; font-size: 13px; font-weight: 800; color: #374151; cursor: pointer; }
.meal-guess-btn:hover { background: #f9fafb; }
.meal-guess-btn:disabled { opacity: .6; cursor: wait; }
.meal-guess-btn .material-symbols-rounded { font-size: 18px; }
.meal-warning { display: flex; align-items: flex-start; gap: 8px; margin-bottom: 12px; padding: 10px 12px; border-radius: 12px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 13px; font-weight: 700; line-height: 1.5; }
.meal-warning .material-symbols-rounded { font-size: 18px; flex-shrink: 0; }
.meal-days { display: flex; flex-direction: column; gap: 10px; }
.meal-day { border: 1px solid #e5e7eb; border-radius: 16px; padding: 12px; background: #f9fafb; }
.meal-day-head { font-size: 13px; font-weight: 900; color: #111827; margin-bottom: 8px; }
.meal-day-cells { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
.meal-cell { background: #fff; border: 1px solid #eef0f2; border-radius: 12px; padding: 10px; display: flex; flex-direction: column; gap: 8px; min-width: 0; }
.meal-cell-label { font-size: 12px; font-weight: 800; color: #6b7280; }
.meal-status { display: flex; gap: 4px; }
.meal-status-btn { flex: 1; min-width: 0; padding: 6px 4px; border-radius: 8px; border: 1px solid #e5e7eb; background: #fff; font-size: 12px; font-weight: 800; color: #6b7280; cursor: pointer; white-space: nowrap; }
.meal-status-btn:hover { background: #f9fafb; }
.meal-status-btn--included.is-active { background: #ecfdf5; border-color: #059669; color: #047857; }
.meal-status-btn--self.is-active { background: #fffbeb; border-color: #d97706; color: #b45309; }
.meal-status-btn--none.is-active { background: #f3f4f6; border-color: #9ca3af; color: #374151; }
.meal-note { width: 100%; padding: 7px 10px; border-radius: 8px; border: 1px solid #e5e7eb; font-size: 13px; }
.meal-note:focus { outline: none; border-color: var(--color-accent); }
@media (max-width: 767px) {
  .meal-day-cells { grid-template-columns: minmax(0, 1fr); }
}
</style>
