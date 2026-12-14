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
            $requiredParts = [
                '[Content_Types].xml',
                '_rels/.rels',
                'xl/_rels/workbook.xml.rels',
                'xl/workbook.xml',
                'xl/styles.xml',
                'xl/worksheets/sheet1.xml',
            ];
            foreach ($requiredParts as $part) {
                $content = $zip->getFromName($part);
                $this->assertIsString($content, "Part {$part} harus ada di arsip .xlsx.");
                $this->assertNotFalse(simplexml_load_string($content), "Part {$part} harus berupa XML valid.");
            }

            $styles = simplexml_load_string($zip->getFromName('xl/styles.xml'));
            $this->assertSame(
                '"Rp "#,##0',
                (string) $styles->numFmts->numFmt[0]['formatCode']
            );
            $this->assertSame('none', (string) $styles->fills->fill[0]->patternFill['patternType']);
            $this->assertSame('gray125', (string) $styles->fills->fill[1]->patternFill['patternType']);
            $this->assertSame((int) $styles->fonts['count'], $styles->fonts->font->count());
            $this->assertSame((int) $styles->fills['count'], $styles->fills->fill->count());
            $this->assertSame((int) $styles->borders['count'], $styles->borders->border->count());
            $cellXfsCount = (int) $styles->cellXfs['count'];
            $this->assertSame($cellXfsCount, $styles->cellXfs->xf->count());

            $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertSame('8', (string) $sheet->sheetViews->sheetView->pane['ySplit']);
            $this->assertSame(7, $sheet->cols->col->count());
            $this->assertSame('A8:G24', (string) $sheet->autoFilter['ref']);
            $this->assertSame((int) $sheet->mergeCells['count'], $sheet->mergeCells->mergeCell->count());
            $this->assertSame('landscape', (string) $sheet->pageSetup['orientation']);

            // Pastikan seluruh referensi style berada dalam rentang cellXfs yang valid
            foreach ($sheet->sheetData->row as $rowXml) {
                foreach ($rowXml->c as $cellXml) {
                    $styleIdx = (int) $cellXml['s'];
                    $this->assertGreaterThanOrEqual(0, $styleIdx);
                    $this->assertLessThan($cellXfsCount, $styleIdx);
                }
            }

            // 8 header/banner/KPI rows + 16 data rows + 1 total row + 1 spacer + 1 footer note = 27 rows
            $rows = $sheet->sheetData->row;
            $this->assertCount(27, $rows);

            // Banner, metadata filter, dan kartu KPI
            $this->assertSame('WARUNG SEMBAKO IBU BETI', (string) $rows[0]->c[0]->is->t);
            $this->assertStringContainsString('01 Jan 2026 - 31 Des 2026', (string) $rows[2]->c[0]->is->t);
            $this->assertStringContainsString('TUNAI', (string) $rows[2]->c[0]->is->t);
            $this->assertSame('COUNT(E9:E24)', (string) $rows[5]->c[0]->f);
            $this->assertSame('16', (string) $rows[5]->c[0]->v);
            $this->assertSame('SUM(E9:E24)', (string) $rows[5]->c[2]->f);
            $this->assertSame('160000', (string) $rows[5]->c[2]->v);
            $this->assertSame('AVERAGE(E9:E24)', (string) $rows[5]->c[4]->f);
            $this->assertSame('10000', (string) $rows[5]->c[4]->v);
            $this->assertSame('16 Tunai  |  0 QRIS', (string) $rows[5]->c[5]->is->t);

            // Baris data pertama (row 9 -> index 8) dan terakhir (row 24 -> index 23)
            $this->assertSame('1', (string) $rows[8]->c[0]->v);
            $this->assertSame('TUNAI-16', (string) $rows[8]->c[1]->is->t);
            $this->assertSame('2026-01-01 01:02:03', (string) $rows[8]->c[2]->is->t);
            $this->assertSame('=Kasir & Tim', (string) $rows[8]->c[3]->is->t);
            $this->assertSame('10000', (string) $rows[8]->c[4]->v);
            $this->assertSame('TUNAI', (string) $rows[8]->c[5]->is->t);
            $this->assertSame('Lunas', (string) $rows[8]->c[6]->is->t);

            $this->assertSame('16', (string) $rows[23]->c[0]->v);
            $this->assertSame('TUNAI-1', (string) $rows[23]->c[1]->is->t);

            // Baris Grand Total (row 25 -> index 24)
            $this->assertSame('TOTAL KESELURUHAN (16 Transaksi)', (string) $rows[24]->c[0]->is->t);
            $this->assertSame('SUM(E9:E24)', (string) $rows[24]->c[4]->f);
            $this->assertSame('160000', (string) $rows[24]->c[4]->v);
        } finally {
            $zip->close();
            fclose($file);
        }
    }

    public function test_ekspor_excel_menangani_hasil_kosong_dengan_template_rapi(): void
    {
        $this->actingAsKasir();

        $response = $this->getJson('/api/v1/kasir/transaksi/ekspor?tanggal_awal=2026-01-01&tanggal_akhir=2026-01-31')
            ->assertOk()
            ->assertDownload('buku-transaksi.xlsx')
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $file = tmpfile();
        fwrite($file, $response->streamedContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(stream_get_meta_data($file)['uri']));
        try {
            $styles = simplexml_load_string($zip->getFromName('xl/styles.xml'));
            $this->assertNotFalse($styles);

            $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
            $this->assertNotFalse($sheet);
            $this->assertSame(0, $sheet->autoFilter->count());
            $this->assertSame((int) $sheet->mergeCells['count'], $sheet->mergeCells->mergeCell->count());

            $rows = $sheet->sheetData->row;
            $this->assertCount(11, $rows);
            $this->assertSame('0', (string) $rows[5]->c[0]->v);
            $this->assertSame(0, $rows[5]->c[0]->f->count());
            $this->assertSame('0', (string) $rows[5]->c[2]->v);
            $this->assertSame('0 Tunai  |  0 QRIS', (string) $rows[5]->c[5]->is->t);
            $this->assertSame('Belum ada transaksi pada periode / filter yang dipilih.', (string) $rows[8]->c[0]->is->t);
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
