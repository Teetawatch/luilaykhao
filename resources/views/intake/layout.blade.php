{{--
    เลย์เอาต์ของหน้าสาธารณะ "ให้ลูกค้ากรอกข้อมูลเอง" (/r/ และ /g/)

    แยกจาก passenger-fill.layout โดยตั้งใจ — หน้านั้นออกให้ทีละคนหลังมีการจองแล้ว
    ส่วนหน้านี้คือหน้าแรกที่ลูกค้าใหม่เห็นก่อนตัดสินใจฝากข้อมูล หน้าตาจึงต้องทำให้
    เชื่อใจได้ในสามวินาทีแรก และใช้โทนสีเดียวกับเว็บหลัก (Deep Forest / Canopy)

    ทุกอย่างอยู่ในไฟล์เดียว ไม่พึ่ง Vite/CDN เพราะหน้านี้ถูกเปิดจากลิงก์ในแชท
    ผ่านเบราว์เซอร์ในแอปไลน์/เฟส/ไอจี ที่บางเครื่องโหลดของข้ามโดเมนไม่ผ่าน
--}}
<!DOCTYPE html>
<html lang="{{ \App\Support\AppLocale::htmlLang() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    {{-- ลิงก์นี้ถูกส่งต่อในแชท ไม่ควรถูกจัดทำดัชนี --}}
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0D2B1E">
    <meta name="color-scheme" content="light only">
    <title>@yield('title', 'กรอกข้อมูลผู้เดินทาง') {{ __('· ลุยเลเขา') }}</title>

    {{-- การ์ดพรีวิวตอนวางลิงก์ในแชท — ลิงก์นี้เดินทางด้วยการวางในไลน์/เมสเซนเจอร์
         เป็นหลัก ถ้าไม่มีการ์ด ลูกค้าเห็นแค่ URL สุ่มยาว ๆ แล้วลังเลที่จะกด
         และตอนลูกค้าส่งลิงก์กลุ่มต่อให้เพื่อน การ์ดคือสิ่งที่อธิบายแทนเขา --}}
    @php
        $ogTitle = ($ogTitle ?? null) ?: (($heroTitle ?? __('กรอกข้อมูลผู้เดินทาง')).__(' · ลุยเลเขา'));
        $ogDescription = ($ogDescription ?? null) ?: ($heroSub ?? __('กรอกข้อมูลผู้เดินทางล่วงหน้า ใช้เวลาประมาณ 2 นาที'));
        $ogImage = ($ogImage ?? null) ?: ($heroImage ?? null);
    @endphp
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ __('ลุยเลเขา') }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="{{ $ogTitle }}">
    <meta property="og:description" content="{{ $ogDescription }}">
    @if ($ogImage)
        <meta property="og:image" content="{{ $ogImage }}">
        <meta property="og:image:alt" content="{{ $heroTitle ?? __('ลุยเลเขา') }}">
    @endif
    <meta name="twitter:card" content="{{ $ogImage ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $ogTitle }}">
    <meta name="twitter:description" content="{{ $ogDescription }}">
    @if ($ogImage)
        <meta name="twitter:image" content="{{ $ogImage }}">
    @endif

    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/logo.png') }}">
    <link rel="stylesheet" href="{{ asset('fonts/db-heavent/db-heavent.css') }}?v={{ filemtime(public_path('fonts/db-heavent/db-heavent.css')) }}">

    <style>
        :root {
            --forest: #0D2B1E;
            --forest-mid: #1A3A2E;
            --canopy: #047857;
            --canopy-dark: #065F46;
            --leaf: #34D399;
            --ink: #0D2B1E;
            --body: #2C4A3A;
            --muted: #5A6F63;
            --line: #E4EBE6;
            --line-mid: #D3DFD8;
            --field: #F7FAF8;
            --tint: #EEF7F2;
            --tint-line: #CFE6DA;
            --bg: #F2F5F3;
            --amber: #8A5A00;
            --amber-bg: #FFF8E8;
            --amber-line: #F1DCAB;
            --danger: #B42318;
            --danger-bg: #FEF3F2;
            --danger-line: #F6C9C4;
            --ring: rgba(4, 120, 87, .14);
            --radius: 12px;
            --band: #F1F5F2;
        }

        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        [hidden] { display: none !important; }

        html { -webkit-text-size-adjust: 100%; scroll-behavior: smooth; scroll-padding-top: 24px; }

        body {
            font-family: 'DB Heavent', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: #fff;
            color: var(--body);
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
            -webkit-tap-highlight-color: transparent;
        }

        /* ── หัวหน้าสีเข้ม เต็มความกว้าง ───────────────────────────────── */
        .top {
            position: relative; overflow: hidden; color: #fff; background: #123726;
        }
        .top-media { position: absolute; inset: 0; background-size: cover; background-position: center; }
        .top-media::after {
            content: '';
            position: absolute; inset: 0;
            background: rgba(11, 38, 26, .66);
        }
        .top-inner {
            position: relative; max-width: 580px; margin: 0 auto;
            padding: 14px 20px 48px;
        }

        .masthead { display: flex; align-items: center; gap: 10px; min-height: 40px; padding-right: 150px; }
        .masthead img { width: 34px; height: 34px; padding: 3px; border-radius: 9px; object-fit: contain; background: #fff; }
        .masthead .name { font-size: 19px; font-weight: 700; letter-spacing: .2px; }

        .hero { padding-top: 20px; }
        .top--media .hero { padding-top: 96px; }
        .hero .eyebrow {
            font-size: 14.5px; font-weight: 700; color: #A7E8CB;
            display: flex; align-items: center; gap: 6px;
        }
        .hero .eyebrow .ic { width: 15px; height: 15px; }
        .hero h1 { font-size: 29px; font-weight: 700; line-height: 1.2; margin-top: 6px; text-wrap: balance; }
        .hero .sub { margin-top: 6px; font-size: 16px; color: rgba(255,255,255,.8); line-height: 1.5; text-wrap: pretty; max-width: 34em; }
        .chips { display: flex; flex-wrap: wrap; gap: 4px 16px; margin-top: 12px; }
        .chip {
            display: inline-flex; align-items: center; gap: 6px;
            font-size: 15px; color: #fff;
        }
        .chip .ic { opacity: .9; width: 16px; height: 16px; }

        /* ── แผ่นฟอร์มสีขาว — มือถือกว้างเต็มจอ เดสก์ท็อปเป็นการ์ดลอย ───── */
        .shell {
            position: relative; max-width: 580px; margin: -28px auto 0;
            padding: 0 0 calc(32px + env(safe-area-inset-bottom));
        }
        .card {
            background: #fff; border-radius: 18px 18px 0 0; overflow: hidden;
        }

        /* แถบความมั่นใจใต้หัว — ตอบสามคำถามแรกก่อนลูกค้าจะลังเล */
        .trust {
            display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px 14px;
            padding: 16px 20px 0;
        }
        .trust span {
            display: inline-flex; align-items: center; gap: 5px; white-space: nowrap;
            font-size: 13.5px; color: var(--muted); line-height: 1.2;
        }
        .trust .ic { width: 16px; height: 16px; color: var(--canopy); }

        .card-body { padding: 20px 20px 26px; counter-reset: step; }

        /* ── พื้นฐานตัวอักษร ────────────────────────────────────────── */
        .lead { font-size: 16.5px; color: var(--body); line-height: 1.65; margin-bottom: 18px; }
        .lead strong { color: var(--ink); font-weight: 700; }
        .ic { width: 18px; height: 18px; flex: 0 0 auto; display: block; }

        /* ── กล่องข้อความ ──────────────────────────────────────────── */
        .callout {
            display: flex; gap: 11px; align-items: flex-start;
            border: 1px solid; border-radius: var(--radius); padding: 13px 14px;
            font-size: 15.5px; line-height: 1.55; margin-bottom: 16px;
        }
        .callout strong { display: block; font-weight: 700; margin-bottom: 1px; }
        .callout .ic { width: 20px; height: 20px; margin-top: 1px; }
        .callout ul { margin: 5px 0 0 18px; }
        .callout--warn { background: var(--amber-bg); border-color: var(--amber-line); color: var(--amber); }
        .callout--ok { background: var(--tint); border-color: var(--tint-line); color: var(--canopy-dark); }
        .callout--error { background: var(--danger-bg); border-color: var(--danger-line); color: var(--danger); }

        /* ── หัวข้อแต่ละส่วน (มีเลขลำดับอัตโนมัติ) ───────────────────── */
        /* แต่ละส่วนคั่นด้วยเส้นบาง ๆ เต็มแผ่น — อ่านเป็นตอน ๆ ไม่เป็นก้อนเดียว */
        .step {
            display: flex; align-items: center; gap: 12px; counter-increment: step;
            margin: 30px -20px 14px; padding: 24px 20px 0; border-top: 8px solid var(--band);
        }
        .card-body > .step:first-child,
        .card-body > :first-child > .step:first-child { margin-top: 0; padding-top: 0; border-top: none; }
        .step .n {
            flex: 0 0 30px; height: 30px; border-radius: 9px;
            background: var(--canopy); color: #fff;
            font-size: 15px; font-weight: 700; line-height: 1; display: grid; place-items: center;
        }
        .step .n::before { content: counter(step); }
        .step h2 { font-size: 19px; font-weight: 700; color: var(--ink); line-height: 1.2; }
        .step .step-state {
            flex: 0 0 auto; margin-left: auto; font-size: 12.5px; font-weight: 700; color: var(--muted);
        }
        .step .step-state--done { color: var(--canopy-dark); }
        .step-note { font-size: 14.5px; color: var(--muted); line-height: 1.55; margin: -4px 0 14px; }
        .step-note strong { color: var(--ink); font-weight: 700; }

        /* ── รอบเดินทางที่กำลังกรอกอยู่ ─────────────────────────────── */
        .round {
            display: flex; gap: 12px; align-items: flex-start;
            border: 1px solid var(--tint-line); background: var(--tint);
            border-radius: 14px; padding: 14px; margin-bottom: 16px;
        }
        .round-ic {
            flex: 0 0 40px; height: 40px; border-radius: 12px;
            background: var(--canopy); color: #fff;
            display: grid; place-items: center;
        }
        .round-text { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
        .round-label { font-size: 13px; color: var(--canopy-dark); font-weight: 700; letter-spacing: .2px; }
        .round-text strong { font-size: 18.5px; font-weight: 700; color: var(--ink); line-height: 1.3; }
        .round-meta { font-size: 14.5px; color: var(--body); line-height: 1.5; }
        /* วัน-เวลาที่รถออกจริงเมื่อไม่ตรงกับวันแรกของทริป — ต้องอ่านสะดุดตา
           กว่าบรรทัดรายละเอียดอื่น เพราะเป็นวันที่ลูกค้าต้องมาถึงจุดนัดหมายจริง */
        .round-early {
            display: flex; gap: 7px; align-items: flex-start; margin-top: 7px;
            border-radius: 11px; padding: 8px 10px;
            background: var(--amber-bg); border: 1px solid var(--amber-line);
            color: var(--amber); font-size: 14.5px; line-height: 1.5;
        }
        .round-early strong { font-size: 15px; font-weight: 700; color: var(--amber); }
        .round-early .ic { width: 16px; height: 16px; margin-top: 3px; flex: 0 0 16px; }

        .round--closed { border-color: var(--amber-line); background: var(--amber-bg); }
        .round--closed .round-ic { background: var(--amber); }
        .round--closed .round-label { color: var(--amber); }
        .round-flag {
            align-self: flex-start; margin-top: 5px;
            border-radius: 7px; padding: 3px 10px;
            background: var(--amber); color: #fff; font-size: 13.5px; font-weight: 700;
        }

        /* ── จุดขึ้นรถ ─────────────────────────────────────────────── */
        .pickups { display: grid; gap: 10px; margin-bottom: 15px; }
        .pickup { position: relative; display: block; }
        .pickup input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
        .pickup-card {
            display: flex; align-items: center; gap: 12px;
            border: 1.5px solid var(--line-mid); border-radius: 16px; background: #fff;
            padding: 10px; transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease;
        }
        .pickup-photo {
            width: 76px; height: 76px; flex: 0 0 76px; border-radius: 12px;
            object-fit: cover; background: var(--tint);
        }
        .pickup-photo--blank {
            display: grid; place-items: center; color: var(--muted);
            border: 1px dashed var(--line-mid);
        }
        .pickup-photo--blank .ic { width: 22px; height: 22px; }
        .pickup-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
        .pickup-body strong { font-size: 16.5px; color: var(--ink); line-height: 1.35; }
        .pickup-meta { font-size: 14px; color: var(--muted); }
        .pickup-note { font-size: 13.5px; color: var(--muted); line-height: 1.45; }
        .pickup-price { font-size: 14.5px; font-weight: 700; color: var(--canopy-dark); margin-top: 2px; }
        .pickup-tick {
            flex: 0 0 24px; width: 24px; height: 24px; border-radius: 50%;
            border: 1.5px solid var(--line-mid); color: transparent;
            display: grid; place-items: center;
        }
        .pickup-tick .ic { width: 14px; height: 14px; }
        .pickup input:checked + .pickup-card { border-color: var(--canopy); background: var(--tint); }
        .pickup input:checked + .pickup-card .pickup-tick {
            background: var(--canopy); border-color: var(--canopy); color: #fff;
        }
        .pickup input:focus-visible + .pickup-card { outline: 2px solid rgba(4,120,87,.45); outline-offset: 2px; }

        /* ── ฟิลด์ ─────────────────────────────────────────────────── */
        .f { margin-bottom: 20px; position: relative; }
        label.field, span.field { display: block; font-size: 15.5px; font-weight: 700; color: var(--ink); margin-bottom: 7px; }
        .req { color: #C0392B; font-weight: 700; }
        .opt { color: var(--muted); font-weight: 400; font-size: 14px; }

        input[type=text], input[type=tel], input[type=email], input[type=date],
        input[type=number], select, textarea {
            width: 100%; border: 1.5px solid var(--line-mid); border-radius: var(--radius);
            padding: 12px 14px; font-family: inherit; font-size: 17px; font-weight: 400;
            background: var(--field); color: var(--ink); line-height: 1.4; min-height: 52px;
            -webkit-appearance: none; appearance: none;
            transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease;
        }
        input::placeholder, textarea::placeholder { color: #9DB3A6; }
        input:hover, select:hover, textarea:hover { border-color: #BCCFC3; }
        input:focus, select:focus, textarea:focus {
            border-color: var(--canopy); background: #fff; outline: none; box-shadow: 0 0 0 4px var(--ring);
        }
        input:disabled, select:disabled, textarea:disabled { opacity: .55; }
        textarea { min-height: 88px; resize: vertical; line-height: 1.55; }
        select {
            padding-right: 42px; cursor: pointer;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%232C4A3A' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 14px center; background-size: 17px;
        }
        /* ช่องที่กรอกถูกแล้ว — ติ๊กเขียวเล็ก ๆ ท้ายช่อง ให้รู้ว่าไม่ต้องกลับมาดูอีก */
        .f.is-ok > input[type=text], .f.is-ok > input[type=tel], .f.is-ok > input[type=email] {
            padding-right: 42px;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23047857' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m5 12.5 4.5 4.5L19 7.5'/%3E%3C/svg%3E");
            background-repeat: no-repeat; background-position: right 14px center; background-size: 18px;
        }
        .f.has-error input, .f.has-error select, .f.has-error textarea { border-color: #E5867C; background-color: #FFFBFA; }
        .f.has-error input:focus, .f.has-error select:focus, .f.has-error textarea:focus { box-shadow: 0 0 0 4px rgba(180,35,24,.12); }
        .f.has-error .pill input + span, .f.has-error .seat-vehicle, .f.has-error .pickup-card { border-color: #E5867C; }
        /* ช่องแนบรูปบัตร (partial ที่ใช้ร่วมกับหน้าอื่น จึงแต่งจากตรงนี้) */
        input[type=file][data-shrink-doc] {
            border: 1.5px dashed var(--line-mid); border-radius: 12px; padding: 9px 10px;
            background: var(--field); color: var(--body); font-family: inherit;
        }
        input[type=file][data-shrink-doc]::file-selector-button {
            font-family: inherit; font-size: 14px; font-weight: 700; color: var(--canopy-dark);
            background: #fff; border: 1px solid var(--line-mid); border-radius: 9px; padding: 7px 12px; margin-right: 10px;
        }
        .field-msg {
            display: flex; gap: 6px; align-items: flex-start;
            font-size: 14px; line-height: 1.45; margin-top: 7px; font-weight: 500;
        }
        .field-msg::before {
            content: ''; flex: 0 0 15px; height: 15px; margin-top: 2px; border-radius: 50%;
            background: currentColor;
            -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2v2Zm0-4h-2V7h2v6Z'/%3E%3C/svg%3E") center / contain no-repeat;
                    mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20Zm1 15h-2v-2h2v2Zm0-4h-2V7h2v6Z'/%3E%3C/svg%3E") center / contain no-repeat;
        }
        .field-msg--error { color: var(--danger); }
        .field-msg--warn { color: var(--amber); }
        .field-msg--info { color: var(--canopy-dark); font-weight: 400; }
        .field-msg--info::before { display: none; }
        .field-msg button {
            border: none; background: none; font: inherit; color: var(--canopy-dark);
            font-weight: 700; text-decoration: underline; cursor: pointer; padding: 0;
        }
        .f.flash { animation: flash 1.4s ease; border-radius: var(--radius); }
        @keyframes flash { 0%, 60% { box-shadow: 0 0 0 6px rgba(245, 158, 11, .28); } 100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); } }

        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .grid2 > .f { margin-bottom: 20px; }
        /* ชื่อเล่นสั้นกว่าเบอร์โทร แบ่งที่ให้ช่องเบอร์มากกว่า ตัวเลขจะได้ไม่โดนตัด */
        .grid2--phone { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); }
        .grid2--phone-first { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); }
        .grid2 > .f { min-width: 0; }
        @media (max-width: 359px) { .grid2, .grid2--phone, .grid2--phone-first { grid-template-columns: 1fr; gap: 0; } }
        .hint { font-size: 14px; color: var(--muted); margin-top: 6px; line-height: 1.5; }

        /* ── ตัวเลือกแบบปุ่ม — แตะง่ายกว่า dropdown บนมือถือ ─────────── */
        .pills { display: flex; flex-wrap: wrap; gap: 8px; }
        .pill { position: relative; display: block; }
        .pill input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
        /* `input + span` เท่านั้น — ป้ายค่า Border Pass เป็น span ซ้อนอยู่ข้างใน ต้องไม่โดนกรอบปุ่ม */
        .pill input + span {
            display: flex; align-items: center; gap: 7px; min-height: 46px;
            padding: 10px 14px; border-radius: 12px;
            border: 1.5px solid var(--line-mid); background: #fff;
            font-size: 16px; color: var(--body); user-select: none;
            transition: border-color .15s ease, background-color .15s ease, color .15s ease, box-shadow .15s ease;
        }
        .pill input + span::before {
            content: ''; flex: 0 0 16px; height: 16px; border-radius: 50%;
            border: 1.5px solid #B9CCC1; background: #fff;
            transition: border-color .15s ease, background-color .15s ease;
        }
        .pill input:checked + span {
            border-color: var(--canopy); background: var(--tint);
            color: var(--canopy-dark); font-weight: 700;
        }
        .pill input:checked + span::before {
            border-color: var(--canopy); background: var(--canopy);
            box-shadow: inset 0 0 0 3px #fff;
        }
        .pill input:focus-visible + span { outline: 2px solid rgba(4,120,87,.45); outline-offset: 2px; }
        /* สองตัวเลือกที่สำคัญเท่ากัน (สัญชาติ) — แบ่งครึ่งเต็มแถว */
        .pills--split { display: grid; grid-template-columns: 1fr 1fr; }
        .pills--split .pill input + span { height: 100%; line-height: 1.2; }
        .pills--three { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .pills--stack { display: grid; }
        /* กรุ๊ปเลือด: ห้าคำตอบแถวเดียว ไม่มีวงกลมหน้าตัวอักษร */
        .pills--blood { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)) minmax(0, 1.5fr); }
        .pills--blood .pill input + span { justify-content: center; text-align: center; padding: 8px 4px; line-height: 1.15; height: 100%; }
        .pills--blood .pill input + span::before { display: none; }
        .pill b { font-weight: inherit; display: flex; flex-direction: column; align-items: flex-start; gap: 1px; }
        .pill .border-pass-fee-badge { margin: 3px 0 0 !important; border-radius: 6px !important; }
        .pill small { font-size: 13.5px; font-weight: 400; color: var(--muted); }
        .pill input:checked + span small { color: var(--canopy); }

        /* ── ตัวเลือกใหญ่แบบการ์ด — ใช้กับคำถามที่คำตอบเปลี่ยนราคา ──── */
        .choices { display: grid; gap: 10px; }
        .choice { position: relative; display: block; }
        .choice input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
        .choice-card {
            display: flex; flex-direction: column; gap: 3px;
            padding: 14px 16px; border-radius: 15px;
            border: 1.5px solid var(--line-mid); background: #fff;
            transition: border-color .15s ease, background-color .15s ease, box-shadow .15s ease;
        }
        .choice-card strong { font-size: 16.5px; color: var(--ink); font-weight: 700; }
        .choice-note { font-size: 14px; color: var(--muted); line-height: 1.5; }
        .choice input:checked + .choice-card {
            border-color: var(--canopy); background: var(--tint);
        }
        .choice input:checked + .choice-card strong { color: var(--canopy-dark); }
        .choice input:focus-visible + .choice-card { outline: 2px solid rgba(4,120,87,.45); outline-offset: 2px; }

        /* ── ปุ่ม "ไม่มี" ข้างช่องที่บังคับกรอกแต่มักไม่มีจริง ────────── */
        .field-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 7px; }
        .field-row label.field { margin-bottom: 0; }
        .none-btn {
            flex: 0 0 auto; border: 1.5px solid var(--line-mid); background: #fff;
            border-radius: 9px; padding: 5px 14px; font-family: inherit;
            font-size: 14.5px; font-weight: 700; color: var(--body); cursor: pointer;
            transition: border-color .15s ease, background-color .15s ease, color .15s ease;
        }
        .none-btn:hover { border-color: var(--canopy); color: var(--canopy-dark); }
        .none-btn[aria-pressed="true"] { border-color: var(--canopy); background: var(--canopy); color: #fff; }

        /* ── หลายคนในฟอร์มเดียว ─────────────────────────────────────── */
        fieldset.bare { border: 0; margin: 0; padding: 0; min-width: 0; }
        /* ช่องที่สคริปต์กรอกให้ — มองไม่เห็นแต่เบราว์เซอร์ยังเตือนได้ว่ายังไม่เลือก */
        input[type=text].vh {
            position: absolute; left: 50%; bottom: 0; width: 1px; height: 1px; min-height: 0;
            padding: 0; border: 0; opacity: 0; pointer-events: none;
        }
        .sub-step { font-size: 16.5px; font-weight: 700; color: var(--ink); line-height: 1.3; margin: 26px 0 10px; }
        .sub-step + .step-note { margin-top: -6px; }
        .check--same { margin-bottom: 14px; }
        .add-person { margin: 26px 0 0; }
        .add-person .hint { text-align: center; }
        .link-btn {
            display: inline-flex; align-items: center; gap: 6px; border: none; background: none; padding: 10px 0;
            font-family: inherit; font-size: 15px; font-weight: 700; color: var(--canopy-dark); cursor: pointer;
        }
        .link-btn[hidden] { display: none; }
        .link-btn .ic { width: 17px; height: 17px; }
        .link-btn--danger { color: var(--danger); }
        .link-btn:focus-visible, .pin-open:focus-visible, .seat-person button:focus-visible {
            outline: 2px solid rgba(4,120,87,.45); outline-offset: 2px;
        }

        .seat-people { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
        .seat-people[hidden] { display: none; }
        .seat-person { position: relative; max-width: 100%; }
        .seat-person button {
            display: inline-flex; align-items: center; gap: 8px; max-width: 100%;
            border: 1.5px solid var(--line-mid); border-radius: 10px; background: #fff; padding: 8px 12px;
            font-family: inherit; font-size: 15px; color: var(--body); cursor: pointer;
        }
        .seat-person button span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .seat-person button b { color: var(--muted); font-weight: 400; white-space: nowrap; }
        .seat-person.is-picked button b { color: var(--canopy-dark); font-weight: 700; }
        .seat-person.is-turn button { border-color: var(--canopy); background: var(--canopy); color: #fff; }
        .seat-person.is-turn button b { color: #fff; }
        .seat-person + .field-msg { flex-basis: 100%; }

        .pin-open {
            display: flex; align-items: center; gap: 10px; width: 100%; min-height: 52px; text-align: left;
            border: 1.5px dashed var(--line-mid); border-radius: var(--radius); background: var(--field); padding: 11px 14px;
            font-family: inherit; font-size: 16px; color: var(--canopy-dark); font-weight: 700; cursor: pointer;
        }
        .pin-open .ic { width: 20px; height: 20px; flex: none; }
        .pin-open span { flex: 1; min-width: 0; }
        .pin-open b { font-size: 14px; flex: none; }
        .pin-open--set { border-style: solid; border-color: var(--canopy); background: var(--tint); }
        .f.has-error .pin-open { border-color: #E5867C; }

        /* ── ผังที่นั่ง ─────────────────────────────────────────────── */
        .seat-legend {
            display: flex; flex-wrap: wrap; align-items: center; gap: 6px 14px;
            font-size: 13.5px; color: var(--muted); margin-bottom: 10px;
        }
        .seat-legend span { display: inline-flex; align-items: center; gap: 6px; }
        .seat-dot { width: 12px; height: 12px; border-radius: 4px; border: 1px solid var(--line-mid); background: #fff; }
        .seat-dot--mine { background: var(--canopy); border-color: var(--canopy); }
        .seat-dot--friend { background: var(--tint); border-color: var(--canopy); }
        .seat-legend span[hidden] { display: none; }
        .seat-dot--taken { background: #E7ECE9; border-color: var(--line-mid); }
        .seat-legend .seat-left { margin-left: auto; color: var(--canopy-dark); font-weight: 700; }

        .seat-vehicle {
            border: 1.5px solid var(--line-mid); border-radius: 22px 22px 14px 14px; background: #FBFDFC; padding: 12px;
        }
        .seat-front {
            display: flex; align-items: center; justify-content: space-between;
            font-size: 13.5px; color: var(--muted); padding: 2px 4px 10px;
            border-bottom: 1px dashed var(--line-mid); margin-bottom: 10px;
        }
        .seat-driver { display: inline-flex; align-items: center; gap: 5px; color: var(--body); }
        .seat-driver .ic { width: 17px; height: 17px; }
        .seat-rear {
            font-size: 13.5px; color: var(--muted); text-align: center;
            padding-top: 10px; margin-top: 10px; border-top: 1px dashed var(--line-mid);
        }
        .seat-grid { display: grid; gap: 7px; }
        .seat-aisle, .seat-gap { min-height: 10px; }
        .seat { position: relative; display: block; }
        .seat input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; opacity: 0; cursor: pointer; }
        .seat-card {
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 1px;
            min-height: 54px; padding: 6px 3px; border-radius: 12px 12px 9px 9px;
            border: 1.5px solid var(--line-mid); background: #fff;
            transition: border-color .15s ease, background-color .15s ease, color .15s ease, transform .1s ease;
        }
        .seat input:active + .seat-card { transform: scale(.96); }
        .seat-card strong { font-size: 15px; font-weight: 700; color: var(--body); }
        .seat-card small {
            font-size: 10.5px; line-height: 1.25; color: var(--muted); text-align: center;
            max-width: 100%; overflow: hidden; overflow-wrap: anywhere;
            display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2;
        }
        .seat input:checked + .seat-card { border-color: var(--canopy); background: var(--canopy); }
        .seat input:checked + .seat-card strong,
        .seat input:checked + .seat-card small { color: #fff; }
        .seat input:focus-visible + .seat-card { outline: 2px solid rgba(4,120,87,.45); outline-offset: 2px; }
        .seat--friend .seat-card { border-color: var(--canopy); background: var(--tint); }
        .seat--friend .seat-card strong, .seat--friend .seat-card small { color: var(--canopy-dark); }
        .seat--taken .seat-card { background: #EEF2EF; border-color: var(--line); }
        .seat--taken .seat-card strong { color: #7E9287; text-decoration: line-through; }
        .seat--taken input { cursor: not-allowed; }

        /* ── อุปกรณ์ให้เช่า ────────────────────────────────────────── */
        .rentals { display: grid; gap: 10px; margin-bottom: 12px; }
        .rental {
            display: flex; align-items: center; gap: 12px;
            border: 1.5px solid var(--line-mid); border-radius: 16px; background: #fff; padding: 10px;
            transition: border-color .15s ease, background-color .15s ease;
        }
        .rental--on { border-color: var(--canopy); background: var(--tint); }
        .rental-photo {
            flex: 0 0 58px; width: 58px; height: 58px; border-radius: 12px;
            object-fit: cover; background: var(--tint);
        }
        .rental-photo--blank { display: grid; place-items: center; color: var(--muted); border: 1px solid var(--line); }
        .rental-photo--blank .ic { width: 22px; height: 22px; }
        .rental-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; }
        .rental-body strong { font-size: 16.5px; font-weight: 700; color: var(--ink); line-height: 1.35; }
        .rental-note, .rental-parts { font-size: 14px; color: var(--muted); line-height: 1.45; }
        .rental-parts { color: var(--canopy-dark); }
        .rental-price { font-size: 14.5px; font-weight: 700; color: var(--canopy-dark); margin-top: 2px; }
        .rental-sum {
            display: flex; align-items: baseline; justify-content: space-between;
            border: 1px solid var(--tint-line); background: var(--tint); border-radius: 13px;
            padding: 11px 14px; margin-bottom: 12px; font-size: 15.5px; color: var(--canopy-dark);
        }
        .rental-sum strong { font-size: 18px; font-weight: 700; color: var(--ink); }

        /* ── ตัวนับจำนวนคน ─────────────────────────────────────────── */
        .stepper { display: flex; align-items: center; gap: 12px; }
        .stepper-box {
            display: inline-flex; align-items: center;
            border: 1.5px solid var(--line-mid); border-radius: 14px; background: #fff; overflow: hidden;
        }
        .stepper-box button {
            width: 50px; height: 50px; border: none; background: #fff; color: var(--canopy-dark);
            display: grid; place-items: center; cursor: pointer; font-family: inherit;
            transition: background-color .15s ease;
        }
        .stepper-box button:hover { background: var(--tint); }
        .stepper-box button:disabled { color: #C3D3CA; cursor: default; background: #fff; }
        .stepper-box button .ic { width: 20px; height: 20px; }
        .stepper-box input {
            width: 64px; min-height: 0; text-align: center; border: none; background: #fff;
            border-left: 1px solid var(--line); border-right: 1px solid var(--line);
            border-radius: 0; font-size: 19px; font-weight: 700; padding: 12px 0;
            -moz-appearance: textfield;
        }
        .stepper-box input:focus { box-shadow: none; }
        .stepper-box input::-webkit-outer-spin-button,
        .stepper-box input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        .stepper .unit { font-size: 16px; color: var(--muted); }
        /* แถวอุปกรณ์เช่ามีรูป+ชื่อ+ราคาอยู่แล้ว ตัวนับจึงต้องเล็กลงให้พอในจอมือถือ */
        .stepper-box--sm { flex: 0 0 auto; }
        .stepper-box--sm button { width: 38px; height: 40px; }
        .stepper-box--sm button .ic { width: 17px; height: 17px; }
        .stepper-box--sm input { width: 42px; font-size: 16px; padding: 9px 0; }

        /* ── ช่องติ๊ก ───────────────────────────────────────────────── */
        .check {
            display: flex; gap: 11px; align-items: flex-start;
            border: 1.5px solid var(--line-mid); border-radius: var(--radius); padding: 13px 14px;
            font-size: 15.5px; color: var(--body); line-height: 1.5; cursor: pointer;
            transition: border-color .15s ease, background-color .15s ease;
        }
        .check input {
            width: 21px; height: 21px; flex: 0 0 21px; margin: 1px 0 0;
            accent-color: var(--canopy); cursor: pointer;
        }
        .check:has(input:checked) { border-color: var(--canopy); background: var(--tint); }
        .check--consent { background: #FBFDFC; border-color: var(--line-mid); }

        /* ── ปุ่ม ───────────────────────────────────────────────────── */
        .btn {
            display: flex; align-items: center; justify-content: center; gap: 8px;
            width: 100%; border: none; border-radius: 12px; padding: 14px 16px;
            background: var(--canopy); color: #fff; font-family: inherit;
            font-size: 18px; font-weight: 700; cursor: pointer; text-decoration: none;
            transition: background-color .15s ease;
        }
        .btn:hover { background: var(--canopy-dark); }
        .btn[disabled] { background: #A2C4B0; cursor: default; }
        .btn .ic { width: 20px; height: 20px; }
        .btn--ghost { background: #fff; color: var(--canopy-dark); border: 1.5px solid var(--canopy); }
        .btn--ghost:hover { background: var(--tint); }
        .btn--line { background: #06C755; }
        .btn--line:hover { background: #05B04B; }
        .form-actions { margin-top: 24px; }

        /* ── ความคืบหน้าของฟอร์ม (สร้างโดยสคริปต์) ───────────────────── */
        .meter { position: fixed; top: 0; left: 0; right: 0; height: 3px; z-index: 30; background: transparent; }
        .meter i { display: block; height: 100%; width: 0; background: var(--canopy); transition: width .35s ease; }
        .meter.is-away { visibility: hidden; }
        .dock {
            position: fixed; left: 0; right: 0; bottom: 0; z-index: 25;
            padding: 10px 14px calc(10px + env(safe-area-inset-bottom));
            background: #fff; border-top: 1px solid var(--line);
            transform: translateY(0); transition: transform .25s ease, opacity .25s ease;
        }
        .dock.is-away { transform: translateY(110%); opacity: 0; pointer-events: none; }
        .dock-inner { max-width: 552px; margin: 0 auto; display: flex; align-items: center; gap: 12px; }
        .dock-ring { flex: 0 0 44px; width: 44px; height: 44px; position: relative; }
        .dock-ring svg { width: 44px; height: 44px; transform: rotate(-90deg); }
        .dock-ring circle { fill: none; stroke-width: 4; }
        .dock-ring .track { stroke: #E3ECE6; }
        .dock-ring .bar { stroke: var(--canopy); stroke-linecap: round; transition: stroke-dashoffset .35s ease; }
        .dock-ring b { position: absolute; inset: 0; display: grid; place-items: center; font-size: 12.5px; color: var(--ink); }
        .dock-text { flex: 1; min-width: 0; line-height: 1.3; }
        .dock-text strong { display: block; font-size: 15.5px; color: var(--ink); }
        .dock-text span { display: block; font-size: 13.5px; color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .dock .btn { width: auto; flex: 0 0 auto; padding: 11px 18px; font-size: 16px; }

        .toast {
            position: fixed; left: 50%; top: 14px; z-index: 40; transform: translate(-50%, -140%);
            display: flex; align-items: center; gap: 10px; max-width: calc(100% - 28px);
            background: var(--forest); color: #fff; border-radius: 12px; padding: 9px 9px 9px 16px;
            font-size: 14.5px; transition: transform .3s ease;
        }
        .toast.is-on { transform: translate(-50%, 0); }
        .toast button {
            border: none; border-radius: 8px; padding: 5px 12px; font: inherit; font-weight: 700;
            background: rgba(255,255,255,.14); color: #fff; cursor: pointer;
        }

        /* ── ท้ายหน้า ───────────────────────────────────────────────── */
        .privacy {
            display: flex; gap: 10px; align-items: flex-start;
            margin-top: 20px;
            font-size: 14px; color: var(--muted); line-height: 1.6;
        }
        .privacy .ic { width: 18px; height: 18px; margin-top: 2px; color: var(--canopy); }
        .site-foot {
            text-align: center; margin-top: 18px;
            font-size: 14px; color: var(--muted); line-height: 1.6;
        }
        .site-foot a { color: var(--canopy-dark); text-decoration: none; font-weight: 500; }

        h2, .callout strong { text-wrap: balance; }
        .callout, .hint, .step-note, .lead { text-wrap: pretty; }

        /* มือถือ: ย่อลงหนึ่งขั้นทั้งหน้า — ฟอนต์ DB Heavent ตัวใหญ่กว่าปกติบนจอเล็กอยู่แล้ว
           (size-adjust) ช่องกรอกต้องไม่ต่ำกว่า 16px ไม่งั้น iPhone ซูมหน้าเองตอนแตะ */
        @media (max-width: 639px) {
            .top-inner { padding: 12px 16px 36px; }
            .masthead { gap: 8px; min-height: 34px; }
            .masthead img { width: 28px; height: 28px; padding: 2px; border-radius: 7px; }
            .masthead .name { font-size: 16px; }
            .hero { padding-top: 14px; }
            .top--media .hero { padding-top: 34px; }
            .hero .eyebrow { font-size: 12.5px; }
            .hero .eyebrow .ic { width: 14px; height: 14px; }
            .hero h1 { font-size: 21px; margin-top: 3px; }
            .hero .sub { font-size: 13.5px; margin-top: 4px; }
            .chips { margin-top: 8px; gap: 2px 14px; }
            .chip { font-size: 13px; gap: 5px; }
            .chip .ic { width: 14px; height: 14px; }

            .shell { margin-top: -20px; }
            .trust { padding: 12px 16px 0; gap: 4px 12px; }
            .trust span { font-size: 12.5px; gap: 4px; }
            .trust .ic { width: 14px; height: 14px; }
            .card-body { padding: 14px 16px 18px; }

            .lead { font-size: 14px; line-height: 1.55; margin-bottom: 12px; }
            .callout { gap: 9px; padding: 10px 12px; font-size: 13.5px; line-height: 1.5; margin-bottom: 12px; }
            .callout .ic { width: 17px; height: 17px; }

            .step { gap: 9px; margin: 22px -16px 10px; padding: 16px 16px 0; }
            .step .n { flex-basis: 24px; height: 24px; border-radius: 7px; font-size: 13px; }
            .step h2 { font-size: 16.5px; }
            .step .step-state { font-size: 12px; }
            .step-note { font-size: 13px; line-height: 1.5; margin: -2px 0 12px; }

            .round { gap: 10px; padding: 11px 12px; margin-bottom: 14px; }
            .round-ic { flex-basis: 32px; height: 32px; border-radius: 9px; }
            .round-ic .ic { width: 16px; height: 16px; }
            .round-text { gap: 0; }
            .round-label { font-size: 12.5px; }
            .round-text strong { font-size: 16px; }
            .round-meta { font-size: 13px; }
            .round-early { font-size: 13px; padding: 7px 9px; margin-top: 6px; border-radius: 9px; }
            .round-early strong { font-size: 13.5px; }
            .round-early .ic { width: 14px; height: 14px; flex-basis: 14px; }
            .round-flag { font-size: 12.5px; }

            .f, .grid2 > .f { margin-bottom: 15px; }
            .grid2 { gap: 10px; }
            label.field, span.field { font-size: 14px; margin-bottom: 5px; }
            .opt { font-size: 12.5px; }
            .hint { font-size: 12.5px; margin-top: 5px; line-height: 1.45; }
            .field-msg { font-size: 12.5px; margin-top: 5px; gap: 5px; }
            .field-msg::before { flex-basis: 13px; height: 13px; }
            input[type=text], input[type=tel], input[type=email], input[type=date],
            input[type=number], select, textarea { font-size: 16px; padding: 9px 12px; min-height: 46px; }
            input::placeholder, textarea::placeholder { font-size: 14px; }
            textarea { min-height: 66px; }

            .pills { gap: 7px; }
            .pill input + span { min-height: 42px; padding: 8px 11px; font-size: 14.5px; gap: 6px; border-radius: 11px; }
            .pill input + span::before { flex-basis: 14px; height: 14px; }
            .pill small { font-size: 12px; }
            .choices { gap: 8px; }
            .choice-card { padding: 11px 13px; gap: 1px; border-radius: 12px; }
            .choice-card strong { font-size: 15px; }
            .choice-note { font-size: 13px; line-height: 1.45; }
            .field-row { margin-bottom: 5px; }
            .none-btn { font-size: 13.5px; padding: 5px 13px; }

            .pickups, .rentals { gap: 8px; }
            .pickup-card { gap: 10px; padding: 8px; border-radius: 12px; }
            .pickup-photo { width: 56px; height: 56px; flex-basis: 56px; border-radius: 9px; }
            .pickup-body { gap: 0; }
            .pickup-body strong { font-size: 14.5px; }
            .pickup-meta { font-size: 12.5px; }
            .pickup-note { font-size: 12.5px; }
            .pickup-price { font-size: 13.5px; margin-top: 1px; }
            .pickup-tick { flex-basis: 20px; width: 20px; height: 20px; }
            .pickup-tick .ic { width: 12px; height: 12px; }

            .sub-step { font-size: 15px; margin: 20px 0 8px; }
            .add-person { margin-top: 20px; }
            .link-btn { font-size: 14px; padding: 8px 0; }
            .seat-people { gap: 6px; margin-bottom: 10px; }
            .seat-person button { font-size: 13.5px; padding: 7px 10px; gap: 6px; }
            .pin-open { font-size: 14.5px; min-height: 46px; padding: 9px 12px; }
            .pin-open b { font-size: 13px; }

            .seat-legend { font-size: 12.5px; gap: 4px 11px; margin-bottom: 8px; }
            .seat-legend span { gap: 5px; }
            .seat-vehicle { padding: 10px; }
            .seat-front, .seat-rear { font-size: 12.5px; }
            .seat-front { padding-bottom: 8px; margin-bottom: 8px; }
            .seat-rear { padding-top: 8px; margin-top: 8px; }
            .seat-grid { gap: 6px; }
            .seat-card { min-height: 46px; padding: 4px 2px; border-radius: 10px 10px 7px 7px; }
            .seat-card strong { font-size: 14px; line-height: 1.2; }

            .rental { gap: 9px; padding: 8px; border-radius: 12px; }
            .rental-photo { flex-basis: 46px; width: 46px; height: 46px; border-radius: 9px; }
            .rental-body strong { font-size: 14.5px; }
            .rental-note, .rental-parts { font-size: 12.5px; }
            .rental-price { font-size: 13.5px; margin-top: 0; }
            .rental-sum { font-size: 14px; padding: 9px 12px; }
            .rental-sum strong { font-size: 16px; }

            .stepper { gap: 10px; }
            .stepper-box { border-radius: 11px; }
            .stepper-box button { width: 44px; height: 42px; }
            .stepper-box button .ic { width: 17px; height: 17px; }
            .stepper-box input { width: 52px; min-height: 0; font-size: 17px; padding: 8px 0; }
            .stepper .unit { font-size: 14px; }
            .stepper-box--sm button { width: 36px; height: 38px; }
            .stepper-box--sm button .ic { width: 15px; height: 15px; }
            .stepper-box--sm input { width: 34px; font-size: 16px; padding: 6px 0; }

            .check { gap: 9px; font-size: 13.5px; padding: 10px 12px; }
            .check input { width: 19px; height: 19px; flex-basis: 19px; }
            .btn { font-size: 16px; padding: 11px 14px; min-height: 46px; }
            .btn .ic { width: 17px; height: 17px; }
            .form-actions { margin-top: 18px; }

            .dock { padding: 8px 12px calc(8px + env(safe-area-inset-bottom)); }
            .dock-inner { gap: 10px; }
            .dock-ring, .dock-ring svg { width: 38px; height: 38px; }
            .dock-ring { flex-basis: 38px; }
            .dock-ring b { font-size: 11px; }
            .dock-text strong { font-size: 14px; }
            .dock-text span { font-size: 12.5px; }
            .dock .btn { font-size: 14.5px; padding: 8px 15px; min-height: 40px; border-radius: 10px; }
            .toast { font-size: 13.5px; }

            .privacy { gap: 7px; margin-top: 16px; font-size: 12.5px; line-height: 1.5; }
            .privacy .ic { width: 15px; height: 15px; }
            .site-foot { font-size: 12.5px; margin-top: 10px; }
        }

        /* เดสก์ท็อป/แท็บเล็ต: พื้นเทา การ์ดขาวขอบบาง ไม่มีเงา */
        @media (min-width: 640px) {
            body { background: var(--bg); }
            .top-inner { padding: 22px 30px 64px; }
            .top--media .hero { padding-top: 84px; }
            .hero h1 { font-size: 34px; }
            .shell { margin-top: -40px; padding-left: 16px; padding-right: 16px; }
            .card { border-radius: 18px; border: 1px solid var(--line-mid); }
            .trust { padding: 20px 30px 0; justify-content: flex-start; gap: 22px; }
            .card-body { padding: 24px 30px 30px; }
            .step { margin-left: -30px; margin-right: -30px; padding-left: 30px; padding-right: 30px; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { transition: none !important; animation: none !important; }
            html { scroll-behavior: auto; }
        }
    </style>
    @stack('styles')
</head>
<body>
<x-page-lang-switch />
    {{-- หัวหน้าสีเข้มเต็มความกว้าง (ชื่อทริป วันที่) แล้วแผ่นฟอร์มสีขาวเลื่อนขึ้นมาทับขอบล่าง —
         บนมือถือแผ่นขาวกว้างเต็มจอ ไม่ซ้อนการ์ดในการ์ด (เดิมเหลือที่ให้ช่องกรอกแค่ ~320px) --}}
    <header class="top @if (! empty($heroImage)) top--media @endif">
        @if (! empty($heroImage))
            <div class="top-media" style="background-image:url('{{ $heroImage }}')"></div>
        @endif
        <div class="top-inner">
            <div class="masthead">
                <img src="{{ asset('images/logo-96.png') }}" alt="" width="34" height="34">
                <span class="name">{{ __('ลุยเลเขา') }}</span>
                {{-- มุมขวาเว้นไว้ให้ปุ่มสลับภาษา (x-page-lang-switch) --}}
            </div>
            <div class="hero">
                @if (! empty($heroEyebrow))
                    <div class="eyebrow">@include('intake.icon', ['name' => $heroEyebrowIcon ?? 'sparkle']) {{ $heroEyebrow }}</div>
                @endif
                <h1>{{ $heroTitle ?? __('กรอกข้อมูลผู้เดินทาง') }}</h1>
                @if (! empty($heroSub))
                    <p class="sub">{{ $heroSub }}</p>
                @endif
                @if (! empty($heroChips))
                    <div class="chips">
                        @foreach ($heroChips as $chip)
                            <span class="chip">@include('intake.icon', ['name' => $chip['icon']]) {{ $chip['text'] }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </header>

    <div class="shell">
        <main class="card">
            {{-- สามคำถามแรกที่ลูกค้าใหม่สงสัยก่อนยอมพิมพ์ข้อมูลส่วนตัว — ตอบให้จบก่อนเริ่มกรอก --}}
            @if ($trustStrip ?? false)
                <div class="trust">
                    <span>@include('intake.icon', ['name' => 'user']) {{ __('ไม่ต้องสมัครสมาชิก') }}</span>
                    <span>@include('intake.icon', ['name' => 'lock']) {{ __('ข้อมูลเข้ารหัส') }}</span>
                    <span>@include('intake.icon', ['name' => 'clock']) {{ __('ประมาณ 2 นาที') }}</span>
                </div>
            @endif

            <div class="card-body">
                @yield('content')
            </div>
        </main>

        <p class="site-foot">
            {{ __('© :date ลุยเลเขา ·', ['date' => date('Y')]) }} <a href="{{ url('/') }}">luilaykhao.com</a>
        </p>
    </div>
    <script>
        // เรียกกับทั้งหน้าตอนโหลด และกับเพื่อนที่เพิ่มเข้ามาทีหลัง (intake.people-script)
        function initFields(root) {
        // ── ตัวนับจำนวนคน ──────────────────────────────────────────
        root.querySelectorAll('[data-stepper]').forEach(function (box) {
            var input = box.querySelector('input');
            var minus = box.querySelector('[data-step="-1"]');
            var plus = box.querySelector('[data-step="1"]');
            var min = parseInt(input.min || '1', 10);
            var max = parseInt(input.max || '20', 10);

            function sync() {
                var value = parseInt(input.value || min, 10);
                if (isNaN(value)) { value = min; }
                value = Math.min(max, Math.max(min, value));
                input.value = value;
                minus.disabled = value <= min;
                plus.disabled = value >= max;
            }

            box.addEventListener('click', function (event) {
                var button = event.target.closest('[data-step]');
                if (!button) { return; }
                input.value = (parseInt(input.value || min, 10) || min) + parseInt(button.dataset.step, 10);
                sync();
                // ค่าที่เปลี่ยนด้วยปุ่มไม่มี event เอง — ร่างที่เก็บไว้และยอดรวมต้องรู้ด้วย
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
            input.addEventListener('change', sync);
            sync();
        });

        // ── ใส่ขีดให้เลขบัตรประชาชนระหว่างพิมพ์ (เซิร์ฟเวอร์ตัดขีดทิ้งอยู่แล้ว) ──
        root.querySelectorAll('[data-id-card]').forEach(function (input) {
            input.addEventListener('input', function () {
                var digits = input.value.replace(/\D/g, '').slice(0, 13);
                var groups = [digits.slice(0, 1), digits.slice(1, 5), digits.slice(5, 10), digits.slice(10, 12), digits.slice(12, 13)];
                input.value = groups.filter(function (part) { return part !== ''; }).join('-');
            });
        });

        // text-transform เป็นแค่ภาพ — ค่าที่ส่งไปต้องเป็นตัวใหญ่จริงด้วย ไม่งั้นชื่อบนตั๋วไม่ตรง
        root.querySelectorAll('[data-uppercase]').forEach(function (input) {
            input.addEventListener('blur', function () { input.value = input.value.toUpperCase(); });
        });

        // ── ปุ่ม "ไม่มี" ────────────────────────────────────────────
        // ช่องแพ้อาหาร/โรคประจำตัวบังคับกรอก คนส่วนใหญ่ไม่มีอะไรจะกรอก การพิมพ์
        // คำว่า "ไม่มี" เองคือกำแพงที่ทำให้คนกดออกจากฟอร์ม — กดปุ่มเดียวจบ
        root.querySelectorAll('[data-none]').forEach(function (button) {
            var field = document.getElementById(button.dataset.none);
            if (!field) { return; }

            function sync() {
                button.setAttribute('aria-pressed', field.value.trim() === 'ไม่มี' ? 'true' : 'false');
            }

            button.addEventListener('click', function () {
                field.value = field.value.trim() === 'ไม่มี' ? '' : 'ไม่มี';
                field.dispatchEvent(new Event('input', { bubbles: true }));
                if (field.value === '') { field.focus(); }
            });
            field.addEventListener('input', sync);
            sync();
        });

        }
        initFields(document);
        (window.personInits = window.personInits || []).push(initFields);

        // ── กันกดส่งซ้ำ ────────────────────────────────────────────
        document.querySelectorAll('form[data-guard]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                // ฟอร์มจองมีสองปุ่ม (ใช้โค้ด / จอง) — เปลี่ยนเฉพาะปุ่มที่กดจริง
                var button = event.submitter || form.querySelector('button[type="submit"]:not([formaction])');
                if (!button) { return; }
                setTimeout(function () {
                    button.disabled = true;
                    button.textContent = @json(__('กำลังส่งข้อมูล...'));
                }, 0);
            });
        });
    </script>
    @include('intake.smart-form')
    @stack('scripts')
    {{-- QR ของเกตเวย์ (payment.partials.gateway-qr) ดันสคริปต์เฝ้าสถานะมาที่นี่ --}}
    @stack('beam-scripts')
</body>
</html>
