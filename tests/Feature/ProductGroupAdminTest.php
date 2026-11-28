<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\ProductGroupResource;
use App\Models\ProductGroup;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductGroupAdminTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(string $role): User
    {
        $this->seed(RolePermissionSeeder::class);

        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(Role::where('name', $role)->firstOrFail());

        return $user->fresh();
    }

    public function test_super_admin_can_open_the_product_group_list(): void
    {
        $this->actingAs($this->adminUser('super_admin'))
            ->get(ProductGroupResource::getUrl('index'))
            ->assertOk();
    }

    public function test_super_admin_can_open_the_create_and_edit_pages(): void
    {
        $group = ProductGroup::create(['name' => 'Eid Collection', 'slug' => 'eid-collection', 'is_active' => true]);

        $admin = $this->adminUser('super_admin');

        $this->actingAs($admin)->get(ProductGroupResource::getUrl('create'))->assertOk();
        $this->actingAs($admin)->get(ProductGroupResource::getUrl('edit', ['record' => $group]))->assertOk();
    }

    public function test_staff_can_view_but_not_create_product_groups(): void
    {
        $staff = $this->adminUser('staff');

        $this->actingAs($staff);

        $this->assertTrue(ProductGroupResource::canAccess());
        $this->get(ProductGroupResource::getUrl('index'))->assertOk();

        $this->assertFalse(ProductGroupResource::canCreate());
    }

    public function test_customer_cannot_access_the_product_group_resource(): void
    {
        $customer = $this->adminUser('customer');

        $this->actingAs($customer);

        $this->assertFalse(ProductGroupResource::canAccess());
    }
}
