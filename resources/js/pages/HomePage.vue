<template>
  <div class="homepage bg-[var(--color-sand)] font-heavent selection:bg-[var(--color-accent)] selection:text-white">

    <!-- ══════════════════════════════════════════
         HERO — สไลด์เต็มความกว้าง หัวข้อชิดซ้าย ปุ่มเดียว ลูกศรซ้าย/ขวา จุดบอกหน้าใต้ภาพ
         สไลด์แรกคือแบรนด์ (มี h1) สไลด์ถัดไปคือทริปแนะนำจาก /trips/featured
    ══════════════════════════════════════════ -->
    <section
      class="home-hero relative w-full overflow-hidden bg-[var(--color-primary)] h-[460px] sm:h-[500px] lg:h-[560px] xl:h-[600px]"
      aria-roledescription="carousel"
      :aria-label="$t('ทริปแนะนำ')"
      @focusin="onHeroFocusIn"
      @focusout="onHeroFocusOut"
      @touchstart.passive="onHeroTouchStart"
      @touchend="onHeroTouchEnd"
    >
      <div
        v-for="(slide, index) in heroSlides"
        :key="slide.key"
        class="hero-slide absolute inset-0"
        :class="{ 'hero-slide--active': index === currentSlide }"
        :aria-hidden="index !== currentSlide"
        role="group"
        aria-roledescription="slide"
        :aria-label="$t('{v} จาก {length}', { v: index + 1, length: heroSlides.length })"
      >
        <img
          :src="slide.image"
          :srcset="slide.srcset || undefined"
          :sizes="slide.srcset ? '100vw' : undefined"
          :alt="slide.alt"
          class="hero-slide-img absolute inset-0 w-full h-full object-cover"
          :loading="index === 0 ? 'eager' : 'lazy'"
          :fetchpriority="index === 0 ? 'high' : 'auto'"
        />
        <!-- เงาไล่จากซ้ายให้ตัวหนังสืออ่านออกบนทุกภาพ -->
        <div class="absolute inset-0 bg-gradient-to-r from-black/75 via-black/45 to-black/5"></div>
        <div class="absolute inset-x-0 bottom-0 h-32 bg-gradient-to-t from-black/35 to-transparent"></div>

        <div class="relative z-10 h-full max-w-7xl mx-auto px-6 sm:px-10 lg:px-20 flex items-center pb-10 sm:pb-16 md:pb-20">
          <div class="hero-copy max-w-md sm:max-w-lg lg:max-w-xl">
            <p v-if="slide.kicker" class="hero-kicker flex flex-wrap items-center gap-2 mb-3">
              <span class="hero-badge">
                <span class="material-symbols-rounded icon-16" :style="starFillStyle">recommend</span>
                {{ slide.kicker }}
              </span>
              <span v-if="slide.location" class="inline-flex items-center gap-1 text-[13px] md:text-[14.5px] font-semibold text-white/90">
                <span class="material-symbols-rounded icon-16">location_on</span>{{ slide.location }}
              </span>
            </p>
            <component
              :is="index === 0 ? 'h1' : 'h2'"
              class="hero-title text-white text-[1.25rem] sm:text-[1.6rem] lg:text-[2rem] font-bold leading-[1.2] tracking-tight"
            >
              {{ slide.title }}
              <span v-if="slide.accent" class="block text-[var(--color-accent-light)]">{{ slide.accent }}</span>
            </component>
            <p v-if="slide.subtitle" class="hero-subtitle mt-3 text-white/90 text-[14px] sm:text-base lg:text-[1.1rem] font-medium leading-relaxed">
              {{ slide.subtitle }}
            </p>

            <!-- ข้อมูลทริป: จำนวนวัน ความยาก คะแนนรีวิว ระยะทาง -->
            <ul v-if="slide.facts?.length" class="hero-meta mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-white/90 text-[13.5px] sm:text-[15px] font-semibold">
              <li
                v-for="(fact, fi) in slide.facts"
                :key="fact.icon"
                class="inline-flex items-center gap-1.5"
                :class="{ 'hidden sm:inline-flex': fi > 2 }"
              >
                <span
                  class="material-symbols-rounded icon-18"
                  :class="fact.icon === 'star' ? 'text-[#FFC94D]' : 'text-white/75'"
                  :style="fact.icon === 'star' ? starFillStyle : null"
                >{{ fact.icon }}</span>
                {{ fact.text }}
              </li>
            </ul>

            <!-- จุดเด่นของแบรนด์ (สไลด์แรก) — ตัวเลขจริงจาก /stats เท่านั้น -->
            <ul v-if="slide.proof?.length" class="hero-meta mt-4 flex flex-wrap gap-2">
              <li v-for="item in slide.proof" :key="item.icon" class="hero-chip">
                <span class="material-symbols-rounded icon-16" :class="item.icon === 'star' ? 'text-[#FFC94D]' : ''" :style="starFillStyle">{{ item.icon }}</span>
                {{ item.text }}
              </li>
            </ul>

            <!-- รอบถัดไปที่ยังจองได้ -->
            <div v-if="slide.rounds?.length" class="hero-meta mt-4 hidden sm:flex flex-wrap items-center gap-2">
              <span class="text-[13px] font-semibold text-white/75 mr-0.5">{{ $t('รอบถัดไป') }}</span>
              <span v-for="round in slide.rounds" :key="round.id" class="hero-chip">
                {{ round.label }}
                <span v-if="round.seatsNote" class="text-[#FFB3A8] font-bold">· {{ round.seatsNote }}</span>
              </span>
              <span v-if="slide.moreRounds" class="text-[13px] font-semibold text-white/75">{{ $t('+{moreRounds} รอบ', { moreRounds: slide.moreRounds }) }}</span>
            </div>
            <!-- หยุดเลื่อนเฉพาะตอนเมาส์ชี้ปุ่ม — กันสไลด์เปลี่ยนตอนกำลังจะกด
                 (เคยหยุดทั้งภาพ เมาส์ที่วางค้างบนภาพใหญ่เลยทำให้สไลด์ดูเหมือนค้างเอง) -->
            <div
              class="hero-actions mt-6 flex flex-wrap items-center gap-3"
              @pointerenter="onActionsPointer($event, true)"
              @pointerleave="onActionsPointer($event, false)"
            >
              <router-link :to="slide.cta.to" class="hero-cta" :tabindex="index === currentSlide ? 0 : -1">
                {{ slide.cta.label }}
                <span class="material-symbols-rounded icon-22">chevron_right</span>
              </router-link>
              <p v-if="slide.price" class="hero-price ml-1 flex flex-col leading-none text-white">
                <span class="text-[12px] font-semibold text-white/75">
                  {{ $t('เริ่มต้น') }}
                  <s v-if="slide.originalPrice" class="ml-1 text-white/60">{{ slide.originalPrice }}</s>
                </span>
                <span class="mt-1 text-[18px] sm:text-[22px] font-extrabold tracking-tight tabular-nums">
                  {{ slide.price }}<span class="ml-1 text-[13px] font-semibold text-white/80">{{ $t('บาท/ท่าน') }}</span>
                </span>
              </p>
              <router-link
                v-if="slide.cta2"
                :to="slide.cta2.to"
                class="hero-cta hero-cta--ghost"
                :tabindex="index === currentSlide ? 0 : -1"
              >{{ slide.cta2.label }}</router-link>
            </div>

            <!-- รูปจากทริป ไม่เกิน 4 รูป — โหลดเฉพาะสไลด์ที่เปิดอยู่ ไม่ดึงรูปทุกทริปพร้อมกัน -->
            <router-link
              v-if="slide.photos?.length && index === currentSlide"
              :to="slide.cta.to"
              class="hero-photos mt-6 hidden sm:flex items-center gap-2"
              :aria-label="$t('ดูรูปทริป {title}', { title: slide.title })"
              tabindex="-1"
            >
              <span v-for="(photo, pi) in slide.photos" :key="photo" class="hero-photo">
                <img :src="photo" alt="" loading="lazy" decoding="async" />
                <span v-if="pi === slide.photos.length - 1 && slide.morePhotos" class="hero-photo-more">
                  +{{ slide.morePhotos }}
                </span>
              </span>
            </router-link>
          </div>
        </div>
      </div>

      <!-- ลูกศรเปลี่ยนสไลด์ -->
      <template v-if="heroSlides.length > 1">
        <button type="button" class="hero-arrow left-2 sm:left-4 lg:left-6" :aria-label="$t('สไลด์ก่อนหน้า')" @click="goSlide(currentSlide - 1)">
          <span class="material-symbols-rounded icon-48">chevron_left</span>
        </button>
        <button type="button" class="hero-arrow right-2 sm:right-4 lg:right-6" :aria-label="$t('สไลด์ถัดไป')" @click="goSlide(currentSlide + 1)">
          <span class="material-symbols-rounded icon-48">chevron_right</span>
        </button>

        <!-- จุดบอกตำแหน่ง -->
        <!-- ซ่อนบนมือถือ (ต่ำกว่า 640px) เหมือนลูกศร — จอเล็กใช้นิ้วปัดซ้าย/ขวาแทน (onHeroTouchEnd) -->
        <!-- จอใหญ่ที่มีรายการด้านขวาไม่ต้องมีจุด — ซ่อนตั้งแต่ก่อนรายการจางเข้า ไม่งั้นจุดโผล่แล้วหายวาบหนึ่ง -->
        <div class="absolute bottom-24 md:bottom-32 inset-x-0 z-20 hidden sm:flex justify-center gap-2.5" :class="{ 'lg:hidden': hasTripSlides }">
          <button
            v-for="(slide, index) in heroSlides"
            :key="`dot-${slide.key}`"
            type="button"
            class="hero-dot"
            :class="{ 'hero-dot--active': index === currentSlide }"
            :aria-label="$t('ไปสไลด์ที่ {v}', { v: index + 1 })"
            :aria-current="index === currentSlide ? 'true' : undefined"
            @click="goSlide(index)"
          ></button>
        </div>

        <!-- รายการสไลด์ด้านขวา (จอใหญ่) — เติมพื้นที่ว่างฝั่งขวา และบอกว่ามีทริปอะไรต่อจากนี้
             แถบเขียวใต้รายการที่เปิดอยู่ไล่ตามเวลาที่เหลือก่อนสไลด์เปลี่ยนเอง -->
        <div v-if="showHeroRail" class="absolute inset-0 z-20 pointer-events-none hidden lg:block">
          <div class="h-full max-w-7xl mx-auto px-12 sm:px-20 flex items-center justify-end pb-12 sm:pb-20">
            <nav class="hero-rail pointer-events-auto" :aria-label="$t('เลือกสไลด์')">
              <div class="flex items-baseline justify-between px-1.5 pb-2">
                <span class="text-[13px] font-bold text-white/90">{{ $t('ทริปแนะนำ') }}</span>
                <span class="text-[12.5px] font-semibold text-white/65 tabular-nums">
                  {{ String(currentSlide + 1).padStart(2, '0') }} / {{ String(heroSlides.length).padStart(2, '0') }}
                </span>
              </div>
              <button
                v-for="(slide, index) in heroSlides"
                :key="`rail-${slide.key}`"
                type="button"
                class="hero-rail-item"
                :class="{ 'hero-rail-item--active': index === currentSlide }"
                :aria-current="index === currentSlide ? 'true' : undefined"
                @click="goSlide(index)"
              >
                <img :src="slide.thumb || slide.image" alt="" class="hero-rail-thumb" decoding="async" />
                <span class="min-w-0 flex-1 text-left">
                  <span class="block truncate text-[14px] font-bold text-white">{{ slide.railTitle || slide.title }}</span>
                  <span class="block truncate text-[12.5px] font-medium text-white/70">{{ slide.railMeta }}</span>
                </span>
                <span v-if="index === currentSlide" class="hero-rail-progress" aria-hidden="true">
                  <span
                    :key="`bar-${sliderTick}`"
                    class="hero-rail-progress-bar"
                    :class="{ 'hero-rail-progress-bar--running': sliderRunning }"
                    :style="{ animationDuration: `${HERO_SLIDE_INTERVAL_MS}ms` }"
                  ></span>
                </span>
              </button>
            </nav>
          </div>
        </div>
      </template>
    </section>

    <!-- ══════════════════════════════════════════
         แผงค้นหา + ทางลัดบริการ — ลอยทับขอบล่างของสไลด์
    ══════════════════════════════════════════ -->
    <!-- flow-root กัน margin ติดลบของแผงทะลุขึ้นไปลาก section ทั้งก้อน (พื้นขาวจะไปทับสไลด์)
         section เริ่มที่ขอบล่างสไลด์พอดี แผงยื่นขึ้นไปทับสไลด์ 5rem -->
    <section class="home-panel-wrap relative z-20">
      <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="home-panel -mt-20 rounded-2xl bg-[#fff] border border-[var(--color-sand-dark)] p-4 sm:p-5 md:p-7">
          <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 mb-4">
            <h2 class="text-[19px] md:text-[22px] font-bold text-[var(--color-text-dark)]">{{ $t('ค้นหารอบเดินทาง') }}</h2>
            <router-link to="/find" class="inline-flex items-center gap-1 text-[14px] font-bold text-[var(--color-accent)] hover:underline underline-offset-2">
              <span class="material-symbols-rounded icon-18">auto_awesome</span>
              {{ $t('ยังเลือกไม่ถูก? ให้เราช่วยแนะนำ') }}
            </router-link>
          </div>

          <HeroSearchBar class="home-search" :trips="allTrips" :loading="loading" />

          <nav :aria-label="$t('ทางลัดบริการ')" class="mt-5 md:mt-6 pt-5 md:pt-6 border-t border-[var(--color-sand-dark)] grid grid-cols-4 gap-2 md:gap-3" :class="shortcutColsClass">
            <router-link
              v-for="item in shortcuts"
              :key="item.label"
              :to="item.to"
              class="shortcut group"
            >
              <span class="shortcut-ico">
                <span class="material-symbols-rounded icon-22">{{ item.icon }}</span>
              </span>
              <span class="shortcut-label">{{ item.label }}</span>
            </router-link>
          </nav>
        </div>
      </div>
    </section>

    <!-- แถบใบอนุญาต + ช่องทางติดต่อ (ชุดเดียวกับทุกหน้า) -->
    <TrustStrip />

    <!-- ทริปที่ดูล่าสุด (เฉพาะเครื่องนี้) -->
    <RecentlyViewed :trips="allTrips" />

    <!-- รอบที่ออกเดินทางเร็ว ๆ นี้ -->
    <DepartureBoard :trips="allTrips" :loading="loading" />

    <!-- แพ็กเกจทริปแยกตามประเภท (แท็บ) -->
    <TripShowcase :trips="allTrips" :categories="tripCategories" :loading="loading" />

    <!-- ปลายทางยอดนิยม (โมเสก) -->
    <PopularDestinations :trips="allTrips" />

    <!-- ไปเป็นกลุ่ม / เหมาทริป -->
    <GroupTripBand />

    <!-- รูปจริงจากทริปที่เพิ่งกลับมา -->
    <CommunityFeedStrip />

    <!-- ══════════════════════════════════════════
         ตัวเลขจากการเดินทางจริง — แถบเข้ม
    ══════════════════════════════════════════ -->
    <section
      v-if="visibleStats.length"
      ref="statsSection"
      class="bg-[var(--color-primary)] py-10 sm:py-16 md:py-20"
    >
      <div class="max-w-7xl mx-auto px-6 md:px-8">
        <SectionTitle dark class="mb-7 sm:mb-10 md:mb-12" :title="$t('ตัวเลขจากการเดินทางจริง')" :subtitle="$t('คำนวณจากรอบที่เดินทางจบแล้วในระบบ อัปเดตอัตโนมัติทุกชั่วโมง')" />
        <div class="grid grid-cols-2 gap-y-7 sm:gap-y-10 gap-x-4" :class="statsGridColsClass">
          <div
            v-for="(stat, index) in visibleStats"
            :key="stat.label"
            class="flex flex-col items-center text-center px-2 transition-opacity duration-500"
            :class="[isVisible ? 'opacity-100' : 'opacity-0', index > 0 ? 'lg:border-l lg:border-white/10' : '']"
            :style="{ transitionDelay: `${index * 120}ms` }"
          >
            <span class="material-symbols-rounded icon-32 text-[var(--color-accent-light)] mb-3">{{ stat.icon }}</span>
            <div class="flex items-baseline gap-1 mb-1.5">
              <span class="text-[1.6rem] lg:text-[2.1rem] font-extrabold text-white tracking-tight leading-none tabular-nums">
                {{ stat.displayValue }}
              </span>
              <span v-if="stat.suffix" class="text-base lg:text-lg font-bold text-white/60">{{ stat.suffix }}</span>
            </div>
            <div class="text-[14px] lg:text-[15px] font-semibold text-white/90 leading-snug">{{ stat.label }}</div>
            <div v-if="stat.context" class="text-[12px] lg:text-[13px] text-white/55 mt-1 leading-snug">{{ stat.context }}</div>
          </div>
        </div>
      </div>
    </section>

    <!-- ══════════════════════════════════════════
         TESTIMONIALS SECTION
    ══════════════════════════════════════════ -->
    <section class="py-10 sm:py-16 md:py-24 bg-white relative overflow-hidden">
      <div class="max-w-7xl mx-auto px-6 md:px-8">
        <SectionTitle class="mb-7 sm:mb-10 md:mb-12" :title="$t('รีวิวจากลูกค้า')" :subtitle="$t('เสียงจริงจากผู้ร่วมทริปที่ออกเดินทางไปกับเรา')" />
      </div>

      <!-- Continuous marquee slider (full-bleed) -->
      <div v-if="reviews.length > 0" class="reviews-marquee group">
        <div
          class="reviews-marquee__track"
          :style="{ '--marquee-duration': marqueeDuration + 's' }"
        >
          <div
            v-for="(review, idx) in marqueeReviews"
            :key="review.id + '-' + idx"
            class="reviews-marquee__card bg-white rounded-xl p-7 transition-[transform,box-shadow] duration-500 ease-out relative ring-1 ring-black/[0.05] hover:-translate-y-1.5"
          >
            <!-- Quote accent -->
            <div class="absolute top-6 right-6 text-[var(--color-accent)]/10 pointer-events-none">
              <span class="material-symbols-rounded text-[68px] leading-none" style="font-variation-settings:'FILL' 1">format_quote</span>
            </div>

            <div class="relative z-10 flex flex-col h-full">
              <div class="flex text-[#FFB020] gap-0.5 mb-5">
                <span v-for="n in 5" :key="n" class="material-symbols-rounded text-[19px]"
                  :class="n <= review.rating ? 'text-[#FFB020]' : 'text-gray-200'"
                  :style="n <= review.rating ? 'font-variation-settings:\'FILL\' 1' : ''">
                  star
                </span>
              </div>

              <p
                class="text-[var(--color-text-mid)] text-[15px] font-medium leading-relaxed"
                :class="review.media.length ? 'mb-4 line-clamp-3' : 'mb-7 line-clamp-4'"
              >“{{ review.comment || $t('ไม่มีความคิดเห็น') }}”</p>

              <!-- รูป/วิดีโอที่ลูกค้าแนบมา — กดดูเต็มจอ -->
              <div v-if="review.media.length" class="grid grid-cols-4 gap-2 mb-6">
                <button
                  v-for="(item, mIdx) in review.media.slice(0, REVIEW_MEDIA_PREVIEW)"
                  :key="mIdx"
                  type="button"
                  class="review-media-thumb group/thumb relative aspect-square rounded-lg overflow-hidden bg-[var(--color-sand)]"
                  :aria-label="item.type === 'video' ? $t('เล่นวิดีโอรีวิว') : $t('ดูรูปที่ {p}', { p: mIdx + 1 })"
                  @click="openReviewMedia(review, mIdx)"
                >
                  <img
                    v-if="item.type === 'image'"
                    :src="item.url"
                    alt=""
                    loading="lazy"
                    class="w-full h-full object-cover transition-transform duration-300 group-hover/thumb:scale-105"
                    @error="(e) => e.target.style.visibility = 'hidden'"
                  />
                  <template v-else>
                    <video :src="`${item.url}#t=0.1`" class="w-full h-full object-cover pointer-events-none" muted playsinline preload="metadata"></video>
                    <span class="absolute inset-0 flex items-center justify-center bg-black/25">
                      <span class="material-symbols-rounded text-white text-[26px]" style="font-variation-settings:'FILL' 1">play_circle</span>
                    </span>
                  </template>
                  <span
                    v-if="mIdx === REVIEW_MEDIA_PREVIEW - 1 && review.media.length > REVIEW_MEDIA_PREVIEW"
                    class="absolute inset-0 flex items-center justify-center bg-black/55 text-white text-base font-extrabold"
                  >+{{ review.media.length - REVIEW_MEDIA_PREVIEW + 1 }}</span>
                </button>
              </div>

              <div class="mt-auto flex items-center gap-3.5 pt-5 border-t border-[var(--color-sand-dark)]">
                <div class="relative w-12 h-12 bg-[var(--color-sand)] rounded-full flex items-center justify-center text-[var(--color-accent)] font-black text-lg overflow-hidden border-2 border-white ring-2 ring-[var(--color-accent)]/15 shrink-0">
                  <span>{{ review.user_name?.charAt(0) }}</span>
                  <img
                    v-if="review.user_avatar || review.user?.avatar_url || review.user?.avatar"
                    :src="review.user_avatar || review.user?.avatar_url || review.user?.avatar"
                    class="absolute inset-0 w-full h-full object-cover"
                    @error="(e) => e.target.style.display='none'"
                  />
                </div>
                <div class="min-w-0">
                  <div class="flex items-center gap-1">
                    <span class="font-extrabold text-[var(--color-text-dark)] text-base truncate">{{ review.user_name }}</span>
                    <span class="material-symbols-rounded text-[15px] text-[var(--color-accent)] shrink-0" style="font-variation-settings:'FILL' 1" :title="$t('ยืนยันการเดินทางจริง')">verified</span>
                  </div>
                  <div class="text-[var(--color-text-muted)] text-sm font-medium truncate">{{ review.trip_title }}</div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div v-else class="max-w-7xl mx-auto px-6 md:px-8">
        <div class="text-center py-8 sm:py-12 bg-white/50 rounded-xl border-2 border-dashed border-gray-200">
          <p class="text-[var(--color-text-muted)] font-bold">{{ $t('ยังไม่มีรีวิวจากนักเดินทาง') }}</p>
        </div>
      </div>
    </section>

    <ReviewMediaLightbox v-model="reviewLightbox" />

    <!-- ══════════════════════════════════════════
         WHY US SECTION
    ══════════════════════════════════════════ -->
    <section class="py-10 sm:py-16 md:py-24 bg-[var(--color-sand)] relative overflow-hidden">

      <div class="max-w-7xl mx-auto px-6 md:px-8 relative z-10">
        <SectionTitle
          class="mb-6"
          :title="$t('ทำไมต้องเดินทางกับลุยเลเขา')"
          :subtitle="$t('บริษัทนำเที่ยวที่จดทะเบียนถูกต้อง ดูแลตั้งแต่ก่อนออกเดินทางจนกลับถึงบ้าน')"
        />
        
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 sm:gap-8 md:gap-10 mt-10 sm:mt-16 md:mt-12 items-stretch">
          <div
            v-for="(trust, idx) in trustItems"
            :key="trust.title"
            class="bg-white p-6 md:p-7 pt-16 sm:pt-28 md:pt-32 rounded-2xl transition-all duration-500 border border-[var(--color-sand-dark)] hover:border-[var(--color-accent)]/30 cursor-default group relative mt-14 sm:mt-24 text-center flex flex-col justify-between"
          >
            <!-- Image Wrapper (Out-of-bound) -->
            <div class="absolute -top-24 md:-top-28 left-1/2 -translate-x-1/2 z-20 transition-all duration-700 group-hover:scale-110 group-hover:-translate-y-4">
              <img 
                :src="trust.image" 
                :alt="trust.title" 
                class="w-48 h-48 md:w-56 md:h-56 max-w-none object-contain"
              />
            </div>

            <div class="relative z-10 flex flex-col items-center h-full">
              <h3 class="text-lg md:text-xl font-bold text-[var(--color-text-dark)] mb-3 group-hover:text-[var(--color-accent)] transition-colors">{{ trust.title }}</h3>
              <p class="text-[var(--color-text-mid)] text-base font-medium leading-relaxed mx-auto max-w-xs">{{ trust.desc }}</p>
              <!-- Decorative Line mimicking AboutPage -->
              <div class="mt-auto pt-6 sm:pt-8">
                <div class="mx-auto w-12 h-1.5 bg-[var(--color-accent)]/20 group-hover:bg-[var(--color-accent)] transition-all duration-500 rounded-full"></div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ══════════════════════════════════════════
         LATEST ARTICLES — เนื้อหาความรู้ ไม่ใช่สินค้า
    ══════════════════════════════════════════ -->
    <LatestArticles />

    <!-- ══════════════════════════════════════════
         ปิดท้าย — หาไม่เจอก็มีทางไปต่อ (พื้นสว่าง ไม่ชนแถบติดต่อสีเข้มของ footer)
    ══════════════════════════════════════════ -->
    <section class="bg-white py-10 sm:py-16 md:py-20 border-t border-[var(--color-sand-dark)]">
      <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
        <SectionTitle
          class="mb-7 sm:mb-10"
          :title="$t('ยังหาทริปที่ใช่ไม่เจอ?')"
          :subtitle="$t('เลือกทางที่สะดวก ให้ระบบแนะนำ ถามผู้ช่วย หรือคุยกับทีมงานโดยตรง')"
        />
        <div class="grid gap-4 md:grid-cols-3">
          <component
            :is="item.external ? 'a' : 'router-link'"
            v-for="item in helpOptions"
            :key="item.title"
            v-bind="item.external ? { href: item.to, target: '_blank', rel: 'noopener' } : { to: item.to }"
            class="help-card group"
          >
            <span class="help-ico" :class="item.line ? 'help-ico--line' : ''">
              <i v-if="item.line" class="fa-brands fa-line" aria-hidden="true"></i>
              <span v-else class="material-symbols-rounded icon-28">{{ item.icon }}</span>
            </span>
            <span class="min-w-0 flex-1">
              <span class="block text-[18px] font-bold text-[var(--color-text-dark)] group-hover:text-[var(--color-accent)] transition-colors">{{ item.title }}</span>
              <span class="mt-1 block text-[14px] leading-relaxed text-[var(--color-text-muted)]">{{ item.desc }}</span>
            </span>
            <span class="material-symbols-rounded icon-22 text-[var(--color-text-muted)] group-hover:text-[var(--color-accent)] transition-colors">chevron_right</span>
          </component>
        </div>
      </div>
    </section>

    <!-- ══════════════════════════════════════════
         FLOATING LINE OA CONTACT BUTTON
         อยู่ซ้ายมือของปุ่มน้องนำทาง (components/buddy/TravelBuddy.vue: 62px ที่ right 20 / มือถือ 54px ที่ right 14)
         กึ่งกลางแนวเดียวกัน — ย้ายปุ่มน้องนำทางต้องขยับตัวนี้ตาม
    ══════════════════════════════════════════ -->
    <a
      :href="supportLineUrl()"
      target="_blank"
      rel="noopener"
      :aria-label="$t('ติดต่อเราผ่าน LINE')"
      class="fixed right-[78px] bottom-[calc(20px+env(safe-area-inset-bottom))] sm:right-[92px] sm:bottom-[29px] z-50 inline-flex items-center gap-1.5 rounded-full bg-[#06C755] text-white font-bold text-[0.85rem] px-4 py-2.5 hover:bg-[#05b34c] transition-colors"
    >
      <span class="material-symbols-rounded text-[19px]">chat</span>
      <span>{{ $t('แชทผ่าน LINE') }}</span>
    </a>

  </div>
</template>

<script setup>
import { useCategoriesStore } from '../stores/categories';
import { $t } from '@/i18n';
import { DATE_LOCALE } from '@/i18n';
import { ref, computed, nextTick, onMounted, onUnmounted } from 'vue';
import api from '../lib/axios';
import { tripCardImage, tripHeroSrcset } from '../lib/tripImage';
import CommunityFeedStrip from '../components/CommunityFeedStrip.vue';
import LatestArticles from '../components/LatestArticles.vue';
import HeroSearchBar from '../components/HeroSearchBar.vue';
import TrustStrip from '../components/TrustStrip.vue';
import SectionTitle from '../components/SectionTitle.vue';
import ReviewMediaLightbox from '../components/ReviewMediaLightbox.vue';
import { reviewMedia } from '../lib/reviewMedia';
import DepartureBoard from '../components/home/DepartureBoard.vue';
import TripShowcase from '../components/home/TripShowcase.vue';
import PopularDestinations from '../components/home/PopularDestinations.vue';
import GroupTripBand from '../components/home/GroupTripBand.vue';
import RecentlyViewed from '../components/home/RecentlyViewed.vue';
import { supportHours, supportLineUrl } from '../lib/contact';
import { licenceNo } from '../lib/licence';
import { bangkokToday } from '../lib/bangkokDate';
import { thaiDayMonth } from '../lib/thaiDate';
import { bookableSeats } from '../lib/scheduleHelpers';
import { tripHoursLabel } from '../lib/tripDuration';
import { categoryLink } from '../lib/serviceCategory';


// รูปสำรอง — ใช้เฉพาะตอนแอดมินยังไม่ได้ตั้งสไลด์เลย
const STATIC_HERO_IMAGES = [
  '/images/phusoidao.webp',
  '/images/snorkel.webp',
  '/images/phukradueng.webp',
  '/images/landscape.webp',
  '/images/khaochangphueak.webp',
  '/images/hiking.webp',
];

/**
 * รูปสไลด์ที่เซิร์ฟเวอร์ส่งมากับ HTML (meta llk:hero-images ใน app.blade.php)
 * null = ไม่มี meta (HTML เก่าในแคช) ต้องไปถาม API เอง
 * เคยเริ่มจากรูปสำรองแล้วรอ API ทุกครั้งที่รีเฟรชเลยเห็นรูปชุดเก่าวาบหนึ่งก่อน
 */
function readShellHeroImages() {
  const raw = typeof document !== 'undefined'
    ? document.querySelector('meta[name="llk:hero-images"]')?.content
    : null;
  if (raw == null) return null;
  try {
    const urls = JSON.parse(raw);
    return Array.isArray(urls) ? urls.filter((u) => typeof u === 'string' && u) : null;
  } catch {
    return null;
  }
}

const shellHeroImages = readShellHeroImages();

/**
 * ทริปแนะนำที่เซิร์ฟเวอร์ส่งมากับ HTML (script#llk-home-featured, ดู App\Support\HomeFeaturedShell)
 * null = ไม่มี (เข้าเว็บจากหน้าอื่น / HTML เก่าในแคช) ต้องไปถาม API เอง
 */
function readShellFeatured() {
  const raw = typeof document !== 'undefined'
    ? document.getElementById('llk-home-featured')?.textContent
    : null;
  if (raw == null) return null;
  try {
    const trips = JSON.parse(raw);
    return Array.isArray(trips) ? trips : null;
  } catch {
    return null;
  }
}

// ทริปแนะนำชุดล่าสุดที่หน้านี้รู้ — กลับมาหน้าแรกอีกรอบ (ในเว็บเดิม) วาดได้ทันทีไม่ต้องรอ
// เก่าเกิน FEATURED_FRESH_MS ก็ยังวาดชุดเดิมก่อน แล้วถาม API ใหม่เบื้องหลัง (key สไลด์เดิม ไม่กระพริบ)
// ตรงกับอายุแคช TripListCache ฝั่งเซิร์ฟเวอร์
const FEATURED_FRESH_MS = 60_000;
let knownFeatured = readShellFeatured();
let knownFeaturedAt = knownFeatured ? Date.now() : 0;
const heroImages = ref(shellHeroImages?.length ? shellHeroImages : STATIC_HERO_IMAGES);
const HERO_SLIDE_INTERVAL_MS = 6000;
const currentSlide = ref(0);
const prefersReducedMotion = ref(false);
let sliderInterval = null;
// ให้แถบเวลาในรายการด้านขวาเริ่มนับใหม่/หยุดตามตัวจับเวลาจริง
const sliderRunning = ref(false);
const sliderTick = ref(0);
// ตัวเลขจริงของชุมชนสำหรับสไลด์แบรนด์ — ว่างจนกว่า /stats จะตอบ
const brandStats = ref({ travellers: 0, rating: 0, reviews: 0 });
// เหตุผลที่หยุดเลื่อนอยู่ตอนนี้ ('hover' = เมาส์ชี้ปุ่ม, 'focus' = ใช้คีย์บอร์ดอยู่ในสไลด์)
const pauseReasons = new Set();

const featuredTrips = ref(knownFeatured || []);
// รู้แล้วว่ามีทริปแนะนำอะไร (จาก shell หรือ /trips/featured ตอบแล้ว สำเร็จหรือไม่ก็ตาม) —
// ก่อนหน้านั้นฮีโร่มีแค่สไลด์แบรนด์สไลด์เดียว เคยโชว์ชุดรูปสำรองหลายสไลด์ + จุดบอกหน้า
// แล้วสลับเป็นชุดทริปตอนข้อมูลมา สไลด์เลยกระพริบ
const featuredSettled = ref(knownFeatured !== null);
// รูปย่อในรายการด้านขวาโหลดเสร็จแล้ว (หรือรอครบเวลาแล้ว) — รายการค่อยจางเข้ามา
const railReady = ref(false);
const loading = ref(true);

const helpOptions = [
  { to: '/find', icon: 'travel_explore', title: $t('ช่วยเลือกทริป'), desc: $t('ตอบคำถามสั้น ๆ ไม่กี่ข้อ แล้วให้ระบบแนะนำทริปที่เหมาะ') },
  { to: '/assistant', icon: 'auto_awesome', title: $t('ถามน้องนำทาง'), desc: $t('พิมพ์บอกงบ วันที่ว่าง และสิ่งที่อยากเจอ ผู้ช่วยหาให้') },
  { to: supportLineUrl(), external: true, line: true, title: $t('คุยกับทีมงาน'), desc: $t('ทักไลน์ได้เลย ทีมงานตอบ{supportHours}', { supportHours: supportHours() }) },
];

// หมวดทริปจากแอดมิน — ใช้ทั้งแท็บแพ็กเกจและทางลัดในแผงค้นหา
const tripCategories = ref([]);

// ทางลัดบริการในแผงค้นหา: หมวดทริป (ไม่เกิน 4) แล้วตามด้วยบริการอื่นของเว็บ
const shortcuts = computed(() => [
  ...tripCategories.value.slice(0, 4).map((c) => ({
    to: categoryLink(c),
    icon: c.icon || 'explore',
    label: c.name,
  })),
  { to: '/calendar', icon: 'event', label: $t('ปฏิทินทริป') },
  { to: '/explore', icon: 'map', label: $t('แผนที่ทริป') },
  { to: '/stays', icon: 'cottage', label: $t('ที่พักชุมชน') },
  { to: '/how-to-book', icon: 'menu_book', label: $t('วิธีการจอง') },
]);

// สตริงเต็มให้ Tailwind เห็น — 8 ช่องพอดีหนึ่งแถวบนจอใหญ่
const shortcutColsClass = computed(() => {
  const n = shortcuts.value.length;
  if (n >= 8) return 'lg:grid-cols-8';
  if (n === 7) return 'lg:grid-cols-7';
  if (n === 6) return 'lg:grid-cols-6';
  return 'lg:grid-cols-5';
});




/*
 * สไลด์ฮีโร่: สไลด์แรกเป็นแบรนด์เสมอ (ใช้ภาพแรกจาก /hero-slides และถือ h1 ของหน้า)
 * ตามด้วยทริปแนะนำไม่เกิน 5 ทริป — แต่ละสไลด์บอกชื่อ ปลายทาง จำนวนวัน และราคาเริ่มต้นจริง
 * ถ้ายังไม่มีทริปแนะนำ ใช้ภาพที่เหลือจาก /hero-slides เป็นสไลด์แบรนด์แทน
 */
const BRAND_COPY = {
  title: $t('เดินป่า ดำน้ำ ขึ้นดอย'),
  accent: $t('รู้ทุกอย่างก่อนออกเดินทาง'),
  subtitle: $t('ทุกรอบบอกระยะทาง ความสูงสะสม จุดรับ และเวลาออกไว้ล่วงหน้า ระหว่างทางที่บ้านตามดูตำแหน่งรถได้ตลอด'),
  cta: { to: '/trips', label: $t('ดูทริปที่เปิดจอง') },
  cta2: { to: '/calendar', label: $t('ปฏิทินทริป') },
};

const starFillStyle = { fontVariationSettings: "'FILL' 1" };
// ตัวเลขน้อย ๆ บนสไลด์แรกดูแย่กว่าไม่บอก — โชว์เมื่อถึงเกณฑ์นี้แล้วเท่านั้น
const MIN_PROOF_TRAVELLERS = 50;
const MIN_PROOF_REVIEWS = 5;

const DIFFICULTY_LABELS = { easy: $t('ระดับง่าย'), medium: $t('ระดับปานกลาง'), hard: $t('ระดับท้าทาย') };

function tripDaysLabel(trip) {
  const hours = tripHoursLabel(trip);
  if (hours) return hours;
  const days = Number(trip.duration_days) || 1;
  return days > 1 ? $t('{days} วัน {v} คืน', { days, v: days - 1 }) : $t('ไปเช้าเย็นกลับ');
}

function formatBaht(n) {
  return Number(n).toLocaleString(DATE_LOCALE);
}

const HERO_PHOTO_COUNT = 4;

// รูปจากทริปสำหรับแถวรูปเล็กใต้ราคา — รูปที่อัปโหลด (มีไฟล์ย่อ) ก่อน แล้วค่อยเติมจาก gallery
// ไม่เอารูปที่เป็นพื้นหลังสไลด์อยู่แล้วมาซ้ำ
function tripPhotos(trip, backgroundUrl) {
  const urls = [
    ...(trip.photos || []).map((p) => p.thumb_url || p.url),
    ...(Array.isArray(trip.gallery) ? trip.gallery : []),
  ].filter((u) => typeof u === 'string' && u && u !== backgroundUrl);
  const unique = [...new Set(urls)];
  return {
    photos: unique.slice(0, HERO_PHOTO_COUNT),
    morePhotos: Math.max(0, unique.length - HERO_PHOTO_COUNT),
  };
}

function tripFacts(trip) {
  const facts = [{ icon: 'schedule', text: tripDaysLabel(trip) }];
  if (DIFFICULTY_LABELS[trip.difficulty]) facts.push({ icon: 'terrain', text: DIFFICULTY_LABELS[trip.difficulty] });
  if (Number(trip.review_count) > 0) {
    facts.push({ icon: 'star', text: $t('{Number} ({review_count} รีวิว)', { Number: Number(trip.rating).toFixed(1), review_count: trip.review_count }) });
  }
  const km = Number(trip.distance_km);
  if (km > 0) facts.push({ icon: 'hiking', text: $t('{v} กม.', { v: km % 1 ? km.toFixed(1) : km }) });
  return facts;
}

// รอบที่ยังเปิดจองได้ เรียงใกล้สุดก่อน — เงื่อนไขเดียวกับตารางรอบ (DepartureBoard)
function openRounds(trip) {
  const today = bangkokToday();
  return (trip.schedules || [])
    .filter((s) => s.status === 'open' && !s.is_charter && s.departure_date && s.departure_date >= today && bookableSeats(s) > 0)
    .sort((a, b) => a.departure_date.localeCompare(b.departure_date));
}

const brandProof = computed(() => {
  const out = [];
  const no = licenceNo();
  if (no) out.push({ icon: 'verified', text: $t('ใบอนุญาตนำเที่ยว {no}', { no }) });
  const { travellers, rating, reviews } = brandStats.value;
  if (travellers >= MIN_PROOF_TRAVELLERS) out.push({ icon: 'groups', text: $t('นักเดินทาง {formatBaht} คน', { formatBaht: formatBaht(travellers) }) });
  if (reviews >= MIN_PROOF_REVIEWS && rating > 0) out.push({ icon: 'star', text: $t('{Number} จาก {formatBaht} รีวิว', { Number: Number(rating).toFixed(1), formatBaht: formatBaht(reviews) }) });
  return out;
});

// รายการด้านขวามีความหมายเมื่อมีทริปแนะนำ — สไลด์แบรนด์ล้วนชื่อซ้ำกันหมด
const hasTripSlides = computed(() => heroSlides.value.some((s) => s.key.startsWith('trip-')));
const showHeroRail = computed(() => hasTripSlides.value && railReady.value);

function railThumbUrls(trips) {
  return heroTrips(trips).map((t) => tripCardImage(t) || t.cover_image);
}

const heroSlides = computed(() => {
  const brand = {
    key: 'brand',
    image: heroImages.value[0],
    alt: $t('ลุยเลเขา'),
    ...BRAND_COPY,
    proof: brandProof.value,
    railTitle: $t('ลุยเลเขา'),
    railMeta: BRAND_COPY.title,
  };
  if (!featuredSettled.value) return [brand];
  const tripSlides = heroTrips(featuredTrips.value)
    .map((t) => {
      const rounds = openRounds(t);
      const price = Number(t.min_price);
      const original = Number(t.min_original_price);
      const image = t.cover_image || tripCardImage(t);
      return {
        key: `trip-${t.id}`,
        image,
        // รูปปกย่อหลายขนาด — มือถือไม่ต้องโหลดรูปเต็มหลาย MB (ใช้ได้เฉพาะเมื่อสไลด์ใช้รูปปก)
        srcset: t.cover_image ? tripHeroSrcset(t) : null,
        ...tripPhotos(t, image),
        thumb: tripCardImage(t) || t.cover_image,
        alt: t.title,
        kicker: $t('ทริปแนะนำ'),
        location: t.location || '',
        title: t.title,
        facts: tripFacts(t),
        rounds: rounds.slice(0, 3).map((s) => {
          const seats = bookableSeats(s);
          return { id: s.id, label: thaiDayMonth(s.departure_date), seatsNote: seats <= 5 ? $t('เหลือ {seats} ที่', { seats }) : '' };
        }),
        moreRounds: Math.max(0, rounds.length - 3),
        price: price > 0 ? formatBaht(price) : '',
        originalPrice: original > price && price > 0 ? formatBaht(original) : '',
        railMeta: [t.location, price > 0 ? $t('฿{formatBaht}', { formatBaht: formatBaht(price) }) : ''].filter(Boolean).join(' · '),
        cta: { to: `/trips/${t.slug}`, label: $t('ดูรายละเอียด') },
      };
    });
  if (tripSlides.length) return [brand, ...tripSlides];
  // สไลด์แรกต้องใช้ key 'brand' เหมือนเดิม — key เปลี่ยน = Vue สร้างสไลด์ที่กำลังโชว์อยู่ใหม่ทั้งก้อน
  return heroImages.value.map((img, i) => ({ ...brand, key: i === 0 ? 'brand' : `brand-${i}`, image: img }));
});

function heroTrips(trips) {
  return trips.filter((t) => t.slug && (t.cover_image || tripCardImage(t))).slice(0, 5);
}

// โหลดรูปย่อของรายการด้านขวาให้เสร็จก่อนโชว์ — ไม่งั้นรายการโผล่มาเป็นกล่องว่างแล้วรูปค่อยเด้งตาม
// รอไม่เกิน HERO_RAIL_PRELOAD_MS เน็ตช้าก็โชว์ไปก่อน รูปที่เหลือตามมาเอง
const HERO_RAIL_PRELOAD_MS = 1500;

function preloadImages(urls) {
  const loads = urls.map((url) => new Promise((resolve) => {
    const img = new Image();
    img.decoding = 'async';
    img.onload = img.onerror = () => resolve();
    img.src = url;
  }));
  return Promise.race([
    Promise.all(loads),
    new Promise((resolve) => setTimeout(resolve, HERO_RAIL_PRELOAD_MS)),
  ]);
}

function goSlide(index) {
  const n = heroSlides.value.length;
  if (!n) return;
  currentSlide.value = (index + n) % n;
  restartSlider();
}

function restartSlider() {
  clearInterval(sliderInterval);
  sliderInterval = null;
  sliderRunning.value = false;
  sliderTick.value += 1;
  if (unmounted || pauseReasons.size || prefersReducedMotion.value || heroSlides.value.length < 2) return;
  sliderRunning.value = true;
  sliderInterval = setInterval(() => {
    currentSlide.value = (currentSlide.value + 1) % heroSlides.value.length;
  }, HERO_SLIDE_INTERVAL_MS);
}

// ปัดเปลี่ยนสไลด์บนจอสัมผัส — นับเฉพาะการปัดแนวนอนที่ชัดเจน การเลื่อนหน้าขึ้นลงไม่นับ
let touchStartX = null;
let touchStartY = null;

function onHeroTouchStart(e) {
  const t = e.changedTouches[0];
  touchStartX = t.clientX;
  touchStartY = t.clientY;
}

function onHeroTouchEnd(e) {
  if (touchStartX === null) return;
  const t = e.changedTouches[0];
  const dx = t.clientX - touchStartX;
  const dy = t.clientY - touchStartY;
  touchStartX = null;
  if (Math.abs(dx) < 50 || Math.abs(dx) < Math.abs(dy) * 1.5) return;
  goSlide(currentSlide.value + (dx < 0 ? 1 : -1));
}

// ข้อมูลโหลดเสร็จทีละก้อน (รูปสไลด์ แล้วทริปแนะนำ) — ถ้าตัวจับเวลาเดินอยู่แล้วก็ปล่อยให้เดินต่อ
// เคยเริ่มนับใหม่ทุกครั้ง สไลด์แรกเลยค้างราว 12 วินาทีแทนที่จะเป็นรอบปกติ
function startSliderIfIdle() {
  if (!sliderInterval) restartSlider();
}

function pauseFor(reason) {
  pauseReasons.add(reason);
  clearInterval(sliderInterval);
  sliderInterval = null;
  sliderRunning.value = false;
}

function resumeFrom(reason) {
  if (!pauseReasons.delete(reason)) return;
  restartSlider();
}

// เฉพาะเมาส์จริง — การแตะบนมือถือส่ง pointerenter โดยไม่มี pointerleave ตามมา สไลด์จะค้างไปเลย
function onActionsPointer(e, entering) {
  if (e.pointerType !== 'mouse') return;
  if (entering) pauseFor('hover');
  else resumeFrom('hover');
}

// หยุดตอนไล่ปุ่มด้วยคีย์บอร์ดเท่านั้น (:focus-visible) — คลิกลูกศรด้วยเมาส์ไม่นับ
function onHeroFocusIn(e) {
  if (e.target instanceof Element && e.target.matches(':focus-visible')) pauseFor('focus');
}

function onHeroFocusOut(e) {
  if (!e.currentTarget.contains(e.relatedTarget)) resumeFrom('focus');
}

// ทริปทั้งหมดที่ส่งให้แถบค้นหาบนฮีโร่ (แถบนั้นดูแลรอบเดินทางของตัวเอง)
const allTrips = ref([]);

const statsSection = ref(null);
const isVisible = ref(false);

// ตัวเลขทั้งหมดนี้คำนวณจริงจากรอบที่เดินทางจบแล้ว (ดู CommunityStatsService)
// ไม่ใช่ตัวเลขโฆษณา — ค่า target เริ่มต้นเป็น 0 แล้วเติมจาก /stats
const statItems = ref([
  {
    icon: 'footprint',
    target: 0,
    displayValue: '0',
    suffix: $t('กม.'),
    label: $t('ระยะทางที่ชุมชนเราเดินสะสม'),
    context: '',
  },
  {
    icon: 'landscape',
    target: 0,
    displayValue: '0',
    suffix: $t('ม.'),
    label: $t('ความสูงที่ไต่ขึ้นไปรวมกัน'),
    context: '',
  },
  {
    icon: 'groups',
    target: 0,
    displayValue: '0',
    suffix: $t('คน'),
    label: $t('นักเดินทางที่ไปกับเราจริง'),
    context: '',
  },
  {
    icon: 'star',
    target: 0,
    displayValue: '0.0',
    suffix: '/5',
    label: $t('คะแนนจากคนที่เดินทางแล้ว'),
    context: '',
  },
]);

/**
 * โชว์เฉพาะสถิติที่มีข้อมูลจริง — ถ้ายังไม่มีรอบที่เดินทางจบ หรือทริปยังไม่ได้กรอก
 * ระยะทาง/ความสูง การ์ดนั้นจะหายไปแทนที่จะขึ้นเลข 0 ให้ดูเหมือนเว็บพัง
 */
const visibleStats = computed(() => statItems.value.filter((s) => s.target > 0));

const statsGridColsClass = computed(() => {
  const n = visibleStats.value.length;
  if (n <= 2) return 'lg:grid-cols-2 max-w-3xl mx-auto';
  if (n === 3) return 'lg:grid-cols-3';
  return 'lg:grid-cols-4';
});

const animateStats = () => {
  visibleStats.value.forEach((stat) => {
    const duration = 2000; // ms
    const startTime = performance.now();
    const frame = (now) => {
      const progress = Math.min((now - startTime) / duration, 1);
      const easeProgress = 1 - Math.pow(1 - progress, 3); // easeOutCubic
      
      const current = easeProgress * stat.target;
      
      if (typeof stat.target === 'number' && stat.target % 1 !== 0) {
        stat.displayValue = current.toFixed(1);
      } else {
        stat.displayValue = Math.floor(current).toLocaleString();
      }

      if (progress < 1) {
        requestAnimationFrame(frame);
      } else {
        // Final values for perfection
        stat.displayValue = stat.target % 1 !== 0 
          ? stat.target.toFixed(1) 
          : stat.target.toLocaleString();
      }
    };
    requestAnimationFrame(frame);
  });
};

const reviews = ref([]);

// รูป/วิดีโอบนการ์ดรีวิว: โชว์ 4 ช่อง ช่องสุดท้ายบอก +N ที่เหลือ
const REVIEW_MEDIA_PREVIEW = 4;
const reviewLightbox = ref(null);
function openReviewMedia(review, index) {
  reviewLightbox.value = { items: review.media, index, author: review.user_name };
}

// Duplicate the list so the marquee can loop seamlessly; with very few
// reviews we repeat more times to keep the track wide enough to fill the screen.
const marqueeReviews = computed(() => {
  const list = reviews.value;
  if (!list.length) return [];
  const repeats = list.length < 4 ? 4 : 2;
  return Array.from({ length: repeats }, () => list).flat();
});

// Scale the scroll duration to the number of cards so speed stays consistent.
const marqueeDuration = computed(() => Math.max(30, reviews.value.length * 8));

const trustItems = [
  {
    image: '/images/travel_safety.webp',
    title: $t('ความปลอดภัยมาก่อน'),
    desc: $t('ตรวจสภาพรถและอุปกรณ์ก่อนออกเดินทางทุกรอบ พร้อมปุ่มแจ้งเหตุฉุกเฉินที่ถึงทีมงานทันที'),
  },
  {
    // เคยเขียนว่า 24/7 ทั้งที่หน้าติดต่อกับหน้าชำระเงินบอกเวลาทำการไว้ชัดเจน —
    // คำโฆษณาที่เว็บตัวเองแย้งสองหน้าถัดมา ทำให้ที่เหลือพลอยไม่น่าเชื่อไปด้วย
    image: '/images/247_support.webp',
    title: $t('มีทีมงานอยู่ด้วยตลอดทริป'),
    desc: $t('ทีมงานดูแลตั้งแต่ก่อนออกเดินทางจนกลับถึงบ้าน สอบถามก่อนเดินทางได้{supportHours} ส่วนวันเดินทางติดต่อทีมงานได้ตลอดทริป', { supportHours: supportHours() }),
  },
  {
    image: '/images/nature_travel.webp',
    title: $t('ท่องเที่ยวสายอนุรักษ์'),
    desc: $t('ทุกทริปของเรามุ่งเน้นความยั่งยืน สนับสนุนชุมชนท้องถิ่นและอนุรักษ์ธรรมชาติอย่างจริงจัง'),
  },
  {
    // "จ่ายครั้งเดียวจบ" ขัดกับตัวสินค้าเอง — มีทั้งจุดรับที่ราคาต่างกัน
    // ประเภทรถ อุปกรณ์เช่า และการผ่อน/แบ่งจ่าย สิ่งที่เรารับปากได้จริงคือ
    // เห็นยอดสุทธิครบก่อนกดจ่าย ไม่ใช่ว่ามีค่าใช้จ่ายก้อนเดียว
    image: '/images/nohidden_show.webp',
    title: $t('เห็นยอดสุทธิก่อนจ่าย'),
    desc: $t('ค่าจุดขึ้นรถ ประเภทรถ และของเช่า คิดแยกให้เห็นทีละรายการ แล้วสรุปยอดสุทธิให้ดูก่อนกดชำระเงินเสมอ'),
  },
];

let unmounted = false;

onUnmounted(() => {
  unmounted = true;
  clearInterval(sliderInterval);
});

onMounted(async () => {
  if (typeof window !== 'undefined') {
    prefersReducedMotion.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  }

  // Hero slides load alongside everything else (they used to hold the whole page
  // back by one round trip); keep the static fallback if the API returns empty.
  (async () => {
    if (shellHeroImages) {
      // ได้รูปจริงมากับ HTML แล้ว ไม่ต้องถามซ้ำ
      startSliderIfIdle();
      return;
    }
    try {
      const heroRes = await api.get('/hero-slides');
      const apiSlides = (heroRes.data.data ?? heroRes.data) || [];
      if (apiSlides.length) {
        heroImages.value = apiSlides.map((s) => s.image_url);
      }
    } catch {
      // keep static fallback
    }

    // ออกจากหน้าไปก่อนรูปมา — restartSlider เช็ค unmounted ให้แล้ว
    startSliderIfIdle();
  })();

  // ทริปแนะนำ: มากับ shell แล้วก็วาดเลย (สไลด์ทริปอยู่ตั้งแต่ render แรก) แค่รอรูปย่อของรายการด้านขวา
  // ไม่มีก็ถามแยก ไม่รอ /trips ชุด 100 ทริปที่ช้ากว่ามาก (เคยอยู่ใน Promise.all เดียวกัน)
  (async () => {
    if (featuredSettled.value) {
      startSliderIfIdle();
      await preloadImages(railThumbUrls(featuredTrips.value));
      if (!unmounted) railReady.value = true;
      if (Date.now() - knownFeaturedAt < FEATURED_FRESH_MS) return;
      try {
        const featuredRes = await api.get('/trips/featured');
        knownFeatured = featuredRes.data.data || [];
        knownFeaturedAt = Date.now();
        if (!unmounted) featuredTrips.value = knownFeatured;
      } catch {
        // ใช้ชุดเดิมต่อ
      }
      return;
    }

    let trips = [];
    try {
      const featuredRes = await api.get('/trips/featured');
      trips = featuredRes.data.data || [];
      knownFeatured = trips;
      knownFeaturedAt = Date.now();
      await preloadImages(railThumbUrls(trips));
    } catch {
      // ไม่มีทริปแนะนำ = ใช้สไลด์แบรนด์จากรูปสไลด์ต่อ
    }
    if (unmounted) return;
    featuredTrips.value = trips;
    featuredSettled.value = true;
    railReady.value = true;
    startSliderIfIdle();
  })();

  try {
    const [reviewsRes, statsRes, allTripsRes, categoriesRes] = await Promise.all([
      api.get('/reviews', { params: { per_page: 30 } }),
      api.get('/stats'),
      api.get('/trips', { params: { per_page: 100 } }),
      useCategoriesStore().fetchCategories(),
    ]);
    // ชุดเดียว 100 ทริป (เรียงตามความนิยม) ป้อนทุก section: ตารางรอบ แท็บแพ็กเกจ ปลายทาง และช่องค้นหา
    allTrips.value = allTripsRes.data.data || [];
    reviews.value = (reviewsRes.data.data || []).map((r) => ({ ...r, media: reviewMedia(r) }));
    tripCategories.value = categoriesRes || [];
    
    // Update stats — ใช้สถิติจริงของชุมชน (ระยะทาง/ความสูงสะสม) แทนตัวเลขโฆษณา
    if (statsRes.data?.data) {
      const s = statsRes.data.data;
      const c = s.community || {};

      statItems.value[0].target = Math.round(c.total_distance_km || 0);
      statItems.value[0].context = c.rounds_completed
        ? $t('จาก {toLocaleString} รอบที่เดินทางจบแล้ว', { toLocaleString: c.rounds_completed.toLocaleString() })
        : '';

      statItems.value[1].target = c.total_elevation_gain_m || 0;
      statItems.value[1].context = c.highlights?.inthanon_multiple
        ? $t('เท่ากับปีนดอยอินทนนท์ {toLocaleString} รอบ', { toLocaleString: c.highlights.inthanon_multiple.toLocaleString() })
        : '';

      statItems.value[2].target = c.travellers_count || 0;
      statItems.value[2].context = c.regions_count
        ? $t('ไปมาแล้ว {regions_count} ภูมิภาคทั่วไทย', { regions_count: c.regions_count })
        : '';

      // avg_rating เป็น 5.0 by default แม้ยังไม่มีรีวิว — อย่าโชว์คะแนนที่ไม่มีใครให้
      statItems.value[3].target = c.reviews_count ? s.avg_rating : 0;
      statItems.value[3].context = c.reviews_count
        ? $t('จาก {toLocaleString} รีวิวของคนที่เดินทางจริง', { toLocaleString: c.reviews_count.toLocaleString() })
        : '';

      brandStats.value = {
        travellers: Number(c.travellers_count) || 0,
        rating: Number(s.avg_rating) || 0,
        reviews: Number(c.reviews_count) || 0,
      };
    }

    // รอให้การ์ดสถิติ render ตาม v-if ก่อนค่อยผูก observer
    await nextTick();

    // Set up IntersectionObserver
    const observer = new IntersectionObserver((entries) => {
      if (entries[0].isIntersecting && !isVisible.value) {
        isVisible.value = true;
        animateStats();
      }
    }, { threshold: 0.2 });

    if (statsSection.value) {
      observer.observe(statsSection.value);
    }

    // Reveal animation observer
    const revealObserver = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-visible')
            revealObserver.unobserve(entry.target)
          }
        })
      },
      { threshold: 0.1, rootMargin: "0px 0px -50px 0px" }
    )
    document.querySelectorAll('.reveal-section').forEach((el) => revealObserver.observe(el))
  } catch (e) {
    console.error('Failed to load home data', e);
  } finally {
    loading.value = false;
  }
});
</script>

<style scoped>
/* Hero carousel */
.hero-slide {
  opacity: 0;
  visibility: hidden;
  transition: opacity 0.9s ease, visibility 0s linear 0.9s;
  z-index: 0;
}
.hero-slide--active {
  opacity: 1;
  visibility: visible;
  transition: opacity 0.9s ease, visibility 0s;
  z-index: 1;
}
.hero-slide-img {
  transform: scale(1.04);
  transition: transform 7s ease-out;
}
.hero-slide--active .hero-slide-img {
  transform: scale(1);
}

.hero-title {
  text-shadow: 0 2px 18px rgba(0, 0, 0, 0.35);
}
.hero-subtitle,
.hero-kicker {
  text-shadow: 0 1px 10px rgba(0, 0, 0, 0.35);
}

/* ข้อความในสไลด์ที่เพิ่งขึ้นมาไล่เข้าทีละบรรทัด */
.hero-slide--active .hero-kicker,
.hero-slide--active .hero-title,
.hero-slide--active .hero-subtitle,
.hero-slide--active .hero-meta,
.hero-slide--active .hero-actions {
  animation: fadeUp 0.8s cubic-bezier(0.16, 1, 0.3, 1) both;
}
.hero-slide--active .hero-title { animation-delay: 0.08s; }
.hero-slide--active .hero-subtitle { animation-delay: 0.16s; }
.hero-slide--active .hero-meta { animation-delay: 0.2s; }
.hero-slide--active .hero-actions { animation-delay: 0.28s; }

.hero-meta {
  text-shadow: 0 1px 10px rgba(0, 0, 0, 0.35);
}

/* ป้าย "ทริปแนะนำ" */
.hero-badge {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.3rem 0.75rem 0.3rem 0.55rem;
  border-radius: 9999px;
  background-color: var(--color-accent);
  color: #fff;
  font-size: 12.5px;
  font-weight: 700;
  text-shadow: none;
}

/* ชิปโปร่งบนภาพ — รอบเดินทาง และจุดเด่นของแบรนด์ */
.hero-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.35rem 0.8rem;
  border-radius: 9999px;
  border: 1px solid rgba(255, 255, 255, 0.28);
  background-color: rgba(255, 255, 255, 0.12);
  backdrop-filter: blur(6px);
  -webkit-backdrop-filter: blur(6px);
  color: #fff;
  font-size: 13px;
  font-weight: 600;
  text-shadow: none;
  white-space: nowrap;
}

.hero-price {
  text-shadow: 0 1px 10px rgba(0, 0, 0, 0.35);
}

/* แถวรูปเล็กจากทริป */
.hero-slide--active .hero-photos {
  animation: fadeUp 0.8s cubic-bezier(0.16, 1, 0.3, 1) 0.36s both;
}
.hero-photo {
  position: relative;
  display: block;
  width: 4.5rem;
  height: 3.25rem;
  border-radius: 0.6rem;
  overflow: hidden;
  border: 1.5px solid rgba(255, 255, 255, 0.55);
  background-color: rgba(255, 255, 255, 0.12);
  transition: transform 0.2s ease, border-color 0.2s ease;
}
.hero-photo img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.hero-photos:hover .hero-photo {
  border-color: #fff;
}
.hero-photo:hover {
  transform: translateY(-2px);
}
.hero-photo-more {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  background-color: rgba(0, 0, 0, 0.5);
  color: #fff;
  font-size: 14px;
  font-weight: 700;
}
@media (min-width: 1024px) {
  .hero-photo { width: 5rem; height: 3.6rem; }
}

/* รายการสไลด์ด้านขวา */
.hero-rail {
  width: 19rem;
  padding: 0.75rem;
  border-radius: 1.25rem;
  border: 1px solid rgba(255, 255, 255, 0.16);
  background-color: rgba(10, 24, 18, 0.38);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  /* มาทีหลังสไลด์แรกเสมอ (รอ /trips/featured) — จางเข้าแทนการโผล่ขึ้นทันที */
  animation: heroRailIn 0.5s ease both;
}
@keyframes heroRailIn {
  from { opacity: 0; transform: translateX(12px); }
  to { opacity: 1; transform: none; }
}
@media (prefers-reduced-motion: reduce) {
  .hero-rail { animation: none; }
}
.hero-rail-item {
  position: relative;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  width: 100%;
  padding: 0.45rem;
  border-radius: 0.85rem;
  overflow: hidden;
  opacity: 0.72;
  transition: background-color 0.2s ease, opacity 0.2s ease;
}
.hero-rail-item + .hero-rail-item {
  margin-top: 0.15rem;
}
.hero-rail-item:hover {
  opacity: 1;
  background-color: rgba(255, 255, 255, 0.08);
}
.hero-rail-item--active {
  opacity: 1;
  background-color: rgba(255, 255, 255, 0.14);
}
.hero-rail-item:focus-visible {
  outline: 2px solid rgba(255, 255, 255, 0.7);
  outline-offset: -2px;
}
.hero-rail-thumb {
  width: 3rem;
  height: 3rem;
  flex-shrink: 0;
  border-radius: 0.6rem;
  object-fit: cover;
  background-color: rgba(255, 255, 255, 0.12);
}
.hero-rail-progress {
  position: absolute;
  left: 0.45rem;
  right: 0.45rem;
  bottom: 0.2rem;
  height: 3px;
  border-radius: 9999px;
  background-color: rgba(255, 255, 255, 0.18);
  overflow: hidden;
}
.hero-rail-progress-bar {
  display: block;
  height: 100%;
  width: 100%;
  border-radius: inherit;
  background-color: var(--color-accent-light);
  opacity: 0.45;
}
.hero-rail-progress-bar--running {
  opacity: 1;
  animation-name: heroRailProgress;
  animation-timing-function: linear;
  animation-fill-mode: both;
}
@keyframes heroRailProgress {
  from { width: 0; }
  to { width: 100%; }
}

.hero-cta {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.65rem 1rem 0.65rem 1.4rem;
  border-radius: 9999px;
  background-color: var(--color-accent);
  color: #fff;
  font-size: 15.5px;
  font-weight: 700;
  transition: background-color 0.2s ease;
}
.hero-cta:hover {
  background-color: var(--color-accent-mid);
}
.hero-cta--ghost {
  padding: 0.65rem 1.4rem;
  background-color: rgba(255, 255, 255, 0.12);
  border: 1px solid rgba(255, 255, 255, 0.55);
}
.hero-cta--ghost:hover {
  background-color: rgba(255, 255, 255, 0.22);
}
.hero-cta:focus-visible,
.hero-arrow:focus-visible,
.hero-dot:focus-visible {
  outline: 3px solid rgba(255, 255, 255, 0.7);
  outline-offset: 2px;
}

.hero-arrow {
  position: absolute;
  top: 50%;
  z-index: 20;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 3rem;
  height: 4rem;
  transform: translateY(-50%);
  color: rgba(255, 255, 255, 0.85);
  transition: color 0.2s ease, transform 0.2s ease;
}
.hero-arrow:hover {
  color: #fff;
}
@media (max-width: 639px) {
  .hero-arrow { display: none; }
}

.hero-dot {
  width: 0.875rem;
  height: 0.875rem;
  border-radius: 9999px;
  border: 2px solid #fff;
  background-color: transparent;
  transition: background-color 0.2s ease, transform 0.2s ease;
}
.hero-dot:hover {
  transform: scale(1.15);
}
.hero-dot--active {
  background-color: #fff;
}

@media (prefers-reduced-motion: reduce) {
  .hero-slide,
  .hero-slide--active,
  .hero-slide-img {
    transition: none;
  }
  .hero-slide--active .hero-kicker,
  .hero-slide--active .hero-title,
  .hero-slide--active .hero-subtitle,
  .hero-slide--active .hero-meta,
  .hero-slide--active .hero-actions,
  .hero-slide--active .hero-photos,
  .hero-rail-progress-bar--running {
    animation: none;
  }
}

@keyframes fadeUp {
  from { opacity: 0; transform: translateY(40px); }
  to   { opacity: 1; transform: translateY(0); }
}

@keyframes subtle-zoom {
  from { transform: scale(1); }
  to   { transform: scale(1.1); }
}

/* Reveal on scroll */
.reveal-section {
  opacity: 0;
  transform: translateY(40px);
  transition: opacity 1s cubic-bezier(0.16, 1, 0.3, 1), transform 1s cubic-bezier(0.16, 1, 0.3, 1);
}

.reveal-section.is-visible {
  opacity: 1;
  transform: translateY(0);
}

/* Scroll indicator dot */
.scroll-dot {
  animation: scrollBounce 2s ease-in-out infinite;
}

@keyframes scrollBounce {
  0%, 100% { transform: translateY(0); opacity: 1; }
  50%      { transform: translateY(12px); opacity: 0.3; }
}

/* Reviews marquee */
.reviews-marquee {
  position: relative;
  width: 100%;
  overflow: hidden;
  -webkit-mask-image: linear-gradient(to right, transparent, #000 6%, #000 94%, transparent);
  mask-image: linear-gradient(to right, transparent, #000 6%, #000 94%, transparent);
}

.reviews-marquee__track {
  display: flex;
  gap: 2rem;
  width: max-content;
  padding: 1rem 1rem;
  animation: reviewsScroll var(--marquee-duration, 40s) linear infinite;
  will-change: transform;
}

/* Loop seamlessly: the list is rendered twice, so shifting by half the
   track width lands exactly on the duplicate's start. */
@keyframes reviewsScroll {
  from { transform: translateX(0); }
  to   { transform: translateX(-50%); }
}

/* Pause when the user hovers, so they can read a card */
.reviews-marquee.group:hover .reviews-marquee__track {
  animation-play-state: paused;
}

.review-media-thumb:focus-visible {
  outline: 2px solid var(--color-accent);
  outline-offset: 2px;
}

.reviews-marquee__card {
  flex: 0 0 auto;
  width: 360px;
  max-width: 85vw;
}

@media (prefers-reduced-motion: reduce) {
  .reviews-marquee__track {
    animation: none;
    flex-wrap: wrap;
    justify-content: center;
    width: 100%;
  }
  .reviews-marquee {
    -webkit-mask-image: none;
    mask-image: none;
  }
}

/* Category rail (slider when > 4 categories) */
.cat-rail {
  scrollbar-width: none;
  -ms-overflow-style: none;
  scroll-padding: 0 0.25rem;
}
.cat-rail::-webkit-scrollbar {
  display: none;
}

.cat-nav {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  z-index: 20;
  display: none;
  align-items: center;
  justify-content: center;
  width: 48px;
  height: 48px;
  border-radius: 9999px;
  background: white;
  color: var(--color-text-dark);
  box-shadow: 0 12px 30px rgba(0, 0, 0, 0.18);
  border: 1px solid rgba(0, 0, 0, 0.05);
  cursor: pointer;
  transition: transform 0.25s ease, box-shadow 0.25s ease, background 0.25s ease;
}
.cat-nav:hover {
  background: var(--color-accent);
  color: white;
  box-shadow: 0 16px 36px rgba(45, 122, 79, 0.35);
}
.cat-nav:active {
  transform: translateY(-50%) scale(0.92);
}
@media (min-width: 768px) {
  .cat-nav {
    display: flex;
  }
}

/* Line clamp */
.line-clamp-2 {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

/* Date picker customization */
input[type="date"]::-webkit-calendar-picker-indicator {
  opacity: 0;
  position: absolute;
  width: 100%;
  height: 100%;
  cursor: pointer;
}
input[type="date"] {
  position: relative;
}

/* Respect reduced motion */
@media (prefers-reduced-motion: reduce) {
  .hero-slide,
  .hero-slide-img,
  .hero-content,
  .hero-trust,
  .search-bar,
  .scroll-dot,
  .animate-ping,
  .animate-spin {
    animation: none !important;
    transition: none !important;
    opacity: 1 !important;
    transform: none !important;
  }
}

/* ── แผงค้นหา + ทางลัด ───────────────────────────────────────── */
.home-search {
  max-width: none;
}
.shortcut {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
  padding: 0.5rem 0.25rem;
  border-radius: 0.75rem;
  text-align: center;
  transition: background-color 0.2s ease;
}
.shortcut:hover {
  background-color: var(--color-sand);
}
.shortcut-ico {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 3rem;
  height: 3rem;
  border-radius: 9999px;
  border: 1.5px solid color-mix(in srgb, var(--color-accent) 30%, transparent);
  background-color: var(--color-accent-tint);
  color: var(--color-accent);
  transition: background-color 0.2s ease, color 0.2s ease, border-color 0.2s ease;
}
.shortcut:hover .shortcut-ico {
  background-color: var(--color-accent);
  border-color: var(--color-accent);
  color: #fff;
}
.shortcut-label {
  font-size: 13px;
  font-weight: 700;
  line-height: 1.25;
  color: var(--color-text-dark);
}
@media (min-width: 768px) {
  .shortcut-ico { width: 3.5rem; height: 3.5rem; }
  .shortcut-label { font-size: 14.5px; }
}

/* พื้นรอบแผงเป็นเทาอ่อนของหน้า แผงเป็นขาวล้วน — การ์ดสว่างกว่าพื้นจึงดูลอยขึ้นมาเอง
   (เคยกลับกัน: แผง #FAFAFA บนพื้น #FFF ดูหม่นเหมือนมีคราบ) และเว้นระยะก่อนแถบความมั่นใจ */
.home-panel-wrap {
  display: flow-root;
  background-color: var(--color-sand);
  padding-bottom: 2rem;
}
@media (min-width: 768px) {
  .home-panel-wrap { padding-bottom: 2.5rem; }
}

/* ── การ์ดทางเลือกปิดท้าย ───────────────────────────────────── */
.help-card {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 1.25rem;
  border-radius: 0.875rem;
  border: 1px solid var(--color-sand-dark);
  background-color: #fff;
  transition: border-color 0.2s ease, background-color 0.2s ease;
}
.help-card:hover {
  border-color: color-mix(in srgb, var(--color-accent) 40%, transparent);
  background-color: color-mix(in srgb, var(--color-accent-tint) 50%, #fff);
}
.help-ico {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 3.25rem;
  height: 3.25rem;
  flex-shrink: 0;
  border-radius: 9999px;
  background-color: var(--color-accent-tint);
  color: var(--color-accent);
}
.help-ico--line {
  background-color: #06c755;
  color: #fff;
}
.help-ico i {
  font-size: 24px;
  line-height: 1;
}
</style>
