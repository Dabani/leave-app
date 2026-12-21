<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLeaveRequestRequest;
use App\Http\Requests\UpdateLeaveRequestRequest;
use App\Mail\LeaveRequestSubmission;
use App\Services\LeaveValidationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class LeaveRequestController extends Controller
{
    protected $validationService;

    public function __construct(LeaveValidationService $validationService)
    {
        $this->validationService = $validationService;
    }

    /**
     * Resolve the authenticated user's employee record or fail with a clean
     * 404 instead of a "call to a member function on null" 500 error
     * (admins / newly registered users have no employee record).
     */
    protected function currentEmployee(): \App\Models\Employee
    {
        $employee = auth()->user()?->employee;
        abort_if(!$employee, 404, 'Employee record not found. Please contact the administrator.');

        return $employee;
    }

    /** Leave request detail page (route leave-request.show had no controller method => 500). */
    public function show(string $id)
    {
        $leaveRequest = \App\Models\LeaveRequest::with(['employee.user', 'comments.user', 'assessor', 'mpReviewer', 'recorder'])
            ->findOrFail($id);

        $this->authorize('view', $leaveRequest);

        return view('user.leave-request.show', compact('leaveRequest'));
    }

    public function create()
    {
        $employee = auth()->user()->employee;

        if (!$employee) {
            return redirect()->route('dashboard')
                ->with('error', 'Employee record not found. Please contact administrator.');
        }

        // Get annual leave statistics
        $annualLeaveStats = $this->validationService->getAnnualLeaveStats($employee);

        return view('user.leave-request.create', compact('employee', 'annualLeaveStats'));
    }

    public function store(StoreLeaveRequestRequest $request)
    {
        $employee = $request->user()->employee;

        if (!$employee) {
            return redirect()->route('dashboard')
                ->with('error', 'Employee record not found.');
        }

        $data = $request->validated();

        // leave_requests.reason is NOT NULL in the live schema, while the form
        // allows it to be empty (ConvertEmptyStringsToNull turns '' into null).
        $data['reason'] = $data['reason'] ?? '';

        $isBackdated = app(\App\Services\LeaveWindowService::class)->isBackdated(\Carbon\Carbon::parse($data['leave_from']));
        $data['is_backdated']    = $isBackdated;
        $data['backdate_reason'] = $isBackdated ? $data['reason'] : null;

        // Handle medical certificate upload
        if ($request->hasFile('medical_certificate')) {
            $path = app(\App\Services\LeaveAttachmentService::class)->store($request->file('medical_certificate'), 'medical');
            $data['medical_certificate'] = $path;
        }

        // Handle supporting document upload for study leave
        if ($request->hasFile('supporting_document')) {
            $path = app(\App\Services\LeaveAttachmentService::class)->store($request->file('supporting_document'), 'supporting');
            $data['supporting_document'] = $path;
        }

        // Calculate working days
        $leaveFrom = \Carbon\Carbon::parse($data['leave_from']);
        $leaveTo = \Carbon\Carbon::parse($data['leave_to']);
        
        $data['working_days_count'] = $this->validationService->calculateWorkingDays($leaveFrom, $leaveTo);
        
        // Check if annual leave is outside recommended period
        if ($data['leave_type'] === 'Annual Leave') {
            $data['is_out_of_recommended_period'] = !$this->validationService->isWithinRecommendedPeriod($leaveFrom, $leaveTo);
        }

        // Auto-convert to unpaid if necessary (except maternity)
        $totalDays = $leaveFrom->diffInDays($leaveTo) + 1;
        $originalLeaveType = $data['leave_type'];
        $data['leave_type'] = $this->validationService->autoConvertLeaveType($data['leave_type'], $totalDays);

        if ($originalLeaveType !== $data['leave_type']) {
            session()->flash('warning', "Your leave request exceeds 30 days and has been automatically converted to 'Leave Without Pay'.");
        }

        // Ensure status is set to pending
        $data['status'] = 'Pending';

        // Create leave request
        $leaveRequest = $employee->leaveRequests()->create($data);

        // Track pre-annual emergency leave on the employee record
        if (!empty($data['is_pre_annual_emergency'])) {
            $employee->pre_annual_emergency_leave =
                ($employee->pre_annual_emergency_leave ?? 0) + $data['working_days_count'];
            $employee->save();
        }

        // Send email notification
        try {
            $mailData = [
                'employee_name' => $employee->user->name,
                'leave_from' => $data['leave_from'],
                'leave_to' => $data['leave_to'],
                'leave_type' => $data['leave_type'],
                'reason' => $data['reason'] ?? '',
                'working_days' => $data['working_days_count'],
            ];

            Mail::to($employee->user->email)->send(new LeaveRequestSubmission($mailData));
        } catch (\Throwable $e) {
            \Log::warning('Failed to send leave submission email: ' . $e->getMessage());
        }

        $successMessage = 'Leave request submitted successfully.';
        
        if (session()->has('leave_warnings')) {
            $warnings = session()->get('leave_warnings');
            $successMessage .= ' ' . implode(' ', $warnings);
        }

        return redirect()->route('dashboard')->with('success', $successMessage);
    }
    
    public function edit(string $id)
    {
        $employee = $this->currentEmployee();
        $leaveRequest = $employee->leaveRequests()->findOrFail($id);
        
        // Only allow editing if status is pending
        // (This includes rejected requests that were restored to pending)
        if (strtolower($leaveRequest->status) !== 'pending') {
            return redirect()->route('dashboard')
                ->with('error', 'Only pending leave requests can be edited. This request is ' . $leaveRequest->status . '.');
        }
        
        // Get annual leave statistics
        $annualLeaveStats = $this->validationService->getAnnualLeaveStats($employee);

        return view('user.leave-request.edit', compact('leaveRequest', 'employee', 'annualLeaveStats'));
    }

    public function update(UpdateLeaveRequestRequest $request, string $id)
    {
        $employee = $this->currentEmployee();
        $leaveRequest = $employee->leaveRequests()->findOrFail($id);

        // Only pending requests can be changed (edit() enforced this, update() did not)
        if (strtolower($leaveRequest->status) !== 'pending') {
            return redirect()->route('dashboard')
                ->with('error', 'Only pending leave requests can be edited.');
        }

        $data = $request->validated();
        $data['reason'] = $data['reason'] ?? '';
        $isBackdated = app(\App\Services\LeaveWindowService::class)->isBackdated(\Carbon\Carbon::parse($data['leave_from']));
        $data['is_backdated']    = $isBackdated;
        $data['backdate_reason'] = $isBackdated ? $data['reason'] : null;

        // Handle medical certificate upload
        if ($request->hasFile('medical_certificate')) {
            if ($leaveRequest->medical_certificate) {
                app(\App\Services\LeaveAttachmentService::class)->delete($leaveRequest->medical_certificate);
            }
            
            $path = app(\App\Services\LeaveAttachmentService::class)->store($request->file('medical_certificate'), 'medical');
            $data['medical_certificate'] = $path;
        }

        // Handle supporting document upload
        if ($request->hasFile('supporting_document')) {
            if ($leaveRequest->supporting_document) {
                app(\App\Services\LeaveAttachmentService::class)->delete($leaveRequest->supporting_document);
            }
            
            $path = app(\App\Services\LeaveAttachmentService::class)->store($request->file('supporting_document'), 'supporting');
            $data['supporting_document'] = $path;
        }

        // Recalculate working days
        $leaveFrom = \Carbon\Carbon::parse($data['leave_from']);
        $leaveTo = \Carbon\Carbon::parse($data['leave_to']);
        
        $data['working_days_count'] = $this->validationService->calculateWorkingDays($leaveFrom, $leaveTo);
        
        if ($data['leave_type'] === 'Annual Leave') {
            $data['is_out_of_recommended_period'] = !$this->validationService->isWithinRecommendedPeriod($leaveFrom, $leaveTo);
        }

        // Auto-convert to unpaid if necessary
        $totalDays = $leaveFrom->diffInDays($leaveTo) + 1;
        $originalLeaveType = $data['leave_type'];
        $data['leave_type'] = $this->validationService->autoConvertLeaveType($data['leave_type'], $totalDays);

        // isDirty() on a freshly loaded model is always false; fill() first so a
        // change of dates/type really resets the assessment chain.
        $leaveRequest->fill($data);
        if ($leaveRequest->isDirty(['leave_from', 'leave_to', 'leave_type'])) {
            $leaveRequest->status            = 'Pending';
            $leaveRequest->assessment_status = null;
            $leaveRequest->assessed_by       = null;
            $leaveRequest->assessed_at       = null;
            $leaveRequest->mp_status         = null;
            $leaveRequest->mp_reviewed_by    = null;
            $leaveRequest->mp_reviewed_at    = null;
        }
        $leaveRequest->save();

        $successMessage = 'Leave request updated successfully.';
        
        if ($originalLeaveType !== $data['leave_type']) {
            $successMessage .= " Your leave has been converted to 'Leave Without Pay' due to exceeding 30 days.";
        }

        return redirect()->route('dashboard')->with('success', $successMessage);
    }

    /**
     * Employee cancels their own pending request. The record is soft deleted (kept for audit);
     * attachments are kept as well. Approved/rejected requests can only be removed by staff.
     */
    public function destroy(string $id): \Illuminate\Http\RedirectResponse
    {
        $employee = $this->currentEmployee();
        $leaveRequest = $employee->leaveRequests()->findOrFail($id);

        $this->authorize('archive', $leaveRequest);

        app(\App\Services\LeaveArchiveService::class)
            ->archive($leaveRequest, auth()->user(), 'Cancelled by the employee');

        return redirect()->route('dashboard')->with('success', 'Leave request cancelled successfully.');
    }
}
