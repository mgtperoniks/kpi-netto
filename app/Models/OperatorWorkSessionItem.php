<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OperatorWorkSessionItem extends Model
{
    protected $table = 'operator_work_session_items';

    protected $fillable = [
        'work_session_id',
        'traveler_number',
        'heat_number_mirror_id',
        'heat_number',
        'item_code',
        'item_name',
        'reference_qty',
        'actual_ok_qty',
        'reject_qty',
        'reject_reason',
        'override_reason',
    ];

    protected $casts = [
        'work_session_id' => 'integer',
        'heat_number_mirror_id' => 'integer',
        'reference_qty' => 'integer',
        'actual_ok_qty' => 'integer',
        'reject_qty' => 'integer',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(OperatorWorkSession::class, 'work_session_id');
    }

    public function heatNumberMirror(): BelongsTo
    {
        return $this->belongsTo(MdHeatNumberMirror::class, 'heat_number_mirror_id');
    }

    public function claim(): HasOne
    {
        return $this->hasOne(ProductionClaim::class, 'work_session_item_id');
    }
}
