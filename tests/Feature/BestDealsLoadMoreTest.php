<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Product;
use App\Models\ProductTranslation;
use App\Services\BestDealsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BestDealsLoadMoreTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->category = Category::create(['is_active' => true, 'sort_order' => 0]);
        CategoryTranslation::create([
            'category_id' => $this->category->id,
            'locale' => 'en',
            'name' => 'Dresses',
            'slug' => 'dresses',
        ]);
    }

    private function product(string $sku, array $attributes = []): Product
    {
        $product = Product::create(array_merge([
            'category_id' => $this->category->id,
            'sku' => $sku,
            'price' => 1000,
            'sale_price' => 700,
            'stock' => 5,
            'is_active' => true,
        ], $attributes));

        ProductTranslation::create([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => 'Deal '.$sku,
            'slug' => 'deal-'.strtolower($sku),
        ]);

        return $product;
    }

    private function makeDeals(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->product('YC-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT));
        }
    }

    public function test_home_page_shows_ten_deals_and_a_load_more_button(): void
    {
        $this->makeDeals(25);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertViewHas('onSaleProducts', fn ($products) => $products->count() === 10);
        $response->assertViewHas('dealsHasMore', true);
        $response->assertSee('id="best-deals-load-more"', escape: false);
        $response->assertSee(route('deals.load-more'), escape: false);
        $response->assertSee(route('shop.category', ['sort' => 'discount']), escape: false);
    }

    public function test_the_load_more_button_is_absent_when_everything_already_fits(): void
    {
        $this->makeDeals(8);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertViewHas('onSaleProducts', fn ($products) => $products->count() === 8);
        $response->assertViewHas('dealsHasMore', false);
        $response->assertDontSee('id="best-deals-load-more"', escape: false);

        // "View All" stays, even with nothing left to load.
        $response->assertSee(route('shop.category', ['sort' => 'discount']), escape: false);
        $response->assertSee(__('front.view_all'), escape: false);
    }

    public function test_load_more_returns_the_next_ten_cards(): void
    {
        $this->makeDeals(25);

        $deals = app(BestDealsService::class);
        $seed = 4242;

        $firstPageIds = $deals->page($seed, 1)->pluck('id')->all();

        $response = $this->getJson(route('deals.load-more', ['page' => 2, 'seed' => $seed]));

        $response->assertOk();
        $response->assertJsonStructure(['html', 'has_more', 'next_page']);
        $this->assertTrue($response->json('has_more'));
        $this->assertSame(3, $response->json('next_page'));

        $secondPageIds = $deals->page($seed, 2)->pluck('id')->all();

        $this->assertCount(10, $secondPageIds);
        $this->assertSame([], array_intersect($firstPageIds, $secondPageIds));

        // The returned markup is the rendered cards for exactly those products.
        foreach ($deals->page($seed, 2) as $product) {
            $response->assertSee('Deal '.$product->sku, escape: false);
        }
    }

    public function test_the_last_page_reports_no_more_results(): void
    {
        $this->makeDeals(25);

        $response = $this->getJson(route('deals.load-more', ['page' => 3, 'seed' => 99]));

        $response->assertOk();
        $this->assertFalse($response->json('has_more'));
    }

    public function test_paging_never_repeats_or_skips_a_product(): void
    {
        $this->makeDeals(25);

        $deals = app(BestDealsService::class);
        $seed = 777;

        $seen = [];
        foreach ([1, 2, 3] as $page) {
            $seen = array_merge($seen, $deals->page($seed, $page)->pluck('id')->all());
        }

        $this->assertCount(25, $seen);
        $this->assertCount(25, array_unique($seen));
    }

    public function test_the_order_is_shuffled_but_stable_for_one_seed(): void
    {
        $this->makeDeals(25);

        $deals = app(BestDealsService::class);

        $first = $deals->orderedIds(111);
        $again = $deals->orderedIds(111);
        $other = $deals->orderedIds(222);

        $this->assertSame($first, $again, 'the same seed must give the same order');
        $this->assertNotSame($first, $other, 'a different seed should reshuffle');

        // Both orders hold the same products — only the sequence differs.
        $sortedFirst = $first;
        $sortedOther = $other;
        sort($sortedFirst);
        sort($sortedOther);
        $this->assertSame($sortedFirst, $sortedOther);
    }

    public function test_only_active_in_stock_discounted_products_are_offered(): void
    {
        $deal = $this->product('YC-DEAL');
        $this->product('YC-NO-DISCOUNT', ['sale_price' => null]);
        $this->product('YC-SAME-PRICE', ['sale_price' => 1000]);
        $this->product('YC-OUT-OF-STOCK', ['stock' => 0]);
        $this->product('YC-INACTIVE', ['is_active' => false]);

        $this->assertSame([$deal->id], app(BestDealsService::class)->poolIds());
    }

    public function test_load_more_rejects_a_bad_page_or_seed(): void
    {
        $this->makeDeals(25);

        $this->getJson(route('deals.load-more', ['page' => 1, 'seed' => 5]))
            ->assertStatus(422);

        $this->getJson(route('deals.load-more', ['page' => 99, 'seed' => 5]))
            ->assertStatus(422);

        $this->getJson(route('deals.load-more', ['page' => 2]))
            ->assertStatus(422);

        $this->getJson(route('deals.load-more', ['page' => 2, 'seed' => 'abc']))
            ->assertStatus(422);
    }
}
