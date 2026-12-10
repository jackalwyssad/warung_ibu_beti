<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\BatalkanPesananWaStokHabisAction;
use App\Actions\TerbitkanPesananWaAction;
use App\Exceptions\StokTidakMencukupiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\KirimPesananWaRequest;
use App\Models\Barang;
use App\Models\OutboxKirim;
use App\Models\PesananWa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BotWhatsAppController extends Controller
{
    public function store(KirimPesananWaRequest $request, TerbitkanPesananWaAction $action): JsonResponse
    {
        try {
            $pesanan = $action->execute($request->validated());

            return response()->json([
                'status' => 'success',
                'message' => 'Pesanan WhatsApp berhasil diterima dan diterbitkan ke antrean pesan asinkron (RabbitMQ).',
                'gaya_integrasi' => 'Messaging (Bot WhatsApp <-> Stok Inventori)',
                'data' => [
                    'id' => $pesanan->id,
                    'nomor_pesanan_wa' => $pesanan->nomor_pesanan_wa,
                    'status' => $pesanan->status,
                    'nama_pelanggan' => $pesanan->nama_pelanggan,
                    'total_nilai' => $pesanan->total_nilai,
                    'metode_bayar' => $pesanan->metode_bayar,
                    'items' => $pesanan->items,
                ],
            ], 202); // 202 Accepted (Asynchronous Processing)
        } catch (StokTidakMencukupiException $e) {
            return response()->json([
                'type' => 'https://tools.ietf.org/html/rfc9457',
                'title' => 'Stok Tidak Mencukupi',
                'status' => 422,
                'detail' => $e->getMessage(),
                'sku' => $e->sku,
                'stok_tersedia' => $e->stokTersedia,
            ], 422);
        }
    }

    public function show(string $nomor): JsonResponse
    {
        $pesanan = PesananWa::with(['items', 'pembayaran'])
            ->where('nomor_pesanan_wa', $nomor)
            ->firstOrFail();

        return response()->json([
            'status' => 'success',
            'data' => $pesanan,
        ]);
    }

    public function konfirmasi(string $nomor, BatalkanPesananWaStokHabisAction $batalkanPesananWaAction): JsonResponse
    {
        $query = PesananWa::with('items');
        if (in_array(strtolower($nomor), ['latest', 'terbaru', 'terakhir', 'acc', 'ya'])) {
            $pesanan = $query->where('status', 'pending')->latest('id')->first();
            if (! $pesanan) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tidak ada pesanan pending yang menunggu konfirmasi saat ini.',
                ], 404);
            }
        } elseif (is_numeric($nomor)) {
            $pesanan = $query->where('id', (int) $nomor)->firstOrFail();
        } else {
            $pesanan = $query->where('nomor_pesanan_wa', $nomor)->firstOrFail();
        }

        if ($pesanan->status === 'diproses' || $pesanan->status === 'dikonfirmasi') {
            return response()->json([
                'status' => 'error',
                'message' => "Pesanan {$nomor} sudah dikonfirmasi sebelumnya.",
                'data' => $pesanan,
            ], 400);
        }

        if ($pesanan->status === 'dibatalkan') {
            return response()->json([
                'status' => 'error',
                'message' => "Pesanan {$nomor} sudah dibatalkan dan tidak dapat dikonfirmasi.",
                'data' => $pesanan,
            ], 400);
        }

        try {
            DB::transaction(function () use ($pesanan, $batalkanPesananWaAction) {
                $barangIdsTerdampak = [];

                // Kunci & potong stok di database bersama (Shared DB ACID)
                foreach ($pesanan->items as $item) {
                    $barang = Barang::where('id', $item->barang_id)->lockForUpdate()->firstOrFail();

                    if ($barang->stok < $item->qty) {
                        throw new StokTidakMencukupiException(
                            $barang->sku,
                            $barang->nama_barang,
                            $barang->stok,
                            $item->qty
                        );
                    }

                    $barang->decrement('stok', $item->qty);
                    $barangIdsTerdampak[] = $barang->id;
                }

                $pesanan->status = 'diproses';
                $pesanan->save();

                // Batalkan otomatis pesanan WA pending lain yang tidak lagi kebagian stok
                $batalkanPesananWaAction->executeUntukBarangIds(
                    $barangIdsTerdampak,
                    'terjual pada pesanan lain'
                );

                // Catat ke Outbox & kirim ke antrean RabbitMQ
                OutboxKirim::create([
                    'event_id' => (string) Str::uuid(),
                    'event_type' => 'PesananWhatsAppDikonfirmasi',
                    'routing_key' => 'wa.pesanan.dikonfirmasi',
                    'payload' => [
                        'pesanan_wa_id' => $pesanan->id,
                        'nomor_pesanan_wa' => $pesanan->nomor_pesanan_wa,
                        'nomor_telepon' => $pesanan->nomor_telepon,
                        'status' => 'diproses',
                    ],
                    'status' => 'terkirim',
                    'sent_at' => now(),
                ]);
            });

            return response()->json([
                'status' => 'success',
                'message' => "Pesanan {$nomor} berhasil disetujui & dikonfirmasi oleh Admin. Stok online/gudang telah resmi dipotong.",
                'data' => $pesanan->fresh(['items.barang']),
            ]);
        } catch (StokTidakMencukupiException $e) {
            return response()->json([
                'type' => 'https://tools.ietf.org/html/rfc9457',
                'title' => 'Stok Tidak Mencukupi',
                'status' => 422,
                'detail' => $e->getMessage(),
                'sku' => $e->sku,
                'stok_tersedia' => $e->stokTersedia,
                'pesanan' => [
                    'id' => $pesanan->id,
                    'nomor_pesanan_wa' => $pesanan->nomor_pesanan_wa,
                    'nama_pelanggan' => $pesanan->nama_pelanggan,
                    'nomor_telepon' => $pesanan->nomor_telepon,
                ],
            ], 422);
        }
    }

    public function tolak(Request $request, string $nomor): JsonResponse
    {
        $query = PesananWa::query();
        if (in_array(strtolower($nomor), ['latest', 'terbaru', 'terakhir', 'tolak', 'batal'])) {
            $pesanan = $query->where('status', 'pending')->latest('id')->first();
            if (! $pesanan) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tidak ada pesanan pending yang dapat ditolak saat ini.',
                ], 404);
            }
        } elseif (is_numeric($nomor)) {
            $pesanan = $query->where('id', (int) $nomor)->firstOrFail();
        } else {
            $pesanan = $query->where('nomor_pesanan_wa', $nomor)->firstOrFail();
        }
        $alasanInput = trim((string) $request->input('alasan', ''));
        $alasan = $alasanInput !== '' ? $alasanInput : 'Stok barang baru saja habis terjual di toko fisik.';

        $pesanan->status = 'dibatalkan';
        $pesanan->save();

        return response()->json([
            'status' => 'success',
            'message' => "Pesanan {$nomor} berhasil ditolak/dibatalkan.",
            'alasan' => $alasan,
            'data' => $pesanan,
        ]);
    }

    /**
     * Daftar notifikasi pembatalan otomatis yang belum dikirim ke WhatsApp pelanggan.
     */
    public function notifikasiBatal(): JsonResponse
    {
        $notifikasi = OutboxKirim::where('event_type', 'PesananWhatsAppDibatalkanOtomatis')
            ->orderBy('id', 'asc')
            ->get()
            ->filter(function (OutboxKirim $row): bool {
                return ($row->payload['wa_notified'] ?? false) === false;
            })
            ->take(50)
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $notifikasi,
        ]);
    }

    /**
     * Menandai notifikasi pembatalan otomatis sudah dikirim ke WhatsApp pelanggan.
     */
    public function tandaiNotifikasiTerkirim(int $id): JsonResponse
    {
        $outbox = OutboxKirim::where('event_type', 'PesananWhatsAppDibatalkanOtomatis')
            ->findOrFail($id);

        $payload = $outbox->payload ?? [];
        $payload['wa_notified'] = true;
        $payload['wa_notified_at'] = now()->toIso8601String();
        $outbox->payload = $payload;
        $outbox->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Notifikasi pembatalan otomatis ditandai sudah dikirim ke pelanggan.',
        ]);
    }
}
