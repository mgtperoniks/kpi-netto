<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClaimAuditLog extends Model
{
    protected $table = 'claim_audit_logs';

    public $timestamps = false;

    protected $fillable = [
        'production_claim_id',
        'action',
        'actor_id',
        'actor_name',
        'reason',
        'old_values',
        'new_values',
        'ip_address',
        'created_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    public function claim()
    {
        return $this->belongsTo(ProductionClaim::class, 'production_claim_id');
    }
}
