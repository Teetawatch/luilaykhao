import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

// Reverb (window.Echo) ไม่ได้สร้างที่นี่แล้ว — หน้าที่ใช้ realtime เรียก useEchoReady()
// จาก lib/echo.js ซึ่งโหลด laravel-echo/pusher-js เมื่อจำเป็นเท่านั้น
