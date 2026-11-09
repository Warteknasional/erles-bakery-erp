<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // ═══════════════════════════════════════
        // 1. Users (Admin and Staff)
        // ═══════════════════════════════════════
        $admin = User::firstOrCreate(
            ['email' => 'admin@erlesbakery.com'],
            [
                'name' => 'Admin Erles',
                'phone' => '081234567890',
                'role' => 'admin',
                'password' => bcrypt('password'),
            ]
        );

        $staff = User::firstOrCreate(
            ['email' => 'staff@erlesbakery.com'],
            [
                'name' => 'Staff Erles',
                'phone' => '081234567891',
                'role' => 'karyawan',
                'password' => bcrypt('password'),
            ]
        );

        // ═══════════════════════════════════════
        // 2. Categories
        // ═══════════════════════════════════════
        $categories = [
            'Roti' => Category::firstOrCreate(['slug' => 'roti'], ['name' => 'Roti', 'description' => 'Aneka roti tawar dan manis']),
            'Kue' => Category::firstOrCreate(['slug' => 'kue'], ['name' => 'Kue', 'description' => 'Kue basah, bolu, dan brownies']),
            'Kue Kering' => Category::firstOrCreate(['slug' => 'kue-kering'], ['name' => 'Kue Kering', 'description' => 'Kue toples khas hari raya']),
            'Hampers' => Category::firstOrCreate(['slug' => 'hampers'], ['name' => 'Hampers', 'description' => 'Paket bingkisan spesial']),
        ];

        // ═══════════════════════════════════════
        // 3. Products (15 items)
        // ═══════════════════════════════════════
        $productDefs = collect([
            // Roti
            ['nama' => 'Roti Tawar Gandum',      'harga' => 25000, 'kategori' => 'Roti',    'stok' => 50, 'deskripsi' => 'Roti tawar gandum utuh, lembut dan sehat.'],
            ['nama' => 'Roti Sobek Cokelat',      'harga' => 28000, 'kategori' => 'Roti',    'stok' => 40, 'deskripsi' => 'Roti sobek isi cokelat leleh, favorit anak-anak.'],
            ['nama' => 'Roti Sisir Mentega',       'harga' => 22000, 'kategori' => 'Roti',    'stok' => 35, 'deskripsi' => 'Roti sisir klasik dengan olesan mentega premium.'],
            ['nama' => 'Croissant Butter',         'harga' => 18000, 'kategori' => 'Roti',    'stok' => 30, 'deskripsi' => 'Croissant renyah berlapis butter Prancis.'],
            // Kue
            ['nama' => 'Brownies Panggang',        'harga' => 45000, 'kategori' => 'Kue',     'stok' => 25, 'deskripsi' => 'Brownies premium dengan dark chocolate.'],
            ['nama' => 'Bolu Pandan Pake Nasi',    'harga' => 55000, 'kategori' => 'Kue',     'stok' => 20, 'deskripsi' => 'Bolu pandan lembut dengan aroma pandan alami.'],
            ['nama' => 'Lapis Legit Original',     'harga' => 120000,'kategori' => 'Kue',     'stok' => 10, 'deskripsi' => 'Lapis legit tradisional, 18 lapis sempurna.'],
            ['nama' => 'Cheesecake Blueberry',     'harga' => 85000, 'kategori' => 'Kue',     'stok' => 15, 'deskripsi' => 'Cheesecake lembut dengan topping blueberry segar.'],
            // Kue Kering
            ['nama' => 'Nastar Keju',              'harga' => 75000, 'kategori' => 'Kue Kering', 'stok' => 30, 'deskripsi' => 'Nastar isi selai nanas dengan taburan keju.'],
            ['nama' => 'Kastengel Premium',        'harga' => 80000, 'kategori' => 'Kue Kering', 'stok' => 25, 'deskripsi' => 'Kastengel renyah dengan keju Edam asli.'],
            ['nama' => 'Putri Salju Almond',       'harga' => 70000, 'kategori' => 'Kue Kering', 'stok' => 20, 'deskripsi' => 'Putri salju lumer di mulut dengan almond pilihan.'],
            // Hampers
            ['nama' => 'Hampers Lebaran Classic',  'harga' => 250000,'kategori' => 'Hampers', 'stok' => 15, 'deskripsi' => 'Paket 3 toples kue kering (Nastar, Kastengel, Putri Salju) dalam box eksklusif.'],
            ['nama' => 'Hampers Premium Gold',     'harga' => 450000,'kategori' => 'Hampers', 'stok' => 10, 'deskripsi' => 'Paket premium: Lapis Legit, 2 toples kue kering, Brownies, dalam box gold.'],
            ['nama' => 'Hampers Natal Joy',        'harga' => 350000,'kategori' => 'Hampers', 'stok' => 12, 'deskripsi' => 'Paket Natal: Cheesecake, Brownies, 2 toples kue kering, dengan dekorasi Natal.'],
            ['nama' => 'Hampers Mini Gift',        'harga' => 150000,'kategori' => 'Hampers', 'stok' => 20, 'deskripsi' => 'Paket mini berisi 1 toples kue kering dan 1 Brownies, cocok untuk oleh-oleh.'],
        ]);

        $products = $productDefs->map(function ($data) use ($categories) {
            $slug = Str::slug($data['nama']);
            $data['slug'] = $slug;
            $data['is_active'] = true;
            $data['category_id'] = $categories[$data['kategori']]?->id;
            return Product::firstOrCreate(['slug' => $slug], $data);
        });
    }
}
