<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PointTransaction;
use App\Models\ProductReturn;
use App\Models\User;
use App\Models\UserRewardRedemption;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReportController extends Controller
{
    private const PAID_TIME = 'COALESCE(paid_at, payment_verified_at)';

    public function index(Request $request)
    {
        Gate::authorize('is-finance');
        $period = ReportPeriod::from($request);
        $orders = $this->orders($period);
        $refunds = $this->refunds($period);
        [$start, $end] = $period->bounds();

        $sales = (clone $orders)->toBase()->selectRaw('COUNT(*) AS count, SUM(total_bayar) AS paid,
            SUM(voucher_discount) AS discounts, SUM(CASE WHEN membership_redemption_id IS NOT NULL THEN 1 ELSE 0 END) AS vouchers')->first();
        $totalRevenue = (float) $sales->paid;
        $totalRefund = (float) (clone $refunds)->sum('refund_amount');
        $items = OrderItem::whereIn('order_id', (clone $orders)->select('id'));
        $points = PointTransaction::where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('type, SUM(points) AS total')->groupBy('type')->pluck('total', 'type');

        return $this->page('admin.pages.salesReport', [
            'filters' => $period->filters(),
            'totalRevenue' => $totalRevenue,
            'totalRefund' => $totalRefund,
            'netCash' => round($totalRevenue - $totalRefund, 2),
            'totalOrders' => $sales->count,
            'totalProductsSold' => (clone $items)->sum('qty'),
            'voucherDiscountTotal' => $sales->discounts ?? 0,
            'memberOrders' => $sales->vouchers ?? 0,
            'pointsEarned' => $points->get('earn', 0),
            'pointsRedeemed' => $points->get('redeem', 0),
            'activeMembers' => User::where('is_member', true)->where('membership_status', 'active')->count(),
            'vouchersRedeemed' => UserRewardRedemption::where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'orders' => (clone $orders)->select(['id', 'order_number', 'user_id', 'metode_pembayaran_id',
                'paid_at', 'payment_verified_at', 'voucher_code', 'voucher_discount', 'total_bayar', 'midtrans_channel'])
                ->with(['user:id,name,full_name', 'metodePembayaran'])
                ->withSum('orderItems', 'qty')->orderByRaw(self::PAID_TIME.' DESC')->latest('id')
                ->paginate(20, pageName: 'sales_page'),
            'refunds' => (clone $refunds)->select(['id', 'order_id', 'order_item_id', 'refund_amount', 'refunded_at', 'created_at', 'status', 'return_stage'])
                ->with(['order:id,order_number', 'orderItem:id,nama_produk'])
                ->latest('refunded_at')->latest('id')->paginate(20, pageName: 'refunds_page'),
            'topProducts' => $items->selectRaw('produk_id, SUM(qty) as total_sold')
                ->groupBy('produk_id')->orderByDesc('total_sold')->orderBy('produk_id')
                ->limit(5)->with('produk:id,nama_produk')->get(),
            'chartData' => $this->dailySales($orders, $period),
            'undatedPaidOrders' => Order::where('payment_status', 'verified')->whereNull('paid_at')->whereNull('payment_verified_at')->count(),
            'undatedRefunds' => $this->recordedRefunds()->whereNull('refunded_at')->count(),
            'activePage' => 'sales-report',
        ]);
    }

    public function export(Request $request)
    {
        Gate::authorize('is-finance');
        $period = ReportPeriod::from($request);
        $orders = $this->orders($period);
        $refunds = $this->refunds($period);

        return response()->streamDownload(function () use ($orders, $refunds) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Jenis', 'Waktu (WIB)', 'Nomor pesanan', 'ID retur', 'Pelanggan', 'Produk',
                'Metode', 'Voucher', 'Diskon voucher', 'Pembayaran', 'Refund'], escape: '');

            foreach ($orders->with(['user:id,name,full_name', 'orderItems:id,order_id,nama_produk', 'metodePembayaran'])
                ->orderByRaw(self::PAID_TIME.' DESC')->latest('id')->lazy(250) as $order) {
                fputcsv($file, [
                    'Pembayaran', ($order->paid_at ?? $order->payment_verified_at)->setTimezone(ReportPeriod::TIMEZONE)->format('Y-m-d H:i:s'),
                    $this->safeCell($order->order_number), '', $this->safeCell($order->user?->full_name ?: $order->user?->name),
                    $this->safeCell($order->orderItems->pluck('nama_produk')->implode(', ')),
                    $this->safeCell($order->midtrans_channel ?: ($order->metodePembayaran?->nama_pembayaran ?? $order->metodePembayaran?->nama)),
                    $this->safeCell($order->voucher_code), $order->voucher_discount, $order->total_bayar, '',
                ], escape: '');
            }
            foreach ($refunds->with(['order:id,order_number', 'orderItem:id,nama_produk'])->latest('refunded_at')->latest('id')->lazy(250) as $refund) {
                fputcsv($file, [
                    'Refund', $refund->refunded_at->toDateString(), $this->safeCell($refund->order?->order_number),
                    $refund->id, '', $this->safeCell($refund->orderItem?->nama_produk), '', '', '', '', $refund->refund_amount,
                ], escape: '');
            }
            fclose($file);
        }, 'laporan-penjualan-'.$period->start->toDateString().'-'.$period->end->toDateString().'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function orders(ReportPeriod $period): Builder
    {
        [$start, $end] = $period->bounds();

        return Order::where('payment_status', 'verified')
            ->where(fn ($query) => $query->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
                ->orWhere(fn ($query) => $query->whereNull('paid_at')
                    ->where('payment_verified_at', '>=', $start)->where('payment_verified_at', '<', $end)));
    }

    private function recordedRefunds(): Builder
    {
        return ProductReturn::where('refund_status', 'Selesai')->where('refund_amount', '>', 0);
    }

    private function refunds(ReportPeriod $period): Builder
    {
        // Refunds are recorded by calendar date, while payments carry a timestamp.
        return $this->recordedRefunds()
            ->where('refunded_at', '>=', $period->start->toDateString())
            ->where('refunded_at', '<', $period->end->addDay()->toDateString());
    }

    private function dailySales(Builder $orders, ReportPeriod $period): array
    {
        $totals = [];
        foreach ((clone $orders)->toBase()->selectRaw(self::PAID_TIME.' AS paid_time, total_bayar')->cursor() as $row) {
            $date = CarbonImmutable::parse($row->paid_time, config('app.timezone'))->setTimezone(ReportPeriod::TIMEZONE)->toDateString();
            $totals[$date] = ($totals[$date] ?? 0) + (float) $row->total_bayar;
        }

        $chart = [];
        for ($day = $period->start; $day->lte($period->end); $day = $day->addDay()) {
            $chart[] = ['date' => $day->format('d M'), 'total' => round($totals[$day->toDateString()] ?? 0, 2)];
        }

        return $chart;
    }

    private function safeCell(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[\s]*[=+\-@]|^[\t\r\n]/', $value) ? "'".$value : $value;
    }
}
