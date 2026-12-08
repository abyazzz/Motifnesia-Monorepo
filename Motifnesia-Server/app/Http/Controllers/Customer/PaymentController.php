<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\MidtransUnavailable;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\MidtransPaymentService;
use App\Services\ProofMedia;
use App\Support\WebApi\FrontendUrl;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class PaymentController extends Controller
{
    public function index(Request $request, MidtransPaymentService $midtrans)
    {
        if (!Auth::check()) {
            return redirect(FrontendUrl::path('auth.login'))->with('error', 'Silakan login terlebih dahulu.');
        }

        $orderId = filter_var($request->query('order', session('pending_payment_order_id')), FILTER_VALIDATE_INT);
        $order = $orderId ? Order::with(['orderItems', 'metodePengiriman', 'metodePembayaran'])
            ->where('user_id', Auth::id())->find($orderId) : null;

        if (! $order) {
            return redirect(FrontendUrl::path('customer.cart.index'))->with('error', 'Pesanan untuk pembayaran tidak ditemukan.');
        }

        if ($order->payment_deadline_at?->lessThanOrEqualTo(now())
            && in_array($order->payment_status, [Order::PAYMENT_PENDING, 'waiting_verification', 'rejected'], true)) {
            try {
                $midtrans->expireIfDue($order);
            } catch (MidtransUnavailable) {
                // The scheduler retries when Midtrans is reachable again.
            }
            $order->refresh();
        }

        $paymentDeadline = $order->payment_deadline_at?->timezone('Asia/Jakarta');
        $checkoutData = [
            'metode_pembayaran' => [
                'nama' => $order->metodePembayaran->nama_pembayaran,
                'deskripsi' => $order->metodePembayaran->deskripsi_pembayaran,
            ],
            'subtotal_produk' => $order->orderItems->sum('subtotal'),
            'total_ongkir' => $order->total_ongkir,
            'membership_tier_discount' => $order->membership_tier_discount,
            'voucher_discount' => $order->voucher_discount,
            'total_bayar' => $order->total_bayar,
        ];

        return $this->page('customer.pages.payment', [
            'checkoutData' => $checkoutData,
            'paymentDeadline' => $paymentDeadline,
            'midtrans' => $order->midtrans_channel ? [
                'clientKey' => $midtrans->configured() && $order->payment_status === Order::PAYMENT_PENDING
                    ? config('services.midtrans.client_key') : null,
                'started' => $order->hasMidtransSession(),
                'canStart' => $order->payment_status === Order::PAYMENT_PENDING && $paymentDeadline?->isFuture(),
            ] : null,
            'paymentOrder' => [
                'id' => $order->id,
                'number' => $order->order_number,
                'status' => $order->payment_status,
                'items' => $order->orderItems->map(fn ($item) => $item->only([
                    'nama_produk', 'jenis_lengan', 'ukuran', 'qty', 'subtotal',
                ]))->all(),
            ],
        ]);
    }

    public function startMidtrans(Request $request, MidtransPaymentService $midtrans)
    {
        $order = $this->ownedOrder($request);
        try {
            return response()->json($midtrans->start($order));
        } catch (MidtransUnavailable $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }
    }

    public function midtransStatus(Request $request, MidtransPaymentService $midtrans)
    {
        $order = $this->ownedOrder($request);
        try {
            $midtrans->reconcile($order);
        } catch (MidtransUnavailable $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return response()->json(['payment_status' => $order->fresh()->payment_status]);
    }

    private function ownedOrder(Request $request): Order
    {
        $validated = $request->validate(['order_id' => 'required|integer|min:1']);

        return Order::where('user_id', Auth::id())->whereNotNull('midtrans_channel')->findOrFail($validated['order_id']);
    }

    /**
     * Terima bukti pembayaran untuk client yang masih memakai alur manual.
     */
    public function store(Request $request, ProofMedia $media)
    {
        if (!Auth::check()) {
            return redirect(FrontendUrl::path('auth.login'))->with('error', 'Silakan login terlebih dahulu.');
        }

        // Validasi nomor pembayaran dan bukti transfer
        $validator = Validator::make($request->all(), [
            'payment_number' => 'required|string|min:10',
            'payment_proof' => 'required|image|mimes:jpeg,png,jpg,gif|max:5120'
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Validasi gagal: ' . $validator->errors()->first());
        }

        $orderId = session('pending_payment_order_id');
        if (! $orderId) {
            return redirect(FrontendUrl::path('customer.cart.index'))->with('error', 'Pesanan untuk pembayaran tidak ditemukan.');
        }

        $gambarPath = null;
        try {
            $gambarPath = $media->store($request->file('payment_proof'), 'payment');
            DB::transaction(function () use ($orderId, $request, $gambarPath) {
                $order = Order::where('user_id', Auth::id())->lockForUpdate()->find($orderId);
                if (! $order || $order->payment_status !== Order::PAYMENT_PENDING
                    || $order->midtrans_channel !== null
                    || $order->inventory_status !== Order::INVENTORY_RESERVED
                    || ! $order->payment_deadline_at?->isFuture()) {
                    throw new DomainException('Pesanan ini sudah diproses atau melewati tenggat pembayaran.');
                }

                $order->update([
                    'payment_number' => $request->payment_number,
                    'payment_proof' => $gambarPath,
                    'payment_status' => 'waiting_verification',
                ]);
            }, 3);
 
            // Redirect ke success page dengan order id
            return redirect(FrontendUrl::path('customer.transaction.success', $orderId))
                ->with('success', 'Transaksi berhasil! Menunggu konfirmasi pembayaran.');

        } catch (\Exception $exception) {
            if ($gambarPath) {
                Storage::disk('local')->delete($gambarPath);
            }
            if (! $exception instanceof DomainException) {
                report($exception);
            }

            return redirect()->back()
                ->with('error', $exception instanceof DomainException
                    ? $exception->getMessage()
                    : 'Gagal memproses pembayaran. Silakan periksa checkout dan coba kembali.')
                ->withInput();
        }
    }

    /**
     * Halaman sukses setelah transaksi
     */
    public function orderDetails(int $orderId)
    {
        return $this->orderPage($orderId, paymentRequired: false);
    }

    public function success($orderId)
    {
        return $this->orderPage($orderId, paymentRequired: true);
    }

    private function orderPage($orderId, bool $paymentRequired)
    {
        if (!Auth::check()) {
            return redirect(FrontendUrl::path('auth.login'));
        }

        // Ambil detail order dengan items
        $order = Order::with(['orderItems', 'metodePengiriman', 'metodePembayaran', 'deliveryStatus', 'shipment',
            'statusHistory' => fn ($history) => $history->with('deliveryStatus')->orderBy('changed_at')->orderBy('id'),
        ])
            ->where('id', $orderId)
            ->where('user_id', Auth::id())
            ->first();

        if (!$order) {
            abort_unless($paymentRequired, 404);

            return redirect(FrontendUrl::path('customer.home'))->with('error', 'Transaksi tidak ditemukan.');
        }

        if ($paymentRequired && $order->midtrans_channel && $order->payment_status !== 'verified') {
            return redirect(FrontendUrl::path('customer.payment.index', ['order' => $order->id]));
        }

        return $this->page('customer.pages.transactionSuccess', [
            'order' => $order,
            'canConfirmReceipt' => $order->canConfirmReceipt(),
            ...(! $paymentRequired ? ['itemActions' => PurchaseHistoryController::getHistoryData($order->id)] : []),
        ]);
    }
}
