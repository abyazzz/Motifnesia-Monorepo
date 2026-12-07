<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\ProductFavorite;
use App\Services\CartStockService;
use Illuminate\Validation\ValidationException;
use App\Models\User;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProductFavoriteController extends Controller
{
    /**
     * Tampilkan halaman favorite
     */
    public function index()
    {
        if (!Auth::check()) {
            return redirect(FrontendUrl::path('auth.login'))->with('error', 'Silakan login terlebih dahulu.');
        }

        // Ambil semua favorite user dengan relasi produk
        $favorites = ProductFavorite::with('produk')
            ->where('user_id', Auth::id())
            ->latest()
            ->get();

        return $this->page('customer.pages.productFavorite', compact('favorites'));
    }

    /**
     * Tambah produk ke favorite
     */
    public function store(Request $request)
    {
        if (!Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Silakan login terlebih dahulu.'
            ], 401);
        }

        $request->validate([
            'produk_id' => 'required|exists:produk,id'
        ]);

        // Check apakah sudah ada di favorite
        $exists = ProductFavorite::where('user_id', Auth::id())
            ->where('produk_id', $request->produk_id)
            ->exists();

        if ($exists) {
            return response()->json([
                'success' => false,
                'message' => 'Produk sudah ada di favorite.'
            ], 400);
        }

        // Insert ke favorite
        ProductFavorite::create([
            'user_id' => Auth::id(),
            'produk_id' => $request->produk_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Menambahkan produk ke Favorite'
        ]);
    }

    /**
     * Hapus produk dari favorite
     */
    public function destroy($id)
    {
        if (!Auth::check()) {
            return redirect(FrontendUrl::path('auth.login'))->with('error', 'Silakan login terlebih dahulu.');
        }

        $favorite = ProductFavorite::where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        if (!$favorite) {
            return redirect()->back()->with('error', 'Favorite tidak ditemukan.');
        }

        $favorite->delete();

        return redirect()->back()->with('success', 'Produk berhasil dihapus dari favorite.');
    }

    /**
     * Tambah produk dari favorite ke shopping cart
     */
    public function addToCart($favoriteId, CartStockService $stock)
    {
        if (!Auth::check()) {
            return redirect(FrontendUrl::path('auth.login'))->with('error', 'Silakan login terlebih dahulu.');
        }

        $favorite = ProductFavorite::with('produk.sizeStocks')
            ->where('id', $favoriteId)
            ->where('user_id', Auth::id())
            ->first();

        if (!$favorite) {
            return redirect()->back()->with('error', 'Favorite tidak ditemukan.');
        }

        if (!$favorite->produk || ! $favorite->produk->is_active || $favorite->produk->stok < 1) {
            return redirect()->back()->with('error', 'Produk sedang tidak tersedia.');
        }

        $variants = $favorite->produk->sizeStocks->where('stok', '>', 0);
        if ($variants->count() > 1) {
            return redirect(FrontendUrl::path('customer.product.detail', $favorite->produk_id));
        }

        $variant = $variants->first();
        try {
            $stock->add(Auth::id(), $favorite->produk, $variant->ukuran, $variant->jenis_lengan, 1);
        } catch (ValidationException $exception) {
            return redirect()->back()->with('error', $exception->getMessage());
        }

        return redirect()->back()->with('success', 'Produk berhasil ditambahkan ke keranjang.');
    }
}
