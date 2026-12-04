<?php

namespace App\Support\Accounts;

use App\Models\ApprovalRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * स्वीकृति अनुरोध — the reference's NCAccess for the office modules (members,
 * staff, assets, advances, audit, document writing, planning). An action
 * that needs review — anything but create and attendance (and evidence for
 * advances / audit), or an edit of a record already posted, approved or
 * resolved — is filed as a request (APR-00001…) instead of running, unless
 * the user may approve that module (they post directly).
 *
 * In a controller that implements ReplaysApprovals:
 *
 *     $done = Approvals::submit('advances', 'settle', $advance, $data, $this);
 *     return back()->with(Approvals::flash($done, __('Settled')));
 *
 * Approving the request later (ApprovalRequestController::decide) calls
 * $controller->replayApproval('settle', $advance, $data) — only if the
 * record still matches what it was when the request was filed.
 */
class Approvals
{
    /** Action names shown when the controller gives none: [ne, en]. */
    public const ACTIONS = [
        'create' => ['नयाँ दर्ता', 'New record'],
        'update' => ['विवरण सच्याउने', 'Edit details'],
        'settle' => ['फर्छ्योट गर्ने', 'Settle'],
        'evidence' => ['बिल / प्रमाण बुझाउने', 'Submit evidence'],
        'approve' => ['स्वीकृत गर्ने', 'Approve'],
        'resolve' => ['फर्छ्योट / समाधान', 'Resolve'],
        'cancel' => ['रद्द गर्ने', 'Cancel'],
        'delete' => ['हटाउने', 'Delete'],
        'payroll' => ['तलब हिसाब', 'Payroll'],
        'dispose' => ['लिलाम / मिन्हा', 'Dispose'],
        'transfer' => ['हस्तान्तरण', 'Transfer'],
    ];

    /** Does this action wait for review? (NCAccess officeNeedsReview) */
    public static function needsReview(string $module, string $action, bool $posted = false): bool
    {
        if (in_array($action, ['create', 'attendance'], true)) {
            return false;
        }
        if ($action === 'evidence' && in_array($module, ['advances', 'registers', 'audit'], true)) {
            return false;
        }

        return $action === 'update' ? $posted : true;
    }

    /** May the signed-in user decide this module's requests (and so post directly)? */
    public static function canApprove(string $module): bool
    {
        return (bool) Auth::user()?->can("{$module}:approve");
    }

    /**
     * Run the action now, or file it for approval.
     *
     * @param  bool|null  $review  null: Approvals::needsReview($module, $action, $posted)
     * @param  array|null  $label  [ne, en] for the action, when not in ACTIONS
     * @return array{done: bool, request: ?ApprovalRequest, result: mixed}
     */
    public static function submit(string $module, string $action, Model $record, array $payload, ReplaysApprovals $handler, ?bool $review = null, bool $posted = false, ?array $label = null, ?string $reason = null): array
    {
        $review ??= static::needsReview($module, $action, $posted);

        if (! $review || static::canApprove($module)) {
            return ['done' => true, 'request' => null, 'result' => $handler->replayApproval($action, $record, $payload)];
        }

        return ['done' => false, 'request' => static::file($module, $action, $record, $payload, $handler, $label, $reason), 'result' => null];
    }

    /** File the request. The same request already pending is refused. */
    public static function file(string $module, string $action, Model $record, array $payload, ReplaysApprovals $handler, ?array $label = null, ?string $reason = null): ApprovalRequest
    {
        $payload = static::clean($payload);
        $duplicate = ApprovalRequest::pending()->where('module', $module)->where('action', $action)
            ->where('record_type', $record->getMorphClass())->where('record_id', $record->getKey())->get()
            ->contains(fn ($r) => static::clean($r->payload ?? []) == $payload);
        if ($duplicate) {
            throw ValidationException::withMessages(['approval' => 'यही अनुरोध पहिले नै पठाइएको छ। / This request is already pending.']);
        }

        return DB::transaction(function () use ($module, $action, $record, $payload, $handler, $label, $reason) {
            $last = ApprovalRequest::lockForUpdate()->pluck('number')->map(fn ($n) => (int) substr($n, 4))->max() ?? 0;

            return ApprovalRequest::create([
                'number' => 'APR-'.str_pad($last + 1, 5, '0', STR_PAD_LEFT),
                'module' => $module, 'action' => $action, 'action_label' => $label ?? (static::ACTIONS[$action] ?? null),
                'record_type' => $record->getMorphClass(), 'record_id' => $record->getKey(), 'record_label' => static::label($record),
                'payload' => $payload, 'handler' => get_class($handler), 'source_hash' => static::fingerprint($record),
                'status' => 'pending', 'reason' => $reason ?? ($payload['reason'] ?? null), 'requested_by' => Auth::id(),
            ]);
        });
    }

    /**
     * Approve (replaying the action) or reject. A note is required; one's
     * own request is not decided by oneself; a record changed since the
     * request is not approved.
     */
    public static function decide(ApprovalRequest $request, bool $accept, string $note): ApprovalRequest
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['approval' => 'अनुरोधको अवस्था बदलिएको छ। / Request state changed.']);
        }
        abort_unless(static::canApprove($request->module), 403);
        if ((int) $request->requested_by === (int) Auth::id()) {
            throw ValidationException::withMessages(['approval' => 'आफ्नै अनुरोध आफैँ स्वीकृत गर्न मिल्दैन। / Self approval is not allowed.']);
        }
        if (trim($note) === '') {
            throw ValidationException::withMessages(['note' => 'निर्णय टिप्पणी लेख्नुहोस्। / Enter a decision note.']);
        }

        return DB::transaction(function () use ($request, $accept, $note) {
            if ($accept) {
                $record = static::record($request);
                if (! $record || static::fingerprint($record) !== $request->source_hash) {
                    throw ValidationException::withMessages(['approval' => 'मूल विवरण बदलिएको छ। पुरानो अनुरोध अस्वीकार गरी नयाँ अनुरोध पठाउनुहोस्। / Source data changed; reject and submit a fresh request.']);
                }
                $handler = app($request->handler);
                abort_unless($handler instanceof ReplaysApprovals, 500);
                $handler->replayApproval($request->action, $record, $request->payload ?? []);
            }
            $request->update(['status' => $accept ? 'approved' : 'rejected', 'note' => $note, 'decided_by' => Auth::id(), 'decided_at' => now()]);

            return $request;
        });
    }

    /** The record as it is now (null when gone). */
    public static function record(ApprovalRequest $request): ?Model
    {
        $class = \Illuminate\Database\Eloquent\Relations\Relation::getMorphedModel($request->record_type) ?? $request->record_type;

        return class_exists($class) ? $class::find($request->record_id) : null;
    }

    /** What the record looks like: its own approvalFingerprint(), else its columns. */
    public static function fingerprint(Model $record): string
    {
        $state = method_exists($record, 'approvalFingerprint') ? $record->approvalFingerprint() : $record->fresh()?->getAttributes();

        return hash('sha256', json_encode($state));
    }

    /** The flash message after submit(): saved, or sent for approval. */
    public static function flash(array $outcome, string $done): array
    {
        return $outcome['done']
            ? ['alert-type' => 'success', 'message' => $done]
            : ['alert-type' => 'info', 'message' => __('स्वीकृतिका लागि अनुरोध पठाइयो (:n)। अनुमति भएको खाताले छुट्टै समीक्षा गर्छ। / Sent for approval (:n). An authorised account reviews it separately.', ['n' => $outcome['request']->number])];
    }

    /** The module's requests for the approval-requests partial, newest first. */
    public static function forModule(string $module, int $limit = 50): array
    {
        $me = Auth::id();
        $canApprove = static::canApprove($module);

        return ApprovalRequest::with(['requester:id,name', 'decider:id,name'])->where('module', $module)
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')->limit($limit)->get()
            ->map(fn ($r) => [
                'id' => $r->id, 'number' => $r->number, 'record' => $r->record_label, 'status' => $r->status,
                'action' => $r->action_label ?? (static::ACTIONS[$r->action] ?? [$r->action, $r->action]),
                'reason' => $r->reason, 'note' => $r->note,
                'by' => $r->requester?->name, 'at' => $r->created_at ? bs_date($r->created_at) : '',
                'decidedBy' => $r->decider?->name, 'decidedAt' => $r->decided_at ? bs_date($r->decided_at) : '',
                'canDecide' => $r->status === 'pending' && $canApprove && (int) $r->requested_by !== (int) $me,
                'decide' => route('accounts.approval-requests.decide', $r),
            ])->all();
    }

    protected static function label(Model $record): string
    {
        foreach (['auditLabel', 'approvalLabel'] as $m) {
            if (method_exists($record, $m)) {
                return (string) $record->{$m}();
            }
        }

        return (string) ($record->number ?? $record->name ?? $record->title ?? '#'.$record->getKey());
    }

    /** Uploaded files and tokens are not kept in a request. */
    protected static function clean(array $payload): array
    {
        return collect($payload)->except(['_token', '_method', 'files', 'draft_id', 'draft_module'])
            ->reject(fn ($v) => $v instanceof \Illuminate\Http\UploadedFile)->sortKeys()->all();
    }
}
