# Sistem Terintegrasi Warung Ibu Beti

Proyek akhir mata kuliah Integrasi Sistem dan Komputasi Awan (`25IF1504`), Program Studi Informatika, STMIK Bandung.

**Kelompok Intel:**
1. Jacky Firmansah (`1224010`, Ketua) - Auth Sanctum, RabbitMQ Outbox & Workers, Bot WhatsApp Baileys, Automated Tests
2. Arya Kusuma Dinata (`1224005`) - Docker Sail, Health Check API, Master Katalog & Kategori, UI Kasir POS
3. Mochamad Aldi Ardiansyah (`1224020`) - OpenAPI 3.1 (Spectral), Modul Pengadaan & Hutang, Filter & Ekspor Buku Transaksi
4. Andhi Yudha Permana (`1224017`) - Middleware RBAC (RFC 9457), Shared Database ACID POS, UI Uji Error 401/403

## Akses cepat dan akun demo

| Layanan / Akun | Alamat / Kredensial | Keterangan |
| :--- | :--- | :--- |
| Aplikasi Web (POS, Buku, Inventori, Pengadaan) | `http://localhost:8090` | Tersedia tombol login 1-klik di halaman masuk |
| Swagger UI (Kontrak API) | `http://localhost:8083` | Membaca `openapi.yaml` (`774 baris`, 0 warning) |
| RabbitMQ Management | `http://localhost:15676` | User `beti`, password `rahasia123`, cek vhost `/` |
| Akun Admin | `admin@warungbeti.com` / `password123` | Semua akses kasir, inventori, kategori, dan pengadaan |
| Akun Kasir | `kasir@warungbeti.com` / `password123` | Kasir POS, Buku Transaksi, dan tombol Uji Error 401/403 |

## Ringkasan fitur

| Kanal / Modul | Akses | Apa yang bisa dicoba |
| :--- | :--- | :--- |
| Kasir POS | Kasir & Admin | Filter kategori dinamis, cari SKU, ketik jumlah barang di keranjang manual (validasi stok), bayar Tunai/QRIS, cetak struk, stok langsung terpotong dengan `lockForUpdate()` |
| Buku Transaksi | Kasir & Admin | Ringkasan omzet seluruh halaman, filter harian, rentang bulan, rentang tahun (WIB), filter metode bayar, paginasi, rincian nota, dan unduh Excel `.xlsx` |
| Inventori & Kategori | Khusus Admin | Restock, kurangi stok kadaluarsa/rusak, tambah/hapus barang, serta kelola kategori dinamis yang otomatis muncul di POS dan Bot WhatsApp |
| Pengadaan Web | Khusus Admin | Tambah pemasok beserta limit kredit, buat draft PO multi-item, konfirmasi PO (cek limit kredit), terima barang parsial/lengkap, dan pantau sisa hutang |
| Proteksi API & UI | Toolbar Atas | Tombol Uji Error 401 (tanpa token) dan Uji Error 403 (Kasir memanggil endpoint Admin) dengan format error JSON RFC 9457 |
| Bot WhatsApp | Pembeli & Admin | Sambutan otomatis chat pertama, `menu`, `pesan` (template siap salin), `kategori`, `menu <kategori>`, `stok`, dan perintah admin (`OFFLINE#`, `RESTOCK#`, `KURANGI#`, `ya`, `tolak`) |

## Arsitektur dan gaya integrasi

Sistem memakai satu basis data produk (`barang` dan `kategori`) dengan tiga gaya integrasi:
1. **Shared Database:** Checkout Kasir POS dan manajemen stok Admin memakai transaksi atomik dan `lockForUpdate()` supaya stok tidak pernah minus.
2. **REST API + Sanctum + RBAC:** Web SPA dan Bot WhatsApp memanggil `/api/v1/*` dengan Bearer Token serta validasi peran Kasir dan Admin.
3. **Messaging Asinkron (RabbitMQ + Transactional Outbox):** Pesanan WhatsApp (`POST /api/v1/wa/pesanan`) dijawab cepat (`HTTP 202`), ditulis ke tabel `outbox_kirim`, lalu dikirim ke RabbitMQ.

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

## Cara menjalankan proyek

Prasyarat: WSL 2 (Ubuntu) dan Docker Desktop aktif.

```bash
git clone https://github.com/jackalwyssad/warung_ibu_beti.git
cd warung_ibu_beti
cp .env.example .env

# Pasang dependency PHP (hanya jika folder vendor belum ada)
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html laravelsail/php85-composer:latest composer install --ignore-platform-reqs

# Jalankan container Sail (Laravel API port 8090, MySQL 3309, RabbitMQ 5676/15676, Swagger 8083)
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate:fresh --seed

# Jalankan seluruh tes otomatis (terverifikasi: 44 tests passed, 213 assertions)
./vendor/bin/sail artisan test --compact

# Audit kontrak OpenAPI 3.1
./vendor/bin/sail npx @stoplight/spectral-cli lint openapi.yaml --fail-severity=warn
```

Seeder awal menyiapkan 2 akun demo (`admin@warungbeti.com` dan `kasir@warungbeti.com`), 4 kategori (`Sembako`, `Makanan`, `Minuman`, `Bumbu Dapur`), 6 barang awal, dan 2 transaksi contoh. Tab Web menyegarkan data otomatis setiap 8 detik sehingga perubahan stok dari WhatsApp langsung tampak di layar.

## Bot WhatsApp dan antrean RabbitMQ

### Menjalankan Bot WhatsApp (`wa-bot/index.js`)

```bash
# Cukup 1 kali setelah clone
./vendor/bin/sail exec laravel.test npm --prefix /var/www/html/wa-bot install

# Jalankan bot lalu scan QR Code lewat WhatsApp (Perangkat Tertaut)
./vendor/bin/sail exec laravel.test node /var/www/html/wa-bot/index.js
```

Jika sesi WA kedaluwarsa atau ganti nomor HP, hapus sesi lama lalu jalankan ulang: `rm -rf wa-bot/auth_info_baileys && ./vendor/bin/sail exec laravel.test node /var/www/html/wa-bot/index.js`.

### Perintah chat WhatsApp (bebas huruf besar/kecil)

| Perintah | Kegunaan | Contoh |
| :--- | :--- | :--- |
| `menu`, `halo`, `katalog` | Menampilkan katalog lengkap dari database Web beserta harga, SKU, dan stok | `menu` |
| `pesan`, `menu pesan`, `template`, `beli` | Mengirim daftar SKU aktif dan pesan terpisah berisi formulir kosong siap salin (`*FORM PESANAN WARUNG IBU BETI*`) | `pesan` |
| `kategori` / `menu <kategori>` | Menampilkan daftar kategori atau memfilter barang per kategori | `menu sembako` |
| `stok` | Menampilkan sisa stok terkini untuk seluruh barang | `stok` |
| Form terisi atau `PESAN#Nama#Alamat#SKU#Qty` | Membuat pesanan baru berstatus `pending`. Stok belum dipotong sebelum Admin menyetujui | `pesan#Ibu Siti#Jl. Melati 5#brs-prem-5kg#2` |
| `OFFLINE#SKU#Qty` (Admin) | Mencatat penjualan toko fisik langsung dari WA (memotong stok & masuk Buku Transaksi) | `offline#brs-prem-5kg#1` |
| `RESTOCK#SKU#Qty` / `KURANGI#SKU#Qty#Alasan` (Admin) | Menambah stok atau mengurangi stok kadaluarsa/rusak di Web | `restock#brs-prem-5kg#20` |
| `ya` / `konfirmasi#WA-XXXXX` (Admin) | Menyetujui pesanan pembeli & memotong stok (otomatis tolak 422 jika stok kurang) | `ya` |
| `tolak` / `tolak#Alasan` (Admin) | Membatalkan pesanan, menyembunyikan teks `tolak` di chat pembeli, lalu mengirim alasan | `tolak#Stok habis di warung` |

Catatan penolakan stok habis: jika stok habis dibeli lewat Kasir POS atau `kurangi-stok` saat pesanan WA masih `pending`, server otomatis membatalkan pesanan WA tersebut dan bot mengirim pemberitahuan pembatalan setiap 3 detik tanpa Admin perlu mengetik `tolak`.

### Mengirim event Outbox ke RabbitMQ (manual atau otomatis)

Pesanan WA yang baru masuk sengaja ditulis dulu ke tabel MySQL `outbox_kirim` (`status = pending`) supaya antrean RabbitMQ terlihat di `0` sampai publisher dijalankan. Di RabbitMQ Management (`http://localhost:15676`), buka tab **Queues** pada vhost `/` (`wa.pesanan-antrean`, `gudang.masuk`, `keuangan.buku-hutang`).

- **Cara manual sekali (cocok untuk demo tahap demi tahap):**
  ```bash
  ./vendor/bin/sail artisan pengadaan:kirim-outbox
  ```
- **Cara otomatis setiap 3 detik (agar tiap pesanan baru langsung masuk ke RabbitMQ):**
  Buka satu terminal WSL terpisah dan jalankan loop ini:
  ```bash
  while true; do ./vendor/bin/sail artisan pengadaan:kirim-outbox; sleep 3; done
  ```
- **Memproses antrean WA (`Ready` kembali ke `0`):**
  ```bash
  ./vendor/bin/sail artisan wa:proses-pesanan --timeout=5
  ```

## Berkas penting dan peta hak akses API

- **Web UI:** [`resources/views/app.blade.php`](./resources/views/app.blade.php), [`resources/views/pengadaan.blade.php`](./resources/views/pengadaan.blade.php), [`public/pengadaan.js`](./public/pengadaan.js)
- **Bot WA, Kontrak API & Event:** [`wa-bot/index.js`](./wa-bot/index.js), [`openapi.yaml`](./openapi.yaml), [`routes/api.php`](./routes/api.php), [`KONTRAK_EVENT.md`](./KONTRAK_EVENT.md)
- **Pengujian Otomatis:** [`tests/Feature/`](./tests/Feature/) (`44 tests passed, 213 assertions`)
- **Ringkasan RBAC API:** publik (`/health`, `/auth/login`, `/wa/pesanan*`), akun login `auth:sanctum` (`/auth/me`, `/auth/logout`, `GET /kategori`, `GET /barang*`), Kasir & Admin (`GET/POST /kasir/transaksi*` termasuk `/ekspor`), khusus Admin (`POST/DELETE /kategori*`, `POST/PATCH/DELETE /barang*`, `/wa/notifikasi-batal*`, `/suppliers`, `/pesanan`, `/penerimaan`, `/hutang`).

*(Berkas presentasi `.pptx`, laporan `.pdf`/`.docx`, catatan demo `LANGKAH_DEMO_*.txt`, `wa-bot/node_modules/`, dan sesi `wa-bot/auth_info_baileys/` dikecualikan di `.gitignore`.)*
