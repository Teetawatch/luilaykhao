<template>
  <div class="contact">
    <p class="contact__title">{{ title || $t('ติดต่อที่พัก') }}</p>
    <p class="contact__sub">{{ $t('ถามเรื่องห้อง ที่จอดรถ เวลาเข้าพัก หรือทางไปได้เลย') }}</p>
    <div class="contact__actions">
      <router-link :to="chatLink" class="contact__btn contact__btn--main press">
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
.contact__badge { min-width: 1.3rem; height: 1.3rem; padding: 0 0.3rem; border-radius: 999px; background: #e11d48; color: #fff; font-size: 11px; line-height: 1.3rem; text-align: center; }
.contact__note { margin-top: 0.6rem; font-size: 12.5px; font-weight: 600; color: var(--color-text-muted); }
</style>
