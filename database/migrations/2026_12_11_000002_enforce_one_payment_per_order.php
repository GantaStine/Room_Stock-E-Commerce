<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasUniqueOrderIndex = collect(Schema::getIndexes('payments'))->contains(
            fn (array $index): bool => $index['columns'] === ['order_id'] && $index['unique']
        );

        if (! $hasUniqueOrderIndex) {
            Schema::table('payments', function (Blueprint $table) {
                $table->unique('order_id');
            });
        }
    }

    public function down(): void
    {
        $hasUniqueOrderIndex = collect(Schema::getIndexes('payments'))->contains(
            fn (array $index): bool => $index['columns'] === ['order_id'] && $index['unique']
        );

        if ($hasUniqueOrderIndex) {
            Schema::table('payments', function (Blueprint $table) {
                $table->dropUnique(['order_id']);
            });
        }
    }
};
