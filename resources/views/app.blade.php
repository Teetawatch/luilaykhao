<!DOCTYPE html>
<html lang="{{ \App\Support\SiteLocale::htmlLang() }}" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=5">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">

    {{-- Per-page title / description / share card. Resolved server-side because
         LINE, Facebook and Twitter never run the SPA's JavaScript — see
         App\Support\SeoMeta. --}}
    <title>{{ $seo['title'] }}</title>
    <meta name="title" content="{{ $seo['title'] }}">
    <meta name="description" content="{{ $seo['description'] }}">
    <meta name="keywords" content="ลุยเลเขา, Luilaykhao, จองทริป, จัดทริป, เที่ยวไทย, เดินป่า, ดำน้ำตื้น, เช่ารถตู้นำเที่ยว, ทริปเดินป่า, ทริปดำน้ำ, ทริปภูเขา, ทริปทะเล, เที่ยวธรรมชาติ, แพลตฟอร์มจองทริป, ทริปผจญภัย, ท่องเที่ยวทั่วไทย, จองทริปเที่ยว, รถตู้ VIP, ทริปภูกระดึง, ทริปภูสอยดาว, ทริปดำน้ำตื้น, ทริปเขาช้างเผือก, บริษัทนำเที่ยว, ทัวร์ธรรมชาติ, ทริปต่างประเทศ, เทรกกิ้งต่างประเทศ, ทัวร์ต่างประเทศ, outdoor activities thailand">
    <meta name="author" content="ลุยเลเขา Luilaykhao">
    <meta name="robots" content="{{ $seo['robots'] }}">
    <meta name="google-site-verification" content="6E_H_ur05qV8VIU5BXFa3-4sCSv-C9nQGDcMceZLVc8" />
    <meta name="language" content="{{ ['th' => 'Thai', 'en' => 'English', 'zh' => 'Chinese'][\App\Support\SiteLocale::current()] }}">
    <meta name="rating" content="general">
    <meta name="geo.region" content="TH">
    <meta name="geo.placename" content="Thailand">

    {{-- ใบอนุญาตส่งมากับ shell ไม่ใช่ยิง API แยก — แถบบนสุดของ Navbar แสดง
         เลขนี้ทุกหน้า ถ้ารอ API จะเห็นแถบว่างวาบหนึ่งก่อนทุกครั้ง --}}
    <meta name="llk:licence-no" content="{{ \App\Support\SiteSettings::licenceNo() }}">
    <meta name="llk:licence-image" content="{{ \App\Support\SiteSettings::licenceImageUrl() }}">

    {{-- ข้อมูลติดต่อมาทางเดียวกับใบอนุญาต ด้วยเหตุผลเดียวกัน — เบอร์โทรอยู่บน
         Navbar ทุกหน้า ถ้ารอ API จะเห็นช่องว่างวาบหนึ่งก่อนทุกครั้งที่เปลี่ยนหน้า --}}
    <meta name="llk:support-phone" content="{{ \App\Support\SiteSettings::supportPhone() }}">
    <meta name="llk:support-line" content="{{ \App\Support\SiteSettings::supportLine() }}">
    <meta name="llk:support-line-url" content="{{ \App\Support\SiteSettings::supportLineUrl() }}">
    <meta name="llk:support-email" content="{{ \App\Support\SiteSettings::supportEmail() }}">
    <meta name="llk:support-hours" content="{{ \App\Support\SiteSettings::supportHours() }}">

    {{-- ผู้ประกอบการตามใบอนุญาต — ว่างได้ ฝั่งเว็บซ่อนบรรทัดที่ไม่มีค่าเอง --}}
    <meta name="llk:operator-name" content="{{ \App\Support\SiteSettings::operatorName() }}">
    <meta name="llk:operator-address" content="{{ \App\Support\SiteSettings::operatorAddress() }}">

    {{-- เวอร์ชันเอกสารเงื่อนไข — หน้า /terms แสดงเลขนี้ และใบจองบันทึกไว้ว่า
         ลูกค้ากดยอมรับฉบับไหน (ดู config/legal.php) --}}
    <meta name="llk:terms-version" content="{{ config('legal.terms_version') }}">
    <meta name="llk:privacy-version" content="{{ config('legal.privacy_version') }}">

    {{-- แถบแนะนำแอปของ Safari บน iPhone — Apple วาดให้เอง ไม่กินพื้นที่หน้าเว็บ
         และผู้ใช้ปิดได้ถาวรด้วยตัวเอง จึงเป็นการชวนโหลดที่รบกวนน้อยที่สุดที่มี
         ไม่พิมพ์แท็กเลยเมื่อแกะเลขแอปไม่ได้ ดีกว่าชี้ไปแอปผิดตัว --}}
    @if ($appStoreId = \App\Support\AppLinks::appleAppStoreId())
        <meta name="apple-itunes-app" content="app-id={{ $appStoreId }}">
    @endif

    {{-- รูปสไลด์หน้าแรกมากับ shell ด้วยเหตุผลเดียวกับเบอร์โทร — ถ้ารอ API
         ทุกครั้งที่รีเฟรชจะเห็นรูปสำรองชุดเก่าวาบหนึ่งก่อนแล้วค่อยเป็นรูปจริง --}}
    @php($heroImageUrls = \App\Models\HeroSlide::publicImageUrls())
    <meta name="llk:hero-images" content="{{ json_encode($heroImageUrls, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}">
    @if ((request()->is('/') || request()->is('en') || request()->is('zh')) && ($heroImageUrls[0] ?? null))
        <link rel="preload" as="image" href="{{ $heroImageUrls[0] }}" fetchpriority="high">
    @endif

    {{-- ทริปแนะนำบนสไลด์หน้าแรก (เฉพาะ / และ /en) ด้วยเหตุผลเดียวกัน — ถ้ารอ API
         รายการ "ทริปแนะนำ" ด้านขวาจะโผล่ตามมาทีหลังสไลด์แรก ดู App\Support\HomeFeaturedShell
         JSON_HEX_TAG กันชื่อทริปที่มี "</script>" ปิดแท็กนี้ก่อนเวลา --}}
    @isset($homeFeatured)
    <script type="application/json" id="llk-home-featured">{!! json_encode($homeFeatured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    {{-- รูปย่อในรายการด้านขวา — รายการมีแค่จอ lg ขึ้นไป มือถือจึงไม่ต้องโหลด --}}
    @foreach (\App\Support\HomeFeaturedShell::railThumbs($homeFeatured) as $thumb)
    <link rel="preload" as="image" href="{{ $thumb }}" media="(min-width: 1024px)" fetchpriority="low">
    @endforeach
    @endisset

    {{-- ลิงก์ร้านแอปส่งมากับ shell แบบเดียวกับข้อมูลติดต่อ (ดู lib/appLinks.js) --}}
    <meta name="llk:app-ios-url" content="{{ \App\Support\AppLinks::ios() }}">
    <meta name="llk:app-android-url" content="{{ \App\Support\AppLinks::android() }}">

    <!-- Canonical URL -->
    <link rel="canonical" href="{{ $seo['canonical'] }}">

    {{-- หน้านี้ในแต่ละภาษา (ไทย = URL เดิม, อังกฤษ = /en/…, จีน = /zh/…) — Google ใช้เลือกหน้าที่ตรง
         ภาษาของคนค้น และไม่นับสองภาษาเป็นหน้าซ้ำกัน ดู App\Support\SiteLocale --}}
    @foreach($alternates ?? ['th' => url('/'), 'x-default' => url('/')] as $hreflang => $href)
    <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}">
    @endforeach

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="{{ $seo['type'] }}">
    <meta property="og:site_name" content="{{ config('seo.site_name') }}">
    <meta property="og:title" content="{{ $seo['og_title'] }}">
    <meta property="og:description" content="{{ $seo['description'] }}">
    <meta property="og:url" content="{{ $seo['canonical'] }}">
    <meta property="og:image" content="{{ $seo['image'] }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $seo['image_alt'] }}">
    <meta property="og:locale" content="{{ \App\Support\SiteLocale::ogLocale() }}">
    @foreach(\App\Support\SiteLocale::ogAlternates() as $ogAlternate)
    <meta property="og:locale:alternate" content="{{ $ogAlternate }}">
    @endforeach
    @foreach($seo['extra'] as $property => $content)
    <meta property="{{ $property }}" content="{{ $content }}">
    @endforeach

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seo['og_title'] }}">
    <meta name="twitter:description" content="{{ $seo['description'] }}">
    <meta name="twitter:image" content="{{ $seo['image'] }}">
    <meta name="twitter:image:alt" content="{{ $seo['image_alt'] }}">

    {{-- Page-specific structured data (trip offer, place, breadcrumb, FAQ). The
         site-wide Organization / TravelAgency / WebSite blocks stay below. --}}
    {{-- JSON_HEX_TAG is load-bearing, not cosmetic: without it a trip title
         containing "</script>" would close this tag and everything after it
         would be parsed as markup. --}}
    @foreach($seo['json_ld'] as $block)
    <script type="application/ld+json">{!! json_encode($block, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endforeach

    <!-- JSON-LD Structured Data: Organization -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "Organization",
        "name": "ลุยเลเขา",
        "alternateName": "Luilaykhao",
        "url": "{{ url('/') }}",
        "logo": "{{ asset('images/logo.png').'?v=2' }}",
        "description": "แพลตฟอร์มจองและจัดทริปเที่ยวทั่วประเทศไทยและต่างประเทศ บริการเดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว",
        "contactPoint": {
            "@@type": "ContactPoint",
            "telephone": "{{ \App\Support\PhoneNumber::international(\App\Support\SiteSettings::supportPhone()) }}",
            "email": "{{ \App\Support\SiteSettings::supportEmail() }}",
            "contactType": "customer service",
            "areaServed": "TH",
            "serviceArea": { "@@type": "Place", "name": "Worldwide" },
            "availableLanguage": ["Thai", "English"]
        },
        @if(\App\Support\SiteSettings::operatorName())
        "legalName": "{{ \App\Support\SiteSettings::operatorName() }}",
        @endif
        {{-- ใบอนุญาตประกอบธุรกิจนำเที่ยว — สิ่งที่แยกผู้ประกอบการจริงออกจาก
             เพจขายทริป ประกาศไว้ให้เครื่องอ่านได้ ไม่ใช่แค่ตาคนอ่าน --}}
        "hasCredential": {
            "@@type": "EducationalOccupationalCredential",
            "credentialCategory": "ใบอนุญาตประกอบธุรกิจนำเที่ยว",
            "identifier": "{{ \App\Support\SiteSettings::licenceNo() }}",
            "recognizedBy": {
                "@@type": "GovernmentOrganization",
                "name": "กรมการท่องเที่ยว กระทรวงการท่องเที่ยวและกีฬา"
            }
        },
        "sameAs": {!! json_encode(array_values(array_filter(config('company.social', []))), JSON_UNESCAPED_SLASHES) !!}
    }
    </script>

    <!-- JSON-LD Structured Data: LocalBusiness (TravelAgency) -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "TravelAgency",
        "name": "ลุยเลเขา Luilaykhao",
        "url": "{{ url('/') }}",
        "logo": "{{ asset('images/logo.png').'?v=2' }}",
        "image": "{{ asset('images/logo.png').'?v=2' }}",
        "description": "แพลตฟอร์มจองและจัดทริปเที่ยวทั่วประเทศไทยและต่างประเทศ เดินป่า ดำน้ำตื้น เช่ารถตู้นำเที่ยว ใบอนุญาตนำเที่ยวเลขที่ {{ \App\Support\SiteSettings::licenceNo() }} นำเที่ยวได้ทั้งในและต่างประเทศ",
        "telephone": "{{ \App\Support\PhoneNumber::international(\App\Support\SiteSettings::supportPhone()) }}",
        "email": "{{ \App\Support\SiteSettings::supportEmail() }}",
        "sameAs": {!! json_encode(array_values(array_filter(config('company.social', []))), JSON_UNESCAPED_SLASHES) !!},
        "address": {
            "@@type": "PostalAddress",
            @if(\App\Support\SiteSettings::operatorAddress())
            "streetAddress": "{{ \App\Support\SiteSettings::operatorAddress() }}",
            @endif
            "addressCountry": "TH"
        },
        "areaServed": [
            { "@@type": "Country", "name": "Thailand" },
            { "@@type": "Place", "name": "Worldwide" }
        ],
        "priceRange": "฿฿",
        "openingHoursSpecification": {
            "@@type": "OpeningHoursSpecification",
            "dayOfWeek": ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"],
            "opens": "{{ \App\Support\SiteSettings::supportOpens() }}",
            "closes": "{{ \App\Support\SiteSettings::supportCloses() }}"
        },
        "hasOfferCatalog": {
            "@@type": "OfferCatalog",
            "name": "ทริปท่องเที่ยว",
            "itemListElement": [
                {
                    "@@type": "OfferCatalog",
                    "name": "ทริปเดินป่า",
                    "description": "ทริปเดินป่าสำรวจธรรมชาติทั่วประเทศไทย ภูกระดึง ภูสอยดาว เขาช้างเผือก"
                },
                {
                    "@@type": "OfferCatalog",
                    "name": "ทริปดำน้ำตื้น",
                    "description": "ดำน้ำดูปะการังและสัตว์ทะเลในทะเลไทย"
                },
                {
                    "@@type": "OfferCatalog",
                    "name": "เช่ารถตู้นำเที่ยว",
                    "description": "บริการรถตู้ VIP พร้อมคนขับนำเที่ยวทั่วประเทศไทย"
                }
            ]
        }
    }
    </script>

    <!-- JSON-LD Structured Data: WebSite with SearchAction -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "WebSite",
        "name": "ลุยเลเขา Luilaykhao",
        "alternateName": "Luilaykhao",
        "url": "{{ url('/') }}",
        "description": "แพลตฟอร์มจองและจัดทริปเที่ยวทั่วประเทศไทย",
        "inLanguage": "th",
        "potentialAction": {
            "@@type": "SearchAction",
            "target": {
                "@@type": "EntryPoint",
                "urlTemplate": "{{ url('/trips') }}?search={search_term_string}"
            },
            "query-input": "required name=search_term_string"
        }
    }
    </script>

    {{-- The breadcrumb used to be hardcoded here, listing the whole top menu
         (หน้าแรก › ทริป › เกี่ยวกับเรา › ติดต่อเรา) on every single page. Google
         read it literally, so even the home page's search result showed a trail
         ending at /contact. A breadcrumb is the path to *this* page and nothing
         else, so it is built per page now — see App\Support\SeoMeta. --}}

    <!-- Preconnect for Performance -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    {{-- DB Heavent ตัวหลัก (Regular/Bold = ข้อความส่วนใหญ่) — preload ให้เริ่มโหลดพร้อม HTML
         ไม่ต้องรอ db-heavent.css มาก่อนถึงรู้ว่าต้องใช้ไฟล์ไหน --}}
    <link rel="preload" href="{{ asset('fonts/db-heavent/DBHeavent-Regular.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('fonts/db-heavent/DBHeavent-Bold.woff2') }}" as="font" type="font/woff2" crossorigin>
    {{-- Anuphan = ฟอนต์สำรองเมื่อ DB Heavent ไม่มี glyph เท่านั้น จึงโหลดแบบไม่บล็อกการแสดงผล
         (media=print แล้วสลับเป็น all เมื่อโหลดเสร็จ) Playfair ย้ายไปโหลดเฉพาะหลังบ้าน (lib/fonts.js) --}}
    <link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@300;400;500;700;800;900&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript><link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@300;400;500;700;800;900&display=swap" rel="stylesheet"></noscript>
    {{-- Only the axes the site actually uses: FILL 0/1, wght 200–700 (inline
         styles stay in 200–600, plus a couple of font-bold icons), opsz and
         GRAD at their defaults. Asking for every axis made Google serve a
         5.4 MB font; this is 1.5 MB with identical icons. Before, phones on
         mobile data waited long enough for the 3 s block period to run out,
         and every icon turned into its ligature name ("arrow_forward") across
         the page — customers reported it as the site not loading. --}}
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,200..700,0..1,0&display=block" rel="stylesheet">
    {{-- Marks <html> once the icon font is in, so app.css can keep icons
         hidden (and 1em wide) until then instead of printing their names. --}}
    <script>
        (function () {
            var ready = function () { document.documentElement.classList.add('icons-ready'); };
            if (!document.fonts || !document.fonts.load) return ready();
            document.fonts.load("24px 'Material Symbols Rounded'").then(function (faces) {
                if (faces.length) ready();
            }, function () {});
        })();
    </script>
    {{-- Primary site font: DB Heavent (licensed, self-hosted, same-origin only) --}}
    <link rel="stylesheet" href="{{ asset('fonts/db-heavent/db-heavent.css') }}?v={{ filemtime(public_path('fonts/db-heavent/db-heavent.css')) }}">
    {{-- Font Awesome ใช้แค่ไอคอนแบรนด์/ไอคอนเสริมในฟอร์มล็อกอิน เมนู ท้ายเว็บ — ไม่บล็อกการแสดงผลหน้าแรก
         (เดิมทุกหน้าต้องรอไฟล์ ~100 kB จาก CDN ก่อนขึ้นอะไรเลย) --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" crossorigin="anonymous" referrerpolicy="no-referrer" media="print" onload="this.media='all'" />
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer" /></noscript>

    <!-- Favicons & PWA -->
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/logo.png').'?v=2' }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('images/favicon-16x16.png') }}">
    <link rel="shortcut icon" href="{{ asset('images/favicon.ico') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#0D2B1E">
    <meta name="msapplication-TileColor" content="#0D2B1E">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="ลุยเลเขา">

    {{-- Styles for the pre-boot markup in partials/boot-shell.blade.php. They
         live here, inline, because the Vite CSS bundle is exactly the thing
         that has not arrived yet at the moment this is on screen. --}}
    <style>
        .llk-boot { max-width: 1100px; margin: 0 auto; padding: 48px 20px 64px; animation: llk-boot-reveal 0s linear 1.5s both; }
        /* ซ่อนไว้ 1.5 วินาทีแรก — รีเฟรชปกติ Vue ขึ้นก่อนนั้น ผู้ใช้จะไม่เห็นหน้าลิงก์
           ล้วนนี้วาบก่อนหน้าจริง ส่วนเน็ตช้าหรือบอตที่ไม่รัน JS ยังเห็นตามเดิม */
        @keyframes llk-boot-reveal { from { visibility: hidden; } to { visibility: visible; } }
        .llk-boot__brand { display: inline-block; font-size: 30px; font-weight: 800; color: #0D2B1E; text-decoration: none; }
        .llk-boot__tagline { margin: 8px 0 32px; max-width: 62ch; font-size: 18px; line-height: 1.6; color: #5b6660; }
        .llk-boot__nav { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 28px; }
        .llk-boot__heading { margin: 0 0 10px; font-size: 15px; font-weight: 700; color: #0D2B1E; }
        .llk-boot__list { margin: 0; padding: 0; list-style: none; }
        .llk-boot__list li { margin-bottom: 7px; }
        .llk-boot__list a { font-size: 17px; color: #3f4a45; text-decoration: none; }
        .llk-boot__list a:hover { text-decoration: underline; }

        /* The trip itself, on a trip page (partials/boot-trip). */
        .llk-trip { margin: 20px 0 40px; }
        .llk-trip__kicker { margin: 0 0 6px; font-size: 15px; font-weight: 700; color: #087C68; }
        .llk-trip__title { margin: 0 0 10px; font-size: 32px; font-weight: 800; line-height: 1.25; color: #0D2B1E; }
        .llk-trip__price { margin: 0 0 18px; font-size: 19px; font-weight: 700; color: #0D2B1E; }
        .llk-trip__cover { display: block; width: 100%; max-width: 760px; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 16px; margin-bottom: 20px; background: #eef1ef; }
        .llk-trip__lede { margin: 0 0 12px; max-width: 70ch; font-size: 18px; line-height: 1.7; color: #3f4a45; }
        .llk-trip__facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px 24px; margin: 22px 0; padding: 0; }
        .llk-trip__facts div { margin: 0; }
        .llk-trip__facts dt { font-size: 14px; font-weight: 700; color: #5b6660; }
        .llk-trip__facts dd { margin: 2px 0 0; font-size: 17px; color: #0D2B1E; }
        .llk-trip__h2 { margin: 30px 0 12px; font-size: 22px; font-weight: 800; color: #0D2B1E; }
        .llk-trip__h3 { margin: 18px 0 6px; font-size: 18px; font-weight: 700; color: #0D2B1E; }
        .llk-trip__body { margin: 0 0 10px; max-width: 70ch; font-size: 17px; line-height: 1.7; color: #3f4a45; white-space: pre-line; }
        .llk-trip__list { margin: 0; padding-left: 1.3em; }
        .llk-trip__list li { margin-bottom: 6px; font-size: 17px; line-height: 1.6; color: #3f4a45; }
        .llk-trip__rounds { margin: 0; padding: 0; list-style: none; }
        .llk-trip__rounds li { display: flex; flex-wrap: wrap; gap: 4px 12px; padding: 9px 0; border-bottom: 1px solid #e7ebe9; }
        .llk-trip__round-date { font-size: 17px; font-weight: 700; color: #0D2B1E; }
        .llk-trip__round-meta { font-size: 16px; color: #5b6660; }
    </style>

    @if (config('services.sentry_browser.dsn'))
    {{-- error ฝั่งหน้าเว็บ — lib/errorReporting.js โหลด @sentry/vue เมื่อมี meta นี้เท่านั้น --}}
    <meta name="sentry-dsn" content="{{ config('services.sentry_browser.dsn') }}">
    <meta name="sentry-environment" content="{{ config('sentry.environment') ?: app()->environment() }}">
    @if (config('sentry.release'))<meta name="sentry-release" content="{{ config('sentry.release') }}">@endif
    @endif

    @include('partials.analytics')

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[var(--color-white)] text-[var(--color-text-mid)] antialiased" style="font-family: 'DB Heavent', 'Anuphan', sans-serif;">
    <div id="app">@include('partials.boot-shell')</div>



</body>
</html>
