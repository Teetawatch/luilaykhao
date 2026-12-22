<template>
  <div class="admin-page">
    <div class="page-header">
      <div>
        <h1 class="page-title"><span class="material-symbols-rounded">tune</span> ตั้งค่าระบบ</h1>
        <p class="page-subtitle">ตัวเลขที่เคยต้องแก้ในโค้ด ปรับได้จากที่นี่ มีผลทันทีทั่วทั้งเว็บและแอป</p>
      </div>
      <button class="btn-primary" :disabled="saving || loading" @click="save">
        <span class="material-symbols-rounded">{{ saving ? 'hourglass_top' : 'save' }}</span>
        {{ saving ? 'กำลังบันทึก...' : 'บันทึกการตั้งค่า' }}
      </button>
    </div>

    <div v-if="loading" class="loading-state"><div class="spinner"></div></div>

    <div v-else class="settings-grid">
      <!-- ── เกณฑ์ที่นั่ง ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">event_seat</span>
          <div>
            <h2>เกณฑ์ที่นั่งของรอบเดินทาง</h2>
            <p>กำหนดว่ารอบไหน "การันตีออก" และรอบไหนควรเร่งการจอง</p>
          </div>
        </div>

        <div class="field">
          <label>ที่นั่งขั้นต่ำที่การันตีออกเดินทาง</label>
          <div class="input-row">
            <input v-model.number="form.guarantee_min_seats" type="number" min="1" max="50" />
            <span class="unit">ที่นั่ง</span>
            <button v-if="isChanged('guarantee_min_seats')" class="reset-link" @click="reset('guarantee_min_seats')">
              คืนค่าเดิม ({{ defaults.guarantee_min_seats }})
            </button>
          </div>
          <span class="help">
            จองครบเท่านี้ = ป้าย 🟢 การันตีออกเดินทาง และมีผลกับข้อความ "ขาดอีกกี่ที่นั่ง" ทุกที่ในระบบ
          </span>
        </div>

        <div class="field">
          <label>เหลือกี่ที่นั่งจึงแจ้งเตือน "ใกล้เต็ม"</label>
          <div class="input-row">
            <input v-model.number="form.low_seat_threshold" type="number" min="1" max="20" />
            <span class="unit">ที่นั่ง</span>
            <button v-if="isChanged('low_seat_threshold')" class="reset-link" @click="reset('low_seat_threshold')">
              คืนค่าเดิม ({{ defaults.low_seat_threshold }})
            </button>
          </div>
          <span class="help">ระบบยิง push เร่งการจองเมื่อที่นั่งเหลือเท่านี้หรือน้อยกว่า</span>
        </div>

        <div class="field">
          <label>รอบที่จองน้อยกว่านี้ = เสี่ยงไม่ออก</label>
          <div class="input-row">
            <input v-model.number="form.underfilled_min_seats" type="number" min="1" max="50" />
            <span class="unit">ที่นั่ง</span>
            <button v-if="isChanged('underfilled_min_seats')" class="reset-link" @click="reset('underfilled_min_seats')">
              คืนค่าเดิม ({{ defaults.underfilled_min_seats }})
            </button>
          </div>
          <span class="help">ใช้ส่งอีเมลเตือนลูกค้าล่วงหน้า 7 วันก่อนเดินทางเมื่อคนยังไม่ครบ</span>
        </div>
      </section>

      <!-- ── คิวรอที่นั่ง ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">hourglass_top</span>
          <div>
            <h2>คิวรอที่นั่ง</h2>
            <p>เมื่อมีคนยกเลิก ที่นั่งจะถูกกันไว้ให้คนแรกในคิวก่อน</p>
          </div>
        </div>

        <div class="field">
          <label>เวลาจองหลังได้รับสิทธิ์</label>
          <div class="input-row">
            <input v-model.number="form.waitlist_offer_ttl_minutes" type="number" min="5" max="180" />
            <span class="unit">นาที</span>
            <button
              v-if="isChanged('waitlist_offer_ttl_minutes')"
              class="reset-link"
              @click="reset('waitlist_offer_ttl_minutes')"
            >
              คืนค่าเดิม ({{ defaults.waitlist_offer_ttl_minutes }})
            </button>
          </div>
          <span class="help">
            ช่วงเวลานี้คนอื่นจองที่นั่งนั้นไม่ได้ (เห็นข้อความ "ถูกกันไว้ให้ผู้ที่รอคิวก่อนหน้า")
            หมดเวลาแล้วที่นั่งตกถึงคนถัดไปในคิวอัตโนมัติ
            <br />ตั้งได้ 5–180 นาที · มีผลกับสิทธิ์ที่แจกหลังกดบันทึกเท่านั้น สิทธิ์ที่แจกไปแล้วยังนับตามเวลาเดิม
          </span>
        </div>
      </section>

      <!-- ── Border Pass ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">badge</span>
          <div>
            <h2>Border Pass (ทริปที่ให้เลือกพาสปอร์ตหรือ Border Pass)</h2>
            <p>ค่าทำ Border Pass ต่อคนตั้งที่หน้าแก้ทริป · ลูกค้าเปลี่ยนเอกสารเองได้ถึงวันที่ตั้งไว้</p>
          </div>
        </div>

        <div class="field">
          <label>ล็อกการเปลี่ยนเอกสารก่อนเดินทาง</label>
          <div class="input-row">
            <input v-model.number="form.border_pass_lock_days" type="number" min="0" max="30" />
            <span class="unit">วัน</span>
            <button
              v-if="isChanged('border_pass_lock_days')"
              class="reset-link"
              @click="reset('border_pass_lock_days')"
            >
              คืนค่าเดิม ({{ defaults.border_pass_lock_days }})
            </button>
          </div>
          <span class="help">
            ตั้งแต่ "N วันก่อนเดินทาง" ลูกค้าสลับพาสปอร์ต ↔ Border Pass เองไม่ได้ ต้องให้ทีมงานแก้
            <br />กด "ยื่นทำแล้ว" ในรายชื่อ Border Pass ของรอบ = ล็อกคนนั้นทันที และค่าทำไม่คืน
            <br />0 = ล็อกเฉพาะวันเดินทาง (หรือเมื่อทีมงานกดยื่นทำแล้ว)
          </span>
        </div>
      </section>

      <!-- ── เช่าอุปกรณ์เพิ่ม ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">backpack</span>
          <div>
            <h2>เช่าอุปกรณ์เพิ่มหลังจอง</h2>
            <p>ลูกค้าสั่งเช่าเต็นท์ ถุงนอน ฯลฯ เพิ่มเองในแอปได้จนถึงวันที่ตั้งไว้</p>
          </div>
        </div>

        <div class="field">
          <label>ปิดรับก่อนเดินทาง</label>
          <div class="input-row">
            <input v-model.number="form.rental_cutoff_days" type="number" min="1" max="14" />
            <span class="unit">วัน</span>
            <button
              v-if="isChanged('rental_cutoff_days')"
              class="reset-link"
              @click="reset('rental_cutoff_days')"
            >
              คืนค่าเดิม ({{ defaults.rental_cutoff_days }})
            </button>
          </div>
          <span class="help">
            สั่งได้ถึงสิ้นวัน "N วันก่อนเดินทาง" เช่น 3 = รอบออกวันเสาร์ สั่งได้ถึงวันพุธ
            เช้าวันสุดท้ายระบบส่ง push ชวนเช่าให้ใบจองที่ยังไม่ได้เช่าอะไร
            <br />ตั้งได้ 1–14 วัน · รายการที่ยังไม่จ่ายจะถูกยกเลิกหลังปิดรับ 1 ชั่วโมง
          </span>
        </div>
      </section>

      <!-- ── กระดานงานสตาฟ ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">badge</span>
          <div>
            <h2>กระดานงานสตาฟ</h2>
            <p>เกณฑ์ขาประจำที่กดรับงานได้ทันที กติกาถอนตัว และใบเตือน</p>
          </div>
        </div>

        <div class="field">
          <label>ขาประจำ: ทำงานจบมาแล้วอย่างน้อย</label>
          <div class="input-row">
            <input v-model.number="form.staff_trusted_min_jobs" type="number" min="0" max="50" step="1" />
            <span class="unit">รอบ</span>
            <button v-if="isChanged('staff_trusted_min_jobs')" class="reset-link" @click="reset('staff_trusted_min_jobs')">
              คืนค่าเดิม ({{ defaults.staff_trusted_min_jobs }})
            </button>
          </div>
          <span class="help">ทำงานจบครบจำนวนนี้ (รอบที่ไม่ถูกยกเลิก วันกลับผ่านไปแล้ว ไม่นับรอบที่ไม่มา) และรีวิวผ่านเกณฑ์ข้างล่าง = ขาประจำ กดรับงานบนกระดานได้ทันที</span>
        </div>

        <div class="field">
          <label>ขาประจำ: คะแนนรีวิวเฉลี่ยไม่ต่ำกว่า</label>
          <div class="input-row">
            <input v-model.number="form.staff_trusted_min_rating" type="number" min="0" max="5" step="0.1" />
            <span class="unit">ดาว</span>
            <button v-if="isChanged('staff_trusted_min_rating')" class="reset-link" @click="reset('staff_trusted_min_rating')">
              คืนค่าเดิม ({{ defaults.staff_trusted_min_rating }})
            </button>
          </div>
          <span class="help">นับคะแนนเมื่อมีรีวิวอย่างน้อย 3 รีวิว · แอดมินให้/ถอนสถานะขาประจำรายคนได้ที่หน้ากระดานงานสตาฟ แท็บทีมสตาฟ</span>
        </div>

        <div class="field">
          <label>สตาฟถอนตัวเองได้ถึงก่อนออกเดินทาง</label>
          <div class="input-row">
            <input v-model.number="form.staff_drop_cutoff_days" type="number" min="0" max="30" step="1" />
            <span class="unit">วัน</span>
            <button v-if="isChanged('staff_drop_cutoff_days')" class="reset-link" @click="reset('staff_drop_cutoff_days')">
              คืนค่าเดิม ({{ defaults.staff_drop_cutoff_days }})
            </button>
          </div>
          <span class="help">เช่น 7 = รอบออกวันเสาร์ที่ 20 ถอนเองได้ถึงสิ้นวันศุกร์ที่ 12 หลังจากนั้นต้องกด "แจ้งทีมงานว่าไปไม่ได้" แล้วทีมงานตัดสิน</span>
        </div>

        <div class="field">
          <label>ใบเตือนมีผล</label>
          <div class="input-row">
            <input v-model.number="form.staff_strike_days" type="number" min="7" max="365" step="1" />
            <span class="unit">วัน</span>
            <button v-if="isChanged('staff_strike_days')" class="reset-link" @click="reset('staff_strike_days')">
              คืนค่าเดิม ({{ defaults.staff_strike_days }})
            </button>
          </div>
          <span class="help">ถอนตัวหลังเส้นตาย = 1 แต้ม · ไม่มาทำงานโดยไม่แจ้ง = 2 แต้ม · มีใบเตือนที่ยังมีผลอยู่ = ไม่เป็นขาประจำ</span>
        </div>

        <div class="field">
          <label>แต้มสะสมถึงเท่านี้ งดขอรับงานจากกระดาน</label>
          <div class="input-row">
            <input v-model.number="form.staff_suspend_points" type="number" min="1" max="20" step="1" />
            <span class="unit">แต้ม</span>
            <button v-if="isChanged('staff_suspend_points')" class="reset-link" @click="reset('staff_suspend_points')">
              คืนค่าเดิม ({{ defaults.staff_suspend_points }})
            </button>
          </div>
          <span class="help">นับเฉพาะใบเตือนที่ยังมีผล · ทีมงานยังใส่ชื่อเข้ารอบเองได้ตามปกติ</span>
        </div>

        <div class="field">
          <label>งดขอรับงานนาน</label>
          <div class="input-row">
            <input v-model.number="form.staff_suspend_days" type="number" min="1" max="365" step="1" />
            <span class="unit">วัน</span>
            <button v-if="isChanged('staff_suspend_days')" class="reset-link" @click="reset('staff_suspend_days')">
              คืนค่าเดิม ({{ defaults.staff_suspend_days }})
            </button>
          </div>
          <span class="help">นับจากวันที่ได้ใบเตือนใบที่ทำให้แต้มถึงเกณฑ์</span>
        </div>
      </section>

      <!-- ── ค่าตอบแทนสตาฟ ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">payments</span>
          <div>
            <h2>ค่าตอบแทนสตาฟ</h2>
            <p>รอบการจ่าย การหักภาษี ณ ที่จ่าย และข้อมูลผู้จ่ายบนหนังสือรับรอง 50 ทวิ</p>
          </div>
        </div>

        <div class="field">
          <label>จ่ายค่าตอบแทนเมื่อไร</label>
          <div class="choice-row">
            <label class="choice" :class="{ on: form.staff_payout_mode === 'per_trip' }">
              <input v-model="form.staff_payout_mode" type="radio" value="per_trip" />
              <strong>ทีละทริป หลังทริปจบ</strong>
              <small>อนุมัติแล้วถึงกำหนดจ่ายทันที</small>
            </label>
            <label class="choice" :class="{ on: form.staff_payout_mode === 'semi_monthly' }">
              <input v-model="form.staff_payout_mode" type="radio" value="semi_monthly" />
              <strong>รวมจ่ายเดือนละ 2 ครั้ง</strong>
              <small>ถึงกำหนดวันที่ 15 และสิ้นเดือน</small>
            </label>
          </div>
          <span class="help">ทริปจบแล้วระบบสร้างรายได้ให้ทุกคนในทีม (รออนุมัติ) ที่หน้าค่าตอบแทนสตาฟ · เปลี่ยนแล้วมีผลกับรายการที่อนุมัติหลังจากนี้</span>
        </div>

        <div class="field">
          <label>หักภาษี ณ ที่จ่าย</label>
          <div class="input-row">
            <input v-model.number="form.staff_withholding_percent" type="number" min="0" max="15" step="0.5" />
            <span class="unit">%</span>
            <button v-if="isChanged('staff_withholding_percent')" class="reset-link" @click="reset('staff_withholding_percent')">
              คืนค่าเดิม ({{ defaults.staff_withholding_percent }})
            </button>
          </div>
          <span class="help">0 = ไม่หัก (ผู้ประกอบการบุคคลธรรมดาโดยทั่วไปไม่มีหน้าที่หัก 3% ค่าบริการ) · ถ้าจดเป็นนิติบุคคลให้ตั้ง 3 — ระบบจะหักเมื่อโอนครั้งละตั้งแต่ 1,000 บาท และออกหนังสือรับรอง 50 ทวิ ให้สตาฟดาวน์โหลดเอง</span>
        </div>

        <div class="field">
          <label>เลขประจำตัวผู้เสียภาษีของผู้ประกอบการ (13 หลัก)</label>
          <input v-model="form.company_tax_id" class="wide" inputmode="numeric" maxlength="17" placeholder="เช่น 0105560000000" />
          <span class="help">บุคคลธรรมดาใช้เลขบัตรประชาชน · พิมพ์บนหนังสือ 50 ทวิ (ใช้เฉพาะเมื่อตั้งหัก ณ ที่จ่ายมากกว่า 0%)</span>
        </div>
      </section>

      <!-- ── ครีเอเตอร์ เล่าทริป ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">edit_note</span>
          <div>
            <h2>ครีเอเตอร์ เล่าทริป</h2>
            <p>รายได้ของคนที่โพสต์ในฟีด — ทีมงานโอนเองที่หน้าพาร์ทเนอร์ (ป้ายครีเอเตอร์)</p>
          </div>
        </div>

        <label class="switch-row">
          <input type="checkbox" v-model="form.creator_program_enabled" />
          <span class="switch"></span>
          <span>เปิดโครงการครีเอเตอร์</span>
        </label>
        <span class="help">ปิด = ไม่รับสมัครใหม่ คัดเลือกโพสต์ได้แต่ไม่มีโบนัส และการจองจากโพสต์ไม่นับคอมมิชชัน (ยอดที่ได้ไปแล้วยังโอนได้ตามปกติ)</span>

        <div class="field" :class="{ disabled: !form.creator_program_enabled }">
          <label>โบนัสโพสต์รูปที่ถูกคัดเลือก</label>
          <div class="input-row">
            <input v-model.number="form.creator_bonus_moment" type="number" min="0" max="5000" step="5" />
            <span class="unit">บาท</span>
            <button v-if="isChanged('creator_bonus_moment')" class="reset-link" @click="reset('creator_bonus_moment')">
              คืนค่าเดิม ({{ defaults.creator_bonus_moment }})
            </button>
          </div>
          <span class="help">ได้ทันทีที่กด "คัดเลือก" ในหน้าดูแลฟีด · ซ่อน/ลบ/เลิกคัดเลือกก่อนโอน = ตัดโบนัส</span>
        </div>

        <div class="field" :class="{ disabled: !form.creator_program_enabled }">
          <label>โบนัสเรื่องเล่าที่ถูกคัดเลือก</label>
          <div class="input-row">
            <input v-model.number="form.creator_bonus_story" type="number" min="0" max="5000" step="5" />
            <span class="unit">บาท</span>
            <button v-if="isChanged('creator_bonus_story')" class="reset-link" @click="reset('creator_bonus_story')">
              คืนค่าเดิม ({{ defaults.creator_bonus_story }})
            </button>
          </div>
          <span class="help">เรื่องเล่ายาวมีรูปหลายรูป ใช้เวลาเขียนมากกว่า จึงได้มากกว่าโพสต์รูป</span>
        </div>

        <div class="field" :class="{ disabled: !form.creator_program_enabled }">
          <label>ค่าคอมมิชชันเมื่อมีคนจองจากโพสต์</label>
          <div class="input-row">
            <input v-model.number="form.creator_commission_percent" type="number" min="0" max="30" step="0.5" />
            <span class="unit">%</span>
            <button v-if="isChanged('creator_commission_percent')" class="reset-link" @click="reset('creator_commission_percent')">
              คืนค่าเดิม ({{ defaults.creator_commission_percent }})
            </button>
          </div>
          <span class="help">คิดจากค่าทริปหลังส่วนลด (ไม่รวมบริการเสริม/ค่าเช่า) · อนุมัติหลังเดินทางกลับและลูกค้าชำระครบ</span>
        </div>

        <div class="field" :class="{ disabled: !form.creator_program_enabled }">
          <label>ค่าคอมมิชชันสูงสุดต่อใบจอง</label>
          <div class="input-row">
            <input v-model.number="form.creator_commission_cap" type="number" min="0" max="10000" step="10" />
            <span class="unit">บาท</span>
            <button v-if="isChanged('creator_commission_cap')" class="reset-link" @click="reset('creator_commission_cap')">
              คืนค่าเดิม ({{ defaults.creator_commission_cap }})
            </button>
          </div>
          <span class="help">0 = ไม่จำกัด · เปลี่ยนแล้วมีผลกับใบจองที่ยืนยันหลังจากนี้</span>
        </div>

        <div class="field" :class="{ disabled: !form.creator_program_enabled }">
          <label>ยอดขั้นต่ำก่อนโอน</label>
          <div class="input-row">
            <input v-model.number="form.creator_min_payout" type="number" min="0" max="10000" step="50" />
            <span class="unit">บาท</span>
            <button v-if="isChanged('creator_min_payout')" class="reset-link" @click="reset('creator_min_payout')">
              คืนค่าเดิม ({{ defaults.creator_min_payout }})
            </button>
          </div>
          <span class="help">ยอดรอโอนต้องถึงเท่านี้ก่อนจึงบันทึกการโอนได้ ลดค่าธรรมเนียม/เวลาโอนทีละน้อย</span>
        </div>
      </section>

      <!-- ── ช่วงเวลางดรบกวน ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">bedtime</span>
          <div>
            <h2>ช่วงเวลางดรบกวน</h2>
            <p>กันไม่ให้ push การตลาดไปปลุกลูกค้าตอนดึก</p>
          </div>
        </div>

        <label class="switch-row">
          <input type="checkbox" v-model="form.quiet_hours_enabled" />
          <span class="switch"></span>
          <span>เปิดใช้ช่วงเวลางดรบกวน</span>
        </label>

        <div class="field" :class="{ disabled: !form.quiet_hours_enabled }">
          <label>ช่วงเวลาที่งดส่ง</label>
          <div class="input-row">
            <input v-model.number="form.quiet_start_hour" type="number" min="0" max="23" :disabled="!form.quiet_hours_enabled" />
            <span class="unit">น. ถึง</span>
            <input v-model.number="form.quiet_end_hour" type="number" min="0" max="23" :disabled="!form.quiet_hours_enabled" />
            <span class="unit">น.</span>
          </div>
          <span class="help">
            ประกาศอัตโนมัติที่ตกในช่วงนี้ (รวม Flash Sale และที่นั่งใกล้เต็ม) จะถูกพักไว้ส่งตอน
            {{ form.quiet_end_hour }}:00 น. แทน — ถ้าถึงเวลานั้นรอบเต็มหรือเซลจบไปแล้วจะไม่ส่ง
            ส่วนข้อความที่ทีมงานกดส่งเองไปถึงทันทีเสมอ
          </span>
        </div>
      </section>

      <!-- ── ข่าวประจำวัน (push การตลาดอัตโนมัติ) ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">campaign</span>
          <div>
            <h2>ข่าวประจำวัน</h2>
            <p>push ที่ระบบเลือกให้ลูกค้าแต่ละคน วันละไม่เกิน 2 ช่วง (12:00 และ 19:30)</p>
          </div>
        </div>

        <label class="switch-row">
          <input type="checkbox" v-model="form.daily_picks_enabled" />
          <span class="switch"></span>
          <span>เปิดส่งข่าวประจำวัน</span>
        </label>
        <span class="help">
          เน้นให้รอบออกเดินทางได้และมีคนจอง — อันดับแรกคือรอบที่ขาดอีกไม่กี่คนก็การันตีออก
          ตามด้วยรอบใกล้เต็ม, Flash Sale, วันหยุดยาว, วันสำคัญ, ทริปที่ลูกค้ากดหัวใจ/กดแจ้งเตือนไว้
          และทริปแนะนำ (ติดดาวที่หน้าทริป) เรื่องที่ตรงแนวที่ลูกค้าเคยไปได้ก่อน — ไม่ส่งทริปที่จองไว้แล้ว
          ทริปเดิมไม่ซ้ำภายใน 7 วัน และช่วง 19:30 ส่งเฉพาะเรื่องที่มีข่าวจริง
          ลูกค้าปิดได้เองที่ "การแจ้งเตือน → โปรโมชัน" ในแอป
        </span>

        <div class="field">
          <label>push การตลาดต่อคนต่อวันไม่เกิน</label>
          <div class="input-row">
            <input v-model.number="form.marketing_daily_cap" type="number" min="1" max="10" />
            <span class="unit">ข้อความ</span>
            <button v-if="isChanged('marketing_daily_cap')" class="reset-link" @click="reset('marketing_daily_cap')">
              คืนค่าเดิม ({{ defaults.marketing_daily_cap }})
            </button>
          </div>
          <span class="help">
            นับรวมประกาศอัตโนมัติทุกแบบ (ทริปใหม่ รอบใหม่ ใกล้เต็ม Flash Sale แคมเปญ) กับข่าวประจำวัน
            — ไม่นับเรื่องการจอง การจ่ายเงิน วันเดินทาง และข้อความที่ทีมงานกดส่งเอง
          </span>
        </div>

        <div class="field">
          <button class="upload-btn" :class="{ 'is-busy': picksLoading }" :disabled="picksLoading" @click="loadPicks">
            <span class="material-symbols-rounded">visibility</span>
            {{ picksLoading ? 'กำลังโหลด…' : (picks ? 'โหลดใหม่' : 'ดูเรื่องที่จะส่งวันนี้') }}
          </button>

          <div v-if="picks" class="picks">
            <p class="picks-meta">
              ผู้รับที่เปิดรับข่าวโปรโมชัน {{ picks.audience.toLocaleString() }} คน
              · มีทริปที่ลูกค้ากดหัวใจและยังว่าง {{ picks.wishlist_trips }} ทริป
            </p>
            <p v-if="!picks.candidates.length" class="picks-empty">
              ตอนนี้ยังไม่มีเรื่องที่น่าส่ง (ยกเว้นทริปที่ลูกค้ากดหัวใจไว้รายคน)
            </p>
            <div v-for="c in picks.candidates.slice(0, 8)" :key="c.topic" class="pick">
              <div class="pick-tags">
                <span class="pick-kind">{{ c.kind_label }}</span>
                <span class="pick-slot">{{ c.evening ? '12:00 / 19:30' : 'เฉพาะ 12:00' }}</span>
              </div>
              <strong>{{ c.title }}</strong>
              <span>{{ c.body }}</span>
            </div>

            <template v-if="picks.recent.length">
              <h3 class="picks-sub">
                ส่งไปแล้ว 7 วันล่าสุด · มีคนจองตามมา {{ picks.bookings_total.toLocaleString() }} ใบ
              </h3>
              <div v-for="r in picks.recent" :key="r.id" class="pick sent">
                <div class="pick-tags">
                  <span class="pick-kind">{{ r.kind_label || 'ข่าวประจำวัน' }}</span>
                  <span class="pick-slot">{{ formatSent(r.sent_at) }} · ส่ง {{ r.recipients.toLocaleString() }} คน</span>
                  <span class="pick-result" :class="{ hit: r.bookings > 0 }">จองภายใน 3 วัน {{ r.bookings }} ใบ</span>
                </div>
                <strong>{{ r.title }}</strong>
                <span>{{ r.body }}</span>
              </div>
            </template>
          </div>
        </div>
      </section>

      <!-- ── SOS ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">sos</span>
          <div>
            <h2>สัญญาณ SOS</h2>
            <p>ช่องทางแจ้งเตือนตอนลูกค้ากดขอความช่วยเหลือ</p>
          </div>
        </div>

        <label class="switch-row">
          <input type="checkbox" v-model="form.sos_sms_enabled" />
          <span class="switch"></span>
          <span>ส่ง SMS หาสตาฟ คนขับ และทีมออฟฟิศ</span>
        </label>

        <span class="help">
          push กับอีเมลไปถึงเฉพาะเครื่องที่ต่อเน็ตอยู่ ซึ่งบนดอยคือเครื่องที่ไม่มี
          — SMS วิ่งบนช่องสัญญาณเสียงจึงไปถึงตรงที่แอปไปไม่ถึง
          มีค่าใช้จ่ายต่อข้อความ ปิดได้เมื่อเครดิตหมดโดยไม่กระทบ push/อีเมล
        </span>
      </section>

      <!-- ── ห้องแชททริป ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">forum</span>
          <div>
            <h2>ห้องแชททริป</h2>
            <p>คำตอบอัตโนมัติสำหรับคำถามที่ลูกค้าถามซ้ำทุกรอบ</p>
          </div>
        </div>

        <label class="switch-row">
          <input type="checkbox" v-model="form.chat_auto_answer_enabled" />
          <span class="switch"></span>
          <span>ตอบคำถามซ้ำ ๆ ในห้องให้อัตโนมัติ</span>
        </label>

        <span class="help">
          ลูกค้าถามเรื่องกำหนดการ จุดรับ ทะเบียนรถ หรือเบอร์ติดต่อ ระบบจะรอ 3 นาที
          ให้ทีมงานตอบก่อน ถ้ายังไม่มีใครตอบจึงโพสต์คำตอบให้ทั้งห้อง
          ตอบได้วันละครั้งต่อห้อง และจะเงียบไว้เมื่อยังไม่มีข้อมูลจริงจะตอบ
        </span>
      </section>

      <!-- ── รีวิวจากลูกค้า ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">reviews</span>
          <div>
            <h2>รีวิวจากลูกค้า</h2>
            <p>เลือกเองว่ารีวิวไหนจะขึ้นแสดงบนหน้าทริป</p>
          </div>
        </div>

        <label class="switch-row">
          <input type="checkbox" v-model="form.review_requires_approval" />
          <span class="switch"></span>
          <span>รีวิวต้องให้แอดมินอนุมัติก่อนแสดง</span>
        </label>

        <span class="help">
          เปิดไว้: ลูกค้าส่งรีวิวได้ตามปกติ (รวมรีวิวที่ส่งจากข้อความชวนรีวิวหลังจบทริป)
          แต่รีวิวจะยังไม่ขึ้นหน้าทริปและไม่นับในคะแนนเฉลี่ย จนกว่าแอดมินกดอนุมัติที่หน้า
          "รีวิวจากลูกค้า" — ลูกค้าได้ Coin และได้รับแจ้งเตือนตอนอนุมัติ
          ปิดไว้: รีวิวแสดงทันทีแบบเดิม (รีวิวที่ค้างรออยู่ยังอนุมัติ/ไม่อนุมัติได้ตามปกติ)
        </span>
      </section>

      <!-- ── บัญชีทริป ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">savings</span>
          <div>
            <h2>บัญชีทริป (โหมดเข้มงวด)</h2>
            <p>กติกาที่ทำให้ตัวเลขกำไรในหน้า "บัญชีทริป" เชื่อถือได้</p>
          </div>
        </div>

        <label class="switch-row">
          <input type="checkbox" v-model="form.finance_strict_mode" />
          <span class="switch"></span>
          <span>เปิดโหมดเข้มงวด</span>
        </label>
        <span class="help">
          ปิดสวิตช์นี้แล้วข้อบังคับทั้งหมดด้านล่างหยุดทำงาน เหลือเป็นสมุดจดแบบเดิม
          — การล็อกรอบที่ปิดงบแล้วยังทำงานเสมอไม่ว่าสวิตช์นี้จะเปิดหรือปิด
        </span>

        <div class="field" :class="{ disabled: !form.finance_strict_mode }">
          <label>รายจ่ายเกินกี่บาทต้องแนบสลิป</label>
          <div class="input-row">
            <input v-model.number="form.finance_slip_required_above" type="number" min="0" step="100" :disabled="!form.finance_strict_mode" />
            <span class="unit">บาท</span>
            <button v-if="isChanged('finance_slip_required_above')" class="reset-link" @click="reset('finance_slip_required_above')">
              คืนค่าเดิม ({{ defaults.finance_slip_required_above }})
            </button>
          </div>
          <span class="help">
            เกินยอดนี้แล้วไม่มีสลิป = บันทึกไม่ได้ และรายการเก่าที่ไม่มีสลิปจะกันไม่ให้ปิดงบรอบนั้น
            (0 = ไม่บังคับ) — บังคับเฉพาะฝั่งรายจ่าย เงินที่รับเข้ามาไม่ต้องมีใบเสร็จ
          </span>
        </div>

        <label class="switch-row">
          <input type="checkbox" v-model="form.finance_require_category" :disabled="!form.finance_strict_mode" />
          <span class="switch"></span>
          <span>ทุกรายการต้องระบุหมวด</span>
        </label>

        <label class="switch-row">
          <input type="checkbox" v-model="form.finance_close_requires_expense" :disabled="!form.finance_strict_mode" />
          <span class="switch"></span>
          <span>ปิดงบไม่ได้ถ้ายังไม่มีรายจ่ายสักรายการ</span>
        </label>
        <span class="help">รอบที่ออกทริปไปแล้วแต่ไม่มีใครคีย์ค่าใช้จ่าย จะโชว์กำไร 100% ซึ่งไม่จริง</span>

        <label class="switch-row">
          <input type="checkbox" v-model="form.finance_close_requires_settled" :disabled="!form.finance_strict_mode" />
          <span class="switch"></span>
          <span>ปิดงบไม่ได้ถ้ายังมีลูกค้าค้างชำระ</span>
        </label>

        <div class="field">
          <label>ทริปจบแล้วกี่วันต้องปิดงบให้เสร็จ</label>
          <div class="input-row">
            <input v-model.number="form.finance_close_grace_days" type="number" min="1" max="90" />
            <span class="unit">วัน</span>
            <button v-if="isChanged('finance_close_grace_days')" class="reset-link" @click="reset('finance_close_grace_days')">
              คืนค่าเดิม ({{ defaults.finance_close_grace_days }})
            </button>
          </div>
          <span class="help">
            เลยกำหนดแล้วรอบจะขึ้นเป็น "ค้างปิดงบ" บนเมนู ในคิวงาน และมีอีเมลเตือนทีมงานทุกเช้า 09:15
          </span>
        </div>

        <label class="switch-row">
          <input type="checkbox" v-model="form.finance_block_new_rounds" :disabled="!form.finance_strict_mode" />
          <span class="switch"></span>
          <span>ทริปที่ค้างปิดงบ เปิดรอบใหม่ไม่ได้</span>
        </label>
        <span class="help">
          ตัวบังคับที่แรงที่สุด — กันการปล่อยรอบเก่าค้างไว้แล้วเปิดรอบใหม่ไปเรื่อย ๆ
          ปิดไว้ตามค่าตั้งต้น เพราะมันไปหยุดฝั่งขาย รอบที่ค้างยังขึ้นเตือนบนเมนู
          ในคิวงาน และในอีเมลทุกเช้าอยู่ดี
        </span>
      </section>

      <!-- ── ข้อมูลติดต่อ ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">contact_support</span>
          <div>
            <h2>ข้อมูลติดต่อที่แสดงให้ลูกค้า</h2>
            <p>เว้นว่างไว้ = ใช้ค่าที่ตั้งไว้ตอนติดตั้งระบบ</p>
          </div>
        </div>

        <div class="field">
          <label>เบอร์โทรติดต่อ</label>
          <input v-model="form.support_phone" class="wide" placeholder="เช่น 062-612-6006" />
        </div>
        <div class="field">
          <label>LINE ID</label>
          <input v-model="form.support_line" class="wide" placeholder="เช่น @luilaykhao" />
        </div>
        <div class="field">
          <label>อีเมล</label>
          <input v-model="form.support_email" class="wide" type="email" placeholder="เช่น hello@luilaykhao.com" />
        </div>
        <div class="field">
          <label>เวลาทำการ (ข้อความที่ลูกค้าเห็น)</label>
          <input v-model="form.support_hours" class="wide" placeholder="เช่น ทุกวัน 09:00 - 20:00 น." />
          <span class="help">
            ข้อความนี้แสดงบนหน้าแรก หน้าติดต่อ หน้าชำระเงิน ท้ายเว็บ และหน้าเงื่อนไข — ที่เดียวเปลี่ยนหมดทุกหน้า
          </span>
        </div>
        <div class="field">
          <label>เวลาเปิด - ปิด (สำหรับ Google)</label>
          <div class="input-row">
            <input v-model="form.support_opens" type="time" />
            <input v-model="form.support_closes" type="time" />
          </div>
          <span class="help">Google อ่านข้อความไทยไม่ได้ จึงต้องบอกเป็นตัวเลขอีกชุด ควรตรงกับข้อความด้านบน</span>
        </div>
      </section>

      <!-- ── ผู้ประกอบการตามใบอนุญาต ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">domain</span>
          <div>
            <h2>ผู้ประกอบการตามใบอนุญาต</h2>
            <p>แสดงท้ายเว็บ หน้าเงื่อนไข และนโยบายความเป็นส่วนตัว — เว้นว่าง = ซ่อนบรรทัดนั้น</p>
          </div>
        </div>

        <div class="field">
          <label>ชื่อผู้ประกอบการ / นิติบุคคล</label>
          <input v-model="form.operator_name" class="wide" placeholder="ชื่อตามที่ระบุในใบอนุญาต" />
          <span class="help">
            ยังไม่ได้กรอก = เว็บจะแสดงแค่ชื่อทางการค้ากับเลขที่ใบอนุญาต การกรอกชื่อจริงช่วยให้ลูกค้าตรวจสอบเราได้
          </span>
        </div>
        <div class="field">
          <label>ที่อยู่</label>
          <input v-model="form.operator_address" class="wide" placeholder="ที่อยู่เต็มบรรทัดเดียว" />
        </div>
      </section>

      <!-- ── ใบอนุญาตนำเที่ยว ── -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">verified_user</span>
          <div>
            <h2>ใบอนุญาตนำเที่ยว</h2>
            <p>เลขที่และรูปใบจริงที่แสดงบนเว็บ ในแอป และใน structured data ของ Google</p>
          </div>
        </div>

        <div class="field">
          <label>เลขที่ใบอนุญาต</label>
          <div class="input-row">
            <input v-model="form.licence_no" placeholder="เช่น 11/13855" />
            <button v-if="isChanged('licence_no')" class="reset-link" @click="reset('licence_no')">
              คืนค่าเดิม ({{ defaults.licence_no }})
            </button>
          </div>
          <span class="help">
            เลขขึ้นต้นด้วย 11 = นำเที่ยวได้ทั้งในและต่างประเทศ · 12 = เฉพาะในประเทศ
          </span>
        </div>

        <div class="field">
          <label>รูปใบอนุญาต</label>

          <div class="licence-preview">
            <img v-if="licenceImageUrl" :src="licenceImageUrl" alt="ใบอนุญาตนำเที่ยว" />
            <div v-else class="licence-empty">
              <span class="material-symbols-rounded">image_not_supported</span>
              ยังไม่มีรูป
            </div>
          </div>

          <div class="licence-actions">
            <label class="upload-btn" :class="{ 'is-busy': uploading }">
              <span class="material-symbols-rounded">{{ uploading ? 'hourglass_top' : 'upload' }}</span>
              {{ uploading ? `กำลังอัปโหลด ${uploadPercent}%` : 'เลือกรูปใบอนุญาต' }}
              <input type="file" accept="image/jpeg,image/png,image/webp" :disabled="uploading" @change="onPickLicence" />
            </label>
            <button v-if="form.licence_image" class="reset-link" :disabled="uploading" @click="clearLicenceImage">
              กลับไปใช้รูปเดิม
            </button>
          </div>

          <span class="help">
            รูปที่ลูกค้ากดดูได้จากแถบ "ผู้ประกอบการนำเที่ยวจดทะเบียน" ในแอป —
            ถ่ายให้อ่านเลขที่และวันหมดอายุออก ไฟล์ JPG/PNG/WebP ไม่เกิน 8 MB
            <br />อัปโหลดแล้วต้องกด "บันทึกการตั้งค่า" ถึงจะมีผล
          </span>
        </div>
      </section>

      <!-- การ์ดวันเดินทาง -->
      <section class="setting-card">
        <div class="card-head">
          <span class="material-symbols-rounded">airport_shuttle</span>
          <div>
            <h2>การ์ดวันเดินทาง (หน้าจอล็อก)</h2>
            <p>รูปรถตู้ที่วางคู่รูปคนขับตอนรถกำลังมารับลูกค้า ใช้รูปเดียวกับรถตู้ทุกคัน</p>
          </div>
        </div>

        <div class="field">
          <label>รูปรถตู้พื้นใส</label>

          <div class="van-preview">
            <img v-if="form.van_card_image" :src="form.van_card_image" alt="รูปรถตู้บนการ์ด" />
            <div v-else class="licence-empty">
              <span class="material-symbols-rounded">directions_bus</span>
              ยังไม่มีรูป — การ์ดแสดงไอคอนรถแทน
            </div>
          </div>

          <div class="licence-actions">
            <label class="upload-btn" :class="{ 'is-busy': vanUploading }">
              <span class="material-symbols-rounded">{{ vanUploading ? 'hourglass_top' : 'upload' }}</span>
              {{ vanUploading ? `กำลังอัปโหลด ${vanUploadPercent}%` : 'เลือกรูปรถตู้' }}
              <input type="file" accept="image/png,image/webp" :disabled="vanUploading" @change="onPickVanImage" />
            </label>
            <button v-if="form.van_card_image" class="reset-link" :disabled="vanUploading" @click="form.van_card_image = ''">
              เอารูปออก
            </button>
          </div>

          <span class="help">
            PNG พื้นหลังโปร่งใส มุมเฉียงหน้ารถ กว้าง 800px ขึ้นไป — พื้นเข้มด้านบนคือสีของการ์ดจริง
            ถ้ายังเห็นกรอบขาวแปลว่ายังตัดพื้นหลังไม่หมด รูปคนขับมาจากทะเบียนคนขับของแต่ละคัน
            <br />อัปโหลดแล้วต้องกด "บันทึกการตั้งค่า" ถึงจะมีผล
          </span>
        </div>
      </section>
    </div>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { uploadMedia } from '../../lib/mediaUpload';
import './admin-shared.css';
import { apiErrorMessage } from '../../lib/apiError';

const toast = useToast();

const form = reactive({
  guarantee_min_seats: 8,
  low_seat_threshold: 3,
  underfilled_min_seats: 8,
  waitlist_offer_ttl_minutes: 15,
  rental_cutoff_days: 3,
  border_pass_lock_days: 3,
  staff_trusted_min_jobs: 3,
  staff_trusted_min_rating: 4.5,
  staff_drop_cutoff_days: 7,
  staff_strike_days: 90,
  staff_suspend_points: 3,
  staff_suspend_days: 30,
  staff_payout_mode: 'per_trip',
  staff_withholding_percent: 0,
  company_tax_id: '',
  creator_program_enabled: true,
  creator_bonus_moment: 20,
  creator_bonus_story: 80,
  creator_commission_percent: 2,
  creator_commission_cap: 200,
  creator_min_payout: 300,
  quiet_hours_enabled: true,
  quiet_start_hour: 21,
  quiet_end_hour: 8,
  daily_picks_enabled: true,
  marketing_daily_cap: 2,
  sos_sms_enabled: true,
  chat_auto_answer_enabled: true,
  review_requires_approval: false,
  finance_strict_mode: true,
  finance_slip_required_above: 1000,
  finance_require_category: true,
  finance_close_requires_expense: true,
  finance_close_requires_settled: true,
  finance_close_grace_days: 7,
  finance_block_new_rounds: false,
  support_phone: '',
  support_line: '',
  support_email: '',
  support_hours: '',
  support_opens: '',
  support_closes: '',
  operator_name: '',
  operator_address: '',
  licence_no: '',
  licence_image: '',
  van_card_image: '',
});

const defaults = ref({});
const loading = ref(false);
const saving = ref(false);

// URL ที่ลูกค้าเห็นอยู่จริง — ต่างจาก form.licence_image ตรงที่เผื่อกรณียังไม่เคย
// อัปโหลดแล้วระบบถอยไปใช้ไฟล์เดิม แอดมินจะได้เห็นรูปที่ใช้อยู่ ไม่ใช่กรอบว่าง
const licenceImageUrl = ref('');
const uploading = ref(false);
const uploadPercent = ref(0);

/** 8 MB — รูปใบอนุญาตคือภาพถ่ายเอกสารหน้าเดียว ใหญ่กว่านี้แปลว่าถ่ายเกินจำเป็น */
const MAX_LICENCE_BYTES = 8 * 1024 * 1024;

async function onPickLicence(event) {
  const file = event.target.files?.[0];
  // เคลียร์ input ทันทีเพื่อให้เลือกไฟล์เดิมซ้ำได้หลังอัปโหลดพลาด
  event.target.value = '';
  if (!file) return;

  if (file.size > MAX_LICENCE_BYTES) {
    toast.error('ไฟล์ใหญ่เกิน 8 MB กรุณาย่อรูปก่อนอัปโหลด');
    return;
  }

  uploading.value = true;
  uploadPercent.value = 0;
  try {
    const url = await uploadMedia(file, (loaded, total) => {
      uploadPercent.value = total ? Math.round((loaded / total) * 100) : 0;
    });
    form.licence_image = url;
    licenceImageUrl.value = url;
    toast.success('อัปโหลดรูปแล้ว — กด "บันทึกการตั้งค่า" เพื่อให้มีผล');
  } catch (e) {
    toast.error(apiErrorMessage(e, e.message || 'อัปโหลดไม่สำเร็จ'));
  } finally {
    uploading.value = false;
  }
}

/**
 * ล้างค่าที่เก็บไว้ ไม่ได้ลบไฟล์บน R2
 *
 * ตั้งใจ — ถ้าเผลอกดแล้วอยากได้รูปเดิมคืน ยังกู้จาก R2 ได้ และการลบไฟล์ที่หน้าอื่น
 * อาจอ้างอยู่คือความเสียหายที่ย้อนไม่ได้
 */
function clearLicenceImage() {
  form.licence_image = '';
  licenceImageUrl.value = '';
  toast.info('จะกลับไปใช้รูปเดิมเมื่อกดบันทึก');
}

const vanUploading = ref(false);
const vanUploadPercent = ref(0);

async function onPickVanImage(event) {
  const file = event.target.files?.[0];
  event.target.value = '';
  if (!file) return;

  if (file.size > MAX_LICENCE_BYTES) {
    toast.error('ไฟล์ใหญ่เกิน 8 MB กรุณาย่อรูปก่อนอัปโหลด');
    return;
  }

  vanUploading.value = true;
  vanUploadPercent.value = 0;
  try {
    form.van_card_image = await uploadMedia(file, (loaded, total) => {
      vanUploadPercent.value = total ? Math.round((loaded / total) * 100) : 0;
    });
    toast.success('อัปโหลดรูปแล้ว — กด "บันทึกการตั้งค่า" เพื่อให้มีผล');
  } catch (e) {
    toast.error(apiErrorMessage(e, e.message || 'อัปโหลดไม่สำเร็จ'));
  } finally {
    vanUploading.value = false;
  }
}

// ข่าวประจำวัน — ตัวอย่างเรื่องที่ระบบจะเลือก + ที่ส่งไปแล้ว
const picks = ref(null);
const picksLoading = ref(false);

async function loadPicks() {
  picksLoading.value = true;
  try {
    const res = await api.get('/admin/settings/daily-picks');
    picks.value = res.data.data;
  } catch {
    toast.error('โหลดตัวอย่างข่าวประจำวันไม่สำเร็จ');
  } finally {
    picksLoading.value = false;
  }
}

function formatSent(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleString('th-TH', {
    timeZone: 'Asia/Bangkok', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
  });
}

function isChanged(key) {
  return form[key] !== defaults.value[key];
}

function reset(key) {
  form[key] = defaults.value[key];
}

async function load() {
  loading.value = true;
  try {
    const res = await api.get('/admin/settings/site');
    defaults.value = res.data.data.defaults || {};
    Object.assign(form, res.data.data.settings || {});
    licenceImageUrl.value = res.data.data.licence_image_url || '';
    // ช่องข้อความว่างมาเป็น null จาก API — แปลงเป็นสตริงว่างให้ input ผูกค่าได้
    ['support_phone', 'support_line', 'support_email', 'support_hours', 'support_opens',
      'support_closes', 'operator_name', 'operator_address', 'licence_image', 'van_card_image', 'company_tax_id'].forEach((k) => {
      form[k] = form[k] ?? '';
    });
  } catch {
    toast.error('โหลดการตั้งค่าไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

async function save() {
  saving.value = true;
  try {
    const res = await api.put('/admin/settings/site', {
      ...form,
      support_phone: form.support_phone?.trim() || null,
      support_line: form.support_line?.trim() || null,
      support_email: form.support_email?.trim() || null,
      support_hours: form.support_hours?.trim() || null,
      support_opens: form.support_opens?.trim() || null,
      support_closes: form.support_closes?.trim() || null,
      operator_name: form.operator_name?.trim() || null,
      operator_address: form.operator_address?.trim() || null,
      licence_no: form.licence_no?.trim(),
      licence_image: form.licence_image?.trim() || null,
      van_card_image: form.van_card_image?.trim() || null,
      company_tax_id: String(form.company_tax_id || '').replace(/\D/g, '') || null,
    });
    // เซิร์ฟเวอร์คืน URL ที่ใช้จริงหลังบันทึก — รวมกรณีถอยไปใช้รูปเดิม
    licenceImageUrl.value = res.data.data?.licence_image_url || '';
    toast.success('บันทึกการตั้งค่าแล้ว — มีผลทันที');
  } catch (e) {
    const errors = e.response?.data?.errors;
    toast.error(
      errors ? Object.values(errors).flat()[0] : (apiErrorMessage(e, 'บันทึกไม่สำเร็จ')),
    );
  } finally {
    saving.value = false;
  }
}

onMounted(load);
</script>

<style scoped>
.settings-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(330px, 100%), 1fr)); gap: 18px; align-items: start; }

.setting-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 22px 24px; }

.licence-preview {
  margin: 4px 0 12px;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  background: #f9fafb;
  overflow: hidden;
}
.licence-preview img { display: block; width: 100%; max-height: 320px; object-fit: contain; }
.licence-empty {
  display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px;
  height: 160px; color: #9ca3af; font-size: 13px; font-weight: 600;
}
.licence-empty .material-symbols-rounded { font-size: 32px; }

/* พื้นสีเดียวกับการ์ดบนหน้าจอล็อก — เห็นทันทีว่าตัดพื้นหลังออกหมดหรือยัง */
.van-preview {
  margin: 4px 0 12px;
  border-radius: 12px;
  background: #0b1220;
  overflow: hidden;
}
.van-preview img { display: block; width: 100%; max-height: 200px; object-fit: contain; padding: 16px; box-sizing: border-box; }
.van-preview .licence-empty { color: #94a3b8; }

.licence-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; }

.upload-btn {
  display: inline-flex; align-items: center; gap: 8px;
  padding: 9px 16px; border-radius: 10px; cursor: pointer;
  border: 1px solid #d1d5db; background: #fff;
  font-size: 13px; font-weight: 700; color: #374151;
  transition: background .15s, border-color .15s;
}
.upload-btn:hover { background: #f9fafb; border-color: #9ca3af; }
.upload-btn.is-busy { cursor: progress; opacity: .7; }
.upload-btn input[type="file"] { display: none; }
.card-head { display: flex; gap: 13px; padding-bottom: 16px; border-bottom: 1px solid #f3f4f6; }
.card-head .material-symbols-rounded { font-size: 26px !important; color: var(--color-accent); }
.card-head h2 { margin: 0; font-size: 15.5px; font-weight: 700; color: #111827; }
.card-head p { margin: 2px 0 0; font-size: 12.5px; color: #6b7280; }

.field { margin-top: 18px; }
.field.disabled { opacity: 0.5; }
.field label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 7px; }

.input-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.input-row input {
  width: 88px; padding: 9px 13px; border: 1px solid #d1d5db; border-radius: 8px;
  font-size: 14px; font-weight: 600; color: #1f2937; text-align: center; font-family: inherit;
}
.field input.wide {
  width: 100%; padding: 9px 13px; border: 1px solid #d1d5db; border-radius: 8px;
  font-size: 14px; color: #1f2937; font-family: inherit;
}
.input-row input:focus, .field input.wide:focus { outline: none; border-color: var(--color-accent); }
.unit { font-size: 13px; color: #6b7280; }
.reset-link {
  background: none; border: none; cursor: pointer; margin-left: auto;
  font-size: 12px; color: #2563eb; text-decoration: underline;
}
.choice-row { display: flex; gap: 10px; flex-wrap: wrap; }
.choice {
  flex: 1 1 220px; display: flex; flex-direction: column; gap: 2px; cursor: pointer;
  padding: 11px 14px; border: 1px solid #d1d5db; border-radius: 10px; background: #fff;
}
.field .choice { margin: 0; font-weight: 400; }
.choice input { display: none; }
.choice strong { font-size: 13.5px; color: #111827; }
.choice small { font-size: 12px; color: #6b7280; }
.choice.on { border-color: var(--color-accent); box-shadow: inset 0 0 0 1px var(--color-accent); }
.picks { margin-top: 14px; display: flex; flex-direction: column; gap: 8px; }
.picks-meta { margin: 0; font-size: 12.5px; color: #6b7280; }
.picks-empty { margin: 0; font-size: 13px; color: #9ca3af; }
.picks-sub { margin: 10px 0 0; font-size: 13px; font-weight: 700; color: #374151; }
.pick { display: flex; flex-direction: column; gap: 3px; padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 10px; font-size: 13px; color: #4b5563; }
.pick strong { color: #111827; font-size: 13.5px; }
.pick.sent { background: #f9fafb; }
.pick-tags { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
.pick-kind { font-size: 11.5px; font-weight: 700; color: var(--color-accent); }
.pick-slot { font-size: 11.5px; color: #9ca3af; }
.pick-result { font-size: 11.5px; color: #9ca3af; }
.pick-result.hit { color: #15803d; font-weight: 700; }
.help { display: block; margin-top: 7px; font-size: 12px; color: #9ca3af; line-height: 1.6; }

.switch-row { display: flex; align-items: center; gap: 10px; margin-top: 18px; cursor: pointer; font-size: 13.5px; color: #374151; }
.switch-row input { display: none; }
.switch {
  width: 40px; height: 22px; border-radius: 999px; background: #d1d5db;
  position: relative; transition: background 0.2s; flex-shrink: 0;
}
.switch::after {
  content: ''; position: absolute; top: 3px; left: 3px;
  width: 16px; height: 16px; border-radius: 50%; background: #fff; transition: transform 0.2s;
}
.switch-row input:checked + .switch { background: var(--color-accent); }
.switch-row input:checked + .switch::after { transform: translateX(18px); }
</style>
