<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\ProductGroupResource\Pages\CreateProductGroup;
use App\Filament\Resources\ProductGroupResource\Pages\EditProductGroup;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductTranslation;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductGroupAdminFormTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::where('name', 'super_admin')->firstOrFail());
        $this->actingAs($admin->fresh());

        $this->category = Category::create(['is_active' => true, 'sort_order' => 0]);
        CategoryTranslation::create([
            'category_id' => $this->category->id,
            'locale' => 'en',
            'name' => 'Dresses',
            'slug' => 'dresses',
        ]);
    }

    private function product(string $sku, string $name): Product
    {
        $product = Product::create([
            'category_id' => $this->category->id,
            'sku' => $sku,
            'price' => 1000,
            'stock' => 5,
            'is_active' => true,
        ]);

        ProductTranslation::create([
            'product_id' => $product->id,
            'locale' => 'en',
            'name' => $name,
            'slug' => str($name)->slug(),
        ]);

        return $product;
    }

    public function test_creating_a_group_attaches_the_selected_products(): void
    {
        $first = $this->product('YC-1', 'Eid Gown');
        $second = $this->product('YC-2', 'Eid Abaya');

        Livewire::test(CreateProductGroup::class)
            ->fillForm([
                'name' => 'Eid Collection',
                'slug' => 'eid-collection',
                'is_active' => true,
                'sort_order' => 0,
                'product_ids' => [$first->id, $second->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $group = ProductGroup::where('slug', 'eid-collection')->firstOrFail();

        $this->assertSame([$first->id, $second->id], $group->products()->pluck('products.id')->all());
    }

    public function test_editing_a_group_replaces_its_products(): void
    {
        $first = $this->product('YC-1', 'Eid Gown');
        $second = $this->product('YC-2', 'Eid Abaya');

        $group = ProductGroup::create(['name' => 'Eid Collection', 'slug' => 'eid-collection', 'is_active' => true]);
        $group->syncProductsInOrder([$first->id]);

        Livewire::test(EditProductGroup::class, ['record' => $group->getKey()])
            ->assertFormSet(['product_ids' => [$first->id]])
            ->fillForm(['product_ids' => [$second->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$second->id], $group->fresh()->products()->pluck('products.id')->all());
    }

    public function test_duplicate_group_slugs_are_rejected(): void
    {
        ProductGroup::create(['name' => 'Eid Collection', 'slug' => 'eid-collection', 'is_active' => true]);

        Livewire::test(CreateProductGroup::class)
            ->fillForm([
                'name' => 'Another',
                'slug' => 'eid-collection',
            ])
            ->call('create')
            ->assertHasFormErrors(['slug']);
    }

    public function test_product_form_assigns_groups_from_the_product_side(): void
    {
        $group = ProductGroup::create(['name' => 'Eid Collection', 'slug' => 'eid-collection', 'is_active' => true]);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'sku' => 'YC-NEW',
                'category_id' => $this->category->id,
                'translation_name' => 'New Gown',
                'translation_slug' => 'new-gown',
                'price' => 1200,
                'stock' => 3,
                'groups' => [$group->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('sku', 'YC-NEW')->firstOrFail();

        $this->assertSame([$group->id], $product->groups()->pluck('product_groups.id')->all());
    }

    public function test_product_edit_form_keeps_existing_group_assignments(): void
    {
        $product = $this->product('YC-1', 'Eid Gown');
        $group = ProductGroup::create(['name' => 'Eid Collection', 'slug' => 'eid-collection', 'is_active' => true]);
        $group->syncProductsInOrder([$product->id]);

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->assertFormSet(['groups' => [$group->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$group->id], $product->fresh()->groups()->pluck('product_groups.id')->all());
    }
}
