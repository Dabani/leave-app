<?php

namespace App\Console\Commands;

use App\Mail\LeaveAttachmentReminder;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class RemindPendingAttachments extends Command
{
    protected $signature = 'leave:remind-attachments';
    protected $description = 'Remind employees (and HR) of sick leave whose medical certificate is still missing';

    public function handle(): int
    {
        $threshold = now()->subDays(config('leave.attachment_reminder_days'))->startOfDay();
        $hr = User::where('role', 'hr')->pluck('email')->all();
        $sent = 0;

        LeaveRequest::with('employee.user')
            ->where('leave_type', 'Sick Leave')
            ->whereIn('status', [LeaveRequest::STATUS_PENDING, LeaveRequest::STATUS_APPROVED])
            ->where(fn ($q) => $q->whereNull('medical_certificate')->orWhere('medical_certificate', ''))
            ->whereDate('leave_from', '<=', $threshold)
            ->each(function (LeaveRequest $leave) use ($hr, &$sent) {
                if ($email = $leave->employee?->user?->email) {
                    Mail::to($email)->send(new LeaveAttachmentReminder($leave));
                    $sent++;
                }
                foreach ($hr as $address) {
                    Mail::to($address)->send(new LeaveAttachmentReminder($leave, true));
                }
            });

        $this->info("{$sent} reminder(s) sent.");

        return self::SUCCESS;
    }
}
