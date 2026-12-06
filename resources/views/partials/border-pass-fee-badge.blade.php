{{--
    ป้าย "ค่าเอกสาร +100 บาท" ติดข้างตัวเลือก Border Pass ในหน้าลิงก์ที่ให้ลูกค้ากรอกเอง
    (/intake, /p/, /booking-passport/) — เจ้าของขอให้เห็นค่าทำตั้งแต่ก่อนเลือก ไม่ใช่โผล่หลังกด
    รับ $fee (ค่าทำต่อคนจาก Trip::borderPassFee()) — 0 = ทริปนี้ทำให้ฟรี ไม่ต้องแสดงอะไร
--}}
@if (($fee ?? 0) > 0)
    <span class="border-pass-fee-badge" style="display:inline-block;margin-left:6px;padding:1px 9px;border-radius:999px;background:#FEF3C7;border:1px solid #FCD34D;color:#92400E;font-weight:700;font-size:12px;line-height:1.6;white-space:nowrap;vertical-align:middle">{{ __('ค่าเอกสาร +:fee บาท', ['fee' => number_format($fee)]) }}</span>
@endif
