{{--
    सम्झौता तयार गर्ने: an agreement written on the Documents page, printed as
    in the reference — letterhead (when ticked), title, number and date, both
    parties, the purpose, the period, the terms one per line, the amount and
    payment terms, both parties' signature spaces and the witnesses.
--}}
@php
    $d = $record->data ?? [];
    $tr = fn ($n, $e) => $ne ? $n : $e;
    $day = fn ($v) => $v ? ($ne ? bs_date($v) : $v->toDateString()) : '................';
    $party = function ($p) use ($d, $tr) {
        $out = '<div><strong>'.e($tr($p === 'first' ? 'प्रथम पक्ष' : 'द्वितीय पक्ष', $p === 'first' ? 'First party' : 'Second party')).'</strong>'
            .'<p>'.e($d[$p.'_party_name'] ?? '................').'</p>';
        if (filled($d[$p.'_party_address'] ?? null)) {
            $out .= '<p style="white-space:pre-wrap">'.e($d[$p.'_party_address']).'</p>';
        }
        if (filled($d[$p.'_party_representative'] ?? null)) {
            $out .= '<p>'.e($d[$p.'_party_representative']).(filled($d[$p.'_party_position'] ?? null) ? ' · '.e($d[$p.'_party_position']) : '').'</p>';
        }

        return $out.'</div>';
    };
    $terms = collect(preg_split('/\R/', (string) ($d['terms'] ?? '')))->map(fn ($l) => trim($l))->filter()->values();
@endphp
@if ($d['show_letterhead'] ?? false)
    <div class="writer-letterhead">
        @if ($letterhead['headerImage'] ?? null)
            <img class="doc-header-image" src="{{ $letterhead['headerImage'] }}" alt="">
        @elseif ($letterhead['organization'] ?? null)
            <div class="head">
                @if ($letterhead['logo'] ?? null)<img src="{{ $letterhead['logo'] }}" alt="">@endif
                <div class="org">
                    <h1>{{ $letterhead['organization'] }}</h1>
                    @if ($letterhead['address'] ?? null)<p>{{ $letterhead['address'] }}</p>@endif
                    @if (($letterhead['phone'] ?? null) || ($letterhead['email'] ?? null))<p>{{ collect([$letterhead['phone'] ?? null, $letterhead['email'] ?? null])->filter()->implode(' · ') }}</p>@endif
                </div>
                @if ($letterhead['logo'] ?? null)<div style="width:78px"></div>@endif
            </div>
        @endif
    </div>
@endif
<h1 class="doc-agreement-title">{{ $record->title ?: $tr('सम्झौतापत्र', 'Agreement') }}</h1>
<div class="doc-metadata"><div>@if ($record->reference){{ $tr('सम्झौता नं.: ', 'Agreement No.: ') }}{{ $record->reference }}@endif</div><div>{{ $tr('मिति: ', 'Date: ') }}{{ $day($record->date) }}</div></div>
<div class="doc-parties">{!! $party('first') !!}{!! $party('second') !!}</div>
<div class="doc-text doc-body">{{ $record->body ?: '................' }}</div>
<p><strong>{{ $tr('सम्झौताको अवधि: ', 'Agreement period: ') }}</strong>{{ $day($record->start_date) }} — {{ $day($record->end_date) }}</p>
<h2 class="doc-subject" style="font-size:17px">{{ $tr('सर्तहरू', 'Terms') }}</h2>
<ol class="doc-clauses">@foreach ($terms as $term)<li>{{ $term }}</li>@endforeach</ol>
@if ((float) $record->amount > 0)<p><strong>{{ $tr('सम्झौता रकम: ', 'Agreement amount: ') }}</strong>{{ $tr('रु. ', 'Rs. ') }}{{ number_format($record->amount, 2) }}</p>@endif
@if (filled($d['payment_terms'] ?? null))<p><strong>{{ $tr('भुक्तानीका सर्त:', 'Payment terms:') }}</strong><br><span style="white-space:pre-wrap">{{ $d['payment_terms'] }}</span></p>@endif
<div class="doc-signatures"><div><div class="doc-sign-space"></div>{!! $party('first') !!}</div><div><div class="doc-sign-space"></div>{!! $party('second') !!}</div></div>
@if (filled($d['witness_one'] ?? null) || filled($d['witness_two'] ?? null))
    <div class="doc-parties"><div>{{ $tr('साक्षी / रोहबर: ', 'Witness: ') }}{{ $d['witness_one'] ?? '' }}<div class="doc-sign-space"></div></div><div>{{ $tr('साक्षी / रोहबर: ', 'Witness: ') }}{{ $d['witness_two'] ?? '' }}<div class="doc-sign-space"></div></div></div>
@endif
@if (($d['show_letterhead'] ?? false) && ($letterhead['footer'] ?? null))<footer class="doc-footer">{{ $letterhead['footer'] }}</footer>@endif
