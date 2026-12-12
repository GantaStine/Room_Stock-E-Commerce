<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->string('payment_bank_name', 100)->nullable();
            $table->string('payment_account_name', 120)->nullable();
            $table->string('payment_account_number', 60)->nullable();
            $table->string('qris_image_path')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            $table->dropColumn([
                'payment_bank_name',
                'payment_account_name',
                'payment_account_number',
                'qris_image_path',
            ]);
        });
    }
};
