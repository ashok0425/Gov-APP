<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Subscription expired') }}</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        :root { --bg: #f4f6f9; --card: #fff; --text: #1f2d3d; --muted: #6c7a89; --red: #c0392b; --accent: #222e3c; }
        @media (prefers-color-scheme: dark) { :root { --bg: #151b23; --card: #1f2732; --text: #e6edf3; --muted: #9aa7b4; --red: #ff7b72; --accent: #3b4b5e; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px;
               background: var(--bg); color: var(--text); font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .box { background: var(--card); max-width: 460px; width: 100%; border-radius: 12px; padding: 32px 28px; text-align: center;
               box-shadow: 0 6px 24px rgba(0, 0, 0, .08); }
        .icon { font-size: 44px; color: var(--red); margin-bottom: 12px; }
        h1 { font-size: 22px; margin: 0 0 8px; }
        p { color: var(--muted); line-height: 1.5; margin: 0 0 6px; }
        .office { font-weight: 600; color: var(--text); }
        .btn { display: inline-block; margin-top: 20px; padding: 10px 22px; border-radius: 8px; background: var(--accent);
               color: #fff; text-decoration: none; font-weight: 600; }
    </style>
    @include('partials.clarity')
</head>
<body>
    <div class="box">
        <div class="icon"><i class="fas fa-calendar-times"></i></div>
        <h1>{{ __('Subscription expired') }}</h1>
        <p class="office">{{ $office->name }}</p>
        <p>{{ __('Subscription expired on :date', ['date' => bs_date($office->expires_on)]) }}</p>
        <p>{{ __('Everything is locked until the subscription is renewed. Please contact the service provider.') }}</p>
        <a href="{{ route('logout') }}" class="btn"><i class="fas fa-sign-out-alt"></i> {{ __('Sign out') }}</a>
    </div>
</body>
</html>
