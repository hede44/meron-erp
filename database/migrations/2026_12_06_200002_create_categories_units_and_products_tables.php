<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('slug', 100)->unique();
            $table->string('name_ckb');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->integer('sort_order')->default(0);
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name_ckb');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->string('symbol_ckb', 20);
            $table->string('symbol_en', 20);
            $table->boolean('is_weight')->default(false);
            $table->boolean('allow_decimal')->default(false);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('sku', 64)->unique();
            $table->string('primary_barcode', 64)->nullable()->index();
            $table->string('name_ckb');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('brand', 100)->nullable();
            $table->string('product_type', 32)->index();
            $table->foreignId('base_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('default_purchase_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('default_selling_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('average_cost', 14, 4)->default(0);
            $table->decimal('last_purchase_cost', 14, 4)->default(0);
            $table->bigInteger('retail_price')->default(0);
            $table->bigInteger('wholesale_price')->default(0);
            $table->bigInteger('min_selling_price')->default(0);
            $table->decimal('min_stock_level', 14, 3)->default(0);
            $table->boolean('track_inventory')->default(true);
            $table->boolean('track_expiry')->default(true);
            $table->boolean('track_batches')->default(true);
            $table->boolean('is_made_to_order')->default(false);
            $table->unsignedBigInteger('recipe_id')->nullable()->index();
            $table->boolean('show_in_pos_quick')->default(false)->index();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_barcodes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('barcode', 64)->unique();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->boolean('is_scale_code')->default(false);
            $table->string('scale_plu_code', 16)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('product_unit_conversions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('from_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('to_base_factor', 14, 4);
            $table->boolean('is_purchase_allowed')->default(true);
            $table->boolean('is_sale_allowed')->default(true);
            $table->timestamps();

            $table->unique(['product_id', 'from_unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_unit_conversions');
        Schema::dropIfExists('product_barcodes');
        Schema::dropIfExists('products');
        Schema::dropIfExists('units');
        Schema::dropIfExists('categories');
    }
};
