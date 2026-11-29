<template>
  <!-- ธงทรงกลมแทนภาษา — วาดเป็น SVG เอง ไม่ใช้ emoji: Windows ไม่มีฟอนต์ธง
       (ขึ้นเป็นตัวอักษร "TH") และแต่ละระบบวาดธงไม่เหมือนกัน
       ทรงเดียวกับ FlagIcon ในแอปลูกค้า: ไทย / สหราชอาณาจักร (อังกฤษ) / จีน -->
  <span class="lang-flag" :style="{ width: `${size}px`, height: `${size}px` }" aria-hidden="true">
    <svg v-if="locale === 'th'" viewBox="0 0 9 6" preserveAspectRatio="xMidYMid slice">
      <rect width="9" height="6" fill="#A51931" />
      <rect y="1" width="9" height="4" fill="#F4F5F8" />
      <rect y="2" width="9" height="2" fill="#2D2A4A" />
    </svg>

    <svg v-else-if="locale === 'en'" viewBox="0 0 60 30" preserveAspectRatio="xMidYMid slice">
      <rect width="60" height="30" fill="#012169" />
      <path d="M0,0 L60,30 M60,0 L0,30" stroke="#FFF" stroke-width="6" />
      <path d="M0,0 L60,30 M60,0 L0,30" stroke="#C8102E" stroke-width="2" />
      <path d="M30,0 V30 M0,15 H60" stroke="#FFF" stroke-width="10" />
      <path d="M30,0 V30 M0,15 H60" stroke="#C8102E" stroke-width="6" />
    </svg>

    <svg v-else-if="locale === 'zh'" viewBox="0 0 30 20" preserveAspectRatio="xMidYMid slice">
      <rect width="30" height="20" fill="#EE1C25" />
      <polygon v-for="(star, i) in CHINA_STARS" :key="i" :points="star" fill="#FFFF00" />
    </svg>
  </span>
</template>

<script setup>
defineProps({
  locale: { type: String, required: true },
  size: { type: Number, default: 20 },
});

/** จุดของดาวห้าแฉก ศูนย์กลาง (cx, cy) รัศมี r หมุนให้แฉกบนชี้ไปทาง angle (เรเดียน) */
function star(cx, cy, r, angle = -Math.PI / 2) {
  const points = [];
  for (let i = 0; i < 10; i++) {
    const radius = i % 2 === 0 ? r : r * 0.382;
    const a = angle + (i * Math.PI) / 5;
    points.push(`${(cx + radius * Math.cos(a)).toFixed(3)},${(cy + radius * Math.sin(a)).toFixed(3)}`);
  }

  return points.join(' ');
}

// ดาวดวงเล็กหันแฉกหนึ่งเข้าหาดาวดวงใหญ่ ตามแบบธงจริง (ตาราง 30×20)
const BIG = [5, 5];
const CHINA_STARS = [
  star(BIG[0], BIG[1], 3),
  ...[[10, 2], [12, 4], [12, 7], [10, 9]].map(([x, y]) => star(x, y, 1, Math.atan2(BIG[1] - y, BIG[0] - x))),
];
</script>

<style scoped>
.lang-flag {
  display: inline-flex;
  flex-shrink: 0;
  overflow: hidden;
  border-radius: 9999px;
  position: relative;
}
.lang-flag svg {
  width: 100%;
  height: 100%;
  display: block;
}
/* ขอบบาง ๆ วาดทับธง ให้แถบขาวของธงไม่จมพื้นขาว */
.lang-flag::after {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: inherit;
  box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.12);
}
</style>
