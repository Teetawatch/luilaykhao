<template>
  <div class="booking-page min-h-screen bg-gray-50/50">

    <!-- Loading -->
    <div v-if="loading" class="flex items-center justify-center min-h-screen">
      <div class="flex flex-col items-center gap-4">
        <div class="w-12 h-12 rounded-full border-4 border-accent/15 border-t-accent animate-spin"></div>
        <p class="text-sm text-gray-500 font-medium animate-pulse">{{ $t('กำลังโหลดข้อมูล...') }}</p>
      </div>
    </div>

    <!-- pb บนมือถือต้องสูงกว่าแถบล่างที่ fixed อยู่ ไม่งั้นปุ่ม/ช่องท้ายหน้าโดนบัง -->
    <div v-else-if="schedule" class="pt-6 pb-18 sm:pb-36 lg:pb-24 px-4 md:px-8 max-w-screen-xl mx-auto">

      <!-- Breadcrumb — กลับไปหน้าทริปเดิมได้ ไม่ใช่เด้งไปหน้ารวมทริป -->
      <nav class="text-sm text-gray-500 mb-6 flex items-center gap-2 bg-white px-4 py-3 rounded-2xl border border-gray-100 w-fit max-w-full min-w-0">
        <router-link to="/trips" class="shrink-0 hover:text-accent transition-colors flex items-center gap-1.5 font-medium">
          <span class="material-symbols-rounded text-[18px]" style="font-variation-settings:'FILL' 0,'wght' 400">explore</span>
          <span class="hidden sm:inline">{{ $t('กิจกรรม') }}</span>
        </router-link>
        <template v-if="schedule.trip?.slug">
          <span class="material-symbols-rounded shrink-0 text-gray-300 text-[20px]">chevron_right</span>
          <router-link :to="`/trips/${schedule.trip.slug}`" class="min-w-0 truncate hover:text-accent transition-colors font-medium">
            {{ schedule.trip.title }}
          </router-link>
        </template>
        <span class="material-symbols-rounded shrink-0 text-gray-300 text-[20px]">chevron_right</span>
        <span class="shrink-0 text-gray-700 font-bold bg-gray-100 px-3 py-1 rounded-full">{{ $t('จองกิจกรรม') }}</span>
      </nav>

      <!-- Trip strip — the trip is already chosen; this is a reminder, not a pitch -->
      <div class="mb-6 sm:mb-8 bg-white rounded-3xl border border-gray-100 p-4 md:p-5 flex items-start gap-4">
        <img v-if="schedule.trip?.cover_image"
          :src="schedule.trip.thumbnail_image || schedule.trip.cover_image" :alt="schedule.trip.title"
          class="w-16 h-16 md:w-20 md:h-20 rounded-2xl object-cover shrink-0" />
        <div class="min-w-0 flex-1">
          <h1 class="font-heavent text-lg md:text-2xl font-extrabold text-gray-900 leading-tight">
            {{ schedule.trip?.title }}
          </h1>
          <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-gray-600 font-medium">
            <span class="flex items-center gap-1.5">
              <span class="material-symbols-rounded text-gray-400 text-[18px]">calendar_month</span>
              {{ formatDate(schedule.departure_date) }}<template v-if="schedule.return_date !== schedule.departure_date"> — {{ formatDate(schedule.return_date) }}</template>
            </span>
            <span class="text-gray-200">·</span>
            <span class="flex items-center gap-1.5" :class="bookableSeats(schedule) < 3 ? 'text-gray-900 font-bold' : ''">
              <span class="material-symbols-rounded text-gray-400 text-[18px]">event_seat</span>
              <span v-if="isJoinTrip">{{ joinTripSeatLabel(schedule) }}</span>
              <span v-else>{{ $t('ว่าง {bookableSeats}/{total_seats} ที่นั่ง', { bookableSeats: bookableSeats(schedule), total_seats: schedule.total_seats }) }}</span>
            </span>
            <template v-if="isJoinTrip">
              <span class="text-gray-200">·</span>
              <span class="flex items-center gap-1.5">
                <span class="material-symbols-rounded text-gray-400 text-[18px]">confirmation_number</span>
                {{ $t('จอยทริป (ไปเจอกันที่จุดนัดพบ)') }}
              </span>
            </template>
            <template v-if="schedule.lodging">
              <span class="text-gray-200">·</span>
              <span class="flex items-center gap-1.5">
                <span class="material-symbols-rounded text-gray-400 text-[18px]">hotel</span>
                {{ schedule.lodging.label }}
              </span>
            </template>
            <template v-if="schedule.trip?.meals">
              <span class="text-gray-200">·</span>
              <span class="flex items-center gap-1.5">
                <span class="material-symbols-rounded text-gray-400 text-[18px]">restaurant</span>
                {{ schedule.trip.meals.summary }}
              </span>
            </template>
            <template v-if="schedule.trip?.is_women_only">
              <span class="text-gray-200">·</span>
              <span class="flex items-center gap-1.5 text-pink-700">
                <span class="material-symbols-rounded text-pink-400 text-[18px]" style="font-variation-settings:'FILL' 1">female</span>
                {{ $t('รับเฉพาะผู้หญิง') }}
              </span>
            </template>
          </div>
        </div>
      </div>

      <!-- Progress Stepper -->
      <!-- บนมือถือป้ายขั้นตอนต้องตัดบรรทัดได้ — ถ้า nowrap ทริปเดินป่าที่มี 4 ขั้น
           จะกว้างเกินจอแล้วหน้าเลื่อนซ้ายขวาได้ -->
      <div class="flex justify-center mb-6 sm:mb-8 md:mb-12">
        <div class="flex items-center w-full max-w-3xl relative">
          <template v-for="(s, i) in steps" :key="i">
            <div class="flex flex-col items-center flex-1 min-w-0 relative z-10">
              <!-- Step Circle -->
              <div class="w-9 h-9 md:w-11 md:h-11 rounded-2xl flex items-center justify-center mb-2.5 transition-all duration-500"
                :class="step > i
                  ? 'bg-accent text-white'
                  : step === i
                    ? 'bg-accent-mid text-white ring-4 ring-accent/20 scale-110'
                    : 'bg-white border-2 border-gray-200 text-gray-500'">
                <span v-if="step > i" class="material-symbols-rounded text-xl md:text-[22px]" style="font-variation-settings:'FILL' 1,'wght' 600">check</span>
                <span v-else class="text-sm md:text-base font-bold">{{ i + 1 }}</span>
              </div>
              <!-- Step Label -->
              <span class="text-[11px] sm:text-xs md:text-sm leading-tight font-bold text-center transition-colors duration-300 sm:whitespace-nowrap"
                :class="step === i ? 'text-accent' : step > i ? 'text-accent' : 'text-gray-500'">
                {{ s }}
              </span>
            </div>
            <!-- Progress Line -->
            <div v-if="i < steps.length - 1" class="h-1 flex-1 min-w-3 mx-1 sm:mx-2 mb-6 sm:mb-8 transition-all duration-700 rounded-full bg-gray-100 overflow-hidden">
              <div class="h-full bg-accent transition-all duration-700 ease-out" 
                   :style="{ width: step > i ? '100%' : '0%' }"></div>
            </div>
          </template>
        </div>
      </div>

      <!-- Step: Pickup Picker (before seat map / passenger info) — rounds with a pickup step, see hasPickupStep -->
      <div v-if="isTrekking && step === 0" class="grid grid-cols-1 lg:grid-cols-12 gap-6 sm:gap-8 items-start">
        <div class="lg:col-span-7 xl:col-span-8"> 
          <VehicleOptionPicker :options="vehicleOptions" v-model="selectedVehicleOptionId" />
          <div class="mb-6 sm:mb-8 bg-white p-6 md:p-8 rounded-3xl border border-gray-100">
            <div class="flex items-center gap-3 mb-2">
              <div class="w-8 h-8 rounded-full bg-accent/10 text-accent flex items-center justify-center">
                <span class="material-symbols-rounded text-lg">location_on</span>
              </div>
              <h2 class="text-2xl font-bold text-gray-900">{{ $t('เลือกจุดขึ้นรถของคุณ') }}</h2>
            </div>
            <p class="text-gray-500">{{ $t('กรุณาเลือกจุดนัดพบที่สะดวกที่สุดสำหรับการเดินทางของคุณ') }}</p>
            <!-- กติการถรอที่จุดรับได้ไม่เกิน N นาที (config/legal.php ↔ POLICY) -->
            <p v-if="showPickupWaitRule" class="mt-4 flex items-start gap-2 rounded-2xl bg-amber-50 border border-amber-100 px-4 py-3 text-sm font-semibold text-amber-900 leading-relaxed">
              <span class="material-symbols-rounded text-amber-600 text-[18px] shrink-0 mt-0.5">timer</span>
              <span>{{ pickupWaitRuleText }}</span>
            </p>
          </div>

          <div v-if="!pickupPoints.length" class="flex flex-col items-center justify-center py-12 sm:py-20 text-gray-500 bg-white rounded-3xl border border-gray-100">
            <div class="w-20 h-20 rounded-full bg-gray-50 flex items-center justify-center mb-4">
              <span class="material-symbols-rounded text-6xl text-gray-300" style="font-variation-settings:'FILL' 0,'wght' 300">map</span>
            </div>
            <template v-if="hotelTrip">
              <p class="text-lg font-bold text-gray-600">{{ $t('รับที่โรงแรมของคุณ') }}</p>
              <p class="text-sm text-gray-500 mt-1 text-center px-4">{{ $t('ค้นชื่อโรงแรมหรือปักหมุดที่พัก ทีมงานจะไปรับถึงหน้าที่พัก') }}</p>
            </template>
            <template v-else>
              <p class="text-lg font-bold text-gray-600">{{ $t('ยังไม่ได้กำหนดจุดรับผู้เดินทาง') }}</p>
              <p class="text-sm text-gray-500 mt-1">{{ $t('ปักหมุดจุดที่สะดวก แล้วจองได้ทันที ไม่มีค่าบริการเพิ่ม') }}</p>
            </template>

            <div v-if="customPickup" class="mt-5 w-full max-w-sm p-4 rounded-2xl border-2 border-amber-300 bg-amber-50/40 text-left">
              <p class="text-[11px] font-bold text-amber-700 uppercase tracking-wider mb-0.5">{{ hotelTrip ? $t('ที่พักที่ให้ไปรับ') : $t('จุดรับที่ปักหมุดเอง') }}</p>
              <p class="font-bold text-gray-900 leading-tight">{{ customPickup.label }}</p>
              <p v-if="customPickup.note" class="text-sm text-gray-500 mt-0.5">{{ customPickup.note }}</p>
              <p v-if="hotelZone" class="text-xs font-bold mt-1.5" :class="hotelZone.inside ? 'text-emerald-700' : 'text-amber-700'">
                {{ hotelZone.inside ? $t('อยู่ในเขตรับฟรี') : $t('นอกเขตรับฟรี · ค่ารับเพิ่ม ฿{fee} ต่อการจอง', { fee: hotelZone.fee.toLocaleString() }) }}
              </p>
              <div class="flex gap-3 mt-2">
                <button @click="openCustomPickup" class="text-xs font-bold text-accent hover:text-accent-mid">{{ $t('แก้ไขจุด') }}</button>
                <button @click="clearCustomPickup" class="text-xs font-bold text-gray-500 hover:text-red-500">{{ $t('เอาออก') }}</button>
              </div>
            </div>

            <div class="mt-6 flex flex-col sm:flex-row gap-3">
              <button @click="openCustomPickup" class="px-6 py-2 rounded-xl bg-amber-50 text-amber-700 font-bold hover:bg-amber-100 transition-all flex items-center gap-2">
                <span class="material-symbols-rounded text-[18px]">add_location_alt</span>
                {{ customPickup ? $t('แก้ไขจุดที่ปักหมุด') : hotelTrip ? $t('ค้นหา / ปักหมุดโรงแรม') : $t('ปักหมุดจุดรับเอง') }}
              </button>
              <button @click="skipRegionStep" :disabled="hotelPinMissing"
                class="px-6 py-2 rounded-xl bg-accent-tint text-accent font-bold hover:bg-accent/10 transition-all disabled:opacity-40 disabled:cursor-not-allowed">
                {{ $t('ดำเนินการต่อ') }}
              </button>
            </div>
          </div>

          <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-5">
            <div
              v-for="pt in pickupPoints" :key="pt.id"
              @click="selectRegion(pt)"
              class="group cursor-pointer p-6 rounded-[2rem] border-2 transition-all duration-300 relative overflow-hidden flex flex-col justify-between h-full"
              :class="selectedPickup?.id === pt.id
                ? 'border-accent bg-accent-tint/50 ring-4 ring-accent/10'
                : 'border-gray-100 bg-white hover:border-accent/30 hover:-translate-y-1'">

              <div v-if="pt.image_url" class="relative z-10 -mx-6 -mt-6 mb-4 h-36 overflow-hidden rounded-t-[2rem]">
                <img :src="pt.image_url" :alt="pt.pickup_location" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105" loading="lazy" />
                <div class="absolute inset-0 bg-gradient-to-t from-black/30 to-transparent"></div>
              </div>

              <div class="relative z-10">
                <div class="flex items-start justify-between mb-4">
                  <div class="flex flex-wrap gap-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-bold uppercase tracking-wider transition-colors"
                      :class="selectedPickup?.id === pt.id ? 'bg-accent text-white' : 'bg-gray-100 text-gray-600 group-hover:bg-accent-tint group-hover:text-accent'">
                      {{ pt.region_label }}
                    </span>
                    <span v-if="!pt.transit?.length && (pt.pickup_location.includes('BTS') || pt.pickup_location.includes('MRT'))" class="inline-flex items-center gap-1 px-2 py-1 rounded-full bg-blue-50 text-blue-700 text-[10px] font-bold border border-blue-100">
                      <span class="material-symbols-rounded text-[14px]">train</span> {{ $t('ใกล้รถไฟฟ้า') }}
                    </span>
                  </div>
                  
                  <div class="shrink-0">
                    <div v-if="selectedPickup?.id === pt.id" class="w-7 h-7 rounded-full bg-accent text-white flex items-center justify-center animate-in zoom-in duration-300">
                      <span class="material-symbols-rounded text-lg font-bold">check</span>
                    </div>
                    <div v-else class="w-7 h-7 rounded-full border-2 border-gray-200 group-hover:border-accent/40 transition-colors"></div>
                  </div>
                </div>

                <h3 class="font-bold text-gray-900 text-lg mb-1 group-hover:text-accent transition-colors">{{ pt.pickup_location }}</h3>
                <!-- นั่ง BTS/MRT มา — ลงสถานีไหน ทางออกไหน ช่วยเลือกจุดที่ใกล้ที่สุด -->
                <TransitStops v-if="pt.transit?.length" :stops="pt.transit" dense class="mt-2 mb-3" />
                
                <div v-if="pt.notes" class="flex items-center gap-2 text-gray-500 mb-4">
                  <span class="material-symbols-rounded text-[18px] text-accent">schedule</span>
                  <span class="text-sm font-medium">{{ pt.notes }}</span>
                </div>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 mt-auto pt-4 border-t border-gray-100/50 relative z-10">
                <a v-if="pt.map_url" :href="pt.map_url" target="_blank"
                  @click.stop
                  class="inline-flex items-center gap-1.5 text-xs font-bold text-gray-500 hover:text-accent transition-colors">
                  <span class="material-symbols-rounded text-[18px]">map</span>
                  {{ $t('ดูแผนที่') }}
                </a>
                <span v-if="pickupPricesVary" class="text-sm font-extrabold text-gray-900">{{ $t('฿{money}/คน', { money: Number(pt.price).toLocaleString() }) }}</span>
                <span class="text-xs font-bold text-gray-500 group-hover:text-gray-500 transition-colors">
                  {{ selectedPickup?.id === pt.id ? $t('เลือกไว้แล้ว') : $t('คลิกเพื่อเลือก') }}
                </span>
              </div>

            </div>
          </div>

          <!-- Custom pickup: ปักหมุดเอง (อยู่ในเส้นทางผ่านที่รับได้) -->
          <div class="mt-6">
            <div v-if="customPickup"
              class="p-5 rounded-[2rem] border-2 border-amber-300 bg-amber-50/40 flex items-start gap-4">
              <div class="w-10 h-10 rounded-full bg-amber-100 text-amber-600 flex items-center justify-center shrink-0">
                <span class="material-symbols-rounded">add_location_alt</span>
              </div>
              <div class="flex-1 min-w-0">
                <p class="text-[11px] font-bold text-amber-700 uppercase tracking-wider mb-0.5">{{ $t('จุดรับที่ปักหมุดเอง') }}</p>
                <p class="font-bold text-gray-900 leading-tight">{{ customPickup.label }}</p>
                <p v-if="customPickup.note" class="text-sm text-gray-500 mt-0.5">{{ customPickup.note }}</p>
                <p class="text-xs text-amber-700 mt-2 flex items-center gap-1">
                  <span class="material-symbols-rounded text-[15px]">info</span>
                  <span v-if="customPickupMatchesZone">
                    {{ $t('คิดราคาเท่าจุดรับ {pickup_location} ที่ใกล้หมุดที่สุด · ฿{toLocaleString} / คน', { pickup_location: nearestPickupPoint.pickup_location, toLocaleString: customPickupPrice.toLocaleString() }) }}
                  </span>
                  <span v-else>{{ $t('ใช้ราคาเดียวกับรอบเดินทาง · ฿{toLocaleString} / คน', { toLocaleString: customPickupPrice.toLocaleString() }) }}</span>
                </p>
                <div class="flex gap-3 mt-3">
                  <button @click="openCustomPickup" class="text-xs font-bold text-accent hover:text-accent-mid">{{ $t('แก้ไขจุด') }}</button>
                  <button @click="clearCustomPickup" class="text-xs font-bold text-gray-500 hover:text-red-500">{{ $t('เอาออก') }}</button>
                </div>
              </div>
            </div>

            <button v-else @click="openCustomPickup"
              class="w-full p-5 rounded-[2rem] border-2 border-dashed border-gray-200 hover:border-accent/50 hover:bg-accent-tint/50 transition-all flex items-center justify-center gap-3 text-gray-500 hover:text-accent font-bold">
              <span class="material-symbols-rounded">add_location_alt</span>
              {{ $t('ไม่มีจุดที่สะดวก? ปักหมุดจุดรับเอง') }}
            </button>
          </div>

          <!-- จุดรับที่แพงกว่าราคารอบ = มีรถวิ่งมารับถึงจุดขึ้นรถจุดแรก ให้เห็นว่าเป็นรถแบบไหน -->
          <div v-if="pickupHasSurcharge" class="mt-6">
            <PickupVehicleGuide :pax-count="passengers.length" has-surcharge />
          </div>

          <div class="mt-7 sm:mt-10 flex flex-col sm:flex-row gap-4 justify-between items-center bg-white p-6 rounded-[2rem] border border-gray-100">
            <button @click="$router.push('/trips')"
              class="w-full sm:w-auto flex items-center justify-center gap-2 text-gray-500 hover:text-gray-900 px-6 py-3 rounded-2xl font-bold transition-all">
              <span class="material-symbols-rounded text-[20px]">arrow_back</span>
              {{ $t('ยกเลิก') }}
            </button>
            
            <div class="flex flex-col sm:flex-row gap-3 w-full sm:w-auto">
              <button
                @click="confirmRegion"
                :disabled="(offersVehicleChoice && !selectedVehicleOptionId) || (!selectedPickup && !customPickup && pickupPoints.length > 0) || hotelPinMissing"
                class="w-full sm:w-auto bg-accent text-white px-7 sm:px-10 py-4 rounded-2xl font-bold text-lg hover:bg-accent-mid active:scale-95 transition-all duration-300 disabled:opacity-50 disabled:grayscale disabled:cursor-not-allowed group flex items-center justify-center gap-3">
                <span>{{ regionNextLabel }}</span>
                <span class="material-symbols-rounded transition-transform group-hover:translate-x-1">arrow_forward</span>
              </button>
            </div>
          </div>
          <p v-if="offersVehicleChoice && !selectedVehicleOptionId" class="text-center mt-4 text-sm text-gray-500 font-medium">
            {{ $t('เลือกประเภทรถก่อน จึงจะไปขั้นตอนถัดไปได้') }}
          </p>
          <p v-else-if="!selectedPickup && !customPickup && pickupPoints.length > 0" class="text-center mt-4 text-sm text-gray-500 font-medium">
            {{ $t('เลือกจุดขึ้นรถก่อน จึงจะไปขั้นตอนถัดไปได้') }}
          </p>
        </div>

        <!-- Sidebar region summary — ติดจอเฉพาะเดสก์ท็อป บนมือถือเป็นแค่การ์ดท้ายหน้า -->
        <aside class="lg:col-span-5 xl:col-span-4 lg:sticky lg:top-24 transition-all duration-300 z-30">
          <div class="bg-white rounded-[2rem] p-6 border border-gray-100 overflow-hidden relative">
            <h2 class="text-xl font-bold mb-6 flex items-center gap-2 text-gray-900">
              <span class="material-symbols-rounded text-accent">receipt_long</span>
              {{ $t('สรุปรายการจอง') }}
            </h2>
            
            <!-- Trip Basic Info -->
            <div class="mb-6 p-4 rounded-3xl bg-gray-50 border border-gray-100">
              <p class="text-[11px] font-bold text-accent uppercase tracking-[0.1em] mb-3">{{ $t('รายละเอียดทริป') }}</p>
              <div class="space-y-3">
                <div class="flex items-start gap-3">
                  <span class="material-symbols-rounded text-accent text-xl">calendar_today</span>
                  <div>
                    <p class="text-xs text-gray-500 font-medium">{{ $t('วันเดินทาง') }}</p>
                    <p class="text-sm font-bold text-gray-900">{{ formatDate(schedule.departure_date) }}</p>
                  </div>
                </div>
                <div v-if="selectedPickup" class="flex items-start gap-3 animate-in fade-in slide-in-from-left-2 duration-300">
                  <span class="material-symbols-rounded text-accent text-xl">location_on</span>
                  <div>
                    <p class="text-xs text-gray-500 font-medium">{{ $t('จุดขึ้นรถ') }}</p>
                    <p class="text-sm font-bold text-gray-900 leading-tight">{{ selectedPickup.pickup_location }}</p>
                    <p class="text-[11px] text-accent font-bold mt-1 bg-accent/10 px-2 py-0.5 rounded-full w-fit">{{ selectedPickup.region_label }}</p>
                    <TransitStops v-if="selectedPickup.transit?.length" :stops="selectedPickup.transit" dense class="mt-2" />
                    <img v-if="selectedPickup.image_url" :src="selectedPickup.image_url" :alt="selectedPickup.pickup_location" class="mt-2 w-full max-w-[220px] h-28 object-cover rounded-xl border border-gray-100" loading="lazy" />
                  </div>
                </div>
              </div>
            </div>

            <div class="space-y-4 bg-gray-50 rounded-3xl p-5 border border-gray-100">
              <div class="flex justify-between items-center text-sm">
                <span class="text-gray-500 font-medium">{{ $t('ราคาเริ่มต้น') }}</span>
                <span class="text-gray-900 font-bold">{{ $t('฿{Number}', { Number: Number(schedule.price).toLocaleString() }) }}</span>
              </div>
              <div v-if="Number(effectivePrice) !== Number(schedule.price)" class="flex justify-between items-center text-sm text-accent">
                <span class="font-medium">{{ $t('ส่วนต่างภูมิภาค') }}</span>
                <span class="font-bold">{{ Number(effectivePrice) > Number(schedule.price)
                  ? $t('+฿{v}', { v: (Number(effectivePrice) - Number(schedule.price)).toLocaleString() })
                  : $t('-฿{toLocaleString}', { toLocaleString: (Number(schedule.price) - Number(effectivePrice)).toLocaleString() }) }}</span>
              </div>
              
              <div class="pt-4 border-t border-dashed border-gray-300 flex flex-col gap-1">
                <div class="flex justify-between items-end">
                  <span class="text-sm font-bold text-gray-500 mb-1">{{ $t('ราคาต่อคน') }}</span>
                  <div class="text-right">
                    <span class="text-3xl font-extrabold text-accent font-heavent tracking-tight">
                      <span class="text-lg text-accent mr-0.5">{{ $t('฿') }}</span>{{ Number(effectivePrice).toLocaleString() }}
                    </span>
                  </div>
                </div>
                <p class="text-[11px] text-gray-500 text-right font-medium">{{ $t('รวมประกันอุบัติเหตุระหว่างเดินทางแล้ว') }}</p>
              </div>
            </div>

            <p class="text-center text-[11px] text-gray-500 font-medium mt-6">
              {{ $t('เลือกภูมิภาคที่ต้องการเพื่อดำเนินการในขั้นตอนถัดไป') }}
            </p>
          </div>
        </aside>
      </div>

      <!-- Main Content Grid -->
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 sm:gap-8 items-start">

        <!-- Left: Main Steps -->
        <div class="lg:col-span-7 xl:col-span-8" v-if="!isTrekking || step > 0">

          <!-- Step 0: Seat Map -->
          <div v-if="step === (isTrekking ? 1 : 0) && hasSeatMap" class="space-y-6">

            <!-- รอบที่วิ่งหลายคันคนละราคา — ถามก่อนเลือกที่นั่ง เพราะคันรองไม่มีผัง -->
            <VehicleOptionPicker v-if="step === 0" :options="vehicleOptions" v-model="selectedVehicleOptionId" />

            <!-- Header card -->
            <div class="bg-white rounded-3xl border border-gray-100 overflow-hidden">
              <div class="px-6 py-5 flex items-center justify-between gap-4">
                <div>
                  <h2 class="text-xl font-black text-gray-900 mb-1 flex items-center gap-2">
                    <span class="material-symbols-rounded text-accent text-[22px]" style="font-variation-settings:'FILL' 1">airline_seat_recline_extra</span>
                    {{ $t('เลือกที่นั่งของคุณ') }}
                  </h2>
                  <p class="text-sm text-gray-500 font-medium">{{ $t('แตะที่นั่งว่างเพื่อเลือก · แตะซ้ำเพื่อยกเลิก') }}</p>
                </div>
                <!-- Live seat counter -->
                <div v-if="seatsStore.seatMap" class="shrink-0 text-right">
                  <p class="text-2xl font-black leading-none"
                    :class="seatsStore.seatMap.available_seats === 0 ? 'text-red-500' : seatsStore.seatMap.available_seats <= 3 ? 'text-amber-500' : 'text-accent'">
                    {{ seatsStore.seatMap.available_seats }}
                  </p>
                  <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider mt-0.5">{{ $t('ที่ว่าง') }}</p>
                </div>
              </div>
              <!-- Seat progress bar -->
              <div v-if="seatsStore.seatMap" class="px-6 pb-5">
                <div class="flex items-center gap-3">
                  <div class="flex-1 h-2 bg-gray-100 rounded-full overflow-hidden">
                    <div
                      class="h-full rounded-full transition-all duration-700"
                      :class="seatsStore.seatMap.available_seats === 0 ? 'bg-red-400' : seatsStore.seatMap.available_seats <= 3 ? 'bg-amber-400' : 'bg-accent-light'"
                      :style="{ width: `${Math.round((seatsStore.seatMap.booked_seats / seatsStore.seatMap.total_seats) * 100)}%` }"
                    ></div>
                  </div>
                  <span class="text-[11px] font-bold text-gray-500 shrink-0">{{ $t('จองแล้ว {booked_seats}/{total_seats}', { booked_seats: seatsStore.seatMap.booked_seats, total_seats: seatsStore.seatMap.total_seats }) }}</span>
                </div>
              </div>
            </div>

            <!-- Seat Map -->
            <SeatAdvisor :seat-map="seatsStore.seatMap" @highlight="seatHighlights = $event" />
            <SeatMap :seat-map="seatsStore.seatMap" :is-women-only="schedule.trip?.is_women_only" :highlights="seatHighlights" />

            <!-- Error -->
            <p v-if="seatError" role="alert" class="flex items-center gap-2 text-red-600 text-sm p-4 bg-red-50 border border-red-100 rounded-2xl">
              <span class="material-symbols-rounded text-[20px]" style="font-variation-settings:'FILL' 1,'wght' 400">error</span>
              {{ seatError }}
            </p>

            <!-- Vehicle Info -->
            <div v-if="schedule.vehicle" class="bg-white rounded-3xl overflow-hidden border border-gray-100">

              <!-- Section label -->
              <div class="px-5 pt-5 pb-3 flex items-center gap-2 border-b border-gray-50">
                <span class="material-symbols-rounded text-accent text-[18px]" style="font-variation-settings:'FILL' 1">airport_shuttle</span>
                <span class="text-xs font-black text-gray-500 uppercase tracking-wider">{{ $t('รายละเอียดรถ') }}</span>
              </div>

              <!-- Image Carousel -->
              <div v-if="schedule.vehicle.images && schedule.vehicle.images.length"
                class="relative group touch-pan-y overflow-hidden"
                @touchstart="vehicleTouchStart"
                @touchend="vehicleTouchEnd">
                <div class="overflow-hidden relative bg-gray-100 z-0" style="aspect-ratio:16/9; touch-action: pan-y;">
                  <img
                    v-for="(img, i) in schedule.vehicle.images"
                    :key="i"
                    :src="img"
                    :alt="schedule.vehicle.name"
                    class="absolute inset-0 w-full h-full object-cover transition-all duration-500 transform-gpu"
                    :class="vehicleImageIndex === i ? 'opacity-100 scale-100 z-10' : 'opacity-0 scale-110 z-0 pointer-events-none'"
                    :loading="i === 0 ? 'eager' : 'lazy'"
                    style="will-change: opacity, transform;"
                  />
                  <!-- Gradient overlay -->
                  <div class="absolute inset-0 bg-gradient-to-t from-black/30 to-transparent z-10 pointer-events-none"></div>
                </div>

                <!-- Nav buttons -->
                <button v-if="schedule.vehicle.images.length > 1"
                  @click.stop="vehicleImageIndex = (vehicleImageIndex - 1 + schedule.vehicle.images.length) % schedule.vehicle.images.length"
                  class="absolute left-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-black/40 hover:bg-black/60 text-white backdrop-blur-md flex items-center justify-center transition-all z-20 opacity-100 md:opacity-0 md:group-hover:opacity-100 active:scale-90">
                  <span class="material-symbols-rounded text-[22px]">chevron_left</span>
                </button>
                <button v-if="schedule.vehicle.images.length > 1"
                  @click.stop="vehicleImageIndex = (vehicleImageIndex + 1) % schedule.vehicle.images.length"
                  class="absolute right-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-black/40 hover:bg-black/60 text-white backdrop-blur-md flex items-center justify-center transition-all z-20 opacity-100 md:opacity-0 md:group-hover:opacity-100 active:scale-90">
                  <span class="material-symbols-rounded text-[22px]">chevron_right</span>
                </button>

                <!-- Dot indicators -->
                <div v-if="schedule.vehicle.images.length > 1"
                  class="absolute bottom-3 left-1/2 -translate-x-1/2 flex gap-1.5 z-20">
                  <button v-for="(_, i) in schedule.vehicle.images" :key="i"
                    @click.stop="vehicleImageIndex = i"
                    class="rounded-full transition-all touch-manipulation"
                    :class="vehicleImageIndex === i ? 'bg-white w-4 h-1.5' : 'bg-white/50 hover:bg-white/80 w-1.5 h-1.5'">
                  </button>
                </div>

                <div class="absolute top-3 right-3 px-2.5 py-1 rounded-lg bg-black/40 backdrop-blur-md text-white text-[10px] font-black z-20">
                  {{ vehicleImageIndex + 1 }}/{{ schedule.vehicle.images.length }}
                </div>
              </div>

              <!-- Interior video -->
              <div v-if="schedule.vehicle.interior_video" class="px-5 pt-4">
                <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                  <span class="material-symbols-rounded text-[15px]">videocam</span>{{ $t('วิดีโอภายในรถ') }}
                </p>
                <video :src="schedule.vehicle.interior_video" controls class="w-full rounded-2xl border border-gray-100"></video>
              </div>

              <!-- Vehicle info -->
              <div class="p-5">
                <div class="flex items-center gap-3">
                  <div class="w-11 h-11 rounded-2xl bg-accent-tint border border-accent/15 flex items-center justify-center shrink-0">
                    <span class="material-symbols-rounded text-accent text-[22px]" style="font-variation-settings:'FILL' 1,'wght' 400">airport_shuttle</span>
                  </div>
                  <div class="flex-1 min-w-0">
                    <p class="font-black text-gray-900 text-sm truncate">{{ schedule.vehicle.name }}</p>
                    <div class="flex flex-wrap gap-1.5 mt-1.5">
                      <span class="text-[10px] font-bold bg-accent-tint text-accent border border-accent/15 px-2 py-0.5 rounded-full">
                        {{ $t('{capacity} ที่นั่ง', { capacity: schedule.vehicle.capacity }) }}
                      </span>
                      <span v-if="schedule.vehicle.color" class="text-[10px] font-bold bg-gray-100 text-gray-600 px-2 py-0.5 rounded-full">
                        {{ schedule.vehicle.color }}
                      </span>
                      <span v-if="schedule.vehicle.license_plate" class="text-[10px] font-black bg-gray-900 text-white px-2.5 py-0.5 rounded-full tracking-wide">
                        {{ schedule.vehicle.license_plate }}
                      </span>
                    </div>
                  </div>
                </div>

                <!-- Driver info -->
                <div v-if="schedule.vehicle.driver_name" class="mt-4 pt-4 border-t border-gray-50 flex items-center gap-3">
                  <div class="shrink-0">
                    <img v-if="schedule.vehicle.driver_photo" :src="schedule.vehicle.driver_photo"
                      class="w-10 h-10 rounded-2xl object-cover border-2 border-gray-100" />
                    <div v-else class="w-10 h-10 rounded-2xl bg-gray-100 border border-gray-200 flex items-center justify-center">
                      <span class="material-symbols-rounded text-[18px] text-gray-400">person</span>
                    </div>
                  </div>
                  <div class="min-w-0">
                    <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">{{ $t('พนักงานขับรถ') }}</p>
                    <p class="text-sm font-black text-gray-900 truncate mt-0.5">{{ schedule.vehicle.driver_name }}</p>
                    <p v-if="schedule.vehicle.driver_phone" class="text-xs font-bold text-accent mt-0.5 flex items-center gap-1">
                      <span class="material-symbols-rounded text-[13px]">call</span>
                      {{ schedule.vehicle.driver_phone }}
                    </p>
                  </div>
                </div>
              </div>

            </div>
          </div>

          <!-- Passenger Info step -->
          <div v-if="(step === (isTrekking ? 1 : 0) && !hasSeatMap) || step === (isTrekking ? 2 : 1)" class="space-y-4 sm:space-y-5">
            <VehicleOptionPicker v-if="step === 0" :options="vehicleOptions" v-model="selectedVehicleOptionId" />

            <!-- รอบที่บินไปไม่มีผังที่นั่งให้เลือก — บอกไว้ตรงนี้ ไม่งั้นลูกค้าที่เคยจอง
                 ทริปในประเทศจะสงสัยว่าขั้นตอนเลือกที่นั่งหายไปไหน -->
            <div v-if="seatSelectionDisabledReason" class="bk-notice bk-notice--sky">
              <span class="material-symbols-rounded text-sky-600 text-[20px] shrink-0">flight</span>
              <div class="min-w-0">
                <p class="font-bold text-sky-900">{{ $t('ทริปนี้ไม่ต้องเลือกที่นั่ง') }}</p>
                <p class="text-sky-800 mt-0.5">{{ seatSelectionDisabledReason }}</p>
              </div>
            </div>

            <!-- แบบฟอร์มอุทยาน — บอกล่วงหน้าว่าหลังจองต้องเซ็น และอุทยานขอที่อยู่อะไร (ไม่ถามตอนจอง)
                 คำมาจากเซิร์ฟเวอร์ (PermitForm::customerNotice) · ของขวัญ: ผู้รับเป็นคนเซ็นทีหลัง -->
            <div v-if="schedule?.trip?.permit_notice && !isGift" class="bk-notice bk-notice--amber">
              <span class="material-symbols-rounded text-amber-600 text-[20px] shrink-0">assignment</span>
              <div class="min-w-0">
                <p class="font-bold text-amber-900">{{ schedule.trip.permit_notice.title }}</p>
                <p class="text-amber-800 mt-0.5">{{ schedule.trip.permit_notice.body }}</p>
              </div>
            </div>

            <!-- Countdown -->
            <CountdownTimer v-if="seatsStore.countdownSeconds > 0" :seconds="seatsStore.countdownSeconds" />

            <!-- ── การ์ดตั้งค่าการจอง: ใครไป · กี่คน · ภาษาไกด์ · จองกลุ่ม ── -->
            <section class="bk-card">
              <div class="flex items-start justify-between gap-4">
                <div class="min-w-0">
                  <h2 class="bk-title">{{ isGift ? $t('รายละเอียดของขวัญ') : $t('ข้อมูลผู้เดินทาง') }}</h2>
                  <p class="bk-sub">
                    {{ isGift ? $t('กรอกแค่ชื่อผู้รับ ข้อมูลที่เหลือผู้รับกรอกเองตอนกดรับของขวัญ') : $t('กรอกให้ครบเพื่อทำประกันและความปลอดภัยในการเดินทาง') }}
                  </p>
                </div>
                <div v-if="!isGift" class="shrink-0 text-right">
                  <p class="text-[11px] font-bold text-gray-500">{{ $t('กรอกครบแล้ว') }}</p>
                  <p class="text-base font-extrabold tabular-nums" :class="completedTravellers === passengers.length ? 'text-accent' : 'text-gray-900'">
                    {{ completedTravellers }}<span class="text-gray-300 font-bold">/{{ passengers.length }}</span>
                  </p>
                </div>
              </div>
              <div v-if="!isGift" class="bk-progress mt-3" role="progressbar" :aria-valuenow="travellerProgress" aria-valuemin="0" aria-valuemax="100">
                <span :style="{ width: `${travellerProgress}%` }"></span>
              </div>

              <!-- ใครจะเดินทาง -->
              <div class="mt-5">
                <p class="bk-label">{{ $t('การจองนี้สำหรับ') }}</p>
                <div class="bk-seg bk-seg--3">
                  <button v-for="opt in bookingModeOptions" :key="opt.value" type="button"
                    class="bk-seg-btn" :class="{ 'is-active': bookingMode === opt.value }"
                    :aria-pressed="bookingMode === opt.value" @click="setBookingMode(opt.value)">
                    <span class="material-symbols-rounded text-[18px]" :style="bookingMode === opt.value ? `font-variation-settings:'FILL' 1` : ''">{{ opt.icon }}</span>
                    <span class="truncate">{{ opt.label }}</span>
                  </button>
                </div>
                <p class="bk-hint mt-2 flex items-start gap-1.5">
                  <span class="material-symbols-rounded text-[15px] mt-px shrink-0">{{ bookingModeOptions.find(o => o.value === bookingMode)?.icon }}</span>
                  <span>{{ bookingModeOptions.find(o => o.value === bookingMode)?.hint }}</span>
                </p>
              </div>

              <div class="mt-5 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- จำนวนผู้เดินทาง -->
                <div>
                  <p class="bk-label">{{ $t('จำนวนผู้เดินทาง') }}</p>
                  <!-- ล็อกตามที่นั่งที่เลือก -->
                  <div v-if="hasSeatMap" class="bk-static">
                    <span class="material-symbols-rounded text-[18px] text-accent" style="font-variation-settings:'FILL' 1">event_seat</span>
                    <span class="font-bold text-gray-900">{{ $t('{length} คน', { length: seatsStore.selectedSeats.length }) }}</span>
                    <span class="text-gray-500 truncate">· {{ $t('ที่นั่ง {v}', { v: seatsStore.selectedSeatIds.join(', ') }) }}</span>
                  </div>
                  <!-- ทัวร์ส่วนตัว: จำนวนคนตามที่กันคิวไว้ (ราคาต่อคนผูกกับขนาดกลุ่ม) -->
                  <div v-else-if="isPrivateTour" class="bk-static">
                    <span class="material-symbols-rounded text-[18px] text-violet-600">groups</span>
                    <span class="font-bold text-gray-900">{{ $t('{n} คน', { n: passengerCount }) }}</span>
                    <span class="text-gray-500 truncate">· {{ $t('ทัวร์ส่วนตัว — เปลี่ยนจำนวนคนได้ที่หน้าทริป') }}</span>
                  </div>
                  <!-- เลือกเอง: ปุ่ม − / + -->
                  <div v-else class="bk-stepper">
                    <button type="button" :disabled="passengerCount <= 1" :aria-label="$t('ลดจำนวน')"
                      @click="passengerCount = Math.max(1, passengerCount - 1)">
                      <span class="material-symbols-rounded text-[20px]">remove</span>
                    </button>
                    <span class="flex-1 text-center">
                      <span class="text-lg font-extrabold text-gray-900 tabular-nums">{{ passengerCount }}</span>
                      <span class="text-sm font-semibold text-gray-500 ml-1">{{ $t('คน') }}</span>
                    </span>
                    <button type="button" :disabled="passengerCount >= maxPassengers" :aria-label="$t('เพิ่มจำนวน')"
                      @click="passengerCount = Math.min(maxPassengers, passengerCount + 1)">
                      <span class="material-symbols-rounded text-[20px]">add</span>
                    </button>
                  </div>
                  <p v-if="!hasSeatMap && !isPrivateTour && passengerCount >= maxPassengers" class="bk-hint mt-1.5">
                    {{ $t('จองได้สูงสุด {n} คนต่อครั้ง', { n: maxPassengers }) }}
                  </p>
                </div>

                <!-- ภาษาไกด์ — เลือกได้เมื่อทริปมีไกด์หลายภาษา (มาจากหน้าตัวเลือกทัวร์ครึ่งวันก็เลือกไว้แล้ว) -->
                <div v-if="guideLanguageOptions.length > 1">
                  <p class="bk-label">{{ $t('ภาษาของไกด์ทัวร์') }}</p>
                  <div class="flex flex-wrap gap-2">
                    <button v-for="code in guideLanguageOptions" :key="code" type="button"
                      class="bk-chip" :class="{ 'is-active': guideLanguage === code }" @click="guideLanguage = code">
                      <span v-if="guideLanguage === code" class="material-symbols-rounded text-[16px]">check</span>
                      {{ guideLanguageLabel(code) }}
                    </button>
                  </div>
                </div>
              </div>

              <!-- จองกลุ่ม — สวิตช์เดียว เปิดแล้วค่อยถามชื่อกลุ่ม -->
              <div v-if="!isGift" class="mt-5 pt-5 border-t border-gray-100">
                <label class="flex items-center justify-between gap-4 cursor-pointer">
                  <span class="min-w-0">
                    <span class="flex items-center gap-2 text-sm font-bold text-gray-900">
                      <span class="material-symbols-rounded text-[18px] text-accent">groups</span>
                      {{ $t('การจองกลุ่ม') }}
                    </span>
                    <span class="block bk-hint mt-0.5">{{ $t('จองสำหรับหลายผู้เดินทางในการจองเดียว') }}</span>
                  </span>
                  <input type="checkbox" v-model="isGroup" class="bk-switch" />
                </label>
                <div v-if="isGroup" class="mt-4 grid grid-cols-1 sm:grid-cols-2 gap-4 animate-in fade-in slide-in-from-top-2 duration-300">
                  <div>
                    <label class="bk-label" for="bk-group-name">{{ $t('ชื่อกลุ่ม') }}</label>
                    <input id="bk-group-name" v-model="groupName" type="text" class="bk-input" :placeholder="$t('เช่น ทีมบริษัท ABC')" />
                  </div>
                  <div>
                    <label class="bk-label" for="bk-group-notes">{{ $t('หมายเหตุกลุ่ม') }}</label>
                    <input id="bk-group-notes" v-model="groupNotes" type="text" class="bk-input" :placeholder="$t('ข้อมูลเพิ่มเติมสำหรับกลุ่ม')" />
                  </div>
                </div>
              </div>
            </section>

            <!-- ── ซื้อเป็นของขวัญ: ชื่อผู้รับ · จากใคร · ข้อความ (เหมือน GiftModeSection ในแอป) ── -->
            <section v-if="isGift" id="gift-card" class="bk-card">
              <div class="flex items-center gap-3 mb-4">
                <span class="w-10 h-10 rounded-2xl bg-accent-tint text-accent flex items-center justify-center shrink-0">
                  <span class="material-symbols-rounded text-[22px]" style="font-variation-settings:'FILL' 1">redeem</span>
                </span>
                <div class="min-w-0">
                  <h3 class="text-base font-extrabold text-gray-900">{{ $t('ซื้อเป็นของขวัญ') }}</h3>
                  <p class="bk-hint">{{ $t('ซื้อทริปนี้ให้แฟน เพื่อน หรือคนพิเศษ — ชำระเงินแล้วรับโค้ดของขวัญส่งต่อให้ผู้รับกดรับในแอป') }}</p>
                </div>
              </div>

              <div class="grid grid-cols-1 lg:grid-cols-5 gap-5">
                <div class="lg:col-span-3 space-y-4">
                  <div>
                    <label class="bk-label" for="gift-recipient">{{ $t('ชื่อผู้รับของขวัญ') }} <span class="bk-req">*</span></label>
                    <input id="gift-recipient" v-model="giftRecipient" type="text" maxlength="100" class="bk-input"
                      :class="{ 'is-invalid': showGiftErr('recipient') }" :aria-invalid="!!showGiftErr('recipient')" :aria-describedby="showGiftErr('recipient') ? 'err-gift-recipient' : undefined" :placeholder="$t('เช่น น้องมายด์')" />
                    <p v-if="showGiftErr('recipient')" :id="'err-gift-recipient'" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showGiftErr('recipient') }}
                    </p>
                  </div>
                  <div>
                    <label class="bk-label" for="gift-from">{{ $t('จากผู้ให้') }} <span class="bk-req">*</span></label>
                    <input id="gift-from" v-model="giftFrom" type="text" maxlength="100" class="bk-input"
                      :class="{ 'is-invalid': showGiftErr('from') }" :aria-invalid="!!showGiftErr('from')" :aria-describedby="showGiftErr('from') ? 'err-gift-from' : undefined" :placeholder="$t('ชื่อที่จะแสดงบนการ์ดของขวัญ')" />
                    <p v-if="showGiftErr('from')" :id="'err-gift-from'" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showGiftErr('from') }}
                    </p>
                  </div>
                  <div>
                    <div class="flex items-center justify-between gap-2">
                      <label class="bk-label" for="gift-message">{{ $t('ข้อความถึงผู้รับ (ไม่บังคับ)') }}</label>
                      <span class="text-[11px] font-semibold text-gray-500 tabular-nums mb-1.5">{{ giftMessage.length }}/500</span>
                    </div>
                    <textarea id="gift-message" v-model="giftMessage" rows="3" maxlength="500" class="bk-input bk-textarea"
                      :placeholder="$t('เช่น สุขสันต์วันเกิดนะ ขอให้เที่ยวให้สนุก!')"></textarea>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                      <button v-for="msg in giftMessageIdeas" :key="msg" type="button" class="bk-chip bk-chip--sm"
                        :class="{ 'is-active': giftMessage === msg }" @click="giftMessage = msg">{{ msg }}</button>
                    </div>
                  </div>

                  <!-- จุดขึ้นรถของผู้รับ — ของขวัญใช้จุดเดียวทั้งการจอง -->
                  <div v-if="pickupPoints.length && !customPickup">
                    <p class="bk-label">{{ $t('จุดขึ้นรถ') }} <span class="bk-req">*</span></p>
                    <div class="flex flex-wrap gap-2">
                      <button v-for="pt in pickupPoints" :key="pt.id" type="button" class="bk-chip"
                        :class="{ 'is-active': giftPickupId === pt.id }" @click="setGiftPickup(pt.id)">
                        <span class="material-symbols-rounded text-[16px]">{{ giftPickupId === pt.id ? 'check_circle' : 'location_on' }}</span>
                        {{ pt.pickup_location }}
                        <span class="text-[11px] font-semibold opacity-70">{{ $t('฿{Number}', { Number: Number(pt.price).toLocaleString() }) }}</span>
                      </button>
                    </div>
                    <p v-if="showGiftErr('pickup')" :id="'err-gift-pickup'" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showGiftErr('pickup') }}
                    </p>
                  </div>
                  <div v-else-if="customPickup" class="bk-static">
                    <span class="material-symbols-rounded text-[18px] text-amber-600">add_location_alt</span>
                    <span class="font-semibold text-gray-900 truncate">{{ customPickup.label }}</span>
                  </div>
                </div>

                <!-- ตัวอย่างการ์ดที่ผู้รับจะเห็น -->
                <div class="lg:col-span-2">
                  <div class="gift-preview">
                    <span class="material-symbols-rounded gift-preview__ribbon" style="font-variation-settings:'FILL' 1">redeem</span>
                    <p class="text-[11px] font-bold text-white/75">{{ $t('ตัวอย่างการ์ดที่ผู้รับจะเห็น') }}</p>
                    <p class="mt-3 text-sm font-semibold text-white/85">{{ $t('ถึง {name}', { name: giftRecipient.trim() || $t('ผู้รับ') }) }}</p>
                    <p class="mt-1 text-lg font-extrabold text-white leading-snug line-clamp-2">{{ schedule.trip?.title }}</p>
                    <p class="mt-1 text-xs font-semibold text-white/80">{{ formatDate(schedule.departure_date) }} · {{ $t('{n} คน', { n: passengers.length }) }}</p>
                    <p v-if="giftMessage.trim()" class="mt-3 text-sm text-white/95 italic leading-relaxed line-clamp-4">“{{ giftMessage.trim() }}”</p>
                    <p class="mt-4 text-xs font-bold text-white/90">— {{ giftFrom.trim() || $t('จากผู้ให้') }}</p>
                  </div>
                </div>
              </div>

              <!-- ตัวเลือกของทริปเลือกตอนซื้อ เพราะมีผลกับราคาที่ผู้ให้จ่าย -->
              <div v-if="optionGroups.length" class="mt-5 space-y-5">
                <div v-for="(p, i) in passengers" :key="`gift-option-${i}`" :id="`gift-option-${i}`">
                  <p v-if="passengers.length > 1" class="text-sm font-extrabold text-gray-900 mb-2">{{ $t('ผู้เดินทางคนที่ {v}', { v: i + 1 }) }}</p>
                  <TripOptionPicker v-model="p.option_choice_ids" :groups="optionGroups" :all-ids="optionIds" :index="i" />
                </div>
              </div>

              <!-- ขั้นตอนหลังจอง -->
              <ol class="mt-5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                <li v-for="(s, si) in giftSteps" :key="si" class="flex items-start gap-2.5 rounded-2xl bg-gray-50 px-3.5 py-3">
                  <span class="w-6 h-6 rounded-full bg-accent text-white text-xs font-bold flex items-center justify-center shrink-0">{{ si + 1 }}</span>
                  <span class="text-[13px] font-semibold text-gray-700 leading-snug">{{ s }}</span>
                </li>
              </ol>
              <p class="mt-3 bk-hint flex items-start gap-1.5">
                <span class="material-symbols-rounded text-[15px] mt-px shrink-0">info</span>
                <span>{{ $t('ไม่ต้องกรอกข้อมูลผู้เดินทาง — เมื่อผู้รับกดรับของขวัญ ระบบจะดึงข้อมูลจากโปรไฟล์ของผู้รับให้อัตโนมัติ หลังชำระเงินคุณจะได้โค้ดของขวัญไว้ส่งให้ผู้รับ') }}</span>
              </p>
            </section>

            <!-- ตัวเลือกเสริม -->
            <section v-if="optionalAddons.length" class="bk-card">
              <div class="flex items-center justify-between gap-4 mb-4">
                <h3 class="bk-section-title">
                  <span class="material-symbols-rounded text-amber-500">add_task</span>
                  {{ $t('ตัวเลือกเสริม') }}
                </h3>
                <span v-if="addonsTotal > 0" class="text-xs font-extrabold text-amber-700 bg-amber-50 border border-amber-100 px-2.5 py-1 rounded-full">
                  {{ $t('+฿{toLocaleString}', { toLocaleString: addonsTotal.toLocaleString() }) }}
                </span>
              </div>

              <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                <div v-for="addon in optionalAddons" :key="addon.index"
                  class="relative rounded-2xl border transition-all overflow-hidden flex flex-col"
                  :class="addonQty(addon.index) > 0 ? 'border-amber-400 ring-2 ring-amber-100' : 'border-gray-200'">
                  <div class="relative h-24 shrink-0" :class="addon.image_url ? 'bg-gray-100' : 'bg-amber-50 flex items-center justify-center'">
                    <img v-if="addon.image_url" :src="addon.image_url" :alt="addon.name" class="w-full h-full object-cover" loading="lazy" />
                    <span v-else class="material-symbols-rounded text-amber-300" style="font-size:30px;">add_task</span>
                    <button v-if="addon.image_url" type="button" @click.stop="zoomImage = addon.image_url" :title="$t('ดูรูปใหญ่')"
                      class="absolute top-1.5 right-1.5 w-7 h-7 rounded-full bg-black/45 text-white flex items-center justify-center hover:bg-black/65">
                      <span class="material-symbols-rounded" style="font-size:16px;">zoom_in</span>
                    </button>
                    <div v-if="addonQty(addon.index) > 0"
                      class="absolute top-1.5 left-1.5 min-w-[24px] h-6 px-1.5 rounded-full bg-amber-500 text-white text-xs font-black flex items-center justify-center">
                      ×{{ addonQty(addon.index) }}
                    </div>
                  </div>
                  <div class="p-3 flex-1 flex flex-col" :class="addonQty(addon.index) > 0 ? 'bg-amber-50/60' : 'bg-white'">
                    <p class="font-bold text-gray-900 text-sm leading-tight line-clamp-2">{{ addon.name }}</p>
                    <p class="text-[11px] font-bold text-amber-600 mt-1">
                      {{ $t('฿{toLocaleString} {addonPriceTypeLabel}', { toLocaleString: addon.price.toLocaleString(), addonPriceTypeLabel: addonPriceTypeLabel(addon) }) }}
                    </p>
                    <div class="mt-auto pt-2.5 flex items-center justify-between gap-2">
                      <button type="button" @click="decAddon(addon)" :disabled="addonQty(addon.index) <= 0"
                        class="w-8 h-8 rounded-full border flex items-center justify-center transition-colors disabled:opacity-30 disabled:cursor-not-allowed"
                        :class="addonQty(addon.index) > 0 ? 'border-amber-300 text-amber-600 hover:bg-amber-50' : 'border-gray-200 text-gray-500'">
                        <span class="material-symbols-rounded" style="font-size:18px;">remove</span>
                      </button>
                      <span class="text-sm font-black tabular-nums" :class="addonQty(addon.index) > 0 ? 'text-amber-700' : 'text-gray-500'">{{ addonQty(addon.index) }}</span>
                      <button type="button" @click="incAddon(addon)" :disabled="addonQty(addon.index) >= addonMaxQty(addon)"
                        class="w-8 h-8 rounded-full border border-amber-300 text-amber-600 flex items-center justify-center transition-colors hover:bg-amber-50 disabled:opacity-30 disabled:cursor-not-allowed">
                        <span class="material-symbols-rounded" style="font-size:18px;">add</span>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </section>

            <!-- อุปกรณ์เช่า — คนละชุดกับตัวเลือกเสริม (คิดเป็นชิ้น ไม่ใช่ต่อคน) -->
            <section v-if="rentalOptions.length" class="bk-card">
              <div class="flex items-center justify-between gap-4 mb-1">
                <h3 class="bk-section-title">
                  <span class="material-symbols-rounded text-sky-600">backpack</span>
                  {{ $t('อุปกรณ์ให้เช่า') }}
                </h3>
                <span v-if="rentalsTotal > 0" class="text-xs font-extrabold text-sky-700 bg-sky-50 border border-sky-100 px-2.5 py-1 rounded-full">
                  {{ $t('+฿{toLocaleString}', { toLocaleString: rentalsTotal.toLocaleString() }) }}
                </span>
              </div>
              <p class="bk-hint mb-4">{{ $t('เช่าได้ตามจำนวนที่ต้องการ รับอุปกรณ์จากทีมงานในวันเดินทาง') }}</p>

              <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
                <div v-for="item in rentalOptions" :key="item.index"
                  class="relative rounded-2xl border transition-all overflow-hidden flex flex-col"
                  :class="rentalQty(item.index) > 0 ? 'border-sky-400 ring-2 ring-sky-100' : 'border-gray-200'">
                  <div class="relative h-24 shrink-0" :class="item.image_url ? 'bg-gray-100' : 'bg-sky-50 flex items-center justify-center'">
                    <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="w-full h-full object-cover" loading="lazy" />
                    <span v-else class="material-symbols-rounded text-sky-300" style="font-size:30px;">backpack</span>
                    <button v-if="item.image_url" type="button" @click.stop="zoomImage = item.image_url" :title="$t('ดูรูปใหญ่')"
                      class="absolute top-1.5 right-1.5 w-7 h-7 rounded-full bg-black/45 text-white flex items-center justify-center hover:bg-black/65">
                      <span class="material-symbols-rounded" style="font-size:16px;">zoom_in</span>
                    </button>
                    <div v-if="rentalQty(item.index) > 0"
                      class="absolute top-1.5 left-1.5 min-w-[24px] h-6 px-1.5 rounded-full bg-sky-500 text-white text-xs font-black flex items-center justify-center">
                      ×{{ rentalQty(item.index) }}
                    </div>
                  </div>
                  <div class="p-3 flex-1 flex flex-col" :class="rentalQty(item.index) > 0 ? 'bg-sky-50/60' : 'bg-white'">
                    <p class="font-bold text-gray-900 text-sm leading-tight line-clamp-2">{{ item.name }}</p>
                    <RentalSpecChips :item="item" :limit="2" class="mt-1.5" />
                    <p v-if="item.description" class="text-[11px] text-gray-500 font-medium mt-1 line-clamp-2">{{ item.description }}</p>
                    <p class="text-[11px] font-bold text-sky-600 mt-1">{{ $t('฿{toLocaleString} ต่อชิ้น', { toLocaleString: item.price.toLocaleString() }) }}</p>
                    <button v-if="rentalHasDetails(item)" type="button" @click="rentalDetail = item"
                      class="self-start mt-1 inline-flex items-center gap-0.5 text-[11px] font-bold text-sky-700 underline underline-offset-2 hover:text-sky-800"
                      :data-rental-detail="item.index">
                      {{ $t('ดูรายละเอียด') }}
                      <span class="material-symbols-rounded" style="font-size:14px;" aria-hidden="true">chevron_right</span>
                    </button>
                    <div class="mt-auto pt-2.5 flex items-center justify-between gap-2">
                      <button type="button" @click="decRental(item)" :disabled="rentalQty(item.index) <= 0"
                        class="w-8 h-8 rounded-full border flex items-center justify-center transition-colors disabled:opacity-30 disabled:cursor-not-allowed"
                        :class="rentalQty(item.index) > 0 ? 'border-sky-300 text-sky-600 hover:bg-sky-50' : 'border-gray-200 text-gray-500'">
                        <span class="material-symbols-rounded" style="font-size:18px;">remove</span>
                      </button>
                      <span class="text-sm font-black tabular-nums" :class="rentalQty(item.index) > 0 ? 'text-sky-700' : 'text-gray-500'">{{ rentalQty(item.index) }}</span>
                      <button type="button" @click="incRental(item)" :disabled="rentalQty(item.index) >= RENTAL_MAX_QTY"
                        class="w-8 h-8 rounded-full border border-sky-300 text-sky-600 flex items-center justify-center transition-colors hover:bg-sky-50 disabled:opacity-30 disabled:cursor-not-allowed">
                        <span class="material-symbols-rounded" style="font-size:18px;">add</span>
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </section>

            <!-- รายละเอียดอุปกรณ์เช่า: สเปก + ของในชุด + ปรับจำนวนได้ในตัว -->
            <RentalItemDetailModal :item="rentalDetail" @close="rentalDetail = null"
              :price-label="rentalDetail ? $t('฿{toLocaleString} ต่อชิ้น', { toLocaleString: rentalDetail.price.toLocaleString() }) : ''">
              <div v-if="rentalDetail" class="flex items-center justify-between gap-3 pt-3 border-t border-gray-100">
                <span class="text-sm font-bold text-gray-600">{{ $t('จำนวนที่เช่า') }}</span>
                <div class="flex items-center gap-3">
                  <button type="button" @click="decRental(rentalDetail)" :disabled="rentalQty(rentalDetail.index) <= 0" :aria-label="$t('ลดจำนวน')"
                    class="w-9 h-9 rounded-full border border-sky-300 text-sky-600 flex items-center justify-center hover:bg-sky-50 disabled:opacity-30 disabled:cursor-not-allowed">
                    <span class="material-symbols-rounded" style="font-size:18px;">remove</span>
                  </button>
                  <span class="w-6 text-center text-base font-black tabular-nums text-sky-700">{{ rentalQty(rentalDetail.index) }}</span>
                  <button type="button" @click="incRental(rentalDetail)" :disabled="rentalQty(rentalDetail.index) >= RENTAL_MAX_QTY" :aria-label="$t('เพิ่มจำนวน')"
                    class="w-9 h-9 rounded-full border border-sky-300 text-sky-600 flex items-center justify-center hover:bg-sky-50 disabled:opacity-30 disabled:cursor-not-allowed">
                    <span class="material-symbols-rounded" style="font-size:18px;">add</span>
                  </button>
                </div>
              </div>
            </RentalItemDetailModal>

            <!-- Add-on / rental image lightbox -->
            <div v-if="zoomImage" v-dialog="() => (zoomImage = null)" class="fixed inset-0 z-[60] bg-black/80 flex items-center justify-center p-4" @click="zoomImage = null">
              <img :src="zoomImage" alt="" class="max-w-full max-h-full object-contain rounded-xl" />
              <button type="button" class="absolute top-4 right-4 w-11 h-11 rounded-full bg-black/50 text-white flex items-center justify-center" @click="zoomImage = null">
                <span class="material-symbols-rounded">close</span>
              </button>
            </div>

            <!-- ── ฟอร์มผู้เดินทางรายคน (ของขวัญไม่ต้องกรอก) ── -->
            <template v-if="!isGift">
            <section v-for="(p, i) in passengers" :key="i" :id="`passenger-card-${i}`"
              class="bk-card bk-traveller" :class="{ 'is-invalid': attempted && passengerErrorCount(i) > 0, 'is-done': passengerErrorCount(i) === 0 }">

              <!-- หัวการ์ด: กดเพื่อพับ/กาง -->
              <button type="button" class="bk-traveller__head" :aria-expanded="!isCollapsed(i)" @click="toggleTraveller(i)">
                <span class="bk-traveller__badge">
                  <span v-if="passengerErrorCount(i) === 0" class="material-symbols-rounded text-[20px]" style="font-variation-settings:'FILL' 1,'wght' 600">check</span>
                  <span v-else>{{ i + 1 }}</span>
                </span>
                <span class="min-w-0 flex-1 text-left">
                  <span class="block text-base font-extrabold text-gray-900 truncate">
                    {{ travellerDisplayName(p) || $t('ผู้เดินทางคนที่ {v}', { v: i + 1 }) }}
                  </span>
                  <span class="block text-xs font-semibold truncate" :class="travellerStatusClass(i)">{{ travellerStatus(i) }}</span>
                </span>
                <span v-if="hasSeatMap && seatsStore.selectedSeats[i]" class="bk-seat-pill">
                  <span class="material-symbols-rounded text-[15px]" style="font-variation-settings:'FILL' 1">airline_seat_recline_extra</span>
                  {{ seatsStore.selectedSeats[i].id }}
                </span>
                <span class="material-symbols-rounded text-gray-400 transition-transform duration-300" :class="{ 'rotate-180': !isCollapsed(i) }">expand_more</span>
              </button>

              <div v-show="!isCollapsed(i)" class="bk-traveller__body">
                <!-- กรอกจาก: โปรไฟล์ตัวเอง / สมุดผู้ร่วมเดินทาง / คนที่ 1 — เปิดให้ทุกคน ไม่ใช่แค่คนที่ 1 -->
                <div v-if="authStore.isLoggedIn || i > 0" class="flex flex-wrap items-center gap-2 mb-5">
                  <span class="text-xs font-semibold text-gray-500 mr-0.5">{{ $t('กรอกเร็ว:') }}</span>
                  <button v-if="authStore.isLoggedIn" type="button" class="bk-chip bk-chip--sm" @click="autoFillFromProfile(i)">
                    <span class="material-symbols-rounded text-[16px]">account_circle</span>{{ $t('ข้อมูลของฉัน') }}
                  </button>
                  <button v-if="authStore.isLoggedIn" type="button" class="bk-chip bk-chip--sm" @click="openTravellerPicker(i)">
                    <span class="material-symbols-rounded text-[16px]">contacts</span>{{ $t('สมุดผู้ร่วมเดินทาง') }}
                  </button>
                  <button v-if="i > 0" type="button" class="bk-chip bk-chip--sm" @click="copyFromFirst(i)"
                    :title="$t('คัดลอกผู้ติดต่อฉุกเฉิน จุดขึ้นรถ และอาหารฮาลาล จากคนที่ 1')">
                    <span class="material-symbols-rounded text-[16px]">content_copy</span>{{ $t('เหมือนคนที่ 1') }}
                  </button>
                </div>

                <!-- Custom pinned pickup (chosen instead of a preset point) -->
                <div v-if="customPickup" class="bk-notice bk-notice--amber mb-5">
                  <span class="material-symbols-rounded text-amber-600 text-[20px] shrink-0">add_location_alt</span>
                  <div class="min-w-0">
                    <p class="text-[11px] font-bold text-amber-700">{{ $t('จุดรับที่ปักหมุดเอง') }}</p>
                    <p class="font-bold text-gray-900 leading-tight">{{ customPickup.label }}</p>
                    <p class="text-xs text-amber-700 mt-1">
                      <span v-if="customPickupMatchesZone">
                        {{ $t('คิดราคาเท่าจุดรับ {pickup_location} ที่ใกล้หมุดที่สุด · ฿{toLocaleString} / คน', { pickup_location: nearestPickupPoint.pickup_location, toLocaleString: customPickupPrice.toLocaleString() }) }}
                      </span>
                      <span v-else>{{ $t('ใช้ราคาเดียวกับรอบเดินทาง · ฿{toLocaleString} / คน', { toLocaleString: customPickupPrice.toLocaleString() }) }}</span>
                    </p>
                  </div>
                </div>

                <!-- Per-passenger pickup point selector -->
                <div v-else-if="pickupPoints.length" class="mb-5">
                  <p class="bk-label">{{ $t('จุดขึ้นรถ') }} <span class="bk-req">*</span></p>
                  <div class="flex flex-wrap gap-2">
                    <button v-for="pt in pickupPoints" :key="pt.id" type="button" class="bk-chip"
                      :class="{ 'is-active': p.pickup_point_id === pt.id }" @click="p.pickup_point_id = pt.id">
                      <span class="material-symbols-rounded text-[16px]">{{ p.pickup_point_id === pt.id ? 'check_circle' : 'location_on' }}</span>
                      {{ pt.pickup_location }}
                      <span class="text-[11px] font-semibold opacity-70">{{ $t('฿{Number}', { Number: Number(pt.price).toLocaleString() }) }}</span>
                    </button>
                  </div>
                  <p v-if="showErr(i, 'pickup_point_id')" :id="`err-pickup_point_id-${i}`" class="bk-error field-error">
                    <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'pickup_point_id') }}
                  </p>
                </div>

                <!-- ตัวเลือกของทริป (ตั๋วเครื่องบิน / เอทีวี …) — แต่ละคนเลือกต่างกันได้ -->
                <TripOptionPicker v-if="optionGroups.length" v-model="p.option_choice_ids" class="mb-6"
                  :groups="optionGroups" :all-ids="optionIds" :index="i" />

                <!-- ข้อมูลส่วนตัว -->
                <h4 class="bk-group-title">
                  <span class="material-symbols-rounded text-[18px]">badge</span>{{ $t('ข้อมูลส่วนตัว') }}
                </h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-4">
                  <div>
                    <p class="bk-label">{{ $t('คำนำหน้า') }} <span class="bk-req">*</span></p>
                    <div class="bk-seg" :class="schedule.trip?.is_women_only ? 'bk-seg--2' : 'bk-seg--3'">
                      <button v-for="t in titleOptions" :key="t" type="button" class="bk-seg-btn bk-seg-btn--sm"
                        :class="{ 'is-active': p.title === t, 'is-invalid': showErr(i, 'title') }" @click="p.title = t">{{ $t(t) }}</button>
                    </div>
                    <p v-if="showErr(i, 'title')" :id="`err-title-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'title') }}
                    </p>
                  </div>
                  <div>
                    <label class="bk-label" :for="`nickname-${i}`">{{ $t('ชื่อเล่น') }} <span class="bk-req">*</span></label>
                    <input :id="`nickname-${i}`" v-model="p.nickname" type="text" required :placeholder="$t('กรอกชื่อเล่น')"
                      class="bk-input" :class="{ 'is-invalid': showErr(i, 'nickname') }" :aria-invalid="!!showErr(i, 'nickname')" :aria-describedby="showErr(i, 'nickname') ? `err-nickname-${i}` : undefined" />
                    <p v-if="showErr(i, 'nickname')" :id="`err-nickname-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'nickname') }}
                    </p>
                  </div>

                  <!-- ชื่อ / นามสกุลแยกช่อง — p.name (ชื่อเต็ม) ประกอบจากสองช่องนี้ใน syncName() -->
                  <div>
                    <label class="bk-label" :for="`first-name-${i}`">{{ $t('ชื่อ') }} <span class="bk-req">*</span></label>
                    <input :id="`first-name-${i}`" v-model="p.first_name" @input="syncName(p)" type="text" required
                      :placeholder="isThaiTraveller(p) ? $t('ชื่อจริง ภาษาไทย') : $t('ชื่อตามพาสปอร์ต')" :autocomplete="`section-traveller${i} given-name`"
                      class="bk-input" :class="{ 'is-invalid': showErr(i, 'first_name') }" :aria-invalid="!!showErr(i, 'first_name')" :aria-describedby="showErr(i, 'first_name') ? `err-first_name-${i}` : undefined" />
                    <p v-if="showErr(i, 'first_name')" :id="`err-first_name-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'first_name') }}
                    </p>
                  </div>
                  <div>
                    <label class="bk-label" :for="`last-name-${i}`">{{ $t('นามสกุล') }} <span class="bk-req">*</span></label>
                    <input :id="`last-name-${i}`" v-model="p.last_name" @input="syncName(p)" type="text" required
                      :placeholder="isThaiTraveller(p) ? $t('นามสกุล ภาษาไทย') : $t('นามสกุลตามพาสปอร์ต')" :autocomplete="`section-traveller${i} family-name`"
                      class="bk-input" :class="{ 'is-invalid': showErr(i, 'last_name') }" :aria-invalid="!!showErr(i, 'last_name')" :aria-describedby="showErr(i, 'last_name') ? `err-last_name-${i}` : undefined" />
                    <p v-if="showErr(i, 'last_name')" :id="`err-last_name-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'last_name') }}
                    </p>
                  </div>
                  <p v-if="isThaiTraveller(p) && !showErr(i, 'first_name') && !showErr(i, 'last_name')" class="sm:col-span-2 -mt-2 bk-hint">
                    {{ $t('ภาษาไทยตามบัตรประชาชน ใช้ส่งทำประกันการเดินทาง') }}
                  </p>

                  <!-- สัญชาติ — ทุกทริป: ลูกค้าต่างชาติจองทริปในประเทศด้วย คนไทยกรอกบัตรประชาชน
                       คนต่างชาติกรอกชื่อและเลขพาสปอร์ตแทน (ประกันใช้) ตรงกับ
                       CreateBookingRequest::validateForeignerInsuranceDocuments -->
                  <div>
                    <label class="bk-label" :for="`nationality-${i}`">{{ $t('สัญชาติ') }} <span class="bk-req">*</span></label>
                    <select :id="`nationality-${i}`" v-model="p.nationality" class="bk-input bk-select" :class="{ 'is-invalid': showErr(i, 'nationality') }" :aria-invalid="!!showErr(i, 'nationality')" :aria-describedby="showErr(i, 'nationality') ? `err-nationality-${i}` : undefined">
                      <option value="" disabled>{{ $t('เลือกสัญชาติ') }}</option>
                      <option v-for="c in countries" :key="c.code" :value="c.code">{{ c.flag }} {{ c.name }}</option>
                    </select>
                    <p v-if="showErr(i, 'nationality')" :id="`err-nationality-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'nationality') }}
                    </p>
                  </div>

                  <div v-if="isThaiTraveller(p)">
                    <div class="flex items-center justify-between gap-2">
                      <label class="bk-label" :for="`id-card-${i}`">{{ $t('เลขบัตรประชาชน') }} <span class="bk-req">*</span></label>
                      <button type="button" @click="showInsuranceModal = true" class="mb-1.5 inline-flex items-center gap-1 text-[11px] font-bold text-accent hover:text-accent-mid">
                        <span class="material-symbols-rounded text-[14px]">verified_user</span>{{ $t('ใช้ทำประกัน') }}
                      </button>
                    </div>
                    <input :id="`id-card-${i}`" v-model="p.id_card" type="text" required :placeholder="$t('เลขบัตรประชาชน 13 หลัก')"
                      inputmode="numeric" pattern="[0-9]{13}" maxlength="13" @input="limitDigits(p, 'id_card', 13)"
                      class="bk-input tracking-wider tabular-nums" :class="{ 'is-invalid': showErr(i, 'id_card') }" :aria-invalid="!!showErr(i, 'id_card')" :aria-describedby="showErr(i, 'id_card') ? `err-id_card-${i}` : undefined" />
                    <p v-if="showErr(i, 'id_card')" :id="`err-id_card-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'id_card') }}
                    </p>
                  </div>

                  <div :class="isThaiTraveller(p) ? 'sm:col-span-2' : ''">
                    <p class="bk-label">{{ $t('วัน/เดือน/ปีเกิด (พ.ศ.)') }} <span class="bk-req">*</span></p>
                    <div class="grid grid-cols-[1fr_1.6fr_1.2fr] gap-2">
                      <select :value="p.birth_day" @change="updateBirth(p, 'birth_day', $event.target.value)" required :aria-label="$t('วัน')"
                        class="bk-input bk-select" :class="{ 'is-invalid': showErr(i, 'birth_date') }" :aria-invalid="!!showErr(i, 'birth_date')" :aria-describedby="showErr(i, 'birth_date') ? `err-birth_date-${i}` : undefined">
                        <option value="" disabled>{{ $t('วัน') }}</option>
                        <option v-for="d in daysFor(p)" :key="d" :value="String(d)">{{ d }}</option>
                      </select>
                      <select :value="p.birth_month" @change="updateBirth(p, 'birth_month', $event.target.value)" required :aria-label="$t('เดือน')"
                        class="bk-input bk-select" :class="{ 'is-invalid': showErr(i, 'birth_date') }" :aria-invalid="!!showErr(i, 'birth_date')" :aria-describedby="showErr(i, 'birth_date') ? `err-birth_date-${i}` : undefined">
                        <option value="" disabled>{{ $t('เดือน') }}</option>
                        <option v-for="(m, mi) in thaiMonths" :key="mi" :value="String(mi + 1)">{{ m }}</option>
                      </select>
                      <select :value="p.birth_year" @change="updateBirth(p, 'birth_year', $event.target.value)" required :aria-label="$t('พ.ศ.')"
                        class="bk-input bk-select" :class="{ 'is-invalid': showErr(i, 'birth_date') }" :aria-invalid="!!showErr(i, 'birth_date')" :aria-describedby="showErr(i, 'birth_date') ? `err-birth_date-${i}` : undefined">
                        <option value="" disabled>{{ $t('พ.ศ.') }}</option>
                        <option v-for="y in birthYears" :key="y" :value="String(y)">{{ $isForeign ? y : y + 543 }}</option>
                      </select>
                    </div>
                    <p v-if="showErr(i, 'birth_date')" :id="`err-birth_date-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'birth_date') }}
                    </p>
                  </div>

                  <!-- ทริปที่ทีมงานตรวจเอกสารฉบับจริงหน้างาน — ไม่มีอะไรให้กรอก แค่บอกให้รู้ -->
                  <div v-if="travelDocumentMode === 'on_site'" class="sm:col-span-2 bk-notice bk-notice--amber">
                    <span class="material-symbols-rounded text-[20px] text-amber-600 shrink-0">badge</span>
                    <div>
                      <p class="font-bold text-gray-900">{{ $t('เอกสารเดินทาง') }}</p>
                      <p class="text-gray-600 mt-0.5">{{ $t('ไม่ต้องกรอกล่วงหน้า วันเดินทางนำเอกสารเดินทางฉบับจริงมาแสดงกับทีมงาน') }}</p>
                    </div>
                  </div>

                  <!-- เอกสารเดินทาง — ข้อมูลชุดนี้เอาไปออกตั๋วเครื่องบินตรง ๆ
                       สะกดผิดแม้ตัวเดียวคือขึ้นเครื่องไม่ได้ จึงแยกกล่องให้เห็นชัด -->
                  <div v-if="collectsPassport || needsPassport(p)" class="sm:col-span-2 rounded-2xl border border-amber-200 bg-amber-50/50 p-4 space-y-4">
                    <div class="flex items-start gap-2">
                      <span class="material-symbols-rounded text-[20px] text-amber-600">flight_takeoff</span>
                      <div>
                        <p class="text-sm font-bold text-gray-900">{{ $t('เอกสารเดินทาง') }}</p>
                        <p class="text-xs text-gray-600 mt-0.5">
                          {{ canChooseBorderPass(p) ? $t('ทริปนี้ใช้พาสปอร์ต หรือ Border Pass ก็ได้') : collectsPassport ? $t('กรอกให้ตรงกับหน้าพาสปอร์ตทุกตัวอักษร เพราะใช้ออกตั๋วเครื่องบิน') : $t('ผู้เดินทางต่างชาติใช้ชื่อและเลขพาสปอร์ตทำประกันการเดินทาง กรอกให้ตรงกับหน้าพาสปอร์ต') }}
                        </p>
                      </div>
                    </div>

                    <!-- Border Pass ออกจากบัตรประชาชนไทย — คนต่างชาติไม่เห็นตัวเลือกนี้ -->
                    <div v-if="canChooseBorderPass(p)">
                      <p class="bk-label">{{ $t('มีพาสปอร์ตไหม') }} <span class="bk-req">*</span></p>
                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <button v-for="opt in travelDocumentOptions" :key="opt.value" type="button" @click="p.travel_document = opt.value"
                          class="text-left rounded-2xl border px-4 py-3 transition-all"
                          :class="p.travel_document === opt.value ? 'border-accent bg-accent-tint ring-1 ring-accent' : 'border-gray-200 bg-white hover:border-gray-300'">
                          <span class="block text-sm font-bold text-gray-900">{{ opt.label }}</span>
                          <span class="block text-xs text-gray-500 mt-0.5">{{ opt.hint }}</span>
                        </button>
                      </div>
                      <p v-if="showErr(i, 'travel_document')" :id="`err-travel_document-${i}`" class="bk-error field-error">
                        <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'travel_document') }}
                      </p>
                      <p v-else-if="p.travel_document === 'border_pass'" class="text-xs text-gray-600 mt-2">
                        {{ $t('ทีมงานยื่นทำ Border Pass จากเลขบัตรประชาชนด้านบน วันเดินทางพกบัตรประชาชนตัวจริงมาด้วย') }}
                      </p>
                      <p v-if="p.travel_document === 'border_pass' && borderPassFee > 0" class="text-xs font-bold text-amber-700 mt-1">
                        {{ $t('ค่าทำ Border Pass ฿{fee} ต่อคน บวกในยอดจองแล้ว · หลังทีมงานยื่นทำแล้วเปลี่ยนเป็นพาสปอร์ตไม่ได้ และค่าทำไม่คืน', { fee: borderPassFee.toLocaleString() }) }}
                      </p>
                    </div>

                    <template v-if="needsPassport(p) && (!canChooseBorderPass(p) || p.travel_document === 'passport')">
                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                          <label class="bk-label" :for="`first-name-en-${i}`">{{ $t('ชื่อภาษาอังกฤษ (ตามพาสปอร์ต)') }} <span class="bk-req">*</span></label>
                          <input :id="`first-name-en-${i}`" v-model="p.first_name_en" type="text" required placeholder="SOMCHAI"
                            @input="p.first_name_en = p.first_name_en.toUpperCase(); syncNameEn(p)"
                            class="bk-input uppercase" :class="{ 'is-invalid': showErr(i, 'first_name_en') }" :aria-invalid="!!showErr(i, 'first_name_en')" :aria-describedby="showErr(i, 'first_name_en') ? `err-first_name_en-${i}` : undefined" />
                          <p v-if="showErr(i, 'first_name_en')" :id="`err-first_name_en-${i}`" class="bk-error field-error">
                            <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'first_name_en') }}
                          </p>
                        </div>
                        <div>
                          <label class="bk-label" :for="`last-name-en-${i}`">{{ $t('นามสกุลภาษาอังกฤษ (ตามพาสปอร์ต)') }} <span class="bk-req">*</span></label>
                          <input :id="`last-name-en-${i}`" v-model="p.last_name_en" type="text" required placeholder="JAIDEE"
                            @input="p.last_name_en = p.last_name_en.toUpperCase(); syncNameEn(p)"
                            class="bk-input uppercase" :class="{ 'is-invalid': showErr(i, 'last_name_en') }" :aria-invalid="!!showErr(i, 'last_name_en')" :aria-describedby="showErr(i, 'last_name_en') ? `err-last_name_en-${i}` : undefined" />
                          <p v-if="showErr(i, 'last_name_en')" :id="`err-last_name_en-${i}`" class="bk-error field-error">
                            <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'last_name_en') }}
                          </p>
                        </div>
                      </div>

                      <!-- จำเลขไม่ได้ / ไม่ได้พกเล่มมา — จองไปก่อน แล้วกรอกทีหลังผ่านลิงก์
                           ในอีเมลหรือหน้าใบจอง (ระบบตามเก็บเตือนซ้ำก่อนเดินทาง) -->
                      <label v-if="collectsPassport" class="flex items-start gap-3 rounded-2xl border px-4 py-3 cursor-pointer transition-all bg-white"
                        :class="p.passport_later ? 'border-accent bg-accent-tint' : 'border-gray-200 hover:border-gray-300'">
                        <input v-model="p.passport_later" type="checkbox" class="bk-check mt-0.5" />
                        <span>
                          <span class="block text-sm font-bold text-gray-900">{{ $t('ยังไม่มีพาสปอร์ตอยู่กับตัว ขอกรอกเลขทีหลัง') }}</span>
                          <span class="block text-xs text-gray-500 mt-0.5">{{ $t('จองไปก่อนได้ เราจะส่งลิงก์ให้กรอกเลขและวันหมดอายุพาสปอร์ต และกรอกได้ในหน้าการจองของคุณ') }}</span>
                        </span>
                      </label>

                      <div v-if="!(collectsPassport && p.passport_later)" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                          <label class="bk-label" :for="`passport-no-${i}`">{{ $t('เลขที่พาสปอร์ต') }} <span class="bk-req">*</span></label>
                          <input :id="`passport-no-${i}`" v-model="p.passport_no" type="text" required placeholder="AA1234567" maxlength="20"
                            @input="p.passport_no = p.passport_no.toUpperCase().replace(/[^A-Z0-9]/g, '')"
                            class="bk-input uppercase tracking-wider" :class="{ 'is-invalid': showErr(i, 'passport_no') }" :aria-invalid="!!showErr(i, 'passport_no')" :aria-describedby="showErr(i, 'passport_no') ? `err-passport_no-${i}` : undefined" />
                          <p v-if="showErr(i, 'passport_no')" :id="`err-passport_no-${i}`" class="bk-error field-error">
                            <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'passport_no') }}
                          </p>
                        </div>
                        <div v-if="collectsPassport">
                          <label class="bk-label" :for="`passport-exp-${i}`">{{ $t('วันหมดอายุพาสปอร์ต') }} <span class="bk-req">*</span></label>
                          <input :id="`passport-exp-${i}`" v-model="p.passport_expires_at" type="date" required :min="minPassportExpiry"
                            class="bk-input" :class="{ 'is-invalid': showErr(i, 'passport_expires_at') }" :aria-invalid="!!showErr(i, 'passport_expires_at')" :aria-describedby="showErr(i, 'passport_expires_at') ? `err-passport_expires_at-${i}` : undefined" />
                          <p v-if="showErr(i, 'passport_expires_at')" :id="`err-passport_expires_at-${i}`" class="bk-error field-error">
                            <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'passport_expires_at') }}
                          </p>
                          <p v-else class="bk-hint mt-1.5">{{ $t('ต้องเหลืออายุอย่างน้อย 6 เดือนนับจากวันเดินทาง') }}</p>
                        </div>
                      </div>
                      <p v-else class="text-xs text-amber-700 font-bold flex items-start gap-1.5">
                        <span class="material-symbols-rounded text-[16px]">schedule</span>
                        <span>{{ $t('อย่าลืมกรอกก่อนวันเดินทาง ทีมงานต้องใช้ออกตั๋วและเอกสาร และพาสปอร์ตต้องเหลืออายุอย่างน้อย 6 เดือนนับจากวันเดินทาง') }}</span>
                      </p>
                    </template>
                  </div>
                </div>

                <!-- การติดต่อ -->
                <h4 class="bk-group-title">
                  <span class="material-symbols-rounded text-[18px]">call</span>{{ $t('การติดต่อ') }}
                </h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-4">
                  <div>
                    <label class="bk-label" :for="`phone-${i}`">{{ $t('เบอร์โทรศัพท์') }} <span class="bk-req">*</span></label>
                    <input :id="`phone-${i}`" v-model="p.phone" type="tel" required :placeholder="isThaiTraveller(p) ? '08X-XXX-XXXX' : '+44 7700 900123'"
                      :inputmode="isThaiTraveller(p) ? 'numeric' : 'tel'" :maxlength="isThaiTraveller(p) ? 10 : 20"
                      :autocomplete="`section-traveller${i} tel-national`"
                      @input="isThaiTraveller(p) && limitDigits(p, 'phone', 10)"
                      class="bk-input tabular-nums" :class="{ 'is-invalid': showErr(i, 'phone') }" :aria-invalid="!!showErr(i, 'phone')" :aria-describedby="showErr(i, 'phone') ? `err-phone-${i}` : undefined" />
                    <p v-if="showErr(i, 'phone')" :id="`err-phone-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'phone') }}
                    </p>
                  </div>
                  <div v-if="bookingFor === 'friend' && i === 0">
                    <label class="bk-label" :for="`email-${i}`">{{ $t('อีเมลสำหรับแจ้งสถานะการจอง') }} <span class="bk-req">*</span></label>
                    <input :id="`email-${i}`" v-model.trim="p.email" type="email" required placeholder="friend@example.com" autocomplete="email"
                      class="bk-input" :class="{ 'is-invalid': showErr(i, 'email') }" :aria-invalid="!!showErr(i, 'email')" :aria-describedby="showErr(i, 'email') ? `err-email-${i}` : undefined" />
                    <p v-if="showErr(i, 'email')" :id="`err-email-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'email') }}
                    </p>
                  </div>
                  <div :class="{ 'sm:col-start-1': bookingFor === 'friend' && i === 0 }">
                    <label class="bk-label" :for="`emergency-contact-${i}`">{{ $t('ผู้ติดต่อฉุกเฉิน') }} <span class="bk-req">*</span></label>
                    <input :id="`emergency-contact-${i}`" v-model="p.emergency_contact" type="text" required :placeholder="$t('ชื่อผู้ติดต่อ')"
                      class="bk-input" :class="{ 'is-invalid': showErr(i, 'emergency_contact') }" :aria-invalid="!!showErr(i, 'emergency_contact')" :aria-describedby="showErr(i, 'emergency_contact') ? `err-emergency_contact-${i}` : undefined" />
                    <p v-if="showErr(i, 'emergency_contact')" :id="`err-emergency_contact-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'emergency_contact') }}
                    </p>
                  </div>
                  <div>
                    <label class="bk-label" :for="`emergency-phone-${i}`">{{ $t('เบอร์ฉุกเฉิน') }} <span class="bk-req">*</span></label>
                    <input :id="`emergency-phone-${i}`" v-model="p.emergency_phone" type="tel" required :placeholder="isThaiTraveller(p) ? '08X-XXX-XXXX' : '+44 7700 900123'"
                      :inputmode="isThaiTraveller(p) ? 'numeric' : 'tel'" :maxlength="isThaiTraveller(p) ? 10 : 20"
                      @input="isThaiTraveller(p) && limitDigits(p, 'emergency_phone', 10)"
                      class="bk-input tabular-nums" :class="{ 'is-invalid': showErr(i, 'emergency_phone') }" :aria-invalid="!!showErr(i, 'emergency_phone')" :aria-describedby="showErr(i, 'emergency_phone') ? `err-emergency_phone-${i}` : undefined" />
                    <p v-if="showErr(i, 'emergency_phone')" :id="`err-emergency_phone-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'emergency_phone') }}
                    </p>
                  </div>
                  <div class="sm:col-span-2">
                    <p class="bk-label">{{ $t('ผู้ติดต่อเป็นอะไรกับผู้เดินทาง') }} <span class="bk-req">*</span></p>
                    <EmergencyRelationPicker v-model="p.emergency_relation" :error="!!showErr(i, 'emergency_relation')" />
                    <p v-if="showErr(i, 'emergency_relation')" :id="`err-emergency_relation-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'emergency_relation') }}
                    </p>
                  </div>
                </div>

                <!-- สุขภาพและอาหาร -->
                <h4 class="bk-group-title">
                  <span class="material-symbols-rounded text-[18px]">health_and_safety</span>{{ $t('สุขภาพและอาหาร') }}
                </h4>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-4">
                  <div>
                    <p class="bk-label">{{ $t('กรุ๊ปเลือด') }} <span class="bk-req">*</span></p>
                    <div class="bk-seg bk-seg--4">
                      <button v-for="bg in BLOOD_GROUPS" :key="bg" type="button" class="bk-seg-btn bk-seg-btn--sm"
                        :class="{ 'is-active': p.blood_group === bg, 'is-invalid': showErr(i, 'blood_group') }" @click="p.blood_group = bg">{{ bg }}</button>
                    </div>
                    <p v-if="showErr(i, 'blood_group')" :id="`err-blood_group-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'blood_group') }}
                    </p>
                  </div>
                  <div>
                    <p class="bk-label">{{ $t('ต้องการอาหารฮาลาล') }} <span class="bk-req">*</span></p>
                    <div class="bk-seg bk-seg--2">
                      <button type="button" class="bk-seg-btn bk-seg-btn--sm" :class="{ 'is-active': p.halal_food === true, 'is-invalid': showErr(i, 'halal_food') }"
                        @click="p.halal_food = true">{{ $t('ต้องการ') }}</button>
                      <button type="button" class="bk-seg-btn bk-seg-btn--sm" :class="{ 'is-active': p.halal_food === false, 'is-invalid': showErr(i, 'halal_food') }"
                        @click="p.halal_food = false">{{ $t('ไม่จำเป็น') }}</button>
                    </div>
                    <p v-if="showErr(i, 'halal_food')" :id="`err-halal_food-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'halal_food') }}
                    </p>
                  </div>

                  <div class="sm:col-span-2">
                    <div class="flex items-center justify-between gap-3">
                      <label class="bk-label" :for="`allergies-${i}`">{{ $t('การแพ้อาหาร / อื่นๆ') }} <span class="bk-req">*</span></label>
                      <button type="button" @click="p.allergies = 'ไม่มี'" class="bk-chip bk-chip--xs mb-1.5" :class="{ 'is-active': p.allergies === 'ไม่มี' }">{{ $t('ไม่มี') }}</button>
                    </div>
                    <input :id="`allergies-${i}`" v-model="p.allergies" type="text" required :placeholder="$t('เช่น แพ้อาหารทะเล, ไม่ทานเนื้อ หรือ ไม่มี')"
                      class="bk-input" :class="{ 'is-invalid': showErr(i, 'allergies') }" :aria-invalid="!!showErr(i, 'allergies')" :aria-describedby="showErr(i, 'allergies') ? `err-allergies-${i}` : undefined" />
                    <p v-if="showErr(i, 'allergies')" :id="`err-allergies-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'allergies') }}
                    </p>
                  </div>

                  <div class="sm:col-span-2">
                    <div class="flex items-center justify-between gap-3">
                      <label class="bk-label" :for="`health-notes-${i}`">{{ $t('หมายเหตุสุขภาพ') }} <span class="bk-req">*</span></label>
                      <button type="button" @click="p.health_notes = 'ไม่มี'" class="bk-chip bk-chip--xs mb-1.5" :class="{ 'is-active': p.health_notes === 'ไม่มี' }">{{ $t('ไม่มี') }}</button>
                    </div>
                    <textarea :id="`health-notes-${i}`" v-model="p.health_notes" rows="2" required :placeholder="$t('แพ้ยา, โรคประจำตัว หรือ ไม่มี')"
                      class="bk-input bk-textarea" :class="{ 'is-invalid': showErr(i, 'health_notes') }" :aria-invalid="!!showErr(i, 'health_notes')" :aria-describedby="showErr(i, 'health_notes') ? `err-health_notes-${i}` : undefined"></textarea>
                    <p v-if="showErr(i, 'health_notes')" :id="`err-health_notes-${i}`" class="bk-error field-error">
                      <span class="material-symbols-rounded text-[14px]">error</span>{{ showErr(i, 'health_notes') }}
                    </p>
                  </div>
                </div>

                <!-- เอกสารแนบที่ทริปนี้ขอ — รายการและข้อความ "ใช้สำหรับ..."
                     มาจากที่แอดมินตั้งไว้บนทริป ไฟล์อัปโหลดจริงหลังสร้างการจอง -->
                <div v-if="passengerDocRequirements(p).length" class="mt-6 rounded-2xl border border-violet-200 bg-violet-50/50 p-4 space-y-4">
                  <div class="flex items-start gap-2">
                    <span class="material-symbols-rounded text-[20px] text-violet-600">attach_file</span>
                    <div>
                      <p class="text-sm font-bold text-gray-900">{{ $t('เอกสารที่ต้องแนบ') }}</p>
                      <p class="text-xs text-gray-600 mt-0.5">{{ $t('รองรับไฟล์รูปภาพและ PDF ขนาดไม่เกิน {MAX_DOC_MB} MB ต่อไฟล์', { MAX_DOC_MB }) }}</p>
                      <p class="text-xs text-violet-700 font-bold mt-1">{{ $t('ยังไม่พร้อม? กดจองต่อได้เลย แล้วกลับมาแนบที่หน้ารายละเอียดการจองก่อนวันเดินทาง') }}</p>
                    </div>
                  </div>

                  <div v-for="doc in passengerDocRequirements(p)" :key="doc.key">
                    <p class="text-sm font-bold text-gray-700">
                      {{ doc.label }}
                      <span v-if="doc.required" class="text-xs font-bold text-red-500">{{ $t('(ต้องแนบก่อนเดินทาง)') }}</span>
                      <span v-else class="text-xs font-bold text-gray-500">{{ $t('(ไม่บังคับ)') }}</span>
                    </p>
                    <p v-if="doc.note" class="text-xs text-gray-600 mt-1">{{ doc.note }}</p>
                    <DocumentGuideButton :doc="doc" :max-size-mb="MAX_DOC_MB" :max-files="maxDocFiles(doc)" class="mt-1" />

                    <div v-if="docFiles(i, doc.key).length" class="mt-2 space-y-2">
                      <div v-for="(file, fi) in docFiles(i, doc.key)" :key="fi"
                        class="flex items-center gap-2 bg-white border border-violet-100 rounded-xl px-3 py-2.5">
                        <span class="material-symbols-rounded text-[18px] text-violet-500 shrink-0">{{ file.type === 'application/pdf' ? 'picture_as_pdf' : 'image' }}</span>
                        <span class="text-xs font-bold text-gray-700 truncate flex-1">{{ file.name }}</span>
                        <span class="text-[11px] text-gray-500 font-bold shrink-0">{{ fileSizeLabel(file.size) }}</span>
                        <button type="button" @click="removeDocFile(i, doc.key, fi)" :title="$t('เอาไฟล์นี้ออก')" class="text-gray-500 hover:text-red-500 shrink-0">
                          <span class="material-symbols-rounded text-[18px]">close</span>
                        </button>
                      </div>
                    </div>

                    <DocumentFilePicker v-if="docFiles(i, doc.key).length < maxDocFiles(doc)"
                      :has-files="docFiles(i, doc.key).length > 0" :multiple="maxDocFiles(doc) > 1"
                      :max-size-mb="MAX_DOC_MB" @picked="(files) => addDocFiles(i, doc.key, files)" />
                  </div>
                </div>

                <!-- กรอกคนนี้ครบแล้ว → พับเก็บแล้วพาไปคนถัดไป -->
                <div v-if="i < passengers.length - 1 && passengerErrorCount(i) === 0" class="mt-6 flex justify-end">
                  <button type="button" class="bk-next-btn" @click="goToNextTraveller(i)">
                    {{ $t('ถัดไป: ผู้เดินทางคนที่ {v}', { v: i + 2 }) }}
                    <span class="material-symbols-rounded text-[18px]">arrow_downward</span>
                  </button>
                </div>
              </div>
            </section>
            </template>

            <!-- Incomplete-fields summary -->
            <div v-if="attempted && !isGift && incompletePassengers.length" class="bk-notice bk-notice--red" role="alert">
              <span class="material-symbols-rounded text-[20px] text-red-600 shrink-0" style="font-variation-settings:'FILL' 1">error</span>
              <div class="min-w-0 flex-1">
                <p class="font-bold text-red-700">{{ $t('ยังกรอกข้อมูลไม่ครบ กรุณาตรวจสอบช่องที่ทำเครื่องหมายสีแดง') }}</p>
                <ul class="mt-2 space-y-2">
                  <li v-for="item in incompletePassengers" :key="item.index">
                    <button type="button" @click="scrollToPassenger(item.index)" class="text-left font-bold text-red-700 hover:underline">
                      {{ $t('ผู้เดินทางคนที่ {v} — ยังขาดข้อมูล {count} ช่อง', { v: item.index + 1, count: item.count }) }}
                    </button>
                    <p class="mt-0.5 text-[13px] text-red-500 leading-relaxed">{{ Object.values(passengerErrors[item.index] || {}).join(' · ') }}</p>
                  </li>
                </ul>
              </div>
            </div>

            <div class="pt-2 flex flex-col-reverse sm:flex-row gap-3 sm:justify-end">
              <button @click="backFromPassengers" class="bk-btn bk-btn--ghost">
                <span class="material-symbols-rounded text-[20px]">arrow_back</span>
                {{ $t('ย้อนกลับ') }}
              </button>
              <button @click="goToSummary" class="bk-btn bk-btn--primary" :class="{ 'opacity-60': attempted && !isStepValid }">
                <span>{{ $t('ดูสรุปการจอง') }}</span>
                <span class="material-symbols-rounded text-[20px]">arrow_forward</span>
              </button>
            </div>
          </div>

          <!-- Step 2/3: Summary -->
          <div v-if="step === (isTrekking ? 3 : 2)">
            <div class="mb-6 sm:mb-8 bg-white p-6 md:p-8 rounded-[2rem] border border-gray-100">
              <div class="flex items-center gap-3 mb-2">
                <div class="w-8 h-8 rounded-full bg-accent/10 text-accent flex items-center justify-center">
                  <span class="material-symbols-rounded text-lg">fact_check</span>
                </div>
                <h2 class="text-2xl font-bold text-gray-900">{{ $t('ตรวจสอบความถูกต้อง') }}</h2>
              </div>
              <p class="text-gray-500">{{ $t('กรุณาตรวจสอบรายละเอียดการจองอีกครั้งก่อนทำการชำระเงิน') }}</p>
            </div>

            <CountdownTimer v-if="seatsStore.countdownSeconds > 0"
              :seconds="seatsStore.countdownSeconds" class="mb-6 sm:mb-8" />

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6 sm:mb-8">
              <div class="flex flex-col gap-6">
                <!-- Trip Details Card -->
                <div class="bg-white border border-gray-100 rounded-[2rem] p-6 md:p-8">
                  <h3 class="font-bold text-gray-900 text-lg mb-6 flex items-center gap-3">
                    <span class="material-symbols-rounded text-accent">confirmation_number</span>
                    {{ $t('รายละเอียดการจอง') }}
                  </h3>
                  
                  <div class="space-y-4">
                    <div class="flex justify-between items-start py-3 border-b border-gray-50">
                      <span class="text-gray-500 text-sm font-medium">{{ $t('ชื่อทริป') }}</span>
                      <span class="text-gray-900 text-sm font-bold text-right max-w-[200px]">{{ schedule.trip?.title }}</span>
                    </div>
                    <div v-if="isGift" class="flex justify-between items-center gap-4 py-3 border-b border-gray-50">
                      <span class="text-gray-500 text-sm font-medium">{{ $t('ของขวัญถึง') }}</span>
                      <span class="inline-flex items-center gap-1.5 text-sm font-bold text-accent-mid">
                        <span class="material-symbols-rounded text-[18px]" style="font-variation-settings:'FILL' 1">redeem</span>{{ giftRecipient }}
                      </span>
                    </div>
                    <div class="flex justify-between items-center py-3 border-b border-gray-50">
                      <span class="text-gray-500 text-sm font-medium">{{ $t('วันเดินทาง') }}</span>
                      <span class="text-gray-900 text-sm font-bold">{{ formatDate(schedule.departure_date) }}</span>
                    </div>
                    <div v-if="isFlightSchedule && hasFlightPlan(schedule.flight_plan)" class="py-4 border-b border-gray-50">
                      <p class="text-gray-500 text-sm font-medium mb-3">{{ $t('เที่ยวบินและจุดนัดพบ') }}</p>
                      <FlightPlanDetails :plan="schedule.flight_plan" />
                    </div>
                    <!-- ที่พักรายคืน — ต้องรู้ก่อนจ่ายเงิน -->
                    <div v-if="schedule.lodging" class="flex justify-between items-start gap-4 py-3 border-b border-gray-50">
                      <span class="text-gray-500 text-sm font-medium shrink-0">{{ $t('ที่พักรายคืน') }}</span>
                      <ul class="min-w-0 space-y-1.5 text-right text-sm">
                        <li v-for="stay in schedule.lodging.stays" :key="stay.from">
                          <span class="block text-gray-500 font-medium">{{ stay.label }}</span>
                          <span class="block text-gray-900 font-bold">{{ stay.title }}</span>
                          <span v-if="stay.pending_label" class="block text-amber-800 font-medium">{{ stay.pending_label }}</span>
                        </li>
                      </ul>
                    </div>
                    <!-- กันลูกค้าเข้าใจผิดว่าค่าอาหารรวมหมด ทั้งที่บางมื้อต้องจ่ายเอง -->
                    <div v-if="schedule.trip?.meals" class="flex justify-between items-start gap-4 py-3 border-b border-gray-50">
                      <span class="text-gray-500 text-sm font-medium shrink-0">{{ $t('อาหาร') }}</span>
                      <span class="text-gray-900 text-sm font-bold text-right">{{ schedule.trip.meals.summary }}</span>
                    </div>
                    <div v-if="selectedPickup" class="flex justify-between items-start py-3 border-b border-gray-50">
                      <span class="text-gray-500 text-sm font-medium">{{ $t('จุดขึ้นรถ') }}</span>
                      <div class="text-right">
                        <p class="text-gray-900 text-sm font-bold">{{ selectedPickup.pickup_location }}</p>
                        <p class="text-[10px] text-accent font-bold uppercase tracking-wider">{{ selectedPickup.region_label }}</p>
                      </div>
                    </div>
                    <div v-if="showPickupWaitRule && (selectedPickup || customPickup)" class="flex items-start gap-2 py-3 border-b border-gray-50 text-sm font-semibold text-amber-900">
                      <span class="material-symbols-rounded text-amber-600 text-[18px] shrink-0">timer</span>
                      <span class="leading-relaxed">{{ pickupWaitRuleText }}</span>
                    </div>
                    <div v-if="hasSeatMap" class="flex justify-between items-center py-3">
                      <span class="text-gray-500 text-sm font-medium">{{ $t('ที่นั่งที่เลือก') }}</span>
                      <span class="px-3 py-1 bg-accent-tint text-accent text-sm font-black rounded-lg border border-accent/15 italic tracking-widest">{{ seatsStore.selectedSeatIds.join(', ') }}</span>
                    </div>
                  </div>
                </div>

                <!-- Promo Code Card -->
                <div class="bg-white border border-gray-100 rounded-[2rem] p-6">
                  <h3 class="font-bold text-gray-900 text-lg mb-4 flex items-center gap-2">
                    <span class="material-symbols-rounded text-accent">local_offer</span>
                    {{ $t('โค้ดส่วนลด / โปรโมชั่น') }}
                  </h3>
                  
                  <div v-if="!promotionData" class="flex flex-col gap-2">
                    <div class="flex gap-2">
                      <input v-model="promotionInput" type="text" :placeholder="$t('กรอกโค้ดส่วนลด (ถ้ามี)')"
                        class="min-w-0 flex-1 border-2 border-gray-200 rounded-xl px-4 py-3 text-sm text-gray-900 focus:ring-4 focus:ring-accent/10 focus:border-accent outline-none transition-all uppercase"
                        @keyup.enter="applyPromotion" />
                      <button @click="applyPromotion" :disabled="promotionLoading || !promotionInput.trim()"
                        class="bg-gray-900 text-white px-6 py-3 rounded-xl font-bold text-sm hover:bg-gray-800 disabled:opacity-50 transition-all flex items-center justify-center gap-2 shrink-0">
                        <span v-if="promotionLoading" class="w-4 h-4 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                        <span>{{ $t('ใช้งาน') }}</span>
                      </button>
                    </div>
                    <p v-if="promotionError" class="text-red-500 text-xs font-bold mt-1">{{ promotionError }}</p>
                  </div>
                  
                  <div v-else class="bg-accent-tint border border-accent/15 rounded-xl p-4 flex items-center justify-between">
                    <div>
                      <div class="flex items-center gap-2 mb-1">
                        <span class="material-symbols-rounded text-accent text-[18px]">check_circle</span>
                        <span class="font-bold text-accent-mid text-sm">{{ $t('โค้ด {promotionCode} ถูกใช้งานแล้ว', { promotionCode }) }}</span>
                      </div>
                      <p class="text-xs text-accent font-medium">{{ $t('ได้รับส่วนลด ฿{toLocaleString}', { toLocaleString: discountAmount.toLocaleString() }) }}</p>
                      <p v-if="promotionData?.coupon_type === 'free_rental' && discountAmount <= 0" class="text-xs text-gray-500 mt-1">{{ $t('คูปองนี้ลดค่าเช่าอุปกรณ์ เลือกอุปกรณ์ที่จะเช่าก่อนจึงจะเห็นส่วนลด') }}</p>
                    </div>
                    <button @click="removePromotion" class="text-gray-500 hover:text-red-500 transition-colors p-2">
                      <span class="material-symbols-rounded text-xl">close</span>
                    </button>
                  </div>

                  <PartnerCodeField class="mt-4" />
                </div>
              </div>

              <!-- Price Card -->
              <div class="bg-white border border-gray-100 rounded-[2rem] p-6 md:p-8 flex flex-col justify-between">
                <div>
                  <h3 class="font-bold text-gray-900 text-lg mb-6 flex items-center gap-3">
                    <span class="material-symbols-rounded text-accent">payments</span>
                    {{ $t('สรุปค่าใช้จ่าย') }}
                  </h3>

                  <div class="space-y-3 mb-6 sm:mb-8">
                    <template v-if="!hasVariedPickupPrices">
                      <div class="flex justify-between text-sm">
                        <span class="text-gray-500 font-medium">{{ $t('ราคาต่อที่นั่ง') }}</span>
                        <span class="font-bold text-gray-900">{{ $t('฿{Number}', { Number: Number(effectivePrice).toLocaleString() }) }}</span>
                      </div>
                      <div class="flex justify-between text-sm">
                        <span class="text-gray-500 font-medium">{{ $t('จำนวนผู้เดินทาง') }}</span>
                        <span class="font-bold text-gray-900">{{ $t('{length} คน', { length: passengers.length }) }}</span>
                      </div>
                    </template>
                    <template v-else>
                      <div v-for="(p, i) in passengers" :key="i" class="flex justify-between text-sm">
                        <span class="text-gray-500 font-medium">{{ $t('คนที่ {v}{v2}', { v: i + 1, v2: p.nickname ? ` (${p.nickname})` : '' }) }}</span>
                        <span class="font-bold text-gray-900">{{ $t('฿{passengerTicketPrice}', { passengerTicketPrice: passengerTicketPrice(p).toLocaleString() }) }}</span>
                      </div>
                    </template>
                    <div v-for="line in selectedOptionLines" :key="`option-${line.key}`" class="flex justify-between items-start gap-3 text-sm">
                      <span class="text-gray-500 font-medium min-w-0">{{ line.group }}: {{ line.name }} ×{{ line.count }}</span>
                      <span class="font-bold text-gray-900 shrink-0">{{ optionLineLabel(line) }}</span>
                    </div>
                    <div v-for="addon in selectedAddonItems" :key="addon.index" class="flex justify-between items-center text-sm text-amber-700">
                      <span class="flex items-center gap-2 min-w-0">
                        <img v-if="addon.image_url" :src="addon.image_url" :alt="addon.name" class="w-7 h-7 rounded-md object-cover shrink-0 border border-amber-100" />
                        <span v-else class="material-symbols-rounded text-[16px] shrink-0">add_circle</span>
                        <span class="truncate">{{ addon.name }}</span>
                        <span class="shrink-0 text-amber-500 font-bold">×{{ addon.quantity }}</span>
                      </span>
                      <span class="font-bold shrink-0">{{ $t('+฿{addonLineTotal}', { addonLineTotal: addonLineTotal(addon).toLocaleString() }) }}</span>
                    </div>
                    <div v-for="item in selectedRentalItems" :key="`rental-${item.index}`" class="flex justify-between items-center text-sm text-sky-700">
                      <span class="flex items-center gap-2 min-w-0">
                        <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="w-7 h-7 rounded-md object-cover shrink-0 border border-sky-100" />
                        <span v-else class="material-symbols-rounded text-[16px] shrink-0">backpack</span>
                        <span class="truncate">{{ item.name }}</span>
                        <span class="shrink-0 text-sky-500 font-bold">×{{ item.quantity }}</span>
                      </span>
                      <span class="font-bold shrink-0">{{ $t('+฿{rentalLineTotal}', { rentalLineTotal: rentalLineTotal(item).toLocaleString() }) }}</span>
                    </div>
                    <div v-if="borderPassTotal > 0" class="flex justify-between items-center text-sm text-amber-700">
                      <span class="flex items-center gap-2 min-w-0">
                        <span class="material-symbols-rounded text-[16px] shrink-0">badge</span>
                        <span class="truncate">{{ $t('ค่าทำ Border Pass') }}</span>
                        <span class="shrink-0 text-amber-500 font-bold">×{{ borderPassCount }}</span>
                      </span>
                      <span class="font-bold shrink-0">{{ $t('+฿{toLocaleString}', { toLocaleString: borderPassTotal.toLocaleString() }) }}</span>
                    </div>
                    <div v-if="hotelPickupFee > 0" class="flex justify-between items-center text-sm text-amber-700">
                      <span class="flex items-center gap-2 min-w-0">
                        <span class="material-symbols-rounded text-[16px] shrink-0">hotel</span>
                        <span class="truncate">{{ $t('ค่ารับนอกเขต') }}</span>
                      </span>
                      <span class="font-bold shrink-0">{{ $t('+฿{toLocaleString}', { toLocaleString: hotelPickupFee.toLocaleString() }) }}</span>
                    </div>
                    <div v-if="selectedVehicleOption && vehicleAdjustment !== 0" class="flex justify-between items-center text-sm text-accent">
                      <span class="font-bold flex items-center gap-2 min-w-0">
                        <span class="material-symbols-rounded text-[16px] shrink-0">directions_bus</span>
                        <span class="truncate">{{ selectedVehicleOption.label }}</span>
                        <span class="shrink-0 text-accent font-bold">×{{ seatCount }}</span>
                      </span>
                      <span class="font-bold shrink-0">{{ $t('{v}฿{v2}', { v: vehicleAdjustment > 0 ? '+' : '-', v2: (Math.abs(vehicleAdjustment) * seatCount).toLocaleString() }) }}</span>
                    </div>
                    <div v-if="promotionData" class="flex justify-between text-sm text-accent pt-2 border-t border-gray-100">
                      <span class="flex items-center gap-1 font-medium">
                        <span class="material-symbols-rounded text-[16px]">local_offer</span>
                        {{ $t('ส่วนลด ({promotionCode})', { promotionCode }) }}
                      </span>
                      <span class="font-bold">{{ $t('-฿{toLocaleString}', { toLocaleString: discountAmount.toLocaleString() }) }}</span>
                    </div>
                  </div>
                </div>

                <div class="pt-6 border-t border-gray-100">
                  <p class="text-sm font-bold text-gray-500 mb-1">{{ $t('ยอดรวมสุทธิ') }}</p>
                  <div class="flex items-baseline gap-1 text-accent">
                    <span class="text-lg font-bold">{{ $t('฿') }}</span>
                    <span class="text-3xl font-extrabold font-heavent tracking-tight">{{ totalAmount.toLocaleString() }}</span>
                  </div>
                  <p class="mt-2 text-[11px] text-gray-500 font-medium">{{ $t('รวมประกันอุบัติเหตุระหว่างเดินทางแล้ว') }}</p>
                </div>
              </div>
            </div>

            <!-- ของขวัญ: การ์ดที่ผู้รับจะเห็น แทนรายชื่อผู้เดินทาง -->
            <div v-if="isGift" class="bg-white border border-gray-100 rounded-[2rem] p-5 sm:p-6 mb-6 sm:mb-8">
              <h3 class="font-bold text-gray-900 text-lg mb-4 flex items-center gap-3">
                <span class="material-symbols-rounded text-accent" style="font-variation-settings:'FILL' 1">redeem</span>
                {{ $t('ของขวัญ') }}
              </h3>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-start">
                <div class="gift-preview">
                  <span class="material-symbols-rounded gift-preview__ribbon" style="font-variation-settings:'FILL' 1">redeem</span>
                  <p class="text-sm font-semibold text-white/85">{{ $t('ถึง {name}', { name: giftRecipient.trim() }) }}</p>
                  <p class="mt-1 text-lg font-extrabold text-white leading-snug line-clamp-2">{{ schedule.trip?.title }}</p>
                  <p class="mt-1 text-xs font-semibold text-white/80">{{ formatDate(schedule.departure_date) }} · {{ $t('{n} คน', { n: passengers.length }) }}</p>
                  <p v-if="giftMessage.trim()" class="mt-3 text-sm text-white/95 italic leading-relaxed line-clamp-4">“{{ giftMessage.trim() }}”</p>
                  <p class="mt-4 text-xs font-bold text-white/90">— {{ giftFrom.trim() }}</p>
                </div>
                <ol class="space-y-2">
                  <li v-for="(s, si) in giftSteps" :key="si" class="flex items-start gap-2.5 rounded-2xl bg-gray-50 px-3.5 py-3">
                    <span class="w-6 h-6 rounded-full bg-accent text-white text-xs font-bold flex items-center justify-center shrink-0">{{ si + 1 }}</span>
                    <span class="text-[13px] font-semibold text-gray-700 leading-snug">{{ s }}</span>
                  </li>
                </ol>
              </div>
            </div>

            <!-- Passenger Summary List -->
            <div v-else class="bg-white border border-gray-100 rounded-[2rem] p-6 md:p-8 mb-6 sm:mb-8">
              <h3 class="font-bold text-gray-900 text-lg mb-6 flex items-center gap-3">
                <span class="material-symbols-rounded text-accent">group</span>
                {{ $t('รายชื่อผู้เดินทาง ({length})', { length: passengers.length }) }}
              </h3>
              
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div v-for="(p, i) in passengers" :key="i"
                  class="flex items-center gap-4 p-4 rounded-2xl bg-gray-50 border border-gray-100 hover:border-accent/25 hover:bg-accent-tint/50 transition-all duration-300">
                  <div class="w-10 h-10 rounded-xl bg-accent text-white flex items-center justify-center text-sm font-black shrink-0 italic">
                    {{ i + 1 }}
                  </div>
                  <div class="flex-1 min-w-0">
                    <p class="font-bold text-gray-900 text-sm truncate">{{ $isForeign ? `${$t(p.title)} ` : p.title }}{{ p.name }} <span v-if="p.nickname" class="text-accent ml-1">({{ p.nickname }})</span></p>
                    <div class="flex flex-wrap gap-2 mt-1">
                      <span v-if="hasSeatMap && seatsStore.selectedSeats[i]" class="text-[10px] bg-white border border-gray-200 text-gray-600 px-2 py-0.5 rounded-full font-bold">{{ $t('ที่นั่ง {v}', { v: seatsStore.selectedSeats[i].id }) }}</span>
                      <span class="text-[10px] bg-white border border-gray-200 text-gray-600 px-2 py-0.5 rounded-full font-bold">{{ $t('กรุ๊ปเลือด {v}', { v: p.blood_group || '-' }) }}</span>
                      <span v-if="pickupPoints.length && p.pickup_point_id" class="text-[10px] bg-accent-tint border border-accent/15 text-accent px-2 py-0.5 rounded-full font-bold flex items-center gap-1">
                        <span class="material-symbols-rounded text-[11px]">location_on</span>
                        {{ pickupPoints.find(pt => pt.id === p.pickup_point_id)?.pickup_location || '-' }}
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="flex flex-col sm:flex-row gap-4">
              <button @click="step = hasSeatMap ? (isTrekking ? 2 : 1) : (isTrekking ? 1 : 0)"
                class="flex items-center justify-center gap-2 text-gray-500 hover:text-gray-900 px-6 sm:px-8 py-4 rounded-2xl font-bold text-base transition-all">
                <span class="material-symbols-rounded text-[20px]">arrow_back</span>
                {{ $t('ย้อนกลับ') }}
              </button>
              <button @click="createBooking"
                :disabled="bookingLoading"
                class="flex-1 flex items-center justify-center gap-3 bg-accent text-white px-6 sm:px-8 py-4 rounded-2xl font-extrabold text-lg hover:bg-accent-mid active:scale-[0.99] transition-all disabled:opacity-50">
                <span v-if="bookingLoading" class="w-6 h-6 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                <span v-else class="material-symbols-rounded text-[22px]">verified</span>
                <span>{{ bookingLoading ? $t('กำลังสร้างการจอง...') : $t('ยืนยันและชำระเงิน') }}</span>
              </button>
            </div>
            
            <p v-if="bookingError" role="alert" class="flex items-center gap-2 text-red-600 text-sm mt-6 p-4 bg-red-50 border border-red-100 rounded-2xl animate-in shake duration-500">
              <span class="material-symbols-rounded text-[20px]" style="font-variation-settings:'FILL' 1,'wght' 400">error</span>
              {{ bookingError }}
            </p>
          </div>
        </div>

        <!-- Right: Booking Panel (Sidebar)
             ติดจอเฉพาะเดสก์ท็อป (banner การจองค้างถูกซ่อนบนหน้านี้อยู่แล้ว จึงไม่ต้องเผื่อความสูง)
             ขั้นสรุปบนมือถือซ่อนไปเลย — หน้าสรุปมีการ์ดราคา/โค้ดส่วนลดของตัวเองแล้ว -->
        <aside class="lg:col-span-5 xl:col-span-4 lg:sticky lg:top-24 transition-all duration-300 space-y-6 z-30"
          :class="isSummaryStep ? 'hidden lg:block' : ''"
          v-if="!isTrekking || step > 0">

          <!-- Summary Card -->
          <div class="bg-white rounded-[2rem] p-6 border border-gray-100 overflow-hidden relative">
            <h2 class="text-xl font-bold mb-6 flex items-center gap-2 text-gray-900">
              <span class="material-symbols-rounded text-accent">receipt_long</span>
              {{ $t('สรุปรายการจอง') }}
            </h2>

            <!-- Selected seats (when on step 0/1 seatmap) -->
            <div v-if="hasSeatMap && seatsStore.hasSelectedSeats" class="mb-5 animate-in fade-in zoom-in-95 duration-300">
              <div class="flex justify-between items-center p-5 rounded-2xl bg-accent-tint border border-accent/15">
                <div>
                  <p class="text-[11px] font-bold text-accent uppercase tracking-wider mb-1 bg-accent/10 px-2 py-0.5 rounded-full inline-block">{{ $t('ที่นั่งที่เลือก') }}</p>
                  <p class="text-2xl font-black text-accent-mid mt-1">{{ seatsStore.selectedSeatIds.join(', ') }}</p>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-accent flex items-center justify-center text-white">
                  <span class="material-symbols-rounded text-[28px]">airline_seat_recline_extra</span>
                </div>
              </div>
            </div>

            <!-- Selected region info -->
            <div v-if="selectedPickup" class="mb-6 p-4 rounded-3xl bg-gray-50 border border-gray-100">
              <p class="text-[11px] font-bold text-gray-500 uppercase tracking-[0.1em] mb-3">{{ $t('จุดขึ้นรถ') }}</p>
              <div class="flex items-start gap-3">
                <span class="material-symbols-rounded text-accent text-xl">location_on</span>
                <div>
                  <p class="text-sm font-bold text-gray-900 leading-tight">{{ selectedPickup.pickup_location }}</p>
                  <p class="text-[11px] text-accent font-bold mt-1 bg-accent/10 px-2 py-0.5 rounded-full w-fit">{{ $t('ภูมิภาค: {region_label}', { region_label: selectedPickup.region_label }) }}</p>
                  <TransitStops v-if="selectedPickup.transit?.length" :stops="selectedPickup.transit" dense class="mt-2" />
                  
                  <a v-if="selectedPickup.map_url" :href="selectedPickup.map_url" target="_blank"
                    class="mt-3 inline-flex items-center gap-1.5 text-[11px] font-bold text-accent hover:text-accent-mid bg-white border border-gray-200 px-3 py-1.5 rounded-lg transition-all active:scale-95">
                    <span class="material-symbols-rounded text-[16px]">map</span>
                    {{ $t('เปิด Google Maps') }}
                  </a>
                </div>
              </div>
            </div>

            <!-- ผู้เดินทางแต่ละคนกรอกถึงไหนแล้ว — กดเพื่อไปที่การ์ดนั้น -->
            <div v-if="isPassengerStep && !isGift && passengers.length > 1" class="mb-5 hidden lg:block">
              <p class="text-[11px] font-bold text-gray-500 mb-2">{{ $t('ความคืบหน้าการกรอก') }}</p>
              <ul class="space-y-1">
                <li v-for="(p, i) in passengers" :key="i">
                  <button type="button" @click="scrollToPassenger(i)"
                    class="w-full flex items-center gap-2.5 rounded-xl px-2.5 py-2 text-left hover:bg-gray-50 transition-colors">
                    <span class="w-6 h-6 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0"
                      :class="passengerErrorCount(i) === 0 ? 'bg-accent text-white' : 'bg-gray-100 text-gray-500'">
                      <span v-if="passengerErrorCount(i) === 0" class="material-symbols-rounded text-[15px]" style="font-variation-settings:'wght' 600">check</span>
                      <span v-else>{{ i + 1 }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                      <span class="block text-[13px] font-bold text-gray-800 truncate">{{ travellerDisplayName(p) || $t('ผู้เดินทางคนที่ {v}', { v: i + 1 }) }}</span>
                    </span>
                    <span class="text-[11px] font-semibold shrink-0" :class="travellerStatusClass(i)">
                      {{ passengerErrorCount(i) === 0 ? $t('ครบ') : $t('ขาด {count}', { count: passengerErrorCount(i) }) }}
                    </span>
                  </button>
                </li>
              </ul>
            </div>

            <!-- Price Breakdown -->
            <div class="space-y-4 mb-6 sm:mb-8 bg-gray-50 rounded-3xl p-5 border border-gray-100">
              <div class="flex justify-between items-center text-sm">
                <span class="text-gray-500 font-medium">{{ $t('ราคาต่อคน') }}</span>
                <span class="text-gray-900 font-bold">{{ $t('฿{Number}', { Number: Number(effectivePrice).toLocaleString() }) }}</span>
              </div>
              <div class="flex justify-between items-center text-sm">
                <span class="text-gray-500 font-medium">{{ $t('จำนวนผู้ร่วมเดินทาง') }}</span>
                <span class="text-gray-900 font-bold">{{ $t('{seatCount} คน', { seatCount }) }}</span>
              </div>
              <!-- ส่วนต่างของประเภทรถรวมอยู่ในยอดสุทธิแล้ว ต้องโชว์ไม่งั้นตัวเลขบวกกันไม่ลงตัว -->
              <div v-if="selectedVehicleOption && vehicleAdjustment !== 0" class="flex justify-between items-center text-sm text-accent">
                <span class="font-bold flex items-center gap-2 min-w-0">
                  <span class="material-symbols-rounded text-[16px] shrink-0">directions_bus</span>
                  <span class="truncate">{{ selectedVehicleOption.label }}</span>
                  <span class="shrink-0 text-accent font-bold">×{{ seatCount }}</span>
                </span>
                <span class="font-bold shrink-0">{{ $t('{v}฿{v2}', { v: vehicleAdjustment > 0 ? '+' : '-', v2: (Math.abs(vehicleAdjustment) * seatCount).toLocaleString() }) }}</span>
              </div>
              <div v-for="line in selectedOptionLines" :key="`option-${line.key}`" class="flex justify-between items-start gap-3 text-sm">
                <span class="text-gray-500 font-medium min-w-0">{{ line.group }}: {{ line.name }} ×{{ line.count }}</span>
                <span class="text-gray-900 font-bold shrink-0">{{ optionLineLabel(line) }}</span>
              </div>
              <div v-for="addon in selectedAddonItems" :key="addon.index" class="flex justify-between items-center text-sm text-amber-700">
                <span class="font-bold flex items-center gap-2 min-w-0">
                  <img v-if="addon.image_url" :src="addon.image_url" :alt="addon.name" class="w-7 h-7 rounded-md object-cover shrink-0 border border-amber-100" />
                  <span v-else class="material-symbols-rounded text-[16px] shrink-0">add_circle</span>
                  <span class="truncate">{{ addon.name }}</span>
                  <span class="shrink-0 text-amber-500 font-bold">×{{ addon.quantity }}</span>
                </span>
                <span class="font-bold shrink-0">{{ $t('+฿{addonLineTotal}', { addonLineTotal: addonLineTotal(addon).toLocaleString() }) }}</span>
              </div>
              <div v-for="item in selectedRentalItems" :key="`rental-${item.index}`" class="flex justify-between items-center text-sm text-sky-700">
                <span class="font-bold flex items-center gap-2 min-w-0">
                  <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="w-7 h-7 rounded-md object-cover shrink-0 border border-sky-100" />
                  <span v-else class="material-symbols-rounded text-[16px] shrink-0">backpack</span>
                  <span class="truncate">{{ item.name }}</span>
                  <span class="shrink-0 text-sky-500 font-bold">×{{ item.quantity }}</span>
                </span>
                <span class="font-bold shrink-0">{{ $t('+฿{rentalLineTotal}', { rentalLineTotal: rentalLineTotal(item).toLocaleString() }) }}</span>
              </div>

              <div v-if="borderPassTotal > 0" class="flex justify-between items-center text-sm text-amber-700">
                <span class="font-bold flex items-center gap-2 min-w-0">
                  <span class="material-symbols-rounded text-[16px] shrink-0">badge</span>
                  <span class="truncate">{{ $t('ค่าทำ Border Pass') }}</span>
                  <span class="shrink-0 text-amber-500 font-bold">×{{ borderPassCount }}</span>
                </span>
                <span class="font-bold shrink-0">{{ $t('+฿{toLocaleString}', { toLocaleString: borderPassTotal.toLocaleString() }) }}</span>
              </div>
              <div v-if="hotelPickupFee > 0" class="flex justify-between items-center text-sm text-amber-700">
                <span class="font-bold flex items-center gap-2 min-w-0">
                  <span class="material-symbols-rounded text-[16px] shrink-0">hotel</span>
                  <span class="truncate">{{ $t('ค่ารับนอกเขต') }}</span>
                </span>
                <span class="font-bold shrink-0">{{ $t('+฿{toLocaleString}', { toLocaleString: hotelPickupFee.toLocaleString() }) }}</span>
              </div>

              <div v-if="promotionData" class="flex justify-between items-center text-sm text-accent">
                <span class="font-bold flex items-center gap-1">
                  <span class="material-symbols-rounded text-[16px]">local_offer</span>
                  {{ $t('ส่วนลด') }}
                </span>
                <span class="font-bold">{{ $t('-฿{toLocaleString}', { toLocaleString: discountAmount.toLocaleString() }) }}</span>
              </div>
              
              <div class="pt-5 border-t border-dashed border-gray-300">
                <div class="flex justify-between items-end mb-1">
                  <span class="text-sm font-bold text-gray-500 mb-1">{{ $t('ยอดรวมสุทธิ') }}</span>
                  <div class="text-right">
                    <span class="text-3xl font-extrabold text-accent font-heavent tracking-tighter">
                      <span class="text-xl text-accent mr-0.5">{{ $t('฿') }}</span>{{ totalAmount.toLocaleString() }}
                    </span>
                  </div>
                </div>
                <p class="text-[11px] text-gray-500 text-right font-medium">{{ $t('รวมประกันอุบัติเหตุระหว่างเดินทางแล้ว') }}</p>
              </div>
            </div>

            <!-- Promo Code -->
            <div v-if="step !== (isTrekking ? 3 : 2)" class="mb-6 sm:mb-8 rounded-3xl border border-accent/15 bg-accent-tint/60 p-5">
              <h3 class="mb-4 flex items-center gap-2 text-sm font-black text-accent-mid">
                <span class="material-symbols-rounded text-[18px]">local_offer</span>
                {{ $t('โค้ดส่วนลด / โปรโมชั่น') }}
              </h3>

              <div v-if="!promotionData" class="space-y-2">
                <div class="flex gap-2">
                  <input v-model="promotionInput" type="text" :placeholder="$t('กรอกโค้ดส่วนลด')"
                    class="min-w-0 flex-1 rounded-xl border-2 border-white bg-white px-4 py-3 text-sm font-bold uppercase text-gray-900 outline-none transition-all placeholder:font-medium placeholder:text-gray-400 focus:border-accent focus:ring-4 focus:ring-accent/10"
                    @keyup.enter="applyPromotion" />
                  <button @click="applyPromotion" :disabled="promotionLoading || !promotionInput.trim()"
                    class="flex shrink-0 items-center justify-center gap-2 rounded-xl bg-accent px-4 py-3 text-sm font-black text-white transition-all hover:bg-accent-mid disabled:cursor-not-allowed disabled:opacity-50">
                    <span v-if="promotionLoading" class="h-4 w-4 animate-spin rounded-full border-2 border-white/30 border-t-white"></span>
                    <span>{{ $t('ใช้') }}</span>
                  </button>
                </div>
                <p v-if="promotionError" class="text-xs font-bold text-red-500">{{ promotionError }}</p>
              </div>

              <div v-else class="flex items-center justify-between gap-3 rounded-2xl border border-accent/25 bg-white p-4">
                <div class="min-w-0">
                  <div class="mb-1 flex items-center gap-2">
                    <span class="material-symbols-rounded text-[18px] text-accent">check_circle</span>
                    <span class="truncate text-sm font-black text-accent-mid">{{ $t('ใช้โค้ด {promotionCode} แล้ว', { promotionCode }) }}</span>
                  </div>
                  <p class="text-xs font-bold text-accent">{{ $t('ส่วนลด ฿{toLocaleString}', { toLocaleString: discountAmount.toLocaleString() }) }}</p>
                </div>
                <button @click="removePromotion" class="shrink-0 rounded-full p-2 text-gray-500 transition-colors hover:bg-red-50 hover:text-red-500">
                  <span class="material-symbols-rounded text-xl">close</span>
                </button>
              </div>
            </div>

            <!-- CTA Button Section — มือถือใช้แถบล่างแทน ไม่ต้องมีปุ่มซ้ำท้ายหน้า -->
            <div class="hidden lg:block space-y-4">
              <!-- Seat selection confirmed, go to passenger info -->
              <button v-if="step === (isTrekking ? 1 : 0) && hasSeatMap"
                @click="lockAndNext"
                :disabled="!seatsStore.hasSelectedSeats || lockingSeats"
                class="w-full bg-accent text-white py-4 rounded-2xl font-black text-lg hover:bg-accent-mid active:scale-[0.98] transition-all duration-300 disabled:opacity-50 disabled:grayscale disabled:cursor-not-allowed flex items-center justify-center gap-3 group">
                <span v-if="lockingSeats" class="w-5 h-5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                <span v-else class="material-symbols-rounded transition-transform group-hover:scale-110">lock_outline</span>
                <span>{{ lockingSeats ? $t('กำลังตรวจสอบที่นั่ง...') : $t('ไปกรอกข้อมูลผู้จอง') }}</span>
              </button>

              <!-- Passenger info confirmed, go to summary step -->
              <button v-else-if="(step === (isTrekking ? 1 : 0) && !hasSeatMap) || step === (isTrekking ? 2 : 1)"
                @click="goToSummary"
                class="w-full bg-accent text-white py-4 rounded-2xl font-black text-lg hover:bg-accent-mid active:scale-[0.98] transition-all duration-300 flex items-center justify-center gap-3"
                :class="{ 'opacity-60': attempted && !isStepValid }">
                <span class="material-symbols-rounded">fact_check</span>
                <span>{{ $t('ดูสรุปการจอง') }}</span>
                <span class="material-symbols-rounded">arrow_forward</span>
              </button>

              <!-- Final confirmation button -->
              <button v-else-if="step === (isTrekking ? 3 : 2)"
                @click="createBooking"
                :disabled="bookingLoading"
                class="w-full bg-accent text-white py-4 rounded-2xl font-black text-lg hover:bg-accent-mid active:scale-[0.98] transition-all duration-300 disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-3">
                <span v-if="bookingLoading" class="w-5 h-5 border-2 border-white/30 border-t-white rounded-full animate-spin"></span>
                <span v-else class="material-symbols-rounded">payment</span>
                <span>{{ bookingLoading ? $t('กำลังสร้างการจอง...') : $t('ยืนยันและชำระเงิน') }}</span>
              </button>
            </div>

            <!-- Validation Feedback -->
            <div v-if="step === (isTrekking ? 1 : 0) && hasSeatMap && !seatsStore.hasSelectedSeats" class="mt-4 p-3 rounded-xl bg-amber-50 border border-amber-100 text-[11px] text-amber-700 font-bold flex items-center gap-2">
              <span class="material-symbols-rounded text-base">info</span>
              {{ $t('กรุณาเลือกที่นั่งในแผนผังเพื่อดำเนินการต่อ') }}
            </div>

            <div class="mt-6 flex items-start justify-center gap-2 text-gray-500">
              <span class="material-symbols-rounded text-[16px] mt-px">info</span>
              <span class="text-[11px] font-medium leading-relaxed">
                {{ $t('ยังไม่มีการตัดเงินในขั้นตอนนี้ · ขั้นถัดไปคือโอนผ่าน PromptPay แล้วแนบสลิป') }}
              </span>
            </div>
          </div>
        </aside>
      </div>
    </div>

    <!-- เน็ต/เซิร์ฟเวอร์มีปัญหา — ไม่ใช่รอบไม่มีจริง (เดิมขึ้น "ไม่พบข้อมูลรอบ" ทั้งสองกรณี) -->
    <LoadErrorState v-else-if="loadError === 'network'" back-to="/trips" :back-label="$t('กลับไปหน้ากิจกรรม')" />

    <!-- Not found -->
    <div v-else class="flex flex-col items-center justify-center min-h-[50vh] text-gray-500">
      <span class="material-symbols-rounded text-[80px] mb-4 text-gray-300" style="font-variation-settings:'FILL' 0,'wght' 300">sentiment_dissatisfied</span>
      <p class="text-lg font-bold text-gray-700 mb-1">{{ $t('ไม่พบข้อมูลรอบเดินทาง') }}</p>
      <p class="text-sm">{{ $t('อาจถูกยกเลิก หรือ ไม่มีในระบบ') }}</p>
      <router-link to="/trips" class="mt-6 bg-white border-2 border-gray-200 text-gray-700 px-6 py-3 rounded-2xl font-bold text-sm hover:bg-gray-50 transition-colors">
        {{ $t('กลับไปหน้ากิจกรรม') }}
      </router-link>
    </div>
    
    <!-- สมุดผู้ร่วมเดินทาง — เลือกคนที่เคยจองไว้แล้วมากรอกให้อัตโนมัติ -->
    <Teleport to="body">
      <div v-if="showTravellerPicker" v-dialog="() => (showTravellerPicker = false)" class="fixed inset-0 z-[100] flex items-end sm:items-center justify-center sm:p-6"
        role="dialog" aria-modal="true" aria-labelledby="traveller-picker-title">
        <div class="absolute inset-0 bg-black/45" @click="showTravellerPicker = false"></div>

        <div class="bg-white rounded-t-[1.5rem] sm:rounded-[1.5rem] w-full max-w-md max-h-[85vh] relative z-10 flex flex-col overflow-hidden border border-gray-100">
          <header class="shrink-0 px-5 pt-4 pb-4 sm:px-6 sm:pt-6 border-b border-gray-100">
            <div class="sm:hidden w-10 h-1 rounded-full bg-gray-200 mx-auto mb-4"></div>
            <div class="flex items-start gap-3">
              <div class="flex-1 min-w-0">
                <h3 id="traveller-picker-title" class="text-lg font-extrabold text-gray-900 leading-tight">{{ $t('สมุดผู้ร่วมเดินทาง') }}</h3>
                <p class="mt-1 text-sm text-gray-500 font-medium">{{ $t('เลือกคนที่เคยเดินทางด้วยกัน เพื่อกรอกเป็นผู้เดินทางคนที่ {v}', { v: travellerPickerIndex + 1 }) }}</p>
              </div>
              <button @click="showTravellerPicker = false" class="w-9 h-9 -mt-1 -mr-1 rounded-full hover:bg-gray-100 flex items-center justify-center transition-colors active:scale-95 shrink-0" :aria-label="$t('ปิด')">
                <span class="material-symbols-rounded text-gray-500 text-[21px]">close</span>
              </button>
            </div>
          </header>

          <div class="px-5 py-4 sm:px-6 overflow-y-auto">
            <div v-if="savedTravellersLoading" class="py-7 sm:py-10 flex justify-center">
              <div class="w-8 h-8 rounded-full border-4 border-gray-100 border-t-accent animate-spin"></div>
            </div>

            <div v-else-if="!savedTravellers.length" class="py-7 sm:py-10 text-center">
              <span class="material-symbols-rounded text-gray-300 text-5xl">contacts</span>
              <p class="mt-3 font-bold text-gray-700">{{ $t('ยังไม่มีใครในสมุด') }}</p>
              <p class="mt-1 text-sm text-gray-500 font-medium leading-relaxed">
                {{ $t('หลังจองเสร็จ ระบบจะถามว่าจะเก็บผู้ร่วมเดินทางไว้ใช้รอบหน้าไหม') }}<br />{{ $t('เก็บไว้แล้วครั้งต่อไปเลือกได้เลย ไม่ต้องกรอกใหม่') }}
              </p>
            </div>

            <ul v-else class="divide-y divide-gray-100">
              <li v-for="t in savedTravellers" :key="t.id">
                <button type="button" @click="applySavedTraveller(t)"
                  class="w-full text-left py-3.5 px-2 -mx-2 rounded-xl hover:bg-gray-50 transition-colors flex items-center gap-3">
                  <div class="w-10 h-10 rounded-full bg-gray-100 text-gray-600 flex items-center justify-center font-bold shrink-0">
                    {{ (t.nickname || t.name || '?').charAt(0) }}
                  </div>
                  <div class="min-w-0 flex-1">
                    <p class="font-bold text-gray-900 text-sm truncate">
                      {{ t.name }}<span v-if="t.nickname" class="text-gray-500 font-medium"> ({{ t.nickname }})</span>
                    </p>
                    <p class="text-xs text-gray-500 font-medium truncate">
                      {{ t.phone || $t('ไม่มีเบอร์โทร') }}<span v-if="t.times_used"> {{ $t('· เคยใช้ {times_used} ครั้ง', { times_used: t.times_used }) }}</span>
                    </p>
                  </div>
                  <span class="material-symbols-rounded text-gray-300 text-[20px] shrink-0">chevron_right</span>
                </button>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Insurance Detail Modal -->
    <Teleport to="body">
      <div v-if="showInsuranceModal" v-dialog="() => (showInsuranceModal = false)" class="fixed inset-0 z-[100] flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="showInsuranceModal = false"></div>
        <div class="bg-white rounded-[32px] w-full max-w-lg relative z-10 overflow-hidden animate-in fade-in zoom-in-95 duration-200">
          <div class="bg-accent p-6 sm:p-8 text-white relative">
            <div class="absolute top-0 right-0 p-6">
              <button @click="showInsuranceModal = false" class="w-10 h-10 rounded-full bg-white/20 hover:bg-white/30 flex items-center justify-center transition-colors">
                <span class="material-symbols-rounded">close</span>
              </button>
            </div>
            <div class="w-16 h-16 rounded-2xl bg-white/20 flex items-center justify-center mb-4">
              <span class="material-symbols-rounded text-4xl" style="font-variation-settings:'FILL' 1">security</span>
            </div>
            <h3 class="text-2xl font-bold">{{ $t('รายละเอียดความคุ้มครองประกันภัย') }}</h3>
            <p class="text-white/80 text-sm mt-1">{{ $t('เพื่อความปลอดภัยและความอุ่นใจในการเดินทางไปกับเรา') }}</p>
          </div>
          <div class="p-6 sm:p-8">
            <div class="space-y-6 max-h-[50vh] overflow-y-auto pr-2 scrollbar-thin scrollbar-thumb-emerald-200">
              <div class="flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-accent-tint flex items-center justify-center shrink-0 border border-accent/15">
                  <span class="material-symbols-rounded text-accent">health_and_safety</span>
                </div>
                <div class="flex-1">
                  <h4 class="font-bold text-gray-900 text-sm mb-1">{{ $t('การเสียชีวิตและทุพพลภาพ') }}</h4>
                  <p class="text-sm text-gray-600 leading-relaxed">{{ $t('การเสียชีวิต การสูญเสียอวัยวะ สายตา หรือทุพพลภาพถาวรสิ้นเชิงเนื่องจากอุบัติเหตุ') }} <span class="font-bold text-accent">{{ $t('1,000,000 บาท') }}</span></p>
                </div>
              </div>
              <div class="flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-accent-tint flex items-center justify-center shrink-0 border border-accent/15">
                  <span class="material-symbols-rounded text-accent">medical_services</span>
                </div>
                <div class="flex-1">
                  <h4 class="font-bold text-gray-900 text-sm mb-1">{{ $t('ค่ารักษาพยาบาลจากอุบัติเหตุ') }}</h4>
                  <p class="text-sm text-gray-600 leading-relaxed">{{ $t('การรักษาพยาบาลเนื่องจากการบาดเจ็บจากอุบัติเหตุ') }} <span class="font-bold text-accent">{{ $t('500,000 บาท') }}</span></p>
                </div>
              </div>
              <div class="flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-accent-tint flex items-center justify-center shrink-0 border border-accent/15">
                  <span class="material-symbols-rounded text-accent">gavel</span>
                </div>
                <div class="flex-1">
                  <h4 class="font-bold text-gray-900 text-sm mb-1">{{ $t('ความรับผิดชอบต่อบุคคลภายนอก') }}</h4>
                  <p class="text-sm text-gray-600 leading-relaxed">{{ $t('ความรับผิดชอบตามกฎหมายต่อบุคคลภายนอก') }} <span class="font-bold text-accent">{{ $t('200,000 บาท') }}</span></p>
                </div>
              </div>
              <div class="flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-accent-tint flex items-center justify-center shrink-0 border border-accent/15">
                  <span class="material-symbols-rounded text-accent">restaurant</span>
                </div>
                <div class="flex-1">
                  <h4 class="font-bold text-gray-900 text-sm mb-1">{{ $t('ค่ารักษาอาหารเป็นพิษ') }}</h4>
                  <p class="text-sm text-gray-600 leading-relaxed">{{ $t('ค่ารักษาพยาบาลอันเกิดจากโรคอาหารเป็นพิษ') }} <span class="font-bold text-accent">{{ $t('5,000 บาท') }}</span></p>
                </div>
              </div>
              <div class="flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-accent-tint flex items-center justify-center shrink-0 border border-accent/15">
                  <span class="material-symbols-rounded text-accent">emergency_share</span>
                </div>
                <div class="flex-1">
                  <h4 class="font-bold text-gray-900 text-sm mb-1">{{ $t('การเคลื่อนย้ายฉุกเฉิน') }}</h4>
                  <p class="text-sm text-gray-600 leading-relaxed">{{ $t('การเคลื่อนย้ายเพื่อการรักษาพยาบาลฉุกเฉินหรือการเคลื่อนย้ายกลับประเทศเนื่องจากการบาดเจ็บจากอุบัติเหตุ') }} <span class="font-bold text-accent">{{ $t('100,000 บาท') }}</span></p>
                </div>
              </div>
              <div class="flex gap-4">
                <div class="w-10 h-10 rounded-xl bg-accent-tint flex items-center justify-center shrink-0 border border-accent/15">
                  <span class="material-symbols-rounded text-accent">flight_takeoff</span>
                </div>
                <div class="flex-1">
                  <h4 class="font-bold text-gray-900 text-sm mb-1">{{ $t('การส่งศพหรืออัฐิกลับประเทศ') }}</h4>
                  <p class="text-sm text-gray-600 leading-relaxed">{{ $t('ค่าใช้จ่ายในการส่งศพหรืออัฐิกลับประเทศเนื่องจากการเสียชีวิตจากอุบัติเหตุ') }} <span class="font-bold text-accent">{{ $t('100,000 บาท') }}</span></p>
                </div>
              </div>
            </div>
            
            <button @click="showInsuranceModal = false" class="w-full bg-accent text-white font-bold py-4 rounded-2xl hover:bg-accent-mid active:scale-[0.98] transition-all mt-6 sm:mt-8">
              {{ $t('รับทราบ') }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- Sticky Mobile Bottom Bar -->
    <div v-if="schedule && !loading" class="lg:hidden fixed bottom-0 left-0 right-0 bg-white border-t border-gray-100 px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] z-50 animate-in slide-in-from-bottom duration-500">
      <div class="flex items-center justify-between gap-4 max-w-lg mx-auto">
        <!-- ในขั้นกรอกข้อมูล สิ่งที่คนอยากรู้คือเหลืออีกกี่ช่อง ไม่ใช่ยอดเงิน -->
        <button v-if="isPassengerStep && missingFieldCount > 0" type="button"
          @click="jumpToMissing" class="text-left shrink-0">
          <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">{{ $t('ยังกรอกไม่ครบ') }}</p>
          <p class="text-sm font-extrabold text-gray-900 flex items-center gap-1">
            {{ $t('เหลือ {missingFieldCount} ช่อง', { missingFieldCount }) }}
            <span class="material-symbols-rounded text-[16px] text-gray-400">arrow_downward</span>
          </p>
        </button>
        <!-- `window` ใช้ใน template ไม่ได้ (Vue ไม่เปิดให้) — เดิมกดตรงนี้แล้ว error -->
        <div v-else @click="scrollToTop" class="shrink-0 cursor-pointer">
          <p class="text-[10px] font-bold text-gray-500 uppercase tracking-wider">{{ $t('ยอดรวมสุทธิ') }}</p>
          <p class="text-xl font-extrabold text-accent font-heavent tracking-tight">
            <span class="text-sm mr-0.5">{{ $t('฿') }}</span>{{ totalAmount.toLocaleString() }}
          </p>
        </div>

        <button v-if="step === (isTrekking ? 1 : 0) && hasSeatMap"
          @click="lockAndNext"
          :disabled="!seatsStore.hasSelectedSeats || lockingSeats"
          class="flex-1 bg-accent text-white py-3.5 rounded-2xl font-bold text-sm hover:bg-accent-mid active:scale-95 transition-all disabled:opacity-50 disabled:grayscale flex items-center justify-center gap-2">
          <span>{{ lockingSeats ? $t('ล็อคที่นั่ง...') : $t('ไปกรอกข้อมูล') }}</span>
          <span class="material-symbols-rounded text-lg">arrow_forward</span>
        </button>

        <button v-else-if="(step === (isTrekking ? 1 : 0) && !hasSeatMap) || step === (isTrekking ? 2 : 1)"
          @click="goToSummary"
          class="flex-1 bg-accent text-white py-3.5 rounded-2xl font-bold text-sm hover:bg-accent-mid active:scale-95 transition-all flex items-center justify-center gap-2"
          :class="{ 'opacity-60': attempted && !isStepValid }">
          <span>{{ $t('ดูสรุปการจอง') }}</span>
          <span class="material-symbols-rounded text-lg">arrow_forward</span>
        </button>

        <button v-else-if="step === (isTrekking ? 3 : 2)"
          @click="createBooking"
          :disabled="bookingLoading"
          class="flex-1 bg-accent text-white py-3.5 rounded-2xl font-bold text-sm hover:bg-accent-mid active:scale-95 transition-all disabled:opacity-50 flex items-center justify-center gap-2">
          <span>{{ bookingLoading ? $t('กำลังสร้าง...') : $t('ชำระเงิน') }}</span>
          <span class="material-symbols-rounded text-lg">payment</span>
        </button>

        <button v-else-if="isTrekking && step === 0"
          @click="confirmRegion"
          :disabled="(offersVehicleChoice && !selectedVehicleOptionId) || (!selectedPickup && !customPickup && pickupPoints.length > 0) || hotelPinMissing"
          class="flex-1 bg-accent text-white py-3.5 rounded-2xl font-bold text-sm hover:bg-accent-mid active:scale-95 transition-all disabled:opacity-50 disabled:grayscale flex items-center justify-center gap-2">
          <span>{{ regionNextLabel }}</span>
          <span class="material-symbols-rounded text-lg">arrow_forward</span>
        </button>
      </div>
    </div>

    <CustomPickupModal
      v-if="showCustomPickupModal"
      :center-lat="pickupMapCenter.lat"
      :center-lng="pickupMapCenter.lng"
      :initial="customPickup"
      :trip="schedule?.trip"
      :title="hotelTrip ? $t('ปักหมุดโรงแรม / ที่พักของคุณ') : undefined"
      @confirm="onCustomPickupConfirm"
      @close="showCustomPickupModal = false"
    />
</div>
</template>

<script setup>
import { $t, isForeign, localePath, LOCALE } from '@/i18n';
import TransitStops from '@/components/pickup/TransitStops.vue';
import FlightPlanDetails from '@/components/travel/FlightPlanDetails.vue';
import { hasFlightPlan } from '@/lib/flightPlan';
import { ref, computed, nextTick, onMounted, onBeforeUnmount, watch } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import api from '../lib/axios';
import { useSeatsStore } from '../stores/seats';
import { useBookingStore } from '../stores/booking';
import DocumentGuideButton from '../components/DocumentGuideButton.vue';
import DocumentFilePicker from '../components/DocumentFilePicker.vue';
import SeatMap from '../components/SeatMap.vue';
import SeatAdvisor from '../components/SeatAdvisor.vue';
import CountdownTimer from '../components/CountdownTimer.vue';
import CustomPickupModal from '../components/CustomPickupModal.vue';
import { hasPickupStep, isHotelPickup, pickupZoneCheck } from '../lib/pickupZone';
import { guideLanguageLabel } from '../lib/tripDuration';
import PickupVehicleGuide from '../components/PickupVehicleGuide.vue';
import VehicleOptionPicker from '../components/VehicleOptionPicker.vue';
import TripOptionPicker from '../components/TripOptionPicker.vue';
import { chosenIn, keepAvailable, leftFor, optionLines, optionsTotal } from '../lib/tripOptions';
import PartnerCodeField from '../components/PartnerCodeField.vue';
import EmergencyRelationPicker from '../components/EmergencyRelationPicker.vue';
import Swal from 'sweetalert2';
import { useSwal } from '../lib/swal';
import { useToast } from '../lib/toast';
import { bookableSeats, hasScheduleDeparted, joinTripAvailableSeats, joinTripFull, joinTripSeatLabel } from '../lib/scheduleHelpers';
import { toBangkokDate } from '../lib/bangkokDate';
import { beginCheckout } from '../lib/analytics';
import { storedPartnerRef } from '../lib/partnerRef';
import { bookingTerms, termsVersion, POLICY } from '../lib/policy';
import { nationalityOptions } from '../lib/nationalities';
import { loadErrorKind, apiErrorMessage } from '../lib/apiError';
import { AlreadyBookedError } from '../lib/bookingRequest';
import LoadErrorState from '../components/LoadErrorState.vue';
import { escapeHtml } from '../lib/html';
import { bookingDraftKeys, createBookingDraftStore } from '../lib/bookingDraft';
import { thaiShort as formatDate } from '../lib/thaiDate';
import { rentalHasDetails } from '../lib/rentalSpecs';
import RentalSpecChips from '../components/rentals/RentalSpecChips.vue';
import RentalItemDetailModal from '../components/rentals/RentalItemDetailModal.vue';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const seatsStore = useSeatsStore();
const bookingStore = useBookingStore();
const swal = useSwal();
const toast = useToast();

const schedule = ref(null);
const loading = ref(true);
/** 'not_found' | 'forbidden' | 'network' — ตั้งเมื่อโหลดรอบไม่ได้เท่านั้น */
const loadError = ref(null);
const step = ref(0);
const lockingSeats = ref(false);
const seatError = ref('');
const bookingLoading = ref(false);
const vehicleImageIndex = ref(0);
const vehicleTouchStartX = ref(0);
const bookingError = ref('');
const isJoinTrip = ref(false);

const vehicleTouchStart = (e) => {
  vehicleTouchStartX.value = e.touches[0].clientX;
};
const vehicleTouchEnd = (e) => {
  const diff = vehicleTouchStartX.value - e.changedTouches[0].clientX;
  const images = schedule.value?.vehicle?.images;
  if (!images || images.length <= 1) return;
  if (Math.abs(diff) < 40) return;
  if (diff > 0) {
    vehicleImageIndex.value = (vehicleImageIndex.value + 1) % images.length;
  } else {
    vehicleImageIndex.value = (vehicleImageIndex.value - 1 + images.length) % images.length;
  }
};
const passengerCount = ref(1);
// ทัวร์ส่วนตัว — รอบเหมาที่ระบบเปิดให้ลูกค้าคนนี้ จำนวนคนต้องเท่าที่กันคิวไว้
const isPrivateTour = computed(() => !!schedule.value?.is_private);
const bookingFor = ref('self');
const isGroup = ref(false);
const groupName = ref('');
const groupNotes = ref('');
// ซื้อเป็นของขวัญ — ผู้ให้กรอกแค่ชื่อผู้รับ ข้อมูลจริงเติมจากโปรไฟล์ผู้รับตอนกดรับ
// (GiftService::claim) เหมือน GiftModeSection ในแอป
const isGift = ref(false);
const giftRecipient = ref('');
const giftFrom = ref('');
const giftMessage = ref('');
const showInsuranceModal = ref(false);
// index -> จำนวนที่เลือก (>0 = เลือกอยู่) เพื่อให้กด +/- ได้ทีละชิ้น
const addonQuantities = ref({});
const zoomImage = ref(null);
// อุปกรณ์เช่าที่เปิดดูรายละเอียดอยู่ (null = ปิด)
const rentalDetail = ref(null);

// อุปกรณ์เช่า: index ใน trip.rental_items -> จำนวนชิ้น (เพดานเท่ากับที่ backend รับ)
const RENTAL_MAX_QTY = 20;
const rentalQuantities = ref({});

const rentalQty = (index) => rentalQuantities.value[index] || 0;

const setRentalQty = (item, qty) => {
  const clamped = Math.max(0, Math.min(qty, RENTAL_MAX_QTY));
  const next = { ...rentalQuantities.value };
  if (clamped > 0) next[item.index] = clamped;
  else delete next[item.index];
  rentalQuantities.value = next;
};

const incRental = (item) => setRentalQty(item, rentalQty(item.index) + 1);
const decRental = (item) => setRentalQty(item, rentalQty(item.index) - 1);

// แบบ "ต่อคน" เลือกได้ไม่เกินจำนวนผู้เดินทาง ส่วนแบบต่อชิ้นได้ถึง 20 เหมือนของเช่า
const addonMaxQty = (item) => item.price_type === 'per_person'
  ? Math.max(1, seatCount.value)
  : 20;

const addonQty = (index) => addonQuantities.value[index] || 0;

const setAddonQty = (item, qty) => {
  const clamped = Math.max(0, Math.min(qty, addonMaxQty(item)));
  const next = { ...addonQuantities.value };
  if (clamped > 0) next[item.index] = clamped;
  else delete next[item.index];
  addonQuantities.value = next;
};

const incAddon = (item) => setAddonQty(item, addonQty(item.index) + 1);
const decAddon = (item) => setAddonQty(item, addonQty(item.index) - 1);

const promotionCode = ref('');
const promotionInput = ref('');
const promotionData = ref(null);
const promotionLoading = ref(false);
const promotionError = ref('');

const seatHighlights = ref({});
const hasSeatMap = computed(() => {
  if (isJoinTrip.value) return false;
  if (!vehicleAllowsSeatMap.value) return false;
  return seatsStore.seatMap?.has_seat_map ?? false;
});
// เหตุผลที่รอบนี้ไม่มีผังที่นั่ง (เช่น บินไป สายการบินจัดที่นั่งเอง) — ว่างไว้
// สำหรับรอบที่ไม่มีผังด้วยเหตุอื่น เช่น จอยทริป
const seatSelectionDisabledReason = computed(() =>
  isJoinTrip.value ? '' : (seatsStore.seatMap?.seat_selection_disabled_reason || ''));
const isDiving = computed(() => ['diving', 'snorkeling'].includes(schedule.value?.trip?.type));
const isInternational = computed(() => schedule.value?.trip?.is_international === true);
// หน้าไทยตั้งสัญชาติไทยไว้ก่อน หน้าอังกฤษให้เลือกเอง — คนที่อ่านหน้าอังกฤษส่วนใหญ่ไม่ใช่คนไทย
// ตั้งไทยไว้ให้ก็เท่ากับบังคับให้กรอกเลขบัตรประชาชนที่เขาไม่มี
const DEFAULT_NATIONALITY = isForeign ? '' : 'TH';
// เอกสารเดินทางที่ทริปนี้ถาม — passport | passport_or_border_pass | on_site
// (backend เก่าที่ยังไม่ส่งค่านี้ = พาสปอร์ตเหมือนเดิม)
const travelDocumentMode = computed(() => schedule.value?.trip?.travel_document_mode
  ?? (isInternational.value ? 'passport' : null));
const collectsPassport = computed(() => ['passport', 'passport_or_border_pass'].includes(travelDocumentMode.value));
const travelDocumentOptions = [
  { value: 'passport', label: $t('มีพาสปอร์ต'), hint: $t('อายุเหลือเกิน 6 เดือนนับจากวันเดินทาง') },
  { value: 'border_pass', label: $t('ไม่มี ให้ทีมงานทำ Border Pass'), hint: $t('ใช้เลขบัตรประชาชน ไม่ต้องกรอกเพิ่ม') },
];
// รอบที่บินไปไม่มีรถวิ่งรับเช่นกัน — การบินเป็นคุณสมบัติของ "รอบ" ไม่ใช่ของทริป
// (ทริปในประเทศก็บินได้) จึงต้องเช็คแยกจาก is_international
const isFlightSchedule = computed(() => schedule.value?.transport_type === 'flight');
// กติการถรอที่จุดรับ — เฉพาะทริปที่แอดมินใช้กติกานี้ (pickup_wait เป็น null = ไม่ใช้)
// และรอบที่มีรถมารับ (รอบเครื่องบิน/จอยทริปไปเจอกันเอง)
const showPickupWaitRule = computed(() => !!schedule.value?.trip?.pickup_wait && !isFlightSchedule.value && !isJoinTrip.value);
const pickupWaitRuleText = computed(() => $t('รถรอที่จุดรับได้ไม่เกิน {minutes} นาทีหลังเวลานัด เพื่อไม่ให้ผู้เดินทางท่านอื่นต้องรอ', { minutes: POLICY.pickupMaxWaitMinutes }));
// ขั้นตอนเลือกจุดรับมีเฉพาะรอบที่รถไปรับ — รอบที่บินไปนัดเจอที่สนามบิน (backend
// ยกเว้นให้ตรงกัน) ส่วนทริปต่างประเทศที่ขับรถตู้ไป (ลาว/กัมพูชา) ต้องเลือกจุดรับ
// เหมือนทริปในประเทศ — เช็คจากรอบ ไม่ใช่จากปลายทาง
// ทริปรับที่โรงแรมมีขั้นนี้เสมอไม่ว่าหมวดไหน (ปักหมุดที่พัก) และรอบรถตู้ทุกหมวดมีขั้นนี้
// เมื่อมีจุดรับให้เลือกตั้งแต่ 2 จุด — ดู hasPickupStep
// ชื่อตัวแปรมาจากตอนที่มีแต่ทริปเดินป่า ความหมายจริงคือ "รอบนี้มีขั้นเลือกจุดรับ"
const isVanSchedule = computed(() => schedule.value?.transport_type === 'van');
const isTrekking = computed(() => hasPickupStep(schedule.value?.trip, {
  joinTrip: isJoinTrip.value,
  flight: isFlightSchedule.value,
  van: isVanSchedule.value,
  pickupCount: pickupPoints.value.length,
}));

// วันหมดอายุพาสปอร์ตที่เร็วที่สุดที่ยังใช้เดินทางรอบนี้ได้ = วันเดินทาง + 6 เดือน
//
// คำนวณเป็นเที่ยงคืน UTC ล้วน ๆ ผลจึงไม่ขยับตาม timezone ของเบราว์เซอร์ และหด
// วันที่ให้พอดีปลายเดือนแบบเดียวกับ Carbon::addMonths ฝั่ง backend — ไม่งั้น
// 31 ส.ค. จะกลายเป็น 3 มี.ค. แล้วปฏิทินจะบล็อกวันที่ backend ยอมรับจริง
const minPassportExpiry = computed(() => {
  const departure = toBangkokDate(schedule.value?.departure_date);
  if (!departure) return '';

  const [year, month, day] = departure.split('-').map(Number);
  const target = new Date(Date.UTC(year, month - 1 + 6, 1));
  const lastDayOfTargetMonth = new Date(Date.UTC(target.getUTCFullYear(), target.getUTCMonth() + 1, 0)).getUTCDate();
  target.setUTCDate(Math.min(day, lastDayOfTargetMonth));

  return target.toISOString().slice(0, 10);
});
const maxPassengers = computed(() => {
  if (isJoinTrip.value) {
    // โควตาจอยทริปเป็นเพดานของตัวเอง — ไม่กำหนดไว้ = รับได้ยาว ๆ เหมือนเดิม
    const left = joinTripAvailableSeats(schedule.value);
    return left === null ? 50 : Math.max(1, Math.min(left, 50));
  }
  // จำกัดด้วยที่นั่งที่จองได้จริง — ที่ที่กันไว้ให้คิวรอยังไม่ใช่ของคนที่กำลังจอง
  return Math.min(bookableSeats(schedule.value) || 10, 10);
});

const preselectedRegion = route.query.region || null;

// ภาษาไกด์ที่ลูกค้าเลือก — มาจาก ?guide_language= ของหน้าตัวเลือกทัวร์ครึ่งวัน
// ไม่มี/ไม่ตรงกับทริป = ภาษาหน้าเว็บถ้าไกด์พูดได้ ไม่งั้นภาษาแรกของทริป
const guideLanguageOptions = computed(() => (Array.isArray(schedule.value?.trip?.guide_languages)
  ? schedule.value.trip.guide_languages : []));
const guideLanguage = ref(null);
watch(guideLanguageOptions, (list) => {
  if (list.includes(guideLanguage.value)) return;
  const asked = String(route.query.guide_language || '');
  guideLanguage.value = list.includes(asked) ? asked : (list.includes(LOCALE) ? LOCALE : (list[0] || null));
}, { immediate: true });
const pickupPoints = computed(() => {
  // Join-trip (Enjoy Trip) bookings don't pick a pickup point — travellers
  // arrange their own way to the meeting spot — so expose none. This cascades
  // to the picker UI, per-passenger selector, validation, and pricing.
  if (isJoinTrip.value) return [];
  // รอบที่บินไปไม่มีจุดขึ้นรถ แม้จะเคยตั้งไว้ตอนรอบยังเป็นรถตู้ก็ตาม
  if (isFlightSchedule.value) return [];
  const all = schedule.value?.pickup_points || [];
  if (!preselectedRegion) return all;
  const filtered = all.filter(pt => pt.region === preselectedRegion);
  return filtered.length ? filtered : all;
});
// ราคาต่อคนต่างกันตามจุดรับ → โชว์ราคาบนการ์ดให้เทียบก่อนเลือก (เท่ากันหมดไม่ต้องโชว์ซ้ำ)
const pickupPricesVary = computed(() => new Set(pickupPoints.value.map(pt => Number(pt.price))).size > 1);
// ประเภทรถของรอบ (บัส/ตู้ คนละราคา) — แบบเดียวไม่ใช่ตัวเลือก มันคือรถของรอบ
const vehicleOptions = computed(() => {
  if (isJoinTrip.value || isFlightSchedule.value) return [];
  return schedule.value?.vehicle_options || [];
});
const offersVehicleChoice = computed(() => vehicleOptions.value.length > 1);
const selectedVehicleOptionId = ref(null);
const selectedVehicleOption = computed(() =>
  vehicleOptions.value.find(option => option.id === selectedVehicleOptionId.value) || null);
// ส่วนต่างต่อคนของคันที่เลือก (0 เมื่อยังไม่ได้เลือกหรือรอบนี้มีคันเดียว)
const vehicleAdjustment = computed(() => Number(selectedVehicleOption.value?.price_adjustment || 0));
// คันรองไม่มีผังที่นั่งของตัวเอง — ทีมงานจัดที่นั่งหน้างาน (เซิร์ฟเวอร์ตัดสิน)
const vehicleAllowsSeatMap = computed(() => {
  const option = selectedVehicleOption.value;
  if (!option) return true;
  return option.uses_seat_map !== false;
});

// ที่นั่งเป็นของคันที่เลือก — สลับคันแล้วต้องคืนที่นั่งของคันเดิมก่อนดึงผังใหม่
watch(selectedVehicleOptionId, async (next, previous) => {
  if (next === previous) return;
  if (previous) await seatsStore.unlockSeats(route.params.scheduleId);
  seatsStore.clearSelection();
  if (schedule.value) {
    await seatsStore.fetchSeatMap(route.params.scheduleId, next);
  }
});

// รอบที่มีแบบเดียวไม่ต้องให้กด และค่าที่ค้างจากรอบก่อนต้องหลุดไปเอง
watch(vehicleOptions, (options) => {
  if (options.length === 1) {
    selectedVehicleOptionId.value = options[0].id;
    return;
  }
  if (!options.some(option => option.id === selectedVehicleOptionId.value)) {
    selectedVehicleOptionId.value = null;
  }
}, { immediate: true });

const selectedPickup = ref(null);
// จุดรับที่ลูกค้าปักหมุดเอง { label, lat, lng, note } — ใช้เมื่อไม่มีจุดที่กำหนดที่สะดวก
const customPickup = ref(null);
const showCustomPickupModal = ref(false);

// จุดเริ่มต้นแผนที่ = พิกัดจุดรับแรกของรอบ (ถ้ามี) เพื่อให้ลูกค้าเห็นบริเวณเส้นทาง
const pickupMapCenter = computed(() => {
  const withCoords = pickupPoints.value.find(pt => pt.latitude && pt.longitude);
  return withCoords
    ? { lat: Number(withCoords.latitude), lng: Number(withCoords.longitude) }
    : { lat: 13.7563, lng: 100.5018 };
});

function openCustomPickup() {
  showCustomPickupModal.value = true;
}

function onCustomPickupConfirm(payload) {
  customPickup.value = payload;
  selectedPickup.value = null; // จุด custom กับจุดที่กำหนดเลือกได้อย่างใดอย่างหนึ่ง
  // หมุดใช้ทั้งการจอง — จุดเดิมรายคนต้องหลุดไปด้วย ไม่งั้นกลับมาเลือกจุดใหม่แล้วยังค้างจุดเก่า
  passengers.value.forEach(p => { p.pickup_point_id = null; });
  showCustomPickupModal.value = false;
}

function clearCustomPickup() {
  customPickup.value = null;
}

const steps = computed(() => {
  const info = isGift.value ? $t('รายละเอียดของขวัญ') : $t('ข้อมูลผู้เดินทาง');
  if (isTrekking.value) {
    if (hasSeatMap.value) return [$t('เลือกจุดรับ'), $t('ผังที่นั่ง'), info, $t('ชำระเงิน')];
    return [$t('เลือกจุดรับ'), info, $t('ชำระเงิน')];
  }
  if (hasSeatMap.value) return [$t('ผังที่นั่ง'), info, $t('ชำระเงิน')];
  return [info, $t('ชำระเงิน')];
});

// ระยะทางเส้นตรง (กม.) — ใช้แค่จัดอันดับว่าจุดรับไหนใกล้หมุดกว่ากัน
function distanceKm(lat1, lng1, lat2, lng2) {
  const toRad = (deg) => (deg * Math.PI) / 180;
  const dLat = toRad(lat2 - lat1);
  const dLng = toRad(lng2 - lng1);
  const a = Math.sin(dLat / 2) ** 2
    + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
  return 2 * 6371 * Math.asin(Math.min(1, Math.sqrt(a)));
}

/**
 * จุดรับที่ใกล้หมุดที่ลูกค้าปักที่สุด — คู่กับ CustomPickupPricing ฝั่ง Laravel
 * ซึ่งเป็นตัวคิดราคาจริงตอนสร้างการจอง แก้กติกาที่นั่นต้องตามมาแก้ที่นี่
 */
const nearestPickupPoint = computed(() => {
  const cp = customPickup.value;
  if (!cp || cp.lat == null || cp.lng == null) return null;
  let nearest = null;
  let nearestDistance = null;
  for (const pt of pickupPoints.value) {
    if (pt.latitude == null || pt.longitude == null) continue;
    const d = distanceKm(Number(cp.lat), Number(cp.lng), Number(pt.latitude), Number(pt.longitude));
    if (nearestDistance === null || d < nearestDistance) {
      nearest = pt;
      nearestDistance = d;
    }
  }
  return nearest;
});

const basePrice = computed(() => Number(schedule.value?.price || 0));

// รับที่โรงแรม — ต้องมีหมุดที่พัก (ยกเว้นเลือกจุดรับที่ตั้งไว้หรือจอยทริป) ดู pickupZone.js
const hotelTrip = computed(() => isHotelPickup(schedule.value?.trip));
const hotelZone = computed(() => (hotelTrip.value && customPickup.value
  ? pickupZoneCheck(schedule.value.trip, customPickup.value.lat, customPickup.value.lng)
  : null));
const hotelPinMissing = computed(() => hotelTrip.value && !customPickup.value && !selectedPickup.value && !isJoinTrip.value);

// ปักหมุดเอง = ไม่มีจุดรับตายตัว จึงคิดเท่าราคาโซนที่ใกล้ที่สุด (ขั้นต่ำ = ราคารอบ)
const customPickupPrice = computed(() => Math.max(
  basePrice.value,
  Number(nearestPickupPoint.value?.price || 0),
));

/**
 * จุดรับที่เลือกคิดเงินเพิ่มจากราคารอบไหม
 *
 * `price` ของจุดรับคือ "ราคาต่อคนเมื่อขึ้นจุดนี้" (ทับราคารอบ) ไม่ใช่ส่วนต่าง
 * จุดที่ราคาเท่ารอบจึงไม่ได้จ่ายเพิ่ม และไม่ต้องอธิบายเรื่องรถรับ-ส่ง
 */
const pickupHasSurcharge = computed(() => {
  if (customPickup.value) return customPickupPrice.value > basePrice.value;

  const price = Number(selectedPickup.value?.price || 0);
  return price > 0 && price > basePrice.value;
});

const customPickupMatchesZone = computed(() => Boolean(
  customPickup.value && Number(nearestPickupPoint.value?.price || 0) > basePrice.value,
));

const effectivePrice = computed(() => {
  if (isJoinTrip.value && schedule.value?.join_trip_enabled) {
    return Number(schedule.value.join_trip_price || schedule.value.price || 0);
  }
  if (selectedPickup.value) return Number(selectedPickup.value.price);
  if (customPickup.value) return customPickupPrice.value;
  return basePrice.value;
});

const optionalAddons = computed(() => {
  const items = schedule.value?.trip?.must_know?.items || [];
  return items
    .map((item, index) => ({
      index,
      name: String(item?.name || '').trim(),
      price: Number(item?.price || 0),
      price_type: item?.price_type === 'per_person' ? 'per_person' : 'per_booking',
      image_url: String(item?.image_url || '').trim(),
    }))
    .filter((item) => item.name);
});

// อุปกรณ์เช่าของทริป — ส่งกลับตาม index เดิม เพราะ BookingService ตรวจด้วย index
const rentalOptions = computed(() => {
  const items = schedule.value?.trip?.rental_items || [];
  return items
    .map((item, index) => ({
      index,
      name: String(item?.name || '').trim(),
      price: Number(item?.price || 0),
      description: String(item?.description || '').trim(),
      image_url: String(item?.image_url || '').trim(),
      // สเปก (นอนได้กี่คน น้ำหนัก ขนาด ฯลฯ) + ของในชุด — ไว้โชว์อย่างเดียว ไม่ส่งกลับ
      sleeps: item?.sleeps ?? null,
      weight: String(item?.weight || '').trim(),
      size: String(item?.size || '').trim(),
      specs: Array.isArray(item?.specs) ? item.specs : [],
      parts: Array.isArray(item?.parts) ? item.parts : [],
    }))
    .filter((item) => item.name);
});

const passengers = ref([{
  title: '', name: '', first_name: '', last_name: '', nickname: '', id_card: '', name_en: '', first_name_en: '', last_name_en: '', nationality: DEFAULT_NATIONALITY, passport_no: '', passport_expires_at: '', passport_later: false, travel_document: '', birth_date: '', birth_day: '', birth_month: '', birth_year: '', phone: '', email: '', blood_group: '', allergies: '',
  health_notes: '', emergency_contact: '', emergency_relation: '', emergency_phone: '',
  dive_cert_level: '', cert_number: '', weight: null, halal_food: null, pickup_point_id: null, option_choice_ids: []
}]);

// ── ตัวเลือกของทริป (กลุ่มละไม่เกินหนึ่งข้อต่อคน) ───────────────────────────────
const optionGroups = computed(() => schedule.value?.option_groups || []);
const optionIds = computed(() => passengers.value.map((p) => p.option_choice_ids || []));
const selectedOptionLines = computed(() => optionLines(optionGroups.value, optionIds.value));
const tripOptionsTotal = computed(() => optionsTotal(optionGroups.value, optionIds.value));
const optionLineLabel = (line) => (line.price > 0
  ? $t('+฿{toLocaleString}', { toLocaleString: (line.price * line.count).toLocaleString() })
  : $t('ไม่บวกเพิ่ม'));

/** ข้อที่ปิด/เต็มไปแล้วหลุดออกเอง — ไม่เลือกก็จองได้ จึงต้องบอก ไม่งั้นลูกค้าจองต่อโดยไม่รู้ว่าข้อนั้นหาย */
function dropUnavailableOptions() {
  let dropped = false;
  passengers.value.forEach((p) => {
    const kept = keepAvailable(optionGroups.value, p.option_choice_ids);
    if (kept.length < (p.option_choice_ids || []).length) dropped = true;
    p.option_choice_ids = kept;
  });
  if (dropped) toast.error($t('ตัวเลือกบางข้อที่เลือกไว้เต็มหรือปิดรับแล้ว กรุณาตรวจสอบอีกครั้ง'));
  return dropped;
}

/** เซิร์ฟเวอร์ไม่รับจอง — คนอื่นอาจเพิ่งเลือกข้อเดียวกันจนเต็ม ดึงจำนวนล่าสุดมาแสดง */
async function refreshTripOptions() {
  if (!optionGroups.value.length) return;
  try {
    const res = await api.get(`/schedules/${route.params.scheduleId}`);
    schedule.value.option_groups = res.data.data?.option_groups || [];
    if (dropUnavailableOptions()) step.value = isTrekking.value ? 2 : 1;
  } catch { /* ข้อความผิดพลาดของการจองขึ้นแล้ว */ }
}

// ฟอร์มที่กรอกค้าง: sessionStorage ของแท็บนี้ + ร่าง 7 วันใน localStorage (ไม่มีเลขบัตร/พาสปอร์ต)
// — ที่เก็บอยู่ใน lib/bookingDraft.js
const formStore = computed(() => createBookingDraftStore(bookingDraftKeys(route.params.scheduleId, preselectedRegion)));

function saveFormData() {
  const scheduleId = route.params.scheduleId;
  if (!scheduleId) return;
  const data = {
    passengers: passengers.value,
    passengerCount: passengerCount.value,
    bookingFor: bookingFor.value,
    isGroup: isGroup.value,
    groupName: groupName.value,
    groupNotes: groupNotes.value,
    isGift: isGift.value,
    giftRecipient: giftRecipient.value,
    giftFrom: giftFrom.value,
    giftMessage: giftMessage.value,
    selectedPickupId: selectedPickup.value?.id ?? null,
    promotionCode: promotionCode.value,
    promotionData: promotionData.value,
    addonQuantities: addonQuantities.value,
    rentalQuantities: rentalQuantities.value,
  };
  formStore.value.save(data);
}

// เสนอครั้งเดียวด้วยคำถาม ไม่คืนค่าเงียบ ๆ — คนอาจตั้งใจเริ่มใหม่
async function offerDraftRestore() {
  const draft = formStore.value.readDraft();
  if (!draft) return;

  const { isConfirmed } = await Swal.fire({
    title: $t('กรอกต่อจากที่ค้างไว้ไหมครับ'),
    text: $t('พบข้อมูลที่กรอกค้างไว้ของทริปนี้ ({length} คน) จะดึงกลับมาให้ไหมครับ ยกเว้นเลขบัตรประชาชนและเลขพาสปอร์ตที่ต้องกรอกใหม่', { length: draft.data.passengers.length }),
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: $t('กรอกต่อ'),
    cancelButtonText: $t('เริ่มใหม่'),
    customClass: {
      popup: 'swal-popup',
      confirmButton: 'swal-btn-confirm',
      cancelButton: 'swal-btn-cancel',
      title: 'swal-title',
      htmlContainer: 'swal-html',
    },
    buttonsStyling: false,
    reverseButtons: true,
  });

  if (!isConfirmed) {
    formStore.value.discardDraft();
    return;
  }
  applyFormData(draft.data);
  toast.success($t('ดึงข้อมูลที่กรอกค้างไว้กลับมาแล้ว'));
}

function restoreFormData() {
  const data = formStore.value.readSession();
  if (data) applyFormData(data);
}

function applyFormData(data) {
  if (data.passengers && Array.isArray(data.passengers) && data.passengers.length > 0) {
    // ร่างจาก localStorage ไม่มีเลขบัตร/เลขพาสปอร์ต — เติมช่องว่างให้ครบรูปทรงเดิม
    // ร่างที่บันทึกก่อนมีช่องชื่อ/นามสกุลแยก — แยกจากชื่อเต็มให้
    passengers.value = data.passengers.map(p => ({ id_card: '', passport_no: '', ...p, ...nameFields(p), ...nameEnFields(p) }));
    passengers.value.forEach(syncBirthParts);
    dropUnavailableOptions();
    passengerCount.value = data.passengerCount ?? data.passengers.length;
  }
  bookingFor.value = data.bookingFor || 'self';
  isGroup.value = data.isGroup ?? false;
  groupName.value = data.groupName ?? '';
  groupNotes.value = data.groupNotes ?? '';
  isGift.value = !!data.isGift;
  giftRecipient.value = data.giftRecipient ?? '';
  giftFrom.value = data.giftFrom ?? '';
  giftMessage.value = data.giftMessage ?? '';
  if (isGift.value) bookingFor.value = 'self';
  promotionCode.value = data.promotionCode ?? '';
  promotionInput.value = data.promotionCode ?? '';
  promotionData.value = data.promotionData ?? null;
  if (data.addonQuantities && typeof data.addonQuantities === 'object' && !Array.isArray(data.addonQuantities)) {
    addonQuantities.value = { ...data.addonQuantities };
  } else if (Array.isArray(data.selectedAddons)) {
    // ร่างเก่า: เก็บเป็นรายการดัชนีที่เลือก → ตั้งจำนวนเริ่มต้นตามชนิดราคา
    const map = {};
    for (const idx of data.selectedAddons) {
      const item = optionalAddons.value.find((a) => a.index === idx);
      map[idx] = item?.price_type === 'per_person' ? Math.max(1, seatCount.value) : 1;
    }
    addonQuantities.value = map;
  }
  if (data.rentalQuantities && typeof data.rentalQuantities === 'object' && !Array.isArray(data.rentalQuantities)) {
    rentalQuantities.value = { ...data.rentalQuantities };
  }
  if (data.selectedPickupId != null && pickupPoints.value.length > 0) {
    const pt = pickupPoints.value.find(p => p.id === data.selectedPickupId);
    if (pt) selectedPickup.value = pt;
  }
  // ร่างที่เลือกจุดไว้รายคนอย่างเดียว (ก่อนมีขั้นเลือกจุดรับ) — ใช้จุดของคนแรกเป็นจุดหลัก
  if (isTrekking.value && !selectedPickup.value) {
    selectedPickup.value = pickupPoints.value.find(pt => pt.id === passengers.value[0]?.pickup_point_id) || null;
  }
  // จุดที่แอดมินลบไปแล้ว หรือยังไม่เคยเลือก = กลับไปใช้จุดหลัก
  passengers.value.forEach((p) => {
    if (!pickupPoints.value.some(pt => pt.id === p.pickup_point_id)) p.pickup_point_id = selectedPickup.value?.id ?? null;
  });
}

function clearFormData({ keepDraft = false } = {}) {
  formStore.value.clear({ keepDraft });
}

watch(step, (newStep, oldStep) => {
  seatsStore.saveStep(newStep);
  // เปลี่ยนขั้นแล้วต้องพากลับขึ้นบนสุด — ปุ่มไปขั้นถัดไปอยู่ท้ายฟอร์มยาว ๆ
  // ถ้าไม่เลื่อน มือถือจะค้างอยู่กลางหน้าขั้นใหม่ที่สั้นกว่า (หรือเห็นแต่ที่ว่าง)
  if (oldStep !== undefined && newStep !== oldStep) scrollToTop();
});

function scrollToTop() {
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

// ขั้นสรุปการจอง (ขั้นสุดท้าย)
const isSummaryStep = computed(() => step.value === (isTrekking.value ? 3 : 2));

// ปุ่มถัดไปของขั้นเลือกจุดรับ — ขั้นถัดไปคือผังที่นั่งก็ต่อเมื่อรอบนี้มีผังจริง
// (เดิมดูจากว่ามีจุดรับไหม ทำให้รอบที่ไม่มีผังขึ้นว่า "ไปเลือกที่นั่ง")
const regionNextLabel = computed(() => (hasSeatMap.value ? $t('ไปเลือกที่นั่ง') : $t('ไปกรอกข้อมูล')));

// ย้อนกลับจากขั้นกรอกข้อมูล — ขั้นแรกสุดอยู่แล้วก็ออกไปหน้าทริป
// (เดิมตั้ง step = -1 ก่อน navigate ทำให้หน้าว่างวูบหนึ่ง)
function backFromPassengers() {
  if (hasSeatMap.value) {
    step.value = isTrekking.value ? 1 : 0;
  } else if (isTrekking.value) {
    step.value = 0;
  } else {
    const slug = schedule.value?.trip?.slug;
    router.push(slug ? `/trips/${slug}` : '/trips');
  }
}

watch(passengers, saveFormData, { deep: true });
watch([bookingFor, isGroup, groupName, groupNotes, passengerCount, selectedPickup, promotionCode, promotionData,
  isGift, giftRecipient, giftFrom, giftMessage], saveFormData);
watch(addonQuantities, saveFormData, { deep: true });
watch(rentalQuantities, saveFormData, { deep: true });

// จุดหลักของการจองเป็นค่าตั้งต้นของทุกคน: คนที่ยังไม่ได้เลือกหรือยังใช้จุดหลักเดิมเปลี่ยนตาม
// คนที่เลือกจุดของตัวเองไว้แล้วไม่ถูกทับ (ย้อนกลับไปขั้นจุดรับแล้วกดถัดไปอีกครั้งก็ยังอยู่)
watch(selectedPickup, (newPickup, oldPickup) => {
  if (!newPickup) return;
  passengers.value.forEach(p => {
    if (!p.pickup_point_id || p.pickup_point_id === oldPickup?.id) p.pickup_point_id = newPickup.id;
  });
});

// ทุกคนเปลี่ยนไปขึ้นจุดเดียวกัน (เช่น ไปคนเดียวแล้วเปลี่ยนจุดในฟอร์ม) = จุดนั้นคือจุดหลัก
// ไม่งั้นแถบสรุปและจุดของการจองจะค้างเป็นจุดแรกที่เลือก
watch(() => passengers.value.map(p => p.pickup_point_id), (ids) => {
  if (!isTrekking.value || customPickup.value) return;
  if (!ids[0] || ids[0] === selectedPickup.value?.id || ids.some(id => id !== ids[0])) return;
  const pt = pickupPoints.value.find(item => item.id === ids[0]);
  if (pt) selectedPickup.value = pt;
});

watch(passengerCount, (n) => {
  seatsStore.updateBookingDuration(n);
  while (passengers.value.length < n) {
    passengers.value.push({
      title: '', name: '', first_name: '', last_name: '', nickname: '', id_card: '', name_en: '', first_name_en: '', last_name_en: '', nationality: DEFAULT_NATIONALITY, passport_no: '', passport_expires_at: '', passport_later: false, travel_document: '', birth_date: '', birth_day: '', birth_month: '', birth_year: '', phone: '', email: '', blood_group: '', allergies: '',
      health_notes: '', emergency_contact: '', emergency_relation: '', emergency_phone: '',
      dive_cert_level: '', cert_number: '', weight: null, halal_food: null,
      pickup_point_id: selectedPickup.value?.id ?? null,
      option_choice_ids: []
    });
  }
  if (passengers.value.length > n) passengers.value.length = n;
  // ไฟล์ของคนที่ถูกตัดออกต้องหายไปด้วย ไม่งั้นเพิ่มคนกลับมาแล้วจะเจอเอกสาร
  // ของคนก่อนหน้าค้างอยู่โดยไม่มีใครสั่ง
  if (passengerDocs.value.length > n) passengerDocs.value = passengerDocs.value.slice(0, n);
});

function autoFillFromProfile(index) {
  if (!authStore.user) return;
  const user = authStore.user;
  
  const isFemaleTrip = schedule.value?.trip?.is_women_only;
  const isMaleTitle = user.title === 'นาย';
  
  if (isFemaleTrip && isMaleTitle) {
    swal.warning(
      $t('ทริปสำหรับผู้หญิงเท่านั้น'),
      $t('ขออภัยครับ ทริปนี้จำกัดเฉพาะผู้หญิงเท่านั้น ระบบจะดึงข้อมูลส่วนอื่นๆ ยกเว้นคำนำหน้าชื่อครับ')
    );
  }

  passengers.value[index] = {
    ...passengers.value[index],
    title: (isFemaleTrip && isMaleTitle) ? '' : (user.title || ''),
    ...nameFields(user),
    nickname: user.nickname || '',
    id_card: user.id_card || '',
    ...nameEnFields(user),
    nationality: user.nationality || DEFAULT_NATIONALITY,
    passport_no: user.passport_no || '',
    passport_expires_at: user.passport_expires_at || '',
    // ดึงเล่มที่บันทึกไว้มาให้แล้ว — ไม่ต้องติ๊ก "กรอกทีหลัง" ค้างไว้
    passport_later: user.passport_no ? false : !!passengers.value[index].passport_later,
    birth_date: user.birth_date || '',
    phone: user.phone || '',
    email: user.email || '',
    blood_group: user.blood_group || '',
    emergency_contact: user.emergency_contact || '',
    emergency_relation: user.emergency_relation || '',
    emergency_phone: user.emergency_phone || '',
    allergies: user.allergies || '',
    health_notes: user.health_notes || '',
  };
  syncBirthParts(passengers.value[index]);

  if (!(isFemaleTrip && isMaleTitle)) {
    toast.success($t('ดึงข้อมูลจากโปรไฟล์สำเร็จ'));
  }
}

// ครอบครัว/คู่เดินทางมักใช้ผู้ติดต่อฉุกเฉิน จุดขึ้นรถ และตัวเลือกอาหารชุดเดียวกัน
// คัดลอกเฉพาะช่องที่ "ใช้ร่วมกันได้จริง" — ไม่แตะชื่อ/เลขบัตร/เบอร์ส่วนตัว
/** ตัวเลือกของคนที่ 1 ที่ยังเหลือพอให้คนนี้เลือกด้วย — กลุ่มที่ไม่พอคงของเดิมไว้ */
function copyableOptions(source, index) {
  return optionGroups.value.map((group) => {
    const wanted = chosenIn(group, source);
    const fits = wanted && !wanted.is_sold_out && leftFor(wanted, optionIds.value, index) !== 0;
    return (fits ? wanted : chosenIn(group, optionIds.value[index]))?.id;
  }).filter(Boolean);
}

function copyFromFirst(index) {
  const first = passengers.value[0];
  if (!first || index === 0) return;

  passengers.value[index] = {
    ...passengers.value[index],
    emergency_contact: first.emergency_contact || '',
    emergency_relation: first.emergency_relation || '',
    emergency_phone: first.emergency_phone || '',
    halal_food: first.halal_food,
    pickup_point_id: first.pickup_point_id ?? passengers.value[index].pickup_point_id,
    option_choice_ids: copyableOptions(first.option_choice_ids, index),
  };
  toast.success($t('คัดลอกข้อมูลที่ใช้ร่วมกันจากคนที่ 1 แล้ว'));
}

// ── สมุดผู้ร่วมเดินทาง ────────────────────────────────────────────────
const showTravellerPicker = ref(false);
const travellerPickerIndex = ref(0);
// ตัวเลือกสัญชาติ — ทุกประเทศ ชื่อตามภาษาของหน้า (ทะเบียน /countries มีแค่ประเทศปลายทาง
// ที่เราพาไป ลูกค้าต่างชาติจากประเทศอื่นจะหาสัญชาติตัวเองไม่เจอ) ดู lib/nationalities.js
const countries = ref([]);
function loadCountries() {
  countries.value = nationalityOptions();
}

const savedTravellers = ref([]);
const savedTravellersLoading = ref(false);

async function openTravellerPicker(index) {
  travellerPickerIndex.value = index;
  showTravellerPicker.value = true;
  if (savedTravellers.value.length) return;

  savedTravellersLoading.value = true;
  try {
    const res = await api.get('/saved-travellers');
    savedTravellers.value = res.data.data || [];
  } catch {
    savedTravellers.value = [];
    toast.error($t('โหลดสมุดผู้ร่วมเดินทางไม่สำเร็จ'));
  } finally {
    savedTravellersLoading.value = false;
  }
}

function applySavedTraveller(traveller) {
  const index = travellerPickerIndex.value;
  const isFemaleTrip = schedule.value?.trip?.is_women_only;
  const titleAllowed = !(isFemaleTrip && traveller.title === 'นาย');

  passengers.value[index] = {
    ...passengers.value[index],
    title: titleAllowed ? (traveller.title || '') : '',
    ...nameFields(traveller),
    nickname: traveller.nickname || '',
    id_card: traveller.id_card || '',
    ...nameEnFields(traveller),
    nationality: traveller.nationality || DEFAULT_NATIONALITY,
    passport_no: traveller.passport_no || '',
    passport_expires_at: traveller.passport_expires_at || '',
    // ดึงเล่มที่บันทึกไว้มาให้แล้ว — ไม่ต้องติ๊ก "กรอกทีหลัง" ค้างไว้
    passport_later: traveller.passport_no ? false : !!passengers.value[index].passport_later,
    birth_date: traveller.birth_date || '',
    phone: traveller.phone || '',
    email: traveller.email || passengers.value[index].email || '',
    blood_group: traveller.blood_group || '',
    emergency_contact: traveller.emergency_contact || '',
    emergency_relation: traveller.emergency_relation || '',
    emergency_phone: traveller.emergency_phone || '',
    allergies: traveller.allergies || '',
    health_notes: traveller.health_notes || '',
    halal_food: traveller.halal_food ?? passengers.value[index].halal_food,
  };
  syncBirthParts(passengers.value[index]);
  showTravellerPicker.value = false;

  // จัดลำดับ "ใช้ล่าสุดอยู่บนสุด" ครั้งถัดไป — ล้มเหลวได้โดยไม่กระทบการจอง
  api.post(`/saved-travellers/${traveller.id}/used`).catch(() => {});

  if (!titleAllowed) {
    toast.warning($t('ทริปนี้รับเฉพาะผู้หญิง กรุณาเลือกคำนำหน้าอีกครั้ง'));
  } else {
    toast.success($t('กรอกข้อมูลของ {v} แล้ว', { v: traveller.nickname || traveller.name }));
  }
}

// Today's date as a local YYYY-MM-DD string — caps the birth-date picker and
// rejects future dates (matches the backend's before:today rule).
const todayDate = (() => {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
})();

// Buddhist-era birth-date dropdowns. The selects edit birth_day/birth_month/
// birth_year parts (year value stays C.E., displayed as พ.ศ. = +543), and
// updateBirth() recombines them into the ISO YYYY-MM-DD that the backend wants.
const thaiMonths = [$t('มกราคม'), $t('กุมภาพันธ์'), $t('มีนาคม'), $t('เมษายน'), $t('พฤษภาคม'), $t('มิถุนายน'), $t('กรกฎาคม'), $t('สิงหาคม'), $t('กันยายน'), $t('ตุลาคม'), $t('พฤศจิกายน'), $t('ธันวาคม')];
const birthYears = (() => {
  const cur = new Date().getFullYear();
  const arr = [];
  for (let y = cur; y >= 1900; y--) arr.push(y);
  return arr;
})();

function daysFor(p) {
  const m = Number(p.birth_month);
  const y = Number(p.birth_year) || 2000; // leap-year baseline keeps Feb 29 available until a year is chosen
  return m ? new Date(y, m, 0).getDate() : 31;
}

function updateBirth(p, part, value) {
  p[part] = value;
  // Clamp day when the chosen month/year can't hold it (e.g. 31 -> Feb).
  if (p.birth_day && Number(p.birth_day) > daysFor(p)) p.birth_day = '';
  const { birth_year: y, birth_month: m, birth_day: d } = p;
  p.birth_date = (y && m && d) ? `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}` : '';
}

// Populate the dropdown parts from an ISO birth_date (profile autofill / restore).
function syncBirthParts(p) {
  if (p && /^\d{4}-\d{2}-\d{2}$/.test(p.birth_date || '')) {
    const [y, m, d] = p.birth_date.split('-');
    p.birth_year = String(Number(y));
    p.birth_month = String(Number(m));
    p.birth_day = String(Number(d));
  }
}

const isValidEmail = (email) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || '').trim());
const isFriendEmailValid = computed(() => bookingFor.value !== 'friend' || isValidEmail(passengers.value[0]?.email));
const digitsOnly = (value) => String(value || '').replace(/\D/g, '');
const hasText = (value) => String(value || '').trim().length > 0;
const hasExactDigits = (value, length) => digitsOnly(value).length === length;

function limitDigits(passenger, field, length) {
  passenger[field] = digitsOnly(passenger[field]).slice(0, length);
}

// เลขบัตรประชาชนไทยมีหลักตรวจสอบ (หลักที่ 13) — เช็คตอนกรอกได้เลย
// แทนที่จะปล่อยให้พิมพ์ผิดไปโผล่ตอนกดยืนยัน หรือไปโผล่ที่กรมธรรม์ประกัน
function isValidThaiId(value) {
  const digits = digitsOnly(value);
  if (digits.length !== 13) return false;
  let sum = 0;
  for (let i = 0; i < 12; i++) sum += Number(digits[i]) * (13 - i);
  return (11 - (sum % 11)) % 10 === Number(digits[12]);
}

// ชื่อคนไทยไปทำประกัน ซึ่งรับเฉพาะชื่อไทยตามบัตร — ตรรกะเดียวกับ
// App\Rules\ThaiName ฝั่ง backend (ข้อความต้องตรงกันด้วย)
// ตรวจทีละช่อง (ชื่อ / นามสกุล) — "ต้องมีนามสกุล" คือช่องนามสกุลห้ามว่าง
const THAI_NAME_NOT_THAI = $t('กรุณากรอกชื่อ-นามสกุลเป็นภาษาไทยตามบัตรประชาชน (ใช้ส่งทำประกันการเดินทาง)');
function thaiNameError(value) {
  const name = normalizeName(value);
  if (!/^[\u0E00-\u0E7F .\-]+$/.test(name) || !/[\u0E01-\u0E2E]/.test(name)) return THAI_NAME_NOT_THAI;
  return '';
}

// ── ชื่อ / นามสกุลแยกช่อง ────────────────────────────────────────────
// p.name / p.name_en (ชื่อเต็ม) ยังเป็นค่าที่ทั้งหน้าอ่าน (หัวการ์ด สรุป ร่าง)
// จึงประกอบจากสองช่องทุกครั้งที่พิมพ์ ข้อมูลที่มาเป็นชื่อเต็มช่องเดียว (โปรไฟล์
// ร่างเก่า) แยกจากช่องว่างแรก — กฎเดียวกับ App\Support\PersonName::split
function normalizeName(value) {
  return String(value || '').replace(/\s+/g, ' ').trim();
}
function joinName(first, last) {
  return normalizeName(`${normalizeName(first)} ${normalizeName(last)}`);
}
function splitName(full) {
  const text = normalizeName(full);
  const space = text.indexOf(' ');
  return space < 0 ? [text, ''] : [text.slice(0, space), text.slice(space + 1)];
}
function nameFields(src) {
  const first = normalizeName(src?.first_name);
  const last = normalizeName(src?.last_name);
  const [f, l] = first || last ? [first, last] : splitName(src?.name);
  return { first_name: f, last_name: l, name: joinName(f, l) };
}
function nameEnFields(src) {
  const first = normalizeName(src?.first_name_en);
  const last = normalizeName(src?.last_name_en);
  const [f, l] = first || last ? [first, last] : splitName(src?.name_en);
  return { first_name_en: f, last_name_en: l, name_en: joinName(f, l) };
}
function syncName(p) {
  p.name = joinName(p.first_name, p.last_name);
}
function syncNameEn(p) {
  p.name_en = joinName(p.first_name_en, p.last_name_en);
}

// คนไทยกรอกเบอร์/เลขบัตรแบบไทย ส่วนคนต่างชาติใช้รูปแบบสากลและพาสปอร์ต — ทุกทริป
// (ยังไม่ได้เลือกสัญชาติ = ยังไม่ใช่คนไทย ฟอร์มจะขอให้เลือกก่อน)
function isThaiTraveller(p) {
  return p.nationality === 'TH';
}

// Border Pass ออกให้คนสัญชาติไทยเท่านั้น — ตรงกับ Trip::resolveTravelDocument
function canChooseBorderPass(p) {
  return travelDocumentMode.value === 'passport_or_border_pass' && p.nationality === 'TH';
}

// "กรอกทีหลัง" มีผลเฉพาะทริปที่เก็บพาสปอร์ตล่วงหน้า — ตรงกับ applyPassportLater ฝั่ง backend
// (ชาวต่างชาติในทริปในประเทศยังต้องให้เลขพาสปอร์ตทำประกันตอนจอง)
function passportLater(p) {
  return collectsPassport.value && needsPassport(p) && p.passport_later === true;
}

// คนนี้ต้องกรอกพาสปอร์ตไหม — ยังไม่ได้เลือกก็นับว่าต้อง (ฝั่ง backend ทำแบบเดียวกัน)
function needsPassport(p) {
  // คนต่างชาติในทริปในประเทศ: ประกันใช้ชื่ออังกฤษ + เลขพาสปอร์ต (ไม่ต้องมีวันหมดอายุ)
  if (!isInternational.value && p.nationality && !isThaiTraveller(p)) return true;
  if (!collectsPassport.value) return false;
  return !(canChooseBorderPass(p) && p.travel_document === 'border_pass');
}

// ── เอกสารแนบที่ทริปขอ ───────────────────────────────────────────────────
// รายการมาจากที่แอดมินตั้งไว้บนทริป (ชื่อเอกสาร + หมายเหตุ "ใช้สำหรับ...")
// ไฟล์ถูกเก็บไว้ในหน้าจอก่อน แล้วอัปโหลดหลังการจองถูกสร้าง — ตอนกรอกฟอร์ม
// ยังไม่มี booking_ref ให้ผูกไฟล์ด้วย
const MAX_DOC_FILES = 5;
const MAX_DOC_MB = 10;

const documentRequirements = computed(() => schedule.value?.trip?.document_requirements || []);
// บัตรประชาชนหน้า/หลัง — ด่านบังคับใช้เป็นหลักฐาน ขอเฉพาะคนที่เลือก Border Pass
const borderPassDocuments = computed(() => schedule.value?.trip?.border_pass_documents || []);

/** เอกสารที่ต้องขอจากผู้เดินทางคนนี้ — ของทุกคน + บัตรประชาชนถ้าเลือก Border Pass */
function passengerDocRequirements(p) {
  const borderPass = canChooseBorderPass(p) && p.travel_document === 'border_pass';
  return borderPass ? [...documentRequirements.value, ...borderPassDocuments.value] : documentRequirements.value;
}

// บัตรหน้า/หลังมีได้ด้านละไฟล์เดียว (เลือกใหม่ = แทนที่) ฝั่งเซิร์ฟเวอร์ทำแบบเดียวกัน
function maxDocFiles(doc) {
  return doc.for === 'border_pass' ? 1 : MAX_DOC_FILES;
}

// ไฟล์รอส่ง: index ของผู้เดินทาง → { requirement_key: File[] }
// อยู่นอก passengers เพราะ File ลง sessionStorage (ร่างการจอง) ไม่ได้
const passengerDocs = ref([]);

function docFiles(i, key) {
  return passengerDocs.value[i]?.[key] || [];
}

function fileSizeLabel(bytes) {
  const mb = bytes / (1024 * 1024);
  return mb >= 1 ? `${mb.toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

// ไฟล์มาถึงที่นี่ถูกย่อและตรวจชนิด/ขนาดแล้ว (DocumentFilePicker)
function addDocFiles(i, key, picked) {
  if (!picked?.length) return;

  const isIdCard = borderPassDocuments.value.some((doc) => doc.key === key);
  const current = isIdCard ? [] : [...docFiles(i, key)];
  for (const file of isIdCard ? picked.slice(-1) : picked) {
    if (current.length >= MAX_DOC_FILES) {
      toast.error($t('แนบได้สูงสุด {MAX_DOC_FILES} ไฟล์ต่อเอกสารหนึ่งรายการ', { MAX_DOC_FILES }));
      break;
    }
    current.push(file);
  }

  const next = [...passengerDocs.value];
  next[i] = { ...(next[i] || {}), [key]: current };
  passengerDocs.value = next;
}

function removeDocFile(i, key, index) {
  const current = [...docFiles(i, key)];
  current.splice(index, 1);
  const next = [...passengerDocs.value];
  next[i] = { ...(next[i] || {}), [key]: current };
  passengerDocs.value = next;
}

/**
 * ส่งไฟล์ขึ้นหลังการจองถูกสร้างแล้ว
 *
 * ล้มเหลวแล้วไม่ย้อนการจอง — ลูกค้าจ่ายเงินไปแล้วครึ่งทางไม่ควรเสียการจอง
 * เพราะเน็ตหลุดตอนอัปโหลด ตามไปแนบใหม่ได้จากหน้ารายละเอียดการจอง
 */
async function uploadBookingDocuments(bookingRef, createdPassengers) {
  let failed = 0;
  for (let i = 0; i < passengers.value.length; i++) {
    const passengerId = createdPassengers?.[i]?.id;
    if (!passengerId) continue;

    for (const doc of passengerDocRequirements(passengers.value[i])) {
      for (const file of docFiles(i, doc.key)) {
        const form = new FormData();
        form.append('passenger_id', passengerId);
        form.append('requirement_key', doc.key);
        form.append('file', file);
        try {
          await api.post(`/bookings/${bookingRef}/documents`, form);
        } catch (e) {
          failed++;
        }
      }
    }
  }

  if (failed > 0) {
    toast.error($t('แนบเอกสารไม่สำเร็จ {failed} ไฟล์ — แนบใหม่ได้ที่หน้ารายละเอียดการจอง', { failed }));
  }
}

// Per-passenger validation: returns { field: 'thai error message' } for every
// field that is missing or malformed. Drives both isPassengerValid and the
// inline error UI so they can never drift apart.
function computePassengerErrors(p, i) {
  const errors = {};
  const womenOnly = schedule.value?.trip?.is_women_only;
  if (!p.title) errors.title = $t('กรุณาเลือกคำนำหน้า');
  else if (womenOnly && !['นาง', 'นางสาว'].includes(p.title)) errors.title = $t('ทริปนี้สำหรับผู้หญิงเท่านั้น');
  if (!hasText(p.first_name)) errors.first_name = $t('กรุณากรอกชื่อ');
  else if (isThaiTraveller(p) && thaiNameError(p.first_name)) errors.first_name = THAI_NAME_NOT_THAI;
  if (!hasText(p.last_name)) errors.last_name = $t('กรุณากรอกนามสกุล');
  else if (isThaiTraveller(p) && thaiNameError(p.last_name)) errors.last_name = THAI_NAME_NOT_THAI;
  if (!hasText(p.nickname)) errors.nickname = $t('กรุณากรอกชื่อเล่น');
  if (!p.nationality) errors.nationality = $t('กรุณาเลือกสัญชาติ');
  // ชาวต่างชาติยืนยันตัวด้วยพาสปอร์ตแทนบัตรประชาชนไทย
  const isThai = isThaiTraveller(p);
  if (isThai) {
    if (!hasExactDigits(p.id_card, 13)) errors.id_card = $t('กรุณากรอกเลขบัตรประชาชน 13 หลัก');
    else if (!isValidThaiId(p.id_card)) errors.id_card = $t('เลขบัตรประชาชนไม่ถูกต้อง ลองตรวจสอบอีกครั้งครับ');
  }
  if (canChooseBorderPass(p) && !p.travel_document) {
    errors.travel_document = $t('กรุณาเลือกว่ามีพาสปอร์ต หรือให้ทีมงานทำ Border Pass');
  } else if (needsPassport(p)) {
    for (const [field, empty] of [
      ['first_name_en', $t('กรุณากรอกชื่อภาษาอังกฤษตามพาสปอร์ต')],
      ['last_name_en', $t('กรุณากรอกนามสกุลภาษาอังกฤษตามพาสปอร์ต')],
    ]) {
      if (!hasText(p[field])) errors[field] = empty;
      else if (!/^[A-Za-z\s.'-]+$/.test(p[field])) errors[field] = $t('กรอกได้เฉพาะตัวอักษรภาษาอังกฤษ');
    }
    if (passportLater(p)) {
      // กรอกทีหลัง — เลขกับวันหมดอายุไปตามเก็บหลังจอง
    } else if (!hasText(p.passport_no)) errors.passport_no = $t('กรุณากรอกเลขที่พาสปอร์ต');
    else if (!/^[A-Za-z0-9]{5,20}$/.test(p.passport_no)) errors.passport_no = $t('เลขที่พาสปอร์ตไม่ถูกต้อง');
    if (!collectsPassport.value || passportLater(p)) {
      // ทริปในประเทศไม่ถามวันหมดอายุ
    } else if (!hasText(p.passport_expires_at)) errors.passport_expires_at = $t('กรุณาระบุวันหมดอายุพาสปอร์ต');
    else if (minPassportExpiry.value && p.passport_expires_at < minPassportExpiry.value) {
      errors.passport_expires_at = $t('พาสปอร์ตต้องเหลืออายุอย่างน้อย 6 เดือนนับจากวันเดินทาง');
    }
  }
  if (!hasText(p.birth_date)) errors.birth_date = $t('กรุณาเลือกวัน/เดือน/ปีเกิด');
  else if (p.birth_date >= todayDate) errors.birth_date = $t('วัน/เดือน/ปีเกิดไม่ถูกต้อง');
  if (isThai) {
    if (!hasExactDigits(p.phone, 10)) errors.phone = $t('กรุณากรอกเบอร์โทรศัพท์ 10 หลัก');
  } else if (!/^\+?[0-9][0-9 -]{7,19}$/.test(String(p.phone || ''))) {
    errors.phone = $t('กรุณากรอกเบอร์โทรศัพท์พร้อมรหัสประเทศ');
  }
  if (bookingFor.value === 'friend' && i === 0 && !isValidEmail(p.email)) errors.email = $t('กรุณากรอกอีเมลของเพื่อนให้ถูกต้อง');
  if (!p.blood_group) errors.blood_group = $t('กรุณาเลือกกรุ๊ปเลือด');
  if (p.halal_food === null || p.halal_food === undefined) errors.halal_food = $t('กรุณาเลือกตัวเลือกอาหารฮาลาล');
  if (!hasText(p.emergency_contact)) errors.emergency_contact = $t('กรุณากรอกผู้ติดต่อฉุกเฉิน');
  if (!hasText(p.emergency_relation)) errors.emergency_relation = $t('กรุณาเลือกว่าผู้ติดต่อเป็นอะไรกับผู้เดินทาง');
  if (isThai) {
    if (!hasExactDigits(p.emergency_phone, 10)) errors.emergency_phone = $t('กรุณากรอกเบอร์ฉุกเฉิน 10 หลัก');
  } else if (!/^\+?[0-9][0-9 -]{7,19}$/.test(String(p.emergency_phone || ''))) {
    errors.emergency_phone = $t('กรุณากรอกเบอร์ฉุกเฉินพร้อมรหัสประเทศ');
  }
  if (!hasText(p.allergies)) errors.allergies = $t('กรุณากรอกข้อมูลการแพ้อาหาร (หากไม่มีให้พิมพ์ "ไม่มี")');
  if (!hasText(p.health_notes)) errors.health_notes = $t('กรุณากรอกหมายเหตุสุขภาพ (หากไม่มีให้พิมพ์ "ไม่มี")');
  // เมื่อผู้ใช้ปักหมุดจุดรับเอง (customPickup) ถือว่าเลือกจุดรับแล้ว ไม่ต้องบังคับจุดที่กำหนดไว้
  if (pickupPoints.value.length && !p.pickup_point_id && !customPickup.value) errors.pickup_point_id = $t('กรุณาเลือกจุดขึ้นรถ');
  // เอกสารแนบไม่นับเป็นช่องที่ต้องกรอก — หลายคนยังไม่มีเอกสารในมือตอนจอง
  // จองก่อนแล้วตามมาแนบที่หน้ารายละเอียดการจองได้ ("บังคับ" = ต้องมีก่อนเดินทาง)
  return errors;
}

const passengerErrors = computed(() => passengers.value.map((p, i) => computePassengerErrors(p, i)));
const isPassengerValid = computed(() => passengerErrors.value.every(e => Object.keys(e).length === 0));
const firstInvalidPassenger = computed(() => passengerErrors.value.findIndex(e => Object.keys(e).length > 0));
const isPassengerStep = computed(() =>
  (step.value === (isTrekking.value ? 1 : 0) && !hasSeatMap.value) || step.value === (isTrekking.value ? 2 : 1)
);
const missingFieldCount = computed(() => (isGift.value
  ? Object.keys(giftErrors.value).length
  : passengerErrors.value.reduce((sum, e) => sum + Object.keys(e).length, 0)));
const incompletePassengers = computed(() =>
  passengerErrors.value
    .map((e, i) => ({ index: i, count: Object.keys(e).length }))
    .filter(x => x.count > 0)
);

// Whether the user has tried to advance — controls when "empty field" errors
// surface. Format errors on typed-in fields show immediately regardless.
const attempted = ref(false);
const liveErrorFields = ['id_card', 'phone', 'emergency_phone', 'email'];

// Returns the error message to display for a field, or '' when none should show.
function showErr(i, field) {
  const message = passengerErrors.value[i]?.[field];
  if (!message) return '';
  if (attempted.value) return message;
  // Before the first submit attempt, only nag about format on fields the user
  // has already started typing into.
  if (liveErrorFields.includes(field) && hasText(passengers.value[i]?.[field])) return message;
  // พิมพ์ชื่ออังกฤษเตือนทันที แต่ "ยังไม่มีนามสกุล" รอให้กดถัดไปก่อน —
  // ไม่งั้นจะขึ้นแดงระหว่างที่ลูกค้ายังพิมพ์ชื่อต้นอยู่
  if (['first_name', 'last_name'].includes(field) && message === THAI_NAME_NOT_THAI && hasText(passengers.value[i]?.[field])) return message;
  return '';
}
// ── ของขวัญ ─────────────────────────────────────────────────────────────
// จุดรับของผู้รับเป็นจุดเดียวทั้งการจอง (แอปส่ง bookingLevelPickupId เหมือนกัน)
const giftPickupId = computed(() => selectedPickup.value?.id ?? passengers.value[0]?.pickup_point_id ?? null);

function setGiftPickup(id) {
  passengers.value.forEach((p) => { p.pickup_point_id = id; });
  // giftPickupId อ่านจุดหลักก่อน — ไม่ตั้งตรงนี้ด้วย คนที่เลือกจุดมาจากขั้นแรกจะกดเปลี่ยนไม่ได้
  selectedPickup.value = pickupPoints.value.find(pt => pt.id === id) || null;
}

const giftErrors = computed(() => {
  if (!isGift.value) return {};
  const errors = {};
  if (!hasText(giftRecipient.value)) errors.recipient = $t('กรุณากรอกชื่อผู้รับของขวัญ');
  if (!hasText(giftFrom.value)) errors.from = $t('กรุณากรอกชื่อผู้ให้');
  if (pickupPoints.value.length && !customPickup.value && !giftPickupId.value) errors.pickup = $t('กรุณาเลือกจุดขึ้นรถ');
  return errors;
});

function showGiftErr(key) {
  return attempted.value ? (giftErrors.value[key] || '') : '';
}

// ขั้นกรอกข้อมูลผ่านไหม — ของขวัญเช็คแค่การ์ดของขวัญ ฟอร์มรายคนถูกซ่อนอยู่
const isStepValid = computed(() => (isGift.value
  ? Object.keys(giftErrors.value).length === 0
  : isPassengerValid.value));

const giftMessageIdeas = computed(() => [
  $t('สุขสันต์วันเกิดนะ 🎂'),
  $t('ขอให้เที่ยวให้สนุกนะ!'),
  $t('ขอบคุณที่อยู่ข้างกันเสมอ ❤️'),
]);

const giftSteps = computed(() => [
  $t('ชำระเงินให้ครบ'),
  $t('รับโค้ดและลิงก์ของขวัญในหน้าการจอง'),
  $t('ส่งให้ผู้รับกดรับในแอป ทริปจะเป็นของผู้รับทันที'),
]);

// ใครจะเดินทาง — ตัวเอง / จองให้เพื่อน / ซื้อเป็นของขวัญ
const bookingMode = computed(() => (isGift.value ? 'gift' : bookingFor.value));
const bookingModeOptions = computed(() => [
  { value: 'self', icon: 'person', label: $t('ตัวเอง'), hint: $t('กรอกข้อมูลของคุณและผู้ร่วมเดินทาง') },
  { value: 'friend', icon: 'group_add', label: $t('จองให้เพื่อน'), hint: $t('กรุณาระบุอีเมลของเพื่อนในผู้เดินทางคนแรก เพื่อส่งสถานะการจองและการชำระเงินให้เพื่อนโดยตรง') },
  { value: 'gift', icon: 'redeem', label: $t('ของขวัญ'), hint: $t('ซื้อทริปนี้ให้แฟน เพื่อน หรือคนพิเศษ — ชำระเงินแล้วรับโค้ดของขวัญส่งต่อให้ผู้รับกดรับในแอป') },
]);

function setBookingMode(mode) {
  if (mode === 'gift') {
    isGift.value = true;
    bookingFor.value = 'self';
    if (!hasText(giftFrom.value)) giftFrom.value = authStore.user?.nickname || authStore.user?.name || '';
    if (!giftPickupId.value && selectedPickup.value) setGiftPickup(selectedPickup.value.id);
  } else {
    isGift.value = false;
    bookingFor.value = mode;
  }
}

// ── การ์ดผู้เดินทางรายคน: สถานะ · พับ/กาง · ไปคนถัดไป ─────────────────────
const TITLE_OPTIONS = ['นาย', 'นาง', 'นางสาว'];
const titleOptions = computed(() => (schedule.value?.trip?.is_women_only
  ? TITLE_OPTIONS.filter((t) => t !== 'นาย')
  : TITLE_OPTIONS));
const BLOOD_GROUPS = ['A', 'B', 'O', 'AB'];

const passengerErrorCount = (i) => Object.keys(passengerErrors.value[i] || {}).length;
const completedTravellers = computed(() => passengerErrors.value.filter((e) => Object.keys(e).length === 0).length);
const travellerProgress = computed(() => (passengers.value.length
  ? Math.round((completedTravellers.value / passengers.value.length) * 100)
  : 0));

function travellerStarted(p) {
  return hasText(p.first_name) || hasText(p.nickname) || hasText(p.phone) || hasText(p.id_card);
}

function travellerDisplayName(p) {
  const full = joinName(p.first_name, p.last_name);
  const nick = String(p.nickname || '').trim();
  if (full && nick) return `${full} (${nick})`;
  return full || nick;
}

function travellerStatus(i) {
  const count = passengerErrorCount(i);
  if (count === 0) return $t('ข้อมูลครบแล้ว');
  if (!travellerStarted(passengers.value[i] || {})) return $t('ยังไม่ได้กรอก · ผู้เดินทางคนที่ {v}', { v: i + 1 });
  return $t('ขาดอีก {count} ช่อง', { count });
}

function travellerStatusClass(i) {
  if (passengerErrorCount(i) === 0) return 'text-accent';
  if (attempted.value) return 'text-red-500';
  return 'text-gray-400';
}

const collapsedTravellers = ref({});
const isCollapsed = (i) => !!collapsedTravellers.value[i];

function toggleTraveller(i) {
  collapsedTravellers.value = { ...collapsedTravellers.value, [i]: !collapsedTravellers.value[i] };
}

function goToNextTraveller(i) {
  collapsedTravellers.value = { ...collapsedTravellers.value, [i]: true, [i + 1]: false };
  nextTick(() => {
    document.getElementById(`passenger-card-${i + 1}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
}

const seatCount = computed(() => hasSeatMap.value ? seatsStore.selectedSeats.length || 1 : passengers.value.length);

// จำนวนผู้เดินทางเปลี่ยน → ตัดจำนวนรายการเสริมแบบ "ต่อคน" ไม่ให้เกินจำนวนคน
// (ประกาศหลัง seatCount เพื่อเลี่ยง temporal dead zone ตอน setup)
watch(seatCount, () => {
  const next = { ...addonQuantities.value };
  let changed = false;
  for (const item of optionalAddons.value) {
    const q = next[item.index];
    if (!q) continue;
    const max = addonMaxQty(item);
    if (q > max) { next[item.index] = max; changed = true; }
  }
  if (changed) addonQuantities.value = next;
});

const selectedAddonItems = computed(() => optionalAddons.value
  .filter((item) => addonQty(item.index) > 0)
  .map((item) => ({ ...item, quantity: addonQty(item.index) })));

const addonLineTotal = (item) => item.price * (item.quantity ?? addonQty(item.index));

const addonsTotal = computed(() => selectedAddonItems.value.reduce((sum, item) => sum + addonLineTotal(item), 0));

const addonPriceTypeLabel = (item) => item.price_type === 'per_person' ? $t('ต่อคน') : $t('ต่อชิ้น');

const selectedRentalItems = computed(() => rentalOptions.value
  .filter((item) => rentalQty(item.index) > 0)
  .map((item) => ({ ...item, quantity: rentalQty(item.index) })));

const rentalLineTotal = (item) => item.price * (item.quantity ?? rentalQty(item.index));

const rentalsTotal = computed(() => selectedRentalItems.value.reduce((sum, item) => sum + rentalLineTotal(item), 0));

const passengerTicketPrice = (p) => {
  // ปักหมุดเอง = ทั้งการจองคิดราคาหมุด (ตอนส่งก็ส่ง pickup_point_id = null ทุกคน)
  // เดิมเช็ค pickup_point_id ก่อน — คนที่เลือกจุด A ไว้แล้วค่อยเปลี่ยนมาปักหมุด
  // ยังค้าง id ของจุด A อยู่ หน้าเว็บจึงโชว์ราคาจุด A ไม่ตรงกับยอดที่เซิร์ฟเวอร์คิดจริง
  // (ลำดับเดียวกับ passengerTicketPrice ใน public/liff/booking.js)
  if (customPickup.value && !selectedPickup.value && !isJoinTrip.value) {
    return customPickupPrice.value + vehicleAdjustment.value;
  }
  // ส่วนต่างของรถบวกท้ายราคาที่ได้ ไม่ทับราคาโซนของจุดขึ้นรถ (ตรงกับ BookingService)
  if (pickupPoints.value.length && p.pickup_point_id) {
    const pt = pickupPoints.value.find(pp => pp.id === p.pickup_point_id);
    if (pt) return Number(pt.price) + vehicleAdjustment.value;
  }
  return effectivePrice.value + vehicleAdjustment.value;
};

const passengersSubtotal = computed(() => {
  if (!pickupPoints.value.length) {
    return (effectivePrice.value + vehicleAdjustment.value) * seatCount.value;
  }
  return passengers.value.reduce((sum, p) => sum + passengerTicketPrice(p), 0);
});

const hasVariedPickupPrices = computed(() => {
  if (!pickupPoints.value.length || passengers.value.length <= 1) return false;
  const prices = passengers.value.map(p => passengerTicketPrice(p));
  return prices.some(price => price !== prices[0]);
});

const subtotalAmount = computed(() => passengersSubtotal.value + tripOptionsTotal.value + addonsTotal.value + rentalsTotal.value);

const discountAmount = computed(() => {
  const promo = promotionData.value;
  if (!promo) return 0;
  // คูปองเช่าอุปกรณ์ฟรี: API ไม่รู้ยอดค่าเช่า ส่งเพดานมาให้คิดเอง (0 = ไม่จำกัด)
  // กติกาเดียวกับ LoyaltyRedemption::discountFor — เดิมโชว์ส่วนลด 0 บาท
  if (promo.coupon_type === 'free_rental') {
    const cap = Number(promo.rental_cap) || 0;
    return cap > 0 ? Math.min(cap, rentalsTotal.value) : rentalsTotal.value;
  }
  const raw = promo.type === 'percent'
    ? subtotalAmount.value * (Number(promo.value) / 100)
    : Number(promo.value);
  return Math.min(Math.max(raw || 0, 0), subtotalAmount.value);
});

// ค่าทำ Border Pass ต่อคน — บวกหลังส่วนลด (ไม่ร่วมส่วนลด) เหมือน BookingService
const borderPassFee = computed(() => (travelDocumentMode.value === 'passport_or_border_pass'
  ? Math.max(0, Number(schedule.value?.trip?.border_pass_fee) || 0)
  : 0));
const borderPassCount = computed(() => passengers.value
  .filter(p => canChooseBorderPass(p) && p.travel_document === 'border_pass').length);
const borderPassTotal = computed(() => borderPassFee.value * borderPassCount.value);

// ค่ารับนอกเขตของทริปรับที่โรงแรม — ต่อการจอง ไม่ร่วมส่วนลด (เหมือน BookingService)
const hotelPickupFee = computed(() => (hotelZone.value?.allowed && !selectedPickup.value && !isJoinTrip.value
  ? Number(hotelZone.value.fee || 0)
  : 0));
const totalAmount = computed(() => Math.max(0, subtotalAmount.value - discountAmount.value) + borderPassTotal.value + hotelPickupFee.value);

async function applyPromotion() {
  if (!promotionInput.value.trim()) return;
  promotionLoading.value = true;
  promotionError.value = '';
  
  try {
    const res = await api.post('/promotions/validate', {
      code: promotionInput.value.trim(),
      trip_id: schedule.value?.trip?.id
    });
    
    if (res.data.valid) {
      promotionData.value = res.data.promotion;
      promotionCode.value = res.data.promotion.code;
      toast.success($t('ใช้โค้ดส่วนลดสำเร็จ'));
    }
  } catch (e) {
    promotionData.value = null;
    promotionCode.value = '';
    promotionError.value = apiErrorMessage(e, $t('โค้ดส่วนลดไม่ถูกต้องหรือหมดอายุแล้ว'));
  } finally {
    promotionLoading.value = false;
  }
}

function removePromotion() {
  promotionInput.value = '';
  promotionCode.value = '';
  promotionData.value = null;
  promotionError.value = '';
}

function selectRegion(pt) {
  selectedPickup.value = pt;
  customPickup.value = null; // เลือกจุดที่กำหนด → ยกเลิกจุดที่ปักเอง
}

function confirmRegion() {
  // จุดของแต่ละคนตามจุดหลักอยู่แล้ว (watch selectedPickup) ไม่ต้องทับซ้ำตรงนี้
  // Move to seat map step (step 1) or passenger step (step 1) — step 0 is region
  if (!hasSeatMap.value) {
    seatsStore.startManualCountdown(
      schedule.value?.trip?.title || $t('กิจกรรม'),
      route.params.scheduleId,
      // ต้องเป็นภูมิภาคเดียวกับใน URL — ใช้ของจุดที่เลือก รีเฟรชแล้ว clearIfMismatch จะล้างฟอร์มทิ้ง
      preselectedRegion,
      passengerCount.value
    );
  }
  step.value = 1;
}

function skipRegionStep() {
  if (hotelPinMissing.value) return; // ทริปรับที่โรงแรมต้องปักหมุดที่พักก่อน
  selectedPickup.value = null;
  if (!hasSeatMap.value) {
    seatsStore.startManualCountdown(
      schedule.value?.trip?.title || $t('กิจกรรม'),
      route.params.scheduleId,
      preselectedRegion,
      passengerCount.value
    );
  }
  step.value = 1;
}

async function lockAndNext() {
  lockingSeats.value = true;
  seatError.value = '';
  try {
    await seatsStore.lockSeats(route.params.scheduleId, seatsStore.selectedSeatIds);
    seatsStore.setActiveBookingInfo({
      tripTitle: schedule.value?.trip?.title || $t('กิจกรรม'),
      scheduleId: route.params.scheduleId,
      region: preselectedRegion,
      step: isTrekking.value ? 2 : 1,
      passengerCount: seatsStore.selectedSeats.length,
      startedAt: Date.now(),
    });
    passengerCount.value = seatsStore.selectedSeats.length;
    step.value = isTrekking.value ? 2 : 1;
    toast.success($t('ล็อคที่นั่ง {join} สำเร็จ', { join: seatsStore.selectedSeatIds.join(', ') }));
  } catch (e) {
    seatError.value = e?.message || $t('ไม่สามารถล็อคที่นั่งได้');
    toast.error(seatError.value);
  } finally {
    lockingSeats.value = false;
  }
}

function scrollToPassenger(index) {
  // การ์ดที่พับไว้ต้องกางก่อน ไม่งั้นเลื่อนไปแล้วไม่เห็นช่องที่ขาด
  if (collapsedTravellers.value[index]) {
    collapsedTravellers.value = { ...collapsedTravellers.value, [index]: false };
  }
  nextTick(() => {
    const card = document.getElementById(`passenger-card-${index}`);
    const target = card?.querySelector('.field-error') || card;
    target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
}

// แถบล่างบนมือถือ: พาไปช่องแรกที่ยังขาด และเปิดไฮไลต์สีแดงให้เห็นว่าขาดตรงไหน
function jumpToMissing() {
  attempted.value = true;
  if (isGift.value) {
    scrollToGift();
    return;
  }
  scrollToPassenger(Math.max(firstInvalidPassenger.value, 0));
}

function scrollToGift() {
  nextTick(() => {
    const card = document.getElementById('gift-card');
    const target = card?.querySelector('.field-error') || card;
    target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
}

function goToSummary() {
  if (isGift.value) {
    if (!isStepValid.value) {
      attempted.value = true;
      toast.error(Object.values(giftErrors.value)[0]);
      scrollToGift();
      return;
    }
    step.value = isTrekking.value ? 3 : 2;
    return;
  }
  if (!isPassengerValid.value) {
    attempted.value = true;
    // กางการ์ดทุกใบที่ยังขาด — คนที่พับไว้จะได้เห็นช่องแดง
    const open = { ...collapsedTravellers.value };
    passengerErrors.value.forEach((e, i) => { if (Object.keys(e).length) open[i] = false; });
    collapsedTravellers.value = open;
    const idx = firstInvalidPassenger.value;
    const firstMsg = Object.values(passengerErrors.value[idx] || {})[0];
    toast.error($t('ผู้เดินทางคนที่ {v}: {v2}', { v: idx + 1, v2: firstMsg || $t('กรุณากรอกข้อมูลให้ครบถ้วน') }));
    scrollToPassenger(idx);
    return;
  }
  step.value = isTrekking.value ? 3 : 2;
}

// ถามหลังจองเสร็จว่าจะเก็บผู้ร่วมเดินทางไว้ใช้รอบหน้าไหม — ข้อมูลบัตร/สุขภาพ
// ของคนอื่น เก็บได้ต่อเมื่อเจ้าของการจองกดยืนยันเท่านั้น ไม่เก็บเงียบ ๆ
// ถามเฉพาะการจองที่มีมากกว่า 1 คน เพราะคนจองเดี่ยวมีปุ่ม "ข้อมูลของฉัน" อยู่แล้ว
async function offerToSaveTravellers(bookingRef) {
  // ของขวัญไม่มีข้อมูลผู้เดินทางให้เก็บ — ผู้รับกรอกเองตอนกดรับ
  if (isGift.value || !authStore.isLoggedIn || passengers.value.length < 2) return;

  const { isConfirmed } = await Swal.fire({
    title: $t('เก็บผู้ร่วมเดินทางไว้ใช้รอบหน้าไหมครับ'),
    text: $t('ครั้งหน้าเลือกจากสมุดได้เลย ไม่ต้องกรอกใหม่ทั้ง {length} คน', { length: passengers.value.length }),
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: $t('เก็บไว้'),
    cancelButtonText: $t('ไม่ต้อง'),
    customClass: {
      popup: 'swal-popup',
      confirmButton: 'swal-btn-confirm',
      cancelButton: 'swal-btn-cancel',
      title: 'swal-title',
      htmlContainer: 'swal-html',
    },
    buttonsStyling: false,
    reverseButtons: true,
  });
  if (!isConfirmed) return;

  try {
    const res = await api.post(`/bookings/${bookingRef}/save-travellers`);
    toast.success(res.data.message || $t('เก็บเข้าสมุดผู้ร่วมเดินทางแล้ว'));
  } catch {
    toast.error($t('เก็บเข้าสมุดไม่สำเร็จ แต่การจองของคุณเรียบร้อยแล้วครับ'));
  }
}

// ผู้เดินทางของการจองแบบของขวัญ — ส่งแค่ชื่อ (รูปทรงเดียวกับแอป) คนแรกคือผู้รับ
// คนที่เหลือเป็นชื่อชั่วคราวจนผู้รับมากรอกเองหลังกดรับ
function giftPassengersPayload(usingCustomPickup) {
  const recipient = giftRecipient.value.trim();
  const pickupId = usingCustomPickup || isJoinTrip.value ? null : giftPickupId.value;
  return passengers.value.map((p, i) => ({
    name: i === 0 ? recipient : $t('ผู้ร่วมทริปของ{recipient} คนที่ {i}', { recipient, i: i + 1 }),
    ...(i === 0 ? { nickname: recipient } : {}),
    pickup_point_id: pickupId,
    option_choice_ids: p.option_choice_ids || [],
  }));
}

async function createBooking() {
  const { isConfirmed } = await Swal.fire({
    title: $t('เงื่อนไขก่อนยืนยันการจอง'),
    html: `
      <div style="text-align:left; font-size:14px; color:#374151; line-height:1.7;">
        <p style="font-weight:700; color:#0f766e; margin-bottom:10px; font-size:15px;">${$t('การสำรองที่นั่ง และการเปลี่ยนแปลง')}</p>
        <ol style="padding-left:18px; margin:0 0 16px 0; display:flex; flex-direction:column; gap:8px;">
          ${bookingTerms().map((rule, i) => `<li>${i + 1}. ${rule}</li>`).join('')}
        </ol>
        <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:10px 14px; margin-bottom:14px; font-size:13px; color:#166534;">
          <strong>${$t('สรุปการจอง:')}</strong> ${isGift.value ? `🎁 ${$t('ของขวัญถึง {name}', { name: escapeHtml(giftRecipient.value.trim()) })} · ` : ''}${$t('จำนวน {n} ท่าน', { n: passengers.value.length })} · ฿${totalAmount.value.toLocaleString()}
        </div>
        <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; user-select:none;">
          <input type="checkbox" id="swal-terms-checkbox" style="margin-top:3px; width:16px; height:16px; accent-color:#0f766e; cursor:pointer; flex-shrink:0;" />
          <span>${$t('ข้าพเจ้าได้อ่านและ<strong>ยอมรับเงื่อนไข</strong>ข้างต้นทุกข้อแล้ว')}</span>
        </label>
        <p style="margin:12px 0 0; font-size:12px; color:#6b7280;">
          ${$t('อ่านฉบับเต็มได้ที่')} <a href="${localePath('/terms')}" target="_blank" rel="noopener" style="color:#0f766e; font-weight:600;">${$t('เงื่อนไขการให้บริการ')}</a>${termsVersion() ? $t(' (ฉบับที่ {termsVersion})', { termsVersion: termsVersion() }) : ''}${isForeign ? '<br>This English translation is provided for convenience; the Thai version prevails.' : ''}
        </p>
      </div>
    `,
    icon: 'info',
    showCancelButton: true,
    confirmButtonText: $t('ยืนยันและชำระเงิน'),

    cancelButtonText: $t('ยกเลิก'),
    customClass: {
      popup: 'swal-popup',
      confirmButton: 'swal-btn-confirm',
      cancelButton: 'swal-btn-cancel',
      title: 'swal-title',
      htmlContainer: 'swal-html',
    },
    buttonsStyling: false,
    reverseButtons: true,
    preConfirm: () => {
      const cb = document.getElementById('swal-terms-checkbox');
      if (!cb || !cb.checked) {
        Swal.showValidationMessage($t('กรุณายอมรับเงื่อนไขก่อนดำเนินการต่อ'));
        return false;
      }
      return true;
    },
  });
  if (!isConfirmed) return;

  bookingLoading.value = true;
  bookingError.value = '';
  try {
    // ปักหมุดจุดรับเอง = ไม่ได้เลือกจุดที่กำหนด แล้วมีหมุด
    const usingCustomPickup = !selectedPickup.value && !!customPickup.value;
    const data = {
      schedule_id: parseInt(route.params.scheduleId),
      // เมื่อปักหมุดเอง ห้ามส่ง region/จุดรับตายตัว ไม่งั้น backend จะจับคู่จุดรับตายตัว
      // แล้วมองข้ามหมุด (useCustomPickup = false) ทำให้ข้อมูลหมุดไม่ถูกบันทึก
      pickup_region: usingCustomPickup ? null : (selectedPickup.value?.region || preselectedRegion || null),
      pickup_point_id: usingCustomPickup ? null : (selectedPickup.value?.id || null),
      vehicle_option_id: selectedVehicleOptionId.value,
      guide_language: guideLanguageOptions.value.length ? (guideLanguage.value || null) : null,
      is_group: isGroup.value,
      group_name: isGroup.value ? groupName.value : null,
      group_notes: isGroup.value ? groupNotes.value : null,
      booking_for: bookingFor.value,
      // หลักฐานว่าลูกค้ากดยอมรับเงื่อนไขในกล่องด้านบนแล้ว — เซิร์ฟเวอร์ประทับ
      // เวลาและเวอร์ชันเงื่อนไขลงใบจอง ไม่ใช่ธงเพื่อความสวยงาม
      accepted_terms: true,
      // ฉบับที่กล่องด้านบนแสดง — แท็บที่เปิดค้างข้ามการ deploy จะเห็นฉบับเก่า
      // เซิร์ฟเวอร์ปฏิเสธแทนการประทับฉบับใหม่ที่ลูกค้าไม่เคยอ่าน
      terms_version: termsVersion() || null,
      consent_channel: 'web',
      passengers: isGift.value ? giftPassengersPayload(usingCustomPickup) : passengers.value.map(p => ({
        title: p.title || null,
        name: joinName(p.first_name, p.last_name) || String(p.name || '').trim(),
        // ช่องแยก — backend ประกอบ name จากสองช่องนี้
        first_name: normalizeName(p.first_name) || null,
        last_name: normalizeName(p.last_name) || null,
        nickname: String(p.nickname || '').trim(),
        // digitsOnly ใช้ได้เฉพาะกับเบอร์ไทย — เบอร์ต่างประเทศมี + นำหน้าที่ตัดทิ้งไม่ได้
        id_card: isThaiTraveller(p) ? digitsOnly(p.id_card) : null,
        name_en: needsPassport(p) ? (joinName(p.first_name_en, p.last_name_en) || String(p.name_en || '').trim()).toUpperCase() : null,
        first_name_en: needsPassport(p) ? normalizeName(p.first_name_en).toUpperCase() || null : null,
        last_name_en: needsPassport(p) ? normalizeName(p.last_name_en).toUpperCase() || null : null,
        nationality: p.nationality || 'TH',
        passport_no: needsPassport(p) && !passportLater(p) ? String(p.passport_no || '').trim().toUpperCase() : null,
        passport_expires_at: collectsPassport.value && needsPassport(p) && !passportLater(p) ? (p.passport_expires_at || null) : null,
        passport_later: passportLater(p),
        travel_document: canChooseBorderPass(p) ? (p.travel_document || null) : null,
        birth_date: p.birth_date || null,
        phone: isThaiTraveller(p) ? digitsOnly(p.phone) : String(p.phone || '').trim(),
        email: p.email ? String(p.email).trim() : null,
        blood_group: p.blood_group || null,
        allergies: String(p.allergies || '').trim(),
        halal_food: p.halal_food,
        health_notes: String(p.health_notes || '').trim(),
        emergency_contact: String(p.emergency_contact || '').trim(),
        emergency_relation: String(p.emergency_relation || '').trim(),
        emergency_phone: isThaiTraveller(p) ? digitsOnly(p.emergency_phone) : String(p.emergency_phone || '').trim(),
        dive_cert_level: p.dive_cert_level || null,
        cert_number: p.cert_number || null,
        weight: p.weight || null,
        // ปักหมุดเองเป็นระดับการจอง — ไม่ผูกจุดรับรายคน ไม่งั้นหน้าสตาฟจะจัดกลุ่มเข้าจุดตายตัว
        pickup_point_id: usingCustomPickup ? null : (p.pickup_point_id || null),
        option_choice_ids: p.option_choice_ids || [],
      })),
    };
    // จุดรับที่ลูกค้าปักหมุดเอง (ส่งเมื่อไม่ได้เลือกจุดที่กำหนด) — รอแอดมินยืนยันราคา
    if (usingCustomPickup) {
      data.custom_pickup_label = customPickup.value.label;
      data.custom_pickup_lat = customPickup.value.lat;
      data.custom_pickup_lng = customPickup.value.lng;
      data.custom_pickup_note = customPickup.value.note;
    }
    // ของขวัญ: ชื่อผู้ให้/ข้อความไปขึ้นการ์ดที่ผู้รับเห็น (BookingResource.gift)
    if (isGift.value) {
      data.is_gift = true;
      data.booking_for = 'self';
      data.gift_from_name = giftFrom.value.trim();
      if (giftMessage.value.trim()) data.gift_message = giftMessage.value.trim();
    }
    if (promotionCode.value) {
      data.promotion_code = promotionCode.value;
    }
    // พาร์ทเนอร์ช่วยขาย — ลิงก์ที่เปิดเข้ามา/รหัสที่พิมพ์ (ดู lib/partnerRef.js)
    const partnerRef = storedPartnerRef();
    if (partnerRef) {
      data.partner_code = partnerRef.code;
      data.partner_source = partnerRef.source;
      if (partnerRef.post) data.partner_post_id = partnerRef.post;
      if (partnerRef.link) data.partner_link = partnerRef.link;
    }
    if (isJoinTrip.value) {
      data.is_join_trip = true;
    }
    if (selectedAddonItems.value.length) {
      data.selected_addons = selectedAddonItems.value.map((item) => ({
        index: item.index,
        quantity: item.quantity,
      }));
    }
    if (selectedRentalItems.value.length) {
      data.selected_rentals = selectedRentalItems.value.map((item) => ({
        index: item.index,
        quantity: item.quantity,
      }));
    }
    if (hasSeatMap.value) data.seat_ids = seatsStore.selectedSeatIds;

    const res = await bookingStore.createBooking(data);
    seatsStore.clearSelection();
    clearFormData();
    toast.success($t('สร้างการจองสำเร็จ! กำลังไปยังหน้าชำระเงิน...'));
    // เอกสารแนบต้องมี booking_ref ก่อน จึงส่งตามหลังการจอง — ผู้เดินทางกลับมา
    // ตามลำดับเดียวกับที่ส่งไป จึงจับคู่กับไฟล์ด้วยลำดับได้
    if (!isGift.value) await uploadBookingDocuments(res.data.booking_ref, res.data.passengers);
    await offerToSaveTravellers(res.data.booking_ref);
    router.push(`/payment/${res.data.booking_ref}`);
  } catch (e) {
    if (e instanceof AlreadyBookedError) return showAlreadyBooked(e.bookingRef);
    bookingError.value = apiErrorMessage(e, $t('ไม่สามารถสร้างการจองได้'));
    toast.error(bookingError.value);
    await refreshTripOptions();
  } finally {
    bookingLoading.value = false;
  }
}

/** การจองก่อนเน็ตหลุดสำเร็จไปแล้ว — ข้อมูลที่แก้ทีหลังไม่ได้อยู่ในใบนั้น ต้องบอก ไม่ใช่พาไปเงียบ ๆ */
async function showAlreadyBooked(ref) {
  const result = await swal.confirm({
    title: $t('จองสำเร็จไปแล้ว'),
    text: $t('การจองก่อนสัญญาณขาดสำเร็จแล้ว เลขที่จอง {ref} ข้อมูลที่แก้หลังจากนั้นยังไม่ได้อยู่ในใบจองนี้ ถ้ากดจองที่หน้านี้อีกครั้งจะเป็นการจองใบใหม่', { ref }),
    icon: 'info',
    confirmText: $t('ดูการจอง'),
    cancelText: $t('อยู่หน้านี้ต่อ'),
  });
  if (!result.isConfirmed) return;
  seatsStore.clearSelection();
  clearFormData();
  router.push(`/payment/${ref}`);
}

function handleExpiry() {
  // Read the minutes BEFORE clearing — clearSelection wipes activeBookingInfo
  const minutes = seatsStore.bookingTotalMinutes;
  seatsStore.clearSelection();
  // เก็บร่างไว้ — คนที่หมดเวลาต้องจองใหม่ ไม่ควรต้องพิมพ์ข้อมูลทุกคนซ้ำ
  clearFormData({ keepDraft: true });

  swal.error(
    $t('หมดเวลาการจองแล้ว!'),
    $t('เวลา {minutes} นาทีสำหรับการจองหมดลงแล้ว ที่นั่งที่ล็อคไว้ถูกปลดล็อคแล้ว กรุณาเริ่มต้นการจองใหม่', { minutes })
  ).then(() => {
    router.push('/trips');
  });
}

onMounted(async () => {
  seatsStore.onExpire(handleExpiry);
  try {
    const res = await api.get(`/schedules/${route.params.scheduleId}`);
    schedule.value = res.data.data;
    if (schedule.value?.is_private) {
      passengerCount.value = Math.max(1, Number(schedule.value.total_seats) || 1);
    }
    // ลิงก์หน้าจองที่ค้างไว้/แชร์ต่อกันมาหลังรถออกแล้ว — บอกตั้งแต่เปิดหน้า
    // ไม่ใช่ให้กรอกข้อมูลจนจบแล้วค่อยโดนเซิร์ฟเวอร์ปฏิเสธ
    if (hasScheduleDeparted(schedule.value)) {
      const slug = schedule.value?.trip?.slug;
      swal.error(
        $t('รอบนี้ออกเดินทางไปแล้ว'),
        $t('รอบนี้ออกเดินทางไปแล้ว ไม่สามารถจองได้ กรุณาเลือกรอบอื่น'),
      ).then(() => router.push(slug ? `/trips/${slug}` : '/trips'));
      return;
    }
    // แอดมินปิดรับจองรอบนี้แล้ว — ลิงก์ตรงมาหน้านี้ยังเปิดได้ เซิร์ฟเวอร์ไม่รับจอง
    if (schedule.value?.status === 'closed') {
      const slug = schedule.value?.trip?.slug;
      swal.error($t('ปิดรับจองแล้ว'), $t('รอบนี้ปิดรับจองแล้ว กรุณาเลือกรอบอื่น'))
        .then(() => router.push(slug ? `/trips/${slug}` : '/trips'));
      return;
    }
    // Reaching this form is the start of checkout. Fired here rather than on
    // submit so the drop-off between "opened the form" and "created a booking"
    // is visible — that gap is the one worth watching.
    beginCheckout({
      trip: schedule.value?.trip,
      scheduleId: route.params.scheduleId,
      seats: passengerCount.value,
      value: totalAmount.value,
    });
    await seatsStore.fetchSeatMap(route.params.scheduleId, selectedVehicleOptionId.value);

    // ตัวเลือกสัญชาติ — ทุกทริป (ลูกค้าต่างชาติจองทริปในประเทศได้)
    loadCountries();

    // จอยทริปที่โควตาเต็มแล้วเปิดโหมดจอยไม่ได้ — ปล่อยให้ลงเอยที่การจองปกติ
    // แล้วเจอปุ่ม "เต็มแล้ว" ดีกว่าให้กรอกฟอร์มจนจบแล้วโดนเซิร์ฟเวอร์ปฏิเสธ
    if (route.query.join_trip == 1
      && schedule.value?.join_trip_enabled
      && !joinTripFull(schedule.value)) {
      isJoinTrip.value = true;
    }

    if (preselectedRegion && pickupPoints.value.length > 0) {
      if (pickupPoints.value.length === 1 || (!isTrekking.value && !selectedPickup.value)) {
        selectedPickup.value = pickupPoints.value[0];
      }
    }

    // หน้าตัวเลือกทัวร์ครึ่งวันเลือก "ไปที่จุดนัดรับ" มา และรอบมีจุดเดียว — เลือกให้เลย
    // ("บริการรับที่โรงแรม" ไม่ต้องทำอะไร ขั้นจุดรับให้ปักหมุดโรงแรมอยู่แล้ว)
    if (route.query.pickup === 'point' && !selectedPickup.value && pickupPoints.value.length === 1) {
      selectedPickup.value = pickupPoints.value[0];
    }

    // รอบรถตู้ที่มีจุดรับจุดเดียวไม่มีขั้นเลือกจุด — เลือกให้เลย แถบสรุปขึ้นชื่อจุดตั้งแต่เลือกที่นั่ง
    if (isVanSchedule.value && !isTrekking.value && !selectedPickup.value && pickupPoints.value.length === 1) {
      selectedPickup.value = pickupPoints.value[0];
    }

    // ── Session isolation: clear stale session from a different schedule/region ──
    const wasMismatch = seatsStore.clearIfMismatch(route.params.scheduleId, preselectedRegion);
    if (wasMismatch) {
      // Also clear the form data for this specific page (prevents stale passenger data)
      clearFormData();
    }

    // Resume countdown first (may have been restored from sessionStorage)
    seatsStore.restoreCountdown();

    // Restore step from session if returning mid-booking
    const hasValidSession = seatsStore.lockExpiry && new Date(seatsStore.lockExpiry) > new Date();
    const isSameSchedule = seatsStore.activeBookingInfo?.scheduleId == route.params.scheduleId;
    const isSameRegion = (seatsStore.activeBookingInfo?.region || null) === (preselectedRegion || null);
    const savedStep = seatsStore.activeBookingInfo?.step;

    let restoredFromSession = false;
    if (hasValidSession && isSameSchedule && isSameRegion) {
      restoredFromSession = true;
      restoreFormData();
      // กดจองส่วนตัวใหม่ด้วยจำนวนคนอื่น = รอบเดิมแต่ที่นั่งเปลี่ยน — ใช้ตัวเลขของรอบเสมอ
      if (isPrivateTour.value) passengerCount.value = Math.max(1, Number(schedule.value.total_seats) || 1);
      if (savedStep != null && savedStep > 0) {
        step.value = savedStep;
      }
      if (hasSeatMap.value && seatsStore.selectedSeats.length > 0) {
        passengerCount.value = seatsStore.selectedSeats.length;
      }
    } else if (!hasSeatMap.value && !isTrekking.value) {
      // For non-seat-map, non-trekking trips (or Join Trip): start countdown immediately on page load
      seatsStore.startManualCountdown(
        schedule.value?.trip?.title || $t('กิจกรรม'),
        route.params.scheduleId,
        isJoinTrip.value ? null : preselectedRegion,
        passengerCount.value
      );
      if (isJoinTrip.value) {
        step.value = 0; // Info Step
      }
    }

    if (!restoredFromSession) {
      loading.value = false; // ให้เห็นหน้าจองอยู่เบื้องหลังก่อนถามเรื่องร่างที่ค้าง
      await offerDraftRestore();
    }
  } catch (e) {
    console.error(e);
    if (!schedule.value) loadError.value = loadErrorKind(e);
  } finally {
    loading.value = false;
  }
});

// ออกจากหน้าระหว่างกำลังส่งการจอง = เซิร์ฟเวอร์อาจสร้างการจองไปแล้วแต่ลูกค้าไม่ได้ไปหน้าจ่ายเงิน
// (ออกจากหน้าตอนอื่นไม่ต้องถาม: ฟอร์มบันทึกร่างทุกครั้งที่พิมพ์ และที่นั่งที่ล็อกไว้มีแถบนับถอยหลังพากลับมา)
function warnWhileSubmitting(event) {
  if (!bookingLoading.value) return;
  event.preventDefault();
  event.returnValue = '';
}
window.addEventListener('beforeunload', warnWhileSubmitting);
onBeforeRouteLeave((to) => {
  if (!bookingLoading.value || to.path.startsWith('/payment/')) return true;
  return window.confirm($t('กำลังส่งการจองอยู่ ถ้าออกตอนนี้อาจไม่ได้ไปหน้าชำระเงิน ออกจากหน้านี้ไหม'));
});

onBeforeUnmount(() => {
  window.removeEventListener('beforeunload', warnWhileSubmitting);
  seatsStore.offExpire(handleExpiry);
  // Do NOT clearSelection here — keep the countdown alive so the global banner
  // continues to show on other pages. It will be cleared on expiry or booking success.
});
</script>

<style>
/*
 * ช่องกรอกในฟอร์มนี้ใช้ text-sm (14px) — ซาฟารีบน iOS จะซูมหน้าจอทุกครั้งที่แตะช่อง
 * ที่ตัวอักษรเล็กกว่า 16px แล้วไม่ซูมกลับ ลูกค้ากรอกไปซูมไป ต้องถ่างจอกลับเองทุกช่อง
 * บนจอเล็กจึงบังคับ 16px (ไม่ scoped เพื่อครอบคอมโพเนนต์ลูกในหน้านี้ด้วย)
 */
/*
 * ชุดฟอร์มของขั้นกรอกข้อมูล (bk-*) — แบนราบ ขอบบาง ช่องสูง 44px เท่ากันทุกช่อง
 * ไม่ scoped เพราะต้องครอบปุ่ม/ช่องในคอมโพเนนต์ลูกของหน้านี้ด้วย
 */
.booking-page .bk-card {
  background: #fff;
  border: 1px solid #eef0f2;
  border-radius: 1.25rem;
  padding: 1.125rem;
}
@media (min-width: 640px) {
  .booking-page .bk-card { padding: 1.5rem; }
}
.booking-page .bk-title { font-size: 1.125rem; line-height: 1.35; font-weight: 800; color: #111827; }
@media (min-width: 768px) {
  .booking-page .bk-title { font-size: 1.25rem; }
}
.booking-page .bk-sub { margin-top: 0.25rem; font-size: 0.8125rem; color: #6b7280; line-height: 1.5; }
.booking-page .bk-section-title { display: flex; align-items: center; gap: 0.5rem; font-size: 0.9375rem; font-weight: 800; color: #111827; }
.booking-page .bk-group-title {
  display: flex; align-items: center; gap: 0.375rem;
  margin: 1.5rem 0 0.875rem; padding-top: 1.25rem; border-top: 1px dashed #e5e7eb;
  font-size: 0.8125rem; font-weight: 800; color: var(--color-accent-mid);
}
.booking-page .bk-traveller__body > .bk-group-title:first-child,
.booking-page .bk-traveller__body > div:first-child + .bk-group-title { margin-top: 0.5rem; }
.booking-page .bk-label { display: block; margin-bottom: 0.375rem; font-size: 0.8125rem; font-weight: 700; color: #374151; }
.booking-page .bk-req { color: #ef4444; }
.booking-page .bk-hint { font-size: 0.75rem; color: #6b7280; line-height: 1.5; }
.booking-page .bk-error {
  display: flex; align-items: center; gap: 0.25rem; margin-top: 0.375rem;
  font-size: 0.75rem; font-weight: 700; color: #ef4444;
}

.booking-page .bk-input {
  display: block; width: 100%; min-height: 2.75rem;
  padding: 0.625rem 0.875rem;
  font-size: 0.875rem; color: #111827;
  background: #fff; border: 1px solid #e2e5e9; border-radius: 0.75rem;
  outline: none; transition: border-color .15s, box-shadow .15s, background-color .15s;
}
.booking-page .bk-input::placeholder { color: #9ca3af; }
.booking-page .bk-input:hover { border-color: #cfd4da; }
.booking-page .bk-input:focus {
  border-color: var(--color-accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--color-accent) 14%, transparent);
}
.booking-page .bk-input.is-invalid { border-color: #fca5a5; background: #fffafa; }
.booking-page .bk-input.is-invalid:focus { border-color: #ef4444; box-shadow: 0 0 0 3px rgba(239, 68, 68, .12); }
.booking-page .bk-select {
  appearance: none; padding-right: 2.25rem; cursor: pointer;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%239ca3af' stroke-width='2.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
  background-repeat: no-repeat; background-position: right 0.75rem center;
}
.booking-page .bk-select:invalid, .booking-page .bk-select option[value=''] { color: #9ca3af; }
.booking-page .bk-select option { color: #111827; }
.booking-page .bk-textarea { min-height: 4.5rem; resize: vertical; line-height: 1.55; }

.booking-page .bk-static {
  display: flex; align-items: center; gap: 0.5rem; min-height: 2.75rem;
  padding: 0.5rem 0.875rem; font-size: 0.875rem;
  background: #f8f9fa; border: 1px solid #eef0f2; border-radius: 0.75rem; min-width: 0;
}

/* segmented: ปุ่มเลือกค่าเดียว ใช้แทน select สั้น ๆ (คำนำหน้า กรุ๊ปเลือด ฮาลาล) */
.booking-page .bk-seg {
  display: grid; gap: 0.25rem; padding: 0.25rem;
  background: #f3f4f6; border-radius: 0.875rem;
}
.booking-page .bk-seg--2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.booking-page .bk-seg--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.booking-page .bk-seg--4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
.booking-page .bk-seg-btn {
  display: flex; align-items: center; justify-content: center; gap: 0.375rem; min-width: 0;
  min-height: 2.5rem; padding: 0.5rem 0.625rem; border-radius: 0.625rem;
  font-size: 0.8125rem; font-weight: 700; color: #4b5563;
  transition: background-color .15s, color .15s, box-shadow .15s;
}
.booking-page .bk-seg-btn:hover { color: #111827; }
.booking-page .bk-seg-btn.is-active {
  background: #fff; color: var(--color-accent-mid);
  box-shadow: 0 0 0 1px color-mix(in srgb, var(--color-accent) 35%, transparent);
}
.booking-page .bk-seg-btn--sm { min-height: 2.25rem; }
.booking-page .bk-seg-btn.is-invalid:not(.is-active) { color: #ef4444; }
.booking-page .bk-seg:has(.bk-seg-btn.is-invalid:not(.is-active)):not(:has(.is-active)) { background: #fef2f2; box-shadow: inset 0 0 0 1px #fecaca; }

/* chip: ตัวเลือกแบบกดได้หลายแบบ / ปุ่มกรอกเร็ว */
.booking-page .bk-chip {
  display: inline-flex; align-items: center; gap: 0.375rem;
  min-height: 2.25rem; padding: 0.375rem 0.75rem;
  font-size: 0.8125rem; font-weight: 700; color: #374151;
  background: #fff; border: 1px solid #e2e5e9; border-radius: 0.75rem;
  transition: border-color .15s, background-color .15s, color .15s;
}
.booking-page .bk-chip:hover { border-color: color-mix(in srgb, var(--color-accent) 45%, transparent); color: var(--color-accent); }
.booking-page .bk-chip:active { transform: scale(.98); }
.booking-page .bk-chip.is-active { border-color: var(--color-accent); background: var(--color-accent-tint); color: var(--color-accent-mid); }
.booking-page .bk-chip--sm { min-height: 2rem; padding: 0.25rem 0.625rem; font-size: 0.75rem; background: #f8f9fa; }
.booking-page .bk-chip--xs { min-height: 1.625rem; padding: 0.125rem 0.625rem; font-size: 0.6875rem; background: #f8f9fa; }

.booking-page .bk-stepper {
  display: flex; align-items: center; gap: 0.25rem; min-height: 2.75rem; padding: 0.25rem;
  background: #fff; border: 1px solid #e2e5e9; border-radius: 0.75rem;
}
.booking-page .bk-stepper button {
  width: 2.25rem; height: 2.25rem; border-radius: 0.5rem;
  display: flex; align-items: center; justify-content: center;
  color: var(--color-accent); background: var(--color-accent-tint); transition: opacity .15s, background-color .15s;
}
.booking-page .bk-stepper button:disabled { opacity: .35; cursor: not-allowed; }

.booking-page .bk-switch {
  appearance: none; flex-shrink: 0; width: 2.75rem; height: 1.625rem; border-radius: 999px;
  background: #d1d5db; position: relative; cursor: pointer; transition: background-color .2s;
}
.booking-page .bk-switch::after {
  content: ''; position: absolute; top: 3px; left: 3px; width: 1.25rem; height: 1.25rem;
  border-radius: 999px; background: #fff; transition: transform .2s;
}
.booking-page .bk-switch:checked { background: var(--color-accent); }
.booking-page .bk-switch:checked::after { transform: translateX(1.125rem); }
.booking-page .bk-switch:focus-visible { outline: 3px solid color-mix(in srgb, var(--color-accent) 30%, transparent); outline-offset: 2px; }
.booking-page .bk-check { width: 1.125rem; height: 1.125rem; flex-shrink: 0; accent-color: var(--color-accent); cursor: pointer; }

.booking-page .bk-progress { height: 6px; border-radius: 999px; background: #eef0f2; overflow: hidden; }
.booking-page .bk-progress > span { display: block; height: 100%; border-radius: inherit; background: var(--color-accent); transition: width .4s ease; }

.booking-page .bk-notice {
  display: flex; align-items: flex-start; gap: 0.75rem;
  padding: 0.875rem 1rem; border-radius: 1rem; font-size: 0.8125rem; line-height: 1.5; border: 1px solid;
}
.booking-page .bk-notice--sky { background: #f0f9ff; border-color: #e0f2fe; }
.booking-page .bk-notice--amber { background: #fffbeb; border-color: #fde68a; }
.booking-page .bk-notice--red { background: #fef2f2; border-color: #fecaca; }

/* การ์ดผู้เดินทาง: หัวการ์ดกดพับได้ ขอบเขียวเมื่อกรอกครบ แดงเมื่อขาดหลังกดถัดไป */
.booking-page .bk-traveller { padding: 0; overflow: hidden; scroll-margin-top: 6rem; transition: border-color .2s; }
.booking-page .bk-traveller.is-done { border-color: color-mix(in srgb, var(--color-accent) 30%, transparent); }
.booking-page .bk-traveller.is-invalid { border-color: #fecaca; }
.booking-page .bk-traveller__head {
  width: 100%; display: flex; align-items: center; gap: 0.75rem;
  padding: 0.875rem 1.125rem; text-align: left;
}
@media (min-width: 640px) {
  .booking-page .bk-traveller__head { padding: 1rem 1.5rem; }
}
.booking-page .bk-traveller__head:hover { background: #fafbfb; }
.booking-page .bk-traveller__badge {
  width: 2.25rem; height: 2.25rem; border-radius: 0.75rem; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center;
  font-size: 0.875rem; font-weight: 800; color: #4b5563; background: #f3f4f6;
}
.booking-page .bk-traveller.is-done .bk-traveller__badge { background: var(--color-accent); color: #fff; }
.booking-page .bk-traveller__body { padding: 0.25rem 1.125rem 1.25rem; border-top: 1px solid #f3f4f6; padding-top: 1.125rem; }
@media (min-width: 640px) {
  .booking-page .bk-traveller__body { padding: 1.25rem 1.5rem 1.5rem; }
}
.booking-page .bk-seat-pill {
  display: inline-flex; align-items: center; gap: 0.25rem; flex-shrink: 0;
  padding: 0.25rem 0.5rem; border-radius: 0.5rem;
  font-size: 0.75rem; font-weight: 800; color: var(--color-accent-mid); background: var(--color-accent-tint);
}
.booking-page .bk-next-btn {
  display: inline-flex; align-items: center; gap: 0.375rem;
  padding: 0.5rem 0.875rem; border-radius: 0.75rem;
  font-size: 0.8125rem; font-weight: 700; color: var(--color-accent-mid); background: var(--color-accent-tint);
  transition: background-color .15s;
}
.booking-page .bk-next-btn:hover { background: color-mix(in srgb, var(--color-accent) 16%, white); }

.booking-page .bk-btn {
  display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem;
  min-height: 3rem; padding: 0.75rem 1.5rem; border-radius: 0.875rem;
  font-size: 0.9375rem; font-weight: 700; transition: background-color .15s, border-color .15s, transform .1s;
}
.booking-page .bk-btn:active { transform: scale(.98); }
.booking-page .bk-btn--primary { background: var(--color-accent); color: #fff; }
.booking-page .bk-btn--primary:hover { background: var(--color-accent-mid); }
.booking-page .bk-btn--ghost { background: #fff; color: #374151; border: 1px solid #e2e5e9; }
.booking-page .bk-btn--ghost:hover { background: #f9fafb; }
@media (max-width: 639px) {
  .booking-page .bk-btn { width: 100%; }
}

/* ตัวอย่างการ์ดของขวัญ */
.booking-page .gift-preview {
  position: relative; overflow: hidden;
  padding: 1.125rem 1.25rem 1.25rem; border-radius: 1.25rem;
  background: linear-gradient(140deg, var(--color-accent-mid) 0%, var(--color-accent) 60%, var(--color-accent-light) 130%);
}
.booking-page .gift-preview__ribbon {
  position: absolute; right: -0.5rem; bottom: -0.75rem;
  font-size: 6.5rem; color: rgba(255, 255, 255, .12); pointer-events: none;
}

@media (max-width: 639px) {
  .booking-page input:not([type='checkbox']):not([type='radio']):not([type='file']),
  .booking-page select,
  .booking-page textarea {
    font-size: 16px;
  }
}
</style>
