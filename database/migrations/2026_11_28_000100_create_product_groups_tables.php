<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 191);
            $table->string('slug', 191)->unique();
            $table->string('description')->nullable();
            $table->tinyInteger('is_active')->default(1);
            $table->smallInteger('sort_order')->unsigned()->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order'], 'idx_product_groups_active_sort');
        });

        Schema::create('product_group_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_group_id')
                ->constrained('product_groups')
                ->cascadeOnDelete();
            $table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();
            $table->smallInteger('sort_order')->unsigned()->default(0);

            // One membership per (group, product); also the lookup index for
            // "products in group X" (leftmost column of the composite key).
            $table->unique(['product_group_id', 'product_id'], 'udx_pgp_group_product');
            // Reverse lookup: "groups of product Y".
            $table->index(['product_id', 'product_group_id'], 'idx_pgp_product_group');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_group_product');
        Schema::dropIfExists('product_groups');
    }
};
