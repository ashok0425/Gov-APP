<!DOCTYPE html>
<html lang="ne">
<head>
    <meta charset="UTF-8">
    {{-- No viewport-fit=cover and no theme-color: the phone's own status bar
         and back/home/recents bar keep their default look instead of taking
         the app's white. The page is laid out above them, not under them. --}}
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>@yield('title', 'बारबर्दिया नगरपालिका')</title>
    <link rel="icon" href="{{ cms('fevicon') ? getImage(cms('fevicon')) : asset('mobile/img/app-logo.png') }}">
    <link rel="apple-touch-icon" href="{{ cms('fevicon') ? getImage(cms('fevicon')) : asset('mobile/img/app-logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet"
          href="https://fonts.googleapis.com/css2?family=Material+Symbols+Rounded:opsz,wght,FILL,GRAD@24,400,1,0&display=block">
    {{-- Until the icon font arrives, each icon is a ligature with nothing to
         draw it, so a slow connection would print its name ("category",
         "search"...) in plain text. Hold every icon as a shimmering dot until
         the font is in, and as an empty slot if it never comes. --}}
    <script>
        (function (d) {
            if (!d.fonts || !d.fonts.load) return;
            var root = d.documentElement;
            function settle(faces) {
                root.classList.remove('icons-loading');
                if (!faces || !faces.length) root.classList.add('icons-missing');
            }
            root.classList.add('icons-loading');
            d.fonts.load('24px "Material Symbols Rounded"', 'category').then(settle, function () { settle(); });
        })(document);
    </script>
    {{-- Versioned by the file's own timestamp, so a deploy busts every
         browser's cache without anyone remembering to bump a number. --}}
    <link rel="stylesheet" href="{{ asset('mobile/app.css') }}?v={{ filemtime(public_path('mobile/app.css')) }}">
    @include('partials.clarity')
</head>
<body>
    <div class="shell @yield('shell-class')">
        @yield('appbar')

        <div class="scroll-area">
            @yield('content')
        </div>

        @yield('bottom')
    </div>

    <script src="{{ asset('mobile/app.js') }}?v={{ filemtime(public_path('mobile/app.js')) }}"></script>
    {{-- Offline fallback: with no network, pages show /mobile/offline.html
         instead of the browser's own error. See public/sw.js. --}}
    <script>
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js').catch(function () {});
        }
    </script>
    @stack('scripts')
    <script src="{{ asset('admin/js/no-autofill.js') }}?v=1"></script>
    </body>
</html>
