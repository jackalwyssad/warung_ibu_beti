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
 * Mengambil seluruh daftar kategori produk dari Backend Laravel (/api/v1/kategori).
 */
async function fetchAllKategori() {
    try {
        const res = await apiRequest('get', '/kategori');

        return Array.isArray(res.data?.data) ? res.data.data : [];
    } catch (err) {
        console.warn('   ⚠️ Gagal memuat daftar kategori:', err?.response?.data || err?.message || err);
        return [];
    }
}

/**
 * Membangun pesan katalog & panduan perintah (dipakai oleh 'menu', 'menu <kategori>', dan sambutan chat pertama).
 */
async function buildMenuMessage(pushName, isFromAdmin, isWelcome = false, kategoriFilter = '') {
    const [allBarang, kategoriList] = await Promise.all([
        fetchAllBarang(),
        fetchAllKategori(),
    ]);

    const categoryMap = new Map(
        kategoriList.map(k => [String(k.slug || '').toLowerCase(), k.nama])
    );

    const normalizedFilter = String(kategoriFilter || '').trim().toLowerCase();
    let matchedSlug = normalizedFilter;
    if (normalizedFilter) {
        const matchedKat = kategoriList.find(
            k => String(k.slug || '').toLowerCase() === normalizedFilter ||
                String(k.nama || '').toLowerCase() === normalizedFilter
        );
        if (matchedKat) {
            matchedSlug = String(matchedKat.slug).toLowerCase();
        }
    }

    const barangList = matchedSlug
        ? allBarang.filter(b => {
            const itemSlug = String(b.kategori || 'sembako').toLowerCase();
            const itemLabel = String(categoryMap.get(itemSlug) || itemSlug).toLowerCase();
            return itemSlug === matchedSlug || itemLabel === normalizedFilter;
        })
        : allBarang;

    const filterLabel = matchedSlug
        ? (categoryMap.get(matchedSlug) || kategoriFilter)
        : '';

    const contohItem = barangList.find(b => Number(b.stok) > 0) || allBarang.find(b => Number(b.stok) > 0) || allBarang[0];
    const contohItem2 = barangList.find(b => b.sku !== contohItem?.sku && Number(b.stok) > 0)
        || allBarang.find(b => b.sku !== contohItem?.sku && Number(b.stok) > 0)
        || allBarang.find(b => b.sku !== contohItem?.sku);
    const contohSku = contohItem?.sku || 'BRS-PREM-5KG';
    const contohSku2 = contohItem2?.sku || 'MNY-GRG-2L';

    let balasan = isWelcome
        ? `👋 *Halo Kak ${pushName}, selamat datang di Warung Ibu Beti!*\n` +
          `Berikut panduan perintah yang bisa langsung Kakak ketik di chat ini:\n\n` +
          `📌 *Perintah Tersedia:*\n` +
          `• Ketik *menu* -> Lihat semua katalog barang & harga terbaru\n` +
          `• Ketik *pesan* atau *menu pesan* -> Ambil template formulir pemesanan siap salin\n` +
          `• Ketik *kategori* -> Lihat daftar kategori barang\n` +
          `• Ketik *menu <kategori>* -> Filter barang per kategori (misal: *menu sembako*)\n` +
          `• Ketik *stok* -> Cek sisa stok sembako real-time\n` +
          `• Ketik *PESAN#Nama#Alamat#SKU#Jumlah* -> Langsung buat pesanan\n\n`
        : `🏪 *SELAMAT DATANG DI WARUNG IBU BETI!*\n` +
          `Layanan Pemesanan Sembako (Katalog Real-Time Tersinkronisasi dengan Web).\n\n`;

    balasan += filterLabel
        ? `📋 *Katalog Kategori "${filterLabel}" (${barangList.length} item):*\n`
        : `📋 *Daftar Katalog Saat Ini (${barangList.length} item):*\n`;

    if (barangList.length === 0) {
        balasan += filterLabel
            ? `\n⚠️ Belum ada barang pada kategori *${filterLabel}*.\nKetik *kategori* untuk melihat kategori tersedia atau *menu* untuk semua barang.\n`
            : `\n⚠️ Katalog sembako sedang kosong.\n`;
    } else {
        barangList.forEach((b, idx) => {
            const sisa = Number(b.stok);
            const statusStok = sisa > 0
                ? `*${sisa} ${b.satuan || 'unit'}*`
                : `*HABIS (0 ${b.satuan || 'unit'})*`;
            const katSlug = String(b.kategori || 'sembako').toLowerCase();
            const katNama = categoryMap.get(katSlug) || katSlug;
            balasan += `\n${idx + 1}. *${b.nama_barang}* [${katNama}]\n`;
            balasan += `   • Kode SKU: \`${b.sku}\`\n`;
            balasan += `   • Harga: Rp ${Number(b.harga_jual).toLocaleString('id-ID')} / ${b.satuan || 'unit'}\n`;
            balasan += `   • Stok: ${statusStok}\n`;
        });
    }

    if (kategoriList.length > 0) {
        const daftarKat = kategoriList.map(k => `*${k.nama}*`).join(', ');
        balasan += `\n🏷️ *Kategori Tersedia:* ${daftarKat}\n_(Ketik *menu <kategori>* untuk menyaring, misal: *menu sembako*)_\n`;
    }

    balasan += `\n🛒 *Format Pemesanan Pembeli:*\n` +
        `• *1 barang:* \`PESAN#Nama#Alamat#Kode SKU#Jumlah\`\n` +
        `• *Lebih dari 1 barang (pakai koma):* \`PESAN#Nama#Alamat#SKU1,SKU2#Qty1,Qty2\`\n\n` +
        `_Contoh siap salin (1 barang):_\n` +
        `*PESAN#${pushName}#Jl. Mawar No. 14 Bandung#${contohSku}#1*\n` +
        `_Contoh siap salin (banyak barang):_\n` +
        `*PESAN#${pushName}#Jl. Mawar No. 14 Bandung#${contohSku},${contohSku2}#2,1*\n\n` +
        `_Mau lebih mudah? Ketik *pesan* atau *menu pesan* untuk mendapat 2 versi template formulir siap salin._`;

    if (isFromAdmin) {
        balasan += `\n\n⚙️ *MENU KHUSUS ADMIN TOKO:*
• Transaksi Kasir Offline: *OFFLINE#${contohSku}#1*
• Restock / Tambah Stok: *RESTOCK#${contohSku}#10*
• Kurangi Stok (Kadaluarsa/Rusak): *KURANGI#${contohSku}#2#Kadaluarsa*
• Konfirmasi Kirim Pesanan: *YA* atau *KONFIRMASI#WA-XXXXX*
• Tolak Pesanan (+ alasan otomatis): *TOLAK* atau *TOLAK#Alasan*
• Cek Stok Real-Time: *stok* | Cek Kategori: *kategori*
_(Semua perintah & SKU bebas huruf besar/kecil, pesan TOLAK di chat pelanggan otomatis disembunyikan)_`;
    }

    return balasan;
}

/**
 * Membangun pesan panduan pemesanan dan 2 versi template formulir terpisah (1 barang & multi-barang) yang mudah disalin pelanggan.
 */
async function buildOrderTemplateMessages(pushName) {
    const allBarang = await fetchAllBarang();
    const tersedia = allBarang.filter(b => Number(b.stok) > 0);
    const tampilList = tersedia.length > 0 ? tersedia : allBarang;
    const contohItem1 = tampilList[0];
    const contohItem2 = tampilList.find(b => b.sku !== contohItem1?.sku)
        || allBarang.find(b => b.sku !== contohItem1?.sku);
    const contohSku1 = contohItem1?.sku || 'BRS-PREM-5KG';
    const contohSku2 = contohItem2?.sku || 'MNY-GRG-2L';

    let guideText = `📝 *MENU PEMESANAN WARUNG IBU BETI*\n` +
        `Tersedia *2 versi template* di bawah pesan ini (untuk *1 barang* dan *lebih dari 1 barang*). Salin salah satu, isi datanya, lalu kirim kembali ke chat ini.\n\n`;

    if (tampilList.length > 0) {
        guideText += `🏷️ *Daftar Kode SKU Tersedia:*\n`;
        tampilList.forEach((b, idx) => {
            guideText += `${idx + 1}. \`${b.sku}\` - *${b.nama_barang}* (Rp ${Number(b.harga_jual).toLocaleString('id-ID')} | Stok: ${b.stok} ${b.satuan || 'unit'})\n`;
        });
        guideText += `\n`;
    }

    guideText += `💡 *Contoh 1 - Pesan 1 Barang:*\n` +
        `*FORM PESANAN WARUNG IBU BETI*\n` +
        `Nama: ${pushName}\n` +
        `Alamat: Jl. Mawar No. 14 Bandung\n` +
        `SKU: ${contohSku1}\n` +
        `Jumlah: 2\n` +
        `⚡ _Format 1 baris:_ *PESAN#${pushName}#Jl. Mawar No. 14 Bandung#${contohSku1}#2*\n\n` +
        `💡 *Contoh 2 - Pesan Lebih dari 1 Barang (pisahkan dengan koma):*\n` +
        `*FORM PESANAN WARUNG IBU BETI (MULTI-BARANG)*\n` +
        `Nama: ${pushName}\n` +
        `Alamat: Jl. Mawar No. 14 Bandung\n` +
        `SKU: ${contohSku1}, ${contohSku2}\n` +
        `Jumlah: 2, 1\n` +
        `⚡ _Format 1 baris:_ *PESAN#${pushName}#Jl. Mawar No. 14 Bandung#${contohSku1},${contohSku2}#2,1*\n\n` +
        `👇 _Silakan salin salah satu template kosong di bawah ini:_`;

    const copyableTemplateSingle =
`*FORM PESANAN WARUNG IBU BETI*
Nama: 
Alamat: 
SKU: 
Jumlah: `;

    const copyableTemplateMulti =
`*FORM PESANAN WARUNG IBU BETI (MULTI-BARANG)*
Nama: 
Alamat: 
SKU: , 
Jumlah: , `;

    return { guideText, copyableTemplateSingle, copyableTemplateMulti };
}

/**
 * Mem-parsing daftar SKU dan jumlah yang dipisahkan koma menjadi array items tergabung.
 */
function parseItemsLists(skuRaw, qtyRaw) {
    const skus = String(skuRaw || '')
        .split(',')
        .map(s => s.replace(/[`*]/g, '').trim().toUpperCase())
        .filter(Boolean);
    const qtys = String(qtyRaw || '')
        .split(',')
        .map(q => q.replace(/[`*]/g, '').trim())
        .filter(Boolean);

    const missingSku = skus.length === 0;
    const missingQty = qtys.length === 0;

    if (missingSku || missingQty) {
        return {
            items: [],
            missingSku,
            missingQty,
            mismatchCount: false,
            skuCount: skus.length,
            qtyCount: qtys.length,
            invalidQty: false,
        };
    }

    if (skus.length !== qtys.length) {
        return {
            items: [],
            missingSku: false,
            missingQty: false,
            mismatchCount: true,
            skuCount: skus.length,
            qtyCount: qtys.length,
            invalidQty: false,
        };
    }

    const parsedItems = [];
    for (let i = 0; i < skus.length; i += 1) {
        const qtyMatch = qtys[i].match(/^(\d+)(?:\s+[a-zA-Z]+)?$/);
        const qty = qtyMatch ? Number.parseInt(qtyMatch[1], 10) : NaN;
        if (Number.isNaN(qty) || qty <= 0) {
            return {
                items: [],
                missingSku: false,
                missingQty: false,
                mismatchCount: false,
                skuCount: skus.length,
                qtyCount: qtys.length,
                invalidQty: true,
            };
        }
        parsedItems.push({ sku: skus[i], qty });
    }

    // Gabungkan SKU duplikat agar jumlahnya dijumlahkan rapi
    const mergedMap = new Map();
    for (const item of parsedItems) {
        mergedMap.set(item.sku, (mergedMap.get(item.sku) || 0) + item.qty);
    }
    const items = [...mergedMap.entries()].map(([sku, qty]) => ({ sku, qty }));

    return {
        items,
        missingSku: false,
        missingQty: false,
        mismatchCount: false,
        skuCount: skus.length,
        qtyCount: qtys.length,
        invalidQty: false,
    };
}

/**
 * Mem-parsing pesanan (1 barang maupun multi-barang dipisahkan koma)
 * baik dari format 1 baris (PESAN#Nama#Alamat#SKU1,SKU2#Qty1,Qty2)
 * maupun dari template formulir multi-baris (Nama:, Alamat:, SKU:, Jumlah:).
 */
function parseOrderInput(text) {
    const trimmed = String(text || '').trim();
    if (!trimmed) return null;

    if (/^(pesan|order)\s*#/i.test(trimmed)) {
        const parts = trimmed.split('#').map(p => p.trim());
        const nama = parts[1] || '';
        const alamat = parts[2] || '';
        const skuRaw = parts[3] || '';
        const qtyRaw = parts[4] || '';
        const parsedLists = parseItemsLists(skuRaw, qtyRaw);

        const missingFields = [];
        if (!nama) missingFields.push('Nama');
        if (!alamat) missingFields.push('Alamat');
        if (parsedLists.missingSku) missingFields.push('SKU');
        if (parsedLists.missingQty) missingFields.push('Jumlah');

        const valid = missingFields.length === 0 && !parsedLists.mismatchCount && !parsedLists.invalidQty;

        return {
            valid,
            format: 'hash',
            nama,
            alamat,
            items: valid ? parsedLists.items : [],
            sku: parsedLists.items[0]?.sku || skuRaw.replace(/[`*]/g, '').trim().toUpperCase(),
            qty: parsedLists.items[0]?.qty || 0,
            missingFields,
            mismatchCount: parsedLists.mismatchCount,
            skuCount: parsedLists.skuCount,
            qtyCount: parsedLists.qtyCount,
            invalidQty: parsedLists.invalidQty,
        };
    }

    const lines = trimmed.split(/\r?\n/);
    const hasFormHeader = lines.some(l => /^\*?\s*form\s+pesanan\b/i.test(l.trim()));
    const fields = { nama: '', alamat: '', sku: '', jumlah: '' };
    let recognizedKeyCount = 0;

    for (const line of lines) {
        const match = line.match(/^\s*(?:[-•*]\s*)?(nama(?:\s+pemesan|\s+pelanggan|\s+lengkap)?|alamat(?:\s+antar|\s+lengkap)?|kode\s+sku|sku|kode\s+barang|jumlah(?:\s+pesan)?|qty)\s*[:=]\s*(.*)$/i);
        if (!match) continue;

        recognizedKeyCount += 1;
        const keyRaw = match[1].toLowerCase().replace(/\s+/g, ' ');
        const val = match[2].replace(/[`*]/g, '').trim();

        if (keyRaw.startsWith('nama')) {
            fields.nama = val;
        } else if (keyRaw.startsWith('alamat')) {
            fields.alamat = val;
        } else if (keyRaw === 'sku' || keyRaw === 'kode sku' || keyRaw === 'kode barang') {
            fields.sku = val.toUpperCase();
        } else if (keyRaw.startsWith('jumlah') || keyRaw === 'qty') {
            fields.jumlah = val;
        }
    }

    if (!hasFormHeader && recognizedKeyCount < 2) {
        return null;
    }

    const cleanVal = (v) => (!v || v === '-' ? '' : v);
    const nama = cleanVal(fields.nama);
    const alamat = cleanVal(fields.alamat);
    const skuRaw = cleanVal(fields.sku);
    const qtyRaw = cleanVal(fields.jumlah);
    const parsedLists = parseItemsLists(skuRaw, qtyRaw);

    const missingFields = [];
    if (!nama) missingFields.push('Nama');
    if (!alamat) missingFields.push('Alamat');
    if (parsedLists.missingSku) missingFields.push('SKU');
    if (parsedLists.missingQty) missingFields.push('Jumlah');

    const valid = missingFields.length === 0 && !parsedLists.mismatchCount && !parsedLists.invalidQty;

    return {
        valid,
        format: 'form',
        nama,
        alamat,
        items: valid ? parsedLists.items : [],
        sku: parsedLists.items[0]?.sku || skuRaw,
        qty: parsedLists.items[0]?.qty || 0,
        missingFields,
        mismatchCount: parsedLists.mismatchCount,
        skuCount: parsedLists.skuCount,
        qtyCount: parsedLists.qtyCount,
        invalidQty: parsedLists.invalidQty,
    };
}

/**
 * Mengekstrak digit nomor telepon bersih dari JID WhatsApp (misal 628xxx:1@s.whatsapp.net -> 628xxx).
 */
function extractPhoneDigits(jid) {
    if (!jid || typeof jid !== 'string') return '';
    return jid.split('@')[0].split(':')[0].replace(/[^0-9]/g, '');
}

/**
 * Menyelesaikan identitas kontak pengirim agar @lid internal tidak ditampilkan sebagai nomor palsu (+63...).
 */
function resolveSenderIdentity(msg, from, isGroup, lidToPhone) {
    const senderJid = isGroup ? (msg.key.participant || msg.participant || from) : from;
    const rawId = senderJid ? senderJid.split('@')[0].split(':')[0] : '';
    const pnCandidate = isGroup
        ? (msg.key.participantPn || msg.key.senderPn)
        : (msg.key.senderPn || msg.key.participantPn);

    let phone = '';
    if (pnCandidate) {
        phone = extractPhoneDigits(pnCandidate);
        if (phone && senderJid && senderJid.endsWith('@lid')) {
            lidToPhone.set(senderJid, phone);
        }
    } else if (senderJid && senderJid.endsWith('@s.whatsapp.net')) {
        phone = extractPhoneDigits(senderJid);
    } else if (senderJid && lidToPhone.has(senderJid)) {
        phone = lidToPhone.get(senderJid);
    }

    if (phone) {
        return {
            senderJid,
            rawId,
            phone,
            isPhoneNumber: true,
            storedPhone: phone,
            displayContact: `+${phone}`,
        };
    }

    return {
        senderJid,
        rawId,
        phone: '',
        isPhoneNumber: false,
        storedPhone: rawId ? `lid:${rawId}` : 'unknown',
        displayContact: rawId ? `ID WA: ${rawId}` : '-',
    };
}

/**
 * Memformat tampilan kontak di balasan WhatsApp agar lid:xxx tidak tampil sebagai +lid:xxx.
 */
function formatContactLabel(rawPhone) {
    if (!rawPhone) return '-';
    const s = String(rawPhone).trim();
    if (s.startsWith('lid:')) {
        return `ID WA: ${s.slice(4)}`;
    }
    return `+${s.replace(/^\+/, '')}`;
}

/**
 * Membangun JID WhatsApp fallback dari nomor_telepon tersimpan (termasuk format lid:xxxx).
 */
function buildFallbackCustomerJid(rawPhone) {
    if (!rawPhone) return '';
    const s = String(rawPhone).trim();
    if (s.startsWith('lid:')) {
        const lidDigits = s.slice(4).replace(/[^0-9]/g, '');
        return lidDigits ? `${lidDigits}@lid` : '';
    }
    const digits = s.replace(/[^0-9]/g, '');
    return digits ? `${digits}@s.whatsapp.net` : '';
}

/**
 * Mengecek apakah error API berasal dari SKU yang tidak ditemukan di database barang.
 */
function isSkuNotFoundError(err) {
    const status = err?.response?.status;
    const data = err?.response?.data || {};
    if (status === 404) {
        return true;
    }
    if (status === 422 && data.title !== 'Stok Tidak Mencukupi' && data.stok_tersedia === undefined) {
        if (data.errors && Object.keys(data.errors).some(k => /^items\.\d+\.sku$/.test(k) || k === 'sku')) {
            return true;
        }
        const msg = String(data.message || data.detail || '').toLowerCase();
        if (msg.includes('sku')) {
            return true;
        }
    }
    return false;
}

/**
 * Mengambil kode SKU yang bermasalah dari error validasi items.<idx>.sku.
 */
function extractInvalidSkus(err, items) {
    const errors = err?.response?.data?.errors;
    if (errors && Array.isArray(items)) {
        const badSkus = [];
        for (const key of Object.keys(errors)) {
            const match = key.match(/^items\.(\d+)\.sku$/);
            if (match) {
                const idx = Number.parseInt(match[1], 10);
                if (items[idx]?.sku) {
                    badSkus.push(items[idx].sku);
                }
            }
        }
        if (badSkus.length > 0) {
            return [...new Set(badSkus)].join(', ');
        }
    }

    if (Array.isArray(items) && items.length > 0) {
        return items.map(it => it.sku).join(', ');
    }

    return '-';
}

/**
 * Membangun pesan error ramah ketika user memasukkan kode SKU yang tidak dikenali.
 */
async function buildSkuNotFoundMessage(wrongSku) {
    let daftarText = '';
    try {
        const barangList = await fetchAllBarang();
        if (barangList.length > 0) {
            daftarText = '\n\n📋 *Daftar Kode SKU yang Tersedia di Warung:*\n' +
                barangList.map((b, idx) => {
                    const sisa = Number(b.stok);
                    const labelStok = sisa > 0 ? `${sisa} ${b.satuan || 'unit'}` : 'HABIS';
                    return `${idx + 1}. \`${b.sku}\` - *${b.nama_barang}* (Stok: ${labelStok})`;
                }).join('\n');
        }
    } catch (_) {}

    return `❌ *KODE SKU TIDAK DITEMUKAN!*\n\n` +
        `Kode SKU \`${wrongSku}\` tidak terdaftar atau salah ketik.${daftarText}\n\n` +
        `💡 _Pastikan huruf dan tanda hubung \`-\` persis seperti daftar di atas, atau ketik *menu*._`;
}

const DEFAULT_TOLAK_REASON = 'Stok barang pesanan Anda baru saja habis terjual di toko fisik.';

function getJidUserPart(jid) {
    if (!jid || typeof jid !== 'string') return '';
    return jid.split('@')[0].split(':')[0];
}

function isAdminSelfChat(from, adminJid, adminLid) {
    const fromBase = getJidUserPart(from);
    const adminPhoneBase = getJidUserPart(adminJid);
    const adminLidBase = getJidUserPart(adminLid);
    return Boolean(
        (adminPhoneBase && fromBase === adminPhoneBase) ||
        (adminLidBase && fromBase === adminLidBase)
    );
}

function findLatestOrderForChat(orderOrigins, chatJid) {
    for (const [, info] of [...orderOrigins.entries()].reverse()) {
        if (info?.from === chatJid && info?.nomorPesanan) {
            return info.nomorPesanan;
        }
    }
    return null;
}

function parseTolakCommand(text) {
    const clean = text.trim().toLowerCase();
    if (['tolak', 'batal', 'reject', '0'].includes(clean)) {
        return { targetOrder: 'latest', alasan: DEFAULT_TOLAK_REASON };
    }

    if (text.includes('#')) {
        const parts = text.split('#').map(p => p.trim());
        const p1 = parts[1] || '';
        const p2 = parts.slice(2).join('#').trim();
        if (!p1) {
            return { targetOrder: 'latest', alasan: p2 || DEFAULT_TOLAK_REASON };
        }
        const looksLikeOrderRef = /^wa-/i.test(p1) || /^\d+$/.test(p1);
        if (looksLikeOrderRef) {
            return {
                targetOrder: p1.toUpperCase(),
                alasan: p2 || DEFAULT_TOLAK_REASON,
            };
        }
        return {
            targetOrder: 'latest',
            alasan: parts.slice(1).join('#').trim() || DEFAULT_TOLAK_REASON,
        };
    }

    const spaceParts = text.trim().split(/\s+/);
    const arg1 = (spaceParts[1] || '').trim();
    const rest = spaceParts.slice(2).join(' ').trim();
    if (!arg1) {
        return { targetOrder: 'latest', alasan: DEFAULT_TOLAK_REASON };
    }
    if (/^wa-/i.test(arg1) || /^\d+$/.test(arg1)) {
        return {
            targetOrder: arg1.toUpperCase(),
            alasan: rest || DEFAULT_TOLAK_REASON,
        };
    }
    return {
        targetOrder: 'latest',
        alasan: spaceParts.slice(1).join(' ').trim() || DEFAULT_TOLAK_REASON,
    };
}

function buildCustomerCancelMessage(namaPelanggan, nomorPesanan, alasan) {
    const nama = namaPelanggan || 'Kak';
    return `🚫 *MOHON MAAF, PESANAN TIDAK DAPAT DIPROSES*\n\n` +
        `Halo Kak *${nama}*, pesanan Anda (*${nomorPesanan}*) terpaksa kami batalkan.\n` +
        `📌 *Alasan:* ${alasan}\n\n` +
        `💡 _Silakan ketik *stok* atau *menu* untuk melihat barang dan sisa stok terkini yang masih tersedia. Terima kasih pengertiannya!_ 🙏`;
}

async function hideAdminCommandMessage(sock, from, msg, inCustomerChat) {
    if (!inCustomerChat || !msg?.key) return false;
    try {
        await sock.sendMessage(from, { delete: msg.key });
        return true;
    } catch (delErr) {
        console.warn('   ⚠️ Gagal menyembunyikan pesan perintah admin:', delErr?.message || delErr);
        return false;
    }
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
    let adminLid = '';
    let isSocketOpen = false;
    let autoCancelTimer = null;
    let isPollingAutoCancel = false;
    // Simpan riwayat asal chat pesanan (apakah dari grup atau chat pribadi)
    const orderOrigins = new Map();
    // Peta @lid -> nomor telepon asli saat WhatsApp membagikan nomor pengirim
    const lidToPhone = new Map();
    // Simpan riwayat pelanggan pribadi yang sudah pernah disambut (cooldown 6 jam)
    const welcomedUsers = new Map();
    const WELCOME_COOLDOWN_MS = 6 * 60 * 60 * 1000;

    async function pollAutoCancelledOrders() {
        if (!isSocketOpen || isPollingAutoCancel) return;
        isPollingAutoCancel = true;

        try {
            const res = await apiRequest('get', '/wa/notifikasi-batal');
            const list = Array.isArray(res.data?.data) ? res.data.data : [];

            for (const notif of list) {
                const payload = notif?.payload || {};
                const nomorPesanan = payload.nomor_pesanan_wa || '-';
                const orderId = payload.pesanan_wa_id ? String(payload.pesanan_wa_id) : '';
                const namaPelanggan = payload.nama_pelanggan || 'Kak';
                const alasan = payload.alasan || DEFAULT_TOLAK_REASON;
                const originInfo = orderOrigins.get(nomorPesanan) || (orderId ? orderOrigins.get(orderId) : null);

                const fallbackJid = buildFallbackCustomerJid(payload.nomor_telepon);
                const targetCustomerJid = (!originInfo?.isGroup && originInfo?.from)
                    ? originInfo.from
                    : (originInfo?.senderJid || fallbackJid);

                if (targetCustomerJid) {
                    const cancelMsg = buildCustomerCancelMessage(namaPelanggan, nomorPesanan, alasan);
                    try {
                        if (originInfo?.isGroup && originInfo?.from) {
                            await sock.sendMessage(originInfo.from, {
                                text: `${cancelMsg}\n_(@${originInfo.senderJid.replace(/@.+/, '')})_`,
                                mentions: [originInfo.senderJid],
                            });
                        } else {
                            await sock.sendMessage(targetCustomerJid, { text: cancelMsg });
                        }
                        console.log(`   🚫 [AUTO-TOLAK STOK HABIS] Pesanan ${nomorPesanan} otomatis dibatalkan & pemberitahuan terkirim ke ${targetCustomerJid}`);
                    } catch (sendErr) {
                        console.warn(`   ⚠️ Gagal kirim notifikasi auto-tolak ${nomorPesanan}:`, sendErr?.message || sendErr);
                    }
                }

                try {
                    await apiRequest('post', `/wa/notifikasi-batal/${notif.id}/terkirim`);
                } catch (ackErr) {
                    console.warn(`   ⚠️ Gagal menandai notifikasi auto-tolak #${notif.id} terkirim:`, ackErr?.message || ackErr);
                }
            }
        } catch (err) {
            if (err?.response?.status !== 401) {
                console.warn('   ⚠️ Gagal polling notifikasi pembatalan otomatis:', err?.message || err);
            }
        } finally {
            isPollingAutoCancel = false;
        }
    }

    sock.ev.on('chats.phoneNumberShare', ({ lid, jid }) => {
        const phone = extractPhoneDigits(jid);
        if (lid && phone) {
            lidToPhone.set(lid, phone);
        }
    });

    const recordContactMappings = (contacts) => {
        if (!Array.isArray(contacts)) return;
        for (const c of contacts) {
            if (c?.lid && c?.id && c.id.endsWith('@s.whatsapp.net')) {
                const phone = extractPhoneDigits(c.id);
                if (phone) {
                    lidToPhone.set(c.lid, phone);
                }
            }
        }
    };
    sock.ev.on('contacts.upsert', recordContactMappings);
    sock.ev.on('contacts.update', recordContactMappings);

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
            isSocketOpen = false;
            if (autoCancelTimer) {
                clearInterval(autoCancelTimer);
                autoCancelTimer = null;
            }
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
            isSocketOpen = true;
            adminPhone = extractPhoneDigits(jidNormalizedUser(sock.user?.id || ''));
            adminJid = adminPhone ? `${adminPhone}@s.whatsapp.net` : '';
            adminLid = sock.user?.lid ? jidNormalizedUser(sock.user.lid) : '';

            if (autoCancelTimer) {
                clearInterval(autoCancelTimer);
            }
            autoCancelTimer = setInterval(() => {
                pollAutoCancelledOrders().catch(() => {});
            }, 3000);
            pollAutoCancelledOrders().catch(() => {});

            console.log('\n============================================================');
            console.log(' 🎉 BOT WHATSAPP WARUNG IBU BETI BERHASIL TERHUBUNG!');
            console.log(` 📱 Nomor WA Admin Toko (HP Anda): +${adminPhone}`);
            console.log(' 🟢 Status: AKTIF & TERSINKRONISASI DENGAN KATALOG WEB');
            console.log('============================================================\n');
            console.log('💡 PANDUAN PENGUJIAN (Semua perintah & SKU bebas huruf besar/kecil):');
            console.log('1. CEK KATALOG / KATEGORI / STOK / TEMPLATE PESAN:');
            console.log('   Ketik: menu  |  pesan (atau menu pesan)  |  kategori  |  menu sembako  |  stok');
            console.log('2. TRANSAKSI OFFLINE (Khusus Chat Admin ke Diri Sendiri):');
            console.log('   Ketik: offline#brs-prem-5kg#1 (Stok toko & web langsung terpotong)');
            console.log('3. PEMESANAN ONLINE (Pelanggan Chat ke Bot):');
            console.log('   Ketik: pesan  (2 template)  |  pesan#Nama#Alamat#BRS-PREM-5KG#2  |  pesan#Nama#Alamat#BRS-PREM-5KG,MNY-GRG-2L#2,1');
            console.log('4. KONFIRMASI / TOLAK / KELOLA ADMIN:');
            console.log('   ya | tolak (auto-hide & kirim alasan) | tolak#Alasan | restock#SKU#Qty | kurangi#SKU#Qty#Alasan\n');
        }
    });

    // Menangani pesan chat yang masuk
    sock.ev.on('messages.upsert', async ({ messages, type }) => {
        if (type !== 'notify') return;

        for (const msg of messages) {
            if (!msg.message || msg.key.remoteJid === 'status@broadcast') continue;

            const from = msg.key.remoteJid;
            const isGroup = from.endsWith('@g.us');

            // Pengirim pesan sesungguhnya & resolusi nomor WA asli (hindari @lid tampil sebagai nomor palsu)
            const senderInfo = resolveSenderIdentity(msg, from, isGroup, lidToPhone);
            const senderJid = senderInfo.senderJid;
            const pushName = msg.pushName || 'Pelanggan';

            // Cek apakah pesan dikirim oleh Admin (chat ke diri sendiri / fromMe / nomor atau LID bot)
            if (!adminPhone && sock.user?.id) {
                adminPhone = extractPhoneDigits(jidNormalizedUser(sock.user.id));
                adminJid = adminPhone ? `${adminPhone}@s.whatsapp.net` : '';
                adminLid = sock.user?.lid ? jidNormalizedUser(sock.user.lid) : '';
            }
            const senderLidBase = senderJid && senderJid.endsWith('@lid') ? senderJid.split('@')[0].split(':')[0] : '';
            const adminLidBase = adminLid ? adminLid.split('@')[0].split(':')[0] : '';
            const isFromAdmin = Boolean(
                msg.key.fromMe ||
                (adminPhone && senderInfo.phone === adminPhone) ||
                (adminLidBase && senderLidBase && senderLidBase === adminLidBase)
            );

            const text = (
                msg.message.conversation ||
                msg.message.extendedTextMessage?.text ||
                msg.message.imageMessage?.caption ||
                ''
            ).trim();

            if (!text) continue;

            console.log(`📩 [PESAN MASUK] Dari: ${senderInfo.displayContact} (${pushName}) ${isGroup ? '[GRUP]' : '[PRIBADI]'} [Admin: ${isFromAdmin ? 'YA' : 'BUKAN'}]: "${text}"`);

            const cleanText = text.toLowerCase();

            // ========================================================
            // 1. MENU / KATALOG & KATEGORI REAL-TIME DARI DATABASE WEB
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

            const orderTemplateTriggers = [
                'pesan',
                'menu pesan',
                'template',
                'template pesan',
                'format',
                'format pesan',
                'cara pesan',
                'order',
                'menu order',
                'beli',
                'form pesan',
            ];
            if (orderTemplateTriggers.includes(cleanText)) {
                if (!isGroup && !msg.key.fromMe) {
                    welcomedUsers.set(from, Date.now());
                }
                try {
                    const { guideText, copyableTemplateSingle, copyableTemplateMulti } = await buildOrderTemplateMessages(pushName);
                    await sock.sendMessage(from, { text: guideText }, { quoted: msg });
                    await sock.sendMessage(from, { text: copyableTemplateSingle });
                    await sock.sendMessage(from, { text: copyableTemplateMulti });
                } catch (err) {
                    console.error('   ❌ Gagal mengirim template pemesanan:', err.response?.data || err.message);
                    const fallbackSingle =
`*FORM PESANAN WARUNG IBU BETI*
Nama: 
Alamat: 
SKU: 
Jumlah: `;
                    const fallbackMulti =
`*FORM PESANAN WARUNG IBU BETI (MULTI-BARANG)*
Nama: 
Alamat: 
SKU: , 
Jumlah: , `;
                    await sock.sendMessage(from, {
                        text: `📝 *MENU PEMESANAN*\nSalin salah satu template di bawah ini (1 barang atau multi-barang pakai koma), isi, lalu kirim kembali (ketik *menu* untuk lihat daftar kode SKU).`,
                    }, { quoted: msg });
                    await sock.sendMessage(from, { text: fallbackSingle });
                    await sock.sendMessage(from, { text: fallbackMulti });
                }
                continue;
            }

            if (cleanText.startsWith('menu ') || cleanText.startsWith('katalog ')) {
                if (!isGroup && !msg.key.fromMe) {
                    welcomedUsers.set(from, Date.now());
                }
                const filterArg = text.replace(/^(menu|katalog)\s+/i, '').trim();
                try {
                    const balasan = await buildMenuMessage(pushName, isFromAdmin, false, filterArg);
                    await sock.sendMessage(from, { text: balasan }, { quoted: msg });
                } catch (err) {
                    console.error('   ❌ Gagal memfilter menu kategori:', err.response?.data || err.message);
                    await sock.sendMessage(from, { text: '⚠️ Gagal memfilter katalog berdasarkan kategori: ' + (err.response?.data?.detail || err.message) }, { quoted: msg });
                }
                continue;
            }

            if (['kategori', 'daftar kategori', 'list kategori'].includes(cleanText)) {
                if (!isGroup && !msg.key.fromMe) {
                    welcomedUsers.set(from, Date.now());
                }
                try {
                    const kategoriList = await fetchAllKategori();
                    if (kategoriList.length === 0) {
                        await sock.sendMessage(from, { text: '⚠️ Belum ada kategori yang terdaftar saat ini.' }, { quoted: msg });
                    } else {
                        let katText = `🏷️ *DAFTAR KATEGORI BARANG WARUNG IBU BETI*\n` +
                            `_Tersinkronisasi langsung dengan Master Kategori Web:_\n\n`;
                        kategoriList.forEach((k, idx) => {
                            katText += `${idx + 1}. *${k.nama}* (${k.jumlah_barang || 0} barang) -> ketik: *menu ${k.slug}*\n`;
                        });
                        katText += `\nKetik *menu* untuk melihat semua barang atau *menu <kategori>* untuk memfilter.`;
                        await sock.sendMessage(from, { text: katText }, { quoted: msg });
                    }
                } catch (err) {
                    console.error('   ❌ Gagal mengambil daftar kategori:', err.response?.data || err.message);
                    await sock.sendMessage(from, { text: '⚠️ Gagal mengambil daftar kategori.' }, { quoted: msg });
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
                    const [barangList, kategoriList] = await Promise.all([
                        fetchAllBarang(),
                        fetchAllKategori(),
                    ]);
                    const katMap = new Map(
                        kategoriList.map(k => [String(k.slug || '').toLowerCase(), k.nama])
                    );

                    let stokText = `📦 *INFORMASI STOK SEMBAKO TERKINI (REAL-TIME)*\n`;
                    stokText += `_Tersinkronisasi langsung dengan Web POS & Kelola Stok (${barangList.length} barang):_\n\n`;

                    if (barangList.length === 0) {
                        stokText += `⚠️ Katalog sembako sedang kosong.`;
                    } else {
                        barangList.forEach((b, idx) => {
                            const sisa = Number(b.stok);
                            const labelStok = sisa > 0 ? `*${sisa} ${b.satuan || 'unit'}*` : `*HABIS (0)*`;
                            const katSlug = String(b.kategori || 'sembako').toLowerCase();
                            const katNama = katMap.get(katSlug) || katSlug;
                            stokText += `${idx + 1}. *${b.nama_barang}* [${katNama}]\n`;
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
            if (/^(offline|kasir)\s*#/.test(cleanText)) {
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
                    pollAutoCancelledOrders().catch(() => {});
                } catch (err) {
                    console.error('   ❌ Error transaksi kasir offline:', err.response?.data || err.message);
                    if (isSkuNotFoundError(err)) {
                        const skuErrMsg = await buildSkuNotFoundMessage(sku);
                        await sock.sendMessage(from, { text: skuErrMsg }, { quoted: msg });
                    } else {
                        const detail = err.response?.data?.detail || err.response?.data?.message || err.message;
                        await sock.sendMessage(from, { text: `❌ *TRANSAKSI OFFLINE GAGAL:* ${detail}` }, { quoted: msg });
                    }
                }
                continue;
            }

            // ========================================================
            // 3.5 FITUR RESTOCK / TAMBAH STOK (KHUSUS ADMIN)
            // Format: RESTOCK#SKU#Qty
            // ========================================================
            if (/^(restock|tambah|kulakan)\s*#/.test(cleanText)) {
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
                    if (isSkuNotFoundError(err)) {
                        const skuErrMsg = await buildSkuNotFoundMessage(sku);
                        await sock.sendMessage(from, { text: skuErrMsg }, { quoted: msg });
                    } else {
                        await sock.sendMessage(from, { text: '❌ Gagal restock: ' + (err.response?.data?.detail || err.response?.data?.message || err.message) }, { quoted: msg });
                    }
                }
                continue;
            }

            // ========================================================
            // 3.6 FITUR KURANGI STOK KADALUARSA / RUSAK (KHUSUS ADMIN)
            // Format: KURANGI#SKU#Qty#Alasan (alasan opsional)
            // ========================================================
            if (/^(kurangi|kurang)\s*#/.test(cleanText)) {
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
                    pollAutoCancelledOrders().catch(() => {});
                } catch (err) {
                    console.error('   ❌ Error kurangi stok:', err.response?.data || err.message);
                    if (isSkuNotFoundError(err)) {
                        const skuErrMsg = await buildSkuNotFoundMessage(sku);
                        await sock.sendMessage(from, { text: skuErrMsg }, { quoted: msg });
                    } else {
                        const detail = err.response?.data?.detail || err.response?.data?.message || err.message;
                        await sock.sendMessage(from, { text: `❌ Gagal kurangi stok: ${detail}` }, { quoted: msg });
                    }
                }
                continue;
            }

            // ========================================================
            // 4. KONFIRMASI PESANAN ONLINE OLEH ADMIN
            // Cukup balas: "YA", "ACC", "OK", "KIRIM", atau "KONFIRMASI#WA-..."
            // ========================================================
            const isConfirmCmd =
                ['ya', 'acc', 'ok', 'kirim', 'setuju', '1'].includes(cleanText) ||
                /^(ya|acc|konfirmasi)(\s+|\s*#)/.test(cleanText);

            if (isConfirmCmd) {
                if (!isFromAdmin) {
                    await sock.sendMessage(from, { text: '⚠️ Hanya Admin Warung Ibu Beti yang berhak mengonfirmasi pesanan.' }, { quoted: msg });
                    continue;
                }

                const inCustomerChat = !isGroup && Boolean(msg.key.fromMe) && !isAdminSelfChat(from, adminJid, adminLid);
                let targetOrder = 'latest';
                if (cleanText.includes('#')) {
                    targetOrder = text.split('#')[1].trim().toUpperCase();
                } else if (cleanText.includes(' ')) {
                    targetOrder = text.split(' ')[1].trim().toUpperCase();
                } else if (inCustomerChat) {
                    targetOrder = findLatestOrderForChat(orderOrigins, from) || 'latest';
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

• Pelanggan : *${customerName}* (${formatContactLabel(customerPhone)})
• Total COD : *Rp ${totalNilai}*
• Status    : *Dikonfirmasi & Siap Dikirim*

📉 *Stok Web & WA Tersinkronisasi:*
${ringkasanStok}`;

                    await sock.sendMessage(from, { text: adminConfirmMsg }, { quoted: msg });

                    const originInfo = orderOrigins.get(nomorPesanan) || orderOrigins.get(String(orderId));

                    // 2. Kirim Notifikasi Pengiriman ke WhatsApp Pembeli Asli (pertahankan JID asli @lid / @s.whatsapp.net)
                    const fallbackJid = buildFallbackCustomerJid(customerPhone);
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
                    const errData = err.response?.data || {};
                    console.error('   ❌ Gagal konfirmasi pesanan:', errData || err.message);

                    // SKENARIO 2: Jika stok sudah terjual offline (HTTP 422 Stok Tidak Mencukupi), otomatis batalkan pesanan & kirim alasan ke pembeli
                    if (err.response?.status === 422 && (errData.title === 'Stok Tidak Mencukupi' || errData.stok_tersedia !== undefined)) {
                        const sisaStok = errData.stok_tersedia !== undefined ? errData.stok_tersedia : 0;
                        const autoAlasan = `Stok barang tidak mencukupi (tersisa ${sisaStok} unit karena baru saja terjual di toko fisik).`;
                        const pesananMeta = errData.pesanan || {};
                        const cancelRef = pesananMeta.nomor_pesanan_wa || targetOrder;

                        if (inCustomerChat) {
                            await hideAdminCommandMessage(sock, from, msg, true);
                        }

                        try {
                            const resAutoTolak = await axios.post(`${API_BASE_URL}/wa/pesanan/${encodeURIComponent(cancelRef)}/tolak`, {
                                alasan: autoAlasan,
                            });
                            const dataBatal = resAutoTolak.data?.data || pesananMeta;
                            const nomorBatal = dataBatal?.nomor_pesanan_wa || cancelRef;
                            const namaBatal = dataBatal?.nama_pelanggan || 'Kak';
                            const phoneBatal = dataBatal?.nomor_telepon;
                            const idBatal = dataBatal?.id || '';
                            const originInfo = orderOrigins.get(nomorBatal) || orderOrigins.get(String(idBatal));

                            const buyerCancelText = buildCustomerCancelMessage(namaBatal, nomorBatal, autoAlasan);

                            if (inCustomerChat) {
                                await sock.sendMessage(from, { text: buyerCancelText });
                                console.log(`   🚫 [SKENARIO 2 OTOMATIS] Pesanan ${nomorBatal} dibatalkan (422 stok habis) & alasan dikirim ke pembeli; pesan admin disembunyikan.`);
                            } else {
                                await sock.sendMessage(from, {
                                    text: `⚠️ *Stok tidak mencukupi* (sisa ${sisaStok} unit).\nPesanan *${nomorBatal}* otomatis dibatalkan dan pesan alasan sudah dikirim ke pelanggan.`
                                }, { quoted: msg });

                                const fallbackJid = buildFallbackCustomerJid(phoneBatal);
                                const targetCustomerJid = (!originInfo?.isGroup && originInfo?.from)
                                    ? originInfo.from
                                    : (originInfo?.senderJid || fallbackJid);

                                if (targetCustomerJid) {
                                    await sock.sendMessage(targetCustomerJid, { text: buyerCancelText });
                                }
                            }
                        } catch (cancelErr) {
                            console.warn('   ⚠️ Gagal auto-cancel setelah 422:', cancelErr.response?.data || cancelErr.message);
                            if (!inCustomerChat) {
                                await sock.sendMessage(from, { text: `❌ *KONFIRMASI GAGAL (STOK KURANG):* ${errData.detail || err.message}` }, { quoted: msg });
                            }
                        }
                        continue;
                    }

                    const detail = errData.detail || errData.message || err.message;
                    if (inCustomerChat) {
                        await hideAdminCommandMessage(sock, from, msg, true);
                    } else {
                        await sock.sendMessage(from, { text: `❌ *KONFIRMASI GAGAL:* ${detail}` }, { quoted: msg });
                    }
                }
                continue;
            }

            // ========================================================
            // 5. TOLAK PESANAN ONLINE OLEH ADMIN (SKENARIO 1)
            // Cukup balas "TOLAK" (pesan tolak disembunyikan di chat pelanggan + alasan otomatis terkirim)
            // Mendukung juga "TOLAK#Alasan" atau "TOLAK#WA-XXXXX#Alasan"
            // ========================================================
            const isRejectCmd =
                ['tolak', 'batal', 'reject', '0'].includes(cleanText) ||
                /^(tolak|batal|reject)(\s+|\s*#)/.test(cleanText);

            if (isRejectCmd) {
                if (!isFromAdmin) {
                    await sock.sendMessage(from, { text: '⚠️ Hanya Admin yang dapat membatalkan pesanan.' }, { quoted: msg });
                    continue;
                }

                const inCustomerChat = !isGroup && Boolean(msg.key.fromMe) && !isAdminSelfChat(from, adminJid, adminLid);
                const parsedTolak = parseTolakCommand(text);
                let targetOrder = parsedTolak.targetOrder;
                if (targetOrder === 'latest' && inCustomerChat) {
                    targetOrder = findLatestOrderForChat(orderOrigins, from) || 'latest';
                }

                // Sembunyikan pesan raw "tolak" di chat pelanggan jika Admin mengetiknya langsung di room chat pembeli
                if (inCustomerChat) {
                    await hideAdminCommandMessage(sock, from, msg, true);
                }

                try {
                    const resTolak = await axios.post(`${API_BASE_URL}/wa/pesanan/${encodeURIComponent(targetOrder)}/tolak`, {
                        alasan: parsedTolak.alasan,
                    });
                    const dataPesanan = resTolak.data?.data;
                    const alasanFinal = resTolak.data?.alasan || parsedTolak.alasan;
                    const nomorPesanan = dataPesanan?.nomor_pesanan_wa || targetOrder;
                    const orderId = dataPesanan?.id || '';
                    const customerName = dataPesanan?.nama_pelanggan || 'Kak';
                    const customerPhone = dataPesanan?.nomor_telepon;
                    const originInfo = orderOrigins.get(nomorPesanan) || orderOrigins.get(String(orderId));

                    const buyerCancelMsg = buildCustomerCancelMessage(customerName, nomorPesanan, alasanFinal);

                    if (inCustomerChat) {
                        // Di room chat pembeli: kirim HANYA alasan resmi yang ramah (tanpa teks admin "TOLAK" / balasan internal)
                        await sock.sendMessage(from, { text: buyerCancelMsg });
                        console.log(`   🚫 [SKENARIO 1] Pesanan ${nomorPesanan} dibatalkan; pesan 'tolak' disembunyikan & alasan otomatis dikirim ke pembeli.`);
                    } else {
                        await sock.sendMessage(from, {
                            text: `🚫 Pesanan *${nomorPesanan}* berhasil dibatalkan.\n📌 Alasan terkirim ke pelanggan: _${alasanFinal}_`
                        }, { quoted: msg });

                        const fallbackJid = buildFallbackCustomerJid(customerPhone);
                        const targetCustomerJid = (!originInfo?.isGroup && originInfo?.from)
                            ? originInfo.from
                            : (originInfo?.senderJid || fallbackJid);

                        if (targetCustomerJid) {
                            await sock.sendMessage(targetCustomerJid, { text: buyerCancelMsg });
                            console.log(`   📲 Alasan pembatalan ${nomorPesanan} dikirim ke WhatsApp pelanggan (${targetCustomerJid})`);
                        }
                    }
                } catch (err) {
                    const errMsg = err.response?.data?.message || err.message;
                    if (!inCustomerChat) {
                        await sock.sendMessage(from, { text: '❌ Gagal membatalkan: ' + errMsg }, { quoted: msg });
                    } else {
                        console.warn('   ⚠️ Gagal membatalkan pesanan dari chat pelanggan:', errMsg);
                    }
                }
                continue;
            }

            // ========================================================
            // 6. PEMESANAN ONLINE DARI PELANGGAN
            // Format: PESAN#Nama#Alamat#SKU#Qty atau FORM PESANAN multi-baris
            // ========================================================
            const parsedOrder = parseOrderInput(text);
            if (parsedOrder) {
                if (!isGroup && !msg.key.fromMe) {
                    welcomedUsers.set(from, Date.now());
                }
                if (!parsedOrder.valid) {
                    if (parsedOrder.missingFields.length > 0) {
                        const errorMsg =
`⚠️ *Data Pemesanan Belum Lengkap!*
Kolom yang masih kosong: *${parsedOrder.missingFields.join(', ')}*

Silakan isi template berikut lalu kirim kembali:
*FORM PESANAN WARUNG IBU BETI*
Nama: ${parsedOrder.nama || pushName}
Alamat: ${parsedOrder.alamat || 'Jl. Melati No. 5'}
SKU: ${parsedOrder.sku || 'BRS-PREM-5KG'}
Jumlah: ${parsedOrder.qty > 0 ? parsedOrder.qty : 1}

Atau lebih dari 1 barang (pakai koma):
*PESAN#${parsedOrder.nama || pushName}#${parsedOrder.alamat || 'Jl. Melati No. 5'}#BRS-PREM-5KG,MNY-GRG-2L#2,1*

_(Ketik *pesan* untuk mengambil 2 template kosong siap salin, atau *menu* untuk melihat kode SKU)_`;
                        await sock.sendMessage(from, { text: errorMsg }, { quoted: msg });
                    } else if (parsedOrder.mismatchCount) {
                        const mismatchMsg =
`⚠️ *Jumlah Kode SKU dan Jumlah Barang Tidak Cocok!*
Anda mengisi *${parsedOrder.skuCount} kode SKU*, tetapi mengisi *${parsedOrder.qtyCount} angka jumlah*.

Pastikan jumlahnya berpasangan sesuai urutan dan dipisahkan koma:
*Contoh Form:*
SKU: BRS-PREM-5KG, MNY-GRG-2L
Jumlah: 2, 1

*Contoh 1 baris:*
*PESAN#${parsedOrder.nama}#${parsedOrder.alamat}#BRS-PREM-5KG,MNY-GRG-2L#2,1*`;
                        await sock.sendMessage(from, { text: mismatchMsg }, { quoted: msg });
                    } else if (parsedOrder.invalidQty) {
                        await sock.sendMessage(from, { text: '⚠️ Jumlah pesanan (qty) harus berupa angka positif (misal: `2` atau `2, 1` jika lebih dari 1 barang)!' }, { quoted: msg });
                    }
                    continue;
                }

                const { nama, alamat, items } = parsedOrder;

                console.log(`   ⏳ Meneruskan pesanan awal ke API (${API_BASE_URL}/wa/pesanan)...`);
                let resData = null;
                let nomorPesanan = '';
                let orderId = '';
                let totalNilai = '-';

                try {
                    const payload = {
                        nomor_telepon: senderInfo.storedPhone,
                        nama_pelanggan: nama,
                        alamat_antar: alamat,
                        metode_bayar: 'tunai',
                        items,
                    };

                    const response = await axios.post(`${API_BASE_URL}/wa/pesanan`, payload, {
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        timeout: 5000
                    });

                    resData = response.data?.data;
                    nomorPesanan = resData?.nomor_pesanan_wa || 'WA-' + Date.now();
                    orderId = resData?.id || '';
                    totalNilai = resData?.total_nilai ? Number(resData.total_nilai).toLocaleString('id-ID') : '-';

                    const responseItems = Array.isArray(resData?.items) && resData.items.length > 0
                        ? resData.items
                        : items;
                    const daftarBarangLines = responseItems.map(it => {
                        const labelBarang = it.nama_barang ? `${it.nama_barang} (\`${it.sku}\`)` : `\`${it.sku}\``;
                        return `   • ${labelBarang} x *${it.qty}*`;
                    }).join('\n');
                    const ringkasanAdminBarang = responseItems.map(it => `${it.sku} (${it.qty})`).join(', ');

                    // 1. Kirim Respons ke Pembeli (Status: Menunggu Konfirmasi, Stok Belum Terpotong)
                    const pembeliMsg =
`⏳ *PESANAN DITERIMA & MENUNGGU KONFIRMASI ADMIN*

📋 *Rincian Pesanan:*
• No. Antrean : *#${orderId}* (${nomorPesanan})
• Nama Pemesan: *${nama}*
• Alamat Antar: *${alamat}*
• Barang (${responseItems.length} item):
${daftarBarangLines}
• Total Tagihan: *Rp ${totalNilai}*
• Metode Bayar : *Tunai saat terima barang (COD)*
• Status       : *Menunggu Persetujuan Admin*

⚠️ _Catatan: Stok belum berkurang. Admin kami sedang memverifikasi pesanan Anda. Kami akan mengirim chat konfirmasi saat barang siap dikirim!_ 🙏`;

                    await sock.sendMessage(from, { text: pembeliMsg, mentions: isGroup ? [senderJid] : [] }, { quoted: msg });
                    console.log(`   ✅ Pesanan #${orderId} (${nomorPesanan}) dicatat pending (${responseItems.length} item). Menunggu konfirmasi admin.`);

                    // Catat asal chat pesanan untuk pengiriman notifikasi saat dikonfirmasi/ditolak
                    orderOrigins.set(nomorPesanan, { nomorPesanan, from, senderJid, pushName, isGroup });
                    if (orderId) orderOrigins.set(String(orderId), { nomorPesanan, from, senderJid, pushName, isGroup });
                } catch (err) {
                    console.error('   ❌ Error posting pesanan:', err.response?.data || err.message);

                    const errData = err.response?.data || {};
                    if (isSkuNotFoundError(err)) {
                        const wrongSkus = extractInvalidSkus(err, items);
                        const skuErrMsg = await buildSkuNotFoundMessage(wrongSkus);
                        await sock.sendMessage(from, { text: skuErrMsg }, { quoted: msg });
                    } else if (err.response?.status === 422 && (errData.title === 'Stok Tidak Mencukupi' || errData.stok_tersedia !== undefined)) {
                        const sisaStok = errData.stok_tersedia !== undefined ? errData.stok_tersedia : 0;
                        const tolakMsg =
`❌ *PESANAN DITOLAK: STOK TIDAK MENCUKUPI!*

Mohon maaf, stok barang yang Anda pesan tidak mencukupi atau sudah habis terjual!
• Sisa Stok Tersedia: *${sisaStok} unit*
• Alasan: _${errData.detail || 'Stok tidak mencukupi'}_

💡 _Silakan kurangi jumlah pesanan Anda atau ketik *menu* untuk melihat semua barang dan sisa stok terkini._`;
                        await sock.sendMessage(from, { text: tolakMsg }, { quoted: msg });
                    } else {
                        const detail = errData.detail || errData.message || err.message;
                        const gagalMsg =
`❌ *PESANAN GAGAL DIPROSES*

Kendala: _${detail}_
Ketik *menu* atau *stok* untuk melihat kode SKU barang yang benar.`;
                        await sock.sendMessage(from, { text: gagalMsg }, { quoted: msg });
                    }
                    continue;
                }

                // 2. Kirim Notifikasi Tiket Persetujuan ke Chat Pribadi Admin (terpisah agar gagal kirim notif tidak membatalkan respons sukses pembeli)
                if (adminJid || adminLid) {
                    const responseItemsAdmin = Array.isArray(resData?.items) && resData.items.length > 0
                        ? resData.items
                        : items;
                    const barangAdminLine = responseItemsAdmin.map(it => `${it.sku} (${it.qty})`).join(', ');

                    const adminAlertMsg =
`🔔 *ADA PESANAN ONLINE BARU!*

📋 *Rincian Pesanan:*
• Antrean: *#${orderId}* (${nomorPesanan})
• Pembeli: *${nama}* (${senderInfo.displayContact})
• Alamat : *${alamat}*
• Barang : *${barangAdminLine}*
• Total  : *Rp ${totalNilai} (COD)*

⚠️ _Stok online BELUM terpotong sampai Anda setujui._

👉 *CARA KONFIRMASI (SANGAT MUDAH):*
Balas dengan mengetik: *YA* atau *KONFIRMASI#${nomorPesanan}*
_(Untuk menyetujui pesanan & memotong stok di web)_

Atau ketik: *TOLAK#${nomorPesanan}* (untuk membatalkan)`;

                    const targetAdminJids = [adminJid, adminLid].filter((jid) => jid && jid !== from);
                    let notifSent = false;
                    for (const targetAdmin of targetAdminJids) {
                        try {
                            await sock.sendMessage(targetAdmin, { text: adminAlertMsg });
                            console.log(`   🔔 Notifikasi persetujuan pesanan #${orderId} terkirim ke WhatsApp Admin (${targetAdmin})`);
                            notifSent = true;
                            break;
                        } catch (notifyErr) {
                            console.warn(`   ⚠️ Gagal kirim notifikasi admin ke ${targetAdmin}:`, notifyErr?.message || notifyErr);
                        }
                    }
                    if (!notifSent && !isFromAdmin) {
                        console.warn(`   ⚠️ Notifikasi admin tidak terkirim otomatis. Pesanan #${orderId} tetap menunggu konfirmasi via *YA* / *KONFIRMASI#${nomorPesanan}*.`);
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
• *pesan* -> Ambil 2 template formulir pemesanan (1 barang & multi-barang)
• *stok* -> Cek sisa stok sembako
• *PESAN#Nama#Alamat#SKU#Qty* atau pakai koma *SKU1,SKU2#Qty1,Qty2*`
                        }, { quoted: msg });
                    }
                } else {
                    await sock.sendMessage(from, {
                        text:
`Maaf Kak *${pushName}*, pesan belum dikenali sebagai perintah.
Silakan ketik:
• *menu* -> Lihat daftar barang & kode SKU
• *pesan* -> Ambil 2 template formulir pemesanan siap salin
• *kategori* -> Lihat daftar kategori barang
• *stok* -> Cek sisa stok terbaru
• *PESAN#Nama#Alamat#SKU#Qty* (atau pakai koma *SKU1,SKU2#Qty1,Qty2*)`
                    }, { quoted: msg });
                }
            }
        }
    });

    return sock;
}

// Login ke Backend API lebih dulu (tidak fatal bila backend baru menyala, akan otomatis coba ulang saat chat masuk)
if (require.main === module) {
    loginApi()
        .catch((err) => {
            console.warn(`⚠️ Login awal API gagal (${err.message}). Bot akan otomatis login ulang saat pesan pertama masuk.`);
        })
        .finally(() => {
            connectToWhatsApp().catch((err) => {
                console.error('Fatal Error saat memulai Baileys:', err);
            });
        });
}

module.exports = {
    parseOrderInput,
    isSkuNotFoundError,
    extractInvalidSkus,
};
