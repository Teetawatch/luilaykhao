{{--
    สลับฟอร์มตามสัญชาติ — คนไทยกรอกเลขบัตรประชาชน ชาวต่างชาติกรอกพาสปอร์ตแทน

    มาร์กอัปที่ใช้ (อยู่ใน <form> เดียวกัน หรือใน `[data-person]` เดียวกันถ้าฟอร์มมีหลายคน):
      - radio `[data-citizenship]` ค่า th | foreign
      - กล่อง `[data-nationality-wrap]` ที่มี select สัญชาติ (โชว์เฉพาะชาวต่างชาติ)
      - กล่อง `[data-nat-show="th"]` / `[data-nat-show="foreign"]` — ช่องที่ซ่อนถูก
        disable ด้วย ทั้งไม่ให้ required ขวางการส่ง และไม่ให้ค่าเก่าที่เบราว์เซอร์
        เติมไว้หลุดไปถึง server (ชาวต่างชาติไม่ควรมีเลขบัตรประชาชนค้างในระบบ)
      - input ที่มี `data-placeholder-foreign` เปลี่ยน placeholder ตามสัญชาติ

    ทริปที่ให้เลือก Border Pass: Border Pass ออกจากบัตรประชาชนไทย ชาวต่างชาติจึง
    ถูกติ๊ก "มีพาสปอร์ต" ให้เอง แล้วส่งต่อให้สคริปต์ travel-document-toggle เปิดช่อง
    พาสปอร์ต (กล่องคำถามนั้นห่อด้วย data-nat-show="th")
--}}
<script>
    (function () {
        function init(form) {
            var radios = form.querySelectorAll('input[data-citizenship]');
            if (!radios.length) return;
            var wrap = form.querySelector('[data-nationality-wrap]');

            function sync() {
                var picked = form.querySelector('input[data-citizenship]:checked');
                var foreign = !!picked && picked.value === 'foreign';

                if (wrap) {
                    wrap.hidden = !foreign;
                    wrap.querySelectorAll('select, input').forEach(function (el) { el.disabled = !foreign; });
                }

                form.querySelectorAll('[data-nat-show]').forEach(function (box) {
                    var show = box.getAttribute('data-nat-show') === (foreign ? 'foreign' : 'th');
                    box.hidden = !show;
                    box.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !show; });
                });

                form.querySelectorAll('[data-placeholder-foreign]').forEach(function (input) {
                    input.placeholder = foreign
                        ? input.getAttribute('data-placeholder-foreign')
                        : (input.getAttribute('data-placeholder-th') || '');
                });

                var passport = form.querySelector('input[data-doc-choice][value="passport"]');
                if (foreign && passport && !passport.checked) {
                    passport.checked = true;
                }
                // ให้สคริปต์ Border Pass จัดช่องพาสปอร์ต/ช่องแนบบัตรใหม่ตามคำตอบปัจจุบัน
                // (การเปิดกล่องคนไทยด้านบนเพิ่งเปิดช่องในกล่องนั้นทั้งหมด)
                var chosen = form.querySelector('input[data-doc-choice]:checked');
                if (chosen) {
                    chosen.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }

            radios.forEach(function (radio) { radio.addEventListener('change', sync); });
            sync();
        }

        var people = document.querySelectorAll('[data-person]');
        (people.length ? people : document.querySelectorAll('form')).forEach(init);
        // ฟอร์มที่เพิ่มคนได้ (intake.people-script) เรียกซ้ำกับคนที่เพิ่งเพิ่ม
        (window.personInits = window.personInits || []).push(init);
    })();
</script>
