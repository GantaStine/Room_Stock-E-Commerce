<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Category;
use App\Models\ShippingSetting;
use App\Models\Voucher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            [
                'code' => 'HANDIL',
                'name' => 'Handil',
                'address' => 'Jl. Sumatera No. 7b, RT. 10, Kel. Kebun Handil, Kec. Jelutung, Kota Jambi 36137',
                'opening_hours' => 'Setiap hari, 10.00–22.00 WIB',
                'instagram_handle' => '@roomstockstore',
            ],
            [
                'code' => 'ARIZONA',
                'name' => 'Arizona',
                'address' => 'Jl. Sunan Giri, Simpang III Sipin, Kota Baru, Kota Jambi',
                'opening_hours' => 'Setiap hari, 10.00–22.00 WIB',
                'instagram_handle' => '@roomstock_arizona',
            ],
            [
                'code' => 'PATTIMURA',
                'name' => 'Pattimura',
                'address' => 'Jl. Kapten Pattimura, RT. 05, Kenali Besar, Kec. Kota Baru, Kota Jambi',
                'opening_hours' => 'Setiap hari, 10.00–22.00 WIB',
                'instagram_handle' => '@roomstock_patimura',
            ],
        ] as $branch) {
            Branch::updateOrCreate(['code' => $branch['code']], $branch);
        }

        foreach ([
            ['old' => 'Kasur & Bedding', 'name' => 'Pria', 'description' => 'Streetwear dan essentials untuk pria.'],
            ['old' => 'Lemari & Penyimpanan', 'name' => 'Wanita', 'description' => 'Pilihan fashion untuk gaya wanita.'],
            ['old' => 'Dekorasi Rumah', 'name' => 'Olahraga', 'description' => 'Pakaian dan perlengkapan untuk bergerak.'],
        ] as $legacyCategory) {
            $category = Category::where('name', $legacyCategory['old'])->first();
            if ($category) {
                if ($category->products()->exists()) {
                    $category->update(['is_active' => false]);
                } else {
                    $category->update([
                        'name' => $legacyCategory['name'],
                        'slug' => Str::slug($legacyCategory['name']),
                        'description' => $legacyCategory['description'],
                        'is_active' => true,
                    ]);
                }
            }
        }

        foreach ([
            'Pria' => 'Streetwear dan essentials untuk pria.',
            'Wanita' => 'Pilihan fashion untuk gaya wanita.',
            'Olahraga' => 'Pakaian dan perlengkapan untuk bergerak.',
            'Aksesoris' => 'Detail pelengkap gaya sehari-hari.',
        ] as $name => $description) {
            Category::firstOrCreate(
                ['name' => $name],
                ['slug' => Str::slug($name), 'description' => $description]
            );
        }

        $this->call(RoomstockCatalogSeeder::class);
        ShippingSetting::current();

        Voucher::firstOrCreate(
            ['code' => 'ROOMSTOCK10'],
            [
                'name' => 'Selamat datang',
                'discount_type' => 'percent',
                'discount_value' => 10,
                'minimum_purchase' => 0,
                'is_active' => true,
            ]
        );
        Voucher::firstOrCreate(
            ['code' => 'JAMBI15'],
            [
                'name' => 'Jambi Style',
                'discount_type' => 'percent',
                'discount_value' => 15,
                'minimum_purchase' => 0,
                'is_active' => true,
            ]
        );
    }
}