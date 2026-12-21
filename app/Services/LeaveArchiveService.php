<?php

namespace App\Services;

use App\Models\LeaveComment;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Soft deletion ("archiving") of leave applications. Hard deletion is
 * prohibited (see LeaveRequest::booted) so every wrongly filed application stays
 * traceable: who removed it, when and why.
 */
class LeaveArchiveService
{
    public function __construct(private LeaveBalanceService $balances)
    {
    }

    public function archive(LeaveRequest $leave, User $by, string $reason): void
    {
        DB::transaction(function () use ($leave, $by, $reason) {
            if ($leave->status === LeaveRequest::STATUS_APPROVED) {
                $this->balances->reverse($leave);
            }

            $leave->deleted_by       = $by->id;
            $leave->deletion_reason  = $reason;
            $leave->save();
            $leave->delete();

            LeaveComment::create([
                'leave_request_id' => $leave->id,
                'user_id'          => $by->id,
                'body'             => 'Application deleted: ' . $reason,
                'type'             => 'system',
                'visibility'       => 'all',
            ]);
        });
    }

    public function restore(LeaveRequest $leave, User $by): void
    {
        DB::transaction(function () use ($leave, $by) {
            $leave->restore();

            if ($leave->status === LeaveRequest::STATUS_APPROVED) {
                $this->balances->apply($leave);
            }

            $leave->deleted_by      = null;
            $leave->deletion_reason = null;
            $leave->save();

            LeaveComment::create([
                'leave_request_id' => $leave->id,
                'user_id'          => $by->id,
                'body'             => 'Application restored from the deleted list.',
                'type'             => 'system',
                'visibility'       => 'all',
            ]);
        });
    }
}
