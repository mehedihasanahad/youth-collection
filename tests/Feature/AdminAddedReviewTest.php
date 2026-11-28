<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ReviewSource;
use App\Filament\Resources\ReviewResource;
use App\Filament\Resources\ReviewResource\Pages\CreateReview;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\Product;
use App\Models\ProductTranslation;
use App\Models\Review;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAddedReviewTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $category = Category::create(['is_active' => true, 'sort_order' => 0]);
        CategoryTranslation::create([
            'category_id' => $category->id,
            'locale' => 'en',
            'name' => 'Dresses',
            'slug' => 'dresses',
        ]);

        $this->product = Product::create([
            'category_id' => $category->id,
            'sku' => 'YC-100',
            'price' => 1500,
            'stock' => 10,
            'is_active' => true,
        ]);

        foreach (['en', 'bn'] as $locale) {
            ProductTranslation::create([
                'product_id' => $this->product->id,
                'locale' => $locale,
                'name' => 'Eid Gown',
                'slug' => 'eid-gown',
            ]);
        }
    }

    private function adminUser(string $role = 'super_admin'): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::where('name', $role)->firstOrFail());

        return $user->fresh();
    }

    private function manualReview(array $attributes = []): Review
    {
        return Review::create(array_merge([
            'product_id' => $this->product->id,
            'user_id' => null,
            'author_name' => 'Rahim from Facebook',
            'source' => ReviewSource::Admin,
            'rating' => 5,
            'title' => 'Great quality',
            'body' => 'Fabric is excellent, delivery was fast.',
            'is_approved' => true,
        ], $attributes));
    }

    public function test_an_admin_added_review_shows_on_the_product_page_under_the_typed_name(): void
    {
        $this->manualReview();

        $response = $this->get(route('product.show', 'eid-gown'));

        $response->assertOk();
        $response->assertSee('Rahim from Facebook');
        $response->assertSee('Fabric is excellent, delivery was fast.');
    }

    public function test_an_admin_added_review_counts_towards_the_rating_summary(): void
    {
        $customer = User::factory()->create();
        Review::create([
            'product_id' => $this->product->id,
            'user_id' => $customer->id,
            'rating' => 3,
            'body' => 'It was fine.',
            'is_approved' => true,
        ]);

        $this->manualReview(['rating' => 5]);

        $response = $this->get(route('product.show', 'eid-gown'));

        $response->assertOk();
        $response->assertViewHas('reviewCount', 2);
        $response->assertViewHas('avgRating', 4.0);
    }

    public function test_an_unapproved_admin_review_stays_hidden(): void
    {
        $this->manualReview(['is_approved' => false, 'author_name' => 'Hidden Reviewer']);

        $this->get(route('product.show', 'eid-gown'))
            ->assertOk()
            ->assertDontSee('Hidden Reviewer');
    }

    public function test_an_admin_added_review_is_not_marked_as_a_verified_purchase(): void
    {
        $review = $this->manualReview();

        $this->assertFalse($review->is_verified_purchase);
        $this->assertSame(ReviewSource::Admin, $review->source);
        $this->assertNull($review->user_id);
    }

    public function test_customer_reviews_still_display_their_account_name(): void
    {
        $customer = User::factory()->create(['name' => 'Karim Ahmed']);

        Review::create([
            'product_id' => $this->product->id,
            'user_id' => $customer->id,
            'rating' => 4,
            'body' => 'Nice product.',
            'is_approved' => true,
        ]);

        $this->get(route('product.show', 'eid-gown'))
            ->assertOk()
            ->assertSee('Karim Ahmed');
    }

    public function test_home_page_testimonials_render_admin_added_reviews(): void
    {
        $this->manualReview(['author_name' => 'Shanta Islam']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Shanta Islam');
    }

    public function test_admin_can_create_a_review_through_the_panel(): void
    {
        $this->actingAs($this->adminUser());

        Livewire::test(CreateReview::class)
            ->fillForm([
                'product_id' => $this->product->id,
                'author_name' => 'Nusrat Jahan',
                'created_at' => now()->subMonth(),
                'rating' => 5,
                'title' => 'Loved it',
                'body' => 'Ordered through Facebook, got exactly what was shown.',
                'is_approved' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $review = Review::firstOrFail();

        $this->assertNull($review->user_id);
        $this->assertNull($review->order_id);
        $this->assertSame('Nusrat Jahan', $review->author_name);
        $this->assertSame(ReviewSource::Admin, $review->source);
        $this->assertTrue($review->is_approved);
        $this->assertSame($this->product->id, $review->product_id);
    }

    public function test_the_reviewer_name_is_required_when_adding_a_review(): void
    {
        $this->actingAs($this->adminUser());

        Livewire::test(CreateReview::class)
            ->fillForm([
                'product_id' => $this->product->id,
                'rating' => 5,
                'body' => 'No name given.',
            ])
            ->call('create')
            ->assertHasFormErrors(['author_name']);
    }

    public function test_editing_a_customer_review_keeps_its_author(): void
    {
        $customer = User::factory()->create(['name' => 'Karim Ahmed']);
        $review = Review::create([
            'product_id' => $this->product->id,
            'user_id' => $customer->id,
            'rating' => 4,
            'body' => 'Nice product.',
            'is_approved' => false,
        ]);

        $this->actingAs($this->adminUser());

        Livewire::test(ReviewResource\Pages\EditReview::class, ['record' => $review->getKey()])
            ->fillForm(['is_approved' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $review->refresh();

        $this->assertTrue($review->is_approved);
        $this->assertSame($customer->id, $review->user_id);
        $this->assertSame('Karim Ahmed', $review->author_display_name);
        $this->assertSame(ReviewSource::Customer, $review->source);
    }

    public function test_staff_cannot_create_reviews(): void
    {
        $this->actingAs($this->adminUser('staff'));

        $this->assertTrue(ReviewResource::canAccess());
        $this->assertFalse(ReviewResource::canCreate());
    }
}
