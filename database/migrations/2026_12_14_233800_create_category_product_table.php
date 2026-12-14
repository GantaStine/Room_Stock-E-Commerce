<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_product', function (Blueprint $table): void {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'product_id']);
            $table->index('product_id');
        });

        DB::table('products')
            ->select(['id', 'category_id'])
            ->whereNotNull('category_id')
            ->orderBy('id')
            ->chunkById(500, function ($products): void {
                DB::table('category_product')->insertOrIgnore(
                    $products->map(fn (object $product): array => [
                        'category_id' => $product->category_id,
                        'product_id' => $product->id,
                    ])->all()
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_product');
    }
};
