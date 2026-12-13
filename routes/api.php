<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BarangController;
use App\Http\Controllers\Api\V1\BotWhatsAppController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\HutangDagangController;
use App\Http\Controllers\Api\V1\KasirController;
use App\Http\Controllers\Api\V1\KategoriController;
use App\Http\Controllers\Api\V1\PenerimaanBarangController;
use App\Http\Controllers\Api\V1\PesananPembelianController;
use App\Http\Controllers\Api\V1\SupplierController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // 0. Health Check (Publik)
    Route::get('/health', [HealthController::class, 'check']);

    // 1. Autentikasi Pengguna & Token Bearer (Publik)
    Route::post('/auth/login', [AuthController::class, 'login']);

    // 2. Bot Pemesanan WhatsApp - Gaya Integrasi: Messaging Asinkron (Publik Webhook)
    Route::post('/wa/pesanan', [BotWhatsAppController::class, 'store']);
    Route::get('/wa/pesanan/{nomor}', [BotWhatsAppController::class, 'show']);
    Route::post('/wa/pesanan/{nomor}/konfirmasi', [BotWhatsAppController::class, 'konfirmasi']);
    Route::post('/wa/pesanan/{nomor}/tolak', [BotWhatsAppController::class, 'tolak']);

    // ==========================================
    // ENDPOINT TERLINDUNGI (Bearer Token Sanctum)
    // ==========================================
    Route::middleware('auth:sanctum')->group(function () {
        // Info User & Logout
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Katalog Stok Sembako & Kategori (Kasir & Admin dapat melihat untuk operasional)
        Route::get('/kategori', [KategoriController::class, 'index']);
        Route::get('/barang', [BarangController::class, 'index']);
        Route::get('/barang/{sku}', [BarangController::class, 'show']);

        // Fitur Kasir & Admin (Transaksi POS & Buku Transaksi)
        Route::middleware('role:kasir,admin')->group(function () {
            Route::get('/kasir/transaksi', [KasirController::class, 'index']);
            Route::post('/kasir/transaksi', [KasirController::class, 'store']);
            Route::get('/kasir/transaksi/ekspor', [KasirController::class, 'ekspor']);
            Route::get('/kasir/transaksi/{nomor}', [KasirController::class, 'show']);
        });

        // Fitur Eksklusif Admin/Pemilik (Restock, Master Barang, Logistik Supplier)
        Route::middleware('role:admin')->group(function () {
            // Inventori Restock, Kurangi Stok (Kadaluarsa/Rusak), Tambah & Hapus Master + Kelola Kategori
            Route::post('/kategori', [KategoriController::class, 'store']);
            Route::delete('/kategori/{slug}', [KategoriController::class, 'destroy']);
            Route::post('/barang', [BarangController::class, 'store']);
            Route::patch('/barang/{sku}/restock', [BarangController::class, 'restock']);
            Route::patch('/barang/{sku}/kurangi-stok', [BarangController::class, 'kurangiStok']);
            Route::delete('/barang/{sku}', [BarangController::class, 'destroy']);

            // Antrean Notifikasi Pembatalan Otomatis Bot WA
            Route::get('/wa/notifikasi-batal', [BotWhatsAppController::class, 'notifikasiBatal']);
            Route::post('/wa/notifikasi-batal/{id}/terkirim', [BotWhatsAppController::class, 'tandaiNotifikasiTerkirim']);

            // Supplier & Kulakan
            Route::get('/suppliers', [SupplierController::class, 'index']);
            Route::post('/suppliers', [SupplierController::class, 'store']);
            Route::get('/suppliers/{id}', [SupplierController::class, 'show']);

            Route::get('/pesanan', [PesananPembelianController::class, 'index']);
            Route::post('/pesanan', [PesananPembelianController::class, 'store']);
            Route::get('/pesanan/{id}', [PesananPembelianController::class, 'show']);
            Route::post('/pesanan/{id}/konfirmasi', [PesananPembelianController::class, 'konfirmasi']);

            Route::get('/penerimaan', [PenerimaanBarangController::class, 'index']);
            Route::post('/pesanan/{id}/terima-barang', [PenerimaanBarangController::class, 'store']);

            Route::get('/hutang', [HutangDagangController::class, 'index']);
            Route::post('/hutang/{id}/bayar', [HutangDagangController::class, 'bayar']);
        });
    });
});
