@php
  $subjectLine = match ($kind) {
    'cancelled' => __('ยกเลิกการจองที่พักแล้ว'),
    'refunded' => __('โอนเงินคืนค่าที่พักแล้ว'),
    default => __('ใบยืนยันการจองที่พัก'),
  };
  $hdr = match ($kind) { 'cancelled' => 'hdr-red', 'refunded' => 'hdr-teal', default => 'hdr-green' };
  $units = max(1, (int) $b->units);
@endphp
<x-emails.partials.base :subject="$subjectLine">

  {{-- Header --}}
  <div class="email-header {{ $hdr }}">
    <span class="email-brand">Luilaykhao</span>
    <h1 class="header-title">{{ $subjectLine }}</h1>
    <p class="header-subtitle">
      @if($kind === 'cancelled')
        {{ __('ทีมงานได้ยกเลิกการจองที่พักตามรายละเอียดด้านล่างเรียบร้อยแล้ว') }}
      @elseif($kind === 'refunded')
        {{ __('ทีมงานได้โอนเงินคืนเข้าบัญชีที่คุณแจ้งไว้เรียบร้อยแล้ว') }}
      @else
        {{ __('กรุณาเก็บอีเมลฉบับนี้ไว้ และแสดงหมายเลขการจองเมื่อเช็คอิน') }}
      @endif
    </p>
  </div>

  {{-- Body --}}
  <div class="email-body">

    <div class="greeting">
      {{ __('เรียน คุณ') }}<strong>{{ $b->guest_name }}</strong><br />
      @if($kind === 'cancelled')
        {{ __('ทีมงานขอแจ้งให้ทราบว่าการจองที่พัก :stay ได้รับการยกเลิกแล้วครับ', ['stay' => $stayName]) }}
      @elseif($kind === 'refunded')
        {{ __('ทีมงานขอแจ้งให้ทราบว่าได้โอนเงินคืนค่าที่พัก :stay เรียบร้อยแล้วครับ', ['stay' => $stayName]) }}
      @else
        {{ __('ขอบคุณที่จองที่พักกับลุยเลเขา การจองของคุณได้รับการยืนยันแล้ว รายละเอียดทั้งหมดอยู่ด้านล่างครับ') }}
      @endif
    </div>

    {{-- Ref / amount --}}
    @if($kind === 'refunded' && $refund)
      <div class="highlight-box hl-teal" style="text-align:center;">
        <div class="amount-label">{{ __('ยอดเงินคืน') }}</div>
        <div class="amount">฿{{ number_format((float) $refund['amount'], 2) }}</div>
        @if($refund['account_masked'])
          <div class="amount-note">{{ __('เข้าบัญชี :account', ['account' => $refund['account_masked']]) }}</div>
        @endif
      </div>
    @else
      <div class="highlight-box {{ $kind === 'cancelled' ? 'hl-slate' : 'hl-green' }}" style="text-align:center;">
        <div class="amount-label">{{ __('หมายเลขการจอง') }}</div>
        <div class="amount">{{ $b->ref }}</div>
        <div class="amount-note">{{ __($b->statusLabel()) }}</div>
      </div>
    @endif

    {{-- Stay --}}
    <p class="section-label">{{ __('ที่พัก') }}</p>
    <div class="info-card">
      <div class="info-card-header">
        <span class="info-card-title">{{ $stayName }}</span>
      </div>
      @if($communityName)
      <div class="info-row">
        <span class="info-label">{{ __('ชุมชน') }}</span>
        <span class="info-value">{{ $communityName }}</span>
      </div>
      @endif
      @if($province)
      <div class="info-row">
        <span class="info-label">{{ __('จังหวัด') }}</span>
        <span class="info-value">{{ $province }}</span>
      </div>
      @endif
      @if($kind === 'confirmed' && $stay?->address)
      <div class="info-row">
        <span class="info-label">{{ __('ที่อยู่') }}</span>
        <span class="info-value">{{ $stay->address }}</span>
      </div>
      @endif
      @if($kind === 'confirmed' && $mapUrl)
      <div class="info-row">
        <span class="info-label">{{ __('แผนที่') }}</span>
        <span class="info-value"><a href="{{ $mapUrl }}" class="t-teal">{{ __('เปิดแผนที่นำทาง') }}</a></span>
      </div>
      @endif
      @if($kind === 'confirmed' && $contact)
        @if($contact['host_name'])
        <div class="info-row">
          <span class="info-label">{{ __('เจ้าของที่พัก') }}</span>
          <span class="info-value">{{ $contact['host_name'] }}</span>
        </div>
        @endif
        @if($contact['phone'])
        <div class="info-row">
          <span class="info-label">{{ $contact['phone_owner'] === 'host' ? __('เบอร์ที่พัก') : __('เบอร์ทีมงาน') }}</span>
          <span class="info-value"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" class="t-teal">{{ $contact['phone'] }}</a></span>
        </div>
        @endif
        @if($contact['line_id'])
        <div class="info-row">
          <span class="info-label">LINE</span>
          <span class="info-value">{{ $contact['line_id'] }}</span>
        </div>
        @endif
      @endif
    </div>

    {{-- Stay details --}}
    <p class="section-label">{{ __('รายละเอียดการเข้าพัก') }}</p>
    <div class="info-card">
      <div class="info-row">
        <span class="info-label">{{ __('เช็คอิน') }}</span>
        <span class="info-value">{{ $checkInLabel }} · {{ __('ตั้งแต่ :time น.', ['time' => $stay?->check_in_time]) }}</span>
      </div>
      <div class="info-row">
        <span class="info-label">{{ __('เช็คเอาท์') }}</span>
        <span class="info-value">{{ $checkOutLabel }} · {{ __('ก่อน :time น.', ['time' => $stay?->check_out_time]) }}</span>
      </div>
      <div class="info-row">
        <span class="info-label">{{ __('จำนวนคืน') }}</span>
        <span class="info-value">{{ \App\Support\AppLocale::choice(':count คืน', (int) $b->nights, ['count' => (int) $b->nights]) }}</span>
      </div>
      <div class="info-row">
        <span class="info-label">{{ __('ห้องพัก') }}</span>
        <span class="info-value">{{ $roomName }} × {{ $units }}</span>
      </div>
      <div class="info-row">
        <span class="info-label">{{ __('ผู้เข้าพัก') }}</span>
        <span class="info-value">{{ \App\Support\AppLocale::choice(':count คน', (int) $b->guests, ['count' => (int) $b->guests]) }}</span>
      </div>
      <div class="info-row">
        <span class="info-label">{{ __('ชื่อผู้เข้าพัก') }}</span>
        <span class="info-value">{{ $b->guest_name }}</span>
      </div>
      <div class="info-row">
        <span class="info-label">{{ __('เบอร์ติดต่อ') }}</span>
        <span class="info-value">{{ $b->guest_phone }}</span>
      </div>
      @if($b->note)
      <div class="info-row">
        <span class="info-label">{{ __('หมายเหตุถึงที่พัก') }}</span>
        <span class="info-value">{{ $b->note }}</span>
      </div>
      @endif
    </div>

    {{-- Price breakdown --}}
    @if($kind === 'confirmed')
    <p class="section-label">{{ __('รายละเอียดค่าใช้จ่าย') }}</p>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>{{ __('รายการ') }}</th>
            <th style="text-align:right;">{{ __('จำนวนเงิน') }}</th>
          </tr>
        </thead>
        <tbody>
          @foreach($nightly as $night)
          <tr>
            <td>{{ __('คืนวันที่ :date', ['date' => $night['label']]) }}@if($units > 1) <span class="cell-muted">× {{ $units }}</span>@endif</td>
            <td>฿{{ number_format($night['amount'], 2) }}</td>
          </tr>
          @endforeach
          @if((float) $b->extra_guest_amount > 0)
          <tr>
            <td>{{ __('ผู้เข้าพักเพิ่ม') }}</td>
            <td>฿{{ number_format((float) $b->extra_guest_amount, 2) }}</td>
          </tr>
          @endif
          @foreach($experiences as $exp)
          <tr>
            <td>{{ $exp['title'] ?? '' }} <span class="cell-muted">× {{ (int) ($exp['people'] ?? 1) }}</span></td>
            <td>฿{{ number_format((float) ($exp['amount'] ?? 0), 2) }}</td>
          </tr>
          @endforeach
          <tr>
            <td class="cell-strong">{{ __('ยอดรวม') }}</td>
            <td class="cell-strong">฿{{ number_format((float) $b->total_amount, 2) }}</td>
          </tr>
          @if($b->paid_at)
          <tr>
            <td>{{ __('ชำระแล้ว') }}@if($paidLabel) <span class="cell-muted">· {{ $paidLabel }}</span>@endif @if($paymentMethod)<br /><span class="cell-muted">{{ $paymentMethod }}</span>@endif</td>
            <td><span class="badge-paid">฿{{ number_format((float) $b->paid_amount, 2) }}</span></td>
          </tr>
          @endif
        </tbody>
      </table>
    </div>
    @endif

    {{-- Refund (cancelled) --}}
    @if($kind === 'cancelled')
      @if($refund && $refund['status'] === 'pending')
        <div class="highlight-box hl-amber" style="text-align:center;">
          <div class="amount-label">{{ __('ยอดเงินคืนตามนโยบาย (:percent%)', ['percent' => $refund['percent']]) }}</div>
          <div class="amount">฿{{ number_format((float) $refund['amount'], 2) }}</div>
          <div class="amount-note">
            @if($refund['account_set'])
              {{ __('ทีมงานจะโอนเข้าบัญชี :account :when', ['account' => $refund['account_masked'], 'when' => $refund['expected_by_label'] ?? '']) }}
            @else
              {{ __('กรุณาแจ้งบัญชีรับเงินคืน ทีมงานจะโอนภายใน :days วันทำการหลังได้รับข้อมูล', ['days' => $refund['business_days']]) }}
            @endif
          </div>
        </div>
        @unless($refund['account_set'])
        <div class="cta-wrap">
          <a href="{{ $bookingUrl }}" class="cta-btn cta-amber">{{ __('แจ้งบัญชีรับเงินคืน') }}</a>
        </div>
        @endunless
      @elseif($refund && $refund['status'] === 'none')
        <div class="alert-box alert-neutral">
          <p class="alert-title">{{ __('ไม่มีเงินคืนสำหรับการยกเลิกครั้งนี้') }}</p>
          <p class="alert-text">{{ __('การยกเลิกอยู่ในช่วงที่นโยบายของที่พักไม่คืนเงิน หากมีข้อสงสัยกรุณาติดต่อทีมงานครับ') }}</p>
        </div>
      @else
        <div class="alert-box alert-neutral">
          <p class="alert-text">{{ __('การจองนี้ยังไม่มีการชำระเงิน จึงไม่มียอดที่ต้องคืนครับ') }}</p>
        </div>
      @endif
      @if($b->cancel_reason)
        <div class="alert-box alert-neutral">
          <p class="alert-title">{{ __('เหตุผลการยกเลิก') }}</p>
          <p class="alert-text">{{ $b->cancel_reason }}</p>
        </div>
      @endif
    @endif

    {{-- Refunded --}}
    @if($kind === 'refunded' && $refund)
    <div class="info-card">
      <div class="info-row">
        <span class="info-label">{{ __('ยอดที่ชำระไว้') }}</span>
        <span class="info-value">฿{{ number_format((float) $refund['paid_amount'], 2) }}</span>
      </div>
      <div class="info-row">
        <span class="info-label">{{ __('ยอดเงินคืน') }}</span>
        <span class="info-value t-teal">฿{{ number_format((float) $refund['amount'], 2) }}</span>
      </div>
      @if($refund['refund_note'])
      <div class="info-row">
        <span class="info-label">{{ __('หมายเหตุ') }}</span>
        <span class="info-value">{{ $refund['refund_note'] }}</span>
      </div>
      @endif
    </div>
    <div class="alert-box alert-neutral">
      <p class="alert-text">{{ __('ยอดเงินอาจใช้เวลาแสดงในบัญชีตามรอบของธนาคาร หากยังไม่ได้รับภายใน 2 วันทำการ กรุณาติดต่อทีมงานพร้อมหมายเลขการจองครับ') }}</p>
    </div>
    @endif

    {{-- Cancellation policy as real dates --}}
    @if($kind === 'confirmed')
    <div class="alert-box alert-blue">
      <p class="alert-title">{{ __('นโยบายการยกเลิก (:label)', ['label' => $policy['label']]) }}</p>
      <p class="alert-text">
        @if($schedule)
          @foreach($schedule['windows'] as $window)
            {{ $window['label'] }}<br />
          @endforeach
          {{ $schedule['check_in_note'] }}<br />
        @else
          @foreach($policy['lines'] as $line)
            {{ $line }}<br />
          @endforeach
        @endif
        {{ __('เงินคืนโอนเข้าบัญชีที่แจ้งไว้ภายใน :days วันทำการ', ['days' => \App\Support\StayPolicySchedule::REFUND_BUSINESS_DAYS]) }}
      </p>
    </div>

    @if($houseRules)
    <div class="alert-box alert-amber">
      <p class="alert-title">{{ __('กฎของที่พัก') }}</p>
      <p class="alert-text">{!! nl2br(e($houseRules)) !!}</p>
    </div>
    @endif
    @endif

    <div class="cta-wrap">
      <a href="{{ $bookingUrl }}" class="cta-btn {{ $kind === 'cancelled' ? 'cta-slate' : 'cta-teal' }}">{{ __('ดูใบจองที่พัก') }}</a>
    </div>

    <x-emails.partials.signoff />

  </div>

  <x-emails.partials.footer :value="$b->ref" />

</x-emails.partials.base>
