import { defineStore } from 'pinia';
import api from '../lib/axios';
import { hasSession } from '../lib/authSession';
import { $t } from '../i18n';

/**
 * น้องนำทาง — ผู้ช่วย AI บนปุ่มลอยทุกหน้า (และหน้า /assistant)
 *
 * บทสนทนาเก็บใน sessionStorage: เปลี่ยนหน้า/รีเฟรชแล้วคุยต่อได้ ปิดแท็บแล้วเริ่มใหม่
 * (ไม่เก็บถาวร — คำถามเรื่องการจองไม่ควรค้างในเครื่องคนอื่น) ออกจากระบบแล้วล้างทิ้ง
 *
 * ข้อความตอบมาทั้งก้อน ไม่ใช่สตรีมทีละโทเคน — หน้าบ้านค่อย ๆ พิมพ์ให้ดูเอง (typewriter)
 * ส่วน "steps" เป็นสิ่งที่เซิร์ฟเวอร์ทำจริงในคำขอนั้น ไม่ใช่แอนิเมชันหลอก
 */
const STORAGE_KEY = 'llk_buddy_v1';
const GREETED_KEY = 'llk_buddy_greeted';
const MAX_TURNS = 40;

function restore() {
  try {
    const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) || 'null');
    if (saved && Array.isArray(saved.turns)) {
      // คำตอบที่ค้างพิมพ์อยู่ตอนออกจากหน้า — แสดงเต็มเลย ไม่พิมพ์ซ้ำ
      return saved.turns.map((turn) => ({ ...turn, typing: false, pending: false }));
    }
  } catch {
    // sessionStorage ใช้ไม่ได้ (โหมดส่วนตัวบางเบราว์เซอร์) — เริ่มใหม่เฉย ๆ
  }
  return [];
}

export const useBuddyStore = defineStore('buddy', {
  state: () => ({
    open: false,
    turns: restore(),
    loading: false,
    hello: null,
    helloKey: null,
    handingOff: false,
    // บับเบิลทักทายเหนือปุ่ม — โผล่ครั้งเดียวต่อแท็บ
    greeted: (() => { try { return sessionStorage.getItem(GREETED_KEY) === '1'; } catch { return true; } })(),
  }),

  getters: {
    /** ประวัติสำหรับส่งให้โมเดล — เฉพาะข้อความ ไม่รวมการ์ด/ปุ่ม */
    history: (state) => state.turns
      .filter((turn) => !turn.pending && !turn.error && turn.content)
      .slice(-12)
      .map((turn) => ({ role: turn.role, content: String(turn.content).slice(0, 2000) })),
  },

  actions: {
    persist() {
      try {
        const turns = this.turns.filter((turn) => !turn.pending).slice(-MAX_TURNS);
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ turns }));
      } catch {
        // เต็ม/ปิดใช้ — ไม่เป็นไร
      }
    },

    markGreeted() {
      this.greeted = true;
      try { sessionStorage.setItem(GREETED_KEY, '1'); } catch { /* ignore */ }
    },

    toggle(value) {
      this.open = value === undefined ? !this.open : !!value;
      if (this.open) this.markGreeted();
    },

    /** คำทักทาย + คำถามแนะนำของหน้านี้ (ไม่เรียกโมเดล ไม่เสียเงิน) */
    async loadHello(context) {
      const key = `${context.page}|${context.trip_slug || ''}|${hasSession() ? 1 : 0}`;
      if (this.helloKey === key && this.hello) return;
      this.helloKey = key;
      try {
        const { data } = await api.get('/buddy/hello', {
          params: { page: context.page, trip_slug: context.trip_slug || undefined },
        });
        if (this.helloKey === key) this.hello = data.data;
      } catch {
        if (this.helloKey === key) this.hello = null;
      }
    },

    async ask(text, context) {
      const message = String(text || '').trim().slice(0, 500);
      if (!message || this.loading) return;

      const history = this.history;
      this.turns.push({ role: 'user', content: message, at: Date.now() });
      const answer = { role: 'assistant', content: '', pending: true, typing: false, steps: [], trips: [], actions: [], follow_ups: [], at: Date.now() };
      this.turns.push(answer);
      const index = this.turns.length - 1;
      this.loading = true;

      try {
        const { data } = await api.post('/buddy/ask', {
          message,
          history,
          page: context.page,
          trip_slug: context.trip_slug || undefined,
          booking_ref: context.booking_ref || undefined,
        });
        const body = data.data || {};
        this.turns[index] = {
          ...answer,
          pending: false,
          typing: true,
          content: body.reply || $t('ขออภัยครับ น้องนำทางยังตอบไม่ได้ กรุณาลองถามใหม่อีกครั้งนะครับ'),
          steps: body.steps || [],
          trips: body.trips || [],
          actions: body.actions || [],
          follow_ups: body.follow_ups || [],
          needs_human: !!body.needs_human,
          resting: !!body.resting,
        };
      } catch (error) {
        const status = error?.response?.status;
        this.turns[index] = {
          ...answer,
          pending: false,
          error: true,
          content: error?.response?.data?.message
            || (status === 429
              ? $t('ขออภัยครับ น้องนำทางตอบไม่ทัน กรุณารอสักครู่แล้วถามใหม่อีกครั้งนะครับ')
              : $t('ขออภัยครับ เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่อีกครั้งนะครับ')),
          actions: [{ type: 'support', label: $t('คุยกับทีมงาน') }],
        };
      } finally {
        this.loading = false;
        this.persist();
      }
    },

    finishTyping(turn) {
      turn.typing = false;
      this.persist();
    },

    /** ส่งบทสนทนาให้ทีมงานในศูนย์ช่วยเหลือ — ต้องล็อกอินก่อน */
    async handoff(note = null) {
      if (this.handingOff) return false;
      this.handingOff = true;
      try {
        await api.post('/buddy/handoff', {
          transcript: this.history.slice(-8),
          note: note || undefined,
        });
        return true;
      } finally {
        this.handingOff = false;
      }
    },

    clear() {
      this.turns = [];
      this.persist();
    },
  },
});
