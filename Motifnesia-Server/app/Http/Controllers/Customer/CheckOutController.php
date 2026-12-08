<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\CheckoutRequest;
use App\Models\ShoppingCard;
use App\Models\MetodePengiriman;
use App\Models\MetodePembayaran;
use App\Models\UserRewardRedemption;
use App\Services\CartStockService;
use App\Services\MidtransPaymentService;
use App\Services\OrderService;
use App\Support\AssetUrl;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CheckOutController extends Controller
{
    public function __construct(private CartStockService $stock) {}

    /** 
     * Tampilkan halaman checkout
     * Mengambil data dari session checkout_items dan DB
     */
    public function index(Request $request)
    {
        if (!Auth::check()) {
            return redirect(FrontendUrl::path('auth.login'))->with('error', 'Silakan login terlebih dahulu.');
        }

        // Ambil ID items yang dipilih dari session (disimpan saat checkout dari keranjang)
        $selectedIds = session('checkout_items');
        
        if (!$selectedIds || !is_array($selectedIds) || count($selectedIds) === 0) {
            return redirect(FrontendUrl::path('customer.cart.index'))->with('error', 'Tidak ada item yang dipilih untuk checkout.');
        }

        // Ambil data lengkap dari DB
        $cartItems = ShoppingCard::with('produk')
            ->where('user_id', Auth::id())
            ->whereIn('id', $selectedIds)
            ->orderBy('id')
            ->get();

        if ($cartItems->count() !== count($selectedIds)) {
            return redirect(FrontendUrl::path('customer.cart.index'))->with('error', 'Item tidak valid.');
        }

        if ($stockMessage = $this->stock->checkoutIssue($cartItems)) {
            return redirect(FrontendUrl::path('customer.cart.index'))->with('error', $stockMessage);
        }

        $user = Auth::user();
        $shippingAddresses = $user->addresses()->orderByDesc('is_primary')->orderBy('id')->get()
            ->map(fn ($address) => [
                'id' => $address->id,
                'label' => $address->label,
                'formatted_address' => $address->shippingLabel(),
            ]);
        $defaultAddress = $shippingAddresses->first()['formatted_address'] ?? implode(', ', array_filter([
            $user->address_line, $user->city, $user->province, $user->postal_code,
        ]));

        // Ambil metode pengiriman dan pembayaran dari DB
        $metodePengiriman = MetodePengiriman::all();
        $metodePembayaran = MetodePembayaran::forCheckout($request->routeIs('v1.customer.checkout.midtrans.*'))
            ->orderBy('id')->get();
        $memberVouchers = $this->availableMemberVouchers(Auth::id());

        // Hitung subtotal produk
        $tierDiscountPercent = $user->getTierDiscount();
        $tierDiscount = 0;
        $subtotalProduk = 0;
        $products = [];
        
        foreach ($cartItems as $item) {
            $harga = $item->produk->harga_diskon ?? $item->produk->harga ?? 0;
            $diskonPersen = $item->produk->diskon_persen ?? 0;
            $qty = $item->qty;
            $subtotal = $harga * $qty;
            $subtotalProduk += $subtotal;
            // Allocate the rounded order discount across rows so their totals add up.
            $discountSoFar = floor($subtotalProduk * $tierDiscountPercent);
            $itemTierDiscount = $discountSoFar - $tierDiscount;
            $tierDiscount = $discountSoFar;

            $products[] = [
                'cart_id' => $item->id,
                'produk_id' => $item->product_id,
                'nama' => $item->produk->nama_produk ?? 'Produk',
                'gambar' => $item->produk->gambar ?? 'placeholder.jpg',
                'gambar_url' => $item->produk ? $item->produk->image_url : AssetUrl::product(null),
                'ukuran' => $item->ukuran,
                'jenis_lengan' => $item->jenis_lengan,
                'qty' => $qty,
                'harga' => $harga,
                'harga_asli' => $item->produk->harga ?? $harga,
                'harga_diskon' => $harga,
                'diskon_persen' => $diskonPersen,
                'diskon_member_item' => $itemTierDiscount,
            ];
        }

        return $this->page('customer.pages.checkOut', compact(
            'products',
            'subtotalProduk',
            'defaultAddress',
            'shippingAddresses',
            'metodePengiriman',
            'metodePembayaran',
            'memberVouchers',
            'tierDiscount',
            'tierDiscountPercent',
            'user'
        ));
    }

    /**
     * Konfirmasi checkout dan reservasi stok sebelum membuka pembayaran.
     */
    public function store(CheckoutRequest $request, OrderService $orders)
    {
        $validated = $request->validated();

        // Ambil checkout_items dari session
        $selectedIds = session('checkout_items');
        
        if (! is_array($selectedIds) || $selectedIds === []) {
            if ($orderId = session('pending_payment_order_id')) {
                return $this->paymentRedirect($orderId);
            }

            return response()->json([
                'success' => false,
                'message' => 'Session checkout tidak valid.'
            ], 400);
        }

        // Ambil data cart items dari DB
        $cartItems = ShoppingCard::with('produk')
            ->where('user_id', Auth::id())
            ->whereIn('id', $selectedIds)
            ->get();

        if ($cartItems->count() !== count($selectedIds)) {
            throw ValidationException::withMessages(['cart' => 'Keranjang sudah berubah. Silakan checkout ulang.']);
        }

        if ($stockMessage = $this->stock->checkoutIssue($cartItems)) {
            return response()->json([
                'success' => false,
                'message' => $stockMessage
            ], 422);
        }

        // Ambil data metode pengiriman dan pembayaran
        $metodePengiriman = MetodePengiriman::find($request->metode_pengiriman_id);
        $metodePembayaran = MetodePembayaran::forCheckout($request->routeIs('v1.customer.checkout.midtrans.*'))
            ->find($validated['metode_pembayaran_id']);
        if (! $metodePembayaran) {
            throw ValidationException::withMessages(['metode_pembayaran_id' => 'Pilih metode pembayaran yang tersedia.']);
        }

        // Hitung total
        $subtotalProduk = 0;
        $products = [];

        foreach ($cartItems as $item) {
            $harga = $item->produk->harga_diskon ?? $item->produk->harga ?? 0;
            $diskonPersen = $item->produk->diskon_persen ?? 0;
            $qty = $item->qty;
            $subtotal = $harga * $qty;
            $subtotalProduk += $subtotal;

            $products[] = [
                'cart_id' => $item->id,
                'produk_id' => $item->product_id,
                'nama' => $item->produk->nama_produk ?? 'Produk',
                'gambar' => $item->produk->gambar ?? 'placeholder.jpg',
                'gambar_url' => $item->produk ? $item->produk->image_url : AssetUrl::product(null),
                'harga_diskon' => $harga,
                'diskon_persen' => $diskonPersen,
                'ukuran' => $item->ukuran,
                'jenis_lengan' => $item->jenis_lengan,
                'qty' => $qty,
                'harga' => $harga,
                'subtotal' => $subtotal,
            ];
        }

        $user = Auth::user();
        $shippingAddress = $validated['alamat'] ?? null;
        $recipient = null;
        if (! empty($validated['address_id'])) {
            $address = $user->addresses()->find($validated['address_id']);
            if (! $address) {
                throw ValidationException::withMessages(['address_id' => 'Pilih alamat pengiriman milik akun Anda.']);
            }
            $shippingAddress = $address->shippingLabel();
            $recipient = [
                'recipient_name' => $address->recipient_name,
                'recipient_phone' => $address->phone_number,
                'address' => $address->destinationAddress(),
            ];
        }

        $tierDiscountPercent = $user->isMemberActive() ? $user->getTierDiscount() : 0.00;
        $tierDiscount = floor($subtotalProduk * $tierDiscountPercent);

        $totalOngkir = (float) $metodePengiriman->harga;
        $requestedVoucherCode = trim((string) ($validated['voucher_code'] ?? ''));
        $voucher = $this->resolveMemberVoucher(Auth::id(), $requestedVoucherCode);

        if ($requestedVoucherCode !== '' && ! $voucher) {
            return response()->json([
                'success' => false,
                'message' => 'Voucher membership tidak valid atau sudah digunakan.'
            ], 422);
        }

        $voucherDiscount = $voucher ? $this->calculateVoucherDiscount($voucher, $subtotalProduk - $tierDiscount, $totalOngkir) : 0;
        $totalBayar = max(0, $subtotalProduk + $totalOngkir - $tierDiscount - $voucherDiscount);
        $tier = $user->isMemberActive() ? $user->membership_tier_info : null;
        $productVoucherDiscount = $voucher?->terms()->discount_type === 'free_shipping' ? 0 : $voucherDiscount;
        $pointsBase = max(0, $subtotalProduk - $tierDiscount - $productVoucherDiscount);
        $pointsAward = $tier ? (int) floor($pointsBase / $tier['rupiah_per_point'] * $tier['multiplier']) : 0;
        if ($metodePembayaran->midtrans_channel && MidtransPaymentService::amountInRupiah($totalBayar) === null) {
            throw ValidationException::withMessages(['metode_pembayaran_id' => 'Total pembayaran Midtrans harus lebih dari Rp0 dan dalam rupiah bulat.']);
        }

        $checkoutData = [
            'alamat' => $shippingAddress,
            'delivery_recipient' => $recipient,
            'metode_pengiriman' => [
                'id' => $metodePengiriman->id,
                'nama' => $metodePengiriman->nama_pengiriman,
                'deskripsi' => $metodePengiriman->deskripsi_pengiriman,
                'harga' => $metodePengiriman->harga,
            ],
            'metode_pembayaran' => [
                'id' => $metodePembayaran->id,
                'midtrans_channel' => $metodePembayaran->midtrans_channel,
                'nama' => $metodePembayaran->nama_pembayaran,
                'deskripsi' => $metodePembayaran->deskripsi_pembayaran,
            ],
            'products' => $products,
            'subtotal_produk' => $subtotalProduk,
            'total_ongkir' => $totalOngkir,
            'voucher' => $voucher ? [
                'redemption_id' => $voucher->id,
                'reward_id' => $voucher->reward_id,
                'code' => $voucher->voucher_code,
                'title' => $voucher->terms()->title ?? 'Voucher Member',
                'discount_type' => $voucher->terms()->discount_type ?? null,
                'discount_value' => $voucher->terms()->discount_value ?? 0,
                'discount' => $voucherDiscount,
            ] : null,
            'membership_tier' => $tier['code'] ?? null,
            'membership_points_award' => $pointsAward,
            'membership_tier_discount' => $tierDiscount,
            'voucher_discount' => $voucherDiscount,
            'total_bayar' => $totalBayar,
        ];

        try {
            $order = $orders->createOrder($checkoutData);
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages(['checkout' => $exception->getMessage()]);
        }

        session()->forget(['checkout_items', 'checkout_data']);
        session(['pending_payment_order_id' => $order->id]);

        return $this->paymentRedirect($order->id);
    }

    private function paymentRedirect(int $orderId)
    {
        return response()->json([
            'success' => true,
            'message' => 'Checkout berhasil!',
            'order_id' => $orderId,
            'redirect_url' => FrontendUrl::path('customer.payment.index'),
        ]);
    }

    private function availableMemberVouchers(int $userId)
    {
        if (! Auth::user()->isMemberActive()) {
            return collect();
        }

        return UserRewardRedemption::with('reward')
            ->where('user_id', $userId)
            ->available()
            ->latest()
            ->get()
            ->filter(fn ($voucher) => $voucher->reward !== null)
            ->values();
    }

    private function resolveMemberVoucher(int $userId, ?string $voucherCode): ?UserRewardRedemption
    {
        $voucherCode = trim((string) $voucherCode);

        if ($voucherCode === '' || ! Auth::user()->isMemberActive()) {
            return null;
        }

        return UserRewardRedemption::with('reward')
            ->where('user_id', $userId)
            ->where('voucher_code', $voucherCode)
            ->available()
            ->first();
    }

    private function calculateVoucherDiscount(UserRewardRedemption $voucher, float $subtotalProduk, float $totalOngkir): float
    {
        $reward = $voucher->terms();

        if (! $reward) {
            return 0;
        }

        $discount = match ($reward->discount_type) {
            'fixed' => (float) $reward->discount_value,
            'percent' => $reward->max_discount_value !== null && $reward->max_discount_value > 0
                ? min(floor($subtotalProduk * ((int) $reward->discount_value / 100)), (float) $reward->max_discount_value)
                : floor($subtotalProduk * ((int) $reward->discount_value / 100)),
            'free_shipping' => $totalOngkir,
            default => 0,
        };

        return min(max(0, $discount), $subtotalProduk + $totalOngkir);
    }
}
