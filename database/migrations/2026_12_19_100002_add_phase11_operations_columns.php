<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table): void {
            $table->boolean('is_lightweight')->default(false)->after('status')->index();
        });

        Schema::table('purchases', function (Blueprint $table): void {
            $table->string('purchase_category', 24)->default('packaged')->after('purchase_mode')->index();
            $table->string('seller_name', 191)->nullable()->after('supplier_id')->index();
            $table->string('seller_phone', 32)->nullable()->after('seller_name');
            $table->foreignId('meat_stock_pool_id')
                ->nullable()
                ->after('purchase_category')
                ->constrained('meat_stock_pools')
                ->nullOnDelete();
            $table->unsignedInteger('animal_count')->nullable()->after('meat_stock_pool_id');
            $table->decimal('live_weight_kg', 14, 3)->nullable()->after('animal_count');
            $table->decimal('carcass_weight_kg', 14, 3)->nullable()->after('live_weight_kg');
            $table->decimal('usable_weight_kg', 14, 3)->nullable()->after('carcass_weight_kg');
            $table->boolean('is_yield_processed')->default(true)->after('usable_weight_kg');
            $table->bigInteger('transportation_cost')->default(0)->after('discount_amount');
            $table->bigInteger('preparation_cost')->default(0)->after('transportation_cost');
            $table->bigInteger('other_acquisition_cost')->default(0)->after('preparation_cost');
            $table->bigInteger('acquisition_expenses_total')->default(0)->after('other_acquisition_cost');
            $table->string('receipt_path')->nullable()->after('notes');
            $table->boolean('is_locked')->default(false)->after('confirmed_at');
            $table->foreignId('correction_of_purchase_id')
                ->nullable()
                ->after('is_locked')
                ->constrained('purchases')
                ->nullOnDelete();
            $table->foreignId('corrected_by_purchase_id')
                ->nullable()
                ->after('correction_of_purchase_id')
                ->constrained('purchases')
                ->nullOnDelete();
            $table->unsignedInteger('revision_number')->default(1)->after('corrected_by_purchase_id');
        });

        Schema::create('purchase_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->text('reason')->nullable();
            $table->json('before_snapshot');
            $table->json('after_snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('product_price_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('price_type', 24)->index(); // retail, wholesale, min_selling
            $table->bigInteger('old_price')->default(0);
            $table->bigInteger('new_price')->default(0);
            $table->string('reason')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at')->useCurrent()->index();
            $table->timestamps();
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->string('customer_free_name', 191)->nullable()->after('customer_name_snapshot');
            $table->string('invoice_discount_type', 16)->default('fixed')->after('subtotal_amount');
            $table->decimal('invoice_discount_value', 14, 2)->default(0)->after('invoice_discount_type');
            $table->bigInteger('invoice_discount_amount')->default(0)->after('invoice_discount_value');
            $table->foreignId('discount_approved_by')->nullable()->after('confirmed_by')->constrained('users')->nullOnDelete();
            $table->boolean('is_locked')->default(false)->after('confirmed_at');
            $table->foreignId('correction_of_sale_id')->nullable()->after('reversed_sale_id')->constrained('sales')->nullOnDelete();
            $table->foreignId('corrected_by_sale_id')->nullable()->after('correction_of_sale_id')->constrained('sales')->nullOnDelete();
            $table->unsignedInteger('revision_number')->default(1)->after('corrected_by_sale_id');
            $table->unsignedInteger('print_attempts')->default(0)->after('revision_number');
            $table->timestamp('last_printed_at')->nullable()->after('print_attempts');
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->string('discount_type', 16)->default('fixed')->after('unit_price');
            $table->decimal('discount_value', 14, 2)->default(0)->after('discount_type');
            $table->bigInteger('allocated_invoice_discount')->default(0)->after('discount_amount');
            $table->string('price_override_reason')->nullable()->after('allocated_invoice_discount');
        });

        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->foreignId('exchange_sale_id')->nullable()->after('sale_id')->constrained('sales')->nullOnDelete();
            $table->char('refund_currency', 3)->default('IQD')->after('refund_method');
            $table->decimal('applied_exchange_rate', 14, 4)->nullable()->after('refund_currency');
        });

        Schema::table('pos_terminals', function (Blueprint $table): void {
            $table->string('default_printer_name', 120)->nullable()->after('receipt_printer_config');
            $table->string('silent_print_bridge_url', 255)->nullable()->after('default_printer_name');
            $table->boolean('auto_print_receipt')->default(true)->after('silent_print_bridge_url');
        });
    }

    public function down(): void
    {
        Schema::table('pos_terminals', function (Blueprint $table): void {
            $table->dropColumn(['default_printer_name', 'silent_print_bridge_url', 'auto_print_receipt']);
        });

        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('exchange_sale_id');
            $table->dropColumn(['refund_currency', 'applied_exchange_rate']);
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->dropColumn(['discount_type', 'discount_value', 'allocated_invoice_discount', 'price_override_reason']);
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('discount_approved_by');
            $table->dropConstrainedForeignId('correction_of_sale_id');
            $table->dropConstrainedForeignId('corrected_by_sale_id');
            $table->dropColumn([
                'customer_free_name',
                'invoice_discount_type',
                'invoice_discount_value',
                'invoice_discount_amount',
                'is_locked',
                'revision_number',
                'print_attempts',
                'last_printed_at',
            ]);
        });

        Schema::dropIfExists('product_price_histories');
        Schema::dropIfExists('purchase_revisions');

        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('meat_stock_pool_id');
            $table->dropConstrainedForeignId('correction_of_purchase_id');
            $table->dropConstrainedForeignId('corrected_by_purchase_id');
            $table->dropColumn([
                'purchase_category',
                'seller_name',
                'seller_phone',
                'animal_count',
                'live_weight_kg',
                'carcass_weight_kg',
                'usable_weight_kg',
                'is_yield_processed',
                'transportation_cost',
                'preparation_cost',
                'other_acquisition_cost',
                'acquisition_expenses_total',
                'receipt_path',
                'is_locked',
                'revision_number',
            ]);
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            $table->dropColumn('is_lightweight');
        });
    }
};
