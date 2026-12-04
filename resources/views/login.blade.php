<!DOCTYPE html>
{{-- The Nepal Connect sign-in page, built from the Nepal_Connect_Login design and wired to the real login. --}}
<html lang="ne">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nepal Connect | Login</title>
    <link rel="shortcut icon" href="{{ cms('fevicon') ? getImage(cms('fevicon')) : asset('mobile/img/thumb-icon.png') }}" />
    <style>
        @foreach ([400 => 'Regular', 600 => 'SemiBold', 700 => 'Bold', 800 => 'ExtraBold', 900 => 'Black'] as $weight => $file)
        @font-face{font-family:'Noto Sans Devanagari';font-style:normal;font-weight:{{ $weight }};font-display:swap;src:url({{ asset('admin/fonts/NotoSansDevanagari-'.$file.'.ttf') }}) format('truetype')}
        @endforeach
        *{box-sizing:border-box}
        body{margin:0;background:#fff;color:#101d57;font-family:'Noto Sans Devanagari','Mangal',Arial,sans-serif}
        .page{min-height:100svh;max-width:1200px;margin:auto;display:flex;flex-direction:column;align-items:center;padding:24px 28px 18px;gap:26px}
        .language{align-self:flex-end;display:flex;border-radius:40px;overflow:hidden;box-shadow:0 3px 12px #142d5526}
        .language button{border:0;background:white;color:#101d57;padding:12px 20px;font-weight:700;cursor:pointer;font-size:16px;font-family:inherit}
        .language .active{background:linear-gradient(#ff0808,#c90000);color:white}
        .brand{display:flex;align-items:center;justify-content:center;gap:18px;width:100%}
        .logo{width:115px;height:auto}
        .brandtext{border-left:1px solid #a0aabd;padding-left:18px;text-align:center}
        .brand h1{font-size:clamp(32px,6vw,76px);line-height:1.15;margin:0;color:#e00000;font-weight:900;white-space:nowrap}
        .tag{font-size:clamp(11px,1.9vw,23px);font-weight:800;margin-top:7px}
        /* A waving flag (Wikimedia Commons, copyrighted free use); the empty right side of the picture is cropped off. */
        .flag{width:80px;height:auto;aspect-ratio:80/103;object-fit:cover;object-position:0 50%}
        .login{width:min(100%,560px);padding:28px 44px;border-radius:30px;background:#fff;box-shadow:0 6px 24px #173e6330;margin:auto 0;text-align:center}
        .login h2{font-size:38px;margin:0;color:#082b79;line-height:1.2}
        .swoosh{display:block;width:205px;height:17px;margin:0 auto 4px}
        .intro{font-size:20px;font-weight:600;margin:0 0 16px}
        .field{display:flex;align-items:center;gap:12px;border:1.5px solid #c7d2e0;border-radius:10px;margin:12px 0;padding:0 12px;min-height:49px}
        .field:focus-within{border-color:#135dc1;box-shadow:0 0 0 3px #135dc115}
        .field.invalid{border-color:#d00000}
        .field input{min-width:0;width:100%;border:0;outline:0;font:inherit;font-size:17px;color:#101d57;background:transparent}
        .field input::placeholder{color:#101d57;opacity:1}
        .ico{width:25px;height:25px;flex-shrink:0;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
        .eye{border:0;border-left:1px solid #c7d2e0;background:none;color:inherit;padding:0 0 0 10px;cursor:pointer;display:flex}
        .remember{display:flex;align-items:center;gap:8px;text-align:left;font-size:17px;font-weight:800;margin-top:18px}
        .remember input{width:21px;height:21px;accent-color:#d00000;flex-shrink:0}
        .info{border:0;border-radius:50%;background:#0065df;color:white;font-weight:bold;width:23px;height:23px;cursor:pointer;flex-shrink:0;font-family:inherit}
        .hint{font-size:13px;margin:5px 0 18px;font-weight:600}
        .submit{width:100%;border:0;border-radius:12px;background:linear-gradient(#ff0808,#c60000);color:white;font-size:23px;font-weight:800;padding:12px;cursor:pointer;box-shadow:0 3px 8px #b0000020;font-family:inherit}
        .forgot{background:none;border:0;color:#0059d5;font:inherit;font-weight:700;margin-top:18px;cursor:pointer;display:inline-flex;align-items:center;gap:6px}
        .forgot .ico{width:18px;height:18px}
        .footer{text-align:center;width:100%;margin-top:auto}
        .secure{display:flex;align-items:center;justify-content:center;gap:8px;color:#092d78;font-weight:800;font-size:17px}
        .secure:before,.secure:after{content:'';height:2px;background:#153b83;flex:1;max-width:190px;margin:0 12px}
        .copyright{font-size:13px;color:#222;margin:8px 0 0;font-weight:600}
        .message{font-size:14px;color:#093a81;margin:12px 0 0}
        .message.error{color:#c00000;font-weight:700}
        .message:empty{display:none}
        button:focus-visible{outline:3px solid #4085dc;outline-offset:3px}
        /* English runs wider than Nepali at the same size: smaller and a little lighter. */
        html[lang=en] .brand h1{font-size:clamp(26px,4.4vw,54px);font-weight:800}
        html[lang=en] .tag{font-size:clamp(9px,1.4vw,17px);font-weight:700}
        html[lang=en] .login h2{font-size:30px}
        html[lang=en] .intro{font-size:17px}
        html[lang=en] .field input{font-size:16px}
        html[lang=en] .remember{font-size:15px;font-weight:700}
        html[lang=en] .hint{font-size:12px}
        html[lang=en] .submit{font-size:19px;font-weight:700}
        html[lang=en] .forgot{font-size:15px}
        html[lang=en] .secure{font-size:15px;font-weight:700}
        html[lang=en] .language button{font-size:15px}
        @media(max-width:600px){
            html[lang=en] .brand h1{font-size:clamp(20px,6vw,32px)}
            html[lang=en] .tag{font-size:clamp(7px,2vw,11px)}
            html[lang=en] .login h2{font-size:25px}
            html[lang=en] .intro{font-size:15px}
            html[lang=en] .remember{font-size:13px}
            html[lang=en] .hint{font-size:10px}
            html[lang=en] .submit{font-size:17px}
            html[lang=en] .secure{font-size:11px}
            html[lang=en] .language button{font-size:12px}
        }
        @media(max-width:600px){
            .page{padding:18px 14px 24px;gap:28px}
            .language button{padding:9px 15px;font-size:13px}
            .brand{gap:6px}
            .logo{width:clamp(45px,15vw,70px)}
            .brandtext{padding-left:6px;border:0}
            .brand h1{font-size:clamp(23px,7.1vw,40px)}
            .tag{font-size:clamp(8px,2.35vw,13px);margin-top:4px;white-space:nowrap}
            .flag{width:clamp(25px,8vw,43px)}
            .login{padding:25px 16px;border-radius:23px}
            .login h2{font-size:30px}
            .swoosh{width:155px;height:14px}
            .intro{font-size:16px}
            .field{min-height:44px;gap:8px}
            .field input{font-size:16px}
            .remember{font-size:14px;gap:5px}
            .hint{font-size:11px}
            .submit{font-size:20px}
            .secure{font-size:12px;gap:4px}
            .secure:before,.secure:after{margin:0 3px}
            .copyright{font-size:10px;line-height:1.5}
            .secure .ico{width:19px;height:19px}
        }
    </style>
    @include('partials.clarity')
</head>
<body>
@php
    // What the server has to say: a failed login, a blocked account, a form error.
    $serverMessage = $errors->first() ?: (session('alert-type') === 'error' || session('alert-type') === 'warning' ? session('message') : null);
@endphp
<main class="page">
    <nav class="language" aria-label="Language">
        <button id="ne" class="active" type="button">नेपाली</button>
        <button id="en" type="button">English</button>
    </nav>
    <header class="brand">
        <img class="logo" src="{{ asset('admin/img/login/nepal-connect-logo.png') }}" alt="Nepal Connect logo">
        <div class="brandtext">
            <h1 data-t="brand">नेपाल कनेक्ट</h1>
            <div class="tag" data-t="tag">सबै सेवा र संस्थालाई जोड्ने, एउटै डिजिटल प्लेटफर्म</div>
        </div>
        <img class="flag" src="{{ asset('admin/img/login/nepal-flag-waving.gif') }}" alt="Nepal flag">
    </header>
    <section class="login">
        <h2 data-t="welcome">स्वागत छ !</h2>
        <svg class="swoosh" viewBox="0 0 205 17" aria-hidden="true"><path fill="#ed0000" d="M0 12 Q100 -13 205 15 Q100 -3 6 17 Z"/></svg>
        <p class="intro" data-t="intro">आफ्नो खातामा प्रवेश गर्नुहोस् ।</p>
        <form id="form" action="{{ route('login') }}" method="POST">
            @csrf
            <label class="field @error('email') invalid @enderror">
                <svg class="ico" viewBox="0 0 24 24"><circle cx="12" cy="7" r="4"/><path d="M3 22v-2a9 9 0 0 1 18 0v2z"/></svg>
                <input id="user" name="email" autocomplete="username" required value="{{ old('email') }}" placeholder="प्रयोगकर्ता नाम / इमेल" aria-label="प्रयोगकर्ता नाम / इमेल">
            </label>
            <div class="field @error('password') invalid @enderror">
                <svg class="ico" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="12" rx="2"/><path d="M8 10V6a4 4 0 0 1 8 0v4M12 15v3"/></svg>
                <input id="password" name="password" type="password" autocomplete="current-password" required placeholder="पासवर्ड लेख्नुहोस्" aria-label="पासवर्ड लेख्नुहोस्">
                <button class="eye" id="eye" type="button" aria-label="Show password">
                    <svg class="ico" viewBox="0 0 24 24"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/><path id="slash" d="M3 3l18 18" visibility="hidden"/></svg>
                </button>
            </div>
            <div class="remember">
                <input id="remember" name="remember" value="1" type="checkbox" @checked(old('remember'))>
                <label for="remember" data-t="remember">अर्को पटक पासवर्ड नहाली खोल्नुहोस्</label>
                <button class="info" type="button" id="info" aria-label="Information">i</button>
            </div>
            <p class="hint" data-t="hint">(आफ्नो व्यक्तिगत मोबाइल वा कम्प्युटरमा मात्र प्रयोग गर्नुहोस्)</p>
            <button class="submit" type="submit"><span data-t="login">लगइन गर्नुहोस्</span>　→</button>
        </form>
        <button class="forgot" id="forgot" type="button">
            <svg class="ico" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="12" rx="2"/><path d="M8 10V6a4 4 0 0 1 8 0v4M12 15v3"/></svg>
            <span data-t="forgot">पासवर्ड बिर्सनुभयो ?</span>
        </button>
        <p class="message {{ $serverMessage ? 'error' : '' }}" id="message" role="status">{{ $serverMessage }}</p>
    </section>
    <footer class="footer">
        <div class="secure">
            <svg class="ico" viewBox="0 0 24 24"><path d="M12 2 22 6v6c0 5-6 9-10 11C8 21 2 17 2 12V6zM12 3v18M3 11h18"/></svg>
            <span data-t="secure">सुरक्षित, भरपर्दो र एकीकृत डिजिटल व्यवस्था</span>
        </div>
        <p class="copyright">© 2026 Yald Moon Group Pvt.Ltd.All Rights Reserved. | Nepal Connect</p>
    </footer>
</main>
<script>
(function () {
    const $ = id => document.getElementById(id);
    const ne = {};
    document.querySelectorAll('[data-t]').forEach(e => ne[e.dataset.t] = e.textContent);
    const en = {brand: 'Nepal Connect', tag: 'Connecting all services and institutions on one digital platform', welcome: 'Welcome!', intro: 'Sign in to your account.', remember: 'Keep me signed in', hint: '(Use only on your personal mobile or computer)', login: 'Log in', forgot: 'Forgot password?', secure: 'Secure, reliable and integrated digital system'};
    let lang = 'ne', first = true;
    function setLang(l) {
        lang = l;
        document.documentElement.lang = l;
        document.querySelectorAll('[data-t]').forEach(e => e.textContent = (l === 'ne' ? ne : en)[e.dataset.t]);
        $('ne').classList.toggle('active', l === 'ne'); $('en').classList.toggle('active', l === 'en');
        $('ne').setAttribute('aria-pressed', l === 'ne'); $('en').setAttribute('aria-pressed', l === 'en');
        for (const [id, n, e] of [['user', 'प्रयोगकर्ता नाम / इमेल', 'Username / email'], ['password', 'पासवर्ड लेख्नुहोस्', 'Enter password']]) {
            $(id).placeholder = l === 'ne' ? n : e;
            $(id).setAttribute('aria-label', $(id).placeholder);
        }
        // The server's message (wrong password...) stays on first load.
        if (!first) { $('message').textContent = ''; $('message').className = 'message'; }
        first = false;
        try { localStorage.setItem('nc-language', l); } catch (e) {}
        // The app after sign-in speaks the same language.
        if (l !== @json(str_starts_with(app()->getLocale(), 'ne') ? 'ne' : 'en')) fetch(@json(url('locale')) + '/' + l, {credentials: 'same-origin', redirect: 'manual'});
    }
    $('ne').onclick = () => setLang('ne');
    $('en').onclick = () => setLang('en');
    try { setLang(localStorage.getItem('nc-language') === 'en' ? 'en' : 'ne'); } catch (e) { setLang('ne'); }
    $('eye').onclick = () => {
        const show = $('password').type === 'password';
        $('password').type = show ? 'text' : 'password';
        $('slash').setAttribute('visibility', show ? 'visible' : 'hidden');
        $('eye').setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    };
    function msg(n, e) { $('message').className = 'message'; $('message').textContent = lang === 'ne' ? n : e; }
    $('info').onclick = () => msg('साझा उपकरणमा यो विकल्प नछान्नुहोस्।', 'Do not select this option on shared devices.');
    $('forgot').onclick = () => msg('पासवर्ड बिर्सनुभयो भने आफ्नो कार्यालयको प्रशासकलाई नयाँ पासवर्ड राखिदिन अनुरोध गर्नुहोस्।', 'Ask your office administrator to set a new password for you.');
})();
</script>
<script src="{{ asset('admin/js/no-autofill.js') }}?v=1"></script>
{{-- Signed out: the pages and data kept for offline use belong to the last login, so they go.
     Entries saved offline and still waiting stay; they are sent after that login signs in again. --}}
<script>
    if ('caches' in window) ['nc-pages-v1', 'nc-data-v1', 'nc-pos-pages-v1'].forEach(function (c) { caches.delete(c).catch(function () {}); });
</script>
</body>
</html>
