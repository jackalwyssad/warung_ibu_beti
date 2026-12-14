<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Warung Ibu Beti: Sistem Kasir POS & Buku Transaksi</title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        slate: {
                            850: '#151f32',
                            950: '#090d16',
                        },
                        warung: {
                            dark: '#0f172a',
                            surface: '#ffffff',
                            subtle: '#f8fafc',
                            muted: '#475569',
                            border: '#cbd5e1',
                            green: '#15803d',
                            greenHover: '#166534',
                            greenLight: '#f0fdf4',
                            amber: '#b45309',
                            amberHover: '#92400e',
                            amberLight: '#fffbeb',
                            crimson: '#b91c1c',
                            crimsonHover: '#991b1b',
                            crimsonLight: '#fef2f2',
                            sky: '#0369a1',
                            skyLight: '#f0f9ff',
                        }
                    },
                    fontFamily: {
                        mono: ['Courier New', 'Consolas', 'monospace'],
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        [x-cloak] { display: none !important; }
        .num-tabular { font-variant-numeric: tabular-nums; }
        
        /* Thermal Receipt Paper Aesthetic */
        .thermal-paper {
            font-family: 'Courier New', Courier, monospace;
            background-color: #fbfbf9;
            border: 1px solid #d1d5db;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -2px rgba(0, 0, 0, 0.1);
        }
        .dotted-rule {
            border-bottom: 1px dashed #94a3b8;
        }

        /* Keyboard Accessibility & Focus Outlines */
        button:focus-visible, input:focus-visible, select:focus-visible, a:focus-visible {
            outline: 2px solid #15803d !important;
            outline-offset: 2px !important;
        }

        /* Ergonomic tap targets */
        button, a, input, select {
            touch-action: manipulation;
        }
        button:disabled, input:disabled {
            cursor: not-allowed;
            opacity: 0.6;
        }

        /* Print styles for thermal printer */
        @media print {
            body * {
                visibility: hidden;
            }
            #receiptModal, #receiptModal * {
                visibility: visible;
            }
            #receiptModal {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                background: white;
                padding: 0;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900 font-sans antialiased min-h-screen flex flex-col selection:bg-emerald-100 selection:text-emerald-900">

    <!-- Header Strip Sistem Praktikum STMIK Bandung -->
    <header class="bg-slate-900 text-slate-300 text-xs px-4 py-2 border-b border-slate-800 flex flex-wrap justify-between items-center gap-2">
        <div class="flex items-center space-x-2">
            <span class="bg-emerald-600 text-white font-bold px-2 py-0.5 rounded text-[10px] tracking-wide uppercase">Checkpoint 2</span>
            <span class="font-medium text-slate-200">25IF1504 Integrasi Sistem dan Komputasi Awan (Kelompok Intel, STMIK Bandung)</span>
        </div>
        <div class="flex items-center space-x-3 text-slate-400 text-[11px]">
            <span class="hidden sm:inline">Toko: <strong class="text-slate-200 font-semibold">Warung Sembako Ibu Beti</strong></span>
            <span class="hidden sm:inline text-slate-600">|</span>
            <span class="hidden md:inline">Otentikasi: <span class="text-slate-200 font-mono">Sanctum Token</span></span>
            <span class="hidden md:inline text-slate-600">|</span>
            <span class="text-emerald-400 font-mono num-tabular font-semibold" id="systemClock">--:--:--</span>
        </div>
    </header>

    <!-- Navigasi Operasional (Hanya tampil setelah pengguna login) -->
    <nav id="operationalNav" class="bg-white border-b border-slate-200 sticky top-0 z-30 hidden shadow-xs" aria-label="Navigasi Utama">
        <div class="max-w-7xl mx-auto px-4 sm:px-6">
            <div class="flex justify-between items-center h-16">
                
                <!-- Identitas Toko & Tab Navigasi -->
                <div class="flex items-center space-x-6">
                    <div class="flex items-center space-x-3">
                        <div class="w-9 h-9 rounded bg-emerald-800 text-white flex items-center justify-center font-bold text-base shadow-xs">
                            <i class="fa-solid fa-store" aria-hidden="true"></i>
                        </div>
                        <div>
                            <span class="font-black text-sm tracking-tight text-slate-900 block leading-tight">WARUNG IBU BETI</span>
                            <span class="text-[10px] font-medium text-slate-500 block">Sistem Kasir POS & Pembukuan</span>
                        </div>
                    </div>

                    <div class="hidden md:flex items-center space-x-1" role="tablist">
                        <button onclick="switchView('pos')" id="btnTabPos" role="tab" aria-selected="true" class="px-3.5 py-2 rounded text-xs font-bold text-emerald-800 bg-emerald-50 border border-emerald-300 flex items-center gap-2 transition">
                            <i class="fa-solid fa-cash-register" aria-hidden="true"></i>
                            <span>Kasir POS</span>
                        </button>

                        <button onclick="switchView('buku')" id="btnTabBuku" role="tab" aria-selected="false" class="px-3.5 py-2 rounded text-xs font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-100 flex items-center gap-2 transition">
                            <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                            <span>Buku Transaksi</span>
                        </button>

                        <!-- Menu Khusus Admin (Otomatis disembunyikan untuk Kasir) -->
                        <button onclick="switchView('inventori')" id="btnTabInventori" role="tab" aria-selected="false" class="admin-only hidden flex items-center gap-2 rounded px-3.5 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition">
                            <i class="fa-solid fa-boxes-stacked text-amber-700" aria-hidden="true"></i>
                            <span>Kelola Stok Inventori</span>
                            <span class="bg-amber-100 text-amber-900 text-[10px] font-bold px-1.5 py-0.5 rounded border border-amber-300 ml-1">Admin</span>
                        </button>

                        <button type="button" onclick="switchView('pengadaan')" id="btnTabPengadaan" role="tab" aria-controls="pengadaanSection" aria-selected="false" class="admin-only hidden flex items-center gap-2 rounded px-3.5 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition">
                            <i class="fa-solid fa-truck" aria-hidden="true"></i>
                            <span>Pengadaan</span>
                        </button>
                    </div>
                </div>

                <!-- Kontrol Pengguna & Tombol Pengujian Demo Checkpoint 2 -->
                <div class="flex items-center space-x-3">
                    <!-- Tombol Simulasi Pengujian Dosen (Uji 401 & Uji 403) -->
                    <div class="hidden sm:flex items-center space-x-1.5 pr-2 border-r border-slate-200">
                        <button onclick="runTest401()" title="Uji request API tanpa header Authorization token" class="px-2.5 py-1.5 text-xs font-bold rounded bg-rose-50 text-rose-800 border border-rose-200 hover:bg-rose-100 flex items-center gap-1.5 transition">
                            <i class="fa-solid fa-shield-halved text-rose-600" aria-hidden="true"></i>
                            <span>Uji Error 401</span>
                        </button>
                        <button onclick="runTest403()" title="Uji kasir memanggil endpoint restock admin" class="px-2.5 py-1.5 text-xs font-bold rounded bg-amber-50 text-amber-900 border border-amber-200 hover:bg-amber-100 flex items-center gap-1.5 transition">
                            <i class="fa-solid fa-user-lock text-amber-700" aria-hidden="true"></i>
                            <span>Uji Error 403</span>
                        </button>
                    </div>

                    <!-- Label User Aktif & Role -->
                    <div class="text-right">
                        <div class="text-xs font-bold text-slate-900 leading-tight" id="navUserName">Mbak Sri</div>
                        <div class="text-[10px] font-bold uppercase tracking-wide inline-block px-2 py-0.5 rounded bg-slate-200 text-slate-800 mt-0.5" id="navUserRoleBadge">KASIR</div>
                    </div>

                    <!-- Tombol Logout -->
                    <button onclick="triggerLogout()" class="px-3 py-1.5 rounded text-xs font-bold bg-slate-100 hover:bg-rose-50 text-slate-700 hover:text-rose-800 border border-slate-300 hover:border-rose-300 transition flex items-center gap-1.5" title="Keluar dari sesi saat ini">
                        <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                        <span class="hidden sm:inline">Keluar</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Sub-bar Mobile -->
        <div class="md:hidden border-t border-slate-200 px-4 py-2 flex space-x-2 bg-slate-50">
            <button onclick="switchView('pos')" id="btnTabPosMobile" aria-pressed="true" class="flex-1 py-1.5 text-xs font-bold text-center rounded bg-emerald-700 text-white shadow-xs">Kasir POS</button>
            <button onclick="switchView('buku')" id="btnTabBukuMobile" aria-pressed="false" class="flex-1 py-1.5 text-xs font-semibold text-center rounded bg-white text-slate-700 border border-slate-300">Buku Trx</button>
            <button onclick="switchView('inventori')" id="btnTabInventoriMobile" aria-pressed="false" class="admin-only hidden flex-1 py-1.5 text-xs font-semibold text-center rounded bg-white text-slate-700 border border-slate-300">Inventori</button>
            <button type="button" onclick="switchView('pengadaan')" id="btnTabPengadaanMobile" aria-controls="pengadaanSection" aria-pressed="false" class="admin-only hidden flex-1 py-1.5 text-xs font-semibold text-center rounded bg-white text-slate-700 border border-slate-300">Pengadaan</button>
        </div>
    </nav>

    <!-- Global Toast Notifikasi -->
    <div id="toastArea" class="fixed bottom-5 right-5 z-50 flex flex-col space-y-2 max-w-sm w-full pointer-events-none" aria-live="polite"></div>

    <!-- Konten Utama -->
    <main class="flex-1 max-w-7xl w-full mx-auto p-4 sm:p-6">

        <!-- ======================================================== -->
        <!-- VIEW 1: FORMULIR LOGIN (Tampil saat pengguna belum masuk)-->
        <!-- ======================================================== -->
        <section id="loginSection" class="max-w-md mx-auto my-8 sm:my-12">
            <div class="bg-white rounded-lg border border-slate-200 shadow-sm p-6 sm:p-8">
                <div class="border-b border-slate-200 pb-4 mb-6">
                    <div class="flex items-center space-x-2 text-emerald-700 font-bold text-xs uppercase tracking-wider mb-1.5">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        <span>Otentikasi Pegawai Toko</span>
                    </div>
                    <h1 class="text-xl font-black text-slate-900 tracking-tight">Masuk ke Sistem Warung Ibu Beti</h1>
                    <p class="text-xs text-slate-500 mt-1">Gunakan akun resmi kasir atau pemilik toko untuk membuka terminal.</p>
                </div>

                <!-- Alert Error Login -->
                <div id="loginAlertBox" class="hidden mb-5 p-3.5 rounded bg-rose-50 border border-rose-200 text-rose-900 text-xs flex items-start gap-2.5" role="alert">
                    <i class="fa-solid fa-triangle-exclamation text-rose-600 mt-0.5" aria-hidden="true"></i>
                    <div id="loginAlertText">Email atau kata sandi tidak valid.</div>
                </div>

                <form onsubmit="handleFormLoginSubmit(event)" class="space-y-4">
                    <div>
                        <label for="loginEmail" class="block text-xs font-bold text-slate-800 uppercase tracking-wide mb-1.5">Alamat Email Pegawai</label>
                        <input type="email" id="loginEmail" required class="w-full px-3 py-2 bg-white border border-slate-300 rounded text-sm text-slate-900 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 transition" placeholder="kasir@warungbeti.com">
                    </div>

                    <div>
                        <label for="loginPassword" class="block text-xs font-bold text-slate-800 uppercase tracking-wide mb-1.5">Kata Sandi</label>
                        <input type="password" id="loginPassword" required class="w-full px-3 py-2 bg-white border border-slate-300 rounded text-sm text-slate-900 focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 transition" placeholder="••••••••">
                    </div>

                    <button type="submit" id="btnSubmitLogin" class="w-full py-2.5 px-4 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded text-sm transition flex items-center justify-center space-x-2 shadow-xs">
                        <span>Masuk ke Terminal Kasir</span>
                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                    </button>
                </form>

                <!-- Tombol Akun Demo 1-Klik -->
                <div class="mt-6 pt-5 border-t border-slate-200">
                    <div class="text-[11px] font-bold text-slate-600 uppercase tracking-wider mb-2.5">
                        Pilihan Cepat Pengujian Akun (Demo Dosen):
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <button type="button" onclick="selectDemoAccount('kasir@warungbeti.com', 'password123')" class="p-3 text-left rounded-md border border-slate-200 bg-slate-50 hover:bg-emerald-50 hover:border-emerald-400 transition">
                            <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-emerald-700 text-white inline-block">Role Kasir</span>
                            <div class="font-bold text-xs text-slate-900 mt-1.5">Mbak Sri</div>
                            <div class="text-[10px] text-slate-500 truncate">kasir@warungbeti.com</div>
                        </button>

                        <button type="button" onclick="selectDemoAccount('admin@warungbeti.com', 'password123')" class="p-3 text-left rounded-md border border-slate-200 bg-slate-50 hover:bg-amber-50 hover:border-amber-400 transition">
                            <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded bg-amber-700 text-white inline-block">Role Admin</span>
                            <div class="font-bold text-xs text-slate-900 mt-1.5">Ibu Beti</div>
                            <div class="text-[10px] text-slate-500 truncate">admin@warungbeti.com</div>
                        </button>
                    </div>
                    <p class="text-[10px] text-slate-500 mt-3 leading-normal">
                        Kata sandi tersimpan sebagai hash Bcrypt di basis data. Sesi ditangani melalui token otentikasi Laravel Sanctum.
                    </p>
                </div>
            </div>
        </section>

        <!-- ======================================================== -->
        <!-- VIEW 2: KASIR POINT OF SALE (POS WORKSPACE)              -->
        <!-- ======================================================== -->
        <section id="posSection" class="hidden">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                
                <!-- Kolom Kiri: Rak Sembako (7 Kolom) -->
                <div class="lg:col-span-7 space-y-4">
                    <!-- Filter & Pencarian Produk -->
                    <div class="bg-white p-3.5 rounded-lg border border-slate-200 shadow-xs flex flex-col sm:flex-row gap-3 justify-between items-center">
                        <div class="w-full sm:w-72 relative">
                            <i class="fa-solid fa-magnifying-glass absolute left-3 top-2.5 text-slate-400 text-xs" aria-hidden="true"></i>
                            <input type="text" id="posSearch" oninput="handleFilterSearch(event)" placeholder="Cari nama sembako atau kode SKU..." class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-300 rounded text-xs text-slate-900 focus:bg-white focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 transition">
                        </div>
                        <div class="flex items-center space-x-1.5 w-full sm:w-auto overflow-x-auto" id="posCatPills">
                            <button onclick="setProductCategory('')" class="cat-filter-btn px-3 py-1.5 text-xs font-bold rounded bg-slate-900 text-white transition shrink-0" data-cat="">Semua</button>
                        </div>
                    </div>

                    <!-- Grid Katalog Produk Sembako -->
                    <div id="posProductGrid" class="grid grid-cols-2 sm:grid-cols-3 gap-3.5">
                        <!-- Diisi via API /api/v1/barang -->
                    </div>
                </div>

                <!-- Kolom Kanan: Meja Kasir & Pembayaran (5 Kolom) -->
                <div class="lg:col-span-5">
                    <div class="bg-white rounded-lg border border-slate-200 shadow-xs sticky top-20 overflow-hidden flex flex-col">
                        
                        <!-- Header Keranjang -->
                        <div class="p-3.5 border-b border-slate-200 bg-slate-50 flex justify-between items-center">
                            <div>
                                <h2 class="text-xs font-extrabold text-slate-900 uppercase tracking-wider flex items-center gap-1.5">
                                    <i class="fa-solid fa-cart-shopping text-emerald-700" aria-hidden="true"></i>
                                    <span>Keranjang Transaksi</span>
                                </h2>
                                <span class="text-[11px] text-slate-500" id="cartSummaryCount">0 item dipilih</span>
                            </div>
                            <button onclick="emptyCart()" class="text-[11px] font-bold text-rose-700 hover:text-rose-900 flex items-center gap-1 transition" title="Kosongkan belanjaan">
                                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                                <span>Kosongkan</span>
                            </button>
                        </div>

                        <!-- Daftar Item Belanja -->
                        <div id="cartList" class="p-3.5 max-h-[300px] overflow-y-auto divide-y divide-slate-100 space-y-2">
                            <div class="py-12 text-center text-slate-400">
                                <i class="fa-solid fa-basket-shopping text-3xl mb-2 text-slate-300 block" aria-hidden="true"></i>
                                <p class="text-xs font-semibold text-slate-600">Keranjang kasir masih kosong</p>
                                <p class="text-[10px] text-slate-400 mt-0.5">Pilih sembako dari rak katalog di samping kiri.</p>
                            </div>
                        </div>

                        <!-- Panel Perhitungan Tagihan & Pembayaran -->
                        <div class="p-4 bg-slate-50 border-t border-slate-200 space-y-3.5">
                            <div class="flex justify-between items-baseline bg-white p-3 rounded border border-slate-200">
                                <span class="text-xs font-bold text-slate-600 uppercase tracking-wider">Total Tagihan:</span>
                                <span class="text-2xl font-black text-emerald-700 num-tabular tracking-tight" id="displayTotalTagihan">Rp 0</span>
                            </div>

                            <!-- Pilihan Metode Pembayaran -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wide mb-1.5">Metode Pembayaran:</label>
                                <div class="grid grid-cols-2 gap-2">
                                    <label class="border-2 border-emerald-600 bg-white rounded-md p-2.5 flex items-center space-x-2.5 cursor-pointer shadow-2xs" id="lblTunai">
                                        <input type="radio" name="payMethod" value="tunai" checked onchange="togglePayMethod('tunai')" class="text-emerald-700 focus:ring-emerald-600">
                                        <span class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                                            <i class="fa-solid fa-money-bill-wave text-emerald-700" aria-hidden="true"></i>
                                            <span>Uang Tunai</span>
                                        </span>
                                    </label>
                                    <label class="border border-slate-300 bg-white rounded-md p-2.5 flex items-center space-x-2.5 cursor-pointer shadow-2xs" id="lblQris">
                                        <input type="radio" name="payMethod" value="qris" onchange="togglePayMethod('qris')" class="text-emerald-700 focus:ring-emerald-600">
                                        <span class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                                            <i class="fa-solid fa-qrcode text-slate-700" aria-hidden="true"></i>
                                            <span>QRIS Nasional</span>
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <!-- Input Tunai & Hitung Kembalian -->
                            <div id="panelTunai" class="space-y-2">
                                <div>
                                    <label for="inputTunaiDiterima" class="block text-[11px] font-bold text-slate-700 uppercase tracking-wide mb-1">Uang Diterima dari Pembeli (Rp):</label>
                                    <input type="number" id="inputTunaiDiterima" oninput="calculateChange()" placeholder="0" class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded text-sm font-bold text-slate-900 num-tabular focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 transition">
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" onclick="setCashPreset('exact')" class="px-2.5 py-1 bg-white border border-slate-300 hover:bg-slate-100 rounded text-[11px] font-bold text-slate-800 transition">Uang Pas</button>
                                    <button type="button" onclick="setCashPreset(50000)" class="px-2.5 py-1 bg-white border border-slate-300 hover:bg-slate-100 rounded text-[11px] font-semibold text-slate-800 num-tabular transition">50.000</button>
                                    <button type="button" onclick="setCashPreset(100000)" class="px-2.5 py-1 bg-white border border-slate-300 hover:bg-slate-100 rounded text-[11px] font-semibold text-slate-800 num-tabular transition">100.000</button>
                                    <button type="button" onclick="setCashPreset(200000)" class="px-2.5 py-1 bg-white border border-slate-300 hover:bg-slate-100 rounded text-[11px] font-semibold text-slate-800 num-tabular transition">200.000</button>
                                </div>
                                <div class="flex justify-between items-center text-xs p-2.5 rounded bg-white border border-slate-200">
                                    <span class="font-bold text-slate-600">Uang Kembalian:</span>
                                    <span class="font-black text-sm text-slate-900 num-tabular" id="displayKembalian">Rp 0</span>
                                </div>
                            </div>

                            <!-- Panel QRIS -->
                            <div id="panelQris" class="hidden p-4 bg-white rounded-md border border-slate-200 text-center space-y-2">
                                <div class="inline-block p-2 bg-slate-50 border border-slate-200 rounded">
                                    <i class="fa-solid fa-qrcode text-6xl text-slate-900" aria-hidden="true"></i>
                                </div>
                                <div class="text-xs font-bold text-slate-900">QRIS Standar Nasional (NMID: ID1020304050)</div>
                                <div class="text-[11px] text-emerald-700 font-semibold flex items-center justify-center gap-1">
                                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                    <span>Verifikasi Otomatis Melalui Shared Database</span>
                                </div>
                            </div>

                            <!-- Tombol Simpan Transaksi -->
                            <button type="button" onclick="executeCheckout()" id="btnCheckout" class="w-full py-3 px-4 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded text-xs transition flex items-center justify-center space-x-2 shadow-xs">
                                <i class="fa-solid fa-check" aria-hidden="true"></i>
                                <span>Bayar dan Simpan Transaksi</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- ======================================================== -->
        <!-- VIEW 3: BUKU TRANSAKSI (JURNAL PENJUALAN HARIAN)          -->
        <!-- ======================================================== -->
        <section id="bukuSection" class="hidden space-y-4">
            <!-- Ringkasan Statistik Riwayat -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                <div class="bg-white p-4 rounded-lg border border-slate-200 shadow-xs">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wide block">Total Transaksi Kasir</span>
                    <span class="text-2xl font-black text-slate-900 num-tabular mt-1 block" id="statCountTrx">0</span>
                </div>
                <div class="bg-white p-4 rounded-lg border border-slate-200 shadow-xs">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wide block">Total Omset Penjualan</span>
                    <span class="text-2xl font-black text-emerald-700 num-tabular mt-1 block" id="statOmsetTrx">Rp 0</span>
                </div>
                <div class="bg-white p-4 rounded-lg border border-slate-200 shadow-xs">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wide block">Metode Penyimpanan Data</span>
                    <span class="text-xs font-bold text-slate-800 mt-2 block flex items-center gap-1.5">
                        <i class="fa-solid fa-database text-emerald-700" aria-hidden="true"></i>
                        <span>Shared Database ACID (Atomik)</span>
                    </span>
                </div>
            </div>

            <form id="bukuFilterForm" onsubmit="terapkanBukuFilter(event)" class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 shadow-xs">
                <div class="flex flex-wrap items-end gap-3">
                    <div>
                        <label for="bukuPeriode" class="mb-1 block text-xs font-bold text-slate-600">Periode</label>
                        <select id="bukuPeriode" onchange="tampilkanBukuPeriode()" class="rounded border border-slate-300 bg-slate-50 px-2.5 py-2 text-xs text-slate-800">
                            <option value="semua">Semua tanggal</option>
                            <option value="harian">Satu tanggal</option>
                            <option value="bulanan">Rentang bulan</option>
                            <option value="tahunan">Rentang tahun</option>
                        </select>
                    </div>
                    <div data-buku-periode="harian" class="hidden">
                        <label for="filterDate" class="mb-1 block text-xs font-bold text-slate-600">Tanggal</label>
                        <input type="date" id="filterDate" min="1000-01-01" max="9999-12-31" required disabled class="rounded border border-slate-300 bg-slate-50 px-2.5 py-2 text-xs text-slate-800">
                    </div>
                    <div data-buku-periode="bulanan" class="hidden flex flex-wrap gap-3">
                        <div>
                            <label for="bukuBulanAwal" class="mb-1 block text-xs font-bold text-slate-600">Dari bulan</label>
                            <input type="month" id="bukuBulanAwal" min="1000-01" max="9999-12" placeholder="YYYY-MM" pattern="[1-9][0-9]{3}-(0[1-9]|1[0-2])" required disabled class="rounded border border-slate-300 bg-slate-50 px-2.5 py-2 text-xs text-slate-800">
                        </div>
                        <div>
                            <label for="bukuBulanAkhir" class="mb-1 block text-xs font-bold text-slate-600">Sampai bulan</label>
                            <input type="month" id="bukuBulanAkhir" min="1000-01" max="9999-12" placeholder="YYYY-MM" pattern="[1-9][0-9]{3}-(0[1-9]|1[0-2])" required disabled class="rounded border border-slate-300 bg-slate-50 px-2.5 py-2 text-xs text-slate-800">
                        </div>
                    </div>
                    <div data-buku-periode="tahunan" class="hidden flex flex-wrap gap-3">
                        <div>
                            <label for="bukuTahunAwal" class="mb-1 block text-xs font-bold text-slate-600">Dari tahun</label>
                            <input type="number" id="bukuTahunAwal" min="1000" max="9999" placeholder="2025" required disabled class="w-28 rounded border border-slate-300 bg-slate-50 px-2.5 py-2 text-xs text-slate-800">
                        </div>
                        <div>
                            <label for="bukuTahunAkhir" class="mb-1 block text-xs font-bold text-slate-600">Sampai tahun</label>
                            <input type="number" id="bukuTahunAkhir" min="1000" max="9999" placeholder="2026" required disabled class="w-28 rounded border border-slate-300 bg-slate-50 px-2.5 py-2 text-xs text-slate-800">
                        </div>
                    </div>
                    <div>
                        <label for="filterPayMethod" class="mb-1 block text-xs font-bold text-slate-600">Metode bayar</label>
                        <select id="filterPayMethod" class="rounded border border-slate-300 bg-slate-50 px-2.5 py-2 text-xs text-slate-800">
                            <option value="">Semua metode</option>
                            <option value="tunai">Tunai</option>
                            <option value="qris">QRIS</option>
                        </select>
                    </div>
                    <button type="submit" class="rounded bg-slate-900 px-3.5 py-2 text-xs font-bold text-white hover:bg-black transition">Terapkan</button>
                    <button type="button" onclick="clearBukuFilter()" class="rounded px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition">Reset</button>
                    <button type="button" id="bukuExport" onclick="eksporBukuTransaksi()" disabled class="inline-flex items-center gap-1.5 rounded border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-xs font-bold text-emerald-900 hover:bg-emerald-100 disabled:opacity-50 md:ml-auto transition">
                        <i class="fa-solid fa-file-excel" aria-hidden="true"></i>
                        <span>Unduh Excel</span>
                    </button>
                </div>
                <p id="bukuFilterError" role="alert" class="hidden text-xs font-semibold text-rose-800"></p>
                <p id="bukuFilterAktif" role="status" class="text-xs text-slate-600"></p>
            </form>

            <!-- Tabel Riwayat Penjualan -->
            <div class="bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase font-bold text-[10px] tracking-wider">
                                <th class="p-3 pl-4">No. Transaksi</th>
                                <th class="p-3">Waktu Transaksi</th>
                                <th class="p-3">Kasir</th>
                                <th class="p-3 text-right">Total Belanja</th>
                                <th class="p-3 text-center">Metode</th>
                                <th class="p-3 text-center">Status</th>
                                <th class="p-3 pr-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="bukuTableBody" class="divide-y divide-slate-100">
                            <!-- Diisi via API fetch -->
                        </tbody>
                    </table>
                </div>
                <div id="bukuEmptyAlert" class="hidden p-10 text-center text-slate-500">
                    <p class="text-xs font-bold">Belum ada riwayat transaksi pada filter ini.</p>
                </div>
                <div id="bukuPagination" class="hidden flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 px-4 py-3">
                    <span id="bukuPageInfo" class="text-xs text-slate-600"></span>
                    <div class="flex gap-2">
                        <button type="button" id="bukuPrev" onclick="gantiHalamanBuku(-1)" class="rounded border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-50">Sebelumnya</button>
                        <button type="button" id="bukuNext" onclick="gantiHalamanBuku(1)" class="rounded border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-50">Berikutnya</button>
                    </div>
                </div>
            </div>
        </section>

        <!-- ======================================================== -->
        <!-- VIEW 4: KELOLA INVENTORI (KHUSUS ROLE ADMIN)             -->
        <!-- ======================================================== -->
        <section id="inventoriSection" class="hidden space-y-4">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
                <div>
                    <h2 class="text-sm font-black text-slate-900 uppercase tracking-wider flex items-center gap-2">
                        <i class="fa-solid fa-boxes-stacked text-amber-700" aria-hidden="true"></i>
                        <span>Master Inventori Stok Sembako</span>
                        <span class="bg-amber-100 text-amber-900 text-[10px] font-bold px-2 py-0.5 rounded border border-amber-300">Khusus Admin</span>
                    </h2>
                    <p class="text-xs text-slate-500 mt-0.5">Penambahan pasokan, pembuangan barang kadaluarsa/rusak, dan pendaftaran komoditas baru.</p>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <button onclick="showKelolaKategoriModal()" class="px-3.5 py-2 bg-white hover:bg-slate-100 text-slate-800 border border-slate-300 rounded text-xs font-bold transition flex items-center gap-1.5 shadow-2xs">
                        <i class="fa-solid fa-tags text-emerald-700" aria-hidden="true"></i>
                        <span>Kelola Kategori</span>
                    </button>
                    <button onclick="showModalTambahBarang()" class="px-3.5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded text-xs font-bold transition flex items-center gap-1.5 shadow-xs">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        <span>Tambah Master Barang</span>
                    </button>
                </div>
            </div>

            <div class="bg-white rounded-lg border border-slate-200 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 uppercase font-bold text-[10px] tracking-wider">
                                <th class="p-3 pl-4">SKU</th>
                                <th class="p-3">Nama Sembako</th>
                                <th class="p-3">Kategori</th>
                                <th class="p-3 text-center">Sisa Stok</th>
                                <th class="p-3 text-right">Harga Beli</th>
                                <th class="p-3 text-right">Harga Jual</th>
                                <th class="p-3 pr-4 text-center">Aksi Manajemen Stok</th>
                            </tr>
                        </thead>
                        <tbody id="inventoriTableBody" class="divide-y divide-slate-100">
                            <!-- Diisi via API fetch -->
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        @include('pengadaan')
    </main>

    <!-- ======================================================== -->
    <!-- MODAL: STRUK PENJUALAN KASIR (THERMAL RECEIPT PAPER)     -->
    <!-- ======================================================== -->
    <div id="receiptModal" class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="receiptModalTitle">
        <div class="max-w-xs w-full thermal-paper p-5 rounded text-xs space-y-3">
            <div class="text-center dotted-rule pb-2.5">
                <h3 id="receiptModalTitle" class="font-bold text-sm tracking-tight text-slate-900">WARUNG IBU BETI</h3>
                <p class="text-[10px] text-slate-600">Jl. Sembako Makmur No. 7, Bandung</p>
                <p class="text-[10px] text-slate-500">Telp: 0812-3456-7890</p>
            </div>

            <div class="dotted-rule pb-2.5 text-[10px] space-y-0.5">
                <div class="flex justify-between">
                    <span class="text-slate-600">No. Nota:</span>
                    <span class="font-bold text-slate-900 font-mono" id="rcpNota">-</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-600">Waktu:</span>
                    <span id="rcpDate" class="text-slate-800">-</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-600">Kasir:</span>
                    <span class="font-bold text-slate-900" id="rcpCashier">-</span>
                </div>
            </div>

            <!-- Baris Item Belanja -->
            <div id="rcpItems" class="dotted-rule pb-2.5 text-[11px] space-y-1.5">
                <!-- Baris nota -->
            </div>

            <!-- Totalan -->
            <div class="dotted-rule pb-2.5 text-[11px] space-y-1">
                <div class="flex justify-between font-bold text-xs text-slate-900">
                    <span>TOTAL:</span>
                    <span id="rcpGrandTotal" class="num-tabular">Rp 0</span>
                </div>
                <div class="flex justify-between text-slate-700">
                    <span>Metode:</span>
                    <span class="uppercase font-semibold" id="rcpPayType">Tunai</span>
                </div>
                <div class="flex justify-between text-slate-700" id="rcpRowCash">
                    <span>Tunai:</span>
                    <span id="rcpCashIn" class="num-tabular">Rp 0</span>
                </div>
                <div class="flex justify-between text-slate-700 font-bold" id="rcpRowReturn">
                    <span>Kembali:</span>
                    <span id="rcpChange" class="num-tabular">Rp 0</span>
                </div>
            </div>

            <div class="text-center text-[10px] text-slate-600 pt-1">
                <p class="font-medium">Terima Kasih Telah Berbelanja!</p>
                <p class="text-[9px] text-emerald-800 font-mono mt-0.5">Shared Database ACID Validated</p>
            </div>

            <div class="flex space-x-2 pt-2 no-print">
                <button onclick="window.print()" class="flex-1 py-1.5 bg-slate-900 hover:bg-black text-white rounded text-xs font-bold transition">
                    <i class="fa-solid fa-print mr-1" aria-hidden="true"></i> Cetak
                </button>
                <button onclick="closeReceiptModal()" class="px-3 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-xs font-bold transition">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: DETAIL TRANSAKSI                                  -->
    <!-- ======================================================== -->
    <div id="detailTrxModal" class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="dtlTrxTitle">
        <div class="max-w-md w-full bg-white rounded-lg border border-slate-200 p-5 space-y-4 shadow-lg">
            <div class="flex justify-between items-center border-b border-slate-200 pb-3">
                <div>
                    <h3 id="dtlTrxTitle" class="text-sm font-extrabold text-slate-900">Rincian Nota Transaksi</h3>
                    <p class="text-[11px] font-mono text-slate-500" id="dtlTrxNo">-</p>
                </div>
                <button onclick="closeDetailTrxModal()" class="text-slate-400 hover:text-slate-700 text-base" aria-label="Tutup rincian">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>

            <div class="grid grid-cols-2 gap-2.5 text-xs p-3 bg-slate-50 rounded border border-slate-200">
                <div>
                    <span class="text-slate-500 text-[10px] uppercase font-bold block">Kasir Bertugas</span>
                    <strong id="dtlCashier" class="text-slate-900">-</strong>
                </div>
                <div>
                    <span class="text-slate-500 text-[10px] uppercase font-bold block">Waktu Transaksi</span>
                    <span id="dtlTime" class="text-slate-800">-</span>
                </div>
                <div>
                    <span class="text-slate-500 text-[10px] uppercase font-bold block">Metode Bayar</span>
                    <span class="font-bold uppercase text-emerald-700" id="dtlMethod">-</span>
                </div>
                <div>
                    <span class="text-slate-500 text-[10px] uppercase font-bold block">Status Transaksi</span>
                    <span class="font-bold text-emerald-700">Lunas</span>
                </div>
            </div>

            <!-- Tabel Item -->
            <div class="border border-slate-200 rounded overflow-hidden">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600 text-[10px] font-bold">
                            <th class="p-2.5">Nama Sembako</th>
                            <th class="p-2.5 text-center">Qty</th>
                            <th class="p-2.5 text-right">Harga</th>
                            <th class="p-2.5 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody id="dtlItemsBody" class="divide-y divide-slate-100">
                        <!-- Items -->
                    </tbody>
                </table>
            </div>

            <div class="flex justify-between items-center p-3 bg-emerald-50 rounded border border-emerald-200">
                <span class="text-xs font-bold text-emerald-950">Total Belanja:</span>
                <span class="text-base font-extrabold text-emerald-800 num-tabular" id="dtlTotalAmount">Rp 0</span>
            </div>

            <div class="text-right pt-1">
                <button onclick="closeDetailTrxModal()" class="px-3.5 py-1.5 bg-slate-900 hover:bg-black text-white rounded text-xs font-bold transition">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: RESTOCK BARANG (ADMIN ONLY)                       -->
    <!-- ======================================================== -->
    <div id="restockModal" class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="rstTitle">
        <div class="max-w-xs w-full bg-white rounded-lg border border-slate-200 p-5 space-y-3.5 shadow-lg">
            <div class="flex justify-between items-center border-b border-slate-200 pb-2.5">
                <h3 id="rstTitle" class="text-xs font-bold text-slate-900 uppercase tracking-wider">Restock Pasokan Barang</h3>
                <button onclick="closeRestockModal()" class="text-slate-400 hover:text-slate-700" aria-label="Tutup modal"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>

            <div class="space-y-2.5 text-xs">
                <div class="p-3 bg-amber-50 rounded border border-amber-200">
                    <span class="text-slate-500 block text-[10px]">Nama Barang:</span>
                    <strong class="block text-slate-900" id="rstItemName">-</strong>
                    <span class="text-[10px] font-mono text-amber-900" id="rstItemSku">-</span>
                </div>
                <div>
                    <label for="rstInputQty" class="block font-bold text-slate-800 mb-1">Jumlah Tambahan Unit:</label>
                    <input type="number" id="rstInputQty" min="1" value="20" class="w-full px-3 py-1.5 border border-slate-300 rounded font-bold text-sm focus:border-amber-600 focus:ring-1 focus:ring-amber-600">
                </div>
            </div>

            <div class="flex space-x-2 pt-2">
                <button onclick="submitRestockItem()" class="flex-1 py-2 bg-amber-700 hover:bg-amber-800 text-white rounded text-xs font-bold transition">
                    Simpan Tambah Stok
                </button>
                <button onclick="closeRestockModal()" class="px-3 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-xs font-semibold transition">
                    Batal
                </button>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: KURANGI STOK KADALUARSA / RUSAK (ADMIN ONLY)     -->
    <!-- ======================================================== -->
    <div id="kurangStokModal" class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="ksTitle">
        <div class="max-w-xs w-full bg-white rounded-lg border border-slate-200 p-5 space-y-3.5 shadow-lg">
            <div class="flex justify-between items-center border-b border-slate-200 pb-2.5">
                <h3 id="ksTitle" class="text-xs font-bold text-rose-800 uppercase tracking-wider">Kurangi Stok (Kadaluarsa/Rusak)</h3>
                <button onclick="closeKurangStokModal()" class="text-slate-400 hover:text-slate-700" aria-label="Tutup modal"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>

            <div class="space-y-2.5 text-xs">
                <div class="p-3 bg-rose-50 rounded border border-rose-200">
                    <span class="text-slate-500 block text-[10px]">Nama Barang:</span>
                    <strong class="block text-slate-900" id="ksItemName">-</strong>
                    <div class="flex justify-between text-[10px] text-rose-900 mt-1">
                        <span class="font-mono" id="ksItemSku">-</span>
                        <span>Stok Saat Ini: <strong id="ksCurrentStock" class="num-tabular">0</strong></span>
                    </div>
                </div>
                <div>
                    <label for="ksInputQty" class="block font-bold text-slate-800 mb-1">Jumlah Unit Dikurangi:</label>
                    <input type="number" id="ksInputQty" min="1" value="1" class="w-full px-3 py-1.5 border border-slate-300 rounded font-bold text-sm focus:border-rose-600 focus:ring-1 focus:ring-rose-600">
                </div>
                <div>
                    <label for="ksInputReason" class="block font-bold text-slate-800 mb-1">Alasan Pengurangan:</label>
                    <select id="ksInputReason" class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs focus:border-rose-600 focus:ring-1 focus:ring-rose-600">
                        <option value="Barang Kadaluarsa (Expired)">Barang Kadaluarsa (Expired)</option>
                        <option value="Kemasan Rusak / Bocor">Kemasan Rusak / Bocor</option>
                        <option value="Barang Cacat Fisik">Barang Cacat Fisik</option>
                        <option value="Selisih Koreksi Stok Fisik">Selisih Koreksi Stok Fisik</option>
                    </select>
                </div>
            </div>

            <div class="flex space-x-2 pt-2">
                <button onclick="submitKurangiStok()" class="flex-1 py-2 bg-rose-700 hover:bg-rose-800 text-white rounded text-xs font-bold transition">
                    Kurangi Stok Fisik
                </button>
                <button onclick="closeKurangStokModal()" class="px-3 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-xs font-semibold transition">
                    Batal
                </button>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: KONFIRMASI HAPUS BARANG (ADMIN ONLY)             -->
    <!-- ======================================================== -->
    <div id="hapusBarangModal" class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="hbTitle">
        <div class="max-w-xs w-full bg-white rounded-lg border border-slate-200 p-5 space-y-3.5 shadow-lg">
            <div class="flex justify-between items-center border-b border-slate-200 pb-2.5">
                <h3 id="hbTitle" class="text-xs font-bold text-rose-800 uppercase tracking-wider">Hapus Master Barang</h3>
                <button onclick="closeHapusBarangModal()" class="text-slate-400 hover:text-slate-700" aria-label="Tutup modal"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>

            <div class="space-y-2.5 text-xs">
                <p class="text-slate-700">
                    Apakah Anda yakin ingin menghapus barang berikut dari katalog inventori?
                </p>
                <div class="p-3 bg-slate-100 rounded border border-slate-200">
                    <strong class="block text-slate-900" id="hbItemName">-</strong>
                    <span class="text-[10px] font-mono text-slate-500" id="hbItemSku">-</span>
                </div>
                <p class="text-[10px] text-rose-700 font-semibold italic">
                    Peringatan: Barang yang dihapus tidak akan dapat dipilih kembali di kasir POS.
                </p>
            </div>

            <div class="flex space-x-2 pt-2">
                <button onclick="submitHapusBarang()" class="flex-1 py-2 bg-rose-700 hover:bg-rose-800 text-white rounded text-xs font-bold transition">
                    Ya, Hapus Barang
                </button>
                <button onclick="closeHapusBarangModal()" class="px-3 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-xs font-semibold transition">
                    Batal
                </button>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: TAMBAH BARANG BARU (ADMIN ONLY)                   -->
    <!-- ======================================================== -->
    <div id="tambahBarangModal" class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="tbTitle">
        <div class="max-w-sm w-full bg-white rounded-lg border border-slate-200 p-5 space-y-3.5 shadow-lg">
            <div class="flex justify-between items-center border-b border-slate-200 pb-2.5">
                <h3 id="tbTitle" class="text-xs font-bold text-slate-900 uppercase tracking-wider">Tambah Master Sembako</h3>
                <button onclick="closeTambahBarangModal()" class="text-slate-400 hover:text-slate-700" aria-label="Tutup modal"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>

            <form onsubmit="handleFormTambahBarangSubmit(event)" class="space-y-2.5 text-xs">
                <div>
                    <label for="tbSkuInput" class="block font-bold mb-1 text-slate-800">SKU Unik:</label>
                    <input type="text" id="tbSkuInput" required placeholder="KCP-MNIS-500ML" class="w-full px-2.5 py-1.5 border border-slate-300 rounded uppercase font-mono focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                </div>
                <div>
                    <label for="tbNameInput" class="block font-bold mb-1 text-slate-800">Nama Barang:</label>
                    <input type="text" id="tbNameInput" required placeholder="Kecap Manis 500ml" class="w-full px-2.5 py-1.5 border border-slate-300 rounded focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="tbCatInput" class="block font-bold mb-1 text-slate-800">Kategori:</label>
                        <select id="tbCatInput" onchange="handleTbCategoryChange(this.value)" class="w-full px-2.5 py-1.5 border border-slate-300 rounded focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 bg-white">
                            <option value="sembako">Sembako</option>
                        </select>
                        <div id="tbNewCatWrapper" class="hidden mt-1.5">
                            <input type="text" id="tbNewCatInput" maxlength="60" placeholder="Nama kategori baru (misal: Minuman)" class="w-full px-2.5 py-1.5 border border-emerald-500 rounded focus:border-emerald-700 focus:ring-1 focus:ring-emerald-700 text-xs">
                        </div>
                    </div>
                    <div>
                        <label for="tbUnitInput" class="block font-bold mb-1 text-slate-800">Satuan:</label>
                        <input type="text" id="tbUnitInput" value="pcs" class="w-full px-2.5 py-1.5 border border-slate-300 rounded focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label for="tbStockInput" class="block font-bold mb-1 text-slate-800">Stok Awal:</label>
                        <input type="number" id="tbStockInput" min="0" value="50" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                    </div>
                    <div>
                        <label for="tbBuyPriceInput" class="block font-bold mb-1 text-slate-800">Harga Beli:</label>
                        <input type="number" id="tbBuyPriceInput" min="0" value="18000" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                    </div>
                    <div>
                        <label for="tbSellPriceInput" class="block font-bold mb-1 text-slate-800">Harga Jual:</label>
                        <input type="number" id="tbSellPriceInput" min="0" value="21000" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                    </div>
                </div>

                <div class="flex space-x-2 pt-2">
                    <button type="submit" class="flex-1 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded text-xs font-bold transition">
                        Simpan Barang
                    </button>
                    <button type="button" onclick="closeTambahBarangModal()" class="px-3 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-xs font-semibold transition">
                        Batal
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: KELOLA KATEGORI BARANG (ADMIN ONLY)               -->
    <!-- ======================================================== -->
    <div id="kelolaKategoriModal" class="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="kelolaKategoriTitle">
        <div class="max-w-md w-full bg-white rounded-lg border border-slate-200 overflow-hidden shadow-xl">
            <div class="p-4 border-b border-slate-200 flex justify-between items-center bg-slate-50">
                <div>
                    <h3 id="kelolaKategoriTitle" class="font-bold text-slate-900 text-sm">Kelola Kategori Barang</h3>
                    <p class="text-[11px] text-slate-500">Kategori otomatis muncul di Kasir POS, Inventori, dan Bot WhatsApp.</p>
                </div>
                <button onclick="closeKelolaKategoriModal()" class="text-slate-500 hover:text-slate-800" aria-label="Tutup">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <div class="p-4 space-y-4 text-xs">
                <form id="formTambahKategori" onsubmit="handleFormTambahKategoriSubmit(event)" class="flex gap-2">
                    <input type="text" id="katNamaInput" required maxlength="60" placeholder="Nama kategori baru (misal: Obat Warung)" class="flex-1 px-2.5 py-1.5 border border-slate-300 rounded focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                    <button type="submit" class="px-3.5 py-1.5 bg-emerald-700 hover:bg-emerald-800 text-white rounded font-bold transition shrink-0">
                        + Tambah
                    </button>
                </form>

                <div>
                    <p class="text-[11px] font-bold text-slate-700 mb-2">Daftar Kategori Terdaftar</p>
                    <div id="kategoriListBody" class="max-h-60 overflow-y-auto divide-y divide-slate-100 border border-slate-200 rounded">
                        <div class="p-3 text-center text-slate-500">Memuat kategori...</div>
                    </div>
                </div>

                <div class="flex justify-end pt-1">
                    <button type="button" onclick="closeKelolaKategoriModal()" class="px-3.5 py-1.5 bg-slate-200 hover:bg-slate-300 text-slate-800 rounded text-xs font-semibold transition">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: RESPON EVALUASI ERROR (RFC 9457 BUKTI 401 & 403)  -->
    <!-- ======================================================== -->
    <div id="evalModal" class="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4 hidden" role="dialog" aria-modal="true" aria-labelledby="evalModalTitle">
        <div class="max-w-md w-full bg-white rounded-lg border border-slate-200 overflow-hidden shadow-2xl">
            <div id="evalModalHeader" class="p-3.5 bg-rose-700 text-white flex justify-between items-center">
                <div class="flex items-center space-x-2">
                    <i id="evalModalIcon" class="fa-solid fa-triangle-exclamation text-base" aria-hidden="true"></i>
                    <h3 id="evalModalTitle" class="font-extrabold text-xs tracking-wide">HTTP 401 Unauthorized</h3>
                </div>
                <button onclick="closeEvalModal()" class="text-white/80 hover:text-white" aria-label="Tutup"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
            </div>
            <div class="p-4 space-y-2.5 text-xs">
                <p id="evalModalMessage" class="text-slate-800 font-medium">Keterangan error.</p>
                <div class="p-3 bg-slate-900 text-emerald-400 font-mono text-[11px] rounded overflow-x-auto border border-slate-800" id="evalModalJson">
                    {}
                </div>
                <p class="text-[10px] text-slate-500 italic">
                    Format galat resmi: RFC 9457 Problem Details (application/problem+json).
                </p>
            </div>
            <div class="p-3 bg-slate-50 border-t border-slate-200 text-right">
                <button onclick="closeEvalModal()" class="px-3.5 py-1.5 bg-slate-900 hover:bg-black text-white rounded text-xs font-bold transition">
                    Tutup
                </button>
            </div>
        </div>
    </div>

    <!-- Logika Interaktif Frontend -->
    <script>
        // State Global Aplikasi
        const appState = {
            token: localStorage.getItem('token_cp2') || null,
            user: JSON.parse(localStorage.getItem('user_cp2') || 'null'),
            activeTab: 'pos',
            cart: [],
            catalog: [],
            categories: [],
            filterCategory: '',
            filterSearch: '',
            payMethod: 'tunai',
            targetRestockSku: null,
            targetKurangSku: null,
            targetHapusSku: null,
            checkoutPending: false,
            bukuFilter: {
                periode: 'semua',
                tanggal: '',
                bulanAwal: '',
                bulanAkhir: '',
                tahunAwal: '',
                tahunAkhir: '',
                metode: '',
            },
            bukuPage: 1,
            bukuLastPage: 1,
            bukuTotal: 0,
            bukuExporting: false,
        };

        // Jam Sistem
        setInterval(() => {
            const d = new Date();
            const el = document.getElementById('systemClock');
            if (el) el.innerText = d.toLocaleTimeString('id-ID');
        }, 1000);

        function formatCurrency(val) {
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val);
        }

        function formatDateTime(str) {
            if (!str) return '-';
            try {
                const d = new Date(str);
                return isNaN(d.getTime()) ? str : d.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
            } catch {
                return str;
            }
        }

        // Fetch Wrapper Terpadu dengan Header Bearer Sanctum
        async function requestApi(endpoint, options = {}) {
            const headers = {
                'Accept': options.download
                    ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json'
                    : 'application/json',
                ...(options.download ? {} : { 'Content-Type': 'application/json' }),
                ...(options.headers || {}),
            };

            if (appState.token && !options.skipToken) {
                headers['Authorization'] = `Bearer ${appState.token}`;
            }

            try {
                const response = await fetch(endpoint, { ...options, headers });
                const json = response.ok && options.download
                    ? await response.blob()
                    : await response.json().catch(() => ({}));

                // 401 Unauthorized (Tanpa token atau token tidak valid)
                if (response.status === 401) {
                    if (!options.silent) {
                        showEvalModal('HTTP 401 Unauthorized', json.detail || json.message || 'Token otentikasi tidak ada atau tidak valid.', json, 'crimson');
                    }
                    if (!options.isTest) {
                        triggerLogout(false);
                    }
                    return { ok: false, status: 401, data: json };
                }

                // 403 Forbidden (Akses hak role ditolak)
                if (response.status === 403) {
                    if (!options.silent) {
                        showEvalModal('HTTP 403 Forbidden (Akses Ditolak)', json.detail || 'Role pengguna tidak memiliki izin mengakses sumber daya ini.', json, 'amber');
                    }
                    return { ok: false, status: 403, data: json };
                }

                // 422 Unprocessable (Validasi atau stok tidak cukup)
                if (response.status === 422) {
                    if (!options.silent) {
                        showEvalModal('HTTP 422 ' + (json.title || 'Validasi Gagal'), json.detail || 'Data tidak memenuhi syarat bisnis.', json, 'crimson');
                    }
                    return { ok: false, status: 422, data: json };
                }

                return { ok: response.ok, status: response.status, data: json };
            } catch (err) {
                if (!options.silent) {
                    renderToast('Koneksi jaringan terputus: ' + err.message, 'crimson');
                }
                return { ok: false, status: 500, error: err };
            }
        }

        // Inisialisasi Tampilan
        document.addEventListener('DOMContentLoaded', () => {
            // Evaluasi URL params untuk pengujian demo otomatis
            const q = new URLSearchParams(window.location.search);
            if (q.has('autologin')) {
                const r = q.get('autologin');
                const mail = r === 'admin' ? 'admin@warungbeti.com' : 'kasir@warungbeti.com';
                selectDemoAccount(mail, 'password123').then(() => {
                    setTimeout(() => {
                        if (q.get('view') === 'buku') switchView('buku');
                        if (q.get('view') === 'inventori') switchView('inventori');
                        if (q.get('view') === 'pengadaan') switchView('pengadaan');
                        if (q.get('mock_cart')) {
                            addCartItem('BRS-PREM-5KG');
                            addCartItem('MYK-GRG-2L');
                            const cashIn = document.getElementById('inputTunaiDiterima');
                            if (cashIn) {
                                cashIn.value = 150000;
                                calculateChange();
                            }
                        }
                        if (q.get('show401')) runTest401();
                        if (q.get('show403')) runTest403();
                    }, 400);
                });
                return;
            }

            if (appState.token && appState.user) {
                renderAppLoggedIn();
            } else {
                renderAppLoggedOut();
            }
        });

        function renderAppLoggedIn() {
            document.getElementById('loginSection').classList.add('hidden');
            document.getElementById('operationalNav').classList.remove('hidden');

            const cleanName = (appState.user.name || '').split('(')[0].trim() || 'Pengguna';
            document.getElementById('navUserName').innerText = cleanName;
            const badge = document.getElementById('navUserRoleBadge');
            badge.innerText = appState.user.role.toUpperCase();

            // Sembunyikan fitur admin bila role kasir
            const adminEls = document.querySelectorAll('.admin-only');
            if (appState.user.role === 'admin') {
                adminEls.forEach(el => el.classList.remove('hidden'));
                badge.className = 'text-[10px] font-bold uppercase tracking-wide inline-block px-2 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300';
            } else {
                adminEls.forEach(el => el.classList.add('hidden'));
                badge.className = 'text-[10px] font-bold uppercase tracking-wide inline-block px-2 py-0.5 rounded bg-emerald-100 text-emerald-900 border border-emerald-300';
            }

            loadCategories({ silent: true });
            switchView('pos');
        }

        function renderAppLoggedOut() {
            document.getElementById('operationalNav').classList.add('hidden');
            document.getElementById('posSection').classList.add('hidden');
            document.getElementById('bukuSection').classList.add('hidden');
            document.getElementById('inventoriSection').classList.add('hidden');
            document.getElementById('pengadaanSection')?.classList.add('hidden');
            window.pengadaan?.reset();
            document.getElementById('loginSection').classList.remove('hidden');
        }

        function switchView(tab) {
            if (['inventori', 'pengadaan'].includes(tab) && appState.user?.role !== 'admin') {
                return;
            }

            appState.activeTab = tab;
            document.getElementById('posSection').classList.add('hidden');
            document.getElementById('bukuSection').classList.add('hidden');
            document.getElementById('inventoriSection').classList.add('hidden');
            document.getElementById('pengadaanSection')?.classList.add('hidden');

            const isAdmin = appState.user?.role === 'admin';
            for (const [name, label] of [['pos', 'Pos'], ['buku', 'Buku'], ['inventori', 'Inventori'], ['pengadaan', 'Pengadaan']]) {
                const button = document.getElementById(`btnTab${label}`);
                const adminRestricted = name === 'inventori' || name === 'pengadaan';
                const active = tab === name;
                if (button) {
                    button.className = `${adminRestricted ? `admin-only ${isAdmin ? 'flex' : 'hidden flex'} ` : 'flex '}items-center gap-2 rounded px-3.5 py-2 text-xs transition ${
                        active
                            ? 'font-bold text-emerald-800 bg-emerald-50 border border-emerald-300'
                            : 'font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-100'
                    }`;
                    button.setAttribute('aria-selected', String(active));
                }

                const mobileButton = document.getElementById(`btnTab${label}Mobile`);
                if (mobileButton) {
                    mobileButton.className = `${adminRestricted ? `admin-only ${isAdmin ? '' : 'hidden '}` : ''}flex-1 py-1.5 text-xs text-center rounded transition ${
                        active
                            ? 'bg-emerald-700 font-bold text-white shadow-xs'
                            : 'bg-white font-semibold text-slate-700 border border-slate-300'
                    }`;
                    mobileButton.setAttribute('aria-pressed', String(active));
                }
            }

            if (tab === 'pos') {
                document.getElementById('posSection').classList.remove('hidden');
                loadCategories({ silent: true });
                loadPosCatalog();
            } else if (tab === 'buku') {
                document.getElementById('bukuSection').classList.remove('hidden');
                tampilkanBukuPeriode();
                loadBukuData();
            } else if (tab === 'inventori') {
                document.getElementById('inventoriSection').classList.remove('hidden');
                loadCategories({ silent: true });
                loadInventoriData();
            } else if (tab === 'pengadaan') {
                document.getElementById('pengadaanSection')?.classList.remove('hidden');
                window.pengadaan?.load();
            }
        }

        // ==========================================
        // AUTENTIKASI: LOGIN & LOGOUT
        // ==========================================
        async function handleFormLoginSubmit(e) {
            e.preventDefault();
            const email = document.getElementById('loginEmail').value;
            const password = document.getElementById('loginPassword').value;
            await processLogin(email, password);
        }

        async function selectDemoAccount(email, password) {
            document.getElementById('loginEmail').value = email;
            document.getElementById('loginPassword').value = password;
            return await processLogin(email, password);
        }

        async function processLogin(email, password) {
            const btn = document.getElementById('btnSubmitLogin');
            btn.disabled = true;
            btn.innerHTML = `<span>Memverifikasi kredensial...</span>`;
            document.getElementById('loginAlertBox').classList.add('hidden');

            const res = await requestApi('/api/v1/auth/login', {
                method: 'POST',
                body: JSON.stringify({ email, password }),
                skipToken: true,
            });

            btn.disabled = false;
            btn.innerHTML = `<span>Masuk ke Terminal Kasir</span><i class="fa-solid fa-arrow-right" aria-hidden="true"></i>`;

            if (res.ok && res.data.data?.token) {
                appState.token = res.data.data.token;
                appState.user = res.data.data.user;
                localStorage.setItem('token_cp2', appState.token);
                localStorage.setItem('user_cp2', JSON.stringify(appState.user));
                renderToast(`Berhasil masuk sebagai ${appState.user.name}. Token aktif.`, 'green');
                renderAppLoggedIn();
            } else {
                document.getElementById('loginAlertText').innerText = res.data.detail || 'Email atau kata sandi tidak cocok.';
                document.getElementById('loginAlertBox').classList.remove('hidden');
            }
        }

        async function triggerLogout(callBackend = true) {
            if (callBackend && appState.token) {
                await requestApi('/api/v1/auth/logout', { method: 'POST' });
            }
            appState.token = null;
            appState.user = null;
            appState.cart = [];
            localStorage.removeItem('token_cp2');
            localStorage.removeItem('user_cp2');
            renderToast('Sesi telah diakhiri. Token Bearer dicabut.', 'dark');
            renderAppLoggedOut();
        }

        // ==========================================
        // KATALOG & POS WORKSPACE
        // ==========================================
        async function loadPosCatalog(requestOptions = {}) {
            let url = '/api/v1/barang?per_page=100&';
            if (appState.filterCategory) url += `kategori=${encodeURIComponent(appState.filterCategory)}&`;
            if (appState.filterSearch) url += `q=${encodeURIComponent(appState.filterSearch)}&`;

            const res = await requestApi(url, requestOptions);
            if (res.ok) {
                appState.catalog = res.data.data?.data || res.data.data || [];
                renderPosGrid();
            }
        }

        function renderPosGrid() {
            const grid = document.getElementById('posProductGrid');
            if (appState.catalog.length === 0) {
                grid.innerHTML = `
                    <div class="col-span-full py-10 text-center text-slate-500 bg-white rounded-lg border border-slate-200 p-6">
                        <i class="fa-solid fa-box-open text-3xl text-slate-300 mb-2 block" aria-hidden="true"></i>
                        <p class="text-xs font-bold text-slate-700">Barang sembako tidak ditemukan.</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Coba gunakan kata kunci pencarian yang lain.</p>
                    </div>
                `;
                return;
            }

            grid.innerHTML = appState.catalog.map(item => {
                const habis = item.stok <= 0;
                return `
                    <div class="bg-white p-3.5 rounded-lg border border-slate-200 shadow-2xs flex flex-col justify-between hover:border-emerald-600 transition">
                        <div>
                            <div class="flex justify-between items-start mb-1.5">
                                <span class="text-[10px] font-mono text-slate-400 uppercase tracking-tight">${item.sku}</span>
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold ${item.stok <= 5 ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-800'}">
                                    Stok: ${item.stok}
                                </span>
                            </div>
                            <h3 class="font-bold text-xs text-slate-900 leading-snug line-clamp-2">${item.nama_barang}</h3>
                            <span class="text-[10px] text-slate-500 mt-0.5 block">${escapeHtml(getCategoryLabel(item.kategori))}</span>
                        </div>
                        <div class="mt-3.5 pt-2.5 border-t border-slate-100 flex justify-between items-center">
                            <span class="text-xs font-black text-slate-900 num-tabular">${formatCurrency(item.harga_jual)}</span>
                            <button onclick="addCartItem('${item.sku}')" ${habis ? 'disabled' : ''} class="px-2.5 py-1 bg-emerald-700 hover:bg-emerald-800 text-white rounded text-xs font-bold disabled:opacity-30 disabled:cursor-not-allowed transition flex items-center gap-1 shadow-2xs" title="Tambah ke keranjang">
                                <i class="fa-solid fa-plus text-[10px]" aria-hidden="true"></i>
                                <span>Tambah</span>
                            </button>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function handleFilterSearch(e) {
            appState.filterSearch = e.target.value;
            loadPosCatalog();
        }

        function setProductCategory(cat) {
            appState.filterCategory = cat;
            document.querySelectorAll('.cat-filter-btn').forEach(b => {
                if (b.dataset.cat === cat) {
                    b.className = 'cat-filter-btn px-3 py-1.5 text-xs font-bold rounded bg-slate-900 text-white transition shrink-0';
                } else {
                    b.className = 'cat-filter-btn px-3 py-1.5 text-xs font-semibold rounded bg-slate-100 text-slate-700 hover:bg-slate-200 transition shrink-0';
                }
            });
            loadPosCatalog();
        }

        // ==========================================
        // KERANJANG KASIR
        // ==========================================
        function addCartItem(sku) {
            const product = appState.catalog.find(p => p.sku === sku);
            if (!product) return;

            const existing = appState.cart.find(c => c.sku === sku);
            if (existing) {
                if (existing.qty + 1 > product.stok) {
                    renderToast(`Sisa stok fisik hanya ${product.stok} unit.`, 'crimson');
                    return;
                }
                existing.qty++;
                existing.qtyDraft = null;
            } else {
                if (product.stok < 1) {
                    renderToast('Barang sedang habis.', 'crimson');
                    return;
                }
                appState.cart.push({
                    sku: product.sku,
                    nama_barang: product.nama_barang,
                    harga_jual: product.harga_jual,
                    maxStok: product.stok,
                    qty: 1,
                    qtyDraft: null,
                });
            }
            renderCartUI();
        }

        function changeCartQty(sku, delta) {
            const item = appState.cart.find(c => c.sku === sku);
            if (!item) return;

            item.qtyDraft = null;
            const newQty = item.qty + delta;
            if (newQty > item.maxStok) {
                renderToast(`Stok maksimal tercapai (${item.maxStok})`, 'amber');
                return;
            }
            if (newQty <= 0) {
                deleteCartItem(sku);
                return;
            }
            item.qty = newQty;
            renderCartUI();
        }

        function editCartQty(input) {
            const sku = input.dataset.sku;
            const item = appState.cart.find(c => c.sku === sku);
            if (!item) return;

            const row = input.closest('[data-cart-row]');
            const errEl = row?.querySelector('[data-cart-error]');
            const raw = input.value.trim();
            let errMsg = '';

            if (raw === '') {
                errMsg = 'Jumlah wajib diisi.';
            } else if (!/^\d+$/.test(raw)) {
                errMsg = 'Masukkan angka bulat positif.';
            } else {
                const parsed = Number.parseInt(raw, 10);
                if (parsed < 1) {
                    errMsg = 'Minimal 1 unit.';
                } else if (parsed > item.maxStok) {
                    errMsg = `Stok maksimal ${item.maxStok} unit.`;
                } else {
                    item.qty = parsed;
                    item.qtyDraft = null;
                    input.setAttribute('aria-invalid', 'false');
                    if (errEl) errEl.textContent = '';
                    const unitEl = row?.querySelector('[data-cart-unit]');
                    const subEl = row?.querySelector('[data-cart-subtotal]');
                    if (unitEl) unitEl.textContent = `${formatCurrency(item.harga_jual)} x ${item.qty}`;
                    if (subEl) subEl.textContent = formatCurrency(item.harga_jual * item.qty);
                    updateCartTotals();
                    return;
                }
            }

            item.qtyDraft = { value: input.value, message: errMsg };
            input.setAttribute('aria-invalid', 'true');
            if (errEl) errEl.textContent = errMsg;
            updateCartTotals();
        }

        function deleteCartItem(sku) {
            appState.cart = appState.cart.filter(c => c.sku !== sku);
            renderCartUI();
        }

        function emptyCart() {
            appState.cart = [];
            renderCartUI();
        }

        function sumCartTotal() {
            return appState.cart.reduce((sum, item) => sum + (item.harga_jual * item.qty), 0);
        }

        function updateCartTotals() {
            const total = sumCartTotal();
            document.getElementById('displayTotalTagihan').innerText = formatCurrency(total);
            document.getElementById('cartSummaryCount').innerText = `${appState.cart.reduce((s, i) => s + i.qty, 0)} item`;
            const checkoutBtn = document.getElementById('btnCheckout');
            if (checkoutBtn) {
                checkoutBtn.disabled = appState.checkoutPending || appState.cart.some(item => Boolean(item.qtyDraft));
            }
            calculateChange();
        }

        function renderCartUI() {
            const container = document.getElementById('cartList');
            updateCartTotals();

            if (appState.cart.length === 0) {
                container.innerHTML = `
                    <div class="py-12 text-center text-slate-400">
                        <i class="fa-solid fa-basket-shopping text-3xl mb-2 text-slate-300 block" aria-hidden="true"></i>
                        <p class="text-xs font-semibold text-slate-600">Keranjang kasir masih kosong</p>
                        <p class="text-[10px] text-slate-400 mt-0.5">Pilih sembako dari rak katalog di samping kiri.</p>
                    </div>
                `;
                return;
            }

            container.innerHTML = appState.cart.map((item, index) => `
                <div data-cart-row class="py-2.5 flex flex-wrap items-center justify-between gap-2.5">
                    <div class="flex-1 min-w-0">
                        <strong class="text-xs text-slate-900 block truncate leading-tight">${escapeHtml(item.nama_barang)}</strong>
                        <span data-cart-unit class="text-[10px] text-slate-500 num-tabular">${formatCurrency(item.harga_jual)} x ${item.qty}</span>
                        <p id="cart-qty-error-${index}" role="status" data-cart-error class="text-[10px] font-semibold text-rose-800">${escapeHtml(item.qtyDraft?.message ?? '')}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <button type="button" data-sku="${escapeHtml(item.sku)}" onclick="changeCartQty(this.dataset.sku, -1)" class="w-7 h-8 rounded bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold text-xs flex items-center justify-center transition" aria-label="Kurang satu">&minus;</button>
                        <input type="text" inputmode="numeric" autocomplete="off" data-sku="${escapeHtml(item.sku)}"
                            value="${escapeHtml(item.qtyDraft?.value ?? item.qty)}" oninput="editCartQty(this)"
                            aria-label="Jumlah ${escapeHtml(item.nama_barang)}" aria-describedby="cart-qty-error-${index}" aria-invalid="${Boolean(item.qtyDraft)}"
                            class="w-14 h-8 rounded border border-slate-300 bg-white px-1 text-center text-xs font-bold text-slate-900 num-tabular focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 aria-[invalid=true]:border-rose-600">
                        <button type="button" data-sku="${escapeHtml(item.sku)}" onclick="changeCartQty(this.dataset.sku, 1)" class="w-7 h-8 rounded bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold text-xs flex items-center justify-center transition" aria-label="Tambah satu">+</button>
                    </div>
                    <div class="text-right">
                        <span data-cart-subtotal class="text-xs font-bold text-slate-900 num-tabular block">${formatCurrency(item.harga_jual * item.qty)}</span>
                        <button type="button" data-sku="${escapeHtml(item.sku)}" onclick="deleteCartItem(this.dataset.sku)" class="text-[10px] text-rose-700 hover:text-rose-900 transition" aria-label="Hapus ${escapeHtml(item.nama_barang)}"><i class="fa-solid fa-trash-can" aria-hidden="true"></i></button>
                    </div>
                </div>
            `).join('');
        }

        // ==========================================
        // PEMBAYARAN & CHECKOUT
        // ==========================================
        function togglePayMethod(method) {
            appState.payMethod = method;
            const pTunai = document.getElementById('panelTunai');
            const pQris = document.getElementById('panelQris');
            const lTunai = document.getElementById('lblTunai');
            const lQris = document.getElementById('lblQris');

            if (method === 'tunai') {
                pTunai.classList.remove('hidden');
                pQris.classList.add('hidden');
                lTunai.className = 'border-2 border-emerald-600 bg-white rounded-md p-2.5 flex items-center space-x-2.5 cursor-pointer shadow-2xs';
                lQris.className = 'border border-slate-300 bg-white rounded-md p-2.5 flex items-center space-x-2.5 cursor-pointer shadow-2xs';
            } else {
                pTunai.classList.add('hidden');
                pQris.classList.remove('hidden');
                lQris.className = 'border-2 border-emerald-600 bg-white rounded-md p-2.5 flex items-center space-x-2.5 cursor-pointer shadow-2xs';
                lTunai.className = 'border border-slate-300 bg-white rounded-md p-2.5 flex items-center space-x-2.5 cursor-pointer shadow-2xs';
            }
        }

        function calculateChange() {
            const total = sumCartTotal();
            const uang = parseInt(document.getElementById('inputTunaiDiterima').value || 0);
            const kembalian = uang - total;
            const display = document.getElementById('displayKembalian');

            if (kembalian >= 0) {
                display.innerText = formatCurrency(kembalian);
                display.className = 'font-black text-sm text-emerald-700 num-tabular';
            } else {
                display.innerText = 'Kurang ' + formatCurrency(Math.abs(kembalian));
                display.className = 'font-black text-sm text-rose-700 num-tabular';
            }
        }

        function setCashPreset(val) {
            const total = sumCartTotal();
            if (val === 'exact') {
                document.getElementById('inputTunaiDiterima').value = total;
            } else {
                document.getElementById('inputTunaiDiterima').value = val;
            }
            calculateChange();
        }

        async function executeCheckout() {
            if (appState.checkoutPending) {
                return;
            }
            if (appState.cart.length === 0) {
                renderToast('Pilih setidaknya 1 barang belanja.', 'amber');
                return;
            }
            if (appState.cart.some(item => Boolean(item.qtyDraft))) {
                renderToast('Periksa jumlah barang di keranjang terlebih dahulu.', 'amber');
                return;
            }

            const total = sumCartTotal();
            const uangDiterima = parseInt(document.getElementById('inputTunaiDiterima').value || 0);

            if (appState.payMethod === 'tunai' && uangDiterima < total) {
                renderToast('Uang tunai kurang dari total tagihan.', 'crimson');
                return;
            }

            const btn = document.getElementById('btnCheckout');
            appState.checkoutPending = true;
            btn.disabled = true;
            btn.innerHTML = `<span>Menyimpan ke Shared DB...</span>`;

            const payload = {
                kasir_nama: appState.user?.name || 'Kasir',
                metode_bayar: appState.payMethod,
                uang_diterima: appState.payMethod === 'tunai' ? uangDiterima : total,
                items: appState.cart.map(i => ({ sku: i.sku, qty: i.qty })),
            };

            try {
                const res = await requestApi('/api/v1/kasir/transaksi', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });

                if (res.ok) {
                    renderToast('Transaksi tersimpan. Stok terpotong atomik via Shared DB.', 'green');
                    openReceiptModal(res.data.data);
                    emptyCart();
                    loadPosCatalog();
                }
            } finally {
                appState.checkoutPending = false;
                btn.innerHTML = `<i class="fa-solid fa-check" aria-hidden="true"></i><span>Bayar dan Simpan Transaksi</span>`;
                updateCartTotals();
            }
        }

        // ==========================================
        // STRUK TRANSAKSI
        // ==========================================
        function openReceiptModal(trx) {
            document.getElementById('rcpNota').innerText = trx.nomor_transaksi;
            document.getElementById('rcpDate').innerText = formatDateTime(trx.tanggal_transaksi);
            document.getElementById('rcpCashier').innerText = trx.kasir_nama;
            document.getElementById('rcpGrandTotal').innerText = formatCurrency(trx.total_belanja);
            document.getElementById('rcpPayType').innerText = trx.metode_bayar;

            const rCash = document.getElementById('rcpRowCash');
            const rReturn = document.getElementById('rcpRowReturn');
            if (trx.metode_bayar === 'tunai' && trx.pembayaran) {
                rCash.classList.remove('hidden');
                rReturn.classList.remove('hidden');
                document.getElementById('rcpCashIn').innerText = formatCurrency(trx.pembayaran.uang_diterima);
                document.getElementById('rcpChange').innerText = formatCurrency(trx.pembayaran.kembalian);
            } else {
                rCash.classList.add('hidden');
                rReturn.classList.add('hidden');
            }

            const itemsWrap = document.getElementById('rcpItems');
            itemsWrap.innerHTML = (trx.items || []).map(i => `
                <div class="flex justify-between items-start">
                    <div>
                        <div class="font-bold text-slate-900">${i.nama_barang}</div>
                        <div class="text-[9px] text-slate-600">${i.qty} x ${formatCurrency(i.harga_satuan)}</div>
                    </div>
                    <div class="font-bold num-tabular text-slate-900">${formatCurrency(i.subtotal)}</div>
                </div>
            `).join('');

            document.getElementById('receiptModal').classList.remove('hidden');
        }

        function closeReceiptModal() {
            document.getElementById('receiptModal').classList.add('hidden');
        }

        // ==========================================
        // BUKU TRANSAKSI (PERIODE, PAGINASI, EKSPOR)
        // ==========================================
        function tampilkanBukuPeriode() {
            const periode = document.getElementById('bukuPeriode')?.value || 'semua';
            document.querySelectorAll('[data-buku-periode]').forEach(panel => {
                const aktif = panel.dataset.bukuPeriode === periode;
                panel.classList.toggle('hidden', !aktif);
                panel.querySelectorAll('input').forEach(inp => {
                    inp.disabled = !aktif;
                });
            });
            const errEl = document.getElementById('bukuFilterError');
            if (errEl) {
                errEl.textContent = '';
                errEl.classList.add('hidden');
            }
        }

        function buildBukuParams(fromState = false) {
            const source = fromState
                ? appState.bukuFilter
                : {
                    periode: document.getElementById('bukuPeriode')?.value || 'semua',
                    tanggal: document.getElementById('filterDate')?.value || '',
                    bulanAwal: document.getElementById('bukuBulanAwal')?.value || '',
                    bulanAkhir: document.getElementById('bukuBulanAkhir')?.value || '',
                    tahunAwal: document.getElementById('bukuTahunAwal')?.value?.trim() || '',
                    tahunAkhir: document.getElementById('bukuTahunAkhir')?.value?.trim() || '',
                    metode: document.getElementById('filterPayMethod')?.value || '',
                };

            const params = new URLSearchParams();
            const labels = [];

            if (source.periode === 'harian') {
                if (!source.tanggal) {
                    return { error: 'Pilih tanggal terlebih dahulu.' };
                }
                params.set('tanggal_awal', source.tanggal);
                params.set('tanggal_akhir', source.tanggal);
                labels.push(`Tanggal ${source.tanggal}`);
            } else if (source.periode === 'bulanan') {
                const reMonth = /^([1-9]\d{3})-(0[1-9]|1[0-2])$/;
                const mAwal = reMonth.exec(source.bulanAwal);
                const mAkhir = reMonth.exec(source.bulanAkhir);
                if (!mAwal || !mAkhir) {
                    return { error: 'Isi rentang bulan awal dan akhir dengan format YYYY-MM.' };
                }
                if (source.bulanAwal > source.bulanAkhir) {
                    return { error: 'Bulan akhir harus sama dengan atau setelah bulan awal.' };
                }
                const endYear = Number.parseInt(mAkhir[1], 10);
                const endMonth = Number.parseInt(mAkhir[2], 10);
                const lastDay = new Date(endYear, endMonth, 0).getDate();
                params.set('tanggal_awal', `${source.bulanAwal}-01`);
                params.set('tanggal_akhir', `${source.bulanAkhir}-${String(lastDay).padStart(2, '0')}`);
                labels.push(`Periode ${source.bulanAwal} s.d. ${source.bulanAkhir}`);
            } else if (source.periode === 'tahunan') {
                const yAwal = Number.parseInt(source.tahunAwal, 10);
                const yAkhir = Number.parseInt(source.tahunAkhir, 10);
                if (!/^\d{4}$/.test(source.tahunAwal) || !/^\d{4}$/.test(source.tahunAkhir) || yAwal < 1000 || yAkhir < 1000) {
                    return { error: 'Isi rentang tahun awal dan akhir dengan 4 digit angka.' };
                }
                if (yAwal > yAkhir) {
                    return { error: 'Tahun akhir harus sama dengan atau setelah tahun awal.' };
                }
                params.set('tanggal_awal', `${source.tahunAwal}-01-01`);
                params.set('tanggal_akhir', `${source.tahunAkhir}-12-31`);
                labels.push(`Tahun ${source.tahunAwal} s.d. ${source.tahunAkhir}`);
            } else {
                labels.push('Semua tanggal');
            }

            if (source.metode) {
                params.set('metode_bayar', source.metode);
                labels.push(source.metode === 'qris' ? 'QRIS' : 'Tunai');
            }

            return {
                source,
                params,
                label: `Periode aktif · ${labels.join(' · ')}`,
                error: null,
            };
        }

        function setBukuFilterError(msg) {
            const el = document.getElementById('bukuFilterError');
            if (!el) return;
            el.textContent = msg || '';
            el.classList.toggle('hidden', !msg);
        }

        function terapkanBukuFilter(e) {
            e.preventDefault();
            const built = buildBukuParams(false);
            if (built.error) {
                setBukuFilterError(built.error);
                return;
            }
            setBukuFilterError('');
            appState.bukuFilter = built.source;
            appState.bukuPage = 1;
            loadBukuData();
        }

        function gantiHalamanBuku(delta) {
            const next = appState.bukuPage + delta;
            if (next < 1 || next > appState.bukuLastPage) return;
            appState.bukuPage = next;
            loadBukuData();
        }

        async function loadBukuData(requestOptions = {}) {
            const built = buildBukuParams(true);
            if (built.error) {
                setBukuFilterError(built.error);
                return;
            }
            const params = new URLSearchParams(built.params);
            params.set('page', String(appState.bukuPage));

            const res = await requestApi(`/api/v1/kasir/transaksi?${params.toString()}`, requestOptions);
            if (res.ok) {
                const paginator = res.data.data;
                const list = Array.isArray(paginator?.data)
                    ? paginator.data
                    : (Array.isArray(paginator) ? paginator : []);
                const total = Number(paginator?.total ?? list.length);
                const currentPage = Number(paginator?.current_page ?? 1);
                const lastPage = Number(paginator?.last_page ?? 1);
                const totalOmzet = Number(
                    res.data?.ringkasan?.total_omzet
                    ?? list.reduce((acc, t) => acc + parseInt(t.total_belanja || 0, 10), 0)
                );

                appState.bukuPage = currentPage;
                appState.bukuLastPage = lastPage;
                appState.bukuTotal = total;

                const aktifEl = document.getElementById('bukuFilterAktif');
                if (aktifEl) aktifEl.textContent = built.label;

                renderBukuTable(list, { total, currentPage, lastPage, totalOmzet });
            }
        }

        function clearBukuFilter() {
            if (document.getElementById('bukuPeriode')) document.getElementById('bukuPeriode').value = 'semua';
            if (document.getElementById('filterDate')) document.getElementById('filterDate').value = '';
            if (document.getElementById('bukuBulanAwal')) document.getElementById('bukuBulanAwal').value = '';
            if (document.getElementById('bukuBulanAkhir')) document.getElementById('bukuBulanAkhir').value = '';
            if (document.getElementById('bukuTahunAwal')) document.getElementById('bukuTahunAwal').value = '';
            if (document.getElementById('bukuTahunAkhir')) document.getElementById('bukuTahunAkhir').value = '';
            if (document.getElementById('filterPayMethod')) document.getElementById('filterPayMethod').value = '';
            tampilkanBukuPeriode();
            appState.bukuFilter = {
                periode: 'semua',
                tanggal: '',
                bulanAwal: '',
                bulanAkhir: '',
                tahunAwal: '',
                tahunAkhir: '',
                metode: '',
            };
            appState.bukuPage = 1;
            loadBukuData();
        }

        function renderBukuTable(list, meta = {}) {
            const tbody = document.getElementById('bukuTableBody');
            const empty = document.getElementById('bukuEmptyAlert');
            const pagination = document.getElementById('bukuPagination');
            const exportBtn = document.getElementById('bukuExport');

            const total = Number(meta.total ?? list.length);
            const totalOmzet = Number(
                meta.totalOmzet
                ?? list.reduce((acc, t) => acc + parseInt(t.total_belanja || 0, 10), 0)
            );
            const currentPage = Number(meta.currentPage ?? 1);
            const lastPage = Number(meta.lastPage ?? 1);

            document.getElementById('statCountTrx').innerText = total;
            document.getElementById('statOmsetTrx').innerText = formatCurrency(totalOmzet);

            if (exportBtn) {
                exportBtn.disabled = total === 0 || appState.bukuExporting;
            }

            if (pagination) {
                pagination.classList.toggle('hidden', lastPage <= 1);
                const pageInfo = document.getElementById('bukuPageInfo');
                if (pageInfo) pageInfo.textContent = `Halaman ${currentPage} dari ${lastPage} (${total} transaksi)`;
                const prevBtn = document.getElementById('bukuPrev');
                const nextBtn = document.getElementById('bukuNext');
                if (prevBtn) prevBtn.disabled = currentPage <= 1;
                if (nextBtn) nextBtn.disabled = currentPage >= lastPage;
            }

            if (list.length === 0) {
                tbody.innerHTML = '';
                empty.classList.remove('hidden');
                return;
            }
            empty.classList.add('hidden');

            tbody.innerHTML = list.map(trx => `
                <tr class="hover:bg-slate-50 transition">
                    <td class="p-3 pl-4 font-mono font-bold text-slate-900">${escapeHtml(trx.nomor_transaksi)}</td>
                    <td class="p-3 text-slate-600">${escapeHtml(formatDateTime(trx.tanggal_transaksi))}</td>
                    <td class="p-3 font-semibold text-slate-800">${escapeHtml(trx.kasir_nama)}</td>
                    <td class="p-3 text-right font-black text-emerald-700 num-tabular">${formatCurrency(trx.total_belanja)}</td>
                    <td class="p-3 text-center">
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase ${trx.metode_bayar === 'qris' ? 'bg-sky-100 text-sky-900 border border-sky-300' : 'bg-emerald-100 text-emerald-900 border border-emerald-300'}">
                            ${escapeHtml(trx.metode_bayar)}
                        </span>
                    </td>
                    <td class="p-3 text-center">
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-slate-100 text-slate-700">
                            ${escapeHtml(trx.status_bayar || 'lunas')}
                        </span>
                    </td>
                    <td class="p-3 pr-4 text-center">
                        <button onclick="showDetailTrx('${escapeHtml(trx.nomor_transaksi)}')" class="px-3 py-1 bg-slate-100 hover:bg-slate-200 text-slate-800 rounded font-bold text-[11px] border border-slate-300 transition">
                            Lihat Nota
                        </button>
                    </td>
                </tr>
            `).join('');
        }

        async function eksporBukuTransaksi() {
            if (appState.bukuExporting) return;
            const built = buildBukuParams(true);
            if (built.error) {
                setBukuFilterError(built.error);
                return;
            }

            const exportBtn = document.getElementById('bukuExport');
            appState.bukuExporting = true;
            if (exportBtn) exportBtn.disabled = true;

            try {
                const res = await requestApi(`/api/v1/kasir/transaksi/ekspor?${built.params.toString()}`, {
                    download: true,
                });
                if (res.ok && res.data instanceof Blob) {
                    const url = URL.createObjectURL(res.data);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = 'buku-transaksi.xlsx';
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    URL.revokeObjectURL(url);
                    renderToast('File buku-transaksi.xlsx berhasil diunduh.', 'green');
                }
            } finally {
                appState.bukuExporting = false;
                if (exportBtn) {
                    exportBtn.disabled = appState.bukuTotal === 0;
                }
            }
        }

        async function showDetailTrx(nomor) {
            const res = await requestApi(`/api/v1/kasir/transaksi/${nomor}`);
            if (!res.ok) return;

            const t = res.data.data;
            document.getElementById('dtlTrxNo').innerText = t.nomor_transaksi;
            document.getElementById('dtlCashier').innerText = t.kasir_nama;
            document.getElementById('dtlTime').innerText = formatDateTime(t.tanggal_transaksi);
            document.getElementById('dtlMethod').innerText = t.metode_bayar;
            document.getElementById('dtlTotalAmount').innerText = formatCurrency(t.total_belanja);

            const tbody = document.getElementById('dtlItemsBody');
            tbody.innerHTML = (t.items || []).map(i => `
                <tr>
                    <td class="p-2.5 font-semibold text-slate-900">${i.nama_barang} <span class="text-[10px] text-slate-400 block font-mono">${i.sku}</span></td>
                    <td class="p-2.5 text-center font-bold num-tabular text-slate-800">${i.qty}</td>
                    <td class="p-2.5 text-right num-tabular text-slate-700">${formatCurrency(i.harga_satuan)}</td>
                    <td class="p-2.5 text-right font-bold text-emerald-700 num-tabular">${formatCurrency(i.subtotal)}</td>
                </tr>
            `).join('');

            document.getElementById('detailTrxModal').classList.remove('hidden');
        }

        function closeDetailTrxModal() {
            document.getElementById('detailTrxModal').classList.add('hidden');
        }

        // ==========================================
        // KELOLA INVENTORI (ADMIN ONLY)
        // ==========================================
        async function loadInventoriData(requestOptions = {}) {
            const res = await requestApi('/api/v1/barang?per_page=100', requestOptions);
            if (res.ok) {
                const list = res.data.data?.data || res.data.data || [];
                renderInventoriTable(list);
            }
        }

        function renderInventoriTable(list) {
            const tbody = document.getElementById('inventoriTableBody');
            tbody.innerHTML = list.map(item => `
                <tr class="hover:bg-slate-50 transition">
                    <td class="p-3 pl-4 font-mono font-bold text-slate-500">${item.sku}</td>
                    <td class="p-3 font-bold text-slate-900">${item.nama_barang}</td>
                    <td class="p-3 text-slate-600">${escapeHtml(getCategoryLabel(item.kategori))}</td>
                    <td class="p-3 text-center font-black num-tabular ${item.stok <= 5 ? 'text-rose-700' : 'text-emerald-700'}">
                        ${item.stok} ${item.satuan || ''}
                    </td>
                    <td class="p-3 text-right text-slate-600 num-tabular">${formatCurrency(item.harga_beli)}</td>
                    <td class="p-3 text-right font-bold text-slate-900 num-tabular">${formatCurrency(item.harga_jual)}</td>
                    <td class="p-3 pr-4 text-center">
                        <div class="flex items-center justify-center space-x-1.5">
                            <button onclick="showRestockModal('${item.sku}', '${item.nama_barang}')" class="px-2.5 py-1 bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 rounded font-bold text-[10px] transition" title="Tambah pasokan barang">
                                + Restock
                            </button>
                            <button onclick="showKurangStokModal('${item.sku}', '${item.nama_barang}', ${item.stok})" class="px-2.5 py-1 bg-rose-50 hover:bg-rose-100 text-rose-900 border border-rose-300 rounded font-bold text-[10px] transition" title="Kurangi stok karena kadaluarsa atau rusak">
                                - Kurangi (Kadaluarsa)
                            </button>
                            <button onclick="showHapusBarangModal('${item.sku}', '${item.nama_barang}')" class="px-2.5 py-1 bg-slate-100 hover:bg-rose-50 text-slate-700 hover:text-rose-900 border border-slate-300 hover:border-rose-300 rounded font-bold text-[10px] transition" title="Hapus dari master katalog">
                                <i class="fa-solid fa-trash-can" aria-hidden="true"></i> Hapus
                            </button>
                        </div>
                    </td>
                </tr>
            `).join('');
        }

        // Restock Modal
        function showRestockModal(sku, name) {
            appState.targetRestockSku = sku;
            document.getElementById('rstItemName').innerText = name;
            document.getElementById('rstItemSku').innerText = sku;
            document.getElementById('restockModal').classList.remove('hidden');
        }

        function closeRestockModal() {
            document.getElementById('restockModal').classList.add('hidden');
        }

        async function submitRestockItem() {
            const sku = appState.targetRestockSku;
            const jumlah = parseInt(document.getElementById('rstInputQty').value || 1);

            const res = await requestApi(`/api/v1/barang/${sku}/restock`, {
                method: 'PATCH',
                body: JSON.stringify({ jumlah }),
            });

            if (res.ok) {
                renderToast(`Stok ${sku} berhasil ditambah +${jumlah} unit.`, 'green');
                closeRestockModal();
                loadInventoriData();
                loadPosCatalog();
            }
        }

        // Kurangi Stok (Kadaluarsa/Rusak) Modal
        function showKurangStokModal(sku, name, stock) {
            appState.targetKurangSku = sku;
            document.getElementById('ksItemName').innerText = name;
            document.getElementById('ksItemSku').innerText = sku;
            document.getElementById('ksCurrentStock').innerText = stock;
            document.getElementById('ksInputQty').value = 1;
            document.getElementById('ksInputQty').max = stock;
            document.getElementById('kurangStokModal').classList.remove('hidden');
        }

        function closeKurangStokModal() {
            document.getElementById('kurangStokModal').classList.add('hidden');
        }

        async function submitKurangiStok() {
            const sku = appState.targetKurangSku;
            const jumlah = parseInt(document.getElementById('ksInputQty').value || 1);
            const alasan = document.getElementById('ksInputReason').value;

            const res = await requestApi(`/api/v1/barang/${sku}/kurangi-stok`, {
                method: 'PATCH',
                body: JSON.stringify({ jumlah, alasan }),
            });

            if (res.ok) {
                renderToast(`Stok ${sku} dikurangi -${jumlah} unit (${alasan}).`, 'crimson');
                closeKurangStokModal();
                loadInventoriData();
                loadPosCatalog();
            }
        }

        // Hapus Barang Modal
        function showHapusBarangModal(sku, name) {
            appState.targetHapusSku = sku;
            document.getElementById('hbItemName').innerText = name;
            document.getElementById('hbItemSku').innerText = sku;
            document.getElementById('hapusBarangModal').classList.remove('hidden');
        }

        function closeHapusBarangModal() {
            document.getElementById('hapusBarangModal').classList.add('hidden');
        }

        async function submitHapusBarang() {
            const sku = appState.targetHapusSku;

            const res = await requestApi(`/api/v1/barang/${sku}`, {
                method: 'DELETE',
            });

            if (res.ok) {
                renderToast(`Barang ${sku} berhasil dihapus dari master katalog.`, 'dark');
                closeHapusBarangModal();
                loadInventoriData();
                loadPosCatalog();
            }
        }

        // Tambah Barang Baru
        function escapeHtml(text) {
            return String(text ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function getCategoryLabel(slug) {
            const normalized = String(slug || 'sembako').trim().toLowerCase();
            const found = appState.categories.find(c => String(c.slug).toLowerCase() === normalized);
            if (found) {
                return found.nama;
            }
            return normalized ? normalized.replace(/-/g, ' ').replace(/\b\w/g, ch => ch.toUpperCase()) : 'Sembako';
        }

        async function loadCategories(options = {}) {
            const res = await requestApi('/api/v1/kategori', { silent: Boolean(options.silent) });
            if (res.ok) {
                appState.categories = Array.isArray(res.data?.data) ? res.data.data : [];
                renderCategoryUI();
                if (appState.activeTab === 'pos' && appState.catalog.length > 0) {
                    renderPosGrid();
                }
            }
        }

        function renderCategoryUI() {
            const pills = document.getElementById('posCatPills');
            if (pills) {
                if (
                    appState.filterCategory &&
                    !appState.categories.some(c => c.slug === appState.filterCategory)
                ) {
                    appState.filterCategory = '';
                }

                const items = [{ slug: '', nama: 'Semua' }, ...appState.categories];
                pills.innerHTML = items.map(cat => {
                    const active = appState.filterCategory === cat.slug;
                    const cls = active
                        ? 'cat-filter-btn px-3 py-1.5 text-xs font-bold rounded bg-slate-900 text-white transition shrink-0'
                        : 'cat-filter-btn px-3 py-1.5 text-xs font-semibold rounded bg-slate-100 text-slate-700 hover:bg-slate-200 transition shrink-0';
                    const safeSlug = escapeHtml(cat.slug);
                    return `<button type="button" onclick="setProductCategory('${safeSlug}')" class="${cls}" data-cat="${safeSlug}">${escapeHtml(cat.nama)}</button>`;
                }).join('');
            }

            const selectEl = document.getElementById('tbCatInput');
            if (selectEl) {
                const previousVal = selectEl.value;
                const list = appState.categories.length > 0
                    ? appState.categories
                    : [{ slug: 'sembako', nama: 'Sembako' }];

                selectEl.innerHTML = list.map(cat =>
                    `<option value="${escapeHtml(cat.slug)}">${escapeHtml(cat.nama)}</option>`
                ).join('') + `<option value="__baru__">+ Tambah Kategori Baru...</option>`;

                if (previousVal && [...selectEl.options].some(o => o.value === previousVal)) {
                    selectEl.value = previousVal;
                }
            }

            const listBody = document.getElementById('kategoriListBody');
            if (listBody) {
                if (appState.categories.length === 0) {
                    listBody.innerHTML = '<div class="p-3 text-center text-slate-500">Belum ada kategori terdaftar.</div>';
                } else {
                    listBody.innerHTML = appState.categories.map(cat => {
                        const used = Number(cat.jumlah_barang || 0) > 0;
                        const safeSlug = escapeHtml(cat.slug);
                        const safeName = escapeHtml(cat.nama);
                        const deleteBtn = used
                            ? `<span class="text-[10px] text-slate-400 italic" title="Masih digunakan barang">Terpakai</span>`
                            : `<button type="button" onclick="hapusKategori('${safeSlug}', '${safeName}')" class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-800 border border-rose-200 rounded font-bold text-[10px] transition">Hapus</button>`;
                        return `
                            <div class="p-2.5 flex items-center justify-between gap-2 hover:bg-slate-50">
                                <div>
                                    <span class="font-bold text-slate-900">${safeName}</span>
                                    <span class="text-[10px] text-slate-400 font-mono ml-1.5">(${safeSlug})</span>
                                    <span class="block text-[10px] text-slate-500">${cat.jumlah_barang || 0} barang</span>
                                </div>
                                ${deleteBtn}
                            </div>
                        `;
                    }).join('');
                }
            }
        }

        function showKelolaKategoriModal() {
            loadCategories({ silent: true });
            document.getElementById('kelolaKategoriModal').classList.remove('hidden');
            setTimeout(() => document.getElementById('katNamaInput')?.focus(), 50);
        }

        function closeKelolaKategoriModal() {
            document.getElementById('kelolaKategoriModal').classList.add('hidden');
        }

        async function handleFormTambahKategoriSubmit(e) {
            e.preventDefault();
            const input = document.getElementById('katNamaInput');
            const nama = input.value.trim();
            if (!nama) {
                return;
            }

            const res = await requestApi('/api/v1/kategori', {
                method: 'POST',
                body: JSON.stringify({ nama }),
            });

            if (res.ok) {
                input.value = '';
                renderToast(`Kategori "${res.data?.data?.nama || nama}" berhasil ditambahkan.`, 'green');
                await loadCategories({ silent: true });
            }
        }

        async function hapusKategori(slug, nama) {
            const res = await requestApi(`/api/v1/kategori/${encodeURIComponent(slug)}`, {
                method: 'DELETE',
            });

            if (res.ok) {
                renderToast(`Kategori "${nama}" berhasil dihapus.`, 'green');
                await loadCategories({ silent: true });
            }
        }

        function handleTbCategoryChange(val) {
            const wrapper = document.getElementById('tbNewCatWrapper');
            const newInput = document.getElementById('tbNewCatInput');
            if (!wrapper || !newInput) {
                return;
            }
            if (val === '__baru__') {
                wrapper.classList.remove('hidden');
                newInput.required = true;
                newInput.focus();
            } else {
                wrapper.classList.add('hidden');
                newInput.required = false;
                newInput.value = '';
            }
        }

        function showModalTambahBarang() {
            loadCategories({ silent: true });
            handleTbCategoryChange(document.getElementById('tbCatInput')?.value || '');
            document.getElementById('tambahBarangModal').classList.remove('hidden');
        }

        function closeTambahBarangModal() {
            document.getElementById('tambahBarangModal').classList.add('hidden');
            handleTbCategoryChange('');
        }

        async function handleFormTambahBarangSubmit(e) {
            e.preventDefault();
            const selectedCat = document.getElementById('tbCatInput').value;
            const kategoriVal = selectedCat === '__baru__'
                ? document.getElementById('tbNewCatInput').value.trim()
                : selectedCat;

            if (!kategoriVal) {
                renderToast('Nama kategori baru wajib diisi.', 'amber');
                return;
            }

            const payload = {
                sku: document.getElementById('tbSkuInput').value,
                nama_barang: document.getElementById('tbNameInput').value,
                kategori: kategoriVal,
                satuan: document.getElementById('tbUnitInput').value,
                stok: parseInt(document.getElementById('tbStockInput').value),
                harga_beli: parseInt(document.getElementById('tbBuyPriceInput').value),
                harga_jual: parseInt(document.getElementById('tbSellPriceInput').value),
            };

            const res = await requestApi('/api/v1/barang', {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            if (res.ok) {
                renderToast('Barang baru berhasil terdaftar di master.', 'green');
                document.getElementById('formTambahBarang').reset();
                closeTambahBarangModal();
                await loadCategories({ silent: true });
                loadInventoriData();
                loadPosCatalog();
            }
        }

        // ==========================================
        // ALAT BANTU DEMO CHECKPOINT 2 (UJI 401 & 403)
        // ==========================================
        async function runTest401() {
            renderToast('Menguji request tanpa Bearer Token ke endpoint terlindungi...', 'dark');
            await requestApi('/api/v1/barang', { skipToken: true, isTest: true });
        }

        async function runTest403() {
            renderToast('Menguji kasir memanggil endpoint restock admin...', 'amber');
            const sku = appState.catalog[0]?.sku || 'BRS-PREM-5KG';
            await requestApi(`/api/v1/barang/${sku}/restock`, {
                method: 'PATCH',
                body: JSON.stringify({ jumlah: 10 }),
                isTest: true,
            });
        }

        function showEvalModal(title, msg, json, theme = 'crimson') {
            const modal = document.getElementById('evalModal');
            const header = document.getElementById('evalModalHeader');
            const icon = document.getElementById('evalModalIcon');

            document.getElementById('evalModalTitle').innerText = title;
            document.getElementById('evalModalMessage').innerText = msg;
            document.getElementById('evalModalJson').innerText = JSON.stringify(json, null, 2);

            if (theme === 'crimson') {
                header.className = 'p-3.5 bg-rose-700 text-white flex justify-between items-center';
                icon.className = 'fa-solid fa-triangle-exclamation text-base';
            } else if (theme === 'amber') {
                header.className = 'p-3.5 bg-amber-700 text-white flex justify-between items-center';
                icon.className = 'fa-solid fa-user-lock text-base';
            } else {
                header.className = 'p-3.5 bg-slate-900 text-white flex justify-between items-center';
                icon.className = 'fa-solid fa-circle-info text-base';
            }

            modal.classList.remove('hidden');
        }

        function closeEvalModal() {
            document.getElementById('evalModal').classList.add('hidden');
        }

        // Toast Helper
        function renderToast(msg, type = 'green') {
            const container = document.getElementById('toastArea');
            const toast = document.createElement('div');
            toast.className = `p-3 rounded-md border text-xs font-bold pointer-events-auto shadow-md transition-all duration-200 flex items-center space-x-2 ${
                type === 'green' ? 'bg-emerald-800 text-white border-emerald-900' :
                type === 'crimson' ? 'bg-rose-900 text-white border-rose-950' :
                type === 'amber' ? 'bg-amber-800 text-white border-amber-950' :
                'bg-slate-900 text-white border-slate-950'
            }`;
            toast.innerHTML = `<span>${msg}</span>`;
            container.appendChild(toast);
            setTimeout(() => {
                toast.remove();
            }, 3500);
        }

        // Sinkronisasi otomatis ringan setiap 8 detik agar perubahan stok dari Bot WA langsung terlihat di Web
        setInterval(() => {
            if (!appState.token || document.visibilityState !== 'visible') {
                return;
            }
            if (document.querySelector('[role="dialog"]:not(.hidden), dialog[open]')) {
                return;
            }
            if (appState.activeTab === 'pos') {
                loadCategories({ silent: true });
                loadPosCatalog({ silent: true });
            } else if (appState.activeTab === 'inventori') {
                loadCategories({ silent: true });
                loadInventoriData({ silent: true });
            } else if (appState.activeTab === 'buku') {
                loadBukuData({ silent: true });
            }
        }, 8000);
    </script>
    <script src="{{ asset('pengadaan.js') }}?v={{ filemtime(public_path('pengadaan.js')) }}" defer></script>
</body>
</html>
