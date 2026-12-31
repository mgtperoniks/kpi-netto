<?php

namespace App\Models;

use App\Traits\HasDepartmentScope;
use Illuminate\Database\Eloquent\Model;

class ProductionLog extends Model
{
    use \App\Traits\LoggableTrait, HasDepartmentScope;

    protected $fillable = [
        'production_claim_id',
        'work_session_id',
        'work_session_interval_id',
        'department_code',
        'production_date',
        'shift',
        'operator_code',
        'machine_code',
        'item_code',
        'heat_number',
        'traveler_number',
        'size',
        'customer',
        'line',
        'time_start',
        'time_end',
        'work_hours',
        'cycle_time_used_sec',
        'target_qty',
        'actual_qty',
        'achievement_percent',
        'remark',
        'note',
    ];

    public function getMachineCodeAttribute($value)
    {
        return ($value !== null && $value !== '') ? strtoupper((string) $value) : null;
    }

    public function getItemCodeAttribute($value)
    {
        return strtoupper($value);
    }

    public function getOperatorCodeAttribute($value)
    {
        return strtoupper($value);
    }

    public function productionClaim()
    {
        return $this->belongsTo(ProductionClaim::class, 'production_claim_id');
    }

    public function machine()
    {
        return $this->belongsTo(MdMachineMirror::class, 'machine_code', 'code');
    }

    public function item()
    {
        return $this->belongsTo(MdItemMirror::class, 'item_code', 'code');
    }

    public function operator()
    {
        return $this->belongsTo(MdOperatorMirror::class, 'operator_code', 'code')
            ->withoutGlobalScope(\App\Models\Scopes\DepartmentScope::class);
    }

    public function workSession()
    {
        return $this->belongsTo(OperatorWorkSession::class, 'work_session_id');
    }

    public function workSessionInterval()
    {
        return $this->belongsTo(OperatorWorkInterval::class, 'work_session_interval_id');
    }
}
