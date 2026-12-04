<?php

namespace App\Support\Accounts;

use Illuminate\Database\Eloquent\Model;

/**
 * A controller whose actions can wait for approval. Approvals calls this to
 * run the action — at once when no review is needed, or later when the
 * request is approved — with exactly the payload that was filed.
 */
interface ReplaysApprovals
{
    /**
     * Do the action. Throw a ValidationException to refuse it (the
     * approval is then rolled back and stays pending).
     *
     * @return mixed anything the caller wants back (ignored on replay)
     */
    public function replayApproval(string $action, Model $record, array $payload);
}
