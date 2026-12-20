<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->char('base_currency', 3)->default('USD');
            $table->char('quote_currency', 3)->default('IQD');
            $table->string('location', 32)->default('erbil');
            $table->string('provider', 64)->default('dinarlive');
            $table->unsignedInteger('quoted_amount')->default(100);
            $table->bigInteger('quoted_value');
            $table->decimal('rate_per_unit', 14, 4);
            $table->timestamp('source_observed_at');
            $table->timestamp('fetched_at');
            $table->timestamps();

            $table->unique(
                ['provider', 'location', 'base_currency', 'quote_currency', 'source_observed_at', 'quoted_value'],
                'uq_exchange_rate_obs',
            );
            $table->index(
                ['location', 'base_currency', 'quote_currency', 'source_observed_at'],
                'idx_exchange_rate_latest',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
