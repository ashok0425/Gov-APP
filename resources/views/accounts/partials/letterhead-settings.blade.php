{{--
    सुपर एडमिन — लेटरहेड सेटिङ, as in the reference: the open office's
    letterhead (name, address, contact, email, footer, logo, designed
    letterhead image) on the Documents and Document writing pages. Only the
    super admin sees it. Words follow data-ne / data-en like the page's own.
--}}
@if (Auth::user()?->isSuperAdmin() && \App\Models\Office::currentId())
@php $lh = \App\Http\Controllers\Accounts\OfficeRecordController::letterhead(); @endphp
<details class="rec-fold lh-settings" id="letterheadSettings" style="border:1px solid #eadde3;border-radius:14px;background:#fff;margin:0 0 16px">
    <summary style="cursor:pointer;padding:14px 20px;font-weight:800;color:#641920" data-ne="सुपर एडमिन — लेटरहेड सेटिङ" data-en="Super Admin — letterhead">सुपर एडमिन — लेटरहेड सेटिङ</summary>
    <form method="POST" action="{{ route('accounts.letterhead.update') }}" enctype="multipart/form-data" style="padding:4px 20px 18px;display:grid;gap:10px">
        @csrf
        @foreach ([['organization', 'संस्थाको नाम', 'Organization'], ['address', 'ठेगाना', 'Address'], ['phone', 'सम्पर्क', 'Contact'], ['email', 'इमेल', 'Email'], ['footer', 'फुटर', 'Footer']] as [$key, $lne, $len])
            <label style="display:grid;gap:4px;font-weight:700"><span data-ne="{{ $lne }}" data-en="{{ $len }}">{{ $lne }}</span><input name="{{ $key }}" value="{{ $lh[$key] ?? '' }}" maxlength="{{ $key === 'footer' ? 500 : 255 }}" @if ($key === 'email') type="email" @endif></label>
        @endforeach
        <label style="display:grid;gap:4px;font-weight:700"><span data-ne="लोगो — PNG/JPG/WebP" data-en="Logo — PNG/JPG/WebP">लोगो — PNG/JPG/WebP</span><input type="file" name="logo" accept="image/png,image/jpeg,image/webp">
            @if ($lh['logo'] ?? null)<span style="font-weight:400"><img src="{{ $lh['logo'] }}" alt="" style="height:40px;vertical-align:middle"> <label style="display:inline"><input type="checkbox" name="remove_logo" value="1" style="width:auto;min-height:0"> <span data-ne="हटाउने" data-en="Remove">हटाउने</span></label></span>@endif</label>
        <label style="display:grid;gap:4px;font-weight:700"><span data-ne="तयार लेटरहेड — PNG/JPG/WebP" data-en="Designed letterhead — PNG/JPG/WebP">तयार लेटरहेड — PNG/JPG/WebP</span><input type="file" name="header_image" accept="image/png,image/jpeg,image/webp">
            @if ($lh['headerImage'] ?? null)<span style="font-weight:400"><img src="{{ $lh['headerImage'] }}" alt="" style="height:40px;vertical-align:middle"> <label style="display:inline"><input type="checkbox" name="remove_header_image" value="1" style="width:auto;min-height:0"> <span data-ne="हटाउने" data-en="Remove">हटाउने</span></label></span>@endif</label>
        <p class="field-hint" data-ne="तयार लेटरहेड राखेमा नाम/ठेगानाको सट्टा त्यही छापिन्छ। तस्बिर ८०० KB भित्र राख्नुहोस्।" data-en="A designed letterhead prints in place of the name and address. Keep images under 800 KB.">तयार लेटरहेड राखेमा नाम/ठेगानाको सट्टा त्यही छापिन्छ। तस्बिर ८०० KB भित्र राख्नुहोस्।</p>
        <button type="submit" class="primary" style="min-height:46px;border-radius:9px;background:#7d0d29;border:1px solid #7d0d29;color:#fff;font-weight:700" data-ne="सेटिङ सुरक्षित गर्नुहोस्" data-en="Save settings">सेटिङ सुरक्षित गर्नुहोस्</button>
    </form>
</details>
@endif
