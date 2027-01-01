{{--
    หลายคนในฟอร์มเดียว: เพิ่ม/ลบเพื่อน, "ใช้เหมือนฉัน", ช่องปักหมุด และเลือกที่นั่งให้ทุกคน

    - ผู้กรอกคือคีย์ '' (ช่องไม่มีคำนำหน้า) เพื่อนคือเลขลำดับใน companions[i]
    - ที่นั่งของผู้กรอกเป็น radio ในผังเหมือนเดิม (ไม่มี JavaScript ก็ยังเลือกได้) ของเพื่อน
      เก็บในช่องข้อความของแต่ละคน แตะผังเดียวกันแล้วสคริปต์ลงให้คนที่ถึงคิว
    - โหลดก่อน intake.smart-form ซึ่งเรียก window.intakePeople.ensure() ตอนกู้ร่าง
--}}
<script>
(function () {
    var box = document.querySelector('[data-companions]');
    var form = box && box.closest('form');
    if (!form) { return; }

    var template = form.querySelector('[data-companion-template]');
    var maxPeople = Math.max(0, parseInt(box.dataset.max, 10));
    var partySize = form.querySelector('#party_size');
    var consent = form.querySelector('[data-companion-consent]');
    var addWrap = form.querySelector('[data-add-person-wrap]');

    function people() { return Array.prototype.slice.call(box.querySelectorAll('[data-companion]')); }
    function blockOf(key) { return box.querySelector('[data-companion="' + key + '"]'); }
    function input(key, field) {
        return form.querySelector('[name="' + (key === '' ? field : 'companions[' + key + '][' + field + ']') + '"]');
    }
    function changed() { form.dispatchEvent(new CustomEvent('intake:people')); }

    // ── เพิ่ม / ลบเพื่อน ─────────────────────────────────────────────
    function build(source, key) {
        var holder = document.createElement('div');
        holder.innerHTML = source.innerHTML.replace(/__i__/g, key);
        return holder.firstElementChild;
    }
    function add(key) {
        if (people().length >= maxPeople) { return null; }
        if (key === undefined) {
            key = people().reduce(function (top, block) { return Math.max(top, +block.dataset.companion + 1); }, 0);
        }
        var block = build(template, key);
        box.appendChild(block);
        if (seats) { seats.addRow(key); }
        (window.personInits || []).forEach(function (init) { init(block); });
        sync();
        changed();
        return block;
    }
    function hasData(block) {
        return Array.prototype.some.call(block.querySelectorAll('input, textarea'), function (el) {
            if (el.type === 'file') { return el.files.length > 0; }
            if (el.type === 'radio' || el.type === 'checkbox') { return false; }
            return el.value.trim() !== '' && el.value !== '0';
        });
    }
    function remove(block) {
        if (hasData(block) && !confirm(box.dataset.removeText)) { return; }
        var key = block.dataset.companion;
        block.remove();
        if (seats) { seats.removeRow(key); }
        sync();
        changed();
    }

    var counted = people().length + 1;
    function sync() {
        var list = people();
        list.forEach(function (block, index) {
            block.querySelector('[data-companion-title]').textContent = box.dataset.title.replace('{n}', index + 1);
        });
        if (consent) {
            consent.hidden = list.length === 0;
            consent.querySelector('input').disabled = list.length === 0;
        }
        if (addWrap) { addWrap.hidden = list.length >= maxPeople; }
        // "มากันกี่คน" ต้องไม่น้อยกว่าจำนวนที่กรอกอยู่ และลดตามเมื่อลบคนที่เพิ่งเพิ่ม
        if (partySize) {
            var now = list.length + 1;
            var size = parseInt(partySize.value, 10) || 1;
            if (size < now || (size === counted && now < counted)) {
                partySize.value = now;
                partySize.dispatchEvent(new Event('change', { bubbles: true }));
            }
            counted = now;
        }
        if (seats) { seats.paint(); }
    }

    form.addEventListener('click', function (event) {
        var adder = event.target.closest('[data-add-person]');
        if (adder) {
            var block = add();
            if (!block) { return; }
            if (adder.dataset.addPerson === 'seat') {
                seats.turnTo(block.dataset.companion);
            } else {
                block.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            return;
        }
        var remover = event.target.closest('[data-remove-person]');
        if (remover) { remove(remover.closest('[data-companion]')); }
    });

    // ── "เหมือนฉัน" และช่องปักหมุด ────────────────────────────────────
    // ซ่อนอย่างเดียวไม่พอ ต้อง disabled ทั้ง fieldset ไม่งั้นเบราว์เซอร์ไม่ยอมส่งฟอร์ม
    // เพราะช่องบังคับที่มองไม่เห็น
    function toggle(target, on) { target.hidden = !on; target.disabled = !on; }
    form.addEventListener('change', function (event) {
        var el = event.target;
        var person = el.closest('[data-person]');
        if (!person) { return; }

        if (el.hasAttribute('data-same')) {
            toggle(person.querySelector('[data-same-target="' + el.dataset.same + '"]'), !el.checked);
            changed();
        }
        if (el.type === 'radio' && el.closest('[data-pickup-block]')) {
            var pinBox = person.querySelector('[data-pin-box]');
            var pinRadio = person.querySelector('[data-pin-radio]');
            if (pinBox && pinRadio) { toggle(pinBox, pinRadio.checked); changed(); }
        }
    });

    // ── ที่นั่งของทุกคนในผังเดียว ──────────────────────────────────────
    var seats = (function () {
        var wrap = form.querySelector('[data-seat-wrap]');
        var map = wrap && wrap.querySelector('[data-seat-map]');
        var list = wrap && wrap.querySelector('[data-seat-people]');
        if (!map || !list) { return null; }

        var rowTemplate = list.querySelector('[data-seat-person-template]');
        var adder = wrap.querySelector('[data-add-person]');
        var radios = Array.prototype.slice.call(map.querySelectorAll('input[data-seat]'));
        var free = radios.filter(function (radio) { return !radio.disabled; });
        var turn = '';
        // จำที่นั่งของผู้กรอกไว้เอง: ระหว่าง click ของ radio เบราว์เซอร์สลับ checked ไปก่อนแล้ว
        var lead = (radios.filter(function (radio) { return radio.checked; })[0] || {}).value || '';

        function keys() { return [''].concat(people().map(function (block) { return block.dataset.companion; })); }
        function row(key) { return list.querySelector('[data-seat-person="' + key + '"]'); }
        function store(key) { return row(key).querySelector('[data-companion-seat]'); }
        function seatOf(key) { return key === '' ? lead : store(key).value; }
        function holder(seat) {
            return keys().filter(function (key) { return seatOf(key) === seat; })[0];
        }
        function nameOf(key, index) {
            if (key === '') { return row('').querySelector('[data-seat-name]').textContent; }
            var nick = (input(key, 'nickname') || {}).value || '';
            var full = (input(key, 'name') || {}).value || '';
            return nick.trim() || full.trim().split(/\s+/)[0] || map.dataset.personText.replace('{n}', index);
        }
        function labelOf(seat) {
            var radio = radios.filter(function (item) { return item.value === seat; })[0];
            return radio ? radio.closest('.seat').querySelector('strong').textContent : seat;
        }
        function advance() {
            var all = keys();
            var from = all.indexOf(turn);
            for (var i = 1; i < all.length; i++) {
                var next = all[(from + i) % all.length];
                if (!seatOf(next)) { turn = next; return; }
            }
        }
        function paint() {
            var all = keys();
            var party = all.length > 1;
            if (all.indexOf(turn) < 0) { turn = ''; }

            list.hidden = !party;
            wrap.querySelectorAll('[data-seat-solo]').forEach(function (el) { el.hidden = party; });
            wrap.querySelectorAll('[data-seat-party]').forEach(function (el) { el.hidden = !party; });
            if (adder) { adder.hidden = all.length >= free.length || all.length > maxPeople; }

            var owners = {};
            all.forEach(function (key, index) {
                var line = row(key);
                var seat = seatOf(key);
                var name = nameOf(key, index);
                if (key !== '') {
                    line.querySelector('[data-seat-name]').textContent = name;
                    // ที่ว่างไม่พอทุกคน — คนที่เกินส่งข้อมูลได้โดยไม่มีที่นั่ง
                    store(key).required = index < free.length;
                    store(key).dataset.label = name;
                }
                line.querySelector('[data-seat-of]').textContent = seat ? labelOf(seat) : map.dataset.noneText;
                line.classList.toggle('is-turn', key === turn);
                line.classList.toggle('is-picked', !!seat);
                line.querySelector('button').setAttribute('aria-pressed', key === turn ? 'true' : 'false');
                if (seat) { owners[seat] = { key: key, name: name }; }
            });

            radios.forEach(function (radio) {
                var owner = owners[radio.value];
                radio.closest('.seat').classList.toggle('seat--friend', !!owner && owner.key !== '');
                var who = radio.closest('.seat').querySelector('[data-seat-who]');
                if (who) {
                    who.hidden = !party || !owner;
                    who.textContent = party && owner ? owner.name : '';
                }
            });
        }
        // ค่าที่กู้จากร่างหรือที่ server ส่งกลับ: ที่นั่งอาจถูกคนอื่นจองไปแล้ว
        function keepValid(key) {
            var el = store(key);
            var open = free.some(function (radio) { return radio.value === el.value; });
            var clash = keys().some(function (other) { return other !== key && seatOf(other) === el.value; });
            if (el.value && (!open || clash)) { el.value = ''; }
        }

        map.addEventListener('click', function (event) {
            var radio = event.target;
            if (!radio.matches || !radio.matches('input[data-seat]') || people().length === 0) { return; }

            var owner = holder(radio.value);
            if (owner !== undefined && owner !== turn) {
                // แตะที่นั่งของใคร = จะเปลี่ยนที่นั่งของคนนั้น ไม่ใช่แย่งที่กัน
                event.preventDefault();
                turn = owner;
            } else if (owner === turn) {
                // แตะที่นั่งของตัวเองซ้ำ = ปล่อยที่นั่ง — รถเหลือที่พอดีคนยังสลับที่กันได้
                event.preventDefault();
                if (turn === '') {
                    lead = '';
                    setTimeout(function () { radio.checked = false; radio.dispatchEvent(new Event('input', { bubbles: true })); }, 0);
                } else {
                    store(turn).value = '';
                    store(turn).dispatchEvent(new Event('input', { bubbles: true }));
                }
            } else if (turn !== '') {
                event.preventDefault();
                var el = store(turn);
                el.value = radio.value;
                el.dispatchEvent(new Event('input', { bubbles: true }));
                advance();
            }
            // รอให้เบราว์เซอร์คืนสถานะของ radio ที่ถูก preventDefault ก่อนค่อยวาด
            setTimeout(paint, 0);
        });
        map.addEventListener('change', function (event) {
            if (!event.target.matches('input[data-seat]')) { return; }
            lead = event.target.value;
            if (turn === '') { advance(); }
            paint();
        });
        list.addEventListener('click', function (event) {
            var button = event.target.closest('[data-seat-turn]');
            if (!button) { return; }
            turn = button.closest('[data-seat-person]').dataset.seatPerson;
            paint();
        });
        form.addEventListener('input', function (event) {
            var el = event.target;
            if (el.hasAttribute('data-companion-seat')) {
                keepValid(el.closest('[data-seat-person]').dataset.seatPerson);
                paint();
            } else if (/\[(nickname|name)\]$/.test(el.name || '')) {
                paint();
            }
        });

        return {
            paint: paint,
            turnTo: function (key) { turn = key; paint(); },
            addRow: function (key) {
                if (!row(key)) { list.insertBefore(build(rowTemplate, key), rowTemplate); }
                // ผู้กรอกเลือกของตัวเองแล้ว คิวถัดไปคือเพื่อนที่เพิ่งเพิ่ม
                if (lead && seatOf(turn)) { turn = String(key); }
            },
            removeRow: function (key) { var line = row(key); if (line) { line.remove(); } },
            check: function () { people().forEach(function (block) { keepValid(block.dataset.companion); }); }
        };
    })();

    window.intakePeople = {
        /** สร้างช่องของเพื่อนตามเลขลำดับที่ต้องมี (ใช้ตอนกู้ร่างที่กรอกค้าง) */
        ensure: function (keys) {
            keys.forEach(function (key) { if (!blockOf(key)) { add(key); } });
        }
    };

    if (seats) { seats.check(); }
    sync();
})();
</script>
