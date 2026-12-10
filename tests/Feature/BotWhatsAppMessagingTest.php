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
}
