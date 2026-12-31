<?php

namespace App\Models;

use App\Models\Scopes\DepartmentScope;
use App\Traits\HasDepartmentScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class OperatorWorkSession extends Model
{
    use HasDepartmentScope;

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_SUBMITTED = 'SUBMITTED';

    public const STATUS_CANCELLED = 'CANCELLED';

    protected $table = 'operator_work_sessions';

    protected $fillable = [
        'department_code',
        'production_date',
        'operator_code',
        'process_target_id',
        'process_name',
        'status',
        'created_by',
        'created_by_name',
        'submitted_by',
        'submitted_by_name',
        'submitted_at',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
        'idempotency_key',
    ];

    protected $casts = [
        'production_date' => 'date',
        'created_by' => 'integer',
        'submitted_by' => 'integer',
        'submitted_at' => 'datetime',
        'cancelled_by' => 'integer',
        'cancelled_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $session) {
            if ($session->status !== self::STATUS_DRAFT) {
                throw new RuntimeException("Session berstatus {$session->status} tidak dapat dihapus langsung.");
            }
        });
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isSubmitted(): bool
    {
        return $this->status === self::STATUS_SUBMITTED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function intervals(): HasMany
    {
        return $this->hasMany(OperatorWorkInterval::class, 'work_session_id')->orderBy('start_at');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OperatorWorkSessionItem::class, 'work_session_id')->orderBy('id');
    }

    public function claims(): HasMany
    {
        return $this->hasMany(ProductionClaim::class, 'work_session_id');
    }

    public function productionLogs(): HasMany
    {
        return $this->hasMany(ProductionLog::class, 'work_session_id');
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(MdOperatorMirror::class, 'operator_code', 'code')
            ->withoutGlobalScope(DepartmentScope::class);
    }

    public function processTarget(): BelongsTo
    {
        return $this->belongsTo(ProcessTarget::class, 'process_target_id');
    }
}
