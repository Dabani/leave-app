<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\User;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Display the admin dashboard with leave overview tabs
     */
    public function index()
    {
        // Pending employee approvals count
        $pendingReq = User::whereDoesntHave('employee')
            ->whereNotIn('role', ['admin', 'hr'])
            ->count();

        // Total pending leave requests count
        $leaveRequests = LeaveRequest::where('status', 'Pending')->count();

        $status = in_array(strtolower((string) request('status')), ['pending', 'approved', 'rejected'], true)
            ? ucfirst(strtolower(request('status')))
            : 'Pending';

        $recent = LeaveRequest::with(['employee.user'])
            ->where('status', $status)
            ->latest($status === 'Pending' ? 'created_at' : 'updated_at')
            ->limit(10)
            ->get();

        $counts = [
            'Pending'  => LeaveRequest::where('status', 'Pending')->count(),
            'Approved' => LeaveRequest::where('status', 'Approved')->count(),
            'Rejected' => LeaveRequest::where('status', 'Rejected')->count(),
        ];

        $metrics = app(\App\Services\DashboardMetrics::class)->forStaff();

        return view('admin.dashboard', compact('pendingReq', 'leaveRequests', 'recent', 'status', 'counts', 'metrics'));
    }
}
