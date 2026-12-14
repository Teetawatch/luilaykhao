<template>
  <div class="min-h-screen bg-[var(--color-sand)] pb-16 sm:pb-32 font-anuphan">
    <PageHeader
      title="พาร์ทเนอร์ช่วยขาย"
      subtitle="แชร์ลิงก์ของคุณ ลูกค้าจองและจ่ายเงินกับเราโดยตรง คุณได้ค่าคอมเมื่อทริปเดินทางจริง"
      :crumbs="[{ to: '/profile', label: 'บัญชีของฉัน' }]"
      container="max-w-2xl px-4 sm:px-6"
    />
    <div class="max-w-2xl mx-auto px-4 sm:px-6 pt-6 sm:pt-8">

      <div v-if="loading" class="flex justify-center py-14 sm:py-24">
        <div class="w-10 h-10 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
      </div>

      <!-- ยังไม่เป็นพาร์ทเนอร์ = หน้าชวนสมัคร (อ่านได้โดยไม่ล็อกอิน) -->
      <PartnerApplyPanel v-else-if="!data" />

      <template v-else>
        <div v-if="data.status !== 'active'" class="mb-4 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm font-bold text-amber-800">
          บัญชีพาร์ทเนอร์หยุดชั่วคราว — ลิงก์ยังเปิดได้ แต่ใบจองใหม่จะไม่นับคอม ใบเดิมได้คอมตามปกติ
        </div>

        <!-- โค้ดและลิงก์ -->
        <div class="bg-gradient-to-br from-[#4c1d95] to-[#7c3aed] rounded-[24px] p-7 text-white mb-5 relative overflow-hidden">
          <div class="absolute -right-8 -top-8 w-32 h-32 rounded-full bg-white/10"></div>
          <p class="text-white/80 text-xs font-bold uppercase tracking-wider mb-2">{{ data.kind === 'creator' ? 'โค้ดครีเอเตอร์' : 'โค้ดพาร์ทเนอร์' }} · คอม {{ data.rate_label }}</p>
          <div class="flex items-center gap-3 mb-5">
            <span class="text-3xl font-black tracking-widest">{{ data.code }}</span>
            <button class="w-9 h-9 rounded-full bg-white/20 hover:bg-white/30 flex items-center justify-center transition" @click="copy(data.code, 'code')">
              <span class="material-symbols-rounded text-[18px]">{{ copied === 'code' ? 'check' : 'content_copy' }}</span>
            </button>
          </div>
          <div class="flex gap-2.5 flex-wrap">
            <button class="flex-1 min-w-[130px] bg-white text-[#4c1d95] py-2.5 px-4 rounded-full font-extrabold text-sm hover:bg-white/90 transition flex items-center justify-center gap-1.5" @click="share">
              <span class="material-symbols-rounded text-[18px]">share</span> แชร์ลิงก์
            </button>
            <button class="bg-white/20 hover:bg-white/30 text-white py-2.5 px-4 rounded-full font-bold text-sm transition flex items-center justify-center gap-1.5" @click="copy(data.share_url, 'url'); logShare('copy')">
              <span class="material-symbols-rounded text-[18px]">{{ copied === 'url' ? 'check' : 'link' }}</span> ลิงก์เว็บ
            </button>
            <button v-if="data.liff_url" class="bg-white/20 hover:bg-white/30 text-white py-2.5 px-4 rounded-full font-bold text-sm transition flex items-center justify-center gap-1.5" @click="copy(data.liff_url, 'liff'); logShare('line')">
              <span class="material-symbols-rounded text-[18px]">{{ copied === 'liff' ? 'check' : 'chat' }}</span> ลิงก์ LINE
            </button>
          </div>
        </div>

        <!-- ผลของลิงก์: แชร์ → ถูกวาง → คนกด → จอง (App\Services\PartnerLinkTracker) -->
        <div class="bg-white rounded-[20px] border border-[#E8EEEF] p-5 mb-5">
          <div class="flex items-center justify-between gap-3 mb-4">
            <div class="min-w-0">
              <p class="font-bold text-[#1a1c1c] text-sm">ลิงก์ของคุณได้ผลแค่ไหน</p>
              <p class="text-xs text-[#889696]">นับคนจริง ไม่นับบอท ไม่นับตอนคุณกดเอง</p>
            </div>
            <div class="flex shrink-0 gap-1 rounded-full bg-[#F1F4F4] p-1">
              <button
                v-for="d in [7, 30, 90]"
                :key="d"
                class="rounded-full px-3 py-1 text-xs font-bold transition"
                :class="days === d ? 'bg-white text-[#4c1d95] shadow-sm' : 'text-[#505E5E]'"
                @click="setDays(d)"
              >{{ d }} วัน</button>
            </div>
          </div>

          <div v-if="statsLoading && !stats" class="py-8 text-center text-sm text-[#889696]">กำลังโหลด...</div>
          <template v-else-if="stats">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
              <div v-for="step in funnelSteps" :key="step.key" class="rounded-2xl bg-[#F8F7FD] p-3">
                <div class="flex items-center gap-1.5 text-[#4c1d95]">
                  <span class="material-symbols-rounded text-[18px]">{{ step.icon }}</span>
                  <span class="text-[11px] font-bold text-[#505E5E]">{{ step.label }}</span>
                </div>
                <p class="mt-1 text-2xl font-black text-[#1a1c1c]">{{ step.value.toLocaleString() }}</p>
                <p class="text-[11px] leading-snug text-[#889696]">{{ step.hint }}</p>
              </div>
            </div>

            <p class="mt-3 text-xs text-[#505E5E]">
              <template v-if="stats.funnel.conversion !== null">คนกด 100 คน จองประมาณ <b class="text-[#1a1c1c]">{{ stats.funnel.conversion }}</b> คน · </template>
              ยืนยันแล้ว {{ stats.funnel.confirmed }} ใบ ({{ stats.funnel.seats }} ที่นั่ง) · ค่าคอมจากช่วงนี้ <b class="text-[#1a1c1c]">฿{{ money(stats.funnel.commission) }}</b>
            </p>
            <p v-if="stats.clicks_detail.self || stats.clicks_detail.suspect" class="mt-1 text-[11px] text-[#889696]">
              ไม่นับ: <template v-if="stats.clicks_detail.self">คุณเปิดลิงก์เอง {{ stats.clicks_detail.self }} ครั้ง</template>
              <template v-if="stats.clicks_detail.self && stats.clicks_detail.suspect"> · </template>
              <template v-if="stats.clicks_detail.suspect">คลิกซ้ำจากที่เดียวกันผิดปกติ {{ stats.clicks_detail.suspect }} ครั้ง</template>
            </p>

            <!-- คนกดรายวัน -->
            <div class="mt-4">
              <div class="flex items-baseline justify-between">
                <p class="text-xs font-bold text-[#505E5E]">คนกดลิงก์รายวัน</p>
                <p class="text-[11px] text-[#889696] h-4">{{ hoverDay ? `${thaiDate(hoverDay.date)} · กด ${hoverDay.clicks} คน${hoverDay.bookings ? ` · จอง ${hoverDay.bookings} ใบ` : ''}` : '' }}</p>
              </div>
              <div class="mt-2 flex h-24 items-end gap-[2px] border-b border-[#E8EEEF]" @mouseleave="hoverDay = null">
                <div
                  v-for="d in stats.daily"
                  :key="d.date"
                  class="group relative flex h-full flex-1 cursor-default items-end"
                  :title="`${thaiDate(d.date)}: กด ${d.clicks} คน · จอง ${d.bookings} ใบ`"
                  @mouseenter="hoverDay = d"
                  @click="hoverDay = d"
                >
                  <div
                    class="w-full rounded-t-[4px] transition-colors"
                    :class="hoverDay?.date === d.date ? 'bg-[#4c1d95]' : 'bg-[#7c3aed]'"
                    :style="{ height: d.clicks ? `${Math.max(4, (d.clicks / maxDaily) * 100)}%` : '0' }"
                  ></div>
                  <span v-if="d.bookings" class="absolute -bottom-3 left-1/2 h-1.5 w-1.5 -translate-x-1/2 rounded-full bg-[#1a1c1c]"></span>
                </div>
              </div>
              <div class="mt-3 flex justify-between text-[10px] text-[#889696]">
                <span>{{ thaiDate(stats.from) }}</span>
                <span v-if="stats.daily.some((d) => d.bookings)" class="flex items-center gap-1"><span class="h-1.5 w-1.5 rounded-full bg-[#1a1c1c]"></span>วันที่มีคนจอง</span>
                <span>วันนี้</span>
              </div>
            </div>

            <!-- ที่มา -->
            <div v-if="stats.platforms.length" class="mt-5">
              <p class="text-xs font-bold text-[#505E5E] mb-2">คนกดมาจากไหน</p>
              <div v-for="p in stats.platforms" :key="p.platform" class="mb-2 last:mb-0">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-bold text-[#1a1c1c]">{{ p.label }}</span>
                  <span class="text-[#505E5E]">กด {{ p.clicks }} คน<template v-if="p.previews"> · พบลิงก์ถูกวาง {{ p.previews }}</template><template v-if="p.shares"> · คุณแชร์ {{ p.shares }}</template></span>
                </div>
                <div class="mt-1 h-1.5 rounded-full bg-[#F1F4F4]">
                  <div class="h-1.5 rounded-full bg-[#7c3aed]" :style="{ width: `${maxPlatform ? (p.clicks / maxPlatform) * 100 : 0}%` }"></div>
                </div>
              </div>
            </div>

            <div v-if="stats.seen_in.length" class="mt-4 rounded-2xl bg-[#F0FDF4] p-3 text-xs text-green-800">
              <p class="font-bold">ลิงก์ของคุณถูกวางใน{{ stats.seen_in.map((x) => x.label).join(', ') }} จริง</p>
              <p class="mt-0.5 text-green-700">ระบบเห็นแอปเหล่านี้มาดึงพรีวิวลิงก์ ครั้งแรก {{ thaiDateTime(stats.seen_in[0].first_at) }}</p>
            </div>
          </template>
        </div>

        <!-- ลิงก์แยกตามที่โพสต์ -->
        <div class="bg-white rounded-[20px] border border-[#E8EEEF] p-5 mb-5">
          <p class="font-bold text-[#1a1c1c] text-sm mb-1">สร้างลิงก์สำหรับโพสต์</p>
          <p class="text-xs text-[#889696] mb-3">ทำลิงก์คนละอันสำหรับแต่ละทริป/กลุ่ม/เพจ จะรู้ว่าที่ไหนมีคนกดและจองจริง</p>
          <PartnerLinkBuilder @created="loadStats" />

          <div v-if="stats?.links?.length" class="mt-4 divide-y divide-[#F1F4F4]">
            <div v-for="l in stats.links" :key="l.id || 'main'" class="py-3">
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="truncate text-sm font-bold text-[#1a1c1c]">{{ l.id ? (l.label || l.trip_title || 'ลิงก์ติดตาม') : 'ลิงก์หลัก' }}<span v-if="l.archived" class="ml-1 text-[11px] font-normal text-[#889696]">(เอาออกแล้ว)</span></p>
                  <p class="truncate text-[11px] text-[#889696]">{{ l.id && l.label && l.trip_title && !l.label.includes(l.trip_title) ? `${l.trip_title} · ` : '' }}{{ l.short_url || l.url }}</p>
                </div>
                <button v-if="l.id && !l.archived" class="shrink-0 text-[#889696] hover:text-red-500" title="เอาออกจากรายการ" @click="archiveLink(l)">
                  <span class="material-symbols-rounded text-[18px]">delete</span>
                </button>
              </div>
              <div class="mt-1.5 flex flex-wrap gap-1.5 text-[11px] font-bold">
                <span class="rounded-full bg-[#F1F4F4] px-2 py-0.5 text-[#505E5E]">แชร์ {{ l.shares }}</span>
                <span class="rounded-full bg-[#F1F4F4] px-2 py-0.5 text-[#505E5E]">ถูกวาง {{ l.previews }}</span>
                <span class="rounded-full bg-[#f5f3ff] px-2 py-0.5 text-[#4c1d95]">กด {{ l.clicks }} คน</span>
                <span v-if="l.qualified" class="rounded-full bg-[#f5f3ff] px-2 py-0.5 text-[#6d28d9]">ดูจริง {{ l.qualified }}</span>
                <span class="rounded-full px-2 py-0.5" :class="l.bookings ? 'bg-green-50 text-green-700' : 'bg-[#F1F4F4] text-[#505E5E]'">จอง {{ l.bookings }}<template v-if="l.bookings"> (ยืนยัน {{ l.confirmed }})</template></span>
              </div>
              <div v-if="!l.archived" class="mt-2 flex flex-wrap gap-1.5">
                <button class="rounded-full border border-[#E8EEEF] px-3 py-1 text-xs font-bold text-[#1a1c1c]" @click="copyLink(l)">
                  {{ copied === `link-${l.id}` ? 'คัดลอกแล้ว' : 'คัดลอก' }}
                </button>
                <button class="rounded-full border border-[#E8EEEF] px-3 py-1 text-xs font-bold text-[#06C755]" @click="shareTo('line', l)">LINE</button>
                <button class="rounded-full border border-[#E8EEEF] px-3 py-1 text-xs font-bold text-[#1877F2]" @click="shareTo('facebook', l)">Facebook</button>
              </div>
            </div>
          </div>
        </div>

        <!-- แคมเปญที่ใช้กับคุณตอนนี้ (Creator Partner เฟส 3) -->
        <div v-if="data.campaigns?.length" class="mb-5 rounded-[20px] border border-[#d9f2e3] bg-[#f2fbf6] p-5">
          <p class="mb-3 flex items-center gap-2 text-sm font-black text-[#1a1c1c]">
            <span class="material-symbols-rounded text-[20px] text-[#2D7A4F]">campaign</span> แคมเปญตอนนี้
          </p>
          <div v-for="c in data.campaigns" :key="c.id" class="border-t border-[#d9f2e3] py-3 first:border-0 first:pt-0 last:pb-0">
            <p class="text-sm font-bold text-[#1a1c1c]">{{ c.name }}</p>
            <div class="mt-1.5 flex flex-wrap gap-1.5">
              <span v-if="c.click_multiplier > 1" class="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold text-[#2D7A4F]">ค่าคลิก ×{{ c.click_multiplier }}</span>
              <span v-if="c.booking_bonus > 0" class="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold text-[#2D7A4F]">โบนัส ฿{{ money(c.booking_bonus) }} ต่อใบจอง</span>
              <span class="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold text-[#505E5E]">ถึง {{ thaiDate(c.ends_on) }}</span>
            </div>
            <p class="mt-1.5 text-xs text-[#505E5E]">
              {{ c.trips ? 'เฉพาะทริป: ' + c.trips.map((t) => t.title).join(', ') : 'ทุกทริป' }}
            </p>
            <p v-if="c.note" class="mt-1 text-xs text-[#505E5E]">{{ c.note }}</p>
          </div>
          <p class="mt-3 text-[11px] text-[#889696]">โบนัสต่อใบจองได้เมื่อลูกค้าเดินทางจริงและจ่ายครบ · แคมเปญหมดงบก่อนกำหนดได้</p>
        </div>

        <!-- รายได้ + ถอนเงิน (Creator Partner เฟส 2) -->
        <PartnerEarningsPanel ref="earningsPanel" :partner="data" class="mb-5" />
        <PartnerWithdrawCard
          v-if="data.withdrawal"
          :state="data.withdrawal"
          :account="data.payout_account"
          class="mb-5"
          @updated="(w) => { data.withdrawal = w; }"
          @edit-account="openAccount"
        />
        <p class="text-center text-xs text-[#889696] -mt-2 mb-5">ขายได้ทั้งหมด {{ data.summary.bookings }} ใบจอง · {{ data.summary.seats }} ที่นั่ง</p>

        <!-- เอกสารรับเงิน: บัญชี + บัตรประชาชน + หน้าสมุดบัญชี + กติกา (พาร์ทเนอร์ช่วยขาย — เจ้าของสั่ง 2026-12-14) -->
        <div v-if="data.documents?.required" ref="accountCard" class="bg-white rounded-[20px] border p-5 mb-5" :class="data.documents.complete ? 'border-[#E8EEEF]' : 'border-amber-300'">
          <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
              <p class="font-bold text-[#1a1c1c] text-sm">เอกสารรับเงิน</p>
              <p v-if="data.payout_account" class="text-sm text-[#505E5E] truncate">
                {{ data.payout_account.bank }} {{ data.payout_account.number_masked }} · {{ data.payout_account.name }}
              </p>
              <p class="mt-1 flex flex-wrap gap-x-3 text-xs" :class="data.documents.complete ? 'text-[#505E5E]' : 'font-bold text-amber-700'">
                <span>{{ data.documents.id_card ? '✓' : '✗' }} บัตรประชาชน</span>
                <span>{{ data.documents.bank_book ? '✓' : '✗' }} หน้าสมุดบัญชี</span>
                <span v-if="!data.documents.terms_current">• ยังไม่ได้ยอมรับกติกาฉบับล่าสุด</span>
              </p>
              <p v-if="!data.documents.complete" class="mt-1 text-xs text-[#505E5E]">ส่งให้ครบก่อนขอถอนเงิน · บัญชีต้องเป็นชื่อเดียวกับบัตรประชาชน</p>
            </div>
            <button class="shrink-0 rounded-full border border-[#E8EEEF] px-4 py-2 text-sm font-bold text-[#1a1c1c]" @click="toggleDocs">
              {{ editingAccount ? 'ปิด' : (data.documents.complete ? 'เปลี่ยน' : 'ส่งเอกสาร') }}
            </button>
          </div>
          <form v-if="editingAccount" class="mt-4 space-y-3" @submit.prevent="saveDocuments">
            <div class="grid gap-2 sm:grid-cols-3">
              <input v-model="account.bank" required maxlength="60" placeholder="ธนาคาร เช่น กสิกรไทย" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[#7c3aed]" />
              <input v-model="account.number" required maxlength="30" inputmode="numeric" placeholder="เลขบัญชี" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[#7c3aed]" />
              <input v-model="account.name" required maxlength="100" placeholder="ชื่อบัญชี (ตรงกับบัตร)" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[#7c3aed]" />
            </div>
            <PartnerDocumentPicker
              ref="docPicker"
              v-model="docFiles"
              :has="{ id_card: data.documents.id_card, bank_book: data.documents.bank_book }"
              :need-new-bank-book="accountChanged"
            />
            <div class="rounded-2xl bg-[#F1F4F4] p-4">
              <p class="text-sm font-bold text-[#1a1c1c]">กติกาพาร์ทเนอร์</p>
              <ul class="mt-2 space-y-1.5 text-xs text-[#505E5E]">
                <li v-for="t in data.terms.items" :key="t" class="flex gap-2"><span class="text-[#7c3aed]">•</span>{{ t }}</li>
              </ul>
              <label class="mt-3 flex items-start gap-2 text-sm text-[#1a1c1c]">
                <input v-model="acceptTerms" type="checkbox" class="mt-1" />
                <span>ฉันอ่านและยอมรับกติกาพาร์ทเนอร์ รวมถึงขั้นต่ำการถอนเงิน ฿{{ money(data.terms.minimum_payout) }}</span>
              </label>
              <p class="mt-1 text-[11px] text-[#889696]">กติกาฉบับ {{ data.terms.version }}</p>
            </div>
            <button type="submit" :disabled="saving || !acceptTerms" class="w-full rounded-xl bg-[#4c1d95] py-3 text-sm font-bold text-white disabled:opacity-50">
              {{ saving ? 'กำลังส่ง...' : 'บันทึกเอกสาร' }}
            </button>
          </form>
        </div>

        <!-- บัญชีรับเงิน (ครีเอเตอร์ — ไม่บังคับเอกสาร) -->
        <div v-else ref="accountCard" class="bg-white rounded-[20px] border border-[#E8EEEF] p-5 mb-5">
          <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
              <p class="font-bold text-[#1a1c1c] text-sm">บัญชีรับค่าคอม</p>
              <p v-if="data.payout_account" class="text-sm text-[#505E5E] truncate">
                {{ data.payout_account.bank }} {{ data.payout_account.number_masked }} · {{ data.payout_account.name }}
              </p>
              <p v-else class="text-sm font-bold text-red-500">ยังไม่ได้ใส่ — ใส่ไว้เพื่อให้ทีมงานโอนได้</p>
            </div>
            <button class="shrink-0 rounded-full border border-[#E8EEEF] px-4 py-2 text-sm font-bold text-[#1a1c1c]" @click="editingAccount = !editingAccount">
              {{ editingAccount ? 'ปิด' : (data.payout_account ? 'แก้ไข' : 'ใส่บัญชี') }}
            </button>
          </div>
          <form v-if="editingAccount" class="mt-4 space-y-2" @submit.prevent="saveAccount">
            <input v-model="account.bank" required maxlength="60" placeholder="ธนาคาร เช่น กสิกรไทย" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[#7c3aed]" />
            <input v-model="account.number" required maxlength="30" placeholder="เลขบัญชี หรือพร้อมเพย์" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[#7c3aed]" />
            <input v-model="account.name" required maxlength="100" placeholder="ชื่อบัญชี" class="w-full rounded-xl border-2 border-gray-200 px-4 py-2.5 text-sm outline-none focus:border-[#7c3aed]" />
            <button type="submit" :disabled="saving" class="w-full rounded-xl bg-[#4c1d95] py-3 text-sm font-bold text-white disabled:opacity-50">บันทึก</button>
          </form>
        </div>

        <!-- รายการคอม -->
        <div class="bg-white rounded-[20px] border border-[#E8EEEF] p-5 mb-5">
          <div class="mb-3 flex gap-2 overflow-x-auto">
            <button
              v-for="t in tabs"
              :key="t.key || 'all'"
              class="shrink-0 rounded-full border px-3.5 py-1.5 text-xs font-bold"
              :class="filter === t.key ? 'border-[#7c3aed] bg-[#f5f3ff] text-[#4c1d95]' : 'border-[#E8EEEF] text-[#505E5E]'"
              @click="setFilter(t.key)"
            >{{ t.label }}</button>
          </div>
          <p v-if="!rows.length && !rowsLoading" class="py-6 text-center text-sm text-[#889696]">ยังไม่มีรายการ</p>
          <div v-for="c in rows" :key="c.id" class="flex items-start justify-between gap-3 border-b border-[#F1F4F4] py-3 last:border-0">
            <div class="min-w-0">
              <p class="truncate text-sm font-bold text-[#1a1c1c]">{{ c.trip_title || 'ทริป' }}</p>
              <p v-if="c.type === 'campaign_bonus'" class="text-xs text-[#889696]">โบนัสแคมเปญ · {{ c.booking_ref }}</p>
              <p v-else-if="c.type === 'bonus'" class="text-xs text-[#889696]">
                โบนัสโพสต์ที่ทีมงานคัดเลือก · <router-link :to="`/feed/${c.trip_post_id}`" v-if="c.trip_post_id" class="font-bold text-[#7c3aed]">ดูโพสต์</router-link>
              </p>
              <p v-else class="text-xs text-[#889696]">{{ thaiDate(c.departure_date) }} · {{ c.seats }} ที่นั่ง · {{ c.booking_ref }}<template v-if="c.trip_post_id"> · จองจากโพสต์</template></p>
              <p v-if="c.void_reason" class="text-xs text-[#889696]">{{ c.void_reason }}</p>
            </div>
            <div class="shrink-0 text-right">
              <p class="text-sm font-black" :class="c.amount < 0 ? 'text-red-600' : 'text-[#1a1c1c]'">฿{{ money(c.amount) }}</p>
              <span class="inline-block rounded-full px-2 py-0.5 text-[11px] font-bold" :class="badgeClass(c)">{{ statusLabel(c) }}</span>
            </div>
          </div>
          <button v-if="hasMore" :disabled="rowsLoading" class="mt-3 w-full rounded-xl border border-[#E8EEEF] py-2.5 text-sm font-bold text-[#505E5E]" @click="loadRows(page + 1)">
            {{ rowsLoading ? 'กำลังโหลด...' : 'ดูเพิ่ม' }}
          </button>
        </div>

        <!-- กติกา -->
        <div class="bg-white rounded-[20px] border border-[#E8EEEF] p-5">
          <p class="mb-2 font-bold text-[#1a1c1c] text-sm">กติกาค่าคอม</p>
          <ul class="space-y-1.5 text-xs text-[#505E5E]">
            <li v-for="rule in data.rules" :key="rule" class="flex gap-2"><span class="text-[#7c3aed]">•</span>{{ rule }}</li>
          </ul>
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { DATE_LOCALE } from '@/i18n';
import PageHeader from '../components/PageHeader.vue';
import PartnerApplyPanel from '../components/PartnerApplyPanel.vue';
import PartnerEarningsPanel from '../components/partner/PartnerEarningsPanel.vue';
import PartnerLinkBuilder from '../components/partner/PartnerLinkBuilder.vue';
import PartnerWithdrawCard from '../components/partner/PartnerWithdrawCard.vue';
import PartnerDocumentPicker from '../components/partner/PartnerDocumentPicker.vue';
import { useAuthStore } from '../stores/auth';
import { computed, onMounted, ref, watch } from 'vue';
import api from '../lib/axios';
import { useToast } from '../lib/toast';

// หน้าของพาร์ทเนอร์ช่วยขาย — ยอดทุกตัวมาจาก GET /partner (App\Services\PartnerService)

const toast = useToast();
const auth = useAuthStore();
const loading = ref(true);
const data = ref(null);
const copied = ref('');
const days = ref(30);
const stats = ref(null);
const statsLoading = ref(false);
const hoverDay = ref(null);
const earningsPanel = ref(null);
const accountCard = ref(null);
const editingAccount = ref(false);
const saving = ref(false);
const account = ref({ bank: '', number: '', name: '' });
const docFiles = ref({});
const docPicker = ref(null);
const acceptTerms = ref(false);

// เปลี่ยนเลข/ชื่อบัญชี = ต้องแนบหน้าสมุดบัญชีใหม่ (เทียบกับบัญชีที่บันทึกไว้แบบปิดเลข)
const accountChanged = computed(() => {
  const saved = data.value?.payout_account;
  if (!saved) return true;
  const digits = String(account.value.number || '').replace(/\D/g, '');
  return digits.slice(-4) !== String(saved.number_masked || '').slice(-4) || account.value.name.trim() !== (saved.name || '').trim();
});

const tabs = [
  { key: null, label: 'ทั้งหมด' },
  { key: 'pending', label: 'รอเดินทาง' },
  { key: 'approved', label: 'รอโอน' },
  { key: 'paid', label: 'โอนแล้ว' },
  { key: 'void', label: 'ไม่ได้คอม' },
];
const filter = ref(null);
const rows = ref([]);
const page = ref(1);
const hasMore = ref(false);
const rowsLoading = ref(false);

const money = (n) => Number(n || 0).toLocaleString(DATE_LOCALE, { maximumFractionDigits: 2 });

function thaiDate(d) {
  if (!d) return '';
  const date = new Date(`${d}T00:00:00`);
  return Number.isNaN(date.getTime()) ? d : date.toLocaleDateString(DATE_LOCALE, { day: 'numeric', month: 'short', year: '2-digit' });
}

const statusLabel = (c) => (c.type === 'clawback'
  ? 'หักคืน'
  : { pending: 'รอเดินทาง', approved: 'รอโอน', paid: 'โอนแล้ว', void: 'ไม่ได้คอม' }[c.status] || c.status);

const badgeClass = (c) => ({
  pending: 'bg-orange-50 text-orange-700',
  approved: 'bg-green-50 text-green-700',
  paid: 'bg-violet-50 text-violet-700',
  void: 'bg-gray-100 text-gray-500',
}[c.status] || 'bg-gray-100 text-gray-500');

function thaiDateTime(iso) {
  if (!iso) return '';
  const date = new Date(iso);
  return Number.isNaN(date.getTime()) ? '' : date.toLocaleString(DATE_LOCALE, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}

const funnelSteps = computed(() => {
  const f = stats.value?.funnel;
  if (!f) return [];
  return [
    { key: 'shares', icon: 'share', label: 'คุณกดแชร์', value: f.shares, hint: 'ครั้ง จากหน้านี้/แอป' },
    { key: 'previews', icon: 'forum', label: 'ลิงก์ถูกวาง', value: f.previews, hint: 'LINE/Facebook มาดึงพรีวิว' },
    { key: 'clicks', icon: 'ads_click', label: 'คนกดลิงก์', value: f.clicks, hint: 'คน (เปิดซ้ำวันเดียวกันนับครั้งเดียว)' },
    { key: 'bookings', icon: 'confirmation_number', label: 'จองแล้ว', value: f.bookings, hint: `ใบ · ยืนยันแล้ว ${f.confirmed} ใบ` },
  ];
});

const maxDaily = computed(() => Math.max(1, ...(stats.value?.daily || []).map((d) => d.clicks)));
const maxPlatform = computed(() => Math.max(0, ...(stats.value?.platforms || []).map((p) => p.clicks)));

async function loadStats() {
  statsLoading.value = true;
  try {
    const res = await api.get('/partner/stats', { params: { days: days.value } });
    stats.value = res.data.data;
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดผลของลิงก์ไม่สำเร็จ');
  } finally {
    statsLoading.value = false;
  }
}

function setDays(d) {
  if (days.value === d) return;
  days.value = d;
  hoverDay.value = null;
  loadStats();
}

// จดว่าพาร์ทเนอร์กดแชร์ — หลักฐานว่าตั้งใจแชร์ (ไม่รอผล)
function logShare(platform, link = null) {
  api.post('/partner/share', { platform, ...(link?.id ? { link_id: link.id } : {}) }).catch(() => {});
}

async function archiveLink(link) {
  if (!window.confirm('เอาลิงก์นี้ออกจากรายการ? คนที่กดลิงก์เดิมยังจองแล้วได้คอมตามปกติ')) return;
  try {
    await api.delete(`/partner/links/${link.id}`);
    await loadStats();
  } catch (e) {
    toast.error(e.response?.data?.message || 'ลบไม่สำเร็จ');
  }
}

function copyLink(link) {
  copy(link.short_url || link.url, `link-${link.id}`);
  logShare('copy', link);
}

function shareTo(platform, link) {
  const url = encodeURIComponent(link.short_url || link.url);
  const target = platform === 'line'
    ? `https://social-plugins.line.me/lineit/share?url=${url}`
    : `https://www.facebook.com/sharer/sharer.php?u=${url}`;
  window.open(target, '_blank', 'noopener,width=600,height=640');
  logShare(platform, link);
}

async function load() {
  loading.value = true;
  // ยังไม่ล็อกอิน = ไม่ใช่พาร์ทเนอร์แน่ ๆ — โชว์หน้าชวนสมัคร
  if (!auth.isLoggedIn) {
    data.value = null;
    loading.value = false;
    return;
  }
  try {
    const res = await api.get('/partner');
    data.value = res.data.data;
    if (data.value) await Promise.all([loadRows(1), loadStats()]);
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดข้อมูลไม่สำเร็จ');
  } finally {
    loading.value = false;
  }
}

async function loadRows(p) {
  rowsLoading.value = true;
  try {
    const params = { page: p };
    if (filter.value) params.status = filter.value;
    const res = await api.get('/partner/commissions', { params });
    rows.value = p === 1 ? res.data.data : [...rows.value, ...res.data.data];
    page.value = res.data.meta.current_page;
    hasMore.value = res.data.meta.current_page < res.data.meta.last_page;
  } catch (e) {
    toast.error(e.response?.data?.message || 'โหลดรายการไม่สำเร็จ');
  } finally {
    rowsLoading.value = false;
  }
}

function setFilter(key) {
  filter.value = key;
  loadRows(1);
}

function openAccount() {
  if (data.value?.documents?.required && !editingAccount.value) {
    toggleDocs();
  } else {
    editingAccount.value = true;
  }
  accountCard.value?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

function toggleDocs() {
  editingAccount.value = !editingAccount.value;
  if (!editingAccount.value) return;
  // เติมธนาคาร/ชื่อเดิมไว้ให้ (เลขบัญชีเต็มไม่ส่งกลับมา ต้องพิมพ์ใหม่)
  const saved = data.value?.payout_account;
  account.value = { bank: saved?.bank || '', number: '', name: saved?.name || '' };
  docFiles.value = {};
  acceptTerms.value = false;
}

async function saveDocuments() {
  const missing = docPicker.value?.missing() || [];
  if (missing.length) {
    toast.error('กรุณาแนบ' + missing.join(' และ'));
    return;
  }
  const fd = new FormData();
  for (const k of ['bank', 'number', 'name']) fd.append(k, account.value[k] || '');
  for (const key of ['id_card_image', 'bank_book_image']) {
    const file = docFiles.value[key];
    if (file) fd.append(key, file, file.name || `${key}.jpg`);
  }
  fd.append('accept_terms', '1');
  fd.append('terms_version', data.value.terms?.version || '');
  saving.value = true;
  try {
    const res = await api.post('/partner/documents', fd);
    Object.assign(data.value, {
      payout_account: res.data.data.payout_account,
      documents: res.data.data.documents,
      withdrawal: res.data.data.withdrawal,
    });
    docPicker.value?.clear();
    editingAccount.value = false;
    toast.success(res.data.message || 'บันทึกเอกสารแล้ว');
  } catch (e) {
    const errors = e.response?.data?.errors;
    toast.error((errors && Object.values(errors)[0]?.[0]) || e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    saving.value = false;
  }
}

async function saveAccount() {
  saving.value = true;
  try {
    const res = await api.put('/partner/payout-account', account.value);
    data.value.payout_account = res.data.data.payout_account;
    // มีบัญชีแล้ว ปุ่มขอถอนอาจกดได้ — ขอสถานะใหม่
    api.get('/partner').then((r) => { if (r.data.data) data.value.withdrawal = r.data.data.withdrawal; }).catch(() => {});
    editingAccount.value = false;
    account.value = { bank: '', number: '', name: '' };
    toast.success('บันทึกบัญชีรับเงินแล้ว');
  } catch (e) {
    toast.error(e.response?.data?.message || 'บันทึกไม่สำเร็จ');
  } finally {
    saving.value = false;
  }
}

async function copy(text, key) {
  try {
    await navigator.clipboard.writeText(text);
    copied.value = key;
    setTimeout(() => { if (copied.value === key) copied.value = ''; }, 2000);
  } catch {
    toast.error('คัดลอกไม่สำเร็จ');
  }
}

async function share() {
  const url = data.value.share_url;
  if (navigator.share) {
    try {
      await navigator.share({ title: 'ทริปเที่ยวกับลุยเลเขา', url });
      logShare('other');
      return;
    } catch {
      // ผู้ใช้กดยกเลิก
      return;
    }
  }
  copy(url, 'url');
  logShare('copy');
}

watch(() => auth.isLoggedIn, () => load());
onMounted(load);
</script>
