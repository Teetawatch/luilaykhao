<template>
  <div class="pt-page">
    <div class="pt-head">
      <div>
        <h2><i class="fas fa-handshake"></i> พาร์ทเนอร์ช่วยขาย</h2>
        <p class="sub">คนช่วยขายแชร์ลิงก์/โค้ดของตัวเอง ลูกค้าจ่ายเงินเข้าบริษัทตรง คอมมิชชันอนุมัติเองหลังวันเดินทางกลับ (เมื่อชำระครบ) แล้วกดบันทึกการโอนที่นี่</p>
      </div>
      <button class="primary-btn" @click="toggleCreate">
        <i class="fas" :class="showCreate ? 'fa-times' : 'fa-plus'"></i>
        {{ showCreate ? 'ปิด' : 'เปิดบัญชีพาร์ทเนอร์' }}
      </button>
    </div>

    <div class="tiles">
      <div class="tile">
        <span class="tile-label">รอโอน (อนุมัติแล้ว)</span>
        <b>฿{{ money(summary.approved) }}</b>
        <span class="tile-note">ทริปจบและลูกค้าจ่ายครบแล้ว</span>
      </div>
      <div class="tile">
        <span class="tile-label">รอเดินทาง</span>
        <b>฿{{ money(summary.pending) }}</b>
        <span class="tile-note">ยังอาจเปลี่ยน ถ้ายกเลิก/ปรับยอด</span>
      </div>
      <div class="tile">
        <span class="tile-label">โอนไปแล้วทั้งหมด</span>
        <b>฿{{ money(summary.paid) }}</b>
      </div>
      <div class="tile">
        <span class="tile-label">ใบจองจากพาร์ทเนอร์</span>
        <b>{{ summary.bookings || 0 }}</b>
        <span class="tile-note">{{ summary.partners || 0 }} พาร์ทเนอร์</span>
      </div>
    </div>

    <!-- เปิดบัญชี -->
    <form v-if="showCreate" class="panel" @submit.prevent="create">
      <div class="field">
        <label>บัญชีผู้ใช้ของพาร์ทเนอร์ (ต้องสมัครสมาชิกก่อน เพื่อเข้าดูยอดของตัวเองได้)</label>
        <div v-if="form.user" class="picked">
          <span><b>{{ form.user.name }}</b> · {{ form.user.phone || form.user.email }}</span>
          <button type="button" class="ghost-btn sm" @click="form.user = null">เปลี่ยน</button>
        </div>
        <template v-else>
          <input v-model="userQuery" class="input" placeholder="ค้นหาชื่อ / เบอร์ / อีเมล" @input="searchUsers" />
          <div v-if="candidates.length" class="candidates">
            <button
              v-for="u in candidates"
              :key="u.id"
              type="button"
              class="candidate"
              :disabled="!!u.partner_code"
              @click="pickUser(u)"
            >
              <b>{{ u.name }}</b>
              <span>{{ u.phone || u.email }}</span>
              <span v-if="u.partner_code" class="badge">เป็นพาร์ทเนอร์แล้ว ({{ u.partner_code }})</span>
            </button>
          </div>
        </template>
      </div>
      <div class="field-row">
        <div class="field">
          <label>ชื่อที่แสดง (เช่น ชื่อเพจ)</label>
          <input v-model="form.display_name" class="input" maxlength="100" />
        </div>
        <div class="field">
          <label>โค้ด (เว้นว่าง = สุ่มให้)</label>
          <input v-model="form.code" class="input code-input" maxlength="20" placeholder="เช่น PAGEPA" />
        </div>
      </div>
      <RateFields v-model:type="form.commission_type" v-model:rate="form.commission_rate" />
      <AccountFields v-model="form.payout_account" />
      <div class="field">
        <label>บันทึกภายใน (ไม่บังคับ)</label>
        <input v-model="form.note" class="input" maxlength="1000" />
      </div>
      <button type="submit" class="primary-btn" :disabled="busy || !form.user || !(form.commission_rate > 0)">
        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-check'"></i> เปิดบัญชี
      </button>
    </form>

    <div class="toolbar">
      <div class="tabs">
        <button v-for="t in tabs" :key="t.key ?? 'all'" class="tab" :class="{ active: status === t.key }" @click="setStatus(t.key)">
          {{ t.label }}
          <span v-if="t.key === 'due' && dueCount" class="tab-count">{{ dueCount }}</span>
          <span v-if="t.key === 'applications' && appPending" class="tab-count">{{ appPending }}</span>
          <span v-if="t.key === 'rewards' && rewardsHeld" class="tab-count">{{ rewardsHeld }}</span>
          <span v-if="t.key === 'review' && reviewCount" class="tab-count">{{ reviewCount }}</span>
        </button>
      </div>
      <input v-if="!PANEL_TABS.includes(status)" v-model="q" class="input search" placeholder="ค้นหาโค้ด / ชื่อ / เบอร์" @input="onSearch" />
    </div>

    <p v-if="status === 'due' && items.length" class="due-banner">
      <i class="fas fa-money-bill-transfer"></i>
      รอบนี้ต้องโอน {{ items.length }} คน รวม ฿{{ money(summary.due_amount) }} — โอนเงินจริงก่อน แล้วกดที่ชื่อเพื่อบันทึกการโอน
      (ครีเอเตอร์ที่ยอดยังไม่ถึงขั้นต่ำไม่อยู่ในรายการนี้)
      <template v-if="summary.withdrawals"> · กดขอถอนเองแล้ว {{ summary.withdrawals }} คน (ป้ายเขียว "ขอถอน")</template>
    </p>

    <AdminPartnerApplications v-if="status === 'applications'" @changed="loadAppPending" />
    <AdminPartnerRewards v-else-if="status === 'rewards'" @held="(n) => (rewardsHeld = n)" />
    <AdminPartnerReviewQueue v-else-if="status === 'review'" @count="(n) => (reviewCount = n)" @open-partner="open" />
    <AdminPartnerCampaigns v-else-if="status === 'campaigns'" />
    <AdminPartnerAnalytics v-else-if="status === 'analytics'" @open-partner="open" />
    <div v-else-if="loading" class="empty-hint">กำลังโหลด...</div>
    <div v-else-if="!items.length" class="empty-hint">
      {{ status === 'due' ? 'ยังไม่มีใครถึงยอดโอนรอบนี้' : status === 'creator' ? 'ยังไม่มีครีเอเตอร์ — ลูกค้าสมัครเองได้ในแอป/เว็บ' : 'ยังไม่มีพาร์ทเนอร์ — กด "เปิดบัญชีพาร์ทเนอร์" เพื่อเริ่ม' }}
    </div>

    <div v-else class="list">
      <button v-for="p in items" :key="p.id" class="row" :class="{ selected: detail?.id === p.id }" @click="open(p)">
        <div class="row-main">
          <span class="code">{{ p.code }}</span>
          <b class="name">{{ p.display_name }}</b>
          <span v-if="p.kind === 'creator'" class="badge creator">ครีเอเตอร์</span>
          <span class="badge" :class="p.status">{{ p.status === 'active' ? 'เปิดอยู่' : 'หยุดชั่วคราว' }}</span>
          <span class="badge rate">{{ p.rate_label }}</span>
          <span v-if="!p.has_payout_account" class="badge warn">ยังไม่มีบัญชีรับเงิน</span>
          <span v-else-if="p.documents?.required && !p.documents.complete" class="badge warn">ยังไม่ส่งบัตร/หน้าสมุดบัญชี</span>
          <span v-if="p.flagged" class="badge warn"><i class="fas fa-triangle-exclamation"></i> รอตรวจ {{ p.flagged }}</span>
          <span v-if="p.withdrawal_request" class="badge ask"><i class="fas fa-hand-holding-dollar"></i> ขอถอน ฿{{ money(p.withdrawal_request.amount) }}</span>
        </div>
        <div v-if="status === 'due' && p.payout_account_summary" class="row-sub account-line">
          <i class="fas fa-building-columns"></i> {{ p.payout_account_summary }}
        </div>
        <div class="row-sub">{{ p.user?.name }} · {{ p.user?.phone || p.user?.email }} · {{ p.summary.bookings }} ใบจอง / {{ p.summary.seats }} ที่นั่ง</div>
        <div class="row-amount">
          <b :class="{ due: p.summary.approved > 0 }">฿{{ money(p.summary.approved) }}</b>
          <span>รอโอน</span>
          <span>รอเดินทาง ฿{{ money(p.summary.pending) }}</span>
        </div>
      </button>
    </div>

    <!-- รายละเอียด -->
    <div v-if="detail" class="overlay" @click.self="detail = null">
      <div class="drawer">
        <div class="drawer-head">
          <div>
            <h3>{{ detail.display_name }}</h3>
            <span class="code">{{ detail.code }}</span>
            <span v-if="detail.kind === 'creator'" class="badge creator">ครีเอเตอร์</span>
            <span class="badge" :class="detail.status">{{ detail.status === 'active' ? 'เปิดอยู่' : 'หยุดชั่วคราว' }}</span>
          </div>
          <button class="ghost-btn sm" @click="detail = null"><i class="fas fa-times"></i></button>
        </div>

        <div class="kv">
          <div><span>รอโอน</span><b class="due">฿{{ money(detail.summary.approved) }}</b></div>
          <div><span>รอเดินทาง</span><b>฿{{ money(detail.summary.pending) }}</b></div>
          <div><span>โอนแล้ว</span><b>฿{{ money(detail.summary.paid) }}</b></div>
          <div><span>อัตราคอมมิชชัน</span><b>{{ detail.rate_label }}</b></div>
          <div><span>บัญชีผู้ใช้</span><b>{{ detail.user?.name }} · {{ detail.user?.phone || detail.user?.email }}</b></div>
          <div>
            <span>บัญชีรับเงิน</span>
            <b v-if="detail.payout_account?.number">{{ detail.payout_account.bank }} {{ detail.payout_account.number }}<br />{{ detail.payout_account.name }}</b>
            <b v-else class="warn-text">ยังไม่มี — พาร์ทเนอร์กรอกเองในแอป/เว็บได้</b>
          </div>
        </div>
        <p v-if="detail.note" class="message">{{ detail.note }}</p>
        <AdminPartnerDocuments
          v-if="detail.documents?.required || detail.document_images?.id_card_image_url"
          :images="detail.document_images"
          :terms-version="detail.terms_version"
          :terms-at="detail.terms_accepted_at"
        />

        <div class="share">
          <input :value="detail.share_url" class="input" readonly />
          <button class="ghost-btn sm" @click="copy(detail.share_url)"><i class="fas fa-copy"></i> ลิงก์เว็บ</button>
          <button v-if="detail.liff_url" class="ghost-btn sm" @click="copy(detail.liff_url)"><i class="fab fa-line"></i> ลิงก์ LINE</button>
        </div>

        <!-- ผลของลิงก์ (PartnerLinkTracker) — แชร์จริงไหม คนกดจริงไหม จองจริงไหม -->
        <div class="link-stats">
          <div class="ls-head">
            <h4>ผลของลิงก์</h4>
            <div class="tabs">
              <button v-for="d in [7, 30, 90]" :key="d" class="tab" :class="{ active: statsDays === d }" @click="setStatsDays(d)">{{ d }} วัน</button>
            </div>
          </div>
          <div v-if="!linkStats" class="empty-hint sm">{{ statsLoading ? 'กำลังโหลด...' : 'โหลดไม่สำเร็จ' }}</div>
          <template v-else>
            <div class="funnel">
              <div><span>กดแชร์</span><b>{{ linkStats.funnel.shares }}</b><small>ครั้ง</small></div>
              <div><span>ลิงก์ถูกวาง</span><b>{{ linkStats.funnel.previews }}</b><small>LINE/FB ดึงพรีวิว</small></div>
              <div><span>คนกดจริง</span><b>{{ linkStats.funnel.clicks }}</b><small>คน · เปิด {{ linkStats.clicks_detail.opens }} ครั้ง</small></div>
              <div><span>จอง</span><b>{{ linkStats.funnel.bookings }}</b><small>ยืนยัน {{ linkStats.funnel.confirmed }} · {{ linkStats.funnel.conversion ?? '–' }}%</small></div>
            </div>
            <p class="hint">
              ค่าคอมมิชชันจากใบจองช่วงนี้ ฿{{ money(linkStats.funnel.commission) }} ·
              ที่มา: ลิงก์ {{ linkStats.bookings_detail.by_source.link }} · พิมพ์โค้ด {{ linkStats.bookings_detail.by_source.code }} · โพสต์ {{ linkStats.bookings_detail.by_source.post }} · ทีมงานผูก {{ linkStats.bookings_detail.by_source.admin }}
            </p>
            <p v-if="linkStats.clicks_detail.self || linkStats.clicks_detail.suspect" class="flag-note">
              <i class="fas fa-shield-alt"></i>
              ไม่นับ: พาร์ทเนอร์กดเอง {{ linkStats.clicks_detail.self }} · IP เดียวกันหลายเครื่องผิดปกติ {{ linkStats.clicks_detail.suspect }}
              <span v-if="linkStats.clicks_detail.suspect" class="flag-hint">— ถ้าเยอะ อาจมีการปั๊มคลิก (ค่าคอมมิชชันไม่ได้คิดจากคลิก จึงไม่เสียเงิน)</span>
            </p>
            <p v-if="linkStats.seen_in.length" class="hint">
              <i class="fas fa-check-circle pos"></i> พบลิงก์ถูกวางใน {{ linkStats.seen_in.map((x) => x.label).join(', ') }}
            </p>
            <table v-if="linkStats.platforms.length" class="ledger">
              <thead><tr><th>มาจาก</th><th class="num">แชร์</th><th class="num">ถูกวาง</th><th class="num">คนกด</th></tr></thead>
              <tbody>
                <tr v-for="p in linkStats.platforms" :key="p.platform">
                  <td>{{ p.label }}</td><td class="num">{{ p.shares }}</td><td class="num">{{ p.previews }}</td><td class="num"><b>{{ p.clicks }}</b></td>
                </tr>
              </tbody>
            </table>
            <table class="ledger">
              <thead><tr><th>ลิงก์</th><th class="num">คนกด</th><th class="num">จอง</th></tr></thead>
              <tbody>
                <tr v-for="l in linkStats.links" :key="l.id || 'main'">
                  <td>
                    <b>{{ l.id ? (l.label || l.trip_title || 'ลิงก์ติดตาม') : 'ลิงก์หลัก' }}</b>
                    <div class="note">{{ l.trip_title && l.label ? l.trip_title + ' · ' : '' }}แชร์ {{ l.shares }} · ถูกวาง {{ l.previews }}<template v-if="l.archived"> · เอาออกแล้ว</template></div>
                  </td>
                  <td class="num">{{ l.clicks }}</td>
                  <td class="num">{{ l.bookings }}<span v-if="l.bookings" class="note"> (ยืนยัน {{ l.confirmed }})</span></td>
                </tr>
              </tbody>
            </table>
            <details v-if="linkStats.bookings?.length" class="edit-box">
              <summary>ใบจองจากพาร์ทเนอร์นี้ในช่วงนี้ ({{ linkStats.bookings.length }})</summary>
              <table class="ledger">
                <tbody>
                  <tr v-for="b in linkStats.bookings" :key="b.booking_ref">
                    <td>
                      <router-link :to="{ path: '/admin/bookings', query: { search: b.booking_ref } }"><b>{{ b.booking_ref }}</b></router-link>
                      <div class="note">{{ b.trip_title }} · {{ b.seats }} ที่นั่ง · {{ sourceLabel(b) }}</div>
                    </td>
                    <td class="num"><span class="badge" :class="bookingBadge(b.status)">{{ b.status }}</span></td>
                  </tr>
                </tbody>
              </table>
            </details>
          </template>
        </div>

        <!-- คำขอถอนที่พาร์ทเนอร์กดเอง — โอนด้วยปุ่มด้านล่างแล้วคำขอปิดเอง -->
        <div v-if="pendingWithdrawal" class="ask-box">
          <b><i class="fas fa-hand-holding-dollar"></i> ขอถอน ฿{{ money(pendingWithdrawal.amount) }} เมื่อ {{ formatDateTime(pendingWithdrawal.requested_at) }}</b>
          <span v-if="pendingWithdrawal.note" class="hint">“{{ pendingWithdrawal.note }}”</span>
          <span class="hint">โอนเงินจริงแล้วกด "บันทึกว่าโอนแล้ว" ด้านล่าง คำขอนี้จะปิดเอง · โอนไม่ได้ (เช่น บัญชีผิด) กดแจ้งกลับพร้อมเหตุผล</span>
          <button v-if="canPay" class="ghost-btn sm" :disabled="busy" @click="rejectWithdrawal">แจ้งว่ายังโอนไม่ได้</button>
        </div>

        <!-- โอนคอม -->
        <div v-if="detail.summary.approved > 0" class="pay-box">
          <b>โอนคอมมิชชัน ฿{{ money(detail.summary.approved) }}</b>
          <span class="hint">รวมทุกใบที่อนุมัติแล้ว (หักยอดคืนจากใบที่คืนเงินหลังจ่ายแล้ว) — โอนเงินจริงก่อน แล้วบันทึกที่นี่ พาร์ทเนอร์จะได้รับแจ้งเตือน</span>
          <span v-if="belowMinimum" class="hint warn-text">
            ยอดยังไม่ถึงขั้นต่ำการโอนครีเอเตอร์ ฿{{ money(detail.summary.min_payout) }} — สะสมไว้โอนรอบถัดไป (แก้ขั้นต่ำได้ที่หน้าตั้งค่า)
          </span>
          <div class="field-row">
            <input v-model="payForm.reference" class="input" placeholder="เลขอ้างอิง/วันที่โอน (ไม่บังคับ)" maxlength="100" />
            <input ref="slipInput" type="file" accept="image/*" class="input" @change="payForm.slip = $event.target.files[0] || null" />
          </div>
          <button class="primary-btn sm" :disabled="busy || belowMinimum" @click="payout">
            <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-money-bill-transfer'"></i> บันทึกว่าโอนแล้ว
          </button>
        </div>

        <!-- แก้ไข -->
        <details class="edit-box">
          <summary>แก้ไขอัตรา / สถานะ / บัญชีรับเงิน</summary>
          <div class="field-row">
            <div class="field">
              <label>ชื่อที่แสดง</label>
              <input v-model="edit.display_name" class="input" maxlength="100" />
            </div>
            <div class="field">
              <label>โค้ด</label>
              <input v-model="edit.code" class="input code-input" maxlength="20" />
            </div>
          </div>
          <RateFields v-model:type="edit.commission_type" v-model:rate="edit.commission_rate" />
          <p class="hint">อัตราใหม่ใช้กับใบจองที่ยืนยันหลังจากนี้ — ใบเดิมคงอัตราตอนขาย</p>
          <AccountFields v-model="edit.payout_account" />
          <div class="field">
            <label>บันทึกภายใน</label>
            <input v-model="edit.note" class="input" maxlength="1000" />
          </div>
          <label class="check">
            <input v-model="edit.paused" type="checkbox" />
            หยุดชั่วคราว (ไม่รับใบจองใหม่ ใบเดิมยังได้คอมมิชชันตามปกติ)
          </label>
          <label class="check">
            <input v-model="edit.click_rewards" type="checkbox" />
            รับค่าคลิกคุณภาพ / กดถูกใจ / เริ่มจอง (ปิด = ได้แค่ค่าคอมมิชชันการจอง)
          </label>
          <div class="field-row">
            <div class="field">
              <label>ค่าคลิกเฉพาะคนนี้ (บาท)</label>
              <input v-model="edit.click_reward_override" class="input" type="number" min="0" max="100" step="0.01" :placeholder="`ตัวเลขกลาง`" />
            </div>
            <div class="field">
              <label>คลิกที่ได้เงิน/วัน</label>
              <input v-model="edit.click_daily_max_count_override" class="input" type="number" min="0" step="1" placeholder="ตัวเลขกลาง" />
            </div>
            <div class="field">
              <label>ค่าคลิกสูงสุด/วัน (บาท)</label>
              <input v-model="edit.click_daily_max_amount_override" class="input" type="number" min="0" step="0.5" placeholder="ตัวเลขกลาง" />
            </div>
          </div>
          <p v-if="detail.click_overrides" class="hint">
            เว้นว่าง = ใช้ตัวเลขกลางในแท็บค่าคลิก · ใช้จริงตอนนี้: คลิกละ ฿{{ money(detail.click_overrides.effective_reward) }},
            สูงสุด {{ detail.click_overrides.effective_daily_max_count }} คลิก / ฿{{ money(detail.click_overrides.effective_daily_max_amount) }} ต่อวัน
          </p>
          <button class="primary-btn sm" :disabled="busy" @click="save"><i class="fas fa-save"></i> บันทึก</button>
        </details>

        <h4>ค่าคอมมิชชันรายใบจอง</h4>
        <div v-if="!detail.commissions?.length" class="empty-hint sm">ยังไม่มีใบจองที่ยืนยันแล้ว</div>
        <table v-else class="ledger">
          <thead>
            <tr><th>ใบจอง</th><th>สถานะ</th><th class="num">คอมมิชชัน</th><th></th></tr>
          </thead>
          <tbody>
            <tr v-for="c in detail.commissions" :key="c.id">
              <td>
                <template v-if="c.type === 'campaign_bonus'">
                  <b>โบนัสแคมเปญ · {{ c.booking_ref }}</b>
                  <div class="note">{{ c.trip_title }}<template v-if="c.departure_date"> · {{ formatDate(c.departure_date) }}</template></div>
                </template>
                <template v-else-if="c.type === 'bonus'">
                  <b>โบนัสโพสต์ที่คัดเลือก</b>
                  <div class="note">
                    <a :href="`/feed/${c.trip_post_id}`" v-if="c.trip_post_id" target="_blank" rel="noopener">ดูโพสต์</a>
                    <template v-if="c.trip_title"> · {{ c.trip_title }}</template>
                  </div>
                </template>
                <template v-else>
                  <b>{{ c.booking_ref }}</b>
                  <div class="note">{{ c.trip_title }} · {{ formatDate(c.departure_date) }} · {{ c.seats }} ที่นั่ง</div>
                  <div class="note">
                    ฐาน ฿{{ money(c.base_amount) }} × {{ c.rate_label }}
                    <a v-if="c.trip_post_id" :href="`/feed/${c.trip_post_id}`" target="_blank" rel="noopener">· จองจากโพสต์</a>
                  </div>
                </template>
                <div v-if="c.void_reason" class="note">{{ c.void_reason }}</div>
                <div v-if="c.review_flag && ['pending', 'approved'].includes(c.status)" class="flag-note">
                  <i class="fas fa-triangle-exclamation"></i> ระบบสงสัยว่าจองเอง/คนในบ้าน: {{ c.review_flag }}
                  <span class="flag-hint">— ไม่อนุมัติเองจนกว่าจะตรวจ</span>
                  <button class="ghost-btn xs" :disabled="busy" @click="clearFlag(c)">ตรวจแล้ว ไม่ใช่</button>
                </div>
              </td>
              <td><span class="badge" :class="c.status">{{ statusLabel(c) }}</span></td>
              <td class="num" :class="c.amount < 0 ? 'neg' : ''">{{ money(c.amount) }}</td>
              <td class="num">
                <button v-if="['pending', 'approved'].includes(c.status) && ['commission', 'bonus', 'campaign_bonus'].includes(c.type)" class="ghost-btn xs danger" :disabled="busy" @click="voidCommission(c)">ตัดทิ้ง</button>
              </td>
            </tr>
          </tbody>
        </table>

        <h4>ประวัติการโอน</h4>
        <div v-if="!detail.payouts?.length" class="empty-hint sm">ยังไม่เคยโอน</div>
        <table v-else class="ledger">
          <tbody>
            <tr v-for="p in detail.payouts" :key="p.id">
              <td>
                <b>{{ formatDateTime(p.paid_at) }}</b>
                <div class="note">{{ p.commission_count }} ใบจอง<template v-if="p.reference"> · {{ p.reference }}</template><template v-if="p.paid_by"> · {{ p.paid_by }}</template></div>
              </td>
              <td><a v-if="p.slip_url" :href="p.slip_url" target="_blank" rel="noopener">สลิป</a></td>
              <td class="num pos">฿{{ money(p.amount) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, defineComponent, h, onMounted, ref } from 'vue';
import api from '../../lib/axios';
import { useToast } from '../../lib/toast';
import { useSwal } from '../../lib/swal';
import { useAuthStore } from '../../stores/auth';
import AdminPartnerApplications from '../../components/admin/AdminPartnerApplications.vue';
import AdminPartnerDocuments from '../../components/admin/AdminPartnerDocuments.vue';
import AdminPartnerRewards from '../../components/admin/AdminPartnerRewards.vue';
import AdminPartnerReviewQueue from '../../components/admin/AdminPartnerReviewQueue.vue';
import AdminPartnerCampaigns from '../../components/admin/AdminPartnerCampaigns.vue';
import AdminPartnerAnalytics from '../../components/admin/AdminPartnerAnalytics.vue';

// พาร์ทเนอร์ช่วยขาย (หลังบ้าน) — ดู App\Services\PartnerService
// ยอดคอมคำนวณฝั่งเซิร์ฟเวอร์ทั้งหมด หน้านี้แค่แสดงและสั่งงาน

const toast = useToast();
const swal = useSwal();

// มุมมองรายการ: สถานะ / เฉพาะครีเอเตอร์ / ใครถึงยอดโอนรอบนี้ (ครีเอเตอร์ต้องถึงขั้นต่ำ)
const tabs = [
  { key: null, label: 'ทั้งหมด' },
  { key: 'active', label: 'เปิดอยู่' },
  { key: 'paused', label: 'หยุดชั่วคราว' },
  { key: 'creator', label: 'ครีเอเตอร์' },
  { key: 'due', label: 'ถึงยอดโอน' },
  // ใบสมัครที่คนสมัครเองจากหน้า /partner (เว็บ/แอป)
  { key: 'applications', label: 'ใบสมัคร' },
  // Creator Partner: ค่าคลิกคุณภาพ — ตัวเลข งบเดือนนี้ คิวรายได้ที่พักไว้ตรวจ
  { key: 'rewards', label: 'ค่าคลิก' },
  // เฟส 3: คิวตรวจรวม / แคมเปญ / ภาพรวม + ส่งออก
  { key: 'review', label: 'คิวตรวจ' },
  { key: 'campaigns', label: 'แคมเปญ' },
  { key: 'analytics', label: 'ภาพรวม' },
];
// แท็บที่เป็นแผงของตัวเอง (ไม่ใช่รายชื่อพาร์ทเนอร์)
const PANEL_TABS = ['applications', 'rewards', 'review', 'campaigns', 'analytics'];
const reviewCount = ref(0);
const rewardsHeld = ref(0);

const status = ref(null);
const dueCount = computed(() => summary.value?.due_count || 0);
const auth = useAuthStore();
// แจ้งกลับคำขอถอน = เรื่องเงิน (admin|finance เหมือนปุ่มบันทึกการโอน)
const canPay = computed(() => {
  const roles = auth.user?.roles || [];
  return roles.includes('admin') || roles.includes('finance');
});
const pendingWithdrawal = computed(() => (detail.value?.withdrawals || []).find((w) => w.status === 'pending') || null);
const q = ref('');
const items = ref([]);
const summary = ref({});
const loading = ref(false);
const busy = ref(false);
const detail = ref(null);
// ครีเอเตอร์มียอดขั้นต่ำก่อนโอน (หน้าตั้งค่า) — พาร์ทเนอร์ตามสัญญาเป็น 0
const belowMinimum = computed(() => {
  const s = detail.value?.summary;
  return !!s && s.min_payout > 0 && s.approved < s.min_payout;
});
const edit = ref({});
const showCreate = ref(false);
const userQuery = ref('');
const candidates = ref([]);
const slipInput = ref(null);
const payForm = ref({ reference: '', slip: null });
const blankForm = () => ({
  user: null,
  display_name: '',
  code: '',
  commission_type: 'percent',
  commission_rate: 10,
  payout_account: { bank: '', number: '', name: '' },
  note: '',
});
const form = ref(blankForm());
let searchTimer = null;
let userTimer = null;

const money = (n) => Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });

const statusLabel = (c) => {
  if (c.type === 'clawback') return 'หักคืน';
  return { pending: 'รอเดินทาง', approved: 'รอโอน', paid: 'โอนแล้ว', void: 'ตัดทิ้ง' }[c.status] || c.status;
};

function formatDate(d) {
  if (!d) return '';
  const date = new Date(`${d}T00:00:00`);
  return Number.isNaN(date.getTime()) ? d : date.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
}

function formatDateTime(d) {
  if (!d) return '';
  const date = new Date(d);
  if (Number.isNaN(date.getTime())) return d;
  return date.toLocaleString('th-TH', { day: 'numeric', month: 'short', year: '2-digit', hour: '2-digit', minute: '2-digit' });
}

// ช่องอัตราคอม — ใช้ทั้งฟอร์มเปิดบัญชีและฟอร์มแก้ไข
const RateFields = defineComponent({
  props: { type: String, rate: [Number, String] },
  emits: ['update:type', 'update:rate'],
  setup(props, { emit }) {
    return () => h('div', { class: 'field-row' }, [
      h('div', { class: 'field' }, [
        h('label', 'คิดคอมมิชชันแบบ'),
        h('select', {
          class: 'input',
          value: props.type,
          onChange: (e) => emit('update:type', e.target.value),
        }, [
          h('option', { value: 'percent' }, '% ของค่าทริป'),
          h('option', { value: 'per_seat' }, 'บาทต่อที่นั่ง'),
        ]),
      ]),
      h('div', { class: 'field' }, [
        h('label', props.type === 'per_seat' ? 'บาทต่อที่นั่ง' : 'เปอร์เซ็นต์ (%)'),
        h('input', {
          class: 'input',
          type: 'number',
          min: 0,
          step: props.type === 'per_seat' ? 10 : 0.5,
          value: props.rate,
          onInput: (e) => emit('update:rate', e.target.value === '' ? '' : Number(e.target.value)),
        }),
      ]),
    ]);
  },
});

const AccountFields = defineComponent({
  props: { modelValue: Object },
  emits: ['update:modelValue'],
  setup(props, { emit }) {
    const set = (key, value) => emit('update:modelValue', { ...(props.modelValue || {}), [key]: value });
    const input = (key, label, placeholder) => h('div', { class: 'field' }, [
      h('label', label),
      h('input', {
        class: 'input',
        value: props.modelValue?.[key] || '',
        placeholder,
        onInput: (e) => set(key, e.target.value),
      }),
    ]);
    return () => h('div', { class: 'field-row' }, [
      input('bank', 'ธนาคาร', 'เช่น กสิกรไทย'),
      input('number', 'เลขบัญชี / พร้อมเพย์', ''),
      input('name', 'ชื่อบัญชี', ''),
    ]);
  },
});

async function load() {
  loading.value = true;
  try {
    const params = {};
    if (['active', 'paused'].includes(status.value)) params.status = status.value;
    if (status.value === 'creator') params.kind = 'creator';
    if (status.value === 'due') params.due = 1;
    if (q.value.trim()) params.q = q.value.trim();
    const res = await api.get('/admin/partners', { params });
    items.value = res.data.data?.partners || [];
    summary.value = res.data.data?.summary || {};
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดรายการไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

function setStatus(key) {
  status.value = key;
  if (PANEL_TABS.includes(key)) return;
  load();
}

// รายได้ค่าคลิกที่พักไว้ให้ตรวจ (ความเสี่ยงสูง) — ตัวเลขบนแท็บ "ค่าคลิก"
async function loadRewardsHeld() {
  try {
    const res = await api.get('/admin/partner-rewards');
    rewardsHeld.value = res.data.data.held?.count || 0;
  } catch {
    rewardsHeld.value = 0;
  }
}

// ใบสมัครที่รอพิจารณา — ตัวเลขบนแท็บ "ใบสมัคร"
const appPending = ref(0);
async function loadAppPending() {
  try {
    const res = await api.get('/admin/partner-applications/summary');
    appPending.value = res.data.data.pending || 0;
    reviewCount.value = res.data.data.review || 0;
  } catch {
    // ไม่บังคับ
  }
}

function onSearch() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(load, 300);
}

function toggleCreate() {
  showCreate.value = !showCreate.value;
  if (showCreate.value) {
    form.value = blankForm();
    userQuery.value = '';
    candidates.value = [];
  }
}

function searchUsers() {
  clearTimeout(userTimer);
  const term = userQuery.value.trim();
  if (term.length < 2) {
    candidates.value = [];
    return;
  }
  userTimer = setTimeout(async () => {
    try {
      const res = await api.get('/admin/partners/candidates', { params: { q: term } });
      candidates.value = res.data.data || [];
    } catch {
      candidates.value = [];
    }
  }, 300);
}

function pickUser(u) {
  form.value.user = u;
  if (!form.value.display_name) form.value.display_name = u.name;
  candidates.value = [];
}

async function create() {
  if (busy.value) return;
  busy.value = true;
  try {
    const f = form.value;
    const res = await api.post('/admin/partners', {
      user_id: f.user.id,
      display_name: f.display_name || null,
      code: f.code || null,
      commission_type: f.commission_type,
      commission_rate: f.commission_rate,
      payout_account: f.payout_account?.number ? f.payout_account : null,
      note: f.note || null,
    });
    toast.success('เปิดบัญชีพาร์ทเนอร์แล้ว');
    showCreate.value = false;
    await load();
    openDetail(res.data.data);
  } catch (e) {
    toast.error(e.response?.data?.message || 'เปิดบัญชีไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

const linkStats = ref(null);
const statsDays = ref(30);
const statsLoading = ref(false);

async function loadLinkStats() {
  const id = detail.value?.id;
  if (!id) return;
  statsLoading.value = true;
  try {
    const res = await api.get(`/admin/partners/${id}/stats`, { params: { days: statsDays.value } });
    if (detail.value?.id === id) linkStats.value = res.data.data;
  } catch {
    if (detail.value?.id === id) linkStats.value = null;
  } finally {
    statsLoading.value = false;
  }
}

function setStatsDays(d) {
  statsDays.value = d;
  loadLinkStats();
}

const sourceLabel = (b) => ({
  link: b.link_label ? `ลิงก์ "${b.link_label}"` : 'ลิงก์หลัก',
  code: 'พิมพ์โค้ด',
  post: 'จากโพสต์',
  admin: 'ทีมงานผูก',
}[b.source] || b.source);

const bookingBadge = (status) => ({ confirmed: 'approved', completed: 'paid', pending: 'pending', cancelled: 'void', refunded: 'void' }[status] || '');

function openDetail(data) {
  if (detail.value?.id !== data.id) linkStats.value = null;
  detail.value = data;
  loadLinkStats();
  edit.value = {
    display_name: data.display_name,
    code: data.code,
    commission_type: data.commission_type,
    commission_rate: data.commission_rate,
    payout_account: { bank: '', number: '', name: '', ...(data.payout_account || {}) },
    note: data.note || '',
    paused: data.status === 'paused',
    click_rewards: data.click_rewards_enabled !== false,
    click_reward_override: data.click_overrides?.reward ?? '',
    click_daily_max_count_override: data.click_overrides?.daily_max_count ?? '',
    click_daily_max_amount_override: data.click_overrides?.daily_max_amount ?? '',
  };
  payForm.value = { reference: '', slip: null };
}

async function open(p) {
  try {
    const res = await api.get(`/admin/partners/${p.id}`);
    openDetail(res.data.data);
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดรายละเอียดไม่สำเร็จ');
  }
}

const blankToNull = (v) => (v === '' || v === null || v === undefined ? null : Number(v));

async function save() {
  if (busy.value) return;
  busy.value = true;
  try {
    const e = edit.value;
    const res = await api.put(`/admin/partners/${detail.value.id}`, {
      display_name: e.display_name,
      code: e.code,
      commission_type: e.commission_type,
      commission_rate: e.commission_rate,
      payout_account: e.payout_account?.number ? e.payout_account : null,
      note: e.note || null,
      status: e.paused ? 'paused' : 'active',
      click_rewards_enabled: !!e.click_rewards,
      click_reward_override: blankToNull(e.click_reward_override),
      click_daily_max_count_override: blankToNull(e.click_daily_max_count_override),
      click_daily_max_amount_override: blankToNull(e.click_daily_max_amount_override),
    });
    toast.success('บันทึกแล้ว');
    openDetail(res.data.data);
    await load();
  } catch (err) {
    toast.error(err.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function payout() {
  const amount = money(detail.value.summary.approved);
  const res = await swal.confirm({
    title: `บันทึกว่าโอน ฿${amount} แล้ว?`,
    text: 'ทำหลังโอนเงินจริงเท่านั้น — ทุกใบที่รอโอนจะเปลี่ยนเป็น "โอนแล้ว"',
    confirmText: 'บันทึก',
  });
  if (!res.isConfirmed || busy.value) return;
  busy.value = true;
  try {
    const body = new FormData();
    if (payForm.value.reference) body.append('reference', payForm.value.reference);
    if (payForm.value.slip) body.append('slip', payForm.value.slip);
    const r = await api.post(`/admin/partners/${detail.value.id}/payouts`, body);
    toast.success(r.data?.message || 'บันทึกแล้ว');
    if (slipInput.value) slipInput.value.value = '';
    openDetail(r.data.data.partner);
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function clearFlag(c) {
  if (busy.value) return;
  busy.value = true;
  try {
    const res = await api.post(`/admin/partner-commissions/${c.id}/clear-flag`);
    toast.success(res.data.message || 'ยืนยันแล้ว');
    await open(detail.value);
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function rejectWithdrawal() {
  const w = pendingWithdrawal.value;
  if (!w) return;
  const res = await swal.confirm({
    input: 'text',
    title: 'แจ้งพาร์ทเนอร์ว่ายังโอนไม่ได้?',
    text: 'พาร์ทเนอร์จะเห็นเหตุผลนี้ ยอดของเขายังอยู่ แก้แล้วขอใหม่ได้',
    inputPlaceholder: 'เช่น ชื่อบัญชีไม่ตรงกับชื่อพาร์ทเนอร์',
    confirmText: 'แจ้งกลับ',
  });
  if (!res.isConfirmed || !String(res.value || '').trim() || busy.value) return;
  busy.value = true;
  try {
    const r = await api.post(`/admin/partner-withdrawals/${w.id}/reject`, { reason: res.value });
    toast.success(r.data?.message || 'แจ้งแล้ว');
    openDetail(r.data.data.partner);
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function voidCommission(c) {
  const res = await swal.confirm({
    input: 'text',
    title: `ตัดคอมมิชชันของ ${c.booking_ref}?`,
    text: 'พาร์ทเนอร์จะเห็นเหตุผลนี้',
    inputPlaceholder: 'เช่น จองให้คนในบ้านเพื่อเอาคอมมิชชัน',
    confirmText: 'ตัดทิ้ง',
  });
  if (!res.isConfirmed || !String(res.value || '').trim() || busy.value) return;
  busy.value = true;
  try {
    await api.post(`/admin/partner-commissions/${c.id}/void`, { reason: res.value });
    toast.success('ตัดคอมมิชชันแล้ว');
    await open(detail.value);
    await load();
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    busy.value = false;
  }
}

async function copy(text) {
  try {
    await navigator.clipboard.writeText(text);
    toast.success('คัดลอกแล้ว');
  } catch {
    toast.error('คัดลอกไม่สำเร็จ');
  }
}

onMounted(() => {
  load();
  loadAppPending();
  loadRewardsHeld();
});
</script>

<style scoped>
.pt-page { display: flex; flex-direction: column; gap: 16px; }
.pt-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.pt-head h2 { margin: 0; font-size: 20px; font-weight: 800; color: #1f2937; }
.pt-head h2 i { color: #2D7A4F; margin-right: 6px; }
.sub { margin: 4px 0 0; font-size: 13px; color: #6b7280; max-width: 720px; }

.tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(200px, 100%), 1fr)); gap: 12px; }
.tile { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 14px; display: flex; flex-direction: column; gap: 2px; }
.tile-label { font-size: 12px; font-weight: 700; color: #6b7280; }
.tile b { font-size: 20px; color: #111827; }
.tile-note { font-size: 11.5px; color: #9ca3af; }

.panel { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 16px; display: flex; flex-direction: column; gap: 10px; }
.panel :deep(.field-row), .edit-box :deep(.field-row), .pay-box .field-row { display: flex; gap: 12px; flex-wrap: wrap; }
.field, :deep(.field) { display: flex; flex-direction: column; gap: 4px; flex: 1; min-width: min(200px, 100%); }
.field label, :deep(.field label) { font-size: 12px; font-weight: 700; color: #6b7280; }
.input, :deep(.input) { width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 9px 12px; font-size: 14px; outline: none; font-family: inherit; background: #fff; box-sizing: border-box; }
.input:focus, :deep(.input:focus) { border-color: #2D7A4F; }
.code-input { text-transform: uppercase; letter-spacing: 1px; }
.hint { margin: 0; font-size: 12.5px; color: #6b7280; }
.picked { display: flex; justify-content: space-between; align-items: center; gap: 8px; background: #ecfdf5; border-radius: 10px; padding: 8px 12px; font-size: 14px; }
.candidates { display: flex; flex-direction: column; border: 1px solid #e5e7eb; border-radius: 10px; overflow: hidden; }
.candidate { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; text-align: left; font-family: inherit; font-size: 13.5px; background: #fff; border: none; border-bottom: 1px solid #f3f4f6; padding: 9px 12px; cursor: pointer; }
.candidate:hover:not(:disabled) { background: #f9fafb; }
.candidate:disabled { opacity: 0.55; cursor: not-allowed; }
.candidate span { color: #6b7280; }

.primary-btn { border: none; background: #2D7A4F; color: #fff; border-radius: 10px; padding: 10px 16px; font-size: 14px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; align-self: flex-start; }
.primary-btn:disabled { background: #cbd5e1; cursor: not-allowed; }
.ghost-btn { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 10px; padding: 10px 14px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; font-family: inherit; }
.ghost-btn.danger:hover { color: #dc2626; border-color: #fecaca; background: #fef2f2; }
.primary-btn.sm, .ghost-btn.sm { padding: 7px 12px; font-size: 13px; }
.ghost-btn.xs { padding: 4px 9px; font-size: 12px; border-radius: 8px; }

.toolbar { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; justify-content: space-between; }
.search { max-width: 320px; }
.tabs { display: flex; gap: 8px; flex-wrap: wrap; }
.tab { border: 1px solid #e5e7eb; background: #fff; color: #4b5563; border-radius: 999px; padding: 7px 14px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit; }
.tab.active { background: #ecfdf5; border-color: #2D7A4F; color: #2D7A4F; }

.empty-hint { padding: 32px 16px; color: #9ca3af; font-size: 13px; text-align: center; background: #fff; border-radius: 14px; border: 1px solid #e5e7eb; }
.empty-hint.sm { padding: 14px; }

.list { display: flex; flex-direction: column; gap: 8px; }
.row { text-align: left; font-family: inherit; background: #fff; border: 1px solid #e9edf0; border-radius: 12px; padding: 12px 14px; cursor: pointer; display: grid; grid-template-columns: 1fr auto; gap: 4px 16px; }
.row:hover, .row.selected { border-color: #2D7A4F; }
.row-main { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.code { font-weight: 800; letter-spacing: 1px; color: #111827; }
.name { color: #374151; }
.row-sub { grid-column: 1; font-size: 13px; color: #6b7280; }
.row-amount { grid-column: 2; grid-row: 1 / span 2; display: flex; flex-direction: column; align-items: flex-end; font-size: 12px; color: #6b7280; }
.row-amount b { font-size: 16px; color: #111827; }
b.due { color: #2D7A4F; }

.badge { font-size: 11.5px; font-weight: 800; border-radius: 999px; padding: 2px 9px; background: #f3f4f6; color: #4b5563; white-space: nowrap; }
.badge.active, .badge.approved { background: #ecfdf5; color: #2D7A4F; }
.badge.paused, .badge.void { background: #f3f4f6; color: #9ca3af; }
.badge.pending { background: #fff7ed; color: #c2410c; }
.badge.paid { background: #eff6ff; color: #2563eb; }
.badge.rate { background: #f5f3ff; color: #6d28d9; }
.badge.warn { background: #fef2f2; color: #b91c1c; }
.badge.creator { background: #fffbeb; color: #a16207; }
.tab-count { margin-left: 4px; background: #dc2626; color: #fff; border-radius: 999px; padding: 0 6px; font-size: 11px; }
.badge.ask { background: #ecfdf5; color: #047857; }
.ask-box { display: flex; flex-direction: column; gap: 6px; align-items: flex-start; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 12px; padding: 12px 14px; margin-bottom: 12px; }
.ask-box b { color: #065f46; font-size: 14px; }
.due-banner { background: #ecfdf5; color: #065f46; border-radius: 12px; padding: 10px 14px; font-size: 13px; font-weight: 600; margin: 0 0 12px; }
.account-line { color: #065f46; font-weight: 600; }
.flag-note { margin-top: 6px; padding: 6px 8px; border-radius: 8px; background: #fef2f2; color: #b91c1c; font-size: 12px; font-weight: 600; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.flag-hint { font-weight: 400; }
.warn-text { color: #b91c1c; }

.overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.35); z-index: 60; display: flex; justify-content: flex-end; }
.drawer { width: min(620px, 100%); height: 100%; overflow-y: auto; background: #fff; padding: 20px; display: flex; flex-direction: column; gap: 14px; box-sizing: border-box; }
.drawer-head { display: flex; justify-content: space-between; align-items: flex-start; }
.drawer-head h3 { margin: 0 0 4px; font-size: 18px; font-weight: 800; }
.drawer-head .code { margin-right: 8px; }
.drawer h4 { margin: 6px 0 0; font-size: 14px; font-weight: 800; color: #374151; }
.kv { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.kv div { display: flex; flex-direction: column; gap: 2px; font-size: 13px; min-width: 0; overflow-wrap: anywhere; }
.kv span { color: #6b7280; font-size: 12px; font-weight: 700; }
.message { margin: 0; background: #f9fafb; border-radius: 10px; padding: 10px 12px; font-size: 13.5px; color: #374151; }
.share { display: flex; gap: 8px; flex-wrap: wrap; }
.share .input { flex: 1; min-width: 200px; }
.pay-box { display: flex; flex-direction: column; gap: 8px; background: #ecfdf5; border: 1px solid #bbf7d0; border-radius: 12px; padding: 12px; }
.pay-box .input { flex: 1; min-width: 180px; }
.edit-box { border: 1px solid #e5e7eb; border-radius: 12px; padding: 10px 12px; display: flex; flex-direction: column; gap: 10px; }
.edit-box summary { cursor: pointer; font-weight: 800; font-size: 13.5px; color: #374151; }
.edit-box[open] > *:not(summary) { margin-top: 10px; }
.check { display: flex; gap: 8px; align-items: center; font-size: 13px; color: #374151; }

.ledger { width: 100%; border-collapse: collapse; font-size: 13px; }
.ledger td, .ledger th { padding: 8px 4px; border-bottom: 1px solid #f3f4f6; vertical-align: top; text-align: left; }
.ledger th { font-size: 12px; color: #6b7280; border-bottom-color: #e5e7eb; }
.ledger .num { text-align: right; white-space: nowrap; }
.ledger .neg { color: #b91c1c; }
.ledger .pos { color: #2D7A4F; }
.ledger .note { font-size: 12px; color: #6b7280; }

.link-stats { display: flex; flex-direction: column; gap: 10px; border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px; }
.ls-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
.ls-head h4 { margin: 0; }
.ls-head .tab { padding: 4px 10px; font-size: 12px; }
.funnel { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
.funnel div { display: flex; flex-direction: column; gap: 1px; background: #f9fafb; border-radius: 10px; padding: 8px 10px; min-width: 0; }
.funnel span { font-size: 11.5px; font-weight: 700; color: #6b7280; }
.funnel b { font-size: 20px; color: #111827; }
.funnel small { font-size: 11px; color: #9ca3af; }
.pos { color: #2D7A4F; }

@media (max-width: 640px) {
  .funnel { grid-template-columns: 1fr 1fr; }
  .kv { grid-template-columns: 1fr; }
  .row { grid-template-columns: 1fr; }
  .row-amount { grid-column: 1; grid-row: auto; align-items: flex-start; flex-direction: row; gap: 8px; flex-wrap: wrap; }
}
</style>
