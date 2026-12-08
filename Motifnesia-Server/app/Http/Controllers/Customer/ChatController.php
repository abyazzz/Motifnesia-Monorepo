<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Services\LiveChat;
use App\Support\WebApi\FrontendUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ChatController extends Controller
{
    public function index(Request $request, LiveChat $liveChat)
    {
        $data = $request->validate([
            'chat_id' => 'nullable|integer|min:1',
            'product_id' => 'nullable|integer|min:1',
        ]);
        $customerId = (int) $request->user()->id;
        $chat = isset($data['chat_id']) ? $this->ownedChat($customerId, $data['chat_id']) : $liveChat->latest($customerId);
        $product = isset($data['product_id']) ? $liveChat->product($data['product_id']) : null;

        return $this->page('customer.pages.liveChat', [
            'chat' => $chat,
            'messages' => $liveChat->history($chat),
            'draftProduct' => $product,
            'pastChats' => Chat::where('user_id', $customerId)->where('status', 'closed')
                ->latest('last_message_at')->latest('id')->get(['id', 'subject', 'last_message_at', 'created_at']),
            'archive' => isset($data['chat_id']) && $chat?->status === 'closed',
        ]);
    }

    public function getOrCreateChat(Request $request, LiveChat $liveChat)
    {
        $data = $request->validate(['subject' => 'nullable|string|max:255']);
        $chat = $liveChat->start($request->user()->id, $data['subject'] ?? 'Bantuan Motifnesia');

        return response()->json(['success' => true, 'chat_id' => $chat->id]);
    }

    public function sendMessage(Request $request, LiveChat $liveChat)
    {
        $data = $request->validate([
            'chat_id' => 'nullable|integer|min:1',
            'message' => 'nullable|required_without:product_id|string|max:1000',
            'product_id' => 'nullable|integer|min:1',
            'client_id' => 'nullable|uuid',
        ]);
        $customerId = (int) $request->user()->id;
        $message = $liveChat->send($customerId, $data);

        return response()->json([
            'success' => true,
            'chat_id' => $message->chat_id,
            'message' => $message->payload($customerId),
        ]);
    }

    public function askProduct(Request $request, LiveChat $liveChat, int $productId)
    {
        $data = $request->validate(['question' => 'nullable|string|max:600', 'client_id' => 'nullable|uuid']);
        $liveChat->send($request->user()->id, [
            'product_id' => $productId,
            'message' => $data['question'] ?? null,
            'client_id' => $data['client_id'] ?? null,
        ]);

        return redirect(FrontendUrl::path('customer.chat.index'))
            ->with('success', 'Pertanyaan produk sudah dikirim ke admin.');
    }

    public function getNewMessages(Request $request, LiveChat $liveChat, ?int $chatId = null)
    {
        $data = $request->validate([
            'last_message_id' => 'nullable|integer|min:0',
            'known_chat_id' => 'nullable|integer|min:1',
        ]);
        $customerId = (int) $request->user()->id;
        $chat = $chatId ? $this->ownedChat($customerId, $chatId) : $liveChat->latest($customerId);
        $after = $data['last_message_id'] ?? 0;
        if (! $chatId && isset($data['known_chat_id']) && (int) $data['known_chat_id'] !== (int) $chat?->id) {
            $after = 0;
        }

        return response()->json([
            'success' => true,
            'chat_id' => $chat?->id,
            'status' => $chat?->status,
            'messages' => $liveChat->history($chat, after: $after),
        ]);
    }

    public function closeChat(Request $request, int $chatId)
    {
        DB::transaction(function () use ($request, $chatId) {
            $this->ownedChat($request->user()->id, $chatId, lock: true)->update(['status' => 'closed']);
        }, 3);

        return response()->json(['success' => true]);
    }

    private function ownedChat(int $customerId, int $chatId, bool $lock = false): Chat
    {
        $query = Chat::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        $chat = $query->findOrFail($chatId);
        abort_unless((int) $chat->user_id === $customerId, 403);

        return $chat;
    }
}
