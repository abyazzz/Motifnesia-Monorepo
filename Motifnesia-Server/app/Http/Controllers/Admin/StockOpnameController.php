<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StockOpname;
use App\Services\StockInventoryService;
use App\Support\ProductVariant;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StockOpnameController extends Controller
{
    public function index(StockInventoryService $stockInventoryService)
    {
        Gate::authorize('is-gudang');

        $matrix = $stockInventoryService->stockMatrix();

        return $this->page('admin.pages.stockOpname.index', [
            'matrix' => $matrix,
            'hasAdjustments' => $matrix->contains('has_adjustments', true),
            'opnames' => StockOpname::with(['produk', 'adjustedBy'])->latest()->paginate(10),
            'sizes' => StockInventoryService::SIZES,
            'sleeves' => ProductVariant::SLEEVES,
            'activePage' => 'stock-opname',
        ]);
    }

    public function adjust(Request $request, StockInventoryService $stockInventoryService)
    {
        Gate::authorize('is-gudang');

        $validated = $request->validate([
            'produk_id' => 'required|exists:produk,id',
            'ukuran' => 'required|in:S,M,L,XL',
            'jenis_lengan' => 'nullable|in:pendek,panjang',
            'note' => 'nullable|string|max:1000',
        ]);

        $opname = $stockInventoryService->adjustSystemToWarehouse(
            (int) $validated['produk_id'],
            $validated['ukuran'],
            $validated['note'] ?? null,
            $validated['jenis_lengan'] ?? null,
        );

        return redirect(FrontendUrl::path('admin.stock-opname.index'))
            ->with('success', $opname
                ? 'Stock opname '.$opname->opname_number.' berhasil. Stok tersedia sudah disesuaikan.'
                : 'Stok tersedia ukuran '.$validated['ukuran'].' sudah sesuai.');
    }

    public function adjustAll(StockInventoryService $stockInventoryService)
    {
        Gate::authorize('is-gudang');

        $adjusted = $stockInventoryService->adjustAllToWarehouse('Stock opname massal dari dashboard gudang.');

        return redirect(FrontendUrl::path('admin.stock-opname.index'))
            ->with('success', $adjusted > 0
                ? 'Stok sistem untuk '.$adjusted.' varian produk berhasil disesuaikan.'
                : 'Semua stok sistem sudah sesuai.');
    }
}
