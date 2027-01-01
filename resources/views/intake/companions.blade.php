{{-- กรอกให้เพื่อนในฟอร์มเดียวกัน — ผู้กรอกหนึ่งคนส่งได้ทั้งกลุ่ม แล้วเลือกที่นั่งให้ทุกคนพร้อมกัน

     ใช้ใน form.blade.php และ group.blade.php ต่อจาก "ผู้กรอก" ต้องส่งตัวแปรชุดเดียวกับ
     intake.person-fields มาด้วย ($pickupPoints, $pin, $seatMap, $rentalItems, $docMode, …)
     ปุ่มเพิ่มคนต้องใช้ JavaScript (intake.people-script) ไม่มีก็ยังส่งลิงก์ให้เพื่อนกรอกเองได้ --}}
@php
    $companionKeys = array_values(array_filter(array_keys((array) old('companions', [])), 'is_int'));
    $companionShared = [
        'docMode' => $docMode ?? null,
        'borderPassFee' => $borderPassFee ?? 0,
        'pickupPoints' => $pickupPoints ?? collect(),
        'pin' => $pin ?? null,
        'rentalItems' => $rentalItems ?? [],
    ];
@endphp

<div data-companions data-max="{{ \App\Services\CustomerIntakeService::MAX_PEOPLE - 1 - ($alreadyFilled ?? 0) }}"
     data-title="{{ __('เพื่อนคนที่ :n', ['n' => '{n}']) }}" data-remove-text="{{ __('เอาข้อมูลของเพื่อนคนนี้ออกใช่ไหม') }}">
    @foreach ($companionKeys as $position => $key)
        @include('intake.companion', [...$companionShared, 'companion' => $key, 'position' => $position + 1])
    @endforeach
</div>
<template data-companion-template>
    @include('intake.companion', [...$companionShared, 'companion' => '__i__', 'position' => 1])
</template>

<div class="add-person" data-add-person-wrap hidden>
    <button type="button" class="btn btn--ghost" data-add-person>@include('intake.icon', ['name' => 'plus']) {{ __('เพิ่มข้อมูลเพื่อนอีกคน') }}</button>
    <p class="hint">{{ __('มีข้อมูลของเพื่อนอยู่แล้วก็กรอกให้ได้เลย หรือบันทึกก่อนแล้วส่งลิงก์ให้เพื่อนกรอกเอง') }}</p>
</div>

@if ($seatMap ?? null)
    {{-- คนจอยทริปไม่ได้ขึ้นรถของเรา จึงไม่มีที่นั่ง (intake.booking-type ปิดทั้งก้อน) --}}
    <fieldset class="bare" data-seat-wrap>
        @include('intake.seat-choice', ['seatMap' => $seatMap, 'companionKeys' => $companionKeys])
    </fieldset>
@endif
