<?php

namespace App\Services;

use App\Models\Chat;
use App\Models\ChatBroadcast;
use App\Models\ChatMessage;
use App\Models\Produk;
use App\Models\User;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LiveChat
{
    public function latest(int $customerId): ?Chat
    {
        return Chat::where('user_id', $customerId)
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->latest('last_message_at')->latest('id')->first();
    }

    public function product(int $productId): array
    {
        $product = Produk::where('is_active', true)->findOrFail($productId);

        return [
            'id' => $product->id,
            'name' => $product->nama_produk,
            'sku' => $product->sku ?: 'BTK-'.str_pad((string) $product->id, 4, '0', STR_PAD_LEFT),
            'price' => $product->harga_diskon > 0 ? $product->harga_diskon : $product->harga,
            'image_url' => $product->image_url,
            'path' => FrontendUrl::path('customer.product.detail', $product),
        ];
    }

    public function start(int $customerId, string $subject): Chat
    {
        return DB::transaction(function () use ($customerId, $subject) {
            User::lockForUpdate()->findOrFail($customerId);

            return $this->activeThread($customerId, $subject);
        }, 3);
    }

    public function send(int $senderId, array $data, bool $fromAdmin = false): ChatMessage
    {
        return DB::transaction(function () use ($senderId, $data, $fromAdmin) {
            User::lockForUpdate()->findOrFail($senderId);

            $thread = isset($data['chat_id']) ? Chat::lockForUpdate()->findOrFail($data['chat_id']) : null;
            abort_if($thread && ! $fromAdmin && (int) $thread->user_id !== $senderId, 403);

            $clientId = $data['client_id'] ?? null;
            if ($clientId) {
                $existing = ChatMessage::where('sender_id', $senderId)->where('client_id', $clientId)->first();
                if ($existing) {
                    if ($thread && (int) $existing->chat_id !== (int) $thread->id) {
                        throw ValidationException::withMessages(['client_id' => 'ID pesan sudah digunakan pada percakapan lain.']);
                    }

                    return $existing;
                }
            }

            if ($thread?->status === 'closed') {
                throw ValidationException::withMessages(['chat_id' => 'Percakapan sudah diakhiri.']);
            }

            $product = isset($data['product_id']) ? $this->product($data['product_id']) : null;
            $thread ??= $this->activeThread($senderId, $product ? 'Tanya Produk '.$product['sku'] : 'Bantuan Motifnesia');
            $notify = ! $fromAdmin && ! $thread->messages()
                ->where('sender_id', $senderId)->where('is_read', false)->exists();
            $message = $thread->messages()->create([
                'sender_id' => $senderId,
                'message' => $data['message'] ?? '',
                'product' => $product,
                'client_id' => $clientId,
            ]);
            $thread->fill(['last_message_at' => $message->created_at]);
            if ($fromAdmin) {
                $thread->admin_id = $senderId;
            }
            $thread->save();

            if ($notify) {
                AdminNotification::send('chat', 'Pesan pelanggan baru', 'Percakapan #'.$thread->id.' menunggu balasan.',
                    FrontendUrl::path('admin.chat.index', ['chat_id' => $thread->id]), ['kasir', 'owner']);
            }

            return $message;
        }, 3);
    }

    public function history(?Chat $thread, bool $forAdmin = false, ?int $after = null): Collection
    {
        if (! $thread) {
            return collect();
        }

        $query = $thread->messages()->with(['sender:id,name', 'broadcast:id,title']);
        $messages = $after === null
            ? $query->get()
            : $query->where('id', '>', $after)->limit(100)->get();

        if ($messages->isNotEmpty()) {
            $thread->messages()->where('is_read', false)
                ->where('sender_id', $forAdmin ? '=' : '!=', $thread->user_id)
                ->whereBetween('id', [$messages->first()->id, $messages->last()->id])
                ->update(['is_read' => true]);
        }

        return $messages->map(fn (ChatMessage $message) => $message->payload((int) $thread->user_id));
    }

    public function broadcast(int $senderId, array $data): ChatBroadcast
    {
        return DB::transaction(function () use ($senderId, $data) {
            User::lockForUpdate()->findOrFail($senderId);
            $broadcast = ChatBroadcast::firstOrCreate(
                ['sender_id' => $senderId, 'request_id' => $data['request_id']],
                ['title' => $data['title']],
            );
            if (! $broadcast->wasRecentlyCreated) {
                return $broadcast;
            }

            $body = $data['message'];
            if (! empty($data['caption'])) {
                $body .= "\n\n".$data['caption'];
            }

            $count = 0;
            self::customers()->select('id')->lockForUpdate()->chunkById(200, function ($customers) use ($senderId, $broadcast, $body, &$count) {
                foreach ($customers as $customer) {
                    $thread = $this->activeThread($customer->id, 'Bantuan Motifnesia');
                    $message = $thread->messages()->create([
                        'sender_id' => $senderId,
                        'broadcast_id' => $broadcast->id,
                        'message' => $body,
                    ]);
                    $thread->update(['last_message_at' => $message->created_at]);
                    $count++;
                }
            });

            if ($count === 0) {
                throw ValidationException::withMessages(['message' => 'Belum ada pelanggan yang bisa menerima promo.']);
            }
            $broadcast->update(['recipient_count' => $count]);

            return $broadcast;
        }, 3);
    }

    public static function customers()
    {
        return User::where('role', 'customer');
    }

    private function activeThread(int $customerId, string $subject): Chat
    {
        // The caller holds the customer's lock so only one request can open a thread.
        return Chat::where('user_id', $customerId)->where('status', 'active')
            ->latest('last_message_at')->latest('id')->lockForUpdate()->first()
            ?? Chat::create(['user_id' => $customerId, 'subject' => $subject, 'status' => 'active']);
    }
}
