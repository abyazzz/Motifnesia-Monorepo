<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductReturn;
use App\Services\ProofMedia;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProofController extends Controller
{
    public function payment(Order $order, ProofMedia $media): StreamedResponse
    {
        Gate::authorize('is-finance');

        return $media->response($order->payment_proof, 'payment');
    }

    public function adminShipment(Order $order, ProofMedia $media): StreamedResponse
    {
        abort_unless(Auth::user()?->role === 'admin', 403);

        return $media->response($order->shipment?->photo_path, 'shipping');
    }

    public function customerShipment(Order $order, ProofMedia $media): StreamedResponse
    {
        abort_unless((int) $order->user_id === (int) Auth::id(), 403);

        return $media->response($order->shipment?->photo_path, 'shipping');
    }

    public function customerReturn(ProductReturn $return, string $kind, ProofMedia $media, ?string $photo = null): StreamedResponse
    {
        abort_unless((int) $return->user_id === (int) Auth::id(), 403);

        return $this->returnProof($return, $kind, $media, $photo);
    }

    public function adminReturn(ProductReturn $return, string $kind, ProofMedia $media, ?string $photo = null): StreamedResponse
    {
        if ($kind === 'refund') {
            Gate::authorize('is-finance');
        } elseif (! Gate::allows('is-kasir')) {
            Gate::authorize('is-gudang');
            abort_unless($return->return_stage === ProductReturn::INSPECTION || $return->received_at, 403);
        }

        return $this->returnProof($return, $kind, $media, $photo);
    }

    private function returnProof(ProductReturn $return, string $kind, ProofMedia $media, ?string $photo): StreamedResponse
    {
        abort_if($photo !== null && ($kind !== 'return' || ! ctype_digit($photo)), 404);

        return match ($kind) {
            'return' => $media->response($photo === null
                ? ($return->photo_proof ?? $return->photos()->first()?->path)
                : $return->photos()->findOrFail($photo)->path, $kind),
            'courier' => $media->response($return->courier_photo, $kind),
            'refund' => $media->response($return->refund_proof, $kind),
            default => abort(404),
        };
    }
}
