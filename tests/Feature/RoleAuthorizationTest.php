<?php

namespace Tests\Feature;

use App\Models\Barang;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_endpoint_terlindungi_menolak_request_tanpa_token_dengan_status_401(): void
    {
        // Akses endpoint barang tanpa header Authorization
        $response = $this->getJson('/api/v1/barang');

        $response->assertStatus(401);
    }

    public function test_kasir_dapat_melihat_katalog_barang_dan_membuat_transaksi_pos(): void
    {
        $this->actingAsKasir();

        $barang = Barang::create([
            'sku' => 'BRS-UJI',
            'nama_barang' => 'Beras Uji',
            'stok' => 20,
            'harga_jual' => 50000,
        ]);

        $katalogResponse = $this->getJson('/api/v1/barang');
        $katalogResponse->assertStatus(200);

        $posResponse = $this->postJson('/api/v1/kasir/transaksi', [
            'kasir_nama' => 'Mbak Sri',
            'metode_bayar' => 'tunai',
            'uang_diterima' => 60000,
            'items' => [
                ['sku' => 'BRS-UJI', 'qty' => 1],
            ],
        ]);

        $posResponse->assertStatus(201)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.total_belanja', 50000);
    }

    public function test_kasir_dapat_melihat_buku_transaksi(): void
    {
        $this->actingAsKasir();

        $response = $this->getJson('/api/v1/kasir/transaksi');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }

    public function test_kasir_ditolak_403_saat_mencoba_melakukan_restock_barang(): void
    {
        $this->actingAsKasir();

        $barang = Barang::create([
            'sku' => 'MYK-TEST',
            'nama_barang' => 'Minyak Goreng',
            'stok' => 10,
            'harga_jual' => 25000,
        ]);

        $response = $this->patchJson("/api/v1/barang/{$barang->sku}/restock", [
            'jumlah' => 20,
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('title', 'Akses Ditolak (Forbidden)')
            ->assertJsonPath('status', 403)
            ->assertJsonPath('role_pengguna', 'kasir');
    }

    public function test_kasir_ditolak_403_saat_mencoba_menambah_master_barang(): void
    {
        $this->actingAsKasir();

        $response = $this->postJson('/api/v1/barang', [
            'sku' => 'BARU-01',
            'nama_barang' => 'Barang Baru',
            'stok' => 10,
            'harga_beli' => 10000,
            'harga_jual' => 12000,
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('title', 'Akses Ditolak (Forbidden)')
            ->assertJsonPath('status', 403);
    }

    public function test_kasir_ditolak_403_saat_mencoba_mengakses_modul_supplier(): void
    {
        $this->actingAsKasir();

        $response = $this->getJson('/api/v1/suppliers');

        $response->assertStatus(403)
            ->assertJsonPath('title', 'Akses Ditolak (Forbidden)');
    }

    public function test_admin_dapat_melakukan_restock_barang(): void
    {
        $this->actingAsAdmin();

        $barang = Barang::create([
            'sku' => 'MYK-ADM',
            'nama_barang' => 'Minyak Goreng Admin',
            'stok' => 10,
            'harga_jual' => 25000,
        ]);

        $response = $this->patchJson("/api/v1/barang/{$barang->sku}/restock", [
            'jumlah' => 15,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.stok', 25);
    }

    public function test_admin_dapat_melihat_buku_transaksi(): void
    {
        $this->actingAsAdmin();

        $response = $this->getJson('/api/v1/kasir/transaksi');

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }

    public function test_admin_dapat_mengurangi_stok_barang_karena_kadaluarsa(): void
    {
        $this->actingAsAdmin();

        $barang = Barang::create([
            'sku' => 'EXP-TEST',
            'nama_barang' => 'Roti Tawar Kadaluarsa',
            'stok' => 20,
            'harga_jual' => 15000,
        ]);

        $response = $this->patchJson("/api/v1/barang/{$barang->sku}/kurangi-stok", [
            'jumlah' => 5,
            'alasan' => 'kadaluarsa',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.stok', 15);

        $this->assertEquals(15, $barang->fresh()->stok);
    }

    public function test_admin_dapat_menghapus_barang_dari_inventori(): void
    {
        $this->actingAsAdmin();

        $barang = Barang::create([
            'sku' => 'DEL-TEST',
            'nama_barang' => 'Barang Rusak Total',
            'stok' => 0,
            'harga_jual' => 5000,
        ]);

        $response = $this->deleteJson("/api/v1/barang/{$barang->sku}");

        $response->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $this->assertDatabaseMissing('barang', ['sku' => 'DEL-TEST']);
    }

    public function test_kasir_ditolak_403_saat_mencoba_mengurangi_stok_atau_menghapus_barang(): void
    {
        $this->actingAsKasir();

        $barang = Barang::create([
            'sku' => 'PROTECT-01',
            'nama_barang' => 'Barang Terlindungi',
            'stok' => 10,
            'harga_jual' => 10000,
        ]);

        $resKurang = $this->patchJson("/api/v1/barang/{$barang->sku}/kurangi-stok", [
            'jumlah' => 2,
        ]);
        $resKurang->assertStatus(403);

        $resHapus = $this->deleteJson("/api/v1/barang/{$barang->sku}");
        $resHapus->assertStatus(403);
    }
}
