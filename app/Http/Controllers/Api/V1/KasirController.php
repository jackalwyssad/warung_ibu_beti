<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\CatatTransaksiKasirAction;
use App\Actions\EksporBukuTransaksiAction;
use App\Exceptions\StokTidakMencukupiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\CatatTransaksiKasirRequest;
use App\Models\TransaksiKasir;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KasirController extends Controller
{
    private const ZONA_WAKTU_BUKU = 'Asia/Jakarta';

    public function index(Request $request): JsonResponse
    {
        $query = $this->queryBukuTransaksi($request);
        $totalOmzet = (int) (clone $query)->sum('total_belanja');
        $transaksi = $this->urutkanBukuTransaksi($query)->with(['items', 'pembayaran'])->paginate(15)->withQueryString();

        return response()->json([
            'status' => 'success',
            'data' => $transaksi,
            'ringkasan' => ['total_omzet' => $totalOmzet],
        ]);
    }

    public function ekspor(Request $request, EksporBukuTransaksiAction $action): StreamedResponse
    {
        $query = $this->urutkanBukuTransaksi($this->queryBukuTransaksi($request))
            ->select(['nomor_transaksi', 'tanggal_transaksi', 'kasir_nama', 'total_belanja', 'metode_bayar', 'status_bayar']);

        return response()->streamDownload(
            fn () => $action->execute($query->cursor(), self::ZONA_WAKTU_BUKU),
            'buku-transaksi.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /** @return Builder<TransaksiKasir> */
    private function queryBukuTransaksi(Request $request): Builder
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string'],
            'metode_bayar' => ['nullable', 'string'],
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_awal' => ['nullable', 'required_with:tanggal_akhir', 'date_format:Y-m-d'],
            'tanggal_akhir' => ['nullable', 'required_with:tanggal_awal', 'date_format:Y-m-d', 'after_or_equal:tanggal_awal'],
        ], [
            'tanggal_awal.required_with' => 'Isi tanggal awal periode.',
            'tanggal_akhir.required_with' => 'Isi tanggal akhir periode.',
            'tanggal_akhir.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
        ]);

        $query = TransaksiKasir::query();
        if ($search = $filters['q'] ?? null) {
            $query->where(function (Builder $query) use ($search): void {
                $query->where('nomor_transaksi', 'like', "%{$search}%")
                    ->orWhere('kasir_nama', 'like', "%{$search}%");
            });
        }

        if ($metode = $filters['metode_bayar'] ?? null) {
            $query->where('metode_bayar', $metode);
        }

        if (isset($filters['tanggal_awal'], $filters['tanggal_akhir'])) {
            $mulai = CarbonImmutable::parse($filters['tanggal_awal'], self::ZONA_WAKTU_BUKU);
            $selesai = CarbonImmutable::parse($filters['tanggal_akhir'], self::ZONA_WAKTU_BUKU)->addDay();
            $query->where('tanggal_transaksi', '>=', $mulai->utc())
                ->where('tanggal_transaksi', '<', $selesai->utc());
        } elseif ($tanggal = $filters['tanggal'] ?? null) {
            $query->whereDate('tanggal_transaksi', $tanggal);
        }

        return $query;
    }

    /**
     * @param  Builder<TransaksiKasir>  $query
     * @return Builder<TransaksiKasir>
     */
    private function urutkanBukuTransaksi(Builder $query): Builder
    {
        return $query->latest('tanggal_transaksi')->latest('id');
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
