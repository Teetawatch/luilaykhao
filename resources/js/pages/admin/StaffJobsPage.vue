<template>
  <div class="sj-page">
    <div class="sj-head">
      <div>
        <h2><i class="fas fa-clipboard-list"></i> กระดานงานสตาฟ</h2>
        <p class="sub">เปิดรับคนต่อรอบต่อตำแหน่ง → สตาฟที่ตำแหน่งและภาคตรงได้แจ้งเตือน กดขอรับงาน → ยืนยันแล้วเข้าทีมของรอบทันที (แจ้งสตาฟพร้อมค่าตอบแทน แจ้งลูกค้า และแนะนำตัวในแชท)</p>
      </div>
      <button class="primary-btn" @click="openCreate()"><i class="fas fa-plus"></i> เปิดรับสตาฟ</button>
    </div>

    <div class="views">
      <button class="view" :class="{ active: view === 'jobs' }" @click="setView('jobs')"><i class="fas fa-clipboard-list"></i> งานที่เปิดรับ</button>
      <button class="view" :class="{ active: view === 'drops' }" @click="setView('drops')">
        <i class="fas fa-person-walking-arrow-right"></i> แจ้งไปไม่ได้
        <span v-if="dropRequests.length" class="count alert">{{ dropRequests.length }}</span>
      </button>
      <button class="view" :class="{ active: view === 'team' }" @click="setView('team')"><i class="fas fa-users"></i> ทีมสตาฟ</button>
    </div>

    <!-- ── คำขอ "ไปไม่ได้" หลังเส้นตายถอนตัว ── -->
    <template v-if="view === 'drops'">
      <p class="hint">สตาฟถอนตัวเองได้ถึงก่อนเส้นตาย (ตั้งที่หน้าตั้งค่า) หลังจากนั้นต้องแจ้งเหตุผลมาที่นี่ — เอาออกแล้วตำแหน่งบนกระดานเปิดรับใหม่และแจ้งสตาฟคนอื่นเอง</p>
      <div v-if="!dropRequests.length" class="empty-hint">ไม่มีคำขอที่รออยู่</div>
      <div v-for="d in dropRequests" :key="d.id" class="req drop-card">
        <div class="req-head">
          <img v-if="d.user?.avatar_url" :src="d.user.avatar_url" alt="" class="avatar" />
          <div v-else class="avatar ph"><i class="fas fa-user"></i></div>
          <div class="req-who">
            <b>{{ d.user?.name }}<template v-if="d.user?.nickname"> ({{ d.user.nickname }})</template></b>
            <span>{{ d.schedule?.trip_title }} · {{ d.schedule?.date_label }}</span>
            <span><a v-if="d.user?.phone" :href="`tel:${d.user.phone}`">{{ d.user.phone }}</a> · แจ้งเมื่อ {{ formatDateTime(d.requested_at) }}<template v-if="d.user?.active_points"> · ใบเตือนเดิม {{ d.user.active_points }} แต้ม</template></span>
          </div>
        </div>
        <p class="message">{{ d.reason }}</p>
        <div class="actions">
          <button class="ghost-btn sm" :disabled="busy" @click="releaseDrop(d, false)"><i class="fas fa-user-minus"></i> เอาออก (ไม่มีใบเตือน)</button>
          <button class="ghost-btn sm danger" :disabled="busy" @click="releaseDrop(d, true)"><i class="fas fa-triangle-exclamation"></i> เอาออก + ใบเตือน 1 แต้ม</button>
          <button class="ghost-btn sm" :disabled="busy" @click="keepDrop(d)"><i class="fas fa-handshake"></i> ขอให้ไปตามเดิม</button>
        </div>
      </div>
    </template>

    <!-- ── ทีมสตาฟ: ขาประจำ / ใบเตือน ── -->
    <template v-else-if="view === 'team'">
      <input v-model="teamQuery" class="input search" placeholder="ค้นหาชื่อ / ชื่อเล่น / เบอร์" @input="onTeamSearch" />
      <div v-if="teamLoading" class="empty-hint">กำลังโหลด...</div>
      <div v-else-if="!team.length" class="empty-hint">ยังไม่มีบัญชีสตาฟ</div>
      <div v-else class="list">
        <button v-for="m in team" :key="m.id" class="row" :class="{ selected: member?.id === m.id }" @click="openMember(m.id)">
          <div class="row-main">
            <span class="name">{{ m.name }}<template v-if="m.nickname"> ({{ m.nickname }})</template></span>
            <span v-if="m.suspended" class="badge declined">งดรับงาน</span>
            <span v-else-if="m.trusted" class="badge filled">ขาประจำ</span>
            <span v-if="m.active_points" class="badge pending">ใบเตือน {{ m.active_points }} แต้ม</span>
            <span v-if="m.source !== 'auto'" class="badge">{{ m.source === 'granted' ? 'แอดมินให้' : 'แอดมินถอน' }}</span>
          </div>
          <div class="row-sub">{{ m.freelance ? 'ฟรีแลนซ์' : 'สตาฟประจำ' }}<template v-if="m.paid_outside"> · จ่ายนอกระบบ</template> · ทำงานจบ {{ m.completed_jobs }} รอบ<template v-if="m.rating_avg"> · ★ {{ m.rating_avg }} ({{ m.rating_count }})</template></div>
          <div class="row-amount"><span>{{ m.phone }}</span></div>
        </button>
      </div>
    </template>

    <template v-else>
    <div class="tabs">
      <button v-for="t in tabs" :key="t.key" class="tab" :class="{ active: status === t.key }" @click="setStatus(t.key)">{{ t.label }}</button>
      <label class="past-toggle"><input v-model="past" type="checkbox" @change="load" /> รอบที่ออกเดินทางแล้ว</label>
    </div>

    <div v-if="loading" class="empty-hint">กำลังโหลด...</div>
    <div v-else-if="!items.length" class="empty-hint">ยังไม่มีงานที่เปิดรับ — กด "เปิดรับสตาฟ" เพื่อเลือกรอบ</div>

    <div v-else class="list">
      <button v-for="o in items" :key="o.id" class="row" :class="{ selected: detail?.id === o.id }" @click="open(o.id)">
        <div class="row-main">
          <span class="name">{{ o.trip?.title }}</span>
          <span class="badge" :class="o.status">{{ statusLabel(o.status) }}</span>
          <span v-if="o.pending_count" class="badge alert">รอยืนยัน {{ o.pending_count }}</span>
          <span v-if="o.instant_claim" class="badge">ขาประจำกดรับได้</span>
        </div>
        <div class="row-title">{{ o.position_label }} · ได้แล้ว {{ o.confirmed_count }}/{{ o.slots }} คน</div>
        <div class="row-sub">{{ o.schedule?.date_label }}<template v-if="o.trip?.location"> · {{ o.trip.location }}</template></div>
        <div class="row-amount">
          <b>{{ money(o.pay_total) }}</b>
          <span>{{ payLabel(o) }}</span>
        </div>
      </button>
    </div>
    </template>

    <!-- เปิดรับใหม่ -->
    <div v-if="creating" class="overlay" @click.self="creating = false">
      <div class="drawer">
        <div class="drawer-head">
          <h3>เปิดรับสตาฟ</h3>
          <button class="ghost-btn sm" @click="creating = false"><i class="fas fa-times"></i></button>
        </div>

        <section>
          <h4>รอบเดินทาง</h4>
          <input v-model="scheduleQuery" class="input" placeholder="ค้นหาชื่อทริป" @input="onScheduleSearch" />
          <div class="pick-list">
            <button
              v-for="s in schedules"
              :key="s.id"
              type="button"
              class="pick"
              :class="{ selected: form.schedule_id === s.id }"
              @click="form.schedule_id = s.id"
            >
              <b>{{ s.trip_title }}</b>
              <span>{{ s.date_label }} · {{ s.days }} วัน · สตาฟ {{ s.staff_count }} คน<template v-if="s.open_jobs"> · เปิดรับอยู่ {{ s.open_jobs }} ตำแหน่ง</template></span>
            </button>
            <div v-if="!schedules.length" class="hint">ไม่พบรอบที่ยังไม่ออกเดินทาง</div>
          </div>
        </section>

        <section>
          <h4>ตำแหน่งและค่าตอบแทน</h4>
          <div class="field-row">
            <div class="field">
              <label>ตำแหน่ง</label>
              <select v-model="form.position" class="input">
                <option v-for="p in options.positions" :key="p.key" :value="p.key">{{ p.label }}</option>
              </select>
            </div>
            <div class="field small">
              <label>จำนวนคน</label>
              <input v-model.number="form.slots" type="number" min="1" max="20" class="input" />
            </div>
          </div>
          <div class="field-row">
            <div class="field">
              <label>คิดค่าตอบแทน</label>
              <select v-model="form.pay_type" class="input">
                <option v-for="p in options.pay_types" :key="p.key" :value="p.key">{{ p.label }}</option>
              </select>
            </div>
            <div class="field small">
              <label>{{ form.pay_type === 'per_day' ? 'บาท / วัน' : 'บาท / รอบ' }}</label>
              <input v-model.number="form.pay_amount" type="number" min="0" class="input" placeholder="เช่น 1200" />
            </div>
          </div>
          <p v-if="previewTotal !== null" class="hint">สตาฟเห็นค่าตอบแทน <b>{{ money(previewTotal) }}</b> ต่อคน<template v-if="form.pay_type === 'per_day'"> ({{ selectedSchedule?.days }} วัน)</template></p>
        </section>

        <section>
          <h4>ทักษะที่ต้องมี <small>(ไม่บังคับ — ใช้ช่วยคัดคน ไม่ได้กันคนขอ)</small></h4>
          <div class="chips">
            <label v-for="s in options.skills" :key="s.key" class="chip" :class="{ on: form.required_skills.includes(s.key) }">
              <input v-model="form.required_skills" type="checkbox" :value="s.key" /> {{ s.label }}
            </label>
          </div>
        </section>

        <section>
          <label class="check-row">
            <input v-model="form.instant_claim" type="checkbox" />
            <span><b>ขาประจำกดรับได้ทันที</b> — ปิดถ้าอยากเลือกคนเอง (เช่น หัวหน้าทริปเส้นทางยาก) คนอื่นยังขอรับและรอยืนยันตามปกติ</span>
          </label>
        </section>

        <section>
          <div class="field">
            <label>ปิดรับเมื่อ (ไม่บังคับ — ว่าง = รับจนเต็มหรือจนรถออก)</label>
            <input v-model="form.closes_at" type="datetime-local" class="input" />
          </div>
          <div class="field">
            <label>รายละเอียดงาน (สตาฟเห็น)</label>
            <textarea v-model="form.note" class="input" rows="3" placeholder="เช่น ต้องเดินขึ้นดอยได้ นัดรวมตัวที่ออฟฟิศ 04:30"></textarea>
          </div>
        </section>

        <div class="actions">
          <button class="primary-btn" :disabled="busy || !form.schedule_id || form.pay_amount === '' || form.pay_amount === null" @click="create">
            <i class="fas fa-bullhorn"></i> เปิดรับและแจ้งสตาฟ
          </button>
        </div>
      </div>
    </div>

    <!-- รายละเอียดงาน -->
    <div v-if="detail" class="overlay" @click.self="detail = null">
      <div class="drawer">
        <div class="drawer-head">
          <div>
            <h3>{{ detail.position_label }} · {{ detail.trip?.title }}</h3>
            <span class="badge" :class="detail.status">{{ statusLabel(detail.status) }}</span>
          </div>
          <button class="ghost-btn sm" @click="detail = null"><i class="fas fa-times"></i></button>
        </div>

        <section>
          <div class="kv">
            <div><span>รอบ</span><b>{{ detail.schedule?.date_label }}</b></div>
            <div><span>ได้คนแล้ว</span><b>{{ detail.confirmed_count }} / {{ detail.slots }} คน</b></div>
            <div><span>ค่าตอบแทนต่อคน</span><b>{{ money(detail.pay_total) }} <small>({{ payLabel(detail) }})</small></b></div>
            <div><span>ปิดรับ</span><b>{{ detail.closes_at ? formatDateTime(detail.closes_at) : 'จนเต็มหรือจนรถออก' }}</b></div>
            <div v-if="detail.required_skills?.length"><span>ทักษะที่ต้องมี</span><b>{{ detail.required_skills.map((s) => s.label).join(', ') }}</b></div>
            <div><span>เปิดโดย</span><b>{{ detail.created_by || '-' }}</b></div>
            <div><span>วิธีรับคน</span><b>{{ detail.instant_claim ? 'ขาประจำกดรับได้ทันที' : 'ทีมงานยืนยันทุกคน' }}</b></div>
          </div>
          <p v-if="detail.note" class="message">{{ detail.note }}</p>
        </section>

        <section>
          <h4>แก้ไข</h4>
          <div class="field-row">
            <div class="field small">
              <label>จำนวนคน</label>
              <input v-model.number="edit.slots" type="number" min="1" max="20" class="input" />
            </div>
            <div class="field small">
              <label>{{ detail.pay_type === 'per_day' ? 'บาท / วัน' : 'บาท / รอบ' }}</label>
              <input v-model.number="edit.pay_amount" type="number" min="0" class="input" />
            </div>
          </div>
          <label class="check-row">
            <input v-model="edit.instant_claim" type="checkbox" />
            <span>ขาประจำกดรับได้ทันที</span>
          </label>
          <p class="hint">คนที่ยืนยันไปแล้วได้ค่าตอบแทนตามยอดตอนยืนยัน</p>
          <div class="actions">
            <button class="ghost-btn sm" :disabled="busy" @click="saveEdit">บันทึก</button>
            <button v-if="detail.status !== 'closed'" class="ghost-btn sm danger" :disabled="busy" @click="closeOpening"><i class="fas fa-lock"></i> ปิดรับ</button>
            <button v-else class="ghost-btn sm" :disabled="busy" @click="act(() => api.post(`/admin/staff-jobs/${detail.id}/reopen`))"><i class="fas fa-lock-open"></i> เปิดรับอีกครั้ง</button>
            <router-link to="/admin/staff-assignments" class="ghost-btn sm"><i class="fas fa-user-check"></i> หน้าสตาฟประจำรอบ</router-link>
          </div>
        </section>

        <section>
          <h4>คนที่ขอรับงาน ({{ detail.requests?.length || 0 }})</h4>
          <div v-if="!detail.requests?.length" class="hint">ยังไม่มีใครขอรับงานนี้</div>
          <div v-for="r in detail.requests" :key="r.id" class="req" :class="r.status">
            <div class="req-head">
              <img v-if="r.user?.avatar_url" :src="r.user.avatar_url" alt="" class="avatar" />
              <div v-else class="avatar ph"><i class="fas fa-user"></i></div>
              <div class="req-who">
                <b>{{ r.user?.name }}<template v-if="r.user?.nickname"> ({{ r.user.nickname }})</template></b>
                <span><a v-if="r.user?.phone" :href="`tel:${r.user.phone}`">{{ r.user.phone }}</a> · ทำงานกับเรามาแล้ว {{ r.user?.trips_worked ?? 0 }} รอบ<template v-if="r.rating?.avg"> · <i class="fas fa-star star"></i> {{ r.rating.avg }} ({{ r.rating.count }})</template></span>
              </div>
              <span class="badge" :class="r.status">{{ requestLabel(r.status) }}</span>
            </div>
            <div class="req-tags">
              <span v-if="r.trust?.suspended" class="tag bad">งดรับงาน</span>
              <span v-else-if="r.trust?.trusted" class="tag ok"><i class="fas fa-star"></i> ขาประจำ</span>
              <span v-if="r.trust?.active_points" class="tag warn">ใบเตือน {{ r.trust.active_points }} แต้ม</span>
              <span v-if="r.application" class="tag">ฟรีแลนซ์ · {{ r.application.positions }} · ประสบการณ์ {{ r.application.experience_years }} ปี</span>
              <span v-else class="tag">สตาฟประจำ</span>
              <span v-if="r.application?.skills" class="tag">{{ r.application.skills }}</span>
              <span v-if="r.skills_match === true" class="tag ok"><i class="fas fa-check"></i> ทักษะครบ</span>
              <span v-else-if="r.skills_match === false" class="tag warn">ทักษะไม่ครบตามที่ต้องการ</span>
              <span v-if="r.conflict" class="tag bad"><i class="fas fa-triangle-exclamation"></i> ติดงาน {{ r.conflict }}</span>
            </div>
            <p v-if="r.note" class="message">{{ r.note }}</p>
            <p v-if="r.decline_reason" class="hint">เหตุผล: {{ r.decline_reason }}</p>
            <p v-if="r.status === 'confirmed' && r.pay_total !== null" class="hint">ค่าตอบแทนที่บันทึกไว้ {{ money(r.pay_total) }}</p>
            <div v-if="r.status === 'pending'" class="actions">
              <button class="primary-btn sm" :disabled="busy || !!r.conflict" @click="confirmRequest(r)"><i class="fas fa-check"></i> ยืนยันให้งานนี้</button>
              <button class="ghost-btn sm danger" :disabled="busy" @click="declineRequest(r)"><i class="fas fa-xmark"></i> ไม่รับ</button>
            </div>
          </div>
        </section>
      </div>
    </div>
    <!-- สตาฟรายคน: ขาประจำ / ใบเตือน / บันทึกไม่มา -->
    <div v-if="member" class="overlay" @click.self="member = null">
      <div class="drawer">
        <div class="drawer-head">
          <div>
            <h3>{{ member.name }}<template v-if="member.nickname"> ({{ member.nickname }})</template></h3>
            <span v-if="member.suspended" class="badge declined">งดรับงานถึง {{ formatDateTime(member.suspended_until) }}</span>
            <span v-else-if="member.trusted" class="badge filled">ขาประจำ</span>
            <span v-else class="badge">ยังไม่เป็นขาประจำ</span>
          </div>
          <button class="ghost-btn sm" @click="member = null"><i class="fas fa-times"></i></button>
        </div>

        <section>
          <div class="kv">
            <div><span>ทำงานจบแล้ว</span><b>{{ member.completed_jobs }} รอบ <small>(เกณฑ์ {{ member.min_jobs }})</small></b></div>
            <div><span>รีวิวเฉลี่ย</span><b>{{ member.rating_avg ?? '-' }} <small>({{ member.rating_count }} รีวิว · เกณฑ์ {{ member.min_rating }} เมื่อมี {{ member.min_reviews }} รีวิวขึ้นไป)</small></b></div>
            <div><span>ใบเตือนที่ยังมีผล</span><b>{{ member.active_points }} แต้ม</b></div>
            <div><span>เบอร์โทร</span><b><a v-if="member.phone" :href="`tel:${member.phone}`">{{ member.phone }}</a><template v-else>-</template></b></div>
          </div>
        </section>

        <section>
          <h4>สถานะขาประจำ</h4>
          <div class="seg">
            <button :class="{ on: member.source === 'auto' }" :disabled="busy" @click="setTrust('auto')">ให้ระบบคำนวณ</button>
            <button :class="{ on: member.source === 'granted' }" :disabled="busy" @click="setTrust('grant')">ให้เป็นขาประจำ</button>
            <button :class="{ on: member.source === 'revoked' }" :disabled="busy" @click="setTrust('revoke')">ไม่ให้เป็นขาประจำ</button>
          </div>
          <p class="hint">ใบเตือนที่ยังมีผลทำให้ไม่เป็นขาประจำเสมอ แม้แอดมินให้ไว้ — ยกเลิกใบเตือนได้ถ้าไม่ยุติธรรม</p>
        </section>

        <section>
          <h4>ค่าตอบแทน</h4>
          <div class="seg">
            <button :class="{ on: !member.paid_outside }" :disabled="busy" @click="setPaidOutside(false)">คิดรายได้รายทริป</button>
            <button :class="{ on: member.paid_outside }" :disabled="busy" @click="setPaidOutside(true)">จ่ายนอกระบบ (พนักงานประจำ)</button>
          </div>
          <p class="hint">
            <template v-if="member.day_rate">ค่าแรงต่อวัน {{ member.day_rate.toLocaleString() }} บาท (ใช้กับงานที่ใส่ชื่อเอง · งานจากกระดานใช้ยอดที่ตกลงตอนได้งาน) · </template>
            จ่ายนอกระบบ = ทริปจบแล้วไม่สร้างรายได้ให้คนนี้ และตัดรายการที่ยังไม่ได้จ่าย
          </p>
        </section>

        <section>
          <h4>ใบเตือน</h4>
          <div v-if="!member.strikes?.length" class="hint">ยังไม่เคยได้ใบเตือน</div>
          <div v-for="st in member.strikes" :key="st.id" class="strike" :class="{ inactive: !st.active }">
            <div>
              <b>{{ st.label }} · {{ st.points }} แต้ม</b>
              <span>{{ st.schedule ? `${st.schedule.trip_title} ${st.schedule.date_label}` : '' }}</span>
              <span>{{ st.revoked ? 'ยกเลิกแล้ว' : st.active ? `มีผลถึง ${formatDateTime(st.expires_at)}` : 'หมดอายุแล้ว' }}<template v-if="st.note"> — {{ st.note }}</template></span>
            </div>
            <button v-if="st.active" class="ghost-btn sm" :disabled="busy" @click="revokeStrike(st)">ยกเลิกใบนี้</button>
          </div>
        </section>

        <section>
          <h4>บันทึก "ไม่มาทำงานโดยไม่แจ้ง" (2 แต้ม)</h4>
          <div v-if="!member.recent_rounds?.length" class="hint">ไม่มีรอบที่ออกเดินทางใน 60 วันที่ผ่านมา</div>
          <template v-else>
            <select v-model="noShow.schedule_id" class="input">
              <option :value="null">เลือกรอบ</option>
              <option v-for="r in member.recent_rounds" :key="r.id" :value="r.id">{{ r.trip_title }} · {{ r.date_label }}</option>
            </select>
            <input v-model="noShow.note" class="input" placeholder="บันทึก (ไม่บังคับ) เช่น โทรไม่ติดตั้งแต่ตี 4" />
            <div class="actions">
              <button class="ghost-btn sm danger" :disabled="busy || !noShow.schedule_id" @click="markNoShow">บันทึกไม่มา</button>
            </div>
          </template>
        </section>

        <section v-if="member.upcoming_rounds?.length">
          <h4>งานที่จะถึง</h4>
          <div v-for="r in member.upcoming_rounds" :key="r.id" class="hint">{{ r.trip_title }} · {{ r.date_label }}</div>
        </section>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';

const toast = useToast();
const swal = useSwal();

const tabs = [
  { key: 'open', label: 'เปิดรับอยู่' },
  { key: 'filled', label: 'ได้คนครบแล้ว' },
  { key: 'closed', label: 'ปิดรับ' },
  { key: 'all', label: 'ทั้งหมด' },
];

const items = ref([]);
const options = ref({ positions: [], skills: [], pay_types: [] });
const loading = ref(false);
const busy = ref(false);
const status = ref('all');
const past = ref(false);
const detail = ref(null);
const edit = reactive({ slots: 1, pay_amount: 0, instant_claim: true });

// มุมมอง: งาน / คำขอไปไม่ได้ / ทีมสตาฟ
const view = ref('jobs');
const dropRequests = ref([]);
const team = ref([]);
const teamLoading = ref(false);
const teamQuery = ref('');
let teamTimer = null;
const member = ref(null);
const noShow = reactive({ schedule_id: null, note: '' });

const creating = ref(false);
const schedules = ref([]);
const scheduleQuery = ref('');
let scheduleTimer = null;
const blankForm = () => ({
  schedule_id: null,
  position: 'leader',
  slots: 1,
  pay_type: 'per_day',
  pay_amount: '',
  required_skills: [],
  closes_at: '',
  note: '',
  instant_claim: true,
});
const form = reactive(blankForm());

const selectedSchedule = computed(() => schedules.value.find((s) => s.id === form.schedule_id) || null);
const previewTotal = computed(() => {
  if (form.pay_amount === '' || form.pay_amount === null) return null;
  const amount = Number(form.pay_amount) || 0;
  return form.pay_type === 'per_day' ? amount * (selectedSchedule.value?.days || 1) : amount;
});

function statusLabel(s) {
  return { open: 'เปิดรับ', filled: 'ได้คนครบ', closed: 'ปิดรับ' }[s] || s;
}

function requestLabel(s) {
  return { pending: 'รอยืนยัน', confirmed: 'ได้งานแล้ว', declined: 'ไม่ได้รับเลือก', withdrawn: 'ถอนเอง' }[s] || s;
}

function money(n) {
  return `${Number(n || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 })} บาท`;
}

function payLabel(o) {
  return o.pay_type === 'per_day' ? `${Number(o.pay_amount).toLocaleString('th-TH')} × ${o.days} วัน` : 'เหมาทั้งรอบ';
}

function formatDateTime(d) {
  if (!d) return '';
  const date = new Date(d);
  if (Number.isNaN(date.getTime())) return d;
  return date.toLocaleString('th-TH', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

async function load() {
  loading.value = true;
  try {
    const res = await api.get('/admin/staff-jobs', { params: { status: status.value, past: past.value ? 1 : 0 } });
    items.value = res.data.data || [];
    options.value = res.data.meta?.options || options.value;
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดรายการไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

function setStatus(key) {
  status.value = key;
  load();
}

async function loadSchedules() {
  try {
    const res = await api.get('/admin/staff-jobs/schedules', { params: { q: scheduleQuery.value.trim() || undefined } });
    schedules.value = res.data.data || [];
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดรอบเดินทางไม่สำเร็จ');
  }
}

function onScheduleSearch() {
  clearTimeout(scheduleTimer);
  scheduleTimer = setTimeout(loadSchedules, 300);
}

function openCreate() {
  Object.assign(form, blankForm());
  scheduleQuery.value = '';
  creating.value = true;
  loadSchedules();
}

async function create() {
  if (busy.value) return;
  busy.value = true;
  try {
    const payload = { ...form };
    delete payload.schedule_id;
    payload.closes_at = form.closes_at ? new Date(form.closes_at).toISOString() : null;
    const res = await api.post(`/admin/schedules/${form.schedule_id}/staff-jobs`, payload);
    toast.success(res.data?.message || 'เปิดรับแล้ว');
    creating.value = false;
    await load();
    showDetail(res.data.data);
  } catch (e) {
    toast.error(e.response?.data?.message || 'เปิดรับไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

function showDetail(data) {
  detail.value = data;
  edit.slots = data?.slots ?? 1;
  edit.pay_amount = data?.pay_amount ?? 0;
  edit.instant_claim = data?.instant_claim ?? true;
}

async function open(id) {
  try {
    const res = await api.get(`/admin/staff-jobs/${id}`);
    showDetail(res.data.data);
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดรายละเอียดไม่สำเร็จ');
  }
}

async function act(request) {
  if (busy.value) return;
  busy.value = true;
  try {
    const res = await request();
    toast.success(res.data?.message || 'บันทึกแล้ว');
    showDetail(res.data?.data || detail.value);
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

function saveEdit() {
  return act(() => api.put(`/admin/staff-jobs/${detail.value.id}`, { slots: edit.slots, pay_amount: edit.pay_amount, instant_claim: edit.instant_claim }));
}

async function closeOpening() {
  const res = await swal.confirm({
    title: 'ปิดรับงานนี้?',
    text: 'คนที่ยังรอยืนยันจะได้แจ้งว่าปิดรับแล้ว คนที่ได้งานแล้วยังอยู่ในรอบตามเดิม',
    confirmText: 'ปิดรับ',
    icon: 'warning',
  });
  if (!res.isConfirmed) return;
  return act(() => api.post(`/admin/staff-jobs/${detail.value.id}/close`));
}

async function confirmRequest(r) {
  const res = await swal.confirm({
    title: `ให้งานนี้กับ ${r.user?.nickname || r.user?.name}?`,
    text: `เพิ่มเข้าทีมของรอบทันที แจ้งสตาฟพร้อมค่าตอบแทน ${money(detail.value.pay_total)} และแจ้งลูกค้าในรอบ`,
    confirmText: 'ยืนยัน',
  });
  if (!res.isConfirmed) return;
  return act(() => api.post(`/admin/staff-job-requests/${r.id}/confirm`));
}

async function declineRequest(r) {
  const res = await swal.confirm({
    input: 'textarea',
    title: `ไม่รับ ${r.user?.nickname || r.user?.name}?`,
    text: 'เหตุผล (ไม่บังคับ) — สตาฟจะเห็นข้อความนี้',
    inputPlaceholder: 'เช่น รอบนี้ต้องการคนที่เคยขึ้นดอยหลวงแล้ว',
    confirmText: 'ไม่รับ',
    icon: 'warning',
  });
  if (!res.isConfirmed) return;
  return act(() => api.post(`/admin/staff-job-requests/${r.id}/decline`, { reason: String(res.value || '').trim() || null }));
}

function setView(v) {
  view.value = v;
  if (v === 'drops') loadDrops();
  if (v === 'team') loadTeam();
  if (v === 'jobs') load();
}

async function loadDrops() {
  try {
    const res = await api.get('/admin/staff-drop-requests');
    dropRequests.value = res.data.data || [];
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดคำขอไม่สำเร็จ');
  }
}

async function releaseDrop(d, strike) {
  const res = await swal.confirm({
    title: `เอา ${d.user?.nickname || d.user?.name} ออกจากรอบ?`,
    text: strike
      ? 'ให้ใบเตือน "ถอนตัวหลังเส้นตาย" 1 แต้ม — ระหว่างใบยังมีผลจะไม่เป็นขาประจำ'
      : 'ไม่มีใบเตือน (เหตุสุดวิสัย) — ตำแหน่งบนกระดานเปิดรับใหม่และแจ้งสตาฟคนอื่น',
    confirmText: 'เอาออก',
    icon: strike ? 'warning' : undefined,
  });
  if (!res.isConfirmed) return;
  await runDrop(() => api.post(`/admin/staff-drop-requests/${d.id}/release`, { strike }));
}

async function keepDrop(d) {
  const res = await swal.confirm({
    input: 'textarea',
    title: 'ขอให้ไปตามเดิม',
    text: 'ข้อความถึงสตาฟ (ไม่บังคับ)',
    inputPlaceholder: 'เช่น ช่วงนี้หาคนแทนไม่ได้จริง ๆ โทรคุยกันได้ไหม',
    confirmText: 'ส่ง',
  });
  if (!res.isConfirmed) return;
  await runDrop(() => api.post(`/admin/staff-drop-requests/${d.id}/keep`, { message: String(res.value || '').trim() || null }));
}

async function runDrop(request) {
  if (busy.value) return;
  busy.value = true;
  try {
    const res = await request();
    toast.success(res.data?.message || 'บันทึกแล้ว');
    await loadDrops();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function loadTeam() {
  teamLoading.value = true;
  try {
    const res = await api.get('/admin/staff-team', { params: { q: teamQuery.value.trim() || undefined } });
    team.value = res.data.data || [];
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดรายชื่อไม่สำเร็จ');
  } finally {
    teamLoading.value = false;
  }
}

function onTeamSearch() {
  clearTimeout(teamTimer);
  teamTimer = setTimeout(loadTeam, 300);
}

async function openMember(id) {
  try {
    const res = await api.get(`/admin/staff-team/${id}`);
    member.value = res.data.data;
    noShow.schedule_id = null;
    noShow.note = '';
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดข้อมูลไม่สำเร็จ');
  }
}

async function memberAct(request) {
  if (busy.value) return;
  busy.value = true;
  try {
    const res = await request();
    toast.success(res.data?.message || 'บันทึกแล้ว');
    member.value = res.data?.data || member.value;
    noShow.schedule_id = null;
    noShow.note = '';
    loadTeam();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function setPaidOutside(value) {
  if (busy.value || !member.value || !!member.value.paid_outside === value) return;
  if (value) {
    const res = await swal.confirm({
      title: 'ตั้งเป็นจ่ายนอกระบบ?',
      text: 'ทริปจบแล้วจะไม่สร้างรายได้ให้คนนี้ และรายการที่ยังไม่ได้จ่ายจะถูกตัด — ใช้กับพนักงานประจำที่มีเงินเดือน',
      confirmText: 'ตั้งเป็นจ่ายนอกระบบ',
      icon: 'warning',
    });
    if (!res.isConfirmed) return;
  }
  busy.value = true;
  try {
    const res = await api.put(`/admin/staff-team/${member.value.id}/paid-outside`, { paid_outside: value });
    member.value = { ...member.value, paid_outside: res.data.data.paid_outside };
    toast.success(res.data?.message || 'บันทึกแล้ว');
    loadTeam();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

function setTrust(mode) {
  return memberAct(() => api.put(`/admin/staff-team/${member.value.id}/trust`, { mode }));
}

async function revokeStrike(st) {
  const res = await swal.confirm({ title: 'ยกเลิกใบเตือนนี้?', text: `${st.label} · ${st.points} แต้ม — สตาฟได้แจ้งเตือน`, confirmText: 'ยกเลิกใบเตือน' });
  if (!res.isConfirmed) return;
  return memberAct(() => api.post(`/admin/staff-strikes/${st.id}/revoke`));
}

async function markNoShow() {
  const res = await swal.confirm({
    title: 'บันทึกว่าไม่มาทำงาน?',
    text: 'ให้ใบเตือน 2 แต้ม รอบนี้ไม่นับเป็นงานที่ทำจบ และตัดค่าตอบแทนรอบนี้ (ถ้ายังไม่ได้จ่าย) — สตาฟได้แจ้งเตือน',
    confirmText: 'บันทึก',
    icon: 'warning',
  });
  if (!res.isConfirmed) return;
  return memberAct(() => api.post(`/admin/staff-team/${member.value.id}/no-show`, { schedule_id: noShow.schedule_id, note: noShow.note || null }));
}

onMounted(() => {
  load();
  loadDrops();
});
</script>

<style scoped>
.sj-page { display: flex; flex-direction: column; gap: 16px; }
.sj-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.sj-head h2 { margin: 0; font-size: 20px; font-weight: 800; color: #1f2937; }
.sj-head h2 i { color: #2D7A4F; margin-right: 6px; }
.sub { margin: 4px 0 0; font-size: 13px; color: #6b7280; max-width: 640px; }

.input { width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 9px 12px; font-size: 14px; outline: none; font-family: inherit; background: #fff; box-sizing: border-box; }
.input:focus { border-color: #2D7A4F; }
textarea.input { resize: vertical; }
.hint { margin: 0; font-size: 12.5px; color: #6b7280; }

.primary-btn { border: none; background: #2D7A4F; color: #fff; border-radius: 10px; padding: 10px 16px; font-size: 14px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; align-self: flex-start; }
.primary-btn:disabled { background: #cbd5e1; cursor: not-allowed; }
.ghost-btn { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 10px; padding: 10px 14px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
.ghost-btn.danger:hover { color: #dc2626; border-color: #fecaca; background: #fef2f2; }
.primary-btn.sm, .ghost-btn.sm { padding: 7px 12px; font-size: 13px; }

.tabs { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
.views { display: flex; gap: 4px; border-bottom: 1px solid #e5e7eb; flex-wrap: wrap; }
.view { border: none; background: none; padding: 10px 14px; font-family: inherit; font-size: 14px; font-weight: 700; color: #6b7280; cursor: pointer; border-bottom: 2px solid transparent; display: inline-flex; gap: 6px; align-items: center; }
.view.active { color: #2D7A4F; border-bottom-color: #2D7A4F; }
.count { background: #f3f4f6; border-radius: 999px; padding: 0 7px; font-size: 12px; }
.count.alert { background: #fee2e2; color: #b91c1c; }
.search { max-width: 320px; }
.check-row { display: flex; gap: 8px; align-items: flex-start; font-size: 13px; color: #374151; cursor: pointer; }
.check-row input { margin-top: 3px; }
.drop-card { background: #fff; }
.seg { display: flex; border: 1px solid #e5e7eb; border-radius: 10px; overflow: hidden; flex-wrap: wrap; }
.seg button { flex: 1; border: none; background: #fff; padding: 8px 10px; font-family: inherit; font-size: 13px; font-weight: 700; color: #4b5563; cursor: pointer; min-width: 120px; }
.seg button.on { background: #ecfdf5; color: #2D7A4F; }
.strike { display: flex; justify-content: space-between; gap: 10px; align-items: center; border: 1px solid #fde68a; background: #fffbeb; border-radius: 10px; padding: 10px 12px; }
.strike.inactive { border-color: #e5e7eb; background: #f9fafb; opacity: 0.7; }
.strike div { display: flex; flex-direction: column; gap: 2px; font-size: 12.5px; color: #6b7280; }
.strike b { color: #111827; font-size: 13.5px; }
.tab { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 999px; padding: 7px 14px; font-size: 13px; font-weight: 700; cursor: pointer; }
.tab.active { background: #ecfdf5; border-color: #2D7A4F; color: #2D7A4F; }
.past-toggle { font-size: 13px; color: #6b7280; display: inline-flex; gap: 6px; align-items: center; margin-left: auto; }

.empty-hint { padding: 32px 16px; color: #9ca3af; font-size: 13px; text-align: center; background: #fff; border-radius: 14px; border: 1px solid #e5e7eb; }

.list { display: flex; flex-direction: column; gap: 8px; }
.row { text-align: left; font-family: inherit; background: #fff; border: 1px solid #e9edf0; border-radius: 12px; padding: 12px 14px; cursor: pointer; display: grid; grid-template-columns: 1fr auto; gap: 3px 16px; }
.row:hover, .row.selected { border-color: #2D7A4F; }
.row-main { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.name { font-weight: 800; color: #111827; }
.row-title { grid-column: 1; font-size: 14px; font-weight: 700; color: #1f2937; }
.row-sub { grid-column: 1; font-size: 12.5px; color: #6b7280; }
.row-amount { grid-column: 2; grid-row: 1 / span 3; display: flex; flex-direction: column; align-items: flex-end; font-size: 12px; color: #6b7280; }
.row-amount b { font-size: 15px; color: #111827; }

.badge { font-size: 11.5px; font-weight: 800; border-radius: 999px; padding: 2px 9px; background: #f3f4f6; color: #4b5563; white-space: nowrap; }
.badge.open, .badge.pending { background: #fff7ed; color: #c2410c; }
.badge.filled, .badge.confirmed { background: #ecfdf5; color: #2D7A4F; }
.badge.declined { background: #fef2f2; color: #b91c1c; }
.badge.alert { background: #fee2e2; color: #b91c1c; }

.overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.35); z-index: 60; display: flex; justify-content: flex-end; }
.drawer { width: min(620px, 100%); height: 100%; overflow-y: auto; background: #fff; padding: 20px; display: flex; flex-direction: column; gap: 18px; box-sizing: border-box; }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
.drawer-head h3 { margin: 0 0 4px; font-size: 18px; font-weight: 800; }
section { display: flex; flex-direction: column; gap: 10px; }
section h4 { margin: 0; font-size: 14px; font-weight: 800; color: #374151; }
section h4 small { font-weight: 600; color: #9ca3af; }
.kv { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.kv div { display: flex; flex-direction: column; gap: 2px; font-size: 13px; min-width: 0; overflow-wrap: anywhere; }
.kv span { color: #6b7280; font-size: 12px; font-weight: 700; }
.kv small { color: #6b7280; font-weight: 600; }
.message { margin: 0; background: #f9fafb; border-radius: 10px; padding: 10px 12px; font-size: 13.5px; color: #374151; white-space: pre-line; }
.field-row { display: flex; gap: 12px; flex-wrap: wrap; }
.field { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: 180px; }
.field.small { flex: 0 1 150px; min-width: 120px; }
.field label { font-size: 12px; font-weight: 700; color: #6b7280; }
.actions { display: flex; gap: 8px; flex-wrap: wrap; }

.pick-list { display: flex; flex-direction: column; gap: 6px; max-height: 260px; overflow-y: auto; }
.pick { text-align: left; font-family: inherit; border: 1px solid #e5e7eb; background: #fff; border-radius: 10px; padding: 8px 12px; cursor: pointer; display: flex; flex-direction: column; gap: 2px; font-size: 13px; color: #6b7280; }
.pick b { color: #111827; font-size: 14px; }
.pick.selected { border-color: #2D7A4F; background: #ecfdf5; }

.chips { display: flex; gap: 8px; flex-wrap: wrap; }
.chip { border: 1px solid #e5e7eb; border-radius: 999px; padding: 6px 12px; font-size: 13px; cursor: pointer; display: inline-flex; gap: 6px; align-items: center; }
.chip.on { border-color: #2D7A4F; background: #ecfdf5; color: #2D7A4F; font-weight: 700; }
.chip input { display: none; }

.req { border: 1px solid #e9edf0; border-radius: 12px; padding: 12px; display: flex; flex-direction: column; gap: 8px; }
.req.declined, .req.withdrawn { opacity: 0.6; }
.req.confirmed { border-color: #a7f3d0; background: #f6fef9; }
.req-head { display: flex; gap: 10px; align-items: center; }
.avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
.avatar.ph { background: #f3f4f6; display: flex; align-items: center; justify-content: center; color: #9ca3af; }
.req-who { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; font-size: 12.5px; color: #6b7280; }
.req-who b { font-size: 14px; color: #111827; }
.req-who a { color: #2563eb; }
.star { color: #f59e0b; }
.req-tags { display: flex; gap: 6px; flex-wrap: wrap; }
.tag { font-size: 12px; background: #f3f4f6; color: #4b5563; border-radius: 8px; padding: 3px 8px; }
.tag.ok { background: #ecfdf5; color: #2D7A4F; }
.tag.warn { background: #fef3c7; color: #92400e; }
.tag.bad { background: #fef2f2; color: #b91c1c; }

@media (max-width: 480px) {
  .kv { grid-template-columns: 1fr; }
  .past-toggle { margin-left: 0; }
}
</style>
