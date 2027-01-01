/**
 * ปักหมุดจุดรับในฟอร์มกรอกข้อมูลของลูกค้า (Blade: /r/{token}, /g/{token})
 *
 * มาร์กอัปอยู่ใน intake/pickup-choice.blade.php (`[data-pin-box]` ต่อหนึ่งคน) และข้อความ
 * กับเขตรับอยู่ใน `#intake-pin-config` ที่เดียว แผนที่มีแผ่นเดียวใช้ร่วมกันทุกคนในฟอร์ม:
 * หมุดอยู่กลางจอ เลื่อนแผนที่ให้ตรงแล้วกดใช้ — แม่นกว่าการแตะบนจอเล็ก
 *
 * เขตรับฟรี/ค่ารับนอกเขตที่นี่แค่บอกล่วงหน้า เซิร์ฟเวอร์ตัดสินเองทุกครั้ง
 */
import { loadLeaflet } from './lib/leaflet';
import { addBaseTiles } from './lib/mapTiles';
import { normalizeZone, pickupZoneCheck } from './lib/pickupZone';

const configNode = document.getElementById('intake-pin-config');
const config = configNode ? JSON.parse(configNode.textContent) : null;

if (config) start(config);

function start({ hotel, zone, outside_fee: outsideFee, lat, lng, text }) {
  const trip = { pickup_zone: zone, pickup_outside_fee: outsideFee };
  const polygon = normalizeZone(zone);

  let sheet = null;
  let map = null;
  let box = null; // [data-pin-box] ของคนที่กำลังปัก
  let found = ''; // ชื่อสถานที่จากผลค้นหา ใช้เติมช่องชื่อให้ถ้ายังว่าง
  let opener = null;

  const fmt = (template, values) => template.replace(/\{(\w+)\}/g, (all, key) => values[key] ?? all);
  const money = (amount) => Number(amount).toLocaleString('en-US');

  function zoneMessage(atLat, atLng) {
    if (!hotel || !polygon) return { allowed: true, message: '' };
    const check = pickupZoneCheck(trip, atLat, atLng);
    if (!check.allowed) return { allowed: false, message: text.outside };
    if (check.inside) return { allowed: true, message: '' };
    return { allowed: true, message: check.fee > 0 ? fmt(text.fee, { fee: money(check.fee) }) : '' };
  }

  // ── แผ่นแผนที่ ────────────────────────────────────────────────────
  function buildSheet() {
    sheet = document.createElement('div');
    sheet.className = 'pin-sheet';
    sheet.setAttribute('role', 'dialog');
    sheet.setAttribute('aria-modal', 'true');
    sheet.setAttribute('aria-label', text.title);
    sheet.innerHTML = `
      <div class="pin-sheet-panel">
        <div class="pin-sheet-head"><strong></strong><button type="button" data-close>×</button></div>
        <div class="pin-sheet-search">
          <input type="text" autocomplete="off" enterkeyhint="search">
          <ul hidden></ul>
        </div>
        <div class="pin-sheet-map">
          <div data-map></div>
          <span class="pin-sheet-mark" aria-hidden="true"><svg viewBox="0 0 32 42"><path d="M16 41S30 26.5 30 15.5A14 14 0 0 0 2 15.5C2 26.5 16 41 16 41Z"/><circle cx="16" cy="15.5" r="5"/></svg></span>
          <div class="pin-sheet-fail" hidden><p></p><button type="button" class="btn btn--ghost" data-retry></button></div>
        </div>
        <div class="pin-sheet-foot">
          <p data-message></p>
          <div><button type="button" class="btn btn--ghost" data-locate></button><button type="button" class="btn" data-use disabled></button></div>
        </div>
      </div>`;
    const q = (selector) => sheet.querySelector(selector);
    q('.pin-sheet-head strong').textContent = text.title;
    q('[data-close]').setAttribute('aria-label', text.close);
    q('input').placeholder = text.search;
    q('input').setAttribute('aria-label', text.search);
    q('.pin-sheet-fail p').textContent = text.map_failed;
    q('[data-retry]').textContent = text.retry;
    q('[data-locate]').textContent = text.locate;
    q('[data-use]').textContent = text.use;
    document.body.appendChild(sheet);

    q('[data-close]').addEventListener('click', close);
    q('[data-retry]').addEventListener('click', showMap);
    q('[data-use]').addEventListener('click', use);
    q('[data-locate]').addEventListener('click', locate);
    sheet.addEventListener('click', (event) => { if (event.target === sheet) close(); });
    sheet.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') close();
      if (event.key === 'Tab') keepFocus(event);
    });
    bindSearch(q('input'), q('ul'));
  }

  function keepFocus(event) {
    const items = [...sheet.querySelectorAll('button, input, a[href]')].filter((el) => !el.disabled && el.getClientRects().length);
    const edge = event.shiftKey ? items[0] : items[items.length - 1];
    if (document.activeElement === edge) {
      event.preventDefault();
      (event.shiftKey ? items[items.length - 1] : items[0]).focus();
    }
  }

  function say(message, isError = false) {
    const line = sheet.querySelector('[data-message]');
    line.textContent = message || text.hint;
    line.classList.toggle('is-error', isError);
  }

  function checkCentre() {
    const centre = map.getCenter();
    const { allowed, message } = zoneMessage(centre.lat, centre.lng);
    sheet.querySelector('[data-use]').disabled = !allowed;
    say(message, !allowed);
  }

  async function showMap() {
    const fail = sheet.querySelector('.pin-sheet-fail');
    fail.hidden = true;
    let L;
    try {
      L = await loadLeaflet();
    } catch {
      fail.hidden = false;
      return;
    }
    if (!sheet.classList.contains('is-open')) return;

    if (!map) {
      map = L.map(sheet.querySelector('[data-map]'), { zoomControl: true });
      addBaseTiles(L, map);
      if (polygon) {
        L.polygon(polygon, { color: '#15803D', weight: 2, fillColor: '#15803D', fillOpacity: 0.1, interactive: false }).addTo(map);
      }
      map.on('movestart', () => { sheet.querySelector('[data-use]').disabled = true; });
      map.on('moveend', checkCentre);
      // ลากแผนที่เอง = ไม่ใช่สถานที่ที่ค้นเจอแล้ว
      map.on('dragstart', () => { found = ''; });
    }
    map.invalidateSize();

    const savedLat = parseFloat(box.querySelector('[data-pin-lat]').value);
    const savedLng = parseFloat(box.querySelector('[data-pin-lng]').value);
    if (Number.isFinite(savedLat) && Number.isFinite(savedLng)) {
      map.setView([savedLat, savedLng], 17, { animate: false });
    } else if (polygon) {
      map.fitBounds(polygon, { animate: false });
    } else {
      map.setView([lat, lng], 13, { animate: false });
    }
    checkCentre();
  }

  function locate() {
    if (!navigator.geolocation || !map) { say(text.locate_failed, true); return; }
    say(text.locating);
    navigator.geolocation.getCurrentPosition(
      ({ coords }) => { found = ''; map.setView([coords.latitude, coords.longitude], 17, { animate: false }); checkCentre(); },
      () => say(text.locate_failed, true),
      { enableHighAccuracy: true, timeout: 10000 },
    );
  }

  // ── ค้นหาสถานที่ ──────────────────────────────────────────────────
  function bindSearch(input, list) {
    let timer = null;
    let asked = 0;

    const show = (rows) => { list.replaceChildren(...rows); list.hidden = rows.length === 0; };
    const note = (message) => {
      const row = document.createElement('li');
      row.className = 'is-note';
      row.textContent = message;
      return row;
    };

    async function search() {
      const q = input.value.trim();
      const turn = ++asked;
      if (q.length < 3) { show([]); return; }
      show([note(text.searching)]);
      const near = map ? map.getCenter() : { lat, lng };
      try {
        const response = await fetch(`/api/v1/geo/search?${new URLSearchParams({ q, lat: near.lat, lng: near.lng })}`, {
          headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error(String(response.status));
        const results = (await response.json())?.data?.results ?? [];
        if (turn !== asked) return;
        show(results.length ? results.map(row) : [note(text.no_results)]);
      } catch {
        if (turn === asked) show([note(text.search_failed)]);
      }
    }

    function row(place) {
      const item = document.createElement('li');
      const button = document.createElement('button');
      button.type = 'button';
      const name = document.createElement('strong');
      name.textContent = place.name;
      const label = document.createElement('span');
      label.textContent = place.label;
      button.append(name, label);
      button.addEventListener('click', () => {
        if (!map) return;
        found = place.name || '';
        show([]);
        input.value = place.name;
        map.setView([place.lat, place.lng], 17, { animate: false });
        checkCentre();
      });
      item.append(button);
      return item;
    }

    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 600); });
    input.addEventListener('keydown', (event) => {
      if (event.key !== 'Enter') return;
      event.preventDefault();
      clearTimeout(timer);
      search();
    });
    sheet.reset = () => { clearTimeout(timer); asked++; input.value = ''; show([]); };
  }

  // ── เปิด / ปิด / ใช้ตำแหน่ง ──────────────────────────────────────
  function open(button) {
    if (!sheet) buildSheet();
    opener = button;
    box = button.closest('[data-pin-box]');
    found = '';
    sheet.reset();
    sheet.classList.add('is-open');
    document.documentElement.style.overflow = 'hidden';
    say('');
    sheet.querySelector('[data-close]').focus();
    showMap();
  }

  function close() {
    sheet.classList.remove('is-open');
    document.documentElement.style.overflow = '';
    opener?.focus({ preventScroll: true });
  }

  function put(input, value) {
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function use() {
    // ซูมออกแล้วเลื่อนข้ามเส้นวันที่ได้ ลองจิจูดจึงต้องพับกลับมาในช่วงปกติ
    const centre = map.getCenter().wrap();
    put(box.querySelector('[data-pin-lng]'), centre.lng.toFixed(6));
    put(box.querySelector('[data-pin-lat]'), centre.lat.toFixed(6));
    const label = box.querySelector('[data-pin-label]');
    if (found && !label.value.trim()) put(label, found);
    close();
  }

  // ── สถานะของปุ่มในฟอร์ม ───────────────────────────────────────────
  function paint(pinBox) {
    const atLat = parseFloat(pinBox.querySelector('[data-pin-lat]').value);
    const atLng = parseFloat(pinBox.querySelector('[data-pin-lng]').value);
    const set = Number.isFinite(atLat) && Number.isFinite(atLng);
    pinBox.querySelector('[data-pin-open]').classList.toggle('pin-open--set', set);
    pinBox.querySelector('[data-pin-status]').textContent = set ? text.set : text.unset;
    pinBox.querySelector('[data-pin-edit]').hidden = !set;
    const clear = pinBox.querySelector('[data-pin-clear]');
    if (clear) clear.hidden = !set;
    const fee = pinBox.querySelector('[data-pin-fee]');
    fee.textContent = set ? zoneMessage(atLat, atLng).message : '';
    fee.hidden = !fee.textContent;
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest?.('[data-pin-open]');
    if (button) { open(button); return; }

    const clear = event.target.closest?.('[data-pin-clear]');
    if (clear) {
      const pinBox = clear.closest('[data-pin-box]');
      ['[data-pin-lng]', '[data-pin-lat]', '[data-pin-label]'].forEach((selector) => put(pinBox.querySelector(selector), ''));
    }
  });
  // รวมถึงค่าที่ตัวช่วยกรอกกู้จากร่างมาใส่ให้
  document.addEventListener('input', (event) => {
    if (event.target.matches?.('[data-pin-lat], [data-pin-lng]')) paint(event.target.closest('[data-pin-box]'));
  });
  document.querySelectorAll('[data-pin-box]').forEach(paint);
}
