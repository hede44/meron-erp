<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->char('currency_code', 3)->default('IQD')->after('account_type')->index();
        });

        Schema::table('purchases', function (Blueprint $table): void {
            $table->char('currency_code', 3)->default('IQD')->after('purchase_mode');
            $table->decimal('original_total_amount', 14, 2)->nullable()->after('total_amount');
            $table->decimal('original_paid_amount', 14, 2)->nullable()->after('paid_amount');
            $table->decimal('applied_exchange_rate', 14, 4)->nullable()->after('original_paid_amount');
            $table->foreignId('exchange_rate_id')->nullable()->after('applied_exchange_rate')->constrained('exchange_rates')->nullOnDelete();
            $table->string('exchange_rate_source', 64)->nullable()->after('exchange_rate_id');
            $table->timestamp('exchange_rate_observed_at')->nullable()->after('exchange_rate_source');
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->char('currency_code', 3)->default('IQD')->after('amount');
            $table->decimal('original_amount', 14, 2)->nullable()->after('currency_code');
            $table->decimal('applied_exchange_rate', 14, 4)->nullable()->after('original_amount');
            $table->foreignId('exchange_rate_id')->nullable()->after('applied_exchange_rate')->constrained('exchange_rates')->nullOnDelete();
            $table->string('exchange_rate_source', 64)->nullable()->after('exchange_rate_id');
            $table->timestamp('exchange_rate_observed_at')->nullable()->after('exchange_rate_source');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->char('payment_currency', 3)->default('IQD')->after('payment_option');
            $table->decimal('received_usd_amount', 14, 2)->default(0)->after('received_cash');
            $table->bigInteger('received_usd_iqd_equivalent')->default(0)->after('received_usd_amount');
            $table->decimal('applied_exchange_rate', 14, 4)->nullable()->after('received_usd_iqd_equivalent');
            $table->foreignId('exchange_rate_id')->nullable()->after('applied_exchange_rate')->constrained('exchange_rates')->nullOnDelete();
            $table->string('exchange_rate_source', 64)->nullable()->after('exchange_rate_id');
            $table->timestamp('exchange_rate_observed_at')->nullable()->after('exchange_rate_source');
        });

        Schema::table('customer_payments', function (Blueprint $table): void {
            $table->char('currency_code', 3)->default('IQD')->after('amount');
            $table->decimal('original_amount', 14, 2)->nullable()->after('currency_code');
            $table->decimal('applied_exchange_rate', 14, 4)->nullable()->after('original_amount');
            $table->foreignId('exchange_rate_id')->nullable()->after('applied_exchange_rate')->constrained('exchange_rates')->nullOnDelete();
        });

        Schema::table('supplier_payments', function (Blueprint $table): void {
            $table->char('currency_code', 3)->default('IQD')->after('amount');
            $table->decimal('original_amount', 14, 2)->nullable()->after('currency_code');
            $table->decimal('applied_exchange_rate', 14, 4)->nullable()->after('original_amount');
            $table->foreignId('exchange_rate_id')->nullable()->after('applied_exchange_rate')->constrained('exchange_rates')->nullOnDelete();
        });

        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->char('currency_code', 3)->default('IQD')->after('amount');
            $table->decimal('original_amount', 14, 2)->nullable()->after('currency_code');
            $table->decimal('applied_exchange_rate', 14, 4)->nullable()->after('original_amount');
        });
    }

    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->dropColumn(['currency_code', 'original_amount', 'applied_exchange_rate']);
        });
        Schema::table('supplier_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('exchange_rate_id');
            $table->dropColumn(['currency_code', 'original_amount', 'applied_exchange_rate']);
        });
        Schema::table('customer_payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('exchange_rate_id');
            $table->dropColumn(['currency_code', 'original_amount', 'applied_exchange_rate']);
        });
        Schema::table('sales', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('exchange_rate_id');
            $table->dropColumn([
                'payment_currency', 'received_usd_amount', 'received_usd_iqd_equivalent',
                'applied_exchange_rate', 'exchange_rate_source', 'exchange_rate_observed_at',
            ]);
        });
        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('exchange_rate_id');
            $table->dropColumn([
                'currency_code', 'original_amount', 'applied_exchange_rate',
                'exchange_rate_source', 'exchange_rate_observed_at',
            ]);
        });
        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('exchange_rate_id');
            $table->dropColumn([
                'currency_code', 'original_total_amount', 'original_paid_amount',
                'applied_exchange_rate', 'exchange_rate_source', 'exchange_rate_observed_at',
            ]);
        });
        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->dropColumn('currency_code');
        });
    }
};
