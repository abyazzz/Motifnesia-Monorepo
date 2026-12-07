@extends('admin.layouts.mainLayout')

@section('title', 'Kelola Produk')

@section('content')
@php
    $discountCount = $products->filter(fn ($product) => (int) ($product->diskon_persen ?? 0) > 0)->count();
    $lowStockCount = $products->filter(fn ($product) => (int) ($product->stok ?? 0) < 10)->count();
@endphp

<div x-data="{ currentFilter: 'semua', searchQuery: '' }">
    {{-- Success Alert --}}
    @if(session('success'))
        <div class="bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 p-4 mb-6 rounded-xl shadow-lg flex items-center gap-3">
            <i class="ri-checkbox-circle-fill text-2xl"></i>
            <span class="font-medium">{{ session('success') }}</span>
        </div>
    @endif

    <dl class="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="glass-card rounded-2xl p-4">
            <dt class="text-sm text-slate-400">Produk</dt>
            <dd class="mt-1 text-xl font-bold text-white">{{ $products->count() }}</dd>
        </div>
        <div class="glass-card rounded-2xl p-4">
            <dt class="text-sm text-slate-400">Promo</dt>
            <dd class="mt-1 text-xl font-bold text-white">{{ $discountCount }}</dd>
        </div>
        <div class="glass-card rounded-2xl p-4">
            <dt class="text-sm text-slate-400">Stok Rendah</dt>
            <dd class="mt-1 text-xl font-bold text-white">{{ $lowStockCount }}</dd>
        </div>
    </dl>

    {{-- Toolbar --}}
    <div class="mb-8">
        <div class="glass-card rounded-2xl p-4 flex flex-col md:flex-row items-center justify-between gap-4">
            
            {{-- Tabs / Filter --}}
            <div class="flex bg-slate-900/50 p-1 rounded-xl w-full md:w-auto">
                <button @click="currentFilter = 'semua'; filterProducts()" 
                        :class="currentFilter === 'semua' ? 'bg-amber-500 text-white shadow-md' : 'text-slate-400 hover:text-white hover:bg-white/5'"
                        class="px-4 py-2 rounded-lg text-sm font-semibold transition-colors w-1/3 md:w-auto">Semua</button>
                <button @click="currentFilter = 'diskon'; filterProducts()" 
                        :class="currentFilter === 'diskon' ? 'bg-amber-500 text-white shadow-md' : 'text-slate-400 hover:text-white hover:bg-white/5'"
                        class="px-4 py-2 rounded-lg text-sm font-semibold transition-colors w-1/3 md:w-auto">Diskon</button>
                <button @click="currentFilter = 'stok_rendah'; filterProducts()" 
                        :class="currentFilter === 'stok_rendah' ? 'bg-red-500 text-white shadow-md' : 'text-slate-400 hover:text-white hover:bg-white/5'"
                        class="px-4 py-2 rounded-lg text-sm font-semibold transition-colors w-1/3 md:w-auto flex items-center justify-center gap-2">
                        Stok Rendah <span class="hidden md:inline">(&lt;10)</span>
                </button>
            </div>

            {{-- Search & Add --}}
            <div class="flex items-center gap-3 w-full md:w-auto">
                <div class="relative flex-1 md:w-64">
                    <input type="text" 
                           id="searchProduct"
                           x-model="searchQuery"
                           @input="filterProducts()"
                           placeholder="Cari nama / harga..." 
                           class="w-full pl-10 pr-4 py-2.5 bg-slate-800 border border-white/10 rounded-xl text-slate-200 focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 placeholder-slate-500 transition-colors text-sm">
                    <i class="ri-search-line absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-lg"></i>
                </div>
                @can('is-gudang')
                <a href="{{ route('admin.products.create') }}" 
                   class="flex items-center gap-2 bg-gradient-to-r from-amber-500 to-orange-600 hover:from-amber-600 hover:to-orange-700 text-white font-bold px-5 py-2.5 rounded-xl shadow-lg transition-colors whitespace-nowrap text-sm">
                    <i class="ri-add-line text-lg"></i>
                    <span class="hidden sm:inline">Tambah Produk</span>
                </a>
                @endcan
            </div>
        </div>
    </div>

    {{-- Product Grid --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6" id="productGrid">
        @foreach($products as $product)
            @include('admin.components.productCardManagement', ['product' => $product])
        @endforeach
    </div>

    {{-- Empty State --}}
    <div id="emptyState" class="hidden text-center py-20 glass-card rounded-3xl mt-6">
        <i class="ri-inbox-archive-line text-6xl text-slate-600 mb-4 inline-block"></i>
        <h3 class="text-xl font-bold font-['Plus_Jakarta_Sans'] text-slate-300 mb-2">Produk Tidak Ditemukan</h3>
        <p class="text-slate-500 mb-6 font-medium">Tidak ada produk yang cocok dengan pencarian atau filter.</p>
        <button @click="currentFilter = 'semua'; searchQuery = ''; filterProducts()" class="bg-white/10 hover:bg-white/20 text-white font-semibold px-6 py-2.5 rounded-xl transition-colors">Reset Filter</button>
    </div>

    @if($products->isEmpty())
        <div class="text-center py-20 glass-card rounded-3xl mt-6">
            <i class="ri-shopping-bag-3-line text-6xl text-amber-500/50 mb-4 inline-block"></i>
            <h3 class="text-2xl font-bold font-['Plus_Jakarta_Sans'] text-slate-200 mb-2">Belum Ada Produk</h3>
            <p class="text-slate-400 mb-6 font-medium">Mulai tambahkan koleksi produk batik Anda sekarang!</p>
            @can('is-gudang')
            <a href="{{ route('admin.products.create') }}" 
               class="inline-flex items-center gap-2 bg-gradient-to-r from-amber-500 to-orange-600 text-white font-bold px-8 py-3.5 rounded-xl shadow-xl transition-colors">
                <i class="ri-add-line text-xl"></i> Tambah Produk Pertama
            </a>
            @endcan
        </div>
    @endif
</div>
    
{{-- Modal Edit Produk (Dark Theme Updated) --}}
<div id="editProductModal" role="dialog" aria-modal="true" aria-labelledby="editProductTitle" class="fixed inset-0 bg-slate-900/80 z-50 flex items-center justify-center p-4 hidden">
    <div class="bg-slate-800 border border-white/10 rounded-2xl shadow-2xl w-full max-w-3xl max-h-[90vh] overflow-hidden flex flex-col">
        {{-- Header --}}
        <div class="bg-slate-900/50 px-6 py-5 flex items-center justify-between border-b border-white/5">
            <h2 id="editProductTitle" class="text-xl font-bold font-['Plus_Jakarta_Sans'] text-white flex items-center gap-2">
                <i class="ri-edit-box-line text-amber-500"></i> Edit Data Produk
            </h2>
            <button type="button" id="modalClose" aria-label="Tutup edit produk" class="text-slate-400 hover:text-white hover:bg-white/10 rounded-lg p-2 transition-colors">
                <i class="ri-close-line text-2xl"></i>
            </button>
        </div>

        {{-- Body --}}
        <div class="p-6 overflow-y-auto flex-1 custom-scrollbar">
            <form id="editProductForm" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                <input type="hidden" id="edit_product_id" name="product_id">

                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    {{-- Nama Produk --}}
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Nama Produk</label>
                        <input type="text" id="edit_name" name="name" 
                               class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors">
                    </div>

                    {{-- Harga --}}
                    <div>
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Harga Asli (Rp)</label>
                        <input type="number" id="edit_price" name="price" step="0.01" min="0"
                               class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors">
                    </div>

                    {{-- Stok --}}
                    <div>
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Total Stok</label>
                        <input type="number" id="edit_stock"
                               readonly
                               class="w-full px-4 py-3 bg-slate-900/70 border border-white/10 rounded-xl text-slate-300 focus:outline-none cursor-not-allowed">
                    </div>

                    <div class="md:col-span-2">
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <span class="text-sm font-semibold text-slate-300">Stok Sistem per Varian</span>
                            <a class="text-sm font-medium text-amber-500 underline" href="{{ route('admin.stock-opname.index') }}">Sesuaikan lewat Stock Opname</a>
                        </div>
                        <div class="space-y-3">
                            @foreach($sleeves as $sleeve => $label)
                                <fieldset class="rounded-xl border border-white/10 p-3">
                                    <legend class="px-2 text-sm font-bold text-slate-200">{{ $label }}</legend>
                                    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                                        @foreach($sizes as $size)
                                            <label class="block text-xs font-semibold text-slate-400">
                                                {{ $size }}
                                                <input type="number" class="edit-variant-stock mt-1 w-full rounded-lg border border-white/10 bg-slate-900/50 px-3 py-2 text-white"
                                                       data-sleeve="{{ $sleeve }}" data-size="{{ $size }}" value="0" readonly
                                                       aria-label="Stok sistem {{ $label }} ukuran {{ $size }}">
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endforeach
                        </div>
                    </div>

                    {{-- Diskon --}}
                    <div>
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Diskon (%)</label>
                        <div class="relative">
                            <input type="number" id="edit_diskon_persen" name="diskon_persen" step="1" min="0" max="100"
                                   class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors">
                            <i class="ri-percent-line absolute right-4 top-1/2 -translate-y-1/2 text-slate-500"></i>
                        </div>
                    </div>

                    {{-- Total Harga --}}
                    <div>
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Total Harga Setelah Diskon</label>
                        <input type="text" id="edit_total_harga_display" readonly
                               class="w-full px-4 py-3 bg-amber-500/10 border border-amber-500/20 rounded-xl text-amber-400 font-bold focus:outline-none cursor-not-allowed">
                    </div>

                    {{-- Material --}}
                    <div>
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Material</label>
                        <select id="edit_material" name="material" 
                                class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors appearance-none">
                            <option value="" class="bg-slate-800">-- Pilih Material --</option>
                            <option value="Katun" class="bg-slate-800">Katun</option>
                            <option value="Sutra" class="bg-slate-800">Sutra</option>
                        </select>
                    </div>

                    {{-- Proses --}}
                    <div>
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Proses</label>
                        <select id="edit_process" name="process" 
                                class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors appearance-none">
                            <option value="" class="bg-slate-800">-- Pilih Proses --</option>
                            <option value="Press" class="bg-slate-800">Press</option>
                            <option value="Tulis" class="bg-slate-800">Tulis</option>
                        </select>
                    </div>

                    {{-- Kategori & Ukuran --}}
                    <div>
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Kategori</label>
                        <select id="edit_category" name="category" 
                                class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors appearance-none">
                            <option value="" class="bg-slate-800">-- Pilih Kategori --</option>
                            <option value="Pria" class="bg-slate-800">Pria</option>
                            <option value="Wanita" class="bg-slate-800">Wanita</option>
                            <option value="Anak-anak" class="bg-slate-800">Anak-anak</option>
                        </select>
                    </div>

                    {{-- SKU --}}
                    <div>
                        <label class="block text-sm font-semibold text-slate-300 mb-2">SKU</label>
                        <input type="text" id="edit_sku" name="sku" 
                               class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors">
                    </div>

                    {{-- Tags & Gambar --}}
                    <div>
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Tags</label>
                        <input type="text" id="edit_tags" name="tags" placeholder="Pisahkan dengan koma"
                               class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors">
                    </div>
                    <fieldset class="md:col-span-2 space-y-3">
                        <legend class="font-semibold text-slate-300 mb-2">Foto Produk</legend>
                        <p class="text-sm text-slate-400">Simpan 1–5 foto. Maksimal 2 MB per foto.</p>
                        <div id="edit-current-photos" class="space-y-2"></div>
                        <label for="edit-new-photos" class="block text-sm text-slate-300">Tambahkan foto</label>
                        <input type="file" id="edit-new-photos" name="images[]" multiple accept="image/jpeg,image/png,image/webp,image/gif"
                            class="block max-w-full text-sm text-slate-300">
                        <template id="edit-photo-row">
                            <div class="flex items-center gap-3 rounded-lg border border-white/10 p-2">
                                <img class="w-16 h-16 shrink-0 rounded object-cover" width="64" height="64">
                                <div class="min-w-0">
                                    <label class="block text-sm text-slate-300">
                                        <span data-photo-label></span>
                                        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="block max-w-full text-xs mt-1">
                                    </label>
                                    <label class="mt-1 inline-flex items-center gap-1 text-xs text-red-400">
                                        <input type="checkbox" name="remove_photo_ids[]"> Hapus foto
                                    </label>
                                </div>
                            </div>
                        </template>
                    </fieldset>

                    {{-- Deskripsi --}}
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Deskripsi</label>
                        <textarea id="edit_description" name="description" rows="3" 
                                  class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors resize-none custom-scrollbar"></textarea>
                    </div>

                    {{-- Filosofi Motif --}}
                    <div class="md:col-span-2">
                        <label class="block text-sm font-semibold text-slate-300 mb-2">Filosofi & Cerita Motif</label>
                        <textarea id="edit_filosofi_motif" name="filosofi_motif" rows="3" 
                                  class="w-full px-4 py-3 bg-slate-900/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-amber-500 focus:ring-1 focus:ring-amber-500 transition-colors resize-none custom-scrollbar"
                                  placeholder="Ceritakan filosofi atau kisah di balik motif batik ini (opsional)..."></textarea>
                    </div>

                    <label class="md:col-span-2 flex items-start gap-3 rounded-xl border border-amber-500/20 bg-amber-500/10 p-4 cursor-pointer">
                        <input type="checkbox" id="edit_notify_members" name="notify_members" value="1" class="mt-1 h-4 w-4 rounded border-amber-400 text-amber-500 focus:ring-amber-500">
                        <span>
                            <span class="block text-sm font-semibold text-amber-300">Kirim promo/update ke member</span>
                            <span class="block text-xs text-slate-400 mt-1">Member aktif akan menerima notifikasi internal tentang update produk ini.</span>
                        </span>
                    </label>
                </div>
                <p id="edit-product-error" role="alert" class="mt-4 text-sm text-red-400" hidden></p>
            </form>
        </div>

        {{-- Footer --}}
        <div class="bg-slate-900/50 px-6 py-4 flex items-center justify-between border-t border-white/5">
            <button type="button" id="deleteProductBtn" 
                    class="flex items-center gap-2 bg-red-600/10 hover:bg-red-600/20 text-red-500 hover:text-red-400 border border-red-500/20 font-semibold px-6 py-2.5 rounded-xl transition-colors">
                <i class="ri-delete-bin-line"></i> Hapus Produk
            </button>
            <div class="flex gap-3">
                <button type="button" onclick="document.getElementById('modalClose').click()"
                        class="bg-white/5 hover:bg-white/10 text-white font-semibold px-6 py-2.5 rounded-xl transition-colors">
                    Batal
                </button>
                <button type="submit" form="editProductForm" id="saveChangesBtn"
                        class="flex items-center gap-2 bg-gradient-to-r from-amber-500 to-orange-600 hover:from-amber-600 hover:to-orange-700 text-white font-semibold px-6 py-2.5 rounded-xl transition-colors shadow-lg">
                    <i class="ri-save-line"></i> Simpan Perubahan
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    // Filtering Logic mapped to AlpineJS x-data context globally accessible via filterProducts()
    function filterProducts() {
        const component = document.querySelector('[x-data]').__x.$data;
        const term = component.searchQuery.toLowerCase();
        const filter = component.currentFilter;
        const cards = document.querySelectorAll('.product-card-item');
        let visibleCount = 0;

        cards.forEach(card => {
            const product = JSON.parse(card.getAttribute('data-product'));
            const nama = (product.nama_produk || '').toLowerCase();
            const harga = (product.harga || 0).toString();
            const diskon = product.diskon_persen || 0;
            const stok = product.stok || 0;

            const matchesSearch = nama.includes(term) || harga.includes(term);
            let matchesTab = true;

            if (filter === 'diskon') matchesTab = diskon > 0;
            if (filter === 'stok_rendah') matchesTab = stok < 10;

            if (matchesSearch && matchesTab) {
                card.style.display = '';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });

        document.getElementById('emptyState').style.display = visibleCount === 0 && cards.length > 0 ? 'block' : 'none';
    }

    document.addEventListener('DOMContentLoaded', function () {
        const modal = document.getElementById('editProductModal');
        const modalClose = document.getElementById('modalClose');
        const editForm = document.getElementById('editProductForm');
        const saveBtn = document.getElementById('saveChangesBtn');
        const deleteBtn = document.getElementById('deleteProductBtn');
        const editVariantStockInputs = document.querySelectorAll('.edit-variant-stock');
        const currentPhotos = document.getElementById('edit-current-photos');
        const newPhotos = document.getElementById('edit-new-photos');
        const photoTemplate = document.getElementById('edit-photo-row');
        const errorText = document.getElementById('edit-product-error');
        let sending = false;
        let editTrigger;

        function showError(message = '') {
            errorText.textContent = message;
            errorText.hidden = !message;
            if (message) errorText.scrollIntoView({block: 'nearest'});
        }

        function displayPhotos(photos) {
            currentPhotos.replaceChildren();
            photos.forEach((photo, index) => {
                const row = photoTemplate.content.cloneNode(true);
                const image = row.querySelector('img');
                const replacement = row.querySelector('input[type=file]');
                const remove = row.querySelector('input[type=checkbox]');
                image.src = photo.url;
                image.alt = 'Foto produk ' + (index + 1);
                row.querySelector('[data-photo-label]').textContent = 'Ganti foto ' + (index + 1);
                replacement.name = 'replace_images[' + photo.id + ']';
                remove.value = photo.id;
                remove.addEventListener('change', () => replacement.disabled = remove.checked);
                currentPhotos.append(row);
            });
        }

        function openModalWithProduct(product) {
            editForm.reset();
            showError();
            displayPhotos(product.photos ?? []);
            document.getElementById('edit_product_id').value = product.id;
            document.getElementById('edit_name').value = product.nama_produk || '';
            document.getElementById('edit_price').value = product.harga ?? '';
            setProductOption('edit_material', product.material);
            setProductOption('edit_process', product.proses);
            document.getElementById('edit_sku').value = product.sku || '';
            setProductOption('edit_category', product.kategori);
            document.getElementById('edit_tags').value = product.tags || '';
            document.getElementById('edit_description').value = product.deskripsi || '';
            document.getElementById('edit_filosofi_motif').value = product.filosofi_motif || '';
            document.getElementById('edit_stock').value = product.stok ?? 0;
            editVariantStockInputs.forEach(input => {
                input.value = product.variant_stocks?.[input.dataset.sleeve]?.[input.dataset.size] ?? 0;
            });
            document.getElementById('edit_diskon_persen').value = product.diskon_persen || 0;
            document.getElementById('edit_notify_members').checked = false;
            modal.style.display = 'flex';
            document.getElementById('edit_name').focus();
            calculateEditTotalHarga();
        }

        function setProductOption(id, value) {
            const select = document.getElementById(id);
            select.querySelector('[data-current-option]')?.remove();
            if (value && !Array.from(select.options).some(option => option.value === value)) {
                const option = new Option(value, value);
                option.dataset.currentOption = '';
                select.add(option);
            }
            select.value = value ?? '';
        }

        function calculateEditTotalHarga() {
            const harga = parseFloat(document.getElementById('edit_price').value) || 0;
            const diskon = parseFloat(document.getElementById('edit_diskon_persen').value) || 0;
            const totalHarga = harga - (harga * (diskon / 100));
            document.getElementById('edit_total_harga_display').value = 'Rp ' + totalHarga.toLocaleString('id-ID');
        }

        document.getElementById('edit_price').addEventListener('input', calculateEditTotalHarga);
        document.getElementById('edit_diskon_persen').addEventListener('input', function() {
            const val = parseFloat(this.value) || 0;
            if (val < 0) this.value = 0;
            if (val > 100) this.value = 100;
            calculateEditTotalHarga();
        });

        function closeModal() {
            if (sending) return;
            modal.style.display = 'none';
            editTrigger?.focus();
        }

        modalClose.addEventListener('click', closeModal);
        modal.addEventListener('keydown', event => {
            if (event.key === 'Escape') closeModal();
        });
        document.querySelectorAll('.edit-button').forEach(button => {
            button.addEventListener('click', () => {
                editTrigger = button;
                openModalWithProduct(JSON.parse(button.closest('.product-card-item').dataset.product));
            });
        });

        async function sendProductAction(action, body = undefined) {
            if (sending) return;
            sending = true;
            saveBtn.disabled = deleteBtn.disabled = true;
            showError();
            const id = document.getElementById('edit_product_id').value;
            try {
                const response = await fetch(`{{ url('admin/products') }}/${id}/${action}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    body,
                });
                const result = await response.json();
                if (response.ok && result.success) {
                    location.reload();
                    return;
                }
                showError(Object.values(result.errors ?? {}).flat()[0] || result.message || 'Perubahan produk gagal disimpan.');
            } catch {
                showError('Gagal terhubung. Coba lagi.');
            } finally {
                sending = false;
                saveBtn.disabled = deleteBtn.disabled = false;
            }
        }

        deleteBtn.addEventListener('click', () => {
            if (confirm('Hapus produk ini dari katalog? Riwayat pesanan tetap tersimpan.')) {
                sendProductAction('delete');
            }
        });

        editForm.addEventListener('submit', event => {
            event.preventDefault();
            const kept = currentPhotos.children.length - currentPhotos.querySelectorAll('input[type=checkbox]:checked').length;
            const count = kept + newPhotos.files.length;
            if (count < 1 || count > 5) {
                showError('Produk harus memiliki 1 sampai 5 foto.');
                return;
            }
            const body = new FormData(editForm);
            for (const [name, value] of [...body]) {
                if (value instanceof File && !value.name) body.delete(name);
            }
            const tooLarge = Array.from(body.values()).some(value => value instanceof File && value.size > 2 * 1024 * 1024);
            if (tooLarge) {
                showError('Ukuran setiap foto maksimal 2 MB.');
                return;
            }
            sendProductAction('update', body);
        });
    });
</script>
@endpush
@endsection
