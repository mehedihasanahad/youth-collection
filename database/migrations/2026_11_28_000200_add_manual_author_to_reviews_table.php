<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            // Display name for reviews collected off-site (Facebook, etc.)
            // and entered by an admin. Null for real customer reviews.
            $table->string('author_name', 191)->nullable()->after('user_id');
            $table->string('source', 20)->default('customer')->after('author_name');
        });

        // Admin-entered reviews have no account behind them, so user_id must
        // become nullable. The foreign key itself is kept exactly as it was.
        if (DB::getDriverName() === 'mysql') {
            Schema::table('reviews', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
            });

            Schema::table('reviews', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable()->change();
                $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
            });
        } else {
            Schema::table('reviews', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        // user_id cannot go back to NOT NULL while admin-entered reviews exist,
        // so those rows (and only those) are removed on rollback.
        DB::table('reviews')->whereNull('user_id')->delete();

        if (DB::getDriverName() === 'mysql') {
            Schema::table('reviews', function (Blueprint $table) {
                $table->dropForeign(['user_id']);
            });

            Schema::table('reviews', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
                $table->foreign('user_id')->references('id')->on('users')->onDelete('restrict');
            });
        } else {
            Schema::table('reviews', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
            });
        }

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropColumn(['author_name', 'source']);
        });
    }
};
