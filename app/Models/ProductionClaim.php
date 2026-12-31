<?php

namespace App\Models;

use App\Traits\HasDepartmentScope;
use Illuminate\Database\Eloquent\Model;

class ProductionClaim extends Model
{
    use HasDepartmentScope;

    protected $table = 'production_claims';

    protected $fillable = [
        'work_session_id',
        'work_session_item_id',
        'department_code',
        'traveler_number',
        'heat_number_mirror_id',
        'heat_number',
        'item_code',
        'item_name',
        'production_date',
        'process_target_id',
        'process_name',
        'operator_code',
        'time_start',
        'time_end',
        'work_hours',
        'reference_qty',
        'actual_ok_qty',
        'reject_qty',
        'reject_reason',
        'override_reason',
        'status',
        'idempotency_key',
        'created_by',
        'created_by_name',
        'cancelled_by',
        'cancelled_at',
        'cancel_reason',
    ];

    protected $casts = [
        'production_date' => 'date',
        'work_hours' => 'float',
        'reference_qty' => 'integer',
        'actual_ok_qty' => 'integer',
        'reject_qty' => 'integer',
        'cancelled_at' => 'datetime',
    ];

    public function auditLogs()
    {
        return $this->hasMany(ClaimAuditLog::class, 'production_claim_id')->orderByDesc('id');
    }

    public function operator()
    {
        return $this->belongsTo(MdOperatorMirror::class, 'operator_code', 'code')
            ->withoutGlobalScope(\App\Models\Scopes\DepartmentScope::class);
    }

    public function heatNumberMirror()
    {
        return $this->belongsTo(MdHeatNumberMirror::class, 'heat_number_mirror_id');
    }

    public function processTarget()
    {
        return $this->belongsTo(ProcessTarget::class, 'process_target_id');
    }

    public function productionLog()
    {
        return $this->hasOne(ProductionLog::class, 'production_claim_id');
    }

    public function workSession()
    {
        return $this->belongsTo(OperatorWorkSession::class, 'work_session_id');
    }

    public function workSessionItem()
    {
        return $this->belongsTo(OperatorWorkSessionItem::class, 'work_session_item_id');
    }
}
