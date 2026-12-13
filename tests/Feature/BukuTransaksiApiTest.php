<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use ZipArchive;

class BukuTransaksiApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_rentang_wib_mencakup_pergantian_tahun_dan_ringkasan_semua_halaman(): void
    {
        $this->actingAsKasir();
        $this->addTransaction('SEBELUM', '2025-11-30 16:59:59');
        $this->addTransaction('AWAL', '2025-11-30 17:00:00');
        for ($i = 1; $i <= 15; $i++) {
            $this->addTransaction('TRX-'.$i, '2025-12-10 08:00:00');
        }
        $this->addTransaction('AKHIR', '2026-01-31 16:59:59');
        $this->addTransaction('SESUDAH', '2026-01-31 17:00:00');
        $this->addTransaction('QRIS', '2026-01-15 00:00:00', 'qris');

        $url = '/api/v1/kasir/transaksi?tanggal_awal=2025-12-01&tanggal_akhir=2026-01-31&metode_bayar=tunai';

        $this->getJson($url)->assertOk()
            ->assertJsonCount(15, 'data.data')
            ->assertJsonPath('data.total', 17)
            ->assertJsonPath('data.data.0.nomor_transaksi', 'AKHIR')
            ->assertJsonPath('ringkasan.total_omzet', 170000);

        $this->getJson($url.'&page=2')->assertOk()
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.1.nomor_transaksi', 'AWAL')
            ->assertJsonPath('ringkasan.total_omzet', 170000);

        $this->getJson('/api/v1/kasir/transaksi?tanggal=2025-11-30')->assertOk()
            ->assertJsonPath('data.total', 2);
    }

    public function test_menolak_rentang_terbalik_tidak_lengkap_dan_tanggal_tidak_valid(): void
    {
        $this->actingAsKasir();

        $this->getJson('/api/v1/kasir/transaksi?tanggal_awal=2026-02-01&tanggal_akhir=2026-01-31')
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_akhir');
        $this->getJson('/api/v1/kasir/transaksi?tanggal_awal=2026-01-01')
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_akhir');
        $this->getJson('/api/v1/kasir/transaksi?tanggal_awal=2026-02-30&tanggal_akhir=2026-03-31')
            ->assertUnprocessable()->assertJsonValidationErrors('tanggal_awal');
    }

    public function test_ekspor_excel_mencakup_semua_transaksi_yang_cocok_dengan_filter(): void
    {
        $this->actingAsKasir();
        for ($i = 1; $i <= 16; $i++) {
            $this->addTransaction('TUNAI-'.$i, '2025-12-31 18:02:03');
        }
        $this->addTransaction('QRIS-DIKECUALIKAN', '2026-01-01 00:00:00', 'qris');
        $this->addTransaction('DI-LUAR-PERIODE', '2025-03-01 00:00:00');

        $response = $this->getJson('/api/v1/kasir/transaksi/ekspor?tanggal_awal=2026-01-01&tanggal_akhir=2026-12-31&metode_bayar=tunai&page=2')
            ->assertOk()
            ->assertDownload('buku-transaksi.xlsx')
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $file = tmpfile();
        fwrite($file, $response->streamedContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(stream_get_meta_data($file)['uri']));
        try {
            $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $rows = $sheet->sheetData->row;
            $this->assertCount(17, $rows);
            $this->assertSame('TUNAI-16', (string) $rows[1]->c[0]->is->t);
            $this->assertSame('TUNAI-1', (string) $rows[16]->c[0]->is->t);
            $this->assertSame('2026-01-01 01:02:03', (string) $rows[1]->c[1]->is->t);
            $this->assertSame('=Kasir & Tim', (string) $rows[1]->c[2]->is->t);
            $this->assertSame('10000', (string) $rows[1]->c[3]->v);
        } finally {
            $zip->close();
            fclose($file);
        }
    }

    public function test_ekspor_memerlukan_login(): void
    {
        $this->getJson('/api/v1/kasir/transaksi/ekspor')->assertUnauthorized();
    }

    private function addTransaction(string $number, string $date, string $method = 'tunai'): void
    {
        DB::table('transaksi_kasir')->insert([
            'nomor_transaksi' => $number,
            'tanggal_transaksi' => $date,
            'total_belanja' => 10000,
            'metode_bayar' => $method,
            'kasir_nama' => '=Kasir & Tim',
        ]);
    }
}
