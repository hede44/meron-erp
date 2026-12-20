<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meat_stock_pools', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name_ckb');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('average_cost', 14, 4)->default(0);
            $table->decimal('last_purchase_cost', 14, 4)->default(0);
            $table->decimal('min_stock_level', 14, 3)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('meat_stock_pool_id')
                ->nullable()
                ->after('category_id')
                ->constrained('meat_stock_pools')
                ->nullOnDelete();
            $table->string('inventory_mode', 24)->default('individual')->after('meat_stock_pool_id')->index();
        });

        Schema::table('inventory_batches', function (Blueprint $table): void {
            $table->foreignId('meat_stock_pool_id')
                ->nullable()
                ->after('product_id')
                ->constrained('meat_stock_pools')
                ->nullOnDelete();
            $table->index(['branch_id', 'meat_stock_pool_id', 'status', 'expiry_date'], 'idx_batches_pool_fefo');
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->foreignId('meat_stock_pool_id')
                ->nullable()
                ->after('product_id')
                ->constrained('meat_stock_pools')
                ->nullOnDelete();
            $table->index(['branch_id', 'meat_stock_pool_id', 'created_at'], 'idx_movements_pool_date');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropIndex('idx_movements_pool_date');
            $table->dropConstrainedForeignId('meat_stock_pool_id');
        });

        Schema::table('inventory_batches', function (Blueprint $table): void {
            $table->dropIndex('idx_batches_pool_fefo');
            $table->dropConstrainedForeignId('meat_stock_pool_id');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('inventory_mode');
            $table->dropConstrainedForeignId('meat_stock_pool_id');
        });

        Schema::dropIfExists('meat_stock_pools');
    }
};
