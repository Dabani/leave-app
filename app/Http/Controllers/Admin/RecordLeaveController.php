<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\LeaveRequestApproved;
use App\Models\Employee;
use App\Models\LeaveComment;
use App\Models\LeaveRequest;
use App\Services\LeaveAttachmentService;
use App\Services\LeaveBalanceService;
use App\Services\LeaveValidationService;
use App\Services\LeaveWindowService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * HR / admin record leave on behalf of an employee: typically a past absence that was
 * never filed (backdated), optionally already approved.
 */
class RecordLeaveController extends Controller
{
    public function create()
    {
        $employees = Employee::with('user')
            ->where('status', 'active')
            ->whereHas('user')
            ->get()
            ->sortBy(fn ($e) => $e->user->name)
            ->values();

        return view('admin.record-leave', [
            'employees' => $employees,
            'maxDaysBack' => config('leave.backdate_hr_max_days'),
        ]);
    }

    public function store(
        Request $request,
        LeaveValidationService $rules,
        LeaveWindowService $window,
        LeaveBalanceService $balances,
        LeaveAttachmentService $attachments,
    ) {
        $data = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'leave_type'  => 'required|in:Casual Leave,Sick Leave,Emergency Leave,Study Leave,Maternity Leave,Paternity Leave,Annual Leave,Without Pay',
            'leave_from'  => 'required|date',
            'leave_to'    => 'required|date|after_or_equal:leave_from',
            'reason'      => 'required|string|min:10|max:1000',
            'approve'     => 'nullable|boolean',
            'medical_certificate' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:2048',
            'supporting_document' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:2048',
        ]);

        $user     = $request->user();
        $employee = Employee::with('user')->findOrFail($data['employee_id']);

        if ($employee->user_id === $user->id) {
            return back()->withInput()->withErrors(['employee_id' => 'You cannot record leave for yourself. Please file your own application.']);
        }

        $from = Carbon::parse($data['leave_from']);
        $to   = Carbon::parse($data['leave_to']);

        $errors = array_merge(
            $window->backdatingErrors($data['leave_type'], $from, $data['reason'], byHr: true),
            $window->overlapErrors($employee, $from, $to),
        );

        $result = $rules->validateLeaveRequest($employee, [
            'leave_type' => $data['leave_type'],
            'leave_from' => $data['leave_from'],
            'leave_to'   => $data['leave_to'],
            'medical_certificate' => $request->hasFile('medical_certificate') ? 'x' : null,
            'supporting_document' => $request->hasFile('supporting_document') ? 'x' : null,
            'is_first_attempt' => true,
        ]);
        if (!$result['valid']) {
            $errors = array_merge($errors, $result['errors']);
        }
        if ($data['leave_type'] === 'Study Leave' && !$request->hasFile('supporting_document')) {
            $errors[] = 'A supporting document is required for study leave.';
        }

        if ($errors) {
            return back()->withInput()->withErrors(['leave_validation' => $errors]);
        }

        $approve = (bool) ($data['approve'] ?? false);

        $leave = DB::transaction(function () use ($data, $user, $employee, $window, $from, $approve, $request, $attachments, $balances) {
            $payload = [
                'employee_id'     => $employee->id,
                'leave_type'      => $data['leave_type'],
                'leave_from'      => $data['leave_from'],
                'leave_to'        => $data['leave_to'],
                'reason'          => $data['reason'],
                'status'          => 'Pending',
                'is_backdated'    => $window->isBackdated($from),
                'backdate_reason' => $window->isBackdated($from) ? $data['reason'] : null,
                'recorded_by'     => $user->id,
            ];
            if ($request->hasFile('medical_certificate')) {
                $payload['medical_certificate'] = $attachments->store($request->file('medical_certificate'), 'medical');
            }
            if ($request->hasFile('supporting_document')) {
                $payload['supporting_document'] = $attachments->store($request->file('supporting_document'), 'supporting');
            }

            $leave = LeaveRequest::create($payload);

            if ($approve) {
                $leave->status = 'Approved';
                $leave->save();
                $balances->apply($leave);
            }

            LeaveComment::create([
                'leave_request_id' => $leave->id,
                'user_id'          => $user->id,
                'body'             => 'Recorded on behalf of the employee by ' . $user->name . ($approve ? ' and approved.' : '.'),
                'type'             => 'system',
                'visibility'       => 'all',
            ]);

            return $leave;
        });

        if ($approve) {
            try {
                Mail::to($employee->user->email)->send(new LeaveRequestApproved([
                    'employee_name' => $employee->user->name,
                    'leave_type'    => $leave->leave_type,
                    'leave_from'    => $leave->leave_from,
                    'leave_to'      => $leave->leave_to,
                    'reason'        => $leave->reason,
                    'duration'      => $leave->working_days_count,
                ]));
            } catch (\Throwable $e) {
                \Log::warning('Recorded-leave email failed: ' . $e->getMessage());
            }
        }

        return redirect()->route('admin.manage-leave')
            ->with('success', 'Leave recorded for ' . $employee->user->name . ($approve ? ' (approved).' : ' (pending approval).'));
    }
}
