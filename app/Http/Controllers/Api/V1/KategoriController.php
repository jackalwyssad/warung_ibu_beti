<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Barang;
use App\Models\Kategori;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class KategoriController extends Controller
{
    /**
     * Menampilkan daftar kategori produk beserta jumlah barang pada tiap kategori.
     */
    public function index(): JsonResponse
    {
        $counts = Barang::query()
            ->selectRaw('LOWER(kategori) as slug_key, COUNT(*) as total')
            ->groupByRaw('LOWER(kategori)')
            ->pluck('total', 'slug_key');

        $kategoris = Kategori::query()
            ->orderBy('nama')
            ->get()
            ->map(function (Kategori $kategori) use ($counts): array {
                return [
                    'id' => $kategori->id,
                    'nama' => $kategori->nama,
                    'slug' => $kategori->slug,
                    'jumlah_barang' => (int) ($counts[Str::lower($kategori->slug)] ?? 0),
                ];
            });

        return response()->json([
            'status' => 'success',
            'data' => $kategoris,
        ]);
    }

    /**
     * Menambahkan kategori produk baru (khusus Admin).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:60'],
        ]);

        $nama = trim($data['nama']);
        $slug = Str::slug($nama, '-');

        if ($slug === '' || strlen($slug) > 50) {
            return response()->json([
                'status' => 'error',
                'message' => 'Nama kategori tidak valid atau terlalu panjang.',
            ], 422);
        }

        if (Kategori::query()->where('slug', $slug)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => "Kategori '{$nama}' (slug: {$slug}) sudah tersedia.",
            ], 422);
        }

        $kategori = Kategori::query()->create([
            'nama' => $nama,
            'slug' => $slug,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => "Kategori '{$kategori->nama}' berhasil ditambahkan.",
            'data' => [
                'id' => $kategori->id,
                'nama' => $kategori->nama,
                'slug' => $kategori->slug,
                'jumlah_barang' => 0,
            ],
        ], 201);
    }

    /**
     * Menghapus kategori produk yang belum digunakan oleh barang mana pun (khusus Admin).
     */
    public function destroy(string $slug): JsonResponse
    {
        $normalizedSlug = Str::lower(trim($slug));
        $kategori = Kategori::query()->where('slug', $normalizedSlug)->first();

        if (! $kategori) {
            return response()->json([
                'status' => 'error',
                'message' => 'Kategori tidak ditemukan.',
            ], 404);
        }

        $jumlahBarang = Barang::query()
            ->whereRaw('LOWER(kategori) = ?', [$normalizedSlug])
            ->count();

        if ($jumlahBarang > 0) {
            return response()->json([
                'status' => 'error',
                'message' => "Kategori '{$kategori->nama}' tidak dapat dihapus karena masih digunakan oleh {$jumlahBarang} barang.",
            ], 422);
        }

        $namaDihapus = $kategori->nama;
        $kategori->delete();

        return response()->json([
            'status' => 'success',
            'message' => "Kategori '{$namaDihapus}' berhasil dihapus.",
        ]);
    }
}
