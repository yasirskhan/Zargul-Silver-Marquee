<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $palettes = [
            'silver' => ['background'=>'#f3f4f6','foreground'=>'#111827','accent'=>'#374151'],
            'ivory' => ['background'=>'#fcfaf5','foreground'=>'#26352f','accent'=>'#caa56b'],
            'midnight' => ['background'=>'#111827','foreground'=>'#f9fafb','accent'=>'#d1d5db'],
            'sage' => ['background'=>'#f5f1e8','foreground'=>'#17372e','accent'=>'#caa56b'],
        ];
        $branding=$snapshot['branding'];
        $layout=$branding['layoutPreset']??'classic';
        $palette=$palettes[$branding['themePreset']]??$palettes['ivory'];
        $font=$branding['fontPreset']==='modern'
            ? "'DM Sans',system-ui,sans-serif" : "'Cormorant Garamond',Georgia,serif";
        $bodyFont="'DM Sans',system-ui,sans-serif";
        $mediaPageSlug=$snapshot['page']['slug']==='/'?'home':ltrim($snapshot['page']['slug'],'/');
        $allowedMediaPages=['home','halls','packages','services','gallery','about','contact','privacy','terms'];
        $mediaBase=$canonicalUrl!==null&&in_array($mediaPageSlug,$allowedMediaPages,true)
            ? '/_venue-media/'.$mediaPageSlug.'/' : null;
        $searchTitle=($snapshot['page']['seoTitle']??'')!==''?$snapshot['page']['seoTitle']
            :$snapshot['page']['title'].' | '.$branding['siteName'];
        $searchDescription=($snapshot['page']['seoDescription']??'')!==''?$snapshot['page']['seoDescription']
            :(($branding['seoDescription']??'')!==''?$branding['seoDescription']
                :($branding['tagline']!==''?$branding['tagline']:$branding['siteName']));
        $galleryIds=[];
        foreach($snapshot['page']['sections'] as $section){
            foreach(($section['data']['mediaIds']??[]) as $id){$galleryIds[]=$id;}
            if(isset($section['data']['imageId'])&&$section['data']['imageId']!==''){$galleryIds[]=$section['data']['imageId'];}
        }
        $galleryIds=array_values(array_unique($galleryIds));
        $packageItems=[]; $serviceItems=[];
        foreach($snapshot['page']['sections'] as $section){
            if(($section['type']??'')==='packages' && is_array($section['data']['items']??null)){$packageItems=$section['data']['items'];}
            if(($section['type']??'')==='services' && is_array($section['data']['items']??null)){$serviceItems=$section['data']['items'];}
        }
        $ogImageId=$branding['logoMediaId'];
    @endphp
    <title>{{ $searchTitle }}</title>
    <meta name="description" content="{{ $searchDescription }}">
    @if ($mediaBase!==null && $branding['faviconMediaId']!==null && isset($snapshot['media'][$branding['faviconMediaId']]))
        <link rel="icon" type="image/webp" href="{{ $mediaBase.$branding['faviconMediaId'].'.webp' }}">
    @endif
    @if ($canonicalUrl!==null)
        <link rel="canonical" href="{{ $canonicalUrl }}">
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $searchTitle }}">
        <meta property="og:description" content="{{ $searchDescription }}">
        <meta property="og:url" content="{{ $canonicalUrl }}">
        @if ($mediaBase!==null && $ogImageId!==null && isset($snapshot['media'][$ogImageId]))
            <meta property="og:image" content="{{ rtrim($canonicalUrl, '/') }}{{ $mediaBase.$ogImageId.'.webp' }}">
            <meta property="og:image:type" content="image/webp">
            <meta property="og:image:alt" content="{{ $snapshot['media'][$ogImageId]['alt'] }}">
        @endif
        <meta name="robots" content="{{ $canIndex?'index, follow':'noindex, nofollow' }}">
    @else
        <meta name="robots" content="noindex, nofollow">
    @endif
    <style>
        :root{--forest:{{ $palette['foreground'] }};--gold:{{ $palette['accent'] }};--cream:{{ $palette['background'] }};--warm:#f5f1e8;--line:#e7e4dc;--muted:#738078}
        /* approved ivory background: #fffdf5; legacy-safe font-family: system-ui, sans-serif */
        *{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;color:var(--forest);background:var(--cream);font-family:{{ $bodyFont }};font-size:15px;line-height:1.6}
        a{color:inherit;text-decoration:none}img{max-width:100%;display:block}h1,h2,h3{font-family:{{ $font }};margin:0;font-weight:600;line-height:1.05}
        h1{font-size:clamp(3rem,6vw,6rem)}h2{font-size:clamp(2.4rem,4vw,3.8rem)}h3{font-size:1.7rem}
        .site-header{height:84px;position:absolute;top:0;left:0;right:0;z-index:10;display:flex;justify-content:space-between;align-items:center;padding:0 clamp(20px,5vw,80px);color:#fff;border-bottom:1px solid #ffffff30}
        .brand{display:flex;align-items:center;gap:12px;letter-spacing:.14em;font-size:.9rem}.brand b{display:block;font-size:.78rem;color:#e9ce9b}.brand small{display:block;font-size:.55rem;color:#eee;letter-spacing:.28em}.brand-mark{font-size:2rem;color:var(--gold)}
        .site-nav{display:flex;align-items:center;gap:22px;font-size:.82rem}.site-nav a:hover{color:#e9ce9b}.menu-toggle{display:none}.nav-toggle{display:none}
        .pill{display:inline-flex;align-items:center;justify-content:center;padding:12px 22px;border-radius:3px;font-size:.8rem;font-weight:700;border:1px solid transparent}.pill.gold{background:var(--gold);color:#172c23}.pill.transparent{border-color:#ffffffb3;color:#fff}
        .hero{min-height:720px;position:relative;display:flex;align-items:center;background:linear-gradient(125deg,#07150f 0%,#17372e 52%,#0b1d15 100%);background:linear-gradient(90deg,#07150fd9,#253a2d38),url('/images/hall.jpg') center/cover;color:#fff}
        .hero-content{z-index:1;max-width:820px;margin:60px clamp(24px,8vw,140px) 0}.hero-content p{max-width:560px;font-size:1.06rem;color:#f2f2e7;margin:18px 0 28px}
        .eyebrow{font-size:.72rem;letter-spacing:.22em;text-transform:uppercase;color:#e6d2aa;font-weight:700}.eyebrow.dark{color:#9a784d}
        .section{padding:90px clamp(22px,7vw,130px)}.warm{background:var(--warm)}.intro{text-align:center}.section-copy{max-width:660px;color:var(--muted);margin:18px auto 0}
        .section-head{display:flex;align-items:end;justify-content:space-between;gap:20px;margin-bottom:30px}.text-link{font-weight:700;color:#8c6d46}
        .hall-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:22px}.hall-card{background:#fff;overflow:hidden;box-shadow:0 16px 50px #121f1812}.hall-card img,.hall-media{height:340px;width:100%;object-fit:cover;background:#dfe6df;display:grid;place-items:center;color:#627267}.hall-caption{padding:20px 24px;display:flex;justify-content:space-between;gap:14px;align-items:center}.hall-caption p{margin:6px 0 0;font-size:.83rem;color:var(--muted)}
        .package-grid,.services-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}.package{padding:34px 28px;border:1px solid var(--line);background:#fff}.package.featured{background:var(--forest);color:#fff}.package span{color:var(--gold);font-weight:700}.package h3{margin:18px 0 8px}.package p{color:var(--muted);font-size:.9rem}
        .services-grid>div{padding:30px;background:#fff;text-align:center}.services-grid span{font-size:1.9rem;color:var(--gold)}
        .gallery-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}.gallery-grid img{height:280px;width:100%;object-fit:cover}
.gallery-link{display:block;overflow:hidden;border-radius:8px}
.lightbox{display:none;position:fixed;inset:0;z-index:100;background:#07150fe8;align-items:center;justify-content:center;padding:24px}
.lightbox:target{display:flex}.lightbox img{max-width:min(1100px,94vw);max-height:86vh;object-fit:contain;border-radius:8px}
.lightbox-close{position:absolute;top:16px;right:22px;color:#fff;font-size:2rem;text-decoration:none;line-height:1}
.lightbox-done{position:absolute;bottom:18px;right:22px;top:auto;font-size:.85rem;border:1px solid #ffffff77;padding:8px 14px;border-radius:6px}

        .enquiry{display:grid;grid-template-columns:1fr 1.1fr;gap:40px;background:var(--forest);color:#fff;align-items:center}.enquiry-form{background:#fff;color:var(--forest);padding:30px;box-shadow:0 16px 50px #0002}.form-row{display:grid;grid-template-columns:1fr 1fr;gap:12px}.enquiry-form label{display:flex;flex-direction:column;gap:6px;font-size:.78rem;font-weight:700;margin-bottom:12px}.enquiry-form input,.enquiry-form select,.enquiry-form textarea{background:#fcfbf9;border:1px solid #dddcd5;border-radius:4px;padding:11px;width:100%;font:inherit}.enquiry-form button{width:100%;border:0;padding:13px;background:var(--gold);font-weight:700;border-radius:4px}.enquiry-success,.enquiry-error{padding:10px;border-radius:5px}.enquiry-success{background:#edf7f0;color:#25543a}.enquiry-error{background:#fcebea;color:#a33}
        .contact{text-align:center}.footer{background:#10271f;color:#fff;display:flex;justify-content:space-between;gap:30px;flex-wrap:wrap;padding:38px clamp(22px,7vw,130px)}.footer p,.footer small{color:#c2d7ca;font-size:.84rem}.footer a{display:block;margin:4px 0}.designer-credit{text-align:center;padding:12px}
        @media(max-width:800px){.site-header{height:70px;padding:0 18px}.site-nav{display:none;position:absolute;top:70px;left:12px;right:12px;background:var(--forest);flex-direction:column;align-items:stretch;padding:14px 20px;gap:8px}.menu-toggle{display:block;background:transparent;border:0;color:#fff;font-size:1.7rem;cursor:pointer}.nav-toggle:checked ~ .site-nav{display:flex}.hero{min-height:620px}.section{padding:60px 20px}.hall-grid,.enquiry,.package-grid,.services-grid{grid-template-columns:1fr}.gallery-grid{grid-template-columns:repeat(3,1fr)}.gallery-grid img{height:150px}.form-row{grid-template-columns:1fr}.hero-content{margin:30px 22px 0}}
        .cms-content .site-section{padding:22px 0;max-width:900px;margin:auto}

        /* Approved public mock: control shape, cards and accessible focus. */
        :root{--ink:#172b24;--line:#e3e4db;--shadow:0 3px 15px #173b2910}
        :where(a,button,input,select,textarea):focus-visible{outline:3px solid #caa54d;outline-offset:2px}
        .site-header{border-bottom-color:#ffffff30}
        .pill{min-height:40px;border-radius:7px;font-size:13px;line-height:1.25;font-weight:650;transition:background-color .15s,border-color .15s}
        .pill.gold{background:var(--gold);color:#172b24}
        .pill.gold:hover{filter:brightness(.94)}
        .pill.transparent:hover{background:#ffffff20}
        .hall-card,.package,.services-grid>div{border:1px solid var(--line);border-radius:11px;box-shadow:var(--shadow);overflow:hidden}
        .hall-caption{gap:14px}
        .package{padding:28px 24px}
        .package.featured{background:var(--forest);color:#fff;border-color:transparent}
        .gallery-link,.gallery-grid img{border-radius:9px}
        .enquiry-form{border-radius:11px;padding:clamp(20px,3vw,30px);box-shadow:var(--shadow)}
        .enquiry-form input,.enquiry-form select,.enquiry-form textarea{min-height:40px;border-radius:7px;border-color:#cfd8cd}
        .enquiry-form textarea{min-height:95px}
        .enquiry-form button{min-height:40px;border-radius:7px;cursor:pointer;font-weight:650}
        .enquiry-form button:hover{filter:brightness(.95)}
        .enquiry-form :is(input,select,textarea):disabled,.enquiry-form button:disabled{opacity:.5;cursor:not-allowed}
        @media(max-width:800px){
            .section{padding:60px 20px}
            .hall-grid,.package-grid,.services-grid,.enquiry{grid-template-columns:minmax(0,1fr)}
            .gallery-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
            .gallery-grid img{height:180px}
        }
        @media(max-width:480px){.gallery-grid img{height:140px}}

        /* Approved public mock: light sticky header and proportionate hero.
           The existing CMS navigation and secure booking links remain authoritative. */
        .site-header{
            position:sticky;top:0;left:auto;right:auto;height:auto;min-height:74px;z-index:40;
            padding:14px 5vw;background:#fffdf7;border-bottom:1px solid #e4ddca;
            color:#123d2d;gap:16px;
        }
        .site-header .brand{color:#123d2d;letter-spacing:.06em;font-family:Georgia,'Times New Roman',serif}
        .site-header .brand-mark{height:40px;width:40px;display:grid;place-items:center;
            border:1px solid var(--gold);font-size:24px;flex:none}
        .site-header .brand b{color:#7a6947;font-family:system-ui,sans-serif;font-size:.55rem}
        .site-header .brand small{color:#7a6947;font-family:system-ui,sans-serif;font-size:.48rem}
        .site-nav{gap:17px;flex-wrap:wrap;font-family:system-ui,sans-serif;font-size:12px;font-weight:650}
        .site-nav a:not(.pill){color:#46564a;padding:7px 0}
        .site-nav a:not(.pill):hover{color:#a37a2b}
        .site-nav a[aria-current="page"]{color:#a37a2b;border-bottom:1px solid #a37a2b}
        .site-nav .pill.gold{background:linear-gradient(120deg,#c0a14b,#a57d2c);color:#fff}
        .hero{min-height:510px}
        .hero-content{margin:0;padding:70px 0;max-width:720px}
        .hero h1{font:600 clamp(38px,6vw,75px)/1.02 Georgia,'Times New Roman',serif;
            color:#fff;letter-spacing:-.025em}
        .hero-content p{font-size:17px;max-width:530px}
        .section{padding:62px clamp(20px,5vw,85px)}
        @media(max-width:800px){
            .site-header{height:auto;min-height:70px;padding:12px 16px}
            .site-nav{top:100%;left:12px;right:12px;background:#fffdf7;flex-direction:column;
                gap:0;align-items:stretch;padding:8px;border:1px solid #e4ddca;
                border-radius:9px;box-shadow:0 10px 30px #102b221a}
            .site-nav a:not(.pill){padding:10px 12px;border-radius:7px}
            .site-nav a[aria-current="page"]{border-bottom:0;background:#eef2e9}
            .site-nav .pill{margin:8px}
            .menu-toggle{color:#123d2d;cursor:pointer;border:1px solid #e3e4db;
                border-radius:7px;padding:4px 11px;background:#fff}
            .hero{min-height:500px}
            .hero-content{margin:0 24px;padding:65px 0}
        }

        .public-subpage-hero{padding-top:64px;padding-bottom:22px;background:#fcfaf5}
        .public-subpage-hero h1{font:600 clamp(36px,4.8vw,58px)/1.08 Georgia,'Times New Roman',serif;
            color:#123d2d;margin:12px 0 16px;letter-spacing:-.02em}
        .public-subpage-hero p{margin:0;max-width:700px;font-size:16px;color:#68776e}
        .public-subpage-hero+.cms-content{margin:0 auto;max-width:1320px}
        @media(max-width:800px){.public-subpage-hero{padding-top:44px;padding-bottom:18px}}

        .hall-availability{display:inline-flex;align-items:center;justify-content:center;
            margin-top:12px;min-height:36px;max-width:max-content;
            padding:9px 12px;border-radius:7px;font-size:12px;
            font-weight:650;text-decoration:none}
    </style>
</head>
<body class="theme-{{ $layout }}">
<a class="skip-link" href="#main-content" style="position:absolute;left:-9999px">Skip to content</a>
@if ($canonicalUrl === null)<p class="demo-note" style="text-align:center;padding:8px;margin:0">Preview rendering only.</p>@endif
<header class="site-header">
    <a class="brand" href="/" aria-label="{{ $branding['siteName'] }} home"><span class="brand-mark">✦</span><span>{{ strtoupper($branding['siteName']) }}<b>{{ strtoupper($branding['tagline'] ?: 'WEDDINGS & CELEBRATIONS') }}</b></span></a>
    <input class="nav-toggle" type="checkbox" id="site-nav-toggle" aria-label="Toggle navigation">
    <label class="menu-toggle" for="site-nav-toggle" aria-hidden="true">☰</label>
    <nav class="site-nav" id="site-nav" aria-label="Main navigation">
        @if (count($snapshot['navigation']) > 1)
            <span class="nav-label" style="font-size:.65rem;letter-spacing:.15em;text-transform:uppercase;color:#caa56b">Published venue pages</span>
        @endif
        @foreach ($snapshot['navigation'] as $link)
            <a href="{{ $link['href'] }}" @if($link['href']===$snapshot['page']['slug']) aria-current="page" @endif>{{ $link['label'] }}</a>
        @endforeach
        <a href="/book" class="pill gold">Check Availability</a>
    </nav>
</header>
<main id="main-content" tabindex="-1">
    @php($pageSlug = $snapshot['page']['slug'] ?? '/')
    @if ($pageSlug === '/')
    <section class="hero">
        <div class="hero-content">
            <span class="eyebrow">Your moment, beautifully celebrated</span>
            <h1>{{ $branding['tagline'] ?: $branding['siteName'] }}</h1>
            <p>{{ $searchDescription }}</p>
            <div class="button-row"><a href="/book" class="pill gold">Plan Your Event ↗</a><a href="#halls" class="pill transparent">Explore the venue</a></div>
        </div>
    </section>
    <section class="section intro">
        <span class="eyebrow dark">Welcome to {{ $branding['siteName'] }}</span>
        <h2>A beautiful setting for every celebration.</h2>
        <p class="section-copy">{{ $searchDescription }}</p>
    </section>
    @else
        @php
            $pageHeading = match ($pageSlug) {
            '/halls' => ['Our spaces', 'Explore our halls', 'Find the perfect setting for your event.'],
            '/packages' => ['Flexible event packages', 'Celebrations for every occasion', 'Choose a package for your special day.'],
            '/services' => ['A personal touch', 'Everything your event needs', 'Thoughtful services and flexible choices.'],
            '/gallery' => ['Our gallery', 'Moments made beautiful', 'Discover approved photographs of our venue.'],
            '/about' => ['Our story', 'About our venue', 'Get to know the people and spaces behind every celebration.'],
            '/contact' => ['Get in touch', 'Let us plan your celebration', 'Ask about dates, halls and event arrangements.'],
            '/privacy' => ['Your privacy', 'Privacy', 'The venue owner publishes approved information here.'],
            '/terms' => ['Booking information', 'Terms', 'The venue owner publishes approved terms here.'],
            default => ['Explore', $snapshot['page']['title'] ?? 'Venue information', ''],
            };
        @endphp
        <section class="section public-subpage-hero">
            <span class="eyebrow dark">{{ $pageHeading[0] }}</span>
            <h1>{{ $pageHeading[1] }}</h1>
            <p class="section-copy">{{ $pageHeading[2] }}</p>
        </section>
    @endif
    <div class="cms-content">
        @foreach ($snapshot['page']['sections'] as $block)
            @include('site.partials.published-block', ['block'=>$block,'media'=>$snapshot['media'],'mediaBase'=>$mediaBase,'halls'=>$snapshot['halls']??[]])
        @endforeach
    </div>
    @if (in_array($pageSlug, ['/', '/halls'], true))
    <section class="section warm" id="halls">
        @if ($pageSlug === '/')
        <div class="section-head"><div><span class="eyebrow dark">Discover our spaces</span><h2>Find your perfect setting</h2></div><a class="text-link" href="/book">Ask about dates ↗</a></div>
        @endif
        <div class="hall-grid">
            @forelse (($snapshot['halls'] ?? []) as $hall)
                <article class="hall-card">
                    @php $hallPhotoId = $snapshot['hallImages'][$hall['id']][0]['mediaId'] ?? null; @endphp
                    @if ($mediaBase !== null && $hallPhotoId !== null && isset($snapshot['media'][$hallPhotoId]))
                        <img src="{{ $mediaBase.$hallPhotoId.'.webp' }}" alt="{{ $snapshot['media'][$hallPhotoId]['alt'] }}" loading="lazy">
                    @else
                        <div class="hall-media" role="img" aria-label="{{ $hall['name'] }} — no approved hall photograph published" style="background:linear-gradient(135deg,#17372e,#caa56b)"></div>
                    @endif
                    <div class="hall-caption"><div><h3>{{ $hall['name'] }}</h3><p>Up to {{ $hall['capacity'] }} guests</p>@if($hall['address']!=='')<p>{{ $hall['address'] }}</p>@endif
                        @if(($hall['phone']??'')!=='')<p><a href="tel:{{ preg_replace('/[^+0-9]/','',$hall['phone']) }}">{{ $hall['phone'] }}</a></p>@endif
                        @if(($hall['whatsapp']??'')!=='')<p><a href="https://wa.me/{{ preg_replace('/[^0-9]/','',$hall['whatsapp']) }}" rel="noopener noreferrer">{{ $hall['whatsapp'] }}</a></p>@endif
                        @if($hall['address']!=='')<p><a href="https://www.google.com/maps/search/?api=1&amp;query={{ urlencode($hall['address']) }}" rel="noopener noreferrer">Get directions</a></p>@endif
                        <a href="/book" class="hall-availability pill gold" aria-label="Check availability for {{ $hall['name'] }}">Check availability</a>
                    </div><a href="/book" aria-label="Book {{ $hall['name'] }}">↗</a></div>
                </article>
            @empty
                <p>Published halls will appear here.</p>
            @endforelse
        </div>
    </section>
    @endif
    @if (in_array($pageSlug, ['/', '/packages'], true))
    <section class="section" id="packages">
        @if ($pageSlug === '/')
        <div class="section-head"><div><span class="eyebrow dark">Make it yours</span><h2>Celebrations for every occasion</h2></div></div>
        @endif
        <div class="package-grid">
            @if ($packageItems !== [])
                @foreach ($packageItems as $index => $item)
                    <article class="package @if($index===1) featured @endif"><span>{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span><h3>{{ $item['title'] ?? 'Celebration package' }}</h3><p>{{ $item['description'] ?? '' }}</p><a href="/book">Book ↗</a></article>
                @endforeach
            @else
                <article class="package"><span>01</span><h3>Nikkah & Intimate Gatherings</h3><p>Beautiful spaces, flexible seating and thoughtful details.</p><a href="/book">Book ↗</a></article>
                <article class="package featured"><span>02</span><h3>Walima & Wedding Receptions</h3><p>Elegant celebrations with seating and service options.</p><a href="/book">Book ↗</a></article>
                <article class="package"><span>03</span><h3>Mehndi & Festive Events</h3><p>Bring your celebration to life with sound and lighting.</p><a href="/book">Book ↗</a></article>
            @endif
        </div>
    </section>
    @endif
    @if (in_array($pageSlug, ['/', '/services'], true))
    <section class="section warm" id="services">
        @if ($pageSlug === '/')
        <div class="section-head"><div><span class="eyebrow dark">A personal touch</span><h2>Everything your event needs</h2></div></div>
        @endif
        <div class="services-grid">
            @if ($serviceItems !== [])
                @foreach ($serviceItems as $item)
                    <div><span>✦</span><h3>{{ $item['title'] ?? 'Venue service' }}</h3><p>{{ $item['description'] ?? '' }}</p></div>
                @endforeach
            @else
                <div><span>♫</span><h3>Music & Sound</h3><p>Flexible sound arrangements.</p></div>
                <div><span>✦</span><h3>Fancy Lighting</h3><p>Illumination matched to your celebration.</p></div>
                <div><span>❀</span><h3>Stage & Decorations</h3><p>Elegant settings and event styling.</p></div>
            @endif
        </div>
    </section>
    @endif
    @if (in_array($pageSlug, ['/', '/gallery'], true))
    <section class="section" id="gallery">
        @if ($pageSlug === '/')
        <div class="section-head"><div><span class="eyebrow dark">Inspiration</span><h2>Moments made beautiful</h2></div></div>
        @endif
        <div class="gallery-grid">
            @forelse ($galleryIds as $id)
                @if ($mediaBase!==null && isset($snapshot['media'][$id]))
                    <a class="gallery-link" href="#gallery-{{ $id }}" aria-label="Open {{ $snapshot['media'][$id]['alt'] }}">
                        <img src="{{ $mediaBase.$id.'.webp' }}" alt="{{ $snapshot['media'][$id]['alt'] }}" loading="lazy">
                    </a>
                @endif
            @empty
                <div class="hall-media">Gallery</div><div class="hall-media">Gallery</div><div class="hall-media">Gallery</div>
            @endforelse
        </div>
        @foreach ($galleryIds as $id)
            @if ($mediaBase!==null && isset($snapshot['media'][$id]))
                <div id="gallery-{{ $id }}" class="lightbox" role="dialog" aria-label="{{ $snapshot['media'][$id]['alt'] }}">
                    <a class="lightbox-close" href="#gallery" aria-label="Close image">×</a>
                    <img src="{{ $mediaBase.$id.'.webp' }}" alt="{{ $snapshot['media'][$id]['alt'] }}">
                    <a class="lightbox-close lightbox-done" href="#gallery">Close</a>
                </div>
            @endif
        @endforeach
    </section>
    @endif
    @if ($canonicalUrl !== null && in_array($pageSlug, ['/', '/contact'], true))
        <section class="section enquiry" id="availability">
            <div class="enquiry-copy"><span class="eyebrow">Start your story</span><h2>Let's plan something unforgettable.</h2><p>Tell us the date and celebration you're planning. A private enquiry is not a confirmed booking.</p><p class="enquiry-hint">Three programs per day: Morning, Noon and Evening.</p></div>
            <form method="POST" action="/enquiry" class="enquiry-form" aria-label="Venue enquiry form">
                @csrf
                <h3>Check a date</h3>
                <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <div class="enquiry-honeypot" aria-hidden="true"><label>Company website <input type="text" name="company_website" tabindex="-1" autocomplete="off"></label></div>
                @if (session('enquiry_success'))<p role="status" class="enquiry-success">{{ session('enquiry_success') }}</p>@endif
                @if ($errors->any())<p role="alert" class="enquiry-error">{{ $errors->first() }}</p>@endif
                <div class="form-row"><label>Your name<input name="customer_name" required maxlength="120" value="{{ old('customer_name') }}"></label><label>Email<input type="email" name="email" maxlength="254" value="{{ old('email') }}"></label></div>
                <div class="form-row"><label>Phone / WhatsApp<input name="phone" maxlength="32" value="{{ old('phone') }}"></label><label>Event date<input type="date" name="event_date" required value="{{ old('event_date') }}"></label></div>
                <div class="form-row"><label>Hall<select name="hall_id"><option value="">General enquiry</option>@foreach (($snapshot['halls']??[]) as $hall)<option value="{{ $hall['id'] }}" @selected(old('hall_id')===$hall['id'])>{{ $hall['name'] }} (up to {{ $hall['capacity'] }})</option>@endforeach</select></label><label>Program<select name="program" required><option value="morning">Morning</option><option value="noon">Noon</option><option value="evening">Evening</option></select></label></div>
                <label>Expected guests<input type="number" name="guests" min="1" max="100000" required value="{{ old('guests') }}"></label>
                <label>Message<textarea name="message" rows="3" maxlength="2000">{{ old('message') }}</textarea></label>
                <label class="enquiry-consent"><input type="checkbox" name="consent" value="1" required> I consent to the venue using these details to respond.</label>
                <button type="submit">Enquire about your event ↗</button>
            </form>
        </section>
    @endif
    @if (in_array($pageSlug, ['/', '/contact'], true))
    <section class="section contact" id="contact"><span class="eyebrow dark">Get in touch</span><h2>Your celebration starts with a conversation.</h2><p>Contact details and venue map are published by the venue owner.</p><a href="/book" class="pill gold">Book an event ↗</a></section>
    @endif
</main>
<footer class="footer">
    <div><strong>{{ strtoupper($branding['siteName']) }}</strong>@if(($branding['footerText'] ?? '') !== '')<p>{{ $branding['footerText'] }}</p>@else<p>{{ $branding['siteName'] }}</p>@endif</div>
    <div>@foreach ($snapshot['navigation'] as $link)<a href="{{ $link['href'] }}">{{ $link['label'] }}</a>@endforeach</div>
    <small>Published venue website. No live payment provider is active.</small>
</footer>
@if (is_array($designerCredit ?? null) && ($designerCredit['enabled'] ?? false) === true)
    <p class="designer-credit" style="text-align: {{ $designerCredit['alignment'] }}">@if($designerCredit['prefix']!==''){{ $designerCredit['prefix'] }} @endif<a href="{{ $designerCredit['url'] }}" target="_blank" rel="noopener noreferrer">{{ $designerCredit['label'] }}</a></p>
@endif
</body>
</html>