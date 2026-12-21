<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Deleted Leave Applications') }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            @if(session('success'))<div class="mb-4 p-3 rounded bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="mb-4 p-3 rounded bg-red-50 text-red-800 text-sm">{{ session('error') }}</div>@endif

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Employee</th>
                            <th class="px-4 py-3">Type / period</th>
                            <th class="px-4 py-3">Status when deleted</th>
                            <th class="px-4 py-3">Deleted by</th>
                            <th class="px-4 py-3">Reason</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($deleted as $leave)
                            <tr>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-gray-900">{{ $leave->employee?->user?->name ?? 'N/A' }}</div>
                                    <div class="text-xs text-gray-500">{{ $leave->employee?->department }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    {{ $leave->leave_type }}<br>
                                    <span class="text-xs text-gray-500">{{ $leave->leave_from->format('d M Y') }} – {{ $leave->leave_to->format('d M Y') }}</span>
                                </td>
                                <td class="px-4 py-3">{{ $leave->status }}</td>
                                <td class="px-4 py-3">
                                    {{ $leave->deleter?->name ?? '—' }}<br>
                                    <span class="text-xs text-gray-500">{{ $leave->deleted_at?->format('d M Y H:i') }}</span>
                                </td>
                                <td class="px-4 py-3 max-w-xs">{{ $leave->deletion_reason }}</td>
                                <td class="px-4 py-3 text-right">
                                    <form method="POST" action="{{ route('admin.leave-archive.restore', $leave->id) }}">
                                        @csrf
                                        <button class="px-3 py-1.5 text-xs font-semibold text-indigo-700 bg-indigo-50 rounded hover:bg-indigo-100">Restore</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-gray-500">No deleted applications.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $deleted->links() }}</div>
        </div>
    </div>
</x-app-layout>
