<?php

namespace Tests\Feature;

use App\Models\ItemPesananPembelian;
use App\Models\PesananPembelian;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PenerimaanBarangApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_dapat_mencatat_penerimaan_barang_dan_menerbitkan_hutang(): void
    {
        $this->actingAsAdmin();

        $supplier = Supplier::create([
            'kode_supplier' => 'SUP-RCV',
            'nama' => 'Supplier Logistik',
            'kontak' => '08555',
            'total_hutang' => 0,
            'limit_kredit' => 10000000,
        ]);

        $po = PesananPembelian::create([
            'nomor_po' => 'PO-RCV-001',
            'supplier_id' => $supplier->id,
            'status' => 'dikonfirmasi',
            'total_nilai' => 1000000,
            'metode_bayar' => 'tempo',
            'tanggal_pesan' => now()->toDateString(),
        ]);

        ItemPesananPembelian::create([
            'pesanan_pembelian_id' => $po->id,
            'sku' => 'TLR-1KG',
            'nama_barang' => 'Telur Ayam Ras 1kg',
            'jumlah_pesan' => 40,
            'jumlah_diterima' => 0,
            'harga_satuan' => 25000,
            'subtotal' => 1000000,
        ]);

        $response = $this->postJson("/api/v1/pesanan/{$po->id}/terima-barang", [
            'penerima' => 'Petugas Gudang',
            'catatan' => 'Semua telur utuh',
            'items' => [
                ['sku' => 'TLR-1KG', 'jumlah_diterima' => 40],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.status', 'lengkap');

        $this->assertDatabaseHas('hutang_dagang', [
            'supplier_id' => $supplier->id,
            'jumlah_hutang' => 1000000,
            'status' => 'belum_lunas',
        ]);

        $this->assertEquals(1000000, $supplier->fresh()->total_hutang);
    }

    public function test_po_tetap_diproses_sampai_semua_item_diterima(): void
    {
        $this->actingAsAdmin();

        $supplier = Supplier::create([
            'kode_supplier' => 'SUP-PARSIAL',
            'nama' => 'Supplier Parsial',
            'kontak' => '08555',
            'limit_kredit' => 1000000,
        ]);

        $po = PesananPembelian::create([
            'nomor_po' => 'PO-PARSIAL',
            'supplier_id' => $supplier->id,
            'status' => 'dikonfirmasi',
            'total_nilai' => 300000,
            'metode_bayar' => 'tempo',
            'tanggal_pesan' => now()->toDateString(),
        ]);
        $po->items()->createMany([
            ['sku' => 'BRS-5KG', 'nama_barang' => 'Beras', 'jumlah_pesan' => 3, 'harga_satuan' => 60000, 'subtotal' => 180000],
            ['sku' => 'MYK-2L', 'nama_barang' => 'Minyak', 'jumlah_pesan' => 2, 'harga_satuan' => 60000, 'subtotal' => 120000],
        ]);

        $endpoint = "/api/v1/pesanan/{$po->id}/terima-barang";
        $this->postJson($endpoint, [
            'penerima' => 'Petugas Gudang',
            'items' => [['sku' => 'BRS-5KG', 'jumlah_diterima' => 3]],
        ])->assertCreated()->assertJsonPath('data.status', 'parsial');

        $this->assertSame('diproses', $po->fresh()->status);
        $this->assertDatabaseHas('hutang_dagang', ['nomor_faktur' => 'INV-PO-PARSIAL', 'sisa_hutang' => 180000]);

        $this->postJson($endpoint, [
            'penerima' => 'Petugas Gudang',
            'items' => [['sku' => 'MYK-2L', 'jumlah_diterima' => 3]],
        ])->assertBadRequest();

        $this->assertDatabaseMissing('barang', ['sku' => 'MYK-2L']);
        $this->assertDatabaseCount('penerimaan_barang', 1);

        $this->postJson($endpoint, [
            'penerima' => 'Petugas Gudang',
            'items' => [['sku' => 'MYK-2L', 'jumlah_diterima' => 2]],
        ])->assertCreated()->assertJsonPath('data.status', 'lengkap');

        $this->assertSame('selesai', $po->fresh()->status);
        $this->assertDatabaseHas('barang', ['sku' => 'BRS-5KG', 'stok' => 3]);
        $this->assertDatabaseHas('barang', ['sku' => 'MYK-2L', 'stok' => 2]);
        $this->assertDatabaseHas('hutang_dagang', ['nomor_faktur' => 'INV-PO-PARSIAL', 'sisa_hutang' => 300000]);
    }
}
