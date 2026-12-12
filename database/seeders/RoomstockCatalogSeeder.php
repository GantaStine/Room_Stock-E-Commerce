<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class RoomstockCatalogSeeder extends Seeder
{
    /**
     * Seed the fashion examples shown in the Roomstock storefront wireframe.
     *
     * @var array<int, array{
     *     sku: string,
     *     name: string,
     *     line: string,
     *     category: string,
     *     image: string,
     *     cost: int,
     *     price: int,
     *     sizes: array<int, string>,
     *     description: string,
     *     stock: array<string, int>
     * }>
     */
    private const PRODUCTS = [
        [
            'sku' => 'RS-WMN-018',
            'name' => 'Sipin Oversized Cropped Sweatshirt',
            'line' => 'Roomstock Women',
            'category' => 'Wanita',
            'image' => 'product-sweatshirt.jpg',
            'cost' => 145000,
            'price' => 245000,
            'sizes' => ['S', 'M', 'L'],
            'description' => 'Sweatshirt potongan boxy cropped berbahan fleece katun lembut yang nyaman untuk aktivitas harian di cuaca tropis Jambi.',
            'stock' => ['HANDIL' => 12, 'ARIZONA' => 15, 'PATTIMURA' => 8],
        ],
        [
            'sku' => 'RS-SPT-042',
            'name' => 'Urban Runner Velocity Sneakers',
            'line' => 'Roomstock Active',
            'category' => 'Olahraga',
            'image' => 'product-sneakers.jpg',
            'cost' => 295000,
            'price' => 489000,
            'sizes' => ['41', '42', '43'],
            'description' => 'Sepatu lari ringan dengan bantalan empuk dan mesh breathable untuk olahraga pagi maupun gaya kasual.',
            'stock' => ['HANDIL' => 10, 'ARIZONA' => 13, 'PATTIMURA' => 9],
        ],
        [
            'sku' => 'RS-ACC-009',
            'name' => 'Everyday Corduroy 6-Panel Cap',
            'line' => 'Roomstock Goods',
            'category' => 'Aksesoris',
            'image' => 'product-cap.jpg',
            'cost' => 75000,
            'price' => 135000,
            'sizes' => ['All Size'],
            'description' => 'Topi 6-panel bertekstur corduroy halus dengan pengait strap yang dapat disesuaikan.',
            'stock' => ['HANDIL' => 11, 'ARIZONA' => 12, 'PATTIMURA' => 9],
        ],
        [
            'sku' => 'RS-MNS-027',
            'name' => 'Jelutung Heavyweight Work Jacket',
            'line' => 'Roomstock Studio',
            'category' => 'Pria',
            'image' => 'product-jacket.jpg',
            'cost' => 230000,
            'price' => 379000,
            'sizes' => ['L', 'XL'],
            'description' => 'Jaket kerja bergaya utilitarian dengan saku depan fungsional dan bahan kanvas tebal yang tahan lama.',
            'stock' => ['HANDIL' => 5, 'ARIZONA' => 7, 'PATTIMURA' => 4],
        ],
        [
            'sku' => 'RS-WMN-031',
            'name' => 'Kenali Linen Relaxed Shirt',
            'line' => 'Roomstock Women',
            'category' => 'Wanita',
            'image' => 'product-linen-shirt.jpg',
            'cost' => 125000,
            'price' => 215000,
            'sizes' => ['S', 'M'],
            'description' => 'Kemeja lengan panjang berpotongan longgar dengan serat kain adem untuk tampilan clean minimalist.',
            'stock' => ['HANDIL' => 9, 'ARIZONA' => 11, 'PATTIMURA' => 7],
        ],
        [
            'sku' => 'RS-SPT-019',
            'name' => 'Dry-Fit Training Performance Tee',
            'line' => 'Roomstock Active',
            'category' => 'Olahraga',
            'image' => 'product-training-tee.jpg',
            'cost' => 85000,
            'price' => 149000,
            'sizes' => ['M', 'L'],
            'description' => 'Kaos latihan cepat kering dengan sirkulasi udara optimal untuk gym, jogging, maupun padel.',
            'stock' => ['HANDIL' => 12, 'ARIZONA' => 14, 'PATTIMURA' => 8],
        ],
        [
            'sku' => 'RS-ACC-014',
            'name' => 'Ripstop Utility Crossbody Bag',
            'line' => 'Roomstock Goods',
            'category' => 'Aksesoris',
            'image' => 'product-bag.jpg',
            'cost' => 105000,
            'price' => 185000,
            'sizes' => ['All Size'],
            'description' => 'Tas selempang ringkas berbahan ripstop anti-gerimis dengan kompartemen terorganisir untuk harian.',
            'stock' => ['HANDIL' => 6, 'ARIZONA' => 8, 'PATTIMURA' => 5],
        ],
        [
            'sku' => 'RS-MNS-011',
            'name' => 'Jambi Heritage Boxy Tee 240gsm',
            'line' => 'Roomstock Studio',
            'category' => 'Pria',
            'image' => 'product-boxy-tee.jpg',
            'cost' => 95000,
            'price' => 169000,
            'sizes' => ['M', 'L', 'XL'],
            'description' => 'Kaos potongan boxy 240gsm katun combed tebal edisi khas Roomstock Jambi dengan sablon presisi.',
            'stock' => ['HANDIL' => 42, 'ARIZONA' => 45, 'PATTIMURA' => 34],
        ],
    ];

    public function run(): void
    {
        $branches = Branch::whereIn('code', ['HANDIL', 'ARIZONA', 'PATTIMURA'])->get()->keyBy('code');

        foreach (self::PRODUCTS as $item) {
            $category = Category::where('name', $item['category'])->firstOrFail();
            $product = Product::firstOrCreate(
                ['slug' => Str::slug($item['name'])],
                [
                    'category_id' => $category->id,
                    'name' => $item['name'],
                    'brand' => $item['line'],
                    'description' => $item['description'],
                    'price' => $item['price'],
                    'is_active' => true,
                ]
            );
            if (! $product->image_path) {
                $product->update(['image_path' => 'catalog/'.$item['image']]);
            }

            $sizeCount = count($item['sizes']);

            foreach ($item['sizes'] as $index => $size) {
                $sku = $index === 0 ? $item['sku'] : $item['sku'].'-'.Str::upper(Str::slug($size));
                $variant = ProductVariant::firstOrCreate(
                    ['sku' => $sku],
                    [
                        'product_id' => $product->id,
                        'size' => $size,
                        'cost_price' => $item['cost'],
                        'is_active' => true,
                    ]
                );

                foreach ($item['stock'] as $branchCode => $totalStock) {
                    $branch = $branches->get($branchCode);
                    if (! $branch) {
                        continue;
                    }

                    $baseStock = intdiv($totalStock, $sizeCount);
                    $quantity = $baseStock + ($index < $totalStock % $sizeCount ? 1 : 0);

                    Inventory::firstOrCreate(
                        ['branch_id' => $branch->id, 'product_variant_id' => $variant->id],
                        ['qty_on_hand' => $quantity]
                    );
                }
            }
        }
    }
}
