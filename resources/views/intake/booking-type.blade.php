{{-- ไปกับรถ หรือ จอยทริป (ไปเอง) — ถามเฉพาะลิงก์ที่ทีมงานไม่ได้ล็อกประเภทไว้

     ใบจองหนึ่งใบเป็นได้ประเภทเดียว คำตอบนี้จึงเป็นของทั้งกลุ่ม ไม่ใช่รายคน
     และมันเปลี่ยนสองอย่างตามมาทันที: ราคา กับการมี/ไม่มีจุดขึ้นรถ --}}
<div class="step">
    <span class="n"></span>
    <h2>{{ __('เดินทางแบบไหน') }}</h2>
</div>

<div class="f">
    <div class="choices" data-booking-type>
        <label class="choice">
            <input type="radio" name="booking_type" value="{{ \App\Models\IntakeLink::TYPE_NORMAL }}"
                   @checked(old('booking_type', \App\Models\IntakeLink::TYPE_NORMAL) !== \App\Models\IntakeLink::TYPE_JOIN)>
            <span class="choice-card">
                <strong>{{ __('ไปกับรถของทริป') }}</strong>
                <span class="choice-note">{{ __('ขึ้นรถที่จุดนัดหมาย แล้วไป-กลับพร้อมกันทั้งกลุ่ม') }}</span>
            </span>
        </label>
        <label class="choice">
            <input type="radio" name="booking_type" value="{{ \App\Models\IntakeLink::TYPE_JOIN }}"
                   @checked(old('booking_type') === \App\Models\IntakeLink::TYPE_JOIN)>
            <span class="choice-card">
                <strong>{{ __('จอยทริป — เดินทางไปเอง') }}</strong>
                <span class="choice-note">{{ __('ขับรถไปเจอกันที่จุดหมาย ไม่มีรถรับ ราคาคนละแบบกับแบบมีรถ') }}</span>
            </span>
        </label>
    </div>
    <p class="hint">{{ __('ยังไม่แน่ใจก็เลือกไว้ก่อนได้ ทีมงานจะยืนยันกับคุณอีกครั้งก่อนจอง') }}</p>
</div>

@push('scripts')
    <script>
        // จุดขึ้นรถและที่นั่งมีความหมายเฉพาะกับคนที่ไปกับรถ — ซ่อนไปเฉย ๆ ไม่พอ
        // ต้องปิดทั้ง fieldset ด้วย ไม่งั้นเบราว์เซอร์จะปฏิเสธการส่งฟอร์มโดยชี้ไปที่
        // ช่องที่มองไม่เห็น แล้วลูกค้าจะไม่รู้เลยว่าติดตรงไหน
        (function () {
            var group = document.querySelector('[data-booking-type]');
            if (!group) { return; }

            function sync() {
                var choice = group.querySelector('input:checked');
                var isJoin = !!choice && choice.value === 'join';

                document.querySelectorAll('[data-pickup-block], [data-seat-wrap]').forEach(function (block) {
                    block.hidden = isJoin;
                    block.disabled = isJoin;
                });
            }

            group.addEventListener('change', sync);
            (window.personInits = window.personInits || []).push(sync);
            sync();
        })();
    </script>
@endpush
