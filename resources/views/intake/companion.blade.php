{{-- เพื่อนหนึ่งคนที่ผู้กรอกใส่ข้อมูลให้ ($companion = ลำดับช่อง, $position = คนที่เท่าไหร่) --}}
<section class="companion" data-person data-travel-doc data-companion="{{ $companion }}">
    <div class="step">
        <span class="n"></span>
        <h2 data-companion-title>{{ __('เพื่อนคนที่ :n', ['n' => $position]) }}</h2>
    </div>
    @include('intake.person-fields')
    <button type="button" class="link-btn link-btn--danger" data-remove-person>{{ __('เอาเพื่อนคนนี้ออก') }}</button>
</section>
