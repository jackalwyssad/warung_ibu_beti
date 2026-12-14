<section id="pengadaanSection" class="hidden space-y-4" role="tabpanel" aria-labelledby="btnTabPengadaan">
    <header class="flex flex-wrap items-center justify-between gap-3 bg-white p-4 rounded-xl border border-slate-200">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 flex items-center justify-center shrink-0">
                <i class="fa-solid fa-truck text-base" aria-hidden="true"></i>
            </div>
            <div>
                <h2 class="font-display text-sm font-bold text-slate-900 tracking-tight flex items-center gap-2">
                    <span>Pengadaan &amp; Pembelian Supplier</span>
                    <span class="bg-amber-100 text-amber-900 text-[10px] font-bold px-2 py-0.5 rounded-full border border-amber-200">Khusus Admin</span>
                </h2>
                <p class="mt-0.5 text-xs text-slate-600">Buat pesanan pembelian (PO), konfirmasi kredit pemasok, terima barang, dan periksa utang.</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" data-po-open="supplier" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold text-slate-800 hover:bg-slate-50 transition-colors">
                + Tambah Pemasok
            </button>
            <button type="button" data-po-open="create" class="rounded-lg bg-emerald-700 px-3.5 py-2 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-50 transition-colors">
                + Buat PO Baru
            </button>
        </div>
    </header>

    <p id="pengadaanFeedback" class="hidden rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900" role="status"></p>

    <div class="grid items-start gap-4 lg:grid-cols-5">
        <section class="min-w-0 rounded-xl border border-slate-200 bg-white lg:col-span-2 overflow-hidden" aria-labelledby="pengadaanListTitle">
            <div class="flex items-center justify-between gap-2 border-b border-slate-200 bg-slate-50/70 px-4 py-3">
                <h3 id="pengadaanListTitle" class="font-display text-xs font-bold uppercase tracking-wider text-slate-800">Daftar Pesanan Pembelian</h3>
                <button type="button" id="pengadaanRefresh" class="rounded-lg px-2.5 py-1 text-xs font-bold text-emerald-800 hover:bg-emerald-50 border border-transparent hover:border-emerald-200 transition-colors">Muat ulang</button>
            </div>
            <div id="pengadaanList" class="divide-y divide-slate-100"></div>
            <div id="pengadaanPages" class="hidden items-center justify-between gap-2 border-t border-slate-200 p-3 text-xs bg-slate-50/50">
                <button type="button" id="pengadaanPrevious" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-semibold disabled:opacity-40 transition-colors">Sebelumnya</button>
                <span id="pengadaanPageLabel" class="text-slate-600"></span>
                <button type="button" id="pengadaanNext" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-semibold disabled:opacity-40 transition-colors">Berikutnya</button>
            </div>
        </section>
        <section id="pengadaanDetail" class="min-w-0 rounded-xl border border-slate-200 bg-white p-5 lg:col-span-3" aria-label="Rincian pesanan">
            <p class="text-sm text-slate-600">Pilih pesanan untuk melihat rincian.</p>
        </section>
    </div>

    <dialog id="pengadaanSupplierDialog" class="m-auto max-h-[90vh] w-11/12 max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-slate-950/55" aria-labelledby="pengadaanSupplierHeading">
        <form id="pengadaanSupplierForm" class="space-y-3 text-xs">
            <h3 id="pengadaanSupplierHeading" class="font-display text-sm font-bold text-slate-900 border-b border-slate-200 pb-2.5">Tambah Pemasok</h3>
            <label class="block space-y-1">
                <span class="block font-bold text-slate-800">Kode pemasok</span>
                <input name="kode_supplier" required maxlength="30" class="w-full rounded-lg border border-slate-300 px-3 py-2 font-mono">
            </label>
            <label class="block space-y-1">
                <span class="block font-bold text-slate-800">Nama pemasok</span>
                <input name="nama" required maxlength="100" class="w-full rounded-lg border border-slate-300 px-3 py-2">
            </label>
            <label class="block space-y-1">
                <span class="block font-bold text-slate-800">Kontak</span>
                <input name="kontak" required maxlength="50" class="w-full rounded-lg border border-slate-300 px-3 py-2">
            </label>
            <label class="block space-y-1">
                <span class="block font-bold text-slate-800">Limit kredit (Rp)</span>
                <input name="limit_kredit" type="number" min="0" step="1" required value="0" class="w-full rounded-lg border border-slate-300 px-3 py-2 num-tabular">
            </label>
            <p data-po-error class="text-xs font-semibold text-rose-800" role="alert"></p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" data-po-close class="rounded-lg border border-slate-300 bg-slate-100 hover:bg-slate-200 px-3.5 py-2 font-semibold transition-colors">Batal</button>
                <button type="submit" class="rounded-lg bg-emerald-700 hover:bg-emerald-800 px-3.5 py-2 font-bold text-white disabled:opacity-50 transition-colors">Simpan Pemasok</button>
            </div>
        </form>
    </dialog>

    <dialog id="pengadaanCreateDialog" class="m-auto max-h-[90vh] w-11/12 max-w-3xl overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-slate-950/55" aria-labelledby="pengadaanCreateHeading">
        <form id="pengadaanCreateForm" class="space-y-4 text-xs">
            <h3 id="pengadaanCreateHeading" class="font-display text-sm font-bold text-slate-900 border-b border-slate-200 pb-2.5">Buat Pesanan Pembelian</h3>
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="block space-y-1">
                    <span class="block font-bold text-slate-800">Pemasok</span>
                    <select name="supplier_id" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2"></select>
                </label>
                <label class="block space-y-1">
                    <span class="block font-bold text-slate-800">Metode bayar</span>
                    <select name="metode_bayar" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                        <option value="tempo">Tempo</option>
                        <option value="tunai">Tunai</option>
                    </select>
                </label>
                <label class="block space-y-1">
                    <span class="block font-bold text-slate-800">Tanggal pesan</span>
                    <input name="tanggal_pesan" type="date" required class="w-full rounded-lg border border-slate-300 px-3 py-2">
                </label>
            </div>
            <datalist id="pengadaanCatalog"></datalist>
            <div id="pengadaanItems" class="space-y-3"></div>
            <template id="pengadaanItemTemplate">
                <fieldset class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 sm:grid-cols-2">
                    <label class="block space-y-1"><span class="block font-bold text-slate-800">SKU</span>
                        <input name="sku" list="pengadaanCatalog" required maxlength="40" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 font-mono">
                    </label>
                    <label class="block space-y-1"><span class="block font-bold text-slate-800">Nama barang</span>
                        <input name="nama_barang" required maxlength="120" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2">
                    </label>
                    <label class="block space-y-1"><span class="block font-bold text-slate-800">Jumlah pesan</span>
                        <input name="jumlah_pesan" type="number" required min="1" step="1" value="1" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 num-tabular">
                    </label>
                    <label class="block space-y-1"><span class="block font-bold text-slate-800">Harga beli per unit (Rp)</span>
                        <input name="harga_satuan" type="number" required min="1" step="1" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 num-tabular">
                    </label>
                    <button type="button" data-po-remove class="justify-self-start rounded-lg px-2.5 py-1 text-xs font-bold text-rose-800 hover:bg-rose-50 disabled:opacity-40 transition-colors">Hapus item</button>
                </fieldset>
            </template>
            <button type="button" id="pengadaanAddItem" class="rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-bold hover:bg-slate-50 transition-colors">+ Tambah Item</button>
            <p data-po-error class="text-xs font-semibold text-rose-800" role="alert"></p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" data-po-close class="rounded-lg border border-slate-300 bg-slate-100 hover:bg-slate-200 px-3.5 py-2 font-semibold transition-colors">Batal</button>
                <button type="submit" class="rounded-lg bg-emerald-700 hover:bg-emerald-800 px-4 py-2 font-bold text-white disabled:opacity-50 transition-colors">Simpan Draft</button>
            </div>
        </form>
    </dialog>

    <dialog id="pengadaanReceiveDialog" class="m-auto max-h-[90vh] w-11/12 max-w-lg overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-slate-950/55" aria-labelledby="pengadaanReceiveHeading">
        <form id="pengadaanReceiveForm" class="space-y-3 text-xs">
            <h3 id="pengadaanReceiveHeading" class="font-display text-sm font-bold text-slate-900 border-b border-slate-200 pb-2.5">Terima Barang</h3>
            <p class="text-slate-600">Isi jumlah yang tiba pada pengiriman ini. Biarkan kosong untuk barang yang belum datang.</p>
            <label class="block space-y-1"><span class="block font-bold text-slate-800">Nama penerima</span>
                <input name="penerima" required maxlength="100" class="w-full rounded-lg border border-slate-300 px-3 py-2">
            </label>
            <div id="pengadaanReceiveItems" class="space-y-2"></div>
            <p data-po-error class="text-xs font-semibold text-rose-800" role="alert"></p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" data-po-close class="rounded-lg border border-slate-300 bg-slate-100 hover:bg-slate-200 px-3.5 py-2 font-semibold transition-colors">Batal</button>
                <button type="submit" class="rounded-lg bg-emerald-700 hover:bg-emerald-800 px-4 py-2 font-bold text-white disabled:opacity-50 transition-colors">Catat Penerimaan</button>
            </div>
        </form>
    </dialog>

    <dialog id="pengadaanPayDialog" class="m-auto max-h-[90vh] w-11/12 max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-slate-950/55" aria-labelledby="pengadaanPayHeading">
        <form id="pengadaanPayForm" class="space-y-3 text-xs">
            <h3 id="pengadaanPayHeading" class="font-display text-sm font-bold text-slate-900 border-b border-slate-200 pb-2.5">Bayar Utang Tempo</h3>
            <dl id="pengadaanPayInfo" class="grid grid-cols-2 gap-2 rounded-xl border border-slate-200 bg-slate-50/70 p-3 text-xs"></dl>
            <label class="block space-y-1">
                <span class="block font-bold text-slate-800">Nominal pembayaran (Rp)</span>
                <input name="jumlah_bayar" type="number" min="1" step="1" required class="w-full rounded-lg border border-slate-300 px-3 py-2 font-bold num-tabular">
            </label>
            <div class="flex flex-wrap gap-2">
                <button type="button" data-po-pay-preset="half" class="rounded-lg border border-slate-300 bg-slate-50 hover:bg-slate-100 px-2.5 py-1.5 text-[11px] font-bold text-slate-700 transition-colors">Isi 50%</button>
                <button type="button" data-po-pay-preset="full" class="rounded-lg border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 px-2.5 py-1.5 text-[11px] font-bold text-emerald-800 transition-colors">Isi Lunas Penuh</button>
            </div>
            <p data-po-error class="text-xs font-semibold text-rose-800" role="alert"></p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" data-po-close class="rounded-lg border border-slate-300 bg-slate-100 hover:bg-slate-200 px-3.5 py-2 font-semibold transition-colors">Batal</button>
                <button type="submit" class="rounded-lg bg-emerald-700 hover:bg-emerald-800 px-4 py-2 font-bold text-white disabled:opacity-50 transition-colors">Catat Pembayaran</button>
            </div>
        </form>
    </dialog>
</section>
