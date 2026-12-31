<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OperatorWorkInterval extends Model
{
    protected $table = 'operator_work_intervals';

    protected $fillable = [
        'work_session_id',
        'start_at',
        'end_at',
        'work_seconds',
    ];

    protected $casts = [
        'work_session_id' => 'integer',
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'work_seconds' => 'integer',
    ];

    /**
     * Derived work hours from work_seconds (single source of truth).
     */
    public function getWorkHoursAttribute(): float
    {
        return round(((int) $this->work_seconds) / 3600, 2);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(OperatorWorkSession::class, 'work_session_id');
    }

    public function productionLog(): HasOne
    {
        return $this->hasOne(ProductionLog::class, 'work_session_interval_id');
    }
}
