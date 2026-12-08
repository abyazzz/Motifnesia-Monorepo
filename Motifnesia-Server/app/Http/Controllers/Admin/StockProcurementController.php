<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Produk;
use App\Models\StockProcurement;
use App\Services\AuditLogService;
use App\Services\PurchaseOrderPdf;
use App\Services\StockInventoryService;
use App\Support\ProductVariant;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockProcurementController extends Controller
{
    private const QUANTITY_FIELDS = ['qty_s', 'qty_m', 'qty_l', 'qty_xl'];

    public function index(Request $request)
    {
        Gate::authorize('is-gudang');

        $status = $request->query('status', 'all');
        $status = is_string($status) && isset(StockProcurement::statusLabels()[$status]) ? $status : 'all';

        $query = StockProcurement::withSum('items', 'total_qty')
            ->latest()->orderByDesc('id');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $procurements = $query->paginate(10)->withQueryString();

        $stats = StockProcurement::select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        return $this->page('admin.pages.stockProcurements.index', [
            'procurements' => $procurements,
            'statusLabels' => StockProcurement::statusLabels(),
            'manualStatuses' => StockProcurement::manualStatusLabels(),
            'currentStatus' => $status,
            'stats' => $stats,
            'activePage' => 'stock-procurements',
        ]);
    }

    public function create()
    {
        Gate::authorize('is-gudang');

        $products = Produk::with('sizeStocks')
            ->where('is_active', true)
            ->orderBy('nama_produk')
            ->get();

        return $this->page('admin.pages.stockProcurements.create', [
            'products' => $products,
            'sizes' => StockInventoryService::SIZES,
            'sleeves' => ProductVariant::SLEEVES,
            'activePage' => 'stock-procurements',
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('is-gudang');

        $validated = $request->validate([
            'note' => 'nullable|string|max:1000',
            'items' => 'required|array',
            'items.*' => 'array:pendek,panjang,qty_s,qty_m,qty_l,qty_xl,unit_cost',
            'items.*.pendek' => 'array:qty_s,qty_m,qty_l,qty_xl,unit_cost',
            'items.*.panjang' => 'array:qty_s,qty_m,qty_l,qty_xl,unit_cost',
            ...array_fill_keys(array_map(fn ($field) => 'items.*.'.$field, self::QUANTITY_FIELDS), 'nullable|integer|min:0|max:1000000'),
            ...array_fill_keys(array_map(fn ($field) => 'items.*.pendek.'.$field, self::QUANTITY_FIELDS), 'nullable|integer|min:0|max:1000000'),
            ...array_fill_keys(array_map(fn ($field) => 'items.*.panjang.'.$field, self::QUANTITY_FIELDS), 'nullable|integer|min:0|max:1000000'),
            'items.*.unit_cost' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000',
            'items.*.pendek.unit_cost' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000',
            'items.*.panjang.unit_cost' => 'nullable|numeric|decimal:0,2|min:0|max:1000000000',
        ]);

        $items = $this->normalizeItems($validated['items']);

        if (empty($items)) {
            throw ValidationException::withMessages([
                'items' => 'Isi jumlah minimal satu varian produk.',
            ]);
        }

        $procurement = DB::transaction(function () use ($validated, $items) {
            $products = Produk::with('warehouseStocks')->whereIn('id', array_keys($items))
                ->where('is_active', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($products->count() !== count($items)) {
                throw ValidationException::withMessages(['items' => 'Salah satu produk pengadaan sudah tidak aktif. Periksa kembali pilihan produk.']);
            }

            $procurement = StockProcurement::create([
                'procurement_number' => $this->generateProcurementNumber(),
                'created_by' => auth()->id(),
                'status' => StockProcurement::STATUS_PENDING,
                'note' => $validated['note'] ?? null,
            ]);

            foreach ($items as $id => $variants) {
                foreach ($variants as $sleeve => $qty) {
                    $procurement->items()->create($qty + [
                        'produk_id' => $id,
                        'jenis_lengan' => $sleeve ?: $this->legacySleeve($products->get($id)),
                    ]);
                }
            }

            return $procurement;
        });

        return redirect(FrontendUrl::path('admin.stock-procurements.show', $procurement))
            ->with('success', 'Pengadaan berhasil dibuat.');
    }

    public function show(StockProcurement $stockProcurement)
    {
        Gate::authorize('is-gudang');

        $stockProcurement->load('items.produk');

        return $this->page('admin.pages.stockProcurements.show', [
            'procurement' => $stockProcurement,
            'statusLabels' => StockProcurement::statusLabels(),
            'sizes' => StockInventoryService::SIZES,
            'activePage' => 'stock-procurements',
        ]);
    }

    public function download(Request $request, StockProcurement $stockProcurement, PurchaseOrderPdf $pdf)
    {
        Gate::authorize('is-gudang');

        $disposition = $request->boolean('preview') ? 'inline' : 'attachment';

        return response($pdf->render($stockProcurement->load('items.produk')), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="purchase-order-'.$stockProcurement->id.'.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function updateStatus(Request $request, StockProcurement $stockProcurement)
    {
        Gate::authorize('is-gudang');

        $validated = $request->validate([
            'status' => ['required', Rule::in(array_keys(StockProcurement::manualStatusLabels()))],
        ]);

        return $this->transition($stockProcurement, $validated['status']);
    }

    public function confirmArrived(StockProcurement $stockProcurement)
    {
        Gate::authorize('is-gudang');

        return $this->transition($stockProcurement, StockProcurement::STATUS_ARRIVED);
    }

    private function transition(StockProcurement $procurement, string $status)
    {
        DB::transaction(function () use ($procurement, $status) {
            $current = StockProcurement::whereKey($procurement->id)->lockForUpdate()->firstOrFail();
            $stages = array_flip(array_keys(StockProcurement::manualStatusLabels()));
            if ($current->stock_applied_at || ! isset($stages[$current->status]) || $stages[$status] < $stages[$current->status]) {
                throw ValidationException::withMessages(['status' => 'Status pengadaan ini tidak dapat dimundurkan atau diubah setelah stok diterapkan.']);
            }
            if ($status === $current->status) {
                return;
            }

            $previous = $current->status;
            $current->update(['status' => $status] + match ($status) {
                StockProcurement::STATUS_APPROVED => ['approved_at' => now()],
                StockProcurement::STATUS_IN_DELIVERY => ['in_delivery_at' => now()],
                StockProcurement::STATUS_ARRIVED => ['arrived_at' => now(), 'confirmed_by' => auth()->id()],
            });

            AuditLogService::log('update_procurement_status', $current, null, [
                'from' => $previous, 'to' => $status,
            ]);
        });

        return back()->with('success', 'Status pengadaan diperbarui.');
    }

    public function applyStock(StockProcurement $stockProcurement, StockInventoryService $stockInventoryService)
    {
        Gate::authorize('is-gudang');

        try {
            $applied = $stockInventoryService->applyProcurement($stockProcurement);
        } catch (\DomainException $exception) {
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }

        return redirect(FrontendUrl::path('admin.stock-procurements.index'))
            ->with('success', $applied ? 'Pengadaan berhasil diterapkan ke stok gudang.' : 'Pengadaan ini sudah diterapkan ke stok gudang.');
    }

    private function normalizeItems(array $rawItems): array
    {
        $items = [];
        foreach ($rawItems as $id => $row) {
            if (! ctype_digit((string) $id) || (string) (int) $id !== (string) $id) {
                throw ValidationException::withMessages(['items' => 'Produk pengadaan tidak valid.']);
            }

            $variants = array_intersect_key($row, ProductVariant::SLEEVES);
            $quantityFields = array_fill_keys(self::QUANTITY_FIELDS, 0);
            if ($variants && array_intersect_key($row, $quantityFields + ['unit_cost' => null])) {
                throw ValidationException::withMessages(['items' => 'Isi jumlah pengadaan berdasarkan jenis lengan dan ukuran.']);
            }
            foreach ($variants ?: ['' => $row] as $sleeve => $values) {
                $qty = array_map('intval', array_intersect_key($values, $quantityFields) + $quantityFields);
                $total = array_sum($qty);
                if ($total > 0) {
                    $items[(int) $id][$sleeve] = $qty + ['total_qty' => $total, 'unit_cost' => $values['unit_cost'] ?? null];
                }
            }
        }

        return $items;
    }

    private function legacySleeve(Produk $product): string
    {
        $sleeves = $product->sizeStocks->pluck('jenis_lengan')
            ->merge($product->warehouseStocks->pluck('jenis_lengan'))->unique();
        if ($sleeves->count() > 1) {
            throw ValidationException::withMessages(['items' => 'Pilih jenis lengan untuk '.$product->nama_produk.'.']);
        }

        return $sleeves->first() ?? ProductVariant::sleeve($product->jenis_lengan) ?? 'pendek';
    }

    private function generateProcurementNumber(): string
    {
        return 'PGD-'.now()->format('Ymd').'-'.Str::upper(Str::random(10));
    }
}
