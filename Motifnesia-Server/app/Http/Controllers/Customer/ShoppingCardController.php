<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddToCartRequest;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use App\Models\ShoppingCard;
use App\Models\Produk;
use App\Services\CartStockService;
use App\Support\ProductVariant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ShoppingCardController extends Controller
{
    public function __construct(private CartStockService $stock) {}

    /**
     * Tampilkan halaman keranjang belanja
     */
    public function index()
    {
        if (!Auth::check()) {
            return redirect(FrontendUrl::path('auth.login'))->with('error', 'Silakan login terlebih dahulu.');
        }

        // Ambil semua item keranjang user dengan relasi produk
        $items = ShoppingCard::with('produk')
            ->where('user_id', Auth::id())
            ->orderBy('id')
            ->get();

        // Hitung total
        $total = 0;
        foreach ($items as $item) {
            if ($item->produk) {
                $total += ($item->produk->harga_diskon ?? $item->produk->harga) * $item->qty;
            }
        }

        $tierDiscountPercent = Auth::user()->getTierDiscount();
        $total -= floor($total * $tierDiscountPercent);

        return $this->page('customer.pages.shoppingCard', compact('items', 'total', 'tierDiscountPercent'));
    }

    /**
     * Tambah produk ke keranjang (AJAX)
     */
    public function add(AddToCartRequest $request)
    {
        $validated = $request->validated();
        
        $product = Produk::where('is_active', true)->findOrFail($validated['product_id']);
        $this->stock->add(
            Auth::id(), $product, $validated['ukuran'], $validated['jenis_lengan'] ?? null, $validated['qty'] ?? 1,
        );

        return response()->json([
            'success' => true, 
            'message' => 'Produk berhasil ditambahkan ke keranjang!'
        ]);
    }

    /**
     * Ubah jumlah atau varian item di keranjang.
     */
    public function update(Request $request)
    {
        if (!Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        $changeVariant = $request->hasAny(['jenis_lengan', 'ukuran']);
        $validated = $request->validate([
            'cart_id' => ['required', 'integer'],
            'qty' => [$changeVariant ? 'prohibited' : 'required', 'integer', 'min:1'],
            'jenis_lengan' => [Rule::requiredIf($changeVariant), Rule::in(array_keys(ProductVariant::SLEEVES))],
            'ukuran' => [Rule::requiredIf($changeVariant), Rule::in(ProductVariant::SIZES)],
        ]);

        // Pastikan item milik user yang sedang login
        $item = ShoppingCard::with('produk')
            ->whereKey($validated['cart_id'])
            ->where('user_id', Auth::id())
            ->first();

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Item tidak ditemukan.'
            ], 404);
        }

        if (!$item->produk) {
            return response()->json([
                'success' => false,
                'message' => 'Produk tidak ditemukan.'
            ], 404);
        }

        if ($changeVariant) {
            $merged = $this->stock->changeVariant($item, $validated['jenis_lengan'], $validated['ukuran']);

            return response()->json(['success' => true, 'merged_cart_ids' => $merged]);
        }

        $this->stock->changeQuantity($item, $validated['qty']);

        return response()->json([
            'success' => true,
            'message' => 'Jumlah berhasil diperbarui.'
        ]);
    }

    /**
     * Hapus item dari keranjang (AJAX)
     */
    public function delete($id)
    {
        if (!Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized'
            ], 401);
        }

        // Pastikan item milik user yang sedang login
        $item = ShoppingCard::where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        if (!$item) {
            return response()->json([
                'success' => false,
                'message' => 'Item tidak ditemukan.'
            ], 404);
        }

        $item->delete();

        return response()->json([
            'success' => true,
            'message' => 'Item berhasil dihapus dari keranjang.'
        ]);
    }

    /**
     * Proses checkout: Simpan item yang dipilih ke session
     */
    public function checkout(Request $request)
    {
        if (!Auth::check()) {
            return redirect(FrontendUrl::path('auth.login'))->with('error', 'Silakan login terlebih dahulu.');
        }

        // Validasi: harus ada item yang dipilih
        $validator = Validator::make($request->all(), [
            'selected_items' => 'required|array|min:1',
            'selected_items.*' => 'integer|distinct|exists:shopping_card,id'
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', 'Pilih minimal 1 produk untuk checkout.');
        }

        $selectedIds = $request->input('selected_items');

        // Pastikan semua item milik user yang login
        $items = ShoppingCard::with('produk')
            ->where('user_id', Auth::id())
            ->whereIn('id', $selectedIds)
            ->get();

        if ($items->count() !== count($selectedIds)) {
            return redirect()->back()->with('error', 'Item tidak valid.');
        }

        if ($issue = $this->stock->checkoutIssue($items)) {
            return redirect()->back()->with('error', $issue);
        }

        // Simpan ID items yang dipilih ke session
        session()->forget(['checkout_data', 'pending_payment_order_id']);
        session(['checkout_items' => $selectedIds]);

        // Redirect ke halaman checkout
        return redirect(FrontendUrl::path('customer.checkout.index'));
    }
}
