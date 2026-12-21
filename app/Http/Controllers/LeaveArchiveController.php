<?php

namespace App\Http\Controllers;

use App\Models\LeaveRequest;
use App\Services\LeaveArchiveService;
use Illuminate\Http\Request;

class LeaveArchiveController extends Controller
{
    public function __construct(private LeaveArchiveService $service)
    {
    }

    /** Delete (soft) a wrongly filed application, within the caller's authority. */
    public function archive(Request $request, string $id)
    {
        $leaveRequest = LeaveRequest::with('employee.user')->findOrFail($id);
        $this->authorize('archive', $leaveRequest);

        $data = $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ]);

        $this->service->archive($leaveRequest, $request->user(), $data['reason']);

        return redirect()->back()->with('success', 'Leave application deleted. It remains traceable in the deleted list.');
    }

    /** Deleted applications (admin / HR). */
    public function index(Request $request)
    {
        abort_unless($request->user()->isStaff(), 403);

        $deleted = LeaveRequest::onlyTrashed()
            ->with(['employee.user', 'deleter'])
            ->latest('deleted_at')
            ->paginate(25);

        return view('admin.leave-archive', compact('deleted'));
    }

    public function restore(Request $request, string $id)
    {
        $leaveRequest = LeaveRequest::onlyTrashed()->with('employee.user')->findOrFail($id);
        $this->authorize('restore', $leaveRequest);

        $this->service->restore($leaveRequest, $request->user());

        return redirect()->back()->with('success', 'Leave application restored.');
    }
}
