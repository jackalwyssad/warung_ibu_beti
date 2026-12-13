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

    /** @param iterable<TransaksiKasir> $transaksi */
    public function execute(iterable $transaksi, string $zonaWaktu): void
    {
        $lembar = tmpfile();
        $arsip = tmpfile();
        if ($lembar === false || $arsip === false) {
            throw new RuntimeException('File sementara untuk ekspor tidak bisa dibuat.');
        }

        try {
            $pathLembar = stream_get_meta_data($lembar)['uri'];
            $pathArsip = stream_get_meta_data($arsip)['uri'];
            $this->tulisLembar($pathLembar, $transaksi, $zonaWaktu);

            $zip = new ZipArchive;
            if ($zip->open($pathArsip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Arsip Excel tidak bisa dibuat.');
            }

            $zip->addFromString('[Content_Types].xml', <<<'XML'
                <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
                  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
                  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
                  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
                </Types>
                XML);
            $zip->addFromString('_rels/.rels', $this->relationship('xl/workbook.xml', 'officeDocument'));
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relationship('worksheets/sheet1.xml', 'worksheet'));
            $zip->addFromString('xl/workbook.xml', sprintf(
                '<workbook xmlns="%s" xmlns:r="%s"><sheets><sheet name="Buku Transaksi" sheetId="1" r:id="rId1"/></sheets></workbook>',
                self::NAMESPACE_WORKSHEET,
                self::NAMESPACE_OFFICE_REL,
            ));
            if (! $zip->addFile($pathLembar, 'xl/worksheets/sheet1.xml') || ! $zip->close()) {
                throw new RuntimeException('Arsip Excel tidak bisa disimpan.');
            }

            readfile($pathArsip);
        } finally {
            fclose($lembar);
            fclose($arsip);
        }
    }

    /** @param iterable<TransaksiKasir> $transaksi */
    private function tulisLembar(string $path, iterable $transaksi, string $zonaWaktu): void
    {
        $xml = new XMLWriter;
        if (! $xml->openUri($path)) {
            throw new RuntimeException('Lembar transaksi tidak bisa ditulis.');
        }
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs(null, 'worksheet', self::NAMESPACE_WORKSHEET);
        $xml->startElement('sheetData');
        $this->tulisBaris($xml, ['No. Transaksi', 'Waktu Transaksi (WIB)', 'Kasir', 'Total Belanja (Rp)', 'Metode', 'Status']);
        foreach ($transaksi as $baris) {
            $this->tulisBaris($xml, [
                $baris->nomor_transaksi,
                $baris->tanggal_transaksi->copy()->setTimezone($zonaWaktu)->format('Y-m-d H:i:s'),
                $baris->kasir_nama,
                $baris->total_belanja,
                strtoupper($baris->metode_bayar),
                ucfirst($baris->status_bayar),
            ]);
        }
        $xml->endDocument();
        $xml->flush();
    }

    /** @param list<int|string> $values */
    private function tulisBaris(XMLWriter $xml, array $values): void
    {
        $xml->startElement('row');
        foreach ($values as $value) {
            $xml->startElement('c');
            if (is_int($value)) {
                $xml->writeElement('v', (string) $value);
            } else {
                $xml->writeAttribute('t', 'inlineStr');
                $xml->startElement('is');
                $xml->startElement('t');
                $xml->writeAttribute('xml:space', 'preserve');
                $xml->text(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $value));
                $xml->endElement();
                $xml->endElement();
            }
            $xml->endElement();
        }
        $xml->endElement();
    }

    private function relationship(string $target, string $type): string
    {
        return sprintf('<Relationships xmlns="%s"><Relationship Id="rId1" Type="%s/%s" Target="%s"/></Relationships>',
            self::NAMESPACE_PACKAGE_REL, self::NAMESPACE_OFFICE_REL, $type, $target);
    }
}
