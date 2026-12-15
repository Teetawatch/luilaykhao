@extends('passenger-fill.layout')

@section('title', __('กรอกข้อมูลผู้เดินทาง'))

@section('content')
<div class="card">
    <div class="card-header">
        <div class="brand">{{ __('ลุยเลเขา') }}</div>
        <h1>{{ __('กรอกข้อมูลผู้เดินทาง') }}</h1>
        @if ($trip)
            <p>{{ $trip->title }}</p>
        @endif
    </div>

    <div class="card-body">
        <p class="lead">
            {{ __('เพื่อนของคุณจองทริปนี้ให้แล้ว เหลือแค่ข้อมูลของคุณเอง กรอกเสร็จแล้วกดบันทึกได้เลย') }} <strong>{{ __('ไม่ต้องสมัครสมาชิก') }}</strong>
        </p>

        @if ($errors->any())
            <div class="alert alert-error">
                {{ __('กรุณาตรวจสอบข้อมูลอีกครั้ง') }}
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('public.passenger-fill.submit', request()->route('token')) }}" enctype="multipart/form-data">
            @csrf

            {{-- สัญชาติแก้ได้ — คนจองตั้งเป็นไทยไว้ก่อนเสมอ เพื่อนต่างชาติไม่มีบัตรประชาชนไทย
                 ใช้พาสปอร์ตแทน (สคริปต์ partials.nationality-toggle สลับช่อง) --}}
            @php($savedNationality = $passenger->nationality ?: 'TH')
            @php($isForeign = old('citizenship', $savedNationality === 'TH' ? 'th' : 'foreign') === 'foreign')
            @php($pickedNationality = old('nationality', $savedNationality))

            <div class="section-label">{{ __('สัญชาติ') }}</div>
            <label class="check">
                <input type="radio" name="citizenship" value="th" data-citizenship required @checked(! $isForeign)>
                {{ __('ไทย') }}
            </label>
            <label class="check">
                <input type="radio" name="citizenship" value="foreign" data-citizenship required @checked($isForeign)>
                {{ __('ชาวต่างชาติ (ใช้พาสปอร์ต)') }}
            </label>
            <div data-nationality-wrap @if (! $isForeign) hidden @endif>
                <select id="nationality" name="nationality" required aria-label="{{ __('เลือกสัญชาติ') }}" @disabled(! $isForeign)>
                    <option value="" disabled @selected($pickedNationality === 'TH' || blank($pickedNationality))>{{ __('เลือกสัญชาติ') }}</option>
                    @include('partials.nationality-options', ['picked' => $pickedNationality])
                </select>
                <p class="hint">{{ __('ไม่ต้องมีเลขบัตรประชาชนไทย ใช้ชื่อและเลขพาสปอร์ตทำประกันการเดินทางแทน') }}</p>
            </div>

            <div class="section-label">{{ __('ข้อมูลติดต่อ') }}</div>

            <label class="field" for="name">{{ __('ชื่อ-นามสกุล') }} <span class="req">*</span></label>
            <input type="text" id="name" name="name" required autocomplete="name"
                   placeholder="{{ $isForeign ? __('ชื่อจริง นามสกุล ตามพาสปอร์ต') : __('ชื่อจริง นามสกุล ภาษาไทย') }}"
                   data-placeholder-th="{{ __('ชื่อจริง นามสกุล ภาษาไทย') }}"
                   data-placeholder-foreign="{{ __('ชื่อจริง นามสกุล ตามพาสปอร์ต') }}"
                   value="{{ old('name', $passenger->name) }}">
            <div data-nat-show="th" @if ($isForeign) hidden @endif>
                <p class="hint">{{ __('กรอกเป็นภาษาไทยตามบัตรประชาชน ใช้ส่งทำประกันการเดินทาง') }}</p>
            </div>

            <div class="row">
                <div>
                    <label class="field" for="nickname">{{ __('ชื่อเล่น') }}</label>
                    <input type="text" id="nickname" name="nickname"
                           value="{{ old('nickname', $passenger->nickname) }}">
                </div>
                <div>
                    <label class="field" for="phone">{{ __('เบอร์โทรศัพท์') }} <span class="req">*</span></label>
                    <input type="tel" id="phone" name="phone" required autocomplete="tel"
                           value="{{ old('phone', $passenger->phone) }}">
                </div>
            </div>

            <label class="field" for="email">{{ __('อีเมล') }}</label>
            <input type="email" id="email" name="email" autocomplete="email"
                   value="{{ old('email', $passenger->email) }}">

            {{-- Border Pass ออกจากบัตรประชาชนไทย — คำถามนี้ห่อด้วยกล่องของคนไทย --}}
            @php($offersBorderPass = (bool) $trip?->offersBorderPass())
            @if ($trip?->collectsPassport())
                {{-- ทริปต่างประเทศ: ข้อมูลชุดนี้เอาไปออกตั๋วเครื่องบินตรง ๆ --}}
                <div class="section-label">{{ __('เอกสารเดินทาง') }}</div>

                @if ($offersBorderPass)
                    <div data-nat-show="th" @if ($isForeign) hidden @endif>
                    @php($docChoice = old('travel_document', $passenger->travel_document))
                    <p class="hint" style="margin-top:0">{{ __('ทริปนี้ใช้พาสปอร์ต หรือ Border Pass ก็ได้ คุณมีพาสปอร์ตไหม') }}</p>
                    <label class="check">
                        <input type="radio" name="travel_document" data-doc-choice value="passport" required @checked($docChoice === 'passport')>
                        {{ __('มีพาสปอร์ต (อายุเหลือเกิน 6 เดือน)') }}
                    </label>
                    <label class="check">
                        <input type="radio" name="travel_document" data-doc-choice value="border_pass" required @checked($docChoice === 'border_pass')>
                        {{ __('ไม่มี ให้ทีมงานทำ Border Pass ให้') }}
                        @include('partials.border-pass-fee-badge', ['fee' => $trip->borderPassFee()])
                    </label>
                    <div class="hint" data-border-pass-note hidden style="margin-top:0">
                        {{ __('ทีมงานยื่นทำ Border Pass จากเลขบัตรประชาชนด้านล่าง วันเดินทางพกบัตรประชาชนตัวจริงมาด้วย — ด่านขอรูปบัตรประชาชนด้านหน้าและด้านหลังเป็นหลักฐาน') }}
                        @if (($fee = $trip->borderPassFee()) > 0)
                            <br><strong>{{ __('ค่าทำ Border Pass :fee บาทต่อคน เพิ่มในยอดการจอง — หลังทีมงานยื่นทำแล้วเปลี่ยนเป็นพาสปอร์ตไม่ได้ และค่าทำไม่คืน', ['fee' => number_format($fee)]) }}</strong>
                        @endif
                        @include('partials.border-pass-id-upload', [
                            'frontName' => 'border_pass_front',
                            'backName' => 'border_pass_back',
                            'hasFront' => $idFiles[\App\Support\TripDocumentRequirements::BORDER_PASS_FRONT] ?? false,
                            'hasBack' => $idFiles[\App\Support\TripDocumentRequirements::BORDER_PASS_BACK] ?? false,
                        ])
                    </div>
                    </div>
                @endif

                <div data-passport-fields>
                    <p class="hint" style="margin-top:0">{{ __('กรอกให้ตรงกับหน้าพาสปอร์ตทุกตัวอักษร') }}</p>

                    <label class="field" for="name_en">{{ __('ชื่อ-สกุลภาษาอังกฤษ (ตามพาสปอร์ต)') }}</label>
                    <input type="text" id="name_en" name="name_en" required maxlength="255"
                           placeholder="SOMCHAI JAIDEE" style="text-transform: uppercase"
                           value="{{ old('name_en', $passenger->name_en) }}">

                    <label class="field" for="passport_no">{{ __('เลขที่พาสปอร์ต') }}</label>
                    <input type="text" id="passport_no" name="passport_no" required maxlength="20"
                           placeholder="AA1234567" style="text-transform: uppercase"
                           value="{{ old('passport_no', $passenger->passport_no) }}">

                    <label class="field" for="passport_expires_at">{{ __('วันหมดอายุพาสปอร์ต') }}</label>
                    <input type="date" id="passport_expires_at" name="passport_expires_at" required
                           value="{{ old('passport_expires_at', $passenger->passport_expires_at?->toDateString()) }}">
                    <p class="hint">{{ __('ต้องเหลืออายุอย่างน้อย 6 เดือนนับจากวันเดินทาง') }}</p>
                </div>
            @elseif ($trip?->travelDocumentMode() === \App\Models\Trip::DOCS_ON_SITE)
                <div class="section-label">{{ __('เอกสารเดินทาง') }}</div>
                <p class="hint" style="margin-top:0">{{ __('ไม่ต้องกรอกล่วงหน้า วันเดินทางนำเอกสารเดินทางฉบับจริงมาแสดงกับทีมงาน') }}</p>
            @endif

            <div class="section-label">{{ __('ข้อมูลสำหรับประกันการเดินทาง') }}</div>

            <div data-nat-show="th" @if ($isForeign) hidden @endif>
                <label class="field" for="id_card">{{ __('เลขบัตรประชาชน') }}</label>
                <input type="text" id="id_card" name="id_card" inputmode="numeric" maxlength="20"
                       value="{{ old('id_card', $passenger->id_card) }}" @disabled($isForeign)>
            </div>

            @if ($trip && ! $trip->isInternational())
                {{-- ทริปในประเทศ: ชาวต่างชาติทำประกันด้วยชื่อและเลขพาสปอร์ตแทนบัตรประชาชน --}}
                <div data-nat-show="foreign" @if (! $isForeign) hidden @endif>
                    <label class="field" for="name_en">{{ __('ชื่อ-สกุลภาษาอังกฤษ (ตามพาสปอร์ต)') }} <span class="req">*</span></label>
                    <input type="text" id="name_en" name="name_en" required maxlength="255"
                           placeholder="JOHN SMITH" style="text-transform: uppercase"
                           value="{{ old('name_en', $passenger->name_en) }}" @disabled(! $isForeign)>

                    <label class="field" for="passport_no">{{ __('เลขที่พาสปอร์ต') }} <span class="req">*</span></label>
                    <input type="text" id="passport_no" name="passport_no" required maxlength="20"
                           placeholder="AA1234567" style="text-transform: uppercase"
                           value="{{ old('passport_no', $passenger->passport_no) }}" @disabled(! $isForeign)>
                </div>
            @endif

            <div class="row">
                <div>
                    <label class="field" for="birth_date">{{ __('วันเกิด') }}</label>
                    <input type="date" id="birth_date" name="birth_date"
                           value="{{ old('birth_date', $passenger->birth_date?->toDateString()) }}">
                </div>
                <div>
                    <label class="field" for="blood_group">{{ __('กรุ๊ปเลือด') }}</label>
                    <select id="blood_group" name="blood_group">
                        <option value="">{{ __('ไม่ระบุ') }}</option>
                        @foreach (['A', 'B', 'AB', 'O'] as $group)
                            <option value="{{ $group }}"
                                @selected(old('blood_group', $passenger->blood_group) === $group)>
                                {{ $group }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="section-label">{{ __('กรณีฉุกเฉิน') }}</div>

            <div class="row">
                <div>
                    <label class="field" for="emergency_contact">{{ __('ชื่อผู้ติดต่อ') }}</label>
                    <input type="text" id="emergency_contact" name="emergency_contact"
                           value="{{ old('emergency_contact', $passenger->emergency_contact) }}">
                </div>
                <div>
                    <label class="field" for="emergency_phone">{{ __('เบอร์ติดต่อ') }}</label>
                    <input type="tel" id="emergency_phone" name="emergency_phone"
                           value="{{ old('emergency_phone', $passenger->emergency_phone) }}">
                </div>
            </div>

            <label class="field" for="emergency_relation">{{ __('ผู้ติดต่อเป็นอะไรกับคุณ') }}</label>
            <input type="text" id="emergency_relation" name="emergency_relation" list="emergency-relations"
                   maxlength="{{ \App\Support\EmergencyRelation::MAX_LENGTH }}" placeholder="{{ __('เช่น แม่, สามี, เพื่อน') }}"
                   value="{{ old('emergency_relation', $passenger->emergency_relation) }}">
            <datalist id="emergency-relations">
                @foreach (\App\Support\EmergencyRelation::OPTIONS as $relation)
                    <option value="{{ $relation }}"></option>
                @endforeach
            </datalist>

            <label class="field" for="allergies">{{ __('การแพ้อาหาร / แพ้ยา') }}</label>
            <textarea id="allergies" name="allergies">{{ old('allergies', $passenger->allergies) }}</textarea>

            <label class="field" for="health_notes">{{ __('โรคประจำตัว / หมายเหตุสุขภาพ') }}</label>
            <textarea id="health_notes" name="health_notes">{{ old('health_notes', $passenger->health_notes) }}</textarea>

            <label class="check">
                <input type="checkbox" name="halal_food" value="1"
                       @checked(old('halal_food', $passenger->halal_food))> {{ __('ต้องการอาหารฮาลาล') }}
            </label>

            <button type="submit" class="btn">{{ __('บันทึกข้อมูล') }}</button>

            <p class="privacy">
                {{ __('ข้อมูลนี้ใช้สำหรับทำประกันการเดินทางและการดูแลระหว่างทริปเท่านั้น ลิงก์นี้ใช้ได้ครั้งเดียวและจะใช้ไม่ได้อีกหลังกดบันทึก') }}
            </p>
        </form>
        @include('partials.travel-document-toggle')
        @include('partials.nationality-toggle')
    </div>
</div>
@endsection
