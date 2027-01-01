{{-- แผนที่ปักหมุดจุดรับ (resources/js/intake-pin-page.js) — ใส่ครั้งเดียวต่อหน้าเมื่อรอบนี้ปักเองได้
     ยังไม่ได้ build asset (เช่นในเทสต์) ก็แค่เปิดแผนที่ไม่ได้ ฟอร์มส่วนอื่นยังใช้ได้ --}}
@php
    $pinText = [
        'title' => $pin['hotel'] ? __('ปักหมุดที่พักของคุณ') : __('ปักหมุดจุดรับ'),
        'hint' => __('เลื่อนแผนที่ให้หมุดตรงกับจุดที่ให้ไปรับ'),
        'search' => __('ค้นหาชื่อสถานที่ โรงแรม หรือถนน'),
        'searching' => __('กำลังค้นหา...'),
        'no_results' => __('ไม่พบสถานที่ ลองเลื่อนแผนที่หาแทนได้'),
        'search_failed' => __('ค้นหาไม่ได้ตอนนี้ ลองเลื่อนแผนที่หาแทนได้'),
        'locate' => __('ตำแหน่งของฉัน'),
        'locating' => __('กำลังหาตำแหน่ง...'),
        'locate_failed' => __('หาตำแหน่งไม่ได้ เลื่อนแผนที่หรือค้นหาชื่อแทนได้'),
        'use' => __('ใช้ตำแหน่งนี้'),
        'close' => __('ปิด'),
        'retry' => __('ลองใหม่'),
        'map_failed' => __('เปิดแผนที่ไม่ได้ ตรวจอินเทอร์เน็ตแล้วลองใหม่'),
        'outside' => __('อยู่นอกเขตรับส่งของทริปนี้ เลื่อนหมุดเข้ามาในเขตสีเขียว'),
        'fee' => __('อยู่นอกเขตรับฟรี มีค่ารับเพิ่ม :fee บาทต่อการจอง', ['fee' => '{fee}']),
        'set' => __('ปักหมุดแล้ว'),
        'unset' => __('แตะเพื่อปักหมุดบนแผนที่'),
    ];
    $pinConfig = [...\Illuminate\Support\Arr::only($pin, ['hotel', 'zone', 'outside_fee', 'lat', 'lng']), 'text' => $pinText];
    try {
        $pinScript = app(\Illuminate\Foundation\Vite::class)('resources/js/intake-pin-page.js')->toHtml();
    } catch (\Throwable) {
        $pinScript = '';
    }
@endphp
<script type="application/json" id="intake-pin-config">@json($pinConfig)</script>
{!! $pinScript !!}
@push('styles')
    <style>
        .pin-sheet { position: fixed; inset: 0; z-index: 1000; display: none; background: rgba(16, 32, 24, .55); }
        .pin-sheet.is-open { display: grid; place-items: center; }
        .pin-sheet-panel {
            display: flex; flex-direction: column; background: #fff; overflow: hidden;
            width: min(680px, calc(100% - 32px)); height: min(720px, calc(100% - 32px)); border-radius: 14px;
        }
        .pin-sheet-head { display: flex; align-items: center; justify-content: space-between; padding: 10px 8px 10px 16px; }
        .pin-sheet-head strong { font-size: 17px; color: var(--ink); }
        .pin-sheet-head button {
            width: 40px; height: 40px; border: none; background: none; font: 400 26px/1 sans-serif; color: var(--body); cursor: pointer;
        }
        .pin-sheet-search { position: relative; z-index: 2; padding: 0 16px 10px; }
        .pin-sheet-search ul {
            position: absolute; left: 16px; right: 16px; top: calc(100% - 6px); max-height: 46vh; overflow-y: auto;
            list-style: none; margin: 0; padding: 0; background: #fff; border: 1px solid var(--line-mid); border-radius: 10px;
        }
        .pin-sheet-search li + li { border-top: 1px solid var(--line); }
        .pin-sheet-search li button {
            display: block; width: 100%; text-align: left; border: none; background: none; padding: 9px 12px;
            font-family: inherit; cursor: pointer;
        }
        .pin-sheet-search li strong { display: block; font-size: 15px; color: var(--ink); }
        .pin-sheet-search li span, .pin-sheet-search .is-note { font-size: 13.5px; color: var(--muted); line-height: 1.4; }
        .pin-sheet-search .is-note { padding: 10px 12px; }
        .pin-sheet-map { position: relative; z-index: 1; flex: 1; min-height: 0; background: var(--tint); }
        .pin-sheet-map > [data-map] { position: absolute; inset: 0; }
        /* ปลายหมุดต้องอยู่กลางแผนที่พอดี — จุดนั้นคือตำแหน่งที่ใช้จริง */
        .pin-sheet-mark { position: absolute; z-index: 500; left: 50%; top: 50%; transform: translate(-50%, -100%); pointer-events: none; }
        .pin-sheet-mark svg { display: block; width: 34px; height: 45px; fill: var(--canopy); stroke: #fff; stroke-width: 2; }
        .pin-sheet-mark circle { fill: #fff; stroke: none; }
        .pin-sheet-fail {
            position: absolute; inset: 0; z-index: 600; display: grid; place-content: center; gap: 12px; padding: 20px;
            background: #fff; text-align: center; color: var(--body);
        }
        .pin-sheet-fail[hidden] { display: none; }
        .pin-sheet-foot { padding: 10px 16px calc(14px + env(safe-area-inset-bottom)); }
        .pin-sheet-foot p { font-size: 14.5px; color: var(--body); line-height: 1.45; margin-bottom: 9px; }
        .pin-sheet-foot p.is-error { color: var(--danger); font-weight: 700; }
        .pin-sheet-foot > div { display: grid; grid-template-columns: 1fr 1.4fr; gap: 10px; }
        .pin-sheet-foot .btn { margin: 0; }
        .pin-sheet-foot .btn:disabled { opacity: .5; }

        @media (max-width: 639px) {
            .pin-sheet.is-open { display: block; }
            .pin-sheet-panel { width: 100%; height: 100%; border-radius: 0; }
            .pin-sheet-head { padding: 4px 4px 4px 14px; }
            .pin-sheet-head strong { font-size: 16px; }
            .pin-sheet-search { padding: 0 12px 8px; }
            .pin-sheet-search ul { left: 12px; right: 12px; }
            .pin-sheet-foot { padding: 8px 12px calc(12px + env(safe-area-inset-bottom)); }
            .pin-sheet-foot p { font-size: 13.5px; margin-bottom: 7px; }
        }
    </style>
@endpush
