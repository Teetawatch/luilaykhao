<template>
  <!--
    เขียนโพสต์ลงฟีดนักเดินทาง (ปุ่ม "+") — เดสก์ท็อปเป็นกล่องกลางจอ มือถือเป็นแผ่นจากด้านล่าง
    ไม่รู้ทริป (ฟีดรวม) → เลือกทริปที่เคยไปจาก me/trip-posts/trips ก่อน แล้วค่อยเขียน
    สองแบบเหมือนแอป: รูปจากทริป (≤ 6 รูป + แคปชัน) และเรื่องเล่า (หัวข้อ + ย่อหน้าสลับรูป ≤ 20 รูป)
  -->
  <Teleport to="body">
    <Transition name="tpc">
      <div v-if="open" class="fixed inset-0 z-[130] flex items-end sm:items-center justify-center" role="dialog" aria-modal="true">
        <div class="absolute inset-0 bg-black/45" @click="requestClose"></div>

        <div class="tpc-panel relative bg-white w-full sm:max-w-[640px] rounded-t-[1.75rem] sm:rounded-[1.75rem] max-h-[92vh] flex flex-col overflow-hidden">
          <!-- หัว -->
          <div class="flex items-center gap-3 px-5 sm:px-7 pt-5 sm:pt-6 pb-3 border-b border-[#EEF2F2]">
            <button
              v-if="step === 'compose' && !slug"
              type="button"
              class="tpc-icon-btn"
              :aria-label="$t('เลือกทริปใหม่')"
              :disabled="posting"
              @click="backToPicker"
            >
              <span class="material-symbols-rounded text-[24px]">arrow_back</span>
            </button>
            <div class="flex-1 min-w-0">
              <h2 class="text-[18px] sm:text-[20px] font-bold text-[#1a1c1c] leading-snug">
                {{ step === 'pick' ? $t('เล่าทริปไหนดี') : (story ? $t('เขียนเรื่องเล่า') : $t('โพสต์รูปจากทริป')) }}
              </h2>
              <p v-if="step === 'compose' && trip" class="text-[13px] font-bold text-[var(--color-accent)] truncate">{{ trip.title }}</p>
              <p v-else class="text-[13px] text-[var(--color-text-muted)]">{{ $t('เลือกทริปที่อยากเล่า แล้วโพสต์รูปหรือเขียนเรื่องเล่าได้เลย') }}</p>
            </div>
            <button type="button" class="tpc-icon-btn" :aria-label="$t('ปิด')" :disabled="posting" @click="requestClose">
              <span class="material-symbols-rounded text-[26px]">close</span>
            </button>
          </div>

          <!-- ขั้นที่ 1: เลือกทริป -->
          <div v-if="step === 'pick'" class="flex-1 overflow-y-auto overscroll-contain px-5 sm:px-7 py-5">
            <div v-if="tripsLoading" class="py-10 text-center">
              <div class="w-8 h-8 border-4 border-gray-200 border-t-[var(--color-accent)] rounded-full animate-spin mx-auto"></div>
            </div>
            <div v-else-if="tripsFailed" class="py-8 text-center">
              <p class="text-[var(--color-text-muted)] text-sm mb-3">{{ $t('โหลดรายการทริปไม่ได้') }}</p>
              <button type="button" class="tpc-secondary" @click="loadTrips">{{ $t('ลองอีกครั้ง') }}</button>
            </div>
            <div v-else-if="!trips.length" class="py-8 text-center">
              <span class="material-symbols-rounded text-[44px] text-[#B4C4C4]">photo_camera_back</span>
              <p class="text-[#1a1c1c] font-bold mt-3 mb-1">{{ $t('ยังไม่มีทริปให้เล่า') }}</p>
              <p class="text-[var(--color-text-muted)] text-sm max-w-sm mx-auto">{{ $t('โพสต์ได้หลังกลับจากทริปที่ไปกับเรา แล้วกด + ตรงนี้เพื่อลงรูปหรือเล่าเรื่องได้เลย') }}</p>
              <p class="text-[var(--color-text-muted)] text-sm max-w-sm mx-auto mt-3">{{ $t('ยังไม่เคยไปกับเรา? สมัครครีเอเตอร์ แล้วเล่าทริปที่เปิดขายได้ทุกทริป') }}</p>
              <div class="mt-4 flex flex-wrap justify-center gap-2">
                <router-link to="/creator" class="tpc-secondary inline-flex" @click="close">{{ $t('สมัครเป็นครีเอเตอร์') }}</router-link>
                <router-link to="/trips" class="tpc-secondary inline-flex" @click="close">{{ $t('ดูทริปที่เปิดจอง') }}</router-link>
              </div>
            </div>
            <div v-else class="space-y-2.5">
              <button
                v-for="item in trips"
                :key="item.slug"
                type="button"
                class="w-full flex items-center gap-3 rounded-[16px] border border-[var(--color-sand-dark)] bg-white p-2.5 text-left hover:border-[var(--color-accent)] transition-colors"
                @click="pickTrip(item)"
              >
                <img
                  v-if="item.image"
                  :src="item.image"
                  :alt="item.title"
                  loading="lazy"
                  class="w-14 h-14 rounded-[12px] object-cover bg-[#EDF1F1] shrink-0"
                />
                <span v-else class="w-14 h-14 rounded-[12px] bg-[#EDF1F1] shrink-0 flex items-center justify-center">
                  <span class="material-symbols-rounded text-[24px] text-[#8A9A9A]">landscape</span>
                </span>
                <span class="flex-1 min-w-0">
                  <span class="block font-bold text-[14px] text-[#1a1c1c] leading-snug line-clamp-2">{{ item.title }}</span>
                  <span class="block text-[12px] text-[var(--color-text-muted)] truncate">{{ tripSubtitle(item) }}</span>
                </span>
                <span class="material-symbols-rounded text-[24px] text-[var(--color-accent)] shrink-0">add_circle</span>
              </button>
            </div>
          </div>

          <!-- ขั้นที่ 2: เขียน -->
          <template v-else>
            <div class="flex-1 overflow-y-auto overscroll-contain px-5 sm:px-7 py-5 space-y-5">
              <!-- รูปจากทริป / เรื่องเล่า -->
              <div class="grid grid-cols-2 gap-2 rounded-[14px] bg-[#F3F6F6] p-1">
                <button
                  v-for="opt in kindOptions"
                  :key="opt.value"
                  type="button"
                  class="flex items-center justify-center gap-1.5 rounded-[11px] py-2.5 text-[13px] font-bold transition-colors"
                  :class="story === opt.story ? 'bg-white text-[#1a1c1c] shadow-sm' : 'text-[var(--color-text-muted)]'"
                  :disabled="posting"
                  @click="story = opt.story"
                >
                  <span class="material-symbols-rounded text-[18px]">{{ opt.icon }}</span>{{ opt.label }}
                </button>
              </div>

              <!-- โหมดรูปจากทริป -->
              <template v-if="!story">
                <div>
                  <div class="flex items-baseline justify-between mb-2">
                    <span class="tpc-label">{{ $t('รูปจากทริป') }}</span>
                    <span class="text-[12px] text-[#8A9A9A]">{{ images.length }}/{{ MAX_PHOTOS }}</span>
                  </div>
                  <div class="grid grid-cols-3 gap-2">
                    <div v-for="(img, i) in images" :key="img.id" class="relative aspect-square rounded-[12px] overflow-hidden bg-[#EDF1F1]">
                      <img :src="img.url" alt="" class="w-full h-full object-cover" />
                      <button type="button" class="tpc-remove" :aria-label="$t('ลบรูป')" :disabled="posting" @click="removeImage(i)">
                        <span class="material-symbols-rounded text-[18px]">close</span>
                      </button>
                    </div>
                    <button
                      v-if="images.length < MAX_PHOTOS"
                      type="button"
                      class="aspect-square rounded-[12px] border-2 border-dashed border-[#CFDADA] text-[var(--color-text-muted)] flex flex-col items-center justify-center gap-1 hover:border-[var(--color-accent)] hover:text-[var(--color-accent)] transition-colors"
                      :disabled="posting || preparing"
                      @click="pickFiles('moment')"
                    >
                      <span class="material-symbols-rounded text-[30px]">{{ preparing ? 'hourglass_top' : 'add_photo_alternate' }}</span>
                      <span class="text-[12px] font-bold">{{ $t('เพิ่มรูป') }}</span>
                    </button>
                  </div>
                </div>
                <div>
                  <label class="tpc-label" for="tpc-caption">{{ $t('แคปชัน') }}</label>
                  <textarea
                    id="tpc-caption"
                    v-model="caption"
                    rows="4"
                    maxlength="1000"
                    class="tpc-input mt-2"
                    :placeholder="$t('ทริปนี้ชอบอะไรที่สุด เล่าให้เพื่อน ๆ ฟังหน่อย… (ไม่บังคับ)')"
                    :disabled="posting"
                  ></textarea>
                </div>
              </template>

              <!-- โหมดเรื่องเล่า -->
              <template v-else>
                <div>
                  <label class="tpc-label" for="tpc-title">{{ $t('หัวข้อเรื่อง') }}</label>
                  <input
                    id="tpc-title"
                    v-model="title"
                    type="text"
                    maxlength="150"
                    class="tpc-input mt-2 font-bold"
                    :placeholder="$t('เช่น ขึ้นดอยครั้งแรก เจอทะเลหมอกเต็ม ๆ')"
                    :disabled="posting"
                  />
                </div>

                <div class="space-y-3">
                  <div class="flex items-baseline justify-between">
                    <span class="tpc-label">{{ $t('เรื่องเล่า') }}</span>
                    <span class="text-[12px]" :class="storyChars < MIN_STORY_CHARS ? 'text-[#8A9A9A]' : 'text-[var(--color-success,#0f766e)]'">
                      {{ $t('{n}/{min} ตัวอักษรขั้นต่ำ', { n: storyChars, min: MIN_STORY_CHARS }) }}
                    </span>
                  </div>

                  <div v-for="(block, i) in blocks" :key="block.id" class="relative group">
                    <textarea
                      v-if="block.type === 'text'"
                      v-model="block.text"
                      rows="4"
                      maxlength="4000"
                      class="tpc-input"
                      :placeholder="i === 0 ? $t('เล่าตั้งแต่ต้นเลย ไปกับใคร เจออะไร ประทับใจตรงไหน…') : $t('เขียนต่อ…')"
                      :disabled="posting"
                    ></textarea>
                    <div v-else class="rounded-[14px] border border-[var(--color-sand-dark)] overflow-hidden">
                      <div class="relative bg-[#EDF1F1]">
                        <img :src="block.url" alt="" class="w-full max-h-[320px] object-cover" />
                        <span
                          v-if="coverId === block.id"
                          class="absolute top-2.5 left-2.5 bg-white/90 text-[#1a1c1c] text-[11px] font-bold px-2 py-0.5 rounded-full flex items-center gap-1"
                        ><span class="material-symbols-rounded text-[14px]">star</span>{{ $t('รูปปก') }}</span>
                        <button
                          v-else
                          type="button"
                          class="absolute top-2.5 left-2.5 bg-black/55 text-white text-[11px] font-bold px-2 py-0.5 rounded-full"
                          :disabled="posting"
                          @click="coverId = block.id"
                        >{{ $t('ตั้งเป็นรูปปก') }}</button>
                      </div>
                      <input
                        v-model="block.caption"
                        type="text"
                        maxlength="200"
                        class="w-full px-3 py-2 text-[13px] border-0 focus:outline-none"
                        :placeholder="$t('คำบรรยายรูป (ไม่บังคับ)')"
                        :disabled="posting"
                      />
                    </div>
                    <!-- เลื่อนขึ้น/ลง/ลบ -->
                    <div class="tpc-block-tools">
                      <button type="button" :aria-label="$t('เลื่อนขึ้น')" :disabled="posting || i === 0" @click="moveBlock(i, -1)">
                        <span class="material-symbols-rounded text-[18px]">arrow_upward</span>
                      </button>
                      <button type="button" :aria-label="$t('เลื่อนลง')" :disabled="posting || i === blocks.length - 1" @click="moveBlock(i, 1)">
                        <span class="material-symbols-rounded text-[18px]">arrow_downward</span>
                      </button>
                      <button type="button" :aria-label="$t('ลบ')" :disabled="posting" @click="removeBlock(i)">
                        <span class="material-symbols-rounded text-[18px]">delete</span>
                      </button>
                    </div>
                  </div>

                  <div class="flex flex-wrap gap-2">
                    <button type="button" class="tpc-secondary" :disabled="posting" @click="addParagraph">
                      <span class="material-symbols-rounded text-[18px]">notes</span>{{ $t('เพิ่มย่อหน้า') }}
                    </button>
                    <button
                      type="button"
                      class="tpc-secondary"
                      :disabled="posting || preparing || storyPhotoCount >= MAX_STORY_PHOTOS"
                      @click="pickFiles('story')"
                    >
                      <span class="material-symbols-rounded text-[18px]">{{ preparing ? 'hourglass_top' : 'add_photo_alternate' }}</span>
                      {{ $t('เพิ่มรูป') }} <span class="font-normal text-[#8A9A9A]">{{ storyPhotoCount }}/{{ MAX_STORY_PHOTOS }}</span>
                    </button>
                  </div>
                </div>
              </template>

              <div>
                <label class="tpc-label" for="tpc-place">{{ $t('สถานที่') }} <span class="font-normal text-[#8A9A9A]">({{ $t('ไม่บังคับ') }})</span></label>
                <input
                  id="tpc-place"
                  v-model="place"
                  type="text"
                  maxlength="120"
                  class="tpc-input mt-2"
                  :placeholder="$t('เช่น จุดชมวิวกิ่วแม่ปาน')"
                  :disabled="posting"
                />
              </div>

              <p class="text-[12px] text-[#8A9A9A] leading-relaxed">
                {{ $t('โพสต์จะขึ้นฟีดสาธารณะทันที ทีมงานอาจซ่อนโพสต์ที่ไม่เหมาะสมตามที่มีผู้แจ้ง') }}
              </p>
            </div>

            <div class="px-5 sm:px-7 py-4 border-t border-[#EEF2F2] bg-white">
              <p v-if="errorMessage" class="mb-2 text-[13px] font-bold text-rose-600">{{ errorMessage }}</p>
              <button
                type="button"
                class="w-full rounded-[14px] bg-[var(--color-accent)] text-white font-bold py-3.5 text-[15px] disabled:opacity-50 flex items-center justify-center gap-2"
                :disabled="posting || preparing"
                @click="submit"
              >
                <span v-if="posting" class="w-4 h-4 border-2 border-white/40 border-t-white rounded-full animate-spin"></span>
                {{ posting ? $t('กำลังโพสต์...') : (story ? $t('เผยแพร่เรื่องเล่า') : $t('โพสต์ขึ้นฟีด')) }}
              </button>
            </div>
          </template>

          <input ref="fileInput" type="file" accept="image/*" multiple class="hidden" @change="onFiles" />
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import api from '../../lib/axios';
import { shrinkDocument } from '../../lib/shrinkDocument';
import { thaiShort } from '../../lib/thaiDate';
import { useToast } from '../../lib/toast';

// ตรงกับ TripPostService (MAX_PHOTOS, MAX_STORY_PHOTOS, TITLE_MIN_CHARS, STORY_MIN_CHARS)
const MAX_PHOTOS = 6;
const MAX_STORY_PHOTOS = 20;
const MIN_TITLE = 4;
const MIN_STORY_CHARS = 50;
// เซิร์ฟเวอร์รับรูปละไม่เกิน 8 MB — ย่อแล้วยังใหญ่กว่านี้ = แจ้งก่อนส่ง
const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

const props = defineProps({
  open: { type: Boolean, default: false },
  /** รู้ทริปอยู่แล้ว (หน้าทริป) — ข้ามขั้นเลือกทริป */
  slug: { type: String, default: '' },
  tripTitle: { type: String, default: '' },
  initialStory: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'posted']);

const toast = useToast();

const step = ref('pick');
const trip = ref(null);
const trips = ref([]);
const tripsLoading = ref(false);
const tripsFailed = ref(false);

const story = ref(false);
const posting = ref(false);
const preparing = ref(false);
const errorMessage = ref('');

const images = ref([]);
const caption = ref('');
const place = ref('');
const title = ref('');
const blocks = ref([]);
const coverId = ref(null);

const fileInput = ref(null);
let pickTarget = 'moment';
let nextId = 1;

const kindOptions = computed(() => [
  { value: 'moment', story: false, icon: 'photo_library', label: $t('รูปจากทริป') },
  { value: 'story', story: true, icon: 'menu_book', label: $t('เรื่องเล่า') },
]);

const storyPhotos = computed(() => blocks.value.filter((b) => b.type === 'photo'));
const storyPhotoCount = computed(() => storyPhotos.value.length);
const storyChars = computed(() => blocks.value
  .filter((b) => b.type === 'text')
  .reduce((sum, b) => sum + [...b.text.trim()].length, 0));

const hasDraft = computed(() => images.value.length > 0
  || caption.value.trim() !== ''
  || title.value.trim() !== ''
  || storyPhotoCount.value > 0
  || storyChars.value > 0);

function tripSubtitle(item) {
  const parts = [];
  if (item.last_travelled_on) parts.push($t('ไปเมื่อ {date}', { date: thaiShort(item.last_travelled_on) }));
  if (item.my_posts_count > 0) parts.push($t('โพสต์แล้ว {count} ครั้ง', { count: item.my_posts_count }));
  return parts.join(' · ');
}

function revoke(url) {
  if (url) URL.revokeObjectURL(url);
}

function resetDraft() {
  images.value.forEach((img) => revoke(img.url));
  blocks.value.forEach((b) => revoke(b.url));
  images.value = [];
  caption.value = '';
  place.value = '';
  title.value = '';
  blocks.value = [{ id: nextId++, type: 'text', text: '' }];
  coverId.value = null;
  errorMessage.value = '';
}

async function loadTrips() {
  tripsLoading.value = true;
  tripsFailed.value = false;
  try {
    const res = await api.get('/me/trip-posts/trips');
    trips.value = res.data?.data || [];
  } catch {
    tripsFailed.value = true;
  } finally {
    tripsLoading.value = false;
  }
}

function pickTrip(item) {
  trip.value = { slug: item.slug, title: item.title };
  step.value = 'compose';
}

function backToPicker() {
  if (hasDraft.value && !window.confirm($t('ทิ้งโพสต์ที่เขียนไว้แล้วเลือกทริปใหม่?'))) return;
  resetDraft();
  step.value = 'pick';
  if (!trips.value.length) loadTrips();
}

function close() {
  emit('close');
}

function requestClose() {
  if (posting.value) return;
  if (step.value === 'compose' && hasDraft.value && !window.confirm($t('ทิ้งโพสต์ที่เขียนไว้?'))) return;
  close();
}

function pickFiles(target) {
  pickTarget = target;
  fileInput.value?.click();
}

async function onFiles(event) {
  const picked = Array.from(event.target.files || []).filter((f) => f.type.startsWith('image/'));
  event.target.value = '';
  if (!picked.length) return;

  const room = pickTarget === 'story'
    ? MAX_STORY_PHOTOS - storyPhotoCount.value
    : MAX_PHOTOS - images.value.length;
  if (picked.length > room) {
    toast.warning($t('เลือกได้อีก {n} รูป', { n: Math.max(room, 0) }));
  }
  const files = picked.slice(0, Math.max(room, 0));
  if (!files.length) return;

  preparing.value = true;
  try {
    // ย่อในเครื่องก่อน (ด้านยาว ≤ 2000px) — รูปจากกล้องมือถือ 5–10 MB อัปโหลดช้าและเกินที่เซิร์ฟเวอร์รับ
    const ready = [];
    for (const file of files) {
      const small = await shrinkDocument(file);
      if (small.size > MAX_UPLOAD_BYTES) {
        toast.error($t('รูป {name} ใหญ่เกิน 8 MB', { name: file.name }));
        continue;
      }
      ready.push({ id: nextId++, file: small, url: URL.createObjectURL(small) });
    }
    if (!ready.length) return;

    if (pickTarget === 'story') {
      // ย่อหน้าว่างท้ายเรื่องถูกแทนด้วยรูป แล้วต่อย่อหน้าใหม่ให้เขียนต่อได้เลย
      const last = blocks.value[blocks.value.length - 1];
      if (blocks.value.length > 1 && last?.type === 'text' && !last.text.trim()) blocks.value.pop();
      blocks.value.push(...ready.map((r) => ({ ...r, type: 'photo', caption: '' })));
      blocks.value.push({ id: nextId++, type: 'text', text: '' });
      if (!coverId.value) coverId.value = ready[0].id;
    } else {
      images.value.push(...ready);
    }
  } finally {
    preparing.value = false;
  }
}

function removeImage(index) {
  const [removed] = images.value.splice(index, 1);
  revoke(removed?.url);
}

function addParagraph() {
  blocks.value.push({ id: nextId++, type: 'text', text: '' });
}

function removeBlock(index) {
  const [removed] = blocks.value.splice(index, 1);
  revoke(removed?.url);
  if (removed?.id === coverId.value) coverId.value = storyPhotos.value[0]?.id ?? null;
  if (!blocks.value.length) addParagraph();
}

function moveBlock(index, delta) {
  const target = index + delta;
  if (target < 0 || target >= blocks.value.length) return;
  const [block] = blocks.value.splice(index, 1);
  blocks.value.splice(target, 0, block);
}

function validate() {
  if (!story.value) {
    if (!images.value.length) return $t('เลือกรูปอย่างน้อย 1 รูปก่อนโพสต์');
    return '';
  }
  if ([...title.value.trim()].length < MIN_TITLE) return $t('ตั้งหัวข้ออย่างน้อย {n} ตัวอักษร', { n: MIN_TITLE });
  if (!storyPhotoCount.value) return $t('เรื่องเล่าต้องมีรูปอย่างน้อย 1 รูป');
  if (storyChars.value < MIN_STORY_CHARS) return $t('เล่าเรื่องอย่างน้อย {n} ตัวอักษร', { n: MIN_STORY_CHARS });
  return '';
}

function buildForm() {
  const form = new FormData();
  const placeName = place.value.trim();
  if (placeName) form.append('place_name', placeName);

  if (!story.value) {
    images.value.forEach((img, i) => form.append(`images[${i}]`, img.file));
    const text = caption.value.trim();
    if (text) form.append('caption', text);
    return form;
  }

  // รูปส่งตามลำดับที่ปรากฏในเรื่อง — blocks อ้างรูปด้วย index นี้
  const photos = storyPhotos.value;
  photos.forEach((p, i) => form.append(`images[${i}]`, p.file));
  const payload = blocks.value
    .map((b) => {
      if (b.type === 'text') return b.text.trim() ? { type: 'text', text: b.text } : null;
      const photo = photos.findIndex((p) => p.id === b.id);
      const cap = (b.caption || '').trim();
      return cap ? { type: 'photo', photo, caption: cap } : { type: 'photo', photo };
    })
    .filter(Boolean);
  form.append('kind', 'story');
  form.append('title', title.value.trim());
  form.append('blocks', JSON.stringify(payload));
  form.append('cover_index', String(Math.max(photos.findIndex((p) => p.id === coverId.value), 0)));
  return form;
}

async function submit() {
  if (posting.value || !trip.value) return;
  const problem = validate();
  errorMessage.value = problem;
  if (problem) return;

  posting.value = true;
  try {
    const res = await api.post(`/trips/${trip.value.slug}/posts`, buildForm(), {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    toast.success(story.value ? $t('เผยแพร่เรื่องเล่าแล้ว') : $t('โพสต์รูปขึ้นฟีดแล้ว'));
    const post = res.data?.data || null;
    resetDraft();
    emit('posted', post);
    close();
  } catch (e) {
    const errors = e.response?.data?.errors;
    errorMessage.value = (errors && Object.values(errors)[0]?.[0])
      || e.response?.data?.message
      || $t('โพสต์ไม่สำเร็จ ลองอีกครั้ง');
  } finally {
    posting.value = false;
  }
}

// Esc ปิด + ล็อกการเลื่อนหน้าข้างหลังระหว่างเปิด
function onKey(e) {
  if (e.key === 'Escape') requestClose();
}
function lockPage(on) {
  if (typeof document === 'undefined') return;
  document.body.style.overflow = on ? 'hidden' : '';
  if (on) document.addEventListener('keydown', onKey);
  else document.removeEventListener('keydown', onKey);
}
onBeforeUnmount(() => {
  lockPage(false);
  resetDraft();
});

watch(() => props.open, (isOpen) => {
  lockPage(isOpen);
  if (!isOpen) return;
  resetDraft();
  story.value = props.initialStory;
  if (props.slug) {
    trip.value = { slug: props.slug, title: props.tripTitle };
    step.value = 'compose';
  } else {
    trip.value = null;
    step.value = 'pick';
    loadTrips();
  }
}, { immediate: true });
</script>

<style scoped>
.tpc-panel {
  box-shadow: 0 -8px 40px rgba(15, 23, 42, 0.12);
}
.tpc-icon-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  border-radius: 999px;
  color: #1a1c1c;
  flex-shrink: 0;
}
.tpc-icon-btn:hover {
  background: var(--color-sand);
}
.tpc-label {
  font-size: 13px;
  font-weight: 700;
  color: #1a1c1c;
}
.tpc-input {
  width: 100%;
  border: 1px solid #E1E8E8;
  border-radius: 14px;
  padding: 0.7rem 0.9rem;
  font-size: 14px;
  line-height: 1.6;
  color: #1a1c1c;
  background: #fff;
  resize: vertical;
}
.tpc-input:focus {
  outline: none;
  border-color: var(--color-accent);
}
.tpc-secondary {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  border: 1px solid #E1E8E8;
  border-radius: 12px;
  padding: 0.55rem 0.9rem;
  font-size: 13px;
  font-weight: 700;
  color: #1a1c1c;
  background: #fff;
}
.tpc-secondary:hover:not(:disabled) {
  border-color: var(--color-accent);
  color: var(--color-accent);
}
.tpc-secondary:disabled {
  opacity: 0.5;
}
.tpc-remove {
  position: absolute;
  top: 6px;
  right: 6px;
  width: 26px;
  height: 26px;
  border-radius: 999px;
  background: rgba(0, 0, 0, 0.6);
  color: #fff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.tpc-block-tools {
  position: absolute;
  top: 6px;
  right: 6px;
  display: flex;
  gap: 2px;
  padding: 2px;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.92);
  border: 1px solid #E8EEEF;
  opacity: 0;
  transition: opacity 0.15s;
}
.group:hover .tpc-block-tools,
.group:focus-within .tpc-block-tools {
  opacity: 1;
}
/* จอสัมผัสไม่มี hover — โชว์ปุ่มตลอด */
@media (hover: none) {
  .tpc-block-tools {
    opacity: 1;
  }
}
.tpc-block-tools button {
  width: 28px;
  height: 28px;
  border-radius: 8px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: #505E5E;
}
.tpc-block-tools button:hover:not(:disabled) {
  background: #F3F6F6;
  color: #1a1c1c;
}
.tpc-block-tools button:disabled {
  opacity: 0.35;
}
.tpc-enter-active,
.tpc-leave-active {
  transition: opacity 0.2s ease;
}
.tpc-enter-active .tpc-panel,
.tpc-leave-active .tpc-panel {
  transition: transform 0.25s ease;
}
.tpc-enter-from,
.tpc-leave-to {
  opacity: 0;
}
.tpc-enter-from .tpc-panel,
.tpc-leave-to .tpc-panel {
  transform: translateY(24px);
}
</style>
