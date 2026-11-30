<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CatatTransaksiKasirAction;
use App\Exceptions\StokTidakMencukupiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CatatTransaksiKasirRequest;
use App\Models\TransaksiKasir;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KasirController extends Controller
{
    /**
     * Buku Transaksi Kasir (Daftar transaksi dengan pencarian & filter per tanggal).
     */
    public function index(Request $request): JsonResponse
    {
        $query = TransaksiKasir::with(['items', 'pembayaran'])->latest('tanggal_transaksi');

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('nomor_transaksi', 'like', "%{$search}%")
                    ->orWhere('kasir_nama', 'like', "%{$search}%");
            });
        }

        if ($metode = $request->query('metode_bayar')) {
            $query->where('metode_bayar', $metode);
        }

        if ($tanggal = $request->query('tanggal')) {
            $query->whereDate('tanggal_transaksi', $tanggal);
        }

        $transaksi = $query->paginate(15);

        return response()->json([
            'status' => 'success',
            'data' => $transaksi,
        ]);
    }

    /**
     * Catat transaksi penjualan kasir baru (Shared Database ACID).
     */
    public function store(CatatTransaksiKasirRequest $request, CatatTransaksiKasirAction $action): JsonResponse
    {
        try {
            $transaksi = $action->execute($request->validated());

            return response()->json([
                'status' => 'success',
                'message' => 'Transaksi kasir berhasil dicatat. Stok barang langsung berkurang secara real-time via Shared Database.',
                'gaya_integrasi' => 'Shared Database (Kasir POS <-> Stok Inventori)',
                'data' => $transaksi,
            ], 201);
        } catch (StokTidakMencukupiException $e) {
            return response()->json([
                'type' => 'https://tools.ietf.org/html/rfc9457',
                'title' => 'Stok Tidak Mencukupi',
                'status' => 422,
                'detail' => $e->getMessage(),
                'sku' => $e->sku,
            ], 422);
        }
    }

    /**
     * Halaman detail transaksi kasir.
     */
    public function show(string $nomor): JsonResponse
    {
        $transaksi = TransaksiKasir::with(['items', 'pembayaran'])
            ->where('nomor_transaksi', $nomor)
            ->orWhere('id', $nomor)
            ->firstOrFail();

        return response()->json([
            'status' => 'success',
            'data' => $transaksi,
        ]);
    }
}
