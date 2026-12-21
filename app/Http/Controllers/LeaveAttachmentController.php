<?php

namespace App\Http\Controllers;

use App\Models\LeaveComment;
use App\Models\LeaveRequest;
use App\Services\LeaveAttachmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class LeaveAttachmentController extends Controller
{
    public function __construct(private LeaveAttachmentService $attachments)
    {
    }

    /**
     * Serve an attachment after a policy check: the owner, their department HOD, the
     * managing partner (HOD applications), HR and admin may open it. Nobody else can
     * (the legacy public URL is closed by `leave:secure-attachments`).
     */
    public function show(string $id, string $type)
    {
        abort_unless(isset(LeaveAttachmentService::TYPES[$type]), 404);

        $leave = LeaveRequest::withTrashed()->with('employee.user')->findOrFail($id);
        $this->authorize('view', $leave);

        $path = $this->attachments->pathFor($leave, $type);
        $disk = $this->attachments->diskFor($path);
        abort_unless($disk, 404, 'The attachment could not be found.');

        return Storage::disk($disk)->response($path, null, [
            'Content-Disposition' => 'inline; filename="' . basename($path) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, no-store',
        ]);
    }

    /** Upload the medical certificate after the leave was filed (sick leave only). */
    public function store(Request $request, string $id)
    {
        $leave = LeaveRequest::with('employee.user')->findOrFail($id);
        $user  = $request->user();

        abort_unless($leave->leave_type === 'Sick Leave', 422, 'Only sick leave takes a late medical certificate.');
        abort_unless($leave->employee?->user_id === $user->id || $user->isStaff(), 403);

        $request->validate([
            'medical_certificate' => 'required|file|mimes:pdf,jpg,jpeg,png,webp|max:2048',
        ], [
            'medical_certificate.max'   => 'Medical certificate must be smaller than 2MB. Please compress it and try again.',
            'medical_certificate.mimes' => 'Medical certificate must be a PDF, JPG, PNG or WebP file.',
        ]);

        if ($leave->medical_certificate) {
            // keep the previous file for the audit trail; only the pointer changes
            LeaveComment::create([
                'leave_request_id' => $leave->id,
                'user_id'          => $user->id,
                'body'             => 'Medical certificate replaced.',
                'type'             => 'system',
                'visibility'       => 'all',
            ]);
        } else {
            LeaveComment::create([
                'leave_request_id' => $leave->id,
                'user_id'          => $user->id,
                'body'             => 'Medical certificate uploaded' . ($user->isStaff() && $leave->employee?->user_id !== $user->id ? ' by ' . $user->name : '') . '.',
                'type'             => 'system',
                'visibility'       => 'all',
            ]);
        }

        $leave->medical_certificate = $this->attachments->store($request->file('medical_certificate'), 'medical');
        $leave->save();

        return redirect()->back()->with('success', 'Medical certificate uploaded.');
    }
}
