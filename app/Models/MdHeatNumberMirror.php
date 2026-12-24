<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MdHeatNumberMirror extends Model
{
    protected $table = 'md_heat_numbers_mirror';

    protected $fillable = [
        'traveler_number',
        'heat_number',
        'kode_produksi',
        'heat_date',
        'item_code',
        'item_name',
        'size',
        'customer',
        'line',
        'cor_qty',
        'status',
        'source_updated_at',
        'last_sync_at',
    ];

    protected $casts = [
        'heat_date' => 'date',
        'source_updated_at' => 'datetime',
        'last_sync_at' => 'datetime',
        'cor_qty' => 'integer',
    ];

    /**
     * Relation to Item (Mirror)
     */
    public function item()
    {
        return $this->belongsTo(MdItemMirror::class, 'item_code', 'code');
    }
}
