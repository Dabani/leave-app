@props(['request'])
@can('archive', $request)
    <details class="inline-block relative no-print">
        <summary class="cursor-pointer list-none inline-flex items-center px-3 py-1.5 text-xs font-semibold text-red-700 bg-red-50 border border-red-200 rounded hover:bg-red-100">
            Delete application
        </summary>
        <form method="POST" action="{{ route('leave-request.archive', $request->id) }}"
              class="mt-2 p-3 bg-white border border-gray-200 rounded-lg shadow w-72 max-w-full space-y-2">
            @csrf
            <label class="block text-xs font-medium text-gray-700">Reason for deleting (kept in the audit trail)</label>
            <textarea name="reason" rows="2" required minlength="5" maxlength="500"
                      class="w-full text-sm border-gray-300 rounded-md" placeholder="e.g. Filed by mistake / wrong dates"></textarea>
            <button type="submit" onclick="return confirm('Delete this leave application? It can be restored by HR/admin.')"
                    class="px-3 py-1.5 text-xs font-semibold text-white bg-red-600 rounded hover:bg-red-700">Confirm delete</button>
        </form>
    </details>
@endcan
