<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        Artisan::call('erp:reset-transactions', ['--force' => true]);
    }

    public function down(): void
    {
        // One-time data reset migration
    }
};
