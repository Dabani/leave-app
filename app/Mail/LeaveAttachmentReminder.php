<?php

namespace App\Mail;

use App\Models\LeaveRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class LeaveAttachmentReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public LeaveRequest $leave, public bool $forHr = false)
    {
    }

    public function build()
    {
        return $this->subject('Reminder: medical certificate pending')
            ->view('emails.leave.attachment-reminder');
    }
}
