import { getCurrentInstance } from 'vue';
import axios from 'axios';
import { API_BASE_URL, CLIENT_HEADERS } from './apiBase';
import { authHeaders } from './authSession';

/**
 * Reverb (laravel-echo + pusher-js) แบบโหลดเมื่อจำเป็น
 *
 * เดิม bootstrap.js สร้าง window.Echo ตั้งแต่เปิดเว็บทุกหน้า — ทุกคน (รวมคนไม่ล็อกอิน)
 * ต้องโหลด chunk realtime ~73 kB แล้วเปิด WebSocket ค้างไว้ ทั้งที่ใช้จริงแค่หน้าแชท/ซัพพอร์ต/
 * หน้าแอดมินไม่กี่หน้า ตอนนี้หน้าเหล่านั้นเรียก useEchoReady() แล้วค่อยโหลด
 * window.Echo ยังถูกตั้งไว้เหมือนเดิม โค้ดเดิมที่อ่าน window.Echo จึงใช้ต่อได้
 */

let pending = null;

export function ensureEcho() {
  if (typeof window === 'undefined') return Promise.resolve(null);
  if (window.Echo) return Promise.resolve(window.Echo);
  if (!import.meta.env.VITE_REVERB_APP_KEY) return Promise.resolve(null);
  if (!pending) {
    pending = Promise.all([import('laravel-echo'), import('pusher-js')])
      .then(([{ default: Echo }, { default: Pusher }]) => {
        window.Pusher = Pusher;
        window.Echo = new Echo({
          broadcaster: 'reverb',
          key: import.meta.env.VITE_REVERB_APP_KEY,
          wsHost: import.meta.env.VITE_REVERB_HOST,
          wsPort: import.meta.env.VITE_REVERB_PORT ?? 8080,
          wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
          forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
          enabledTransports: ['ws', 'wss'],
          // Private channels (เช่น แชทกลุ่ม) ยืนยันสิทธิ์ผ่าน API ด้วย cookie เข้าสู่ระบบของเว็บ
          authorizer: (channel) => ({
            authorize: (socketId, callback) => {
              axios
                .post(
                  `${API_BASE_URL}/broadcasting/auth`,
                  { socket_id: socketId, channel_name: channel.name },
                  {
                    headers: {
                      ...CLIENT_HEADERS,
                      'X-Requested-With': 'XMLHttpRequest',
                      // cookie HttpOnly ไปกับ request เอง — ดู authHeaders()
                      ...authHeaders(),
                    },
                  },
                )
                .then((response) => callback(null, response.data))
                .catch((error) => callback(error));
            },
          }),
        });
        return window.Echo;
      })
      .catch((error) => {
        console.error(error);
        pending = null; // เปิดหน้าใหม่ครั้งหน้าลองโหลดอีกได้
        return null;
      });
  }
  return pending;
}

/**
 * เรียกใน setup ของหน้าที่ใช้ realtime — เริ่มโหลด Echo ทันที แล้วคืน whenEcho(run, fallback)
 * สำหรับใช้ในฟังก์ชัน subscribe:
 *
 *   if (!window.Echo) return whenEcho(() => subscribe(id), startPolling);
 *
 * run ถูกเรียกเมื่อ Echo พร้อม — ไม่เรียกถ้าหน้าถูกปิดไปก่อน (กัน channel ค้างหลังออกจากหน้า)
 * fallback ถูกเรียกเมื่อโหลด Echo ไม่ได้ (ไม่มี key / เน็ตหลุด)
 */
export function useEchoReady() {
  const instance = getCurrentInstance();
  ensureEcho();
  return function whenEcho(run, fallback) {
    ensureEcho().then((echo) => {
      if (instance?.isUnmounted) return;
      if (echo) run();
      else if (typeof fallback === 'function') fallback();
    });
  };
}
