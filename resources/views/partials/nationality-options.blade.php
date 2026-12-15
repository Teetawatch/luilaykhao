{{-- ตัวเลือกสัญชาติ (ไม่รวมไทย) — ที่พบบ่อยขึ้นก่อน ใช้ใน select ของลิงก์กรอกข้อมูล --}}
@php($nationalityGroups = \App\Support\Nationalities::foreignGroups())
<optgroup label="{{ __('ที่พบบ่อย') }}">
    @foreach ($nationalityGroups['popular'] as $country)
        <option value="{{ $country['code'] }}" @selected(($picked ?? null) === $country['code'])>{{ $country['flag'] }} {{ $country['name'] }}</option>
    @endforeach
</optgroup>
<optgroup label="{{ __('ทุกประเทศ') }}">
    @foreach ($nationalityGroups['others'] as $country)
        <option value="{{ $country['code'] }}" @selected(($picked ?? null) === $country['code'])>{{ $country['flag'] }} {{ $country['name'] }}</option>
    @endforeach
</optgroup>
