<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\BatalkanPesananWaStokHabisAction;
use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\Kategori;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BarangController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Barang::query();

        if ($kategori = $request->query('kategori')) {
            $query->whereRaw('LOWER(kategori) = ?', [Str::lower(trim((string) $kategori))]);
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_barang', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $perPage = max(1, min((int) $request->query('per_page', 15), 100));

        return response()->json([
            'status' => 'success',
            'data' => $query->latest()->paginate($perPage),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:40', 'unique:barang,sku'],
            'nama_barang' => ['required', 'string', 'max:120'],
            'kategori' => ['nullable', 'string', 'max:50'],
            'stok' => ['required', 'integer', 'min:0'],
            'harga_beli' => ['required', 'integer', 'min:0'],
            'harga_jual' => ['required', 'integer', 'min:0'],
            'satuan' => ['nullable', 'string', 'max:20'],
        ]);

        $rawKategori = trim((string) ($data['kategori'] ?? ''));
        $slugKategori = $rawKategori !== '' ? (Str::slug($rawKategori, '-') ?: 'sembako') : 'sembako';
        $namaKategori = $rawKategori !== '' ? Str::headline($rawKategori) : 'Sembako';

        Kategori::query()->firstOrCreate(
            ['slug' => $slugKategori],
            ['nama' => $namaKategori]
        );

        $data['kategori'] = $slugKategori;
        $barang = Barang::create($data);

        return response()->json([
            'status' => 'success',
            'message' => 'Barang berhasil ditambahkan ke inventori.',
            'data' => $barang,
        ], 201);
    }

    public function show(string $sku): JsonResponse
    {
        $barang = Barang::where('sku', $sku)->firstOrFail();

        return response()->json([
            'status' => 'success',
            'data' => $barang,
        ]);
    }

    public function restock(Request $request, string $sku): JsonResponse
    {
        $data = $request->validate([
            'jumlah' => ['required', 'integer', 'min:1'],
        ]);

        $barang = Barang::where('sku', $sku)->firstOrFail();
        $barang->increment('stok', (int) $data['jumlah']);

        return response()->json([
            'status' => 'success',
            'message' => "Stok {$barang->nama_barang} ({$sku}) berhasil ditambah +{$data['jumlah']} unit.",
            'data' => $barang->fresh(),
        ]);
    }

    /**
     * Mengurangi stok barang karena kadaluarsa, rusak, atau susut fisik.
     */
    public function kurangiStok(Request $request, string $sku, BatalkanPesananWaStokHabisAction $batalkanPesananWaAction): JsonResponse
    {
        $data = $request->validate([
            'jumlah' => ['required', 'integer', 'min:1'],
            'alasan' => ['nullable', 'string', 'max:100'],
        ]);

        $alasan = ! empty($data['alasan']) ? $data['alasan'] : 'kadaluarsa / rusak';

        $hasil = DB::transaction(function () use ($sku, $data, $alasan, $batalkanPesananWaAction): array {
            $barang = Barang::where('sku', $sku)->lockForUpdate()->firstOrFail();

            if ($barang->stok < $data['jumlah']) {
                return ['gagal_stok' => true, 'barang' => $barang];
            }

            $barang->decrement('stok', (int) $data['jumlah']);

            $batalkanPesananWaAction->executeUntukBarangIds(
                [$barang->id],
                "pengurangan stok ({$alasan})"
            );

            return ['gagal_stok' => false, 'barang' => $barang->fresh()];
        });

        if ($hasil['gagal_stok']) {
            $barang = $hasil['barang'];

            return response()->json([
                'type' => 'https://tools.ietf.org/html/rfc9457',
                'title' => 'Stok Tidak Mencukupi',
                'status' => 422,
                'detail' => "Tidak dapat mengurangi {$data['jumlah']} unit karena sisa stok hanya {$barang->stok} unit.",
                'sku' => $sku,
                'stok_tersedia' => $barang->stok,
            ], 422);
        }

        $barang = $hasil['barang'];

        return response()->json([
            'status' => 'success',
            'message' => "Stok {$barang->nama_barang} ({$sku}) berhasil dikurangi -{$data['jumlah']} unit (Alasan: {$alasan}).",
            'data' => $barang,
        ]);
    }

    /**
     * Menghapus barang dari katalog inventori.
     */
    public function destroy(string $sku): JsonResponse
    {
        $barang = Barang::where('sku', $sku)->firstOrFail();
        $namaBarang = $barang->nama_barang;
        $barang->delete();

        return response()->json([
            'status' => 'success',
            'message' => "Barang {$namaBarang} ({$sku}) berhasil dihapus dari katalog inventori.",
        ]);
    }
}
