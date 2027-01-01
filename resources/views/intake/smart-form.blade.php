{{--
    ตัวช่วยกรอกของฟอร์ม `form[data-smart]` (/r/ และ /g/) — ทำงานบนเบราว์เซอร์อย่างเดียว
    ฝั่ง server ยังตรวจทุกอย่างเองเสมอ สคริปต์นี้แค่ช่วยให้รู้ตัวเร็วขึ้น

    - ความคืบหน้า: เส้นบนสุด + แถบล่าง "กรอกแล้ว X จาก Y" ปุ่มพาไปช่องที่ยังขาด และ
      ป้าย "ครบแล้ว" ท้ายหัวข้อแต่ละส่วน นับเฉพาะช่องบังคับที่มองเห็นและไม่ถูกปิด
      (ช่องของคนไทย/ชาวต่างชาติที่ซ่อนอยู่ถูก disable โดย nationality-toggle)
    - ตรวจสด: checksum บัตรประชาชน, ชื่อไทย (ชี้ไปปุ่ม "ชาวต่างชาติ" ถ้าพิมพ์อังกฤษ),
      เบอร์ 10 หลัก, อีเมลสะกดผิด (gmial → gmail), อายุจากวันเกิด, พาสปอร์ต 6 เดือน,
      เบอร์ฉุกเฉินซ้ำเบอร์ตัวเอง, เติมชื่ออังกฤษจากชื่อของชาวต่างชาติ
    - ข้อผิดพลาดจาก server (#intake-errors) ไปอยู่ใต้ช่องของมัน แล้วเลื่อนไปช่องแรก
    - ร่างที่กรอกค้าง เก็บในเครื่อง 24 ชม. (เบราว์เซอร์ในแอปแชทชอบโหลดหน้าใหม่ตอนสลับแอป)
      ไม่เก็บเลขบัตร/พาสปอร์ต/วันเกิด/ข้อมูลสุขภาพ — ลบทิ้งทันทีที่กดส่ง
--}}
@php
    $smartText = [
        'idShort' => __('เลขบัตรประชาชนต้องมี 13 หลัก'),
        'idBad' => __('เลขบัตรประชาชนไม่ถูกต้อง ลองตรวจอีกครั้ง'),
        'nameThai' => __('กรอกชื่อเป็นภาษาไทยตามบัตรประชาชน'),
        'iAmForeign' => __('ฉันเป็นชาวต่างชาติ'),
        'nameSurname' => __('ใส่นามสกุลด้วย (เว้นวรรคระหว่างชื่อกับนามสกุล)'),
        'nameEnFilled' => __('เติมจากชื่อด้านบนให้แล้ว ตรวจให้ตรงกับพาสปอร์ต'),
        'latinOnly' => __('กรอกได้เฉพาะตัวอักษรภาษาอังกฤษ'),
        'phone10' => __('เบอร์มือถือไทยต้องมี 10 หลัก'),
        'samePhone' => __('ควรเป็นเบอร์ของคนอื่น ที่ติดต่อได้ตอนคุณอยู่ระหว่างทริป'),
        'emailBad' => __('รูปแบบอีเมลไม่ถูกต้อง'),
        'emailMean' => __('หมายถึง :email ใช่ไหม', ['email' => '{email}']),
        'useIt' => __('ใช้อันนี้'),
        'age' => __('อายุ :age ปี', ['age' => '{age}']),
        'ageOdd' => __('วันเกิดดูไม่ถูกต้อง ลองตรวจปีเกิดอีกครั้ง'),
        'passportBad' => __('เลขที่พาสปอร์ตไม่ถูกต้อง'),
        'passport6' => __('พาสปอร์ตต้องมีอายุเหลืออย่างน้อย 6 เดือนนับจากวันเดินทาง'),
        'passportExpired' => __('พาสปอร์ตหมดอายุแล้ว'),
        'progress' => __('กรอกแล้ว :done จาก :total ช่อง', ['done' => '{done}', 'total' => '{total}']),
        'next' => __('ถัดไป: :label', ['label' => '{label}']),
        'go' => __('ไปต่อ'),
        'ready' => __('พร้อมส่งแล้ว'),
        'readySub' => __('ครบทุกช่องที่จำเป็น'),
        'missing' => __('ยังไม่ได้กรอกช่องนี้'),
        'stepDone' => __('ครบแล้ว'),
        'consent' => __('ความยินยอม'),
        'ofPerson' => __(':label ของ:person', ['label' => '{label}', 'person' => '{person}']),
        'restored' => __('กู้ข้อมูลที่กรอกค้างไว้ให้แล้ว'),
        'startOver' => __('เริ่มใหม่'),
    ];
@endphp
<script>
(function () {
    var form = document.querySelector('form[data-smart]');
    if (!form) return;

    var T = @json($smartText);
    var departure = form.getAttribute('data-departure') || '';
    var DRAFT_KEY = 'llk-intake:' + location.pathname;
    var DRAFT_TTL = 24 * 60 * 60 * 1000;
    // ข้อมูลอ่อนไหว — ไม่เคยเขียนลงเครื่อง (มือถือเครื่องเดียวอาจมีหลายคนใช้)
    var NEVER_STORE = ['_token', 'id_card', 'passport_no', 'passport_expires_at', 'birth_date',
        'allergies', 'health_notes', 'consent', 'consent_companions', 'border_pass_front', 'border_pass_back'];

    function fmt(text, values) {
        return text.replace(/\{(\w+)\}/g, function (all, key) { return values[key] != null ? values[key] : all; });
    }
    function esc(name) { return window.CSS && CSS.escape ? CSS.escape(name) : name.replace(/"/g, '\\"'); }
    // ช่องของเพื่อนชื่อ companions[i][phone] — กฎและรายการห้ามเก็บดูจากชื่อช่องข้างใน
    function base(el) { return (el.name || '').replace(/^companions\[\w+\]\[(\w+)\]/, '$1'); }
    function personOf(el) { return el.closest('[data-person]') || form; }
    // ไม่บอก near = ชื่อเต็มของช่อง; บอก near = ช่องนั้นของคนเดียวกัน
    function field(name, near) {
        var person = near && near.closest('[data-companion]');
        if (person) name = 'companions[' + person.getAttribute('data-companion') + '][' + name + ']';
        var all = form.querySelectorAll('[name="' + esc(name) + '"]');
        // ชื่อ/เลขพาสปอร์ตมีสองชุดในบางทริป — เอาชุดที่เปิดอยู่
        return Array.prototype.filter.call(all, shown)[0] || all[0] || null;
    }
    function isThai(el) {
        var picked = personOf(el).querySelector('input[data-citizenship]:checked');
        return !picked || picked.value !== 'foreign';
    }
    function shown(el) {
        return !el.disabled && !el.closest('[hidden]') && el.getClientRects().length > 0;
    }

    // ── กล่องของช่อง + ข้อความใต้ช่อง ─────────────────────────────────
    function boxOf(el) {
        // รูปบัตรสองใบอยู่ในกล่องคำถามเดียวกัน — ข้อความเตือนต้องอยู่ใต้ใบที่ขาด
        if (el.type === 'file') return el.closest('label') || el.parentElement;
        if (el.hasAttribute('data-companion-seat')) return el.closest('.seat-person');
        return el.closest('.f') || el.closest('.pickups, .pills, .choices, .check') || el.parentElement;
    }
    function setMsg(el, kind, text, action) {
        var box = boxOf(el);
        if (!box) return;
        var msg = box.__msg;
        if (!text) {
            if (msg) { msg.remove(); box.__msg = null; }
            box.classList.remove('has-error');
            return;
        }
        if (!msg) {
            msg = document.createElement('p');
            box.__msg = msg;
            if (box.classList.contains('f')) box.appendChild(msg);
            else box.parentNode.insertBefore(msg, box.nextSibling);
        }
        msg.className = 'field-msg field-msg--' + kind;
        msg.textContent = text + (action ? ' ' : '');
        if (action) {
            var button = document.createElement('button');
            button.type = 'button';
            button.textContent = action.label;
            button.addEventListener('click', action.run);
            msg.appendChild(button);
        }
        box.classList.toggle('has-error', kind === 'error');
        if (kind === 'error') box.classList.remove('is-ok');
    }
    function setOk(el, ok) {
        var box = boxOf(el);
        if (box && box.classList.contains('f')) box.classList.toggle('is-ok', !!ok);
    }
    function hasError(el) {
        var box = boxOf(el);
        return !!(box && box.classList.contains('has-error'));
    }

    // ── กฎตรวจสด ─────────────────────────────────────────────────────
    function digits(value) { return String(value || '').replace(/\D/g, ''); }

    function validThaiId(id) {
        if (!/^\d{13}$/.test(id)) return false;
        var sum = 0;
        for (var i = 0; i < 12; i++) sum += parseInt(id.charAt(i), 10) * (13 - i);
        return (11 - (sum % 11)) % 10 === parseInt(id.charAt(12), 10);
    }

    function distance(a, b) {
        var row = [];
        for (var j = 0; j <= b.length; j++) row[j] = j;
        for (var i = 1; i <= a.length; i++) {
            var prev = row[0];
            row[0] = i;
            for (var k = 1; k <= b.length; k++) {
                var keep = row[k];
                row[k] = Math.min(row[k] + 1, row[k - 1] + 1, prev + (a.charAt(i - 1) === b.charAt(k - 1) ? 0 : 1));
                prev = keep;
            }
        }
        return row[b.length];
    }
    var MAIL_DOMAINS = ['gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'icloud.com', 'live.com', 'hotmail.co.th', 'yahoo.co.th'];

    function formatThaiPhone(input) {
        var raw = input.value.trim();
        if (raw.charAt(0) === '+') return;
        var d = digits(raw);
        if (d.length === 10) input.value = d.slice(0, 3) + '-' + d.slice(3, 6) + '-' + d.slice(6);
    }

    var checks = {
        id_card: function (el, final) {
            var d = digits(el.value);
            if (!d) return setMsg(el), setOk(el, false);
            if (d.length < 13) return final ? (setMsg(el, 'error', T.idShort), setOk(el, false)) : (setMsg(el), setOk(el, false));
            if (!validThaiId(d)) return setMsg(el, 'error', T.idBad), setOk(el, false);
            setMsg(el); setOk(el, true);
        },
        name: function (el, final) {
            var value = el.value.trim();
            if (!value) return setMsg(el), setOk(el, false);
            if (isThai(el)) {
                if (/[A-Za-z]/.test(value)) {
                    var foreign = personOf(el).querySelector('input[data-citizenship][value="foreign"]');
                    return setMsg(el, 'error', T.nameThai, foreign ? { label: T.iAmForeign, run: function () {
                        foreign.checked = true;
                        foreign.dispatchEvent(new Event('change', { bubbles: true }));
                        checks.name(el, true);
                        foreign.closest('.f').scrollIntoView({ block: 'center' });
                    } } : null), setOk(el, false);
                }
                if (final && !/\S\s+\S/.test(value)) return setMsg(el, 'warn', T.nameSurname), setOk(el, false);
            } else if (final) {
                var en = field('name_en', el);
                if (en && shown(en) && !en.value.trim() && /^[A-Za-z\s.'-]+$/.test(value)) {
                    en.value = value.toUpperCase().replace(/\s+/g, ' ');
                    setMsg(en, 'info', T.nameEnFilled);
                    setOk(en, true);
                }
            }
            setMsg(el); setOk(el, true);
        },
        name_en: function (el) {
            el.value = el.value.toUpperCase();
            if (!el.value.trim()) return setMsg(el), setOk(el, false);
            if (!/^[A-Z\s.'-]+$/.test(el.value)) return setMsg(el, 'error', T.latinOnly), setOk(el, false);
            if (!el.__msg || el.__msg.className.indexOf('info') < 0) setMsg(el);
            setOk(el, true);
        },
        phone: function (el, final) {
            var raw = el.value.trim();
            if (!raw) return setMsg(el), setOk(el, false);
            if (final) formatThaiPhone(el);
            var d = digits(raw);
            var intl = raw.charAt(0) === '+' || !isThai(el) && d.charAt(0) !== '0';
            var ok = intl ? d.length >= 8 && d.length <= 15 : d.length === 10;
            if (!ok && final) return setMsg(el, 'error', intl ? @json(__('เบอร์ต่างประเทศใส่รหัสประเทศด้วย')) : T.phone10), setOk(el, false);
            if (ok && base(el) === 'emergency_phone') {
                var own = field('phone', el);
                if (own && digits(own.value) === d) return setMsg(el, 'warn', T.samePhone), setOk(el, false);
            }
            setMsg(el); setOk(el, ok);
        },
        email: function (el, final) {
            var value = el.value.trim();
            if (!value) return setMsg(el), setOk(el, false);
            var ok = /^[\x21-\x3F\x41-\x7E]+@[^\s@]+\.[^\s@]{2,}$/.test(value);
            if (!ok) return final ? (setMsg(el, 'error', T.emailBad), setOk(el, false)) : (setMsg(el), setOk(el, false));
            var parts = value.split('@');
            var domain = parts[1].toLowerCase();
            if (MAIL_DOMAINS.indexOf(domain) < 0) {
                var best = null;
                MAIL_DOMAINS.forEach(function (candidate) {
                    var d = distance(domain, candidate);
                    if (d > 0 && d <= 2 && (!best || d < best.d)) best = { d: d, domain: candidate };
                });
                if (best) {
                    var fixed = parts[0] + '@' + best.domain;
                    return setMsg(el, 'warn', fmt(T.emailMean, { email: fixed }), { label: T.useIt, run: function () {
                        el.value = fixed;
                        checks.email(el, true);
                        refresh();
                    } }), setOk(el, false);
                }
            }
            setMsg(el); setOk(el, true);
        },
        birth_date: function (el) {
            if (!el.value) return setMsg(el);
            var born = new Date(el.value + 'T00:00:00');
            var now = new Date();
            var age = now.getFullYear() - born.getFullYear()
                - ((now.getMonth() < born.getMonth() || (now.getMonth() === born.getMonth() && now.getDate() < born.getDate())) ? 1 : 0);
            if (isNaN(age) || age < 1 || age > 100) return setMsg(el, 'error', T.ageOdd);
            setMsg(el, 'info', fmt(T.age, { age: age }));
        },
        passport_no: function (el, final) {
            el.value = el.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
            if (!el.value) return setMsg(el), setOk(el, false);
            if (!/^[A-Z0-9]{5,20}$/.test(el.value)) return final ? (setMsg(el, 'error', T.passportBad), setOk(el, false)) : setMsg(el);
            setMsg(el); setOk(el, true);
        },
        passport_expires_at: function (el) {
            if (!el.value) return setMsg(el);
            var today = new Date().toISOString().slice(0, 10);
            if (el.value <= today) return setMsg(el, 'error', T.passportExpired);
            if (departure) {
                var limit = new Date(departure + 'T00:00:00');
                limit.setMonth(limit.getMonth() + 6);
                if (new Date(el.value + 'T00:00:00') < limit) return setMsg(el, 'error', T.passport6);
            }
            setMsg(el);
        }
    };
    checks.emergency_phone = checks.phone;

    function runCheck(el, final) {
        var check = checks[base(el)];
        if (check && !el.disabled) check(el, final);
    }

    // ── ช่องบังคับ + ความคืบหน้า ───────────────────────────────────────
    function required() {
        var seen = {}, list = [];
        form.querySelectorAll('input[required], select[required], textarea[required]').forEach(function (el) {
            if (el.type === 'hidden' || !shown(el)) return;
            var key = el.type === 'radio' ? 'radio:' + el.name : (el.name || el.id);
            if (seen[key]) return;
            seen[key] = true;
            list.push({ el: el, done: filled(el) });
        });
        return list;
    }
    function filled(el) {
        if (el.type === 'radio') return !!form.querySelector('input[type=radio][name="' + esc(el.name) + '"]:checked');
        if (el.type === 'checkbox') return el.checked;
        if (el.type === 'file') return !!(el.files && el.files.length);
        return el.value.trim() !== '' && !hasError(el);
    }
    function labelOf(el) {
        var label = bareLabel(el);
        var person = el.closest('[data-companion]');
        return person && label
            ? fmt(T.ofPerson, { label: label, person: person.querySelector('[data-companion-title]').textContent })
            : label;
    }
    function bareLabel(el) {
        if (el.type === 'checkbox' && /^consent/.test(el.name)) return T.consent;
        var box = boxOf(el);
        // ช่องที่สคริปต์กรอกให้ (ที่นั่งของเพื่อน, หมุด) และรายการที่ไม่มีป้ายของตัวเอง
        if (el.hasAttribute('data-companion-seat')) return el.getAttribute('aria-label') + ' · ' + (el.dataset.label || '');
        var named = el.closest('[data-label]');
        if (named) return named.getAttribute('data-label');
        if (el.type === 'file') return box.firstChild.textContent.replace(/\*/g, '').trim();
        var label = box && box.querySelector('label.field, span.field');
        if (!label && el.type === 'radio') {
            var step = stepBefore(el);
            label = step && step.querySelector('h2');
        }
        return label ? label.textContent.replace(/\*/g, '').trim() : '';
    }

    // เพิ่ม/ลบเพื่อนได้ระหว่างทาง หัวข้อจึงหาใหม่ทุกครั้งที่นับ
    var steps = [];
    function findSteps() { steps = Array.prototype.slice.call(form.querySelectorAll('.step')); }
    findSteps();
    function stepBefore(el) {
        var found = null;
        steps.forEach(function (step) {
            if (step.compareDocumentPosition(el) & Node.DOCUMENT_POSITION_FOLLOWING) found = step;
        });
        return found;
    }

    var meter = document.createElement('div');
    meter.className = 'meter';
    meter.innerHTML = '<i></i>';
    document.body.appendChild(meter);

    var submit = form.querySelector('button[type="submit"]');
    var RING = 2 * Math.PI * 18;
    var dock = document.createElement('div');
    dock.className = 'dock is-away';
    dock.innerHTML = '<div class="dock-inner">'
        + '<div class="dock-ring"><svg viewBox="0 0 44 44"><circle class="track" cx="22" cy="22" r="18"/>'
        + '<circle class="bar" cx="22" cy="22" r="18" stroke-dasharray="' + RING + '" stroke-dashoffset="' + RING + '"/></svg><b></b></div>'
        + '<div class="dock-text"><strong></strong><span></span></div>'
        + '<button type="button" class="btn"></button></div>';
    document.body.appendChild(dock);
    var dockBar = dock.querySelector('.bar');
    var dockPct = dock.querySelector('b');
    var dockTitle = dock.querySelector('strong');
    var dockSub = dock.querySelector('.dock-text span');
    var dockBtn = dock.querySelector('button');
    var firstMissing = null;

    function refresh() {
        findSteps();
        var list = required();
        var done = list.filter(function (item) { return item.done; }).length;
        var total = list.length || 1;
        var pct = Math.round(done / total * 100);
        firstMissing = (list.filter(function (item) { return !item.done; })[0] || {}).el || null;

        meter.firstChild.style.width = pct + '%';
        dockBar.setAttribute('stroke-dashoffset', String(RING * (1 - done / total)));
        dockPct.textContent = pct + '%';
        if (firstMissing) {
            dockTitle.textContent = fmt(T.progress, { done: done, total: list.length });
            dockSub.textContent = fmt(T.next, { label: labelOf(firstMissing) });
            dockBtn.textContent = T.go;
        } else {
            dockTitle.textContent = T.ready;
            dockSub.textContent = T.readySub;
            dockBtn.textContent = submit ? submit.textContent.trim() : T.go;
        }

        // ป้ายท้ายหัวข้อแต่ละส่วน
        var perStep = new Map();
        list.forEach(function (item) {
            // ช่องยินยอมอยู่ใต้ "ฝากบอกทีมงาน" ที่ไม่บังคับ — นับรวมแล้วหัวข้อนั้นขึ้น 0/1
            // เหมือนมีอะไรต้องกรอก แถบล่างบอกเรื่องยินยอมอยู่แล้ว
            var step = /^consent/.test(item.el.name) ? null : stepBefore(item.el);
            if (!step) return;
            var row = perStep.get(step) || { done: 0, total: 0 };
            row.total++;
            if (item.done) row.done++;
            perStep.set(step, row);
        });
        steps.forEach(function (step) {
            var row = perStep.get(step);
            var badge = step.querySelector('.step-state');
            if (!row) { if (badge) badge.remove(); return; }
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'step-state';
                step.appendChild(badge);
            }
            var complete = row.done === row.total;
            badge.classList.toggle('step-state--done', complete);
            badge.textContent = complete ? '✓ ' + T.stepDone : row.done + '/' + row.total;
        });
    }

    function goTo(el) {
        var box = boxOf(el);
        (box || el).scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (box) {
            box.classList.remove('flash');
            void box.offsetWidth;
            box.classList.add('flash');
        }
        setTimeout(function () {
            try { el.focus({ preventScroll: true }); } catch (e) { el.focus(); }
        }, 350);
    }

    dockBtn.addEventListener('click', function () {
        refresh();
        if (firstMissing) {
            if (!filled(firstMissing) && !hasError(firstMissing) && firstMissing.type !== 'radio' && firstMissing.type !== 'checkbox') {
                setMsg(firstMissing, 'error', T.missing);
                // ใช้ธงเดียวกับข้อผิดพลาดจาก server: เริ่มกรอกแล้วข้อความหาย ไม่อย่างนั้น
                // ช่องที่ไม่มีกฎตรวจสดจะค้างแดงและถูกนับว่ายังไม่กรอกตลอดไป
                firstMissing.__serverError = true;
            }
            goTo(firstMissing);
        } else if (submit) {
            if (form.requestSubmit) form.requestSubmit(submit); else submit.click();
        }
    });

    // แถบล่างหลบเมื่อปุ่มส่งจริงอยู่ในจอ หรือคีย์บอร์ดเปิดอยู่ (ไม่บังช่องที่กำลังพิมพ์)
    // และเมื่อยังเลื่อนไม่ถึงฟอร์ม — หน้ากลุ่มมีปุ่มส่งลิงก์/จองอยู่ก่อน แถบนี้จะแย่งซีน
    var actionsInView = false, typing = false, formInView = !('IntersectionObserver' in window);
    function syncDock() {
        dock.classList.toggle('is-away', !formInView || actionsInView || typing);
        meter.classList.toggle('is-away', !formInView);
    }
    if (!formInView) {
        new IntersectionObserver(function (entries) {
            formInView = entries[entries.length - 1].isIntersecting;
            syncDock();
        }, { rootMargin: '0px 0px -25% 0px' }).observe(form);
    }
    // หน้ากลุ่มพับฟอร์มไว้ใน <details> — ช่องที่พับอยู่นับไม่ได้ เปิดแล้วค่อยนับใหม่
    var fold = form.closest('details');
    if (fold) fold.addEventListener('toggle', function () { refresh(); });
    var actions = form.querySelector('.form-actions');
    if (actions && 'IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
            actionsInView = entries[entries.length - 1].isIntersecting;
            syncDock();
        }).observe(actions);
    }
    form.addEventListener('focusin', function (event) {
        if (/^(INPUT|TEXTAREA|SELECT)$/.test(event.target.tagName) && !/^(radio|checkbox|file)$/.test(event.target.type)) {
            typing = true;
            syncDock();
        }
    });
    form.addEventListener('focusout', function () {
        setTimeout(function () {
            var active = document.activeElement;
            typing = !!(active && form.contains(active) && /^(INPUT|TEXTAREA|SELECT)$/.test(active.tagName)
                && !/^(radio|checkbox|file)$/.test(active.type));
            syncDock();
        }, 60);
    });

    var pending = false;
    function schedule() {
        if (pending) return;
        pending = true;
        requestAnimationFrame(function () { pending = false; refresh(); saveDraft(); });
    }

    form.addEventListener('input', function (event) {
        var el = event.target;
        if (el.__serverError) { el.__serverError = false; setMsg(el); }
        runCheck(el, false);
        schedule();
    });
    form.addEventListener('change', function (event) {
        var el = event.target;
        if (el.__serverError) { el.__serverError = false; setMsg(el); }
        if (el.type === 'radio' || el.type === 'checkbox') {
            var box = boxOf(el);
            if (box && box.__msg && box.__msg.className.indexOf('error') >= 0) setMsg(el);
        }
        if (el.hasAttribute('data-citizenship')) {
            ['name', 'phone', 'emergency_phone'].forEach(function (name) {
                var target = field(name, el);
                if (target && target.value) runCheck(target, true);
            });
        }
        runCheck(el, true);
        schedule();
    });
    form.addEventListener('focusout', function (event) { runCheck(event.target, true); schedule(); });
    form.addEventListener('submit', function () { clearDraft(); });
    form.addEventListener('intake:people', schedule);

    // ── ร่างที่กรอกค้าง ─────────────────────────────────────────────
    function storable(el) {
        return el.name && NEVER_STORE.indexOf(base(el)) < 0 && !/^(file|hidden|password|submit|button)$/.test(el.type);
    }
    function saveDraft() {
        try {
            var data = {};
            Array.prototype.forEach.call(form.elements, function (el) {
                if (!storable(el) || el.disabled || el.matches('fieldset[disabled] *')) return;
                if (el.type === 'radio') { if (el.checked) data[el.name] = el.value; return; }
                if (el.type === 'checkbox') { data[el.name] = el.checked; return; }
                if (el.value !== '') data[el.name] = el.value;
            });
            localStorage.setItem(DRAFT_KEY, JSON.stringify({ at: Date.now(), data: data }));
        } catch (e) { /* โหมดส่วนตัว / พื้นที่เต็ม — ไม่มีร่างก็ไม่เป็นไร */ }
    }
    function clearDraft() { try { localStorage.removeItem(DRAFT_KEY); } catch (e) {} }
    function restoreDraft() {
        var saved;
        try { saved = JSON.parse(localStorage.getItem(DRAFT_KEY) || 'null'); } catch (e) { saved = null; }
        if (!saved || !saved.data || Date.now() - saved.at > DRAFT_TTL) { clearDraft(); return 0; }
        var restored = 0, data = saved.data;
        // ร่างมีข้อมูลของเพื่อนด้วย — สร้างช่องให้ครบก่อนแล้วค่อยเติม
        var friends = [];
        Object.keys(data).forEach(function (name) {
            var key = (name.match(/^companions\[(\d+)\]/) || [])[1];
            if (key !== undefined && friends.indexOf(key) < 0) friends.push(key);
        });
        if (friends.length && window.intakePeople) window.intakePeople.ensure(friends);

        // เดินตามลำดับในฟอร์ม — สัญชาติต้องถูกตั้งก่อน ช่องของชาวต่างชาติถึงจะเปิดให้เติม
        Array.prototype.slice.call(form.elements).forEach(function (el) {
            if (!storable(el) || !(el.name in data) || el.disabled) return;
            var value = data[el.name];
            if (el.type === 'radio') {
                if (String(value) !== el.value || form.querySelector('input[type=radio][name="' + esc(el.name) + '"]:checked')) return;
                el.checked = true;
            } else if (el.type === 'checkbox') {
                // "ขึ้นรถจุดเดียวกับฉัน" ติ๊กมาให้ก่อน คนที่เอาออกต้องได้แบบที่เอาออก
                if (el.checked === !!value) return;
                el.checked = !!value;
            } else {
                if (el.value !== '' && !(el.type === 'number' && el.defaultValue === el.value)) return;
                if (el.value === String(value)) return;
                el.value = value;
            }
            restored++;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        });
        return restored;
    }
    function toast(text, action) {
        var box = document.createElement('div');
        box.className = 'toast';
        box.setAttribute('role', 'status');
        box.textContent = text;
        if (action) {
            var button = document.createElement('button');
            button.type = 'button';
            button.textContent = action.label;
            button.addEventListener('click', action.run);
            box.appendChild(button);
        }
        document.body.appendChild(box);
        requestAnimationFrame(function () { box.classList.add('is-on'); });
        setTimeout(function () { box.classList.remove('is-on'); }, 6000);
    }

    // ── เริ่มทำงาน ─────────────────────────────────────────────────
    var serverErrors = {};
    try { serverErrors = JSON.parse((document.getElementById('intake-errors') || {}).textContent || '{}'); } catch (e) {}
    var errorKeys = Object.keys(serverErrors);

    if (errorKeys.length) {
        // ค่าที่ server ส่งกลับมา (old input) ใหม่กว่าร่างในเครื่องเสมอ
        clearDraft();
        var first = null;
        errorKeys.forEach(function (key) {
            var name = key.replace(/\.(\w+)/g, '[$1]');
            var el = field(name);
            if (!el) return;
            el.__serverError = true;
            setMsg(el, 'error', serverErrors[key][0]);
            if (!first && shown(el)) first = el;
        });
        if (first) setTimeout(function () { goTo(first); }, 250);
    } else if (restoreDraft() > 0) {
        if (fold) fold.open = true;
        toast(T.restored, { label: T.startOver, run: function () { clearDraft(); location.reload(); } });
    }

    form.querySelectorAll('input, select, textarea').forEach(function (el) {
        if (el.value && !el.__serverError && el.type !== 'radio' && el.type !== 'checkbox') runCheck(el, true);
    });
    refresh();
    syncDock();
})();
</script>
