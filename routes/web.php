<?php

use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\HomeController;
use App\Http\Controllers\Admin\LeaveManageController;
use App\Http\Controllers\Api\LeaveCalendarController;
use App\Http\Controllers\Assessor\AssessorController;
use App\Http\Controllers\User\LeaveCommentController;
use App\Http\Controllers\User\LeaveRequestController;
use App\Http\Controllers\User\UserController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (!auth()->check()) {
        return redirect()->route('login');
    }

    return match(auth()->user()->role) {
        'admin', 'hr'      => redirect()->route('admin.dashboard'),
        'assessor'         => redirect()->route('assessor.dashboard'),
        'managing_partner' => redirect()->route('assessor.dashboard'),
        default            => redirect()->route('dashboard'),  // 'user'
    };
});

// User routes - Make them available to both 'user' and 'assessor' roles
Route::middleware(['auth', 'verified'])->group(function () {
    // Routes accessible by both 'user' and 'assessor' (and managing partner)
    Route::get('/dashboard', [UserController::class, 'index'])->name('dashboard');
    
    // Leave History - accessible by both
    Route::get('/leave-history', [UserController::class, 'leaveHistory'])->name('leave-history');
    
    // Profile View (view only, no edit)
    Route::get('/my-profile', [UserController::class, 'profile'])->name('my-profile');
    Route::get('/user/profile', [UserController::class, 'profile'])->name('user.profile');
    
    // Print Profile
    Route::get('/user/profile/print', [UserController::class, 'printProfile'])->name('user.profile.print');
    
    // Leave Request routes - accessible by both
    Route::get('/leave-request/create', [LeaveRequestController::class, 'create'])->name('leave-request.create');
    Route::post('/leave-request', [LeaveRequestController::class, 'store'])->name('leave-request.store');
    Route::get('/leave-request/{id}', [LeaveRequestController::class, 'show'])->name('leave-request.show');
    Route::get('/leave-request/{id}/edit', [LeaveRequestController::class, 'edit'])->name('leave-request.edit');
    Route::put('/leave-request/{id}', [LeaveRequestController::class, 'update'])->name('leave-request.update');
    Route::delete('/leave-request/{id}', [LeaveRequestController::class, 'destroy'])->name('leave-request.destroy');
    // Soft delete within the caller's authority (employee-pending, HOD, MP, HR, admin); policy decides
    Route::get('/leave-requests/{id}/attachments/{type}', [\App\Http\Controllers\LeaveAttachmentController::class, 'show'])->name('leave-request.attachment.show');
    Route::post('/leave-requests/{id}/attachment', [\App\Http\Controllers\LeaveAttachmentController::class, 'store'])->name('leave-request.attachment.store');
    Route::post('/leave-requests/{id}/archive', [\App\Http\Controllers\LeaveArchiveController::class, 'archive'])->name('leave-request.archive');

    // Comments on own leave requests
    Route::post('/leave-request/{id}/comment', [LeaveCommentController::class, 'store'])->name('leave-comment.store');

    // Update profile image - accessible by both
    Route::post('/user/update-profile', [UserController::class, 'updateProfile'])->name('user.update-profile');
});

// Profile edit (password change) - accessible by all authenticated users.
// NOTE: this group used to be declared twice; duplicate route names make
// `php artisan route:cache` fail with "Another route has already been assigned name".
Route::middleware(['auth'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    // Note: Delete route remains but we'll hide the button for non-admins in the view
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// ── Assessor routes (HOD + Managing Partner — guarded by 'assessor' middleware) ──
Route::middleware(['auth', 'verified', 'assessor'])->group(function () {
    Route::get('/assessor/dashboard', [AssessorController::class, 'dashboard'])->name('assessor.dashboard');

    // HOD assessment actions
    Route::post('/assessor/assess/{id}/approve', [AssessorController::class, 'approve'])->name('assessor.approve');
    Route::post('/assessor/assess/{id}/reject', [AssessorController::class, 'reject'])->name('assessor.reject');

    // Comments posted from the assessor dashboard
    Route::post('/assessor/assess/{id}/comment', [LeaveCommentController::class, 'store'])->name('assessor.comment');

    // Managing Partner review of HOD applications
    Route::post('/assessor/mp-review/{id}/approve', [AssessorController::class, 'mpApprove'])->name('assessor.mp-approve');
    Route::post('/assessor/mp-review/{id}/reject', [AssessorController::class, 'mpReject'])->name('assessor.mp-reject');
    // Managing Partner FINAL approval for Admin applications
    Route::post('/assessor/mp-review/{id}/approve-final', [AssessorController::class, 'mpApproveFinal'])->name('assessor.mp-approve-final');
    
    // Export to Excel
    Route::get('/assessor/export-leave', [AssessorController::class, 'exportToExcel'])->name('assessor.export-leave');
    
});

// ── Admin routes ──────────────────────────────────────────────────────────────
Route::middleware(['auth', 'verified', 'staff'])->group(function () {
    // Dashboard
    Route::get('/admin/dashboard', [HomeController::class, 'index'])->name('admin.dashboard');

    // Employee management (read + onboarding) - Admin and HR
    Route::get('/admin/manage-employee', [EmployeeController::class, 'index'])->name('admin.manage-employee');
    Route::post('/admin/approve-employee/{id}', [EmployeeController::class, 'approveEmployee'])->name('admin.approve-employee');
    Route::post('/admin/update-employee-profile/{id}', [EmployeeController::class, 'updateProfile'])->name('admin.update-employee-profile');
    Route::get('/admin/export-employees', [EmployeeController::class, 'exportToExcel'])->name('admin.export-employees');

    // Leave management - Admin and HR
    Route::get('/admin/manage-leave', [LeaveManageController::class, 'index'])->name('admin.manage-leave');
    Route::post('/admin/approve-leave/{id}', [LeaveManageController::class, 'approveLeave'])->name('admin.approve-leave');
    Route::post('/admin/reject-leave/{id}',  [LeaveManageController::class, 'rejectLeave'])->name('admin.reject-leave');
    Route::post('/admin/restore-leave/{id}', [LeaveManageController::class, 'restoreLeave'])->name('admin.restore-leave');
    Route::post('/admin/leave/{id}/comment', [LeaveCommentController::class, 'store'])->name('admin.comment');
    Route::get('/admin/leave/record', [\App\Http\Controllers\Admin\RecordLeaveController::class, 'create'])->name('admin.leave.record');
    Route::post('/admin/leave/record', [\App\Http\Controllers\Admin\RecordLeaveController::class, 'store'])->name('admin.leave.record.store');
    Route::get('/admin/leave-archive', [\App\Http\Controllers\LeaveArchiveController::class, 'index'])->name('admin.leave-archive');
    Route::post('/admin/leave-archive/{id}/restore', [\App\Http\Controllers\LeaveArchiveController::class, 'restore'])->name('admin.leave-archive.restore');
    Route::get('/admin/export-leave-requests', [LeaveManageController::class, 'exportToExcel'])->name('admin.export-leave-requests');
    Route::get('/admin/print-leave-report', [LeaveManageController::class, 'printReport'])->name('admin.print-leave-report');
    Route::get('/admin/department-report/{department}', [LeaveManageController::class, 'departmentReport'])->name('admin.department-report');
});

// System administration - Admin ONLY (account status and roles)
Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::post('/admin/block-employee/{id}', [EmployeeController::class, 'blockEmployee'])->name('admin.block-employee');
    Route::post('/admin/unblock-employee/{id}', [EmployeeController::class, 'unblockEmployee'])->name('admin.unblock-employee');
    Route::patch('/admin/manage-employee/role/{id}', [EmployeeController::class, 'updateRole'])->name('admin.update-role');
});

// Mail template preview: public + unauthenticated in the original code. Now only in local/testing.
if (app()->environment(['local', 'testing'])) {
    Route::middleware(['auth', 'admin'])->get('/test-email', function () {
        $mailData = [
            'employee_name' => 'John Doe',
            'leave_type'    => 'Annual Leave',
            'leave_from'    => '2026-07-15',
            'leave_to'      => '2026-07-25',
            'working_days'  => 8,
            'reason'        => 'Family vacation',
        ];

        return new App\Mail\LeaveRequestSubmission($mailData);
    });
}

// API routes for calendar (authenticated users)
Route::middleware(['auth'])->group(function () {
    Route::get('/api/leave-calendar/blocked-dates', [LeaveCalendarController::class, 'getBlockedDates'])
        ->name('api.leave-calendar.blocked-dates');
    
    Route::post('/api/leave-calendar/check-availability', [LeaveCalendarController::class, 'checkDateAvailability'])
        ->name('api.leave-calendar.check-availability');
    
    // NEW: Department summary endpoint
    Route::get('/api/leave-calendar/department-summary', [LeaveCalendarController::class, 'getDepartmentSummary'])
        ->name('api.leave-calendar.department-summary');
});

require __DIR__.'/auth.php';
