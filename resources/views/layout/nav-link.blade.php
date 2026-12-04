{{-- One sidebar entry: $on lights it up. --}}
<li class="sidebar-item"><a class="sidebar-link {{ $on ? 'active text-light' : '' }}" href="{{ $href }}"><i class="{{ $icon }}"></i><span>{{ $label }}</span></a></li>
