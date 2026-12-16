<template>
  <div class="bg-[var(--color-sand)]">
    <PageHero
      title="พาร์ทเนอร์ช่วยขาย"
      subtitle="แนะนำทริปของลุยเลเขาให้คนที่รักการเดินทาง ลูกค้าจองและจ่ายกับเราโดยตรง คุณได้ค่าคอมมิชชันเมื่อเขาเดินทางจริง"
      image="/images/hiking.webp"
    >
      <ul class="mt-6 flex flex-wrap gap-x-5 gap-y-2 text-[15px] font-bold text-white/90">
        <li v-for="f in heroFacts" :key="f" class="flex items-center gap-1.5">
          <span class="material-symbols-rounded text-[20px] text-[var(--color-accent-light)]">check_circle</span>{{ f }}
        </li>
      </ul>
      <template #actions>
        <router-link v-if="isPartner" to="/partner/dashboard" class="hero-btn hero-btn--solid">เข้าศูนย์พาร์ทเนอร์</router-link>
        <a v-else href="#apply" class="hero-btn hero-btn--solid" @click.prevent="scrollTo('apply')">สมัครเป็นพาร์ทเนอร์</a>
        <a href="#how" class="hero-btn hero-btn--outline" @click.prevent="scrollTo('how')">ทำงานยังไง</a>
      </template>
    </PageHero>

    <!-- ขั้นตอน -->
    <section id="how" class="scroll-mt-24 py-12 sm:py-20">
      <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <SectionTitle title="เริ่มได้ใน 4 ขั้นตอน" subtitle="ไม่ต้องรับเงินลูกค้า ไม่ต้องตอบคำถามทริป ทีมงานดูแลให้ทั้งหมด" />
        <ol class="mt-8 grid gap-4 sm:mt-12 sm:grid-cols-2 lg:grid-cols-4">
          <li v-for="(s, i) in steps" :key="s.title" v-reveal class="pc-card relative p-5 sm:p-6">
            <span class="flex h-10 w-10 items-center justify-center rounded-full bg-[var(--color-primary)] text-[17px] font-black text-white">{{ i + 1 }}</span>
            <span class="material-symbols-rounded absolute right-5 top-5 text-[30px] text-[var(--color-accent-light)] sm:right-6 sm:top-6">{{ s.icon }}</span>
            <p class="mt-4 text-[17px] font-bold text-[var(--color-primary)]">{{ s.title }}</p>
            <p class="mt-1.5 text-[14px] leading-relaxed text-[#4A5B53]">{{ s.text }}</p>
          </li>
        </ol>
      </div>
    </section>

    <!-- ทำไมต้องเรา -->
    <section class="bg-white py-12 sm:py-20">
      <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <SectionTitle title="ทำไมพาร์ทเนอร์เลือกลุยเลเขา" subtitle="ขายง่าย จ่ายจริง ตรวจสอบได้ทุกขั้น" />
        <div class="mt-8 grid gap-4 sm:mt-12 md:grid-cols-2">
          <div v-for="(b, i) in benefits" :key="b" v-reveal class="flex gap-4 rounded-[14px] border border-[#E3E8E5] p-5 sm:p-6">
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-[var(--color-accent-tint)] text-[var(--color-accent)]">
              <span class="material-symbols-rounded text-[26px]">{{ benefitIcons[i % benefitIcons.length] }}</span>
            </span>
            <p class="self-center text-[16px] leading-relaxed text-[var(--color-primary)]">{{ b }}</p>
          </div>
        </div>
      </div>
    </section>

    <!-- เครื่องมือ -->
    <section class="py-12 sm:py-20">
      <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="pc-band overflow-hidden p-6 sm:p-10">
          <div class="grid gap-8 lg:grid-cols-[1fr_1.3fr] lg:items-center">
            <div>
              <p class="text-[13px] font-bold tracking-wide text-[var(--color-accent-light)]">ศูนย์พาร์ทเนอร์</p>
              <h2 class="mt-2 text-[1.5rem] font-bold leading-tight sm:text-[2rem]">เครื่องมือขายครบ ในที่เดียว</h2>
              <p class="mt-3 text-[15px] leading-relaxed text-white/75">เห็นตัวเลขจริงทุกขั้น ตั้งแต่คุณกดแชร์ จนถึงลูกค้าเดินทางและเงินเข้าบัญชี ใช้ได้ทั้งเว็บและแอป</p>
              <a v-if="!isPartner" href="#apply" class="pc-btn pc-btn--light mt-6" @click.prevent="scrollTo('apply')">สมัครตอนนี้</a>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
              <div v-for="t in tools" :key="t.title" class="rounded-[12px] border border-white/10 bg-white/5 p-4">
                <span class="material-symbols-rounded text-[26px] text-[var(--color-accent-light)]">{{ t.icon }}</span>
                <p class="mt-2 text-[15px] font-bold">{{ t.title }}</p>
                <p class="mt-1 text-[13px] leading-relaxed text-white/65">{{ t.text }}</p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- สมัคร -->
    <section id="apply" class="scroll-mt-24 bg-white py-12 sm:py-20">
      <div class="mx-auto max-w-6xl px-4 sm:px-6">
        <SectionTitle :title="isPartner ? 'คุณเป็นพาร์ทเนอร์แล้ว' : 'สมัครพาร์ทเนอร์ช่วยขาย'" subtitle="สมัครฟรี ทีมงานตอบกลับทางแจ้งเตือนภายใน 2–3 วันทำการ" />
        <div class="mt-8 grid gap-6 sm:mt-12 lg:grid-cols-[1fr_1.45fr] lg:items-start">
          <aside class="space-y-4 lg:sticky" :style="{ top: 'calc(var(--site-header-h, 64px) + 24px)' }">
            <div class="rounded-[14px] border border-[#E3E8E5] bg-[var(--color-sand)] p-5">
              <p class="text-[16px] font-bold text-[var(--color-primary)]">สิ่งที่ต้องเตรียม</p>
              <ul class="mt-3 space-y-2.5">
                <li v-for="r in prepare" :key="r.text" class="flex gap-3 text-[14px] text-[#2C4A3A]">
                  <span class="material-symbols-rounded text-[20px] text-[var(--color-accent)]">{{ r.icon }}</span>
                  <span>{{ r.text }}</span>
                </li>
              </ul>
            </div>
            <div class="rounded-[14px] border border-[#E3E8E5] p-5">
              <p class="flex items-center gap-2 text-[16px] font-bold text-[var(--color-primary)]">
                <span class="material-symbols-rounded text-[20px] text-[var(--color-accent)]">lock</span>ข้อมูลของคุณปลอดภัย
              </p>
              <p class="mt-2 text-[14px] leading-relaxed text-[#4A5B53]">รูปบัตรประชาชนและหน้าสมุดบัญชีเก็บแบบส่วนตัว ทีมงานใช้ยืนยันตัวตนและโอนเงินเท่านั้น ใบสมัครที่ไม่ผ่านหรือถอน ลบทิ้งทันที</p>
            </div>
          </aside>

          <div>
            <div v-if="isPartner" class="pc-card p-8 text-center">
              <span class="material-symbols-rounded text-[44px] text-[var(--color-accent)]">verified</span>
              <p class="mt-2 text-[18px] font-bold text-[var(--color-primary)]">บัญชีนี้เป็นพาร์ทเนอร์แล้ว</p>
              <router-link to="/partner/dashboard" class="pc-btn pc-btn--solid mt-4">เข้าศูนย์พาร์ทเนอร์</router-link>
            </div>
            <PartnerApplyPanel v-else hide-intro @approved="toDashboard" />
          </div>
        </div>
      </div>
    </section>

    <!-- คำถามที่พบบ่อย -->
    <section class="py-12 sm:py-20">
      <div class="mx-auto max-w-3xl px-4 sm:px-6">
        <SectionTitle title="คำถามที่พบบ่อย" />
        <div class="mt-8 space-y-3 sm:mt-12">
          <details v-for="q in faqs" :key="q.q" class="pc-card group p-0">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 p-5 text-[16px] font-bold text-[var(--color-primary)]">
              {{ q.q }}
              <span class="material-symbols-rounded shrink-0 text-[22px] text-[var(--color-accent)] transition-transform group-open:rotate-45">add</span>
            </summary>
            <p class="-mt-1 px-5 pb-5 text-[15px] leading-relaxed text-[#4A5B53]">{{ q.a }}</p>
          </details>
        </div>
        <p class="mt-8 text-center text-[15px] text-[#4A5B53]">
          มีคำถามอื่น? <router-link to="/contact" class="font-bold text-[var(--color-accent)]">ติดต่อทีมงาน</router-link>
        </p>
      </div>
    </section>
  </div>
</template>

<script setup>
import '../../css/partner-center.css';
import { computed, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import PageHero from '../components/PageHero.vue';
import SectionTitle from '../components/SectionTitle.vue';
import PartnerApplyPanel from '../components/PartnerApplyPanel.vue';
import api from '../lib/axios';
import { money } from '../lib/partnerFormat';
import { useAuthStore } from '../stores/auth';

// หน้าชวนสมัครพาร์ทเนอร์ช่วยขาย — อ่านได้โดยไม่ล็อกอิน แชร์ไปชวนคนได้
// เป็นพาร์ทเนอร์อยู่แล้ว = พาไปศูนย์พาร์ทเนอร์ (/partner/dashboard) · ภาษาไทยอย่างเดียวโดยตั้งใจ

const router = useRouter();
const auth = useAuthStore();
const program = ref(null);

// ครีเอเตอร์ก็ใช้ศูนย์พาร์ทเนอร์ดูยอดของตัวเอง
const isPartner = computed(() => !!auth.user?.is_partner || !!auth.user?.partner_kind || ['already_partner', 'creator'].includes(program.value?.block_reason));

const minimum = computed(() => money(program.value?.options?.minimum_payout ?? 300));

const heroFacts = computed(() => ['สมัครฟรี ไม่มีค่าใช้จ่าย', `ถอนได้ตั้งแต่ ฿${minimum.value}`, 'ลิงก์จำลูกค้าไว้ 30 วัน']);

const steps = computed(() => [
  { icon: 'edit_note', title: 'สมัครและแนบเอกสาร', text: 'บอกช่องทางที่จะแชร์ แนบรูปบัตรประชาชนและหน้าสมุดบัญชี ใช้เวลาไม่กี่นาที' },
  { icon: 'verified_user', title: 'ทีมงานตรวจและอนุมัติ', text: 'ภายใน 2–3 วันทำการ คุณจะได้โค้ดของตัวเองและอัตราค่าคอมมิชชัน' },
  { icon: 'share', title: 'แชร์ลิงก์ของคุณ', text: 'สร้างลิงก์แยกตามโพสต์ ลูกค้ากดแล้วจองและจ่ายกับเราโดยตรง' },
  { icon: 'savings', title: 'รับค่าคอมมิชชัน', text: `ค่าคอมมิชชันอนุมัติหลังลูกค้าเดินทางกลับ ถอนเข้าบัญชีได้เมื่อยอดถึง ฿${minimum.value}` },
]);

const benefitIcons = ['payments', 'support_agent', 'monitoring', 'history'];

const benefits = computed(() => program.value?.options?.benefits || [
  'ได้ค่าคอมมิชชันจากทุกใบจองที่มาจากลิงก์หรือโค้ดของคุณ เมื่อลูกค้าเดินทางจริง',
  'ไม่ต้องรับเงินลูกค้า ไม่ต้องตอบคำถามทริป — ลูกค้าจองและจ่ายกับเราโดยตรง',
  'เห็นตัวเลขจริง: แชร์กี่ครั้ง มีคนกดกี่คน จองกี่ใบ แยกตามที่โพสต์',
  'ลิงก์จำลูกค้าไว้ 30 วัน กลับมาจองทีหลังก็ยังได้คอมมิชชัน',
]);

const tools = [
  { icon: 'add_link', title: 'ลิงก์แยกตามโพสต์ + QR', text: 'เลือกทริป เลือกช่องทาง ได้ลิงก์สั้นพร้อม QR ไปโพสต์' },
  { icon: 'insights', title: 'ผลจริงทุกขั้น', text: 'แชร์ → ลิงก์ถูกวาง → คนกด → จอง แยกตามลิงก์และแพลตฟอร์ม' },
  { icon: 'account_balance_wallet', title: 'ถอนเงินเอง', text: 'ยอดถึงขั้นต่ำกดขอถอน ทีมงานโอนเข้าบัญชีของคุณ' },
  { icon: 'campaign', title: 'แคมเปญโบนัส', text: 'ช่วงแคมเปญได้โบนัสเพิ่มต่อใบจอง แจ้งในศูนย์พาร์ทเนอร์' },
];

const prepare = [
  { icon: 'public', text: 'เพจ กลุ่ม หรือช่องทางที่จะเอาลิงก์ไปแชร์ (อย่างน้อย 1 ช่องทาง)' },
  { icon: 'badge', text: 'รูปบัตรประชาชนด้านหน้า เห็นชื่อและเลขบัตรชัด' },
  { icon: 'account_balance', text: 'รูปหน้าสมุดบัญชีที่มีชื่อและเลขบัญชี ชื่อเดียวกับบัตร' },
  { icon: 'login', text: 'บัญชีลุยเลเขา (สมัครสมาชิกฟรี ใช้บัญชีเดียวกับที่จองทริป)' },
];

const faqs = computed(() => [
  { q: 'ต้องเคยไปเที่ยวกับลุยเลเขามาก่อนไหม', a: 'ไม่ต้องครับ ขอแค่มีช่องทางที่จะแนะนำทริปให้คนอื่น เช่น เพจ กลุ่ม LINE ช่อง TikTok หรือคนรู้จักที่ชอบเที่ยว' },
  { q: 'ได้ค่าคอมมิชชันเท่าไร', a: 'ทีมงานกำหนดอัตราตามช่องทางของคุณ เป็นเปอร์เซ็นต์ของค่าทริปหรือเป็นบาทต่อที่นั่ง แจ้งพร้อมผลการสมัคร คอมมิชชันคิดจากค่าทริปหลังส่วนลด ไม่รวมค่าบริการเสริมและค่าเช่าอุปกรณ์' },
  { q: 'ได้เงินเมื่อไร และโอนยังไง', a: `ค่าคอมมิชชันอนุมัติหลังวันเดินทางกลับเมื่อลูกค้าชำระครบ ยอดที่อนุมัติแล้วถึง ฿${minimum.value} กดขอถอนในศูนย์พาร์ทเนอร์ได้เลย ทีมงานโอนเข้าบัญชีชื่อเดียวกับบัตรประชาชนของคุณ ยอดที่ยังไม่ถึงสะสมไว้ ไม่หาย` },
  { q: 'ถ้าลูกค้ายกเลิกทริปล่ะ', a: 'ใบจองที่ยกเลิกหรือคืนเงินไม่มีค่าคอมมิชชัน ถ้าคืนเงินหลังโอนคอมมิชชันไปแล้ว จะหักคืนจากรอบโอนถัดไป' },
  { q: 'ลูกค้ากดลิงก์วันนี้ แต่จองอาทิตย์หน้า ยังได้คอมมิชชันไหม', a: 'ได้ครับ ลิงก์จำลูกค้าไว้ 30 วันบนเครื่องที่กด หรือให้ลูกค้ากรอกโค้ดของคุณตอนจองก็ได้' },
  { q: 'ต้องตอบคำถามหรือดูแลลูกค้าเองไหม', a: 'ไม่ต้องครับ ลูกค้าจองและจ่ายกับเราโดยตรง ทีมงานดูแลตั้งแต่ก่อนเดินทางจนจบทริป คุณแค่แนะนำ' },
  { q: 'ทำไมต้องแนบบัตรประชาชนและหน้าสมุดบัญชี', a: 'เพื่อยืนยันตัวตนและโอนเงินให้ถูกคน รูปเก็บแบบส่วนตัว ทีมงานเท่านั้นที่เปิดดูได้ ใบสมัครที่ไม่ผ่านหรือถอน ระบบลบทิ้งทันที' },
]);

function scrollTo(id) {
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function toDashboard() {
  router.replace('/partner/dashboard');
}

async function loadProgram() {
  try {
    const res = await api.get('/partner-program');
    program.value = res.data.data;
  } catch {
    program.value = null;
  }
}

// พาร์ทเนอร์ที่เปิดลิงก์ /partner เก่า (บุ๊กมาร์ก/เมนูเดิม) → ไปศูนย์พาร์ทเนอร์เลย
watch(() => auth.user?.is_partner || auth.user?.partner_kind, (yes) => { if (yes) toDashboard(); }, { immediate: true });
watch(() => auth.isLoggedIn, loadProgram);
onMounted(loadProgram);
</script>
