<template>
  <div class="contact">
    <p class="contact__title">{{ title || $t('ติดต่อที่พัก') }}</p>
    <p class="contact__sub">{{ $t('ถามเรื่องห้อง ที่จอดรถ เวลาเข้าพัก หรือทางไปได้เลย') }}</p>
    <div class="contact__actions">
      <!-- LINE ของที่พักเอง (มีแล้วใช้แทนแชทในระบบ) — หน้าใบจองยังเห็นแชทด้วย เพราะมีประวัติคุยอยู่ -->
      <a v-if="contact?.line_url" :href="contact.line_url" target="_blank" rel="noopener" class="contact__btn contact__btn--line press">
        <svg class="contact__line-icon" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2.5C6.48 2.5 2 6.12 2 10.58c0 4 3.55 7.35 8.35 7.98.32.07.77.21.88.49.1.25.07.65.03.9l-.14.85c-.04.25-.2.99.87.54 1.07-.45 5.76-3.39 7.86-5.8C21.3 13.97 22 12.35 22 10.58 22 6.12 17.52 2.5 12 2.5Zm-3.9 10.6H6.12a.53.53 0 0 1-.53-.53V8.6a.53.53 0 1 1 1.06 0v3.44H8.1a.53.53 0 1 1 0 1.06Zm2.05-.53a.53.53 0 1 1-1.06 0V8.6a.53.53 0 1 1 1.06 0Zm4.77 0a.53.53 0 0 1-.95.32L11.94 10.3v2.27a.53.53 0 1 1-1.06 0V8.6a.53.53 0 0 1 .95-.32l2.03 2.77V8.6a.53.53 0 1 1 1.06 0Zm3.2-2.51a.53.53 0 1 1 0 1.06h-1.45v.92h1.45a.53.53 0 1 1 0 1.06h-1.98a.53.53 0 0 1-.53-.53V8.6c0-.29.24-.53.53-.53h1.98a.53.53 0 1 1 0 1.06h-1.45v.93Z"/></svg>
        {{ $t('LINE ที่พัก') }}
      </a>
      <router-link v-if="!contact?.line_url || bookingRef || unread" :to="chatLink" class="contact__btn press" :class="{ 'contact__btn--main': !contact?.line_url }">
        <span class="material-symbols-rounded icon-20">chat</span>
        {{ $t('แชทกับที่พัก') }}
        <span v-if="unread" class="contact__badge">{{ unread > 9 ? '9+' : unread }}</span>
      </router-link>
      <a v-if="contact?.phone" :href="'tel:' + telNumber" class="contact__btn press">
        <span class="material-symbols-rounded icon-20">call</span>
        {{ contact.phone_owner === 'host' ? $t('โทรหาที่พัก') : $t('โทรหาทีมงาน') }}
      </a>
    </div>
    <p v-if="contact?.phone" class="contact__note">
      <template v-if="contact.phone_owner === 'host'">
        <span v-if="contact.host_name">{{ contact.host_name }} · </span>{{ contact.phone }}<span v-if="contact.line_id"> · LINE {{ contact.line_id }}</span>
      </template>
      <template v-else>
        {{ $t('{phone} · ทีมงานช่วยประสานที่พักให้ ({hours})', { phone: contact.phone, hours: contact.support_hours }) }}
      </template>
    </p>
  </div>
</template>

<script setup>
import { $t } from '@/i18n';
import { computed } from 'vue';

const props = defineProps({
  slug: { type: String, required: true },
  contact: { type: Object, default: null },
  unread: { type: Number, default: 0 },
  bookingRef: { type: String, default: '' },
  title: { type: String, default: '' },
});

const chatLink = computed(() => ({
  path: `/stays/${props.slug}/chat`,
  query: props.bookingRef ? { booking: props.bookingRef } : {},
}));
const telNumber = computed(() => String(props.contact?.phone || '').replace(/[^0-9+]/g, ''));
</script>

<style scoped>
.contact { padding: 1.25rem; border-radius: 1.5rem; background: #fff; border: 1px solid var(--color-sand-dark); }
.contact__title { font-size: 1.05rem; font-weight: 900; color: var(--color-text-dark); }
.contact__sub { margin-top: 0.15rem; font-size: 13px; color: var(--color-text-muted); }
.contact__actions { margin-top: 0.85rem; display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 0.5rem; }
.contact__btn { position: relative; display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem; padding: 0.7rem 0.9rem; border-radius: 999px; border: 1px solid var(--color-sand-dark); background: #fff; font-size: 14px; font-weight: 800; color: var(--color-text-dark); }
.contact__btn--main { background: var(--color-accent); border-color: var(--color-accent); color: #fff; }
.contact__btn--line { background: #06c755; border-color: #06c755; color: #fff; }
.contact__line-icon { width: 20px; height: 20px; flex: none; }
.contact__badge { min-width: 1.3rem; height: 1.3rem; padding: 0 0.3rem; border-radius: 999px; background: #e11d48; color: #fff; font-size: 11px; line-height: 1.3rem; text-align: center; }
.contact__note { margin-top: 0.6rem; font-size: 12.5px; font-weight: 600; color: var(--color-text-muted); }
</style>
