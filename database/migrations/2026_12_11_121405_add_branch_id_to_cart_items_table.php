<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('cart_items', 'branch_id')) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->foreignId('branch_id')->nullable()->after('product_variant_id')
                    ->constrained()->nullOnDelete();
            });
        }

        DB::table('cart_items')->whereNull('branch_id')->orderBy('id')->eachById(function (object $item): void {
            $branchId = DB::table('inventories')
                ->where('product_variant_id', $item->product_variant_id)
                ->whereRaw('qty_on_hand - qty_reserved >= ?', [$item->quantity])
                ->orderBy('branch_id')
                ->value('branch_id');

            if ($branchId) {
                DB::table('cart_items')->where('id', $item->id)->update(['branch_id' => $branchId]);
            }
        });

        if (! Schema::hasIndex('cart_items', ['cart_id', 'product_variant_id', 'branch_id'], 'unique')) {
            Schema::table('cart_items', function (Blueprint $table): void {
                $table->unique(['cart_id', 'product_variant_id', 'branch_id']);
            });
        }

        if (Schema::hasIndex('cart_items', ['cart_id', 'product_variant_id'], 'unique')) {
            Schema::table('cart_items', function (Blueprint $table): void {
                $table->dropUnique(['cart_id', 'product_variant_id']);
            });
        }

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $hasDuplicateVariants = DB::table('cart_items')
            ->select('cart_id', 'product_variant_id')
            ->groupBy('cart_id', 'product_variant_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicateVariants) {
            throw new LogicException('Cannot roll back branch-specific cart lines while duplicate variant rows exist.');
        }

        if (! Schema::hasIndex('cart_items', ['cart_id', 'product_variant_id'], 'unique')) {
            Schema::table('cart_items', function (Blueprint $table): void {
                $table->unique(['cart_id', 'product_variant_id']);
            });
        }

        if (Schema::hasIndex('cart_items', ['cart_id', 'product_variant_id', 'branch_id'], 'unique')) {
            Schema::table('cart_items', function (Blueprint $table): void {
                $table->dropUnique(['cart_id', 'product_variant_id', 'branch_id']);
            });
        }

        if (Schema::hasColumn('cart_items', 'branch_id')) {
            Schema::table('cart_items', function (Blueprint $table): void {
                $table->dropForeign(['branch_id']);
                $table->dropColumn('branch_id');
            });
        }
    }
};
