<template>
  <div class="font-anuphan bg-[var(--color-sand)] min-h-screen pb-28 lg:pb-24">
    <div v-if="loading" aria-hidden="true" class="mx-auto max-w-6xl px-4 pt-6 sm:px-6 md:px-8">
      <div class="h-4 w-40 rounded shimmer"></div>
      <div class="mt-4 h-9 w-2/3 rounded-lg shimmer"></div>
      <div class="mt-6 grid h-[340px] grid-cols-4 grid-rows-2 gap-2 overflow-hidden rounded-3xl md:h-[440px]">
        <div class="col-span-4 row-span-2 shimmer md:col-span-2"></div>
        <div v-for="i in 4" :key="i" class="hidden shimmer md:block"></div>
      </div>
    </div>

    <div v-else-if="notFound" class="max-w-xl mx-auto px-4 pt-14 sm:pt-24 text-center">
      <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-[var(--color-accent-tint)] text-[var(--color-accent)]">
        <span class="material-symbols-rounded icon-32">cottage</span>
      </span>
      <p class="mt-4 text-xl font-extrabold text-[var(--color-text-dark)]">{{ $t('ไม่พบที่พักนี้ หรือปิดรับจองชั่วคราว') }}</p>
      <router-link to="/stays" class="mt-6 inline-flex rounded-full bg-[var(--color-accent)] px-6 py-3 text-sm font-bold text-white press">{{ $t('ดูที่พักทั้งหมด') }}</router-link>
    </div>

    <template v-else-if="stay">
      <!-- ── หัวเรื่อง: เส้นทาง ชื่อ ที่ตั้ง คะแนน + บันทึก/แชร์ ── -->
      <header class="mx-auto max-w-6xl px-4 pt-5 sm:px-6 sm:pt-7 md:px-8">
        <nav :aria-label="$t('เส้นทางนำทาง')" class="flex items-center gap-1 text-[13px] font-semibold text-[var(--color-text-muted)]">
          <router-link to="/stays" class="hover:text-[var(--color-accent)]">{{ $t('ที่พักชุมชน') }}</router-link>
          <span class="material-symbols-rounded icon-16 opacity-60">chevron_right</span>
          <span v-if="stay.province" class="truncate">{{ stay.province }}</span>
          <span v-if="stay.province" class="material-symbols-rounded icon-16 opacity-60">chevron_right</span>
          <span class="truncate text-[var(--color-text-dark)]">{{ stay.name }}</span>
        </nav>

        <div class="mt-4 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <span class="tag">{{ stay.type_label }}</span>
              <span v-if="stay.booking_mode === 'instant'" class="tag tag--accent">
                <span class="material-symbols-rounded icon-16">bolt</span>{{ $t('ยืนยันทันที') }}
              </span>
              <span v-if="stay.license_label" class="tag">
                <span class="material-symbols-rounded icon-16">verified</span>{{ stay.license_label }}
              </span>
            </div>
            <h1 class="mt-3 text-3xl font-black leading-tight tracking-tight text-[var(--color-text-dark)] sm:text-4xl">{{ stay.name }}</h1>
            <p class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[15px] font-semibold text-[var(--color-text-mid)]">
              <a v-if="stay.rating_count" href="#reviews" class="inline-flex items-center gap-1 hover:text-[var(--color-accent)]" @click.prevent="jump('reviews')">
                <span class="material-symbols-rounded icon-18 filled text-amber-500">star</span>
                <strong class="text-[var(--color-text-dark)]">{{ stay.rating_avg.toFixed(1) }}</strong>
                <span class="underline decoration-dotted underline-offset-4">{{ $t('{n} รีวิว', { n: stay.rating_count }) }}</span>
              </a>
              <span v-else class="inline-flex items-center gap-1 text-[var(--color-accent)]">
                <span class="material-symbols-rounded icon-18">new_releases</span>{{ $t('ที่พักใหม่') }}
              </span>
              <span v-if="stay.community_name" class="inline-flex items-center gap-1">
                <span class="material-symbols-rounded icon-18 text-[var(--color-accent)]">diversity_3</span>{{ stay.community_name }}
              </span>
              <span class="inline-flex items-center gap-1">
                <span class="material-symbols-rounded icon-18 text-[var(--color-accent)]">location_on</span>{{ [stay.district, stay.province].filter(Boolean).join(' · ') }}
              </span>
            </p>
          </div>
          <div class="flex shrink-0 items-center gap-2">
            <button type="button" class="ghost-btn press" @click="share">
              <span class="material-symbols-rounded icon-20">ios_share</span>{{ $t('แชร์') }}
            </button>
            <StaySaveButton :stay="stay" variant="plain" label />
          </div>
        </div>
      </header>

      <!-- ── รูป: จอใหญ่เป็นโมเสก 1 ใหญ่ + 4 เล็ก · มือถือปัดดูทีละรูป ── -->
      <section v-if="photos.length" class="mx-auto mt-5 max-w-6xl sm:px-6 md:px-8" :aria-label="$t('รูปที่พัก')">
        <div class="mosaic hidden md:grid" :class="`mosaic--${Math.min(photos.length, 5)}`">
          <button v-for="(url, i) in photos.slice(0, 5)" :key="url + i" type="button" class="mosaic__item zoom-media" @click="openPhotos(i)">
            <img :src="url" :alt="$t('{name} รูปที่ {p}', { name: stay.name, p: i + 1 })" :loading="i === 0 ? 'eager' : 'lazy'" :fetchpriority="i === 0 ? 'high' : undefined" />
          </button>
          <button v-if="photos.length > 1" type="button" class="mosaic__all press" @click="openPhotos(0)">
            <span class="material-symbols-rounded icon-18">photo_library</span>{{ $t('ดูรูปทั้งหมด {n} รูป', { n: photos.length }) }}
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
      <div class="page-tabs sticky top-16 z-30 mt-6 border-b border-[var(--color-sand-dark)] bg-[var(--color-sand)]/90 supports-[backdrop-filter]:backdrop-blur-xl">
        <nav class="mx-auto flex max-w-6xl gap-1 overflow-x-auto px-4 no-scrollbar sm:px-6 md:px-8" :aria-label="$t('ส่วนต่าง ๆ ของหน้า')">
          <button v-for="s in sections" :key="s.id" type="button" class="page-tab" :class="{ 'is-active': activeSection === s.id }" @click="jump(s.id)">
            {{ s.label }}
          </button>
        </nav>
      </div>

      <div class="mx-auto mt-6 grid max-w-6xl gap-6 px-4 sm:mt-8 sm:gap-8 sm:px-6 md:px-8 lg:grid-cols-[1fr_380px]">
        <!-- ── เนื้อหา ── -->
        <div class="min-w-0 space-y-8 sm:space-y-12">
          <section id="overview" class="scroll-mt-36">
            <!-- ข้อมูลสำคัญที่คนถามก่อนจองเสมอ -->
            <div class="facts">
              <div class="fact">
                <span class="material-symbols-rounded fact__icon">login</span>
                <span><span class="fact__label">{{ $t('เช็คอิน') }}</span><span class="fact__value">{{ $t('ตั้งแต่ {time}', { time: stay.check_in_time }) }}</span></span>
              </div>
              <div class="fact">
                <span class="material-symbols-rounded fact__icon">logout</span>
                <span><span class="fact__label">{{ $t('เช็คเอาต์') }}</span><span class="fact__value">{{ $t('ก่อน {time}', { time: stay.check_out_time }) }}</span></span>
              </div>
              <div v-if="maxGuests" class="fact">
                <span class="material-symbols-rounded fact__icon">group</span>
                <span><span class="fact__label">{{ $t('พักได้') }}</span><span class="fact__value">{{ $t('สูงสุด {n} คน/ห้อง', { n: maxGuests }) }}</span></span>
              </div>
              <div class="fact">
                <span class="material-symbols-rounded fact__icon">{{ stay.booking_mode === 'instant' ? 'bolt' : 'mark_email_read' }}</span>
                <span><span class="fact__label">{{ $t('การจอง') }}</span><span class="fact__value">{{ stay.booking_mode === 'instant' ? $t('ยืนยันทันที') : $t('ที่พักยืนยันใน 24 ชม.') }}</span></span>
              </div>
            </div>

            <div v-if="stay.summary || stay.description" class="mt-7">
              <h2 class="section-kicker">{{ $t('ที่พักนี้') }}</h2>
              <p v-if="stay.summary" class="mt-3 text-lg font-bold leading-relaxed text-[var(--color-text-dark)]">{{ stay.summary }}</p>
              <p v-if="stay.description" class="mt-3 whitespace-pre-line leading-relaxed text-[var(--color-text-mid)]" :class="{ 'line-clamp-5': !descOpen && longDesc }">{{ stay.description }}</p>
              <button v-if="longDesc" type="button" class="mt-2 inline-flex items-center gap-0.5 text-sm font-extrabold text-[var(--color-accent)]" @click="descOpen = !descOpen">
                {{ descOpen ? $t('ย่อ') : $t('อ่านเพิ่มเติม') }}<span class="material-symbols-rounded icon-18">{{ descOpen ? 'expand_less' : 'expand_more' }}</span>
              </button>
              <ul v-if="stay.highlights.length" class="mt-5 grid gap-2.5 sm:grid-cols-2">
                <li v-for="h in stay.highlights" :key="h" class="flex gap-2 text-[15px] font-semibold text-[var(--color-text-dark)]">
                  <span class="material-symbols-rounded icon-20 text-[var(--color-accent)]">check_circle</span>{{ h }}
                </li>
              </ul>
            </div>

            <div v-if="stay.community_story" class="community mt-7">
              <span class="community__icon"><span class="material-symbols-rounded icon-22">diversity_3</span></span>
              <div class="min-w-0">
                <h2 class="text-lg font-black text-[var(--color-text-dark)]">{{ $t('เรื่องของชุมชน') }}</h2>
                <p class="mt-2 whitespace-pre-line leading-relaxed text-[var(--color-text-mid)]">{{ stay.community_story }}</p>
              </div>
            </div>

            <div v-if="stay.amenities.length" class="mt-7">
              <h2 class="section-kicker">{{ $t('สิ่งอำนวยความสะดวก') }}</h2>
              <div class="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                <div v-for="a in stay.amenities" :key="a.key" class="amenity">
                  <span class="amenity__icon"><span class="material-symbols-rounded icon-20">{{ a.icon }}</span></span>{{ a.label }}
                </div>
              </div>
            </div>
          </section>

          <section id="rooms" class="scroll-mt-36">
            <div class="flex flex-wrap items-end justify-between gap-2">
              <h2 class="section-kicker">{{ $t('ห้องพัก') }}</h2>
              <button v-if="availability" type="button" class="text-[13px] font-bold text-[var(--color-accent)] hover:underline" @click="openDates">
                {{ $t('ราคาสำหรับ {range} · {g}', { range: rangeText, g: $t('{n} คน', { n: guests }) }) }}
                <span class="material-symbols-rounded icon-16 align-[-3px]">edit</span>
              </button>
            </div>
            <div class="mt-4 grid gap-4">
              <article v-for="room in roomRows" :key="room.id" class="room" :class="{ 'room--picked': picked?.id === room.id, 'room--full': availability && room.available_units < room.units_needed }">
                <button v-if="room.photos[0]" type="button" class="room__img zoom-media" @click="openRoomPhotos(room)">
                  <img :src="room.photos[0]" :alt="room.name" loading="lazy" />
                  <span v-if="room.photos.length > 1" class="room__img-count"><span class="material-symbols-rounded icon-14">photo_library</span>{{ room.photos.length }}</span>
                </button>
                <div class="flex min-w-0 flex-1 flex-col">
                  <h3 class="text-lg font-extrabold text-[var(--color-text-dark)]">{{ room.name }}</h3>
                  <div class="mt-2 flex flex-wrap gap-1.5">
                    <span class="chip"><span class="material-symbols-rounded icon-16">group</span>{{ $t('พักได้ {max_guests} คน/ห้อง', { max_guests: room.max_guests }) }}</span>
                    <span v-if="room.base_guests < room.max_guests" class="chip">{{ $t('(ราคารวม {base_guests} คน)', { base_guests: room.base_guests }) }}</span>
                    <span v-if="room.breakfast_included" class="chip chip--accent"><span class="material-symbols-rounded icon-16">free_breakfast</span>{{ $t('รวมอาหารเช้า') }}</span>
                  </div>
                  <p v-if="room.description" class="mt-2 text-[14px] leading-relaxed text-[var(--color-text-mid)] line-clamp-3">{{ room.description }}</p>
                  <div class="mt-auto flex flex-wrap items-end justify-between gap-3 pt-4">
                    <div>
                      <template v-if="room.quote">
                        <span class="block text-[12px] font-bold text-[var(--color-text-muted)]">{{ $t('รวม {n} คืน', { n: room.quote.nights }) }}<span v-if="room.units_needed > 1"> · {{ $t('{n} ห้อง', { n: room.units_needed }) }}</span></span>
                        <span class="text-2xl font-black text-[var(--color-text-dark)]">฿{{ money(room.quote.total_amount) }}</span>
                      </template>
                      <template v-else>
                        <span class="text-2xl font-black text-[var(--color-text-dark)]">฿{{ money(room.price_per_night) }}</span>
                        <span class="text-[13px] font-semibold text-[var(--color-text-muted)]"> {{ $t('/คืน') }}</span>
                        <p v-if="room.weekend_price" class="text-[12px] text-[var(--color-text-muted)]">{{ $t('คืนศุกร์–เสาร์ ฿{money}', { money: money(room.weekend_price) }) }}</p>
                      </template>
                    </div>
                    <template v-if="availability">
                      <span v-if="room.available_units < room.units_needed" class="full-badge">{{ $t('เต็มในวันที่เลือก') }}</span>
                      <div v-else class="flex items-center gap-2">
                        <span v-if="room.available_units <= 2" class="text-[12px] font-extrabold text-amber-700">{{ $t('เหลือ {n} ห้อง', { n: room.available_units }) }}</span>
                        <button type="button" class="pick-btn press" :class="{ 'pick-btn--on': picked?.id === room.id }" @click="pick(room)">
                          <span v-if="picked?.id === room.id" class="material-symbols-rounded icon-18">check</span>
                          {{ picked?.id === room.id ? $t('เลือกแล้ว') : $t('เลือกห้องนี้') }}
                        </button>
                      </div>
                    </template>
                    <button v-else type="button" class="pick-btn pick-btn--outline press" @click="openDates">{{ $t('เลือกวันเพื่อดูราคา') }}</button>
                  </div>
                </div>
              </article>
            </div>
          </section>

          <section v-if="stay.experiences.length" id="experiences" class="scroll-mt-36">
            <h2 class="section-kicker">{{ $t('กิจกรรมกับชุมชน') }}</h2>
            <p class="mt-2 text-sm text-[var(--color-text-muted)]">{{ $t('จองพ่วงไปกับที่พักได้ ทำกับคนในชุมชน') }}</p>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
              <label v-for="x in stay.experiences" :key="x.id" class="exp" :class="{ 'exp--on': chosenExperiences.includes(x.id) }">
                <input type="checkbox" :value="x.id" v-model="chosenExperiences" class="sr-only" @change="refreshQuote" />
                <img v-if="x.image" :src="x.image" :alt="x.title" class="exp__img" loading="lazy" />
                <span v-else class="exp__img exp__img--empty"><span class="material-symbols-rounded icon-22">local_activity</span></span>
                <div class="min-w-0">
                  <p class="font-extrabold text-[var(--color-text-dark)]">{{ x.title }}</p>
                  <p class="text-[13px] font-semibold text-[var(--color-text-muted)]">{{ $t('฿{money}/คน', { money: money(x.price_per_person) }) }}<span v-if="x.duration_label"> · {{ x.duration_label }}</span></p>
                  <p v-if="x.description" class="mt-1 text-[13px] text-[var(--color-text-mid)] line-clamp-2">{{ x.description }}</p>
                </div>
                <span class="material-symbols-rounded exp__check" :class="{ filled: chosenExperiences.includes(x.id) }">{{ chosenExperiences.includes(x.id) ? 'check_circle' : 'add_circle' }}</span>
              </label>
            </div>
          </section>

          <section id="policies" class="scroll-mt-36">
            <h2 class="section-kicker">{{ $t('ก่อนจอง') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
              <div class="side-card">
                <p class="flex items-center gap-2 font-extrabold text-[var(--color-text-dark)]">
                  <span class="material-symbols-rounded icon-20 text-[var(--color-accent)]">schedule</span>
                  {{ $t('เช็คอิน {check_in_time} · เช็คเอาต์ {check_out_time}', { check_in_time: stay.check_in_time, check_out_time: stay.check_out_time }) }}
                </p>
                <p v-if="stay.house_rules" class="mt-2 whitespace-pre-line text-[14px] leading-relaxed text-[var(--color-text-mid)]">{{ stay.house_rules }}</p>
                <p v-if="stay.license_label" class="mt-3 text-[12px] font-bold text-[var(--color-text-muted)]">
                  <span class="material-symbols-rounded icon-16 align-[-3px]">verified</span>
                  {{ stay.license_label }}<span v-if="stay.license_no"> {{ $t('เลขที่ {license_no}', { license_no: stay.license_no }) }}</span>
                </p>
              </div>
              <StayPolicyTimeline
                :policy-label="$t('ยกเลิกแบบ{label}', { label: stay.cancellation_policy.label })"
                :schedule="availability?.policy_schedule || null"
                :lines="stay.cancellation_policy.lines" />
            </div>
            <p v-if="!availability" class="mt-2 text-[12.5px] text-[var(--color-text-muted)]">{{ $t('เลือกวันเข้าพักเพื่อดูว่ายกเลิกได้ถึงวันไหน คืนเงินกี่ %') }}</p>
            <StayPolicyTimeline v-if="stay.booking_terms?.length" class="mt-4" :title="$t('เงื่อนไขการจอง')" :lines="stay.booking_terms" />
          </section>

          <section v-if="stay.trips.length">
            <h2 class="section-kicker">{{ $t('ทริปใกล้ที่พักนี้') }}</h2>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
              <router-link v-for="trip in stay.trips" :key="trip.id" :to="`/trips/${trip.slug}`" class="trip-link group">
                <img v-if="trip.cover_image" :src="trip.cover_image" :alt="trip.title" class="h-16 w-16 shrink-0 rounded-xl object-cover" loading="lazy" />
                <span class="min-w-0 flex-1">
                  <span class="block truncate font-bold text-[var(--color-text-dark)] group-hover:text-[var(--color-accent)]">{{ trip.title }}</span>
                  <span v-if="trip.distance_note" class="mt-0.5 flex items-center gap-1 text-[13px] text-[var(--color-text-muted)]"><span class="material-symbols-rounded icon-16">near_me</span>{{ trip.distance_note }}</span>
                </span>
                <span class="material-symbols-rounded icon-20 text-[var(--color-text-muted)] group-hover:text-[var(--color-accent)]">arrow_forward</span>
              </router-link>
            </div>
          </section>

          <section id="reviews" class="scroll-mt-36">
            <h2 class="section-kicker">{{ $t('รีวิวจากผู้เข้าพัก') }}</h2>
            <p v-if="!stay.reviews.length" class="mt-3 text-sm text-[var(--color-text-muted)]">{{ $t('ยังไม่มีรีวิว — เป็นคนแรกที่ไปพักแล้วเล่าให้คนอื่นฟังได้เลย') }}</p>
            <template v-else>
              <div v-if="stay.rating_count" class="rating-sum mt-4">
                <span class="rating-sum__num">{{ stay.rating_avg.toFixed(1) }}</span>
                <span>
                  <span class="block text-amber-500 text-lg leading-none" aria-hidden="true">{{ '★'.repeat(Math.round(stay.rating_avg)) }}<span class="text-[var(--color-sand-dark)]">{{ '★'.repeat(5 - Math.round(stay.rating_avg)) }}</span></span>
                  <span class="mt-1 block text-[13px] font-bold text-[var(--color-text-muted)]">{{ $t('จาก {n} รีวิวของผู้เข้าพักจริง', { n: stay.rating_count }) }}</span>
                </span>
              </div>
              <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <article v-for="r in stay.reviews" :key="r.id" class="side-card">
                  <div class="flex items-center gap-2.5">
                    <span class="avatar">{{ r.author.slice(0, 1) }}</span>
                    <span class="min-w-0">
                      <span class="block text-[14px] font-extrabold text-[var(--color-text-dark)]">{{ r.author }}</span>
                      <span class="block text-[12px] font-semibold text-[var(--color-text-muted)]">{{ reviewDate(r.created_at) }}</span>
                    </span>
                    <span class="ml-auto text-amber-500 font-black text-[14px]" :aria-label="$t('{n} ดาว', { n: r.rating })">{{ '★'.repeat(r.rating) }}<span class="text-[var(--color-sand-dark)]">{{ '★'.repeat(5 - r.rating) }}</span></span>
                  </div>
                  <p v-if="r.comment" class="mt-3 text-[15px] leading-relaxed text-[var(--color-text-dark)]">{{ r.comment }}</p>
                  <p v-if="r.host_reply" class="mt-3 rounded-xl bg-[var(--color-sand)] p-3 text-[13px] text-[var(--color-text-mid)]">
                    <strong>{{ $t('เจ้าของที่พัก:') }}</strong> {{ r.host_reply }}
                  </p>
                </article>
              </div>
            </template>
          </section>
        </div>

        <!-- ── กล่องจอง ── -->
        <aside class="self-start lg:sticky lg:top-32">
          <div id="book" ref="bookEl" class="book-card scroll-mt-36">
            <div class="flex items-end justify-between gap-3">
              <div>
                <template v-if="quote">
                  <span class="block text-[12px] font-bold text-[var(--color-text-muted)]">{{ $t('รวม {n} คืน', { n: quote.nights }) }}</span>
                  <span class="text-2xl font-black text-[var(--color-text-dark)]">฿{{ money(quote.total_amount) }}</span>
                </template>
                <template v-else-if="priceFrom !== null">
                  <span class="block text-[12px] font-bold text-[var(--color-text-muted)]">{{ $t('เริ่มต้น') }}</span>
                  <span class="text-2xl font-black text-[var(--color-text-dark)]">฿{{ money(priceFrom) }}</span>
                  <span class="text-[13px] font-semibold text-[var(--color-text-muted)]"> {{ $t('/คืน') }}</span>
                </template>
              </div>
              <span v-if="stay.rating_count" class="inline-flex items-center gap-1 text-[13px] font-bold text-[var(--color-text-mid)]">
                <span class="material-symbols-rounded icon-16 filled text-amber-500">star</span>{{ stay.rating_avg.toFixed(1) }}
              </span>
            </div>
            <p class="mt-1 text-[13px] font-semibold text-[var(--color-text-muted)]">
              {{ stay.booking_mode === 'instant' ? $t('ยืนยันห้องทันทีหลังชำระเงิน (ภายใน {payment_minutes} นาที)', { payment_minutes: stay.payment_minutes }) : $t('ส่งคำขอก่อน ที่พักยืนยันห้องว่างภายใน 24 ชม. แล้วค่อยจ่าย') }}
            </p>

            <!-- วันที่ + ผู้เข้าพัก (ชุดเดียวกับกล่องค้นหาหน้ารายการ) -->
            <div ref="datesEl" class="relative mt-4">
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

            <p v-if="availError" class="mt-3 text-sm font-bold text-red-600">{{ availError }}</p>
            <p v-else-if="!availability" class="hint mt-3"><span class="material-symbols-rounded icon-18">event</span>{{ $t('เลือกวันเพื่อดูห้องว่างและราคาจริง') }}</p>
            <p v-else-if="!picked" class="hint hint--accent mt-3">
              <span class="material-symbols-rounded icon-18">{{ freeRooms ? 'bed' : 'event_busy' }}</span>
              <span>{{ freeRooms ? $t('มีห้องว่าง {freeRooms} แบบ — เลือกห้องด้านซ้าย', { freeRooms }) : $t('ไม่มีห้องว่างในวันที่เลือก ลองเปลี่ยนวันนะครับ') }}</span>
            </p>
            <button v-if="availability && !picked && freeRooms" type="button" class="book-btn book-btn--soft press mt-3 lg:hidden" @click="jump('rooms')">{{ $t('ดูห้องที่ว่าง') }}</button>

            <template v-if="picked">
              <div class="mt-4 rounded-2xl bg-[var(--color-sand)] p-3">
                <div class="flex items-center justify-between gap-2">
                  <p class="font-extrabold text-[var(--color-text-dark)]">{{ picked.name }}</p>
                  <label class="flex items-center gap-1 text-[13px] font-bold">
                    <select v-model.number="units" @change="refreshQuote" class="rounded-lg border border-[var(--color-sand-dark)] bg-white px-2 py-1">
                      <option v-for="n in unitOptions" :key="n" :value="n">{{ $t('{n} ห้อง', { n }) }}</option>
                    </select>
                  </label>
                </div>
                <div v-if="quote" class="mt-3 space-y-1 text-[14px]">
                  <div class="row"><span>{{ $t('ค่าห้อง {nights} คืน × {units} ห้อง', { nights: quote.nights, units }) }}</span><span>฿{{ money(quote.room_amount) }}</span></div>
                  <div v-if="quote.extra_guest_amount" class="row"><span>{{ $t('คนเพิ่ม {extra_guests} คน', { extra_guests: quote.extra_guests }) }}</span><span>฿{{ money(quote.extra_guest_amount) }}</span></div>
                  <div v-for="x in quote.experiences" :key="x.id" class="row"><span>{{ x.title }} × {{ x.people }}</span><span>฿{{ money(x.amount) }}</span></div>
                  <div class="row total"><span>{{ $t('รวม') }}</span><span>฿{{ money(quote.total_amount) }}</span></div>
                </div>
                <p v-if="quoteError" class="mt-2 text-sm font-bold text-red-600">{{ quoteError }}</p>
              </div>

              <template v-if="auth.isLoggedIn">
                <label class="field mt-3"><span>{{ $t('ชื่อผู้เข้าพัก') }}</span><input v-model="guestName" maxlength="150" /></label>
                <label class="field mt-2"><span>{{ $t('เบอร์โทร') }}</span><input v-model="guestPhone" inputmode="tel" maxlength="30" /></label>
                <label class="field mt-2"><span>{{ $t('ถึงเจ้าของที่พัก (ไม่บังคับ)') }}</span><textarea v-model="note" rows="2" maxlength="1000" :placeholder="$t('เช่น ถึงประมาณ 2 ทุ่ม / แพ้อาหารทะเล')"></textarea></label>
                <label v-if="tripBookingRef" class="mt-2 flex items-center gap-2 text-[13px] font-bold text-[var(--color-text-mid)]">
                  <input type="checkbox" v-model="linkTrip" /> {{ $t('ผูกกับการจองทริป {tripBookingRef}', { tripBookingRef }) }}
                </label>
                <label class="field mt-2"><span>{{ $t('ส่งใบยืนยันไปอีเมลอื่นด้วย (ไม่บังคับ)') }}</span><input v-model="guestEmail" type="email" inputmode="email" maxlength="150" placeholder="name@example.com" /></label>
                <p v-if="quote?.policy_schedule?.free_until_label" class="mt-3 flex items-center gap-1 text-[13px] font-bold text-emerald-700">
                  <span class="material-symbols-rounded icon-18">event_available</span>{{ quote.policy_schedule.free_until_label }}
                </p>
                <button type="button" class="book-btn press mt-4" :disabled="!quote || submitting || !guestName.trim() || !guestPhone.trim()" @click="submit">
                  {{ submitting ? $t('กำลังจอง…') : stay.booking_mode === 'instant' ? $t('จองและไปชำระเงิน') : $t('ส่งคำขอจอง') }}
                </button>
              </template>
              <router-link v-else :to="{ name: 'login', query: { redirect: $route.fullPath } }" class="book-btn press mt-4 text-center"> {{ $t('เข้าสู่ระบบเพื่อจอง') }} </router-link>
            </template>
          </div>
          <StayContactCard class="mt-4" :slug="stay.slug" :contact="stay.contact" />
        </aside>
      </div>

      <!-- ── แถบจองติดขอบล่าง (มือถือ/แท็บเล็ต — จอใหญ่มีกล่องจองข้าง ๆ อยู่แล้ว) ── -->
      <div class="lg:hidden fixed inset-x-0 bottom-0 z-40 border-t border-[var(--color-sand-dark)] bg-white/95 px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] backdrop-blur-md">
        <div class="flex items-center gap-3">
          <div class="min-w-0 flex-1">
            <template v-if="quote">
              <p class="text-[11px] font-bold text-[var(--color-text-muted)]">{{ $t('รวม {n} คืน', { n: quote.nights }) }}</p>
              <p class="text-xl font-black text-[var(--color-text-dark)]">฿{{ money(quote.total_amount) }}</p>
            </template>
            <template v-else>
              <p class="truncate text-[11px] font-bold text-[var(--color-text-muted)]">{{ availability ? rangeText : $t('เริ่มต้น') }}</p>
              <p v-if="priceFrom !== null" class="text-xl font-black text-[var(--color-text-dark)]">฿{{ money(priceFrom) }}<span class="text-[13px] font-semibold text-[var(--color-text-muted)]"> {{ $t('/คืน') }}</span></p>
            </template>
          </div>
          <button type="button" class="book-btn press !w-auto px-6" @click="mobileCta">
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
import { useSavedStaysStore } from '../stores/savedStays';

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
const chosenExperiences = ref([]);
const quote = ref(null);
const quoteError = ref('');
const guestName = ref(auth.user?.name || '');
const guestPhone = ref(auth.user?.phone || '');
const guestEmail = ref('');
const note = ref('');
const submitting = ref(false);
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

function money(n) {
  return Math.round(Number(n || 0)).toLocaleString(DATE_LOCALE);
}

async function onDates() {
  picked.value = null;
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
    availError.value = err.response?.data?.message || $t('ดูห้องว่างไม่สำเร็จ');
  }
}

function pick(room) {
  picked.value = room;
  units.value = room.units_needed || 1;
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
    quoteError.value = err.response?.data?.message || $t('คิดราคาไม่สำเร็จ');
  }
}

function bookingBody() {
  return {
    room_type_id: picked.value.id,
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
    const res = await api.post(`/stays/${stay.value.slug}/bookings`, bookingBody());
    toast.success(res.data.message);
    router.push(`/stays/bookings/${res.data.data.ref}`);
  } catch (err) {
    toast.error(err.response?.data?.message || $t('จองไม่สำเร็จ'));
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
.filled { font-variation-settings: 'FILL' 1; }
.tag { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.3rem 0.75rem; border-radius: 999px; background: #fff; border: 1px solid var(--color-sand-dark); color: var(--color-text-mid); font-size: 12.5px; font-weight: 800; }
.tag--accent { background: var(--color-accent-tint); border-color: transparent; color: var(--color-accent); }
.ghost-btn { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.55rem 1rem; border-radius: 999px; border: 1px solid var(--color-sand-dark); background: #fff; font-size: 14px; font-weight: 800; color: var(--color-text-dark); }
.ghost-btn:hover { border-color: var(--color-accent); color: var(--color-accent); }

/* โมเสกรูป — จำนวนรูปน้อยก็ยังเต็มกรอบ */
.mosaic { position: relative; height: 440px; gap: 0.5rem; border-radius: 1.75rem; overflow: hidden; grid-template-columns: repeat(4, minmax(0, 1fr)); grid-template-rows: repeat(2, minmax(0, 1fr)); }
.mosaic__item { position: relative; display: block; overflow: hidden; background: var(--color-sand-dark); cursor: zoom-in; }
.mosaic__item img { width: 100%; height: 100%; object-fit: cover; }
.mosaic__item:first-child { grid-column: span 2; grid-row: span 2; }
.mosaic--1 .mosaic__item:first-child { grid-column: span 4; }
.mosaic--2 .mosaic__item { grid-column: span 2; grid-row: span 2; }
.mosaic--3 .mosaic__item:not(:first-child) { grid-column: span 2; }
.mosaic--4 .mosaic__item:nth-child(4) { grid-column: span 2; }
.mosaic__all { position: absolute; right: 1rem; bottom: 1rem; display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.55rem 1rem; border-radius: 999px; background: rgba(255,255,255,.95); font-size: 13px; font-weight: 800; color: var(--color-text-dark); }
.mosaic__all:hover { background: #fff; }
.swipe { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; }
.swipe__item { flex: 0 0 100%; aspect-ratio: 4 / 3; scroll-snap-align: start; background: var(--color-sand-dark); }
.swipe__item img { width: 100%; height: 100%; object-fit: cover; }
.swipe__count { position: absolute; right: 0.75rem; bottom: 0.75rem; padding: 0.2rem 0.6rem; border-radius: 999px; background: rgba(0,0,0,.55); color: #fff; font-size: 12px; font-weight: 800; }

.page-tab { position: relative; flex-shrink: 0; padding: 0.9rem 1rem; font-size: 14px; font-weight: 800; color: var(--color-text-muted); white-space: nowrap; }
.page-tab:hover { color: var(--color-text-dark); }
.page-tab.is-active { color: var(--color-accent); }
.page-tab.is-active::after { content: ''; position: absolute; left: 1rem; right: 1rem; bottom: -1px; height: 3px; border-radius: 3px 3px 0 0; background: var(--color-accent); }

.section-kicker { display: inline-flex; align-items: center; gap: 0.5rem; font-size: 18px; font-weight: 900; color: var(--color-text-dark); }
.section-kicker::before { content: ''; width: 1.25rem; height: 3px; border-radius: 3px; background-color: var(--color-accent); }

.facts { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.6rem; }
@media (min-width: 768px) { .facts { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
.fact { display: flex; align-items: center; gap: 0.7rem; padding: 0.85rem 1rem; border-radius: 1.15rem; background: #fff; border: 1px solid var(--color-sand-dark); }
.fact__icon { display: inline-flex; height: 2.4rem; width: 2.4rem; flex-shrink: 0; align-items: center; justify-content: center; border-radius: 0.85rem; background: var(--color-accent-tint); color: var(--color-accent); font-size: 20px; }
.fact__label { display: block; font-size: 12px; font-weight: 700; color: var(--color-text-muted); }
.fact__value { display: block; font-size: 14px; font-weight: 800; color: var(--color-text-dark); line-height: 1.3; }

.community { display: flex; gap: 1rem; padding: 1.5rem; border-radius: 1.5rem; background: linear-gradient(180deg, var(--color-accent-tint), #fff 85%); border: 1px solid var(--color-sand-dark); }
.community__icon { display: inline-flex; height: 3rem; width: 3rem; flex-shrink: 0; align-items: center; justify-content: center; border-radius: 1rem; background: #fff; color: var(--color-accent); }
.amenity { display: flex; align-items: center; gap: 0.6rem; padding: 0.6rem 0.75rem; border-radius: 1rem; background: #fff; border: 1px solid var(--color-sand-dark); font-size: 14px; font-weight: 700; color: var(--color-text-dark); }
.amenity__icon { display: inline-flex; height: 2rem; width: 2rem; flex-shrink: 0; align-items: center; justify-content: center; border-radius: 0.7rem; background: var(--color-accent-tint); color: var(--color-accent); }

.side-card { padding: 1.25rem; border-radius: 1.25rem; border: 1px solid var(--color-sand-dark); background: #fff; }
.room { display: flex; gap: 1.1rem; padding: 1rem; border-radius: 1.5rem; background: #fff; border: 1px solid var(--color-sand-dark); transition: border-color 0.15s ease, box-shadow 0.15s ease; }
.room--picked { border-color: var(--color-accent); box-shadow: inset 0 0 0 1px var(--color-accent); }
.room--full { opacity: 0.7; }
.room__img { position: relative; display: block; width: 200px; aspect-ratio: 4 / 3; align-self: flex-start; border-radius: 1.1rem; overflow: hidden; flex-shrink: 0; background: var(--color-sand-dark); cursor: zoom-in; }
.room__img img { width: 100%; height: 100%; object-fit: cover; }
.room__img-count { position: absolute; right: 0.5rem; bottom: 0.5rem; display: inline-flex; align-items: center; gap: 0.2rem; padding: 0.1rem 0.45rem; border-radius: 999px; background: rgba(0,0,0,.55); color: #fff; font-size: 11px; font-weight: 800; }
.chip { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.25rem 0.6rem; border-radius: 999px; background: var(--color-sand); font-size: 12.5px; font-weight: 700; color: var(--color-text-mid); }
.chip--accent { background: var(--color-accent-tint); color: var(--color-accent); }
.pick-btn { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.6rem 1.2rem; border-radius: 999px; background: var(--color-accent); color: #fff; font-size: 14px; font-weight: 800; }
.pick-btn:hover { background: var(--color-accent-mid); }
.pick-btn--on { background: var(--color-primary); }
.pick-btn--outline { background: transparent; color: var(--color-accent); box-shadow: inset 0 0 0 1.5px var(--color-accent); }
.pick-btn--outline:hover { background: var(--color-accent); color: #fff; }
.full-badge { padding: 0.35rem 0.75rem; border-radius: 999px; background: #fef2f2; color: #b91c1c; font-size: 13px; font-weight: 800; }

.exp { position: relative; display: flex; gap: 0.75rem; padding: 0.9rem; padding-right: 2.5rem; border-radius: 1.25rem; background: #fff; border: 1px solid var(--color-sand-dark); cursor: pointer; transition: border-color 0.15s ease; }
.exp:hover { border-color: #d5ddd7; }
.exp--on { border-color: var(--color-accent); box-shadow: inset 0 0 0 1px var(--color-accent); }
.exp__img { width: 64px; height: 64px; border-radius: 0.8rem; object-fit: cover; flex-shrink: 0; }
.exp__img--empty { display: inline-flex; align-items: center; justify-content: center; background: var(--color-accent-tint); color: var(--color-accent); }
.exp__check { position: absolute; right: 0.8rem; top: 0.8rem; color: var(--color-accent); }
.trip-link { display: flex; align-items: center; gap: 0.75rem; padding: 0.75rem; border-radius: 1.25rem; background: #fff; border: 1px solid var(--color-sand-dark); transition: border-color 0.15s ease; }
.trip-link:hover { border-color: var(--color-accent); }

.rating-sum { display: flex; align-items: center; gap: 1rem; padding: 1rem 1.25rem; border-radius: 1.25rem; background: #fff; border: 1px solid var(--color-sand-dark); }
.rating-sum__num { display: inline-flex; height: 3.5rem; min-width: 3.5rem; align-items: center; justify-content: center; padding: 0 0.6rem; border-radius: 1rem; background: var(--color-accent); color: #fff; font-size: 1.5rem; font-weight: 900; font-variant-numeric: tabular-nums; }
.avatar { display: inline-flex; height: 2.25rem; width: 2.25rem; flex-shrink: 0; align-items: center; justify-content: center; border-radius: 999px; background: var(--color-accent-tint); color: var(--color-accent); font-weight: 900; }

.book-card { padding: 1.25rem; border-radius: 1.75rem; background: #fff; border: 1px solid var(--color-sand-dark); box-shadow: 0 24px 48px -32px rgb(13 43 30 / 0.35); }
/* วันที่ + ผู้เข้าพัก ในกรอบเดียว */
.dg { border-radius: 1.15rem; border: 1.5px solid var(--color-sand-dark); overflow: hidden; }
.dg__dates { display: flex; width: 100%; text-align: left; border-bottom: 1.5px solid var(--color-sand-dark); transition: background-color 0.15s ease; }
.dg__dates:hover, .dg__dates.is-open { background: #fbfdfb; }
.dg__dates.is-open { box-shadow: inset 0 0 0 2px var(--color-accent); }
.dg__half { flex: 1 1 0; min-width: 0; padding: 0.7rem 0.9rem; }
.dg__sep { width: 1.5px; background: var(--color-sand-dark); }
.dg__guests { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.6rem 0.75rem 0.6rem 0.9rem; }
.dg__label { display: block; font-size: 11.5px; font-weight: 800; color: var(--color-text-muted); }
.dg__value { display: block; font-size: 15px; font-weight: 800; color: var(--color-text-dark); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.dg__value.is-empty { color: #9aaca1; font-weight: 700; }
.step { display: inline-flex; height: 2.1rem; width: 2.1rem; align-items: center; justify-content: center; border-radius: 999px; border: 1.5px solid var(--color-sand-dark); color: var(--color-text-dark); }
.step:hover:not(:disabled) { border-color: var(--color-accent); color: var(--color-accent); }
.step:disabled { opacity: 0.3; }
.dates-pop { position: absolute; z-index: 40; top: calc(100% + 0.5rem); right: 0; width: min(46rem, calc(100vw - 2rem)); background: #fff; border: 1px solid var(--color-sand-dark); border-radius: 1.5rem; box-shadow: 0 24px 48px -20px rgb(13 43 30 / 0.3); animation: popIn 0.18s ease-out both; }
@media (max-width: 1023px) { .dates-pop { left: 0; right: auto; width: 100%; } }
@keyframes popIn { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
.hint { display: flex; align-items: flex-start; gap: 0.4rem; font-size: 13px; font-weight: 600; color: var(--color-text-muted); }
.hint--accent { font-weight: 800; color: var(--color-accent); }

.field { display: grid; gap: 0.25rem; }
.field > span { font-size: 12px; font-weight: 800; color: var(--color-text-muted); }
.field input, .field select, .field textarea { width: 100%; padding: 0.6rem 0.75rem; border-radius: 0.8rem; border: 1px solid var(--color-sand-dark); background: #fff; font-size: 15px; font-weight: 600; }
.row { display: flex; justify-content: space-between; gap: 0.75rem; color: var(--color-text-mid); }
.row.total { padding-top: 0.4rem; border-top: 1px dashed var(--color-sand-dark); font-size: 16px; font-weight: 900; color: var(--color-text-dark); }
.book-btn { display: block; width: 100%; padding: 0.85rem; border-radius: 999px; background: var(--color-accent); color: #fff; font-size: 15px; font-weight: 900; transition: background-color 0.15s ease; }
.book-btn:hover:not(:disabled) { background: var(--color-accent-mid); }
.book-btn:disabled { opacity: 0.45; }
.book-btn--soft { background: var(--color-accent-tint); color: var(--color-accent); }
.book-btn--soft:hover:not(:disabled) { background: #d6e3d9; }
@media (max-width: 640px) {
  .room { flex-direction: column; }
  .room__img { width: 100%; }
}
</style>
