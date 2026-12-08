<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductReturn;
use App\Services\ReturnWorkflow;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReturnController extends Controller
{
    public function index(Request $request, ReturnWorkflow $workflow)
    {
        Gate::authorize('is-kasir');
        $currentFilter = $request->query('status', 'all');
        $counts = ['all' => ProductReturn::count()];
        foreach (['Pending', 'Disetujui', 'Ditolak', 'Diproses', 'Selesai'] as $status) {
            $counts[$status] = ProductReturn::where('status', $status)->count();
        }
        abort_unless(is_string($currentFilter) && array_key_exists($currentFilter, $counts), 422);
        $query = $this->returns();
        if ($currentFilter !== 'all') {
            $query->where('status', $currentFilter);
        }
        $returns = $query->paginate(15);
        $originalStocks = $returns->getCollection()->mapWithKeys(fn ($return) => [$return->id => $workflow->originalStock($return)]);
        $systemStocks = $originalStocks->map(fn ($stock) => $stock['system']);
        $canReplaceOriginal = $originalStocks->map(fn ($stock) => $stock['can_replace']);

        return $this->page('admin.pages.returnManagement', compact('returns', 'counts', 'currentFilter', 'systemStocks', 'canReplaceOriginal'));
    }

    public function review(Request $request, ReturnWorkflow $workflow, int $id)
    {
        Gate::authorize('is-kasir');
        // Retain the previous route for clients that still post approval or rejection by status.
        if (! $request->has('decision')) {
            $request->merge(['decision' => match ($request->input('status')) {
                'Disetujui' => 'approve',
                'Ditolak' => 'reject',
                default => null,
            }]);
        }
        $data = $request->validate([
            'decision' => 'required|in:approve,offer,reject',
            'admin_note' => 'nullable|string|max:500',
        ]);
        $return = $workflow->review($id, $data['decision'], $data['admin_note'] ?? null);
        $message = $return->return_stage === ProductReturn::CHOICE
            ? 'Retur disetujui. Pelanggan dapat memilih penukaran produk seharga atau refund di Retur Saya.'
            : 'Keputusan retur tersimpan.';

        return $this->redirectTo('admin.returns.index', $message);
    }

    public function destroy()
    {
        Gate::authorize('is-kasir');
        abort(405, 'Riwayat retur disimpan untuk pelacakan. Gunakan aksi Tolak saat meninjau pengajuan.');
    }

    public function inspections()
    {
        Gate::authorize('is-gudang');
        $returns = $this->returns()->with(['order.shipment', 'order.user'])
            ->where(fn (Builder $query) => $query->where('return_stage', ProductReturn::INSPECTION)->orWhereNotNull('received_at'))
            ->paginate(15);
        $recipients = $returns->getCollection()->filter(fn ($return) => $return->return_stage === ProductReturn::SHIPPING)
            ->mapWithKeys(function (ProductReturn $return) {
                $shipment = $return->order->shipment;

                return [$return->id => $shipment
                    ? $shipment->only(['recipient_name', 'recipient_phone', 'address'])
                    : $return->order->shipmentRecipient()];
            });
        $returns->getCollection()->each(fn ($return) => $return->unsetRelation('order'));

        return $this->page('admin.pages.returnInspections', compact('returns', 'recipients'));
    }

    public function inspect(Request $request, ReturnWorkflow $workflow, int $id)
    {
        Gate::authorize('is-gudang');
        $data = $request->validate([
            'result' => 'required|in:accept,restock,reject',
            'inspection_note' => 'required|string|max:1000',
            'received_qty' => 'required|integer|min:1|max:65535',
        ]);
        $workflow->inspect($id, $data['result'], $data['inspection_note'], (int) $data['received_qty']);

        return $this->redirectTo('admin.return-inspections.index', 'Penerimaan dan pemeriksaan retur tersimpan.');
    }

    public function dispatch(Request $request, ReturnWorkflow $workflow, int $id)
    {
        Gate::authorize('is-gudang');
        $data = $request->validate([
            'replacement_carrier' => 'required|string|max:80',
            'replacement_tracking_number' => 'nullable|string|max:100',
        ]);
        $workflow->dispatch($id, $data);

        return $this->redirectTo('admin.return-inspections.index', 'Pengiriman produk pengganti tercatat.');
    }

    public function refunds()
    {
        Gate::authorize('is-finance');
        $returns = $this->returns()->whereIn('return_stage', [ProductReturn::REFUND, ProductReturn::REFUNDED])->paginate(15);

        return $this->page('admin.pages.refunds', compact('returns'));
    }

    public function recordRefund(Request $request, ReturnWorkflow $workflow, int $id)
    {
        Gate::authorize('is-finance');
        $data = $request->validate([
            'refund_proof' => 'required|'.ReturnWorkflow::IMAGES.'|max:2048',
            'refund_reference' => 'required|string|max:100',
            'refunded_at' => 'required|date_format:Y-m-d|before_or_equal:'.today('Asia/Jakarta')->toDateString(),
        ]);
        $workflow->recordRefund($id, $data);

        return $this->redirectTo('admin.refunds.index', 'Bukti transfer tersimpan. Pelanggan dapat melihatnya di Retur Saya.');
    }

    private function returns(): Builder
    {
        return ProductReturn::with(['user', 'orderItem', 'produk', 'photos', 'replacementProduct'])->latest('id');
    }

    private function redirectTo(string $route, string $message)
    {
        return redirect(FrontendUrl::path($route))->with('success', $message);
    }
}
