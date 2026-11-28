<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;

/**
 * Supplies the home page "Best Deals" section.
 *
 * The pool is the deepest-discounted active products; the order shown to a
 * visitor is a shuffle of that pool. The shuffle is derived from a seed that
 * travels with the "Load More" request, so paging never repeats or skips a
 * product the way `ORDER BY RAND()` would.
 */
final class BestDealsService
{
    /** Products revealed per click. */
    public const PER_PAGE = 10;

    /** Hard ceiling on how deep the section can go. */
    public const MAX_POOL = 100;

    /**
     * Resolved pool for this request only, so page()/hasMore()/lastPage()
     * don't each re-run the same query.
     *
     * @var array<int, int>|null
     */
    private ?array $pool = null;

    /** A fresh shuffle key for one visitor's session of clicking. */
    public function newSeed(): int
    {
        return random_int(1, 999_999);
    }

    /**
     * Candidate product IDs, deepest discount first.
     *
     * @return array<int, int>
     */
    public function poolIds(): array
    {
        return $this->pool ??= Product::active()
            ->inStock()
            ->whereNotNull('sale_price')
            ->whereColumn('sale_price', '<', 'price')
            ->orderByRaw('((price - sale_price) / price) DESC')
            ->orderBy('id')
            ->limit(self::MAX_POOL)
            ->pluck('id')
            ->all();
    }

    /**
     * The pool in the order this seed produces. Pure: the same seed always
     * yields the same order, with no reliance on DB randomness or session state.
     *
     * @return array<int, int>
     */
    public function orderedIds(int $seed): array
    {
        $ids = $this->poolIds();

        usort($ids, fn (int $a, int $b): int => crc32($seed.'-'.$a) <=> crc32($seed.'-'.$b));

        return $ids;
    }

    /**
     * One page of deals, already ordered for display.
     *
     * @return Collection<int, Product>
     */
    public function page(int $seed, int $page = 1): Collection
    {
        $ids = array_slice($this->orderedIds($seed), ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        if ($ids === []) {
            return Product::query()->whereRaw('1 = 0')->get();
        }

        $position = array_flip($ids);

        return Product::query()
            ->whereIn('id', $ids)
            ->with(['primaryImage', 'translations'])
            ->get()
            ->sortBy(fn (Product $product): int => $position[$product->id])
            ->values();
    }

    /** Whether a further page exists after the given one. */
    public function hasMore(int $page = 1): bool
    {
        return count($this->poolIds()) > $page * self::PER_PAGE;
    }

    public function lastPage(): int
    {
        return (int) max(1, ceil(count($this->poolIds()) / self::PER_PAGE));
    }
}
