<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany; 
use Carbon\Carbon;

class LeaveRequest extends Model
{
    use HasFactory, SoftDeletes;

    protected $table      = 'leave_requests';
    protected $primaryKey = 'id';
    public    $timestamps = true;

    protected $fillable = [
        'employee_id',
        'leave_type',
        'leave_from',
        'leave_to',
        'reason',
        'status',
        'comment',
        'medical_certificate',
        'is_backdated',
        'recorded_by',
        'backdate_reason',
        'is_first_attempt',
        'working_days_count',
        'is_out_of_recommended_period',
        'admin_notes',
        'supporting_document',
        'is_pre_annual_emergency',
        'assessment_status',
        'assessed_by',
        'assessed_at',
        'mp_status',
        'mp_reviewed_by',
        'mp_reviewed_at',
    ];

    protected $casts = [
        'is_backdated' => 'boolean',
        'is_first_attempt'             => 'boolean',
        'is_out_of_recommended_period' => 'boolean',
        'leave_from'                   => 'date',
        'leave_to'                     => 'date',
        'is_pre_annual_emergency'      => 'boolean',
        'assessed_at'                  => 'datetime',
        'mp_reviewed_at'               => 'datetime',
    ];

    public const STATUS_PENDING  = 'Pending';
    public const STATUS_APPROVED = 'Approved';
    public const STATUS_REJECTED = 'Rejected';

    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    /**
     * The live database stores status as enum('Pending','Approved','Rejected').
     * Code historically wrote 'pending' (lower case); MySQL silently mapped it
     * but reads came back as 'Pending', so strict comparisons such as
     * `=== 'pending'` were always false. Normalise on write and on read.
     */
    public function setStatusAttribute($value): void
    {
        $this->attributes['status'] = $value === null ? null : ucfirst(strtolower((string) $value));
    }

    public function getStatusAttribute($value): ?string
    {
        return $value === null ? null : ucfirst(strtolower((string) $value));
    }

    // =========================================================================
    // RELATIONSHIPS
    // =========================================================================
    
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    // who assessed at HOD / admin level
    public function assessor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assessed_by');
    }

    // who reviewed at Managing Partner level
    public function mpReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mp_reviewed_by');
    }

    // comment / rejection-notice thread
    public function comments(): HasMany
    {
        return $this->hasMany(LeaveComment::class)->orderBy('created_at', 'asc');
    }

    /** Sick leave whose medical certificate has not been uploaded yet. */
    public function getAttachmentPendingAttribute(): bool
    {
        return $this->leave_type === 'Sick Leave' && empty($this->medical_certificate);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    // =========================================================================
    // QUERY HELPERS
    // =========================================================================

    /**
     * Distinct years (desc) of the given leave query. Replaces raw
     * `YEAR(leave_from)` SQL which only worked on MySQL.
     */
    public static function yearsFor($query)
    {
        return $query->toBase()
            ->select('leave_from')
            ->get()
            ->map(fn ($r) => (int) substr((string) $r->leave_from, 0, 4))
            ->filter()
            ->unique()
            ->sortDesc()
            ->values();
    }

    // =========================================================================
    // DURATION HELPERS
    // =========================================================================

    public function getTotalDays(): int
    {
        return Carbon::parse($this->leave_from)->diffInDays(Carbon::parse($this->leave_to)) + 1;
    }

    public function calculateWorkingDays(): int
    {
        $from        = Carbon::parse($this->leave_from);
        $to          = Carbon::parse($this->leave_to);
        $workingDays = 0;

        while ($from->lte($to)) {
            if (!in_array($from->dayOfWeek, [Carbon::SATURDAY, Carbon::SUNDAY])) {
                $workingDays++;
            }
            $from->addDay();
        }

        return $workingDays;
    }

    public function isWithinRecommendedPeriod(): bool
    {
        $from             = Carbon::parse($this->leave_from);
        $to               = Carbon::parse($this->leave_to);
        $recommendedStart = Carbon::create($from->year, 7, 1);
        $recommendedEnd   = Carbon::create($from->year, 9, 30);

        return $from->between($recommendedStart, $recommendedEnd)
            || $to->between($recommendedStart, $recommendedEnd);
    }

    public function getDurationDescription(): string
    {
        $totalDays   = $this->getTotalDays();
        $workingDays = $this->working_days_count ?: $this->calculateWorkingDays();

        if (in_array($this->leave_type, ['Annual Leave', 'Paternity Leave', 'Casual Leave', 'Emergency Leave'])) {
            return "{$workingDays} working days ({$totalDays} calendar days)";
        }

        return "{$totalDays} days";
    }

    // =========================================================================
    // WORKFLOW STATE HELPERS
    // Used by: AssessorController, assessor dashboard view, leave-status component
    // =========================================================================

    /** Waiting for HOD to act — no assessment decision yet */
    public function isPendingAssessment(): bool
    {
        return $this->status === self::STATUS_PENDING && $this->assessment_status === null;
    }

    /** HOD approved — now sitting in Admin's queue */
    public function isAssessed(): bool
    {
        return $this->assessment_status === 'assessed_approved';
    }

    /** HOD application approved by HOD — awaiting Managing Partner review */
    public function isPendingMPReview(): bool
    {
        return $this->assessment_status === 'assessed_approved'
            && $this->mp_status === null;
    }

    // =========================================================================
    // BOOT HOOKS 
    // Auto-calculates working_days_count and is_out_of_recommended_period
    // on every create/update, so controllers don't need to do it manually.
    // =========================================================================

    protected static function boot()
    {
        parent::boot();

        // Hard deletion of leave applications is prohibited: removed applications must stay
        // traceable. Use App\Services\LeaveArchiveService (soft delete) instead.
        static::forceDeleting(function () {
            throw new \LogicException('Leave requests cannot be permanently deleted; archive them instead.');
        });

        static::creating(function ($leaveRequest) {
            $leaveRequest->working_days_count = $leaveRequest->calculateWorkingDays();

            if ($leaveRequest->leave_type === 'Annual Leave') {
                $leaveRequest->is_out_of_recommended_period = !$leaveRequest->isWithinRecommendedPeriod();
            }
        });

        static::updating(function ($leaveRequest) {
            if ($leaveRequest->isDirty(['leave_from', 'leave_to'])) {
                $leaveRequest->working_days_count = $leaveRequest->calculateWorkingDays();

                if ($leaveRequest->leave_type === 'Annual Leave') {
                    $leaveRequest->is_out_of_recommended_period = !$leaveRequest->isWithinRecommendedPeriod();
                }
            }
        });
    }
}
