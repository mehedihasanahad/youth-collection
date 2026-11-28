<?php

namespace App\Models;

use App\Enums\ReviewSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Review extends Model
{
    protected $fillable = [
        'product_id', 'user_id', 'order_id', 'author_name', 'source',
        'rating', 'title', 'body', 'is_approved', 'helpful_count',
    ];

    protected function casts(): array
    {
        return [
            'is_approved' => 'boolean',
            'source'      => ReviewSource::class,
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(ReviewVote::class);
    }

    public function scopeApproved($query)
    {
        return $query->where('is_approved', true);
    }

    /** Reviews entered in the admin panel from an off-site source. */
    public function scopeAdminAdded($query)
    {
        return $query->where('source', ReviewSource::Admin->value);
    }

    /**
     * Name to show on the storefront: the customer account name for real
     * reviews, the typed-in name for admin-added ones.
     */
    public function getAuthorDisplayNameAttribute(): string
    {
        return $this->user?->name
            ?? ($this->author_name ?: __('front.review_anonymous'));
    }

    public function getIsVerifiedPurchaseAttribute(): bool
    {
        return $this->order_id !== null;
    }
}
