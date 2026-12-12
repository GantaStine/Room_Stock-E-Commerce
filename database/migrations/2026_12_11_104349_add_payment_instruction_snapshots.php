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
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('destination_bank_name', 100)->nullable();
            $table->string('destination_account_name', 120)->nullable();
            $table->string('destination_account_number', 60)->nullable();
            $table->string('destination_qris_image_path')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn([
                'destination_bank_name',
                'destination_account_name',
                'destination_account_number',
                'destination_qris_image_path',
            ]);
        });
    }
};
