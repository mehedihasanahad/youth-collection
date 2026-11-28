<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * One-off, additive seeder for the permissions introduced with product groups
 * and admin-added reviews.
 *
 * Unlike RolePermissionSeeder this never calls syncPermissions() and never
 * deletes anything, so hand-tuned role permissions in production are preserved.
 */
class AddCatalogPermissionsSeeder extends Seeder
{
    private const NEW_PERMISSIONS = [
        'view_product_groups',
        'create_product_groups',
        'edit_product_groups',
        'delete_product_groups',
        'create_reviews',
    ];

    /** Granted automatically; every other role is left alone. */
    private const GRANTS = [
        'super_admin' => self::NEW_PERMISSIONS,
        'admin' => self::NEW_PERMISSIONS,
        'staff' => ['view_product_groups'],
    ];

    public function run(): void
    {
        foreach (self::NEW_PERMISSIONS as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        foreach (self::GRANTS as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();

            if (! $role) {
                continue;
            }

            // givePermissionTo is additive — existing permissions stay as they are.
            $role->givePermissionTo($permissions);
        }

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->command?->info('  Product group & review permissions added.');
    }
}
