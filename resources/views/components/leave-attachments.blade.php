@props(['request'])
@php
    $canUpload = $request->leave_type === 'Sick Leave'
        && !$request->trashed()
        && (auth()->user()->isStaff() || $request->employee?->user_id === auth()->id());
@endphp
@if($request->medical_certificate || $request->supporting_document || $request->attachment_pending)
    <div class="mt-2 p-3 rounded-lg border {{ $request->attachment_pending ? 'bg-amber-50 border-amber-200' : 'bg-gray-50 border-gray-200' }} text-sm no-print">
        <div class="font-semibold text-gray-700 mb-1">Attachments</div>
        <ul class="space-y-1">
            @if($request->medical_certificate)
                <li>📎 <a class="text-indigo-600 hover:underline" target="_blank" rel="noopener"
                          href="{{ route('leave-request.attachment.show', [$request->id, 'medical']) }}">Medical certificate</a></li>
            @elseif($request->attachment_pending)
                <li class="text-amber-800">⏳ Medical certificate pending &ndash; to be provided by the employee</li>
            @endif
            @if($request->supporting_document)
                <li>📎 <a class="text-indigo-600 hover:underline" target="_blank" rel="noopener"
                          href="{{ route('leave-request.attachment.show', [$request->id, 'supporting']) }}">Supporting document</a></li>
            @endif
        </ul>
        @if($canUpload)
            <form method="POST" action="{{ route('leave-request.attachment.store', $request->id) }}" enctype="multipart/form-data" class="mt-2 flex flex-wrap items-center gap-2">
                @csrf
                <input type="file" name="medical_certificate" required accept=".pdf,.jpg,.jpeg,.png,.webp" class="text-xs">
                <button class="px-3 py-1.5 text-xs font-semibold text-white bg-indigo-600 rounded hover:bg-indigo-700">
                    {{ $request->medical_certificate ? 'Replace certificate' : 'Upload certificate' }}
                </button>
            </form>
            @error('medical_certificate')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        @endif
    </div>
@endif
