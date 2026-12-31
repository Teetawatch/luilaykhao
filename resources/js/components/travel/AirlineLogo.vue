<template>
  <!-- โลโก้สายการบินที่ทีมงานอัปโหลดไว้ ไม่มีหรือโหลดไม่ขึ้น = ไม่วาดอะไร ชื่ออยู่ข้าง ๆ แล้ว -->
  <img v-if="url && failed !== url" class="airline-logo" :src="url" alt="" height="28" decoding="async" @error="failed = url" />
</template>

<script setup>
import { ref } from 'vue';

defineProps({ url: { type: String, default: null } });

const failed = ref(null);
</script>

<style scoped>
.airline-logo {
  display: block; flex: none; height: 28px; width: auto; max-width: 84px; object-fit: contain;
  padding: 2px; border: 1px solid #E8EEEF; border-radius: 6px; background: #fff;
}
</style>
