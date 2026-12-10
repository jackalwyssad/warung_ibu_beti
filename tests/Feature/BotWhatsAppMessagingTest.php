<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BotWhatsAppMessagingTest extends TestCase
{
    use RefreshDatabase;

    public function test_bot_whatsapp_dapat_menerbitkan_pesanan_ke_antrean_messaging(): void
    {
        $barang = Barang::create([
            'sku' => 'TELUR-1KG',
            'nama_barang' => 'Telur Ayam 1kg',
            'stok' => 50,
            'harga_jual' => 28000,
        ]);

        $response = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '0812345678',
            'nama_pelanggan' => 'Ibu Rina',
            'alamat_antar' => 'Gang Melati 2',
            'metode_bayar' => 'tunai',
            'items' => [
                ['sku' => 'TELUR-1KG', 'qty' => 2],
            ],
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_nilai', 56000);

        $this->assertDatabaseHas('pesanan_wa', [
            'nomor_telepon' => '0812345678',
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('outbox_kirim', [
            'event_type' => 'PesananWhatsAppMasuk',
            'routing_key' => 'wa.pesanan.masuk',
            'status' => 'pending',
        ]);
    }

    public function test_menolak_pesanan_whatsapp_jika_stok_tidak_mencukupi(): void
    {
        Barang::create([
            'sku' => 'GULA-1KG',
            'nama_barang' => 'Gula Pasir 1kg',
            'stok' => 2,
            'harga_jual' => 17000,
        ]);

        $response = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '0812345678',
            'nama_pelanggan' => 'Pak Budi',
            'metode_bayar' => 'tunai',
            'items' => [
                ['sku' => 'GULA-1KG', 'qty' => 5], // minta 5 padahal stok cuma 2
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('title', 'Stok Tidak Mencukupi');
    }

    public function test_katalog_dan_stok_bot_whatsapp_tersinkronisasi_dengan_web(): void
    {
        User::factory()->create([
            'email' => 'admin@warungbeti.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        // Buat 18 barang untuk memastikan pagination per_page=100 mengembalikan semua barang web
        for ($i = 1; $i <= 18; $i++) {
            Barang::create([
                'sku' => sprintf('BRG-%03d', $i),
                'nama_barang' => "Barang Sembako {$i}",
                'stok' => 25,
                'harga_jual' => 10000 + ($i * 500),
                'satuan' => 'pcs',
            ]);
        }

        // 1. Login Bearer token seperti wa-bot/index.js
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@warungbeti.com',
            'password' => 'password123',
        ]);
        $loginRes->assertStatus(200);
        $token = $loginRes->json('data.token');

        // 2. Bot & Web mengambil katalog lengkap
        $catalogRes = $this->withToken($token)->getJson('/api/v1/barang?per_page=100');
        $catalogRes->assertStatus(200)
            ->assertJsonCount(18, 'data.data');

        // 3. Buat pesanan WhatsApp lalu konfirmasi admin
        $pesanRes = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Siti Aminah',
            'alamat_antar' => 'Jl. Merdeka 10',
            'metode_bayar' => 'tunai',
            'items' => [
                ['sku' => 'BRG-001', 'qty' => 4],
            ],
        ]);
        $pesanRes->assertStatus(202);
        $nomorWa = $pesanRes->json('data.nomor_pesanan_wa');

        $konfirmRes = $this->postJson("/api/v1/wa/pesanan/{$nomorWa}/konfirmasi");
        $konfirmRes->assertStatus(200)
            ->assertJsonPath('data.status', 'diproses')
            ->assertJsonPath('data.items.0.barang.stok', 21);

        // 4. Web UI mengecek sisa stok barang yang sama via Bearer Token -> harus persis 21
        $webBarangRes = $this->withToken($token)->getJson('/api/v1/barang/BRG-001');
        $webBarangRes->assertStatus(200)
            ->assertJsonPath('data.stok', 21);
    }

    public function test_menolak_pesanan_whatsapp_jika_sku_tidak_dikenali_dengan_pesan_jelas(): void
    {
        $response = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Arya',
            'alamat_antar' => 'Jl. Pasko',
            'metode_bayar' => 'tunai',
            'items' => [
                ['sku' => 'SKU-NGASAL-999', 'qty' => 1],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.sku']);

        $this->assertSame(
            'Kode SKU barang tidak ditemukan di katalog Warung Ibu Beti.',
            $response->json('errors')['items.0.sku'][0]
        );
    }

    public function test_admin_dapat_menolak_pesanan_whatsapp_dengan_alasan_dan_stok_tetap_utuh(): void
    {
        $barang = Barang::create([
            'sku' => 'BRS-PREM-5KG',
            'nama_barang' => 'Beras Pandan Wangi 5kg',
            'stok' => 10,
            'harga_jual' => 75000,
        ]);

        $pesanRes = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Arya',
            'alamat_antar' => 'Jl. Pasko',
            'metode_bayar' => 'tunai',
            'items' => [
                ['sku' => 'BRS-PREM-5KG', 'qty' => 5],
            ],
        ]);
        $pesanRes->assertStatus(202);
        $nomorWa = $pesanRes->json('data.nomor_pesanan_wa');

        $tolakRes = $this->postJson("/api/v1/wa/pesanan/{$nomorWa}/tolak", [
            'alasan' => 'Stok baru saja habis dibeli pelanggan langsung di warung.',
        ]);

        $tolakRes->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('alasan', 'Stok baru saja habis dibeli pelanggan langsung di warung.')
            ->assertJsonPath('data.status', 'dibatalkan');

        $this->assertSame(10, $barang->fresh()->stok);
    }

    public function test_konfirmasi_wa_gagal_422_saat_stok_sudah_terjual_offline_lalu_dapat_dibatalkan_otomatis(): void
    {
        $admin = User::factory()->create([
            'email' => 'kasir@warungbeti.com',
            'password' => Hash::make('password123'),
            'role' => 'kasir',
        ]);

        $barang = Barang::create([
            'sku' => 'BRS-PREM-5KG',
            'nama_barang' => 'Beras Pandan Wangi 5kg',
            'stok' => 6,
            'harga_jual' => 75000,
        ]);

        // 1. Pelanggan pesan 5 karung lewat WA (stok awal 6 -> pending)
        $pesanRes = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Budi',
            'alamat_antar' => 'Jl. Sukabumi',
            'metode_bayar' => 'tunai',
            'items' => [
                ['sku' => 'BRS-PREM-5KG', 'qty' => 5],
            ],
        ]);
        $pesanRes->assertStatus(202);
        $nomorWa = $pesanRes->json('data.nomor_pesanan_wa');

        // 2. Sebelum admin konfirmasi WA, kasir menjual 4 karung secara offline di POS (sisa 2)
        $this->withToken($admin->createToken('pos')->plainTextToken)
            ->postJson('/api/v1/kasir/transaksi', [
                'metode_bayar' => 'tunai',
                'uang_diterima' => 300000,
                'items' => [['sku' => 'BRS-PREM-5KG', 'qty' => 4]],
            ])
            ->assertStatus(201);

        // 3. Admin mencoba konfirmasi pesanan WA -> ditolak server 422 dengan sisa stok & data pesanan
        $konfirmRes = $this->postJson("/api/v1/wa/pesanan/{$nomorWa}/konfirmasi");
        $konfirmRes->assertStatus(422)
            ->assertJsonPath('title', 'Stok Tidak Mencukupi')
            ->assertJsonPath('stok_tersedia', 2)
            ->assertJsonPath('pesanan.nomor_pesanan_wa', $nomorWa);

        // 4. Bot otomatis membatalkan pesanan & stok tetap aman (2 karung, tidak minus)
        $autoTolakRes = $this->postJson("/api/v1/wa/pesanan/{$nomorWa}/tolak", [
            'alasan' => 'Stok barang tidak mencukupi (tersisa 2 unit karena baru saja terjual di toko fisik).',
        ]);
        $autoTolakRes->assertStatus(200)
            ->assertJsonPath('data.status', 'dibatalkan');

        $this->assertSame(2, $barang->fresh()->stok);
    }
}
