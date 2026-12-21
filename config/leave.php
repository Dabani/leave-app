<?php

return [
    /*
    | Sick leave: days after the first leave day before the employee (and HR) are reminded
    | that the medical certificate is still missing.
    */
    'attachment_reminder_days' => (int) env('LEAVE_ATTACHMENT_REMINDER_DAYS', 3),

    /*
    | Backdated (retroactive) leave. Employees may file for dates up to this many days in
    | the past; HR/admin may record leave on behalf of an employee up to the HR limit.
    */
    'backdate_max_days'    => (int) env('LEAVE_BACKDATE_MAX_DAYS', 14),
    'backdate_hr_max_days' => (int) env('LEAVE_BACKDATE_HR_MAX_DAYS', 365),

    /* Time zone used by the scheduler for reports and reminders (Kigali). */
    'schedule_timezone' => env('LEAVE_SCHEDULE_TIMEZONE', 'Africa/Kigali'),
];
