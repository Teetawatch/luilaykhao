@php
  $title = __('กรุณาชำระให้ครบก่อนขึ้นรถ');
  $amountText = \App\Services\BoardingPaymentService::baht($due);
  $itemLabel = fn (array $item) => match ($item['kind']) {
    'balance' => __('ยอดส่วนที่เหลือ'),
    'installment' => __('งวดที่ :no', ['no' => $item['installment_no'] ?? '']),
    default => __('ยอดเพิ่มเติม'),
  };
@endphp

<x-emails.partials.base subject="{{ $title }} {{ $booking->booking_ref }}">

  {{-- Header --}}
  <div class="email-header hdr-amber">
    <span class="email-brand">Luilaykhao</span>
    <h1 class="header-title">{{ $title }}</h1>
    <p class="header-subtitle">{{ __('ใบจองนี้ยังมียอดที่ต้องชำระก่อนวันเดินทาง') }}</p>
    <div class="ref-badge">{{ $booking->booking_ref }}</div>
  </div>

  {{-- Body --}}
  <div class="email-body">

    <div class="greeting">
      {{ __('เรียน คุณ') }}<strong>{{ $booking->user->name ?? '-' }}</strong><br />
      @if ($daysLeft === 1)
        {{ __('พรุ่งนี้เป็นวันเดินทางของคุณ และการจองนี้ยังมียอดค้างชำระ กรุณาชำระให้ครบก่อนขึ้นรถครับ') }}
      @elseif ($daysLeft)
        {{ __('อีก :days วันจะถึงวันเดินทางของคุณ และการจองนี้ยังมียอดค้างชำระ กรุณาชำระให้ครบก่อนขึ้นรถครับ', ['days' => $daysLeft]) }}
      @else
        {{ __('การจองนี้ยังมียอดค้างชำระ กรุณาชำระให้ครบก่อนขึ้นรถครับ') }}
      @endif
    </div>

    <div class="highlight-box hl-amber" style="text-align:center;">
      <div class="amount-label">{{ __('ยอดที่ต้องชำระก่อนขึ้นรถ') }}</div>
      <div class="amount">฿{{ $amountText }}</div>
    </div>

    <p class="section-label">{{ __('รายละเอียดการจอง') }}</p>
    <div class="info-card">
      <div class="info-row">
        <span class="info-label">{{ __('ทริป / กิจกรรม') }}</span>
        <span class="info-value">{{ $booking->schedule?->trip?->tr('title') ?? '-' }}</span>
      </div>
      <div class="info-row">
        <span class="info-label">{{ __('วันเดินทาง') }}</span>
        <span class="info-value">{{ $booking->schedule?->departureLabel() ?? '-' }}</span>
      </div>
      @foreach ($items as $item)
      <div class="info-row">
        <span class="info-label">{{ $itemLabel($item) }}</span>
        <span class="info-value accent-amber">฿{{ \App\Services\BoardingPaymentService::baht((float) $item['amount']) }}</span>
      </div>
      @endforeach
    </div>

    <div class="alert-box alert-amber">
      <p class="alert-title">{{ __('ทำไมต้องชำระก่อนขึ้นรถ') }}</p>
      <p class="alert-text">
        {{ __('ตามเงื่อนไขการจอง หากยังชำระไม่ครบ ทีมงานจะเช็คอินขึ้นรถให้ไม่ได้ หากมีเหตุขัดข้อง กรุณาติดต่อทีมงานก่อนวันเดินทางครับ') }}
      </p>
    </div>

    <div class="cta-wrap">
      <a href="{{ $booking->payUrl() }}" class="cta-btn cta-amber">{{ __('ชำระเงิน') }}</a>
    </div>
    <p class="t-muted" style="text-align:center; font-size:12px; margin-top:8px;">
      {{ __('กดปุ่มด้านบนเพื่อชำระเงินได้ทันที โดยไม่ต้องเข้าสู่ระบบ') }}
      @if (count($items) > 1)
        {{ __('หากมีหลายรายการ ระบบจะให้ชำระทีละรายการจนครบ') }}
      @endif
    </p>

    <x-emails.partials.signoff />

  </div>

  <x-emails.partials.footer :value="$booking->booking_ref" />

</x-emails.partials.base>
