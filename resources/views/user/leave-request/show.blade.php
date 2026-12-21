<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Leave Request') }} #{{ $leaveRequest->id }}
            </h2>
            <x-leave-status :request="$leaveRequest" />
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4 text-sm">
                    <div>
                        <dt class="text-gray-500">Employee</dt>
                        <dd class="font-semibold text-gray-900">{{ $leaveRequest->employee?->user?->name ?? 'N/A' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Department</dt>
                        <dd class="font-semibold text-gray-900">{{ $leaveRequest->employee?->department ?? 'N/A' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Leave type</dt>
                        <dd class="font-semibold text-gray-900">{{ $leaveRequest->leave_type }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Period</dt>
                        <dd class="font-semibold text-gray-900">
                            {{ $leaveRequest->leave_from->format('d M Y') }} – {{ $leaveRequest->leave_to->format('d M Y') }}
                            <span class="text-gray-500 font-normal">({{ $leaveRequest->getDurationDescription() }})</span>
                        </dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-gray-500">Reason</dt>
                        <dd class="text-gray-900 whitespace-pre-line">{{ $leaveRequest->reason ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Submitted</dt>
                        <dd class="text-gray-900">{{ $leaveRequest->created_at?->format('d M Y H:i') }}</dd>
                    </div>
                    @if($leaveRequest->assessor)
                        <div>
                            <dt class="text-gray-500">Assessed by</dt>
                            <dd class="text-gray-900">{{ $leaveRequest->assessor->name }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <x-leave-attachments :request="$leaveRequest" />
                <x-leave-comments :leaveRequest="$leaveRequest" />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <a href="{{ url()->previous() }}" class="text-sm text-indigo-600 hover:underline">&larr; Back</a>
                <x-leave-archive-button :request="$leaveRequest" />
            </div>
        </div>
    </div>
</x-app-layout>
