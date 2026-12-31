<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Payment provider
    |--------------------------------------------------------------------------
    |
    | 'manual' — วิธีเดิม: เราสร้าง PromptPay QR เอง ลูกค้าโอนแล้วอัปสลิป ทีมงาน
    |            ตรวจยอดเองทุกใบ (ไม่มี OCR แล้วตั้งแต่ 2026-11-26)
    | 'beam'   — Beam Checkout เป็นคนออก QR และบอกเราว่าเงินเข้าจริงแล้วผ่าน
    |            webhook charge.succeeded ไม่มีสลิป ไม่มีการตรวจด้วยมือ
    |
    | สวิตช์นี้มีไว้เพื่อกลับไปทาง 'manual' ได้ทันทีถ้า Beam ล่ม โดยไม่ต้องดีพลอย
    | โค้ดฝั่งสลิปจึงยังอยู่ครบและยังต้องผ่านเทสต์
    |
    */

    'provider' => env('PAYMENT_PROVIDER', 'manual'),

    /*
    |--------------------------------------------------------------------------
    | Beam Checkout
    |--------------------------------------------------------------------------
    |
    | https://docs.beamcheckout.com — auth เป็น HTTP Basic ด้วย merchant id + api key
    | ปล่อย merchant_id หรือ api_key ว่างไว้ = ปิดฟีเจอร์ทั้งก้อน (BeamClient::enabled()
    | คืน false และ provider จะถูกบังคับกลับไปเป็น manual) แบบเดียวกับที่ Live Activity
    | no-op เมื่อ APNS_* ไม่ได้ตั้ง — ตั้งครึ่งๆ กลางๆ แล้วเงียบคือสิ่งที่แย่ที่สุด
    |
    | webhook_secret คือ HMAC key จาก Beam Lighthouse ซึ่ง "เป็น base64 อยู่แล้ว"
    | ต้อง base64_decode ก่อนเอาไปใช้เซ็น ไม่ใช่ใช้สตริงตรงๆ
    |
    | ค่าที่มี fallback ใช้ ?: ไม่ใช่พารามิเตอร์ตัวที่สองของ env() เพราะบรรทัดที่เขียน
    | ว่า BEAM_RETURN_URL= เฉยๆ ให้ค่าเป็นสตริงว่าง ไม่ใช่ null — env() จึงถือว่า
    | "ตั้งแล้ว" และไม่ใช้ค่า default ให้ ผลคือ returnUrl กลายเป็น "?payment=123"
    | ที่พาลูกค้าไปไหนไม่ได้ ทั้งที่ .env.example เองก็เว้นบรรทัดนั้นว่างไว้
    |
    */

    'beam' => [
        'base_url' => env('BEAM_BASE_URL') ?: 'https://playground.api.beamcheckout.com',
        'merchant_id' => env('BEAM_MERCHANT_ID'),
        'api_key' => env('BEAM_API_KEY'),
        'webhook_secret' => env('BEAM_WEBHOOK_SECRET'),

        // publishable key จาก Lighthouse — ใช้ "สร้าง card token" จากแอปตรงไป Beam
        // (เลขบัตรไม่ผ่านเซิร์ฟเวอร์เรา) เป็นค่าสาธารณะ ส่งให้ client ได้ ไม่ใช่ api_key
        // ว่าง = ปิด "บันทึกบัตร / จ่ายด้วยบัตรในแอป" ทั้งก้อน (PaymentGateway::cardTokens)
        'publishable_key' => env('BEAM_PUBLISHABLE_KEY'),

        // QR มีอายุกี่นาที — ถูกตัดให้สั้นลงอัตโนมัติถ้าการจองเหลือเวลาน้อยกว่านี้
        'qr_ttl_minutes' => (int) (env('BEAM_QR_TTL_MINUTES') ?: 15),

        // ปลายทางที่ Beam เด้งกลับหลังจ่ายผ่านแอปธนาคาร (REDIRECT flow)
        // luilaykhao.com เป็น app-link ของแอปอยู่แล้ว มือถือจึงกลับเข้าแอปได้เลย
        'return_url' => env('BEAM_RETURN_URL')
            ?: rtrim((string) env('APP_URL'), '/').'/payment/return',

        // ช่องทางที่เปิดรับ เรียงตามที่อยากให้ลูกค้าเห็น
        // CHECKOUT ไม่ใช่ paymentMethodType ของ Beam — เป็นชื่อของเราเองสำหรับ "ส่งไปหน้า
        // ชำระเงินของ Beam" (Payment Link) ดูก้อน checkout ข้างล่าง
        'methods' => ['QR_PROMPT_PAY', 'KPLUS', 'SCB_EASY', 'KRUNGSRI_APP', 'BANGKOK_BANK_APP', 'CHECKOUT'],

        /*
        | หน้าชำระเงินของ Beam — บัตร / Apple Pay / Google Pay / ผ่อนบัตร / e-Wallet /
        | โมบายแบงก์กิ้ง ทั้งหมดในปุ่มเดียว
        |
        | ทำไมไม่ยิง Charges API ทีละช่องทางเหมือน QR: บัตรผ่าน API ต้องให้ลูกค้ากรอกเลขบัตร
        | ในฟอร์มของเรา (ขอบเขต PCI DSS + ต้องทำฟอร์มเองทั้งเว็บและแอป) และ Apple Pay /
        | Google Pay ไม่มีใน Charges API เลย มีแค่บนหน้าของ Beam ส่วน e-Wallet ก็จะต้องมี
        | ปุ่มแยกอีกห้าปุ่ม หน้าเดียวของ Beam ครอบได้หมดและโชว์เฉพาะที่ใช้ได้บนเครื่องนั้น
        |
        | groups คือ linkSettings ของ Beam — ส่งไปแล้ว ค่าตั้งต้นใน Lighthouse จะไม่ถูกใช้
        | กับลิงก์นั้นอีก กลุ่มที่ปิดที่นี่จึงหายจากหน้าจริงๆ แต่กลุ่มที่เปิดที่นี่จะขึ้นได้ก็
        | ต่อเมื่อบัญชี merchant เปิดช่องทางนั้นไว้แล้วด้วย
        */
        'checkout' => [
            // เผื่อเวลากรอกบัตร + 3DS นานกว่าสแกน QR — ยังถูกตัดด้วยเวลาคืนที่นั่งเสมอ
            'ttl_minutes' => (int) (env('BEAM_CHECKOUT_TTL_MINUTES') ?: 30),
            'groups' => [
                'card' => (bool) env('BEAM_CHECKOUT_CARD', true),
                'cardInstallments' => (bool) env('BEAM_CHECKOUT_CARD_INSTALLMENTS', true),
                'eWallets' => (bool) env('BEAM_CHECKOUT_E_WALLETS', true),
                'mobileBanking' => (bool) env('BEAM_CHECKOUT_MOBILE_BANKING', true),
                'qrPromptPay' => (bool) env('BEAM_CHECKOUT_QR_PROMPT_PAY', true),
                'buyNowPayLater' => (bool) env('BEAM_CHECKOUT_BUY_NOW_PAY_LATER', false),
            ],
            // งวดผ่อนบัตรที่เปิด — Beam รองรับ 3, 4, 6, 10 เดือน
            'installment_months' => [3, 4, 6, 10],

            // ยอดขั้นต่ำที่ผ่อนบัตรได้ ต้องตรงกับ "payment settings" ใน Lighthouse — Beam
            // ปฏิเสธทั้งลิงก์ (บัตร/e-Wallet หายไปด้วย) ถ้าเปิดงวดผ่อนให้ยอดที่ต่ำกว่านี้
            // ถ้า Lighthouse ตั้งไว้สูงกว่า ระบบอ่านค่าจริงจาก error ของ Beam แล้วจำไว้เอง
            'installment_min_amount' => (float) (env('BEAM_INSTALLMENT_MIN_AMOUNT') ?: 3000),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | PromptPay / bank transfer details
    |--------------------------------------------------------------------------
    |
    | Used to render the PromptPay QR and bank account on the public payment
    | page (and anywhere else a transfer destination is shown). Defaults mirror
    | the values hard-coded in the Flutter customer app so QR payloads match.
    |
    */

    'promptpay_id' => env('PROMPTPAY_ID', '004999239362071'),
    'promptpay_id_display' => env('PROMPTPAY_ID_DISPLAY', '004-99923936-2071'),
    'merchant_name' => env('PAYMENT_MERCHANT_NAME', 'LUILAYKHAO'),

    'bank_name' => env('PAYMENT_BANK_NAME', 'ธนาคารกสิกรไทย'),
    'bank_account' => env('PAYMENT_BANK_ACCOUNT', '230-139095-8'),
    'bank_holder' => env('PAYMENT_BANK_HOLDER', 'นายธีร์ธวัช พิพัฒน์เดชธน'),
    // ที่หน้าจ่ายเงินบนเว็บโชว์ (GET payments/receiving-account) — ตัวย่อธนาคาร + ชื่อบัญชีแบบแบรนด์
    'bank_short' => env('PAYMENT_BANK_SHORT', 'KBANK'),
    'account_label' => env('PAYMENT_ACCOUNT_LABEL', 'ลุยเลเขา'),

    'support_phone' => env('PAYMENT_SUPPORT_PHONE', '062-612-6006'),

    /*
    |--------------------------------------------------------------------------
    | Payment webhook
    |--------------------------------------------------------------------------
    |
    | Shared secret used to authenticate inbound payment-gateway webhooks. The
    | sender signs the raw request body with HMAC-SHA256 and puts the hex digest
    | in the X-Payment-Signature header. When empty, the webhook endpoint is
    | treated as disabled (503) instead of accepting anonymous calls.
    |
    */

    'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Cancellation / refund policy
    |--------------------------------------------------------------------------
    |
    | Surfaced on every public trip page (via TripResource) as a trust block.
    | Uniform across trips — edit here to change the published terms. `percent`
    | is the share of the paid amount refunded within that tier and drives the
    | colour of the badge on the web.
    |
    */

    'cancellation_policy' => [
        'free_change_days' => (int) env('CANCELLATION_FREE_CHANGE_DAYS', 45),
        'tiers' => [
            [
                'range' => 'ก่อนเดินทางมากกว่า 45 วัน',
                'detail' => 'คืนเงินเต็มจำนวน หรือเลื่อนวัน / เปลี่ยนผู้เดินทางแทนได้ฟรี',
                'percent' => 100,
            ],
            [
                'range' => 'ก่อนเดินทาง 30–44 วัน',
                'detail' => 'คืนเงิน 50% ของยอดที่ชำระแล้ว',
                'percent' => 50,
            ],
            [
                'range' => 'ก่อนเดินทางน้อยกว่า 30 วัน',
                'detail' => 'ขอสงวนสิทธิ์ไม่คืนเงิน แต่ยังเปลี่ยนผู้เดินทางแทนได้',
                'percent' => 0,
            ],
        ],
        'note' => 'การคืนเงินจะดำเนินการภายใน 7–14 วันทำการนับจากวันที่อนุมัติ หากผู้จัดยกเลิกทริปเอง ลูกค้าจะได้รับเงินคืนเต็มจำนวนทุกกรณี',
    ],

    /*
    |--------------------------------------------------------------------------
    | นโยบายยกเลิก — ทริปต่างประเทศ
    |--------------------------------------------------------------------------
    |
    | คนละชุดกับทริปในประเทศโดยตั้งใจ เพราะโครงสร้างต้นทุนไม่เหมือนกันเลย:
    | ทริปในประเทศเราจ่ายค่ารถ/ที่พักทีหลังและเลื่อนได้ แต่ทริปต่างประเทศต้อง
    | ออกตั๋วเครื่องบินเป็นชื่อผู้เดินทางล่วงหน้า ซึ่งสายการบินไม่คืนเงินและ
    | เปลี่ยนชื่อไม่ได้ ถ้าใช้นโยบายเดียวกัน "คืนเต็มจำนวนก่อน 45 วัน" จะกลายเป็น
    | คำสัญญาที่เราจ่ายเองทั้งก้อน
    |
    | ตัวเลขวันและเปอร์เซ็นต์ผูกกับเงื่อนไขตั๋วของแต่ละปลายทาง ทีมงานปรับได้ที่
    | .env โดยไม่ต้องแก้โค้ด
    |
    */
    'cancellation_policy_international' => [
        'free_change_days' => (int) env('CANCELLATION_INTL_FREE_CHANGE_DAYS', 60),
        // เส้นแบ่งของขั้นกลาง (คืนบางส่วน) — โค้ดคำนวณยอดคืนอ่านสองค่านี้ ไม่ได้
        // ฮาร์ดโค้ดไว้อีกที่ ตัวเลขที่ลูกค้าเห็นกับตัวเลขที่ระบบคืนจึงตรงกันเสมอ
        'partial_refund_days' => (int) env('CANCELLATION_INTL_PARTIAL_REFUND_DAYS', 45),
        'partial_refund_percent' => (int) env('CANCELLATION_INTL_PARTIAL_REFUND_PERCENT', 50),
        'tiers' => [
            [
                'range' => 'ก่อนออกตั๋วเครื่องบิน และก่อนเดินทางมากกว่า 60 วัน',
                'detail' => 'คืนเงินเต็มจำนวน หรือเลื่อนรอบ / เปลี่ยนผู้เดินทางแทนได้ฟรี',
                'percent' => 100,
            ],
            [
                'range' => 'ออกตั๋วแล้ว หรือก่อนเดินทาง 45–60 วัน',
                'detail' => 'คืนเงินส่วนที่ไม่ใช่ค่าตั๋วเครื่องบินและค่ามัดจำที่ปลายทางจ่ายไปแล้ว',
                'percent' => 50,
            ],
            [
                'range' => 'ก่อนเดินทางน้อยกว่า 45 วัน',
                'detail' => 'ขอสงวนสิทธิ์ไม่คืนเงิน ตั๋วเครื่องบินและค่าธรรมเนียมวีซ่าคืนไม่ได้ '
                    .'และเปลี่ยนชื่อผู้เดินทางบนตั๋วไม่ได้',
                'percent' => 0,
            ],
        ],
        'note' => 'ค่าตั๋วเครื่องบิน ค่าธรรมเนียมวีซ่า และค่าใบอนุญาตขึ้นเขา เป็นค่าใช้จ่ายที่ '
            .'ผู้ให้บริการปลายทางไม่คืนให้เราเช่นกัน จึงไม่รวมอยู่ในยอดที่คืนได้ '
            .'แนะนำให้ทำประกันการเดินทางที่คุ้มครองการยกเลิก หากผู้จัดยกเลิกทริปเอง '
            .'ลูกค้าจะได้รับเงินคืนเต็มจำนวนทุกกรณี',
    ],

    /*
    |--------------------------------------------------------------------------
    | นโยบายยกเลิก — ทริปต่างประเทศที่นั่งรถหรือเรือไป
    |--------------------------------------------------------------------------
    |
    | วันและเปอร์เซ็นต์ใช้ค่าเดียวกับชุดบน (.env ตัวเดียวกัน) ต่างกันที่เหตุผล: เงินที่
    | คืนไม่ได้ของทริปลาวคือมัดจำที่พักกับค่าใบอนุญาตที่ปลายทาง ไม่ใช่ตั๋วเครื่องบิน
    | ดู App\Support\CancellationPolicy ว่าใครได้ชุดไหน
    |
    */
    'cancellation_policy_international_road' => [
        'free_change_days' => (int) env('CANCELLATION_INTL_FREE_CHANGE_DAYS', 60),
        'partial_refund_days' => (int) env('CANCELLATION_INTL_PARTIAL_REFUND_DAYS', 45),
        'partial_refund_percent' => (int) env('CANCELLATION_INTL_PARTIAL_REFUND_PERCENT', 50),
        'tiers' => [
            [
                'range' => 'ก่อนเดินทางมากกว่า 60 วัน',
                'detail' => 'คืนเงินเต็มจำนวน หรือเลื่อนรอบ / เปลี่ยนผู้เดินทางแทนได้ฟรี',
                'percent' => 100,
            ],
            [
                'range' => 'ก่อนเดินทาง 45–60 วัน',
                'detail' => 'คืนเงินส่วนที่ไม่ใช่ค่ามัดจำที่ปลายทางจ่ายไปแล้ว',
                'percent' => 50,
            ],
            [
                'range' => 'ก่อนเดินทางน้อยกว่า 45 วัน',
                'detail' => 'ขอสงวนสิทธิ์ไม่คืนเงิน ค่าที่พัก ค่ารถ และใบอนุญาตที่ปลายทางคืนไม่ได้',
                'percent' => 0,
            ],
        ],
        'note' => 'ค่ามัดจำที่พัก ค่ารถ และค่าใบอนุญาตเข้าพื้นที่ที่ปลายทาง เป็นค่าใช้จ่ายที่ '
            .'ผู้ให้บริการไม่คืนให้เราเช่นกัน จึงไม่รวมอยู่ในยอดที่คืนได้ '
            .'หากผู้จัดยกเลิกทริปเอง ลูกค้าจะได้รับเงินคืนเต็มจำนวนทุกกรณี',
        // ต่อท้ายหมายเหตุของทริปที่มีทั้งรอบบินและรอบนั่งรถ
        'mixed_note' => 'รอบที่นั่งรถไปใช้จำนวนวันเดียวกัน โดยไม่มีส่วนของค่าตั๋วเครื่องบิน',
    ],
];
