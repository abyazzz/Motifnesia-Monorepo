<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Produk;
use App\Models\User;
use App\Services\ProductService;
use App\Support\ProductVariant;
use App\Services\ProductPhotoService;
use App\Http\Requests\UpdateProductRequest;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AdminProductController extends Controller
{
    // =========================
    // DAFTAR PRODUK (legacy route)
    // =========================
    public function index()
    {
        Gate::authorize('is-gudang');
        return redirect(FrontendUrl::path('admin.product.management.index'));
    }

    // =========================
    // CREATE & STORE PRODUK (Form + Save)
    // =========================
    public function createOrStore(Request $request, ProductService $productService, ProductPhotoService $photoService)
    {
        Gate::authorize('is-gudang');
        // Jika POST request, proses penyimpanan produk
        if ($request->isMethod('post')) {
            $validated = $request->validate([
                'name' => 'required|string|max:255',
                'description' => 'required|string',
                'price' => 'required|numeric|min:0',
                'category' => 'required|string',
                'stock' => 'required_without:variant_stocks|nullable|integer|min:0',
                'size_stocks' => 'nullable|array:S,M,L,XL',
                'size_stocks.*' => 'nullable|integer|min:0',
                'material' => 'required|string',
                'process' => 'required|string',
                'sku' => 'required|string|unique:produk,sku',
                'tags' => 'required|string',
                'ukuran' => 'nullable|string|max:50',
                'jenis_lengan' => 'nullable|string|max:50',
                'diskon_persen' => 'required|integer|min:0|max:100',
                'notify_members' => 'nullable|boolean',
                'filosofi_motif' => 'nullable|string',
            ] + ProductService::variantStockRules() + ProductPhotoService::rules(creating: true));

            try {
                $produk = $photoService->save(new Produk, $validated, function (Produk $product) use ($validated, $productService) {
                    $product->fill($productService->prepareProductData($validated))->save();
                    $productService->initializeVariantStocks($product, $productService->normalizeVariantStocks($validated));
                });

                if ($request->boolean('notify_members')) {
                    $notifiedCount = $this->notifyMembersAboutProduct($produk, 'new');

                    return redirect(FrontendUrl::path('admin.product.management.index'))
                        ->with('success', 'Produk berhasil ditambahkan dan info produk dikirim ke ' . $notifiedCount . ' member aktif.');
                }

                return redirect(FrontendUrl::path('admin.product.management.index'))
                    ->with('success', 'Produk berhasil ditambahkan!');
            } catch (\Exception $e) {
                \Log::error('Error creating product: ' . $e->getMessage());
                return redirect()->back()
                    ->withInput()
                    ->with('error', 'Gagal menambahkan produk. Coba lagi.');
            }
        }

        // Jika GET request, tampilkan form
        $product = [
            'name' => '',
            'price' => '',
            'material' => '',
            'process' => '',
            'sku' => '',
            'category' => '',
            'tags' => '',
            'stock' => '',
            'description' => '',
            'filosofi_motif' => '',
            'image' => \App\Support\AssetUrl::product(null),
        ];

        return $this->page('admin.pages.addProduct', [
            'product' => $product,
            'formTitle' => 'Tambah Produk',
            'sleeves' => ProductVariant::SLEEVES,
            'sizes' => ProductVariant::SIZES,
            'activePage' => 'products-create'
        ]);
    }

    // =========================
    // LIST / TABLE UNTUK EDIT & DELETE (Product Management)
    // =========================
    public function manage()
    {
        Gate::authorize('is-gudang');
        $products = Produk::with(['sizeStocks', 'photos'])
            ->where('is_active', true)
            ->orderBy('id', 'desc')
            ->get();
        return $this->page('admin.pages.productManagement', [
            'products' => $products,
            'sleeves' => ProductVariant::SLEEVES,
            'sizes' => ProductVariant::SIZES,
            'activePage' => 'product-management'
        ]);
    }

    // =========================
    // UPDATE PRODUK (MODAL)
    // =========================
    public function update(UpdateProductRequest $request, $id, ProductService $productService, ProductPhotoService $photoService)
    {
        Gate::authorize('is-gudang');
        $produk = Produk::findOrFail($id);
        $data = $request->validated();

        $produk = $photoService->save($produk, $data, function (Produk $produk) use ($data, $productService) {
            $productService->validateStockUnchanged($produk, $data);

            // Update fields yang diinput
            if (isset($data['name'])) $produk->nama_produk = $data['name'];
            if (array_key_exists('description', $data)) $produk->deskripsi = $data['description'];
            if (isset($data['price'])) $produk->harga = $data['price'];
            if (isset($data['category'])) {
                $produk->kategori = $data['category'];
                $produk->gender = $productService->normalizeGenderCategory($data['category']);
            }
            if (isset($data['material'])) $produk->material = $data['material'];
            if (isset($data['process'])) $produk->proses = $data['process'];
            if (isset($data['sku'])) $produk->sku = $data['sku'];
            if (isset($data['tags'])) $produk->tags = $data['tags'];
            if (array_key_exists('filosofi_motif', $data)) $produk->filosofi_motif = $data['filosofi_motif'];

            // Update diskon dan kalkulasi harga_diskon
            if (isset($data['diskon_persen'])) {
                $produk->diskon_persen = $data['diskon_persen'];
            }

            // Kalkulasi ulang harga_diskon menggunakan service
            $produk->harga_diskon = $productService->calculateDiscountedPrice(
                (float) $produk->harga,
                (int) ($produk->diskon_persen ?? 0)
            );

            $produk->save();
            $productService->updateVariantSkus($produk);
        });

        $message = 'Produk berhasil diupdate!';

        if ($request->boolean('notify_members')) {
            $notifiedCount = $this->notifyMembersAboutProduct($produk, 'promo');
            $message = 'Produk berhasil diupdate dan promo dikirim ke ' . $notifiedCount . ' member aktif.';
        }

        return response()->json([
            'success' => true, 
            'message' => $message
        ]);
    }

    // =========================
    // HAPUS PRODUK
    // =========================
    public function destroy($id)
    {
        Gate::authorize('is-gudang');
        $produk = Produk::findOrFail($id);

        $produk->update([
            'is_active' => false,
            'archived_at' => now(),
        ]);

        return response()->json([
            'success' => true, 
            'message' => 'Produk berhasil diarsipkan!'
        ]);
    }

    private function notifyMembersAboutProduct(Produk $produk, string $context = 'new'): int
    {
        $members = User::where('is_member', true)
            ->where('membership_status', 'active')
            ->get(['id']);

        $isPromo = $context === 'promo';

        foreach ($members as $member) {
            Notification::create([
                'user_id' => $member->id,
                'type' => $isPromo ? 'member_special_promo' : 'member_new_product',
                'title' => $isPromo ? 'Promo Produk untuk Member' : 'Produk Baru untuk Member',
                'message' => $produk->nama_produk . ($isPromo ? ' sedang punya update promo member dengan harga Rp ' : ' baru saja tersedia dengan harga Rp ') . number_format((float) ($produk->harga_diskon ?: $produk->harga), 0, ',', '.') . '.',
                'link' => FrontendUrl::to('customer.product.detail', $produk->id),
                'priority' => 'info',
                'is_read' => false,
                'data' => [
                    'produk_id' => $produk->id,
                    'nama_produk' => $produk->nama_produk,
                    'harga' => (float) ($produk->harga_diskon ?: $produk->harga),
                ],
            ]);
        }

        return $members->count();
    }
}
