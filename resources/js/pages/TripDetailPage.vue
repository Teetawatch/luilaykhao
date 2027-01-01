<template>
  <!-- pb บนมือถือเผื่อแถบจองที่ fixed ด้านล่าง (สูงขึ้นเมื่อมีบรรทัดผ่อนชำระ) -->
  <div class="trip-detail-page bg-[var(--color-sand)] min-h-screen font-heavent selection:bg-[var(--color-accent)] selection:text-white pb-16 sm:pb-32 lg:pb-20">
    <!-- Loading -->
    <div v-if="loading" class="flex items-center justify-center min-h-[70vh]">
      <div class="flex flex-col items-center gap-5">
        <div class="w-16 h-16 border-4 border-gray-200 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
        <span class="text-[var(--color-text-dark)] font-bold text-lg tracking-wide">{{ $t('กำลังเตรียมข้อมูลทริป...') }}</span>
      </div>
    </div>
    <!-- โหลดไม่ขึ้นเพราะเน็ต/เซิร์ฟเวอร์ ไม่ใช่ทริปไม่มีจริง — เดิมขึ้น "อาจถูกลบ" ทั้งสองกรณี -->
    <LoadErrorState v-else-if="loadError === 'network'" back-to="/trips" :back-label="$t('กลับไปหน้ากิจกรรมทั้งหมด')" />
    <div v-else-if="trip" class="animate-fade-in">
      <!-- Hero Section -->
      <section class="relative flex w-full flex-col overflow-hidden h-[70vh] min-h-[560px] md:h-[74vh] md:min-h-[620px]">
        <!-- Media -->
        <img
          v-if="trip.cover_image && !coverFailed"
          :src="trip.cover_image"
          :srcset="heroSrcset || undefined"
          :sizes="heroSrcset ? '100vw' : undefined"
          :alt="trip.title"
          fetchpriority="high"
          v-parallax="0.25"
          class="hero-img absolute inset-x-0 -top-[10%] h-[110%] w-full object-cover"
          @error="coverFailed = true"
        />
        <!-- pb keeps the glyph above the title block -->
        <div v-else class="hero-fallback absolute inset-0 flex items-center justify-center pb-44">
          <span class="hero-fallback-icon material-symbols-rounded text-white/[0.16]">{{ typeIcon }}</span>
        </div>

        <!-- ฉากมืดสีเดียวทั้งภาพ ให้ตัวหนังสือขาวอ่านออกทุกรูป — ไม่ใช้ gradient (owner standing order) -->
        <div class="hero-scrim absolute inset-0"></div>

        <!-- Top bar: breadcrumb + actions -->
        <div class="relative z-10 mx-auto flex w-full max-w-screen-2xl items-center gap-4 px-5 pt-6 md:px-12 lg:px-16">
          <nav :aria-label="$t('เส้นทางนำทาง')" class="flex min-w-0 items-center gap-1 text-[13px] font-semibold text-white/75">
            <router-link to="/" class="shrink-0 transition-colors hover:text-white">{{ $t('หน้าแรก') }}</router-link>
            <span class="material-symbols-rounded shrink-0 text-[16px] opacity-50">chevron_right</span>
            <router-link to="/trips" class="shrink-0 transition-colors hover:text-white">{{ $t('กิจกรรม') }}</router-link>
            <span class="material-symbols-rounded shrink-0 text-[16px] opacity-50">chevron_right</span>
            <span class="truncate text-white" :title="trip.title">{{ trip.title }}</span>
          </nav>

          <div class="ml-auto flex shrink-0 items-center gap-2">
            <button
              type="button"
              class="hero-action"
              :class="{ 'is-favorite': wishlistStore.isFavorite(trip.id) }"
              :aria-pressed="wishlistStore.isFavorite(trip.id)"
              :title="wishlistStore.isFavorite(trip.id) ? $t('นำออกจากรายการโปรด') : $t('เพิ่มในรายการโปรด')"
              :aria-label="wishlistStore.isFavorite(trip.id) ? $t('นำออกจากรายการโปรด') : $t('เพิ่มในรายการโปรด')"
              @click="wishlistStore.toggleFavorite(trip)"
            >
              <span class="material-symbols-rounded text-[21px]">favorite</span>
            </button>
            <button type="button" class="hero-action" :title="shareCopied ? $t('คัดลอกลิงก์แล้ว') : $t('แชร์ทริปนี้')" :aria-label="shareCopied ? $t('คัดลอกลิงก์แล้ว') : $t('แชร์ทริปนี้')" @click="shareTrip">
              <span class="material-symbols-rounded text-[21px]">{{ shareCopied ? 'check' : 'ios_share' }}</span>
            </button>
          </div>
        </div>

        <div class="flex-1"></div>

        <!-- Title block -->
        <div class="relative z-10 mx-auto w-full max-w-screen-2xl px-5 pb-6 sm:pb-8 md:px-12 md:pb-10 lg:px-16">
          <div class="hero-content">
            <div class="mb-5 flex max-w-4xl flex-wrap items-center gap-2.5">
              <span class="rounded-full px-4 py-1.5 text-[12px] font-extrabold uppercase tracking-widest text-white" :class="typeBadgeClass">
                {{ typeLabel }}
              </span>
              <span v-if="hasRating" class="hero-chip">
                <span class="material-symbols-rounded text-[16px] text-[#FFB020]" style="font-variation-settings:'FILL' 1">star</span>
                {{ $t('{Number} ({review_count} รีวิว)', { Number: Number(trip.rating || 0).toFixed(1), review_count: trip.review_count }) }}
              </span>
              <span v-if="trip.booked_passengers_count > 0" class="hero-chip">
                <span class="material-symbols-rounded text-[17px]">group</span>
                {{ $t('{booked_passengers_count} คนจองแล้ว', { booked_passengers_count: trip.booked_passengers_count }) }}
              </span>
              <span v-if="trip.is_women_only" class="hero-chip hero-chip--pink">
                <span class="material-symbols-rounded text-[17px]">female</span>
                {{ $t('ทริปสำหรับผู้หญิงเท่านั้น') }}
              </span>
            </div>

            <h1 class="hero-title max-w-4xl text-2xl font-black leading-[1.25] tracking-tight text-white md:text-[1.625rem] lg:text-[1.875rem]" :title="trip.title">
              {{ trip.title }}
            </h1>

            <!-- ตั้งแต่ md ขึ้นไปอยู่บรรทัดเดียวเสมอ (ถ้าชื่อสถานที่ยาวจนล้น ให้ปัดดูได้) ส่วนมือถือกว้างไม่พอ จึงยังขึ้นบรรทัดใหม่ -->
            <div class="hero-facts no-scrollbar mt-5 flex flex-wrap items-center gap-x-4 gap-y-2 text-[14px] font-semibold text-white/85 md:mt-3 md:flex-nowrap md:gap-x-1.5 md:overflow-x-auto md:whitespace-nowrap md:text-[12px] lg:gap-x-3 lg:text-[13px]">
              <span class="flex items-center gap-1.5 md:shrink-0 md:gap-1">
                <span class="material-symbols-rounded text-[19px]">location_on</span>{{ trip.location }}
              </span>
              <template v-if="tripTravelLabel(trip)">
                <span class="hidden h-4 w-px shrink-0 bg-white/25 sm:block md:h-3"></span>
                <span class="flex items-center gap-1.5 md:shrink-0 md:gap-1">
                  <span class="material-symbols-rounded text-[19px]">{{ tripTravelIcon(trip) }}</span>{{ tripTravelLabel(trip) }}
                </span>
              </template>
              <span class="hidden h-4 w-px shrink-0 bg-white/25 sm:block md:h-3"></span>
              <span class="flex items-center gap-1.5 md:shrink-0 md:gap-1">
                <span class="material-symbols-rounded text-[19px]">schedule</span>{{ tripDurationLabel(trip) }}
              </span>
              <template v-if="lodging">
                <span class="hidden h-4 w-px shrink-0 bg-white/25 sm:block md:h-3"></span>
                <a href="#lodging" class="flex items-center gap-1.5 md:shrink-0 md:gap-1 hover:text-white" @click.prevent="scrollToPageSection('lodging')">
                  <span class="material-symbols-rounded text-[19px]">hotel</span>{{ lodging.label }}
                </a>
              </template>
              <template v-if="trip.meals">
                <span class="hidden h-4 w-px shrink-0 bg-white/25 sm:block md:h-3"></span>
                <a href="#meals" class="flex items-center gap-1.5 md:shrink-0 md:gap-1 hover:text-white" @click.prevent="scrollToPageSection('meals')">
                  <span class="material-symbols-rounded text-[19px]">restaurant</span>{{ trip.meals.label }}
                </a>
              </template>
              <span class="hidden h-4 w-px shrink-0 bg-white/25 sm:block md:h-3"></span>
              <span class="flex items-center gap-1.5 md:shrink-0 md:gap-1">
                <span class="material-symbols-rounded text-[19px]">terrain</span>{{ diffLabel }}
              </span>
              <template v-if="trip.views_count > 0">
                <span class="hidden h-4 w-px shrink-0 bg-white/25 sm:block md:h-3"></span>
                <span class="flex items-center gap-1.5 md:shrink-0 md:gap-1">
                  <span class="material-symbols-rounded text-[19px]">visibility</span>{{ $t('{Number} ผู้ชม', { Number: Number(trip.views_count).toLocaleString() }) }}
                </span>
              </template>
            </div>
          </div>
        </div>

        <!-- Glass booking bar. Hidden on mobile — the sticky bottom bar already covers it. -->
        <div class="relative z-10 hidden border-t border-white/15 bg-black/30 backdrop-blur-xl md:block">
          <div class="mx-auto flex w-full max-w-screen-2xl items-center gap-6 px-8 sm:px-12 py-4 lg:px-16">
            <div>
              <p class="text-[11px] font-bold uppercase tracking-wider text-white/60">{{ $t('เริ่มต้น / ท่าน') }}</p>
              <div class="mt-0.5 flex items-baseline gap-2">
                <span class="text-2xl font-black tracking-tight text-white lg:text-[28px]">{{ $t('฿{toLocaleString}', { toLocaleString: displayPrice.toLocaleString() }) }}</span>
                <span v-if="hasVisibleDiscount" class="text-[15px] font-bold text-white/45 line-through decoration-2">
                  {{ $t('฿{toLocaleString}', { toLocaleString: originalDisplayPrice.toLocaleString() }) }}
                </span>
              </div>
            </div>

            <template v-if="nextSchedule">
              <span class="h-10 w-px bg-white/20"></span>
              <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-white/60">{{ $t('รอบถัดไป') }}</p>
                <p class="mt-0.5 flex items-center gap-1.5 text-[15px] font-bold text-white">
                  <span class="material-symbols-rounded text-[18px]">event</span>
                  {{ formatDate(nextSchedule.departure_date) }}
                </p>
              </div>
            </template>

            <button v-if="!noRounds" type="button" class="hero-cta ml-auto" @click="isHalfDay ? openHalfDaySheet() : scrollToBooking()">
              <span class="material-symbols-rounded text-[20px]">event_available</span>
              {{ isHalfDay ? $t('เลือกตัวเลือก') : $t('เลือกวันเดินทาง') }}
            </button>
            <button v-else-if="trip.private_tour" type="button" class="hero-cta ml-auto" @click="scrollToPageSection('private-tour')">
              <span class="material-symbols-rounded text-[20px]">airport_shuttle</span>
              {{ $t('ทัวร์ส่วนตัว') }}
            </button>
            <p v-else class="ml-auto text-[15px] font-bold text-white/85">{{ $t('ยังไม่มีรอบเดินทางที่เปิดจอง') }}</p>
          </div>
        </div>
      </section>

      <!-- In-page section nav (editorial jump bar, scroll-spy) -->
      <div class="page-nav sticky top-16 z-40 border-b border-gray-100 bg-white/85 supports-[backdrop-filter]:backdrop-blur-xl">
        <div class="max-w-screen-2xl mx-auto px-4 sm:px-6 md:px-8">
          <nav ref="pageNavEl" class="relative flex gap-1 overflow-x-auto no-scrollbar" :aria-label="$t('ส่วนต่าง ๆ ของหน้า')">
            <button
              v-for="s in pageSections"
              :key="s.id"
              type="button"
              class="page-nav__link"
              :class="{ 'is-active': activePageSection === s.id }"
              :data-section="s.id"
              @click="scrollToPageSection(s.id)"
            >
              {{ s.label }}
            </button>
            <!-- เส้นใต้แท็บเดียว เลื่อนตามไปหาแท็บที่กำลังอ่าน แทนการกระโดดไปมา -->
            <span class="page-nav__ink" :style="pageNavInk" aria-hidden="true"></span>
          </nav>
        </div>
        <!-- อ่านไปถึงไหนแล้วของทั้งหน้า -->
        <div class="page-nav__progress" :style="{ transform: `scaleX(${readProgress})` }" aria-hidden="true"></div>
      </div>

      <!-- Content Grid -->
      <div class="max-w-screen-2xl mx-auto px-4 sm:px-6 md:px-8 py-10 sm:py-16">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-7 sm:gap-10 lg:gap-14">

          <!-- Left Column: Details -->
          <div class="lg:col-span-8 space-y-12 sm:space-y-20">

            <!--
              แกลเลอรี — รูปและวิดีโอของทริปอยู่ในชุดเดียวกัน กดแล้วเปิดดูเต็มจอต่อกันได้
              เลย์เอาต์ปรับตามจำนวนสื่อ (1–5 ช่อง) จึงไม่มีช่องว่างเวลามีรูปน้อย
            -->
            <section v-if="galleryMedia.length" class="gallery-section stagger-in">
              <div class="gallery-bar">
                <div class="gallery-counts">
                  <span v-if="galleryPhotoCount" class="gallery-count">
                    <span class="material-symbols-rounded">photo_camera</span>{{ $t('{galleryPhotoCount} ภาพ', { galleryPhotoCount }) }}
                  </span>
                  <span v-if="galleryVideoCount" class="gallery-count">
                    <span class="material-symbols-rounded">play_circle</span>{{ $t('{galleryVideoCount} วิดีโอ', { galleryVideoCount }) }}
                  </span>
                </div>
                <button type="button" class="gallery-all" @click="openGallery(0)">
                  <span class="material-symbols-rounded">grid_view</span>
                  {{ $t('ดูทั้งหมด') }}
                </button>
              </div>

              <div class="media-grid" :class="`media-grid--${galleryTiles.length}`">
                <button
                  v-for="(item, idx) in galleryTiles"
                  :key="item.url"
                  type="button"
                  class="media-tile"
                  :aria-label="$t('เปิดดู{v}ของ{title}', { v: item.type === 'video' ? $t('วิดีโอ') : $t('ภาพ'), title: trip.title })"
                  @click="openGallery(idx)"
                  @mouseenter="previewVideo($event, true)"
                  @mouseleave="previewVideo($event, false)"
                >
                  <img
                    v-if="item.type === 'image'"
                    :src="item.url"
                    :alt="$t('{title} ภาพที่ {v}', { title: trip.title, v: idx + 1 })"
                    loading="lazy"
                    decoding="async"
                  />
                  <video
                    v-else
                    :src="item.url"
                    muted
                    playsinline
                    loop
                    preload="metadata"
                    @loadedmetadata="rememberDuration(item.url, $event)"
                  ></video>

                  <!-- วิดีโอ: ปุ่มเล่น + ความยาว เพื่อให้แยกออกจากรูปนิ่งได้ทันที -->
                  <span v-if="item.type === 'video'" class="media-play">
                    <span class="material-symbols-rounded">play_arrow</span>
                  </span>
                  <span v-if="item.type === 'video' && videoDurations[item.url]" class="media-duration">
                    {{ videoDurations[item.url] }}
                  </span>

                  <!-- ช่องสุดท้าย: บอกว่ายังมีสื่ออีกกี่ชิ้น -->
                  <span v-if="idx === galleryTiles.length - 1 && hiddenMediaCount" class="media-more">
                    <span class="material-symbols-rounded">add</span>{{ hiddenMediaCount }}
                  </span>
                  <!-- ช่องรูปนิ่งไม่มีปุ่มเล่น จึงบอกด้วยแว่นขยายว่ากดดูใหญ่ได้ -->
                  <span v-else-if="item.type === 'image'" class="media-zoom">
                    <span class="material-symbols-rounded">zoom_in</span>
                  </span>
                </button>
              </div>
            </section>

            <!--
              ทริปหญิงล้วน — บอกกติกาการรับสมัครของทริป ไม่ใช่คำโฆษณา
              เดิมเป็นบล็อกไล่สี 3 การ์ด ("ปลอดภัยสูงสุด" / "มิตรภาพและรอยยิ้ม") ที่ผู้จัดไม่ได้เขียนเอง
            -->
            <section v-if="trip.is_women_only" class="flex items-start gap-3.5 bg-pink-50 px-6 py-5 rounded-[1.5rem] border border-pink-100">
              <span class="material-symbols-rounded text-[22px] text-pink-600 shrink-0 mt-px" style="font-variation-settings:'FILL' 1">female</span>
              <div>
                <p class="font-extrabold text-pink-800 leading-snug">{{ $t('ทริปนี้รับเฉพาะผู้ร่วมทริปผู้หญิง') }}</p>
                <p class="text-sm font-medium text-pink-700/80 mt-1 leading-relaxed">
                  {{ $t('ทุกที่นั่งในรอบนี้สงวนไว้สำหรับผู้หญิง หากมีเงื่อนไขอื่นของทริป ผู้จัดจะระบุไว้ในหัวข้อด้านล่าง') }}
                </p>
              </div>
            </section>

            <section id="overview" v-reveal class="description-section scroll-mt-32 trip-card p-5 sm:p-7">
              <div class="flex items-end justify-between mb-6 flex-wrap gap-4">
                <header class="ed-head">
                  <span class="ed-kicker">{{ $t('ภาพรวม') }}</span>
                  <h2 class="ed-title">{{ $t('เกี่ยวกับทริปนี้') }}</h2>
                </header>
                <!-- ย้ายมาจาก section ไฮไลต์ ซึ่งตอนนี้ซ่อนได้เมื่อทริปไม่มีข้อมูลไฮไลต์ -->
                <button
                  v-if="!noRounds"
                  @click="showAvailabilityModal = true"
                  class="flex items-center gap-2 text-sm font-black text-[var(--color-accent)] bg-white px-5 py-2.5 rounded-full border border-[var(--color-accent)]/20 hover:bg-[var(--color-accent)] hover:text-white transition-all active:scale-95 group"
                >
                  <span class="material-symbols-rounded text-xl transition-transform group-hover:rotate-12">calendar_month</span>
                  {{ $t('เช็ครอบที่ยังว่าง') }}
                </button>
              </div>
              <p
                class="text-[var(--color-text-mid)] leading-[1.85] text-[16px] md:text-[17px] whitespace-pre-line font-medium"
                :class="{ 'line-clamp-6': descriptionLong && !descriptionExpanded }"
              >{{ trip.description }}</p>
              <button
                v-if="descriptionLong"
                type="button"
                class="mt-3 inline-flex items-center gap-1 text-[14px] font-extrabold text-[var(--color-accent)] hover:text-[var(--color-accent-mid)]"
                @click="descriptionExpanded = !descriptionExpanded"
              >
                {{ descriptionExpanded ? $t('ย่อลง') : $t('อ่านต่อ') }}
                <span class="material-symbols-rounded text-[18px] transition-transform" :class="{ 'rotate-180': descriptionExpanded }">expand_more</span>
              </button>

              <!-- ข้อมูลเส้นทางแบบตัวเลข — คนที่จริงจังกับการเดินป่าดูอันนี้ ไม่ได้ดูคำโฆษณา -->
              <div v-if="routeFacts.length" class="mt-6 pt-5 sm:pt-6 border-t border-gray-100">
                <h3 class="text-[13px] font-bold text-[var(--color-text-muted)] mb-5">{{ $t('ข้อมูลเส้นทาง') }}</h3>
                <dl class="grid grid-cols-2 md:grid-cols-4 gap-x-4 gap-y-6">
                  <div v-for="fact in routeFacts" :key="fact.label">
                    <dt class="flex items-center gap-1.5 text-[12px] font-bold text-[var(--color-text-muted)] mb-1.5">
                      <span class="material-symbols-rounded text-[16px]">{{ fact.icon }}</span>
                      {{ fact.label }}
                    </dt>
                    <dd class="text-2xl md:text-[1.75rem] font-extrabold text-[var(--color-text-dark)] tracking-tight leading-none tabular-nums">
                      {{ fact.value }}<span v-if="fact.unit" class="text-sm font-bold text-[var(--color-text-muted)] ml-1">{{ fact.unit }}</span>
                    </dd>
                    <dd v-if="fact.note" class="text-[11px] text-[var(--color-text-muted)] mt-1 leading-snug">{{ fact.note }}</dd>
                  </div>
                </dl>

                <!-- ความสูงสะสมแปลงเป็นบันไดตึก ให้คนไม่เคยเดินป่าเห็นภาพว่าต้องไต่ขึ้นเท่าไหร่ -->
                <div v-if="climbComparison" class="mt-7 pt-6 border-t border-gray-100 flex items-start gap-3">
                  <span class="material-symbols-rounded text-[22px] text-[var(--color-accent)] shrink-0">stairs</span>
                  <p class="text-[14px] font-semibold leading-relaxed text-[var(--color-text-mid)]">
                    {{ $t('ไต่ขึ้นรวมพอ ๆ กับเดินขึ้นบันไดตึก') }}
                    <span class="font-extrabold text-[var(--color-text-dark)] tabular-nums">{{ $t('{toLocaleString} ชั้น', { toLocaleString: climbComparison.floors.toLocaleString() }) }}</span>
                    <template v-if="climbComparison.baiyokeLaps">
                      {{ ' ' + $t('หรือขึ้นตึกใบหยก 2 ประมาณ') }}
                      <span class="font-extrabold text-[var(--color-text-dark)] tabular-nums">{{ $t('{baiyokeLaps} รอบ', { baiyokeLaps: climbComparison.baiyokeLaps }) }}</span>
                    </template>
                    <span class="block text-[12px] text-[var(--color-text-muted)] mt-0.5">{{ $t('กระจายตลอดทั้งทริป ไม่ได้ขึ้นรวดเดียว') }}</span>
                  </p>
                </div>
              </div>

              <TripReadinessCard v-if="routeFacts.length" :slug="route.params.slug" class="mt-6 sm:mt-8" />
            </section>

            <!-- Itinerary (Day by Day) -->
            <section v-if="itinerarySectors.length > 0" class="itinerary-section scroll-mt-32" id="itinerary">
              <div class="flex items-end justify-between gap-4 mb-6 sm:mb-8 flex-wrap">
                <header class="ed-head">
                  <span class="ed-kicker">{{ $t('กำหนดการ') }}</span>
                  <h2 class="ed-title">{{ $t('แผนการเดินทาง') }}</h2>
                </header>
                <div class="flex items-center gap-2 shrink-0">
                  <span class="inline-flex items-center gap-1.5 text-[13px] font-black text-[var(--color-accent)] bg-[var(--color-accent)]/10 px-3.5 py-1.5 rounded-full">
                    <span class="material-symbols-rounded text-[16px]">event</span>{{ $t('{totalTripDays} วัน', { totalTripDays }) }}
                  </span>
                  <button
                    v-if="allDayKeys.length > 1"
                    type="button"
                    class="inline-flex items-center gap-1 text-[13px] font-extrabold text-[var(--color-text-mid)] bg-white border border-gray-200 px-3.5 py-1.5 rounded-full hover:border-[var(--color-accent)]/40 hover:text-[var(--color-accent)] transition-colors"
                    @click="toggleAllDays"
                  >
                    <span class="material-symbols-rounded text-[16px]">{{ allDaysOpen ? 'unfold_less' : 'unfold_more' }}</span>
                    {{ allDaysOpen ? $t('ย่อทั้งหมด') : $t('เปิดทั้งหมด') }}
                  </button>
                </div>
              </div>

              <!-- แถบเลือกช่วง — ติดอยู่ใต้เมนูของหน้า (navbar 64px + page-nav ~55px) -->
              <div v-if="itinerarySectors.length > 1" class="sector-tabs-container sticky top-[7.5rem] z-[30] bg-[var(--color-sand)]/95 backdrop-blur-md -mx-4 px-4 py-3 mb-6 sm:mb-8 md:mx-0 md:px-3 md:rounded-3xl border-b md:border border-gray-100">
                <div class="flex gap-2 overflow-x-auto no-scrollbar scroll-smooth">
                  <button
                    v-for="(sector, sIdx) in itinerarySectors"
                    :key="sIdx"
                    type="button"
                    @click="scrollToSector(sIdx)"
                    class="sector-tab-btn px-5 py-2.5 rounded-full text-[13px] font-black whitespace-nowrap transition-all flex items-center gap-2"
                    :class="activeSector === sIdx ? 'bg-[var(--color-accent)] text-white' : 'bg-white text-gray-500 hover:bg-gray-50 border border-gray-100'"
                  >
                    <span class="material-symbols-rounded text-lg" v-if="activeSector === sIdx">location_on</span>
                    {{ sector.sector || $t('ช่วงที่ {v}', { v: sIdx + 1 }) }}
                  </button>
                </div>
              </div>

              <div class="sectors-container space-y-10 sm:space-y-16">
                <div
                  v-for="(sector, sIdx) in itinerarySectors"
                  :key="sIdx"
                  :id="`sector-${sIdx}`"
                  class="itinerary-sector scroll-mt-48"
                >
                  <div v-if="itinerarySectors.length > 1" class="sector-header flex items-center gap-4 mb-6 sm:mb-8">
                    <div class="w-12 h-12 rounded-2xl bg-white flex items-center justify-center text-[var(--color-accent)] border border-[var(--color-accent)]/10">
                      <span class="material-symbols-rounded text-2xl">map</span>
                    </div>
                    <div>
                      <p class="text-[11px] font-black text-[var(--color-accent)] tracking-wide mb-0.5">{{ $t('ส่วนที่ {v}', { v: sIdx + 1 }) }}</p>
                      <h3 class="text-lg md:text-xl font-black text-[var(--color-text-dark)] leading-snug">{{ sector.sector }}</h3>
                    </div>
                  </div>

                  <div class="timeline relative pl-14 md:pl-24">
                    <!-- Continuous rail the day nodes sit on -->
                    <div class="absolute left-[1.375rem] md:left-9 top-4 bottom-4 w-px bg-gray-200"></div>
                    <!-- เส้นเขียวไหลลงตามที่เลื่อนอ่าน (เบราว์เซอร์ที่รองรับ scroll-driven animation เท่านั้น) -->
                    <div class="timeline-fill absolute left-[1.375rem] md:left-9 top-4 bottom-4 w-[2px] -ml-px rounded-full bg-[var(--color-accent)]" aria-hidden="true"></div>

                    <div
                      v-for="(item, idx) in sector.items"
                      :key="idx"
                      v-reveal
                      class="timeline-item relative pb-6 md:pb-8 last:pb-0"
                    >
                      <!-- Day node on the rail — กดได้ด้วยเมาส์ ส่วนปุ่มจริงสำหรับคีย์บอร์ดคือหัวการ์ด -->
                      <div
                        aria-hidden="true"
                        @click="toggleDay(sIdx + '-' + idx)"
                        class="timeline-node absolute -left-14 md:-left-24 top-1 w-11 h-11 md:w-[4.5rem] md:h-[4.5rem] rounded-xl md:rounded-2xl flex flex-col items-center justify-center cursor-pointer transition-all duration-300"
                        :class="openDays.includes(sIdx + '-' + idx)
                          ? 'bg-[var(--color-accent)] text-white'
                          : 'bg-white text-[var(--color-text-dark)] border border-gray-200 hover:border-[var(--color-accent)]/50'"
                      >
                        <template v-if="isEveDay(item)">
                          <span class="text-[9px] md:text-[11px] font-bold leading-none opacity-75">{{ $t('คืนก่อน') }}</span>
                          <span class="material-symbols-rounded eve-icon leading-none mt-0.5 md:mt-1">bedtime</span>
                        </template>
                        <template v-else>
                          <span class="text-[9px] md:text-[11px] font-bold leading-none opacity-75">{{ $t('วันที่') }}</span>
                          <span class="text-base md:text-2xl font-black leading-none mt-0.5 md:mt-1">{{ item.day }}</span>
                        </template>
                      </div>

                      <!-- Day card -->
                      <div
                        class="itinerary-day-card rounded-[1.25rem] md:rounded-[1.5rem] border bg-white transition-colors duration-300"
                        :class="openDays.includes(sIdx + '-' + idx) ? 'border-[var(--color-accent)]/20' : 'border-gray-100'"
                      >
                        <button
                          type="button"
                          @click="toggleDay(sIdx + '-' + idx)"
                          class="w-full text-left p-4 md:p-6 flex items-center justify-between gap-3 md:gap-4 group rounded-[inherit] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--color-accent)]"
                          :aria-expanded="openDays.includes(sIdx + '-' + idx)"
                          :aria-controls="`day-${sIdx}-${idx}`"
                        >
                          <div class="min-w-0">
                            <p v-if="isEveDay(item)" class="text-[12px] font-black text-[var(--color-accent)] mb-0.5">{{ $t('คืนก่อนวันเดินทาง') }}</p>
                            <h4 class="text-base md:text-lg font-extrabold text-[var(--color-text-dark)] group-hover:text-[var(--color-accent)] transition-colors leading-snug">{{ item.title }}</h4>
                            <p v-if="!openDays.includes(sIdx + '-' + idx) && daySummary(item)" class="text-sm text-[var(--color-text-muted)] font-medium mt-1 line-clamp-1">
                              {{ daySummary(item) }}
                            </p>
                          </div>
                          <span class="w-8 h-8 md:w-9 md:h-9 shrink-0 rounded-full bg-gray-50 flex items-center justify-center text-gray-500 group-hover:bg-[var(--color-sand)] group-hover:text-[var(--color-accent)] transition-all"
                            :class="{'rotate-180 bg-[var(--color-accent)]/10 !text-[var(--color-accent)]': openDays.includes(sIdx + '-' + idx)}">
                            <span class="material-symbols-rounded">expand_more</span>
                          </span>
                        </button>

                        <div v-show="openDays.includes(sIdx + '-' + idx)" :id="`day-${sIdx}-${idx}`" class="px-4 pb-5 md:px-6 md:pb-7 animate-fade-in">
                          <div class="w-full h-px bg-gray-100 mb-4 md:mb-5"></div>
                          <p v-if="item.description" class="text-[var(--color-text-mid)] leading-[1.85] text-[16px] md:text-[17px] font-medium whitespace-pre-line">
                            {{ item.description }}
                          </p>

                          <!-- จุดแวะของวันนี้ — เวลา · สถานที่ · รายละเอียด · รูปของสถานที่ -->
                          <ol v-if="dayStops(item).length" class="itin-stops" :class="{ 'mt-5': item.description }">
                            <li v-for="(stop, stIdx) in dayStops(item)" :key="stIdx" class="itin-stop">
                              <span class="itin-stop-time" :class="{ 'is-empty': !stop.time }">{{ stop.time || '' }}</span>
                              <div class="itin-stop-body">
                                <span class="itin-stop-dot" aria-hidden="true"></span>
                                <h5 class="text-[15px] md:text-base font-extrabold text-[var(--color-text-dark)] leading-snug">{{ stop.title }}</h5>
                                <p v-if="stop.detail" class="text-[15px] text-[var(--color-text-mid)] leading-[1.75] font-medium whitespace-pre-line mt-1">{{ stop.detail }}</p>
                                <div v-if="stop.images.length" class="itin-stop-photos" :class="{ 'is-single': stop.images.length === 1 }">
                                  <button
                                    v-for="(url, imgIdx) in stop.images"
                                    :key="imgIdx"
                                    type="button"
                                    class="itin-stop-photo"
                                    :aria-label="$t('ดูรูป {title} ภาพที่ {v}', { title: stop.title, v: imgIdx + 1 })"
                                    @click="openReviewImage(stop.images, imgIdx)"
                                  >
                                    <img :src="url" :alt="stop.title" loading="lazy" />
                                  </button>
                                </div>
                              </div>
                            </li>
                          </ol>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </section>

            <!-- Editorial photo spread — a magazine-style rhythm break -->
            <figure v-if="spreadImage" v-reveal:scale class="spread-band relative overflow-hidden rounded-2xl aspect-[16/9] sm:aspect-[16/7]">
              <!-- ภาพสูงกว่ากรอบ 24% แล้วเลื่อนช้ากว่าหน้า — เห็นเป็นหน้าต่างมองออกไปข้างนอก -->
              <img v-parallax.center="0.07" :src="spreadImage" :alt="trip.title" loading="lazy" class="absolute inset-x-0 -top-[12%] w-full h-[124%] object-cover" @error="spreadImageFailed = true" />
              <div class="absolute inset-0 bg-black/40"></div>
              <figcaption class="absolute inset-x-0 bottom-0 p-6 md:p-10">
                <p class="flex items-center gap-1.5 text-white/80 text-[13px] font-bold mb-1.5">
                  <span class="material-symbols-rounded text-[17px]">location_on</span>{{ trip.location }}
                </p>
                <p class="text-white text-xl md:text-3xl font-black leading-snug tracking-tight max-w-xl">
                  {{ trip.title }}
                </p>
              </figcaption>
            </figure>

            <!-- Preparations Section -->
            <section v-if="trip.preparations && trip.preparations.length > 0" id="prepare" v-reveal class="preparations-section scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ $t('ก่อนออกเดินทาง') }}</span>
                <h2 class="ed-title">{{ $t('สิ่งที่ต้องเตรียม') }}</h2>
              </header>
              <div class="trip-card">
                <TripItemList :items="trip.preparations" fallback-icon="inventory_2" />
              </div>
            </section>

            <!-- Highlights -->
            <section v-if="highlights.length" id="highlights" v-reveal class="scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ $t('ไฮไลต์') }}</span>
                <h2 class="ed-title">{{ $t('จุดเด่นของทริป') }}</h2>
              </header>

              <div class="trip-card">
                <TripItemList :items="highlights" fold="mobile" />
              </div>
            </section>

            <!-- เที่ยวบิน — ของรอบที่เลือกอยู่ ยังไม่เลือกก็ใช้รอบบินรอบแรกที่มีข้อมูล -->
            <section v-if="flightRound" id="flights" v-reveal class="scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ $t('รอบ {date}', { date: thaiLong(flightRound.departure_date) }) }}</span>
                <h2 class="ed-title">{{ $t('เที่ยวบินและจุดนัดพบ') }}</h2>
              </header>
              <div class="trip-card p-4 sm:p-6">
                <FlightPlanDetails :plan="flightRound.flight_plan" />
                <p class="mt-5 text-sm text-[var(--color-text-muted)]">{{ $t('แต่ละรอบอาจใช้เที่ยวบินต่างกัน สายการบินอาจเปลี่ยนเวลาได้ ทีมงานจะแจ้งทันทีที่มีการเปลี่ยนแปลง') }}</p>
              </div>
            </section>

            <!-- ที่พักรายคืน — คืนแรกนอนที่ไหน คืนที่สองนอนที่ไหน (TripLodgingPlan) ของรอบที่เลือกก่อน -->
            <section v-if="lodging" id="lodging" v-reveal class="scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ selectedSchedule?.lodging ? $t('รอบ {date}', { date: thaiLong(selectedSchedule.departure_date) }) : lodging.label }}</span>
                <h2 class="ed-title">{{ $t('คืนไหนนอนที่ไหน') }}</h2>
              </header>
              <div class="trip-card">
                <TripLodgingStays :lodging="lodging" />
              </div>
            </section>

            <!--
              มื้ออาหาร — ลูกค้าถามสามข้อเสมอ: กี่มื้อ มื้อไหน ต้องจ่ายเองไหม
              ทั้งคำและตัวเลขมาจากเซิร์ฟเวอร์ (TripMealPlan) หน้านี้แค่วาด
            -->
            <section v-if="trip.meals" id="meals" v-reveal class="scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ $t('อาหารระหว่างทริป') }}</span>
                <h2 class="ed-title">{{ $t('มื้ออาหาร') }}</h2>
              </header>

              <div class="trip-card">
                <TripMealTable :meals="trip.meals" />
                <p v-if="trip.meals.note" class="trip-card-foot">
                  <span class="material-symbols-rounded" aria-hidden="true">info</span>
                  <span>{{ trip.meals.note }}</span>
                </p>
              </div>
            </section>

            <!-- ตัวเลือกที่เลือกได้ตอนจอง (ตั๋วเครื่องบิน / เอทีวี …) -->
            <section v-if="tripOptionGroups.length" id="options" v-reveal class="scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ $t('เลือกตอนจอง') }}</span>
                <h2 class="ed-title">{{ $t('ตัวเลือกของทริปนี้') }}</h2>
              </header>
              <p class="text-sm text-[var(--color-text-mid)] mb-4">{{ $t('ผู้เดินทางแต่ละคนเลือกต่างกันได้ ราคาด้านล่างบวกเพิ่มจากราคาทริปต่อคน') }}</p>
              <div class="trip-card divide-y divide-[var(--color-sand-dark)]">
                <div v-for="group in tripOptionGroups" :key="group.id" class="px-4 py-4 sm:px-[22px]">
                  <h3 class="text-base font-extrabold text-[var(--color-text-dark)]">{{ group.name }}</h3>
                  <p v-if="group.description" class="text-sm text-[var(--color-text-mid)] mt-1">{{ group.description }}</p>
                  <ul class="mt-2.5 space-y-2">
                    <li v-for="choice in group.choices" :key="choice.id" class="flex items-start justify-between gap-4 text-[15px]">
                      <span class="min-w-0 font-medium text-[var(--color-text-dark)]">
                        {{ choice.name }}
                        <span v-if="choice.note" class="block text-sm text-gray-500">{{ choice.note }}</span>
                      </span>
                      <span class="shrink-0 font-bold text-[var(--color-text-dark)]">{{ tripOptionPrice(choice) }}</span>
                    </li>
                  </ul>
                </div>
              </div>
            </section>

            <!-- Inclusions / Exclusions -->
            <section v-if="trip.inclusions?.length || trip.exclusions?.length" id="included" v-reveal class="scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ $t('รายละเอียดราคา') }}</span>
                <h2 class="ed-title">{{ $t('สิ่งที่รวมและไม่รวม') }}</h2>
              </header>

              <!-- แอดมินกรอกไว้ฝั่งเดียว = แสดงฝั่งเดียว ไม่ขึ้นหัวข้อว่าง ๆ -->
              <div class="trip-card">
                <template v-if="trip.inclusions?.length">
                  <h3 class="trip-card-group trip-card-group--in">{{ $t('รวมในราคาแล้ว') }}</h3>
                  <TripItemList :items="trip.inclusions" dense />
                </template>
                <!-- ไม่พับ — ค่าใช้จ่ายที่ต้องจ่ายเพิ่มต้องเห็นครบก่อนจอง -->
                <div v-if="trip.exclusions?.length" :class="{ 'trip-card-split': trip.inclusions?.length }">
                  <h3 class="trip-card-group">{{ $t('ไม่รวมในราคา') }}</h3>
                  <TripItemList :items="trip.exclusions" fold="none" fallback-icon="receipt_long" muted dense with-price />
                </div>
              </div>
            </section>

            <!--
              เอกสารและข้อควรรู้ของทริปต่างประเทศ — วีซ่า พาสปอร์ต ประกัน เบอร์ฉุกเฉิน
              "ต้องขอวีซ่าไหม" คือคำถามแรกที่ตัดสินว่าลูกค้าจองรอบนี้ทันหรือไม่ และเป็น
              คำถามที่หน้านี้เคยไม่ตอบเลย ทีมงานจึงต้องตอบซ้ำในแชททุกคน
            -->
            <section v-if="trip.is_international" id="documents" v-reveal class="scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ $t('ก่อนตัดสินใจ') }}</span>
                <h2 class="ed-title">{{ $t('เอกสารและข้อควรรู้') }}</h2>
                <p class="trip-section-lead">{{ $t('{v}สำหรับผู้ถือพาสปอร์ตไทย', { v: trip.country_label ? `${trip.country_label} · ` : '' }) }}</p>
              </header>

              <div class="trip-card">
                <TripItemList :items="travelEssentials" fold="none" />
                <p v-if="trip.visa?.disclaimer" class="trip-card-foot">
                  <span class="material-symbols-rounded" aria-hidden="true">info</span>
                  <span>{{ trip.visa.disclaimer }}<template v-if="visaCheckedAtLabel">{{ ' ' }}{{ $t('(ข้อมูลอัปเดต {visaCheckedAtLabel})', { visaCheckedAtLabel }) }}</template></span>
                </p>
              </div>
            </section>

            <!-- Cancellation / refund policy -->
            <section v-if="trip.cancellation_policy" id="cancellation" v-reveal class="scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ $t('ความยืดหยุ่น') }}</span>
                <h2 class="ed-title">{{ $t('นโยบายการยกเลิกและคืนเงิน') }}</h2>
                <p class="trip-section-lead">
                  <template v-if="trip.is_international && tripNeedsNoFlight(trip)">
                    {{ $t('ทริปต่างประเทศมีเงื่อนไขต่างจากทริปในประเทศ กรุณาอ่านก่อนจอง') }}
                  </template>
                  <template v-else-if="trip.is_international">
                    {{ $t('ทริปต่างประเทศมีเงื่อนไขต่างจากทริปในประเทศ เพราะตั๋วเครื่องบินออกเป็นชื่อผู้เดินทางและคืนเงินไม่ได้') }}
                  </template>
                  <template v-else>
                    {{ $t('เปลี่ยนแผนได้อย่างสบายใจ — เงื่อนไขการคืนเงินคำนวณจากจำนวนวันก่อนออกเดินทาง') }}
                  </template>
                </p>
              </header>

              <div class="trip-card">
                <TripRefundTiers v-if="trip.cancellation_policy.tiers?.length" :tiers="trip.cancellation_policy.tiers" />
                <!-- กติการถรอที่จุดรับได้ไม่เกิน N นาที (PickupWaitPolicy) — ข้อความแปลมาจากเซิร์ฟเวอร์ -->
                <TripItemList
                  v-if="trip.pickup_wait?.text"
                  class="trip-card-split"
                  :items="[{ title: $t('รถไม่รอคนมาสาย'), detail: trip.pickup_wait.text, icon: 'timer' }]"
                  fold="none"
                />
                <p v-if="trip.cancellation_policy.note" class="trip-card-foot">
                  <span class="material-symbols-rounded" aria-hidden="true">info</span>
                  <span>{{ trip.cancellation_policy.note }}</span>
                </p>
              </div>
            </section>

            <!-- FAQ -->
            <section v-if="trip.faqs && trip.faqs.length" id="faq" v-reveal class="faq-section scroll-mt-32">
              <header class="ed-head mb-6 sm:mb-8">
                <span class="ed-kicker">{{ $t('คำถามที่พบบ่อย') }}</span>
                <h2 class="ed-title">{{ $t('เรื่องที่คนถามบ่อยก่อนไป') }}</h2>
              </header>
              <div class="trip-card divide-y divide-[var(--color-sand-dark)]">
                <div v-for="(faq, i) in trip.faqs" :key="i" class="px-4 sm:px-[22px]">
                  <button
                    type="button"
                    @click="openFaq = openFaq === i ? null : i"
                    class="w-full flex items-center justify-between gap-4 py-3.5 text-left group"
                    :aria-expanded="openFaq === i"
                  >
                    <span class="font-extrabold text-[var(--color-text-dark)] text-[15px] leading-6 group-hover:text-[var(--color-accent)] transition-colors">{{ faq.question }}</span>
                    <span
                      class="material-symbols-rounded text-[var(--color-text-muted)] shrink-0 transition-transform duration-300"
                      :class="openFaq === i ? 'rotate-180 text-[var(--color-accent)]' : ''"
                    >expand_more</span>
                  </button>
                  <div v-show="openFaq === i" class="pb-4 -mt-1">
                    <p class="text-[14px] text-[var(--color-text-muted)] font-medium leading-relaxed whitespace-pre-line">{{ faq.answer }}</p>
                  </div>
                </div>
              </div>
            </section>
            </div>
            
            <!-- Right Column: Sticky Booking Panel -->
          <aside class="lg:col-span-4">
            <!--
              ติดจอเฉพาะเดสก์ท็อป และต้องอยู่ใต้ navbar (64px) + แถบเมนูของหน้า (~55px)
              เดิม top-28 (112px) ทำให้หัวการ์ดราคาจมใต้แถบเมนู
              แผงนี้ยาวกว่าจอโน้ตบุ๊กได้ (ปฏิทิน + สรุปราคา + ปุ่มจอง) — ถ้าไม่จำกัดความสูง
              ปุ่มจองจะติดอยู่ใต้ขอบจอจนกว่าจะเลื่อนสุดคอลัมน์ซ้าย จึงให้เลื่อนในแผงเองได้
            -->
            <div class="booking-rail space-y-6 lg:sticky lg:top-32 lg:max-h-[calc(100vh-9rem)] lg:overflow-y-auto lg:overscroll-contain lg:pb-2">

              <!-- Price Card -->
              <div id="booking-section" class="trip-card scroll-mt-32 p-5 sm:p-6 relative z-10">
                <!-- ราคาลดตามช่วงเวลา — แบนเนอร์เรียบ ไม่ไล่สี ไม่ตะโกน นับถอยหลังเป็นข้อมูลว่าหมดเมื่อไร -->
                <div v-if="campaignInfo && !flashSchedule" class="mb-4 px-3.5 py-2.5 rounded-[1rem] text-white"
                  :style="{ backgroundColor: campaignInfo.theme_color || '#e11d48' }">
                  <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-1.5 text-[13px] font-extrabold">
                      <span v-if="campaignInfo.badge_label" class="px-2 py-0.5 rounded-md bg-white/20 text-[11px] font-black">
                        {{ campaignInfo.badge_label }}
                      </span>
                      {{ $t('{discount_label} ทุกทริป', { discount_label: campaignInfo.discount_label }) }}
                    </div>
                    <div v-if="campaignInfo.ends_at" class="text-[12px] font-bold tabular-nums opacity-90">
                      {{ $t('ถึงอีก {flashCountdown}', { flashCountdown: flashCountdown(campaignInfo.ends_at) }) }}
                    </div>
                  </div>
                </div>
                <div v-if="flashSchedule" class="mb-4 px-3.5 py-2.5 rounded-[1rem] bg-[var(--color-sand)] border border-gray-200">
                  <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-1.5 text-[13px] font-extrabold text-[var(--color-text-dark)]">
                      {{ $t('ราคาลดช่วงนี้') }}
                      <span v-if="flashSchedule.flash_sale.discount_percent > 0" class="text-[var(--color-text-muted)] font-bold">
                        -{{ flashSchedule.flash_sale.discount_percent }}%
                      </span>
                    </div>
                    <div v-if="flashSchedule.flash_sale.ends_at" class="text-[12px] font-bold tabular-nums text-[var(--color-text-muted)]">
                      {{ $t('ถึงอีก {flashCountdown}', { flashCountdown: flashCountdown(flashSchedule.flash_sale.ends_at) }) }}
                    </div>
                  </div>
                </div>
                <!-- Trust row -->
                <div v-if="hasRating || trip.booked_passengers_count > 0" class="flex flex-wrap items-center gap-x-4 gap-y-1.5 mb-4">
                  <span v-if="hasRating" class="inline-flex items-center gap-1.5 text-[13px] font-black text-[var(--color-text-dark)]">
                    <span class="material-symbols-rounded text-[18px] text-[#FFB020]" style="font-variation-settings:'FILL' 1">star</span>
                    {{ Number(trip.rating).toFixed(1) }}
                    <span class="text-[var(--color-text-muted)] font-bold">{{ $t('({review_count} รีวิว)', { review_count: trip.review_count }) }}</span>
                  </span>
                  <span v-if="hasRating && trip.booked_passengers_count > 0" class="w-1 h-1 rounded-full bg-gray-300"></span>
                  <span v-if="trip.booked_passengers_count > 0" class="inline-flex items-center gap-1.5 text-[13px] font-bold text-[var(--color-text-muted)]">
                    <span class="material-symbols-rounded text-[17px]">group</span>
                    {{ $t('จองแล้ว {booked_passengers_count} คน', { booked_passengers_count: trip.booked_passengers_count }) }}
                  </span>
                </div>
                <ReviewAiSummary
                  v-if="reviewSummary?.text"
                  compact
                  :summary="reviewSummary"
                  @open="scrollToPageSection('reviews')"
                />

                <!-- Starting price -->
                <p class="text-[11px] font-black text-[var(--color-text-muted)] uppercase tracking-widest mb-1">{{ $t('เริ่มต้น / ท่าน') }}</p>
                <div class="flex items-end gap-2 mb-2">
                  <span class="text-4xl md:text-5xl font-black text-[var(--color-primary)] tracking-tight">{{ $t('฿{toLocaleString}', { toLocaleString: displayPrice.toLocaleString() }) }}</span>
                  <span v-if="hasVisibleDiscount" class="text-gray-500 text-xl pb-1.5 font-bold line-through decoration-2">
                    {{ $t('฿{toLocaleString}', { toLocaleString: originalDisplayPrice.toLocaleString() }) }}
                  </span>
                  <span class="text-[var(--color-text-muted)] text-base pb-1.5 font-bold">{{ $t('/ ท่าน') }}</span>
                </div>

                <!-- ผ่อนชำระ: ยอดต่องวดที่ต่ำที่สุดเท่าที่รอบนี้ผ่อนได้จริง -->
                <div v-if="installmentPlan" class="mb-2 inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-[var(--color-accent-tint)] border border-[var(--color-accent)]/20">
                  <span class="material-symbols-rounded text-[var(--color-accent)]" style="font-size:18px;">credit_card</span>
                  <span class="text-[13px] font-black text-[var(--color-accent)]">
                    {{ $t('ผ่อน 0% ได้ {count} งวด · งวดละ ฿{toLocaleString}', { count: installmentPlan.count, toLocaleString: installmentPlan.perInstallment.toLocaleString() }) }}
                  </span>
                </div>

                <p v-if="!noRounds && picksRegion && regionOptions.length" class="text-sm font-medium text-gray-500 mb-6 sm:mb-8">
                  {{ $t('* ราคาขึ้นอยู่กับภูมิภาคที่ขึ้นรถ') }}
                </p>
                <div v-else class="mb-6 sm:mb-8"></div>

                <!-- ไม่มีรอบขายอยู่ — บอกครั้งเดียว ไม่โชว์ขั้นตอนการจองที่กดต่อไม่ได้ -->
                <template v-if="noRounds">
                <div class="bg-[var(--color-sand)] rounded-2xl p-6 text-center border border-gray-100">
                  <span class="material-symbols-rounded text-gray-400 text-4xl mb-3 block">event_busy</span>
                  <p class="text-[var(--color-text-dark)] font-bold text-base">{{ $t('ยังไม่มีรอบเดินทางที่เปิดจอง') }}</p>
                  <p class="text-gray-500 font-medium text-sm mt-1">{{ $t('กรุณาตรวจสอบอีกครั้งในภายหลัง') }}</p>
                </div>
                </template>

                <!-- ทัวร์ครึ่งวัน: เลือกทุกอย่างในหน้าตัวเลือกแบบ Klook (HalfDayOptionsSheet) แทนปฏิทินรอบ -->
                <div v-else-if="isHalfDay" class="mb-2">
                  <div v-if="schedulesLoading" class="py-6 text-center bg-[var(--color-sand)] rounded-[1.5rem]">
                    <div class="w-8 h-8 border-4 border-gray-200 border-t-[var(--color-accent)] rounded-full animate-spin mx-auto mb-3"></div>
                    <p class="text-[var(--color-text-dark)] font-bold text-sm">{{ $t('กำลังค้นหารอบเดินทาง...') }}</p>
                  </div>
                  <template v-else>
                    <div v-if="halfDayTimes.length" class="mb-4">
                      <p class="text-[11px] font-black text-[var(--color-text-muted)] uppercase tracking-widest mb-2">{{ $t('รอบเวลา') }}</p>
                      <div class="flex flex-wrap gap-2">
                        <span v-for="t in halfDayTimes" :key="t" class="px-3 py-1.5 rounded-full bg-[var(--color-sand)] border border-gray-100 text-sm font-bold text-[var(--color-text-dark)] tabular-nums">{{ t }}</span>
                      </div>
                    </div>
                    <button type="button" class="book-cta w-full" @click="openHalfDaySheet">
                      {{ $t('เลือกตัวเลือกและจอง') }}
                    </button>
                    <p class="text-xs font-medium text-[var(--color-text-muted)] mt-3 text-center">
                      {{ $t('เลือกวันที่ รอบเวลา ภาษาไกด์ และแพ็กเกจได้ในหน้าเดียว') }}
                    </p>
                  </template>
                </div>

                <template v-else>
                <!-- รอบที่เลือกไว้หายไปจากรายการระหว่างเปิดหน้าทิ้งไว้ (ปิดรับจอง/ยกเลิก) -->
                <p v-if="roundNotice" role="status" class="mb-5 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-3 text-sm font-bold leading-relaxed text-amber-800">
                  <span class="material-symbols-rounded text-[18px] shrink-0 mt-0.5" aria-hidden="true">info</span>{{ roundNotice }}
                </p>
                <div class="mb-6 sm:mb-8 p-4 rounded-[1.25rem] bg-[var(--color-sand)] border border-gray-100">
                  <p class="text-[11px] font-black text-[var(--color-text-muted)] uppercase tracking-widest mb-3">{{ $t('ขั้นตอนการจอง') }}</p>
                  <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 text-xs font-bold">
                    <div class="px-3 py-2 rounded-lg border"
                      :class="!picksRegion || selectedRegion
                        ? 'bg-[var(--color-accent-tint)] border-[var(--color-accent)]/20 text-[var(--color-accent)]'
                        : 'bg-white border-gray-200 text-[var(--color-text-muted)]'">
                      1) {{ picksRegion ? $t('เลือกภูมิภาค') : $t('เลือกวันเดินทาง') }}
                    </div>
                    <div class="px-3 py-2 rounded-lg border"
                      :class="selectedSchedule
                        ? 'bg-[var(--color-accent-tint)] border-[var(--color-accent)]/20 text-[var(--color-accent)]'
                        : 'bg-white border-gray-200 text-[var(--color-text-muted)]'">
                      {{ $t('2) เลือกรอบเดินทาง') }}
                    </div>
                    <div class="px-3 py-2 rounded-lg border"
                      :class="selectedSchedule && (!picksRegion || selectedPickup || (isJoinTrip && selectedSchedule?.join_trip_enabled))
                        ? 'bg-[var(--color-accent-tint)] border-[var(--color-accent)]/20 text-[var(--color-accent)]'
                        : 'bg-white border-gray-200 text-[var(--color-text-muted)]'">
                      {{ $t('3) ดำเนินการจอง') }}
                    </div>
                  </div>
                </div>

                <hr class="border-gray-100 mb-6 sm:mb-8" />

                <!-- ── Step 1: Region Selection (Trekking only) ── -->
                <div v-if="picksRegion" class="mb-6 sm:mb-8">
                  <label class="flex items-center gap-2 text-sm font-extrabold text-[var(--color-text-dark)] uppercase tracking-wider mb-4">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">location_on</span>
                    {{ $t('เลือกภูมิภาคที่จะขึ้นรถ') }}
                  </label>

                  <div v-if="schedulesLoading" class="py-6 sm:py-8 text-center bg-[var(--color-sand)] rounded-[1.5rem]">
                    <div class="w-8 h-8 border-4 border-gray-200 border-t-[var(--color-accent)] rounded-full animate-spin mx-auto mb-3"></div>
                    <p class="text-[var(--color-text-dark)] font-bold text-sm">{{ $t('กำลังค้นหารอบเดินทาง...') }}</p>
                  </div>

                  <div v-else-if="regionOptions.length === 0" class="bg-[var(--color-sand)] rounded-[1.5rem] p-4 text-center border border-gray-100 text-sm font-bold text-[var(--color-text-dark)]">
                    <span class="material-symbols-rounded mr-1 align-middle text-[var(--color-accent)]">info</span> {{ $t('จุดรับผู้โดยสารจะแจ้งให้ทราบอีกครั้ง') }}
                  </div>

                  <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <button
                      v-for="r in regionOptions"
                      :key="r.region"
                      @click="selectRegion(r.region)"
                      class="text-left border-2 rounded-[1.25rem] p-4 transition-all duration-200"
                      :class="selectedRegion === r.region
                        ? 'border-[var(--color-accent)] bg-[var(--color-accent)]/5'
                        : 'border-gray-100 bg-white hover:border-[var(--color-accent)]/50 hover:bg-[var(--color-sand)]'"
                    >
                      <div class="flex items-center justify-between gap-1 mb-1.5">
                        <span class="font-black text-sm text-[var(--color-text-dark)] leading-tight">{{ r.region_label }}</span>
                        <span v-if="selectedRegion === r.region" class="material-symbols-rounded text-[var(--color-accent)] text-[18px]" style="font-variation-settings:'FILL' 1">check_circle</span>
                      </div>
                      <p class="text-[11px] font-black text-[var(--color-accent)]">{{ $t('เริ่ม ฿{toLocaleString}', { toLocaleString: r.min_price.toLocaleString() }) }}</p>
                      <p class="text-[10px] text-gray-500 font-bold mt-0.5">{{ r.schedule_count ? $t('{schedule_count} รอบที่ว่าง', { schedule_count: r.schedule_count }) : $t('เต็มแล้ว') }}</p>
                    </button>
                  </div>

                  <div v-if="selectedRegion" class="mt-4 p-3 rounded-xl bg-[var(--color-accent-tint)] border border-[var(--color-accent)]/20 flex items-center justify-between gap-3">
                    <p class="text-xs font-bold text-[var(--color-accent)] flex items-center gap-1.5">
                      <span class="material-symbols-rounded text-[16px]">check_circle</span>
                      {{ $t('เลือกแล้ว: {find}', { find: regionOptions.find(r => r.region === selectedRegion)?.region_label || selectedRegion }) }}
                    </p>
                    <button
                      @click="selectRegion(null)"
                      class="text-[11px] font-black text-[var(--color-accent)] hover:text-[var(--color-accent-mid)] transition-colors"
                    >
                      {{ $t('เปลี่ยนภูมิภาค') }}
                    </button>
                  </div>
                </div>

                <!-- Join Trip Option -->
                <div v-if="selectedSchedule?.join_trip_enabled" class="mb-6 sm:mb-8 p-6 rounded-[1.5rem] border-2 transition-all duration-300"
                  :class="isJoinTrip ? 'border-accent bg-accent-tint' : 'border-dashed border-gray-200 bg-white'">
                  <div class="flex items-start gap-4">
                    <div class="w-12 h-12 rounded-2xl flex items-center justify-center shrink-0"
                      :class="isJoinTrip ? 'bg-accent text-white' : 'bg-gray-100 text-gray-500'">
                      <span class="material-symbols-rounded text-2xl">confirmation_number</span>
                    </div>
                    <div class="flex-grow">
                      <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                          <h4 class="font-black text-[var(--color-text-dark)] text-lg">Enjoy Trip (Join Trip)</h4>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                          <input type="checkbox" v-model="isJoinTrip" :disabled="joinTripFull(selectedSchedule)" class="sr-only peer disabled:cursor-not-allowed">
                          <div class="w-11 h-6 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-accent"></div>
                        </label>
                      </div>
                      <p class="text-sm font-bold text-[var(--color-text-muted)] mt-1 leading-relaxed">
                        {{ $t('เลือกเดินทางเอง ไม่ต้องเลือกที่นั่งบนผัง จะได้ QR Code สำหรับเช็คอินหลังทีมงานยืนยันการชำระเงิน') }}
                      </p>
                      <div class="mt-3 flex items-center gap-2 flex-wrap">
                        <span class="text-[11px] font-black uppercase text-gray-500">{{ $t('ราคา:') }}</span>
                        <span class="text-xl font-black text-accent">{{ $t('฿{Number}', { Number: Number(selectedSchedule.join_trip_price || selectedSchedule.price || trip.price_per_person).toLocaleString() }) }}</span>
                        <span v-if="joinTripSeats(selectedSchedule) !== null"
                          class="text-xs font-black px-2.5 py-1 rounded-full"
                          :class="joinTripFull(selectedSchedule) ? 'bg-red-50 text-red-600' : 'bg-accent/10 text-accent'">
                          {{ joinTripSeatLabel(selectedSchedule) }}
                        </span>
                        <span v-else class="text-xs font-bold text-gray-500">
                          {{ $t('จอยแล้ว {Number} ท่าน', { Number: Number(selectedSchedule.join_trip_booked_seats || 0) }) }}
                        </span>
                      </div>
                      <p v-if="joinTripFull(selectedSchedule)" class="mt-2 text-xs font-bold text-red-600">
                        {{ $t('โควตาจอยทริปรอบนี้เต็มแล้ว กรุณาเลือกรอบอื่น') }}
                      </p>
                    </div>
                  </div>
                </div>

                <!-- ── Step 1b: Schedule Selection (non-trekking) ── -->
                <div v-if="!picksRegion" class="mb-6 sm:mb-8">
                  <label class="flex items-center gap-2 text-sm font-extrabold text-[var(--color-text-dark)] uppercase tracking-wider mb-4">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">calendar_month</span>
                    {{ $t('เลือกวันเดินทาง') }}
                  </label>

                  <div v-if="schedulesLoading" class="py-6 sm:py-8 text-center bg-[var(--color-sand)] rounded-[1.5rem]">
                    <div class="w-8 h-8 border-4 border-gray-200 border-t-[var(--color-accent)] rounded-full animate-spin mx-auto mb-3"></div>
                    <p class="text-[var(--color-text-dark)] font-bold text-sm">{{ $t('กำลังค้นหารอบเดินทาง...') }}</p>
                  </div>

                  <ScheduleCalendar
                    v-else
                    :schedules="schedules"
                    :selected-schedule="selectedSchedule"
                    :show-travel="tripHasMixedTravel(trip)"
                    @select="selectSchedule"
                    @preview-seats="openSeatMapPreview"
                  />
                </div>

                <!-- ── Step 2 (Trekking): Date + Pickup for selected region ── -->
                <div v-if="picksRegion && selectedRegion" class="mb-6 sm:mb-8 animate-fade-in">
                  <label class="flex items-center gap-2 text-sm font-extrabold text-[var(--color-text-dark)] uppercase tracking-wider mb-4">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">calendar_month</span>
                    {{ $t('เลือกวันเดินทาง') }}
                  </label>

                  <div v-if="schedulesForRegion.length === 0" class="bg-[var(--color-sand)] rounded-[1.5rem] p-5 text-center border border-gray-100">
                    <span class="material-symbols-rounded text-gray-400 text-3xl mb-2 block">event_busy</span>
                    <p class="text-[var(--color-text-dark)] font-bold text-sm">{{ $t('ยังไม่มีรอบสำหรับภูมิภาคนี้') }}</p>
                  </div>

                  <ScheduleCalendar
                    v-else
                    :schedules="schedulesForRegion"
                    :selected-schedule="selectedSchedule"
                    :show-travel="tripHasMixedTravel(trip)"
                    :is-trekking="true"
                    :selected-region="selectedRegion"
                    @select="selectSchedule"
                    @preview-seats="openSeatMapPreview"
                  />
                </div>


                <!-- ── Price Summary ── -->
                <div v-if="selectedSchedule" class="p-5 bg-[var(--color-sand)] rounded-[1.25rem] mb-6 sm:mb-8 space-y-3 stagger-in border border-gray-100">
                  <div v-if="selectedPickup" class="flex justify-between items-center text-sm font-bold text-[var(--color-text-dark)]">
                    <span class="flex items-center gap-2">
                      <span class="material-symbols-rounded text-[var(--color-accent)] text-[18px]">location_on</span>
                      {{ selectedPickup.region_label }}
                    </span>
                    <span class="text-base">{{ $t('฿{Number}', { Number: Number(selectedPickup.price).toLocaleString() }) }}</span>
                  </div>
                  <div v-else class="flex justify-between items-center text-sm font-bold text-[var(--color-text-dark)]">
                    <span class="flex items-center gap-2">
                      <span class="material-symbols-rounded text-gray-400 text-[18px]">sell</span>
                      {{ $t('ราคาต่อท่าน') }}
                    </span>
                    <span class="text-base">{{ $t('฿{Number}', { Number: displayPrice.toLocaleString() }) }}</span>
                  </div>
                  <hr class="border-gray-200" />
                  <div class="flex justify-between items-center text-base font-black">
                    <span class="text-[var(--color-text-dark)]">{{ priceVariesByPoint ? $t('เริ่มต้น / ท่าน') : $t('ราคาสุทธิ / ท่าน') }}</span>
                    <span class="text-[var(--color-primary)] text-2xl">{{ $t('฿{toLocaleString}', { toLocaleString: displayPrice.toLocaleString() }) }}</span>
                  </div>
                </div>

                <!-- จุดรับที่แพงกว่าราคารอบ = มีรถวิ่งมารับถึงจุดขึ้นรถจุดแรก ให้เห็นว่าเป็นรถแบบไหน -->
                <PickupVehicleGuide v-if="pickupHasSurcharge" has-surcharge class="mb-6 sm:mb-8" />

                <!-- พยากรณ์อากาศวันเดินทาง (แสดงเมื่อ backend แนบมากับรอบที่เลือก) -->
                <WeatherBadge v-if="selectedSchedule?.weather" :weather="selectedSchedule.weather" class="mb-6 sm:mb-8" />

                <!--
                  รูปจริงจากรอบที่ไป "เดือนเดียวกัน" กับรอบที่เลือก
                  — ตอบคำถามที่รูปโปรโมทตอบไม่ได้: เดือนนี้ฟ้าเป็นยังไง คนเยอะไหม ใส่อะไรกัน
                -->
                <div v-if="monthPhotos.length" class="mb-6 sm:mb-8 p-5 rounded-[1.25rem] border border-gray-100 bg-[var(--color-sand)]">
                  <div class="flex items-start gap-2.5 mb-4">
                    <span class="material-symbols-rounded text-[var(--color-text-muted)] text-[18px] mt-0.5">calendar_month</span>
                    <div>
                      <p class="text-sm font-extrabold text-[var(--color-text-dark)] leading-tight">
                        {{ $t('เดือน{selectedScheduleMonthName}ที่ผ่านมา ที่นี่เป็นแบบนี้', { selectedScheduleMonthName }) }}
                      </p>
                      <p class="text-xs font-medium text-[var(--color-text-muted)] mt-0.5">
                        {{ $t('รูปจากคนที่ไปรอบเดือนเดียวกัน ไม่ได้ผ่านการคัดของทีมงาน') }}
                      </p>
                    </div>
                  </div>

                  <div class="flex gap-2.5 overflow-x-auto -mx-1 px-1 pb-1 snap-x">
                    <button
                      v-for="(photo, idx) in monthPhotos"
                      :key="`month-${photo.review_id}-${idx}`"
                      type="button"
                      @click="openMonthImage(idx)"
                      class="relative shrink-0 w-28 h-28 rounded-2xl overflow-hidden border border-gray-200 snap-start active:scale-95 transition-transform"
                    >
                      <img :src="photo.url" loading="lazy" class="w-full h-full object-cover" />
                      <span class="absolute inset-x-0 bottom-0 bg-black/55 text-white text-[10px] font-bold py-1 px-1.5 truncate text-left">
                        {{ photo.travel_month_label }}
                      </span>
                    </button>
                  </div>
                </div>

                <!-- ── Book Now ── -->
                <div v-if="selectedSchedule">
                  <router-link
                    v-if="canBookNow"
                    :to="{ path: `/booking/${selectedSchedule.id}`, query: bookingQuery }"
                    class="book-cta"
                  >
                    {{ $t('ดำเนินการจองทริป{v}', { v: isJoinTrip ? ' (Enjoy Trip)' : '' }) }}
                  </router-link>
                  <button v-else disabled
                    class="w-full py-4 rounded-full font-extrabold text-lg bg-gray-100 text-gray-500 cursor-not-allowed text-center border border-gray-200">
                    {{ selectedSchedule?.is_charter ? $t('รอบเดินทางนี้เป็นรอบเหมา') : hasScheduleDeparted(selectedSchedule) ? $t('รอบนี้ออกเดินทางไปแล้ว') : (!isScheduleBookable(selectedSchedule)) ? $t('รอบเดินทางนี้เต็มแล้ว') : joinTripFull(selectedSchedule) && !hasAvailableSeats(selectedSchedule) ? $t('จอยทริปรอบนี้เต็มแล้ว') : selectedSchedule?.join_trip_enabled && !hasAvailableSeats(selectedSchedule) && !isJoinTrip ? $t('กรุณาเปิด Enjoy Trip') : !selectedRegion && picksRegion ? $t('กรุณาเลือกภูมิภาค') : !selectedPickup && picksRegion ? $t('กรุณาเลือกจุดขึ้นรถ') : $t('กรุณาเลือกวันเดินทาง') }}
                  </button>
                  <!-- ขั้นคืนเต็มของนโยบายที่ใช้กับทริปนี้จริง (CancellationPolicy) — ห้ามพิมพ์จำนวนวันเองที่นี่ -->
                  <p v-if="freeChangeTier" class="text-xs font-medium text-[var(--color-text-muted)] mt-4 flex items-start gap-1.5 leading-relaxed">
                    <span class="material-symbols-rounded text-[16px] shrink-0 mt-px" aria-hidden="true">verified_user</span>
                    <span>{{ freeChangeTier.range }}: {{ freeChangeTier.detail }}</span>
                  </p>

                  <!-- คิวรอที่นั่ง — เฉพาะรอบที่เต็มจริง (ไม่ใช่รอบเหมา/Enjoy Trip) -->
                  <WaitlistJoinCard
                    v-if="!selectedSchedule.is_charter && !hasAvailableSeats(selectedSchedule) && (!selectedSchedule.join_trip_enabled || joinTripFull(selectedSchedule))"
                    :schedule-id="selectedSchedule.id"
                    class="mt-4" />

                  <!-- ตั้งกลุ่มไปด้วยกัน — เฉพาะรอบที่ยังจองได้ตามปกติ -->
                  <GroupPlanCreateCard
                    v-if="canBookSelectedSchedule() && !selectedSchedule.is_charter && !selectedSchedule.option_groups?.length"
                    :schedule-id="selectedSchedule.id"
                    :available-seats="selectedSchedule.available_seats ?? 20"
                    class="mt-4" />
                </div>
                <div v-else class="text-center py-4 bg-gray-50 rounded-[1.25rem] border border-dashed border-gray-300">
                  <p class="text-sm font-bold text-gray-500">{{ picksRegion ? (selectedRegion ? $t('โปรดเลือกวันเดินทาง') : $t('โปรดเลือกภูมิภาคก่อน')) : $t('โปรดเลือกวันเดินทางเพื่อจอง') }}</p>
                </div>
                </template>

                <!--
                  วิธีจ่ายจริงของระบบ ไม่ใช่ตรารับรอง — อ่านจาก trip.payment_gateway (ค่าเดียวกับ
                  หน้าชำระเงิน) จึงเปลี่ยนตาม PAYMENT_PROVIDER เอง:
                  beam = QR/แอปธนาคาร/บัตร เงินเข้าแล้วยืนยันทันที ไม่มีสลิป
                  manual = โอนแล้วอัปสลิป สลิปยืนยันที่นั่งทันที ทีมงานตรวจยอดตามหลัง
                  ห้ามใส่ "ประกันเดินทาง" (ไม่มีข้อมูลประกันในระบบ)
                -->
                <div class="mt-6 pt-6 border-t border-gray-100 space-y-2.5">
                  <div class="flex items-start gap-2.5">
                    <span class="material-symbols-rounded text-[18px] text-[var(--color-text-muted)] mt-px">{{ payByBeam ? 'payments' : 'qr_code_2' }}</span>
                    <span class="text-[12px] font-bold text-[var(--color-text-mid)] leading-snug">{{ payMethodsLine }}</span>
                  </div>
                  <div class="flex items-start gap-2.5">
                    <span class="material-symbols-rounded text-[18px] text-[var(--color-text-muted)] mt-px">fact_check</span>
                    <span class="text-[12px] font-bold text-[var(--color-text-mid)] leading-snug">{{ payByBeam ? $t('ยืนยันที่นั่งทันทีเมื่อชำระสำเร็จ ไม่ต้องส่งสลิป') : $t('อัปโหลดสลิปแล้วยืนยันที่นั่งทันที ทีมงานตรวจยอดอีกครั้ง') }}</span>
                  </div>
                  <button
                    v-for="link in beforeBookingLinks"
                    :key="link.id"
                    type="button"
                    @click="scrollToPageSection(link.id)"
                    class="flex items-start gap-2.5 text-left w-full group"
                  >
                    <span class="material-symbols-rounded text-[18px] text-[var(--color-text-muted)] mt-px" aria-hidden="true">{{ link.icon }}</span>
                    <span class="text-[12px] font-bold text-[var(--color-text-mid)] leading-snug underline decoration-gray-300 underline-offset-2 group-hover:text-[var(--color-accent)] transition-colors">{{ link.label }}</span>
                  </button>
                </div>
              </div>

              <!-- ทัวร์ส่วนตัว — เลือกวัน/เวลา/จำนวนคนเอง แล้วจองต่อได้ทันที -->
              <PrivateTourCard v-if="trip.private_tour" id="private-tour" class="scroll-mt-32" :trip="trip" />

              <!--
                ที่นั่งคงเหลือของรอบที่ใกล้ที่สุด — บอกเป็นข้อเท็จจริงเฉย ๆ
                เดิมเป็นการ์ด "จองด่วน!" ไอคอนไฟ + "ที่นั่งสุดท้าย" ซึ่งเป็นการเร่ง ไม่ใช่การบอกข้อมูล
              -->
              <div v-if="urgentSchedule" class="trip-card p-4">
                <div class="flex items-center gap-3.5">
                  <span class="material-symbols-rounded text-[22px] text-[var(--color-text-muted)] shrink-0">event_seat</span>
                  <div class="min-w-0">
                    <p class="text-sm font-extrabold text-[var(--color-text-dark)] leading-snug">
                      {{ $t('รอบ {formatDate} เหลือ {available_seats} ที่นั่ง', { formatDate: formatDate(urgentSchedule.departure_date), available_seats: bookableSeats(urgentSchedule) }) }}
                    </p>
                    <p class="text-xs font-medium text-[var(--color-text-muted)] mt-0.5">
                      {{ $t('ถ้าเต็มก่อน เข้าคิวรอที่นั่งได้ ไม่ต้องจ่ายล่วงหน้า') }}
                    </p>
                  </div>
                </div>
              </div>

              <!-- Quick Info Card -->
              <div class="trip-card p-5 space-y-3.5">
                <h2 class="font-extrabold text-[var(--color-text-dark)] text-base">{{ $t('ข้อมูลเบื้องต้น') }}</h2>
                <div class="flex items-center gap-3 text-[15px]">
                  <div class="w-9 h-9 rounded-lg bg-[var(--color-sand)] flex items-center justify-center shrink-0">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">schedule</span>
                  </div>
                  <div>
                    <p class="text-xs font-bold text-[var(--color-text-muted)]">{{ $t('ระยะเวลา') }}</p>
                    <p class="font-extrabold text-[var(--color-text-dark)]">{{ tripDurationLabel(trip) }}</p>
                  </div>
                </div>
                <div v-if="trip.pickup_mode === 'hotel'" class="flex items-center gap-3 text-[15px]">
                  <div class="w-9 h-9 rounded-lg bg-[var(--color-sand)] flex items-center justify-center shrink-0">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">hotel</span>
                  </div>
                  <div>
                    <p class="text-xs font-bold text-[var(--color-text-muted)]">{{ $t('การรับ-ส่ง') }}</p>
                    <p class="font-extrabold text-[var(--color-text-dark)]">{{ $t('รับที่โรงแรม') }}</p>
                  </div>
                </div>
                <div v-if="guideLanguages.length" class="flex items-center gap-3 text-[15px]">
                  <div class="w-9 h-9 rounded-lg bg-[var(--color-sand)] flex items-center justify-center shrink-0">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">translate</span>
                  </div>
                  <div>
                    <p class="text-xs font-bold text-[var(--color-text-muted)]">{{ $t('ไกด์พูดภาษา') }}</p>
                    <p class="font-extrabold text-[var(--color-text-dark)]">{{ guideLanguages.join(' · ') }}</p>
                  </div>
                </div>
                <div v-if="lodging" class="flex items-center gap-3 text-[15px]">
                  <div class="w-9 h-9 rounded-lg bg-[var(--color-sand)] flex items-center justify-center shrink-0">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">hotel</span>
                  </div>
                  <div class="min-w-0">
                    <p class="text-xs font-bold text-[var(--color-text-muted)]">{{ $t('ที่พักรายคืน') }}</p>
                    <p class="font-extrabold text-[var(--color-text-dark)]">{{ lodging.summary }}</p>
                  </div>
                </div>
                <div v-if="trip.meals" class="flex items-center gap-3 text-[15px]">
                  <div class="w-9 h-9 rounded-lg bg-[var(--color-sand)] flex items-center justify-center shrink-0">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">restaurant</span>
                  </div>
                  <div>
                    <p class="text-xs font-bold text-[var(--color-text-muted)]">{{ $t('อาหาร') }}</p>
                    <p class="font-extrabold text-[var(--color-text-dark)]">{{ trip.meals.summary }}</p>
                  </div>
                </div>
                <div class="flex items-center gap-3 text-[15px]">
                  <div class="w-9 h-9 rounded-lg bg-[var(--color-sand)] flex items-center justify-center shrink-0">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">terrain</span>
                  </div>
                  <div>
                    <p class="text-xs font-bold text-[var(--color-text-muted)]">{{ $t('ระดับความยาก') }}</p>
                    <p class="font-extrabold text-[var(--color-text-dark)]">{{ diffLabel }}</p>
                  </div>
                </div>
                <div class="flex items-center gap-3 text-[15px]">
                  <div class="w-9 h-9 rounded-lg bg-[var(--color-sand)] flex items-center justify-center shrink-0">
                    <span class="material-symbols-rounded text-[var(--color-accent)] text-[20px]">group</span>
                  </div>
                  <div>
                    <p class="text-xs font-bold text-[var(--color-text-muted)]">{{ $t('รับสูงสุด') }}</p>
                    <p class="font-extrabold text-[var(--color-text-dark)]">{{ $t('{max_participants} ท่าน / รอบ', { max_participants: trip.max_participants }) }}</p>
                  </div>
                </div>
              </div>

            </div>
          </aside>

        </div>

        <!-- ฟีดรูปหลังทริป — UGC จากลูกค้าที่เดินทางจริง (ซ่อนตัวเองเมื่อไม่มีโพสต์) -->
        <TripPostsFeed v-if="trip.slug" :slug="trip.slug" :title="trip.title" />

        <!-- Reviews Section (Moved to bottom for Mobile flow) -->
        <section id="reviews" class="scroll-mt-32 mt-10 sm:mt-16 pt-10 sm:pt-16 border-t border-gray-200">
          <div class="flex items-center justify-between mb-7 sm:mb-10">
            <div class="min-w-0">
              <header class="ed-head mb-3">
                <span class="ed-kicker">{{ $t('เสียงจากผู้ร่วมทริป') }}</span>
                <h2 class="ed-title">{{ $t('รีวิวจากคนที่ไปรอบก่อน') }}</h2>
              </header>
              <div v-if="hasRating" class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <div class="flex text-[#FFB020]">
                  <span v-for="star in 5" :key="star" class="material-symbols-rounded text-[24px]"
                    :style="star <= Math.round(trip.rating) ? 'font-variation-settings:\'FILL\' 1' : ''">
                    star
                  </span>
                </div>
                <span class="font-extrabold text-[var(--color-text-dark)] text-xl">{{ Number(trip.rating || 0).toFixed(1) }}</span>
                <span class="text-[var(--color-text-muted)] font-medium text-base">{{ $t('จาก {v} ความคิดเห็น', { v: trip.review_count || 0 }) }}</span>
              </div>
            </div>
          </div>

          <!-- สรุปรีวิวด้วย AI — อ่านก่อนตัดสินใจจอง ไม่ต้องไล่อ่านทีละรีวิว -->
          <ReviewAiSummary v-if="reviewSummary?.text" v-reveal :summary="reviewSummary" class="mb-8 sm:mb-12" />

          <!-- Photo Album — every image from every review, in one gallery -->
          <div
            v-if="albumPhotos.length > 0"
            v-reveal
            class="trip-card mb-8 sm:mb-10 p-4 sm:p-6"
          >
            <div class="flex items-center gap-3 mb-4">
              <span class="sec-icon"><span class="material-symbols-rounded">photo_library</span></span>
              <div>
                <p class="font-extrabold text-[var(--color-text-dark)] text-lg leading-tight mb-0.5">{{ $t('อัลบั้มภาพจากผู้ร่วมทริป') }}</p>
                <p class="text-sm font-medium text-[var(--color-text-muted)]">{{ $t('{albumTotal} ภาพจากรีวิวจริง', { albumTotal }) }}</p>
              </div>
            </div>

            <div v-reveal.stagger:scale class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-6 gap-2.5 md:gap-3">
              <div
                v-for="(photo, idx) in displayedAlbumPhotos"
                :key="`${photo.review_id}-${idx}`"
                @click="openAlbumImage(idx)"
                class="relative aspect-square rounded-2xl overflow-hidden border border-gray-100 cursor-pointer group"
              >
                <img
                  :src="photo.url"
                  loading="lazy"
                  class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110"
                />
                <div class="absolute inset-0 bg-black/45 opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-end p-2">
                  <p class="text-white text-[11px] font-bold truncate">{{ photo.user_name }}</p>
                </div>
              </div>
            </div>

            <div v-if="albumCanShowMore" class="mt-6 text-center">
              <button
                @click="loadMoreAlbumPhotos"
                :disabled="albumLoadingMore"
                class="inline-flex items-center gap-2 px-6 py-2.5 rounded-full border-2 border-[var(--color-accent)]/25 text-[var(--color-accent)] font-extrabold text-sm hover:bg-[var(--color-accent)] hover:text-white hover:border-[var(--color-accent)] transition-all duration-300 disabled:opacity-50 disabled:cursor-not-allowed active:scale-95"
              >
                <span v-if="albumLoadingMore" class="w-4 h-4 border-2 border-current border-t-transparent rounded-full animate-spin"></span>
                <span v-else class="material-symbols-rounded text-[18px]">expand_more</span>
                <span v-if="albumLoadingMore">{{ $t('กำลังโหลด...') }}</span>
                <span v-else>{{ $t('ดูภาพเพิ่มเติม ({v} ภาพ)', { v: albumTotal - displayedAlbumPhotos.length }) }}</span>
              </button>
            </div>
          </div>

          <!-- กรองตามดาว + เรียง — โชว์เมื่อมีรีวิวมากพอให้เลือก (ตัวเลขบนชิปมาจาก /reviews/stats) -->
          <div v-if="(trip.review_count || 0) > 1" class="flex flex-wrap items-center justify-between gap-3 mb-6">
            <div class="flex flex-wrap gap-2" role="group" :aria-label="$t('กรองรีวิวตามดาว')">
              <button type="button" @click="setReviewRating(0)" :aria-pressed="reviewRating === 0"
                :class="reviewChipClass(reviewRating === 0)">
                {{ $t('ทั้งหมด') }}
              </button>
              <button v-for="star in [5, 4, 3, 2, 1]" :key="star" type="button"
                v-show="reviewDistribution[star] || reviewRating === star"
                @click="setReviewRating(star)" :aria-pressed="reviewRating === star"
                :aria-label="$t('{n} ดาว ({count} รีวิว)', { n: star, count: reviewDistribution[star] || 0 })"
                :class="reviewChipClass(reviewRating === star)">
                {{ star }}<span class="material-symbols-rounded text-[16px] text-[#FFB020]" style="font-variation-settings:'FILL' 1" aria-hidden="true">star</span>
                <span class="tabular-nums opacity-70">{{ reviewDistribution[star] || 0 }}</span>
              </button>
            </div>
            <div class="relative">
              <select v-model="reviewSort" @change="fetchReviews()" :aria-label="$t('เรียงรีวิว')"
                class="appearance-none bg-white pl-4 pr-10 py-2.5 rounded-full border border-gray-200 text-base sm:text-sm font-bold text-[var(--color-text-dark)] cursor-pointer hover:border-[var(--color-accent)] transition-colors outline-none focus:ring-2 focus:ring-[var(--color-accent)]/20">
                <option value="newest">{{ $t('ใหม่สุด') }}</option>
                <option value="rating_desc">{{ $t('คะแนนสูงสุด') }}</option>
                <option value="rating_asc">{{ $t('คะแนนต่ำสุด') }}</option>
              </select>
              <span class="material-symbols-rounded text-[20px] text-gray-500 pointer-events-none absolute right-3 top-1/2 -translate-y-1/2">keyboard_arrow_down</span>
            </div>
          </div>

          <div v-if="reviewsLoading" class="flex justify-center py-12 sm:py-20">
            <div class="w-12 h-12 border-4 border-gray-200 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
          </div>

          <div v-else-if="reviews.length > 0">
            <!-- items-start: รีวิวบรรทัดเดียวเป็นการ์ดเตี้ย ไม่ยืดสูงตามการ์ดข้าง ๆ จนเหลือพื้นขาวโล่ง -->
            <div v-reveal.stagger class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
              <div v-for="review in displayedReviews" :key="review.id" class="trip-card p-4 sm:p-5 flex flex-col">
                <div class="flex justify-between items-start gap-3 mb-3.5">
                  <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 shrink-0 bg-[var(--color-sand)] rounded-full flex items-center justify-center text-[var(--color-accent)] font-black text-lg overflow-hidden border-2 border-white ring-1 ring-gray-100">
                      <img
                        v-if="review.user_avatar || review.user?.avatar_url || review.user?.avatar"
                        :src="review.user_avatar || review.user?.avatar_url || review.user?.avatar"
                        class="w-full h-full object-cover"
                      />
                      <span v-else>{{ review.user_name?.charAt(0) }}</span>
                    </div>
                    <div class="min-w-0">
                      <p class="font-extrabold text-[var(--color-text-dark)] text-[15px] truncate">{{ review.user_name }}</p>
                      <div class="flex gap-0.5">
                        <span v-for="s in 5" :key="s" class="material-symbols-rounded text-[18px]"
                          :class="s <= review.rating ? 'text-[#FFB020]' : 'text-gray-200'"
                          :style="s <= review.rating ? 'font-variation-settings:\'FILL\' 1' : ''">
                          star
                        </span>
                      </div>
                    </div>
                  </div>
                  <span class="shrink-0 whitespace-nowrap text-xs font-bold text-[var(--color-text-muted)] bg-[var(--color-sand)] px-3 py-1.5 rounded-full">
                    {{ formatDate(review.created_at) }}
                  </span>
                </div>

                <p class="text-[var(--color-text-mid)] leading-relaxed text-[15px] font-medium whitespace-pre-line flex-grow" :class="reviewTranslation.canTranslate(review) ? 'mb-2' : 'mb-3'">
                  {{ reviewTranslation.commentOf(review) }}
                </p>
                <button
                  v-if="reviewTranslation.canTranslate(review)"
                  type="button"
                  class="mb-3 self-start inline-flex items-center gap-1 text-sm font-bold text-[var(--color-accent)] hover:underline disabled:opacity-60"
                  :disabled="reviewTranslation.isLoading(review)"
                  @click="reviewTranslation.toggle(review)"
                >
                  <span class="material-symbols-rounded icon-16">translate</span>
                  {{ reviewTranslation.isLoading(review) ? $t('กำลังแปล…') : reviewTranslation.isShowingTranslation(review) ? $t('ดูต้นฉบับภาษาไทย') : reviewTranslation.hasFailed(review) ? $t('แปลไม่สำเร็จ ลองอีกครั้ง') : $t('แปลเป็นภาษาอังกฤษ') }}
                </button>

                <!-- Review Images + Videos -->
                <div v-if="review.images?.length || review.videos?.length" class="flex flex-wrap gap-2.5 mb-3">
                  <button
                    v-for="(item, idx) in reviewMedia(review)"
                    :key="idx"
                    type="button"
                    @click="openReviewMedia(review, idx)"
                    :aria-label="item.type === 'video' ? $t('เล่นวิดีโอรีวิว') : $t('ดูรูปที่ {p}', { p: idx + 1 })"
                    class="relative w-20 h-20 md:w-24 md:h-24 rounded-xl overflow-hidden border border-gray-100 cursor-pointer group bg-[var(--color-sand)]"
                  >
                    <template v-if="item.type === 'image'">
                      <img :src="item.url" alt="" loading="lazy" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110" />
                      <div class="absolute inset-0 bg-black/0 group-hover:bg-black/30 transition-colors duration-300 flex items-center justify-center">
                        <span class="material-symbols-rounded text-white text-2xl opacity-0 group-hover:opacity-100 transition-opacity duration-300">zoom_in</span>
                      </div>
                    </template>
                    <template v-else>
                      <video :src="`${item.url}#t=0.1`" class="w-full h-full object-cover pointer-events-none" muted playsinline preload="metadata"></video>
                      <span class="absolute inset-0 flex items-center justify-center bg-black/25 group-hover:bg-black/40 transition-colors duration-300">
                        <span class="material-symbols-rounded text-white text-[30px]" style="font-variation-settings:'FILL' 1">play_circle</span>
                      </span>
                    </template>
                  </button>
                </div>

                <!-- Admin Reply -->
                <div v-if="review.admin_reply" class="mt-auto bg-[var(--color-sand)]/50 rounded-xl p-4 border-l-4 border-[var(--color-accent)]">
                  <p class="text-xs font-black text-[var(--color-accent)] uppercase tracking-widest mb-2 flex items-center gap-1.5">
                    <span class="material-symbols-rounded text-[14px]" style="font-variation-settings:'FILL' 1">verified</span>
                    {{ $t('การตอบกลับจากผู้ดูแล') }}
                  </p>
                  <p class="text-sm font-bold text-[var(--color-text-dark)] leading-relaxed">
                    {{ review.admin_reply }}
                  </p>
                </div>
              </div>
            </div>

            <!-- Load More -->
            <div v-if="displayedReviews.length < reviews.length || reviewsHasMore" class="mt-7 sm:mt-10 text-center">
              <button
                @click="loadMoreReviews"
                :disabled="reviewsLoadingMore"
                class="inline-flex items-center gap-2.5 px-6 sm:px-8 py-3.5 rounded-full border-2 border-[var(--color-accent)]/25 text-[var(--color-accent)] font-extrabold text-base hover:bg-[var(--color-accent)] hover:text-white hover:border-[var(--color-accent)] transition-all duration-300 disabled:opacity-50 disabled:cursor-not-allowed active:scale-95"
              >
                <span v-if="reviewsLoadingMore" class="w-5 h-5 border-2 border-current border-t-transparent rounded-full animate-spin"></span>
                <span v-else class="material-symbols-rounded text-[20px]">expand_more</span>
                <span v-if="reviewsLoadingMore">{{ $t('กำลังโหลด...') }}</span>
                <span v-else-if="reviewsTotal > displayedReviews.length">
                  {{ $t('ดูรีวิวเพิ่มเติม ({v} รายการ)', { v: reviewsTotal - displayedReviews.length }) }}
                </span>
                <span v-else>{{ $t('ดูรีวิวเพิ่มเติม') }}</span>
              </button>
            </div>
          </div>

          <div v-else-if="reviewRating" class="text-center py-10 bg-white/50 rounded-2xl border border-dashed border-gray-200">
            <p class="text-[var(--color-text-muted)] font-extrabold text-base mb-3">{{ $t('ยังไม่มีรีวิว {n} ดาว', { n: reviewRating }) }}</p>
            <button type="button" @click="setReviewRating(0)" class="text-sm font-extrabold text-[var(--color-accent)] cursor-pointer">
              {{ $t('ดูรีวิวทั้งหมด') }}
            </button>
          </div>

          <div v-else class="text-center py-10 sm:py-14 bg-white/50 rounded-2xl border border-dashed border-gray-200">
            <div class="w-16 h-16 bg-[var(--color-sand)] rounded-full flex items-center justify-center mx-auto mb-4">
              <span class="material-symbols-rounded text-gray-300 text-3xl">rate_review</span>
            </div>
            <p class="text-[var(--color-text-muted)] font-extrabold text-lg mb-1">{{ $t('ยังไม่มีการรีวิวสำหรับทริปนี้') }}</p>
            <p class="text-[var(--color-text-muted)] text-sm font-medium">{{ $t('ร่วมแชร์ประสบการณ์การเดินทางของคุณได้ หลังจากจบทริป') }}</p>
          </div>
        </section>

        <!-- ที่พักชุมชนใกล้ทริปนี้ — คืนก่อน/หลังทริป -->
        <section v-if="nearbyStays.length" class="mt-10 sm:mt-16 pt-10 sm:pt-16 border-t border-gray-200">
          <div class="flex items-end justify-between gap-4 mb-6 sm:mb-8">
            <div>
              <header class="ed-head mb-2">
                <span class="ed-kicker">{{ $t('ที่พักชุมชน') }}</span>
                <h2 class="ed-title">{{ $t('พักใกล้ ๆ คืนก่อนหรือหลังทริป') }}</h2>
              </header>
              <p class="text-[var(--color-text-muted)] font-medium">{{ $t('โฮมสเตย์และที่พักของคนในพื้นที่ใกล้จุดเริ่มทริป') }}</p>
            </div>
            <router-link :to="{ path: '/stays', query: { trip: trip.slug } }" class="hidden md:inline-flex items-center gap-1.5 shrink-0 text-[var(--color-accent)] font-bold hover:gap-2.5 transition-all">
              {{ $t('ดูทั้งหมด') }}
              <span class="material-symbols-rounded text-[20px]">arrow_forward</span>
            </router-link>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <router-link v-for="s in nearbyStays" :key="s.id" :to="stayLink(s)" class="flex gap-4 rounded-[1.5rem] bg-white border border-gray-100 p-3 group">
              <img v-if="s.cover_image" :src="s.cover_image" :alt="s.name" loading="lazy" class="h-24 w-24 shrink-0 rounded-2xl object-cover" />
              <div class="min-w-0 py-1">
                <p class="truncate font-extrabold text-[var(--color-text-dark)] group-hover:text-[var(--color-accent)]">{{ s.name }}</p>
                <p v-if="s.distance_note" class="text-[13px] font-semibold text-[var(--color-text-muted)]">{{ s.distance_note }}</p>
                <p v-if="s.community_name" class="mt-1 truncate text-[12px] font-bold text-[var(--color-accent)]">{{ s.community_name }}</p>
                <p v-if="s.price_from !== null" class="text-[14px] font-black text-[var(--color-text-dark)]">{{ $t('เริ่ม ฿{round}/คืน', { round: Math.round(s.price_from).toLocaleString($dateLocale) }) }}</p>
              </div>
            </router-link>
          </div>
        </section>

        <!-- Related trips — "you may also like" -->
        <section v-if="relatedTrips.length" class="mt-10 sm:mt-16 pt-10 sm:pt-16 border-t border-gray-200">
          <div class="flex items-end justify-between gap-4 mb-6 sm:mb-8">
            <div>
              <header class="ed-head mb-2">
                <span class="ed-kicker">{{ $t('ทริปใกล้เคียง') }}</span>
                <h2 class="ed-title">{{ $t('เส้นทางแนวเดียวกัน') }}</h2>
              </header>
              <p class="text-[var(--color-text-muted)] font-medium">{{ $t('ประเภทเดียวกันหรือปลายทางอยู่ใกล้กัน') }}</p>
            </div>
            <router-link to="/trips" class="hidden md:inline-flex items-center gap-1.5 shrink-0 text-[var(--color-accent)] font-bold hover:gap-2.5 transition-all">
              {{ $t('ดูทั้งหมด') }}
              <span class="material-symbols-rounded text-[20px]">arrow_forward</span>
            </router-link>
          </div>
          <div v-reveal.stagger class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6 md:gap-8">
            <PackageCard v-for="t in relatedTrips" :key="t.id" :trip="t" />
          </div>
        </section>

      </div>

      <HalfDayOptionsSheet
        v-if="isHalfDay"
        :open="halfDaySheetOpen"
        :trip="trip"
        :schedules="schedules"
        :initial-schedule-id="selectedSchedule?.id ?? null"
        @close="halfDaySheetOpen = false"
      />

      <!-- Sticky mobile booking bar (desktop uses the sticky side panel instead) -->
      <div class="lg:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur-md border-t border-gray-100 px-4 py-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))]">
        <div class="flex items-center gap-3">
          <div class="min-w-0 flex-1">
            <p class="text-[10px] font-bold text-[var(--color-text-muted)] uppercase tracking-wider leading-none mb-1">
              {{ selectedSchedule && !priceVariesByPoint ? $t('ราคาสุทธิ / ท่าน') : $t('เริ่มต้น / ท่าน') }}
            </p>
            <div class="flex items-baseline gap-1.5">
              <span class="text-xl font-black text-[var(--color-primary)] tracking-tight">{{ $t('฿{toLocaleString}', { toLocaleString: displayPrice.toLocaleString() }) }}</span>
              <span v-if="hasVisibleDiscount" class="text-gray-500 text-sm font-bold line-through decoration-2">
                {{ $t('฿{toLocaleString}', { toLocaleString: originalDisplayPrice.toLocaleString() }) }}
              </span>
            </div>
            <p v-if="installmentPlan" class="mt-0.5 text-[11px] font-black text-[var(--color-accent)] truncate">
              {{ $t('ผ่อน 0% {count} งวด · งวดละ ฿{toLocaleString}', { count: installmentPlan.count, toLocaleString: installmentPlan.perInstallment.toLocaleString() }) }}
            </p>
          </div>
          <button
            v-if="noRounds && trip.private_tour"
            type="button"
            @click="scrollToPageSection('private-tour')"
            class="shrink-0 inline-flex items-center gap-1.5 bg-[var(--color-accent)] text-white px-6 py-3.5 rounded-full font-extrabold text-base active:scale-95 transition-transform"
          >
            {{ $t('ทัวร์ส่วนตัว') }}
          </button>
          <p v-else-if="noRounds" class="max-w-[9.5rem] text-right text-[13px] font-bold leading-snug text-[var(--color-text-muted)]">
            {{ $t('ยังไม่มีรอบเดินทางที่เปิดจอง') }}
          </p>
          <button
            v-else-if="isHalfDay"
            type="button"
            @click="openHalfDaySheet"
            class="shrink-0 inline-flex items-center gap-1.5 bg-[var(--color-accent)] text-white px-6 py-3.5 rounded-full font-extrabold text-base active:scale-95 transition-transform"
          >
            {{ $t('เลือกตัวเลือก') }}
          </button>
          <router-link
            v-else-if="canBookNow"
            :to="{ path: `/booking/${selectedSchedule.id}`, query: bookingQuery }"
            class="shrink-0 inline-flex items-center gap-1.5 bg-[var(--color-accent)] text-white px-6 py-3.5 rounded-full font-extrabold text-base active:scale-95 transition-transform"
          >
            <span class="material-symbols-rounded text-[20px]">event_available</span>
            {{ $t('จองเลย') }}
          </router-link>
          <button
            v-else
            @click="scrollToBooking"
            class="shrink-0 inline-flex items-center gap-1.5 bg-[var(--color-accent)] text-white px-6 py-3.5 rounded-full font-extrabold text-base active:scale-95 transition-transform"
          >
            {{ selectedSchedule ? $t('เลือกให้ครบ') : $t('เลือกวันเดินทาง') }}
            <span class="material-symbols-rounded text-[20px]">arrow_upward</span>
          </button>
        </div>
      </div>
    </div>
    <div v-else class="text-center py-16 sm:py-32 bg-white m-6 sm:m-8 rounded-[2rem] border border-gray-100 max-w-3xl mx-auto">
      <div class="w-24 h-24 bg-[var(--color-sand)] rounded-full flex items-center justify-center mx-auto mb-6">
        <span class="material-symbols-rounded text-gray-300 text-5xl">explore_off</span>
      </div>
      <h3 class="text-[var(--color-text-dark)] text-2xl font-extrabold mb-3">{{ $t('ไม่พบข้อมูลทริป') }}</h3>
      <p class="text-[var(--color-text-muted)] text-base font-medium mb-6 sm:mb-8">{{ $t('ทริปที่คุณค้นหาอาจถูกลบหรือไม่มีอยู่ในระบบ') }}</p>
      <router-link to="/trips" class="inline-flex items-center gap-2 bg-[var(--color-accent)] text-white px-6 sm:px-8 py-3.5 rounded-full text-base font-extrabold hover:bg-[var(--color-accent-mid)] transition-all duration-300 hover:-translate-y-1">
        <span class="material-symbols-rounded text-[20px]">arrow_back</span>
        {{ $t('กลับไปหน้ากิจกรรมทั้งหมด') }}
      </router-link>
    </div>

    <!-- Must Know Modal Popup -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div
          v-if="showMustKnowModal && hasMustKnowContent"
          v-dialog="closeMustKnow"
          class="fixed inset-0 z-[100] flex items-end sm:items-center justify-center sm:p-6"
          role="dialog"
          aria-modal="true"
          aria-labelledby="must-know-title"
        >
          <!-- Backdrop -->
          <div class="absolute inset-0 bg-black/45" @click="closeMustKnow"></div>

          <!-- Modal Content -->
          <div class="bg-white rounded-t-[1.5rem] sm:rounded-[1.5rem] w-full max-w-lg max-h-[88vh] sm:max-h-[calc(100vh-3rem)] relative z-10 overflow-hidden flex flex-col border border-gray-100">
            <!-- Header -->
            <header class="shrink-0 px-5 pt-4 pb-4 sm:px-7 sm:pt-6 border-b border-gray-100">
              <div class="sm:hidden w-10 h-1 rounded-full bg-gray-200 mx-auto mb-4"></div>
              <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center shrink-0">
                  <span class="material-symbols-rounded text-amber-600 text-[20px]" style="font-variation-settings:'FILL' 1">info</span>
                </div>
                <div class="flex-1 min-w-0">
                  <h3 id="must-know-title" class="text-lg sm:text-xl font-extrabold text-[var(--color-text-dark)] leading-tight">{{ $t('ข้อควรรู้ก่อนจองทริปนี้') }}</h3>
                  <p class="mt-1 text-sm text-[var(--color-text-muted)] font-medium leading-relaxed">{{ $t('อ่านรายละเอียดสั้น ๆ ด้านล่างก่อนเลือกวันเดินทางครับ') }}</p>
                </div>
                <button @click="closeMustKnow" class="w-9 h-9 -mt-1 -mr-1 rounded-full hover:bg-gray-100 flex items-center justify-center transition-colors active:scale-95 shrink-0" :aria-label="$t('ปิดหน้าต่างข้อควรรู้')">
                  <span class="material-symbols-rounded text-gray-500 text-[21px]">close</span>
                </button>
              </div>
            </header>

            <!-- Body -->
            <div class="px-5 py-5 sm:px-7 sm:py-6 space-y-6 overflow-y-auto custom-scrollbar">
              <!-- Optional add-ons -->
              <section v-if="mustKnowItems.length" class="space-y-3">
                <div class="flex items-center justify-between gap-3">
                  <h4 class="text-[13px] font-bold text-[var(--color-text-muted)]">{{ $t('รายการเสริมที่เลือกเพิ่มได้') }}</h4>
                  <span class="text-xs font-bold text-gray-500 shrink-0">{{ $t('{length} รายการ', { length: mustKnowItems.length }) }}</span>
                </div>

                <ul class="rounded-2xl border border-gray-100 divide-y divide-gray-100 overflow-hidden">
                  <li v-for="(item, idx) in mustKnowItems" :key="idx" class="flex items-center gap-4 px-4 py-3.5">
                    <div class="min-w-0 flex-1">
                      <p class="font-bold text-gray-900 text-sm leading-snug break-words">{{ item.name }}</p>
                      <p class="mt-0.5 text-xs text-[var(--color-text-muted)] font-medium">{{ $t('คิดราคา{priceTypeLabel}', { priceTypeLabel: item.priceTypeLabel }) }}</p>
                    </div>
                    <p class="font-extrabold text-gray-900 text-sm shrink-0 tabular-nums">{{ item.priceLabel }}</p>
                  </li>
                </ul>
                <p class="text-xs text-[var(--color-text-muted)] font-medium leading-relaxed">
                  {{ $t('รายการเสริมเป็นตัวเลือก ไม่บังคับ เลือกได้อีกครั้งในขั้นตอนการจอง') }}
                </p>
              </section>

              <!-- กติการถรอที่จุดรับ — ขึ้นเฉพาะตอนกล่องนี้เปิดอยู่แล้ว ไม่ทำให้ทุกทริปเด้งกล่อง -->
              <section v-if="trip.pickup_wait?.text" class="space-y-2">
                <h4 class="text-[13px] font-bold text-[var(--color-text-muted)]">{{ $t('รถไม่รอคนมาสาย') }}</h4>
                <div class="rounded-2xl bg-amber-50 border border-amber-100 px-4 py-3.5 flex items-start gap-2.5">
                  <span class="material-symbols-rounded text-amber-600 text-[18px] shrink-0 mt-0.5">timer</span>
                  <p class="text-sm text-gray-800 leading-relaxed font-medium">{{ trip.pickup_wait.text }}</p>
                </div>
              </section>

              <!-- Notes / Remarks -->
              <section v-if="mustKnowRemarks" class="space-y-2">
                <h4 class="text-[13px] font-bold text-[var(--color-text-muted)]">{{ $t('หมายเหตุเพิ่มเติม') }}</h4>
                <div class="rounded-2xl bg-amber-50 border border-amber-100 px-4 py-3.5">
                  <p class="text-sm text-gray-800 leading-relaxed font-medium whitespace-pre-line break-words">{{ mustKnowRemarks }}</p>
                </div>
              </section>
            </div>

            <!-- Footer -->
            <footer class="shrink-0 px-5 py-4 sm:px-7 border-t border-gray-100 pb-[max(1rem,env(safe-area-inset-bottom))]">
              <button @click="closeMustKnow" class="w-full bg-[var(--color-accent)] text-white font-extrabold py-3.5 rounded-xl hover:bg-[var(--color-accent-mid)] active:scale-[0.99] transition-all text-sm sm:text-base">
                {{ $t('เข้าใจแล้ว ดูวันเดินทาง') }}
              </button>
            </footer>
          </div>
        </div>
      </Transition>
    </Teleport>

    <!-- Gallery Lightbox Modal -->
    <Teleport to="body">
      <Transition 
        enter-active-class="transition duration-400 ease-out"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-300 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div v-if="showGalleryModal" v-dialog="closeGallery" :aria-label="$t('รูปภาพ')" class="fixed inset-0 z-[200] flex items-center justify-center bg-black/95 backdrop-blur-2xl">
          <!-- Close Button -->
          <button @click="closeGallery" class="absolute top-6 right-6 z-[210] w-12 h-12 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-all active:scale-90 border border-white/10">
            <span class="material-symbols-rounded text-3xl">close</span>
          </button>

          <!-- Navigation Buttons -->
          <button v-if="galleryMedia.length > 1" @click="prevGalleryImage" class="absolute left-6 z-[210] w-16 h-16 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-all active:scale-90 hidden md:flex border border-white/10">
            <span class="material-symbols-rounded text-4xl">chevron_left</span>
          </button>
          <button v-if="galleryMedia.length > 1" @click="nextGalleryImage" class="absolute right-6 z-[210] w-16 h-16 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-all active:scale-90 hidden md:flex border border-white/10">
            <span class="material-symbols-rounded text-4xl">chevron_right</span>
          </button>

          <!-- Main Media Container — ปัดซ้าย/ขวาบนมือถือเพื่อเปลี่ยนสื่อ -->
          <div
            class="relative w-full h-full flex flex-col items-center justify-center p-4 md:p-12 lg:p-20 overflow-hidden"
            @touchstart.passive="onGalleryTouchStart"
            @touchend.passive="onGalleryTouchEnd"
          >
            <div class="relative max-w-6xl w-full h-full flex items-center justify-center">
              <Transition 
                mode="out-in"
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="opacity-0 scale-95"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition duration-250 ease-in"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-105"
              >
                <img
                  v-if="activeMedia?.type === 'image'"
                  :key="`img-${activeGalleryIndex}`"
                  :src="activeMedia.url"
                  :alt="$t('{title} ภาพที่ {v}', { title: trip.title, v: activeGalleryIndex + 1 })"
                  class="max-w-full max-h-full object-contain rounded-2xl"
                />
                <video
                  v-else-if="activeMedia"
                  :key="`vid-${activeGalleryIndex}`"
                  :src="activeMedia.url"
                  class="w-full h-full object-contain rounded-2xl bg-black"
                  controls
                  autoplay
                  playsinline
                ></video>
              </Transition>
            </div>

            <!-- Caption / Counter / Thumbnails Container -->
            <div class="mt-6 sm:mt-8 w-full max-w-4xl animate-fade-in-up">
              <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 px-4">
                <div class="text-white">
                  <p class="font-black text-2xl md:text-3xl mb-1 tracking-tight">{{ trip.title }}</p>
                  <p class="text-white/50 font-bold uppercase tracking-[0.2em] text-[10px] md:text-xs flex items-center gap-2">
                    <span class="material-symbols-rounded text-sm">{{ activeMedia?.type === 'video' ? 'movie' : 'photo_camera' }}</span>
                    {{ $t('{v}ที่ {v2} จาก {length}', { v: activeMedia?.type === 'video' ? $t('วิดีโอ') : $t('ภาพ'), v2: activeGalleryIndex + 1, length: galleryMedia.length }) }}
                  </p>
                </div>

                <!-- Thumbnails -->
                <div class="flex gap-3 overflow-x-auto pb-4 custom-scrollbar max-w-full md:max-w-md">
                  <button
                    v-for="(item, idx) in galleryMedia"
                    :key="item.url"
                    type="button"
                    @click="activeGalleryIndex = idx"
                    class="relative w-16 h-16 md:w-20 md:h-20 rounded-2xl overflow-hidden cursor-pointer border-2 transition-all duration-300 shrink-0"
                    :class="activeGalleryIndex === idx ? 'border-[var(--color-accent)] scale-110' : 'border-white/10 opacity-30 hover:opacity-100 hover:border-white/30'"
                  >
                    <img v-if="item.type === 'image'" :src="item.url" class="w-full h-full object-cover" />
                    <video v-else :src="item.url" muted playsinline preload="metadata" class="w-full h-full object-cover"></video>
                    <span v-if="item.type === 'video'" class="lb-thumb-play">
                      <span class="material-symbols-rounded">play_arrow</span>
                    </span>
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>

    <!-- Availability Modal -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-300 ease-out"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-200 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div v-if="showAvailabilityModal && trip" v-dialog="() => (showAvailabilityModal = false)" class="fixed inset-0 z-[100] flex items-center justify-center p-4">
          <!-- Backdrop -->
          <div class="fixed inset-0 bg-black/60 backdrop-blur-md transition-opacity" @click="showAvailabilityModal = false"></div>
          
          <!-- Modal Content -->
          <div class="bg-white rounded-[2.5rem] w-full max-w-2xl relative z-10 overflow-hidden animate-in fade-in zoom-in-95 duration-300 flex flex-col max-h-[85vh]">
            <!-- Header -->
            <div class="bg-[var(--color-primary)] p-6 md:p-8 text-white relative shrink-0">
              <button @click="showAvailabilityModal = false" class="absolute top-4 right-4 md:top-6 md:right-6 w-10 h-10 rounded-full bg-white/20 hover:bg-white/30 flex items-center justify-center transition-all active:scale-95 z-20">
                <span class="material-symbols-rounded">close</span>
              </button>
              <div class="flex items-center gap-4 mb-3">
                <div class="w-12 h-12 rounded-2xl bg-white/20 flex items-center justify-center border border-white/20">
                  <span class="material-symbols-rounded text-3xl">calendar_month</span>
                </div>
                <h3 class="text-2xl font-black tracking-tight">{{ $t('เช็ครอบการเดินทาง') }}</h3>
              </div>
              <p class="text-white/80 font-bold flex items-center gap-2 text-sm md:text-base">
                <span class="material-symbols-rounded text-sm">info</span>
                {{ trip.title }}
              </p>
            </div>

            <!-- Body -->
            <div class="p-4 md:p-8 overflow-y-auto custom-scrollbar bg-gray-50/50 flex-grow">
              <!-- Region Tabs for Trekking Trips -->
              <div v-if="picksRegion && regionOptions.length > 0" class="mb-6">
                <p class="text-[10px] font-black text-gray-500 uppercase tracking-widest mb-3 ml-1">{{ $t('เลือกภาค/ภูมิภาคที่ต้องการเดินทาง') }}</p>
                <div class="flex gap-2 overflow-x-auto no-scrollbar pb-1">
                  <button 
                    @click="selectedModalRegion = null"
                    class="px-5 py-2.5 rounded-full text-[13px] font-black whitespace-nowrap transition-all border"
                    :class="!selectedModalRegion ? 'bg-[var(--color-accent)] text-white border-[var(--color-accent)]' : 'bg-white text-gray-500 border-gray-100 hover:bg-gray-50'"
                  >
                    {{ $t('ทุกภาค') }}
                  </button>
                  <button 
                    v-for="reg in regionOptions" 
                    :key="reg.region"
                    @click="selectedModalRegion = reg.region"
                    class="px-5 py-2.5 rounded-full text-[13px] font-black whitespace-nowrap transition-all border flex items-center gap-2"
                    :class="selectedModalRegion === reg.region ? 'bg-[var(--color-accent)] text-white border-[var(--color-accent)]' : 'bg-white text-gray-500 border-gray-100 hover:bg-gray-50'"
                  >
                    {{ reg.region_label }}
                    <span class="text-[10px] opacity-60 bg-black/10 px-1.5 py-0.5 rounded-full">{{ reg.schedule_count }}</span>
                  </button>
                </div>
              </div>

              <div v-if="modalSchedules.length > 0" class="space-y-4">
                <div v-for="s in modalSchedules" :key="s.id" 
                  class="bg-white p-4 md:p-5 rounded-2xl border border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4 transition-all hover:border-[var(--color-accent)]/30"
                  :class="{'opacity-60': !isScheduleBookable(s)}">
                  <div class="flex items-center gap-4">
                    <div class="w-12 h-12 md:w-14 md:h-14 rounded-2xl bg-[var(--color-sand)] flex flex-col items-center justify-center shrink-0 border border-gray-100">
                      <span class="text-[9px] font-black uppercase text-[var(--color-text-muted)] leading-none mb-1">{{ departureDay(s).month }}</span>
                      <span class="text-xl font-black text-[var(--color-text-dark)] leading-none">{{ departureDay(s).day }}</span>
                    </div>
                    <div>
                      <p class="font-extrabold text-[var(--color-text-dark)] text-sm md:text-base">
                        {{ formatDate(s.departure_date) }} 
                        <span v-if="s.return_date && s.return_date !== s.departure_date" class="text-gray-500 font-bold mx-1">/</span>
                        <span v-if="s.return_date && s.return_date !== s.departure_date">{{ formatDate(s.return_date) }}</span>
                      </p>
                      <div class="flex items-center gap-3 mt-1">
                        <div class="flex items-center gap-1">
                          <span class="w-2 h-2 rounded-full" :class="scheduleAvailabilityDotClass(s)"></span>
                          <span class="text-xs md:text-sm font-bold" :class="scheduleAvailabilityTextClass(s)">
                            {{ scheduleAvailabilityLabel(s) }}
                          </span>
                        </div>
                        <span v-if="s.join_trip_enabled"
                          class="text-[10px] md:text-[11px] font-black px-2 py-0.5 rounded-full"
                          :class="joinTripFull(s) ? 'bg-red-50 text-red-600' : 'bg-accent-tint text-accent'">
                          {{ joinTripSeatLabel(s) }}
                        </span>
                        <span class="w-1 h-1 rounded-full bg-gray-300"></span>
                        <span class="text-xs md:text-sm font-black" :class="s.flash_sale?.active || s.campaign ? 'text-[#EA580C]' : 'text-[var(--color-text-dark)]'">{{ $t('฿{Number}', { Number: modalPrice(s).price.toLocaleString() }) }}</span>
                        <span v-if="modalPrice(s).original > modalPrice(s).price" class="text-[11px] font-bold text-gray-500 line-through">{{ $t('฿{Number}', { Number: modalPrice(s).original.toLocaleString() }) }}</span>
                        <span v-if="s.flash_sale?.active" class="inline-flex items-center gap-0.5 text-[9px] font-black bg-[#FFF7ED] text-[#EA580C] border border-[#FED7AA] px-1.5 py-0.5 rounded-md uppercase">
                          <span class="material-symbols-rounded" style="font-size:11px;">bolt</span> Flash
                        </span>
                      </div>

                      <p v-if="tripHasMixedTravel(trip) && scheduleTravelLabel(s)" class="mt-1.5 flex items-center gap-1 text-xs md:text-sm font-bold text-[var(--color-text-mid)]">
                        <span class="material-symbols-rounded text-[16px] text-gray-400">{{ scheduleTravelIcon(s) }}</span>{{ scheduleTravelLabel(s) }}
                      </p>

                      <!-- Region Badges -->
                      <div v-if="picksRegion && s.pickup_points?.length" class="flex flex-wrap gap-1 mt-2">
                        <span v-for="reg in [...new Set(s.pickup_points.map(p => p.region_label))]" :key="reg" class="text-[9px] font-black bg-gray-100 text-gray-500 px-2 py-0.5 rounded-md uppercase tracking-tighter">
                          {{ reg }}
                        </span>
                      </div>
                    </div>
                  </div>
                  
                  <router-link 
                    v-if="isScheduleBookable(s)"
                    :to="{ path: `/booking/${s.id}`, query: modalBookingQuery(s) }"
                    @click="showAvailabilityModal = false"
                    class="bg-[var(--color-accent)] hover:bg-[var(--color-accent-mid)] text-white px-6 py-2.5 rounded-xl text-sm font-black transition-all hover:-translate-y-0.5 text-center active:scale-95"
                  >
                    {{ $t('จองรอบนี้') }}
                  </router-link>
                  <div v-else class="px-6 py-2.5 rounded-xl text-sm font-black bg-gray-100 text-gray-500 border border-gray-200 text-center">
                    {{ $t('จองเต็มแล้ว') }}
                  </div>
                </div>
              </div>
              
              <div v-else class="text-center py-10 sm:py-16 bg-white rounded-3xl border border-dashed border-gray-200">
                <div class="w-20 h-20 bg-[var(--color-sand)] rounded-full flex items-center justify-center mx-auto mb-4">
                  <span class="material-symbols-rounded text-gray-300 text-5xl">event_busy</span>
                </div>
                <p class="text-[var(--color-text-muted)] font-extrabold text-lg">{{ $t('ยังไม่มีรอบการเดินทางที่เปิดจอง') }}</p>
                <p class="text-gray-500 text-sm font-medium mt-1">{{ $t('กรุณาติดตามอัปเดตรอบเดินทางใหม่เร็วๆ นี้') }}</p>
              </div>
            </div>
            
            <!-- Footer -->
            <div class="p-5 md:p-6 bg-white border-t border-gray-100 text-center shrink-0">
               <p class="text-[10px] md:text-xs font-bold text-[var(--color-text-muted)] leading-relaxed uppercase tracking-widest">
                  {{ $t('* หมายเหตุ: จำนวนที่นั่งอาจมีการเปลี่ยนแปลงแบบเรียลไทม์ตามการชำระเงินของลูกค้าท่านอื่น') }}
               </p>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>

    <!-- ── Seat Map Preview Modal ── -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-300 ease-out"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-200 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div
          v-if="showSeatMapModal"
          v-dialog="() => (showSeatMapModal = false)"
          class="fixed inset-0 z-[70] flex items-end sm:items-center justify-center p-0 sm:p-4"
        >
          <!-- Backdrop -->
          <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="showSeatMapModal = false"></div>

          <!-- Modal panel with slide-up animation -->
          <Transition
            appear
            enter-active-class="transition duration-400 ease-[cubic-bezier(0.16,1,0.3,1)]"
            enter-from-class="translate-y-full sm:translate-y-4 sm:opacity-0 sm:scale-95"
            enter-to-class="translate-y-0 sm:opacity-100 sm:scale-100"
            leave-active-class="transition duration-250 ease-in"
            leave-from-class="translate-y-0 sm:opacity-100"
            leave-to-class="translate-y-full sm:translate-y-4 sm:opacity-0"
          >
            <div
              v-if="showSeatMapModal"
              class="relative w-full sm:max-w-md bg-white rounded-t-[2.5rem] sm:rounded-[2rem] flex flex-col"
              style="max-height: min(90vh, 720px)"
            >
              <!-- Drag handle (mobile) -->
              <div class="flex justify-center pt-3 pb-1 sm:hidden shrink-0">
                <div class="w-10 h-1 rounded-full bg-gray-200"></div>
              </div>

              <!-- Header -->
              <div class="px-6 pt-4 pb-5 shrink-0">
                <div class="flex items-start justify-between gap-3">
                  <div class="min-w-0">
                    <div class="flex items-center gap-2 mb-1">
                      <span class="material-symbols-rounded text-[var(--color-accent)] text-[18px]" style="font-variation-settings:'FILL' 1">airline_seat_recline_normal</span>
                      <h3 class="font-black text-[var(--color-text-dark)] text-base">{{ $t('ผังที่นั่งรถ') }}</h3>
                    </div>
                    <p v-if="seatMapPreviewSchedule" class="text-xs font-bold text-[var(--color-text-muted)] flex items-center gap-1.5">
                      <span class="material-symbols-rounded text-[13px]">calendar_today</span>
                      {{ formatDate(seatMapPreviewSchedule.departure_date) }}
                      <template v-if="seatMapPreviewSchedule.return_date !== seatMapPreviewSchedule.departure_date">
                        <span class="text-gray-300">–</span>
                        {{ formatDate(seatMapPreviewSchedule.return_date) }}
                      </template>
                    </p>
                  </div>
                  <button
                    @click="showSeatMapModal = false"
                    class="shrink-0 w-8 h-8 rounded-xl flex items-center justify-center bg-gray-100 hover:bg-gray-200 text-gray-500 hover:text-gray-600 transition-colors"
                  >
                    <span class="material-symbols-rounded text-[18px]">close</span>
                  </button>
                </div>

                <!-- Available seats bar -->
                <div v-if="seatMapPreviewData && !seatMapPreviewLoading" class="mt-4 p-3.5 rounded-2xl bg-[var(--color-sand)] border border-gray-100">
                  <div class="flex items-center justify-between mb-2.5">
                    <span class="text-xs font-bold text-[var(--color-text-muted)]">{{ $t('ที่นั่งว่าง') }}</span>
                    <span class="text-sm font-black" :class="seatMapPreviewData.available_seats === 0 ? 'text-red-500' : seatMapPreviewData.available_seats <= 3 ? 'text-amber-500' : 'text-[var(--color-accent)]'">
                      {{ seatMapPreviewData.available_seats }}
                      <span class="text-xs font-bold text-[var(--color-text-muted)]"> {{ $t('/ {total_seats} ที่นั่ง', { total_seats: seatMapPreviewData.total_seats }) }}</span>
                    </span>
                  </div>
                  <div class="w-full h-2 bg-gray-200 rounded-full overflow-hidden">
                    <div
                      class="h-full rounded-full transition-all duration-700"
                      :class="seatMapPreviewData.available_seats === 0 ? 'bg-red-400' : seatMapPreviewData.available_seats <= 3 ? 'bg-amber-400' : 'bg-[var(--color-accent)]'"
                      :style="{ width: `${Math.round((seatMapPreviewData.booked_seats / seatMapPreviewData.total_seats) * 100)}%` }"
                    ></div>
                  </div>
                  <div class="flex justify-between mt-1.5">
                    <span class="text-[10px] font-bold text-gray-500">{{ $t('จองแล้ว {booked_seats} ที่', { booked_seats: seatMapPreviewData.booked_seats }) }}</span>
                    <span v-if="seatMapPreviewData.available_seats === 0" class="text-[10px] font-black text-red-500">{{ $t('เต็มแล้ว') }}</span>
                    <span v-else-if="seatMapPreviewData.available_seats <= 3" class="text-[10px] font-black text-amber-500">{{ $t('ใกล้เต็มแล้ว!') }}</span>
                  </div>
                </div>
              </div>

              <!-- Divider -->
              <div class="h-px bg-gray-100 shrink-0 mx-6"></div>

              <!-- Body -->
              <div class="overflow-y-auto px-6 py-5 custom-scrollbar flex-1">
                <!-- Loading -->
                <div v-if="seatMapPreviewLoading" class="py-10 sm:py-16 flex flex-col items-center gap-4">
                  <div class="w-10 h-10 border-4 border-gray-100 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
                  <p class="text-sm font-bold text-[var(--color-text-muted)]">{{ $t('กำลังโหลดผังที่นั่ง...') }}</p>
                </div>

                <!-- Seat map -->
                <SeatMap
                  v-else-if="seatMapPreviewData"
                  :seat-map="seatMapPreviewData"
                  :is-women-only="trip?.is_women_only"
                  :readonly="true"
                />

                <!-- Error / no seat map -->
                <div v-else class="py-10 sm:py-16 flex flex-col items-center gap-3 text-center">
                  <span class="material-symbols-rounded text-5xl text-gray-200" style="font-variation-settings:'FILL' 0,'wght' 200">airline_seat_recline_normal</span>
                  <p class="text-sm font-bold text-gray-500">{{ $t('ไม่มีข้อมูลผังที่นั่ง') }}</p>
                </div>
              </div>

              <!-- Footer CTA -->
              <div class="px-6 py-4 bg-white border-t border-gray-100 shrink-0">
                <router-link
                  v-if="seatMapPreviewSchedule && isScheduleBookable(seatMapPreviewSchedule)"
                  :to="{ path: `/booking/${seatMapPreviewSchedule.id}`, query: seatMapPreviewSchedule.join_trip_enabled && !hasAvailableSeats(seatMapPreviewSchedule) && !joinTripFull(seatMapPreviewSchedule) ? { join_trip: 1 } : {} }"
                  @click="showSeatMapModal = false"
                  class="flex items-center justify-center gap-2 w-full py-3.5 rounded-2xl bg-[var(--color-accent)] hover:bg-[var(--color-accent-mid)] text-white font-black text-sm transition-all active:scale-95"
                >
                  <span class="material-symbols-rounded text-[18px]">shopping_bag</span>
                  {{ $t('จองรอบนี้') }}
                </router-link>
                <div v-else-if="seatMapPreviewSchedule" class="text-center py-2">
                  <span class="text-sm font-black text-gray-500">{{ $t('รอบนี้เต็มแล้ว') }}</span>
                </div>
                <p class="text-[10px] font-bold text-gray-500 text-center mt-2">{{ $t('ผังแสดงสถานะแบบเรียลไทม์ · การเลือกที่นั่งจะทำได้ตอนจอง') }}</p>
              </div>
            </div>
          </Transition>
        </div>
      </Transition>
    </Teleport>

    <!-- Review Image Lightbox Modal -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-300 ease-out"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-200 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div v-if="showReviewImageModal" v-dialog="closeReviewImage" class="fixed inset-0 z-[200] flex items-center justify-center bg-black/95 backdrop-blur-2xl" @click.self="closeReviewImage">
          <!-- Close Button -->
          <button @click="closeReviewImage" class="absolute top-6 right-6 z-[210] w-12 h-12 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-all active:scale-90 border border-white/10">
            <span class="material-symbols-rounded text-3xl">close</span>
          </button>

          <!-- Navigation Buttons -->
          <button v-if="reviewImageModalImages.length > 1" @click="prevReviewImage" class="absolute left-4 md:left-6 z-[210] w-12 h-12 md:w-16 md:h-16 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-all active:scale-90 border border-white/10">
            <span class="material-symbols-rounded text-3xl md:text-4xl">chevron_left</span>
          </button>
          <button v-if="reviewImageModalImages.length > 1" @click="nextReviewImage" class="absolute right-4 md:right-6 z-[210] w-12 h-12 md:w-16 md:h-16 rounded-full bg-white/10 hover:bg-white/20 flex items-center justify-center text-white transition-all active:scale-90 border border-white/10">
            <span class="material-symbols-rounded text-3xl md:text-4xl">chevron_right</span>
          </button>

          <!-- Main Image Container -->
          <div class="relative w-full h-full flex flex-col items-center justify-center p-4 md:p-16 lg:p-20 overflow-hidden">
            <div class="relative max-w-5xl w-full flex items-center justify-center" style="max-height: calc(100vh - 160px)">
              <Transition
                mode="out-in"
                enter-active-class="transition duration-300 ease-out"
                enter-from-class="opacity-0 scale-95"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition duration-200 ease-in"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-105"
              >
                <img
                  :key="reviewImageModalIndex"
                  :src="reviewImageModalImages[reviewImageModalIndex]"
                  class="max-w-full max-h-full object-contain rounded-2xl"
                  style="max-height: calc(100vh - 160px)"
                />
              </Transition>
            </div>

            <!-- Counter and Thumbnails -->
            <div class="mt-6 w-full max-w-4xl shrink-0">
              <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 px-4">
                <p class="text-white/50 font-bold uppercase tracking-[0.2em] text-[10px] md:text-xs flex items-center gap-2">
                  <span class="material-symbols-rounded text-sm">photo_camera</span>
                  {{ $t('ภาพที่ {v} จาก {length}', { v: reviewImageModalIndex + 1, length: reviewImageModalImages.length }) }}
                </p>

                <!-- Thumbnails (only if multiple images) -->
                <div v-if="reviewImageModalImages.length > 1" class="flex gap-2 overflow-x-auto pb-2 custom-scrollbar">
                  <div
                    v-for="(img, idx) in reviewImageModalImages"
                    :key="idx"
                    @click="reviewImageModalIndex = idx"
                    class="w-14 h-14 md:w-16 md:h-16 rounded-xl overflow-hidden cursor-pointer border-2 transition-all duration-300 shrink-0"
                    :class="reviewImageModalIndex === idx ? 'border-[var(--color-accent)] scale-110 opacity-100' : 'border-white/10 opacity-40 hover:opacity-80 hover:border-white/30'"
                  >
                    <img :src="img" class="w-full h-full object-cover" />
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>

    <ReviewMediaLightbox v-model="reviewLightbox" />
  </div>
</template>

<script setup>
import { rememberTrip } from '../lib/recentlyViewed';
import { $t, absoluteUrl } from '@/i18n';
import { DATE_LOCALE, LOCALE } from '@/i18n';
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue';
import { useRoute } from 'vue-router';
import api from '../lib/axios';
import { useHead } from '@unhead/vue';
import { viewTrip } from '../lib/analytics';
import { trackTripEngagement } from '../lib/partnerEngagement';
import SeatMap from '../components/SeatMap.vue';
import ScheduleCalendar from '../components/ScheduleCalendar.vue';
import TripPostsFeed from '../components/TripPostsFeed.vue';
import PackageCard from '../components/PackageCard.vue';
import WeatherBadge from '../components/WeatherBadge.vue';
import PickupVehicleGuide from '../components/PickupVehicleGuide.vue';
import WaitlistJoinCard from '../components/WaitlistJoinCard.vue';
import TripReadinessCard from '../components/TripReadinessCard.vue';
import GroupPlanCreateCard from '../components/GroupPlanCreateCard.vue';
import { optionOverview } from '../lib/tripOptions';
import PrivateTourCard from '../components/PrivateTourCard.vue';
import HalfDayOptionsSheet from '../components/HalfDayOptionsSheet.vue';
import ReviewMediaLightbox from '../components/ReviewMediaLightbox.vue';
import ReviewAiSummary from '../components/ReviewAiSummary.vue';
import { reviewMedia } from '../lib/reviewMedia';
import { useReviewTranslation } from '../composables/useReviewTranslation';
import { useWishlistStore } from '../stores/wishlist';
import {
  hasAvailableSeats,
  isScheduleBookable,
  hasScheduleDeparted,
  joinTripFull,
  joinTripSeats,
  joinTripSeatLabel,
  scheduleAvailabilityTextClass,
  scheduleAvailabilityDotClass,
  scheduleAvailabilityLabel,
  formatDate,
  bookableSeats,
  scheduleFromPrice,
} from '../lib/scheduleHelpers';
import { thaiLong, thaiShort } from '../lib/thaiDate';
import { hasFlightPlan } from '../lib/flightPlan';
import FlightPlanDetails from '../components/travel/FlightPlanDetails.vue';
import TripLodgingStays from '../components/TripLodgingStays.vue';
import TripItemList from '../components/TripItemList.vue';
import TripMealTable from '../components/TripMealTable.vue';
import TripRefundTiers from '../components/TripRefundTiers.vue';
import { tripDurationLabel, tripHoursLabel, guideLanguageLabels } from '../lib/tripDuration';
import {
  scheduleTravelIcon, scheduleTravelLabel, tripHasMixedTravel, tripNeedsNoFlight, tripTravelIcon, tripTravelLabel,
} from '../lib/tripTravel';
import { picksRegionFirst } from '../lib/pickupZone';
import { loadErrorKind } from '../lib/apiError';
import LoadErrorState from '../components/LoadErrorState.vue';
import { tripHeroSrcset } from '../lib/tripImage';

const route = useRoute();
// ปุ่ม Translate ใต้รีวิว (หน้าอังกฤษเท่านั้น)
const reviewTranslation = useReviewTranslation();
const trip = ref(null);
const relatedTrips = ref([]);

// วิธีจ่ายตอนนี้ — มาจากเซิร์ฟเวอร์ (trip.payment_gateway) เหมือนหน้าชำระเงิน ไม่เดาจาก env
// ฝั่งเว็บ; ไม่มีค่า (API เก่า/แคช) = Beam เพราะเป็นทางที่ลูกค้าจ่ายจริงตอนนี้
const payByBeam = computed(() => (trip.value?.payment_gateway?.provider ?? 'beam') === 'beam');
const payMethodsLine = computed(() => {
  if (!payByBeam.value) return $t('โอนผ่าน PromptPay แล้วอัปโหลดสลิป');
  const methods = trip.value?.payment_gateway?.methods;
  // CHECKOUT = หน้าชำระเงินของ Beam (บัตร/Apple Pay/ผ่อนบัตร) — ปิดไว้ก็ไม่พูดถึงบัตร
  return !Array.isArray(methods) || methods.includes('CHECKOUT')
    ? $t('จ่ายด้วย QR PromptPay แอปธนาคาร หรือบัตรเครดิต')
    : $t('จ่ายด้วย QR PromptPay หรือแอปธนาคาร');
});
const nearbyStays = ref([]);

/** ลิงก์ที่พัก — ถ้าเลือกรอบไว้แล้ว เติมวันให้เป็นคืนก่อนวันเดินทาง */
function stayLink(stay) {
  const departure = selectedSchedule.value?.departure_date?.slice(0, 10);
  if (!departure) return `/stays/${stay.slug}`;
  const d = new Date(departure + 'T00:00:00Z');
  d.setUTCDate(d.getUTCDate() - 1);
  return { path: `/stays/${stay.slug}`, query: { check_in: d.toISOString().slice(0, 10), check_out: departure } };
}

// เบอร์ฉุกเฉินของประเทศปลายทาง — backend ส่งมาเป็น object {ป้าย: เบอร์}
const emergencyNumbers = computed(() => {
  const numbers = trip.value?.emergency_numbers;
  if (!numbers || typeof numbers !== 'object') return [];
  return Object.entries(numbers).map(([label, number]) => `${label} ${number}`);
});

// "ไม่มีพาสปอร์ตไปได้ไหม" เป็นคำถามแรกของทริปลาว/กัมพูชาทางบก
const travelDocument = computed(() => {
  const mode = trip.value?.travel_document_mode;
  if (mode === 'passport_or_border_pass') {
    return {
      title: $t('ใช้พาสปอร์ต หรือ Border Pass ก็ได้'),
      detail: $t('ไม่มีพาสปอร์ตก็ไปได้ เลือก "ให้ทีมงานทำ Border Pass" ตอนจอง ทีมงานยื่นทำให้จากเลขบัตรประชาชน'),
    };
  }
  if (mode === 'on_site') {
    return {
      title: $t('นำเอกสารเดินทางฉบับจริงมาในวันเดินทาง'),
      detail: $t('ไม่ต้องกรอกเลขพาสปอร์ตตอนจอง ทีมงานตรวจฉบับจริงหน้างาน'),
    };
  }
  return {
    title: $t('พาสปอร์ตต้องเหลืออายุอย่างน้อย 6 เดือนนับจากวันเดินทาง'),
    detail: $t('กรอกเลขพาสปอร์ตตอนจอง หรือกรอกเพิ่มทีหลังจากลิงก์ที่เราส่งให้ทางอีเมลได้'),
  };
});

// เอกสารและข้อควรรู้ของทริปต่างประเทศ
const travelEssentials = computed(() => {
  const visa = trip.value?.visa;
  const items = [];
  if (visa) {
    const stay = visa.days ? ` ${$t('· พำนักได้ {days} วัน', { days: visa.days })}` : '';
    items.push({ title: `${visa.label}${stay}`, detail: visa.note, icon: 'approval' });
  }
  items.push({ ...travelDocument.value, icon: 'menu_book' });
  items.push({
    title: $t('ประกันการเดินทางต่างประเทศ'),
    detail: $t('ดูหัวข้อ "สิ่งที่รวมและไม่รวม" ว่ารอบนี้รวมประกันให้แล้วหรือยัง ถ้ายังไม่รวม แนะนำให้ทำก่อนเดินทาง'),
    icon: 'health_and_safety',
  });
  if (emergencyNumbers.value.length) {
    items.push({
      title: $t('เบอร์ฉุกเฉินที่ปลายทาง'),
      detail: $t('191 และ 1669 ใช้ที่นั่นไม่ได้ — {map}', { map: emergencyNumbers.value.join(' · ') }),
      icon: 'emergency',
    });
  }
  return items;
});

// วันที่ทีมงานทบทวนข้อมูลวีซ่าครั้งล่าสุด — กฎวีซ่าเปลี่ยนเร็ว ต้องบอกว่าข้อมูลเก่าแค่ไหน
const visaCheckedAtLabel = computed(() => {
  const checkedAt = trip.value?.visa?.checked_at;
  return checkedAt ? thaiShort(checkedAt) : '';
});

/** ชื่อแท็บ — ต้องตรงกับที่เซิร์ฟเวอร์ใส่มาใน HTML (App\Support\SeoMeta) ทุกประเภททริป */
const pageTitle = computed(() => {
  if (!trip.value) return $t('รายละเอียดทริป');
  const { title, type } = trip.value;
  if (type === 'trekking') return $t('{title} - ทริปเดินป่า', { title });
  if (type === 'snorkeling') return $t('{title} - ทริปดำน้ำตื้น', { title });
  if (type === 'van') return $t('{title} - ทริปเช่ารถตู้นำเที่ยว', { title });
  return $t('{title} - ทริปท่องเที่ยว', { title });
});

// ราคาเริ่มต้นของทั้งทริป = จุดรับ/รอบที่ถูกที่สุดที่เปิดขายอยู่ — ไม่มีรอบเปิดค่อยใช้ราคาตั้งของทริป
const tripFromPrice = computed(() => Number(trip.value?.min_price ?? trip.value?.price_per_person ?? 0));
const tripFromOriginalPrice = computed(() => Number(trip.value?.min_original_price ?? 0) || tripFromPrice.value);

useHead({
  title: pageTitle,
  link: [
    { rel: 'canonical', href: computed(() => absoluteUrl(`/trips/${route.params.slug}`)) }
  ],
  meta: [
    // SEO Meta
    { name: 'description', content: computed(() => {
      if (!trip.value) return '';
      const desc = trip.value.description || '';
      const location = trip.value.location ? $t(' สถานที่: {location}', { location: trip.value.location }) : '';
      const price = tripFromPrice.value ? $t(' ราคาเริ่มต้น ฿{Number}', { Number: tripFromPrice.value.toLocaleString() }) : '';
      const truncated = desc.length > 120 ? desc.substring(0, 120) + '...' : desc;
      return $t('{title} - ลุยเลเขา{location}{price} {truncated}', { title: trip.value.title, location, price, truncated });
    })},
    { name: 'robots', content: 'index, follow, max-image-preview:large' },

    // Open Graph
    { property: 'og:type', content: 'product' },
    { property: 'og:site_name', content: $t('ลุยเลเขา Luilaykhao') },
    { property: 'og:locale', content: { en: 'en_US', zh: 'zh_CN' }[LOCALE] || 'th_TH' },
    { property: 'og:url', content: computed(() => absoluteUrl(`/trips/${route.params.slug}`)) },
    { property: 'og:title', content: computed(() => trip.value ? $t('{title} | ลุยเลเขา', { title: trip.value.title }) : '') },
    { property: 'og:description', content: computed(() => trip.value ? (trip.value.description || '').substring(0, 200) : '') },
    { property: 'og:image', content: computed(() => trip.value?.cover_image ? (trip.value.cover_image.startsWith('http') ? trip.value.cover_image : `${window.location.origin}${trip.value.cover_image}`) : `${window.location.origin}/images/logo.png?v=2`) },
    { property: 'og:image:alt', content: computed(() => trip.value ? $t('{title} - ลุยเลเขา', { title: trip.value.title }) : '') },
    { property: 'og:image:width', content: '1200' },
    { property: 'og:image:height', content: '630' },
    { property: 'product:price:amount', content: computed(() => tripFromPrice.value ? String(tripFromPrice.value) : '') },
    { property: 'product:price:currency', content: 'THB' },

    // Twitter Card
    { name: 'twitter:card', content: 'summary_large_image' },
    { name: 'twitter:title', content: computed(() => trip.value ? $t('{title} | ลุยเลเขา', { title: trip.value.title }) : '') },
    { name: 'twitter:description', content: computed(() => trip.value ? (trip.value.description || '').substring(0, 200) : '') },
    { name: 'twitter:image', content: computed(() => trip.value?.cover_image ? (trip.value.cover_image.startsWith('http') ? trip.value.cover_image : `${window.location.origin}${trip.value.cover_image}`) : `${window.location.origin}/images/logo.png?v=2`) },
    { name: 'twitter:image:alt', content: computed(() => trip.value ? trip.value.title : $t('ลุยเลเขา')) }
  ],
  // JSON-LD (TouristTrip + FAQPage) มาจากเซิร์ฟเวอร์ที่เดียว — App\Support\SeoMeta::tripJsonLd/faqJsonLd
  // เดิมหน้านี้ใส่ซ้ำอีกชุดหลัง Vue ขึ้น (ค่าไม่ตรงกัน: ราคา/รีวิว/ภาษา) Google เห็นข้อมูลทริปสองชุดขัดกันเอง
});

const schedules = ref([]);
const selectedSchedule = ref(null);
// ที่พักของรอบที่เลือก (มีวันที่จริง) ก่อน ยังไม่เลือกรอบ = ของทริป
const lodging = computed(() => selectedSchedule.value?.lodging ?? trip.value?.lodging ?? null);
// ตัวเลือกที่เลือกได้ตอนจอง — ราคาของรอบที่เลือก หรือราคาต่ำสุดถ้ายังไม่เลือกรอบ
const tripOptionGroups = computed(() => optionOverview(schedules.value, selectedSchedule.value));
function tripOptionPrice(choice) {
  if (!choice.price && !choice.from) return $t('ไม่บวกเพิ่ม');
  const amount = choice.price.toLocaleString();
  return choice.from ? $t('เริ่มต้น +฿{amount} / คน', { amount }) : $t('+฿{amount} / คน', { amount });
}
const openDays = ref(['0-0']); // Default open first item of first sector
const openFaq = ref(null);
const activeSector = ref(0);
let sectorObserver = null;

const toggleDay = (key) => {
  if (openDays.value.includes(key)) {
    openDays.value = openDays.value.filter(k => k !== key);
  } else {
    openDays.value.push(key);
  }
};

/** วันที่ 0 = คืนก่อนวันเดินทาง (ทริปที่รถออกตั้งแต่คืนก่อน) — ตรงกับ TripItinerary::EVE_DAY */
const isEveDay = (item) => String(item?.day ?? '').trim() === '0';

/** จุดแวะของวัน (เวลา · สถานที่ · รายละเอียด · รูป) — ทริปเก่าไม่มี stops เลย */
const dayStops = (item) =>
  (Array.isArray(item?.stops) ? item.stops : [])
    .map((stop) => ({
      time: String(stop?.time || '').trim().slice(0, 5),
      title: String(stop?.title || '').trim(),
      detail: String(stop?.detail || '').trim(),
      images: (Array.isArray(stop?.images) ? stop.images : []).map((url) => String(url || '').trim()).filter(Boolean),
    }))
    .filter((stop) => stop.title || stop.detail || stop.images.length);

/** บรรทัดสรุปใต้หัวการ์ดตอนพับ — ย่อหน้าของวัน หรือรายชื่อจุดแวะถ้าไม่มี */
const daySummary = (item) => {
  const description = String(item?.description || '').trim();
  if (description) return description;
  return dayStops(item)
    .map((stop) => [stop.time, stop.title].filter(Boolean).join(' '))
    .join(' · ');
};

const allDayKeys = computed(() =>
  itinerarySectors.value.flatMap((sector, sIdx) => (sector.items || []).map((_, idx) => `${sIdx}-${idx}`)),
);
const allDaysOpen = computed(() => allDayKeys.value.length > 0 && allDayKeys.value.every(k => openDays.value.includes(k)));
const toggleAllDays = () => {
  openDays.value = allDaysOpen.value ? [] : [...allDayKeys.value];
};

const scrollToSector = (idx) => {
  activeSector.value = idx;
  const el = document.getElementById(`sector-${idx}`);
  if (el) {
    el.scrollIntoView({ behavior: 'smooth' });
  }
};

const setupSectorObserver = () => {
  if (sectorObserver) sectorObserver.disconnect();
  
  sectorObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        const id = entry.target.id;
        const idx = parseInt(id.split('-')[1]);
        activeSector.value = idx;
      }
    });
  }, { threshold: 0.2, rootMargin: '-190px 0px -50% 0px' }); // ใต้ navbar + page-nav + แถบเลือกช่วง

  itinerarySectors.value.forEach((_, idx) => {
    const el = document.getElementById(`sector-${idx}`);
    if (el) sectorObserver.observe(el);
  });
};
const selectedPickup = ref(null);
const selectedRegion = ref(null);
const isJoinTrip = ref(false);
const loading = ref(true);
/** 'not_found' | 'forbidden' | 'network' — ตั้งเมื่อโหลดตัวทริปไม่ได้เท่านั้น */
const loadError = ref(null);
const schedulesLoading = ref(false);
/** โหลดรายการรอบสำเร็จแล้ว — ก่อนหน้านั้นห้ามสรุปว่า "ไม่มีรอบ" */
const schedulesReady = ref(false);
/** บอกลูกค้าเมื่อรอบที่เลือกไว้ (หรือรอบจากลิงก์) ไม่มีขายแล้ว */
const roundNotice = ref('');
const reviews = ref([]);
const reviewsLoading = ref(false);
const reviewsPage = ref(1);
const reviewsHasMore = ref(false);
const reviewsLoadingMore = ref(false);
const REVIEWS_PER_PAGE = 6;
const visibleReviewsCount = ref(REVIEWS_PER_PAGE);
/** 0 = ทุกดาว */
const reviewRating = ref(0);
const reviewSort = ref('newest');
const reviewsTotal = ref(0);
const reviewDistribution = ref({});
// สรุปรีวิวด้วย AI ("ลูกค้าชม / ติ") จาก /reviews/stats — null = ยังไม่มี/แอดมินซ่อน
const reviewSummary = ref(null);
const albumPhotos = ref([]);
const albumTotal = ref(0);
const albumPage = ref(1);
const albumHasMore = ref(false);
const albumLoadingMore = ref(false);
const ALBUM_PER_PAGE = 24;
const ALBUM_INITIAL_VISIBLE = 12;
const visibleAlbumCount = ref(ALBUM_INITIAL_VISIBLE);
const monthPhotos = ref([]);
const MONTH_PHOTOS_LIMIT = 12;
const showReviewImageModal = ref(false);
const reviewImageModalImages = ref([]);
const reviewImageModalIndex = ref(0);
const showMustKnowModal = ref(false);
let mustKnowTimer = null;

function openMustKnow() {
  showMustKnowModal.value = true;
  document.body.style.overflow = 'hidden';
}

function closeMustKnow() {
  showMustKnowModal.value = false;
  document.body.style.overflow = '';
}

const showGalleryModal = ref(false);
const activeGalleryIndex = ref(0);
const showAvailabilityModal = ref(false);
const showSeatMapModal = ref(false);
const seatMapPreviewSchedule = ref(null);
const seatMapPreviewData = ref(null);
const seatMapPreviewLoading = ref(false);

const isTrekking = computed(() => trip.value?.type === 'trekking');
// ขั้น "เลือกภูมิภาคที่ขึ้นรถ" ก่อนเลือกรอบ — ทริปรับที่โรงแรมข้ามไป (ไม่มีภูมิภาคให้เลือก
// หน้าจะค้างที่ "จุดรับผู้โดยสารจะแจ้งให้ทราบอีกครั้ง") แล้วไปปักหมุดที่พักในหน้าจองแทน
const picksRegion = computed(() => picksRegionFirst(trip.value, schedules.value));
// ภาษาที่ไกด์พูดได้ (แอดมินติ๊กไว้) — ว่าง = ไม่แสดงแถวนี้
const guideLanguages = computed(() => guideLanguageLabels(trip.value));
const selectedModalRegion = ref(null);

const modalSchedules = computed(() => {
  if (!picksRegion.value || !selectedModalRegion.value) return schedules.value;
  return schedules.value.filter(s => (s.pickup_points || []).some(pt => pt.region === selectedModalRegion.value));
});
const modalPrice = (s) => scheduleFromPrice(s, selectedModalRegion.value);
const modalBookingQuery = (s) => {
  if (s.join_trip_enabled && !hasAvailableSeats(s) && !joinTripFull(s)) return { join_trip: 1 };
  return picksRegion.value && selectedModalRegion.value ? { region: selectedModalRegion.value } : {};
};

/** วันเดินทางเป็นข้อความ YYYY-MM-DD ของไทย — อ่านเป็นเวลาเครื่อง ไม่งั้นโซนตะวันตกเห็นเป็นวันก่อนหน้า */
function departureDay(s) {
  const date = new Date(`${String(s.departure_date).slice(0, 10)}T00:00:00`);
  return { day: date.getDate(), month: date.toLocaleDateString(DATE_LOCALE, { month: 'short' }) };
}

const mustKnowItems = computed(() => {
  const items = trip.value?.must_know?.items || [];
  return items
    .map((item) => {
      const name = String(item?.name || '').trim();
      const price = Number(item?.price || 0);
      const priceType = item?.price_type === 'per_person' ? 'per_person' : 'per_booking';

      return {
        name,
        price,
        priceType,
        priceTypeLabel: priceType === 'per_person' ? $t('ต่อคน') : $t('ครั้งเดียว'),
        priceLabel: $t('฿{toLocaleString}', { toLocaleString: price.toLocaleString(DATE_LOCALE) }),
      };
    })
    .filter((item) => item.name);
});

const mustKnowRemarks = computed(() => String(trip.value?.must_know?.remarks || '').trim());
const hasMustKnowContent = computed(() => mustKnowItems.value.length > 0 || Boolean(mustKnowRemarks.value));

const itinerarySectors = computed(() => {
  const raw = trip.value?.itinerary || [];
  if (raw.length === 0) return [];
  
  // Check if it's the new format (array of objects with sector field)
  if (raw[0].hasOwnProperty('sector')) {
    return raw;
  }
  
  // Transform old format to new format (flat array of items)
  return [{
    sector: $t('กำหนดการเดินทาง'),
    items: raw
  }];
});

/**
 * ใช้จำนวนวันของทริปก่อน ให้ตรงกับแถบข้อมูลบนภาพปก — แอดมินแบ่งวันเดียวเป็นหลายรายการได้
 * จำนวนรายการจึงไม่ใช่จำนวนวัน ถ้าทริปไม่ได้กรอกวันไว้ค่อยนับจากเลขวันที่ไม่ซ้ำกันในกำหนดการ
 */
const totalTripDays = computed(() => {
  if (trip.value?.duration_days) return trip.value.duration_days;
  const days = new Set();
  itinerarySectors.value.forEach(s => (s.items || []).forEach((item, idx) => days.add(item.day ?? idx + 1)));
  return days.size;
});

const regionOrder = ['bangkok', 'central', 'north', 'northeast', 'east', 'west', 'south'];
const regionOrderMap = new Map(regionOrder.map((name, index) => [name, index]));

const compareRegions = (a, b) => {
  const aOrder = regionOrderMap.has(a.region) ? regionOrderMap.get(a.region) : Number.MAX_SAFE_INTEGER;
  const bOrder = regionOrderMap.has(b.region) ? regionOrderMap.get(b.region) : Number.MAX_SAFE_INTEGER;
  if (aOrder !== bOrder) return aOrder - bOrder;
  return (a.region_label || '').localeCompare(b.region_label || '', 'th');
};

const regionOptions = computed(() => {
  if (!picksRegion.value) return [];
  const map = new Map();
  // เต็มทุกรอบก็ยังต้องเลือกจุดขึ้นรถได้ ไม่งั้นไปไม่ถึงปุ่มเข้าคิวรอ
  const open = schedules.value.filter(hasAvailableSeats);
  (open.length ? open : schedules.value).forEach(s => {
    const countedRegions = new Set();
    (s.pickup_points || []).forEach(pt => {
      const region = pt.region || 'other';
      const regionLabel = pt.region_label || $t('อื่นๆ');
      const price = Number(pt.price || 0);
      // ราคาก่อนลดของจุดเดียวกัน — ใช้ขีดฆ่าเมื่อมีแคมเปญวันพิเศษ
      const originalPrice = Number(pt.original_price ?? pt.price ?? 0);

      if (!map.has(region)) {
        map.set(region, {
          region,
          region_label: regionLabel,
          min_price: price,
          min_original_price: originalPrice,
          schedule_count: 0,
        });
      } else {
        const existing = map.get(region);
        if (price < existing.min_price) {
          existing.min_price = price;
          existing.min_original_price = originalPrice;
        }
      }

      if (!countedRegions.has(region)) {
        if (hasAvailableSeats(s)) map.get(region).schedule_count++;
        countedRegions.add(region);
      }
    });
  });
  return [...map.values()].sort(compareRegions);
});

const schedulesForRegion = computed(() => {
  if (!selectedRegion.value) return [];
  return schedules.value.filter(s =>
    (s.pickup_points || []).some(pt => pt.region === selectedRegion.value)
  );
});

const typeMap = {
  trekking:   { label: $t('เดินป่า'),    class: 'bg-[var(--color-accent)]' },
  diving:     { label: $t('ดำน้ำ'),      class: 'bg-[#1A5F8A]' },
  snorkeling: { label: $t('ดำน้ำตื้น'), class: 'bg-[#3B9DD4]' },
  van:        { label: $t('รถตู้'),      class: 'bg-[#C8963E]' },
};
const diffMap = { easy: $t('ระดับเริ่มต้น'), medium: $t('ระดับปานกลาง'), hard: $t('ระดับท้าทาย') };

const typeLabel = ref('');
const typeBadgeClass = ref('');
const diffLabel = ref('');

/**
 * ตัวเทียบความสูงสะสม — เดิมเทียบกับความสูงยอดอินทนนท์ แต่นั่นวัดจากระดับน้ำทะเล
 * (ขับรถขึ้นได้ถึงยอด) คนละอย่างกับ "ไต่ขึ้นรวม" จึงเปลี่ยนมาเทียบกับบันไดตึกแทน
 */
const METERS_PER_FLOOR = 3;
const BAIYOKE_2_M = 304;

/**
 * ข้อมูลเส้นทางแบบตัวเลข — แสดงเฉพาะฟิลด์ที่กรอกไว้จริง
 * ทริปที่ยังไม่ได้กรอก distance/elevation จะไม่ขึ้นช่องว่างเปล่า
 */
const routeFacts = computed(() => {
  const t = trip.value || {};
  const facts = [];

  const distance = Number(t.distance_km) || 0;
  if (distance > 0) {
    facts.push({
      icon: 'footprint',
      label: $t('ระยะทางเดิน'),
      value: distance.toLocaleString(undefined, { maximumFractionDigits: 1 }),
      unit: $t('กม.'),
    });
  }

  const elevation = Number(t.elevation_gain_m) || 0;
  if (elevation > 0) {
    facts.push({
      icon: 'landscape',
      label: $t('ความสูงสะสม'),
      value: elevation.toLocaleString(),
      unit: $t('ม.'),
    });
  }

  if (tripHoursLabel(t)) {
    facts.push({ icon: 'schedule', label: $t('ระยะเวลา'), value: tripHoursLabel(t), unit: '' });
  } else if (t.duration_days) {
    facts.push({
      icon: 'schedule',
      label: $t('ระยะเวลา'),
      value: t.duration_days,
      unit: $t('วัน'),
      note: distance > 0 && Number(t.duration_days) > 1 ? $t('เฉลี่ย {v} กม./วัน', { v: (distance / t.duration_days).toFixed(1) }) : '',
    });
  }

  if (diffLabel.value) {
    facts.push({ icon: 'terrain', label: $t('ระดับความยาก'), value: diffLabel.value, unit: '' });
  }

  // ต้องมีตัวเลขเส้นทางจริงอย่างน้อยหนึ่งอย่าง ไม่งั้นบล็อกนี้ก็ไม่ต่างจากข้อมูลทั่วไป
  return distance > 0 || elevation > 0 ? facts : [];
});

/** ความสูงสะสมคิดเป็นบันไดกี่ชั้น / ขึ้นใบหยก 2 กี่รอบ (รอบแสดงเมื่อถึง 1 รอบขึ้นไป) */
const climbComparison = computed(() => {
  const elevation = Number(trip.value?.elevation_gain_m) || 0;
  if (elevation <= 0) return null;
  const laps = elevation / BAIYOKE_2_M;
  return {
    floors: Math.round(elevation / METERS_PER_FLOOR),
    baiyokeLaps: laps >= 1 ? (laps >= 10 ? Math.round(laps) : Math.round(laps * 10) / 10) : null,
  };
});

const descriptionExpanded = ref(false);
/** คำอธิบายยาวราว 6 บรรทัดขึ้นไป — ตัดไว้แล้วให้กด "อ่านต่อ" */
const descriptionLong = computed(() => {
  const text = trip.value?.description || '';
  return text.length > 360 || text.split('\n').length > 6;
});

// ─── Hero ──────────────────────────────────────────────────
const wishlistStore = useWishlistStore();
const coverFailed = ref(false);
// รูปปกย่อหลายขนาด (hero_images) — มือถือได้รูป 828px แทนรูปเต็มหลาย MB
const heroSrcset = computed(() => tripHeroSrcset(trip.value));
const shareCopied = ref(false);
let shareCopiedTimer = null;

const typeIconMap = {
  trekking: 'forest',
  diving: 'scuba_diving',
  snorkeling: 'pool',
  van: 'airport_shuttle',
};
const typeIcon = computed(() => typeIconMap[trip.value?.type] || 'landscape');

// A rating of 0.0 with no reviews reads as "bad", not "new" — so hide it.
const hasRating = computed(() => Number(trip.value?.review_count || 0) > 0);

// ─── Editorial section imagery (drawn from the trip gallery) ──
const galleryList = computed(() =>
  Array.isArray(trip.value?.gallery) ? trip.value.gallery.filter(Boolean) : []
);

// ─── แกลเลอรี: รูป + วิดีโอในชุดเดียว ─────────────────────
// วิดีโอวางไว้หลังภาพเปิด เพื่อให้เห็นตั้งแต่ช่องแรก ๆ โดยไม่แย่งภาพหลัก
const galleryMedia = computed(() => {
  const images = galleryList.value.map((url) => ({ type: 'image', url: absoluteMediaUrl(url) }));
  const videos = (Array.isArray(trip.value?.videos) ? trip.value.videos : [])
    .filter(Boolean)
    .map((url) => ({ type: 'video', url: absoluteMediaUrl(url) }));

  const ordered = images.length ? [images[0], ...videos, ...images.slice(1)] : videos;

  return ordered.filter((item) => item.url);
});
const galleryPhotoCount = computed(() => galleryMedia.value.filter((m) => m.type === 'image').length);
const galleryVideoCount = computed(() => galleryMedia.value.filter((m) => m.type === 'video').length);
// โชว์ได้สูงสุด 5 ช่อง — เลย์เอาต์ปรับตามจำนวนจริงเพื่อไม่ให้เหลือช่องว่าง
const galleryTiles = computed(() => galleryMedia.value.slice(0, 5));
const hiddenMediaCount = computed(() => Math.max(0, galleryMedia.value.length - galleryTiles.value.length));
const activeMedia = computed(() => galleryMedia.value[activeGalleryIndex.value] || null);

function absoluteMediaUrl(value) {
  const raw = String(value || '');
  if (!raw) return '';
  if (raw.startsWith('http://') || raw.startsWith('https://')) return raw;
  return raw.startsWith('/') ? `${window.location.origin}${raw}` : `${window.location.origin}/${raw}`;
}

// เล่นตัวอย่างวิดีโอแบบเงียบตอนชี้เมาส์ — ช่วยให้รู้ว่าคลิปมีอะไรก่อนกดเปิด
function previewVideo(event, play) {
  const video = event.currentTarget?.querySelector('video');
  if (!video) return;
  if (play) {
    video.play().catch(() => {});
  } else {
    video.pause();
    video.currentTime = 0;
  }
}

const videoDurations = ref({});
function rememberDuration(url, event) {
  const seconds = Number(event.target?.duration);
  if (!Number.isFinite(seconds) || seconds <= 0) return;
  const mins = Math.floor(seconds / 60);
  const secs = Math.round(seconds % 60);
  videoDurations.value = {
    ...videoDurations.value,
    [url]: `${mins}:${String(secs).padStart(2, '0')}`,
  };
}

// ปัดเปลี่ยนสื่อบนมือถือ — เกณฑ์ 50px กันการปัดพลาดตอนเลื่อนหน้าจอ
let galleryTouchX = null;
function onGalleryTouchStart(e) {
  galleryTouchX = e.changedTouches?.[0]?.clientX ?? null;
}
function onGalleryTouchEnd(e) {
  if (galleryTouchX === null) return;
  const delta = (e.changedTouches?.[0]?.clientX ?? galleryTouchX) - galleryTouchX;
  galleryTouchX = null;
  if (Math.abs(delta) < 50) return;
  delta < 0 ? nextGalleryImage() : prevGalleryImage();
}
// Pick a gallery photo for a section; clamp so small galleries still resolve.
function sectionImage(idx) {
  const g = galleryList.value;
  return g.length ? g[Math.min(idx, g.length - 1)] : null;
}
// A broken section image would leave an ugly empty band, so hide the figure.
const spreadImageFailed = ref(false);
const spreadImage = computed(() => (spreadImageFailed.value ? null : sectionImage(4)));

/** รอบที่ลูกค้าทั่วไปยังจองที่นั่งบนรถได้ เรียงวันออกเดินทาง — departure_date เป็น YYYY-MM-DD เทียบเป็นข้อความได้เลย */
const roundsWithSeats = computed(() => schedules.value
  .filter(s => !s.is_charter && hasAvailableSeats(s) && !hasScheduleDeparted(s))
  .sort((a, b) => String(a.departure_date).localeCompare(String(b.departure_date))));
const nextSchedule = computed(() => roundsWithSeats.value[0] || null);

async function shareTrip() {
  const url = window.location.href;
  if (navigator.share) {
    try {
      await navigator.share({ title: trip.value?.title, url });
      return;
    } catch {
      return; // user dismissed the share sheet
    }
  }
  try {
    await navigator.clipboard.writeText(url);
    shareCopied.value = true;
    clearTimeout(shareCopiedTimer);
    shareCopiedTimer = setTimeout(() => { shareCopied.value = false; }, 2000);
  } catch {}
}

const flightRound = computed(() => {
  const chosen = selectedSchedule.value;
  if (chosen) return hasFlightPlan(chosen.flight_plan) ? chosen : null;
  return schedules.value.find((s) => hasFlightPlan(s.flight_plan)) || null;
});

// ─── In-page section nav (editorial jump bar + scroll-spy) ──
const activePageSection = ref('overview');
let pageNavObserver = null;

// Only surface links whose section actually renders.
const pageSections = computed(() => {
  // Order must follow DOM order so the scroll-spy highlight reads intuitively.
  const out = [{ id: 'overview', label: $t('ภาพรวม') }];
  if (itinerarySectors.value.length > 0) out.push({ id: 'itinerary', label: $t('กำหนดการ') });
  if (trip.value?.preparations?.length) out.push({ id: 'prepare', label: $t('เตรียมตัว') });
  if (highlights.value.length) out.push({ id: 'highlights', label: $t('จุดเด่น') });
  if (flightRound.value) out.push({ id: 'flights', label: $t('เที่ยวบิน') });
  if (lodging.value) out.push({ id: 'lodging', label: $t('ที่พักรายคืน') });
  if (trip.value?.meals) out.push({ id: 'meals', label: $t('อาหาร') });
  if (tripOptionGroups.value.length) out.push({ id: 'options', label: $t('ตัวเลือก') });
  if (trip.value?.inclusions?.length || trip.value?.exclusions?.length) out.push({ id: 'included', label: $t('ราคารวม') });
  if (trip.value?.is_international) out.push({ id: 'documents', label: $t('เอกสาร') });
  if (trip.value?.cancellation_policy) out.push({ id: 'cancellation', label: $t('การยกเลิก') });
  if (trip.value?.faqs?.length) out.push({ id: 'faq', label: $t('คำถามที่พบบ่อย') });
  out.push({ id: 'reviews', label: $t('รีวิว') });
  return out;
});

// เส้นใต้แท็บที่เลื่อนตามแท็บที่กำลังอ่าน + เลื่อนแถบแท็บให้แท็บนั้นอยู่ในจอเสมอ (มือถือแท็บล้นจอ)
const pageNavEl = ref(null);
const pageNavInk = ref({ opacity: 0 });
const PAGE_NAV_INK_INSET = 17.6; // = padding ซ้าย/ขวาของ .page-nav__link (1.1rem)

function updatePageNavInk() {
  const nav = pageNavEl.value;
  const btn = nav?.querySelector(`[data-section="${activePageSection.value}"]`);
  if (!btn) {
    pageNavInk.value = { opacity: 0 };
    return;
  }
  pageNavInk.value = {
    width: `${Math.max(0, btn.offsetWidth - PAGE_NAV_INK_INSET * 2)}px`,
    transform: `translateX(${btn.offsetLeft + PAGE_NAV_INK_INSET}px)`,
    opacity: 1,
  };
  if (nav.scrollWidth > nav.clientWidth) {
    nav.scrollTo({ left: btn.offsetLeft - (nav.clientWidth - btn.offsetWidth) / 2, behavior: 'smooth' });
  }
}
// ไม่ watch pageSections ตรงนี้ — มันอ่าน highlights ที่ประกาศทีหลัง (TDZ) ดู watch ใต้ highlights
watch(activePageSection, () => nextTick(updatePageNavInk));

// อ่านไปถึงไหนแล้ว — 0 ถึง 1 ของความสูงทั้งหน้า
const readProgress = ref(0);
let readProgressFrame = 0;
function onReadProgressScroll() {
  if (readProgressFrame) return;
  readProgressFrame = requestAnimationFrame(() => {
    readProgressFrame = 0;
    const max = document.documentElement.scrollHeight - window.innerHeight;
    readProgress.value = max > 0 ? Math.min(1, Math.max(0, window.scrollY / max)) : 0;
  });
}

function scrollToPageSection(id) {
  const el = document.getElementById(id);
  if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function setupPageNavObserver() {
  if (pageNavObserver) pageNavObserver.disconnect();
  // Trigger when a section crosses the band just below the sticky nav.
  pageNavObserver = new IntersectionObserver(
    (entries) => {
      for (const e of entries) {
        if (e.isIntersecting) activePageSection.value = e.target.id;
      }
    },
    { rootMargin: '-140px 0px -70% 0px', threshold: 0 }
  );
  pageSections.value.forEach(s => {
    const el = document.getElementById(s.id);
    if (el) pageNavObserver.observe(el);
  });
}

/**
 * จุดเด่นของทริป — เอาเฉพาะที่แอดมินกรอกไว้จริงเท่านั้น
 *
 * เดิมตรงนี้มี fallback ที่แต่งขึ้นเองตามประเภททริป (ประกัน 1 ล้าน, ถ่ายภาพ
 * ใต้น้ำฟรี, อุปกรณ์ผ่านการฆ่าเชื้อ ฯลฯ) ซึ่งขึ้นให้ทุกทริปที่ยังไม่ได้กรอก
 * ข้อมูล เท่ากับหน้าเว็บสัญญาบริการแทนบริษัทโดยที่ไม่มีใครพิมพ์ไว้ ถ้าไม่มี
 * ข้อมูลจริงให้ซ่อน section ไปเลย ดีกว่าเขียนสิ่งที่อาจไม่ได้ให้จริง
 */
const highlights = computed(() => (trip.value?.highlights || [])
  .map((hi) => ({ title: hi.title, detail: hi.desc, icon: hi.icon || 'star' })));

// เลือกรอบแล้วบางหัวข้อโผล่/หายไป (เที่ยวบิน ที่พัก ตัวเลือก) — จัดแถบแท็บใหม่ให้ตรงกับที่เห็น
watch(() => pageSections.value.map(s => s.id).join(), () => nextTick(() => {
  if (!pageNavObserver) return; // ยังไม่ได้ตั้งครั้งแรก (หลังโหลดหน้า)
  setupPageNavObserver();
  updatePageNavInk();
}));

/* Inclusions/Exclusions are now directly from trip data */

/** ขั้นแรกของนโยบายยกเลิกที่ใช้กับทริปนี้จริง — โชว์ใต้ปุ่มจองเฉพาะเมื่อเป็นขั้นคืนเต็ม */
const freeChangeTier = computed(() => {
  const tier = trip.value?.cancellation_policy?.tiers?.[0];
  return tier && Number(tier.percent) === 100 ? tier : null;
});

const beforeBookingLinks = computed(() => [
  { id: 'included', label: $t('สิ่งที่รวมและไม่รวม'), icon: 'receipt_long' },
  { id: 'cancellation', label: $t('นโยบายการยกเลิกและคืนเงิน'), icon: 'policy' },
].filter(link => pageSections.value.some(section => section.id === link.id)));

const urgentSchedule = computed(() => roundsWithSeats.value
  .find(s => !s.join_trip_enabled && bookableSeats(s) <= 5) || null);

async function openSeatMapPreview(schedule) {
  seatMapPreviewSchedule.value = schedule;
  seatMapPreviewData.value = null;
  showSeatMapModal.value = true;
  seatMapPreviewLoading.value = true;
  try {
    const res = await api.get(`/schedules/${schedule.id}/seats`);
    seatMapPreviewData.value = res.data.data;
  } catch {
    // silent fail
  } finally {
    seatMapPreviewLoading.value = false;
  }
}

function canBookSelectedSchedule() {
  if (!selectedSchedule.value) return false;
  if (selectedSchedule.value.is_charter || hasScheduleDeparted(selectedSchedule.value)) return false;
  return hasAvailableSeats(selectedSchedule.value)
    || (isJoinTrip.value
      && Boolean(selectedSchedule.value.join_trip_enabled)
      && !joinTripFull(selectedSchedule.value));
}

// Whether the current selection is ready to book — mirrors the desktop
// book-now button condition, reused by the sticky mobile bar.
const canBookNow = computed(() => {
  if (!selectedSchedule.value) return false;
  const stepDone = !picksRegion.value
    || (picksRegion.value && selectedPickup.value)
    || (isJoinTrip.value && selectedSchedule.value?.join_trip_enabled);
  return Boolean(stepDone) && canBookSelectedSchedule();
});

const bookingQuery = computed(() => ({
  ...(selectedRegion.value && !isJoinTrip.value ? { region: selectedRegion.value } : {}),
  ...(isJoinTrip.value ? { join_trip: 1 } : {}),
}));

// ── ทัวร์ครึ่งวัน: หน้าตัวเลือกแบบ Klook ──
const isHalfDay = computed(() => Boolean(trip.value?.is_half_day ?? tripHoursLabel(trip.value)));
const halfDaySheetOpen = ref(false);
const halfDayOpenRounds = computed(() => schedules.value
  .filter((s) => !s.is_charter && !s.is_private && hasAvailableSeats(s) && !hasScheduleDeparted(s)));
// ช่วงเวลารอบที่ขายอยู่ (ไม่ซ้ำ) — โชว์บนการ์ดก่อนเปิดหน้าตัวเลือก
const halfDayTimes = computed(() => [...new Set(halfDayOpenRounds.value
  .map((s) => s.time_label || String(s.departs_at || '').slice(11, 16))
  .filter(Boolean))].sort().slice(0, 4));
// ไม่มีอะไรให้จองเลย — ซ่อนปุ่มและขั้นตอนการจอง เหลือข้อความเดียว
const noRounds = computed(() => {
  if (!schedulesReady.value) return false;
  if (isHalfDay.value) return !halfDayOpenRounds.value.length && !(trip.value?.packages || []).length;
  return !schedules.value.some(s => !s.is_charter && !hasScheduleDeparted(s));
});
function openHalfDaySheet() {
  halfDaySheetOpen.value = true;
}

const scrollToBooking = () => {
  const el = document.getElementById('booking-section');
  if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const displayPrice = computed(() => {
  if (isJoinTrip.value && selectedSchedule.value?.join_trip_enabled) {
    return Number(selectedSchedule.value.join_trip_price || selectedSchedule.value.price || trip.value?.price_per_person || 0);
  }
  if (selectedPickup.value) return Number(selectedPickup.value.price);
  
  // หากมีการเลือกภูมิภาคแต่ยังไม่เลือกวันเดินทาง ให้แสดงราคาของภูมิภาคนั้น (สำหรับทริปเดินป่า)
  if (selectedRegion.value && regionOptions.value.length) {
    const region = regionOptions.value.find(r => r.region === selectedRegion.value);
    if (region) return region.min_price;
  }
  
  return selectedSchedule.value ? scheduleFromPrice(selectedSchedule.value).price : tripFromPrice.value;
});

/** รอบที่เลือกมีหลายราคาตามจุดรับ และยังไม่ได้เลือกจุด — ตัวเลขที่โชว์จึงเป็นราคาเริ่มต้น ไม่ใช่ราคาสุทธิ */
const priceVariesByPoint = computed(() => {
  if (!selectedSchedule.value || selectedPickup.value || isJoinTrip.value) return false;
  const prices = (selectedSchedule.value.pickup_points || []).map(pt => Number(pt.price)).filter(price => price > 0);
  return new Set(prices).size > 1;
});

/**
 * ราคาก่อนลดของตัวเลขที่กำลังโชว์อยู่ — ไล่กิ่งเดียวกับ displayPrice เป๊ะ ๆ
 * เพื่อไม่ให้ราคาขีดฆ่าเป็นของอีกกรณีหนึ่ง (เช่นโชว์ราคารอบขีดฆ่าทั้งที่ลูกค้า
 * เลือกจุดขึ้นรถไปแล้ว) ครอบทั้ง flash sale รายรอบและแคมเปญวันพิเศษ
 */
const originalDisplayPrice = computed(() => {
  if (isJoinTrip.value && selectedSchedule.value?.join_trip_enabled) {
    return Number(
      selectedSchedule.value.join_trip_original_price
        ?? selectedSchedule.value.original_price
        ?? displayPrice.value
    );
  }
  if (selectedPickup.value) {
    return Number(selectedPickup.value.original_price ?? selectedPickup.value.price);
  }

  if (selectedRegion.value && regionOptions.value.length) {
    const region = regionOptions.value.find(r => r.region === selectedRegion.value);
    if (region) return Number(region.min_original_price ?? region.min_price);
  }

  return selectedSchedule.value ? scheduleFromPrice(selectedSchedule.value).original : tripFromOriginalPrice.value;
});

/** ราคาที่โชว์อยู่ถูกลดจริงไหม — เงื่อนไขเดียวของทุกจุดที่ขีดฆ่าราคา */
const hasVisibleDiscount = computed(() => originalDisplayPrice.value > displayPrice.value);

/**
 * แคมเปญวันพิเศษที่ลดราคาทริปนี้อยู่ — เอาจากรอบที่เลือก ไม่งั้นรอบไหนก็ได้
 * ที่ร่วมแคมเปญ (ทุกรอบใช้แคมเปญเดียวกัน)
 */
const campaignInfo = computed(() => {
  if (selectedSchedule.value?.campaign) return selectedSchedule.value.campaign;
  return schedules.value.find(s => s.campaign)?.campaign || null;
});

/**
 * จุดรับที่เลือกแพงกว่าจุดที่ถูกที่สุดของรอบไหม
 *
 * `price` ของจุดรับคือ "ราคาต่อคนเมื่อขึ้นจุดนี้" (ทับราคารอบ) ไม่ใช่ส่วนต่าง
 * จึงเทียบกับจุดอื่นในรอบเดียวกัน ไม่ใช่ราคาตั้งของรอบที่ไม่มีใครจ่ายจริง
 */
const pickupHasSurcharge = computed(() => {
  if (!selectedPickup.value) return false;

  return Number(selectedPickup.value.price || 0) > scheduleFromPrice(selectedSchedule.value).price;
});

// ─── ผ่อนชำระ ──────────────────────────────────────────────
// จำนวนงวดคิดจากวันเดินทางที่เซิร์ฟเวอร์ (PaymentQuote) และส่งมากับรอบแล้ว —
// หน้านี้แค่หยิบมาโชว์ ไม่คำนวณเอง ไม่งั้นป้ายหน้าทริปกับหน้าชำระเงินจะไม่ตรงกัน
function feasibleInstallmentCount(s) {
  if (!s?.installment_enabled) return 0;
  const count = Number(s.installment_count) || 0;
  return count >= 2 ? count : 0;
}

// จำนวนงวดสูงสุดที่รอบนี้ (หรือรอบที่ยังเลือกได้) ผ่อนได้จริง — งวดยิ่งมาก ยอดต่องวดยิ่งต่ำ
const installmentPlan = computed(() => {
  if (isJoinTrip.value) return null; // จอยทริปผ่อนไม่ได้
  const price = displayPrice.value;
  if (!price) return null;

  const pool = selectedSchedule.value
    ? [selectedSchedule.value]
    : (picksRegion.value && selectedRegion.value ? schedulesForRegion.value : schedules.value);

  const count = pool.reduce((best, s) => Math.max(best, feasibleInstallmentCount(s)), 0);
  if (!count) return null;

  return { count, perInstallment: Math.ceil(price / count) };
});

// ─── Flash Sale ────────────────────────────────────────────
// Ticks every second so countdowns stay live without per-component timers.
const nowTick = ref(Date.now());
let flashTimer = null;
// ออกจากหน้าไปแล้ว — คำขอที่ค้างอยู่กลับมาทีหลังต้องไม่ตั้ง timer/listener ใหม่
let tripPageGone = false;

// The active flash sale to headline: the selected round if it's on sale, else
// the soonest-ending active flash sale across this trip's rounds.
const flashSchedule = computed(() => {
  if (selectedSchedule.value?.flash_sale?.active) return selectedSchedule.value;
  return schedules.value
    .filter(s => s.flash_sale?.active)
    .sort((a, b) => new Date(a.flash_sale.ends_at || '9999') - new Date(b.flash_sale.ends_at || '9999'))[0] || null;
});

// เดินนาฬิกาเฉพาะตอนที่มีตัวนับถอยหลังบนหน้า — ไม่งั้นทั้งหน้าวาดใหม่ทุกวินาทีโดยเปล่าประโยชน์
const countdownEndsAt = computed(() => flashSchedule.value?.flash_sale?.ends_at || campaignInfo.value?.ends_at || null);
watch(countdownEndsAt, (endsAt) => {
  clearInterval(flashTimer);
  flashTimer = null;
  if (!endsAt || tripPageGone) return;
  nowTick.value = Date.now();
  flashTimer = setInterval(() => { nowTick.value = Date.now(); }, 1000);
});

const flashCountdown = (endsAt) => {
  if (!endsAt) return '';
  const diff = new Date(endsAt).getTime() - nowTick.value;
  if (diff <= 0) return '00:00:00';
  const pad = (n) => String(n).padStart(2, '0');
  const totalHours = Math.floor(diff / 3600000);
  return `${pad(totalHours)}:${pad(Math.floor((diff % 3600000) / 60000))}:${pad(Math.floor((diff % 60000) / 1000))}`;
};

function selectRegion(region) {
  roundNotice.value = '';
  selectedRegion.value = region;
  selectedSchedule.value = null;
  selectedPickup.value = null;
}

function selectSchedule(s) {
  if (!s) {
    selectedSchedule.value = null;
    selectedPickup.value = null;
    isJoinTrip.value = false;
    return;
  }
  roundNotice.value = '';
  selectedSchedule.value = s;
  // โควตาจอยเต็มแล้วก็บังคับเปิดไม่ได้ ต้องปล่อยให้เห็นว่ารอบนี้เต็มจริง
  if (!s.join_trip_enabled || joinTripFull(s)) {
    isJoinTrip.value = false;
  } else if (!hasAvailableSeats(s)) {
    isJoinTrip.value = true;
  }
  if (selectedRegion.value) {
    selectedPickup.value = (s.pickup_points || []).find(
      pt => pt.region === selectedRegion.value
    ) || null;
  } else {
    selectedPickup.value = null;
  }
}

// รอบถูกเลือกได้หลายทาง (กด / auto-select) จึงเฝ้าที่ค่าวันเดินทางแทนการเรียกใน selectSchedule
watch(() => selectedSchedule.value?.departure_date, fetchMonthPhotos);

function openGallery(index) {
  activeGalleryIndex.value = index;
  showGalleryModal.value = true;
  document.body.style.overflow = 'hidden';
}

function closeGallery() {
  showGalleryModal.value = false;
  document.body.style.overflow = '';
}

function nextGalleryImage() {
  const total = galleryMedia.value.length;
  if (!total) return;
  activeGalleryIndex.value = (activeGalleryIndex.value + 1) % total;
}

function prevGalleryImage() {
  const total = galleryMedia.value.length;
  if (!total) return;
  activeGalleryIndex.value = (activeGalleryIndex.value - 1 + total) % total;
}

const handleKeyDown = (e) => {
  if (showMustKnowModal.value && e.key === 'Escape') {
    closeMustKnow();
    return;
  }
  if (!showGalleryModal.value) return;
  if (e.key === 'Escape') closeGallery();
  if (e.key === 'ArrowRight') nextGalleryImage();
  if (e.key === 'ArrowLeft') prevGalleryImage();
};

// Lightweight polling so "ที่นั่งสุดท้าย" reflects bookings made by others while
// the page is open. Pauses when the tab is hidden; keeps the selected round fresh.
let schedulePoll = null;
const SCHEDULE_POLL_MS = 25000;

/** ข้อมูลรอบมาใหม่ — ให้รอบ/จุดรับที่เลือกไว้ตรงกับของล่าสุด หรือบอกลูกค้าถ้ารอบนั้นไม่มีขายแล้ว */
function syncSelectedRound() {
  const match = schedules.value.find(s => s.id === selectedSchedule.value.id);
  if (!match) {
    selectSchedule(null);
    roundNotice.value = $t('รอบนี้ปิดรับจองแล้ว กรุณาเลือกรอบอื่น');
    return;
  }
  selectedSchedule.value = match;
  if (isJoinTrip.value && (!match.join_trip_enabled || joinTripFull(match))) isJoinTrip.value = false;
  if (selectedPickup.value) {
    const points = match.pickup_points || [];
    selectedPickup.value = points.find(pt => pt.id === selectedPickup.value.id)
      || points.find(pt => pt.region === selectedRegion.value)
      || null;
  }
}

async function refreshSchedules() {
  if (typeof document !== 'undefined' && document.hidden) return;
  try {
    const sRes = await api.get(`/trips/${route.params.slug}/schedules`);
    if (tripPageGone) return;
    schedules.value = sRes.data.data;
    schedulesReady.value = true;
    if (selectedSchedule.value) syncSelectedRound();
  } catch (e) {
    // transient — keep current data
  }
}

let stopPartnerEngagement = () => {};
let bookingScrollTimer = null;
let observerTimer = null;

onMounted(async () => {
  try {
    const res = await api.get(`/trips/${route.params.slug}`);
    if (tripPageGone) return;
    trip.value = res.data.data;
    viewTrip(trip.value);
    // แถว "ทริปที่คุณดูล่าสุด" บนหน้าแรก — เก็บในเครื่องนี้เท่านั้น
    rememberTrip(trip.value);
    // มาจากลิงก์พาร์ทเนอร์ = นับว่าดูหน้าทริปจริงไหม (คลิกคุณภาพ) — ไม่มีลิงก์ก็ไม่ส่งอะไร
    stopPartnerEngagement = trackTripEngagement(String(route.params.slug));
    typeLabel.value = typeMap[trip.value.type]?.label || $t(trip.value.type || '');

    // Related trips — non-blocking, never breaks the page if it fails
    api.get(`/trips/${route.params.slug}/related`)
      .then((r) => { relatedTrips.value = r.data.data || []; })
      .catch(() => {});
    api.get(`/trips/${route.params.slug}/stays`)
      .then((r) => { nearbyStays.value = r.data.data || []; })
      .catch(() => {});

    typeBadgeClass.value = typeMap[trip.value.type]?.class || 'bg-[#6B8F7A] text-white';
    diffLabel.value = diffMap[trip.value.difficulty] || trip.value.difficulty;

    schedulesLoading.value = true;
    // รอบที่ฝังมากับ /trips/{slug} คือชุดเดียวกับ /schedules แล้ว (เซิร์ฟเวอร์ที่ส่ง key
    // vehicle มาด้วย) ใช้ได้เลยไม่ต้องรออีกรอบ — ไม่ครบเมื่อไหร่ค่อยถาม /schedules
    const embedded = Array.isArray(trip.value.schedules) ? trip.value.schedules : null;
    const embeddedComplete = embedded
      && embedded.every((s) => s && Object.prototype.hasOwnProperty.call(s, 'vehicle'));
    if (embeddedComplete) {
      schedules.value = [...embedded];
    } else {
      const sRes = await api.get(`/trips/${route.params.slug}/schedules`);
      schedules.value = sRes.data.data;
    }
    if (tripPageGone) return;
    schedulesReady.value = true;
    schedulePoll = setInterval(refreshSchedules, SCHEDULE_POLL_MS);

    // Auto-select schedule and region from query params
    if (route.query.schedule) {
      const scheduleId = Number(route.query.schedule);
      const found = schedules.value.find(s => s.id === scheduleId);
      // ภูมิภาคต้องมาก่อนเลือกรอบ — selectSchedule หาจุดรับจากภูมิภาคที่เลือกไว้
      // (ทริปรับที่โรงแรมไม่มีขั้นภูมิภาค)
      if (route.query.region && picksRegion.value) {
        selectedRegion.value = route.query.region;
      }
      if (found) {
        selectSchedule(found);
      } else {
        roundNotice.value = $t('รอบนี้ปิดรับจองแล้ว กรุณาเลือกรอบอื่น');
      }
      bookingScrollTimer = setTimeout(scrollToBooking, 800);
    } else if (route.query.region && picksRegion.value) {
      // If only region is provided
      selectedRegion.value = route.query.region;
    }

    // Show must know modal if exists
    if (hasMustKnowContent.value) {
      mustKnowTimer = setTimeout(() => {
        openMustKnow();
      }, 500);
    }

    await Promise.all([fetchReviews(), fetchAlbumPhotos(), fetchReviewDistribution()]);
    if (tripPageGone) return;
    window.addEventListener('keydown', handleKeyDown);
    
    // Setup observers for itinerary sectors + the in-page nav scroll-spy
    observerTimer = setTimeout(() => {
      setupSectorObserver();
      setupPageNavObserver();
      updatePageNavInk();
    }, 1000);
    window.addEventListener('scroll', onReadProgressScroll, { passive: true });
    window.addEventListener('resize', updatePageNavInk, { passive: true });
  } catch (e) {
    console.error(e);
    if (!trip.value) loadError.value = loadErrorKind(e);
  } finally {
    loading.value = false;
    schedulesLoading.value = false;
  }
});

onUnmounted(() => {
  tripPageGone = true;
  stopPartnerEngagement();
  window.removeEventListener('keydown', handleKeyDown);
  window.removeEventListener('scroll', onReadProgressScroll);
  window.removeEventListener('resize', updatePageNavInk);
  if (readProgressFrame) cancelAnimationFrame(readProgressFrame);
  if (sectorObserver) sectorObserver.disconnect();
  if (pageNavObserver) pageNavObserver.disconnect();
  if (schedulePoll) clearInterval(schedulePoll);
  if (flashTimer) clearInterval(flashTimer);
  clearTimeout(shareCopiedTimer);
  clearTimeout(mustKnowTimer);
  clearTimeout(bookingScrollTimer);
  clearTimeout(observerTimer);
  document.body.style.overflow = '';
});

const displayedReviews = computed(() => reviews.value.slice(0, visibleReviewsCount.value));

const displayedAlbumPhotos = computed(() => albumPhotos.value.slice(0, visibleAlbumCount.value));
const albumCanShowMore = computed(
  () => displayedAlbumPhotos.value.length < albumPhotos.value.length || albumHasMore.value,
);

function openAlbumImage(index) {
  openReviewImage(albumPhotos.value.map((p) => p.url), index);
}

// ชื่อเดือนมาจาก label ที่ backend ส่งมา ("กรกฎาคม 2568") จะได้ไม่ต้องมีตารางเดือนไทยซ้ำอีกชุด
const selectedScheduleMonthName = computed(
  () => monthPhotos.value[0]?.travel_month_label?.split(' ')[0] || '',
);

function openMonthImage(index) {
  openReviewImage(monthPhotos.value.map((p) => p.url), index);
}

async function fetchMonthPhotos() {
  const departure = selectedSchedule.value?.departure_date;
  if (!trip.value?.id || !departure) {
    monthPhotos.value = [];
    return;
  }
  const month = Number(String(departure).slice(5, 7));
  if (!month) {
    monthPhotos.value = [];
    return;
  }
  try {
    const res = await api.get('/reviews/photos', {
      params: { trip_id: trip.value.id, month, per_page: MONTH_PHOTOS_LIMIT },
    });
    monthPhotos.value = res.data.data?.photos || [];
  } catch (error) {
    console.error('Failed to fetch same-month review photos:', error);
    monthPhotos.value = [];
  }
}

// รูป/วิดีโอจากรีวิว — ใช้ตัวดูร่วมกับหน้ารีวิว (เล่นวิดีโอได้); ภาพแผนการเดินทาง/อัลบั้มยังใช้ตัวดูภาพเดิม
const reviewLightbox = ref(null);
function openReviewMedia(review, index) {
  reviewLightbox.value = { items: reviewMedia(review), index, author: review.user_name };
}

function openReviewImage(images, index) {
  reviewImageModalImages.value = images;
  reviewImageModalIndex.value = index;
  showReviewImageModal.value = true;
  document.body.style.overflow = 'hidden';
}

function closeReviewImage() {
  showReviewImageModal.value = false;
  document.body.style.overflow = '';
}

function prevReviewImage() {
  const len = reviewImageModalImages.value.length;
  reviewImageModalIndex.value = (reviewImageModalIndex.value - 1 + len) % len;
}

function nextReviewImage() {
  const len = reviewImageModalImages.value.length;
  reviewImageModalIndex.value = (reviewImageModalIndex.value + 1) % len;
}

async function loadMoreReviews() {
  if (reviewsLoadingMore.value) return;
  if (visibleReviewsCount.value < reviews.value.length) {
    visibleReviewsCount.value = Math.min(visibleReviewsCount.value + REVIEWS_PER_PAGE, reviews.value.length);
    return;
  }
  if (!reviewsHasMore.value) return;
  reviewsLoadingMore.value = true;
  try {
    const nextPage = reviewsPage.value + 1;
    const res = await api.get('/reviews', { params: reviewParams(nextPage) });
    const newReviews = res.data.data || [];
    reviews.value = [...reviews.value, ...newReviews];
    reviewsPage.value = nextPage;
    reviewsHasMore.value = newReviews.length === REVIEWS_PER_PAGE;
    visibleReviewsCount.value += newReviews.length;
  } catch (error) {
    console.error('Failed to load more reviews:', error);
  } finally {
    reviewsLoadingMore.value = false;
  }
}

function reviewParams(page) {
  const params = { trip_id: trip.value.id, per_page: REVIEWS_PER_PAGE, page };
  if (reviewRating.value) params.rating = reviewRating.value;
  if (reviewSort.value !== 'newest') params.sort = reviewSort.value;
  return params;
}

function reviewChipClass(active) {
  return [
    'inline-flex items-center gap-1 rounded-full border px-3.5 py-2 min-h-[40px] text-sm font-bold transition-colors cursor-pointer',
    active
      ? 'bg-[var(--color-accent)] border-[var(--color-accent)] text-white'
      : 'bg-white border-gray-200 text-[var(--color-text-mid)] hover:border-[var(--color-accent)]',
  ];
}

function setReviewRating(star) {
  if (reviewRating.value === star) return;
  reviewRating.value = star;
  fetchReviews();
}

// จำนวนรีวิวต่อดาว — ถามครั้งเดียวต่อทริป ไม่ใช่ทุกครั้งที่เปลี่ยนตัวกรอง
async function fetchReviewDistribution() {
  if (!trip.value?.id || (trip.value.review_count || 0) < 2) return;
  try {
    const res = await api.get('/reviews/stats', { params: { trip_id: trip.value.id } });
    reviewDistribution.value = res.data.data?.distribution || {};
    reviewSummary.value = res.data.data?.summary || null;
  } catch {
    reviewDistribution.value = {};
    reviewSummary.value = null;
  }
}

async function fetchReviews() {
  if (!trip.value?.id) return;
  reviewsLoading.value = true;
  reviewsPage.value = 1;
  visibleReviewsCount.value = REVIEWS_PER_PAGE;
  try {
    const res = await api.get('/reviews', { params: reviewParams(1) });
    reviews.value = res.data.data || [];
    reviewsTotal.value = res.data.meta?.total ?? reviews.value.length;
    reviewsHasMore.value = reviews.value.length === REVIEWS_PER_PAGE;
  } catch (error) {
    console.error('Failed to fetch reviews:', error);
  } finally {
    reviewsLoading.value = false;
  }
}

async function loadMoreAlbumPhotos() {
  if (albumLoadingMore.value) return;
  if (visibleAlbumCount.value < albumPhotos.value.length) {
    visibleAlbumCount.value = Math.min(visibleAlbumCount.value + ALBUM_INITIAL_VISIBLE, albumPhotos.value.length);
    return;
  }
  if (!albumHasMore.value) return;
  albumLoadingMore.value = true;
  try {
    const nextPage = albumPage.value + 1;
    const res = await api.get('/reviews/photos', {
      params: { trip_id: trip.value.id, per_page: ALBUM_PER_PAGE, page: nextPage },
    });
    const payload = res.data.data || {};
    albumPhotos.value = [...albumPhotos.value, ...(payload.photos || [])];
    albumPage.value = nextPage;
    albumHasMore.value = Boolean(payload.has_more);
    visibleAlbumCount.value = albumPhotos.value.length;
  } catch (error) {
    console.error('Failed to load more review photos:', error);
  } finally {
    albumLoadingMore.value = false;
  }
}

async function fetchAlbumPhotos() {
  if (!trip.value?.id) return;
  albumPage.value = 1;
  visibleAlbumCount.value = ALBUM_INITIAL_VISIBLE;
  try {
    const res = await api.get('/reviews/photos', {
      params: { trip_id: trip.value.id, per_page: ALBUM_PER_PAGE, page: 1 },
    });
    const payload = res.data.data || {};
    albumPhotos.value = payload.photos || [];
    albumTotal.value = payload.total || 0;
    albumHasMore.value = Boolean(payload.has_more);
  } catch (error) {
    console.error('Failed to fetch review photos:', error);
    albumPhotos.value = [];
    albumTotal.value = 0;
    albumHasMore.value = false;
  }
}
</script>

<style scoped>
/* แผงจองด้านขวาเลื่อนในตัวเองได้บนเดสก์ท็อป — แถบเลื่อนบาง ๆ ไม่แย่งสายตาจากการ์ด */
.booking-rail {
  scrollbar-width: thin;
  scrollbar-color: rgb(0 0 0 / 0.12) transparent;
}
.booking-rail::-webkit-scrollbar { width: 6px; }
.booking-rail::-webkit-scrollbar-thumb { background: rgb(0 0 0 / 0.12); border-radius: 999px; }
/* ── แกลเลอรีรูป + วิดีโอ ─────────────────────────────────── */
.gallery-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 0.85rem;
}
.gallery-counts {
  display: flex;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}
.gallery-count {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.8rem;
  font-weight: 800;
  color: #6b7280;
}
.gallery-count .material-symbols-rounded {
  font-size: 18px;
  color: var(--color-accent);
}
.gallery-all {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.5rem 1rem;
  border: 1px solid #e5e7eb;
  border-radius: 999px;
  background-color: #fff;
  font-size: 0.8rem;
  font-weight: 800;
  color: var(--color-text-dark);
  transition: border-color 0.2s ease, background-color 0.2s ease;
}
.gallery-all:hover {
  border-color: var(--color-accent);
  background-color: color-mix(in srgb, var(--color-accent) 8%, #fff);
}
.gallery-all .material-symbols-rounded { font-size: 18px; }

.media-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  grid-auto-rows: 7.25rem;
  gap: 0.5rem;
}
.media-tile {
  position: relative;
  overflow: hidden;
  border-radius: 1.25rem;
  background-color: #f3f4f6;
  cursor: pointer;
  isolation: isolate;
}
/* ช่องแรกเป็นภาพเปิดเสมอ — ใหญ่กว่าช่องอื่นสองเท่า */
.media-tile:first-child {
  grid-column: span 2;
  grid-row: span 2;
}
.media-grid--2 .media-tile:nth-child(2),
.media-grid--4 .media-tile:nth-child(2) {
  grid-column: span 2;
}
.media-tile img,
.media-tile video {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  transition: transform 0.7s cubic-bezier(0.16, 1, 0.3, 1);
}
.media-tile:hover img,
.media-tile:hover video {
  transform: scale(1.06);
}
.media-tile::after {
  content: '';
  position: absolute;
  inset: 0;
  background: rgba(0, 0, 0, 0.18);
  opacity: 0;
  transition: opacity 0.35s ease;
}
.media-tile:hover::after { opacity: 1; }

/* ปุ่มเล่นบนช่องวิดีโอ — ต้องอ่านออกทั้งบนภาพสว่างและภาพมืด */
.media-play {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  pointer-events: none;
  z-index: 2;
}
.media-play .material-symbols-rounded {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 3.25rem;
  height: 3.25rem;
  border-radius: 999px;
  background-color: rgba(0, 0, 0, 0.45);
  border: 1px solid rgba(255, 255, 255, 0.5);
  color: #fff;
  font-size: 30px;
  font-variation-settings: 'FILL' 1;
  transition: background-color 0.25s ease, transform 0.25s ease;
}
.media-tile:hover .media-play .material-symbols-rounded {
  background-color: var(--color-accent);
  transform: scale(1.08);
}
.media-duration,
.media-zoom,
.media-more {
  position: absolute;
  z-index: 2;
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  font-weight: 800;
  color: #fff;
}
.media-duration {
  left: 0.75rem;
  bottom: 0.75rem;
  padding: 0.2rem 0.55rem;
  border-radius: 0.6rem;
  background-color: rgba(0, 0, 0, 0.6);
  font-size: 0.7rem;
  letter-spacing: 0.02em;
}
.media-zoom {
  right: 0.75rem;
  bottom: 0.75rem;
  width: 2.1rem;
  height: 2.1rem;
  justify-content: center;
  border-radius: 999px;
  background-color: rgba(0, 0, 0, 0.45);
  border: 1px solid rgba(255, 255, 255, 0.35);
  opacity: 0;
  transform: translateY(4px);
  transition: opacity 0.25s ease, transform 0.25s ease;
}
.media-zoom .material-symbols-rounded { font-size: 18px; }
.media-tile:hover .media-zoom {
  opacity: 1;
  transform: translateY(0);
}
/* ช่องสุดท้ายบอกจำนวนสื่อที่เหลือ — คลุมทั้งช่องให้กดง่าย */
.media-more {
  inset: 0;
  justify-content: center;
  background-color: rgba(17, 24, 39, 0.55);
  backdrop-filter: blur(2px);
  font-size: 1.4rem;
  letter-spacing: -0.02em;
  transition: background-color 0.3s ease;
}
.media-more .material-symbols-rounded { font-size: 24px; }
.media-tile:hover .media-more { background-color: rgba(17, 24, 39, 0.68); }

@media (min-width: 768px) {
  .media-grid {
    grid-template-columns: repeat(4, 1fr);
    grid-auto-rows: 10.5rem;
    gap: 0.75rem;
  }
  .media-tile { border-radius: 1.5rem; }
  .media-tile:first-child { border-radius: 2rem; }
  .media-grid--1 .media-tile:first-child { grid-column: span 4; }
  .media-grid--2 .media-tile { grid-column: span 2; grid-row: span 2; }
  .media-grid--3 .media-tile:not(:first-child) { grid-column: span 2; }
  .media-grid--4 .media-tile:nth-child(2) { grid-column: span 2; }
}

@media (prefers-reduced-motion: reduce) {
  .media-tile img,
  .media-tile video,
  .media-zoom { transition: none !important; transform: none !important; }
}

/* ป้ายเล่นบนภาพย่อวิดีโอในไลต์บ็อกซ์ (ไอคอนต้องกำหนดขนาดด้วย CSS ไม่ใช่ util class) */
.lb-thumb-play {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  background-color: rgba(0, 0, 0, 0.35);
  color: #fff;
}
.lb-thumb-play .material-symbols-rounded {
  font-size: 20px;
  font-variation-settings: 'FILL' 1;
}

/* ── Editorial section headers ───────────────────────────── */
.ed-head {
  display: flex;
  flex-direction: column;
  gap: 0.4rem;
}
.ed-kicker {
  display: inline-flex;
  align-items: center;
  align-self: flex-start;
  gap: 0.5rem;
  font-size: 0.72rem;
  font-weight: 800;
  letter-spacing: 0.18em;
  text-transform: uppercase;
  color: var(--color-accent);
}
.ed-kicker::before {
  content: '';
  width: 1.6rem;
  height: 2px;
  border-radius: 2px;
  background-color: var(--color-accent);
}
.ed-title {
  font-size: 1.375rem;
  line-height: 1.25;
  font-weight: 900;
  letter-spacing: -0.02em;
  color: var(--color-text-dark);
}
@media (min-width: 768px) {
  .ed-title { font-size: 1.5rem; }
}

/* Album sub-card header chip (kept from prior pass) */
.sec-icon {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 1rem;
  background-color: color-mix(in srgb, var(--color-accent) 12%, transparent);
  color: var(--color-accent);
  flex-shrink: 0;
}
.sec-icon .material-symbols-rounded { font-size: 26px; }

/* ── In-page section nav ─────────────────────────────────── */
.page-nav__link {
  position: relative;
  white-space: nowrap;
  padding: 1rem 1.1rem;
  font-size: 0.9rem;
  font-weight: 800;
  color: var(--color-text-muted);
  transition: color 0.2s ease;
}
.page-nav__link:hover { color: var(--color-text-dark); }
.page-nav__link.is-active { color: var(--color-primary); }
.page-nav__ink {
  position: absolute;
  left: 0;
  bottom: 0;
  height: 2.5px;
  border-radius: 3px;
  background-color: var(--color-accent);
  pointer-events: none;
  transition: transform 0.45s var(--ease-out), width 0.45s var(--ease-out), opacity 0.2s ease;
}
.page-nav__progress {
  position: absolute;
  left: 0;
  right: 0;
  bottom: -1px;
  height: 2px;
  transform-origin: 0 50%;
  /* สีเดียว — ไม่ใช้ gradient (owner standing order) */
  background: color-mix(in srgb, var(--color-accent) 55%, transparent);
  pointer-events: none;
}

/* Book-now: solid single-colour fill, flat — no coloured glow (owner 2026-12-16) */
.book-cta {
  display: block;
  text-align: center;
  padding: 1rem;
  border-radius: 9999px;
  font-size: 1.125rem;
  font-weight: 800;
  color: #fff;
  background-color: var(--color-accent);
  transition: transform 0.25s ease, background-color 0.25s ease;
}
.book-cta:hover {
  transform: translateY(-2px);
  background-color: color-mix(in srgb, var(--color-accent) 88%, #000);
}
.book-cta:active {
  transform: translateY(0) scale(0.99);
}

/* ── Hero ───────────────────────────────────────────────── */
/* One-shot cinematic settle, not a hover-triggered zoom. */
.hero-img {
  animation: heroSettle 14s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

@keyframes heroSettle {
  from { transform: scale(1.12); }
  to   { transform: scale(1); }
}

.hero-scrim {
  background: rgba(0, 0, 0, 0.45);
}

/* Shown when there is no cover image *or* the cover fails to load.
   สีพื้นเดียว — ไม่ใช้ gradient (owner standing order) */
.hero-fallback {
  background: var(--color-primary);
}

/* app.css declares `.material-symbols-rounded { font-size: 24px }` outside any
   cascade layer, so it beats every Tailwind `text-[..]` utility. Two classes
   here out-specify it. */
.hero-fallback .hero-fallback-icon {
  font-size: 220px;
  line-height: 1;
}

.hero-title {
  text-wrap: balance;
}

/* app.css บังคับไอคอนไว้ 24px คลาส text-[..] จึงย่อไม่ได้ ต้องกำหนดตรงนี้ */
@media (min-width: 768px) {
  .hero-facts .material-symbols-rounded {
    font-size: 17px;
  }
}

/* ป้าย → ชื่อทริป → ข้อมูลย่อย ไล่กันขึ้นมาทีละแถว */
.hero-content > * {
  animation: heroContentIn 0.8s var(--ease-out) backwards;
}
.hero-content > :nth-child(1) { animation-delay: 0.08s; }
.hero-content > :nth-child(2) { animation-delay: 0.18s; }
.hero-content > :nth-child(3) { animation-delay: 0.28s; }

/* เส้นแผนการเดินทางเติมสีเขียวลงมาตามที่เลื่อนอ่าน — เบราว์เซอร์ที่ไม่รองรับจะไม่เห็นเส้นนี้เลย */
.timeline-fill { display: none; }
@supports (animation-timeline: view()) {
  .timeline { view-timeline-name: --itinerary; }
  .timeline-fill {
    display: block;
    transform-origin: top;
    animation: timelineFill linear both;
    animation-timeline: --itinerary;
    animation-range: cover 20% cover 80%;
  }
  @keyframes timelineFill {
    from { transform: scaleY(0); }
    to   { transform: scaleY(1); }
  }
}

/* ไอคอนพระจันทร์ในวงของ "คืนก่อนวันเดินทาง" — สองคลาสเพื่อชนะขนาดของฟอนต์ไอคอน */
.material-symbols-rounded.eve-icon { font-size: 18px; }
@media (min-width: 768px) { .material-symbols-rounded.eve-icon { font-size: 26px; } }

/* จุดแวะในแต่ละวัน — คอลัมน์เวลาซ้าย, เส้นประเชื่อมจุด, รูปสถานที่ใต้รายละเอียด */
.itin-stops { list-style: none; margin: 0; padding: 0; }
.itin-stop { display: flex; gap: 0.75rem; }
.itin-stop-time {
  flex: 0 0 3.25rem;
  padding-top: 0.1rem;
  font-size: 13px;
  font-weight: 900;
  color: var(--color-accent);
  font-variant-numeric: tabular-nums;
  text-align: right;
}
.itin-stop-body {
  position: relative;
  flex: 1;
  min-width: 0;
  padding: 0 0 1.25rem 1.1rem;
  border-left: 2px dashed rgb(229 231 235);
}
.itin-stop:last-child .itin-stop-body { border-left-color: transparent; padding-bottom: 0; }
.itin-stop-dot {
  position: absolute;
  left: -7px;
  top: 0.3rem;
  width: 12px;
  height: 12px;
  border-radius: 999px;
  background: #fff;
  border: 3px solid var(--color-accent);
}
.itin-stop-photos {
  display: flex;
  gap: 0.5rem;
  margin-top: 0.75rem;
  overflow-x: auto;
  scrollbar-width: none;
  -webkit-overflow-scrolling: touch;
}
.itin-stop-photos::-webkit-scrollbar { display: none; }
.itin-stop-photo {
  flex: 0 0 auto;
  width: 9.5rem;
  aspect-ratio: 3 / 2;
  border-radius: 0.875rem;
  overflow: hidden;
  background: rgb(243 244 246);
  cursor: zoom-in;
}
.itin-stop-photos.is-single .itin-stop-photo { width: min(100%, 26rem); aspect-ratio: 16 / 9; }
.itin-stop-photo img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.4s ease; }
.itin-stop-photo:hover img { transform: scale(1.04); }
@media (min-width: 768px) {
  .itin-stop-time { flex-basis: 3.75rem; font-size: 14px; }
  .itin-stop-photo { width: 11rem; }
}
@media (prefers-reduced-motion: reduce) {
  .timeline-fill { display: none !important; }
}

@keyframes heroContentIn {
  from { opacity: 0; transform: translateY(18px); }
  to   { opacity: 1; transform: translateY(0); }
}

.hero-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  padding: 0.375rem 0.875rem;
  border-radius: 9999px;
  border: 1px solid rgba(255, 255, 255, 0.18);
  background-color: rgba(255, 255, 255, 0.14);
  backdrop-filter: blur(12px);
  color: #fff;
  font-size: 13px;
  font-weight: 700;
}
.hero-chip--pink {
  border-color: rgba(244, 114, 182, 0.45);
  background-color: rgba(236, 72, 153, 0.55);
}

.hero-action {
  display: flex;
  align-items: center;
  justify-content: center;
  /* 44px = พื้นที่กดขั้นต่ำบนมือถือ (เดิม 40px) */
  width: 2.75rem;
  height: 2.75rem;
  border-radius: 9999px;
  border: 1px solid rgba(255, 255, 255, 0.2);
  background-color: rgba(0, 0, 0, 0.3);
  backdrop-filter: blur(12px);
  color: #fff;
  transition: background-color 0.2s ease, transform 0.15s ease;
}
.hero-action:hover {
  background-color: rgba(0, 0, 0, 0.5);
}
.hero-action:active {
  transform: scale(0.94);
}
.hero-action:focus-visible {
  outline: none;
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.55);
}
.hero-action.is-favorite {
  color: #f43f5e;
}
.hero-action.is-favorite .material-symbols-rounded {
  font-variation-settings: 'FILL' 1;
}

/* White pill reads as the primary action against a photo far better than
   the brand green does. */
.hero-cta {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.75rem 1.5rem;
  border-radius: 9999px;
  background-color: #fff;
  color: var(--color-primary);
  font-size: 15px;
  font-weight: 800;
  transition: transform 0.2s ease, background-color 0.2s ease;
}
.hero-cta:hover {
  transform: translateY(-1px);
  background-color: var(--color-accent);
  color: #fff;
}
.hero-cta:active {
  transform: translateY(0) scale(0.98);
}

/* Custom scrollbar for schedule list */
.custom-scrollbar::-webkit-scrollbar {
  width: 6px;
}
.custom-scrollbar::-webkit-scrollbar-track {
  background: var(--color-sand);
  border-radius: 8px;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background: #cbd5e1;
  border-radius: 8px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
  background: #94a3b8;
}

.no-scrollbar::-webkit-scrollbar {
  display: none;
}
.no-scrollbar {
  -ms-overflow-style: none;
  scrollbar-width: none;
}

.sector-tabs-container {
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

/* Animations */
@keyframes fadeIn {
  from { opacity: 0; }
  to { opacity: 1; }
}
.animate-fade-in {
  animation: fadeIn 0.8s ease-out forwards;
}

@keyframes fadeUp {
  from { opacity: 0; transform: translateY(30px); }
  to { opacity: 1; transform: translateY(0); }
}
.animate-fade-in-up {
  animation: fadeUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}
.stagger-in {
  animation: fadeUp 0.5s ease-out forwards;
}

@media (prefers-reduced-motion: reduce) {
  .animate-fade-in,
  .animate-fade-in-up,
  .stagger-in,
  .hero-content > *,
  img {
    animation: none !important;
    transition: none !important;
    opacity: 1 !important;
    transform: none !important;
  }
}

/* ── การ์ดของส่วนข้อมูลทริป (เตรียมตัว จุดเด่น อาหาร ราคารวม เอกสาร ยกเลิก) ── */
.trip-card { overflow: hidden; border: 1px solid var(--color-sand-dark); border-radius: 1rem; background: #fff; }
.trip-card-split { border-top: 1px solid var(--color-sand-dark); }
.trip-card-group { padding: 14px 16px 0; font-size: 14px; font-weight: 800; line-height: 22px; color: var(--color-text-dark); }
.trip-card-group--in { color: var(--color-accent); }
.trip-card-empty { padding: 6px 16px 14px; font-size: 14px; line-height: 22px; color: var(--color-text-muted); }
.trip-card-foot { display: flex; gap: 12px; padding: 12px 16px; border-top: 1px solid var(--color-sand-dark); font-size: 13px; font-weight: 500; line-height: 20px; color: var(--color-text-muted); }
.trip-card-foot .material-symbols-rounded { flex: none; width: 20px; font-size: 18px; line-height: 20px; text-align: center; }
.trip-section-lead { font-size: 15px; font-weight: 500; line-height: 1.6; color: var(--color-text-muted); }
@media (min-width: 640px) {
  .trip-card-group, .trip-card-empty, .trip-card-foot { padding-inline: 22px; }
}
</style>
