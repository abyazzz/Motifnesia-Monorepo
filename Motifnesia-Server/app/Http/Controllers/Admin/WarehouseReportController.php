<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductReturn;
use App\Models\Produk;
use App\Models\StockMovement;
use App\Models\StockProcurement;
use App\Services\StockInventoryService;
use App\Support\ProductVariant;
use App\Support\ReportPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WarehouseReportController extends Controller
{
    public function index(Request $request, StockInventoryService $inventory)
    {
        Gate::authorize('is-gudang');
        $filters = $request->validate([
            'tab' => 'nullable|in:inventory,procurements',
            'product_id' => 'nullable|integer|exists:produk,id',
            'low_only' => 'nullable|boolean',
            'status' => ['nullable', Rule::in(array_keys(StockProcurement::statusLabels()))],
        ]);
        $period = ReportPeriod::from($request);
        $tab = $filters['tab'] ?? 'inventory';

        return $this->page('admin.pages.warehouse.reports', [
            'tab' => $tab,
            'filters' => $period->filters() + $filters,
            'activePage' => 'warehouse-reports',
            'sleeves' => ProductVariant::SLEEVES,
            ...($tab === 'procurements'
                ? $this->procurements($period, $filters['status'] ?? null)
                : $this->inventory($period, $inventory, $filters['product_id'] ?? null, (bool) ($filters['low_only'] ?? false))),
        ]);
    }

    private function inventory(ReportPeriod $period, StockInventoryService $inventory, ?int $productId, bool $lowOnly): array
    {
        [$start, $end] = $period->bounds();
        $balances = $inventory->stockMatrix($productId)->flatMap(function (array $stock) {
            $rows = [];
            foreach ($stock['variants'] as $sleeve => $sizes) {
                foreach ($sizes as $size => $balance) {
                    if ($balance['tracked']) {
                        $rows[] = [
                            'product' => $stock['product']->nama_produk,
                            'sleeve' => $sleeve,
                            'size' => $size,
                        ] + $balance;
                    }
                }
            }
            return $rows;
        });
        $lowStock = $balances->where('system', '<', StockInventoryService::LOW_STOCK);
        $movements = StockMovement::where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->when($productId, fn ($query) => $query->where('produk_id', $productId));
        $counts = (clone $movements)->toBase()->selectRaw(
            'SUM(CASE WHEN warehouse_stock_after > warehouse_stock_before THEN warehouse_stock_after - warehouse_stock_before ELSE 0 END) AS incoming,
             SUM(CASE WHEN warehouse_stock_after < warehouse_stock_before THEN warehouse_stock_before - warehouse_stock_after ELSE 0 END) AS outgoing,
             SUM(CASE WHEN movement_type = ? THEN 1 ELSE 0 END) AS opnames', ['stock_opname'],
        )->first();

        return [
            'lowStockThreshold' => StockInventoryService::LOW_STOCK,
            'products' => Produk::without(['coverPhoto', 'sizeStocks'])->orderBy('nama_produk')->get(['id', 'nama_produk']),
            'balances' => ($lowOnly ? $lowStock : $balances)->values(),
            'balanceSummary' => [
                'Stok tersedia' => $balances->sum('system'),
                'Stok fisik' => $balances->sum('warehouse'),
                'Dicadangkan' => $balances->sum('reserved'),
                'Varian stok rendah' => $lowStock->count(),
            ],
            'movementSummary' => [
                'Fisik masuk' => $counts->incoming ?? 0,
                'Fisik keluar' => $counts->outgoing ?? 0,
                'Penyesuaian opname' => $counts->opnames ?? 0,
            ],
            'movements' => $movements->with('produk:id,nama_produk')->latest()->latest('id')->paginate(25, pageName: 'movement_page'),
            'inspections' => ProductReturn::where('received_at', '>=', $start)->where('received_at', '<', $end)
                ->when($productId, fn ($query) => $query->where('produk_id', $productId))
                ->select(['id', 'order_item_id', 'created_at', 'received_at', 'received_qty', 'return_stage', 'restocked', 'inspection_note'])
                ->with('orderItem:id,nama_produk,ukuran,jenis_lengan')
                ->latest('received_at')->latest('id')->paginate(20, pageName: 'inspection_page'),
        ];
    }

    private function procurements(ReportPeriod $period, ?string $status): array
    {
        [$start, $end] = $period->bounds();
        $query = StockProcurement::where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->when($status, fn ($query) => $query->where('status', $status));
        $statuses = (clone $query)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $procurements = $query->with(['supplier:id,name', 'items.produk:id,nama_produk,sku'])
            ->latest()->latest('id')->paginate(15);
        $receipts = StockMovement::where('reference_type', StockProcurement::class)
            ->where('movement_type', 'procurement_applied')->whereIn('reference_id', $procurements->getCollection()->modelKeys())
            ->selectRaw('reference_id, produk_id, jenis_lengan, SUM(warehouse_stock_after - warehouse_stock_before) AS qty')
            ->groupBy('reference_id', 'produk_id', 'jenis_lengan')->get()
            ->mapWithKeys(fn (StockMovement $row) => [$row->reference_id.':'.$row->produk_id.':'.$row->jenis_lengan => (int) $row->qty]);

        return [
            'statusLabels' => StockProcurement::statusLabels(),
            'procurementSummary' => collect(StockProcurement::statusLabels())->mapWithKeys(fn ($label, $value) => [$label => $statuses->get($value, 0)]),
            'procurements' => $procurements,
            'receipts' => $receipts,
        ];
    }
}
