<?php

namespace App\Services;

use App\Exceptions\MidtransUnavailable;
use App\Models\MembershipPurchase;
use App\Models\MetodePembayaran;
use App\Models\Notification;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Support\WebApi\FrontendUrl;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class MidtransPaymentService
{
    private const SNAP_URL = 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    private const STATUS_URL = 'https://api.sandbox.midtrans.com/v2/';

    public function __construct(private OrderService $orders) {}

    public function configured(): bool
    {
        return filled(config('services.midtrans.server_key'))
            && filled(config('services.midtrans.client_key'))
            && filled(config('services.midtrans.signature_secret_key'));
    }

    public static function amountInRupiah(mixed $value): ?int
    {
        if ((! is_string($value) && ! is_int($value) && ! is_float($value))
            || ! preg_match('/\A[0-9]{1,13}(?:\.0{1,2})?\z/', (string) $value)
            || (int) $value === 0) {
            return null;
        }

        return (int) $value;
    }

    public function start(Order|MembershipPurchase $order): array
    {
        if (! $this->configured()) {
            throw new MidtransUnavailable('Pembayaran Midtrans Sandbox belum tersedia.');
        }

        return DB::transaction(function () use ($order) {
            $order = $order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $amount = self::amountInRupiah($order->total_bayar);
            if (! in_array($order->midtrans_channel, [MetodePembayaran::MIDTRANS_MANDIRI, MetodePembayaran::MIDTRANS_QRIS], true)
                || $order->payment_status !== Order::PAYMENT_PENDING
                || ($order instanceof Order && $order->inventory_status !== Order::INVENTORY_RESERVED)
                || ! $order->payment_deadline_at?->isFuture() || $amount === null) {
                throw ValidationException::withMessages(['order_id' => 'Pesanan ini tidak dapat dibayar melalui Midtrans.']);
            }

            if ($order->hasMidtransSession()) {
                return $this->snapSession($order->midtrans_snap_token, $order->midtrans_snap_url);
            }

            $remainingSeconds = $order->payment_deadline_at->getTimestamp() - now()->getTimestamp();
            if ($remainingSeconds < 20) {
                throw ValidationException::withMessages(['order_id' => 'Waktu yang tersisa tidak cukup untuk memulai sesi pembayaran baru.']);
            }

            $pageMinutes = max(5, (int) ceil($remainingSeconds / 60));
            $response = $this->request('POST', self::SNAP_URL, [
                'transaction_details' => [
                    'order_id' => $order->order_number,
                    'gross_amount' => $amount,
                ],
                'enabled_payments' => [$order->midtrans_channel],
                'expiry' => [
                    'start_time' => $order->payment_deadline_at->copy()->subMinutes(Order::PAYMENT_WINDOW_MINUTES)
                        ->timezone('Asia/Jakarta')->format('Y-m-d H:i:s O'),
                    'unit' => 'minutes',
                    'duration' => Order::PAYMENT_WINDOW_MINUTES,
                ],
                'page_expiry' => ['unit' => 'minutes', 'duration' => $pageMinutes],
                'callbacks' => ['finish' => $order instanceof MembershipPurchase
                    ? FrontendUrl::to('customer.membership.payment', ['purchase' => $order->id])
                    : FrontendUrl::to('customer.payment.index', ['order' => $order->id])],
            ]);
            $token = $response->json('token');
            if (! $response->created() || ! is_string($token) || $token === '') {
                throw $this->unexpectedResponse($order, $response);
            }

            $url = $response->json('redirect_url');
            $url = is_string($url) && str_starts_with($url, 'https://app.sandbox.midtrans.com/snap/') ? $url : null;
            $order->update([
                'midtrans_snap_url' => $url,
                'midtrans_snap_token' => $token,
                'midtrans_page_expires_at' => now()->addMinutes($pageMinutes),
            ]);

            return $this->snapSession($token, $url);
        });
    }

    private function snapSession(string $token, ?string $url): array
    {
        return [
            'snap_token' => $token,
            'snap_url' => $url ?? 'https://app.sandbox.midtrans.com/snap/v2/vtweb/'.rawurlencode($token),
        ];
    }

    public function hasValidSignature(array $notification): bool
    {
        $secret = config('services.midtrans.signature_secret_key');
        if (blank($secret)) {
            throw new MidtransUnavailable('Verifikasi notifikasi Midtrans belum tersedia.');
        }

        $signed = $notification['order_id'].$notification['status_code'].$notification['gross_amount'];

        return hash_equals(hash('sha512', $signed.$secret), $notification['signature_key']);
    }

    public function expireIfDue(Order $order): bool
    {
        return $order->hasMidtransSession()
            ? $this->reconcile($order)
            : $this->orders->expirePayment($order->id);
    }

    /** Returns true when reconciliation releases an expired reservation. */
    public function reconcile(Order|MembershipPurchase $order, bool $fromNotification = false): bool
    {
        if (! $order->hasMidtransSession() || $order->paid_at
            || in_array($order->payment_status, ['verified', Order::PAYMENT_REVIEW], true)) {
            return false;
        }

        $response = $this->request('GET', self::STATUS_URL.rawurlencode($order->order_number).'/status');
        $statusCode = (string) $response->json('status_code');
        if ($statusCode === '404' && ($response->notFound() || $response->ok())) {
            if ($fromNotification) {
                throw $this->unexpectedResponse($order, $response);
            }
            // A Snap page can exist before Midtrans has a transaction to report.
            return $order->midtrans_page_expires_at?->lessThanOrEqualTo(now())
                && $this->expireClosedPayment($order);
        }

        $transaction = $response->json();
        $expectedAmount = self::amountInRupiah($order->total_bayar);
        if (! $response->successful() || ! is_array($transaction)
            || ($transaction['order_id'] ?? null) !== $order->order_number
            || ($transaction['currency'] ?? 'IDR') !== 'IDR'
            || $expectedAmount === null || self::amountInRupiah($transaction['gross_amount'] ?? null) !== $expectedAmount
            || ! is_string($transaction['transaction_status'] ?? null)) {
            throw $this->unexpectedResponse($order, $response);
        }

        if (in_array($transaction['transaction_status'], ['expire', 'cancel', 'deny'], true)) {
            return $this->expireClosedPayment($order);
        }

        if ($transaction['transaction_status'] === 'settlement') {
            $expectedType = $order->midtrans_channel === MetodePembayaran::MIDTRANS_MANDIRI ? 'echannel' : 'qris';
            $transactionId = $transaction['transaction_id'] ?? null;
            if ($statusCode !== '200' || ($transaction['fraud_status'] ?? 'accept') !== 'accept'
                || ($transaction['payment_type'] ?? null) !== $expectedType
                || ! is_string($transactionId) || $transactionId === '' || strlen($transactionId) > 255) {
                throw $this->unexpectedResponse($order, $response);
            }

            try {
                $settledAt = Carbon::make($transaction['settlement_time'] ?? null, 'Asia/Jakarta');
            } catch (InvalidFormatException) {
                throw $this->unexpectedResponse($order, $response);
            }
            if ($order instanceof MembershipPurchase) {
                $this->settleMembership($order, $transactionId, $settledAt ?? now());
            } else {
                $this->settle($order, $transactionId, $settledAt);
            }
        }

        return false;
    }

    private function expireClosedPayment(Order|MembershipPurchase $order): bool
    {
        if ($order instanceof Order) {
            return $this->orders->expirePayment($order->id, midtransClosed: true);
        }

        return (bool) MembershipPurchase::whereKey($order->id)
            ->where('payment_status', 'pending')->update(['payment_status' => 'expired']);
    }

    private function settleMembership(MembershipPurchase $purchase, string $transactionId, Carbon $paidAt): void
    {
        DB::transaction(function () use ($purchase, $transactionId, $paidAt) {
            User::whereKey($purchase->user_id)->lockForUpdate()->firstOrFail();
            $purchase = MembershipPurchase::lockForUpdate()->findOrFail($purchase->id);
            if ($purchase->paid_at) {
                return;
            }

            $paidAt = $paidAt->copy()->timezone(config('app.timezone'));
            $last = MembershipPurchase::where('user_id', $purchase->user_id)
                ->where('payment_status', 'verified')->where('ends_at', '>', $paidAt)->latest('ends_at')->first();

            $startsAt = $last?->ends_at ?? $paidAt;
            $purchase->update([
                'paid_at' => $paidAt, 'payment_number' => $transactionId, 'payment_status' => 'verified',
                'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addDays($purchase->duration_days),
            ]);
            Notification::create([
                'user_id' => $purchase->user_id,
                'type' => 'membership_registered',
                'title' => 'Pembayaran paket membership berhasil',
                'message' => $purchase->plan_name.' berlaku dari '.$startsAt->format('d/m/Y').' sampai '.$purchase->ends_at->format('d/m/Y').'.',
                'link' => FrontendUrl::to('customer.membership.index'),
                'priority' => 'important',
                'is_read' => false,
            ]);
        }, 3);
    }

    private function settle(Order $order, string $transactionId, ?Carbon $settledAt): void
    {
        DB::transaction(function () use ($order, $transactionId, $settledAt) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->paid_at || in_array($order->payment_status, ['verified', Order::PAYMENT_REVIEW], true)) {
                return;
            }

            $paidAt = $settledAt ?? now();
            $canProcess = $order->payment_status === Order::PAYMENT_PENDING
                && $order->inventory_status === Order::INVENTORY_RESERVED
                && (int) $order->delivery_status_id === (int) config('order.delivery_status.pending')
                && $paidAt->greaterThanOrEqualTo($order->created_at)
                && $order->payment_deadline_at?->greaterThanOrEqualTo($paidAt);

            if ($canProcess) {
                $order->update([
                    'payment_status' => 'verified',
                    'payment_number' => $transactionId,
                    'paid_at' => $paidAt->copy()->setTimezone(config('app.timezone')),
                    'payment_verified_at' => now(),
                    'delivery_status_id' => config('order.delivery_status.processing'),
                ]);
                $this->orders->grantMembershipRewardPoints($order);
                $order->user?->updateSpendingAndTier();
            } else {
                $order->update([
                    'payment_status' => Order::PAYMENT_REVIEW,
                    'payment_number' => $transactionId,
                    'payment_note' => 'Pembayaran diterima setelah tenggat atau reservasi stok sudah dilepas. Perlu peninjauan Finance.',
                ]);
            }

            OrderStatusHistory::create([
                'order_id' => $order->id,
                'delivery_status_id' => $order->delivery_status_id,
                'changed_at' => now(),
            ]);
            Notification::create([
                'user_id' => $order->user_id,
                'type' => 'order',
                'title' => $canProcess ? 'Pembayaran berhasil' : 'Pembayaran sedang ditinjau',
                'message' => 'Pesanan '.$order->order_number.($canProcess
                    ? ' sudah dibayar dan sedang diproses.'
                    : ' memerlukan peninjauan pembayaran.'),
                'link' => FrontendUrl::to('customer.payment.index', ['order' => $order->id]),
                'priority' => 'important',
                'is_read' => false,
            ]);
        }, 3);
    }

    private function request(string $method, string $url, array $body = []): Response
    {
        $serverKey = config('services.midtrans.server_key');
        if (blank($serverKey)) {
            throw new MidtransUnavailable('Pembayaran Midtrans Sandbox belum tersedia.');
        }

        try {
            $request = Http::withBasicAuth($serverKey, '')
                ->acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting();

            $notificationUrl = config('services.midtrans.notification_url');
            if ($url === self::SNAP_URL && filled($notificationUrl)) {
                $request->withHeaders(['X-Override-Notification' => $notificationUrl]);
            }

            return $request->send($method, $url, $body === [] ? [] : ['json' => $body]);
        } catch (ConnectionException) {
            throw new MidtransUnavailable('Midtrans Sandbox sedang tidak dapat dihubungi. Silakan coba lagi.');
        }
    }

    private function unexpectedResponse(Order|MembershipPurchase $order, Response $response): MidtransUnavailable
    {
        Log::warning('Respons Midtrans tidak dapat diproses.', [
            'order_id' => $order->id,
            'http_status' => $response->status(),
        ]);

        return new MidtransUnavailable('Pembayaran belum dapat dikonfirmasi oleh Midtrans. Silakan coba lagi.');
    }
}
