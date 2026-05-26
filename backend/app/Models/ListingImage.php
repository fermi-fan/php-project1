<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingImage extends Model
{
    protected $fillable = ['account_listing_id', 'url', 'sort_order'];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(AccountListing::class, 'account_listing_id');
    }
}
