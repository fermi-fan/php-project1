<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderDelivery extends Model
{
    protected $fillable = ['order_id', 'seller_id', 'masked_account', 'secret_payload'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
