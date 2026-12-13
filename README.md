# Sistem Terintegrasi Warung Ibu Beti

**Mata Kuliah:** Integrasi Sistem dan Komputasi Awan (25IF1504)  
**Institusi:** STMIK Bandung  
**Kelompok:** Intel  

### Anggota Kelompok & Pembagian Tugas
1. **Jacky Firmansah** (`1224010`) - Ketua Tim, Bot WhatsApp Asinkron (RabbitMQ), Microservice Baileys, Auto-Welcome & Test Automation
2. **Arya Kusuma Dinata** (`1224005`) - Infrastruktur Docker Sail, Health Check API & Master Katalog Inventori
3. **Mochamad Aldi Ardiansyah** (`1224020`) - Kontrak OpenAPI 3.1 (Stoplight Spectral), Modul Pengadaan Supplier & Utang Dagang
4. **Andhi Yudha Permana** (`1224017`) - Kasir POS Toko Fisik (Shared Database ACID) & Penanganan Galat RFC 9457

---

## Ringkasan Fitur & Panduan Cepat Evaluasi (Untuk Dosen)

Setelah proyek dijalankan (`http://localhost:8090`), penguji dapat langsung masuk memakai tombol **Akun Demo 1-Klik** (`kasir@warungbeti.com` atau `admin@warungbeti.com`, kata sandi `password123`) tanpa konfigurasi tambahan:

- **Web Aplikasi Utama:** `http://localhost:8090` (Kasir POS, Buku Transaksi, Inventori + Kategori, Pengadaan, dan Tombol Uji 401/403)
- **Swagger UI (Kontrak OpenAPI 3.1):** `http://localhost:8083`
- **RabbitMQ Management Dashboard:** `http://localhost:15676` (user `beti`, password `rahasia123`)

| Modul / Kanal | Peran | Fitur Utama yang Dapat Diuji |
| :--- | :--- | :--- |
| **Kasir POS** | Kasir & Admin | Filter kategori dinamis & pencarian SKU, input jumlah barang manual di keranjang (validasi batas stok real-time + tombol `-`/`+`), pembayaran Tunai (preset nominal & kembalian otomatis) / QRIS simulasi, cetak struk thermal, serta pemotongan stok atomik (`lockForUpdate`). |
| **Buku Transaksi** | Kasir & Admin | Ringkasan total transaksi & omset seluruh halaman, filter periode (`Semua tanggal`, `Satu tanggal`, `Rentang bulan`, `Rentang tahun` zona WIB) & metode bayar, paginasi, rincian nota, serta tombol **Unduh Excel (`.xlsx`)** (`GET /api/v1/kasir/transaksi/ekspor`). |
| **Kelola Inventori & Kategori** | Khusus Admin | Restock, kurangi stok kadaluarsa/rusak, tambah/hapus master barang, serta modal **Kelola Kategori Dinamis** (tambah/hapus kategori yang otomatis sinkron ke POS dan Bot WA). |
| **Pengadaan Web** | Khusus Admin | Tambah pemasok (termasuk limit kredit), buat draft PO multi-item, konfirmasi PO (validasi limit kredit), catat penerimaan barang parsial maupun lengkap, serta pantau riwayat penerimaan & sisa utang tempo. |
| **Keamanan & Uji RFC 9457** | Toolbar Atas | Tombol **Uji Error 401** (request tanpa token) dan **Uji Error 403** (Kasir memanggil endpoint Admin) yang langsung menampilkan respons JSON resmi berformat RFC 9457 Problem Details. |
| **Bot WhatsApp (`wa-bot/index.js`)** | Pelanggan & Admin | Sambutan otomatis chat pertama, `menu`, `kategori`, `menu <kategori>`, `stok`, `PESAN#...`, perintah Admin (`OFFLINE#`, `RESTOCK#`, `KURANGI#`, `YA`/`ACC`, `TOLAK` auto-hide), serta pembatalan otomatis pesanan `pending` saat stok habis di toko fisik. |

---

## Berkas Penting di Repositori

1. **Antarmuka Web Terpadu (Single Page App):** [`resources/views/app.blade.php`](./resources/views/app.blade.php), [`resources/views/pengadaan.blade.php`](./resources/views/pengadaan.blade.php), dan [`public/pengadaan.js`](./public/pengadaan.js)  
   Layanan Login & RBAC, Kasir POS (input jumlah manual & filter kategori dinamis), Buku Transaksi (filter harian/bulanan/tahunan WIB, paginasi & Unduh Excel `.xlsx`), Kelola Inventori & Kategori Dinamis, Tab Pengadaan Web (Supplier, PO, Penerimaan Parsial/Lengkap, Utang Tempo), Toolbar Uji 401/403, serta sinkronisasi latar belakang setiap 8 detik.
2. **Microservice Bot WhatsApp (Baileys Node.js):** [`wa-bot/index.js`](./wa-bot/index.js)  
   Bot WhatsApp multi-device tersinkronisasi 1:1 dengan database Web menggunakan Sanctum Bearer Token, sambutan otomatis untuk pelanggan baru, perintah Admin (`RESTOCK#`, `KURANGI#`, `OFFLINE#`, `YA`/`ACC`, `TOLAK` dengan auto-hide & alasan), serta *polling* otomatis untuk menolak pesanan WA `pending` ketika stok habis dibeli lewat Kasir Web / Kelola Stok.
3. **Kontrak API (OpenAPI 3.1):** [`openapi.yaml`](./openapi.yaml) (774 baris, OpenAPI 3.1.0, lolos Spectral lint 0 warning/error) & Rute Aktif Laravel: [`routes/api.php`](./routes/api.php)
4. **Kontrak Event Asinkron RabbitMQ:** [`KONTRAK_EVENT.md`](./KONTRAK_EVENT.md)
5. **Pengujian Otomatis (PHPUnit):** [`tests/Feature/`](./tests/Feature/) (44 test case, 213 assertions)

> Catatan: File presentasi (`.pptx`), dokumen/laporan hasil generate (`.pdf`/`.docx`), skrip generator (`.py`), catatan demo (`LANGKAH_DEMO_*.txt`), folder `wa-bot/node_modules/`, dan sesi login WhatsApp pribadi (`wa-bot/auth_info_baileys/`) sengaja dikecualikan di `.gitignore` agar repositori tetap bersih dan aman.

---

## 1. Ringkasan Arsitektur & Gaya Integrasi

Sistem mengintegrasikan operasional toko fisik, pemesanan WhatsApp daring, hingga kulakan supplier menggunakan satu basis data produk (`barang`) dan 3 gaya integrasi:

1. **Shared Database (Kasir POS & Kelola Stok Admin):** Pemotongan dan pembaruan stok berjalan *real-time* di tabel `barang` menggunakan transaksi database atomik (`DB::transaction`) dan *Pessimistic Row-Locking* (`lockForUpdate()`) agar stok tidak minus saat transaksi bersamaan.
2. **Messaging Asinkron via RabbitMQ (Bot WhatsApp <-> Inventori):** Pesanan WhatsApp (`POST /api/v1/wa/pesanan`) merespons cepat dengan `202 Accepted` sambil menulis ke tabel `outbox_kirim` (**Transactional Outbox Pattern**), lalu diteruskan oleh worker publisher/consumer melalui topic exchange `warung.pengadaan.events` dan Dead-Letter Queue (`pengadaan.audit.dlq`).
3. **REST API Terautentikasi (Sanctum Bearer Token & RBAC):** Seluruh endpoint operasional dan admin diamankan dengan **Laravel Sanctum** serta middleware `EnsureUserHasRole`, mengembalikan JSON terstruktur berbasis **RFC 9457 Problem Details** saat terjadi error `401`, `403`, atau `422`.

---

## 2. Diagram Arsitektur Sistem

```mermaid
flowchart TB
    subgraph Klien ["1. Kanal Pengguna & Kasir"]
        PelangganToko["Pelanggan Toko Fisik"]
        PelangganWA["Pelanggan WhatsApp (Pribadi / Grup)"]
        AdminWA["Admin Toko (HP WhatsApp Pribadi)"]
        Kasir["Petugas Kasir / Admin Web"]
    end

    subgraph CoreService ["2. Layanan Inti Aplikasi & Microservice"]
        direction TB
        WebUI["Web SPA (app & pengadaan)<br/>Auto-Sync 8 Detik"]
        APILaravel["Backend Laravel REST API<br/>(Sanctum Auth + RBAC)"]
        WABot["Microservice Bot WhatsApp<br/>(wa-bot/index.js Baileys)"]
        OutboxWorker["Outbox Publisher Worker<br/>(pengadaan:kirim-outbox)"]
        WAWorker["Worker Konsumen WhatsApp<br/>(wa:proses-pesanan)"]
    end

    subgraph DataStore ["3. Shared Database MySQL (Port 3309)"]
        direction TB
        TBarang[("Tabel kategori & barang<br/>(Katalog & Stok Tunggal)")]
        TKasir[("Tabel transaksi_kasir & pembayaran")]
        TWa[("Tabel pesanan_wa & item_pesanan_wa")]
        TOutbox[("Tabel outbox_kirim")]
        TPo[("Tabel supplier, PO, penerimaan, hutang")]
    end

    subgraph Broker ["4. Message Broker RabbitMQ (Port 5676 / 15676)"]
        direction TB
        TopicEx[["Topic Exchange:<br/>warung.pengadaan.events"]]
        QWA[("Queue: wa.pesanan-antrean")]
        QGudang[("Queue: gudang.masuk")]
        QHutang[("Queue: keuangan.buku-hutang")]
        ExDLX[["Fanout DLX: warung.pengadaan.dlx"]]
        QDLQ[("DLQ: pengadaan.audit.dlq")]
    end

    PelangganToko -->|"Belanja Langsung"| Kasir
    Kasir -->|"Login, Checkout & Kelola Stok"| WebUI
    WebUI -->|"Bearer Token API"| APILaravel
    APILaravel -->|"lockForUpdate & ubah stok"| TBarang
    APILaravel -->|"Simpan Nota"| TKasir
    APILaravel -->|"PO & Penerimaan"| TPo

    PelangganWA -->|"Chat WA"| WABot
    WABot -->|"Auto-Login Bearer & Fetch Katalog"| APILaravel
    WABot -->|"POST /wa/pesanan (202)"| APILaravel
    WABot -->|"Notifikasi Pesanan Baru"| AdminWA
    AdminWA -->|"YA / TOLAK / OFFLINE / RESTOCK / KURANGI"| WABot
    APILaravel -->|"Simpan Pending & Outbox"| TWa
    APILaravel -->|"Outbox Events"| TOutbox
    TOutbox -.->|"Publish Pending"| OutboxWorker
    OutboxWorker -->|"wa.pesanan.* / pengadaan.*"| TopicEx
    TopicEx --> QWA
    TopicEx --> QGudang
    TopicEx --> QHutang
    QWA --> WAWorker
    QWA -.->|"Gagal Olah"| ExDLX
    ExDLX --> QDLQ
```

---

## 3. Komponen Layanan & Pemetaan Port Docker

Konfigurasi default berada di `.env.example` dan `compose.yaml`:

| Layanan | Kontainer | Port Host | Keterangan |
| :--- | :--- | :--- | :--- |
| **Laravel API & Web UI** | `warung_ibu_beti-laravel.test-1` | `8090` | Halaman web utama `http://localhost:8090` dan REST API `/api/v1/*` |
| **MySQL 8.4** | `warung_ibu_beti-mysql-1` | `3309` | Database utama bersama (`warung_beti`, user `sail`, pass `password`) |
| **RabbitMQ 4.3** | `warung_ibu_beti-rabbitmq-1` | `5676` | Broker AMQP (user `beti`, pass `rahasia123` sesuai `.env.example`) |
| **RabbitMQ Management** | `warung_ibu_beti-rabbitmq-1` | `15676` | Dashboard RabbitMQ `http://localhost:15676` |
| **Swagger UI** | `warung_ibu_beti-swagger-ui-1` | `8083` | Visualisasi kontrak OpenAPI 3.1 di `http://localhost:8083` |
| **Bot WhatsApp** | `wa-bot/` (Node.js di container/host) | CLI | Layanan Baileys multi-device (scan QR via HP) |

---

## 4. Panduan Menjalankan Proyek (Dari Clone Sampai Jalan)

### Persyaratan Sistem
- WSL 2 (Ubuntu) dan Docker Desktop aktif

### Langkah 1: Clone & Siapkan `.env`
```bash
git clone https://github.com/jackalwyssad/warung_ibu_beti.git
cd warung_ibu_beti
cp .env.example .env
```

### Langkah 2: Jalankan Container & Install Dependency PHP (Jika Baru Clone)
```bash
# Jika vendor/ belum ada di folder hasil clone, pasang dependency Composer dulu lewat image Sail:
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html laravelsail/php85-composer:latest composer install --ignore-platform-reqs

# Nyalakan container Sail (Laravel API, MySQL, RabbitMQ, Swagger UI)
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
```

### Langkah 3: Migrasi & Isi Data Awal (`DatabaseSeeder`)
```bash
./vendor/bin/sail artisan migrate:fresh --seed
```
Seeder otomatis membuat:
- **2 Akun Uji Demo (password: `password123`):**
  - Admin (`role: admin`): `admin@warungbeti.com`
  - Kasir (`role: kasir`): `kasir@warungbeti.com`
- **4 Kategori Awal:** `Sembako`, `Makanan`, `Minuman`, dan `Bumbu Dapur` (dapat ditambah/dihapus lewat Web Admin).
- **6 Barang Sembako Awal:** `BRS-PREM-5KG` (50 karung), `MYK-GRG-2L` (40 pouch), `GLA-PSR-1KG` (60 kg), `TLR-AYM-1KG` (35 kg), `TRG-SG3-1KG` (45 kg), `MIE-INS-GRG` (120 bungkus).
- **2 Transaksi Kasir Awal** agar tab Buku Transaksi langsung terisi saat dibuka.

### Langkah 4: Jalankan Automated Tests & Linter
```bash
./vendor/bin/sail artisan test --compact
```
Hasil terverifikasi: **44 tests passed (213 assertions)**.

Audit kontrak OpenAPI 3.1 (`openapi.yaml`, 774 baris, hasil: 0 warning/error):
```bash
./vendor/bin/sail npx @stoplight/spectral-cli lint openapi.yaml --fail-severity=warn
```

---

## 5. Panduan Lengkap Bot WhatsApp (Sinkronisasi Web-WA, Restock & Troubleshooting)

### A. Cara Instalasi & Menjalankan Bot Pertama Kali
Karena folder `wa-bot/node_modules/` dan `wa-bot/auth_info_baileys/` tidak ikut disimpan di GitHub, jalankan perintah berikut di terminal Ubuntu:

```bash
cd ~/warung_ibu_beti

# 1. Install dependency Node.js bot (cukup 1 kali setelah clone)
./vendor/bin/sail exec laravel.test npm --prefix /var/www/html/wa-bot install

# 2. Jalankan bot WhatsApp
./vendor/bin/sail exec laravel.test node /var/www/html/wa-bot/index.js
```
> Jika Node.js 20+ juga terpasang langsung di host WSL/Windows, bot bisa dijalankan dengan `cd wa-bot && npm install && npm start` (otomatis terhubung ke `http://127.0.0.1:8090/api/v1`).

**Cara Tautkan HP via QR Code:**
1. Tunggu QR Code muncul di terminal.
2. Di HP Anda, buka WhatsApp -> ketuk ikon titik tiga / **Pengaturan** -> **Perangkat Tertaut** -> **Tautkan Perangkat** -> scan QR di terminal.
3. Jika muncul log `BOT WHATSAPP WARUNG IBU BETI BERHASIL TERHUBUNG!` dan `Autentikasi API berhasil`, bot siap digunakan.

### B. Bagaimana Sinkronisasi Web & Bot WA Bekerja?
1. **Autentikasi Otomatis Sanctum (`loginApi`):** Saat menyala, bot otomatis login ke `POST /api/v1/auth/login` menggunakan akun admin (`BOT_API_EMAIL`, default `admin@warungbeti.com`) sehingga perintah stok/kasir/restock di bot tidak pernah terkena `401 Unauthorized`. Jika token kedaluwarsa, bot otomatis login ulang.
2. **Katalog 1:1 Sama Dengan Web (`fetchAllBarang` & `fetchAllKategori`):** Perintah `menu`, `kategori`, `menu <kategori>`, dan `stok` menarik seluruh daftar barang aktif beserta kategori, harga, satuan, dan sisa stok langsung dari `GET /api/v1/barang?per_page=100` dan `GET /api/v1/kategori` (bukan daftar statis). Barang maupun kategori baru yang ditambah atau dihapus di Web otomatis ikut berubah di WhatsApp.
3. **Web Auto-Sync Setiap 8 Detik:** Selama tab Web terbuka dan sedang aktif login, Web UI menyegarkan katalog POS, Inventori, dan Buku Transaksi secara senyap tiap 8 detik. Potongan stok atau restock lewat WhatsApp langsung terlihat di layar Web tanpa menekan refresh.
4. **Auto-Tolak Pesanan WA Saat Stok Web Berkurang (`BatalkanPesananWaStokHabisAction` & Polling 3 Detik):** Saat transaksi Kasir POS Web, `offline#`, atau `kurangi-stok` membuat sisa stok barang lebih kecil dari pesanan WA yang masih `pending`, server otomatis mengubah status pesanan WA tersebut menjadi `dibatalkan` dan memasukkannya ke antrean notifikasi (`GET /api/v1/wa/notifikasi-batal`). Bot WA memeriksa antrean setiap 3 detik lalu langsung mengirim alasan penolakan ke WA pembeli tanpa Admin perlu mengetik `tolak`.

### C. Sambutan Otomatis Pelanggan Baru (Chat Pertama Kali)
Pelanggan tidak perlu menghafal format bot:
- Saat nomor pelanggan baru mengirim chat pribadi pertama kali (misal *"Assalamualaikum"*, *"Halo"*, atau *"Buka gak?"*), bot otomatis membalas pesan sambutan berisi **daftar perintah tersedia**, **seluruh katalog barang & stok real-time dari Web**, serta **contoh format `PESAN#...` siap salin**.
- Untuk mencegah spam, pelanggan yang sudah disambut (cooldown 6 jam) bila mengirim chat yang tidak dikenali hanya menerima pengingat singkat 3 baris (`menu`, `stok`, `PESAN#...`).
- Balasan fallback otomatis ini **tidak berjalan di grup WhatsApp maupun chat pribadi admin sendiri**, sehingga aman dipakai di nomor pribadi/toko.

### D. Daftar Lengkap Perintah Chat WhatsApp

> **Bebas Huruf Besar/Kecil:** Semua perintah dan kode SKU di bot bersifat *case-insensitive*. Mengetik `tolak`, `Tolak`, `TOLAK`, `ya`, `YA`, `menu`, `stok`, atau `pesan#...#brs-prem-5kg#2` semuanya tetap dikenali otomatis.

#### 1. Perintah Pelanggan & Umum (Pribadi / Grup)
| Perintah | Fungsi & Dampak ke Sistem | Contoh |
| :--- | :--- | :--- |
| `menu`, `halo`, `hi`, `katalog`, `harga`, `daftar`, `list`, `start`, `mulai`, `bantuan` | Mengambil seluruh katalog barang real-time dari Web beserta kategori, harga, SKU, sisa stok, dan format pesan | `menu` |
| `kategori` / `menu <kategori>` | Menampilkan daftar kategori barang atau menyaring katalog berdasarkan kategori tertentu | `kategori` atau `menu sembako` |
| `stok`, `cek stok`, `!stok` | Menampilkan daftar sisa stok terkini dari database Web (`HABIS (0)` jika stok kosong) | `stok` |
| `PESAN#Nama#Alamat#SKU#Qty` (atau `order#...`) | Membuat pesanan online baru berstatus `pending` (`HTTP 202 Accepted` + masuk Outbox). Jika SKU salah ketik, bot membalas **"KODE SKU TIDAK DITEMUKAN"** lengkap dengan daftar SKU valid. **Stok belum dipotong sebelum Admin menyetujui.** | `pesan#Ibu Siti#Jl. Melati 5#brs-prem-5kg#2` |

#### 2. Perintah Khusus Admin Toko (Nomor WA yang Terhubung / Chat ke Diri Sendiri)
| Perintah | Cara Kerja & Dampak Sinkronisasi ke Web | Contoh |
| :--- | :--- | :--- |
| `RESTOCK#SKU#Qty` (bisa juga `tambah#...` atau `kulakan#...`) | Memanggil `PATCH /api/v1/barang/{sku}/restock`. **Menambah stok barang di database**, langsung terlihat di katalog Web POS & Kelola Inventori Admin. | `restock#BRS-PREM-5KG#50` |
| `KURANGI#SKU#Qty#Alasan` (bisa juga `kurang#...`; alasan opsional) | Memanggil `PATCH /api/v1/barang/{sku}/kurangi-stok`. **Mengurangi stok karena barang kadaluarsa, pecah, atau rusak** tanpa membuat catatan penjualan kasir. | `kurangi#TLR-AYM-1KG#2#Kadaluarsa` |
| `OFFLINE#SKU#Qty` (bisa juga `kasir#...`) | Memanggil `POST /api/v1/kasir/transaksi` metode tunai. **Mencatat penjualan kasir langsung dari WA**, memotong stok dengan `lockForUpdate()`, dan otomatis muncul di tab **Buku Transaksi Web**. | `offline#BRS-PREM-5KG#1` |
| `ya`, `acc`, `ok`, `kirim`, `setuju`, `1`, atau `konfirmasi#WA-XXXXX` | Memanggil `POST /api/v1/wa/pesanan/{target}/konfirmasi`. **Menyetujui pesanan online, memotong stok di Web**, membalas rincian sisa stok terbaru ke Admin, dan mengirim chat konfirmasi ke WA pembeli. Bila stok ternyata kurang (sudah terjual offline), bot otomatis beralih ke **Skenario 2** di bawah. | `ya` atau `konfirmasi#WA-ABC123` |
| `tolak`, `batal`, `reject`, `0`, `tolak#Alasan`, atau `tolak#WA-XXXXX#Alasan` | Memanggil `POST /api/v1/wa/pesanan/{target}/tolak`. Membatalkan pesanan `pending` tanpa memotong stok dan mengirim pesan penolakan resmi beserta alasan ke pembeli (**Skenario 1**). | `tolak` atau `tolak#Stok habis di warung` |

### E. Penanganan Stok Habis di Toko Fisik (3 Skenario Penolakan Otomatis & Manual)
Jika ada pembeli memesan barang lewat WA (misal `5` beras) namun stok di rak ternyata sudah habis dibeli pelanggan langsung di warung:

1. **Skenario 1: Admin Ketik `tolak` Manual (Pesan `tolak` Otomatis Disembunyikan di Pelanggan)**
   - Saat Admin mengetik `tolak` (huruf kecil maupun besar, atau `tolak#Alasan khusus`) langsung di room chat pelanggan:
     - Bot langsung **menghapus/menyembunyikan pesan mentah `tolak` milik Admin** dari chat pelanggan (`delete for everyone`).
     - Pesanan dibatalkan di server tanpa memotong stok.
     - Bot otomatis mengirim pesan sopan ke pelanggan berisi alasannya (default: *"Stok barang pesanan Anda baru saja habis terjual di toko fisik."*), sehingga pelanggan hanya melihat pemberitahuan resmi, bukan perintah `tolak`.
   - Setelah itu, Admin bisa mencatat penjualan fisik warung lewat Web Kasir POS atau `offline#BRS-PREM-5KG#5` agar angka stok kembali sinkron.

2. **Skenario 2: Admin Terlanjur Ketik `ya` Saat Stok Sudah Kurang**
   - Saat Admin mengetik `ya` / `acc`, server mengunci baris stok (`lockForUpdate()`) dan mendeteksi sisa stok kurang (`HTTP 422 Stok Tidak Mencukupi`).
   - Bot otomatis **menyembunyikan pesan `ya` di chat pelanggan**, **membatalkan pesanan di database**, lalu mengirim alasan otomatis sesuai sisa stok aktual (misal *"Stok barang tidak mencukupi (tersisa 2 unit karena baru saja terjual di toko fisik)."*).

3. **Skenario 3: Kasir Web POS / `kurangi-stok` Menghabiskan Stok -> Pesanan WA `pending` Otomatis Ditolak Tanpa Ketik `tolak`**
   - Setiap kali transaksi Kasir POS (`POST /api/v1/kasir/transaksi`), `offline#`, `kurangi-stok` (kadaluarsa), atau konfirmasi pesanan WA lain menurunkan stok di bawah jumlah pesanan WA yang masih `pending`, backend (`BatalkanPesananWaStokHabisAction`) **langsung membatalkan pesanan `pending` yang stoknya tidak cukup**.
   - Bot WA memeriksa antrean notifikasi setiap 3 detik (`GET /api/v1/wa/notifikasi-batal`) dan **otomatis mengirim pesan pembatalan beserta alasannya ke WhatsApp pembeli tanpa Admin perlu mengetik `tolak`**.

> **Catatan Kontak & Privasi WA (`@lid`):** Bot memprioritaskan nomor telepon asli pengirim (`+628...`) lewat `senderPn`/`participantPn`. Jika perangkat pengirim menggunakan WhatsApp Privacy Linked ID (`@lid`), bot menampilkan `ID WA: ...` agar tidak tampil sebagai kode negara palsu, sambil tetap membalas ke room chat pembeli dengan normal.

### F. Variabel Lingkungan Opsional Bot (`wa-bot/index.js`)
| Variabel | Default | Fungsi |
| :--- | :--- | :--- |
| `API_BASE_URL` | `http://127.0.0.1/api/v1` (dalam Docker) / `http://127.0.0.1:8090/api/v1` (di host) | Alamat backend REST API Laravel |
| `BOT_API_EMAIL` | `admin@warungbeti.com` | Email akun admin yang dipakai bot untuk login Sanctum |
| `BOT_API_PASSWORD` | `password123` | Password akun API bot |
| `SESSION_NAME` | `auth_info_baileys` | Nama folder penyimpanan sesi login Baileys di dalam `wa-bot/` |

### G. Troubleshooting Error Bot WA
1. **Error `Koneksi WhatsApp terputus. Alasan: Connection Failure` / `Anda telah logout`:**
   - **Penyebab:** Folder sesi lama `wa-bot/auth_info_baileys/` sudah tidak valid atau perangkat dicabut dari menu **Perangkat Tertaut** di HP.
   - **Solusi:** Hapus folder sesi lama lalu jalankan ulang bot untuk memindai QR Code baru:
     ```bash
     rm -rf wa-bot/auth_info_baileys
     ./vendor/bin/sail exec laravel.test node /var/www/html/wa-bot/index.js
     ```
2. **Error `Gagal mengambil katalog` / `401`:**
   - Pastikan container backend berjalan (`./vendor/bin/sail ps`) dan seeder akun admin sudah dijalankan (`./vendor/bin/sail artisan db:seed`).
3. **Warning `MessageCounterError` / `bad-request` di terminal:**
   - Error sinkronisasi pesan antrean lama ini sudah ditahan agar tidak mematikan proses bot; jika bot sudah menampilkan `STATUS: AKTIF`, cukup biarkan tetap berjalan.

---

## 6. Dokumentasi Endpoint REST API & Hak Akses RBAC

Dokumentasi interaktif Swagger UI tersedia di `http://localhost:8083`. Untuk daftar rute terbaru (Checkpoint 1 + Checkpoint 2), lihat [`routes/api.php`](./routes/api.php).

### Peta Peran & Penanganan Galat (RFC 9457)
- **Publik:** `/api/v1/health`, `/api/v1/auth/login`, `/api/v1/wa/pesanan*`
- **Semua Akun Terautentikasi (`auth:sanctum`):** `/api/v1/auth/me`, `/api/v1/auth/logout`, `GET /api/v1/kategori`, `GET /api/v1/barang`, `GET /api/v1/barang/{sku}`
- **Kasir & Admin (`role:kasir,admin`):** `GET/POST /api/v1/kasir/transaksi` (filter tanggal/rentang WIB & paginasi), `GET /api/v1/kasir/transaksi/ekspor` (unduh `buku-transaksi.xlsx`), `GET /api/v1/kasir/transaksi/{nomor}`
- **Khusus Admin (`role:admin`):** `POST /api/v1/kategori`, `DELETE /api/v1/kategori/{slug}`, `POST /api/v1/barang`, `PATCH /api/v1/barang/{sku}/restock`, `PATCH /api/v1/barang/{sku}/kurangi-stok`, `DELETE /api/v1/barang/{sku}`, antrean auto-cancel Bot WA (`GET /api/v1/wa/notifikasi-batal` dan `POST /api/v1/wa/notifikasi-batal/{id}/terkirim`), serta seluruh modul `/suppliers`, `/pesanan`, `/penerimaan`, `/hutang`
- **Format Galat:** Permintaan tanpa token mengembalikan `401 Unauthorized`, akses lintas peran mengembalikan `403 Forbidden`, dan stok tidak cukup mengembalikan `422 Unprocessable Entity` dalam format JSON `type`, `title`, `status`, `detail`.

### Contoh Penggunaan API dengan `curl`
```bash
# 1. Login untuk mendapatkan Bearer Token Sanctum
TOKEN=$(curl -s -X POST http://localhost:8090/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@warungbeti.com","password":"password123"}' | jq -r '.data.token')

# 2. Kelola Kategori & Cek Katalog Sembako
curl -s "http://localhost:8090/api/v1/kategori" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" | jq

curl -X POST http://localhost:8090/api/v1/kategori \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"nama": "Alat Kebersihan"}'

curl -s "http://localhost:8090/api/v1/barang?per_page=100" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" | jq

# 3. Restock & Kurangi Stok Kadaluarsa (khusus Admin)
curl -X PATCH http://localhost:8090/api/v1/barang/BRS-PREM-5KG/restock \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"jumlah": 50}'

curl -X PATCH http://localhost:8090/api/v1/barang/TLR-AYM-1KG/kurangi-stok \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"jumlah": 2, "alasan": "Kadaluarsa"}'

# 4. Catat Transaksi Kasir POS, Filter Buku Transaksi & Unduh Excel
curl -X POST http://localhost:8090/api/v1/kasir/transaksi \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{
    "kasir_nama": "Mbak Sri",
    "metode_bayar": "tunai",
    "uang_diterima": 200000,
    "items": [
      {"sku": "BRS-PREM-5KG", "qty": 2},
      {"sku": "MYK-GRG-2L", "qty": 1}
    ]
  }'

curl -s "http://localhost:8090/api/v1/kasir/transaksi?tanggal_awal=2025-12-01&tanggal_akhir=2026-12-31" \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" | jq

curl -s "http://localhost:8090/api/v1/kasir/transaksi/ekspor?tanggal_awal=2025-12-01&tanggal_akhir=2026-12-31" \
  -H "Authorization: Bearer $TOKEN" -o buku-transaksi.xlsx

# 5. Pesanan WhatsApp (202 Accepted) & Worker RabbitMQ
curl -X POST http://localhost:8090/api/v1/wa/pesanan \
  -H "Content-Type: application/json" \
  -d '{
    "nomor_telepon": "081298765432",
    "nama_pelanggan": "Ibu Siti",
    "alamat_antar": "Jl. Mawar No. 14",
    "metode_bayar": "tunai",
    "items": [{"sku": "BRS-PREM-5KG", "qty": 2}]
  }'

curl -X POST http://localhost:8090/api/v1/wa/pesanan/latest/konfirmasi
curl -X POST http://localhost:8090/api/v1/wa/pesanan/latest/tolak \
  -H "Content-Type: application/json" \
  -d '{"alasan": "Stok barang baru saja habis terjual di toko fisik."}'

# Cek & tandai notifikasi pembatalan otomatis Bot WA (khusus Admin)
curl -s http://localhost:8090/api/v1/wa/notifikasi-batal \
  -H "Authorization: Bearer $TOKEN" -H "Accept: application/json" | jq

./vendor/bin/sail artisan pengadaan:kirim-outbox
./vendor/bin/sail artisan wa:proses-pesanan --timeout=5
```

---

## 7. Kesimpulan Arsitektur Integrasi

1. **Shared Database (`barang`)** menjaga konsistensi stok *real-time* antara Kasir POS, Kelola Inventori Web, dan Bot WhatsApp melalui transaksi ACID serta *Pessimistic Row-Locking* (`lockForUpdate()`).
2. **Messaging (RabbitMQ + Transactional Outbox)** menjaga keandalan pengiriman event asinkron tanpa memblokir balasan cepat ke Bot WhatsApp (`202 Accepted`).
3. **Autentikasi Sanctum + RBAC** melindungi seluruh endpoint sensitif di sisi server sehingga keamanan tidak bergantung pada penyembunyian menu di tampilan web.
