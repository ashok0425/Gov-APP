<nav class="navbar navbar-expand navbar-light navbar-bg">
    <a class="sidebar-toggle d-flex">
        <i class="hamburger align-self-center"></i>
    </a>

  <div class="navbar-collapse collapse">
    <ul class="navbar-nav navbar-align">

      {{-- Language: the session remembers it, SetLocale applies it. --}}
      <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle lang-toggle" href="#" data-toggle="dropdown" title="{{ __('Language') }}">
                    <i class="fas fa-language"></i>
                    <span class="text-dark">{{ config('app.admin_locales')[app()->getLocale()] ?? strtoupper(app()->getLocale()) }}</span>
                </a>
                <div class="dropdown-menu dropdown-menu-right">
                    @foreach (config('app.admin_locales') as $code => $name)
                        <a class="dropdown-item d-flex justify-content-between align-items-center {{ app()->getLocale() === $code ? 'active' : '' }}"
                           href="{{ route('locale.switch', $code) }}">
                            {{ $name }}
                            @if (app()->getLocale() === $code)
                                <i class="fas fa-check ml-3"></i>
                            @endif
                        </a>
                    @endforeach
                </div>
      </li>

      <li class="nav-item dropdown">
                <a
                    class="nav-link dropdown-toggle d-none d-sm-inline-block"
                    href="#"
                    data-toggle="dropdown"
                >
                <i class="fas fa-user"></i>
                    <span class="text-dark">{{ Auth::user()->name }}</span>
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
