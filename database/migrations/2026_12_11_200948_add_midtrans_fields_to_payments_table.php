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
        Schema::table('payments', function (Blueprint $table) {
            $table->string('provider', 30)->default('manual');
            $table->string('gateway_order_id', 50)->nullable()->unique();
            $table->string('gateway_transaction_id', 100)->nullable();
            $table->string('gateway_redirect_url', 1000)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['gateway_order_id']);
            $table->dropColumn([
                'provider',
                'gateway_order_id',
                'gateway_transaction_id',
                'gateway_redirect_url',
            ]);
        });
    }
};
