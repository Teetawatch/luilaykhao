<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 0 512 512"
    class="buddy-mascot"
    :class="{ 'is-animated': animated, 'is-waving': wave }"
    role="img"
    :aria-label="$t('น้องนำทาง')"
  >
    <!--
      ลายเส้นเดียวกับไฟล์ public/images/buddy/nong-namtang.svg (แบบที่เจ้าของเลือก 2026-12-20)
      แก้รูปต้องแก้ทั้งสองที่ + luilaykhao-app/assets/images/buddy/nong_namtang.svg
    -->
    <g class="buddy-body" stroke="#00493f" stroke-width="7" stroke-linejoin="round" stroke-linecap="round">
      <g>
        <path fill="#00a586" d="M190 365C153 373 132 420 132 450Q132 479 171 479H341Q380 479 380 450C380 420 359 373 322 365Z" />
        <path stroke="#80e1c9" d="M256 391V475" />
        <path fill="none" stroke-width="22" stroke-linecap="butt" d="M181 478Q187 412 203 377M331 478Q325 412 309 377" />
      </g>
      <path fill="#ff801c" stroke-width="5" d="M193 342Q160 376 218 392Q245 400 277 394L270 413L316 431L298 389Q348 375 319 342Z" />
      <g class="buddy-head">
        <g>
          <path fill="#ffddbc" d="M126 245C126 175 180 130 256 130S386 175 386 245C386 311 328 369 256 369S126 311 126 245Z" />
          <g stroke="none">
            <path fill="#59311f" d="M142 185Q119 196 112 219L127 217Q124 235 130 249L137 232Q164 227 179 201L175 221Q200 220 219 198H300Q317 220 341 221L337 203Q353 229 376 234L382 251Q389 235 386 215L399 218Q396 199 371 184Z" />
            <g class="buddy-eyes" fill="#242c39">
              <ellipse cx="207" cy="257" rx="11.5" ry="18" />
              <ellipse cx="305" cy="257" rx="11.5" ry="18" />
            </g>
            <g fill="#ffa396">
              <ellipse cx="177" cy="292" rx="21" ry="14" />
              <ellipse cx="335" cy="292" rx="21" ry="14" />
            </g>
          </g>
          <path fill="none" stroke="#552d1c" d="M232 295C243 311 269 311 280 295" />
        </g>
        <g>
          <path fill="#00aa87" d="M134 144C143 72 195 27 256 27S369 72 378 144C417 149 438 164 438 174C438 196 324 201 256 201S74 196 74 174C74 164 95 149 134 144Z" />
          <path fill="#00493f" stroke="none" d="M131 138C191 149 321 149 381 138L383 165C332 177 180 177 129 165Z" />
          <circle cx="256" cy="97" r="37" fill="#fff1cb" stroke-width="5" />
          <circle cx="271" cy="82" r="9" fill="#ff9900" stroke="none" />
          <path fill="#00634f" stroke="none" d="M229 113L248 85L260 101L269 91L284 113Z" />
        </g>
      </g>
    </g>
  </svg>
</template>

<script setup>
import { $t } from '../../i18n';

/**
 * มาสคอต "น้องนำทาง" — นักเดินทางหมวกบักเก็ตเขียวมีตราภูเขากับดวงอาทิตย์
 * ผ้าพันคอส้ม แจ็กเก็ตเขียว สายเป้ (แบบที่เจ้าของเลือก 2026-12-20)
 * วาดเป็น SVG ในหน้าเลย จะได้ขยับได้: ลอยเบา ๆ กะพริบตา และ `wave` = เอียงหัวทักทาย
 * (ชื่อ prop เดิมคงไว้ — ตัวนี้ไม่มีมือให้โบก)
 */
defineProps({
  size: { type: Number, default: 56 },
  animated: { type: Boolean, default: true },
  wave: { type: Boolean, default: false },
});
</script>

<style scoped>
.buddy-mascot { overflow: visible; display: block; }
.buddy-body, .buddy-head, .buddy-eyes { transform-box: fill-box; }

.is-animated .buddy-body { animation: buddy-float 3.6s ease-in-out infinite; transform-origin: center bottom; }
.is-animated .buddy-eyes { animation: buddy-blink 4.8s infinite; transform-origin: center; }
.is-waving .buddy-head { animation: buddy-greet 1.1s ease-in-out 2; transform-origin: 50% 100%; }

@keyframes buddy-float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-10px); }
}
@keyframes buddy-blink {
  0%, 92%, 100% { transform: scaleY(1); }
  95% { transform: scaleY(0.1); }
}
@keyframes buddy-greet {
  0%, 100% { transform: rotate(0deg); }
  25% { transform: rotate(-7deg); }
  75% { transform: rotate(6deg); }
}

@media (prefers-reduced-motion: reduce) {
  .buddy-body, .buddy-head, .buddy-eyes { animation: none !important; }
}
</style>
