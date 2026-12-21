<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">{{ __('Record Leave for an Employee') }}</h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <p class="text-sm text-gray-600 mb-4">
                    Use this form to enter leave that was never filed (up to {{ $maxDaysBack }} days back) or to file on behalf of
                    an employee. Entitlement rules still apply. The entry is flagged as <strong>recorded by you</strong>
                    and, when in the past, as <strong>backdated</strong>.
                </p>

                @if($errors->any())
                    <div class="mb-4 p-3 rounded bg-red-50 text-red-800 text-sm">
                        <ul class="list-disc ml-5">
                            @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('admin.leave.record.store') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Employee</label>
                        <select name="employee_id" required class="w-full border-gray-300 rounded-md">
                            <option value="">Select an employee…</option>
                            @foreach($employees as $employee)
                                <option value="{{ $employee->id }}" @selected(old('employee_id') == $employee->id)>
                                    {{ $employee->user->name }} — {{ $employee->department }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Leave type</label>
                        <select name="leave_type" required class="w-full border-gray-300 rounded-md">
                            @foreach(['Casual Leave','Sick Leave','Emergency Leave','Annual Leave','Study Leave','Maternity Leave','Paternity Leave','Without Pay'] as $type)
                                <option @selected(old('leave_type') === $type)>{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">From</label>
                            <input type="date" name="leave_from" value="{{ old('leave_from') }}" required class="w-full border-gray-300 rounded-md">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">To</label>
                            <input type="date" name="leave_to" value="{{ old('leave_to') }}" required class="w-full border-gray-300 rounded-md">
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Reason / justification <span class="text-red-500">*</span></label>
                        <textarea name="reason" rows="3" required minlength="10" class="w-full border-gray-300 rounded-md">{{ old('reason') }}</textarea>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                        <div>
                            <label class="block font-medium text-gray-700 mb-1">Medical certificate <span class="text-gray-400">(optional)</span></label>
                            <input type="file" name="medical_certificate" accept=".pdf,.jpg,.jpeg,.png,.webp">
                        </div>
                        <div>
                            <label class="block font-medium text-gray-700 mb-1">Supporting document <span class="text-gray-400">(study leave)</span></label>
                            <input type="file" name="supporting_document" accept=".pdf,.jpg,.jpeg,.png,.webp">
                        </div>
                    </div>

                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="approve" value="1" @checked(old('approve', '1')) class="rounded border-gray-300">
                        Record as already approved (updates the employee's leave balance and notifies them)
                    </label>

                    <div class="flex items-center gap-3 pt-2">
                        <button class="px-4 py-2 bg-indigo-600 text-white text-sm font-semibold rounded-md hover:bg-indigo-700">Record leave</button>
                        <a href="{{ route('admin.manage-leave') }}" class="text-sm text-gray-600 hover:underline">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
