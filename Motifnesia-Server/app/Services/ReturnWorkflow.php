<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PointTransaction;
use App\Models\ProductReturn;
use App\Models\ProductSizeStock;
use App\Models\Produk;
use App\Models\User;
use App\Models\UserRewardRedemption;
use App\Models\WarehouseStock;
use App\Support\ProductVariant;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReturnWorkflow
{
    public const IMAGES = 'image|mimes:jpg,jpeg,png';

    public function __construct(private OrderStockService $stock, private ProofMedia $media) {}

    public function validateSubmission(OrderItem $item, int $customerId): void
    {
        abort_unless((int) $item->order->user_id === $customerId, 403);

        if (! $item->order->customer_confirmed_at || ! ProductReturn::canReturnOrder($item->order_id)) {
            $this->fail('Retur dapat diajukan hingga tiga hari setelah Anda mengonfirmasi pesanan sampai.');
        }
        if (ProductReturn::hasReturnRequest($item->id)) {
            $this->fail('Retur untuk item pesanan ini sudah diajukan.');
        }
    }

    public function submit(int $itemId, int $customerId, array $data): void
    {
        $paths = [];
        try {
            DB::transaction(function () use ($itemId, $customerId, $data, &$paths) {
                $item = OrderItem::with('order')->lockForUpdate()->findOrFail($itemId);
                $this->validateSubmission($item, $customerId);

                $return = ProductReturn::create([
                    'order_id' => $item->order_id,
                    'order_item_id' => $item->id,
                    'produk_id' => $item->produk_id,
                    'user_id' => $customerId,
                    'reason' => $data['reason'],
                    'description' => $data['description'] ?? null,
                    'action_type' => null,
                    'status' => 'Pending',
                    'return_stage' => ProductReturn::SUBMITTED,
                    'refund_status' => 'Belum',
                    'return_deadline_at' => ProductReturn::returnDeadlineForOrder($item->order_id),
                ]);

                foreach ($data['photos'] as $photo) {
                    $paths[] = $path = $this->media->store($photo, 'return');
                    $return->photos()->create(['path' => $path]);
                }
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        }
    }

    public function review(int $id, string $decision, ?string $note): ProductReturn
    {
        return $this->transition($id, [ProductReturn::SUBMITTED, ProductReturn::LEGACY_REVIEW], function (ProductReturn $return) use ($decision, $note) {
            $return->admin_note = $note ?? $return->admin_note;
            if ($decision === 'reject') {
                $this->reject($return);

                return;
            }

            $stock = $this->originalStock($return, lock: true);
            if (! $stock['can_replace']) {
                $return->status = 'Disetujui';
                $return->approved_at ??= now();
                $return->action_type = null;
                $return->refund_amount = null;
                $return->refund_status = 'Belum';
                $return->return_stage = ProductReturn::CHOICE;

                return;
            }

            if ($decision === 'offer') {
                $this->fail('Varian yang sama tersedia. Setujui penukaran varian yang sama.');
            }

            $this->reserve($return, (int) $return->orderItem->produk_id, $stock['sleeve'], $stock['size']);
            $this->approve($return, 'Tukar Barang');
            $return->refund_amount = null;
            $return->refund_status = 'Belum';
        });
    }

    public function originalStock(ProductReturn $return, bool $lock = false): array
    {
        $item = $return->orderItem;
        $sleeve = ProductVariant::sleeve($item->jenis_lengan);
        $size = strtoupper(trim((string) $item->ukuran));
        $key = ['produk_id' => $item->produk_id, 'jenis_lengan' => $sleeve, 'ukuran' => $size];
        // Keep the same lock order as checkout and reservation.
        $product = $lock
            ? Produk::without(['coverPhoto', 'sizeStocks'])->lockForUpdate()->findOrFail($item->produk_id)
            : $return->produk;
        $system = ProductSizeStock::where($key)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        $physical = WarehouseStock::where($key)->when($lock, fn ($query) => $query->lockForUpdate())->value('stok');
        $available = $system?->stok ?? 0;
        $qty = (int) $item->qty;

        return [
            'sleeve' => $sleeve,
            'size' => $size,
            'system' => $available,
            'can_replace' => $product->is_active && $sleeve !== null && in_array($size, ProductVariant::SIZES, true)
                && $qty > 0 && $qty <= $available && $qty <= (int) $physical - ($system?->reserved_qty ?? 0),
        ];
    }

    public function alternatives(ProductReturn $return): Collection
    {
        $item = $return->orderItem;

        return ProductSizeStock::with('produk')
            ->select('product_size_stocks.*')
            ->join('warehouse_stocks', function ($join) {
                $join->on('warehouse_stocks.produk_id', 'product_size_stocks.produk_id')
                    ->on('warehouse_stocks.jenis_lengan', 'product_size_stocks.jenis_lengan')
                    ->on('warehouse_stocks.ukuran', 'product_size_stocks.ukuran');
            })
            ->where('product_size_stocks.produk_id', '!=', $item->produk_id)
            ->where('product_size_stocks.stok', '>=', $item->qty)
            ->whereRaw('warehouse_stocks.stok - product_size_stocks.reserved_qty >= ?', [$item->qty])
            ->whereHas('produk', fn ($query) => $query->where('is_active', true)
                ->whereRaw('COALESCE(harga_diskon, harga) = ?', [$item->harga]))
            ->orderBy('product_size_stocks.produk_id')->orderBy('product_size_stocks.jenis_lengan')
            ->orderByRaw("CASE product_size_stocks.ukuran WHEN 'S' THEN 1 WHEN 'M' THEN 2 WHEN 'L' THEN 3 ELSE 4 END")
            ->get();
    }

    public function choose(int $id, int $customerId, string $decision, ?int $variantId): void
    {
        $this->transition($id, ProductReturn::CHOICE, function (ProductReturn $return) use ($decision, $variantId) {
            if ($decision === 'refund') {
                $this->approveRefund($return);

                return;
            }

            $available = $this->alternatives($return);
            if ($available->isEmpty()) {
                $this->approveRefund($return);

                return;
            }
            $variant = $available->find($variantId);
            if (! $variant) {
                $this->fail('Pilih varian yang tersedia atau ajukan refund.');
            }
            $product = Produk::without(['coverPhoto', 'sizeStocks'])->lockForUpdate()->findOrFail($variant->produk_id);
            if (! $product->is_active
                || (float) ($product->harga_diskon ?? $product->harga) !== (float) $return->orderItem->harga) {
                $this->fail('Varian pilihan sudah tidak tersedia. Silakan pilih lagi atau ajukan refund.');
            }
            $this->reserve($return, $variant->produk_id, $variant->jenis_lengan, $variant->ukuran);
            $this->approve($return, 'Tukar Barang');
        }, $customerId);
    }

    public function cancel(int $id, int $customerId): void
    {
        $this->transition($id, ProductReturn::SUBMITTED, function (ProductReturn $return) {
            $this->reject($return);
            $return->return_stage = ProductReturn::CANCELLED;
        }, $customerId);
    }

    public function submitCourier(int $id, int $customerId, array $data): void
    {
        $path = null;
        try {
            $this->transition($id, ProductReturn::APPROVED, function (ProductReturn $return) use ($data, &$path) {
                $path = $this->media->store($data['courier_photo'], 'courier');
                $return->fill([
                    'courier_photo' => $path, 'courier_note' => $data['courier_note'] ?? null,
                    'courier_submitted_at' => now(), 'return_stage' => ProductReturn::INSPECTION,
                ]);
            }, $customerId);
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    public function inspect(int $id, string $result, string $note, int $quantity): void
    {
        $this->transition($id, ProductReturn::INSPECTION, function (ProductReturn $return) use ($result, $note, $quantity) {
            if ($result !== 'reject' && $quantity !== (int) $return->orderItem->qty) {
                $this->fail('Jumlah barang yang diterima harus sesuai jumlah pengajuan untuk melanjutkan retur.');
            }
            $return->received_at = now();
            $return->received_qty = $quantity;
            $return->inspected_by = Auth::id();
            $return->inspection_note = $note;

            if ($result === 'reject') {
                if ($return->replacement_product_id) {
                    $this->moveReplacement($return, Order::INVENTORY_RELEASED);
                }
                $this->reject($return);

                return;
            }

            if ($result === 'restock') {
                $item = $return->orderItem;
                $sleeve = ProductVariant::sleeve($item->jenis_lengan);
                if (! $sleeve || ! in_array(strtoupper(trim((string) $item->ukuran)), ProductVariant::SIZES, true)) {
                    $this->fail('Varian asli tidak ditemukan untuk dimasukkan kembali ke stok.');
                }
                $this->stock->moveReturnVariant($return, $item->produk_id, $sleeve, strtoupper(trim($item->ukuran)), 'restocked');
                $return->restocked = true;
            }

            $return->status = 'Diproses';
            $return->return_stage = $return->action_type === 'Refund' ? ProductReturn::REFUND : ProductReturn::SHIPPING;
        });
    }

    public function dispatch(int $id, array $data): void
    {
        $this->transition($id, ProductReturn::SHIPPING, function (ProductReturn $return) use ($data) {
            $this->moveReplacement($return, Order::INVENTORY_DISPATCHED);
            $return->fill($data + ['status' => 'Selesai', 'return_stage' => ProductReturn::EXCHANGED, 'completed_at' => now()]);
        });
    }

    public function recordRefund(int $id, array $data): void
    {
        $path = null;
        try {
            $this->transition($id, ProductReturn::REFUND, function (ProductReturn $return) use ($data, &$path) {
                if ($data['refunded_at'] < $return->received_at->setTimezone('Asia/Jakarta')->toDateString()) {
                    $this->fail('Tanggal transfer harus pada atau setelah pemeriksaan retur.');
                }
                $path = $this->media->store($data['refund_proof'], 'refund');
                $return->fill([
                    'refund_proof' => $path, 'refund_reference' => $data['refund_reference'],
                    'refunded_at' => $data['refunded_at'], 'refund_status' => 'Selesai',
                    'status' => 'Selesai', 'return_stage' => ProductReturn::REFUNDED, 'completed_at' => now(),
                    'refunded_by' => Auth::id(),
                ]);
                $this->reverseEarnedPoints($return);
                $return->save();
                $order = $return->order;
                $order->user?->updateSpendingAndTier();
                $fullyRefunded = $order->orderItems()->count() === ProductReturn::where('order_id', $order->id)
                    ->where('return_stage', ProductReturn::REFUNDED)->distinct()->count('order_item_id');
                if ($fullyRefunded) {
                    UserRewardRedemption::restoreForOrder($order);
                }
            });
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    private function reverseEarnedPoints(ProductReturn $return): void
    {
        $customer = User::lockForUpdate()->findOrFail($return->user_id);
        $transactions = $customer->pointTransactions()->where('order_id', $return->order_id);
        $earned = (int) (clone $transactions)->where('type', 'earn')->sum('points');
        $order = $return->order;
        $paid = $order->membership_points_award === null ? (float) $order->total_bayar : $this->paidMerchandise($order);
        if ($earned <= 0 || $paid <= 0) {
            return;
        }

        $previous = (float) ProductReturn::where('order_id', $return->order_id)
            ->where('return_stage', ProductReturn::REFUNDED)->sum('refund_amount');
        $pointsDue = (int) floor($earned * min(1, ($previous + (float) $return->refund_amount) / $paid))
            - (int) floor($earned * min(1, $previous / $paid));
        $alreadyReversed = abs((int) (clone $transactions)->where('type', 'refund_reversal')->sum('points'));
        $pointsDue = min($pointsDue, max(0, $earned - $alreadyReversed));
        if ($pointsDue <= 0) {
            return;
        }

        $deducted = min(max(0, (int) $customer->reward_points), $pointsDue);
        if ($deducted > 0) {
            $customer->decrement('reward_points', $deducted);
        }
        PointTransaction::create([
            'user_id' => $customer->id, 'order_id' => $return->order_id, 'type' => 'refund_reversal',
            'points' => -$deducted,
            'description' => 'Refund retur #'.$return->id.': '.$deducted.' dari '.$pointsDue.' poin dikembalikan.',
        ]);
    }

    private function reserve(ProductReturn $return, int $productId, string $sleeve, string $size): void
    {
        $this->stock->moveReturnVariant($return, $productId, $sleeve, $size, Order::INVENTORY_RESERVED);
        $return->fill([
            'replacement_product_id' => $productId, 'replacement_sleeve' => $sleeve, 'replacement_size' => $size,
        ]);
    }

    private function moveReplacement(ProductReturn $return, string $movement): void
    {
        $this->stock->moveReturnVariant($return, $return->replacement_product_id, $return->replacement_sleeve, $return->replacement_size, $movement);
    }

    private function approve(ProductReturn $return, string $action): void
    {
        $return->fill([
            'action_type' => $action, 'status' => 'Disetujui', 'approved_at' => $return->approved_at ?? now(),
            'return_stage' => $return->courier_photo ? ProductReturn::INSPECTION : ProductReturn::APPROVED,
        ]);
    }

    private function approveRefund(ProductReturn $return): void
    {
        $this->approve($return, 'Refund');
        $return->refund_status = 'Diproses';

        // Allocate order-level merchandise discounts by line value, using cumulative rounding in cents.
        $order = $return->order;
        $items = $order->orderItems()->orderBy('id')->get();
        $subtotal = $items->sum(fn (OrderItem $item) => (int) round($item->harga * $item->qty * 100));
        $merchandisePaid = min($subtotal, (int) round($this->paidMerchandise($order) * 100));
        $line = (int) round($return->orderItem->harga * $return->orderItem->qty * 100);
        $preceding = $items->where('id', '<', $return->order_item_id)->sum(fn (OrderItem $item) => (int) round($item->harga * $item->qty * 100));
        $return->refund_amount = $subtotal > 0
            ? (round($merchandisePaid * ($preceding + $line) / $subtotal) - round($merchandisePaid * $preceding / $subtotal)) / 100
            : 0;
    }

    private function paidMerchandise(Order $order): float
    {
        $shipping = (float) $order->total_ongkir;
        if ($order->membershipRedemption?->terms()->discount_type === 'free_shipping') {
            $shipping = max(0, $shipping - (float) $order->voucher_discount);
        }

        return max(0, (float) $order->total_bayar - $shipping);
    }

    private function reject(ProductReturn $return): void
    {
        $return->fill([
            'status' => 'Ditolak', 'return_stage' => ProductReturn::REJECTED,
            'rejected_at' => now(), 'refund_status' => 'Belum',
        ]);
    }

    private function transition(int $id, string|array $stage, callable $apply, ?int $customerId = null): ProductReturn
    {
        try {
            return DB::transaction(function () use ($id, $stage, $apply, $customerId) {
                $return = ProductReturn::lockForUpdate()->findOrFail($id);
                abort_if($customerId !== null && (int) $return->user_id !== $customerId, 403);
                if (! in_array($return->return_stage, (array) $stage, true)) {
                    $this->fail('Tahap retur sudah berubah. Muat ulang halaman sebelum melanjutkan.');
                }

                $apply($return);
                $return->save();

                return $return;
            });
        } catch (DomainException $error) {
            $this->fail($error->getMessage());
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['return' => $message]);
    }
}
