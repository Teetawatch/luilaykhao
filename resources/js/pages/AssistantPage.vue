<template>
  <div class="min-h-screen bg-[var(--color-sand)]">
    <PageHeader
      :title="$t('ถามน้องนำทาง')"
      :crumb-label="$t('ถามน้องนำทาง')"
      :subtitle="$t('พิมพ์แบบที่คิดในหัวได้เลย เช่น งบเท่าไหร่ ไปกี่วัน ไหวแค่ไหน น้องนำทางจะหาทริปที่เปิดจองอยู่จริงมาให้')"
      container="max-w-2xl px-4 sm:px-6"
    />
    <div class="max-w-2xl mx-auto px-4 sm:px-6 py-6 sm:py-10">
      <!-- แชทเดียวกับปุ่มลอย (บทสนทนาเดียวกัน) แค่ฝังเต็มหน้า -->
      <div class="assistant-frame">
        <BuddyChat :context="{ page: 'other' }" :closable="false" autofocus />
      </div>
    </div>
  </div>
</template>

<script setup>
import PageHeader from '../components/PageHeader.vue';
import BuddyChat from '../components/buddy/BuddyChat.vue';
import { useBuddyStore } from '../stores/buddy';

const buddy = useBuddyStore();
buddy.toggle(false);
buddy.loadHello({ page: 'other' });
</script>

<style scoped>
.assistant-frame {
  height: min(720px, calc(100dvh - 140px));
  min-height: 480px;
  border: 1px solid #DCE8E0;
  border-radius: 20px;
  overflow: hidden;
  background: #fff;
}
</style>
