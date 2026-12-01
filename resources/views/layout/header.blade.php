@php
    $topOffice = \App\Models\Office::current();
    $crowded = $topOffice && (Auth::user()->isSuperAdmin() || $topOffice->subscriptionState() !== 'none');
@endphp
<nav @class(['navbar navbar-expand navbar-light navbar-bg nc-topbar', 'nc-crowded' => $crowded])>
    {{-- The reference's top bar: the menu button and the app's name. --}}
    <button type="button" class="sidebar-toggle nc-menu-btn" aria-label="{{ __('Menu') }}" aria-controls="sidebar">
        <i class="hamburger align-self-center"></i>
    </button>
    <a class="nc-topbrand" href="{{ route('dashboard') }}"><img src="{{ asset('mobile/img/thumb-icon.png') }}" alt=""><span>{{ str_starts_with(app()->getLocale(), 'ne') ? 'नेपाल कनेक्ट' : 'Nepal Connect' }}</span></a>

  <div class="navbar-collapse collapse">
    {{-- The super admin inside an office's books: a way back to the admin side. --}}
    @if (Auth::user()->isSuperAdmin() && ($openOffice = \App\Models\Office::current()))
      <form method="POST" action="{{ route('offices.leave') }}" class="d-flex align-items-center mr-2" style="gap:8px">
        @csrf
        <span class="d-none d-xl-inline text-muted small"><i class="fas fa-store"></i> {{ __('Working in :name', ['name' => $openOffice->name]) }}</span>
        <button class="btn btn-sm btn-warning" style="white-space:nowrap" title="{{ __('Back to super admin') }}"><i class="fas fa-arrow-left"></i> <span class="d-none d-sm-inline">{{ __('Back to super admin') }}</span></button>
      </form>
    @endif
    {{-- The office's subscription: when it ends, louder as that nears. --}}
    @if ($subOffice = \App\Models\Office::current())
      @php $subState = $subOffice->subscriptionState(); $subDays = $subOffice->daysLeft(); @endphp
      @if ($subState !== 'none')
        <span @class(['badge mr-2 text-wrap nc-sub-badge', 'bg-danger' => $subState === 'expired', 'bg-warning text-dark' => $subState === 'soon', 'bg-light text-dark border' => $subState === 'active']) style="font-size:0.8rem" title="{{ $subState === 'expired' ? __('Subscription expired on :date', ['date' => bs_date($subOffice->expires_on)]) : __('Subscription expires on :date', ['date' => bs_date($subOffice->expires_on)]) }}">
          <i class="fas fa-calendar-check"></i>
          @if ($subState === 'expired')
            {{ __('Subscription expired on :date', ['date' => bs_date($subOffice->expires_on)]) }}
          @else
            {{-- Tablets: just the date (the full wording is in the tooltip). --}}
            <span class="d-none d-xl-inline">{{ __('Subscription expires on :date', ['date' => bs_date($subOffice->expires_on)]) }}</span>
            <span class="d-xl-none">{{ bs_date($subOffice->expires_on) }}</span>
            @if ($subState === 'soon') ({{ trans_choice(':count day left|:count days left', $subDays, ['count' => $subDays]) }}) @endif
          @endif
        </span>
      @endif
    @endif
    <ul class="navbar-nav navbar-align">

      {{-- Language: the session remembers it, SetLocale applies it. A plain select, as in the reference. --}}
      <li class="nav-item d-flex align-items-center">
        <select class="nc-lang" aria-label="{{ __('Language') }}" data-no-search onchange="location.href = this.value">
          @foreach (config('app.admin_locales') as $code => $name)
            <option value="{{ route('locale.switch', $code) }}" @selected(app()->getLocale() === $code)>{{ $name }}</option>
          @endforeach
        </select>
      </li>

      <li class="nav-item dropdown">
                {{-- On a phone just the icon, so Profile and Log out stay in reach. --}}
                <a
                    class="nav-link dropdown-toggle"
                    href="#"
                    data-toggle="dropdown"
                    title="{{ Auth::user()->name }}"
                >
                <i class="fas fa-user"></i>
                    <span class="text-dark header-user-name">{{ Auth::user()->name }}</span>
                </a>
                <div class="dropdown-menu dropdown-menu-right">
                    <a class="dropdown-item" href="{{ route('profile') }}">
                        <i class="align-middle mr-1" data-feather="user"></i>
                        {{ __('Profile') }}
                    </a>
                    <a class="dropdown-item" href="{{ route('logout') }}">
                        <i class="fas fa-power-off"></i>
                        {{ __('Log out') }}
                    </a>
                </div>
            </li>
        </ul>
    </div>
</nav>
