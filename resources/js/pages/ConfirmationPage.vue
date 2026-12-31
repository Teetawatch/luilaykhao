<template>
  <div class="cf-page min-h-screen bg-[var(--color-sand)] flex flex-col pt-4 sm:pt-8 pb-14 sm:pb-24 font-heavent">

    <!-- Loading -->
    <div v-if="loading" class="grow flex items-center justify-center">
      <div class="flex flex-col items-center gap-4">
        <div class="w-12 h-12 rounded-full border-4 border-accent/15 border-t-accent animate-spin"></div>
        <p class="text-sm font-bold text-gray-500">{{ $t('กำลังเตรียมข้อมูลการจอง...') }}</p>
      </div>
    </div>

    <main v-else-if="booking" class="grow px-4 sm:px-6">
      <div class="max-w-5xl mx-auto">

        <!-- ── สถานะการจอง ── -->
        <section class="cf-hero" :class="`cf-hero--${tone}`">
          <div class="flex flex-col items-center text-center">
            <img v-if="statusImage" :src="statusImage" alt=""
              class="w-28 h-28 sm:w-36 sm:h-36 object-contain animate-in zoom-in fade-in duration-500" />
            <span v-else class="cf-hero__icon material-symbols-rounded">info</span>
            <div class="min-w-0 max-w-xl mt-2">
              <span class="cf-status">
                <span class="material-symbols-rounded text-[16px]" style="font-variation-settings:'FILL' 1">{{ statusIcon }}</span>
                {{ statusLabel }}
              </span>
              <h1 class="cf-hero__title">{{ heroTitle }}</h1>
              <p class="cf-hero__text">{{ heroText }}</p>
            </div>
          </div>

          <div class="cf-hero__meta">
            <button type="button" class="cf-chip cf-chip--ref" :title="$t('คัดลอกรหัสการจอง')" @click="copyRef">
              <span class="text-gray-500 font-semibold">{{ $t('รหัสการจอง') }}</span>
              <span class="font-mono font-black text-gray-900 tracking-tight">{{ booking.booking_ref }}</span>
              <span class="material-symbols-rounded text-[16px] text-accent">{{ refCopied ? 'check' : 'content_copy' }}</span>
            </button>
            <span v-if="booking.schedule?.departure_date" class="cf-chip">
              <span class="material-symbols-rounded text-[16px] text-accent">calendar_today</span>
              {{ formatDate(booking.schedule.departure_date) }}
            </span>
            <span v-if="departureCountdown" class="cf-chip cf-chip--accent">
              <span class="material-symbols-rounded text-[16px]">hourglass_top</span>{{ departureCountdown }}
            </span>
          </div>

          <!-- ยังไม่จ่าย / สลิปไม่ผ่าน — ปุ่มชำระเงินอยู่ตรงนี้เลย ไม่ต้องไปหาในหน้าการจองของฉัน -->
          <div v-if="needsPayment" class="cf-hero__cta">
            <p class="text-[13px] font-semibold text-amber-900 flex items-center gap-1.5">
              <span class="material-symbols-rounded text-[18px]">timer</span>
              <template v-if="payCountdown">{{ $t('ชำระภายใน {time} ก่อนที่นั่งจะถูกปล่อยคืน', { time: payCountdown }) }}</template>
              <template v-else-if="slipRejected">{{ $t('สลิปไม่ผ่านการตรวจสอบ กรุณาส่งสลิปใหม่') }}</template>
              <template v-else>{{ $t('ชำระเงินเพื่อยืนยันที่นั่งของคุณ') }}</template>
            </p>
            <router-link :to="`/payment/${booking.booking_ref}`" data-buddy-avoid class="cf-btn cf-btn--pay cf-btn--auto">
              <span class="material-symbols-rounded text-[20px]" style="font-variation-settings:'FILL' 1">payments</span>
              {{ slipRejected ? $t('ส่งสลิปใหม่') : $t('ชำระเงิน') }}
            </router-link>
          </div>
        </section>

        <div class="flex flex-col gap-4 sm:gap-5 lg:grid lg:grid-cols-12 lg:items-start lg:gap-6 mt-4 sm:mt-6">

          <!-- ── คอลัมน์ขวา (มือถือขึ้นก่อน): ตั๋ว QR + ยอดเงิน + ขั้นตอนถัดไป ── -->
          <aside class="lg:col-span-5 lg:col-start-8 lg:row-start-1 space-y-4 sm:space-y-5">

            <!-- ตั๋ว QR เช็คอิน -->
            <section v-if="booking.qr_code && booking.status === 'confirmed'" class="cf-card cf-ticket">
              <div class="cf-ticket__head">
                <div>
                  <h2 class="cf-card__title">{{ $t('ใช้ QR นี้สำหรับเช็คอิน') }}</h2>
                  <p class="cf-card__sub">{{ $t('โปรดแสดงรหัสนี้แก่เจ้าหน้าที่เมื่อถึงจุดนัดหมาย') }}</p>
                </div>
                <span class="material-symbols-rounded text-accent text-[26px]">qr_code_2</span>
              </div>

              <div class="cf-ticket__qr">
                <canvas ref="qrCanvas" class="mx-auto block max-w-full" style="image-rendering:pixelated"></canvas>
                <div v-if="booking.checked_in" class="cf-ticket__done">
                  <span class="material-symbols-rounded text-[44px] text-green-600" style="font-variation-settings:'FILL' 1">verified</span>
                  <p class="font-black text-green-700 text-lg mt-1">{{ $t('เช็คอินเรียบร้อย') }}</p>
                  <p v-if="booking.checked_in_at" class="text-green-700/70 font-semibold text-xs mt-0.5">{{ formatDateTime(booking.checked_in_at) }}</p>
                </div>
              </div>

              <div class="cf-ticket__perf" aria-hidden="true"></div>

              <div class="px-5 pb-5 sm:px-6 sm:pb-6 space-y-3">
                <!-- ค้างชำระ = ทีมงานสแกน QR นี้ขึ้นรถให้ไม่ได้ -->
                <div v-if="boardingDue > 0 && !booking.checked_in" class="cf-note cf-note--amber">
                  <span class="material-symbols-rounded text-[18px]">payments</span>
                  <span>
                    {{ $t('ยังค้างชำระ ฿{money} กรุณาชำระให้ครบก่อนขึ้นรถ', { money: num(boardingDue) }) }}
                    <a v-if="booking.boarding_payment.pay_url" :href="booking.boarding_payment.pay_url" class="block mt-1 font-black underline">{{ $t('ชำระเงิน') }}</a>
                  </span>
                </div>
                <p class="font-mono font-black text-gray-700 text-sm tracking-widest text-center break-all">{{ booking.qr_code }}</p>
                <button type="button" data-buddy-avoid class="cf-btn" @click="saveQR">
                  <span class="material-symbols-rounded text-[20px]">download</span>
                  {{ $t('บันทึก QR Code สำหรับเช็คอิน') }}
                </button>
                <p class="text-[12px] text-gray-500 text-center">{{ $t('กรุณาเก็บ QR นี้ไว้เพื่อใช้ในวันเดินทาง') }}</p>
              </div>
            </section>

            <!-- สรุปยอดเงิน -->
            <section class="cf-card p-5 sm:p-6">
              <h2 class="cf-card__title flex items-center gap-2">
                <span class="material-symbols-rounded text-accent text-[20px]">receipt_long</span>{{ $t('สรุปยอดชำระ') }}
              </h2>
              <p v-if="priceLines.length" class="cf-card__sub">{{ $t('รายการด้านล่างรวมอยู่ในยอดรวมแล้ว') }}</p>
              <dl class="mt-3 space-y-2 text-[14px]">
                <div v-for="line in priceLines" :key="line.label" class="flex justify-between gap-3">
                  <dt class="text-gray-600">{{ line.label }}</dt>
                  <dd class="font-bold tabular-nums" :class="line.tone || 'text-gray-900'">{{ line.value }}</dd>
                </div>
                <div class="flex justify-between gap-3 pt-3 mt-1 border-t border-dashed border-gray-200">
                  <dt class="font-bold text-gray-900">{{ $t('ยอดรวมทั้งหมด') }}</dt>
                  <dd class="font-black text-xl text-accent tabular-nums">{{ baht(booking.total_amount) }}</dd>
                </div>
              </dl>

              <!-- มัดจำ: ยอดคงเหลือ + วันครบกำหนด -->
              <div v-if="hasOpenBalance" class="cf-note cf-note--amber mt-4">
                <span class="material-symbols-rounded text-[18px]">event_upcoming</span>
                <span>
                  {{ $t('ส่วนที่เหลือ ฿{money}', { money: num(booking.balance_amount) }) }}
                  <template v-if="booking.balance_due_at"> · {{ $t('ภายใน {date}', { date: formatDate(booking.balance_due_at) }) }}</template>
                </span>
              </div>

              <p v-if="booking.paid_at" class="mt-4 text-[12px] text-gray-500 flex items-center gap-1.5">
                <span class="material-symbols-rounded text-[16px] text-accent">check_circle</span>
                {{ $t('ชำระเงินเรียบร้อยแล้วเมื่อ {formatDateTime}', { formatDateTime: formatDateTime(booking.paid_at) }) }}
              </p>

              <!-- แผนผ่อนชำระ — ใช้ component เดียวกับหน้าการจองของฉัน -->
              <div v-if="booking.payment_type === 'installment' && booking.installment_payments?.length" class="mt-4 pt-4 border-t border-gray-100">
                <InstallmentPlanPanel
                  :booking-ref="booking.booking_ref"
                  :installments="booking.installment_payments"
                  :installment-count="booking.installment_count" />
              </div>

              <!-- มัดจำที่ยังมียอดคงเหลือ — แบ่งจ่ายกับเพื่อน / จ่ายส่วนที่เหลือ -->
              <SplitPaymentPanel v-if="hasOpenBalance && booking.status === 'confirmed'" :booking-ref="booking.booking_ref" class="mt-4" />
            </section>

            <!-- ขั้นตอนถัดไป -->
            <section v-if="booking.status === 'confirmed'" class="cf-card p-5 sm:p-6">
              <h2 class="cf-card__title flex items-center gap-2">
                <span class="material-symbols-rounded text-amber-500 text-[20px]" style="font-variation-settings:'FILL' 1">bolt</span>{{ $t('ขั้นตอนถัดไป') }}
              </h2>
              <ol class="mt-3 space-y-3">
                <li v-for="(step, i) in nextSteps" :key="i" class="flex gap-3">
                  <span class="cf-step" :class="{ 'is-done': step.done }">
                    <span v-if="step.done" class="material-symbols-rounded text-[15px]">check</span>
                    <template v-else>{{ i + 1 }}</template>
                  </span>
                  <p class="text-[13px] text-gray-700 leading-relaxed pt-0.5">{{ step.text }}</p>
                </li>
              </ol>
            </section>
          </aside>

          <!-- ── คอลัมน์ซ้าย: รายละเอียดทริป ── -->
          <div class="lg:col-span-7 lg:row-start-1 space-y-4 sm:space-y-5">

            <!-- ซื้อเป็นของขวัญ — ผู้ให้ได้โค้ด/ลิงก์ไว้ส่งต่อ, ผู้รับเห็นการ์ดอวยพร -->
            <GiftShareCard v-if="booking.gift" :booking="booking" />

            <!-- ติดตามการคืนเงิน + กรอกบัญชีรับเงินคืน -->
            <RefundTracker v-if="booking.refund" :booking="booking" @updated="(updated) => (booking = updated)" />

            <!-- ยอดเพิ่มเติม (เช่น ค่าทำ Border Pass ที่เพิ่มทีหลัง) + เช่าอุปกรณ์เพิ่ม -->
            <BookingExtrasBar v-if="booking.status === 'confirmed'" :booking="booking" />

            <!-- ช่วยกันเปิดรอบ — ขึ้นบนสุดเมื่อรอบยังไม่ครบขั้นต่ำและใกล้ถึงวันเดินทาง
                 การ์ดซ่อนตัวเองเมื่อไม่เข้าเงื่อนไข -->
            <RallyCard
              v-if="booking.status === 'confirmed' && booking.schedule?.id"
              :schedule-id="booking.schedule.id" />

            <!-- รายละเอียดทริป -->
            <section class="cf-card overflow-hidden">
              <div class="cf-banner">
                <img v-if="tripImage" :src="tripImage" :alt="booking.schedule?.trip?.title" class="absolute inset-0 w-full h-full object-cover" />
                <div class="absolute inset-0 bg-gradient-to-t from-black/65 via-black/10 to-transparent"></div>
                <div class="absolute inset-x-0 bottom-0 p-4 sm:p-5">
                  <p class="text-[11px] font-bold text-white/80 mb-0.5">{{ $t('สรุปการจอง') }}</p>
                  <h2 class="text-lg sm:text-xl font-black text-white leading-snug line-clamp-2">{{ booking.schedule?.trip?.title }}</h2>
                </div>
              </div>

              <div class="p-5 sm:p-6 space-y-5">
                <ul class="cf-facts">
                  <li>
                    <span class="cf-facts__icon material-symbols-rounded">calendar_today</span>
                    <div>
                      <p class="cf-facts__label">{{ $t('วันที่เดินทาง') }}</p>
                      <p class="cf-facts__value">{{ formatDate(booking.schedule?.departure_date) }}</p>
                    </div>
                  </li>
                  <li>
                    <span class="cf-facts__icon material-symbols-rounded">group</span>
                    <div>
                      <p class="cf-facts__label">{{ $t('จำนวนผู้ร่วมทริป') }}</p>
                      <p class="cf-facts__value">{{ $t('{v} ท่าน', { v: booking.passengers?.length || 0 }) }}</p>
                    </div>
                  </li>
                  <li v-if="booking.seats?.length">
                    <span class="cf-facts__icon material-symbols-rounded">{{ isFlightSchedule ? 'flight' : 'event_seat' }}</span>
                    <div>
                      <p class="cf-facts__label">{{ isFlightSchedule ? $t('ที่นั่งบนเครื่อง') : $t('ตำแหน่งที่นั่ง') }}</p>
                      <p class="cf-facts__value">{{ booking.seats.map(s => s.seat_id).join(', ') }}</p>
                    </div>
                  </li>
                  <!-- รอบที่บินไป แต่ทีมงานยังไม่ได้กรอกเลขที่นั่งจากสายการบิน -->
                  <li v-else-if="isFlightSchedule" class="sm:col-span-2">
                    <span class="cf-facts__icon material-symbols-rounded !bg-sky-50 !text-sky-600">flight</span>
                    <div>
                      <p class="cf-facts__label">{{ $t('ที่นั่งบนเครื่อง') }}</p>
                      <p class="text-[13px] text-gray-600 leading-snug">{{ $t('สายการบินเป็นผู้จัดที่นั่ง — ทีมงานจะแจ้งเลขที่นั่งให้ก่อนวันเดินทาง') }}</p>
                    </div>
                  </li>
                  <li v-if="booking.pickup_point || booking.pickup_region || booking.custom_pickup" class="sm:col-span-2">
                    <span class="cf-facts__icon material-symbols-rounded">{{ isCustomPickup ? 'add_location_alt' : 'location_on' }}</span>
                    <div class="min-w-0">
                      <p class="cf-facts__label">{{ $t('จุดขึ้นรถ / จุดนัดพบ') }}</p>
                      <p v-if="!hasVariedPassengerPickups" class="cf-facts__value">
                        {{ pickupLabel }}<template v-if="pickupTime"> · {{ pickupTime }}</template>
                      </p>
                      <p v-else class="cf-facts__value">{{ $t('หลายจุด (ดูรายชื่อด้านบน)') }}</p>
                      <!-- นั่ง BTS/MRT มา — ลงสถานีไหน ทางออกไหน -->
                      <div v-if="!hasVariedPassengerPickups && pickupTransit.length" class="mt-2">
                        <p class="text-[11px] font-bold text-gray-500 mb-1">{{ $t('นั่งรถไฟฟ้ามา') }}</p>
                        <TransitStops :stops="pickupTransit" />
                      </div>
                      <template v-if="isCustomPickup">
                        <p v-if="booking.custom_pickup.note" class="text-[13px] text-gray-500 mt-0.5">{{ booking.custom_pickup.note }}</p>
                        <a :href="`https://www.google.com/maps/search/?api=1&query=${booking.custom_pickup.lat},${booking.custom_pickup.lng}`"
                          target="_blank" rel="noopener"
                          class="inline-flex items-center gap-1 text-xs font-bold text-accent mt-1 hover:text-accent-mid">
                          <span class="material-symbols-rounded text-[16px]">map</span> {{ $t('ดูหมุดบนแผนที่') }}
                        </a>
                      </template>
                    </div>
                  </li>
                </ul>

                <!-- รายชื่อผู้ร่วมทริป -->
                <div v-if="booking.passengers?.length">
                  <p class="cf-section-title">{{ $t('รายชื่อผู้ร่วมทริป') }}</p>
                  <ol class="cf-people">
                    <li v-for="(p, i) in booking.passengers" :key="p.id || i">
                      <span class="cf-people__no">{{ i + 1 }}</span>
                      <div class="min-w-0 flex-1">
                        <p class="font-bold text-gray-900 leading-snug break-words">
                          {{ passengerFullName(p) }}
                          <span v-if="p.nickname && p.nickname !== p.name" class="font-semibold text-gray-500">({{ p.nickname }})</span>
                        </p>
                        <p v-if="hasVariedPassengerPickups && passengerPickupLabel(p)" class="text-[12px] font-semibold text-accent flex items-center gap-1 mt-0.5">
                          <span class="material-symbols-rounded text-[14px]">location_on</span>{{ passengerPickupLabel(p) }}
                        </p>
                      </div>
                    </li>
                  </ol>
                </div>

                <!-- จองเป็นกลุ่ม -->
                <div v-if="booking.is_group && booking.group_name" class="cf-note cf-note--accent">
                  <span class="material-symbols-rounded text-[18px]">groups</span>
                  <div>
                    <p class="font-bold">{{ $t('จองเป็นกลุ่ม: {group_name}', { group_name: booking.group_name }) }}</p>
                    <p v-if="booking.group_notes" class="text-[13px] mt-0.5 opacity-90">"{{ booking.group_notes }}"</p>
                  </div>
                </div>

                <p v-if="booking.selected_rentals?.length" class="text-[12px] text-gray-500 flex items-center gap-1.5">
                  <span class="material-symbols-rounded text-[16px] text-sky-600">backpack</span>{{ $t('รับอุปกรณ์จากทีมงานในวันเดินทาง') }}
                </p>
              </div>
            </section>

            <!-- เที่ยวบิน เอกสารเดินทาง และเบอร์ช่วยเหลือ (รอบที่บินหรือไปต่างประเทศ) -->
            <TravelHubPanel v-if="booking.travel_hub" :booking-ref="booking.booking_ref" :passport-url="booking.passport_url || ''" />
            <section v-else-if="hasFlightPlan(booking.schedule?.flight_plan)" class="cf-card p-5 sm:p-6">
              <h2 class="cf-card__title mb-4">{{ $t('เที่ยวบินและจุดนัดพบ') }}</h2>
              <FlightPlanDetails :plan="booking.schedule.flight_plan" />
            </section>

            <!-- ที่พักรายคืนพร้อมวันที่จริงของรอบ (TripLodgingPlan) -->
            <section v-if="booking.schedule?.lodging" class="cf-card p-5 sm:p-6">
              <h2 class="cf-card__title mb-4">{{ $t('คืนไหนนอนที่ไหน') }}</h2>
              <TripLodgingStays :lodging="booking.schedule.lodging" compact />
            </section>

            <!-- ทีมงานดูแลทริป: คนขับ + สตาฟ -->
            <section v-if="hasTeam" class="cf-card p-5 sm:p-6">
              <h2 class="cf-card__title flex items-center gap-2">
                <span class="material-symbols-rounded text-accent text-[20px]" style="font-variation-settings:'FILL' 1">diversity_3</span>{{ $t('ทีมงานดูแลทริปของคุณ') }}
              </h2>
              <p class="cf-card__sub">{{ $t('พร้อมดูแลคุณตลอดการเดินทาง') }}</p>

              <ul class="mt-4 divide-y divide-gray-100">
                <li v-if="driver" class="cf-person">
                  <img v-if="driver.photo" :src="driver.photo" :alt="driver.name" class="cf-person__avatar" />
                  <span v-else class="cf-person__avatar cf-person__avatar--initials">{{ initials(driver.name) }}</span>
                  <div class="min-w-0 flex-1">
                    <p class="font-bold text-gray-900 leading-snug truncate">{{ driver.name }}</p>
                    <p class="text-[12px] text-gray-500 flex items-center gap-1">
                      <span class="material-symbols-rounded text-[14px] text-accent">directions_bus</span>{{ $t('คนขับรถ') }}
                    </p>
                    <div v-if="driver.plate || driver.vehicleName || driver.color" class="flex flex-wrap gap-1.5 mt-1.5">
                      <span v-if="driver.plate" class="cf-tag">{{ driver.plate }}</span>
                      <span v-if="driver.vehicleName" class="cf-tag">{{ driver.vehicleName }}</span>
                      <span v-if="driver.color" class="cf-tag">{{ driver.color }}</span>
                    </div>
                  </div>
                  <a v-if="driver.phone" :href="`tel:${driver.phone}`" class="cf-call" :aria-label="formatPhone(driver.phone)">
                    <span class="material-symbols-rounded text-[18px]">call</span><span class="hidden sm:inline">{{ formatPhone(driver.phone) }}</span>
                  </a>
                </li>
                <li v-for="s in assignedStaff" :key="s.id" class="cf-person">
                  <img v-if="s.avatar_url" :src="s.avatar_url" :alt="s.name" class="cf-person__avatar" />
                  <span v-else class="cf-person__avatar cf-person__avatar--initials">{{ initials(s.name) }}</span>
                  <div class="min-w-0 flex-1">
                    <p class="font-bold text-gray-900 leading-snug truncate">{{ s.name }}<span v-if="s.nickname" class="font-semibold text-gray-500"> ({{ s.nickname }})</span></p>
                    <p class="text-[12px] text-gray-500">{{ $t('ทีมงานดูแลทริป') }}</p>
                  </div>
                  <a v-if="s.phone" :href="`tel:${s.phone}`" class="cf-call" :aria-label="formatPhone(s.phone)">
                    <span class="material-symbols-rounded text-[18px]">call</span><span class="hidden sm:inline">{{ formatPhone(s.phone) }}</span>
                  </a>
                </li>
              </ul>
              <p class="mt-3 text-[12px] text-gray-500 leading-relaxed flex items-start gap-1.5">
                <span class="material-symbols-rounded text-[16px] text-accent">verified_user</span>
                {{ $t('ทีมงานทุกคนผ่านการอบรมและพร้อมดูแลความปลอดภัยของคุณ หากมีข้อสงสัยก่อนเดินทาง สามารถติดต่อได้โดยตรง') }}
              </p>
            </section>

            <!-- พาสปอร์ตที่ยังไม่ได้กรอก (เลือก "กรอกทีหลัง" ตอนจอง) — ปุ่มพาไปหน้ากรอก
                 /booking-passport/ เดียวกับลิงก์ในอีเมล ไม่ต้องไปค้นอีเมล -->
            <section v-if="booking.passport_url && booking.passport?.missing_count" class="cf-card cf-card--amber p-5 sm:p-6">
              <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:gap-4">
                <span class="material-symbols-rounded text-amber-600 text-[26px]">badge</span>
                <div class="flex-1 min-w-0">
                  <h2 class="cf-card__title">{{ $t('ยังขาดข้อมูลพาสปอร์ต {count} คน', { count: booking.passport.missing_count }) }}</h2>
                  <p class="text-[13px] text-gray-600 mt-0.5">{{ $t('กรอกเลขและวันหมดอายุพาสปอร์ตให้ครบก่อนวันเดินทาง ทีมงานต้องใช้ออกตั๋วและเอกสาร') }}</p>
                </div>
                <a :href="booking.passport_url" data-buddy-avoid class="cf-btn cf-btn--auto shrink-0">
                  {{ $t('กรอกข้อมูลพาสปอร์ต') }}<span class="material-symbols-rounded text-[18px]">arrow_forward</span>
                </a>
              </div>
            </section>

            <!-- เอกสารแนบที่ทริปขอ — ที่ที่ลูกค้าตามมาแนบทีหลัง
                 (component ซ่อนตัวเองเมื่อทริปไม่ได้ขอเอกสาร) -->
            <BookingDocuments
              :booking-ref="booking.booking_ref"
              :documents="booking.documents || {}"
              @updated="(payload) => (booking.documents = payload)"
            />

            <!-- ติดต่อทีมงาน -->
            <section class="cf-card p-4 sm:p-5 flex items-center gap-3 sm:gap-4">
              <span class="cf-facts__icon material-symbols-rounded">support_agent</span>
              <div class="min-w-0 flex-1">
                <p class="font-bold text-gray-900 text-[14px]">{{ $t('มีปัญหาเกี่ยวกับการจอง?') }}</p>
                <p class="text-[12px] text-gray-500">{{ $t('ทักหาทีมงานได้ พร้อมแจ้งรหัสการจอง {booking_ref}', { booking_ref: booking.booking_ref }) }}</p>
              </div>
              <router-link to="/support" data-buddy-avoid class="cf-btn cf-btn--ghost cf-btn--fit shrink-0">
                {{ $t('ติดต่อ') }}
              </router-link>
            </section>
          </div>
        </div>

        <!-- ── ท้ายหน้า: ชวนโหลดแอป + ปุ่มไปต่อ ── -->
        <!-- จังหวะที่ลูกค้าตื่นเต้นที่สุดในทั้ง journey — เพิ่งจองเสร็จ
             การ์ดซ่อนตัวเองเมื่อลูกค้ามีแอปอยู่แล้ว -->
        <div class="mt-5 sm:mt-8">
          <AppInviteCard />
        </div>
        <div class="mt-4 sm:mt-5 grid grid-cols-1 sm:grid-cols-2 gap-3">
          <router-link to="/my-bookings" data-buddy-avoid class="cf-btn cf-btn--ghost">
            <span class="material-symbols-rounded text-[20px]">confirmation_number</span>{{ $t('ดูการจองของฉัน') }}
          </router-link>
          <router-link to="/trips" data-buddy-avoid class="cf-btn cf-btn--ghost">
            <span class="material-symbols-rounded text-[20px]">explore</span>{{ $t('ค้นหากิจกรรมที่น่าสนใจเพิ่มเติม') }}
          </router-link>
        </div>
      </div>
    </main>

    <!-- Not Found / ไม่มีสิทธิ์ -->
    <div v-else class="grow flex items-center justify-center px-4 py-10 sm:py-16">
      <div class="cf-card p-6 sm:p-8 flex flex-col items-center text-center max-w-sm w-full">
        <span class="material-symbols-rounded text-[44px] text-red-400">{{ loadError === 'forbidden' ? 'lock' : 'error' }}</span>
        <template v-if="loadError === 'forbidden'">
          <h1 class="text-gray-900 font-black text-xl mt-2 mb-1.5">{{ $t('การจองนี้ไม่ใช่ของบัญชีนี้') }}</h1>
          <p class="text-gray-500 text-sm mb-5 leading-relaxed">{{ $t('ลองสลับไปบัญชีที่ใช้จอง หรือให้เจ้าของการจองเชิญคุณเข้าร่วมเดินทาง') }}</p>
          <router-link to="/my-bookings" data-buddy-avoid class="cf-btn">{{ $t('ดูการจองของฉัน') }}</router-link>
        </template>
        <template v-else>
          <h1 class="text-gray-900 font-black text-xl mt-2 mb-1.5">{{ $t('ไม่พบข้อมูลการจอง') }}</h1>
          <p class="text-gray-500 text-sm mb-5 leading-relaxed">{{ $t('รหัสการจองอาจไม่ถูกต้อง หรือถูกลบออกจากระบบ กรุณาตรวจสอบอีกครั้ง') }}</p>
          <router-link to="/trips" data-buddy-avoid class="cf-btn">{{ $t('กลับไปหน้าทริปทั้งหมด') }}</router-link>
        </template>
      </div>
    </div>

  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { DATE_LOCALE } from '@/i18n';
import TransitStops from '@/components/pickup/TransitStops.vue';
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch } from 'vue';
import { useRoute } from 'vue-router';
import api from '../lib/axios';
import QRCode from 'qrcode';
import { purchase } from '../lib/analytics';
import { useToast } from '../lib/toast';
import BookingDocuments from '../components/BookingDocuments.vue';
import InstallmentPlanPanel from '../components/InstallmentPlanPanel.vue';
import SplitPaymentPanel from '../components/SplitPaymentPanel.vue';
import RefundTracker from '../components/RefundTracker.vue';
import BookingExtrasBar from '../components/BookingExtrasBar.vue';
import RallyCard from '../components/RallyCard.vue';
import AppInviteCard from '../components/AppInviteCard.vue';
import GiftShareCard from '../components/GiftShareCard.vue';
import FlightPlanDetails from '../components/travel/FlightPlanDetails.vue';
import TripLodgingStays from '../components/TripLodgingStays.vue';
import TravelHubPanel from '../components/travel/TravelHubPanel.vue';
import { hasFlightPlan } from '../lib/flightPlan';
import { thaiLong as formatDate } from '../lib/thaiDate';
import { bookedOptionLines } from '../lib/tripOptions';

const route = useRoute();
const toast = useToast();
const booking = ref(null);
const loading = ref(true);
const loadError = ref(null);
const qrCanvas = ref(null);
const refCopied = ref(false);
const now = ref(Date.now());
let clock = null;

// สลิปที่ส่งแล้ว (status ยัง pending) — "rejected" = ต้องส่งใหม่, อย่างอื่น = รอแอดมินตรวจยอด
const slipRejected = computed(() =>
  booking.value?.status === 'pending' && booking.value?.slip_ocr_status === 'rejected');
const isUnderReview = computed(() =>
  booking.value?.status === 'pending' && !!booking.value?.slip_ocr_status && !slipRejected.value);
const displayStatus = computed(() => isUnderReview.value ? 'under_review' : booking.value?.status);

// ยังต้องจ่าย: pending ที่ยังไม่ได้ส่งสลิป หรือสลิปถูกปฏิเสธ (ส่งแล้วรอตรวจไม่ต้องจ่ายซ้ำ)
const needsPayment = computed(() => booking.value?.status === 'pending' && !isUnderReview.value);

// รอบที่บินไป — ที่นั่งมาจากสายการบิน ทีมงานกรอกให้ทีหลัง ไม่ใช่ผังรถของเรา
const isFlightSchedule = computed(() =>
  booking.value?.schedule?.transport_type === 'flight');

const statusMap = { pending: $t('รอชำระเงิน'), under_review: $t('กำลังตรวจสอบยอด'), confirmed: $t('ยืนยันแล้ว'), cancelled: $t('ยกเลิกแล้ว'), refunded: $t('คืนเงินแล้ว') };
const statusLabel = computed(() => statusMap[displayStatus.value] || booking.value?.status);
const statusIcon = computed(() => ({ confirmed: 'verified', under_review: 'hourglass_top', pending: 'schedule', cancelled: 'cancel', refunded: 'currency_exchange' }[displayStatus.value] ?? 'info'));
const tone = computed(() => ({ confirmed: 'ok', under_review: 'wait', pending: 'wait', cancelled: 'bad', refunded: 'info' }[displayStatus.value] ?? 'info'));
const statusImage = computed(() => ({
  confirmed: '/images/suscess_show.webp',
  under_review: '/images/pending_show.webp',
  pending: '/images/pending_show.webp',
  cancelled: '/images/cancel_booking.webp',
  refunded: '/images/refund_show.webp',
}[displayStatus.value] ?? null));

const heroTitle = computed(() => ({
  confirmed: $t('การจองเสร็จสมบูรณ์!'),
  under_review: $t('กำลังตรวจสอบการชำระเงิน'),
  pending: $t('รอการยืนยัน'),
  cancelled: $t('การจองถูกยกเลิก'),
  refunded: $t('คืนเงินเรียบร้อย'),
}[displayStatus.value] ?? booking.value?.status));

const heroText = computed(() => ({
  confirmed: $t('ยินดีด้วย! เราได้รับการจองของคุณเรียบร้อยแล้ว เตรียมตัวออกไปลุยกันได้เลย'),
  under_review: $t('เราได้รับสลิปของคุณแล้ว ทีมงานกำลังตรวจสอบยอดโอนและจะยืนยันการจองให้เร็วที่สุด ที่นั่งของคุณถูกกันไว้แล้ว'),
  pending: $t('เราได้รับคำขอจองของคุณแล้ว กรุณาดำเนินการชำระเงินเพื่อยืนยันสิทธิ์'),
  cancelled: $t('การจองนี้ถูกยกเลิกแล้ว หากคุณต้องการจองใหม่หรือมีข้อสงสัย โปรดติดต่อเรา'),
  refunded: $t('ดำเนินการคืนเงินเสร็จสิ้น ยอดเงินจะกลับเข้าบัญชีของคุณภายในระยะเวลาที่กำหนด'),
}[displayStatus.value] ?? ''));

// วันเดินทางนับตามปฏิทินไทย — เทียบวันที่ล้วน ไม่สนเวลาของเครื่อง
function bangkokToday() {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Bangkok' }).format(new Date(now.value));
}
const departureCountdown = computed(() => {
  const b = booking.value;
  const date = b?.schedule?.departure_date?.slice(0, 10);
  if (!date || !['confirmed', 'pending'].includes(b.status)) return '';
  const days = Math.round((Date.parse(`${date}T00:00:00Z`) - Date.parse(`${bangkokToday()}T00:00:00Z`)) / 86400000);
  if (days < 0) return '';
  if (days === 0) return $t('เดินทางวันนี้');
  if (days === 1) return $t('เดินทางพรุ่งนี้');
  return $t('อีก {days} วันได้เที่ยว', { days });
});

// เส้นตายชำระของใบ pending (เซิร์ฟเวอร์ส่ง expires_at มา) — นับถอยหลังบนหน้า
const payCountdown = computed(() => {
  const exp = booking.value?.expires_at ? Date.parse(booking.value.expires_at) : NaN;
  if (!needsPayment.value || Number.isNaN(exp)) return '';
  const left = Math.max(0, Math.floor((exp - now.value) / 1000));
  if (left <= 0) return '';
  const h = Math.floor(left / 3600);
  const m = Math.floor((left % 3600) / 60);
  const s = left % 60;
  const pad = (n) => String(n).padStart(2, '0');
  return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`;
});

const tripImage = computed(() => {
  const t = booking.value?.schedule?.trip;
  return t?.card_image || t?.thumbnail_image || t?.cover_image || null;
});

function num(v) {
  return Number(v || 0).toLocaleString(DATE_LOCALE);
}
function baht(v) {
  return $t('฿{Number}', { Number: num(v) });
}

// รายการที่รวมอยู่ในยอดแล้ว — ยอดรวมใช้ total_amount ของเซิร์ฟเวอร์ ห้ามบวกเอง
const priceLines = computed(() => {
  const b = booking.value;
  if (!b) return [];
  const lines = [];
  for (const line of bookedOptionLines(b.passengers)) {
    lines.push({
      label: `${line.group}: ${line.name} ×${line.count}`,
      value: line.price > 0 ? `+${baht(line.price * line.count)}` : $t('ไม่บวกเพิ่ม'),
    });
  }
  for (const addon of b.selected_addons || []) {
    lines.push({ label: addon.name, value: `+${baht(addon.total_price)}` });
  }
  for (const rental of b.selected_rentals || []) {
    const qty = Number(rental.quantity) > 1 ? ` ×${rental.quantity}` : '';
    lines.push({ label: `${rental.name}${qty}`, value: `+${baht(rental.total_price)}` });
  }
  if (Number(b.border_pass_total) > 0) lines.push({ label: $t('ค่าทำ Border Pass'), value: `+${baht(b.border_pass_total)}` });
  if (Number(b.transfers_total) > 0) lines.push({ label: $t('รถรับส่ง'), value: `+${baht(b.transfers_total)}` });
  if (Number(b.points_discount) > 0) lines.push({ label: $t('ใช้แต้มสะสม'), value: `−${baht(b.points_discount)}`, tone: 'text-accent' });
  if (Number(b.voucher_amount) > 0) lines.push({ label: $t('ใช้บัตรของขวัญ'), value: `−${baht(b.voucher_amount)}`, tone: 'text-accent' });
  if (Number(b.paid_amount) > 0 && Number(b.paid_amount) < Number(b.total_amount)) {
    lines.push({ label: $t('ชำระแล้ว'), value: baht(b.paid_amount), tone: 'text-accent' });
  }
  return lines;
});

const boardingDue = computed(() => Number(booking.value?.boarding_payment?.due || 0));
const hasOpenBalance = computed(() => {
  const b = booking.value;
  return b?.payment_type === 'deposit' && !b.balance_paid_at && Number(b.balance_amount) > 0 && b.status !== 'cancelled' && b.status !== 'refunded';
});

const pickupLabel = computed(() => {
  const pt = booking.value?.pickup_point;
  if (pt) {
    return `${pt.region_label} — ${pt.pickup_location}`;
  }
  const region = booking.value?.pickup_region;
  if (region) {
    const pts = booking.value?.schedule?.pickup_points || [];
    const schedulePt = pts.find(p => p.region === region);
    return schedulePt ? `${schedulePt.region_label} — ${schedulePt.pickup_location}` : region;
  }
  // จุดรับที่ลูกค้าปักหมุดเอง (ไม่มีจุดรับตายตัว/ภูมิภาค)
  const cp = booking.value?.custom_pickup;
  return cp ? cp.label : '';
});

// เวลารถมารับที่จุดนี้ ("05:30") — ใช้ทั้งในรายละเอียดและขั้นตอนถัดไป
const pickupTime = computed(() => {
  const pt = booking.value?.pickup_point;
  const raw = pt?.pickup_time
    || (booking.value?.schedule?.pickup_points || []).find((p) => p.region === booking.value?.pickup_region)?.pickup_time;
  return raw ? String(raw).slice(0, 5) : '';
});

// รถไฟฟ้าใกล้จุดรับของใบนี้ (จุดที่จองไว้ ไม่งั้นจุดของรอบที่ตรงภูมิภาค)
const pickupTransit = computed(() => {
  const pt = booking.value?.pickup_point;
  if (pt) return pt.transit || [];
  const region = booking.value?.pickup_region;
  if (!region) return [];
  return (booking.value?.schedule?.pickup_points || []).find((p) => p.region === region)?.transit || [];
});

// จุดรับปักหมุดเอง (ไม่มีจุดรับตายตัวหรือภูมิภาค)
const isCustomPickup = computed(() =>
  Boolean(booking.value?.custom_pickup && !booking.value?.pickup_point && !booking.value?.pickup_region)
);

const passengerPickupLabel = (p) => {
  const pt = p?.pickup_point;
  if (pt) return `${pt.region_label} — ${pt.pickup_location}`;
  return null;
};

const hasVariedPassengerPickups = computed(() => {
  const passengers = booking.value?.passengers || [];
  if (passengers.length <= 1) return false;
  const ids = passengers.map(p => p.pickup_point_id).filter(Boolean);
  if (!ids.length) return false;
  return new Set(ids).size > 1;
});

function passengerFullName(p) {
  const name = String(p?.name || '').trim() || '-';
  return p?.title ? `${p.title} ${name}` : name;
}

const nextSteps = computed(() => {
  const place = !hasVariedPassengerPickups.value && pickupLabel.value ? pickupLabel.value : '';
  return [
    { text: $t('บันทึกรูปภาพ QR Code ด้านบนลงในโทรศัพท์มือถือของคุณ'), done: qrSaved.value },
    {
      text: place && pickupTime.value
        ? $t('ไปถึง {place} ก่อน {time} อย่างน้อย 15 นาที', { place, time: pickupTime.value })
        : $t('เดินทางไปถึงจุดนัดพบอย่างน้อย 15-30 นาทีก่อนเวลาออกเดินทาง'),
      done: false,
    },
    { text: $t('แสดง QR Code ให้ทีมงานสแกนเพื่อยืนยันการเช็คอินขึ้นรถ'), done: !!booking.value?.checked_in },
  ];
});

// ── Trip team: staff & driver ──
const assignedStaff = computed(() => booking.value?.assigned_staff || []);

const driver = computed(() => {
  const v = booking.value?.schedule?.vehicle;
  if (!v || !v.driver_name) return null;
  return {
    name: v.driver_name,
    phone: v.driver_phone,
    photo: v.driver_photo,
    plate: v.license_plate,
    color: v.color,
    vehicleName: v.name,
  };
});

const hasTeam = computed(() => assignedStaff.value.length > 0 || !!driver.value);

function initials(name) {
  const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
  if (!parts.length) return '?';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return (parts[0][0] + parts[1][0]).toUpperCase();
}

function formatPhone(phone) {
  const digits = String(phone || '').replace(/\D/g, '');
  if (digits.length === 10) return `${digits.slice(0, 3)}-${digits.slice(3, 6)}-${digits.slice(6)}`;
  return phone;
}

function formatDateTime(d) {
  if (!d) return '';
  // ตั้ง timeZone ไว้ชัด ๆ ไม่งั้นคนที่เปิดจากต่างประเทศจะเห็นเวลาของเครื่องตัวเอง
  return new Date(d).toLocaleString(DATE_LOCALE, { timeZone: 'Asia/Bangkok', dateStyle: 'medium', timeStyle: 'short' });
}

async function copyRef() {
  const text = booking.value?.booking_ref;
  if (!text) return;
  try {
    await navigator.clipboard.writeText(text);
    refCopied.value = true;
    toast.success($t('คัดลอกรหัสการจองแล้ว'));
    setTimeout(() => { refCopied.value = false; }, 2000);
  } catch {
    toast.error($t('คัดลอกไม่สำเร็จ'));
  }
}

async function renderQrCode() {
  await nextTick();
  if (qrCanvas.value && booking.value?.qr_code) {
    try {
      await QRCode.toCanvas(qrCanvas.value, booking.value.qr_code, {
        width: 220,
        margin: 2,
        color: { dark: '#0d2b1e', light: '#ffffff' },
      });
    } catch (e) {
      console.error('QR render error:', e);
    }
  }
}

const qrSaved = ref(false);
function saveQR() {
  if (!qrCanvas.value) return;
  const link = document.createElement('a');
  link.download = `luilaykhao-ticket-${booking.value?.booking_ref || 'qr'}.png`;
  link.href = qrCanvas.value.toDataURL('image/png');
  link.click();
  qrSaved.value = true;
}

watch(() => booking.value?.qr_code, (val) => {
  if (val) renderQrCode();
});

// นาฬิกาเดินเฉพาะตอนมีเส้นตายชำระให้นับถอยหลัง
watch(needsPayment, (need) => {
  if (need && !clock) clock = setInterval(() => { now.value = Date.now(); }, 1000);
  if (!need && clock) { clearInterval(clock); clock = null; }
});

onBeforeUnmount(() => {
  if (clock) clearInterval(clock);
});

onMounted(async () => {
  try {
    const res = await api.get(`/bookings/${route.params.bookingRef}`);
    booking.value = res.data.data;
    // Safe on a refresh or a reopened link: transaction_id is the booking ref,
    // which GA4 and Meta both de-duplicate on.
    purchase({
      bookingRef: booking.value?.booking_ref,
      value: booking.value?.total_amount,
      trip: booking.value?.schedule?.trip,
      seats: booking.value?.passengers?.length || 1,
    });
    if (booking.value?.qr_code) {
      renderQrCode();
    }
  } catch (e) {
    // แยก "ไม่มีสิทธิ์" ออกจาก "ไม่พบ" — บอกว่ารหัสผิดทั้งที่จริงคือเข้าไม่ได้
    // จะทำให้คนที่เปิดผิดบัญชีงมหาสาเหตุอยู่นาน
    loadError.value = e?.response?.status === 403 ? 'forbidden' : 'not_found';
  } finally {
    loading.value = false;
  }
});
</script>

<style scoped>
.cf-card { background: #fff; border: 1px solid #E8EEEF; border-radius: 20px; }
.cf-card--amber { background: #FFFBEB; border-color: #FDE68A; }
.cf-card__title { font-size: 16px; font-weight: 800; color: #1a1c1c; line-height: 1.35; }
.cf-card__sub { font-size: 12.5px; color: #6B7878; margin-top: 2px; }

/* สถานะด้านบน */
/* วางบนพื้นหลังหน้าเลย ไม่มีการ์ดรอง (เจ้าของสั่ง 2026-12-21) — สีตามสถานะอยู่ที่ป้ายสถานะ */
.cf-hero { padding: 4px 0 6px; }
.cf-hero__icon { font-size: 56px; color: #9CA3AF; }
.cf-hero__title { font-size: 22px; font-weight: 900; color: #1a1c1c; line-height: 1.25; margin-top: 6px; letter-spacing: -0.01em; }
.cf-hero__text { font-size: 13.5px; color: #505E5E; line-height: 1.6; margin-top: 4px; }
.cf-hero__meta { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 14px; }
.cf-hero__cta {
  margin-top: 14px; padding-top: 14px; border-top: 1px dashed #F0D9A8;
  display: flex; flex-direction: column; align-items: center; text-align: center; gap: 10px;
}
@media (min-width: 640px) {
  .cf-hero { padding: 8px 0 10px; }
  .cf-hero__title { font-size: 28px; }
  .cf-hero__text { font-size: 15px; }
  .cf-hero__cta { flex-direction: row; justify-content: center; gap: 16px; }
}

.cf-status {
  display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px;
  font-size: 12px; font-weight: 800; background: #fff; border: 1px solid currentColor;
}
.cf-hero--ok .cf-status { color: var(--color-accent); }
.cf-hero--wait .cf-status { color: #B45309; }
.cf-hero--bad .cf-status { color: #B91C1C; }
.cf-hero--info .cf-status { color: #1D4ED8; }

.cf-chip {
  display: inline-flex; align-items: center; gap: 6px; height: 34px; padding: 0 12px; border-radius: 10px;
  background: #fff; border: 1px solid #E2E8E8; font-size: 13px; font-weight: 700; color: #374151;
}
.cf-chip--ref { cursor: pointer; transition: border-color .15s; }
.cf-chip--ref:hover { border-color: var(--color-accent); }
.cf-chip--accent { background: var(--color-accent-tint); border-color: transparent; color: var(--color-accent-mid); }

/* ปุ่ม */
.cf-btn {
  width: 100%; min-height: 46px; display: inline-flex; align-items: center; justify-content: center; gap: 8px;
  padding: 0 16px; border-radius: 12px; background: var(--color-accent); color: #fff;
  font-size: 14.5px; font-weight: 800; text-align: center; transition: background .15s;
}
.cf-btn:hover { background: var(--color-accent-mid); }
.cf-btn--pay { background: #D97706; }
.cf-btn--pay:hover { background: #B45309; }
.cf-btn--ghost { background: #fff; color: #1a1c1c; border: 1px solid #D5DEDE; }
.cf-btn--ghost:hover { background: #F7FAF9; border-color: var(--color-accent); color: var(--color-accent); }
/* ปุ่มกว้างพอดีข้อความ — ต้องเป็น class ใน scoped CSS เพราะ width: 100% ด้านบนชนะ sm:w-auto ของ Tailwind (อยู่ใน @layer) */
.cf-btn--fit { width: auto; white-space: nowrap; }
@media (min-width: 640px) {
  .cf-btn--auto { width: auto; padding: 0 22px; white-space: nowrap; }
}

/* ตั๋ว */
.cf-ticket { overflow: hidden; }
.cf-ticket__head { display: flex; justify-content: space-between; gap: 12px; padding: 18px 20px 0; }
.cf-ticket__qr {
  position: relative; margin: 14px auto 0; width: fit-content; padding: 10px;
  border: 1.5px dashed color-mix(in srgb, var(--color-accent) 25%, transparent); border-radius: 16px;
}
.cf-ticket__done {
  position: absolute; inset: 0; border-radius: 16px; background: rgba(255, 255, 255, .93);
  display: flex; flex-direction: column; align-items: center; justify-content: center;
}
.cf-ticket__perf {
  position: relative; height: 22px; margin: 14px 0 6px;
  background: radial-gradient(circle at 0 50%, #F4F7F6 10px, transparent 11px) left / 22px 22px no-repeat,
              radial-gradient(circle at 100% 50%, #F4F7F6 10px, transparent 11px) right / 22px 22px no-repeat;
}
.cf-ticket__perf::after { content: ''; position: absolute; left: 18px; right: 18px; top: 50%; border-top: 1.5px dashed #E2E8E8; }
@media (min-width: 640px) { .cf-ticket__head { padding: 22px 24px 0; } }

/* ข้อมูลทริป */
.cf-banner { position: relative; height: 128px; background: var(--color-accent-tint); }
@media (min-width: 640px) { .cf-banner { height: 168px; } }
.cf-facts { display: grid; grid-template-columns: 1fr; gap: 14px; }
@media (min-width: 640px) { .cf-facts { grid-template-columns: 1fr 1fr; gap: 16px 20px; } }
.cf-facts li { display: flex; align-items: flex-start; gap: 12px; min-width: 0; }
.cf-facts__icon {
  flex: none; width: 38px; height: 38px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center;
  background: var(--color-accent-tint); color: var(--color-accent); font-size: 20px;
}
.cf-facts__label { font-size: 12px; color: #6B7878; font-weight: 600; }
.cf-facts__value { font-size: 14.5px; font-weight: 800; color: #1a1c1c; line-height: 1.4; word-break: break-word; }

.cf-section-title { font-size: 13px; font-weight: 800; color: #1a1c1c; margin-bottom: 8px; }
.cf-people { border: 1px solid #EEF2F2; border-radius: 14px; overflow: hidden; }
.cf-people li { display: flex; align-items: center; gap: 12px; padding: 10px 14px; }
.cf-people li + li { border-top: 1px solid #EEF2F2; }
.cf-people__no {
  flex: none; width: 24px; height: 24px; border-radius: 999px; background: var(--color-accent-tint); color: var(--color-accent);
  font-size: 12px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center;
}

.cf-note { display: flex; align-items: flex-start; gap: 8px; border-radius: 12px; padding: 10px 12px; font-size: 13px; line-height: 1.5; }
.cf-note--amber { background: #FFFBEB; color: #92400E; border: 1px solid #FDE68A; }
.cf-note--accent { background: var(--color-accent-tint); color: var(--color-accent-mid); }

/* ขั้นตอน */
.cf-step {
  flex: none; width: 24px; height: 24px; border-radius: 999px; background: #FEF3C7; color: #92400E;
  font-size: 12px; font-weight: 800; display: inline-flex; align-items: center; justify-content: center;
}
.cf-step.is-done { background: var(--color-accent); color: #fff; }

/* ทีมงาน */
.cf-person { display: flex; align-items: center; gap: 12px; padding: 12px 0; }
.cf-person:first-child { padding-top: 0; }
.cf-person__avatar { flex: none; width: 44px; height: 44px; border-radius: 12px; object-fit: cover; }
.cf-person__avatar--initials {
  display: inline-flex; align-items: center; justify-content: center; background: var(--color-accent); color: #fff;
  font-size: 14px; font-weight: 800;
}
.cf-tag { font-size: 11.5px; font-weight: 700; color: #374151; background: #F4F7F6; border-radius: 6px; padding: 2px 8px; }
.cf-call {
  flex: none; display: inline-flex; align-items: center; gap: 6px; height: 38px; padding: 0 12px; border-radius: 10px;
  background: var(--color-accent-tint); color: var(--color-accent); font-size: 13px; font-weight: 800; transition: background .15s, color .15s;
}
.cf-call:hover { background: var(--color-accent); color: #fff; }
</style>
