<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\ProductReturn;
use App\Services\ReturnWorkflow;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ReturnController extends Controller
{
    public function create(int $orderItemId, ReturnWorkflow $workflow)
    {
        $item = OrderItem::with(['order', 'produk'])->findOrFail($orderItemId);
        try {
            $workflow->validateSubmission($item, (int) Auth::id());
        } catch (ValidationException $error) {
            return redirect(FrontendUrl::path('customer.returns.index'))->with('error', $error->validator->errors()->first());
        }

        return $this->page('customer.pages.returProduct', ['orderItem' => $item, 'order' => $item->order]);
    }

    public function store(Request $request, ReturnWorkflow $workflow)
    {
        // Older clients post a single image. The server still decides the resolution after submission.
        if (! $request->has('photos') && $request->hasFile('photo_proof')) {
            $request->files->set('photos', [$request->file('photo_proof')]);
        }
        $data = $request->validate([
            'order_item_id' => 'required|integer|exists:order_items,id',
            'reason' => 'required|in:Ukuran tidak sesuai,Barang rusak/cacat,Salah kirim produk,Tidak sesuai deskripsi,Berubah pikiran,Lainnya',
            'description' => 'nullable|string|max:1000',
            'photos' => 'required|array|min:1|max:3',
            'photos.*' => 'required|'.ReturnWorkflow::IMAGES.'|max:2048',
        ], [
            'photos.required' => 'Unggah minimal satu foto bukti.',
            'photos.max' => 'Maksimal tiga foto bukti per pengajuan.',
            'photos.*.max' => 'Ukuran setiap foto maksimal 2 MB.',
        ]);

        $workflow->submit((int) $data['order_item_id'], (int) Auth::id(), $data);

        return $this->returnsPage('Pengajuan retur dikirim. Kasir akan meninjau alasan dan foto bukti.');
    }

    public function index(ReturnWorkflow $workflow)
    {
        $returns = ProductReturn::with(['orderItem', 'produk', 'photos', 'replacementProduct'])
            ->where('user_id', Auth::id())
            ->latest('id')->paginate(10);
        $alternatives = [];
        foreach ($returns as $return) {
            if ($return->return_stage === ProductReturn::CHOICE) {
                $alternatives[$return->id] = $workflow->alternatives($return);
            }
        }

        return $this->page('customer.pages.myReturns', compact('returns', 'alternatives'));
    }

    public function show(ReturnWorkflow $workflow, int $id)
    {
        $return = ProductReturn::with(['orderItem', 'produk', 'photos', 'replacementProduct'])
            ->where('user_id', Auth::id())->findOrFail($id);
        $alternatives = $return->return_stage === ProductReturn::CHOICE ? $workflow->alternatives($return) : [];

        return $this->page('customer.pages.myReturns', compact('return', 'alternatives'));
    }

    public function choose(Request $request, ReturnWorkflow $workflow, int $id)
    {
        $data = $request->validate([
            'decision' => 'required|in:exchange,refund',
            'variant_id' => 'nullable|integer',
        ]);
        $workflow->choose($id, (int) Auth::id(), $data['decision'], isset($data['variant_id']) ? (int) $data['variant_id'] : null);

        return $this->returnsPage('Pilihan retur tersimpan. Lihat langkah berikutnya pada status retur.');
    }

    public function cancel(ReturnWorkflow $workflow, int $id)
    {
        $workflow->cancel($id, (int) Auth::id());

        return $this->returnsPage('Pengajuan retur dibatalkan.');
    }

    public function submitCourierProof(Request $request, ReturnWorkflow $workflow, int $id)
    {
        $data = $request->validate([
            'courier_photo' => 'required|'.ReturnWorkflow::IMAGES.'|max:2048',
            'courier_note' => 'nullable|string|max:500',
        ]);
        $workflow->submitCourier($id, (int) Auth::id(), $data);

        return $this->returnsPage('Bukti pengiriman tersimpan. Gudang akan memeriksa paket saat tiba.');
    }

    private function returnsPage(string $message)
    {
        return redirect(FrontendUrl::path('customer.returns.index'))->with('success', $message);
    }
}
