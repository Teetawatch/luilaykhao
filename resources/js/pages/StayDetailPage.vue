<template>
  <div class="stay-page font-heavent min-h-screen bg-[var(--color-sand)] pb-28 lg:pb-24">
    <div v-if="loading" aria-hidden="true" class="mx-auto max-w-6xl px-4 pt-6 sm:px-6 md:px-8">
      <div class="h-4 w-40 rounded shimmer"></div>
      <div class="mt-4 h-10 w-2/3 rounded-lg shimmer"></div>
      <div class="mt-6 grid h-[340px] grid-cols-4 grid-rows-2 gap-2 overflow-hidden rounded-2xl md:h-[460px]">
        <div class="col-span-4 row-span-2 shimmer md:col-span-2"></div>
        <div v-for="i in 4" :key="i" class="hidden shimmer md:block"></div>
      </div>
    </div>

    <div v-else-if="notFound" class="max-w-xl mx-auto px-4 pt-14 sm:pt-24 text-center">
      <span class="material-symbols-rounded icon-40 text-[var(--color-text-muted)]">cottage</span>
      <p class="mt-3 text-xl font-bold text-[var(--color-text-dark)]">{{ $t('ไม่พบที่พักนี้ หรือปิดรับจองชั่วคราว') }}</p>
      <router-link to="/stays" class="mt-6 inline-flex rounded-full bg-[var(--color-accent)] px-6 py-3 text-sm font-semibold text-white press">{{ $t('ดูที่พักทั้งหมด') }}</router-link>
    </div>

    <template v-else-if="stay">
      <!-- ── หัวเรื่อง: เส้นทาง · ประเภท · ชื่อ · ที่ตั้ง คะแนน + แชร์/บันทึก ── -->
      <header class="mx-auto max-w-6xl px-4 pt-5 sm:px-6 sm:pt-8 md:px-8">
        <nav :aria-label="$t('เส้นทางนำทาง')" class="crumbs">
          <router-link to="/stays" class="hover:text-[var(--color-text-dark)]">{{ $t('ที่พักชุมชน') }}</router-link>
          <template v-if="stay.province"><span aria-hidden="true">/</span><span class="truncate">{{ stay.province }}</span></template>
          <span aria-hidden="true">/</span>
          <span class="truncate text-[var(--color-text-dark)]">{{ stay.name }}</span>
        </nav>

        <div class="mt-5 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
          <div class="min-w-0">
            <p class="eyebrow">
              <span>{{ stay.type_label }}</span>
              <span v-if="stay.booking_mode === 'instant'" class="eyebrow__accent"><span class="material-symbols-rounded icon-16">bolt</span>{{ $t('ยืนยันทันที') }}</span>
              <span v-if="stay.license_label" class="inline-flex items-center gap-1"><span class="material-symbols-rounded icon-16">verified</span>{{ stay.license_label }}</span>
            </p>
            <h1 class="stay-title">{{ stay.name }}</h1>
            <p class="meta">
              <a v-if="stay.rating_count" href="#reviews" class="meta__item hover:text-[var(--color-text-dark)]" @click.prevent="jump('reviews')">
                <span class="material-symbols-rounded icon-18 filled text-[var(--color-text-dark)]">star</span>
                <strong class="font-semibold text-[var(--color-text-dark)]">{{ stay.rating_avg.toFixed(1) }}</strong>
                <span class="underline decoration-[var(--color-sand-dark)] underline-offset-4">{{ $t('{n} รีวิว', { n: stay.rating_count }) }}</span>
              </a>
              <span v-else class="meta__item text-[var(--color-accent)]">{{ $t('ที่พักใหม่') }}</span>
              <span class="meta__item meta__item--place">{{ [stay.community_name, [stay.district, stay.province].filter(Boolean).join(', ')].filter(Boolean).join(' · ') }}</span>
            </p>
          </div>
          <div class="-ml-3 flex shrink-0 items-center gap-1 md:ml-0 md:-mr-3">
            <button type="button" class="ghost-btn press" @click="share">
              <span class="material-symbols-rounded icon-20">ios_share</span>{{ $t('แชร์') }}
            </button>
            <StaySaveButton class="save-quiet" :stay="stay" variant="plain" label />
          </div>
        </div>
      </header>

      <!-- ── รูป: จอใหญ่เป็นโมเสก 1 ใหญ่ + 4 เล็ก · มือถือปัดดูทีละรูป ── -->
      <section v-if="photos.length" class="mx-auto mt-5 max-w-6xl sm:px-6 md:px-8" :aria-label="$t('รูปที่พัก')">
        <div class="mosaic hidden md:grid" :class="`mosaic--${Math.min(photos.length, 5)}`">
          <button v-for="(url, i) in photos.slice(0, 5)" :key="url + i" type="button" class="mosaic__item" @click="openPhotos(i)">
            <img :src="url" :alt="$t('{name} รูปที่ {p}', { name: stay.name, p: i + 1 })" :loading="i === 0 ? 'eager' : 'lazy'" :fetchpriority="i === 0 ? 'high' : undefined" />
          </button>
          <button v-if="photos.length > 1" type="button" class="mosaic__all press" @click="openPhotos(0)">
            <span class="material-symbols-rounded icon-18">grid_view</span>{{ $t('ดูรูปทั้งหมด {n} รูป', { n: photos.length }) }}
          </button>
        </div>
        <div class="relative md:hidden">
          <div ref="swipeEl" class="swipe no-scrollbar" @scroll.passive="onSwipe">
            <button v-for="(url, i) in photos" :key="url + i" type="button" class="swipe__item" @click="openPhotos(i)">
              <img :src="url" :alt="$t('{name} รูปที่ {p}', { name: stay.name, p: i + 1 })" :loading="i === 0 ? 'eager' : 'lazy'" />
            </button>
          </div>
          <span v-if="photos.length > 1" class="swipe__count tabular-nums">{{ swipeIndex + 1 }} / {{ photos.length }}</span>
        </div>
      </section>

      <!-- ── แท็บไปส่วนต่าง ๆ ของหน้า ── -->
      <div class="sticky top-16 z-30 mt-6 border-b border-[var(--color-sand-dark)] bg-[var(--color-sand)]/90 supports-[backdrop-filter]:backdrop-blur-xl sm:mt-8">
        <nav class="mx-auto flex max-w-6xl gap-6 overflow-x-auto px-4 no-scrollbar sm:px-6 md:px-8" :aria-label="$t('ส่วนต่าง ๆ ของหน้า')">
          <button v-for="s in sections" :key="s.id" type="button" class="page-tab" :class="{ 'is-active': activeSection === s.id }" @click="jump(s.id)">
            {{ s.label }}
          </button>
        </nav>
      </div>

      <div class="mx-auto grid max-w-6xl gap-x-8 px-4 sm:px-6 md:px-8 lg:grid-cols-[minmax(0,1fr)_360px]">
        <!-- ── เนื้อหา: ทุกส่วนเป็นการ์ดขาวบนพื้นเทา ── -->
        <div class="min-w-0 space-y-4 py-5 sm:space-y-5 sm:py-8">
          <section id="overview" class="scroll-mt-36 space-y-4 sm:space-y-5">
            <!-- ข้อมูลที่คนถามก่อนจองเสมอ — การ์ดเล็กขนาดเท่ากัน 4 ใบ (มือถือ 2×2) -->
            <dl class="facts">
              <div class="fact">
                <span class="fact__icon"><span class="material-symbols-rounded icon-20">login</span></span>
                <dt>{{ $t('เช็คอิน') }}</dt>
                <dd>{{ $t('ตั้งแต่ {time}', { time: stay.check_in_time }) }}</dd>
              </div>
              <div class="fact">
                <span class="fact__icon"><span class="material-symbols-rounded icon-20">logout</span></span>
                <dt>{{ $t('เช็คเอาต์') }}</dt>
                <dd>{{ $t('ก่อน {time}', { time: stay.check_out_time }) }}</dd>
              </div>
              <div v-if="maxGuests" class="fact">
                <span class="fact__icon"><span class="material-symbols-rounded icon-20">group</span></span>
                <dt>{{ $t('พักได้') }}</dt>
                <dd>{{ $t('สูงสุด {n} คน/ห้อง', { n: maxGuests }) }}</dd>
              </div>
              <div class="fact">
                <span class="fact__icon"><span class="material-symbols-rounded icon-20">{{ stay.booking_mode === 'instant' ? 'bolt' : 'mark_email_read' }}</span></span>
                <dt>{{ $t('การจอง') }}</dt>
                <dd>{{ stay.booking_mode === 'instant' ? $t('ยืนยันทันที') : $t('ที่พักยืนยันใน 24 ชม.') }}</dd>
              </div>
            </dl>

            <div v-if="stay.summary || stay.description" class="card">
              <p v-if="stay.summary" class="lead">{{ stay.summary }}</p>
              <p v-if="stay.description" class="body-copy mt-3 whitespace-pre-line" :class="{ 'line-clamp-5': !descOpen && longDesc }">{{ stay.description }}</p>
              <button v-if="longDesc" type="button" class="text-link mt-3" @click="descOpen = !descOpen">
                {{ descOpen ? $t('ย่อ') : $t('อ่านเพิ่มเติม') }}<span class="material-symbols-rounded icon-18">{{ descOpen ? 'expand_less' : 'expand_more' }}</span>
              </button>
              <ul v-if="stay.highlights.length" class="mt-5 grid gap-x-6 gap-y-2.5 border-t border-[var(--color-sand-dark)] pt-5 sm:grid-cols-2">
                <li v-for="h in stay.highlights" :key="h" class="flex items-start gap-2.5 text-[15px] text-[var(--color-text-dark)]">
                  <span class="material-symbols-rounded icon-20 mt-px text-[var(--color-accent)]">check</span>{{ h }}
                </li>
              </ul>
            </div>
          </section>

          <section v-if="stay.community_story" class="card">
            <figure class="story">
              <figcaption class="story__label">{{ $t('เรื่องของชุมชน') }}</figcaption>
              <blockquote class="story__text">{{ stay.community_story }}</blockquote>
              <p v-if="stay.community_name" class="story__by">— {{ stay.community_name }}</p>
            </figure>
          </section>

          <section v-if="stay.amenities.length" class="card">
            <h2 class="sec-title">{{ $t('สิ่งอำนวยความสะดวก') }}</h2>
            <ul class="mt-4 grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-3">
              <li v-for="a in stay.amenities" :key="a.key" class="flex items-center gap-3 text-[15px] text-[var(--color-text-dark)]">
                <span class="material-symbols-rounded icon-22 text-[var(--color-text-mid)]">{{ a.icon }}</span>{{ a.label }}
              </li>
            </ul>
          </section>

          <section id="rooms" class="card scroll-mt-36">
            <div class="flex flex-wrap items-end justify-between gap-2">
              <h2 class="sec-title">{{ $t('ห้องพัก') }}</h2>
              <button v-if="availability" type="button" class="text-link" @click="openDates">
                {{ $t('ราคาสำหรับ {range} · {g}', { range: rangeText, g: $t('{n} คน', { n: guests }) }) }}
                <span class="material-symbols-rounded icon-16">edit</span>
              </button>
            </div>
            <!-- ผังห้องจากมุมสูง — แตะห้องเพื่อเลือกแบบเลือกที่นั่งในรถ -->
            <div v-if="stay.room_map" class="map-block mt-4" data-testid="stay-room-map">
              <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                <p class="sub-title">{{ $t('ผังห้องพัก') }}</p>
                <p class="text-[13px] text-[var(--color-text-muted)]">{{ availability ? $t('แตะห้องที่ว่างเพื่อเลือก เลือกได้หลายห้องในแบบเดียวกัน') : $t('เลือกวันก่อน แล้วแตะห้องที่อยากพักบนผัง') }}</p>
              </div>
              <StayRoomMap class="mt-3" :map="stay.room_map" :statuses="mapStatuses" :selected="selectedRoomIds" :types="stay.room_types" @toggle="onMapRoom" />
              <p v-if="selectedMapRooms.length" class="map-picked mt-3">
                <span class="material-symbols-rounded icon-18">bed</span>
                <span>
                  <strong>{{ selectedMapRooms.map(r => r.name).join(', ') }}</strong> · {{ picked?.name }}
                  <span v-for="r in selectedMapRooms.filter(x => x.note)" :key="r.id" class="block text-[13px] text-[var(--color-text-muted)]">{{ r.name }}: {{ r.note }}</span>
                </span>
              </p>
            </div>
            <div class="mt-4 grid gap-3">
              <article v-for="room in roomRows" :key="room.id" class="room" :class="{ 'room--picked': picked?.id === room.id, 'room--full': availability && room.available_units < room.units_needed }">
                <button v-if="room.photos[0]" type="button" class="room__img" @click="openRoomPhotos(room)">
                  <img :src="room.photos[0]" :alt="room.name" loading="lazy" />
                  <span v-if="room.photos.length > 1" class="room__img-count"><span class="material-symbols-rounded icon-14">photo_library</span>{{ room.photos.length }}</span>
                </button>
                <div class="flex min-w-0 flex-1 flex-col">
                  <h3 class="text-[17px] font-bold leading-snug text-[var(--color-text-dark)]">{{ room.name }}</h3>
                  <p class="room__meta">
                    <span>{{ $t('พักได้ {max_guests} คน/ห้อง', { max_guests: room.max_guests }) }}</span>
                    <span v-if="room.base_guests < room.max_guests">{{ $t('(ราคารวม {base_guests} คน)', { base_guests: room.base_guests }) }}</span>
                    <span v-if="room.breakfast_included" class="text-[var(--color-accent)]">{{ $t('รวมอาหารเช้า') }}</span>
                  </p>
                  <p v-if="room.description" class="mt-2.5 text-[14.5px] leading-relaxed text-[var(--color-text-mid)] line-clamp-3">{{ room.description }}</p>
                  <div class="min-h-5 flex-1" aria-hidden="true"></div>
                  <div class="flex flex-wrap items-end justify-between gap-3 border-t border-[var(--color-sand-dark)] pt-4">
                    <div>
                      <template v-if="room.quote">
                        <span class="price">฿{{ money(room.quote.total_amount) }}</span>
                        <span class="block text-[12.5px] text-[var(--color-text-muted)]">{{ $t('รวม {n} คืน', { n: room.quote.nights }) }}<span v-if="room.units_needed > 1"> · {{ $t('{n} ห้อง', { n: room.units_needed }) }}</span></span>
                      </template>
                      <template v-else>
                        <span class="price">฿{{ money(room.price_per_night) }}</span>
                        <span class="text-[13px] text-[var(--color-text-muted)]"> {{ $t('/คืน') }}</span>
                        <p v-if="room.weekend_price" class="text-[12.5px] text-[var(--color-text-muted)]">{{ $t('คืนศุกร์–เสาร์ ฿{money}', { money: money(room.weekend_price) }) }}</p>
                      </template>
                    </div>
                    <template v-if="availability">
                      <span v-if="room.available_units < room.units_needed" class="full-badge">{{ $t('เต็มในวันที่เลือก') }}</span>
                      <div v-else class="flex items-center gap-3">
                        <span v-if="room.available_units <= 2" class="text-[12.5px] font-semibold text-amber-700">{{ $t('เหลือ {n} ห้อง', { n: room.available_units }) }}</span>
                        <button type="button" class="pick-btn press" :class="{ 'pick-btn--on': picked?.id === room.id }" @click="pick(room)">
                          <span v-if="picked?.id === room.id" class="material-symbols-rounded icon-18">check</span>
                          {{ picked?.id === room.id ? $t('เลือกแล้ว') : $t('เลือกห้องนี้') }}
                        </button>
                      </div>
                    </template>
                    <button v-else type="button" class="pick-btn press" @click="openDates">{{ $t('เลือกวันเพื่อดูราคา') }}</button>
                  </div>
                </div>
              </article>
            </div>
          </section>

          <section v-if="stay.experiences.length" id="experiences" class="card scroll-mt-36">
            <h2 class="sec-title">{{ $t('กิจกรรมกับชุมชน') }}</h2>
            <p class="mt-1 text-[14px] text-[var(--color-text-muted)]">{{ $t('จองพ่วงไปกับที่พักได้ ทำกับคนในชุมชน') }}</p>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
              <label v-for="x in stay.experiences" :key="x.id" class="exp" :class="{ 'exp--on': chosenExperiences.includes(x.id) }">
                <input type="checkbox" :value="x.id" v-model="chosenExperiences" class="sr-only" @change="refreshQuote" />
                <img v-if="x.image" :src="x.image" :alt="x.title" class="exp__img" loading="lazy" />
                <span v-else class="exp__img exp__img--empty"><span class="material-symbols-rounded icon-22">local_activity</span></span>
                <div class="min-w-0 flex-1">
                  <p class="font-semibold leading-snug text-[var(--color-text-dark)]">{{ x.title }}</p>
                  <p class="mt-0.5 text-[13px] text-[var(--color-text-muted)]">{{ $t('฿{money}/คน', { money: money(x.price_per_person) }) }}<span v-if="x.duration_label"> · {{ x.duration_label }}</span></p>
                  <p v-if="x.description" class="mt-1.5 text-[13.5px] leading-relaxed text-[var(--color-text-mid)] line-clamp-2">{{ x.description }}</p>
                </div>
                <span class="exp__check" aria-hidden="true"><span class="material-symbols-rounded icon-18">{{ chosenExperiences.includes(x.id) ? 'check' : 'add' }}</span></span>
              </label>
            </div>
          </section>

          <section id="policies" class="card scroll-mt-36">
            <h2 class="sec-title">{{ $t('ก่อนจอง') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
              <div class="panel">
                <p class="sub-title">{{ $t('กฎของที่พัก') }}</p>
                <p class="mt-3 text-[15px] text-[var(--color-text-dark)]">
                  {{ $t('เช็คอิน {check_in_time} · เช็คเอาต์ {check_out_time}', { check_in_time: stay.check_in_time, check_out_time: stay.check_out_time }) }}
                </p>
                <p v-if="stay.house_rules" class="mt-2 whitespace-pre-line text-[14.5px] leading-relaxed text-[var(--color-text-mid)]">{{ stay.house_rules }}</p>
                <p v-if="stay.license_label" class="mt-4 inline-flex items-center gap-1 text-[12.5px] text-[var(--color-text-muted)]">
                  <span class="material-symbols-rounded icon-16">verified</span>
                  {{ stay.license_label }}<span v-if="stay.license_no"> {{ $t('เลขที่ {license_no}', { license_no: stay.license_no }) }}</span>
                </p>
              </div>
              <div class="panel">
                <StayPolicyTimeline
                  class="policy-plain"
                  :policy-label="$t('ยกเลิกแบบ{label}', { label: stay.cancellation_policy.label })"
                  :schedule="availability?.policy_schedule || null"
                  :lines="stay.cancellation_policy.lines" />
                <p v-if="!availability" class="mt-3 text-[12.5px] text-[var(--color-text-muted)]">{{ $t('เลือกวันเข้าพักเพื่อดูว่ายกเลิกได้ถึงวันไหน คืนเงินกี่ %') }}</p>
              </div>
            </div>
            <StayPolicyTimeline v-if="stay.booking_terms?.length" class="policy-plain panel mt-3" :title="$t('เงื่อนไขการจอง')" :lines="stay.booking_terms" />
          </section>

          <section v-if="stay.trips.length" class="card">
            <h2 class="sec-title">{{ $t('ทริปใกล้ที่พักนี้') }}</h2>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
              <router-link v-for="trip in stay.trips" :key="trip.id" :to="`/trips/${trip.slug}`" class="trip-link group">
                <img v-if="trip.cover_image" :src="trip.cover_image" :alt="trip.title" class="h-16 w-16 shrink-0 rounded-xl object-cover" loading="lazy" />
                <span class="min-w-0 flex-1">
                  <span class="block truncate font-semibold text-[var(--color-text-dark)]">{{ trip.title }}</span>
                  <span v-if="trip.distance_note" class="mt-0.5 block text-[13px] text-[var(--color-text-muted)]">{{ trip.distance_note }}</span>
                </span>
                <span class="material-symbols-rounded icon-20 text-[var(--color-text-muted)] transition-transform group-hover:translate-x-0.5 group-hover:text-[var(--color-text-dark)]">arrow_forward</span>
              </router-link>
            </div>
          </section>

          <section id="reviews" class="card scroll-mt-36">
            <h2 class="sec-title">{{ $t('รีวิวจากผู้เข้าพัก') }}</h2>
            <p v-if="!stay.reviews.length" class="mt-4 text-[15px] text-[var(--color-text-muted)]">{{ $t('ยังไม่มีรีวิว — เป็นคนแรกที่ไปพักแล้วเล่าให้คนอื่นฟังได้เลย') }}</p>
            <template v-else>
              <div v-if="stay.rating_count" class="mt-4 flex items-center gap-4">
                <span class="rating-num tabular-nums">{{ stay.rating_avg.toFixed(1) }}</span>
                <span>
                  <span class="stars" aria-hidden="true">{{ '★'.repeat(Math.round(stay.rating_avg)) }}<span class="stars__off">{{ '★'.repeat(5 - Math.round(stay.rating_avg)) }}</span></span>
                  <span class="mt-1 block text-[13.5px] text-[var(--color-text-muted)]">{{ $t('จาก {n} รีวิวของผู้เข้าพักจริง', { n: stay.rating_count }) }}</span>
                </span>
              </div>
              <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <article v-for="r in stay.reviews" :key="r.id" class="panel">
                  <div class="flex items-center gap-3">
                    <span class="avatar">{{ r.author.slice(0, 1) }}</span>
                    <span class="min-w-0">
                      <span class="block text-[15px] font-semibold text-[var(--color-text-dark)]">{{ r.author }}</span>
                      <span class="block text-[12.5px] text-[var(--color-text-muted)]">{{ reviewDate(r.created_at) }}</span>
                    </span>
                  </div>
                  <span class="stars stars--sm mt-3 block" :aria-label="$t('{n} ดาว', { n: r.rating })">{{ '★'.repeat(r.rating) }}<span class="stars__off">{{ '★'.repeat(5 - r.rating) }}</span></span>
                  <p v-if="r.comment" class="mt-2 text-[15px] leading-relaxed text-[var(--color-text-dark)]">{{ r.comment }}</p>
                  <p v-if="r.host_reply" class="reply mt-4">
                    <span class="block text-[12.5px] font-semibold text-[var(--color-text-dark)]">{{ $t('เจ้าของที่พัก:') }}</span>
                    {{ r.host_reply }}
                  </p>
                </article>
              </div>
            </template>
          </section>
        </div>

        <!-- ── กล่องจอง ── -->
        <aside class="self-start pb-8 lg:sticky lg:top-32 lg:py-8">
          <div id="book" ref="bookEl" class="book-card scroll-mt-36">
            <div class="flex items-start justify-between gap-3">
              <div>
                <template v-if="quote">
                  <span class="price price--lg">฿{{ money(quote.total_amount) }}</span>
                  <span class="block text-[13px] text-[var(--color-text-muted)]">{{ $t('รวม {n} คืน', { n: quote.nights }) }}</span>
                </template>
                <template v-else-if="priceFrom !== null">
                  <span class="block text-[12.5px] text-[var(--color-text-muted)]">{{ $t('เริ่มต้น') }}</span>
                  <span class="price price--lg">฿{{ money(priceFrom) }}</span>
                  <span class="text-[14px] text-[var(--color-text-muted)]"> {{ $t('/คืน') }}</span>
                </template>
              </div>
              <span v-if="stay.rating_count" class="mt-1 inline-flex items-center gap-1 text-[13.5px] text-[var(--color-text-mid)]">
                <span class="material-symbols-rounded icon-16 filled text-[var(--color-text-dark)]">star</span>
                <strong class="font-semibold text-[var(--color-text-dark)]">{{ stay.rating_avg.toFixed(1) }}</strong>
                <span class="text-[var(--color-text-muted)]">· {{ $t('{n} รีวิว', { n: stay.rating_count }) }}</span>
              </span>
            </div>

            <!-- วันที่ + ผู้เข้าพัก (ชุดเดียวกับกล่องค้นหาหน้ารายการ) -->
            <div ref="datesEl" class="relative mt-5">
              <div class="dg">
                <button type="button" class="dg__dates" :class="{ 'is-open': datesOpen }" :aria-expanded="datesOpen" data-testid="stay-detail-dates" @click="datesOpen = !datesOpen">
                  <span class="dg__half">
                    <span class="dg__label">{{ $t('เช็คอิน') }}</span>
                    <span class="dg__value" :class="{ 'is-empty': !checkIn }">{{ checkIn ? shortDate(checkIn) : $t('เพิ่มวัน') }}</span>
                  </span>
                  <span class="dg__sep" aria-hidden="true"></span>
                  <span class="dg__half">
                    <span class="dg__label">{{ $t('เช็คเอาต์') }}</span>
                    <span class="dg__value" :class="{ 'is-empty': !checkOut }">{{ checkOut ? shortDate(checkOut) : $t('เพิ่มวัน') }}</span>
                  </span>
                </button>
                <div class="dg__guests">
                  <span class="min-w-0">
                    <span class="dg__label">{{ $t('ผู้เข้าพัก') }}</span>
                    <span class="dg__value">{{ $t('{n} คน', { n: guests }) }}</span>
                  </span>
                  <span class="flex items-center gap-1.5">
                    <button type="button" class="step press" :disabled="guests <= 1" :aria-label="$t('ลด')" @click="setGuests(guests - 1)"><span class="material-symbols-rounded icon-18">remove</span></button>
                    <button type="button" class="step press" :disabled="guests >= 20" :aria-label="$t('เพิ่ม')" @click="setGuests(guests + 1)"><span class="material-symbols-rounded icon-18">add</span></button>
                  </span>
                </div>
              </div>
              <div v-if="datesOpen" class="dates-pop">
                <StayDateRangePicker
                  v-model:check-in="checkIn"
                  v-model:check-out="checkOut"
                  :months="wide ? 2 : 1"
                  :max-nights="maxNights"
                  @done="datesOpen = false"
                />
              </div>
            </div>

            <p v-if="availError" class="mt-3 text-sm font-semibold text-red-600">{{ availError }}</p>
            <template v-else-if="!availability">
              <button type="button" class="book-btn press mt-4" @click="openDates">{{ $t('เลือกวันเพื่อดูห้องว่างและราคาจริง') }}</button>
            </template>
            <p v-else-if="!picked" class="hint mt-4" :class="{ 'hint--accent': freeRooms }">
              <span class="material-symbols-rounded icon-18">{{ freeRooms ? 'bed' : 'event_busy' }}</span>
              <span>{{ freeRooms ? $t('มีห้องว่าง {freeRooms} แบบ — เลือกห้องด้านซ้าย', { freeRooms }) : $t('ไม่มีห้องว่างในวันที่เลือก ลองเปลี่ยนวันนะครับ') }}</span>
            </p>
            <button v-if="availability && !picked && freeRooms" type="button" class="book-btn book-btn--soft press mt-3 lg:hidden" @click="jump('rooms')">{{ $t('ดูห้องที่ว่าง') }}</button>

            <template v-if="picked">
              <div class="mt-5 border-t border-[var(--color-sand-dark)] pt-4">
                <div class="flex items-center justify-between gap-2">
                  <p class="font-semibold text-[var(--color-text-dark)]">{{ picked.name }}</p>
                  <button v-if="pickedUsesMap" type="button" class="text-link text-[13px]" @click="jump('rooms')">{{ $t('เปลี่ยนห้องบนผัง') }}</button>
                  <select v-else v-model.number="units" @change="refreshQuote" class="rounded-lg border border-[var(--color-sand-dark)] bg-white px-2 py-1 text-[13px]" :aria-label="$t('{n} ห้อง', { n: units })">
                    <option v-for="n in unitOptions" :key="n" :value="n">{{ $t('{n} ห้อง', { n }) }}</option>
                  </select>
                </div>
                <p v-if="pickedUsesMap && selectedMapRooms.length" class="mt-1 text-[13.5px] text-[var(--color-text-mid)]">{{ $t('ห้อง {rooms}', { rooms: selectedMapRooms.map(r => r.name).join(', ') }) }}</p>
                <div v-if="quote" class="mt-3 space-y-1.5 text-[14px]">
                  <div class="row"><span>{{ $t('ค่าห้อง {nights} คืน × {units} ห้อง', { nights: quote.nights, units }) }}</span><span>฿{{ money(quote.room_amount) }}</span></div>
                  <div v-if="quote.extra_guest_amount" class="row"><span>{{ $t('คนเพิ่ม {extra_guests} คน', { extra_guests: quote.extra_guests }) }}</span><span>฿{{ money(quote.extra_guest_amount) }}</span></div>
                  <div v-for="x in quote.experiences" :key="x.id" class="row"><span>{{ x.title }} × {{ x.people }}</span><span>฿{{ money(x.amount) }}</span></div>
                  <div class="row total"><span>{{ $t('รวม') }}</span><span>฿{{ money(quote.total_amount) }}</span></div>
                </div>
                <p v-if="quoteError" class="mt-2 text-sm font-semibold text-red-600">{{ quoteError }}</p>
              </div>

              <template v-if="auth.isLoggedIn">
                <label class="field mt-4"><span>{{ $t('ชื่อผู้เข้าพัก') }}</span><input v-model="guestName" maxlength="150" /></label>
                <label class="field mt-2.5"><span>{{ $t('เบอร์โทร') }}</span><input v-model="guestPhone" inputmode="tel" maxlength="30" /></label>
                <label class="field mt-2.5"><span>{{ $t('ถึงเจ้าของที่พัก (ไม่บังคับ)') }}</span><textarea v-model="note" rows="2" maxlength="1000" :placeholder="$t('เช่น ถึงประมาณ 2 ทุ่ม / แพ้อาหารทะเล')"></textarea></label>
                <label v-if="tripBookingRef" class="mt-2.5 flex items-center gap-2 text-[13px] text-[var(--color-text-mid)]">
                  <input type="checkbox" v-model="linkTrip" /> {{ $t('ผูกกับการจองทริป {tripBookingRef}', { tripBookingRef }) }}
                </label>
                <label class="field mt-2.5"><span>{{ $t('ส่งใบยืนยันไปอีเมลอื่นด้วย (ไม่บังคับ)') }}</span><input v-model="guestEmail" type="email" inputmode="email" maxlength="150" placeholder="name@example.com" /></label>
                <p v-if="quote?.policy_schedule?.free_until_label" class="mt-3 flex items-center gap-1 text-[13px] font-semibold text-emerald-700">
                  <span class="material-symbols-rounded icon-18">event_available</span>{{ quote.policy_schedule.free_until_label }}
                </p>
                <button type="button" class="book-btn press mt-4" :disabled="!quote || submitting || !guestName.trim() || !guestPhone.trim()" @click="submit">
                  {{ submitting ? $t('กำลังจอง…') : stay.booking_mode === 'instant' ? $t('จองและไปชำระเงิน') : $t('ส่งคำขอจอง') }}
                </button>
              </template>
              <router-link v-else :to="{ name: 'login', query: { redirect: $route.fullPath } }" class="book-btn press mt-4 text-center"> {{ $t('เข้าสู่ระบบเพื่อจอง') }} </router-link>
            </template>

            <p class="mt-4 text-center text-[12.5px] leading-relaxed text-[var(--color-text-muted)]">
              {{ stay.booking_mode === 'instant' ? $t('ยืนยันห้องทันทีหลังชำระเงิน (ภายใน {payment_minutes} นาที)', { payment_minutes: stay.payment_minutes }) : $t('ส่งคำขอก่อน ที่พักยืนยันห้องว่างภายใน 24 ชม. แล้วค่อยจ่าย') }}
            </p>
          </div>
          <StayContactCard class="contact-plain mt-4" :slug="stay.slug" :contact="stay.contact" />
        </aside>
      </div>

      <!-- ── แถบจองติดขอบล่าง (มือถือ/แท็บเล็ต — จอใหญ่มีกล่องจองข้าง ๆ อยู่แล้ว) ── -->
      <div class="lg:hidden fixed inset-x-0 bottom-0 z-40 border-t border-[var(--color-sand-dark)] bg-white/95 px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] backdrop-blur-md">
        <div class="flex items-center gap-3">
          <div class="min-w-0 flex-1">
            <template v-if="quote">
              <p class="price text-xl">฿{{ money(quote.total_amount) }}</p>
              <p class="text-[12px] text-[var(--color-text-muted)]">{{ $t('รวม {n} คืน', { n: quote.nights }) }}</p>
            </template>
            <template v-else>
              <p v-if="priceFrom !== null" class="price text-xl">฿{{ money(priceFrom) }}<span class="text-[13px] font-normal text-[var(--color-text-muted)]"> {{ $t('/คืน') }}</span></p>
              <p class="truncate text-[12px] text-[var(--color-text-muted)]">{{ availability ? rangeText : $t('เริ่มต้น') }}</p>
            </template>
          </div>
          <button type="button" class="book-btn press !w-auto px-7" @click="mobileCta">
            {{ !availability ? $t('เลือกวัน') : !picked ? $t('เลือกห้อง') : $t('ไปจอง') }}
          </button>
        </div>
      </div>

      <ReviewMediaLightbox v-model="lightbox" :label="$t('รูปที่พัก')" />
    </template>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { DATE_LOCALE } from '@/i18n';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import api from '../lib/axios';
import { useAuthStore } from '../stores/auth';
import { useToast } from '../lib/toast';
import ReviewMediaLightbox from '../components/ReviewMediaLightbox.vue';
import StayContactCard from '../components/stays/StayContactCard.vue';
import StayDateRangePicker from '../components/stays/StayDateRangePicker.vue';
import StayPolicyTimeline from '../components/stays/StayPolicyTimeline.vue';
import StaySaveButton from '../components/stays/StaySaveButton.vue';
import StayRoomMap from '../components/stays/StayRoomMap.vue';
import { useSavedStaysStore } from '../stores/savedStays';
import { moneyWhole as money } from '../lib/money';
import { apiErrorMessage } from '../lib/apiError';
import { createRequestIds } from '../lib/requestId';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const toast = useToast();
const saved = useSavedStaysStore();

const loading = ref(true);
const notFound = ref(false);
const stay = ref(null);

const checkIn = ref(String(route.query.check_in || ''));
const checkOut = ref(String(route.query.check_out || ''));
const guests = ref(Number(route.query.guests) || 2);
const availability = ref(null);
const availError = ref('');
const picked = ref(null);
const units = ref(1);
// ห้องที่แตะเลือกบนผัง (ที่พักที่มีผังห้อง) — ห้องแบบเดียวกันทั้งหมด
const selectedRoomIds = ref([]);
const chosenExperiences = ref([]);
const quote = ref(null);
const quoteError = ref('');
const guestName = ref(auth.user?.name || '');
const guestPhone = ref(auth.user?.phone || '');
const guestEmail = ref('');
const note = ref('');
const submitting = ref(false);
const requestIds = createRequestIds();
// มาจากหน้าใบจองทริป "จองที่พักคืนก่อน/หลังทริป"
const tripBookingRef = String(route.query.booking || '');
const linkTrip = ref(!!tripBookingRef);

// ── หน้าตา: รูป แท็บ ปฏิทิน ─────────────────────────────────────────
const maxNights = 14; // ตรงกับ config stays.max_nights — เซิร์ฟเวอร์ตรวจซ้ำอยู่แล้ว
const datesOpen = ref(false);
const datesEl = ref(null);
const bookEl = ref(null);
const swipeEl = ref(null);
const swipeIndex = ref(0);
const lightbox = ref(null);
const descOpen = ref(false);
const activeSection = ref('overview');
const wide = ref(typeof window !== 'undefined' && window.matchMedia('(min-width: 768px)').matches);

/** ปก + แกลเลอรี ไม่ซ้ำกัน */
const photos = computed(() => {
  if (!stay.value) return [];
  return [...new Set([stay.value.cover_image, ...(stay.value.gallery || [])].filter(Boolean))];
});
const maxGuests = computed(() => Math.max(0, ...(stay.value?.room_types || []).map(r => r.max_guests || 0)));
const priceFrom = computed(() => {
  const prices = (stay.value?.room_types || []).map(r => Number(r.price_per_night)).filter(n => n > 0);
  return prices.length ? Math.min(...prices) : null;
});
const longDesc = computed(() => (stay.value?.description || '').length > 420);

const sections = computed(() => [
  { id: 'overview', label: $t('ภาพรวม') },
  { id: 'rooms', label: $t('ห้องพัก') },
  ...(stay.value?.experiences?.length ? [{ id: 'experiences', label: $t('กิจกรรม') }] : []),
  { id: 'policies', label: $t('ก่อนจอง') },
  { id: 'reviews', label: stay.value?.rating_count ? $t('รีวิว ({n})', { n: stay.value.rating_count }) : $t('รีวิว') },
]);

function parseYmd(s) {
  const [y, m, d] = s.split('-').map(Number);
  return new Date(y, m - 1, d);
}
const shortFmt = new Intl.DateTimeFormat(DATE_LOCALE, { weekday: 'short', day: 'numeric', month: 'short' });
const shortDate = (s) => shortFmt.format(parseYmd(s));
const rangeText = computed(() => (checkIn.value && checkOut.value ? `${shortDate(checkIn.value)} – ${shortDate(checkOut.value)}` : ''));
const reviewFmt = new Intl.DateTimeFormat(DATE_LOCALE, { month: 'long', year: 'numeric' });
const reviewDate = (iso) => (iso ? reviewFmt.format(new Date(iso)) : '');

function jump(id) {
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

/** เปิดปฏิทิน — จอเล็กเลื่อนลงไปที่กล่องจองก่อน (กล่องอยู่ท้ายเนื้อหา) */
function openDates() {
  if (!window.matchMedia('(min-width: 1024px)').matches) {
    bookEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  datesOpen.value = true;
}

function mobileCta() {
  if (!availability.value) openDates();
  else if (!picked.value) jump('rooms');
  else jump('book');
}

function openPhotos(index) {
  lightbox.value = { items: photos.value.map(url => ({ type: 'image', url })), index, author: stay.value.name };
}
function openRoomPhotos(room) {
  lightbox.value = { items: room.photos.map(url => ({ type: 'image', url })), index: 0, author: room.name };
}
function onSwipe() {
  const el = swipeEl.value;
  if (el) swipeIndex.value = Math.round(el.scrollLeft / Math.max(1, el.clientWidth));
}

async function share() {
  const url = window.location.href;
  try {
    if (navigator.share) {
      await navigator.share({ title: stay.value.name, url });
      return;
    }
    await navigator.clipboard.writeText(url);
    toast.success($t('คัดลอกลิงก์แล้ว'));
  } catch {
    // ผู้ใช้กดยกเลิกหน้าต่างแชร์ — ไม่ต้องแจ้งอะไร
  }
}

let guestsTimer;
function setGuests(n) {
  guests.value = n;
  syncQuery();
  clearTimeout(guestsTimer);
  if (checkIn.value && checkOut.value) guestsTimer = setTimeout(onDates, 300);
}

/** วันที่/จำนวนคนอยู่ใน URL ด้วย — รีเฟรชหรือแชร์ลิงก์แล้วได้ราคาเดิม */
function syncQuery() {
  const query = { ...route.query, check_in: checkIn.value || undefined, check_out: checkOut.value || undefined, guests: guests.value !== 2 ? guests.value : undefined };
  router.replace({ query: Object.fromEntries(Object.entries(query).filter(([, v]) => v !== undefined)) }).catch(() => {});
}

// เลือกวันครบคู่ = ดูห้องว่างทันที แล้วปิดปฏิทิน · ล้างวัน = กลับไปราคาเริ่มต้น
watch([checkIn, checkOut], ([a, b]) => {
  if (a && b) {
    datesOpen.value = false;
    syncQuery();
    onDates();
  } else if (!a && !b) {
    syncQuery();
    onDates();
  }
});

function onDocDown(e) {
  if (datesOpen.value && datesEl.value && !datesEl.value.contains(e.target)) datesOpen.value = false;
}

// แท็บที่กำลังอ่านอยู่ — ส่วนที่ผ่านเส้นใต้แถบแท็บล่าสุด
let observer;
function watchSections() {
  observer?.disconnect();
  if (typeof IntersectionObserver === 'undefined') return;
  observer = new IntersectionObserver((entries) => {
    const seen = entries.filter(e => e.isIntersecting).sort((x, y) => x.boundingClientRect.top - y.boundingClientRect.top);
    if (seen[0]) activeSection.value = seen[0].target.id;
  }, { rootMargin: '-140px 0px -55% 0px' });
  sections.value.forEach(s => {
    const el = document.getElementById(s.id);
    if (el) observer.observe(el);
  });
}

let mq;
const onMq = (e) => { wide.value = e.matches; };
onMounted(() => {
  document.addEventListener('mousedown', onDocDown);
  mq = window.matchMedia('(min-width: 768px)');
  mq.addEventListener?.('change', onMq);
});
onBeforeUnmount(() => {
  document.removeEventListener('mousedown', onDocDown);
  mq?.removeEventListener?.('change', onMq);
  observer?.disconnect();
  clearTimeout(guestsTimer);
});

const roomRows = computed(() => {
  if (!stay.value) return [];
  if (!availability.value) return stay.value.room_types;
  return availability.value.rooms;
});

const freeRooms = computed(() => (availability.value?.rooms || []).filter(r => r.available_units >= r.units_needed).length);

const unitOptions = computed(() => {
  if (!picked.value) return [1];
  const max = Math.min(picked.value.available_units, 10);
  const min = picked.value.units_needed || 1;
  return Array.from({ length: Math.max(0, max - min + 1) }, (_, i) => min + i);
});

// ── ผังห้อง ──────────────────────────────────────────────────────
const mapRooms = computed(() => stay.value?.room_map?.rooms || []);
const typeUsesMap = (typeId) => mapRooms.value.some(r => r.room_type_id === typeId);
const pickedUsesMap = computed(() => !!picked.value && typeUsesMap(picked.value.id));
const mapStatuses = computed(() => {
  if (!availability.value) return null;
  return Object.fromEntries((availability.value.room_statuses || []).map(r => [r.id, r.status]));
});
const selectedMapRooms = computed(() => selectedRoomIds.value.map(id => mapRooms.value.find(r => r.id === id)).filter(Boolean));

/** ห้องว่างของแบบนี้ตามลำดับบนผัง — กด "เลือกห้องนี้" จากการ์ดแล้วระบบเลือกห้องให้ก่อน แตะเปลี่ยนได้ */
function freeMapRoomIds(typeId) {
  return mapRooms.value
    .filter(r => r.room_type_id === typeId && (mapStatuses.value?.[r.id] || 'free') === 'free')
    .map(r => r.id);
}

function onMapRoom(mapRoom) {
  if (!availability.value) {
    openDates();
    return;
  }
  if ((mapStatuses.value?.[mapRoom.id] || 'free') !== 'free') return;
  const type = availability.value.rooms.find(r => r.id === mapRoom.room_type_id);
  if (!type) return;

  if (picked.value?.id !== type.id) {
    // แตะห้องของอีกแบบ = เปลี่ยนไปแบบนั้น (ใบจองหนึ่งใบเป็นห้องแบบเดียวกัน)
    picked.value = type;
    selectedRoomIds.value = [mapRoom.id];
  } else if (selectedRoomIds.value.includes(mapRoom.id)) {
    selectedRoomIds.value = selectedRoomIds.value.filter(id => id !== mapRoom.id);
    if (!selectedRoomIds.value.length) {
      picked.value = null;
      quote.value = null;
      quoteError.value = '';
      return;
    }
  } else if (selectedRoomIds.value.length < 10) {
    selectedRoomIds.value = [...selectedRoomIds.value, mapRoom.id];
  }
  units.value = selectedRoomIds.value.length;
  refreshQuote();
}

async function onDates() {
  picked.value = null;
  selectedRoomIds.value = [];
  quote.value = null;
  availError.value = '';
  if (!checkIn.value || !checkOut.value) { availability.value = null; return; }
  if (checkOut.value <= checkIn.value) { availError.value = $t('วันเช็คเอาต์ต้องอยู่หลังวันเช็คอิน'); availability.value = null; return; }
  try {
    const res = await api.get(`/stays/${stay.value.slug}/availability`, {
      params: { check_in: checkIn.value, check_out: checkOut.value, guests: guests.value },
    });
    availability.value = res.data.data;
  } catch (err) {
    availability.value = null;
    availError.value = apiErrorMessage(err, $t('ดูห้องว่างไม่สำเร็จ'));
  }
}

function pick(room) {
  picked.value = room;
  units.value = room.units_needed || 1;
  if (typeUsesMap(room.id)) {
    selectedRoomIds.value = freeMapRoomIds(room.id).slice(0, units.value);
    units.value = Math.max(1, selectedRoomIds.value.length);
  } else {
    selectedRoomIds.value = [];
  }
  refreshQuote();
}

async function refreshQuote() {
  if (!picked.value) return;
  quoteError.value = '';
  try {
    const res = await api.post(`/stays/${stay.value.slug}/quote`, bookingBody());
    quote.value = res.data.data;
  } catch (err) {
    quote.value = null;
    quoteError.value = apiErrorMessage(err, $t('คิดราคาไม่สำเร็จ'));
  }
}

function bookingBody() {
  return {
    room_type_id: picked.value.id,
    room_ids: pickedUsesMap.value ? selectedRoomIds.value : undefined,
    check_in: checkIn.value,
    check_out: checkOut.value,
    units: units.value,
    guests: guests.value,
    experiences: chosenExperiences.value.map(id => ({ id })),
    guest_name: guestName.value.trim(),
    guest_phone: guestPhone.value.trim(),
    guest_email: guestEmail.value.trim() || null,
    note: note.value.trim() || null,
    trip_booking_ref: linkTrip.value && tripBookingRef ? tripBookingRef : null,
  };
}

async function submit() {
  submitting.value = true;
  try {
    // กดใหม่หลังเน็ตหลุดด้วยข้อมูลเดิม = รหัสเดิม เซิร์ฟเวอร์จึงคืนใบจองใบเดิม
    const body = bookingBody();
    const res = await api.post(`/stays/${stay.value.slug}/bookings`, { ...body, client_request_id: requestIds.idFor(body) });
    requestIds.clear();
    toast.success(res.data.message);
    router.push(`/stays/bookings/${res.data.data.ref}`);
  } catch (err) {
    toast.error(apiErrorMessage(err, $t('จองไม่สำเร็จ')));
    // ห้องอาจเพิ่งเต็ม — โหลดห้องว่างใหม่
    if (err.response?.status === 422) onDates();
  } finally {
    submitting.value = false;
  }
}

async function load(slug) {
  loading.value = true;
  notFound.value = false;
  try {
    const res = await api.get(`/stays/${slug}`);
    stay.value = res.data.data;
    document.title = $t('{name} | ที่พักชุมชน | ลุยเลเขา', { name: stay.value.name });
    if (checkIn.value && checkOut.value) onDates();
    loading.value = false;
    await nextTick();
    watchSections();
  } catch {
    notFound.value = true;
  } finally {
    loading.value = false;
  }
}

watch(() => route.params.slug, (slug) => slug && load(slug), { immediate: true });
</script>

<style scoped>
/* แนวเรียบหรู: พื้นขาว แบ่งส่วนด้วยเส้นบาง ตัวหนาเฉพาะที่ต้องเด่น กล่องจริงมีแค่การ์ดห้องกับกล่องจอง */
.filled { font-variation-settings: 'FILL' 1; }
.stay-page { --line: #ececec; --ink: var(--color-text-dark); }

.crumbs { display: flex; align-items: center; gap: 0.5rem; font-size: 13px; color: var(--color-text-muted); }
.eyebrow { display: flex; flex-wrap: wrap; align-items: center; gap: 0.35rem 1rem; font-size: 13px; font-weight: 600; letter-spacing: 0.04em; color: var(--color-text-muted); }
.eyebrow__accent { display: inline-flex; align-items: center; gap: 0.2rem; color: var(--color-accent); }
.stay-title { margin-top: 0.4rem; font-size: 1.75rem; font-weight: 800; line-height: 1.2; letter-spacing: -0.01em; color: var(--ink); }
@media (min-width: 768px) { .stay-title { font-size: 2.25rem; } }
.meta { margin-top: 0.5rem; display: flex; flex-wrap: wrap; align-items: center; gap: 0.25rem 0; font-size: 14.5px; color: var(--color-text-mid); }
.meta__item { display: inline-flex; align-items: center; gap: 0.3rem; }
.meta__item--place { flex-basis: 100%; }
@media (min-width: 640px) {
  .meta__item--place { flex-basis: auto; }
  .meta__item + .meta__item::before { content: '·'; margin: 0 0.6rem; color: var(--color-text-muted); }
}
.stay-page .save-quiet { padding: 0.5rem 0.85rem; border-color: transparent; border-radius: 0.75rem; background: transparent; font-weight: 600; transition: background-color .15s ease; }
.stay-page .save-quiet:hover { background: var(--color-sand); }
.ghost-btn { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.5rem 0.85rem; border-radius: 0.75rem; font-size: 14px; font-weight: 600; color: var(--ink); text-decoration: underline; text-decoration-color: transparent; text-underline-offset: 4px; transition: background-color .15s ease; }
.ghost-btn:hover { background: var(--color-sand); }

/* โมเสกรูป — ช่องไฟบาง ชี้แล้วภาพอื่นจางลงนิด ๆ */
.mosaic { position: relative; height: 420px; gap: 6px; border-radius: 1.25rem; overflow: hidden; grid-template-columns: repeat(4, minmax(0, 1fr)); grid-template-rows: repeat(2, minmax(0, 1fr)); }
.mosaic__item { position: relative; display: block; overflow: hidden; background: var(--color-sand); cursor: zoom-in; transition: filter .3s ease; }
.mosaic__item img { width: 100%; height: 100%; object-fit: cover; transition: transform .6s cubic-bezier(.2,.7,.2,1); }
.mosaic__item:hover img { transform: scale(1.03); }
.mosaic:hover .mosaic__item:not(:hover) { filter: brightness(.88); }
.mosaic__item:first-child { grid-column: span 2; grid-row: span 2; }
.mosaic--1 .mosaic__item:first-child { grid-column: span 4; }
.mosaic--2 .mosaic__item { grid-column: span 2; grid-row: span 2; }
.mosaic--3 .mosaic__item:not(:first-child) { grid-column: span 2; }
.mosaic--4 .mosaic__item:nth-child(4) { grid-column: span 2; }
.mosaic__all { position: absolute; right: 1.25rem; bottom: 1.25rem; display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.5rem 0.95rem; border-radius: 0.7rem; background: #fff; border: 1px solid var(--ink); font-size: 13.5px; font-weight: 600; color: var(--ink); }
.mosaic__all:hover { background: var(--color-sand); }
.swipe { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; }
.swipe__item { flex: 0 0 100%; aspect-ratio: 4 / 3; scroll-snap-align: start; background: var(--color-sand); }
.swipe__item img { width: 100%; height: 100%; object-fit: cover; }
.swipe__count { position: absolute; right: 0.85rem; bottom: 0.85rem; padding: 0.2rem 0.65rem; border-radius: 0.5rem; background: rgba(0,0,0,.5); color: #fff; font-size: 12px; font-weight: 600; }

.page-tab { position: relative; flex-shrink: 0; padding: 1rem 0; font-size: 14.5px; font-weight: 500; color: var(--color-text-muted); white-space: nowrap; transition: color .15s ease; }
.page-tab:hover { color: var(--ink); }
.page-tab.is-active { color: var(--ink); font-weight: 600; }
.page-tab.is-active::after { content: ''; position: absolute; left: 0; right: 0; bottom: -1px; height: 2px; background: var(--ink); }

/* ทุกส่วนเป็นการ์ดขาวขอบบาง มุม 16px ไม่มีเงา — ชุดเดียวกับการ์ดหน้าแรก */
.card { padding: 1.25rem; border-radius: 1rem; background: #fff; border: 1px solid var(--line); }
@media (min-width: 640px) { .card { padding: 1.5rem 1.75rem; } }
/* กล่องย่อยในการ์ด (นโยบาย รีวิว) */
.panel { padding: 1rem 1.1rem; border-radius: 0.75rem; background: #fafafa; border: 1px solid var(--line); }
.sec-title { font-size: 20px; font-weight: 700; line-height: 1.3; color: var(--ink); }
.sub-title { font-size: 15px; font-weight: 700; color: var(--ink); }
.lead { font-size: 17px; font-weight: 600; line-height: 1.5; color: var(--ink); }
.body-copy { font-size: 15px; line-height: 1.7; color: var(--color-text-mid); }
.text-link { display: inline-flex; align-items: center; gap: 0.2rem; font-size: 13.5px; font-weight: 600; color: var(--ink); text-decoration: underline; text-underline-offset: 4px; text-decoration-color: var(--color-sand-dark); }
.text-link:hover { text-decoration-color: currentColor; }

.facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem; }
@media (min-width: 768px) { .facts { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
.fact { display: flex; flex-direction: column; gap: 0.15rem; padding: 1rem; border-radius: 1rem; background: #fff; border: 1px solid var(--line); }
.fact__icon { display: inline-flex; height: 2.25rem; width: 2.25rem; margin-bottom: 0.5rem; align-items: center; justify-content: center; border-radius: 0.65rem; background: var(--color-accent-tint); color: var(--color-accent); }
.fact dt { font-size: 12.5px; color: var(--color-text-muted); }
.fact dd { font-size: 14.5px; font-weight: 700; line-height: 1.35; color: var(--ink); }

.story__label { font-size: 13px; font-weight: 700; color: var(--color-accent); }
.story { padding-left: 1rem; border-left: 2px solid var(--color-accent); }
.story__text { margin-top: 0.5rem; white-space: pre-line; font-size: 15.5px; line-height: 1.7; color: var(--ink); }
.story__by { margin-top: 0.6rem; font-size: 13px; color: var(--color-text-muted); }

/* ห้องพัก — การ์ดขอบบาง ไม่มีเงา */
.room { display: flex; gap: 1.25rem; padding: 0.85rem; border-radius: 0.85rem; background: #fff; border: 1px solid var(--line); transition: border-color .15s ease, box-shadow .15s ease; }
.room:hover { border-color: #dadada; }
.room--picked { border-color: var(--ink); box-shadow: inset 0 0 0 1px var(--ink); }
.room--full { opacity: 0.6; }
.room__img { position: relative; display: block; width: 200px; aspect-ratio: 4 / 3; align-self: flex-start; border-radius: 0.65rem; overflow: hidden; flex-shrink: 0; background: var(--color-sand); cursor: zoom-in; }
.room__img img { width: 100%; height: 100%; object-fit: cover; transition: transform .6s cubic-bezier(.2,.7,.2,1); }
.room__img:hover img { transform: scale(1.04); }
.room__img-count { position: absolute; right: 0.5rem; bottom: 0.5rem; display: inline-flex; align-items: center; gap: 0.2rem; padding: 0.1rem 0.45rem; border-radius: 0.4rem; background: rgba(0,0,0,.5); color: #fff; font-size: 11px; font-weight: 600; }
.room__meta { margin-top: 0.4rem; display: flex; flex-wrap: wrap; font-size: 13.5px; color: var(--color-text-muted); }
.room__meta > span + span::before { content: '·'; margin: 0 0.45rem; color: var(--color-text-muted); }
.price { font-size: 20px; font-weight: 700; letter-spacing: -0.01em; color: var(--ink); font-variant-numeric: tabular-nums; }
.price--lg { font-size: 24px; }
.pick-btn { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.6rem 1.25rem; border-radius: 0.75rem; border: 1px solid var(--ink); background: #fff; color: var(--ink); font-size: 14px; font-weight: 600; transition: background-color .15s ease, color .15s ease; }
.pick-btn:hover { background: var(--ink); color: #fff; }
.pick-btn--on, .pick-btn--on:hover { background: var(--color-accent); border-color: var(--color-accent); color: #fff; }
.full-badge { font-size: 13.5px; font-weight: 600; color: #b91c1c; }

.exp { position: relative; display: flex; gap: 0.85rem; padding: 0.85rem; padding-right: 3rem; border-radius: 0.85rem; background: #fff; border: 1px solid var(--line); cursor: pointer; transition: border-color .15s ease; }
.exp:hover { border-color: #dadada; }
.exp--on { border-color: var(--ink); box-shadow: inset 0 0 0 1px var(--ink); }
.exp__img { width: 64px; height: 64px; border-radius: 0.7rem; object-fit: cover; flex-shrink: 0; }
.exp__img--empty { display: inline-flex; align-items: center; justify-content: center; background: var(--color-sand); color: var(--color-text-muted); }
.exp__check { position: absolute; right: 0.9rem; top: 0.9rem; display: inline-flex; height: 1.75rem; width: 1.75rem; align-items: center; justify-content: center; border-radius: 999px; border: 1px solid var(--color-sand-dark); color: var(--ink); transition: all .15s ease; }
.exp--on .exp__check { background: var(--ink); border-color: var(--ink); color: #fff; }

/* นโยบายยกเลิก: ใช้คอมโพเนนต์เดิม แต่ไม่ต้องมีกรอบ */
.stay-page .policy-plain { padding: 0; border: 0; border-radius: 0; background: transparent; }
.stay-page .policy-plain.panel { padding: 1rem 1.1rem; border: 1px solid var(--line); border-radius: 0.75rem; background: #fafafa; }
.policy-plain :deep(.policy__title) { font-size: 15px; font-weight: 700; }
.stay-page .policy-plain > :deep(div:first-child) { flex-direction: column; gap: 0.15rem; }
.policy-plain :deep(.policy__tag) { background: transparent; padding: 0; color: var(--color-text-muted); font-weight: 500; font-size: 13px; }
.policy-plain :deep(.policy__lines) { margin-top: 0.6rem; gap: 0.3rem; font-size: 14px; line-height: 1.6; }

.trip-link { display: flex; align-items: center; gap: 0.85rem; padding: 0.6rem; padding-right: 1rem; border-radius: 0.85rem; border: 1px solid var(--line); transition: border-color .15s ease; }
.trip-link:hover { border-color: #dadada; }

.rating-num { display: inline-flex; height: 3.25rem; min-width: 3.25rem; align-items: center; justify-content: center; padding: 0 0.6rem; border-radius: 0.75rem; background: var(--color-primary); color: #fff; font-size: 22px; font-weight: 800; }
.stars { font-size: 15px; letter-spacing: 0.08em; color: var(--ink); line-height: 1; }
.stars--sm { font-size: 12px; }
.stars__off { color: var(--color-sand-dark); }
.avatar { display: inline-flex; height: 2.25rem; width: 2.25rem; flex-shrink: 0; align-items: center; justify-content: center; border-radius: 999px; background: var(--color-primary); color: #fff; font-size: 14px; font-weight: 700; }
.reply { padding-left: 0.9rem; border-left: 2px solid var(--line); font-size: 14px; line-height: 1.6; color: var(--color-text-mid); }

/* กล่องจอง — การ์ดเรียบขอบบาง ไม่มีเงา (แบบเดียวกับการ์ดหน้าแรก) */
.book-card { padding: 1.25rem; border-radius: 0.875rem; background: #fff; border: 1px solid var(--line); }
.stay-page .contact-plain { border-color: var(--line); border-radius: 1rem; }
/* วันที่ + ผู้เข้าพัก ในกรอบเดียว */
.dg { border-radius: 0.85rem; border: 1px solid #c9d1cc; overflow: hidden; }
.dg__dates { display: flex; width: 100%; text-align: left; border-bottom: 1px solid #c9d1cc; transition: background-color .15s ease; }
.dg__dates:hover { background: #fafafa; }
.dg__dates.is-open { box-shadow: inset 0 0 0 2px var(--ink); border-radius: 0.85rem 0.85rem 0 0; }
.dg__half { flex: 1 1 0; min-width: 0; padding: 0.65rem 0.9rem; }
.dg__sep { width: 1px; background: #c9d1cc; }
.dg__guests { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.55rem 0.75rem 0.55rem 0.9rem; }
.dg__label { display: block; font-size: 11px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--ink); }
.dg__value { display: block; font-size: 15px; font-weight: 500; color: var(--color-text-mid); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.dg__value.is-empty { color: #9aa6a0; }
.step { display: inline-flex; height: 2rem; width: 2rem; align-items: center; justify-content: center; border-radius: 999px; border: 1px solid #c9d1cc; color: var(--ink); }
.step:hover:not(:disabled) { border-color: var(--ink); }
.step:disabled { opacity: 0.3; }
.dates-pop { position: absolute; z-index: 40; top: calc(100% + 0.5rem); right: 0; width: min(46rem, calc(100vw - 2rem)); background: #fff; border: 1px solid var(--line); border-radius: 1.25rem; box-shadow: 0 24px 48px -16px rgb(13 43 30 / 0.22); animation: popIn 0.18s ease-out both; }
@media (max-width: 1023px) { .dates-pop { left: 0; right: auto; width: 100%; } }
@keyframes popIn { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
.hint { display: flex; align-items: flex-start; gap: 0.4rem; font-size: 13.5px; color: var(--color-text-muted); }
.hint--accent { font-weight: 600; color: var(--color-accent); }

.field { display: grid; gap: 0.3rem; }
.field > span { font-size: 12.5px; font-weight: 600; color: var(--color-text-mid); }
.field input, .field select, .field textarea { width: 100%; padding: 0.6rem 0.75rem; border-radius: 0.7rem; border: 1px solid #c9d1cc; background: #fff; font-size: 15px; }
.field input:focus, .field textarea:focus { outline: none; border-color: var(--ink); box-shadow: 0 0 0 1px var(--ink); }
.row { display: flex; justify-content: space-between; gap: 0.75rem; color: var(--color-text-mid); }
.row.total { margin-top: 0.4rem; padding-top: 0.7rem; border-top: 1px solid var(--line); font-size: 16px; font-weight: 700; color: var(--ink); }
.book-btn { display: block; width: 100%; padding: 0.85rem; border-radius: 0.8rem; background: var(--color-accent); color: #fff; font-size: 15.5px; font-weight: 600; transition: background-color .15s ease; }
.book-btn:hover:not(:disabled) { background: var(--color-accent-mid); }
.book-btn:disabled { opacity: 0.45; }
.book-btn--soft { background: var(--color-sand); color: var(--ink); }
.book-btn--soft:hover:not(:disabled) { background: var(--color-sand-dark); }
@media (max-width: 640px) {
  .room { flex-direction: column; gap: 1rem; }
  .room__img { width: 100%; }
}
.map-block { padding-bottom: 1.25rem; border-bottom: 1px solid var(--color-sand-dark); }
.map-picked { display: flex; align-items: flex-start; gap: 0.5rem; padding: 0.7rem 0.85rem; border-radius: 14px; background: var(--color-sand); font-size: 14.5px; color: var(--color-text-dark); }
.map-picked > .material-symbols-rounded { color: var(--color-accent); margin-top: 1px; }
</style>
