<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('branch_id')->nullable()->after('id')->constrained('branches')->nullOnDelete();
            $table->string('phone', 32)->nullable()->after('email');
            $table->string('locale', 8)->default('ckb')->after('password');
            $table->string('numeral_system', 16)->default('western')->after('locale');
            $table->boolean('is_active')->default(true)->after('numeral_system');
            $table->timestamp('last_login_at')->nullable()->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['phone', 'locale', 'numeral_system', 'is_active', 'last_login_at']);
        });
    }
};
