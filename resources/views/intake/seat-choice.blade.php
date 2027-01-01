{{-- ที่นั่งที่ลูกค้าเลือกเอง — เลือกได้จริง แต่ยังไม่ถูกล็อก

     ต้องพูดให้ตรงว่ามันคือ "ที่นั่งที่ขอไว้" ไม่ใช่ "ที่นั่งที่ได้แล้ว" เพราะคนที่กด
     จองเองและจ่ายเงินในหน้าต่างชำระเงินคือคนที่ได้ที่นั่งจริง ๆ ถ้าเขียนกำกวมไว้
     ลูกค้าที่เสียที่นั่งไปจะรู้สึกว่าถูกยึดของที่เป็นของตัวเองแล้ว --}}
@php
    $seatsById = collect($seatMap['seats'])->keyBy('id');
    $seatColumns = $seatMap['columns'] ?: ['A'];
    $selectedSeat = old('seat_id');
    // ที่นั่งของเพื่อนที่กรอกให้ในฟอร์มเดียวกัน — ผู้กรอกใช้ปุ่มในผังตรง ๆ (radio) ส่วนเพื่อน
    // เก็บในช่องของแต่ละคน สคริปต์ intake.people-script พาแตะเลือกให้ทีละคนในผังเดียวกัน
    $companionKeys = $companionKeys ?? [];
    $seatsLeft = (int) $seatMap['available_count'];
@endphp

<div class="step">
    <span class="n"></span>
    <h2>{{ __('เลือกที่นั่งของคุณ') }}</h2>
</div>
<p class="step-note" data-seat-solo>{{ __('เลือกเฉพาะที่นั่งของคุณ เพื่อนเลือกของตัวเองทีหลังได้') }}</p>
<p class="step-note" data-seat-party hidden>{{ __('แตะที่นั่งในผังได้เลย เลือกครบหนึ่งคนแล้วจะเลื่อนไปคนถัดไปให้ แตะชื่อเพื่อเปลี่ยนที่นั่งของคนนั้น') }}</p>

@if ($seatsLeft === 0)
    {{-- ที่นั่งหมดแต่ยังรับข้อมูลอยู่ — ต้องบอกว่ากรอกต่อได้ ไม่ใช่ปล่อยให้เห็นผัง
         ที่กดอะไรไม่ได้เลยแล้วเดาเอาเองว่าฟอร์มพัง --}}
    <div class="callout callout--warn">
        @include('intake.icon', ['name' => 'alert'])
        <div>
            <strong>{{ __('ที่นั่งถูกเลือกไปหมดแล้ว') }}</strong>
            {{ __('กรอกข้อมูลส่วนที่เหลือต่อได้เลย ทีมงานจะติดต่อกลับเรื่องที่นั่งที่ว่างหรือรอบอื่นให้คุณ') }}
        </div>
    </div>
@else
    <div class="callout callout--warn">
        @include('intake.icon', ['name' => 'alert'])
        <div>
            <strong>{{ __('ที่นั่งนี้ยังไม่ถูกกันไว้ให้') }}</strong>
            {{ __('ที่นั่งจะถูกกันให้ตอนกดจองในหน้าถัดไป ถ้ามีคนจองและชำระเงินก่อน ที่นั่งจะเป็นของคนนั้น') }}
        </div>
    </div>
@endif

<div class="f">
    <div class="seat-legend">
        <span><i class="seat-dot seat-dot--free"></i> {{ __('ว่าง') }}</span>
        <span><i class="seat-dot seat-dot--mine"></i> {{ __('ที่นั่งของคุณ') }}</span>
        <span data-seat-party hidden><i class="seat-dot seat-dot--friend"></i> {{ __('ที่นั่งของเพื่อน') }}</span>
        <span><i class="seat-dot seat-dot--taken"></i> {{ __('มีคนเลือก/จองแล้ว') }}</span>
        <span class="seat-left">{{ __('เหลือ :seatsleft ที่', ['seatsleft' => $seatsLeft]) }}</span>
    </div>

    <div class="seat-people" data-seat-people hidden>
        <div class="seat-person" data-seat-person="">
            <button type="button" data-seat-turn><span data-seat-name>{{ __('คุณ') }}</span><b data-seat-of></b></button>
        </div>
        @foreach ($companionKeys as $key)
            <div class="seat-person" data-seat-person="{{ $key }}">
                <button type="button" data-seat-turn><span data-seat-name></span><b data-seat-of></b></button>
                <input type="text" class="vh" tabindex="-1" autocomplete="off" inputmode="none" data-companion-seat
                       name="companions[{{ $key }}][seat_id]" aria-label="{{ __('ที่นั่ง') }}" value="{{ old("companions.{$key}.seat_id") }}">
            </div>
        @endforeach
        <template data-seat-person-template>
            <div class="seat-person" data-seat-person="__i__">
                <button type="button" data-seat-turn><span data-seat-name></span><b data-seat-of></b></button>
                <input type="text" class="vh" tabindex="-1" autocomplete="off" inputmode="none" data-companion-seat
                       name="companions[__i__][seat_id]" aria-label="{{ __('ที่นั่ง') }}">
            </div>
        </template>
    </div>

    <div class="seat-vehicle" data-seat-map data-none-text="{{ __('ยังไม่เลือก') }}" data-person-text="{{ __('เพื่อนคนที่ :n', ['n' => '{n}']) }}">
        <div class="seat-front">
            <span>{{ __($seatMap['front_label']) }}</span>
            <span class="seat-driver">@include('intake.icon', ['name' => 'wheel']) {{ __('คนขับ') }}</span>
        </div>

        <div class="seat-grid" style="grid-template-columns: {{ collect($seatColumns)->map(fn ($column) => $column === '' ? '18px' : 'minmax(0, 1fr)')->implode(' ') }}">
            @for ($row = 1; $row <= (int) $seatMap['rows']; $row++)
                @foreach ($seatColumns as $column)
                    @if ($column === '')
                        <span class="seat-aisle"></span>
                    @else
                        @php($seat = $seatsById->get($column.$row))
                        @if (! $seat)
                            <span class="seat-gap"></span>
                        @else
                            @php($taken = $seat['state'] !== 'available')
                            <label class="seat @if ($taken) seat--taken @endif" title="{{ $seat['note'] ?: __('ว่าง') }}">
                                <input type="radio" name="seat_id" value="{{ $seat['id'] }}"
                                       data-seat required @disabled($taken)
                                       @checked($selectedSeat === $seat['id'])>
                                <span class="seat-card">
                                    <strong>{{ $seat['label'] ?? $seat['id'] }}</strong>
                                    @if ($seat['note'])
                                        <small>{{ $seat['note'] }}</small>
                                    @elseif (! $taken)
                                        <small data-seat-who hidden></small>
                                    @endif
                                </span>
                            </label>
                        @endif
                    @endif
                @endforeach
            @endfor
        </div>

        <div class="seat-rear">{{ __($seatMap['rear_label']) }}</div>
    </div>

    @if ($seatsLeft > 1)
        <button type="button" class="link-btn" data-add-person="seat" hidden>@include('intake.icon', ['name' => 'plus']) {{ __('เลือกที่นั่งให้เพื่อนด้วย') }}</button>
    @endif

    @if ($seatMap['vehicle_option_label'])
        <p class="hint">{{ __('ผังของ :seatmap — ถ้าทีมงานเปลี่ยนคัน จะแจ้งให้เลือกใหม่', ['seatmap' => $seatMap['vehicle_option_label']]) }}</p>
    @endif
</div>
