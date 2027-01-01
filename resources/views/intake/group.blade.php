@extends('intake.layout')

@section('title', __('ข้อมูลผู้เดินทางของกลุ่ม'))

@php
    $heroImage = $trip?->cover_image ? url($trip->cover_image) : null;
    $heroTitle = $trip?->tr('title') ?: __('ข้อมูลผู้เดินทาง');
    $heroEyebrow = __('ข้อมูลผู้เดินทางของกลุ่ม');
    $heroEyebrowIcon = 'users';
    $filledCount = count($filled);
    $partySize = max($intake->party_size, $filledCount);
    $percent = $partySize > 0 ? min(100, (int) round($filledCount / $partySize * 100)) : 0;
    // $bookBlock = null แปลว่ากดจองได้ — ใช้ ?? 'x' ไม่ได้ เพราะ null จะกลายเป็น "ถูกบล็อก" ทันที
    $canBook = $intake->acceptsSubmissions() && ! ($groupBooking ?? null) && blank($bookBlock);
    $heroSub = match (true) {
        ($groupBooking ?? null)?->status === 'confirmed' => __('กลุ่มนี้จองสำเร็จแล้ว'),
        ($groupBooking ?? null)?->status === 'pending' => __('รอชำระเงินเพื่อยืนยันที่นั่ง'),
        ! $intake->acceptsSubmissions() => __('ทีมงานเปิดการจองให้กลุ่มนี้เรียบร้อยแล้ว'),
        ($closed ?? false) => __('รอบนี้เต็มแล้ว ทีมงานจะติดต่อกลับเรื่องรอบอื่นหรือคิวรอที่นั่ง'),
        $canBook && $intake->isComplete() => __('กรอกครบทุกคนแล้ว กดจองและชำระเงินด้านล่างได้เลย'),
        $intake->isComplete() => __('กรอกครบทุกคนแล้ว ทีมงานจะติดต่อกลับเพื่อยืนยันที่นั่ง'),
        default => __('ส่งลิงก์นี้ให้เพื่อนในกลุ่ม แล้วแต่ละคนกรอกข้อมูลของตัวเองได้เลย'),
    };
    // คนที่เพิ่งกรอกเสร็จ หรือกลุ่มที่ครบแล้ว ไม่ได้มาเพื่อกรอกอีก — ฟอร์มยาวจึงพับไว้
    // ส่วนเพื่อนที่เพิ่งเปิดลิงก์ต้องเห็นฟอร์ม และปุ่มพาไปหาฟอร์มตั้งแต่ต้นหน้า
    $formFolded = ($justFilled || $intake->isComplete()) && ! $errors->any();

    // ลิงก์นี้ลูกค้าเป็นคนส่งต่อในแชทกลุ่มเอง การ์ดจึงต้องอธิบายแทนเขาได้
    // ห้ามมีชื่อใครในนี้ — แชทกลุ่มมีคนอ่านมากกว่าคนในทริป
    $ogTitle = __('กรอกข้อมูลผู้เดินทางของกลุ่ม').($trip ? ' · '.$trip->title : '');
    $ogDescription = ($schedule ? $schedule->dateRangeLabel().' — ' : '')
        .__('แต่ละคนกรอกข้อมูลของตัวเองได้ คนละเวลา ใช้เวลาประมาณ 2 นาที');
@endphp

@push('styles')
<style>
    .share {
        border: 1px solid var(--line-mid); border-radius: 14px; padding: 18px; margin-bottom: 20px; background: #fff;
    }
    .share h2 { font-size: 19px; font-weight: 700; color: var(--ink); line-height: 1.3; }
    .share > p { font-size: 15px; color: var(--body); margin-top: 6px; line-height: 1.55; }
    .share-url {
        width: 100%; border: 1px solid var(--line-mid); border-radius: 11px; padding: 11px 12px;
        font-family: inherit; font-size: 15px; background: #fff; color: var(--body);
        margin: 12px 0 10px; text-overflow: ellipsis;
    }
    .share-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .share-actions > :only-child, .share-actions #share-btn { grid-column: 1 / -1; }
    .share-actions .btn { padding: 13px 10px; font-size: 16px; gap: 6px; white-space: nowrap; }
    .share-actions .btn .ic { width: 18px; height: 18px; flex: none; }

    .progress { margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--tint-line); }
    .progress--bare { margin-top: 12px; padding-top: 0; border-top: none; }
    .progress-head { display: flex; align-items: baseline; justify-content: space-between; font-size: 15px; color: var(--body); }
    .progress-head b { font-size: 16px; color: var(--canopy-dark); font-weight: 700; }
    .progress-track { height: 6px; border-radius: 999px; background: #DCEAE2; overflow: hidden; margin-top: 8px; }
    .progress-fill { height: 100%; background: var(--canopy); border-radius: 999px; transition: width .6s ease; }

    .roster { list-style: none; margin-top: 8px; }
    .roster li { display: flex; align-items: center; gap: 10px; padding: 8px 0; font-size: 15.5px; color: var(--ink); }
    .roster li + li { border-top: 1px solid var(--line); }
    .roster .avatar {
        flex: 0 0 34px; width: 34px; height: 34px; border-radius: 50%;
        display: grid; place-items: center; font-size: 15px; font-weight: 700;
        background: var(--tint); border: 1px solid var(--tint-line); color: var(--canopy-dark);
    }
    .roster .avatar--wait { background: #fff; border: 1px dashed var(--line-mid); color: var(--muted); }
    .roster .state { margin-left: auto; font-size: 14px; color: var(--muted); display: inline-flex; align-items: center; gap: 5px; }
    .roster .state--done { color: var(--canopy); }
    .roster .state .ic { width: 15px; height: 15px; }
    .roster .waiting { color: var(--muted); }

    /* เพื่อนที่เพิ่งเปิดลิงก์ — สิ่งที่เขาต้องทำอยู่บนสุด ไม่ใช่ใต้กล่องแชร์กับกล่องจอง */
    .jump { border: 1px solid var(--canopy); border-radius: 14px; padding: 16px; margin-bottom: 20px; background: var(--tint); }
    .jump strong { display: block; font-size: 17px; color: var(--ink); line-height: 1.3; }
    .jump p { font-size: 15px; color: var(--body); margin: 2px 0 12px; line-height: 1.5; }

    .refill { border: 1px solid var(--line-mid); border-radius: 12px; }
    .refill summary {
        display: flex; align-items: center; justify-content: space-between; gap: 10px; cursor: pointer;
        padding: 13px 14px; font-size: 16px; font-weight: 700; color: var(--canopy-dark); list-style: none;
    }
    .refill summary::-webkit-details-marker { display: none; }
    .refill summary .ic { transition: transform .15s ease; }
    .refill[open] { border: none; border-radius: 0; }
    .refill[open] summary { border: 1px solid var(--line-mid); border-radius: 12px; }
    .refill[open] summary .ic { transform: rotate(45deg); }

    @media (max-width: 639px) {
        /* กางเต็มแผ่นและคั่นด้วยแถบเทาเหมือนหัวข้ออื่น ไม่ใช่กล่องซ้อนในแผ่นขาว */
        .share {
            margin: 18px -16px 0; padding: 16px 16px 18px;
            border: none; border-top: 8px solid var(--band); border-radius: 0;
        }
        .share h2 { font-size: 16.5px; }
        .share > p { font-size: 13px; margin-top: 3px; line-height: 1.5; }
        .share input.share-url { margin: 10px 0 8px; font-size: 14px; padding: 8px 11px; min-height: 40px; border-radius: 10px; }
        .share-actions .btn { font-size: 14.5px; padding: 9px 8px; min-height: 42px; }
        .share-actions .btn .ic { width: 16px; height: 16px; }
        .progress { margin-top: 14px; padding-top: 12px; }
        .progress--bare { margin-top: 8px; padding-top: 0; }
        .progress-head { font-size: 13.5px; }
        .progress-head b { font-size: 14px; }
        .roster { margin-top: 4px; }
        .roster li { font-size: 14px; padding: 7px 0; gap: 8px; }
        .roster .avatar { flex-basis: 28px; width: 28px; height: 28px; font-size: 13px; }
        .roster .state { font-size: 12.5px; gap: 4px; }
        .roster .state .ic { width: 13px; height: 13px; }
        .jump { padding: 12px; margin-bottom: 0; }
        .jump strong { font-size: 15px; }
        .jump p { font-size: 13px; margin-bottom: 9px; }
        .refill { margin-top: 4px; }
        .refill summary { font-size: 14.5px; padding: 11px 12px; }
    }
</style>
@endpush

@section('content')
    @if ($schedule)
        @include('intake.round', ['schedule' => $schedule, 'roundLabel' => 'รอบเดินทางของกลุ่มนี้'])
    @endif

    @if (($closed ?? false) && $intake->acceptsSubmissions())
        <div class="callout callout--warn">
            @include('intake.icon', ['name' => 'alert'])
            <div>
                <strong>{{ __('รอบนี้ปิดรับแล้ว') }}</strong>
                {{ __('เพื่อนที่ยังไม่ได้กรอกยังกรอกต่อได้ ข้อมูลไม่หาย — ทีมงานจะติดต่อกลับ เรื่องรอบอื่นหรือคิวรอที่นั่งให้ทั้งกลุ่ม') }}
            </div>
        </div>
    @endif

    {{-- เพื่อนที่กดลิงก์กลุ่มตามมาไม่ได้เห็นลิงก์แรกที่คนเปิดกลุ่มกดเข้ามา จึงไม่รู้
         ว่ากลุ่มนี้ตกลงกันว่าไปเอง — ต้องบอกซ้ำที่นี่ ไม่งั้นจะมายืนรอรถ --}}
    @if ($intake->isJoinTrip())
        <div class="callout callout--ok">
            @include('intake.icon', ['name' => 'bus'])
            <div>
                <strong>{{ __('กลุ่มนี้เป็นจอยทริป (เดินทางไปเอง)') }}</strong>
                {{ __('ไปเจอกันที่จุดหมาย ไม่มีรถของทริปไปรับ จึงไม่ต้องเลือกจุดขึ้นรถ') }}
            </div>
        </div>
    @endif

    @if ($justFilled)
        <div class="callout callout--ok">
            @include('intake.icon', ['name' => 'check-circle'])
            <div>
                <strong>{{ __('บันทึกข้อมูลของ :justfilled เรียบร้อยแล้ว', ['justfilled' => $justFilled]) }}</strong>
                @if ($intake->isComplete() && $canBook)
                    {{ __('ครบทุกคนแล้ว กดจองและชำระเงินด้านล่างได้เลย ไม่ต้องรอทีมงาน') }}
                @elseif ($intake->isComplete())
                    {{ __('ครบทุกคนแล้ว ทีมงานจะติดต่อกลับเพื่อยืนยันที่นั่ง') }}
                @else
                    {{ __('ยังรอเพื่อนอีก :missingcount คน ส่งลิงก์ด้านล่างให้เขาได้เลย', ['missingcount' => $intake->missingCount()]) }}
                @endif
            </div>
        </div>
    @endif

    @if ($intake->acceptsSubmissions() && ! $formFolded && ! $errors->any())
        <div class="jump">
            <strong>{{ __('ยังไม่ได้กรอกข้อมูลของคุณใช่ไหม') }}</strong>
            <p>{{ __('กรอกของตัวเองคนเดียว ใช้เวลาประมาณ 2 นาที') }}</p>
            <a class="btn" href="#my-form">@include('intake.icon', ['name' => 'user']) {{ __('กรอกข้อมูลของฉัน') }}</a>
        </div>
    @endif

    {{-- กลุ่มที่กรอกครบมาก่อนเห็นปุ่มจองก่อนลิงก์แชร์ — นั่นคือสิ่งที่เขาต้องทำต่อ
         ส่วนกลุ่มที่ยังรอเพื่อน ลิงก์แชร์สำคัญกว่า การ์ดจึงไปอยู่ใต้ความคืบหน้า --}}
    @if (($groupBooking ?? null) || $intake->isComplete() || ! $intake->acceptsSubmissions())
        @include('intake.book-card')
    @endif

    <div class="share">
        @if ($intake->acceptsSubmissions())
            <h2>{{ __('ส่งลิงก์นี้ให้เพื่อนกรอกข้อมูลของตัวเอง') }}</h2>
            <p>{{ __('แต่ละคนกรอกคนละเวลาได้ ข้อมูลที่กรอกแล้วจะถูกเก็บไว้ให้') }}</p>

            <input class="share-url" type="text" id="share-url" readonly
                   value="{{ $intake->groupUrl() }}" aria-label="{{ __('ลิงก์ของกลุ่ม') }}" onclick="this.select()">

            <div class="share-actions">
                <button class="btn" type="button" id="share-btn" hidden>
                    @include('intake.icon', ['name' => 'share']) {{ __('ส่งต่อให้เพื่อน') }}
                </button>
                {{-- กลุ่มเพื่อนคนไทยคุยกันในไลน์เป็นหลัก — ส่งเข้าแชทไลน์ได้ในแตะเดียว
                     (เบราว์เซอร์ในแอปหลายตัวไม่มี navigator.share) --}}
                <a class="btn btn--line" id="line-btn" target="_blank" rel="noopener"
                   href="https://line.me/R/share?text={{ rawurlencode(($trip?->tr('title') ? $trip->tr('title').' — ' : '').__('กรอกข้อมูลผู้เดินทางของคุณที่ลิงก์นี้ได้เลย').' '.$intake->groupUrl()) }}">
                    @include('intake.icon', ['name' => 'send']) {{ __('ส่งทาง LINE') }}
                </a>
                <button class="btn btn--ghost" type="button" id="copy-btn">
                    @include('intake.icon', ['name' => 'copy']) <span>{{ __('คัดลอกลิงก์') }}</span>
                </button>
            </div>
        @else
            {{-- ปิดรับแล้ว ส่งลิงก์ต่อไปก็กรอกไม่ได้ เหลือไว้แค่สรุปให้ดู --}}
            <h2>{{ __('สรุปข้อมูลของกลุ่ม') }}</h2>
        @endif

        <div class="progress @if (! $intake->acceptsSubmissions()) progress--bare @endif">
            <div class="progress-head">
                <span>{{ __('ความคืบหน้าของกลุ่ม') }}</span>
                <b>{{ __(':filledcount / :partysize คน', ['filledcount' => $filledCount, 'partysize' => $partySize]) }}</b>
            </div>
            <div class="progress-track" role="img" aria-label="{{ __('กรอกแล้ว :filledcount จาก :partysize คน', ['filledcount' => $filledCount, 'partysize' => $partySize]) }}">
                <div class="progress-fill" style="width: {{ $percent }}%"></div>
            </div>

            <ul class="roster">
                @foreach ($filled as $label)
                    <li>
                        <span class="avatar">{{ mb_substr($label, 0, 1) }}</span>
                        <span>{{ $label }}</span>
                        <span class="state state--done">@include('intake.icon', ['name' => 'check']) {{ __('กรอกแล้ว') }}</span>
                    </li>
                @endforeach
                @for ($i = 0; $i < $intake->missingCount(); $i++)
                    <li>
                        <span class="avatar avatar--wait">?</span>
                        <span class="waiting">{{ __('รอเพื่อนกรอก') }}</span>
                        <span class="state">@include('intake.icon', ['name' => 'clock']) {{ __('ยังไม่ได้กรอก') }}</span>
                    </li>
                @endfor
            </ul>
        </div>
    </div>

    @unless (($groupBooking ?? null) || $intake->isComplete() || ! $intake->acceptsSubmissions())
        @include('intake.book-card')
    @endunless

    @if ($errors->any())
        <div class="callout callout--error">
            @include('intake.icon', ['name' => 'alert'])
            <div>
                <strong>{{ __('กรุณาตรวจสอบข้อมูลอีกครั้ง') }}</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($intake->acceptsSubmissions())
        @include('intake.errors-json')

        @if ($formFolded)
        <details class="refill" id="my-form">
            <summary>{{ __('แก้ไขข้อมูลของฉัน หรือเพิ่มเพื่อนอีกคน') }} @include('intake.icon', ['name' => 'plus'])</summary>
            <p class="hint">{{ __('กรอกด้วยเบอร์เดิมเป็นการแก้ไขของเดิม เบอร์ใหม่เป็นการเพิ่มคน') }}</p>
        @else
        <div id="my-form">
        @endif

        <form method="POST" action="{{ route('public.intake.group.submit', $intake->token) }}" enctype="multipart/form-data" data-guard
              data-smart data-departure="{{ $schedule?->departure_date?->toDateString() }}">
            @csrf

            @php
                $personOptions = [
                    'docMode' => $trip?->travelDocumentMode(),
                    'borderPassFee' => $trip?->borderPassFee() ?? 0,
                    'pickupPoints' => $pickupPoints ?? collect(),
                    'pin' => $pin ?? null,
                ];
            @endphp
            <div data-person data-travel-doc>
                @include('intake.person-fields', $personOptions)
            </div>
            @include('intake.companions', [...$personOptions, 'alreadyFilled' => $filledCount])

            <div class="form-actions">
                <label class="check check--consent" style="margin-bottom:12px">
                    <input type="checkbox" name="consent" value="1" required @checked(old('consent'))>
                    <span>{{ __(\App\Models\CustomerIntakePerson::CONSENT_TEXT) }}</span>
                </label>
                @include('intake.companion-consent')

                <button type="submit" class="btn">
                    @include('intake.icon', ['name' => 'send']) {{ __('บันทึกข้อมูลของฉัน') }}
                </button>
            </div>
        </form>
        {!! $formFolded ? '</details>' : '</div>' !!}
        @include('partials.travel-document-toggle')
        @include('partials.nationality-toggle')
        @include('intake.people-script')
        @if ($pin ?? null)
            @include('intake.pin-script')
        @endif
    @elseif (! ($groupBooking ?? null))
        {{-- ทีมงานดึงไปเปิดใบจองเองแล้ว (การ์ดจองด้านบนพูดแทนเมื่อมีใบที่ยังรอ/จ่ายแล้ว) --}}
        <div class="callout callout--ok">
            @include('intake.icon', ['name' => 'check-circle'])
            <div>
                <strong>{{ __('ทีมงานเปิดการจองให้กลุ่มนี้เรียบร้อยแล้ว') }}</strong>
                {{ __('หากต้องการแก้ไขข้อมูล กรุณาทักหาทีมงานได้เลย') }}
            </div>
        </div>
    @endif

    <div class="privacy">
        @include('intake.icon', ['name' => 'lock'])
        <span>
            {{ __('ลิงก์นี้เห็นได้เฉพาะชื่อเล่นว่าใครกรอกไปแล้วบ้าง ไม่แสดงเบอร์โทร เลขบัตรประชาชน หรือข้อมูลสุขภาพของใครทั้งสิ้น') }}
        </span>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        var field = document.getElementById('share-url');
        var copyBtn = document.getElementById('copy-btn');
        var shareBtn = document.getElementById('share-btn');
        var shareText = @json(($trip?->tr('title') ? $trip->tr('title').' — ' : '').__('กรอกข้อมูลผู้เดินทางของคุณที่ลิงก์นี้ได้เลย'));

        function flash(button, message) {
            var label = button.querySelector('span') || button;
            var original = label.textContent;
            label.textContent = message;
            setTimeout(function () { label.textContent = original; }, 2000);
        }

        function copy() {
            // เบราว์เซอร์ในแอปแชทบางตัวไม่มี navigator.clipboard — ถอยไปใช้ execCommand
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(field.value).then(function () { flash(copyBtn, @json(__('คัดลอกแล้ว ✓'))); });
            } else {
                field.select();
                field.setSelectionRange(0, 99999);
                document.execCommand('copy');
                flash(copyBtn, @json(__('คัดลอกแล้ว ✓')));
            }
        }

        copyBtn?.addEventListener('click', copy);

        if (navigator.share && shareBtn) {
            shareBtn.hidden = false;
            shareBtn.addEventListener('click', function () {
                navigator.share({ title: 'ลุยเลเขา', text: shareText, url: field.value }).catch(function () {});
            });
        }
    })();
</script>
@endpush
