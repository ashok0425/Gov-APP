<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Accounts\Concerns\GuardsAccounts;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\MemberCard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Member management (सदस्य व्यवस्थापन) in the Nepal Connect design:
 * registration and renewal, a photo taken or picked and cropped in the
 * browser, ID cards for one member or many, and the card design (super
 * admin section). Members post nothing to the books.
 */
class MemberController extends Controller
{
    use GuardsAccounts;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->permissionGroup = 'members';
            $this->needs('members');

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $this->allow('view');
        $user = Auth::user();

        return view('accounts.members.index', [
            'records' => Member::latest('joined_on')->latest('id')->get()->map(fn ($m) => $this->data($m))->values(),
            'card' => MemberCard::current()->design(),
            // A decision or agreement the registration rests on (आवश्यक भए निर्णय वा सम्झौता जोड्नुहोस्).
            'decisions' => \App\Models\Office::uses('minutes')
                ? \App\Models\Minute::orderByDesc('date')->orderByDesc('id')->get(['id', 'number', 'title', 'date'])
                    ->map(fn ($m) => ['id' => $m->id, 'label' => trim(($m->number ? $m->number.' · ' : '').$m->title.($m->date ? ' · '.bs_date($m->date) : ''))])->values()
                : null,
            'agreements' => \App\Models\Office::uses('agreements')
                ? \App\Models\OfficeRecord::ofModule('agreements')->latest('date')->get(['id', 'title', 'reference'])
                    ->map(fn ($r) => ['id' => $r->id, 'label' => trim(($r->reference ? $r->reference.' · ' : '').$r->title)])->values()
                : null,
            'can' => [
                'create' => $user->can('members:create'), 'edit' => $user->can('members:edit'),
                'delete' => $user->can('members:delete'), 'settings' => $user->isSuperAdmin() && $user->can('members:settings'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('create');
        $member = new Member(['created_by' => Auth::id()]);
        $this->save($request, $member);
        // The draft it was finished from is done with.
        \App\Models\OfficeDraft::mine('members')->whereKey($request->input('draft_id'))->delete();

        return $this->back(__(':name saved', ['name' => $member->name]), $request->input('after') === 'new');
    }

    public function update(Request $request, Member $member)
    {
        $this->allow('edit');
        $this->save($request, $member);

        return $this->back(__(':name saved', ['name' => $member->name]));
    }

    public function destroy(Member $member)
    {
        $this->allow('delete');
        $member->delete();

        return $this->back(__(':name deleted', ['name' => $member->name]));
    }

    /** The ID card design: texts, positions and fields as JSON, the background and signature as pictures. */
    public function card(Request $request)
    {
        $this->allow('settings');
        // The ID card design is the super admin's, as the business and bill settings.
        abort_unless(Auth::user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'settings' => 'required|json|max:20000',
            'background' => 'nullable|image|max:4096',
            'signature' => 'nullable|image|max:2048',
            'remove_background' => 'nullable|boolean',
            'remove_signature' => 'nullable|boolean',
        ]);

        // Only the settings the design knows, numbers kept as numbers.
        $given = json_decode($data['settings'], true) ?: [];
        $settings = [];
        foreach (MemberCard::DEFAULTS as $key => $default) {
            if (! array_key_exists($key, $given)) {
                continue;
            }
            $settings[$key] = match (true) {
                $key === 'fields' => collect(is_array($given[$key]) ? $given[$key] : [])->take(12)->map(fn ($f) => [
                    'key' => in_array($f['key'] ?? '', MemberCard::MEMBER_FIELDS, true) || preg_match('/^custom_[a-z0-9]{1,20}$/', $f['key'] ?? '') ? $f['key'] : null,
                    'label' => Str::limit(trim((string) ($f['label'] ?? '')), 40, ''),
                    'showLabel' => ($f['showLabel'] ?? true) !== false,
                ])->filter(fn ($f) => $f['key'])->values()->all(),
                is_numeric($default) => max(-100, min(100, (float) $given[$key])),
                default => Str::limit((string) $given[$key], 120, ''),
            };
        }

        $card = MemberCard::current();
        $card->settings = $settings;
        foreach (['background', 'signature'] as $picture) {
            if ($request->boolean("remove_{$picture}") || $request->hasFile($picture)) {
                $card->{$picture} && Storage::disk('public')->delete($card->{$picture});
                $card->{$picture} = $request->hasFile($picture) ? $request->file($picture)->store('uploads/member-cards', 'public') : null;
            }
        }
        $card->save();

        return $this->back(__('ID card settings saved'));
    }

    // ------------------------------------------------------------------

    protected function save(Request $request, Member $member)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'membership_no' => 'required|string|max:60',
            // A new registration is dated today, as the reference has it; an edit may correct the date.
            'joined_on' => array_merge(['required', 'date'], $member->exists ? [] : ['date_equals:'.today()->toDateString()]),
            'phone' => 'nullable|string|max:40',
            'address' => 'nullable|string|max:255',
            'valid_until' => 'nullable|date|after_or_equal:joined_on',
            'status' => ['required', Rule::in(array_keys(Member::STATUSES))],
            'description' => 'nullable|string|max:5000',
            // The cropped photo, as the browser drew it.
            'photo' => 'nullable|string|max:3000000',
            'remove_photo' => 'nullable|boolean',
            'extra' => 'nullable|array|max:12',
            'extra.*' => 'nullable|string|max:120',
            'minute_id' => ['nullable', $this->ours('minutes')],
            'agreement_id' => ['nullable', $this->ours('office_records')],
            'ref_note' => 'nullable|string|max:255',
        ], ['joined_on.date_equals' => 'नयाँ दर्ता वा कारोबारको मिति आजकै राख्नुहोस्। / Keep the date of a new registration as today.']);

        $taken = Member::where('membership_no', trim($data['membership_no']))->when($member->exists, fn ($q) => $q->whereKeyNot($member->id))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['membership_no' => __('This membership number is already given to another member.')]);
        }

        $member->fill(collect($data)->except(['photo', 'remove_photo'])->all());
        $member->membership_no = trim($data['membership_no']);
        $member->extra = collect($data['extra'] ?? [])->filter(fn ($v, $k) => preg_match('/^custom_[a-z0-9]{1,20}$/', $k) && $v !== null && $v !== '')->all();

        if (! empty($data['photo'])) {
            if (! preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $data['photo'], $m) || ! ($bytes = base64_decode($m[2], true)) || ! @getimagesizefromstring($bytes)) {
                throw ValidationException::withMessages(['photo' => __('The photo could not be read. Use a JPG or PNG.')]);
            }
            $member->photo && Storage::disk('public')->delete($member->photo);
            $path = 'uploads/members/'.Str::random(32).'.'.($m[1] === 'jpeg' ? 'jpg' : $m[1]);
            Storage::disk('public')->put($path, $bytes);
            $member->photo = $path;
        } elseif ($request->boolean('remove_photo') && $member->photo) {
            Storage::disk('public')->delete($member->photo);
            $member->photo = null;
        }
        $member->save();
    }

    protected function back($message, $new = false)
    {
        return redirect()->route('accounts.members.index', $new ? ['new' => 1] : [])->with(['alert-type' => 'success', 'message' => $message]);
    }

    protected function data(Member $m)
    {
        return [
            'id' => $m->id, 'membershipNo' => $m->membership_no, 'name' => $m->name,
            'date' => $m->joined_on?->toDateString(), 'joined' => $m->joined_on ? bs_date($m->joined_on) : '',
            'phone' => $m->phone, 'address' => $m->address,
            'valid_until' => $m->valid_until?->toDateString(), 'endDate' => $m->valid_until ? bs_date($m->valid_until) : '',
            'expired' => $m->valid_until && $m->valid_until->lt(today()),
            'status' => $m->status, 'description' => $m->description, 'extra' => (object) ($m->extra ?? []),
            'minute_id' => $m->minute_id, 'agreement_id' => $m->agreement_id, 'ref_note' => $m->ref_note,
            'decision' => $m->minute_id ? optional(\App\Models\Minute::find($m->minute_id), fn ($x) => trim($x->number.' · '.$x->title)) : null,
            'agreement' => $m->agreement_id ? \App\Models\OfficeRecord::find($m->agreement_id)?->title : null,
            'photo' => $m->photo ? asset('storage/'.$m->photo) : '',
            'update' => route('accounts.members.update', $m), 'destroy' => route('accounts.members.destroy', $m),
        ];
    }
}
