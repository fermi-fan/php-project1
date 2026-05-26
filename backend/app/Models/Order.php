<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    public const STATUS_CREATED = 'created';

    public const STATUS_PAID_MOCK = 'paid_mock';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_DISPUTED = 'disputed';

    public const STATUS_RESOLVED_REFUND = 'resolved_refund';

    public const STATUS_RESOLVED_RELEASE = 'resolved_release';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'account_listing_id',
        'buyer_id',
        'seller_id',
        'amount',
        'status',
        'paid_at',
        'delivered_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'delivered_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(AccountListing::class, 'account_listing_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(OrderDelivery::class);
    }
}
