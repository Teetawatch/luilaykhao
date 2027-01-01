{{-- ช่องข้อมูลของผู้เดินทางหนึ่งคน ใช้ร่วมกันทั้งหน้าลิงก์ทีมงานและหน้ากลุ่ม

     $companion = null คือผู้กรอกเอง; เลขลำดับ (หรือ '__i__' ในแม่แบบ) คือเพื่อนที่กรอกให้
     ชื่อช่องของเพื่อนเป็น companions[i][...] และเว้นเบอร์/อีเมลได้ (ดู intake.companions) --}}
@php
    $companion = $companion ?? null;
    $sub = $companion !== null;
    $nm = fn (string $field): string => $sub ? "companions[{$companion}][{$field}]" : $field;
    $fid = fn (string $field): string => $sub ? "c{$companion}_{$field}" : $field;
    $was = fn (string $field, mixed $default = null): mixed => match (true) {
        ! $sub => old($field, $default),
        $companion === '__i__' => $default,
        default => old("companions.{$companion}.{$field}", $default),
    };
    // แม่แบบ = ติ๊ก "ใช้เหมือนฉัน" ไว้ก่อน; ฟอร์มที่เด้งกลับมาต้องได้ตามที่ลูกค้าเลือก
    $same = fn (string $field): bool => $companion === '__i__' || (bool) $was($field);
@endphp
@php($docMode = $docMode ?? null)
@php($pickupPoints = $pickupPoints ?? collect())
@php($pin = $pin ?? null)
@php($rentalItems = $rentalItems ?? [])
@php($borderPassFee = (float) ($borderPassFee ?? 0))
{{-- ชาวต่างชาติไม่มีเลขบัตรประชาชนไทย ใช้พาสปอร์ตแทน — หน้า /en /zh เริ่มที่ "ชาวต่างชาติ"
     (สคริปต์ partials.nationality-toggle สลับช่อง; ฝั่ง server ตัดสินใหม่ทุกครั้ง) --}}
@php($citizenship = $was('citizenship', \App\Support\AppLocale::isForeign() ? 'foreign' : 'th'))
@php($isForeign = $citizenship === 'foreign')

@include('intake.step-head', ['title' => __('ข้อมูลผู้เดินทาง'), 'sub' => $sub])
@if ($sub)
    <p class="step-note">{{ __('ทุกช่องจำเป็นต้องกรอกเหมือนของคุณ ยกเว้นเบอร์โทรและอีเมลของเพื่อน') }}</p>
@else
@php($foreignCopy = \App\Support\AppLocale::isEnglish())
<p class="step-note">{{ __('กรอกของ') }}{{ $foreignCopy ? ' ' : '' }}<strong>{{ __('ตัวคุณเอง') }}</strong>{{ $foreignCopy ? '. ' : (\App\Support\AppLocale::isChinese() ? '' : ' ') }}{{ __('ทุกช่องจำเป็นต้องกรอก เพราะใช้ทำประกันการเดินทางและดูแลคุณระหว่างทริป') }}</p>
@endif

<div class="f">
    <span class="field" style="display:block">{{ __('สัญชาติ') }} <span class="req">*</span></span>
    <div class="pills pills--split">
        <label class="pill">
            <input type="radio" name="{{ $nm('citizenship') }}" value="th" data-citizenship required @checked(! $isForeign)>
            <span><b>{{ __('ไทย') }}<small>{{ __('ใช้บัตรประชาชน') }}</small></b></span>
        </label>
        <label class="pill">
            <input type="radio" name="{{ $nm('citizenship') }}" value="foreign" data-citizenship required @checked($isForeign)>
            <span><b>{{ __('ชาวต่างชาติ') }}<small>{{ __('ใช้พาสปอร์ต') }}</small></b></span>
        </label>
    </div>
    <div data-nationality-wrap style="margin-top:10px" @if (! $isForeign) hidden @endif>
        <select id="{{ $fid('nationality') }}" name="{{ $nm('nationality') }}" required aria-label="{{ __('เลือกสัญชาติ') }}" @disabled(! $isForeign)>
            <option value="" disabled @selected(blank($was('nationality')) || $was('nationality') === 'TH')>{{ __('เลือกสัญชาติ') }}</option>
            @include('partials.nationality-options', ['picked' => $was('nationality')])
        </select>
        <p class="hint">{{ __('ไม่ต้องมีเลขบัตรประชาชนไทย ใช้ชื่อและเลขพาสปอร์ตทำประกันการเดินทางแทน') }}</p>
    </div>
</div>

<div class="f">
    <span class="field" style="display:block">{{ __('คำนำหน้า') }} <span class="req">*</span></span>
    <div class="pills pills--three">
        {{-- ค่าที่เก็บเป็นไทยเสมอ (นาย/นาง/นางสาว) แปลแค่ป้ายบนปุ่ม --}}
        @foreach (['นาย', 'นาง', 'นางสาว'] as $label)
            <label class="pill">
                <input type="radio" name="{{ $nm('title') }}" value="{{ $label }}" required @checked($was('title') === $label)>
                <span>{{ __($label) }}</span>
            </label>
        @endforeach
    </div>
</div>

<div class="f">
    <label class="field" for="{{ $fid('name') }}">{{ __('ชื่อ-นามสกุล') }} <span class="req">*</span></label>
    <input type="text" id="{{ $fid('name') }}" name="{{ $nm('name') }}" required autocomplete="{{ $sub ? 'off' : 'name' }}"
           placeholder="{{ $isForeign ? __('ชื่อจริง นามสกุล ตามพาสปอร์ต') : __('ชื่อจริง นามสกุล ภาษาไทย ตามบัตรประชาชน') }}"
           data-placeholder-th="{{ __('ชื่อจริง นามสกุล ภาษาไทย ตามบัตรประชาชน') }}"
           data-placeholder-foreign="{{ __('ชื่อจริง นามสกุล ตามพาสปอร์ต') }}"
           value="{{ $was('name') }}">
    <div data-nat-show="th" @if ($isForeign) hidden @endif>
        <p class="hint">{{ __('กรอกเป็นภาษาไทยตามบัตรประชาชน ทีมงานใช้ส่งทำประกันการเดินทาง') }}</p>
    </div>
    <div data-nat-show="foreign" @if (! $isForeign) hidden @endif>
        <p class="hint">{{ __('กรอกตามพาสปอร์ต') }}</p>
    </div>
</div>

<div class="grid2 grid2--phone">
    <div class="f">
        <label class="field" for="{{ $fid('nickname') }}">{{ __('ชื่อเล่น') }} <span class="req">*</span></label>
        <input type="text" id="{{ $fid('nickname') }}" name="{{ $nm('nickname') }}" required placeholder="{{ __('ให้ทีมงานเรียก') }}" value="{{ $was('nickname') }}">
    </div>
    <div class="f">
        <label class="field" for="{{ $fid('phone') }}">{{ __('เบอร์โทรศัพท์') }} @if ($sub)<span class="opt">{{ __('(ไม่บังคับ)') }}</span>@else<span class="req">*</span>@endif</label>
        <input type="tel" id="{{ $fid('phone') }}" name="{{ $nm('phone') }}" @required(! $sub) autocomplete="{{ $sub ? 'off' : 'tel' }}" inputmode="tel"
               placeholder="{{ $isForeign ? '+44 7700 900123' : '08X-XXX-XXXX' }}"
               data-placeholder-th="08X-XXX-XXXX" data-placeholder-foreign="+44 7700 900123"
               value="{{ $was('phone') }}">
        <div data-nat-show="foreign" @if (! $isForeign) hidden @endif>
            <p class="hint">{{ __('เบอร์ต่างประเทศใส่รหัสประเทศด้วย') }}</p>
        </div>
    </div>
</div>

<div class="f">
    <label class="field" for="{{ $fid('email') }}">{{ __('อีเมล') }} @if ($sub)<span class="opt">{{ __('(ไม่บังคับ)') }}</span>@else<span class="req">*</span>@endif</label>
    <input type="email" id="{{ $fid('email') }}" name="{{ $nm('email') }}" @required(! $sub) autocomplete="{{ $sub ? 'off' : 'email' }}" inputmode="email"
           placeholder="{{ __('สำหรับส่งใบเสร็จและกำหนดการ') }}" value="{{ $was('email') }}">
</div>

@if ($docMode === \App\Models\Trip::DOCS_ON_SITE)
    @include('intake.step-head', ['title' => __('เอกสารเดินทาง'), 'sub' => $sub])
    <p class="step-note">{{ __('ไม่ต้องกรอกล่วงหน้า วันเดินทางนำเอกสารเดินทางฉบับจริงมาแสดงกับทีมงาน') }}</p>
@elseif ($docMode)
    {{-- ทริปต่างประเทศ: ข้อมูลชุดนี้เอาไปออกตั๋วเครื่องบินตรง ๆ --}}
    @include('intake.step-head', ['title' => __('เอกสารเดินทาง'), 'sub' => $sub])

    @if ($docMode === \App\Models\Trip::DOCS_PASSPORT_OR_BORDER_PASS)
        {{-- Border Pass ออกจากบัตรประชาชนไทย — ชาวต่างชาติไม่เห็นคำถามนี้ ใช้พาสปอร์ตเสมอ --}}
        <div data-nat-show="th" @if ($isForeign) hidden @endif>
        <div class="f">
            <span class="field" style="display:block">{{ __('ทริปนี้ใช้พาสปอร์ต หรือ Border Pass ก็ได้ คุณมีพาสปอร์ตไหม') }}&nbsp;<span class="req">*</span></span>
            <div class="pills pills--stack">
                @foreach (['passport' => 'มีพาสปอร์ต', 'border_pass' => 'ไม่มี ให้ทีมงานทำ Border Pass'] as $value => $label)
                    <label class="pill">
                        <input type="radio" name="{{ $nm('travel_document') }}" data-doc-choice value="{{ $value }}" required
                               @checked($was('travel_document') === $value)>
                        <span><b>{{ __($label) }}@if ($value === 'border_pass')@include('partials.border-pass-fee-badge', ['fee' => $borderPassFee])@endif</b></span>
                    </label>
                @endforeach
            </div>
            <div class="hint" data-border-pass-note hidden>
                {{ __('ทีมงานยื่นทำ Border Pass จากเลขบัตรประชาชนของคุณ วันเดินทางพกบัตรประชาชนตัวจริงมาด้วย — ด่านขอรูปบัตรประชาชนด้านหน้าและด้านหลังเป็นหลักฐาน') }}
                @if ($borderPassFee > 0)
                    <br><strong>{{ __('ค่าทำ Border Pass :fee บาทต่อคน เพิ่มในยอดการจอง — หลังทีมงานยื่นทำแล้วเปลี่ยนเป็นพาสปอร์ตไม่ได้ และค่าทำไม่คืน', ['fee' => number_format($borderPassFee)]) }}</strong>
                @endif
                @include('partials.border-pass-id-upload', [
                    'frontName' => $nm('border_pass_front'),
                    'backName' => $nm('border_pass_back'),
                    'hasFront' => false,
                    'hasBack' => false,
                    'mustAttach' => true,
                ])
            </div>
        </div>
        </div>
    @endif

    <div data-passport-fields>
    <p class="step-note">{{ __('กรอกให้ตรงกับหน้าพาสปอร์ตทุกตัวอักษร เพราะใช้ออกตั๋วเครื่องบิน แก้ทีหลังมีค่าธรรมเนียม') }}</p>

    <div class="f">
        <label class="field" for="{{ $fid('name_en') }}">{{ __('ชื่อ-สกุลภาษาอังกฤษ (ตามพาสปอร์ต)') }} <span class="req">*</span></label>
        <input type="text" id="{{ $fid('name_en') }}" name="{{ $nm('name_en') }}" required maxlength="255" data-uppercase
               autocapitalize="characters" spellcheck="false"
               placeholder="SOMCHAI JAIDEE" style="text-transform: uppercase" value="{{ $was('name_en') }}">
    </div>

    <div class="grid2">
        <div class="f">
            <label class="field" for="{{ $fid('passport_no') }}">{{ __('เลขที่พาสปอร์ต') }} <span class="req">*</span></label>
            <input type="text" id="{{ $fid('passport_no') }}" name="{{ $nm('passport_no') }}" required maxlength="20" data-uppercase
                   autocapitalize="characters" spellcheck="false"
                   placeholder="AA1234567" style="text-transform: uppercase" value="{{ $was('passport_no') }}">
        </div>
        <div class="f">
            <label class="field" for="{{ $fid('passport_expires_at') }}">{{ __('วันหมดอายุพาสปอร์ต') }} <span class="req">*</span></label>
            <input type="date" id="{{ $fid('passport_expires_at') }}" name="{{ $nm('passport_expires_at') }}" required
                   value="{{ $was('passport_expires_at') }}">
        </div>
    </div>
    <p class="hint" style="margin-top:-9px;margin-bottom:15px">{{ __('ต้องเหลืออายุอย่างน้อย 6 เดือนนับจากวันเดินทาง') }}</p>
    </div>
@endif

@if ($pickupPoints->isNotEmpty() || $pin)
    {{-- fieldset เพื่อให้ตัวเลือก "จอยทริป" ปิดทั้งก้อนได้ (ดู intake.booking-type) --}}
    <fieldset class="bare" data-pickup-block>
        @include('intake.step-head', ['title' => $pickupPoints->isEmpty() && $pin['hotel'] ? __('ที่พักที่ให้ไปรับ') : __('จุดขึ้นรถ'), 'sub' => $sub])
        @if ($sub)
            <label class="check check--same">
                <input type="checkbox" name="{{ $nm('same_pickup') }}" value="1" data-same="pickup" @checked($same('same_pickup'))>
                <span>{{ __('ขึ้นรถจุดเดียวกับฉัน') }}</span>
            </label>
            <fieldset class="bare" data-same-target="pickup" @if ($same('same_pickup')) hidden disabled @endif>
                @include('intake.pickup-choice')
            </fieldset>
        @else
            @include('intake.pickup-choice')
        @endif
    </fieldset>
@endif

@if (! empty($rentalItems))
    {{-- ไม่ห่อด้วย data-pickup-block/data-seat-wrap โดยตั้งใจ — คนจอยทริปขับรถไปเอง
         แต่ยังต้องใช้เต็นท์กับถุงนอนเหมือนกัน อุปกรณ์เช่าจึงถามทุกคน --}}
    @include('intake.rental-choice')
@endif

@include('intake.step-head', ['title' => __('ข้อมูลสำหรับทำประกัน'), 'sub' => $sub])
<p class="step-note">{{ __('ทริปของเราทำประกันการเดินทางให้ทุกคน บริษัทประกันขอข้อมูลชุดนี้') }}</p>

<div data-nat-show="th" @if ($isForeign) hidden @endif>
    <div class="f">
        <label class="field" for="{{ $fid('id_card') }}">{{ __('เลขบัตรประชาชน') }} <span class="req">*</span></label>
        <input type="text" id="{{ $fid('id_card') }}" name="{{ $nm('id_card') }}" required inputmode="numeric" maxlength="17"
               data-id-card placeholder="X-XXXX-XXXXX-XX-X" value="{{ $was('id_card') }}" @disabled($isForeign)>
    </div>
</div>

@if (! $docMode)
    {{-- ทริปในประเทศ: ชาวต่างชาติทำประกันด้วยชื่อและเลขพาสปอร์ตแทนบัตรประชาชน
         (ทริปต่างประเทศมีช่องพาสปอร์ตในส่วน "เอกสารเดินทาง" อยู่แล้ว) --}}
    <div data-nat-show="foreign" @if (! $isForeign) hidden @endif>
        <div class="f">
            <label class="field" for="{{ $fid('name_en') }}">{{ __('ชื่อ-สกุลภาษาอังกฤษ (ตามพาสปอร์ต)') }} <span class="req">*</span></label>
            <input type="text" id="{{ $fid('name_en') }}" name="{{ $nm('name_en') }}" required maxlength="255" data-uppercase
                   autocapitalize="characters" spellcheck="false"
                   placeholder="JOHN SMITH" style="text-transform: uppercase" value="{{ $was('name_en') }}" @disabled(! $isForeign)>
        </div>
        <div class="f">
            <label class="field" for="{{ $fid('passport_no') }}">{{ __('เลขที่พาสปอร์ต') }} <span class="req">*</span></label>
            <input type="text" id="{{ $fid('passport_no') }}" name="{{ $nm('passport_no') }}" required maxlength="20" data-uppercase
                   autocapitalize="characters" spellcheck="false"
                   placeholder="AA1234567" style="text-transform: uppercase" value="{{ $was('passport_no') }}" @disabled(! $isForeign)>
        </div>
    </div>
@endif

<div class="f">
    <label class="field" for="{{ $fid('birth_date') }}">{{ __('วันเกิด') }} <span class="req">*</span></label>
    <input type="date" id="{{ $fid('birth_date') }}" name="{{ $nm('birth_date') }}" required max="{{ now('Asia/Bangkok')->toDateString() }}"
           value="{{ $was('birth_date') }}">
</div>

<div class="f">
    <span class="field" style="display:block">{{ __('กรุ๊ปเลือด') }} <span class="req">*</span></span>
    <div class="pills pills--blood">
        {{-- "ไม่ทราบ" เป็นคำตอบที่ยอมรับได้ แต่ต้องกดเลือก ไม่ใช่ข้ามไปเฉย ๆ —
             ให้เดาแล้วกรอกผิดอันตรายกว่าไม่รู้ --}}
        @foreach (['A' => 'A', 'B' => 'B', 'AB' => 'AB', 'O' => 'O', '' => 'ไม่ทราบ'] as $value => $label)
            <label class="pill">
                <input type="radio" name="{{ $nm('blood_group') }}" value="{{ $value }}" required
                       @checked($was('blood_group') !== null && $was('blood_group') === $value)>
                <span>{{ __($label) }}</span>
            </label>
        @endforeach
    </div>
</div>

@include('intake.step-head', ['title' => __('ความปลอดภัยระหว่างทริป'), 'sub' => $sub])
<p class="step-note">{{ __('ทีมงานดูข้อมูลส่วนนี้เฉพาะตอนที่จำเป็นต้องช่วยเหลือคุณเท่านั้น') }}</p>

@if ($sub)
    <label class="check check--same">
        <input type="checkbox" name="{{ $nm('same_emergency') }}" value="1" data-same="emergency" @checked($same('same_emergency'))>
        <span>{{ __('ใช้ผู้ติดต่อฉุกเฉินคนเดียวกับฉัน') }}</span>
    </label>
@endif
<fieldset class="bare" @if ($sub) data-same-target="emergency" @endif @if ($sub && $same('same_emergency')) hidden disabled @endif>
<div class="f">
    <label class="field" for="{{ $fid('emergency_contact') }}">{{ __('ผู้ติดต่อฉุกเฉิน') }} <span class="req">*</span></label>
    <input type="text" id="{{ $fid('emergency_contact') }}" name="{{ $nm('emergency_contact') }}" required
           placeholder="{{ __('ชื่อ-นามสกุล') }}" value="{{ $was('emergency_contact') }}">
</div>
<div class="grid2 grid2--phone-first">
    <div class="f">
        <label class="field" for="{{ $fid('emergency_phone') }}">{{ __('เบอร์ผู้ติดต่อ') }} <span class="req">*</span></label>
        <input type="tel" id="{{ $fid('emergency_phone') }}" name="{{ $nm('emergency_phone') }}" required inputmode="tel"
               placeholder="08X-XXX-XXXX" value="{{ $was('emergency_phone') }}">
    </div>
    <div class="f">
        <label class="field" for="{{ $fid('emergency_relation') }}">{{ __('ความสัมพันธ์') }} <span class="req">*</span></label>
        <input type="text" id="{{ $fid('emergency_relation') }}" name="{{ $nm('emergency_relation') }}" required maxlength="{{ \App\Support\EmergencyRelation::MAX_LENGTH }}"
               list="emergency-relations" placeholder="{{ __('เช่น แม่, เพื่อน') }}" value="{{ $was('emergency_relation') }}">
        @once
            <datalist id="emergency-relations">
                @foreach (\App\Support\EmergencyRelation::OPTIONS as $relation)
                    <option value="{{ $relation }}"></option>
                @endforeach
            </datalist>
        @endonce
    </div>
</div>
</fieldset>

{{-- สองช่องนี้บังคับกรอก เพราะ "เว้นว่าง" อ่านไม่ออกว่าแปลว่าไม่มี หรือแปลว่า
     ลูกค้าข้ามไป — ปุ่ม "ไม่มี" ทำให้คำตอบว่าไม่มีเป็นการกดครั้งเดียว ไม่ใช่การพิมพ์ --}}
<div class="f">
    <div class="field-row">
        <label class="field" for="{{ $fid('allergies') }}">{{ __('การแพ้อาหาร / แพ้ยา') }} <span class="req">*</span></label>
        <button type="button" class="none-btn" data-none="{{ $fid('allergies') }}">{{ __('ไม่มี') }}</button>
    </div>
    <textarea id="{{ $fid('allergies') }}" name="{{ $nm('allergies') }}" required maxlength="500"
              placeholder="{{ __('เช่น แพ้อาหารทะเล, แพ้ยาเพนิซิลลิน — ถ้าไม่มี กดปุ่ม "ไม่มี"') }}">{{ $was('allergies') }}</textarea>
</div>

<div class="f">
    <div class="field-row">
        <label class="field" for="{{ $fid('health_notes') }}">{{ __('โรคประจำตัว / หมายเหตุสุขภาพ') }} <span class="req">*</span></label>
        <button type="button" class="none-btn" data-none="{{ $fid('health_notes') }}">{{ __('ไม่มี') }}</button>
    </div>
    <textarea id="{{ $fid('health_notes') }}" name="{{ $nm('health_notes') }}" required maxlength="500"
              placeholder="{{ __('เช่น หอบหืด, ความดัน, ยาที่ต้องพกติดตัว — ถ้าไม่มี กดปุ่ม "ไม่มี"') }}">{{ $was('health_notes') }}</textarea>
</div>

<div class="f">
    <span class="field" style="display:block">{{ __('อาหารฮาลาล') }} <span class="req">*</span></span>
    <div class="pills pills--split">
        @foreach (['0' => 'ไม่ต้องการ', '1' => 'ต้องการอาหารฮาลาล'] as $value => $label)
            <label class="pill">
                <input type="radio" name="{{ $nm('halal_food') }}" value="{{ $value }}" required
                       @checked($was('halal_food') === $value)>
                <span>{{ __($label) }}</span>
            </label>
        @endforeach
    </div>
</div>
