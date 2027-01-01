{{--
    การ์ด "จองและชำระเงินเลย" บนหน้ากลุ่ม (/g/{token})

    เหตุผลที่มีการ์ดนี้: เดิมกลุ่มที่กรอกครบต้องรอทีมงานเปิดใบจองแล้วส่ง QR ในแชท
    ระหว่างรอ ที่นั่งไม่ได้ถูกกันไว้ คนที่จองในแอปแล้วจ่ายก่อนจึงได้ไป ตอนนี้กลุ่มกด
    จองเองได้ ที่นั่งถูกกันไว้ตามหน้าต่างชำระเงินเดียวกับแอป

    ต้องส่งเข้ามา: $intake, $groupBooking, $bookBlock, $estimate, $bookingTerms
--}}
@php
    $windowMinutes = \App\Models\Booking::PENDING_TTL_MINUTES;
    $bookErrors = $errors->getBag('book');
    $promo = $estimate['promo'] ?? null;
    $promoError = $bookErrors->first('promotion_code');
@endphp

@if ($groupBooking && $groupBooking->status === 'confirmed')
    <div class="book book--done">
        <div class="book-head">
            <span class="book-ic">@include('intake.icon', ['name' => 'check-circle'])</span>
            <div>
                <h2>{{ __('จองสำเร็จแล้ว') }}</h2>
                <p>{{ __('เลขที่จอง :booking_ref · ดูรายละเอียดทริป ห้องแชท และ QR ขึ้นรถได้ในแอปลุยเลเขา', ['booking_ref' => $groupBooking->booking_ref]) }}</p>
            </div>
        </div>
        <a class="btn" href="{{ $intake->payUrl() }}">@include('intake.icon', ['name' => 'check']) {{ __('ดูการจองของกลุ่มนี้') }}</a>
    </div>
@elseif ($groupBooking && $groupBooking->status === 'pending')
    <div class="book book--waiting">
        <div class="book-head">
            <span class="book-ic">@include('intake.icon', ['name' => 'clock'])</span>
            <div>
                <h2>{{ __('รอชำระเงินเพื่อยืนยันที่นั่ง') }}</h2>
                <p>
                    @if ($groupBooking->slip_ocr_status !== null)
                        {{ __('ได้รับสลิปแล้ว ทีมงานกำลังตรวจสอบยอดโอน ที่นั่งยังกันไว้ให้กลุ่มนี้') }}
                    @else
                        {{ __('เปิดการจอง :booking_ref ไว้แล้ว ชำระเงินให้ทันเวลา ไม่งั้นระบบจะคืนที่นั่ง', ['booking_ref' => $groupBooking->booking_ref]) }}
                    @endif
                </p>
            </div>
        </div>
        <a class="btn" href="{{ $intake->payUrl() }}">@include('intake.icon', ['name' => 'send']) {{ __('ไปหน้าชำระเงิน') }}</a>
    </div>
@elseif ($intake->acceptsSubmissions())
    <div class="book" id="book">
        @if ($bookErrors->any() && ! $promoError)
            <div class="callout callout--error">
                @include('intake.icon', ['name' => 'alert'])
                <div><strong>{{ __('จองไม่สำเร็จ') }}</strong>{{ $bookErrors->first() }}</div>
            </div>
        @endif

        @if ($bookBlock)
            <div class="book-head">
                <span class="book-ic book-ic--muted">@include('intake.icon', ['name' => 'info'])</span>
                <div>
                    <h2>{{ __('ยังกดจองเองไม่ได้') }}</h2>
                    <p>{{ __($bookBlock) }}</p>
                </div>
            </div>
        @else
            <div class="book-head">
                <span class="book-ic">@include('intake.icon', ['name' => 'sparkle'])</span>
                <div>
                    <h2>{{ __('จองและชำระเงินได้เลย') }}</h2>
                    <p>{{ __('ไม่ต้องรอทีมงานส่ง QR — ที่นั่งเป็นของกลุ่มนี้ทันทีที่ชำระเงิน') }}</p>
                </div>
            </div>

            @if ($estimate)
                <dl class="book-sum">
                    <div><dt>{{ __('ผู้เดินทาง') }}</dt><dd>{{ __(':estimate คน', ['estimate' => $estimate['people']]) }}</dd></div>
                    @if (($estimate['border_pass_total'] ?? 0) > 0)
                        <div><dt>{{ __('ค่าเอกสาร Border Pass') }}</dt><dd>+฿{{ number_format($estimate['border_pass_total']) }}</dd></div>
                    @endif
                    @if (($estimate['pickup_fee'] ?? 0) > 0)
                        <div><dt>{{ __('ค่ารับนอกเขต') }}</dt><dd>+฿{{ number_format($estimate['pickup_fee']) }}</dd></div>
                    @endif
                    @if (($promo['amount'] ?? 0) > 0)
                        <div><dt>{{ $promo['is_voucher'] ? __('บัตรของขวัญ') : __('ส่วนลดจากโค้ด') }}</dt><dd class="book-minus">−฿{{ number_format($promo['amount']) }}</dd></div>
                    @endif
                    <div><dt>{{ __('ยอดรวมโดยประมาณ') }}</dt><dd>฿{{ number_format($estimate['total']) }}</dd></div>
                    <div>
                        <dt>{{ __('วิธีชำระ') }}</dt>
                        <dd>{{ $estimate['deposit_enabled'] ? __('จ่ายเต็ม หรือมัดจำก่อนก็ได้') : __('ชำระเต็มจำนวน') }}</dd>
                    </div>
                </dl>
            @endif

            @if ($intake->missingCount() > 0)
                <div class="callout callout--warn">
                    @include('intake.icon', ['name' => 'alert'])
                    <div>
                        <strong>{{ __('ยังรอเพื่อนอีก :missingcount คน', ['missingcount' => $intake->missingCount()]) }}</strong>
                        {{ __('ถ้ากดจองตอนนี้ จะจองให้เฉพาะ :estimate คนที่กรอกแล้ว เพื่อนที่ยังไม่กรอกจะเพิ่มเข้าการจองนี้ไม่ได้ ต้องจองแยกอีกใบ', ['estimate' => $estimate['people'] ?? 0]) }}
                    </div>
                </div>
            @endif

            <p class="book-timer">
                @include('intake.icon', ['name' => 'clock'])
                <span>{{ __('กดจองแล้วมีเวลาชำระเงิน :windowminutes นาที ที่นั่งจะถูกกันไว้ให้จนหมดเวลา', ['windowminutes' => $windowMinutes]) }}</span>
            </p>

            <form method="POST" action="{{ route('public.intake.book', $intake->token) }}" data-guard>
                @csrf
                <input type="hidden" name="terms_version" value="{{ config('legal.terms_version') }}">

                {{-- อยู่ก่อนช่องยอมรับเงื่อนไข: กด Enter ในช่องโค้ด = ใช้โค้ด ไม่ใช่จอง --}}
                @if ($promo)
                    <div class="promo promo--on @if ($promo['problem']) promo--bad @endif">
                        <span>
                            <strong>{{ $promo['code'] }}</strong>
                            <small>{{ $promo['problem'] ?: __('ใช้โค้ดแล้ว ลด :amount บาท', ['amount' => number_format($promo['amount'])]) }}</small>
                        </span>
                        <button type="submit" name="remove_promo" value="1" formnovalidate
                                formaction="{{ route('public.intake.promo', $intake->token) }}">{{ __('เอาออก') }}</button>
                    </div>
                @else
                    <div class="f promo-field @if ($promoError) has-error @endif">
                        <label class="field" for="promotion_code">{{ __('โค้ดส่วนลดหรือบัตรของขวัญ') }} <span class="opt">{{ __('(ไม่บังคับ)') }}</span></label>
                        <div class="promo">
                            <input type="text" id="promotion_code" name="promotion_code" maxlength="50" autocomplete="off"
                                   autocapitalize="characters" spellcheck="false" placeholder="{{ __('กรอกโค้ด') }}" value="{{ old('promotion_code') }}">
                            <button type="submit" formnovalidate formaction="{{ route('public.intake.promo', $intake->token) }}">{{ __('ใช้โค้ด') }}</button>
                        </div>
                        @if ($promoError)
                            <p class="field-msg field-msg--error">{{ $promoError }}</p>
                        @endif
                    </div>
                @endif

                <details class="book-terms">
                    <summary>{{ __('อ่านเงื่อนไขการจอง') }}</summary>
                    <ol>
                        @foreach ($bookingTerms as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ol>
                </details>

                <label class="check check--consent">
                    <input type="checkbox" name="accepted_terms" value="1" required>
                    <span>{{ __('อ่านและยอมรับเงื่อนไขการจองแล้ว') }}</span>
                </label>

                <button type="submit" class="btn">
                    @include('intake.icon', ['name' => 'send']) {{ __('จองและไปหน้าชำระเงิน') }}
                </button>
            </form>
        @endif
    </div>
@endif

@once
    @push('styles')
    <style>
        .book { border: 1px solid var(--canopy); border-radius: 16px; padding: 16px; margin-bottom: 20px; background: #fff; }
        .book--waiting { border-color: var(--amber-line); background: var(--amber-bg); }
        .book--done { border-color: var(--tint-line); background: var(--tint); }
        .book-head { display: flex; gap: 12px; align-items: flex-start; margin-bottom: 14px; }
        .book-head h2 { font-size: 18px; font-weight: 700; color: var(--ink); line-height: 1.3; }
        .book-head p { font-size: 15px; color: var(--body); margin-top: 3px; line-height: 1.5; }
        .book-ic {
            flex: 0 0 38px; width: 38px; height: 38px; border-radius: 12px;
            display: grid; place-items: center; background: var(--canopy); color: #fff;
        }
        .book-ic .ic { width: 20px; height: 20px; }
        .book-ic--muted { background: var(--tint); color: var(--canopy-dark); border: 1px solid var(--tint-line); }
        .book--waiting .book-ic { background: var(--amber); }
        .book-sum { border: 1px solid var(--line); border-radius: 12px; margin-bottom: 14px; }
        .book-sum > div { display: flex; justify-content: space-between; gap: 12px; padding: 10px 13px; font-size: 15px; }
        .book-sum > div + div { border-top: 1px solid var(--line); }
        .book-sum dt { color: var(--muted); }
        .book-sum dd { color: var(--ink); font-weight: 700; text-align: right; }
        .book-sum dd.book-minus { color: var(--canopy-dark); }
        .promo { display: flex; gap: 8px; align-items: center; }
        .promo input[type=text] { flex: 1; min-width: 0; text-transform: uppercase; }
        .promo input[type=text]::placeholder { text-transform: none; }
        .promo button {
            flex: none; align-self: stretch; min-height: 44px; border: 1.5px solid var(--canopy); border-radius: var(--radius); background: #fff; padding: 0 16px;
            font-family: inherit; font-size: 15px; font-weight: 700; color: var(--canopy-dark); cursor: pointer;
        }
        .promo button:disabled { opacity: .6; }
        .promo--on { justify-content: space-between; border: 1px solid var(--tint-line); background: var(--tint); border-radius: var(--radius); padding: 8px 8px 8px 13px; margin-bottom: 14px; }
        .promo--on strong { display: block; color: var(--ink); font-size: 15.5px; overflow-wrap: anywhere; }
        .promo--on small { display: block; color: var(--body); font-size: 14px; line-height: 1.4; }
        .promo--on button { align-self: center; border-color: var(--line-mid); min-height: 40px; }
        .promo--bad { background: #fff; border-color: #E5867C; }
        .promo--bad small { color: var(--danger); }
        .book-timer { display: flex; gap: 8px; align-items: flex-start; font-size: 14.5px; color: var(--body); line-height: 1.5; margin-bottom: 14px; }
        .book-timer .ic { margin-top: 2px; color: var(--canopy); }
        .book-terms { border: 1px solid var(--line); border-radius: 12px; padding: 10px 13px; margin-bottom: 12px; font-size: 14.5px; }
        .book-terms summary { cursor: pointer; font-weight: 700; color: var(--canopy-dark); }
        .book-terms ol { margin: 10px 0 2px 18px; display: grid; gap: 6px; color: var(--body); line-height: 1.5; }
        .book .check--consent { margin-bottom: 14px; }

        @media (max-width: 639px) {
            /* การ์ดจองเป็นส่วนหนึ่งของแผ่น คั่นด้วยแถบเทา — สองแบบที่มีสีพื้น (รอจ่าย/จองแล้ว)
               ยังเป็นกล่องปกติ เพราะสีคือสิ่งที่บอกสถานะ */
            .book { padding: 12px; margin: 0; border-radius: 12px; }
            .book:not(.book--waiting):not(.book--done) {
                margin: 18px -16px 0; padding: 16px 16px 18px;
                border: none; border-top: 8px solid var(--band); border-radius: 0;
            }
            .book-head { gap: 10px; margin-bottom: 10px; }
            .book-head h2 { font-size: 16.5px; }
            .book-head p { font-size: 13px; margin-top: 1px; }
            .book-ic { flex-basis: 30px; width: 30px; height: 30px; border-radius: 9px; }
            .book-ic .ic { width: 16px; height: 16px; }
            .book-sum { margin-bottom: 11px; border-radius: 10px; }
            .book-sum > div { padding: 7px 11px; font-size: 13.5px; }
            .promo button { font-size: 14px; padding: 0 13px; }
            .promo--on { padding: 7px 7px 7px 11px; margin-bottom: 11px; }
            .promo--on strong { font-size: 14.5px; }
            .promo--on small { font-size: 13px; }
            .book-timer { font-size: 13px; gap: 6px; margin-bottom: 11px; }
            .book-timer .ic { width: 15px; height: 15px; }
            .book-terms { font-size: 13.5px; padding: 9px 12px; margin-bottom: 8px; border-radius: 10px; }
            .book-terms ol { font-size: 13px; }
            .book .check--consent { margin-bottom: 11px; }
        }
    </style>
    @endpush
@endonce
