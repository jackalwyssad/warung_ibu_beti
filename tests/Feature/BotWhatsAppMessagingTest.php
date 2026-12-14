<?php

namespace Tests\Feature;

use App\Console\Commands\KonsumenPesananWhatsApp;
use App\Models\Barang;
use App\Models\OutboxKirim;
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

        // 2. Simulasikan stok turun bersamaan tepat sebelum konfirmasi diproses (sisa 2)
        $barang->update(['stok' => 2]);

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

    public function test_pesanan_wa_pending_otomatis_dibatalkan_saat_stok_habis_dibeli_kasir_web_pos(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@warungbeti.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);
        $token = $admin->createToken('admin')->plainTextToken;

        $barang = Barang::create([
            'sku' => 'BRS-PREM-5KG',
            'nama_barang' => 'Beras Pandan Wangi 5kg',
            'stok' => 6,
            'harga_jual' => 75000,
        ]);

        // 1. Pelanggan A pesan 5 karung (akan tidak cukup setelah penjualan kasir 4 karung -> sisa 2)
        $pesanBesar = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Budi',
            'alamat_antar' => 'Jl. Sukabumi',
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRS-PREM-5KG', 'qty' => 5]],
        ])->assertStatus(202);
        $nomorBesar = $pesanBesar->json('data.nomor_pesanan_wa');

        // 2. Pelanggan B pesan 2 karung (masih cukup karena sisa 2)
        $pesanCukup = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08987654321',
            'nama_pelanggan' => 'Siti',
            'alamat_antar' => 'Jl. Melati',
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRS-PREM-5KG', 'qty' => 2]],
        ])->assertStatus(202);
        $nomorCukup = $pesanCukup->json('data.nomor_pesanan_wa');

        // 3. Kasir Web POS menjual 4 karung offline (sisa stok menjadi 2)
        $this->withToken($token)
            ->postJson('/api/v1/kasir/transaksi', [
                'metode_bayar' => 'tunai',
                'uang_diterima' => 300000,
                'items' => [['sku' => 'BRS-PREM-5KG', 'qty' => 4]],
            ])
            ->assertStatus(201);

        // 4. Pesanan 5 karung otomatis dibatalkan tanpa admin ketik tolak; pesanan 2 karung tetap pending
        $this->assertDatabaseHas('pesanan_wa', [
            'nomor_pesanan_wa' => $nomorBesar,
            'status' => 'dibatalkan',
        ]);
        $this->assertDatabaseHas('pesanan_wa', [
            'nomor_pesanan_wa' => $nomorCukup,
            'status' => 'pending',
        ]);

        // 5. Endpoint antrean notifikasi mengembalikan pesan pembatalan otomatis untuk Budi & bisa ditandai terkirim
        $notifRes = $this->withToken($token)->getJson('/api/v1/wa/notifikasi-batal');
        $notifRes->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.payload.nomor_pesanan_wa', $nomorBesar);

        $notifId = $notifRes->json('data.0.id');
        $this->withToken($token)
            ->postJson("/api/v1/wa/notifikasi-batal/{$notifId}/terkirim")
            ->assertStatus(200);

        $this->withToken($token)
            ->getJson('/api/v1/wa/notifikasi-batal')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');

        $this->assertSame(2, $barang->fresh()->stok);
    }

    public function test_pesanan_wa_pending_otomatis_dibatalkan_saat_admin_mengurangi_stok_kadaluarsa(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@warungbeti.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);
        $token = $admin->createToken('admin')->plainTextToken;

        Barang::create([
            'sku' => 'TLR-AYM-1KG',
            'nama_barang' => 'Telur Ayam 1kg',
            'stok' => 5,
            'harga_jual' => 29000,
        ]);

        $pesanRes = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08111222333',
            'nama_pelanggan' => 'Andi',
            'alamat_antar' => 'Jl. Riau',
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'TLR-AYM-1KG', 'qty' => 4]],
        ])->assertStatus(202);
        $nomorWa = $pesanRes->json('data.nomor_pesanan_wa');

        // Admin mengurangi stok 3 kg karena pecah/kadaluarsa -> sisa 2 kg < 4 kg
        $this->withToken($token)
            ->patchJson('/api/v1/barang/TLR-AYM-1KG/kurangi-stok', [
                'jumlah' => 3,
                'alasan' => 'Pecah/Kadaluarsa',
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('pesanan_wa', [
            'nomor_pesanan_wa' => $nomorWa,
            'status' => 'dibatalkan',
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/wa/notifikasi-batal')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.payload.nomor_pesanan_wa', $nomorWa);
    }

    public function test_worker_whatsapp_memproses_pesanan_pending_dan_memotong_stok(): void
    {
        $barang = Barang::create([
            'sku' => 'BRS-PREM-5KG',
            'nama_barang' => 'Beras Pandan Wangi 5kg',
            'stok' => 20,
            'harga_jual' => 75000,
        ]);

        $pesanRes = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Budi',
            'alamat_antar' => 'Jl. Merdeka 1',
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRS-PREM-5KG', 'qty' => 3]],
        ])->assertStatus(202);
        $nomorWa = $pesanRes->json('data.nomor_pesanan_wa');

        $outbox = OutboxKirim::where('event_type', 'PesananWhatsAppMasuk')->latest('id')->firstOrFail();

        $hasil = app(KonsumenPesananWhatsApp::class)->prosesEventPesanan($outbox->payload);

        $this->assertSame('diproses', $hasil['hasil']);
        $this->assertSame('diproses', $hasil['status_pesanan']);
        $this->assertSame(17, $barang->fresh()->stok);
        $this->assertDatabaseHas('pesanan_wa', [
            'nomor_pesanan_wa' => $nomorWa,
            'status' => 'diproses',
        ]);
    }

    public function test_worker_whatsapp_melewati_pesanan_yang_sudah_dikonfirmasi_tanpa_potong_stok_ganda(): void
    {
        $barang = Barang::create([
            'sku' => 'BRS-PREM-5KG',
            'nama_barang' => 'Beras Pandan Wangi 5kg',
            'stok' => 20,
            'harga_jual' => 75000,
        ]);

        $pesanRes = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Siti',
            'alamat_antar' => 'Jl. Sudirman 2',
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRS-PREM-5KG', 'qty' => 3]],
        ])->assertStatus(202);
        $nomorWa = $pesanRes->json('data.nomor_pesanan_wa');

        $this->postJson("/api/v1/wa/pesanan/{$nomorWa}/konfirmasi")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'diproses');
        $this->assertSame(17, $barang->fresh()->stok);

        $outbox = OutboxKirim::where('event_type', 'PesananWhatsAppMasuk')->latest('id')->firstOrFail();

        $hasil = app(KonsumenPesananWhatsApp::class)->prosesEventPesanan($outbox->payload);

        $this->assertSame('dilewati', $hasil['hasil']);
        $this->assertSame('diproses', $hasil['status_pesanan']);
        $this->assertSame(17, $barang->fresh()->stok);
        $this->assertDatabaseHas('pesanan_wa', [
            'nomor_pesanan_wa' => $nomorWa,
            'status' => 'diproses',
        ]);
    }

    public function test_worker_whatsapp_melewati_pesanan_yang_sudah_ditolak_tanpa_ubah_status_atau_stok(): void
    {
        $barang = Barang::create([
            'sku' => 'BRS-PREM-5KG',
            'nama_barang' => 'Beras Pandan Wangi 5kg',
            'stok' => 20,
            'harga_jual' => 75000,
        ]);

        $pesanRes = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Andi',
            'alamat_antar' => 'Jl. Riau 3',
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRS-PREM-5KG', 'qty' => 3]],
        ])->assertStatus(202);
        $nomorWa = $pesanRes->json('data.nomor_pesanan_wa');

        $this->postJson("/api/v1/wa/pesanan/{$nomorWa}/tolak", [
            'alasan' => 'Ditolak oleh admin.',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'dibatalkan');

        $outbox = OutboxKirim::where('event_type', 'PesananWhatsAppMasuk')->latest('id')->firstOrFail();

        $hasil = app(KonsumenPesananWhatsApp::class)->prosesEventPesanan($outbox->payload);

        $this->assertSame('dilewati', $hasil['hasil']);
        $this->assertSame('dibatalkan', $hasil['status_pesanan']);
        $this->assertSame(20, $barang->fresh()->stok);
        $this->assertDatabaseHas('pesanan_wa', [
            'nomor_pesanan_wa' => $nomorWa,
            'status' => 'dibatalkan',
        ]);
    }

    public function test_worker_whatsapp_membatalkan_pesanan_pending_jika_stok_tidak_mencukupi(): void
    {
        $barang = Barang::create([
            'sku' => 'BRS-PREM-5KG',
            'nama_barang' => 'Beras Pandan Wangi 5kg',
            'stok' => 5,
            'harga_jual' => 75000,
        ]);

        $pesanRes = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Dewi',
            'alamat_antar' => 'Jl. Asia Afrika 4',
            'metode_bayar' => 'tunai',
            'items' => [['sku' => 'BRS-PREM-5KG', 'qty' => 4]],
        ])->assertStatus(202);
        $nomorWa = $pesanRes->json('data.nomor_pesanan_wa');

        $barang->update(['stok' => 2]);

        $outbox = OutboxKirim::where('event_type', 'PesananWhatsAppMasuk')->latest('id')->firstOrFail();

        $hasil = app(KonsumenPesananWhatsApp::class)->prosesEventPesanan($outbox->payload);

        $this->assertSame('dibatalkan', $hasil['hasil']);
        $this->assertSame('dibatalkan', $hasil['status_pesanan']);
        $this->assertSame(2, $barang->fresh()->stok);
        $this->assertDatabaseHas('pesanan_wa', [
            'nomor_pesanan_wa' => $nomorWa,
            'status' => 'dibatalkan',
        ]);
    }

    public function test_pesanan_whatsapp_multi_barang_memotong_semua_stok_dan_aman_saat_worker_berjalan(): void
    {
        $beras = Barang::create([
            'sku' => 'BRS-PREM-5KG',
            'nama_barang' => 'Beras Pandan Wangi 5kg',
            'stok' => 10,
            'harga_jual' => 75000,
        ]);
        $minyak = Barang::create([
            'sku' => 'MNY-GRG-2L',
            'nama_barang' => 'Minyak Goreng 2L',
            'stok' => 8,
            'harga_jual' => 34000,
        ]);

        $pesanRes = $this->postJson('/api/v1/wa/pesanan', [
            'nomor_telepon' => '08123456789',
            'nama_pelanggan' => 'Siti',
            'alamat_antar' => 'Jl. Melati 10',
            'metode_bayar' => 'tunai',
            'items' => [
                ['sku' => 'BRS-PREM-5KG', 'qty' => 2],
                ['sku' => 'MNY-GRG-2L', 'qty' => 3],
            ],
        ])->assertStatus(202)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_nilai', 252000)
            ->assertJsonCount(2, 'data.items');

        $nomorWa = $pesanRes->json('data.nomor_pesanan_wa');

        $this->postJson("/api/v1/wa/pesanan/{$nomorWa}/konfirmasi")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'diproses');

        $this->assertSame(8, $beras->fresh()->stok);
        $this->assertSame(5, $minyak->fresh()->stok);

        $outbox = OutboxKirim::where('event_type', 'PesananWhatsAppMasuk')->latest('id')->firstOrFail();
        $hasil = app(KonsumenPesananWhatsApp::class)->prosesEventPesanan($outbox->payload);

        $this->assertSame('dilewati', $hasil['hasil']);
        $this->assertSame(8, $beras->fresh()->stok);
        $this->assertSame(5, $minyak->fresh()->stok);
    }
}
