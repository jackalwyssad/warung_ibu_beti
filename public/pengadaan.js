(() => {
    const get = (id) => document.getElementById(id);
    const list = get('pengadaanList');
    const detail = get('pengadaanDetail');
    const feedback = get('pengadaanFeedback');
    const supplierForm = get('pengadaanSupplierForm');
    const createForm = get('pengadaanCreateForm');
    const receiveForm = get('pengadaanReceiveForm');
    const payForm = get('pengadaanPayForm');
    const itemRows = get('pengadaanItems');
    const statusLabels = {
        draft: 'Draft',
        dikonfirmasi: 'Dikonfirmasi',
        diproses: 'Diproses',
        selesai: 'Selesai',
        parsial: 'Parsial',
        lengkap: 'Lengkap',
    };

    let orders = [];
    let order = null;
    let currentInvoice = null;
    let page = 1;
    let lastPage = 1;
    let lastSupplierId = null;
    let catalog = [];
    let listRequest = 0;
    let detailRequest = 0;

    function message(text, error = false) {
        feedback.textContent = text;
        feedback.classList.toggle('hidden', !text);
        feedback.classList.toggle('text-rose-800', error);
        feedback.classList.toggle('bg-rose-50', error);
        feedback.classList.toggle('border-rose-200', error);
        feedback.classList.toggle('text-emerald-900', !error);
        feedback.classList.toggle('bg-emerald-50', !error);
        feedback.classList.toggle('border-emerald-200', !error);
    }

    async function request(path, body) {
        const response = await requestApi('/api/v1' + path, body === undefined
            ? { silent: true }
            : { silent: true, method: 'POST', body: JSON.stringify(body) });
        if (!response.ok) {
            const data = response.data;
            throw new Error(data?.detail || Object.values(data?.errors ?? {}).flat()[0]
                || data?.message || 'Permintaan gagal. Coba lagi.');
        }
        return response.data;
    }

    async function collection(path) {
        const items = [];
        let current = 1;
        let last = 1;
        do {
            const joiner = path.includes('?') ? '&' : '?';
            const response = await request(path + joiner + 'page=' + current);
            const data = response.data;
            items.push(...(Array.isArray(data) ? data : data.data));
            last = response.meta?.last_page ?? data.last_page ?? 1;
            current++;
        } while (current <= last);
        return items;
    }

    function badge(status) {
        const done = ['selesai', 'lengkap'].includes(status);
        const mid = ['dikonfirmasi', 'diproses', 'parsial'].includes(status);
        const tone = done
            ? 'bg-emerald-50 text-emerald-800 border border-emerald-200'
            : (mid ? 'bg-amber-50 text-amber-900 border border-amber-200' : 'bg-slate-100 text-slate-700 border border-slate-200');
        return `<span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold ${tone}">${escapeHtml(statusLabels[status] ?? status)}</span>`;
    }

    function renderList() {
        list.innerHTML = orders.map((item) => `
            <button type="button" data-po-id="${Number(item.id)}" aria-pressed="${item.id === order?.id}" class="flex w-full items-center justify-between gap-3 px-4 py-3.5 text-left hover:bg-slate-50 aria-pressed:bg-emerald-50/70 aria-pressed:border-l-4 aria-pressed:border-l-emerald-600 transition-colors">
                <span class="min-w-0">
                    <span class="block break-words font-mono text-xs font-bold text-slate-900">${escapeHtml(item.nomor_po)}</span>
                    <span class="block break-words text-xs text-slate-600 mt-0.5">${escapeHtml(item.supplier?.nama)}</span>
                </span>
                ${badge(item.status)}
            </button>
        `).join('') || '<p class="p-4 text-xs text-slate-600">Belum ada pesanan pembelian.</p>';
        const pages = get('pengadaanPages');
        pages.classList.toggle('hidden', lastPage < 2);
        pages.classList.toggle('flex', lastPage > 1);
        get('pengadaanPrevious').disabled = page <= 1;
        get('pengadaanNext').disabled = page >= lastPage;
        get('pengadaanPageLabel').textContent = `Halaman ${page} dari ${lastPage}`;
    }

    async function load(nextPage = page, selectedId = order?.id) {
        const id = ++listRequest;
        const token = appState.token;
        try {
            const response = await request('/pesanan?page=' + nextPage);
            if (id !== listRequest || token !== appState.token) return;
            orders = response.data;
            page = response.meta.current_page;
            lastPage = response.meta.last_page;
            renderList();
            const selected = selectedId ?? orders[0]?.id;
            if (selected) {
                await loadDetail(selected);
            } else {
                order = null;
                detail.innerHTML = '<p class="text-sm text-slate-600">Buat PO untuk memulai pengadaan.</p>';
            }
        } catch (error) {
            if (token === appState.token) message(error.message, true);
        }
    }

    async function loadDetail(id) {
        const current = ++detailRequest;
        const token = appState.token;
        order = null;
        currentInvoice = null;
        detail.innerHTML = '<p class="text-sm text-slate-600">Memuat rincian pesanan…</p>';
        try {
            const response = await request('/pesanan/' + id);
            if (current !== detailRequest || token !== appState.token) return;
            order = response.data;
            const position = orders.findIndex((item) => item.id === order.id);
            if (position >= 0) orders[position] = order;
            for (const button of list.querySelectorAll('[data-po-id]')) {
                button.setAttribute('aria-pressed', Number(button.dataset.poId) === order.id);
            }
            renderDetail(order);
            await loadReceivingHistory(order, current);
        } catch (error) {
            if (current === detailRequest && token === appState.token) {
                detail.textContent = error.message;
            }
        }
    }

    function canReceive(po) {
        return ['dikonfirmasi', 'diproses'].includes(po?.status)
            && po.items.some((item) => item.jumlah_diterima < item.jumlah_pesan);
    }

    function renderDetail(po) {
        const action = po.status === 'draft'
            ? '<button type="button" data-po-confirm class="rounded-lg bg-emerald-700 hover:bg-emerald-800 px-3.5 py-2 text-xs font-bold text-white disabled:opacity-50 transition-colors">Konfirmasi PO</button>'
            : canReceive(po) ? '<button type="button" data-po-open="receive" class="rounded-lg bg-emerald-700 hover:bg-emerald-800 px-3.5 py-2 text-xs font-bold text-white transition-colors">Terima Barang</button>' : '';
        detail.innerHTML = `
            <header class="flex flex-wrap items-start justify-between gap-3 pb-3 border-b border-slate-100">
                <div class="min-w-0">
                    <h3 class="break-words font-display text-base font-bold text-slate-900">${escapeHtml(po.nomor_po)}</h3>
                    <p class="mt-0.5 break-words text-xs text-slate-600">${escapeHtml(po.supplier?.nama)} · ${escapeHtml(po.tanggal_pesan)}</p>
                </div>
                ${badge(po.status)}
            </header>
            <dl class="my-4 grid gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 text-xs sm:grid-cols-3">
                <div><dt class="text-[11px] font-bold uppercase text-slate-500">Total PO</dt><dd class="mt-1 font-display text-sm font-bold text-slate-900 num-tabular">${formatCurrency(po.total_nilai)}</dd></div>
                <div><dt class="text-[11px] font-bold uppercase text-slate-500">Pembayaran</dt><dd class="mt-1 text-sm font-bold capitalize text-slate-900">${escapeHtml(po.metode_bayar)}</dd></div>
                <div>
                    <dt class="text-[11px] font-bold uppercase text-slate-500">Sisa utang PO</dt>
                    <dd id="pengadaanDebt" class="mt-1 font-display text-sm font-bold text-slate-900 num-tabular">${po.metode_bayar === 'tempo' ? 'Memuat…' : '—'}</dd>
                    <span id="pengadaanDebtMeta" class="mt-0.5 block text-[11px] text-slate-500"></span>
                </div>
            </dl>
            <div class="overflow-x-auto rounded-xl border border-slate-200">
                <table class="w-full text-left text-xs">
                    <caption class="sr-only">Jumlah yang dipesan dan diterima per item</caption>
                    <thead class="border-b border-slate-200 bg-slate-50 text-[10px] font-bold uppercase tracking-wider text-slate-600">
                        <tr><th scope="col" class="py-2.5 px-3">Barang</th><th scope="col" class="py-2.5 px-3 text-right">Pesan</th><th scope="col" class="py-2.5 px-3 text-right">Diterima</th><th scope="col" class="py-2.5 px-3 text-right">Sisa</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        ${po.items.map((item) => `
                            <tr>
                                <td class="py-2.5 px-3 font-semibold text-slate-900">${escapeHtml(item.nama_barang)}<span class="block font-mono text-[10px] text-slate-500">${escapeHtml(item.sku)}</span></td>
                                <td class="py-2.5 px-3 text-right num-tabular">${Number(item.jumlah_pesan)}</td>
                                <td class="py-2.5 px-3 text-right num-tabular font-semibold text-emerald-700">${Number(item.jumlah_diterima)}</td>
                                <td class="py-2.5 px-3 text-right num-tabular font-bold text-slate-900">${Math.max(0, item.jumlah_pesan - item.jumlah_diterima)}</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            </div>
            <div class="my-4 flex flex-wrap justify-end gap-2">
                <button type="button" id="pengadaanPayBtn" data-po-open="pay" class="hidden rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 px-3.5 py-2 text-xs font-bold text-amber-900 transition-colors">Bayar Utang</button>
                ${action}
            </div>
            <section class="border-t border-slate-200 pt-3.5" aria-labelledby="pengadaanHistoryTitle">
                <h4 id="pengadaanHistoryTitle" class="font-display text-xs font-bold uppercase tracking-wider text-slate-700">Riwayat Penerimaan</h4>
                <div id="pengadaanHistory" class="mt-2.5 space-y-2 text-xs text-slate-600">Memuat…</div>
            </section>
        `;
    }

    async function loadReceivingHistory(po, current) {
        const hasReceipt = po.items.some((item) => item.jumlah_diterima > 0);
        const [receipts, invoices] = await Promise.allSettled([
            collection('/penerimaan?pesanan_pembelian_id=' + po.id),
            po.metode_bayar === 'tempo' && po.supplier?.id && hasReceipt
                ? collection('/hutang?supplier_id=' + po.supplier.id) : [],
        ]);
        if (current !== detailRequest) return;
        const history = get('pengadaanHistory');
        if (receipts.status === 'fulfilled') {
            history.innerHTML = receipts.value.map((item) => `
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/70 p-2.5">
                    <span><strong class="block font-mono text-slate-900">${escapeHtml(item.nomor_penerimaan)}</strong>
                    ${escapeHtml(formatDateTime(item.tanggal_terima))} · ${escapeHtml(item.penerima)}</span>
                    ${badge(item.status)}
                </div>
            `).join('') || '<p>Belum ada penerimaan.</p>';
        } else {
            history.textContent = receipts.reason.message;
        }
        if (po.metode_bayar !== 'tempo') return;
        const debt = get('pengadaanDebt');
        const debtMeta = get('pengadaanDebtMeta');
        const payBtn = get('pengadaanPayBtn');
        if (invoices.status === 'fulfilled') {
            const invoice = invoices.value.find((row) => row.nomor_faktur === 'INV-' + po.nomor_po) ?? null;
            currentInvoice = invoice;
            if (!invoice) {
                debt.textContent = 'Belum tercatat';
                if (debtMeta) debtMeta.textContent = 'Muncul setelah barang diterima';
                if (payBtn) payBtn.classList.add('hidden');
            } else if (invoice.status === 'lunas' || Number(invoice.sisa_hutang) <= 0) {
                debt.textContent = formatCurrency(0) + ' (Lunas)';
                debt.classList.remove('text-slate-900');
                debt.classList.add('text-emerald-700');
                if (debtMeta) debtMeta.textContent = invoice.nomor_faktur + ' · Lunas';
                if (payBtn) payBtn.classList.add('hidden');
            } else {
                debt.textContent = formatCurrency(invoice.sisa_hutang);
                if (debtMeta) debtMeta.textContent = invoice.nomor_faktur + ' · Jatuh tempo ' + (invoice.jatuh_tempo || '-');
                if (payBtn) payBtn.classList.remove('hidden');
            }
        } else {
            currentInvoice = null;
            debt.textContent = 'Gagal dimuat';
            debt.title = invoices.reason.message;
            if (debtMeta) debtMeta.textContent = '';
            if (payBtn) payBtn.classList.add('hidden');
        }
    }

    function field(row, name) {
        return row.querySelector('[name="' + name + '"]');
    }

    function updateRemoveButtons() {
        const buttons = itemRows.querySelectorAll('[data-po-remove]');
        for (const button of buttons) button.disabled = buttons.length === 1;
    }

    function addItem() {
        itemRows.append(get('pengadaanItemTemplate').content.cloneNode(true));
        updateRemoveButtons();
    }

    function openDialog(form) {
        form.reset();
        form.querySelector('[data-po-error]').textContent = '';
        form.closest('dialog').showModal();
    }

    async function openCreate() {
        openDialog(createForm);
        const dialog = createForm.closest('dialog');
        const error = createForm.querySelector('[data-po-error]');
        const submit = createForm.querySelector('[type="submit"]');
        const supplier = createForm.elements.supplier_id;
        const token = appState.token;
        submit.disabled = true;
        const now = new Date();
        const local = new Date(now.getTime() - now.getTimezoneOffset() * 60000);
        createForm.elements.tanggal_pesan.value = local.toISOString().slice(0, 10);
        itemRows.replaceChildren();
        addItem();
        supplier.replaceChildren(new Option('Memuat pemasok…', ''));
        try {
            const [suppliers, products] = await Promise.all([collection('/suppliers'), collection('/barang?per_page=100')]);
            if (!dialog.open || token !== appState.token) return;
            catalog = products;
            get('pengadaanCatalog').replaceChildren(...products.map((item) => new Option(item.nama_barang, item.sku)));
            supplier.replaceChildren(new Option('Pilih pemasok', ''), ...suppliers.map((item) =>
                new Option(`${item.nama} · ${item.kode_supplier} (Sisa limit: ${formatCurrency(item.sisa_kredit ?? 0)})`, item.id)));
            if (suppliers.some((item) => item.id === lastSupplierId)) supplier.value = lastSupplierId;
            if (suppliers.length === 0) error.textContent = 'Tambahkan pemasok terlebih dahulu.';
            submit.disabled = suppliers.length === 0;
        } catch (cause) {
            error.textContent = cause.message;
        }
    }

    function openReceive() {
        if (!canReceive(order)) return;
        openDialog(receiveForm);
        receiveForm.elements.penerima.value = appState.user.name;
        get('pengadaanReceiveItems').innerHTML = order.items.filter((item) => item.jumlah_diterima < item.jumlah_pesan).map((item) => {
            const remaining = item.jumlah_pesan - item.jumlah_diterima;
            return `
                <label class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/60 p-3">
                    <span class="min-w-0 break-words font-semibold text-slate-900">Jumlah datang · ${escapeHtml(item.nama_barang)}
                        <small class="block font-mono text-[10px] text-slate-600">${escapeHtml(item.sku)} · Sisa ${remaining}</small>
                    </span>
                    <input type="number" min="0" max="${remaining}" step="1" placeholder="0" data-po-sku="${escapeHtml(item.sku)}" class="w-24 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-center font-bold num-tabular">
                </label>
            `;
        }).join('');
    }

    function openPay() {
        if (!currentInvoice || Number(currentInvoice.sisa_hutang) <= 0 || !payForm) return;
        openDialog(payForm);
        const sisa = Number(currentInvoice.sisa_hutang);
        const total = Number(currentInvoice.jumlah_hutang ?? sisa);
        const dibayar = Number(currentInvoice.jumlah_dibayar ?? 0);
        const info = get('pengadaanPayInfo');
        if (info) {
            info.innerHTML = `
                <div><dt class="text-[10px] font-bold uppercase text-slate-500">Nomor Faktur</dt><dd class="mt-0.5 font-mono font-bold text-slate-900">${escapeHtml(currentInvoice.nomor_faktur)}</dd></div>
                <div><dt class="text-[10px] font-bold uppercase text-slate-500">Jatuh Tempo</dt><dd class="mt-0.5 font-semibold text-slate-800">${escapeHtml(currentInvoice.jatuh_tempo || '-')}</dd></div>
                <div><dt class="text-[10px] font-bold uppercase text-slate-500">Total Utang</dt><dd class="mt-0.5 font-semibold text-slate-800 num-tabular">${formatCurrency(total)}</dd></div>
                <div><dt class="text-[10px] font-bold uppercase text-slate-500">Sudah Dibayar</dt><dd class="mt-0.5 font-semibold text-emerald-700 num-tabular">${formatCurrency(dibayar)}</dd></div>
                <div class="col-span-2 border-t border-slate-200 pt-2"><dt class="text-[10px] font-bold uppercase text-slate-500">Sisa Utang Saat Ini</dt><dd class="mt-0.5 font-display text-sm font-bold text-amber-800 num-tabular">${formatCurrency(sisa)}</dd></div>
            `;
        }
        payForm.elements.jumlah_bayar.max = String(sisa);
        payForm.elements.jumlah_bayar.value = String(sisa);
    }

    async function submitForm(event, task) {
        event.preventDefault();
        const form = event.currentTarget;
        const button = form.querySelector('[type="submit"]');
        if (button.disabled) return;
        const error = form.querySelector('[data-po-error]');
        error.textContent = '';
        button.disabled = true;
        try {
            await task(form, Object.fromEntries(new FormData(form)));
        } catch (cause) {
            error.textContent = cause.message;
        } finally {
            button.disabled = false;
        }
    }

    get('pengadaanSection').addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.dataset.poOpen === 'supplier') openDialog(supplierForm);
        if (button.dataset.poOpen === 'create') openCreate();
        if (button.dataset.poOpen === 'receive') openReceive();
        if (button.dataset.poOpen === 'pay') openPay();
        if (button.dataset.poPayPreset && currentInvoice && payForm) {
            const sisa = Number(currentInvoice.sisa_hutang);
            payForm.elements.jumlah_bayar.value = button.dataset.poPayPreset === 'half'
                ? String(Math.max(1, Math.floor(sisa / 2)))
                : String(sisa);
        }
        if (button.hasAttribute('data-po-close')) button.closest('dialog').close();
        if (button.dataset.poId) loadDetail(Number(button.dataset.poId));
        if (button.hasAttribute('data-po-remove')) {
            button.closest('fieldset').remove();
            updateRemoveButtons();
        }
    });

    get('pengadaanAddItem').addEventListener('click', addItem);
    itemRows.addEventListener('change', (event) => {
        if (event.target.name !== 'sku') return;
        const row = event.target.closest('fieldset');
        const item = catalog.find((product) => product.sku === event.target.value.trim());
        field(row, 'nama_barang').value = item?.nama_barang ?? '';
        field(row, 'harga_satuan').value = item?.harga_beli || '';
    });
    get('pengadaanRefresh').addEventListener('click', () => load());
    get('pengadaanPrevious').addEventListener('click', () => load(page - 1, null));
    get('pengadaanNext').addEventListener('click', () => load(page + 1, null));

    supplierForm.addEventListener('submit', (event) => submitForm(event, async (form, data) => {
        const response = await request('/suppliers', data);
        lastSupplierId = response.data.id;
        form.closest('dialog').close();
        message('Pemasok tersimpan. Pilih Buat PO untuk melanjutkan.');
    }));

    createForm.addEventListener('submit', (event) => submitForm(event, async (form, data) => {
        const items = [...itemRows.querySelectorAll('fieldset')].map((row) => ({
            sku: field(row, 'sku').value.trim(),
            nama_barang: field(row, 'nama_barang').value.trim(),
            jumlah_pesan: Number(field(row, 'jumlah_pesan').value),
            harga_satuan: Number(field(row, 'harga_satuan').value),
        }));
        if (new Set(items.map((item) => item.sku.toUpperCase())).size !== items.length) {
            throw new Error('Gunakan satu baris untuk setiap SKU.');
        }
        const response = await request('/pesanan', { ...data, items });
        form.closest('dialog').close();
        message('Draft ' + response.data.nomor_po + ' tersimpan.');
        await load(1, response.data.id);
    }));

    detail.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-po-confirm]');
        if (!button || button.disabled || order?.status !== 'draft') return;
        const id = order.id;
        button.disabled = true;
        try {
            const response = await request('/pesanan/' + id + '/konfirmasi', {});
            message(response.data.nomor_po + ' dikonfirmasi.');
            await load(page, order?.id ?? id);
        } catch (error) {
            message(error.message, true);
        } finally {
            button.disabled = false;
        }
    });

    receiveForm.addEventListener('submit', (event) => submitForm(event, async (form, data) => {
        if (!canReceive(order)) throw new Error('Pilih PO yang siap menerima barang.');
        const id = order.id;
        const items = [...form.querySelectorAll('[data-po-sku]')]
            .map((input) => ({ sku: input.dataset.poSku, jumlah_diterima: Number(input.value) }))
            .filter((item) => item.jumlah_diterima > 0);
        if (items.length === 0) throw new Error('Isi jumlah untuk minimal satu barang yang tiba.');
        const response = await request('/pesanan/' + id + '/terima-barang', { ...data, items });
        form.closest('dialog').close();
        message('Penerimaan ' + response.data.nomor_penerimaan + ' tercatat (' + statusLabels[response.data.status] + ').');
        await load(page, id);
    }));

    if (payForm) {
        payForm.addEventListener('submit', (event) => submitForm(event, async (form, data) => {
            if (!currentInvoice || Number(currentInvoice.sisa_hutang) <= 0) {
                throw new Error('Tidak ada tagihan utang aktif untuk PO ini.');
            }
            const jumlahBayar = Number(data.jumlah_bayar);
            const sisa = Number(currentInvoice.sisa_hutang);
            if (!Number.isInteger(jumlahBayar) || jumlahBayar <= 0) {
                throw new Error('Nominal pembayaran harus berupa angka bulat positif.');
            }
            if (jumlahBayar > sisa) {
                throw new Error('Nominal pembayaran melebihi sisa utang (' + formatCurrency(sisa) + ').');
            }
            const poId = order?.id;
            const response = await request('/hutang/' + currentInvoice.id + '/bayar', {
                jumlah_bayar: jumlahBayar,
            });
            const updated = response.data;
            form.closest('dialog').close();
            const infoStatus = updated.status === 'lunas'
                ? 'Faktur ' + updated.nomor_faktur + ' resmi LUNAS.'
                : 'Pembayaran ' + formatCurrency(jumlahBayar) + ' tercatat. Sisa utang: ' + formatCurrency(updated.sisa_hutang) + '.';
            message(infoStatus);
            await load(page, poId);
        }));
    }

    window.pengadaan = {
        load,
        reset() {
            listRequest++;
            detailRequest++;
            orders = [];
            order = null;
            currentInvoice = null;
            page = 1;
            lastPage = 1;
            catalog = [];
            lastSupplierId = null;
            for (const form of [supplierForm, createForm, receiveForm, payForm].filter(Boolean)) form.closest('dialog').close();
            message('');
            renderList();
            detail.textContent = 'Pilih pesanan untuk melihat rincian.';
        },
    };
})();
