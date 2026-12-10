<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\Kategori;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KategoriApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_kasir_dan_admin_dapat_melihat_daftar_kategori_beserta_jumlah_barang(): void
    {
        Barang::create([
            'sku' => 'TEST-SMB-1',
            'nama_barang' => 'Beras Test 5kg',
            'kategori' => 'sembako',
            'stok' => 10,
            'harga_beli' => 60000,
            'harga_jual' => 70000,
            'satuan' => 'karung',
        ]);

        $this->actingAsKasir();
        $resKasir = $this->getJson('/api/v1/kategori');
        $resKasir->assertStatus(200)
            ->assertJsonFragment(['slug' => 'sembako', 'nama' => 'Sembako', 'jumlah_barang' => 1])
            ->assertJsonFragment(['slug' => 'makanan', 'nama' => 'Makanan', 'jumlah_barang' => 0]);

        $this->actingAsAdmin();
        $resAdmin = $this->getJson('/api/v1/kategori');
        $resAdmin->assertStatus(200)
            ->assertJsonFragment(['slug' => 'sembako', 'jumlah_barang' => 1]);
    }

    public function test_admin_dapat_menambah_kategori_baru_dan_menyaring_barang(): void
    {
        $this->actingAsAdmin();

        $createRes = $this->postJson('/api/v1/kategori', [
            'nama' => 'Minuman Segar',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.slug', 'minuman-segar')
            ->assertJsonPath('data.nama', 'Minuman Segar');

        $this->assertDatabaseHas('kategori', [
            'slug' => 'minuman-segar',
            'nama' => 'Minuman Segar',
        ]);

        // Duplikat slug ditolak 422
        $dupRes = $this->postJson('/api/v1/kategori', [
            'nama' => 'minuman segar',
        ]);
        $dupRes->assertStatus(422);

        Barang::create([
            'sku' => 'MNM-TEH-350',
            'nama_barang' => 'Teh Botol 350ml',
            'kategori' => 'minuman-segar',
            'stok' => 24,
            'harga_beli' => 3000,
            'harga_jual' => 4500,
            'satuan' => 'botol',
        ]);

        $filterRes = $this->getJson('/api/v1/barang?kategori=MINUMAN-SEGAR');
        $filterRes->assertStatus(200)
            ->assertJsonFragment(['sku' => 'MNM-TEH-350', 'kategori' => 'minuman-segar']);
    }

    public function test_kasir_ditolak_saat_menambah_atau_menghapus_kategori(): void
    {
        $this->actingAsKasir();

        $this->postJson('/api/v1/kategori', ['nama' => 'Elektronik'])
            ->assertStatus(403);

        $this->deleteJson('/api/v1/kategori/sembako')
            ->assertStatus(403);
    }

    public function test_admin_tidak_dapat_menghapus_kategori_terpakai_namun_bisa_hapus_yang_kosong(): void
    {
        $this->actingAsAdmin();

        Kategori::create(['nama' => 'Alat Mandi', 'slug' => 'alat-mandi']);
        Kategori::create(['nama' => 'Kosmetik', 'slug' => 'kosmetik']);

        Barang::create([
            'sku' => 'SBN-LFB-100',
            'nama_barang' => 'Sabun Mandi Batang',
            'kategori' => 'alat-mandi',
            'stok' => 15,
            'harga_beli' => 3000,
            'harga_jual' => 4000,
            'satuan' => 'pcs',
        ]);

        $this->deleteJson('/api/v1/kategori/alat-mandi')
            ->assertStatus(422);

        $this->deleteJson('/api/v1/kategori/kosmetik')
            ->assertStatus(200);

        $this->assertDatabaseMissing('kategori', ['slug' => 'kosmetik']);
        $this->assertDatabaseHas('kategori', ['slug' => 'alat-mandi']);
    }

    public function test_menambah_barang_dengan_kategori_baru_otomatis_mendaftarkan_kategori(): void
    {
        $this->actingAsAdmin();

        $res = $this->postJson('/api/v1/barang', [
            'sku' => 'SPT-DTR-800',
            'nama_barang' => 'Detergen Bubuk 800g',
            'kategori' => 'Alat Kebersihan',
            'stok' => 20,
            'harga_beli' => 16000,
            'harga_jual' => 19500,
            'satuan' => 'pcs',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.kategori', 'alat-kebersihan');

        $this->assertDatabaseHas('kategori', [
            'slug' => 'alat-kebersihan',
            'nama' => 'Alat Kebersihan',
        ]);
    }
}
