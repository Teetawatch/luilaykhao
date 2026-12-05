@php($approved = $status === \App\Models\StaffApplication::STATUS_APPROVED)
@php($needsInfo = $status === \App\Models\StaffApplication::STATUS_NEEDS_INFO)
<x-emails.partials.base :subject="__('ผลการสมัครสตาฟ')">

  <div class="email-header {{ $approved ? 'hdr-green' : ($needsInfo ? 'hdr-amber' : 'hdr-slate') }}">
    <span class="email-brand">Luilaykhao</span>
    <h1 class="header-title">
      @if($approved)
        {{ __('ยินดีต้อนรับสู่ทีมลุยเลเขา') }}
      @elseif($needsInfo)
        {{ __('ทีมงานขอข้อมูลเพิ่ม') }}
      @else
        {{ __('ผลการสมัครสตาฟ') }}
      @endif
    </h1>
    <p class="header-subtitle">{{ __('ใบสมัครสตาฟฟรีแลนซ์') }}</p>
  </div>

  <div class="email-body">

    <div class="greeting">
      {{ __('เรียน คุณ') }}<strong>{{ $application->full_name }}</strong><br />
      @if($approved)
        {{ __('ใบสมัครสตาฟของคุณผ่านการพิจารณาแล้ว ตอนนี้บัญชีของคุณเปิดเมนูทีมงานในแอปให้แล้ว ทีมงานจะติดต่อเรื่องงานแรกเร็ว ๆ นี้ครับ') }}
      @elseif($needsInfo)
        {{ __('ทีมงานได้อ่านใบสมัครของคุณแล้ว และขอข้อมูลเพิ่มเติมก่อนพิจารณาต่อครับ') }}
      @else
        {{ __('ขอบคุณที่สนใจร่วมงานกับลุยเลเขา หลังพิจารณาแล้ว รอบนี้ใบสมัครของคุณยังไม่ผ่านการคัดเลือกครับ') }}
      @endif
    </div>

    @if($application->review_message)
    <div class="alert-box {{ $needsInfo ? 'alert-amber' : 'alert-neutral' }}">
      <p class="alert-title">{{ __('ข้อความจากทีมงาน') }}</p>
      <p class="alert-text">{!! nl2br(e($application->review_message)) !!}</p>
    </div>
    @endif

    @if($needsInfo)
    <div class="cta-wrap">
      <a href="{{ $pageUrl }}" class="cta-btn cta-teal">{{ __('แก้ไขใบสมัคร') }}</a>
    </div>
    @elseif(! $approved)
    <div class="alert-box alert-neutral">
      <p class="alert-text">{{ __('คุณสมัครใหม่ได้อีกครั้งหลังจาก :days วัน ระหว่างนี้หวังว่าจะได้พบกันในทริปครับ', ['days' => \App\Models\StaffApplication::REAPPLY_AFTER_DAYS]) }}</p>
    </div>
    @endif

    <x-emails.partials.signoff />

  </div>

  <x-emails.partials.footer :label="__('ใบสมัครสตาฟ')" :value="'#'.$application->id" />

</x-emails.partials.base>
