<?php

namespace App\Http\Controllers\Supplier;

use App\Http\Controllers\Controller;
use App\Models\StockProcurement;
use App\Models\Supplier;
use Illuminate\Support\Facades\Auth;

class ProcurementController extends Controller
{
    public function index()
    {
        $supplier = $this->currentSupplier();

        $procurements = StockProcurement::with('items.produk')
            ->where('supplier_id', $supplier->id)
            ->latest()
            ->paginate(10);

        return $this->page('supplier.procurements.index', [
            'supplier' => $supplier,
            'procurements' => $procurements,
            'statusLabels' => StockProcurement::statusLabels(),
        ]);
    }

    public function show(StockProcurement $procurement)
    {
        $supplier = $this->currentSupplier();
        abort_if((int) $procurement->supplier_id !== (int) $supplier->id, 403);

        $procurement->load(['supplier', 'items.produk.sizeStocks', 'creator', 'confirmer']);

        return $this->page('supplier.procurements.show', [
            'supplier' => $supplier,
            'procurement' => $procurement,
            'statusLabels' => StockProcurement::statusLabels(),
        ]);
    }

    private function currentSupplier(): Supplier
    {
        return Supplier::where('user_id', Auth::id())->firstOrFail();
    }
}
