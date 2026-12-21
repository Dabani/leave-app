<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; color:#1f2937; line-height:1.6;">
    <div style="max-width:560px;margin:0 auto;padding:24px;">
        <h2 style="color:#4f46e5;margin-top:0;">Medical certificate pending</h2>
        @if($forHr)
            <p>{{ $leave->employee?->user?->name }} has not yet provided the medical certificate for the sick leave below.</p>
        @else
            <p>Dear {{ $leave->employee?->user?->name }}, please upload the medical certificate for your sick leave.</p>
        @endif
        <table style="border-collapse:collapse;width:100%;font-size:14px;">
            <tr><td style="padding:6px 0;color:#6b7280;">Period</td><td>{{ $leave->leave_from->format('d M Y') }} – {{ $leave->leave_to->format('d M Y') }}</td></tr>
            <tr><td style="padding:6px 0;color:#6b7280;">Status</td><td>{{ $leave->status }}</td></tr>
        </table>
        <p><a href="{{ route('leave-request.show', $leave->id) }}" style="background:#4f46e5;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none;">Open leave request</a></p>
    </div>
</body>
</html>
