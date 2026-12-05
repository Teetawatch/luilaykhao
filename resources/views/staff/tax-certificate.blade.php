@php
    $fmt = fn ($n) => number_format((float) $n, 2);
    $thaiMonths = ['', 'มกราคม', 'กุมภาพันธ์', 'มีนาคม', 'เมษายน', 'พฤษภาคม', 'มิถุนายน', 'กรกฎาคม', 'สิงหาคม', 'กันยายน', 'ตุลาคม', 'พฤศจิกายน', 'ธันวาคม'];
    $dateTh = $paidAt ? $paidAt->day.' '.$thaiMonths[$paidAt->month].' '.($paidAt->year + 543) : '-';
    $digits = fn (string $id) => strlen($id) === 13
        ? substr($id, 0, 1).' '.substr($id, 1, 4).' '.substr($id, 5, 5).' '.substr($id, 10, 2).' '.substr($id, 12, 1)
        : ($id !== '' ? $id : '—');
@endphp
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>หนังสือรับรองการหักภาษี ณ ที่จ่าย {{ $payout->certificate_no }}</title>
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; color: #111827; font: 14px/1.55 "Sarabun", "Noto Sans Thai", "Tahoma", sans-serif; }
        .sheet { max-width: 800px; margin: 24px auto; background: #fff; border: 1px solid #d1d5db; padding: 28px 32px; }
        h1 { font-size: 18px; margin: 0; text-align: center; }
        .sub { text-align: center; color: #4b5563; margin: 2px 0 18px; font-size: 13px; }
        .no { display: flex; justify-content: space-between; font-size: 13px; color: #374151; margin-bottom: 12px; }
        .box { border: 1px solid #9ca3af; padding: 10px 14px; margin-bottom: 10px; }
        .box h2 { font-size: 13px; margin: 0 0 6px; color: #374151; }
        .row { display: flex; gap: 12px; flex-wrap: wrap; }
        .row > div { flex: 1 1 260px; }
        .label { color: #6b7280; font-size: 12px; }
        .val { font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin: 6px 0 10px; font-size: 13px; }
        th, td { border: 1px solid #9ca3af; padding: 7px 8px; vertical-align: top; }
        th { background: #f9fafb; font-weight: 600; }
        td.num, th.num { text-align: right; white-space: nowrap; }
        .check { display: inline-block; width: 13px; height: 13px; border: 1px solid #374151; margin-right: 6px; vertical-align: -2px; text-align: center; line-height: 11px; font-size: 11px; }
        .sign { display: flex; justify-content: flex-end; margin-top: 28px; }
        .sign div { text-align: center; min-width: 260px; }
        .sign .line { border-bottom: 1px dotted #374151; height: 34px; margin-bottom: 4px; }
        .note { font-size: 12px; color: #4b5563; margin-top: 18px; }
        .toolbar { max-width: 800px; margin: 16px auto 0; text-align: right; }
        .toolbar button { font: inherit; padding: 8px 16px; border-radius: 8px; border: 1px solid #111827; background: #111827; color: #fff; cursor: pointer; }
        @media print { body { background: #fff; } .sheet { border: 0; margin: 0; padding: 0; max-width: none; } .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">พิมพ์ / บันทึกเป็น PDF</button></div>
<div class="sheet">
    <h1>หนังสือรับรองการหักภาษี ณ ที่จ่าย</h1>
    <div class="sub">ตามมาตรา 50 ทวิ แห่งประมวลรัษฎากร</div>
    <div class="no"><span>เล่มที่ / เลขที่ {{ $payout->certificate_no }}</span><span>วันที่จ่าย {{ $dateTh }}</span></div>

    <div class="box">
        <h2>ผู้มีหน้าที่หักภาษี ณ ที่จ่าย</h2>
        <div class="row">
            <div><div class="label">ชื่อ</div><div class="val">{{ $payer['name'] }}</div></div>
            <div><div class="label">เลขประจำตัวผู้เสียภาษีอากร</div><div class="val">{{ $digits($payer['tax_id']) }}</div></div>
        </div>
        <div><div class="label">ที่อยู่</div><div>{{ $payer['address'] ?: '—' }}</div></div>
    </div>

    <div class="box">
        <h2>ผู้ถูกหักภาษี ณ ที่จ่าย</h2>
        <div class="row">
            <div><div class="label">ชื่อ</div><div class="val">{{ $payee['name'] }}</div></div>
            <div><div class="label">เลขประจำตัวผู้เสียภาษีอากร (เลขบัตรประชาชน)</div><div class="val">{{ $digits($payee['tax_id']) }}</div></div>
        </div>
        <div><div class="label">ที่อยู่</div><div>{{ $payee['address'] ?: '—' }}</div></div>
    </div>

    <div style="margin: 4px 0 2px; font-size: 13px;">
        <span class="check">✓</span>ภ.ง.ด.3 (บุคคลธรรมดา)
    </div>

    <table>
        <thead>
        <tr>
            <th>ประเภทเงินได้พึงประเมินที่จ่าย</th>
            <th class="num">วัน เดือน ปี ที่จ่าย</th>
            <th class="num">จำนวนเงินที่จ่าย</th>
            <th class="num">ภาษีที่หักและนำส่งไว้</th>
        </tr>
        </thead>
        <tbody>
        <tr>
            <td>5. การจ่ายเงินได้ที่ต้องหักภาษี ณ ที่จ่าย ตามคำสั่งกรมสรรพากรที่ออกตามมาตรา 3 เตรส<br>
                <span class="label">ค่าบริการ (ค่าตอบแทนทีมงานนำเที่ยว {{ $payout->earning_count }} งาน) อัตรา {{ rtrim(rtrim(number_format((float) $payout->withholding_percent, 2), '0'), '.') }}%</span></td>
            <td class="num">{{ $dateTh }}</td>
            <td class="num">{{ $fmt($payout->gross_amount) }}</td>
            <td class="num">{{ $fmt($payout->withholding_amount) }}</td>
        </tr>
        <tr>
            <th style="text-align:right">รวม</th>
            <td></td>
            <th class="num">{{ $fmt($payout->gross_amount) }}</th>
            <th class="num">{{ $fmt($payout->withholding_amount) }}</th>
        </tr>
        </tbody>
    </table>

    <div style="font-size: 13px;">ผู้จ่ายเงิน <span class="check">✓</span>หัก ณ ที่จ่าย &nbsp;·&nbsp; ยอดโอนสุทธิ {{ $fmt($payout->net_amount) }} บาท</div>

    <div class="sign">
        <div>
            <div class="line"></div>
            <div>ผู้มีหน้าที่หักภาษี ณ ที่จ่าย</div>
            <div class="label">{{ $payer['name'] }}</div>
            <div class="label">วันที่ {{ $dateTh }}</div>
        </div>
    </div>

    <div class="note">เอกสารนี้ออกโดยระบบจากรายการโอนค่าตอบแทนเลขที่ {{ $payout->id }} — ใช้ประกอบการยื่นภาษีเงินได้บุคคลธรรมดาของผู้ถูกหักภาษี</div>
</div>
</body>
</html>
