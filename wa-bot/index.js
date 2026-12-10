const {
    default: makeWASocket,
    useMultiFileAuthState,
    DisconnectReason,
    fetchLatestBaileysVersion,
    jidNormalizedUser
} = require('@whiskeysockets/baileys');
const qrcode = require('qrcode-terminal');
const pino = require('pino');
const axios = require('axios');
const path = require('path');
const fs = require('fs');

// Alamat URL API Laravel backend & kredensial akun API bot (Sanctum Bearer Token)
const API_BASE_URL = process.env.API_BASE_URL || (fs.existsSync('/.dockerenv') ? 'http://127.0.0.1/api/v1' : 'http://127.0.0.1:8090/api/v1');
const BOT_API_EMAIL = process.env.BOT_API_EMAIL || 'admin@warungbeti.com';
const BOT_API_PASSWORD = process.env.BOT_API_PASSWORD || 'password123';

let apiToken = null;
let loginPromise = null;

// Cegah crash Node.js akibat unhandledRejection dari background retry/decrypt Baileys (misal bad-request / MessageCounterError)
function isNonFatalBaileysError(err) {
    const msg = String(err?.message || err || '');
    const name = String(err?.name || '');
    return Boolean(err?.isBoom) ||
        msg.includes('bad-request') ||
        msg.includes('MessageCounterError') ||
        msg.includes('SessionError') ||
        msg.includes('PreKeyError') ||
        msg.includes('Timed Out') ||
        name.includes('MessageCounterError') ||
        name.includes('SessionError');
}

process.on('unhandledRejection', (reason) => {
    if (isNonFatalBaileysError(reason)) {
        console.warn('⚠️ Mengabaikan error sinkronisasi/dekripsi latar belakang WhatsApp:', reason?.message || reason);
        return;
    }
    console.error('❌ Unhandled Rejection:', reason);
});

process.on('uncaughtException', (err) => {
    if (isNonFatalBaileysError(err)) {
        console.warn('⚠️ Mengabaikan exception latar belakang WhatsApp:', err?.message || err);
        return;
    }
    console.error('❌ Uncaught Exception:', err);
    process.exit(1);
});

console.log('============================================================');
console.log(' 🚀 MEMULAI BOT WHATSAPP WARUNG IBU BETI (INTEGRASI PENUH)');
console.log(` 🔗 Terhubung ke Backend API: ${API_BASE_URL}`);
console.log('============================================================\n');

/**
 * Login ke endpoint /auth/login untuk memperoleh Bearer Token Sanctum.
 */
async function loginApi() {
    if (loginPromise) {
        return loginPromise;
    }

    loginPromise = (async () => {
        try {
            const res = await axios.post(
                `${API_BASE_URL}/auth/login`,
                {
                    email: BOT_API_EMAIL,
                    password: BOT_API_PASSWORD,
                },
                {
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    timeout: 8000,
                }
            );

            const token = res.data?.data?.token;
            if (!token) {
                throw new Error('Server tidak mengembalikan token Bearer.');
            }

            apiToken = token;
            console.log(` 🔐 Autentikasi API berhasil (${BOT_API_EMAIL} -> Sanctum Bearer aktif).`);
            return apiToken;
        } finally {
            loginPromise = null;
        }
    })();

    return loginPromise;
}

/**
 * Helper HTTP client dengan Bearer Token otomatis & re-login 1x jika terkena 401.
 */
async function apiRequest(method, urlPath, data = null, retry = true) {
    if (!apiToken) {
        await loginApi();
    }

    const headers = {
        'Accept': 'application/json',
        'Authorization': `Bearer ${apiToken}`,
    };

    if (data !== null) {
        headers['Content-Type'] = 'application/json';
    }

    try {
        return await axios({
            method,
            url: `${API_BASE_URL}${urlPath}`,
            data: data !== null ? data : undefined,
            headers,
            timeout: 8000,
        });
    } catch (err) {
        if (err.response?.status === 401 && retry) {
            console.warn(' ⚠️ Token API expired/401, mencoba login ulang otomatis...');
            apiToken = null;
            await loginApi();
            return apiRequest(method, urlPath, data, false);
        }
        throw err;
    }
}

/**
 * Mengambil seluruh barang dari database web (paginate per_page=100 sampai halaman terakhir).
 */
async function fetchAllBarang() {
    const semuaBarang = [];
    let page = 1;
    let lastPage = 1;

    do {
        const res = await apiRequest('get', `/barang?per_page=100&page=${page}`);
        const paginator = res.data?.data;
        const items = Array.isArray(paginator?.data)
            ? paginator.data
            : (Array.isArray(res.data?.data) ? res.data.data : []);

        semuaBarang.push(...items);
        lastPage = Number(paginator?.last_page || 1);
        page += 1;
    } while (page <= lastPage);

    return semuaBarang;
}

/**
 * Membangun pesan katalog & panduan perintah (dipakai oleh 'menu' dan sambutan chat pertama).
 */
async function buildMenuMessage(pushName, isFromAdmin, isWelcome = false) {
    const barangList = await fetchAllBarang();
    const contohItem = barangList.find(b => Number(b.stok) > 0) || barangList[0];
    const contohSku = contohItem?.sku || 'BRS-PREM-5KG';

    let balasan = isWelcome
        ? `👋 *Halo Kak ${pushName}, selamat datang di Warung Ibu Beti!*\n` +
          `Berikut panduan perintah yang bisa langsung Kakak ketik di chat ini:\n\n` +
          `📌 *Perintah Tersedia:*\n` +
          `• Ketik *menu* -> Lihat semua katalog barang & harga terbaru\n` +
          `• Ketik *stok* -> Cek sisa stok sembako real-time\n` +
          `• Ketik *PESAN#Nama#Alamat#SKU#Jumlah* -> Langsung buat pesanan\n\n`
        : `🏪 *SELAMAT DATANG DI WARUNG IBU BETI!*\n` +
          `Layanan Pemesanan Sembako (Katalog Real-Time Tersinkronisasi dengan Web).\n\n`;

    balasan += `📋 *Daftar Katalog Sembako Saat Ini (${barangList.length} item):*\n`;

    if (barangList.length === 0) {
        balasan += `\n⚠️ Katalog sembako sedang kosong.\n`;
    } else {
        barangList.forEach((b, idx) => {
            const sisa = Number(b.stok);
            const statusStok = sisa > 0
                ? `*${sisa} ${b.satuan || 'unit'}*`
                : `*HABIS (0 ${b.satuan || 'unit'})*`;
            balasan += `\n${idx + 1}. *${b.nama_barang}*\n`;
            balasan += `   • Kode SKU: \`${b.sku}\`\n`;
            balasan += `   • Harga: Rp ${Number(b.harga_jual).toLocaleString('id-ID')} / ${b.satuan || 'unit'}\n`;
            balasan += `   • Stok: ${statusStok}\n`;
        });
    }

    balasan += `\n🛒 *Format Pemesanan Pembeli:*\n` +
        `*PESAN#Nama Anda#Alamat Lengkap#Kode SKU#Jumlah*\n\n` +
        `_Contoh siap salin:_\n` +
        `*PESAN#${pushName}#Jl. Mawar No. 14 Bandung#${contohSku}#1*`;

    if (isFromAdmin) {
        balasan += `\n\n⚙️ *MENU KHUSUS ADMIN TOKO:*
• Transaksi Kasir Offline: *OFFLINE#${contohSku}#1*
• Restock / Tambah Stok: *RESTOCK#${contohSku}#10*
• Kurangi Stok (Kadaluarsa/Rusak): *KURANGI#${contohSku}#2#Kadaluarsa*
• Konfirmasi Kirim Pesanan: *YA* atau *KONFIRMASI#WA-XXXXX*
• Tolak Pesanan: *TOLAK* atau *TOLAK#WA-XXXXX*
• Cek Stok Real-Time: *stok*`;
    }

    return balasan;
}

async function connectToWhatsApp() {
    const sessionName = process.env.SESSION_NAME || 'auth_info_baileys';
    const authFolder = path.join(__dirname, sessionName);
    console.log(` 📁 Profil Sesi Login: ${sessionName}`);
    const { state, saveCreds } = await useMultiFileAuthState(authFolder);
    const { version } = await fetchLatestBaileysVersion();

    const sock = makeWASocket({
        version,
        logger: pino({ level: 'silent' }),
        printQRInTerminal: false,
        auth: state,
        browser: ['Warung Ibu Beti', 'Chrome', '1.0.0'],
        syncFullHistory: false,
        shouldSyncHistoryMessage: () => false,
        markOnlineOnConnect: false,
        shouldIgnoreJid: (jid) => !jid || jid === 'status@broadcast' || jid.endsWith('@newsletter'),
        getMessage: async () => undefined,
    });

    sock.ev.on('creds.update', saveCreds);

    let adminPhone = '';
    let adminJid = '';
    // Simpan riwayat asal chat pesanan (apakah dari grup atau chat pribadi)
    const orderOrigins = new Map();
    // Simpan riwayat pelanggan pribadi yang sudah pernah disambut (cooldown 6 jam)
    const welcomedUsers = new Map();
    const WELCOME_COOLDOWN_MS = 6 * 60 * 60 * 1000;

    sock.ev.on('connection.update', (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            console.log('\n============================================================');
            console.log(' 📲 SCAN KODE QR BERIKUT DENGAN WHATSAPP DI HP PRIBADI ANDA:');
            console.log(' 1. Buka WhatsApp di HP Anda');
            console.log(' 2. Ketuk Titik Tiga / Menu Pengaturan -> "Perangkat Tertaut"');
            console.log(' 3. Ketuk "Tautkan Perangkat" & scan QR di bawah:');
            console.log('============================================================\n');
            qrcode.generate(qr, { small: true });
            console.log('\n(Menunggu pemindaian QR dari HP Anda...)\n');
        }

        if (connection === 'close') {
            const shouldReconnect = lastDisconnect?.error?.output?.statusCode !== DisconnectReason.loggedOut;
            console.log('⚠️ Koneksi WhatsApp terputus. Alasan:', lastDisconnect?.error?.message || 'Unknown');
            if (shouldReconnect) {
                console.log('🔄 Menyambungkan ulang ke WhatsApp dalam 3 detik...');
                setTimeout(connectToWhatsApp, 3000);
            } else {
                console.log('❌ Sesi WhatsApp ter-logout atau ditolak. Reset sesi lama dengan perintah:');
                console.log(`   rm -rf wa-bot/${sessionName}`);
                console.log('   lalu jalankan ulang bot untuk memindai QR Code baru.');
            }
        } else if (connection === 'open') {
            adminPhone = jidNormalizedUser(sock.user?.id || '').replace(/@.+/, '');
            adminJid = `${adminPhone}@s.whatsapp.net`;

            console.log('\n============================================================');
            console.log(' 🎉 BOT WHATSAPP WARUNG IBU BETI BERHASIL TERHUBUNG!');
            console.log(` 📱 Nomor WA Admin Toko (HP Anda): +${adminPhone}`);
            console.log(' 🟢 Status: AKTIF & TERSINKRONISASI DENGAN KATALOG WEB');
            console.log('============================================================\n');
            console.log('💡 PANDUAN PENGUJIAN:');
            console.log('1. CEK KATALOG / STOK TERBARU DARI WEB:');
            console.log('   Ketik: menu  atau  stok');
            console.log('2. TRANSAKSI OFFLINE (Khusus Chat Admin ke Diri Sendiri):');
            console.log('   Ketik: OFFLINE#BRS-PREM-5KG#1 (Stok toko & web langsung terpotong)');
            console.log('3. PEMESANAN ONLINE (Pelanggan Chat ke Bot):');
            console.log('   Ketik: PESAN#Nama Pelanggan#Alamat#BRS-PREM-5KG#2');
            console.log('4. KONFIRMASI / KELOLA ADMIN:');
            console.log('   Ketik: YA / KONFIRMASI#WA-XXXXX / RESTOCK#SKU#Qty / KURANGI#SKU#Qty#Alasan\n');
        }
    });

    // Menangani pesan chat yang masuk
    sock.ev.on('messages.upsert', async ({ messages, type }) => {
        if (type !== 'notify') return;

        for (const msg of messages) {
            if (!msg.message || msg.key.remoteJid === 'status@broadcast') continue;

            const from = msg.key.remoteJid;
            const isGroup = from.endsWith('@g.us');

            // Pengirim pesan sesungguhnya (di grup = participant, di chat pribadi = remoteJid)
            const senderJid = isGroup ? (msg.key.participant || msg.participant || from) : from;
            const senderNumber = senderJid.replace(/@.+/, '');
            const pushName = msg.pushName || 'Pelanggan';

            // Cek apakah pesan dikirim oleh Admin (chat ke diri sendiri / fromMe / nomor bot)
            if (!adminPhone && sock.user?.id) {
                adminPhone = jidNormalizedUser(sock.user.id).replace(/@.+/, '');
                adminJid = `${adminPhone}@s.whatsapp.net`;
            }
            const isFromAdmin = msg.key.fromMe || (adminPhone && senderNumber === adminPhone);

            const text = (
                msg.message.conversation ||
                msg.message.extendedTextMessage?.text ||
                msg.message.imageMessage?.caption ||
                ''
            ).trim();

            if (!text) continue;

            console.log(`📩 [PESAN MASUK] Dari: +${senderNumber} (${pushName}) ${isGroup ? '[GRUP]' : '[PRIBADI]'} [Admin: ${isFromAdmin ? 'YA' : 'BUKAN'}]: "${text}"`);

            const cleanText = text.toLowerCase();

            // ========================================================
            // 1. MENU / KATALOG REAL-TIME DARI DATABASE WEB
            // ========================================================
            const menuTriggers = ['menu', 'halo', 'hi', 'bantuan', 'help', 'katalog', 'start', 'mulai', 'daftar', 'harga', 'list'];
            if (menuTriggers.includes(cleanText)) {
                if (!isGroup && !msg.key.fromMe) {
                    welcomedUsers.set(from, Date.now());
                }
                try {
                    const balasan = await buildMenuMessage(pushName, isFromAdmin, false);
                    await sock.sendMessage(from, { text: balasan }, { quoted: msg });
                } catch (err) {
                    console.error('   ❌ Gagal memuat menu katalog:', err.response?.data || err.message);
                    await sock.sendMessage(from, { text: '⚠️ Gagal mengambil katalog terbaru dari server: ' + (err.response?.data?.detail || err.message) }, { quoted: msg });
                }
                continue;
            }

            // ========================================================
            // 2. CEK STOK REAL-TIME DARI DATABASE MYSQL WEB
            // ========================================================
            if (cleanText === 'stok' || cleanText === 'cek stok' || cleanText === '!stok') {
                if (!isGroup && !msg.key.fromMe) {
                    welcomedUsers.set(from, Date.now());
                }
                try {
                    const barangList = await fetchAllBarang();

                    let stokText = `📦 *INFORMASI STOK SEMBAKO TERKINI (REAL-TIME)*\n`;
                    stokText += `_Tersinkronisasi langsung dengan Web POS & Kelola Stok (${barangList.length} barang):_\n\n`;

                    if (barangList.length === 0) {
                        stokText += `⚠️ Katalog sembako sedang kosong.`;
                    } else {
                        barangList.forEach((b, idx) => {
                            const sisa = Number(b.stok);
                            const labelStok = sisa > 0 ? `*${sisa} ${b.satuan || 'unit'}*` : `*HABIS (0)*`;
                            stokText += `${idx + 1}. *${b.nama_barang}*\n`;
                            stokText += `   • SKU: \`${b.sku}\`\n`;
                            stokText += `   • Sisa Stok: ${labelStok}\n`;
                            stokText += `   • Harga: Rp ${Number(b.harga_jual).toLocaleString('id-ID')}\n\n`;
                        });
                    }
                    stokText += `Untuk melihat format pemesanan, ketik: *menu*`;

                    await sock.sendMessage(from, { text: stokText }, { quoted: msg });
                } catch (err) {
                    console.error('   ❌ Gagal mengambil info stok:', err.response?.data || err.message);
                    await sock.sendMessage(from, { text: '⚠️ Gagal mengambil info stok: ' + (err.response?.data?.detail || err.message) }, { quoted: msg });
                }
                continue;
            }

            // ========================================================
            // 3. FITUR TRANSAKSI OFFLINE (KHUSUS ADMIN CHAT KE DIRI SENDIRI)
            // Format: OFFLINE#SKU#Qty
            // ========================================================
            if (cleanText.startsWith('offline#') || cleanText.startsWith('kasir#')) {
                if (!isFromAdmin) {
                    await sock.sendMessage(from, { text: '⚠️ Perintah ini khusus untuk Admin Kasir Toko Warung Ibu Beti.' }, { quoted: msg });
                    continue;
                }

                const parts = text.split('#').map(p => p.trim());
                if (parts.length < 3) {
                    await sock.sendMessage(from, {
                        text: '⚠️ Format offline salah! Gunakan: *OFFLINE#Kode SKU#Jumlah*\nContoh: *OFFLINE#BRS-PREM-5KG#1*'
                    }, { quoted: msg });
                    continue;
                }

                const sku = parts[1].toUpperCase();
                const qty = parseInt(parts[2], 10);

                if (isNaN(qty) || qty <= 0) {
                    await sock.sendMessage(from, { text: '⚠️ Jumlah harus berupa angka positif!' }, { quoted: msg });
                    continue;
                }

                try {
                    console.log(`   🛒 [OFFLINE KASIR] Memproses penjualan toko: ${sku} (${qty} unit)...`);
                    const payloadKasir = {
                        kasir_nama: 'Admin Kasir (WhatsApp)',
                        metode_bayar: 'tunai',
                        uang_diterima: 10000000,
                        items: [{ sku, qty }]
                    };

                    const resKasir = await apiRequest('post', '/kasir/transaksi', payloadKasir);

                    const dataKasir = resKasir.data?.data;
                    const totalBayar = dataKasir?.total_belanja ? Number(dataKasir.total_belanja).toLocaleString('id-ID') : '-';

                    // Ambil sisa stok terkini
                    let sisaStokToko = '-';
                    let satuanToko = 'unit';
                    try {
                        const resBarang = await apiRequest('get', `/barang/${encodeURIComponent(sku)}`);
                        sisaStokToko = resBarang.data?.data?.stok;
                        satuanToko = resBarang.data?.data?.satuan || 'unit';
                    } catch (_) {}

                    const offlineSuksesMsg =
`🏬 *TRANSAKSI KASIR OFFLINE BERHASIL DICATAT!*

📋 *Rincian Penjualan Toko Fisik:*
• No. Struk Kasir : *${dataKasir?.nomor_transaksi || 'TRX-OFFLINE'}*
• Barang Terjual   : *${sku}* (${qty} ${satuanToko})
• Total Nilai      : *Rp ${totalBayar}* (Tunai)

📉 *Dampak ke Inventori:*
Stok web & WhatsApp otomatis berkurang *-${qty} ${satuanToko}* dan nota masuk ke Buku Transaksi.
• Sisa Stok Sekarang: *${sisaStokToko} ${satuanToko}*`;

                    await sock.sendMessage(from, { text: offlineSuksesMsg }, { quoted: msg });
                    console.log(`   ✅ [OFFLINE SUKSES] Stok ${sku} berkurang ${qty}. Sisa stok: ${sisaStokToko}`);
                } catch (err) {
                    console.error('   ❌ Error transaksi kasir offline:', err.response?.data || err.message);
                    const detail = err.response?.data?.detail || err.response?.data?.message || err.message;
                    await sock.sendMessage(from, { text: `❌ *TRANSAKSI OFFLINE GAGAL:* ${detail}` }, { quoted: msg });
                }
                continue;
            }

            // ========================================================
            // 3.5 FITUR RESTOCK / TAMBAH STOK (KHUSUS ADMIN)
            // Format: RESTOCK#SKU#Qty
            // ========================================================
            if (cleanText.startsWith('restock#') || cleanText.startsWith('tambah#') || cleanText.startsWith('kulakan#')) {
                if (!isFromAdmin) {
                    await sock.sendMessage(from, { text: '⚠️ Perintah ini khusus untuk Admin Warung Ibu Beti.' }, { quoted: msg });
                    continue;
                }

                const parts = text.split('#').map(p => p.trim());
                if (parts.length < 3) {
                    await sock.sendMessage(from, {
                        text: '⚠️ Format restock salah! Gunakan: *RESTOCK#Kode SKU#Jumlah*\nContoh: *RESTOCK#BRS-PREM-5KG#50*'
                    }, { quoted: msg });
                    continue;
                }

                const sku = parts[1].toUpperCase();
                const qty = parseInt(parts[2], 10);

                if (isNaN(qty) || qty <= 0) {
                    await sock.sendMessage(from, { text: '⚠️ Jumlah harus berupa angka positif!' }, { quoted: msg });
                    continue;
                }

                try {
                    console.log(`   📦 [RESTOCK] Menambah stok: ${sku} (+${qty} unit)...`);
                    const resRestock = await apiRequest('patch', `/barang/${encodeURIComponent(sku)}/restock`, { jumlah: qty });
                    const barangBaru = resRestock.data?.data;

                    const restockMsg =
`📦 *RESTOCK SEMBAKO BERHASIL!*

• Barang: *${barangBaru?.nama_barang}* (\`${sku}\`)
• Ditambahkan: *+${qty} ${barangBaru?.satuan || 'unit'}*
• Total Stok Sekarang: *${barangBaru?.stok} ${barangBaru?.satuan || 'unit'}*

✅ Stok terbaru langsung tersinkronisasi ke Web POS, Kelola Stok, dan WhatsApp!`;

                    await sock.sendMessage(from, { text: restockMsg }, { quoted: msg });
                    console.log(`   ✅ [RESTOCK SUKSES] Stok ${sku} bertambah +${qty}. Total: ${barangBaru?.stok}`);
                } catch (err) {
                    console.error('   ❌ Error restock:', err.response?.data || err.message);
                    await sock.sendMessage(from, { text: '❌ Gagal restock: ' + (err.response?.data?.detail || err.response?.data?.message || err.message) }, { quoted: msg });
                }
                continue;
            }

            // ========================================================
            // 3.6 FITUR KURANGI STOK KADALUARSA / RUSAK (KHUSUS ADMIN)
            // Format: KURANGI#SKU#Qty#Alasan (alasan opsional)
            // ========================================================
            if (cleanText.startsWith('kurangi#') || cleanText.startsWith('kurang#')) {
                if (!isFromAdmin) {
                    await sock.sendMessage(from, { text: '⚠️ Perintah ini khusus untuk Admin Warung Ibu Beti.' }, { quoted: msg });
                    continue;
                }

                const parts = text.split('#').map(p => p.trim());
                if (parts.length < 3) {
                    await sock.sendMessage(from, {
                        text: '⚠️ Format kurangi stok salah! Gunakan: *KURANGI#Kode SKU#Jumlah#Alasan*\nContoh: *KURANGI#TLR-AYM-1KG#2#Pecah/Kadaluarsa*'
                    }, { quoted: msg });
                    continue;
                }

                const sku = parts[1].toUpperCase();
                const qty = parseInt(parts[2], 10);
                const alasan = parts[3] || 'kadaluarsa / rusak (via WhatsApp)';

                if (isNaN(qty) || qty <= 0) {
                    await sock.sendMessage(from, { text: '⚠️ Jumlah pengurangan harus berupa angka positif!' }, { quoted: msg });
                    continue;
                }

                try {
                    console.log(`   📉 [KURANGI STOK] Mengurangi stok: ${sku} (-${qty} unit, alasan: ${alasan})...`);
                    const resKurang = await apiRequest('patch', `/barang/${encodeURIComponent(sku)}/kurangi-stok`, {
                        jumlah: qty,
                        alasan,
                    });
                    const barangBaru = resKurang.data?.data;

                    const kurangMsg =
`📉 *PENGURANGAN STOK BERHASIL DICATAT!*

• Barang: *${barangBaru?.nama_barang}* (\`${sku}\`)
• Dikurangi: *-${qty} ${barangBaru?.satuan || 'unit'}*
• Alasan: _${alasan}_
• Sisa Stok Sekarang: *${barangBaru?.stok} ${barangBaru?.satuan || 'unit'}*

✅ Stok di Web POS & Kelola Stok otomatis ikut diperbarui!`;

                    await sock.sendMessage(from, { text: kurangMsg }, { quoted: msg });
                    console.log(`   ✅ [KURANGI SUKSES] Stok ${sku} dikurangi -${qty}. Sisa: ${barangBaru?.stok}`);
                } catch (err) {
                    console.error('   ❌ Error kurangi stok:', err.response?.data || err.message);
                    const detail = err.response?.data?.detail || err.response?.data?.message || err.message;
                    await sock.sendMessage(from, { text: `❌ Gagal kurangi stok: ${detail}` }, { quoted: msg });
                }
                continue;
            }

            // ========================================================
            // 4. KONFIRMASI PESANAN ONLINE OLEH ADMIN
            // Cukup balas: "YA", "ACC", "OK", "KIRIM", atau "KONFIRMASI#WA-..."
            // ========================================================
            const isConfirmCmd =
                cleanText === 'ya' ||
                cleanText === 'acc' ||
                cleanText === 'ok' ||
                cleanText === 'kirim' ||
                cleanText === 'setuju' ||
                cleanText === '1' ||
                cleanText.startsWith('acc ') ||
                cleanText.startsWith('ya ') ||
                cleanText.startsWith('konfirmasi ') ||
                cleanText.startsWith('konfirmasi#') ||
                cleanText.startsWith('acc#');

            if (isConfirmCmd) {
                if (!isFromAdmin) {
                    await sock.sendMessage(from, { text: '⚠️ Hanya Admin Warung Ibu Beti yang berhak mengonfirmasi pesanan.' }, { quoted: msg });
                    continue;
                }

                let targetOrder = 'latest';
                if (cleanText.includes('#')) {
                    targetOrder = text.split('#')[1].trim().toUpperCase();
                } else if (cleanText.includes(' ')) {
                    targetOrder = text.split(' ')[1].trim().toUpperCase();
                }

                try {
                    console.log(`   ⚡ [KONFIRMASI ADMIN] Memproses konfirmasi pesanan: ${targetOrder}...`);
                    const resKonfirm = await axios.post(`${API_BASE_URL}/wa/pesanan/${encodeURIComponent(targetOrder)}/konfirmasi`);
                    const dataPesanan = resKonfirm.data?.data;
                    const nomorPesanan = dataPesanan?.nomor_pesanan_wa || targetOrder;
                    const orderId = dataPesanan?.id || '';

                    const customerPhone = dataPesanan?.nomor_telepon;
                    const customerName = dataPesanan?.nama_pelanggan || 'Pelanggan';
                    const customerAddress = dataPesanan?.alamat_antar || 'Alamat Toko';
                    const totalNilai = dataPesanan?.total_nilai ? Number(dataPesanan.total_nilai).toLocaleString('id-ID') : '-';

                    const itemList = Array.isArray(dataPesanan?.items) ? dataPesanan.items : [];
                    let ringkasanStok = '';
                    if (itemList.length > 0) {
                        ringkasanStok = itemList.map((it) => {
                            const sisa = it?.barang?.stok !== undefined ? `${it.barang.stok} ${it.barang.satuan || 'unit'}` : 'terpotong';
                            return `   • ${it.nama_barang || it.sku} (-${it.qty}) -> Sisa stok web: *${sisa}*`;
                        }).join('\n');
                    } else {
                        ringkasanStok = '   • Stok gudang dan web resmi terpotong otomatis.';
                    }

                    // 1. Balas ke Chat Admin
                    const adminConfirmMsg =
`✅ *PESANAN #${orderId} (${nomorPesanan}) RESMI DIKONFIRMASI!*

• Pelanggan : *${customerName}* (+${customerPhone})
• Total COD : *Rp ${totalNilai}*
• Status    : *Dikonfirmasi & Siap Dikirim*

📉 *Stok Web & WA Tersinkronisasi:*
${ringkasanStok}`;

                    await sock.sendMessage(from, { text: adminConfirmMsg }, { quoted: msg });

                    const originInfo = orderOrigins.get(nomorPesanan) || orderOrigins.get(String(orderId));

                    // 2. Kirim Notifikasi Pengiriman ke WhatsApp Pembeli Asli (pertahankan JID asli @lid / @s.whatsapp.net)
                    const fallbackJid = customerPhone ? `${customerPhone.replace(/[^0-9]/g, '')}@s.whatsapp.net` : '';
                    const targetCustomerJid = (!originInfo?.isGroup && originInfo?.from)
                        ? originInfo.from
                        : (originInfo?.senderJid || fallbackJid);

                    if (targetCustomerJid) {
                        const buyerNotifyMsg =
`🚚 *PESANAN ANDA TELAH DIKONFIRMASI & SIAP DIKIRIM!*

Halo Kak *${customerName}*,
Kabar baik! Pesanan Anda dengan nomor *${nomorPesanan}* telah disetujui oleh Warung Ibu Beti.
Paket sembako sedang disiapkan dan segera meluncur ke alamat Anda:
📍 *${customerAddress}*

💵 *Total Tagihan COD:* *Rp ${totalNilai}*
_Mohon siapkan uang pas saat kurir tiba di lokasi._

Terima kasih banyak telah berbelanja di Warung Ibu Beti! 🙏`;

                        try {
                            await sock.sendMessage(targetCustomerJid, { text: buyerNotifyMsg });
                            console.log(`   📲 Notifikasi pengiriman terkirim ke WhatsApp pelanggan: ${targetCustomerJid}`);
                        } catch (sendErr) {
                            console.warn('   ⚠️ Gagal kirim ke nomor pelanggan:', sendErr.message);
                        }
                    }

                    // 3. Jika Pesanan Berasal dari Grup WhatsApp, Umumkan di Grup
                    if (originInfo && originInfo.isGroup && originInfo.from !== from) {
                        const groupAnnouncement =
`🚚 *PESANAN #${orderId} (${nomorPesanan}) TELAH DIKONFIRMASI!*

Pesanan dari Kak @${originInfo.senderJid.replace(/@.+/, '')} telah disetujui oleh Warung Ibu Beti dan sedang dalam perjalanan ke alamat pemesan.
Terima kasih telah berbelanja! 🙏`;
                        try {
                            await sock.sendMessage(originInfo.from, { text: groupAnnouncement, mentions: [originInfo.senderJid] });
                            console.log('   📢 Pengumuman konfirmasi dikirim ke grup WhatsApp');
                        } catch (_) {}
                    }
                } catch (err) {
                    console.error('   ❌ Gagal konfirmasi pesanan:', err.response?.data || err.message);
                    const detail = err.response?.data?.detail || err.response?.data?.message || err.message;
                    await sock.sendMessage(from, { text: `❌ *KONFIRMASI GAGAL:* ${detail}` }, { quoted: msg });
                }
                continue;
            }

            // ========================================================
            // 5. TOLAK PESANAN ONLINE OLEH ADMIN
            // Cukup balas: "TOLAK", "BATAL", atau "TOLAK#WA-..."
            // ========================================================
            const isRejectCmd =
                cleanText === 'tolak' ||
                cleanText === 'batal' ||
                cleanText === 'reject' ||
                cleanText === '0' ||
                cleanText.startsWith('tolak ') ||
                cleanText.startsWith('batal ') ||
                cleanText.startsWith('tolak#') ||
                cleanText.startsWith('batal#');

            if (isRejectCmd) {
                if (!isFromAdmin) {
                    await sock.sendMessage(from, { text: '⚠️ Hanya Admin yang dapat membatalkan pesanan.' }, { quoted: msg });
                    continue;
                }

                let targetOrder = 'latest';
                if (cleanText.includes('#')) {
                    targetOrder = text.split('#')[1].trim().toUpperCase();
                } else if (cleanText.includes(' ')) {
                    targetOrder = text.split(' ')[1].trim().toUpperCase();
                }

                try {
                    const resTolak = await axios.post(`${API_BASE_URL}/wa/pesanan/${encodeURIComponent(targetOrder)}/tolak`);
                    const dataPesanan = resTolak.data?.data;
                    const nomorPesanan = dataPesanan?.nomor_pesanan_wa || targetOrder;
                    const orderId = dataPesanan?.id || '';
                    const customerPhone = dataPesanan?.nomor_telepon;
                    const originInfo = orderOrigins.get(nomorPesanan) || orderOrigins.get(String(orderId));

                    await sock.sendMessage(from, { text: `🚫 Pesanan *${nomorPesanan}* berhasil ditolak/dibatalkan.` }, { quoted: msg });

                    const fallbackJid = customerPhone ? `${customerPhone.replace(/[^0-9]/g, '')}@s.whatsapp.net` : '';
                    const targetCustomerJid = (!originInfo?.isGroup && originInfo?.from)
                        ? originInfo.from
                        : (originInfo?.senderJid || fallbackJid);

                    if (targetCustomerJid) {
                        await sock.sendMessage(targetCustomerJid, {
                            text: `Mohon maaf Kak, pesanan Anda *${nomorPesanan}* belum dapat kami penuhi saat ini dan telah dibatalkan oleh Admin Warung Ibu Beti.`
                        });
                    }
                } catch (err) {
                    await sock.sendMessage(from, { text: '❌ Gagal membatalkan: ' + (err.response?.data?.message || err.message) }, { quoted: msg });
                }
                continue;
            }

            // ========================================================
            // 6. PEMESANAN ONLINE DARI PELANGGAN
            // Format: PESAN#Nama#Alamat#SKU#Qty
            // ========================================================
            if (cleanText.startsWith('pesan#') || cleanText.startsWith('order#')) {
                if (!isGroup && !msg.key.fromMe) {
                    welcomedUsers.set(from, Date.now());
                }
                const parts = text.split('#').map(p => p.trim());
                if (parts.length < 5) {
                    const errorMsg =
`⚠️ *Format Pemesanan Kurang Lengkap!*

Gunakan format:
*PESAN#Nama#Alamat#Kode SKU#Jumlah*

_Contoh:_
*PESAN#Ibu Siti#Jl. Melati No. 5#BRS-PREM-5KG#2*

_(Ketik *menu* untuk melihat seluruh kode SKU & harga barang yang tersedia)_`;
                    await sock.sendMessage(from, { text: errorMsg }, { quoted: msg });
                    continue;
                }

                const nama = parts[1];
                const alamat = parts[2];
                const sku = parts[3].toUpperCase();
                const qty = parseInt(parts[4], 10);

                if (isNaN(qty) || qty <= 0) {
                    await sock.sendMessage(from, { text: '⚠️ Jumlah pesanan (qty) harus berupa angka positif!' }, { quoted: msg });
                    continue;
                }

                console.log(`   ⏳ Meneruskan pesanan awal ke API (${API_BASE_URL}/wa/pesanan)...`);
                try {
                    const payload = {
                        nomor_telepon: senderNumber,
                        nama_pelanggan: nama,
                        alamat_antar: alamat,
                        metode_bayar: 'tunai',
                        items: [
                            { sku: sku, qty: qty }
                        ]
                    };

                    const response = await axios.post(`${API_BASE_URL}/wa/pesanan`, payload, {
                        headers: { 'Content-Type': 'application/json' },
                        timeout: 5000
                    });

                    const resData = response.data?.data;
                    const nomorPesanan = resData?.nomor_pesanan_wa || 'WA-' + Date.now();
                    const orderId = resData?.id || '';
                    const totalNilai = resData?.total_nilai ? Number(resData.total_nilai).toLocaleString('id-ID') : '-';

                    // 1. Kirim Respons ke Pembeli (Status: Menunggu Konfirmasi, Stok Belum Terpotong)
                    const pembeliMsg =
`⏳ *PESANAN DITERIMA & MENUNGGU KONFIRMASI ADMIN*

📋 *Rincian Pesanan:*
• No. Antrean : *#${orderId}* (${nomorPesanan})
• Nama Pemesan: *${nama}*
• Alamat Antar: *${alamat}*
• Total Tagihan: *Rp ${totalNilai}*
• Metode Bayar : *Tunai saat terima barang (COD)*
• Status       : *Menunggu Persetujuan Admin*

⚠️ _Catatan: Stok belum berkurang. Admin kami sedang memverifikasi pesanan Anda. Kami akan mengirim chat konfirmasi saat barang siap dikirim!_ 🙏`;

                    await sock.sendMessage(from, { text: pembeliMsg, mentions: isGroup ? [senderJid] : [] }, { quoted: msg });
                    console.log(`   ✅ Pesanan #${orderId} (${nomorPesanan}) dicatat pending. Menunggu konfirmasi admin.`);

                    // Catat asal chat pesanan untuk pengiriman notifikasi grup saat dikonfirmasi
                    orderOrigins.set(nomorPesanan, { from, senderJid, pushName, isGroup });
                    if (orderId) orderOrigins.set(String(orderId), { from, senderJid, pushName, isGroup });

                    // 2. Kirim Notifikasi Tiket Persetujuan ke Chat Pribadi Admin
                    if (adminJid) {
                        const adminAlertMsg =
`🔔 *ADA PESANAN ONLINE BARU!*

📋 *Rincian Pesanan:*
• Antrean: *#${orderId}* (${nomorPesanan})
• Pembeli: *${nama}* (+${senderNumber})
• Alamat : *${alamat}*
• Barang : *${sku}* (${qty} unit)
• Total  : *Rp ${totalNilai} (COD)*

⚠️ _Stok online BELUM terpotong sampai Anda setujui._

👉 *CARA KONFIRMASI (SANGAT MUDAH):*
Cukup balas chat ini:
Ketik: *YA* atau *ACC*
_(Untuk langsung setujui pesanan ini & potong stok di web)_

Atau ketik: *TOLAK* (untuk membatalkan)`;

                        await sock.sendMessage(adminJid, { text: adminAlertMsg });
                        console.log(`   🔔 Notifikasi persetujuan pesanan #${orderId} terkirim ke WhatsApp Admin (+${adminPhone})`);
                    }
                } catch (err) {
                    console.error('   ❌ Error posting pesanan:', err.response?.data || err.message);

                    if (err.response?.status === 422) {
                        const errData = err.response.data;
                        const sisaStok = errData.stok_tersedia !== undefined ? errData.stok_tersedia : 0;
                        const tolakMsg =
`❌ *PESANAN DITOLAK: STOK TIDAK MENCUKUPI!*

Mohon maaf, stok barang yang Anda pesan tidak mencukupi atau sudah habis terjual!
• Sisa Stok Tersedia: *${sisaStok} unit*
• Alasan: _${errData.detail || 'Stok tidak mencukupi'}_

💡 _Silakan kurangi jumlah pesanan Anda atau ketik *menu* untuk melihat semua barang dan sisa stok terkini._`;
                        await sock.sendMessage(from, { text: tolakMsg }, { quoted: msg });
                    } else {
                        const detail = err.response?.data?.message || err.message;
                        const gagalMsg =
`❌ *PESANAN GAGAL DIPROSES*

Kendala: _${detail}_
Ketik *menu* atau *stok* untuk melihat kode SKU barang yang benar.`;
                        await sock.sendMessage(from, { text: gagalMsg }, { quoted: msg });
                    }
                }
                continue;
            }

            // ========================================================
            // 7. AUTO-WELCOME CHAT PERTAMA & FALLBACK CHAT PRIBADI
            // (Tidak membalas grup atau chat pribadi admin sendiri)
            // ========================================================
            if (!isGroup && !msg.key.fromMe) {
                const now = Date.now();
                const lastWelcomed = welcomedUsers.get(from);
                const isFirstOrExpired = !lastWelcomed || (now - lastWelcomed) > WELCOME_COOLDOWN_MS;

                if (isFirstOrExpired) {
                    welcomedUsers.set(from, now);
                    try {
                        const welcomeMsg = await buildMenuMessage(pushName, false, true);
                        await sock.sendMessage(from, { text: welcomeMsg }, { quoted: msg });
                    } catch (err) {
                        console.error('   ❌ Gagal mengirim sambutan otomatis:', err.response?.data || err.message);
                        await sock.sendMessage(from, {
                            text:
`👋 *Halo Kak ${pushName}, selamat datang di Warung Ibu Beti!*
Ketik salah satu perintah berikut:
• *menu* -> Lihat katalog & harga barang
• *stok* -> Cek sisa stok sembako
• *PESAN#Nama#Alamat#Kode SKU#Jumlah* -> Pesan barang`
                        }, { quoted: msg });
                    }
                } else {
                    await sock.sendMessage(from, {
                        text:
`Maaf Kak *${pushName}*, pesan belum dikenali sebagai perintah.
Silakan ketik:
• *menu* -> Lihat daftar barang & kode SKU
• *stok* -> Cek sisa stok terbaru
• *PESAN#Nama#Alamat#Kode SKU#Jumlah* -> Kirim pesanan`
                    }, { quoted: msg });
                }
            }
        }
    });

    return sock;
}

// Login ke Backend API lebih dulu (tidak fatal bila backend baru menyala, akan otomatis coba ulang saat chat masuk)
loginApi()
    .catch((err) => {
        console.warn(`⚠️ Login awal API gagal (${err.message}). Bot akan otomatis login ulang saat pesan pertama masuk.`);
    })
    .finally(() => {
        connectToWhatsApp().catch((err) => {
            console.error('Fatal Error saat memulai Baileys:', err);
        });
    });
