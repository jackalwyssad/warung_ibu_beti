<?php

namespace App\Actions;

use App\Models\TransaksiKasir;
use RuntimeException;
use XMLWriter;
use ZipArchive;

class EksporBukuTransaksiAction
{
    private const NAMESPACE_WORKSHEET = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const NAMESPACE_OFFICE_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const NAMESPACE_PACKAGE_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const DATA_START_ROW = 9;

    private const HEADER_ROW = 8;

    private const NUM_FMT_RUPIAH = 164;

    private const NUM_FMT_INTEGER = 165;

    private const NUM_FMT_TRANSAKSI = 166;

    private const STYLE_TITLE = 1;

    private const STYLE_SUBTITLE = 2;

    private const STYLE_META_LEFT = 3;

    private const STYLE_META_RIGHT = 4;

    private const STYLE_SPACER = 5;

    private const STYLE_KPI_LBL_SLATE = 6;

    private const STYLE_KPI_LBL_GREEN = 7;

    private const STYLE_KPI_LBL_SKY = 8;

    private const STYLE_KPI_VAL_COUNT = 9;

    private const STYLE_KPI_VAL_OMZET = 10;

    private const STYLE_KPI_VAL_AVG = 11;

    private const STYLE_KPI_VAL_METODE = 12;

    private const STYLE_TH_CENTER = 13;

    private const STYLE_TH_LEFT = 14;

    private const STYLE_TH_RIGHT = 15;

    private const STYLE_TD_ODD_NO = 16;

    private const STYLE_TD_EVEN_NO = 17;

    private const STYLE_TD_ODD_BOLD = 18;

    private const STYLE_TD_EVEN_BOLD = 19;

    private const STYLE_TD_ODD_CENTER = 20;

    private const STYLE_TD_EVEN_CENTER = 21;

    private const STYLE_TD_ODD_LEFT = 22;

    private const STYLE_TD_EVEN_LEFT = 23;

    private const STYLE_TD_ODD_RP = 24;

    private const STYLE_TD_EVEN_RP = 25;

    private const STYLE_BADGE_GREEN = 26;

    private const STYLE_BADGE_SKY = 27;

    private const STYLE_BADGE_AMBER = 28;

    private const STYLE_BADGE_NEUTRAL = 29;

    private const STYLE_TOTAL_LABEL = 30;

    private const STYLE_TOTAL_RP = 31;

    private const STYLE_TOTAL_TRAIL = 32;

    private const STYLE_EMPTY = 33;

    private const STYLE_FOOTER_NOTE = 34;

    /**
     * @param  iterable<TransaksiKasir>  $transaksi
     * @param  array{periode?: string, metode_bayar?: string, pencarian?: ?string, dicetak_pada?: string}  $meta
     */
    public function execute(iterable $transaksi, string $zonaWaktu, array $meta = []): void
    {
        $lembar = tmpfile();
        $fragmenData = tmpfile();
        $styles = tmpfile();
        $arsip = tmpfile();
        if ($lembar === false || $fragmenData === false || $styles === false || $arsip === false) {
            foreach ([$lembar, $fragmenData, $styles, $arsip] as $handle) {
                if (is_resource($handle)) {
                    fclose($handle);
                }
            }
            throw new RuntimeException('File sementara untuk ekspor tidak bisa dibuat.');
        }

        try {
            $pathLembar = stream_get_meta_data($lembar)['uri'];
            $pathFragmen = stream_get_meta_data($fragmenData)['uri'];
            $pathStyles = stream_get_meta_data($styles)['uri'];
            $pathArsip = stream_get_meta_data($arsip)['uri'];

            $this->tulisStyles($pathStyles);
            $ringkasan = $this->tulisFragmenData($pathFragmen, $transaksi, $zonaWaktu);
            $this->tulisLembar($pathLembar, $pathFragmen, $ringkasan, $meta);

            $zip = new ZipArchive;
            if ($zip->open($pathArsip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Arsip Excel tidak bisa dibuat.');
            }

            $zip->addFromString('[Content_Types].xml', <<<'XML'
                <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
                <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                  <Default Extension="xml" ContentType="application/xml"/>
                  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
                </Types>
                XML);
            $zip->addFromString('_rels/.rels', $this->relationshipDaftar([
                ['id' => 'rId1', 'type' => 'officeDocument', 'target' => 'xl/workbook.xml'],
            ]));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relationshipDaftar([
                ['id' => 'rId1', 'type' => 'worksheet', 'target' => 'worksheets/sheet1.xml'],
                ['id' => 'rId2', 'type' => 'styles', 'target' => 'styles.xml'],
            ]));
            $zip->addFromString('xl/workbook.xml', sprintf(
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="%s" xmlns:r="%s"><sheets><sheet name="Buku Transaksi" sheetId="1" r:id="rId1"/></sheets><calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>',
                self::NAMESPACE_WORKSHEET,
                self::NAMESPACE_OFFICE_REL,
            ));
            if (! $zip->addFile($pathStyles, 'xl/styles.xml') || ! $zip->addFile($pathLembar, 'xl/worksheets/sheet1.xml') || ! $zip->close()) {
                throw new RuntimeException('Arsip Excel tidak bisa disimpan.');
            }

            readfile($pathArsip);
        } finally {
            fclose($lembar);
            fclose($fragmenData);
            fclose($styles);
            fclose($arsip);
        }
    }

    /**
     * @param  iterable<TransaksiKasir>  $transaksi
     * @return array{jumlah: int, omzet: int, tunai: int, qris: int, lainnya: int}
     */
    private function tulisFragmenData(string $pathFragmen, iterable $transaksi, string $zonaWaktu): array
    {
        $xml = new XMLWriter;
        if (! $xml->openUri($pathFragmen)) {
            throw new RuntimeException('Fragmen data transaksi tidak bisa ditulis.');
        }

        $nomorUrut = 0;
        $totalOmzet = 0;
        $jumlahTunai = 0;
        $jumlahQris = 0;
        $jumlahLainnya = 0;

        foreach ($transaksi as $baris) {
            $nomorUrut++;
            $rowNumber = self::DATA_START_ROW + $nomorUrut - 1;
            $isOdd = $nomorUrut % 2 === 1;

            $nominal = (int) $baris->total_belanja;
            $totalOmzet += $nominal;

            $metodeLower = strtolower((string) $baris->metode_bayar);
            if ($metodeLower === 'tunai') {
                $jumlahTunai++;
                $styleMetode = self::STYLE_BADGE_GREEN;
            } elseif ($metodeLower === 'qris') {
                $jumlahQris++;
                $styleMetode = self::STYLE_BADGE_SKY;
            } else {
                $jumlahLainnya++;
                $styleMetode = self::STYLE_BADGE_NEUTRAL;
            }

            $statusLower = strtolower((string) $baris->status_bayar);
            $styleStatus = $statusLower === 'lunas' ? self::STYLE_BADGE_GREEN : self::STYLE_BADGE_AMBER;

            $xml->startElement('row');
            $xml->writeAttribute('r', (string) $rowNumber);
            $xml->writeAttribute('ht', '22');
            $xml->writeAttribute('customHeight', '1');

            $this->tulisSelAngka($xml, "A{$rowNumber}", $nomorUrut, $isOdd ? self::STYLE_TD_ODD_NO : self::STYLE_TD_EVEN_NO);
            $this->tulisSelTeks($xml, "B{$rowNumber}", (string) $baris->nomor_transaksi, $isOdd ? self::STYLE_TD_ODD_BOLD : self::STYLE_TD_EVEN_BOLD);
            $this->tulisSelTeks(
                $xml,
                "C{$rowNumber}",
                $baris->tanggal_transaksi->copy()->setTimezone($zonaWaktu)->format('Y-m-d H:i:s'),
                $isOdd ? self::STYLE_TD_ODD_CENTER : self::STYLE_TD_EVEN_CENTER
            );
            $this->tulisSelTeks($xml, "D{$rowNumber}", (string) $baris->kasir_nama, $isOdd ? self::STYLE_TD_ODD_LEFT : self::STYLE_TD_EVEN_LEFT);
            $this->tulisSelAngka($xml, "E{$rowNumber}", $nominal, $isOdd ? self::STYLE_TD_ODD_RP : self::STYLE_TD_EVEN_RP);
            $this->tulisSelTeks($xml, "F{$rowNumber}", strtoupper((string) $baris->metode_bayar), $styleMetode);
            $this->tulisSelTeks($xml, "G{$rowNumber}", ucfirst((string) $baris->status_bayar), $styleStatus);

            $xml->endElement();
        }

        $xml->flush();

        return [
            'jumlah' => $nomorUrut,
            'omzet' => $totalOmzet,
            'tunai' => $jumlahTunai,
            'qris' => $jumlahQris,
            'lainnya' => $jumlahLainnya,
        ];
    }

    /**
     * @param  array{jumlah: int, omzet: int, tunai: int, qris: int, lainnya: int}  $ringkasan
     * @param  array{periode?: string, metode_bayar?: string, pencarian?: ?string, dicetak_pada?: string}  $meta
     */
    private function tulisLembar(string $pathLembar, string $pathFragmen, array $ringkasan, array $meta): void
    {
        $xml = new XMLWriter;
        if (! $xml->openUri($pathLembar)) {
            throw new RuntimeException('Lembar transaksi tidak bisa ditulis.');
        }

        $jumlah = $ringkasan['jumlah'];
        $omzet = $ringkasan['omzet'];
        $lastDataRow = self::DATA_START_ROW + $jumlah - 1;
        $footerNoteRow = $jumlah > 0 ? $lastDataRow + 3 : 11;

        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElementNs(null, 'worksheet', self::NAMESPACE_WORKSHEET);

        // 1. sheetPr
        $xml->startElement('sheetPr');
        $xml->startElement('tabColor');
        $xml->writeAttribute('rgb', 'FF166534');
        $xml->endElement();
        $xml->startElement('pageSetUpPr');
        $xml->writeAttribute('fitToPage', '1');
        $xml->endElement();
        $xml->endElement();

        // 2. dimension
        $xml->startElement('dimension');
        $xml->writeAttribute('ref', "A1:G{$footerNoteRow}");
        $xml->endElement();

        // 3. sheetViews (freeze header row 8 & sembunyikan gridlines default agar desain kartu rapi)
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('tabSelected', '1');
        $xml->writeAttribute('showGridLines', '0');
        $xml->writeAttribute('workbookViewId', '0');
        $xml->startElement('pane');
        $xml->writeAttribute('ySplit', (string) self::HEADER_ROW);
        $xml->writeAttribute('topLeftCell', 'A'.self::DATA_START_ROW);
        $xml->writeAttribute('activePane', 'bottomLeft');
        $xml->writeAttribute('state', 'frozen');
        $xml->endElement();
        $xml->startElement('selection');
        $xml->writeAttribute('pane', 'bottomLeft');
        $xml->writeAttribute('activeCell', 'A'.self::DATA_START_ROW);
        $xml->writeAttribute('sqref', 'A'.self::DATA_START_ROW);
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();

        // 4. sheetFormatPr
        $xml->startElement('sheetFormatPr');
        $xml->writeAttribute('defaultRowHeight', '20');
        $xml->endElement();

        // 5. cols
        $lebarKolom = [
            1 => 7,
            2 => 26,
            3 => 23,
            4 => 24,
            5 => 20,
            6 => 14,
            7 => 14,
        ];
        $xml->startElement('cols');
        foreach ($lebarKolom as $indeks => $lebar) {
            $xml->startElement('col');
            $xml->writeAttribute('min', (string) $indeks);
            $xml->writeAttribute('max', (string) $indeks);
            $xml->writeAttribute('width', (string) $lebar);
            $xml->writeAttribute('customWidth', '1');
            $xml->endElement();
        }
        $xml->endElement();

        // 6. sheetData
        $xml->startElement('sheetData');

        // Row 1: Banner Judul Utama
        $this->tulisBarisMergedTeks($xml, 1, 34, [
            ['range' => ['A', 'G'], 'nilai' => 'WARUNG SEMBAKO IBU BETI', 'style' => self::STYLE_TITLE],
        ]);

        // Row 2: Subjudul Laporan
        $this->tulisBarisMergedTeks($xml, 2, 22, [
            ['range' => ['A', 'G'], 'nilai' => 'LAPORAN BUKU TRANSAKSI KASIR POS', 'style' => self::STYLE_SUBTITLE],
        ]);

        // Row 3: Filter & Waktu Cetak
        $periode = $meta['periode'] ?? 'Semua Periode';
        $metodeFilter = $meta['metode_bayar'] ?? 'Semua Metode';
        $teksMetaKiri = "Periode: {$periode}  |  Metode: {$metodeFilter}";
        if (! empty($meta['pencarian'])) {
            $teksMetaKiri .= "  |  Cari: {$meta['pencarian']}";
        }
        $dicetakPada = $meta['dicetak_pada'] ?? '-';
        $this->tulisBarisMergedTeks($xml, 3, 21, [
            ['range' => ['A', 'D'], 'nilai' => $teksMetaKiri, 'style' => self::STYLE_META_LEFT],
            ['range' => ['E', 'G'], 'nilai' => "Diekspor: {$dicetakPada}", 'style' => self::STYLE_META_RIGHT],
        ]);

        // Row 4: Spacer
        $this->tulisBarisKosong($xml, 4, 10);

        // Row 5: Label KPI Cards
        $this->tulisBarisMergedTeks($xml, 5, 19, [
            ['range' => ['A', 'B'], 'nilai' => 'TOTAL TRANSAKSI', 'style' => self::STYLE_KPI_LBL_SLATE],
            ['range' => ['C', 'D'], 'nilai' => 'TOTAL OMZET', 'style' => self::STYLE_KPI_LBL_GREEN],
            ['range' => ['E', 'E'], 'nilai' => 'RATA-RATA / TRX', 'style' => self::STYLE_KPI_LBL_SLATE],
            ['range' => ['F', 'G'], 'nilai' => 'TUNAI / QRIS', 'style' => self::STYLE_KPI_LBL_SKY],
        ]);

        // Row 6: Nilai KPI Cards
        $breakdownMetode = "{$ringkasan['tunai']} Tunai  |  {$ringkasan['qris']} QRIS";
        if ($ringkasan['lainnya'] > 0) {
            $breakdownMetode .= "  |  {$ringkasan['lainnya']} Lainnya";
        }

        $xml->startElement('row');
        $xml->writeAttribute('r', '6');
        $xml->writeAttribute('ht', '28');
        $xml->writeAttribute('customHeight', '1');
        if ($jumlah > 0) {
            $rangeNominal = 'E'.self::DATA_START_ROW.":E{$lastDataRow}";
            $rataRata = round($omzet / $jumlah, 2);

            $this->tulisSelFormula($xml, 'A6', "COUNT({$rangeNominal})", $jumlah, self::STYLE_KPI_VAL_COUNT);
            $this->tulisSelKosong($xml, 'B6', self::STYLE_KPI_VAL_COUNT);

            $this->tulisSelFormula($xml, 'C6', "SUM({$rangeNominal})", $omzet, self::STYLE_KPI_VAL_OMZET);
            $this->tulisSelKosong($xml, 'D6', self::STYLE_KPI_VAL_OMZET);

            $this->tulisSelFormula($xml, 'E6', "AVERAGE({$rangeNominal})", $rataRata, self::STYLE_KPI_VAL_AVG);
        } else {
            $this->tulisSelAngka($xml, 'A6', 0, self::STYLE_KPI_VAL_COUNT);
            $this->tulisSelKosong($xml, 'B6', self::STYLE_KPI_VAL_COUNT);

            $this->tulisSelAngka($xml, 'C6', 0, self::STYLE_KPI_VAL_OMZET);
            $this->tulisSelKosong($xml, 'D6', self::STYLE_KPI_VAL_OMZET);

            $this->tulisSelAngka($xml, 'E6', 0, self::STYLE_KPI_VAL_AVG);
        }
        $this->tulisSelTeks($xml, 'F6', $breakdownMetode, self::STYLE_KPI_VAL_METODE);
        $this->tulisSelKosong($xml, 'G6', self::STYLE_KPI_VAL_METODE);
        $xml->endElement();

        // Row 7: Spacer
        $this->tulisBarisKosong($xml, 7, 10);

        // Row 8: Header Tabel
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) self::HEADER_ROW);
        $xml->writeAttribute('ht', '28');
        $xml->writeAttribute('customHeight', '1');
        $this->tulisSelTeks($xml, 'A8', 'No.', self::STYLE_TH_CENTER);
        $this->tulisSelTeks($xml, 'B8', 'No. Transaksi', self::STYLE_TH_LEFT);
        $this->tulisSelTeks($xml, 'C8', 'Waktu Transaksi (WIB)', self::STYLE_TH_CENTER);
        $this->tulisSelTeks($xml, 'D8', 'Kasir', self::STYLE_TH_LEFT);
        $this->tulisSelTeks($xml, 'E8', 'Total Belanja (Rp)', self::STYLE_TH_RIGHT);
        $this->tulisSelTeks($xml, 'F8', 'Metode', self::STYLE_TH_CENTER);
        $this->tulisSelTeks($xml, 'G8', 'Status', self::STYLE_TH_CENTER);
        $xml->endElement();

        // Rows 9..: Stream-copy isi fragmen atau tampilkan empty state + total keseluruhan
        if ($jumlah > 0) {
            $this->salinFragmenKeXml($xml, $pathFragmen);

            $totalRow = $lastDataRow + 1;
            $xml->startElement('row');
            $xml->writeAttribute('r', (string) $totalRow);
            $xml->writeAttribute('ht', '26');
            $xml->writeAttribute('customHeight', '1');
            $this->tulisSelTeks($xml, "A{$totalRow}", "TOTAL KESELURUHAN ({$jumlah} Transaksi)", self::STYLE_TOTAL_LABEL);
            foreach (['B', 'C', 'D'] as $col) {
                $this->tulisSelKosong($xml, "{$col}{$totalRow}", self::STYLE_TOTAL_LABEL);
            }
            $this->tulisSelFormula($xml, "E{$totalRow}", 'SUM(E'.self::DATA_START_ROW.":E{$lastDataRow})", $omzet, self::STYLE_TOTAL_RP);
            $this->tulisSelKosong($xml, "F{$totalRow}", self::STYLE_TOTAL_TRAIL);
            $this->tulisSelKosong($xml, "G{$totalRow}", self::STYLE_TOTAL_TRAIL);
            $xml->endElement();

            $this->tulisBarisKosong($xml, $totalRow + 1, 10);
        } else {
            $this->tulisBarisMergedTeks($xml, 9, 30, [
                ['range' => ['A', 'G'], 'nilai' => 'Belum ada transaksi pada periode / filter yang dipilih.', 'style' => self::STYLE_EMPTY],
            ]);
            $this->tulisBarisKosong($xml, 10, 10);
        }

        // Baris catatan kaki dokumen
        $this->tulisBarisMergedTeks($xml, $footerNoteRow, 18, [
            [
                'range' => ['A', 'G'],
                'nilai' => 'Dokumen ini dihasilkan otomatis oleh Sistem Kasir POS & Buku Transaksi Warung Ibu Beti (WIB).',
                'style' => self::STYLE_FOOTER_NOTE,
            ],
        ]);

        $xml->endElement(); // sheetData

        // 7. autoFilter (hanya jika ada data)
        if ($jumlah > 0) {
            $xml->startElement('autoFilter');
            $xml->writeAttribute('ref', 'A'.self::HEADER_ROW.":G{$lastDataRow}");
            $xml->endElement();
        }

        // 8. mergeCells
        $merges = [
            'A1:G1',
            'A2:G2',
            'A3:D3',
            'E3:G3',
            'A5:B5',
            'C5:D5',
            'F5:G5',
            'A6:B6',
            'C6:D6',
            'F6:G6',
        ];
        if ($jumlah > 0) {
            $totalRow = $lastDataRow + 1;
            $merges[] = "A{$totalRow}:D{$totalRow}";
            $merges[] = "F{$totalRow}:G{$totalRow}";
        } else {
            $merges[] = 'A9:G9';
        }
        $merges[] = "A{$footerNoteRow}:G{$footerNoteRow}";

        $xml->startElement('mergeCells');
        $xml->writeAttribute('count', (string) count($merges));
        foreach ($merges as $refMerge) {
            $xml->startElement('mergeCell');
            $xml->writeAttribute('ref', $refMerge);
            $xml->endElement();
        }
        $xml->endElement();

        // 9. pageMargins
        $xml->startElement('pageMargins');
        $xml->writeAttribute('left', '0.5');
        $xml->writeAttribute('right', '0.5');
        $xml->writeAttribute('top', '0.6');
        $xml->writeAttribute('bottom', '0.6');
        $xml->writeAttribute('header', '0.3');
        $xml->writeAttribute('footer', '0.3');
        $xml->endElement();

        // 10. pageSetup (A4 Landscape fit-to-width)
        $xml->startElement('pageSetup');
        $xml->writeAttribute('paperSize', '9');
        $xml->writeAttribute('orientation', 'landscape');
        $xml->writeAttribute('fitToWidth', '1');
        $xml->writeAttribute('fitToHeight', '0');
        $xml->endElement();

        $xml->endElement(); // worksheet
        $xml->endDocument();
        $xml->flush();
    }

    private function salinFragmenKeXml(XMLWriter $xml, string $pathFragmen): void
    {
        $handle = fopen($pathFragmen, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Fragmen data transaksi tidak dapat dibaca.');
        }

        try {
            while (! feof($handle)) {
                $chunk = fread($handle, 65536);
                if ($chunk === false) {
                    throw new RuntimeException('Gagal membaca fragmen data transaksi.');
                }
                if ($chunk !== '') {
                    $xml->writeRaw($chunk);
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  list<array{range: array{0: string, 1: string}, nilai: string, style: int}>  $segmen
     */
    private function tulisBarisMergedTeks(XMLWriter $xml, int $rowNumber, int $height, array $segmen): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $rowNumber);
        $xml->writeAttribute('ht', (string) $height);
        $xml->writeAttribute('customHeight', '1');

        foreach ($segmen as $bagian) {
            [$awal, $akhir] = $bagian['range'];
            $kolomList = range($awal, $akhir);
            foreach ($kolomList as $indeks => $kolom) {
                $ref = "{$kolom}{$rowNumber}";
                if ($indeks === 0) {
                    $this->tulisSelTeks($xml, $ref, $bagian['nilai'], $bagian['style']);
                } else {
                    $this->tulisSelKosong($xml, $ref, $bagian['style']);
                }
            }
        }

        $xml->endElement();
    }

    private function tulisBarisKosong(XMLWriter $xml, int $rowNumber, int $height): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $rowNumber);
        $xml->writeAttribute('ht', (string) $height);
        $xml->writeAttribute('customHeight', '1');
        $this->tulisSelKosong($xml, "A{$rowNumber}", self::STYLE_SPACER);
        $xml->endElement();
    }

    private function tulisSelTeks(XMLWriter $xml, string $ref, string $value, int $style): void
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value) ?? '';

        $xml->startElement('c');
        $xml->writeAttribute('r', $ref);
        $xml->writeAttribute('s', (string) $style);
        $xml->writeAttribute('t', 'inlineStr');
        $xml->startElement('is');
        $xml->startElement('t');
        $xml->writeAttribute('xml:space', 'preserve');
        $xml->text($clean);
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
    }

    private function tulisSelAngka(XMLWriter $xml, string $ref, int|float $value, int $style): void
    {
        $xml->startElement('c');
        $xml->writeAttribute('r', $ref);
        $xml->writeAttribute('s', (string) $style);
        $xml->writeElement('v', (string) $value);
        $xml->endElement();
    }

    private function tulisSelFormula(XMLWriter $xml, string $ref, string $formula, int|float $cachedValue, int $style): void
    {
        $xml->startElement('c');
        $xml->writeAttribute('r', $ref);
        $xml->writeAttribute('s', (string) $style);
        $xml->writeElement('f', $formula);
        $xml->writeElement('v', (string) $cachedValue);
        $xml->endElement();
    }

    private function tulisSelKosong(XMLWriter $xml, string $ref, int $style): void
    {
        $xml->startElement('c');
        $xml->writeAttribute('r', $ref);
        $xml->writeAttribute('s', (string) $style);
        $xml->endElement();
    }

    private function tulisStyles(string $pathStyles): void
    {
        $xml = new XMLWriter;
        if (! $xml->openUri($pathStyles)) {
            throw new RuntimeException('File style Excel tidak bisa ditulis.');
        }

        $numFmts = [
            ['id' => self::NUM_FMT_RUPIAH, 'code' => '"Rp "#,##0'],
            ['id' => self::NUM_FMT_INTEGER, 'code' => '#,##0'],
            ['id' => self::NUM_FMT_TRANSAKSI, 'code' => '#,##0" transaksi"'],
        ];

        $fonts = [
            ['sz' => '10', 'rgb' => 'FF1E293B', 'b' => false, 'i' => false],  // 0: default
            ['sz' => '16', 'rgb' => 'FFFFFFFF', 'b' => true, 'i' => false],   // 1: title
            ['sz' => '10.5', 'rgb' => 'FFDCFCE7', 'b' => true, 'i' => false], // 2: subtitle
            ['sz' => '9.5', 'rgb' => 'FF1E293B', 'b' => false, 'i' => false], // 3: meta left
            ['sz' => '9', 'rgb' => 'FF475569', 'b' => false, 'i' => true],    // 4: meta right
            ['sz' => '8.5', 'rgb' => 'FF475569', 'b' => true, 'i' => false],  // 5: KPI lbl slate
            ['sz' => '8.5', 'rgb' => 'FF166534', 'b' => true, 'i' => false],  // 6: KPI lbl green
            ['sz' => '8.5', 'rgb' => 'FF0369A1', 'b' => true, 'i' => false],  // 7: KPI lbl sky
            ['sz' => '14', 'rgb' => 'FF0F172A', 'b' => true, 'i' => false],   // 8: KPI val dark
            ['sz' => '14', 'rgb' => 'FF15803D', 'b' => true, 'i' => false],   // 9: KPI val green
            ['sz' => '11', 'rgb' => 'FF0369A1', 'b' => true, 'i' => false],   // 10: KPI val sky
            ['sz' => '10', 'rgb' => 'FFFFFFFF', 'b' => true, 'i' => false],   // 11: table header
            ['sz' => '10', 'rgb' => 'FF0F172A', 'b' => true, 'i' => false],   // 12: data bold
            ['sz' => '9.5', 'rgb' => 'FF166534', 'b' => true, 'i' => false],  // 13: badge green
            ['sz' => '9.5', 'rgb' => 'FF0369A1', 'b' => true, 'i' => false],  // 14: badge sky
            ['sz' => '9.5', 'rgb' => 'FFB45309', 'b' => true, 'i' => false],  // 15: badge amber
            ['sz' => '9.5', 'rgb' => 'FF475569', 'b' => false, 'i' => false], // 16: data muted
            ['sz' => '9', 'rgb' => 'FF64748B', 'b' => false, 'i' => true],    // 17: footer / empty
            ['sz' => '11', 'rgb' => 'FF166534', 'b' => true, 'i' => false],   // 18: grand total
        ];

        $fills = [
            ['type' => 'none', 'rgb' => null],
            ['type' => 'gray125', 'rgb' => null],
            ['type' => 'solid', 'rgb' => 'FF0F172A'], // 2: slate dark banner
            ['type' => 'solid', 'rgb' => 'FF166534'], // 3: emerald header/subtitle
            ['type' => 'solid', 'rgb' => 'FFF0FDF4'], // 4: mint tint
            ['type' => 'solid', 'rgb' => 'FFF8FAFC'], // 5: subtle zebra even / KPI slate
            ['type' => 'solid', 'rgb' => 'FFFFFFFF'], // 6: white zebra odd
            ['type' => 'solid', 'rgb' => 'FFDCFCE7'], // 7: badge green
            ['type' => 'solid', 'rgb' => 'FFE0F2FE'], // 8: badge sky
            ['type' => 'solid', 'rgb' => 'FFFEF3C7'], // 9: badge amber
            ['type' => 'solid', 'rgb' => 'FFF0F9FF'], // 10: KPI sky
            ['type' => 'solid', 'rgb' => 'FFF1F5F9'], // 11: badge neutral / empty
        ];

        $borders = [
            [], // 0: none
            ['bottom' => ['style' => 'medium', 'rgb' => 'FF15803D']], // 1: title bottom accent
            ['bottom' => ['style' => 'thin', 'rgb' => 'FFBBF7D0']],   // 2: meta bottom
            [ // 3: KPI label slate
                'left' => ['style' => 'thin', 'rgb' => 'FFCBD5E1'],
                'right' => ['style' => 'thin', 'rgb' => 'FFCBD5E1'],
                'top' => ['style' => 'medium', 'rgb' => 'FF0F172A'],
            ],
            [ // 4: KPI label green
                'left' => ['style' => 'thin', 'rgb' => 'FFBBF7D0'],
                'right' => ['style' => 'thin', 'rgb' => 'FFBBF7D0'],
                'top' => ['style' => 'medium', 'rgb' => 'FF15803D'],
            ],
            [ // 5: KPI label sky
                'left' => ['style' => 'thin', 'rgb' => 'FFBAE6FD'],
                'right' => ['style' => 'thin', 'rgb' => 'FFBAE6FD'],
                'top' => ['style' => 'medium', 'rgb' => 'FF0369A1'],
            ],
            [ // 6: KPI value slate
                'left' => ['style' => 'thin', 'rgb' => 'FFCBD5E1'],
                'right' => ['style' => 'thin', 'rgb' => 'FFCBD5E1'],
                'bottom' => ['style' => 'thin', 'rgb' => 'FFCBD5E1'],
            ],
            [ // 7: KPI value green
                'left' => ['style' => 'thin', 'rgb' => 'FFBBF7D0'],
                'right' => ['style' => 'thin', 'rgb' => 'FFBBF7D0'],
                'bottom' => ['style' => 'thin', 'rgb' => 'FFBBF7D0'],
            ],
            [ // 8: KPI value sky
                'left' => ['style' => 'thin', 'rgb' => 'FFBAE6FD'],
                'right' => ['style' => 'thin', 'rgb' => 'FFBAE6FD'],
                'bottom' => ['style' => 'thin', 'rgb' => 'FFBAE6FD'],
            ],
            [ // 9: table header
                'left' => ['style' => 'thin', 'rgb' => 'FF15803D'],
                'right' => ['style' => 'thin', 'rgb' => 'FF15803D'],
                'top' => ['style' => 'medium', 'rgb' => 'FF0F172A'],
                'bottom' => ['style' => 'medium', 'rgb' => 'FF0F172A'],
            ],
            [ // 10: table data cell
                'left' => ['style' => 'thin', 'rgb' => 'FFE2E8F0'],
                'right' => ['style' => 'thin', 'rgb' => 'FFE2E8F0'],
                'top' => ['style' => 'thin', 'rgb' => 'FFE2E8F0'],
                'bottom' => ['style' => 'thin', 'rgb' => 'FFE2E8F0'],
            ],
            [ // 11: grand total
                'left' => ['style' => 'thin', 'rgb' => 'FFBBF7D0'],
                'right' => ['style' => 'thin', 'rgb' => 'FFBBF7D0'],
                'top' => ['style' => 'medium', 'rgb' => 'FF166534'],
                'bottom' => ['style' => 'double', 'rgb' => 'FF166534'],
            ],
        ];

        $cellXfs = [
            ['numFmtId' => 0, 'fontId' => 0, 'fillId' => 0, 'borderId' => 0, 'align' => null], // 0: default
            ['numFmtId' => 0, 'fontId' => 1, 'fillId' => 2, 'borderId' => 1, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 1: TITLE
            ['numFmtId' => 0, 'fontId' => 2, 'fillId' => 3, 'borderId' => 0, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 2: SUBTITLE
            ['numFmtId' => 0, 'fontId' => 3, 'fillId' => 4, 'borderId' => 2, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 3: META_LEFT
            ['numFmtId' => 0, 'fontId' => 4, 'fillId' => 4, 'borderId' => 2, 'align' => ['h' => 'right', 'v' => 'center', 'indent' => 1]], // 4: META_RIGHT
            ['numFmtId' => 0, 'fontId' => 0, 'fillId' => 0, 'borderId' => 0, 'align' => null], // 5: SPACER
            ['numFmtId' => 0, 'fontId' => 5, 'fillId' => 5, 'borderId' => 3, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 6: KPI_LBL_SLATE
            ['numFmtId' => 0, 'fontId' => 6, 'fillId' => 4, 'borderId' => 4, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 7: KPI_LBL_GREEN
            ['numFmtId' => 0, 'fontId' => 7, 'fillId' => 10, 'borderId' => 5, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 8: KPI_LBL_SKY
            ['numFmtId' => self::NUM_FMT_TRANSAKSI, 'fontId' => 8, 'fillId' => 5, 'borderId' => 6, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 9: KPI_VAL_COUNT
            ['numFmtId' => self::NUM_FMT_RUPIAH, 'fontId' => 9, 'fillId' => 4, 'borderId' => 7, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 10: KPI_VAL_OMZET
            ['numFmtId' => self::NUM_FMT_RUPIAH, 'fontId' => 8, 'fillId' => 5, 'borderId' => 6, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 11: KPI_VAL_AVG
            ['numFmtId' => 0, 'fontId' => 10, 'fillId' => 10, 'borderId' => 8, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 12: KPI_VAL_METODE
            ['numFmtId' => 0, 'fontId' => 11, 'fillId' => 3, 'borderId' => 9, 'align' => ['h' => 'center', 'v' => 'center']], // 13: TH_CENTER
            ['numFmtId' => 0, 'fontId' => 11, 'fillId' => 3, 'borderId' => 9, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 14: TH_LEFT
            ['numFmtId' => 0, 'fontId' => 11, 'fillId' => 3, 'borderId' => 9, 'align' => ['h' => 'right', 'v' => 'center', 'indent' => 1]], // 15: TH_RIGHT
            ['numFmtId' => self::NUM_FMT_INTEGER, 'fontId' => 16, 'fillId' => 6, 'borderId' => 10, 'align' => ['h' => 'center', 'v' => 'center']], // 16: TD_ODD_NO
            ['numFmtId' => self::NUM_FMT_INTEGER, 'fontId' => 16, 'fillId' => 5, 'borderId' => 10, 'align' => ['h' => 'center', 'v' => 'center']], // 17: TD_EVEN_NO
            ['numFmtId' => 0, 'fontId' => 12, 'fillId' => 6, 'borderId' => 10, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 18: TD_ODD_BOLD
            ['numFmtId' => 0, 'fontId' => 12, 'fillId' => 5, 'borderId' => 10, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 19: TD_EVEN_BOLD
            ['numFmtId' => 0, 'fontId' => 16, 'fillId' => 6, 'borderId' => 10, 'align' => ['h' => 'center', 'v' => 'center']], // 20: TD_ODD_CENTER
            ['numFmtId' => 0, 'fontId' => 16, 'fillId' => 5, 'borderId' => 10, 'align' => ['h' => 'center', 'v' => 'center']], // 21: TD_EVEN_CENTER
            ['numFmtId' => 0, 'fontId' => 0, 'fillId' => 6, 'borderId' => 10, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 22: TD_ODD_LEFT
            ['numFmtId' => 0, 'fontId' => 0, 'fillId' => 5, 'borderId' => 10, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 23: TD_EVEN_LEFT
            ['numFmtId' => self::NUM_FMT_RUPIAH, 'fontId' => 12, 'fillId' => 6, 'borderId' => 10, 'align' => ['h' => 'right', 'v' => 'center', 'indent' => 1]], // 24: TD_ODD_RP
            ['numFmtId' => self::NUM_FMT_RUPIAH, 'fontId' => 12, 'fillId' => 5, 'borderId' => 10, 'align' => ['h' => 'right', 'v' => 'center', 'indent' => 1]], // 25: TD_EVEN_RP
            ['numFmtId' => 0, 'fontId' => 13, 'fillId' => 7, 'borderId' => 10, 'align' => ['h' => 'center', 'v' => 'center']], // 26: BADGE_GREEN
            ['numFmtId' => 0, 'fontId' => 14, 'fillId' => 8, 'borderId' => 10, 'align' => ['h' => 'center', 'v' => 'center']], // 27: BADGE_SKY
            ['numFmtId' => 0, 'fontId' => 15, 'fillId' => 9, 'borderId' => 10, 'align' => ['h' => 'center', 'v' => 'center']], // 28: BADGE_AMBER
            ['numFmtId' => 0, 'fontId' => 16, 'fillId' => 11, 'borderId' => 10, 'align' => ['h' => 'center', 'v' => 'center']], // 29: BADGE_NEUTRAL
            ['numFmtId' => 0, 'fontId' => 18, 'fillId' => 4, 'borderId' => 11, 'align' => ['h' => 'right', 'v' => 'center', 'indent' => 1]], // 30: TOTAL_LABEL
            ['numFmtId' => self::NUM_FMT_RUPIAH, 'fontId' => 18, 'fillId' => 4, 'borderId' => 11, 'align' => ['h' => 'right', 'v' => 'center', 'indent' => 1]], // 31: TOTAL_RP
            ['numFmtId' => 0, 'fontId' => 18, 'fillId' => 4, 'borderId' => 11, 'align' => ['h' => 'center', 'v' => 'center']], // 32: TOTAL_TRAIL
            ['numFmtId' => 0, 'fontId' => 17, 'fillId' => 11, 'borderId' => 10, 'align' => ['h' => 'center', 'v' => 'center']], // 33: EMPTY
            ['numFmtId' => 0, 'fontId' => 17, 'fillId' => 0, 'borderId' => 0, 'align' => ['h' => 'left', 'v' => 'center', 'indent' => 1]], // 34: FOOTER_NOTE
        ];

        $xml->startDocument('1.0', 'UTF-8', 'yes');
        $xml->startElementNs(null, 'styleSheet', self::NAMESPACE_WORKSHEET);

        // 1. numFmts
        $xml->startElement('numFmts');
        $xml->writeAttribute('count', (string) count($numFmts));
        foreach ($numFmts as $fmt) {
            $xml->startElement('numFmt');
            $xml->writeAttribute('numFmtId', (string) $fmt['id']);
            $xml->writeAttribute('formatCode', $fmt['code']);
            $xml->endElement();
        }
        $xml->endElement();

        // 2. fonts
        $xml->startElement('fonts');
        $xml->writeAttribute('count', (string) count($fonts));
        foreach ($fonts as $font) {
            $xml->startElement('font');
            if ($font['b']) {
                $xml->writeElement('b');
            }
            if ($font['i']) {
                $xml->writeElement('i');
            }
            $xml->startElement('sz');
            $xml->writeAttribute('val', $font['sz']);
            $xml->endElement();
            $xml->startElement('color');
            $xml->writeAttribute('rgb', $font['rgb']);
            $xml->endElement();
            $xml->startElement('name');
            $xml->writeAttribute('val', 'Calibri');
            $xml->endElement();
            $xml->startElement('family');
            $xml->writeAttribute('val', '2');
            $xml->endElement();
            $xml->endElement();
        }
        $xml->endElement();

        // 3. fills
        $xml->startElement('fills');
        $xml->writeAttribute('count', (string) count($fills));
        foreach ($fills as $fill) {
            $xml->startElement('fill');
            $xml->startElement('patternFill');
            $xml->writeAttribute('patternType', $fill['type']);
            if ($fill['rgb'] !== null) {
                $xml->startElement('fgColor');
                $xml->writeAttribute('rgb', $fill['rgb']);
                $xml->endElement();
                $xml->startElement('bgColor');
                $xml->writeAttribute('indexed', '64');
                $xml->endElement();
            }
            $xml->endElement();
            $xml->endElement();
        }
        $xml->endElement();

        // 4. borders (urutan wajib ECMA-376: left, right, top, bottom, diagonal)
        $xml->startElement('borders');
        $xml->writeAttribute('count', (string) count($borders));
        foreach ($borders as $border) {
            $xml->startElement('border');
            foreach (['left', 'right', 'top', 'bottom', 'diagonal'] as $sisi) {
                $xml->startElement($sisi);
                if (isset($border[$sisi])) {
                    $xml->writeAttribute('style', $border[$sisi]['style']);
                    $xml->startElement('color');
                    $xml->writeAttribute('rgb', $border[$sisi]['rgb']);
                    $xml->endElement();
                }
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();

        // 5. cellStyleXfs
        $xml->startElement('cellStyleXfs');
        $xml->writeAttribute('count', '1');
        $xml->startElement('xf');
        $xml->writeAttribute('numFmtId', '0');
        $xml->writeAttribute('fontId', '0');
        $xml->writeAttribute('fillId', '0');
        $xml->writeAttribute('borderId', '0');
        $xml->endElement();
        $xml->endElement();

        // 6. cellXfs
        $xml->startElement('cellXfs');
        $xml->writeAttribute('count', (string) count($cellXfs));
        foreach ($cellXfs as $xf) {
            $xml->startElement('xf');
            $xml->writeAttribute('numFmtId', (string) $xf['numFmtId']);
            $xml->writeAttribute('fontId', (string) $xf['fontId']);
            $xml->writeAttribute('fillId', (string) $xf['fillId']);
            $xml->writeAttribute('borderId', (string) $xf['borderId']);
            $xml->writeAttribute('xfId', '0');
            if ($xf['numFmtId'] > 0) {
                $xml->writeAttribute('applyNumberFormat', '1');
            }
            if ($xf['fontId'] > 0) {
                $xml->writeAttribute('applyFont', '1');
            }
            if ($xf['fillId'] > 0) {
                $xml->writeAttribute('applyFill', '1');
            }
            if ($xf['borderId'] > 0) {
                $xml->writeAttribute('applyBorder', '1');
            }
            if ($xf['align'] !== null) {
                $xml->writeAttribute('applyAlignment', '1');
                $xml->startElement('alignment');
                $xml->writeAttribute('horizontal', $xf['align']['h']);
                $xml->writeAttribute('vertical', $xf['align']['v']);
                if (isset($xf['align']['indent'])) {
                    $xml->writeAttribute('indent', (string) $xf['align']['indent']);
                }
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();

        // 7. cellStyles
        $xml->startElement('cellStyles');
        $xml->writeAttribute('count', '1');
        $xml->startElement('cellStyle');
        $xml->writeAttribute('name', 'Normal');
        $xml->writeAttribute('xfId', '0');
        $xml->writeAttribute('builtinId', '0');
        $xml->endElement();
        $xml->endElement();

        // 8. dxfs
        $xml->startElement('dxfs');
        $xml->writeAttribute('count', '0');
        $xml->endElement();

        // 9. tableStyles
        $xml->startElement('tableStyles');
        $xml->writeAttribute('count', '0');
        $xml->writeAttribute('defaultTableStyle', 'TableStyleMedium2');
        $xml->writeAttribute('defaultPivotStyle', 'PivotStyleLight16');
        $xml->endElement();

        $xml->endElement(); // styleSheet
        $xml->endDocument();
        $xml->flush();
    }

    /**
     * @param  list<array{id: string, type: string, target: string}>  $items
     */
    private function relationshipDaftar(array $items): string
    {
        $rels = array_map(
            fn (array $item): string => sprintf(
                '<Relationship Id="%s" Type="%s/%s" Target="%s"/>',
                $item['id'],
                self::NAMESPACE_OFFICE_REL,
                $item['type'],
                $item['target']
            ),
            $items
        );

        return sprintf(
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="%s">%s</Relationships>',
            self::NAMESPACE_PACKAGE_REL,
            implode('', $rels)
        );
    }
}
