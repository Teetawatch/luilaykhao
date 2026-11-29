{{--
  ปุ่มสลับภาษาของหน้าลิงก์ Blade (/t/ /p/ /f/ /r/ /claim/ /pay/) — ?lang= ถูกจำไว้ในคุกกี้
  โดย SetPublicPageLocale ฟอร์มที่ส่งต่อจากหน้านี้จึงอยู่ในภาษาเดิม
  สามภาษา: แสดงลิงก์ไปอีกสองภาษา ชื่อภาษาเขียนเป็นภาษานั้นเอง
--}}
@php
  $pageLang = app()->getLocale();
  $languages = ['th' => ['ภาษาไทย', 'th'], 'en' => ['English', 'en'], 'zh' => ['中文', 'zh-Hans']];
  // คงพารามิเตอร์เดิมไว้ (หน้าผลการจ่ายเงินต้องใช้) แต่ไม่สะท้อนค่าที่เป็น URL กลับออกไป
  $keep = collect(request()->query())
      ->reject(fn ($value) => ! is_scalar($value) || preg_match('#(^//|://)#', (string) $value));
@endphp
<div style="position:absolute;top:12px;right:12px;z-index:60;display:inline-flex;align-items:center;gap:2px;padding:3px;border-radius:999px;background:#ffffff;border:1px solid #e5e7eb;font:600 13px/1.2 system-ui,-apple-system,sans-serif;">
  <span aria-hidden="true" style="padding:0 4px 0 6px;">🌐</span>
  @foreach($languages as $code => [$name, $hreflang])
    @continue($code === $pageLang)
    <a href="{{ url()->current().'?'.http_build_query($keep->put('lang', $code)->all()) }}" hreflang="{{ $hreflang }}" lang="{{ $hreflang }}"
       style="display:inline-block;padding:5px 10px;border-radius:999px;color:#1f2937;text-decoration:none;">{{ $name }}</a>
  @endforeach
</div>
