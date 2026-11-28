<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Cache;

/**
 * A curated, admin-managed collection of products (e.g. "Eid Collection",
 * "Winter Picks"). A product may belong to any number of groups.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property bool $is_active
 * @property int $sort_order
 */
class ProductGroup extends Model
{
    /** Cache key holding the shop sidebar group list. */
    public const SIDEBAR_CACHE_KEY = 'shop.sidebar_groups';

    /** Sidebar cache lifetime in seconds. */
    public const SIDEBAR_CACHE_TTL = 600;

    protected $fillable = [
        'name', 'slug', 'description', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_group_product')
            ->withPivot('sort_order')
            ->orderBy('product_group_product.sort_order');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Replace the group's membership with the given products, keeping the
     * given order as the in-group sort order.
     *
     * @param  array<int, int|string>  $productIds
     */
    public function syncProductsInOrder(array $productIds): void
    {
        $payload = [];

        foreach (array_values(array_unique($productIds)) as $index => $productId) {
            $payload[(int) $productId] = ['sort_order' => $index];
        }

        $this->products()->sync($payload);
    }

    /** Drop every cached projection of the group list. */
    public static function flushSidebarCache(): void
    {
        Cache::forget(self::SIDEBAR_CACHE_KEY);
    }
}
