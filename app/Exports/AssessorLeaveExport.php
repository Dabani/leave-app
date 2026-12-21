<?php

namespace App\Exports;

use App\Models\LeaveRequest;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export used by the assessor / managing-partner dashboard.
 * (The controller referenced this class but it never existed => 500 on
 * GET /assessor/export-leave.)
 *
 *  - managing_partner / admin : every application
 *  - assessor (HOD)           : only their own department
 */
class AssessorLeaveExport implements FromCollection, WithHeadings, WithMapping, WithStyles, ShouldAutoSize
{
    public function __construct(
        protected string $role,
        protected ?string $department = null,
        protected ?int $userId = null,
    ) {
    }

    public function collection()
    {
        $query = LeaveRequest::with(['employee.user', 'assessor'])->latest();

        if ($this->role === 'assessor') {
            // An HOD without a department must never see the whole company.
            $query->whereHas('employee', fn ($q) => $q->where('department', $this->department ?? '__none__'));
        }

        return $query->get();
    }

    public function headings(): array
    {
        return [
            'ID', 'Employee', 'Email', 'Department', 'Leave type', 'From', 'To',
            'Working days', 'Status', 'Assessment', 'Assessed by', 'Submitted', 'Reason',
        ];
    }

    public function map($leave): array
    {
        return [
            $leave->id,
            $leave->employee?->user?->name ?? 'N/A',
            $leave->employee?->user?->email ?? 'N/A',
            $leave->employee?->department ?? 'N/A',
            $leave->leave_type,
            $leave->leave_from?->format('Y-m-d'),
            $leave->leave_to?->format('Y-m-d'),
            $leave->working_days_count,
            $leave->status,
            $leave->assessment_status ?? 'not assessed',
            $leave->assessor?->name ?? '',
            $leave->created_at?->format('Y-m-d H:i'),
            $leave->reason,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
