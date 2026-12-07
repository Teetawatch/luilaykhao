{{--
    โพสต์เดี่ยวในฟีดนักเดินทาง ในตัว response เอง

    อยู่ข้างใน #app เหมือน boot-trip — Vue ล้างกล่องตอน mount เนื้อหานี้จึงหาย
    ไปเองทันทีที่บันเดิลมาถึง ประกอบโดย App\Support\PostShell
--}}
<article class="llk-trip">
    <h1 class="llk-trip__title">{{ \App\Support\PostShell::heading($post) }}</h1>
    <p class="llk-trip__lede">
        {{ \App\Support\PostShell::authorName($post) }}
        @if ($post->trip)
            · <a href="{{ \App\Support\SiteLocale::url('/trips/'.$post->trip->slug) }}">{{ $post->trip->tr('title') }}</a>
        @endif
        @if ($post->place_name)
            · {{ $post->place_name }}
        @endif
    </p>

    @foreach (\App\Support\PostShell::paragraphs($post) as $paragraph)
        <p class="llk-trip__lede">{!! nl2br(e($paragraph)) !!}</p>
    @endforeach

    <p class="llk-trip__lede"><a href="{{ \App\Support\SiteLocale::url('/feed') }}">{{ \App\Support\SiteLocale::text('ฟีดจากนักเดินทาง') }}</a></p>
</article>
