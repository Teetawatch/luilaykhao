{{-- จุดขึ้นรถของคนที่กำลังกรอกอยู่ตอนนี้ — คนละคนในกลุ่มขึ้นคนละจุดได้
     รูปคือสิ่งที่ทำให้ลูกค้ามั่นใจว่าไปยืนถูกที่ตอนตีสี่ ชื่อจุดอย่างเดียวไม่พอ --}}
@php
    $pinValue = \App\Http\Controllers\PublicIntakeController::PICKUP_PIN;
    $pickedPoint = (string) $was('pickup_point_id');
    // ไม่มีจุดรับให้เลือก = ช่องปักหมุดเปิดไว้เลย มีจุดรับ = เปิดเมื่อเลือกปักเอง
    $pinOpen = $pin && ($pickupPoints->isEmpty() || $pickedPoint === $pinValue);
    $pinMust = $pin && ($pin['required'] || $pickupPoints->isNotEmpty());
@endphp
@if (! $sub)
    <p class="step-note">
        @if ($pickupPoints->isEmpty() && $pin['hotel'])
            {{ __('ทริปนี้ไปรับถึงที่พัก ปักหมุดโรงแรมหรือที่พักของคุณบนแผนที่') }}
        @elseif ($pickupPoints->isEmpty())
            {{ __('ปักหมุดจุดที่อยากให้ไปรับได้ ยังไม่รู้ก็ข้ามไปก่อน') }} {{ __('(ไม่บังคับ)') }}
        @else
            {{ __('เลือกเฉพาะจุดของคุณ เพื่อนเลือกจุดของตัวเองได้ ไม่ต้องตรงกัน') }}
        @endif
    </p>
@endif

@if ($pickupPoints->isNotEmpty())
<div class="pickups" data-label="{{ __('จุดขึ้นรถ') }}">
    @foreach ($pickupPoints as $point)
        <label class="pickup" for="{{ $fid('pickup_'.$point->id) }}">
            <input type="radio" id="{{ $fid('pickup_'.$point->id) }}" name="{{ $nm('pickup_point_id') }}"
                   value="{{ $point->id }}" required
                   @checked($pickedPoint === (string) $point->id)>
            <span class="pickup-card">
                @if ($point->image_url)
                    <img class="pickup-photo" src="{{ $point->image_url }}" alt="{{ $point->tr('pickup_location') }}" loading="lazy">
                @else
                    <span class="pickup-photo pickup-photo--blank">@include('intake.icon', ['name' => 'pin'])</span>
                @endif
                <span class="pickup-body">
                    <strong>{{ $point->tr('pickup_location') }}</strong>
                    <span class="pickup-meta">
                        {{ $point->tr('region_label') ?: __($point->region) }}
                        @if ($point->pickup_time)
                            {{ __('· นัดหมาย :pickup_time น.', ['pickup_time' => $point->pickup_time]) }}
                        @endif
                    </span>
                    @if ($point->notes)
                        <span class="pickup-note">{{ $point->notes }}</span>
                    @endif
                    {{-- ราคาจุดรับคือราคาต่อคนของโซนนั้น ไม่ใช่ค่าบริการที่บวกเพิ่ม
                         จึงเขียนให้ชัดว่าเป็นราคาต่อท่าน ไม่ใช่ค่ารถไปจุดนั้น --}}
                    @if ($point->price)
                        <span class="pickup-price">{{ __(':price บาท / ท่าน', ['price' => number_format((float) $point->price)]) }}</span>
                    @endif
                </span>
                <span class="pickup-tick">@include('intake.icon', ['name' => 'check'])</span>
            </span>
        </label>
    @endforeach

    @if ($pin)
        <label class="pickup" for="{{ $fid('pickup_pin') }}">
            <input type="radio" id="{{ $fid('pickup_pin') }}" name="{{ $nm('pickup_point_id') }}"
                   value="{{ $pinValue }}" required data-pin-radio @checked($pickedPoint === $pinValue)>
            <span class="pickup-card">
                <span class="pickup-photo pickup-photo--blank">@include('intake.icon', ['name' => 'pin'])</span>
                <span class="pickup-body">
                    <strong>{{ $pin['hotel'] ? __('ไปรับที่โรงแรมหรือที่พัก') : __('ปักหมุดจุดรับเอง') }}</strong>
                    <span class="pickup-note">{{ $pin['hotel'] ? __('ปักหมุดที่พักของคุณบนแผนที่') : __('เลือกตำแหน่งบนแผนที่ ราคาคิดตามจุดรับที่ใกล้ที่สุด') }}</span>
                </span>
                <span class="pickup-tick">@include('intake.icon', ['name' => 'check'])</span>
            </span>
        </label>
    @endif
</div>
@endif

@if ($pin)
    {{-- แผนที่เปิดเต็มจอจาก resources/js/intake-pin-page.js — ค่าพิกัดลงช่องที่ซ่อนไว้
         เป็นช่องข้อความ (ไม่ใช่ hidden) เพื่อให้เบราว์เซอร์และตัวนับความคืบหน้าเตือนได้ว่ายังไม่ปัก --}}
    <fieldset class="bare pin-box" data-pin-box @if (! $pinOpen) hidden disabled @endif>
        <div class="f" data-label="{{ __('ตำแหน่งบนแผนที่') }}">
            <span class="field">{{ $pin['hotel'] ? __('ตำแหน่งที่พัก') : __('ตำแหน่งจุดรับ') }} @if ($pinMust)<span class="req">*</span>@endif</span>
            <button type="button" class="pin-open @if (filled($was('custom_pickup_lat'))) pin-open--set @endif" data-pin-open>
                @include('intake.icon', ['name' => 'pin'])
                <span data-pin-status>{{ filled($was('custom_pickup_lat')) ? __('ปักหมุดแล้ว') : __('แตะเพื่อปักหมุดบนแผนที่') }}</span>
                <b data-pin-edit @if (blank($was('custom_pickup_lat'))) hidden @endif>{{ __('แก้ตำแหน่ง') }}</b>
            </button>
            <input type="text" class="vh" tabindex="-1" autocomplete="off" inputmode="none" name="{{ $nm('custom_pickup_lat') }}" data-pin-lat
                   aria-label="{{ __('ตำแหน่งบนแผนที่') }}" @required($pinMust) value="{{ $was('custom_pickup_lat') }}">
            <input type="text" class="vh" tabindex="-1" autocomplete="off" inputmode="none" name="{{ $nm('custom_pickup_lng') }}" data-pin-lng
                   aria-hidden="true" value="{{ $was('custom_pickup_lng') }}">
            <p class="hint" data-pin-fee hidden></p>
            @if (! $pinMust)
                <button type="button" class="link-btn" data-pin-clear hidden>{{ __('ไม่ปักหมุดแล้ว') }}</button>
            @endif
        </div>
        <div class="f">
            <label class="field" for="{{ $fid('custom_pickup_label') }}">{{ $pin['hotel'] ? __('ชื่อโรงแรมหรือที่พัก') : __('ชื่อจุดรับ') }} @if ($pinMust)<span class="req">*</span>@endif</label>
            <input type="text" id="{{ $fid('custom_pickup_label') }}" name="{{ $nm('custom_pickup_label') }}" maxlength="255" @required($pinMust) data-pin-label
                   placeholder="{{ $pin['hotel'] ? __('เช่น ชื่อโรงแรม เลขห้องถ้ารู้แล้ว') : __('เช่น หน้าเซเว่น ปากซอย 5') }}" value="{{ $was('custom_pickup_label') }}">
        </div>
        <div class="f">
            <label class="field" for="{{ $fid('custom_pickup_note') }}">{{ __('บอกทีมงานเพิ่มเรื่องจุดรับ') }} <span class="opt">{{ __('(ไม่บังคับ)') }}</span></label>
            <input type="text" id="{{ $fid('custom_pickup_note') }}" name="{{ $nm('custom_pickup_note') }}" maxlength="1000"
                   placeholder="{{ __('เช่น รอหน้าล็อบบี้, ซอยแคบรถตู้เข้าไม่ได้') }}" value="{{ $was('custom_pickup_note') }}">
        </div>
    </fieldset>
@endif
