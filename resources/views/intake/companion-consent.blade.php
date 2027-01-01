{{-- เพื่อนไม่ได้ติ๊กยินยอมเอง คนที่กรอกให้จึงต้องยืนยันแทน (เก็บเป็นหลักฐานใน consent_text) --}}
@php($hasCompanions = count((array) old('companions', [])) > 0)
<label class="check check--consent" style="margin-bottom:12px" data-companion-consent @if (! $hasCompanions) hidden @endif>
    <input type="checkbox" name="consent_companions" value="1" required @disabled(! $hasCompanions) @checked(old('consent_companions'))>
    <span>{{ __(\App\Models\CustomerIntakePerson::CONSENT_ON_BEHALF_TEXT) }}</span>
</label>
