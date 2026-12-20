<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recipes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('output_product_id')->constrained('products')->restrictOnDelete();
            $table->string('name_ckb');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->decimal('expected_yield_quantity', 14, 3)->default(1);
            $table->boolean('is_made_to_order_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('recipe_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recipe_id')->constrained('recipes')->cascadeOnDelete();
            $table->foreignId('ingredient_product_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('production_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('batch_number', 32)->unique();
            $table->string('batch_type', 24)->default('processing'); // processing, meat_cutting
            $table->foreignId('recipe_id')->nullable()->constrained('recipes')->nullOnDelete();
            $table->date('production_date')->index();
            $table->decimal('total_input_weight', 14, 3)->default(0);
            $table->decimal('total_output_weight', 14, 3)->default(0);
            $table->decimal('waste_weight', 14, 3)->default(0);
            $table->decimal('yield_percentage', 6, 2)->default(0);
            $table->bigInteger('total_input_cost')->default(0);
            $table->string('cost_allocation_method', 24)->default('by_weight');
            $table->string('status', 20)->default('confirmed');
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('production_inputs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_batch_id')->constrained('production_batches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('inventory_batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
            $table->decimal('base_quantity', 14, 3);
            $table->decimal('unit_cost', 14, 4);
            $table->bigInteger('total_cost');
            $table->timestamps();
        });

        Schema::create('production_outputs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_batch_id')->constrained('production_batches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('output_type', 24)->default('finished_product'); // finished_product, cut, by_product
            $table->decimal('base_quantity', 14, 3);
            $table->decimal('allocated_unit_cost', 14, 4);
            $table->bigInteger('allocated_total_cost');
            $table->date('expiry_date')->nullable();
            $table->foreignId('created_inventory_batch_id')->nullable()->constrained('inventory_batches')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name_ckb');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->string('classification', 24)->default('operating_expense'); // operating_expense, capital_equipment, owner_withdrawal
            $table->foreignId('gl_account_id')->constrained('chart_of_accounts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->string('expense_number', 32)->unique();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->restrictOnDelete();
            $table->string('description');
            $table->bigInteger('amount');
            $table->date('expense_date')->index();
            $table->string('payment_method', 24)->default('cash');
            $table->foreignId('financial_account_id')->constrained('financial_accounts')->restrictOnDelete();
            $table->foreignId('cash_register_session_id')->nullable()->constrained('cash_register_sessions')->nullOnDelete();
            $table->boolean('is_recurring')->default(false);
            $table->string('recurrence_interval', 24)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('approval_status', 20)->default('approved');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('production_outputs');
        Schema::dropIfExists('production_inputs');
        Schema::dropIfExists('production_batches');
        Schema::dropIfExists('recipe_items');
        Schema::dropIfExists('recipes');
    }
};
