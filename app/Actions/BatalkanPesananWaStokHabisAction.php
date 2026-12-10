<?php

namespace App\Actions;

use App\Models\Barang;
use App\Models\OutboxKirim;
use App\Models\PesananWa;
use Illuminate\Support\Str;

class BatalkanPesananWaStokHabisAction
{
    /**
     * Membatalkan pesanan WhatsApp berstatus pending yang tidak lagi mencukupi stoknya
     * setelah pengurangan stok dari Kasir POS, Kelola Inventori, atau pesanan lain.
     *
     * @param  array<int, int>  $barangIds
     * @return array<int, PesananWa>
     */
    public function executeUntukBarangIds(array $barangIds, string $sumberPengurangan = 'terjual di toko fisik'): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $barangIds))));

        if ($ids === []) {
            return [];
        }

        $barangMap = Barang::whereIn('id', $ids)->get()->keyBy('id');

        if ($barangMap->isEmpty()) {
            return [];
        }

        $kandidatPesanan = PesananWa::with('items')
            ->where('status', 'pending')
            ->whereHas('items', function ($query) use ($ids): void {
                $query->whereIn('barang_id', $ids);
            })
            ->lockForUpdate()
            ->get();

        $dibatalkan = [];

        foreach ($kandidatPesanan as $pesanan) {
            foreach ($pesanan->items as $item) {
                $barang = $barangMap->get($item->barang_id);

                if (! $barang) {
                    continue;
                }

                if ($barang->stok < $item->qty) {
                    $satuan = $barang->satuan ?: 'unit';
                    $alasan = $barang->stok <= 0
                        ? "Stok {$barang->nama_barang} baru saja habis karena {$sumberPengurangan}."
                        : "Stok {$barang->nama_barang} tidak mencukupi (tersisa {$barang->stok} {$satuan} dari {$item->qty} yang dipesan) karena {$sumberPengurangan}.";

                    $pesanan->status = 'dibatalkan';
                    $pesanan->save();

                    OutboxKirim::create([
                        'event_id' => (string) Str::uuid(),
                        'event_type' => 'PesananWhatsAppDibatalkanOtomatis',
                        'routing_key' => 'wa.pesanan.dibatalkan.otomatis',
                        'payload' => [
                            'pesanan_wa_id' => $pesanan->id,
                            'nomor_pesanan_wa' => $pesanan->nomor_pesanan_wa,
                            'nama_pelanggan' => $pesanan->nama_pelanggan,
                            'nomor_telepon' => $pesanan->nomor_telepon,
                            'sku' => $barang->sku,
                            'nama_barang' => $barang->nama_barang,
                            'qty_dipesan' => $item->qty,
                            'stok_tersisa' => $barang->stok,
                            'alasan' => $alasan,
                            'wa_notified' => false,
                            'wa_notified_at' => null,
                        ],
                        'status' => 'terkirim',
                        'sent_at' => now(),
                    ]);

                    $dibatalkan[] = $pesanan;
                    break;
                }
            }
        }

        return $dibatalkan;
    }
}
