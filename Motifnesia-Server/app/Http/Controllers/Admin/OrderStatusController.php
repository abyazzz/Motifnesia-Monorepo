<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\DeliveryStatus;
use App\Models\Notification;
use App\Services\AuditLogService;
use App\Services\OrderService;
use App\Services\OrderFulfillmentService;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderStatusController extends Controller
{
    /**
     * Menampilkan halaman status pengiriman.
     */
    public function index()
    {
        // Ambil semua orders dengan relasi
        $orders = Order::with(['user', 'orderItems.produk', 'metodePengiriman', 'metodePembayaran', 'deliveryStatus', 'shipment.dispatcher:id,name,full_name'])
            ->orderBy('created_at', 'desc')
            ->get();

        // Ambil semua delivery status untuk dropdown
        $deliveryStatuses = DeliveryStatus::all();

        return $this->page('admin.pages.orderStatus', [
            'orders' => $orders,
            'deliveryStatuses' => $deliveryStatuses,
            'pendingDeliveryStatusId' => (int) config('order.delivery_status.pending'),
            'canManageFulfillment' => Gate::allows('manage-order-fulfillment'),
            'fulfillment' => $orders->mapWithKeys(fn (Order $order) => [$order->id => [
                'next_status' => $order->nextFulfillmentStatus(),
                'can_save_shipment' => $order->canSaveShipment(),
                'recipient' => $order->shipmentRecipient(),
            ]])->all(),
            'shipmentStatuses' => config('order.delivery_status'),
            'paymentStatuses' => [
                'waiting_verification' => 'Menunggu Verifikasi',
                'verified' => 'Terverifikasi',
                'rejected' => 'Ditolak',
                Order::PAYMENT_PENDING => 'Menunggu Pembayaran',
                Order::PAYMENT_REVIEW => 'Pembayaran Perlu Ditinjau',
                'expired' => 'Kedaluwarsa',
            ],
            'activePage' => 'order-status'
        ]);
    }

    public function updateStatus(Request $request, int $id, OrderFulfillmentService $fulfillment)
    {
        Gate::authorize('manage-order-fulfillment');
        $statuses = config('order.delivery_status');
        $validated = $request->validate([
            'delivery_status_id' => ['required', 'integer', Rule::in([
                $statuses['packed'], $statuses['in_transit'], $statuses['delivered'],
            ])],
        ]);

        try {
            $fulfillment->advance($id, (int) $validated['delivery_status_id']);
        } catch (\DomainException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json(['success' => true, 'message' => 'Status pengiriman diperbarui.']);
    }

    public function updatePaymentStatus(Request $request, $id, OrderService $orderService)
    {
        Gate::authorize('is-finance');
        $request->validate([
            'payment_status' => 'required|in:waiting_verification,verified,rejected',
            'payment_note' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($request, $id, $orderService) {
            $order = Order::with('user')->lockForUpdate()->findOrFail($id);
            $status = $request->payment_status;
            if ($order->midtrans_channel) {
                throw ValidationException::withMessages(['payment_status' => 'Status pembayaran pesanan ini diperbarui oleh Midtrans.']);
            }
            if ($order->payment_status === Order::PAYMENT_PENDING) {
                throw ValidationException::withMessages(['payment_status' => 'Pesanan belum memiliki pembayaran yang dapat diverifikasi.']);
            }
            if ($order->payment_status === 'expired' || $order->inventory_status === Order::INVENTORY_RELEASED
                || (! $order->paid_at && $order->payment_deadline_at?->lessThanOrEqualTo(now()))
                || ($order->inventory_status === Order::INVENTORY_DISPATCHED && $status !== 'verified')) {
                throw ValidationException::withMessages(['payment_status' => 'Status pembayaran tidak dapat diubah setelah pesanan kedaluwarsa atau dikirim.']);
            }

            $order->payment_status = $status;
            $order->payment_note = $request->payment_note;

            if ($status === 'verified') {
                $order->paid_at = $order->paid_at ?: now();
                $order->payment_verified_at = now();
                $order->payment_rejected_at = null;
                if ((int) $order->delivery_status_id === (int) config('order.delivery_status.pending')) {
                    $order->delivery_status_id = config('order.delivery_status.processing');
                }
                $order->save();
                if ($order->wasChanged('delivery_status_id')) {
                    OrderStatusHistory::create([
                        'order_id' => $order->id,
                        'delivery_status_id' => $order->delivery_status_id,
                        'changed_at' => now(),
                    ]);
                }

                $orderService->grantMembershipRewardPoints($order->fresh('user'));

                if ($order->user) {
                    $order->user->updateSpendingAndTier();
                }
            } elseif ($status === 'rejected') {
                $order->payment_rejected_at = now();
                $order->payment_verified_at = null;
                $order->save();
            } else {
                $order->payment_verified_at = null;
                $order->payment_rejected_at = null;
                if ((int) $order->delivery_status_id === (int) config('order.delivery_status.pending')) {
                    $order->delivery_status_id = config('order.delivery_status.processing');
                }
                $order->save();
                if ($order->wasChanged('delivery_status_id')) {
                    OrderStatusHistory::create([
                        'order_id' => $order->id,
                        'delivery_status_id' => $order->delivery_status_id,
                        'changed_at' => now(),
                    ]);
                }
            }

            Notification::create([
                'user_id' => $order->user_id,
                'type' => 'order',
                'title' => 'Status Pembayaran Pesanan #' . $order->id,
                'message' => 'Status pembayaran pesanan Anda: ' . ($status === 'verified' ? 'Terverifikasi' : ($status === 'rejected' ? 'Ditolak' : 'Menunggu Verifikasi')) . '.',
                'link' => FrontendUrl::to('customer.profile.index'),
                'priority' => $status === 'rejected' ? 'urgent' : 'important',
                'is_read' => false,
            ]);

            AuditLogService::log('update_payment_status', $order, null, [
                'new_payment_status' => $status,
                'payment_note' => $request->payment_note,
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Status pembayaran berhasil diperbarui.'
        ]);
    }
}  
