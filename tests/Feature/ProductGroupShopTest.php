<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductTranslation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductGroupShopTest extends TestCase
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

    private function product(string $sku, string $name, bool $active = true): Product
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'sku' => $sku,
            'price' => 1000,
            'stock' => 10,
            'is_active' => $active,
        ]);

        foreach (['en', 'bn'] as $locale) {
            ProductTranslation::create([
                'product_id' => $product->id,
                'locale' => $locale,
                'name' => $name,
                'slug' => str($name)->slug().'-'.strtolower($sku),
            ]);
        }

        return $product;
    }

    private function group(string $name, string $slug, bool $active = true): ProductGroup
    {
        return ProductGroup::create([
            'name' => $name,
            'slug' => $slug,
            'is_active' => $active,
        ]);
    }

    public function test_product_list_shows_only_products_of_the_requested_group(): void
    {
        $inGroup = $this->product('YC-IN', 'Eid Gown');
        $outOfGroup = $this->product('YC-OUT', 'Winter Coat');

        $group = $this->group('Eid Collection', 'eid-collection');
        $group->syncProductsInOrder([$inGroup->id]);

        $response = $this->get(route('shop.category', ['group' => 'eid-collection']));

        $response->assertOk();
        $response->assertSee('Eid Gown');
        $response->assertDontSee('Winter Coat');

        // Both products are live — only the group filter hides the second one.
        $this->get(route('shop.category'))
            ->assertSee('Eid Gown')
            ->assertSee('Winter Coat');

        $this->assertNotSame($inGroup->id, $outOfGroup->id);
    }

    public function test_group_filter_combines_with_the_category_filter(): void
    {
        $other = Category::create(['is_active' => true, 'sort_order' => 0]);
        CategoryTranslation::create([
            'category_id' => $other->id,
            'locale' => 'en',
            'name' => 'Shoes',
            'slug' => 'shoes',
        ]);

        $dress = $this->product('YC-D', 'Eid Gown');
        $shoe = Product::create([
            'category_id' => $other->id,
            'sku' => 'YC-S',
            'price' => 2000,
            'stock' => 5,
            'is_active' => true,
        ]);
        ProductTranslation::create([
            'product_id' => $shoe->id,
            'locale' => 'en',
            'name' => 'Eid Sandals',
            'slug' => 'eid-sandals',
        ]);

        $group = $this->group('Eid Collection', 'eid-collection');
        $group->syncProductsInOrder([$dress->id, $shoe->id]);

        $response = $this->get(route('shop.category', [
            'category' => 'dresses',
            'group' => 'eid-collection',
        ]));

        $response->assertOk();
        $response->assertSee('Eid Gown');
        $response->assertDontSee('Eid Sandals');
    }

    public function test_unknown_or_inactive_group_falls_back_to_the_full_product_list(): void
    {
        $product = $this->product('YC-1', 'Eid Gown');

        $hidden = $this->group('Hidden Group', 'hidden-group', active: false);
        $hidden->syncProductsInOrder([$product->id]);

        $this->get(route('shop.category', ['group' => 'hidden-group']))
            ->assertOk()
            ->assertSee('Eid Gown');

        $this->get(route('shop.category', ['group' => 'does-not-exist']))
            ->assertOk()
            ->assertSee('Eid Gown');
    }

    public function test_sidebar_lists_active_groups_that_have_active_products(): void
    {
        $product = $this->product('YC-1', 'Eid Gown');

        $withProducts = $this->group('Eid Collection', 'eid-collection');
        $withProducts->syncProductsInOrder([$product->id]);

        $this->group('Empty Collection', 'empty-collection');
        $this->group('Inactive Collection', 'inactive-collection', active: false);

        $response = $this->get(route('shop.category'));

        $response->assertOk();
        $response->assertSee('Eid Collection');
        $response->assertDontSee('Empty Collection');
        $response->assertDontSee('Inactive Collection');
    }

    public function test_group_list_hides_groups_whose_products_are_all_inactive(): void
    {
        $inactiveProduct = $this->product('YC-OFF', 'Archived Gown', active: false);

        $group = $this->group('Archive', 'archive');
        $group->syncProductsInOrder([$inactiveProduct->id]);

        $this->get(route('shop.category'))
            ->assertOk()
            ->assertDontSee('Archive');
    }

    public function test_group_membership_is_stored_in_the_order_it_was_given(): void
    {
        $first = $this->product('YC-1', 'First');
        $second = $this->product('YC-2', 'Second');

        $group = $this->group('Eid Collection', 'eid-collection');
        $group->syncProductsInOrder([$second->id, $first->id]);

        $this->assertSame(
            [$second->id, $first->id],
            $group->products()->pluck('products.id')->all()
        );

        // Re-syncing replaces membership rather than appending duplicates.
        $group->syncProductsInOrder([$first->id]);

        $this->assertSame([$first->id], $group->products()->pluck('products.id')->all());
        $this->assertDatabaseCount('product_group_product', 1);
    }

    public function test_deleting_a_group_leaves_its_products_untouched(): void
    {
        $product = $this->product('YC-1', 'Eid Gown');

        $group = $this->group('Eid Collection', 'eid-collection');
        $group->syncProductsInOrder([$product->id]);

        $group->delete();

        $this->assertDatabaseCount('product_group_product', 0);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'deleted_at' => null]);
    }
}
