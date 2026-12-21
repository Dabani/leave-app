<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    {{ auth()->user()->isHr() ? __('HR Dashboard') : __('Admin Dashboard') }}
                </h2>
                <p class="text-xs text-gray-500 mt-0.5">{{ now()->format('l, d F Y') }}</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <a href="{{ route('leave-request.create') }}"
                   class="inline-flex items-center px-3 py-2 bg-indigo-600 text-white text-sm font-semibold rounded-md hover:bg-indigo-700 transition">
                    + Apply for Leave
                </a>
                <a href="{{ route('admin.leave.record') }}"
                   class="inline-flex items-center px-3 py-2 bg-white text-indigo-700 border border-indigo-200 text-sm font-semibold rounded-md hover:bg-indigo-50 transition">
                    Record Leave
                </a>
                <a href="{{ route('profile.edit') }}"
                   class="inline-flex items-center px-3 py-2 bg-gray-100 text-gray-700 text-sm font-semibold rounded-md hover:bg-gray-200 transition">
                    My Profile
                </a>
            </div>
        </div>
    </x-slot>

    @php $k = $metrics['kpis']; @endphp

    <div class="py-6 sm:py-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @if(session('success'))<div class="p-3 rounded-lg bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif
            @if(session('error'))<div class="p-3 rounded-lg bg-red-50 text-red-800 text-sm">{{ session('error') }}</div>@endif

            {{-- KPI strip --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 xl:grid-cols-6 gap-3 sm:gap-4">
                <x-dash-kpi label="Pending leave" :value="$k['pending']" tone="amber" :href="route('admin.manage-leave')" hint="awaiting decision" />
                <x-dash-kpi label="Away today" :value="$k['on_leave_today']" tone="indigo" hint="approved & active" />
                <x-dash-kpi label="Approved this month" :value="$k['approved_this_month']" tone="green" />
                <x-dash-kpi label="Pending employees" :value="$k['pending_employees']" tone="slate" :href="route('admin.manage-employee')" hint="accounts to onboard" />
                <x-dash-kpi label="Certificates due" :value="$k['certificates_pending']" tone="red" hint="sick leave, no document" />
                <x-dash-kpi label="Backdated pending" :value="$k['backdated_pending']" tone="amber" />
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                {{-- Monthly trend --}}
                <div class="xl:col-span-2 bg-white rounded-xl shadow-sm border border-gray-100 p-4 sm:p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="font-semibold text-gray-900">Approved leave by month, {{ now()->year }}</h3>
                        <span class="text-xs text-gray-500">number of requests</span>
                    </div>
                    <x-dash-bars :items="$metrics['monthly']" empty="No approved leave recorded for this year yet." />
                </div>

                {{-- By type --}}
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 sm:p-6">
                    <h3 class="font-semibold text-gray-900 mb-4">Working days by type, {{ now()->year }}</h3>
                    @php $totalDays = max(1, $metrics['by_type']->sum()); @endphp
                    <div class="space-y-3">
                        @forelse($metrics['by_type'] as $type => $days)
                            <div>
                                <div class="flex justify-between text-sm"><span class="text-gray-700">{{ $type }}</span><span class="font-semibold text-gray-900">{{ $days }}</span></div>
                                <div class="h-2 bg-gray-100 rounded-full mt-1"><div class="h-2 bg-indigo-500 rounded-full" style="width: {{ round($days / $totalDays * 100) }}%"></div></div>
                            </div>
                        @empty
                            <p class="text-sm text-gray-500 py-6 text-center">No approved leave yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                {{-- Who is away --}}
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 sm:p-6">
                    <h3 class="font-semibold text-gray-900 mb-3">Away today</h3>
                    <ul class="divide-y divide-gray-100">
                        @forelse($metrics['on_leave_today'] as $leave)
                            <li class="py-2 flex items-center justify-between gap-3 text-sm">
                                <span class="min-w-0"><span class="font-medium text-gray-900 truncate block">{{ $leave->employee?->user?->name }}</span>
                                    <span class="text-xs text-gray-500">{{ $leave->employee?->department }}</span></span>
                                <span class="text-xs text-gray-600 text-right shrink-0">{{ $leave->leave_type }}<br>until {{ $leave->leave_to->format('d M') }}</span>
                            </li>
                        @empty
                            <li class="py-6 text-sm text-gray-500 text-center">Everyone is in today.</li>
                        @endforelse
                    </ul>
                    <h3 class="font-semibold text-gray-900 mt-6 mb-3">Starting in the next 14 days</h3>
                    <ul class="divide-y divide-gray-100">
                        @forelse($metrics['upcoming'] as $leave)
                            <li class="py-2 flex items-center justify-between gap-3 text-sm">
                                <span class="font-medium text-gray-900 truncate">{{ $leave->employee?->user?->name }}</span>
                                <span class="text-xs text-gray-600 shrink-0">{{ $leave->leave_from->format('d M') }} – {{ $leave->leave_to->format('d M') }}</span>
                            </li>
                        @empty
                            <li class="py-4 text-sm text-gray-500 text-center">Nothing scheduled.</li>
                        @endforelse
                    </ul>
                </div>

                {{-- Departments --}}
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4 sm:p-6">
                    <h3 class="font-semibold text-gray-900 mb-3">Departments, {{ now()->year }}</h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="text-left text-xs uppercase text-gray-500">
                                <tr><th class="py-2 pr-4">Department</th><th class="py-2 pr-4 text-right">Staff</th><th class="py-2 pr-4 text-right">Away</th><th class="py-2 text-right">Days taken</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse($metrics['by_department'] as $row)
                                    <tr>
                                        <td class="py-2 pr-4 text-gray-900">
                                            <a class="hover:underline" href="{{ route('admin.department-report', $row['department']) }}">{{ $row['department'] }}</a>
                                        </td>
                                        <td class="py-2 pr-4 text-right">{{ $row['employees'] }}</td>
                                        <td class="py-2 pr-4 text-right">{{ $row['away'] }}</td>
                                        <td class="py-2 text-right font-semibold">{{ $row['days'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-6 text-center text-gray-500">No employees yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Applications overview (no JavaScript: status filter by link) --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-100">
                <div class="px-4 sm:px-6 pt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <h3 class="font-semibold text-gray-900">Leave applications</h3>
                    <nav class="flex gap-1 text-sm overflow-x-auto" aria-label="Status">
                        @foreach(['Pending' => 'amber', 'Approved' => 'green', 'Rejected' => 'red'] as $label => $tone)
                            <a href="{{ route('admin.dashboard', ['status' => strtolower($label)]) }}"
                               class="px-3 py-1.5 rounded-full whitespace-nowrap {{ $status === $label ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">
                                {{ $label }} <span class="opacity-80">({{ $counts[$label] }})</span>
                            </a>
                        @endforeach
                    </nav>
                </div>
                <div class="overflow-x-auto mt-3">
                    <table class="min-w-full text-sm">
                        <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                            <tr><th class="px-4 sm:px-6 py-2">Employee</th><th class="px-4 py-2">Type</th><th class="px-4 py-2">Period</th><th class="px-4 py-2 text-right">Days</th><th class="px-4 py-2"></th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($recent as $leave)
                                <tr>
                                    <td class="px-4 sm:px-6 py-2">
                                        <div class="font-medium text-gray-900">{{ $leave->employee?->user?->name ?? 'N/A' }}</div>
                                        <div class="text-xs text-gray-500">{{ $leave->employee?->department }}</div>
                                    </td>
                                    <td class="px-4 py-2 whitespace-nowrap">
                                        {{ $leave->leave_type }}
                                        @if($leave->is_backdated)<span class="ml-1 px-1.5 py-0.5 text-[10px] font-semibold rounded bg-amber-100 text-amber-800">Backdated</span>@endif
                                        @if($leave->attachment_pending)<span class="ml-1 px-1.5 py-0.5 text-[10px] font-semibold rounded bg-rose-100 text-rose-800">Certificate due</span>@endif
                                    </td>
                                    <td class="px-4 py-2 whitespace-nowrap text-gray-600">{{ $leave->leave_from->format('d M') }} – {{ $leave->leave_to->format('d M Y') }}</td>
                                    <td class="px-4 py-2 text-right">{{ $leave->working_days_count }}</td>
                                    <td class="px-4 py-2 text-right whitespace-nowrap">
                                        <a href="{{ route('leave-request.show', $leave->id) }}" class="text-indigo-600 hover:underline">Details</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-6 py-10 text-center text-gray-500">No {{ strtolower($status) }} applications.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-4 sm:px-6 py-3 text-right border-t border-gray-100">
                    <a href="{{ route('admin.manage-leave') }}" class="text-sm text-indigo-600 hover:underline">Open Manage Leave &rarr;</a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
