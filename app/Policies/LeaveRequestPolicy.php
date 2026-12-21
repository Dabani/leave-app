<?php

namespace App\Policies;

use App\Models\LeaveRequest;
use App\Models\User;

class LeaveRequestPolicy
{
    /** Can the user assess (approve/reject at assessment stage)? */
    public function assess(User $user, LeaveRequest $leaveRequest): bool
    {
        return $user->canAssess($leaveRequest);
    }

    /** Can the user post a comment? */
    public function comment(User $user, LeaveRequest $leaveRequest): bool
    {
        if ($user->isStaff()) return true;

        // Assessor can comment on their department's requests
        if ($user->isAssessor()) {
            return $leaveRequest->employee?->department === $user->heads_department;
        }

        // Managing partner can comment on HOD requests
        if ($user->isManagingPartner()) {
            return in_array($leaveRequest->employee?->user?->role, ['assessor', 'managing_partner', 'admin', 'hr']);
        }

        // Employee can comment on their own request
        return $leaveRequest->employee?->user_id === $user->id;
    }

    /**
     * Delete (archive) an application. Authority follows the approval chain:
     *  - admin / HR            : any application except their own approved ones
     *  - managing partner      : applications of HODs, HR and admin
     *  - HOD                   : applications of regular employees in their department
     *  - employee              : only their own *pending* application (cancel)
     */
    public function archive(User $user, LeaveRequest $leaveRequest): bool
    {
        $ownerUser = $leaveRequest->employee?->user;
        $isOwn     = $ownerUser?->id === $user->id;
        $pending   = $leaveRequest->status === LeaveRequest::STATUS_PENDING;

        if ($isOwn) {
            return $pending;
        }

        if ($user->isStaff()) return true;

        if ($user->isManagingPartner()) {
            return in_array($ownerUser?->role, ['assessor', 'admin', 'hr'], true);
        }

        if ($user->isAssessor()) {
            return $ownerUser?->role === 'user'
                && $leaveRequest->employee?->department === $user->heads_department;
        }

        return false;
    }

    /** Only admin / HR bring deleted applications back. */
    public function restore(User $user, LeaveRequest $leaveRequest): bool
    {
        return $user->isStaff();
    }

    /** Can the user see this request? */
    public function view(User $user, LeaveRequest $leaveRequest): bool
    {
        if ($user->isStaff() || $user->isManagingPartner()) return true;

        if ($user->isAssessor()) {
            return $leaveRequest->employee?->department === $user->heads_department;
        }

        return $leaveRequest->employee?->user_id === $user->id;
    }
}
