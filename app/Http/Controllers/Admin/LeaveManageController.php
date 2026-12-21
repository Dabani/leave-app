<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\LeaveRequestApproved;
use App\Mail\LeaveRequestRejected;
use App\Models\Department;
use App\Mail\LeaveAdminNotification;
use App\Models\LeaveRequest;
use App\Services\LeaveValidationService;
use Carbon\Carbon;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class LeaveManageController extends Controller
{
    protected $validationService;

    public function __construct(LeaveValidationService $validationService)
    {
        $this->validationService = $validationService;
    }

    public function index(Request $request): View|Application|Factory|\Illuminate\Contracts\Foundation\Application
    {
        $departmentFilter = $request->get('department');
        $yearFilter = $request->get('year', date('Y'));
        $search = $request->input('search');
    
        // NEW: Date range filters
        $dateFrom = $request->input('date_from');
        $dateTo = $request->input('date_to');
    
        // Base query with common filters
        $baseQuery = LeaveRequest::with('employee.user')
        ->when($departmentFilter, function($q) use ($departmentFilter) {
            $q->whereHas('employee', function($q2) use ($departmentFilter) {
                $q2->where('department', $departmentFilter);
            });
        })
        ->when($yearFilter && !$dateFrom && !$dateTo, function($q) use ($yearFilter) {
            // Use year filter only if no specific date range provided
            $q->whereYear('leave_from', $yearFilter);
        })
        ->when($dateFrom, function($q) use ($dateFrom) {
            // Filter by start date
            $q->where('leave_from', '>=', $dateFrom);
        })
        ->when($dateTo, function($q) use ($dateTo) {
            // Filter by end date
            $q->where('leave_to', '<=', $dateTo);
        });
    
        // Pending Leave Requests
        $pendingLeaveRequests = (clone $baseQuery)
            ->where('status', 'Pending')
            ->when($search, function($q) use ($search) {
                $q->where(function($query) use ($search) {
                    $query->whereHas('employee.user', function($q2) use ($search) {
                        $q2->where('name', 'like', "%{$search}%")
                           ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhere('leave_type', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%");
                    
                    // Also search in employee department
                    $query->orWhereHas('employee', function($q2) use ($search) {
                        $q2->where('department', 'like', "%{$search}%");
                    });
                });
            })
            ->latest()
            ->paginate(10, ['*'], 'pending_page')
            ->appends([
                'search' => $search, 
                'department' => $departmentFilter, 
                'year' => $yearFilter, 
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'approved_page' => request('approved_page'), 
                'rejected_page' => request('rejected_page')
            ]);
    
        // Approved Leave Requests
        $approvedLeaveRequests = (clone $baseQuery)
            ->where('status', 'Approved')
            ->when($search, function($q) use ($search) {
                $q->where(function($query) use ($search) {
                    $query->whereHas('employee.user', function($q2) use ($search) {
                        $q2->where('name', 'like', "%{$search}%")
                           ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhere('leave_type', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%");
                    
                    $query->orWhereHas('employee', function($q2) use ($search) {
                        $q2->where('department', 'like', "%{$search}%");
                    });
                });
            })
            ->latest()
            ->paginate(10, ['*'], 'approved_page')
            ->appends(['search' => $search, 'department' => $departmentFilter, 'year' => $yearFilter, 'pending_page' => request('pending_page'), 'rejected_page' => request('rejected_page')]);
    
        // Rejected Leave Requests
        $rejectedLeaveRequests = (clone $baseQuery)
            ->where('status', 'Rejected')
            ->when($search, function($q) use ($search) {
                $q->where(function($query) use ($search) {
                    $query->whereHas('employee.user', function($q2) use ($search) {
                        $q2->where('name', 'like', "%{$search}%")
                           ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhere('leave_type', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%");
                    
                    $query->orWhereHas('employee', function($q2) use ($search) {
                        $q2->where('department', 'like', "%{$search}%");
                    });
                });
            })
            ->latest()
            ->paginate(10, ['*'], 'rejected_page')
            ->appends(['search' => $search, 'department' => $departmentFilter, 'year' => $yearFilter, 'pending_page' => request('pending_page'), 'approved_page' => request('approved_page')]);
    
        // Get all leave requests for statistics (filtered but not paginated)
        $leaveRequestsQuery = LeaveRequest::with('employee.user')
            ->when($departmentFilter, function($q) use ($departmentFilter) {
                $q->whereHas('employee', function($q2) use ($departmentFilter) {
                    $q2->where('department', $departmentFilter);
                });
            })
            ->when($yearFilter, function($q) use ($yearFilter) {
                $q->whereYear('leave_from', $yearFilter);
            });
    
        $leaveRequests = $leaveRequestsQuery->get();
    
        $stats = [
            'pending' => $leaveRequests->filter(fn($r) => strtolower($r->status) === 'pending')->count(),
            'approved' => $leaveRequests->filter(fn($r) => strtolower($r->status) === 'approved')->count(),
            'rejected' => $leaveRequests->filter(fn($r) => strtolower($r->status) === 'rejected')->count(),
            'total' => $leaveRequests->count(),
        ];
    
        try {
            $departments = Department::all();
        } catch (\Throwable $e) {
            $departments = collect([]);
        }
    
        $years = LeaveRequest::yearsFor(LeaveRequest::query());
        
        if ($years->isEmpty()) {
            $years = collect([date('Y')]);
        }
    
        return view('admin.manageLeave', compact(
            'pendingLeaveRequests',
            'approvedLeaveRequests',
            'rejectedLeaveRequests',
            'leaveRequests',
            'departments',
            'years',
            'departmentFilter',
            'yearFilter',
            'stats'
        ));
    }
    
    public function approveLeave(Request $request): RedirectResponse
    {
        $leaveRequest = LeaveRequest::find($request->id);
        
        if (!$leaveRequest) {
            return redirect()->back()->with('error', 'Leave request not found');
        }

        // Approving twice used to add the leave days to the employee balance twice.
        if (strtolower($leaveRequest->status) !== 'pending') {
            return redirect()->back()->with('error', 'Only pending leave requests can be approved (current status: ' . $leaveRequest->status . ').');
        }

        // Re-validate before approval
        $employee = $leaveRequest->employee;

        if (!$employee) {
            return redirect()->back()->with('error', 'Cannot approve: the employee record no longer exists.');
        }
        $validationResult = $this->validationService->validateLeaveRequest($employee, [
            'leave_type' => $leaveRequest->leave_type,
            'leave_from' => $leaveRequest->leave_from,
            'leave_to' => $leaveRequest->leave_to,
            'is_first_attempt' => $leaveRequest->is_first_attempt,
            'medical_certificate' => $leaveRequest->medical_certificate,
            'supporting_document' => $leaveRequest->supporting_document,
        ]);

        if (!$validationResult['valid']) {
            $errors = implode(', ', $validationResult['errors']);
            return redirect()->back()->with('error', "Cannot approve: {$errors}");
        }

        DB::transaction(function () use ($leaveRequest) {
            $leaveRequest->status = 'Approved';
            $leaveRequest->save();
        });

        $duration = $leaveRequest->working_days_count ?: 
                    Carbon::parse($leaveRequest->leave_from)->diffInDays(Carbon::parse($leaveRequest->leave_to)) + 1;
        
        if ($employee) {
            $leaveTypeMap = [
                'Casual Leave' => 'casual_leave',
                'Sick Leave' => 'sick_leave',
                'Emergency Leave' => 'emergency_leave',
                'Study Leave' => 'study_leave',
                'Maternity Leave' => 'maternity_leave',
                'Paternity Leave' => 'paternity_leave',
                'Annual Leave' => 'annual_leave',
                'Without Pay' => 'without_pay_leave',
            ];

            $field = $leaveTypeMap[$leaveRequest->leave_type] ?? null;
            
            if ($field && DB::getSchemaBuilder()->hasColumn('employees', $field)) {
                $employee->$field += $duration;
            }

            $employee->total_leave += $duration;
            
            if ($leaveRequest->leave_type === 'Annual Leave') {
                $employee->recordAnnualLeave($leaveRequest->id, $leaveRequest->working_days_count);
            }
            
            $employee->save();

            // Send email notification
            try {
                $mailData = [
                    'employee_name' => $employee->user->name,
                    'leave_from' => $leaveRequest->leave_from,
                    'leave_to' => $leaveRequest->leave_to,
                    'leave_type' => $leaveRequest->leave_type,
                    'reason' => $leaveRequest->reason,
                    'duration' => $duration,
                ];

                Mail::to($employee->user->email)->send(new LeaveRequestApproved($mailData));
            } catch (\Throwable $e) {
                \Log::warning('Failed to send approval email: ' . $e->getMessage());
            }
        }

        return redirect()->back()->with('success', 'Leave request approved successfully');
    }

    public function rejectLeave(Request $request): RedirectResponse
    {
        $request->validate([
            'comment' => 'required|string|min:5',
        ]);

        $leaveRequest = LeaveRequest::with('employee.user')->find($request->id);

        if (!$leaveRequest) {
            return redirect()->back()->with('error', 'Leave request not found');
        }

        if (strtolower($leaveRequest->status) === 'approved') {
            return redirect()->back()->with('error', 'An approved request cannot be rejected directly.');
        }

        $leaveRequest->status  = 'Rejected';
        $leaveRequest->comment = $request->comment;
        $leaveRequest->save();

        // Rejection comment visible to all
        \App\Models\LeaveComment::create([
            'leave_request_id' => $leaveRequest->id,
            'user_id'          => auth()->id(),
            'body'             => "**Admin rejection:** " . $request->comment,
            'type'             => 'rejection_notice',
            'visibility'       => 'all',
        ]);

        $employee = $leaveRequest->employee;

        // Notify applicant
        try {
            Mail::to($employee->user->email)->send(new LeaveRequestRejected([
                'employee_name' => $employee->user->name,
                'leave_from'    => $leaveRequest->leave_from,
                'leave_to'      => $leaveRequest->leave_to,
                'leave_type'    => $leaveRequest->leave_type,
                'reason'        => $request->comment,
            ]));
        } catch (\Throwable $e) {
            \Log::warning('Rejection email to employee failed: ' . $e->getMessage());
        }

        // Also notify the assessor who assessed it (if any)
        if ($leaveRequest->assessed_by) {
            try {
                $assessor = \App\Models\User::find($leaveRequest->assessed_by);
                if ($assessor) {
                    Mail::to($assessor->email)->send(new LeaveAdminNotification([
                        'assessor_name'  => $assessor->name,
                        'employee_name'  => $employee->user->name,
                        'leave_type'     => $leaveRequest->leave_type,
                        'leave_from'     => $leaveRequest->leave_from,
                        'leave_to'       => $leaveRequest->leave_to,
                        'reason'         => $request->comment,
                        'action'         => 'rejected by Admin',
                    ]));
                }
            } catch (\Throwable $e) {
                \Log::warning('Rejection email to assessor failed: ' . $e->getMessage());
            }
        }

        return redirect()->back()->with('success', 'Leave request rejected. All parties notified.');
    }

    /**
     * NEW: Restore a rejected leave request back to pending
     */
    public function restoreLeave(Request $request): RedirectResponse
    {
        $leaveRequest = LeaveRequest::find($request->id);
        
        if (!$leaveRequest) {
            return redirect()->back()->with('error', 'Leave request not found');
        }

        if ($leaveRequest->status !== 'Rejected') {
            return redirect()->back()->with('error', 'Only rejected requests can be restored');
        }

        $leaveRequest->status = 'Pending';
        $leaveRequest->admin_notes = ($leaveRequest->admin_notes ?? '') . "\nRestored from rejected status on " . now()->format('Y-m-d H:i:s');
        $leaveRequest->save();

        return redirect()->back()->with('success', 'Leave request restored to pending status');
    }

    public function exportToExcel(Request $request)
    {
        $department = $request->get('department');
        $year = $request->get('year', date('Y'));
        
        $filename = 'leave_requests_' . ($department ?? 'all') . '_' . $year . '_' . date('Ymd_His') . '.xlsx';
        
        return Excel::download(
            new \App\Exports\EnhancedLeaveRequestsExport($department, $year),
            $filename
        );
    }

    public function departmentReport(Request $request, $department)
    {
        $year = $request->get('year', date('Y'));
        
        $leaveRequests = LeaveRequest::with('employee.user')
            ->whereHas('employee', function($q) use ($department) {
                $q->where('department', $department);
            })
            ->whereYear('leave_from', $year)
            ->get();

        try {
            $departmentModel = Department::where('name', $department)->first();
        } catch (\Throwable $e) {
            $departmentModel = null;
        }

        return view('admin.departmentReport', compact(
            'leaveRequests',
            'department',
            'departmentModel',
            'year'
        ));
    }

    public function printReport(Request $request): View|Application|Factory|\Illuminate\Contracts\Foundation\Application
    {
        $departmentFilter = $request->get('department');
        $yearFilter = $request->get('year', date('Y'));

        $query = LeaveRequest::with('employee.user');

        if ($departmentFilter) {
            $query->whereHas('employee', function($q) use ($departmentFilter) {
                $q->where('department', $departmentFilter);
            });
        }

        if ($yearFilter) {
            $query->whereYear('leave_from', $yearFilter);
        }

        $leaveRequests = $query->get();

        $stats = [
            'pending' => $leaveRequests->filter(fn($r) => strtolower($r->status) === 'pending')->count(),
            'approved' => $leaveRequests->filter(fn($r) => strtolower($r->status) === 'approved')->count(),
            'rejected' => $leaveRequests->filter(fn($r) => strtolower($r->status) === 'rejected')->count(),
            'total' => $leaveRequests->count(),
        ];

        return view('admin.printLeaveReport', compact(
            'leaveRequests',
            'departmentFilter',
            'yearFilter',
            'stats'
        ));
    }

}
