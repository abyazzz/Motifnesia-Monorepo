<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Services\AuditLogService;
use App\Services\ProofMedia;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class OrderShipmentController extends Controller
{
    public function store(Request $request, Order $order, ProofMedia $media): JsonResponse
    {
        Gate::authorize('manage-order-fulfillment');
        $data = $request->validate([
            'recipient_name' => ['required', 'string', 'max:120'],
            'recipient_phone' => ['required', 'string', 'regex:'.OrderShipment::PHONE_PATTERN],
            'address' => ['required', 'string', 'max:1500'],
            'carrier' => ['required', 'string', 'max:120'],
            'service' => ['required', 'string', 'max:120'],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $photo = $request->file('photo');
        unset($data['photo']);
        $newPath = null;
        try {
            $previousPath = DB::transaction(function () use ($order, $data, $photo, $media, &$newPath) {
                $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);
                if (! $lockedOrder->canSaveShipment()) {
                    throw ValidationException::withMessages(['shipment' => 'Bukti dapat diunggah setelah pesanan selesai dikemas.']);
                }

                $shipment = $lockedOrder->shipment;
                if (! $shipment && ! $photo) {
                    throw ValidationException::withMessages(['photo' => 'Unggah satu foto paket atau bukti serah terima.']);
                }

                if ($photo) {
                    $newPath = $media->store($photo, 'shipping');
                    $data['photo_path'] = $newPath;
                }

                $oldPath = $shipment?->photo_path;
                $lockedOrder->shipment()->updateOrCreate([], $data);
                AuditLogService::log($shipment ? 'update_order_shipment' : 'create_order_shipment', $lockedOrder);

                return $oldPath;
            });
        } catch (Throwable $exception) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }

        if ($newPath && $previousPath) {
            Storage::disk('local')->delete($previousPath);
        }

        return response()->json(['success' => true, 'message' => 'Bukti pengiriman tersimpan.']);
    }
}
