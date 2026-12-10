<?php

namespace Database\Seeders;

use App\Actions\CatatTransaksiKasirAction;
use App\Models\Barang;
use App\Models\Kategori;
use App\Models\TransaksiKasir;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Akun Pengguna Uji Demo Checkpoint 2 (Password di-hash dengan Bcrypt)
        User::updateOrCreate(
            ['email' => 'admin@warungbeti.com'],
            [
                'name' => 'Ibu Beti (Pemilik/Admin)',
                'password' => Hash::make('password123'),
                'role' => 'admin',
            ]
        );

        User::updateOrCreate(
            ['email' => 'kasir@warungbeti.com'],
            [
                'name' => 'Mbak Sri (Kasir POS)',
                'password' => Hash::make('password123'),
                'role' => 'kasir',
            ]
        );

        // 2. Kategori & Katalog Sembako Master Awal (Shared Database)
        $daftarKategori = [
            ['slug' => 'sembako', 'nama' => 'Sembako'],
            ['slug' => 'makanan', 'nama' => 'Makanan'],
            ['slug' => 'minuman', 'nama' => 'Minuman'],
            ['slug' => 'bumbu', 'nama' => 'Bumbu Dapur'],
        ];

        foreach ($daftarKategori as $kat) {
            Kategori::firstOrCreate(
                ['slug' => $kat['slug']],
                ['nama' => $kat['nama']]
            );
        }

        $daftarBarang = [
            [
                'sku' => 'BRS-PREM-5KG',
                'nama_barang' => 'Beras Pandan Wangi 5kg',
                'kategori' => 'sembako',
                'stok' => 50,
                'harga_beli' => 65000,
                'harga_jual' => 75000,
                'satuan' => 'karung',
            ],
            [
                'sku' => 'MYK-GRG-2L',
                'nama_barang' => 'Minyak Goreng Sawit 2L',
                'kategori' => 'sembako',
                'stok' => 40,
                'harga_beli' => 33000,
                'harga_jual' => 38000,
                'satuan' => 'pouch',
            ],
            [
                'sku' => 'GLA-PSR-1KG',
                'nama_barang' => 'Gula Pasir Kristal Putih 1kg',
                'kategori' => 'sembako',
                'stok' => 60,
                'harga_beli' => 15000,
                'harga_jual' => 17500,
                'satuan' => 'kg',
            ],
            [
                'sku' => 'TLR-AYM-1KG',
                'nama_barang' => 'Telur Ayam Negeri Fresh 1kg',
                'kategori' => 'sembako',
                'stok' => 35,
                'harga_beli' => 26000,
                'harga_jual' => 29000,
                'satuan' => 'kg',
            ],
            [
                'sku' => 'TRG-SG3-1KG',
                'nama_barang' => 'Tepung Terigu Segitiga Biru 1kg',
                'kategori' => 'sembako',
                'stok' => 45,
                'harga_beli' => 11000,
                'harga_jual' => 13000,
                'satuan' => 'kg',
            ],
            [
                'sku' => 'MIE-INS-GRG',
                'nama_barang' => 'Indomie Goreng Original 85g',
                'kategori' => 'makanan',
                'stok' => 120,
                'harga_beli' => 2800,
                'harga_jual' => 3500,
                'satuan' => 'bungkus',
            ],
        ];

        foreach ($daftarBarang as $barang) {
            Barang::updateOrCreate(['sku' => $barang['sku']], $barang);
        }

        // 3. Transaksi Awal Kasir POS (Buku Transaksi Terisi)
        if (TransaksiKasir::count() === 0) {
            $action = app(CatatTransaksiKasirAction::class);
            $action->execute([
                'kasir_nama' => 'Mbak Sri (Kasir POS)',
                'metode_bayar' => 'tunai',
                'uang_diterima' => 100000,
                'items' => [
                    ['sku' => 'BRS-PREM-5KG', 'qty' => 1],
                    ['sku' => 'MIE-INS-GRG', 'qty' => 5],
                ],
            ]);
            $action->execute([
                'kasir_nama' => 'Mbak Sri (Kasir POS)',
                'metode_bayar' => 'qris',
                'uang_diterima' => 55500,
                'items' => [
                    ['sku' => 'MYK-GRG-2L', 'qty' => 1],
                    ['sku' => 'GLA-PSR-1KG', 'qty' => 1],
                ],
            ]);
        }
    }
}
