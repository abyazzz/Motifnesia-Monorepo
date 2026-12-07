<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('orders')
            ->whereIn('payment_status', ['pending', 'waiting_verification', 'rejected'])
            ->where('inventory_status', 'reserved')
            ->whereNull('paid_at')
            ->whereNotNull('payment_deadline_at')
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($orders) {
                foreach ($orders as $candidate) {
                    DB::transaction(function () use ($candidate) {
                        $order = DB::table('orders')->where('id', $candidate->id)->lockForUpdate()->first();
                        if (! $order || ! in_array($order->payment_status, ['pending', 'waiting_verification', 'rejected'], true)
                            || $order->inventory_status !== 'reserved' || $order->paid_at || ! $order->payment_deadline_at) {
                            return;
                        }

                        $created = CarbonImmutable::parse($order->created_at, config('app.timezone'));
                        $previousDeadline = $created->setTimezone('Asia/Jakarta')->setTime(23, 59)
                            ->setTimezone(config('app.timezone'));
                        if (! CarbonImmutable::parse($order->payment_deadline_at, config('app.timezone'))->equalTo($previousDeadline)) {
                            return;
                        }

                        DB::table('orders')->where('id', $order->id)->update([
                            'payment_deadline_at' => $created->addMinutes(1439)->format('Y-m-d H:i:s'),
                        ]);
                    }, 3);
                }
            });
    }

    public function down(): void
    {
        // Deadline corrections are retained when rolling back to protect existing orders.
    }
};
