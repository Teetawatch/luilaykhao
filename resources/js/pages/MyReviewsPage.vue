<template>
  <div class="min-h-screen bg-[var(--color-sand)] pb-16 sm:pb-32">
    <PageHeader
      :title="$t('รีวิวของฉัน')"
      :subtitle="$t('แบ่งปันประสบการณ์การเดินทางของคุณ')"
      :crumbs="[{ to: '/profile', label: $t('บัญชีของฉัน') }]"
      container="max-w-3xl px-4 sm:px-6"
    />
    <div class="max-w-3xl mx-auto px-4 sm:px-6 pt-6 sm:pt-8">

      <!-- Write Review Modal -->
      <div v-if="showModal" v-dialog="closeModal" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 transition-all pr-4 sm:pr-6 md:pr-0">
        <div class="bg-white rounded-[24px] w-full max-w-lg p-6 sm:p-8 relative">
          <h2 class="text-xl font-bold text-[#1a1c1c] mb-2" style="font-family:'DB Heavent', sans-serif;">
            {{ editingReview ? $t('แก้ไขรีวิว') : $t('เขียนรีวิว') }}
          </h2>
          <p class="text-[15px] text-[var(--color-text-muted)] mb-6 line-clamp-2" style="font-family:'DB Heavent', sans-serif;">
            {{ editingReview ? editingReview.trip_title : pendingBooking?.schedule?.trip?.title }}
          </p>

          <!-- Star Rating -->
          <div class="mb-6 bg-[var(--color-sand)] p-4 rounded-[16px] border border-[var(--color-sand-dark)] flex flex-col items-center">
            <p class="text-sm font-bold text-[#1a1c1c] mb-3" style="font-family:'DB Heavent', sans-serif;">{{ $t('ให้คะแนนประสบการณ์ของคุณ') }}</p>
            <div class="flex gap-2">
              <button
                v-for="s in 5"
                :key="s"
                @click="form.rating = s"
                class="transition-transform hover:scale-110 focus:outline-none"
                :class="s <= form.rating ? 'text-[#F59E0B]' : 'text-[#D1D5DB]'">
                <span class="material-symbols-rounded text-4xl" :style="s <= form.rating ? 'font-variation-settings:\'FILL\' 1;' : 'font-variation-settings:\'FILL\' 0;'">star</span>
              </button>
            </div>
            <p class="text-sm font-bold mt-3 transition-colors" :class="form.rating ? 'text-[var(--color-accent)]' : 'text-[#A0B0B0]'" style="font-family:'DB Heavent', sans-serif;">
              {{ ratingLabels[form.rating] }}
            </p>
          </div>

          <!-- Comment -->
          <div class="mb-5">
            <label class="text-sm font-bold text-[#1a1c1c] mb-2 block" style="font-family:'DB Heavent', sans-serif;"> {{ $t('ความคิดเห็น') }} </label>
            <textarea
              v-model="form.comment"
              rows="4"
              :placeholder="$t('เล่าประสบการณ์การเดินทางของคุณ...')"
              class="w-full border border-[var(--color-sand-dark)] bg-[var(--color-sand)] rounded-[16px] px-4 py-3 text-[15px] text-[#1a1c1c] resize-none focus:outline-none focus:bg-white focus:border-[var(--color-accent)] focus:ring-4 focus:ring-[var(--color-accent)]/10 transition-all font-heavent"
              style="font-family:'DB Heavent', sans-serif;"></textarea>
          </div>

          <!-- Image Upload -->
          <div class="mb-6 sm:mb-8">
            <label class="text-sm font-bold text-[#1a1c1c] mb-3 flex items-center justify-between" style="font-family:'DB Heavent', sans-serif;">
              <span>{{ $t('สมุดภาพ (สูงสุด 5 รูป)') }}</span>
              <span class="text-xs font-normal text-[#889696]">{{ $t('{imagesCount}/5 รูป', { imagesCount: form.images.length }) }}</span>
            </label>
            <div class="flex flex-wrap gap-3 mb-2">
              <div
                v-for="(img, i) in form.images"
                :key="i"
                class="relative w-[72px] h-[72px] rounded-[12px] overflow-hidden border border-[var(--color-sand-dark)] group z-0">
                <img :src="img" class="w-full h-full object-cover transition-transform group-hover:scale-105" />
                <button
                  @click="form.images.splice(i, 1)"
                  class="absolute top-1 right-1 bg-black/60 text-white rounded-full w-6 h-6 flex items-center justify-center opacity-80 hover:opacity-100 hover:bg-black transition-all">
                  <span class="material-symbols-rounded text-[16px]">close</span>
                </button>
              </div>
              <label
                v-if="form.images.length < 5"
                class="w-[72px] h-[72px] border-2 border-dashed border-[#A0B0B0] bg-[var(--color-sand)] rounded-[12px] flex items-center justify-center cursor-pointer hover:border-[var(--color-accent)] hover:bg-[#E3F2F2] transition-colors group">
                <span class="material-symbols-rounded text-[#A0B0B0] group-hover:text-[var(--color-accent)] text-[28px]">add_photo_alternate</span>
                <input type="file" accept="image/*" class="hidden" @change="handleImageUpload" :disabled="uploading" />
              </label>
            </div>
            <p v-if="uploading" class="text-[13px] font-bold text-[var(--color-accent)] animate-pulse flex items-center gap-1.5 mt-2" style="font-family:'DB Heavent', sans-serif;">
               <span class="material-symbols-rounded text-[16px] animate-spin">progress_activity</span>{{ $t('กำลังอัปโหลด...') }} </p>
          </div>

          <div class="flex gap-3">
            <button
              @click="closeModal"
              class="flex-1 bg-white text-[var(--color-text-muted)] border border-[var(--color-sand-dark)] py-3.5 rounded-[16px] font-bold text-[15px] hover:bg-[#F9FAFA] transition-all"
              style="font-family:'DB Heavent', sans-serif;"> {{ $t('ยกเลิก') }} </button>
            <button
              @click="submitReview"
              :disabled="!form.rating || submitting"
              class="flex-1 bg-[var(--color-accent)] text-white py-3.5 rounded-[16px] font-bold text-[15px] disabled:opacity-50 disabled:cursor-not-allowed hover:bg-[var(--color-accent-mid)] transition-all shadow-sm/20 flex justify-center items-center gap-2"
              style="font-family:'DB Heavent', sans-serif;">
              <span v-if="submitting" class="material-symbols-rounded text-[20px] animate-spin border-0">progress_activity</span>
              {{ submitting ? $t('กำลังบันทึก...') : (editingReview ? $t('บันทึก') : $t('ส่งรีวิว')) }}
            </button>
          </div>
        </div>
      </div>

      <!-- Loading -->
      <div v-if="loading" class="flex flex-col items-center justify-center py-14 sm:py-24 space-y-4">
        <div class="w-10 h-10 border-4 border-[var(--color-accent)]/20 border-t-[var(--color-accent)] rounded-full animate-spin"></div>
        <p class="text-[var(--color-text-muted)] font-medium animate-pulse text-sm" style="font-family: 'DB Heavent', sans-serif;">{{ $t('กำลังโหลดข้อมูลรีวิว...') }}</p>
      </div>

      <template v-else>
        <!-- Pending Reviews -->
        <div v-if="pendingBookings.length > 0" class="mb-7 sm:mb-10">
          <h2 class="text-xl font-bold text-[#1a1c1c] mb-4 flex items-center gap-2" style="font-family:'DB Heavent', sans-serif;">
            <span class="material-symbols-rounded text-[#D97706]">pending_actions</span> {{ $t('รอการรีวิว ({pendingBookingsCount})', { pendingBookingsCount: pendingBookings.length }) }} </h2>
          <div class="space-y-4">
            <div
              v-for="b in pendingBookings"
              :key="b.id"
              class="bg-white rounded-[0.875rem] p-5 flex flex-col sm:flex-row items-start sm:items-center gap-4 border border-[var(--color-sand-dark)] transition-all">
              <div class="flex items-center gap-4 w-full sm:w-auto flex-1 min-w-0">
                <img
                  v-if="b.schedule?.trip?.thumbnail_image || b.schedule?.trip?.cover_image"
                  :src="b.schedule.trip.thumbnail_image || b.schedule.trip.cover_image"
                  class="w-[72px] h-[72px] rounded-[16px] object-cover shrink-0 border border-[var(--color-sand-dark)]" />
                <div v-else class="w-[72px] h-[72px] rounded-[16px] bg-[var(--color-sand)] flex justify-center items-center shrink-0 border border-[var(--color-sand-dark)]">
                   <span class="material-symbols-rounded text-[#A0B0B0] text-3xl">image_not_supported</span>
                </div>
                <div class="flex-1 min-w-0 pr-4">
                  <p class="font-bold text-[15px] text-[#1a1c1c] line-clamp-2" style="font-family:'DB Heavent', sans-serif;">
                    {{ b.schedule?.trip?.title }}
                  </p>
                  <p class="text-[13px] text-[var(--color-text-muted)] mt-1 flex items-center gap-1.5" style="font-family:'DB Heavent', sans-serif;">
                    <span class="material-symbols-rounded text-[16px] text-[#A0B0B0]">calendar_month</span>
                    {{ formatDate(b.schedule?.departure_date) }}
                  </p>
                </div>
              </div>
              <button
                @click="openWriteReview(b)"
                class="w-full sm:w-auto shrink-0 bg-white border-2 border-[var(--color-accent)] text-[var(--color-accent)] px-5 py-2.5 rounded-[12px] text-sm font-bold hover:bg-[#E3F2F2] transition-colors flex items-center justify-center gap-1.5"
                style="font-family:'DB Heavent', sans-serif;">
                <span class="material-symbols-rounded text-[18px]">edit_square</span> {{ $t('เขียนรีวิว') }} </button>
            </div>
          </div>
        </div>

        <!-- My Reviews -->
        <div>
          <h2 class="text-xl font-bold text-[#1a1c1c] mb-4 flex items-center gap-2" style="font-family:'DB Heavent', sans-serif;">
            <span class="material-symbols-rounded text-[var(--color-accent)]">reviews</span> {{ $t('รีวิวที่เขียนแล้ว ({myReviewsCount})', { myReviewsCount: myReviews.length }) }} </h2>

           <div v-if="myReviews.length === 0 && pendingBookings.length === 0" class="text-center py-12 sm:py-20 bg-white rounded-[0.875rem] border border-[var(--color-sand-dark)] flex flex-col items-center justify-center">
             <div class="w-20 h-20 bg-[var(--color-sand)] rounded-full flex items-center justify-center mb-5">
               <span class="material-symbols-rounded text-4xl text-[#A0B0B0]">rate_review</span>
             </div>
             <h3 class="text-lg font-bold text-[#1a1c1c] mb-2" style="font-family:'DB Heavent', sans-serif;">{{ $t('คุณยังไม่ได้เขียนรีวิว') }}</h3>
             <p class="text-[var(--color-text-muted)] text-sm mb-6 max-w-sm mx-auto" style="font-family:'DB Heavent', sans-serif;"> {{ $t('เมื่อคุณเดินทางร่วมกับเราเสร็จสิ้น คุณจะสามารถเขียนรีวิวบอกเล่าเรื่องราวความประทับใจได้ที่นี่') }} </p>
             <router-link to="/my-bookings"
                class="inline-flex items-center gap-2 bg-[var(--color-accent)] text-white px-6 py-3 rounded-full font-bold text-sm hover:bg-[var(--color-accent-mid)] transition-all"
                style="font-family:'DB Heavent', sans-serif;"> {{ $t('ไปดูการจองของฉัน') }} <span class="material-symbols-rounded text-[20px]">arrow_forward</span>
             </router-link>
           </div>

          <div class="space-y-4">
            <div
              v-for="r in myReviews"
              :key="r.id"
              class="bg-white rounded-[0.875rem] p-5 md:p-6 border border-[var(--color-sand-dark)] hover:border-[var(--color-accent)]/30 transition-all">
              
              <div class="flex flex-col sm:flex-row justify-between items-start gap-4 mb-4">
                <div class="flex-1 min-w-0">
                  <p class="font-bold text-[16px] text-[#1a1c1c] mb-1.5" style="font-family:'DB Heavent', sans-serif;">{{ r.trip_title }}</p>
                  <div class="flex gap-1 items-center">
                    <span v-for="s in 5" :key="s" class="material-symbols-rounded text-[20px]" :class="s <= r.rating ? 'text-[#F59E0B]' : 'text-[#D1D5DB]'" :style="s <= r.rating ? 'font-variation-settings:\'FILL\' 1;' : 'font-variation-settings:\'FILL\' 0;'">star</span>
                  </div>
                  <!-- โหมดอนุมัติรีวิว: ส่งแล้วแต่ยังไม่ขึ้นหน้าทริป -->
                  <span v-if="r.awaiting_approval"
                    class="inline-flex items-center gap-1 mt-2 px-2.5 py-1 rounded-full bg-[#FDF3DC] text-[#8A5A00] text-[13px] font-semibold"
                    style="font-family:'DB Heavent', sans-serif;">
                    <span class="material-symbols-rounded text-[16px]">schedule</span>
                    {{ $t('รอทีมงานตรวจก่อนแสดงบนหน้าทริป') }}
                  </span>
                </div>
                <div class="flex gap-2 shrink-0 bg-[var(--color-sand)] p-1 rounded-[12px] border border-[var(--color-sand-dark)]">
                  <button @click="openEditReview(r)" class="flex items-center justify-center p-1.5 text-[var(--color-accent)] hover:bg-white rounded-[8px] transition-colors" :title="$t('แก้ไข')">
                    <span class="material-symbols-rounded text-[20px]">edit</span>
                  </button>
                  <button @click="deleteReview(r.id)" class="flex items-center justify-center p-1.5 text-[#DC2626] hover:bg-[#FEF2F2] rounded-[8px] transition-colors" :title="$t('ลบ')">
                    <span class="material-symbols-rounded text-[20px]">delete</span>
                  </button>
                </div>
              </div>

              <p v-if="r.comment" class="text-[15px] text-[var(--color-text-muted)] mb-4 leading-relaxed whitespace-pre-wrap" style="font-family:'DB Heavent', sans-serif;">{{ r.comment }}</p>

              <!-- Review Images -->
              <div v-if="r.images?.length" class="flex gap-2.5 mb-4 flex-wrap">
                <img v-for="(img, i) in r.images" :key="i" :src="img"
                  class="w-[84px] h-[84px] rounded-[16px] object-cover border border-[var(--color-sand-dark)] cursor-pointer hover:opacity-90 transition-opacity" />
              </div>

              <!-- Admin Reply -->
              <div v-if="r.admin_reply" class="bg-[var(--color-sand)] rounded-[16px] p-4 border border-[var(--color-sand-dark)] mt-2 relative overflow-hidden">
                <div class="absolute left-0 top-0 bottom-0 w-1 bg-[var(--color-accent)]"></div>
                <div class="flex items-center gap-1.5 mb-1.5">
                  <span class="material-symbols-rounded text-[18px] text-[var(--color-accent)]">forum</span>
                  <p class="text-[13px] font-bold text-[var(--color-accent)]" style="font-family:'DB Heavent', sans-serif;"> {{ $t('ตอบกลับโดยทีมงาน') }} </p>
                </div>
                <p class="text-[14px] text-[#1a1c1c] leading-relaxed whitespace-pre-wrap" style="font-family:'DB Heavent', sans-serif;">{{ r.admin_reply }}</p>
              </div>

              <div class="flex items-center gap-1.5 mt-4 pt-4 border-t border-[#F4F7F6]">
                 <span class="material-symbols-rounded text-[#A0B0B0] text-[16px]">schedule</span>
                 <p class="text-[12px] font-bold text-[#889696] uppercase" style="font-family:'DB Heavent', sans-serif;">
                   {{ formatDate(r.created_at) }}
                 </p>
              </div>

            </div>
          </div>
        </div>
      </template>

    </div>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import PageHeader from '../components/PageHeader.vue';
import { ref, onMounted } from 'vue';
import api from '../lib/axios';
import { useBookingStore } from '../stores/booking';
import { apiErrorMessage } from '../lib/apiError';
import { thaiLong as formatDate } from '../lib/thaiDate';

const bookingStore = useBookingStore();

const loading = ref(true);
const myReviews = ref([]);
const pendingBookings = ref([]);
const showModal = ref(false);
const submitting = ref(false);
const uploading = ref(false);
const editingReview = ref(null);
const pendingBooking = ref(null);

const form = ref({ rating: 0, comment: '', images: [] });

const ratingLabels = {
  0: $t('เลือกคะแนน'),
  1: $t('แย่มาก'),
  2: $t('แย่'),
  3: $t('พอใช้'),
  4: $t('ดี'),
  5: $t('ยอดเยี่ยม'),
};

async function loadData() {
  loading.value = true;
  try {
    await bookingStore.fetchMyBookings();
    const reviewsRes = await api.get('/reviews/my');
    myReviews.value = reviewsRes.data.data;

    const reviewedBookingIds = new Set(myReviews.value.map(r => r.booking_id));
    pendingBookings.value = bookingStore.bookings.filter(
      b => b.status === 'confirmed' && !reviewedBookingIds.has(b.id) && isBookingReviewAvailable(b)
    );
  } finally {
    loading.value = false;
  }
}

function isBookingReviewAvailable(booking) {
  if (typeof booking.can_review === 'boolean') {
    return booking.can_review;
  }

  const availableAt = booking.schedule?.review_available_at || getReviewAvailableAt(booking.schedule);
  return availableAt ? Date.now() >= new Date(availableAt).getTime() : false;
}

function getReviewAvailableAt(schedule) {
  const date = schedule?.return_date || schedule?.departure_date;
  if (!date) return null;

  return `${date}T20:00:00+07:00`;
}

function openWriteReview(booking) {
  if (!isBookingReviewAvailable(booking)) {
    alert($t('สามารถรีวิวได้หลังจบทริปวันสุดท้าย เวลา 20:00 น. เป็นต้นไป'));
    return;
  }

  editingReview.value = null;
  pendingBooking.value = booking;
  form.value = { rating: 0, comment: '', images: [] };
  showModal.value = true;
}

function openEditReview(review) {
  editingReview.value = review;
  pendingBooking.value = null;
  form.value = { rating: review.rating, comment: review.comment || '', images: [...(review.images || [])] };
  showModal.value = true;
}

function closeModal() {
  showModal.value = false;
  editingReview.value = null;
  pendingBooking.value = null;
}

async function handleImageUpload(e) {
  const file = e.target.files[0];
  if (!file) return;
  uploading.value = true;
  try {
    const fd = new FormData();
    fd.append('image', file);
    const res = await api.post('/reviews/upload-image', fd);
    form.value.images.push(res.data.data.url);
  } catch {
    alert($t('อัปโหลดรูปไม่สำเร็จ'));
  } finally {
    uploading.value = false;
  }
}

async function submitReview() {
  if (!form.value.rating) return;
  submitting.value = true;
  try {
    if (editingReview.value) {
      await api.put(`/reviews/${editingReview.value.id}`, {
        rating: form.value.rating,
        comment: form.value.comment,
        images: form.value.images,
      });
    } else {
      await api.post('/reviews', {
        booking_id: pendingBooking.value.id,
        rating: form.value.rating,
        comment: form.value.comment,
        images: form.value.images,
      });
    }
    closeModal();
    await loadData();
  } catch (e) {
    alert(apiErrorMessage(e, $t('บันทึกไม่สำเร็จ')));
  } finally {
    submitting.value = false;
  }
}

async function deleteReview(id) {
  if (!confirm($t('ต้องการลบรีวิวนี้หรือไม่?'))) return;
  try {
    await api.delete(`/reviews/${id}`);
    await loadData();
  } catch {
    alert($t('ลบไม่สำเร็จ'));
  }
}

onMounted(loadData);
</script>
