{{--
    स्वीकृति अनुरोध · N — a module's approval requests, as the reference
    shows them under the form: "APR-00001 · record · action · status", the
    decision note once decided; for someone allowed to approve (and not the
    one who asked), a "निर्णय टिप्पणी" box with स्वीकृत गर्नुहोस् /
    अस्वीकार गर्नुहोस्. Requests are filed by App\Support\Accounts\Approvals.
        @include('accounts.partials.approval-requests', ['module' => 'advances'])
    Always shown, as in the reference (· 0 with none). Optional: 'open' (start open).
--}}
@php
    $aprRows = \App\Support\Accounts\Approvals::forModule($module);
    $aprPending = collect($aprRows)->where('status', 'pending')->count();
    $aprNe = str_starts_with(app()->getLocale(), 'ne');
    $aprStatus = \App\Models\ApprovalRequest::STATUSES;
@endphp
<details class="nc-approvals nc-i18n" id="approvalRequests" @if (($open ?? false) || ($aprPending && collect($aprRows)->contains('canDecide', true))) open @endif>
    <summary><span data-ne="स्वीकृति अनुरोध" data-en="Approval requests">{{ $aprNe ? 'स्वीकृति अनुरोध' : 'Approval requests' }}</span> · {{ $aprPending }}</summary>
    <div class="inner">
        @forelse ($aprRows as $r)
            <div class="apr {{ $r['status'] }}">
                <p><strong>{{ $r['number'] }}</strong> · {{ $r['record'] }} · <span data-ne="{{ $r['action'][0] }}" data-en="{{ $r['action'][1] ?? $r['action'][0] }}">{{ $aprNe ? $r['action'][0] : ($r['action'][1] ?? $r['action'][0]) }}</span> · <span class="pill {{ $r['status'] }}" data-ne="{{ $aprStatus[$r['status']][0] }}" data-en="{{ $aprStatus[$r['status']][1] }}">{{ $aprStatus[$r['status']][$aprNe ? 0 : 1] }}</span></p>
                <p class="hint"><span data-ne="अनुरोध:" data-en="Requested:">{{ $aprNe ? 'अनुरोध:' : 'Requested:' }}</span> {{ $r['by'] }} · {{ $r['at'] }}@if ($r['reason']) · {{ $r['reason'] }}@endif</p>
                @if ($r['note'])
                    <p class="hint"><span data-ne="निर्णय:" data-en="Decision:">{{ $aprNe ? 'निर्णय:' : 'Decision:' }}</span> {{ $r['note'] }} — {{ $r['decidedBy'] }} · {{ $r['decidedAt'] }}</p>
                @endif
                @if ($r['canDecide'])
                    <form method="POST" action="{{ $r['decide'] }}" data-no-dirty>
                        @csrf
                        <textarea name="note" required maxlength="1000" aria-label="निर्णय टिप्पणी / Decision note" data-ph-ne="निर्णय टिप्पणी" data-ph-en="Decision note" placeholder="{{ $aprNe ? 'निर्णय टिप्पणी' : 'Decision note' }}"></textarea>
                        <div class="btns">
                            <button type="submit" name="decision" value="approve" class="ok" data-ne="स्वीकृत गर्नुहोस्" data-en="Approve">{{ $aprNe ? 'स्वीकृत गर्नुहोस्' : 'Approve' }}</button>
                            <button type="submit" name="decision" value="reject" data-ne="अस्वीकार गर्नुहोस्" data-en="Reject">{{ $aprNe ? 'अस्वीकार गर्नुहोस्' : 'Reject' }}</button>
                        </div>
                    </form>
                @endif
            </div>
        @empty
            <p class="hint" data-ne="अनुरोध छैन।" data-en="No requests.">{{ $aprNe ? 'अनुरोध छैन।' : 'No requests.' }}</p>
        @endforelse
    </div>
</details>
