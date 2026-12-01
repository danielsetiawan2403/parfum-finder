<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'perfume_id',
        'user_id',
        'change',
        'stock_before',
        'stock_after',
        'reason',
        'created_at',
    ];

    protected $casts = [
        'change'       => 'integer',
        'stock_before' => 'integer',
        'stock_after'  => 'integer',
        'created_at'   => 'datetime',
    ];

    public function perfume(): BelongsTo
    {
        return $this->belongsTo(Perfume::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
