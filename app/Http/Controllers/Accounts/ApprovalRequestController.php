<?php

namespace App\Http\Controllers\Accounts;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\Office;
use App\Support\Accounts\Approvals;
use App\Support\Accounts\Permissions;
use Illuminate\Http\Request;

/**
 * स्वीकृति अनुरोध: the decision on a request filed by Approvals — approved
 * (the stored action runs) or rejected, always with a note.
 */
class ApprovalRequestController extends Controller
{
    public function decide(Request $request, ApprovalRequest $approvalRequest)
    {
        // The module must still be on for the office.
        $officeModule = Permissions::GROUPS[$approvalRequest->module][1] ?? null;
        abort_if($officeModule && ! Office::uses($officeModule), 404);

        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'note' => 'nullable|string|max:1000',
        ]);
        $accept = $data['decision'] === 'approve';
        Approvals::decide($approvalRequest, $accept, (string) ($data['note'] ?? ''));

        return back()->with([
            'alert-type' => 'success',
            'message' => $accept
                ? __('अनुरोध :n स्वीकृत भयो। / Request :n approved.', ['n' => $approvalRequest->number])
                : __('अनुरोध :n अस्वीकृत भयो। / Request :n rejected.', ['n' => $approvalRequest->number]),
        ]);
    }
}
