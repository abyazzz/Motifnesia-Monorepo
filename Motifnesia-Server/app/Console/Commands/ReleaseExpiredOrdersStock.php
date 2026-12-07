<?php

namespace App\Console\Commands;

use App\Exceptions\MidtransUnavailable;
use App\Models\Order;
use App\Services\MidtransPaymentService;
use Illuminate\Console\Command;

class ReleaseExpiredOrdersStock extends Command
{
    protected $signature = 'app:release-expired-stocks';

    protected $description = 'Release stock reserved for orders with expired payments';

    public function handle(MidtransPaymentService $midtrans): int
    {
        $expired = 0;
        $deferred = 0;
        $candidates = Order::whereIn('payment_status', [Order::PAYMENT_PENDING, 'waiting_verification', 'rejected'])
            ->whereNull('paid_at')
            ->where('payment_deadline_at', '<=', now())
            ->lazyById(100);

        foreach ($candidates as $order) {
            try {
                if ($midtrans->expireIfDue($order)) {
                    $expired++;
                }
            } catch (MidtransUnavailable) {
                $deferred++;
            }
        }

        $this->info("Released stock for {$expired} expired order(s).");
        if ($deferred > 0) {
            $this->warn("Awaiting Midtrans confirmation for {$deferred} order(s).");
        }

        return self::SUCCESS;
    }
}
