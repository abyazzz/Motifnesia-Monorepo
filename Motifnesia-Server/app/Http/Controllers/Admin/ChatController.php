<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Services\LiveChat;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class ChatController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('can:is-kasir')];
    }

    public function index(Request $request, LiveChat $liveChat)
    {
        $data = $request->validate([
            'chat_id' => 'nullable|integer|min:1',
            'status' => 'nullable|in:active,closed',
        ]);
        $status = $data['status'] ?? 'active';
        $chats = $this->threads($status);
        $chat = isset($data['chat_id']) ? Chat::with('user:id,name')->findOrFail($data['chat_id']) : $chats->first();
        $messages = $liveChat->history($chat, forAdmin: true);

        return $this->page('admin.pages.liveChatSupport', [
            'chats' => $chats,
            'currentChat' => $chat,
            'currentChatMessages' => $messages,
            'currentChatName' => $chat?->user?->name,
            'currentStatus' => $status,
            'activePage' => 'live-chat',
        ]);
    }

    public function sendMessage(Request $request, LiveChat $liveChat)
    {
        $data = $request->validate([
            'chat_id' => 'required|integer|min:1',
            'message' => 'required|string|max:1000',
            'client_id' => 'nullable|uuid',
        ]);
        $message = $liveChat->send($request->user()->id, $data, fromAdmin: true);

        return response()->json([
            'success' => true,
            'chat_id' => $message->chat_id,
            'message' => $message->payload((int) $message->chat->user_id),
        ]);
    }

    public function getNewMessages(Request $request, LiveChat $liveChat, int $chatId)
    {
        $data = $request->validate(['last_message_id' => 'nullable|integer|min:0']);
        $chat = Chat::findOrFail($chatId);

        return response()->json([
            'success' => true,
            'chat_id' => $chat->id,
            'status' => $chat->status,
            'messages' => $liveChat->history($chat, forAdmin: true, after: $data['last_message_id'] ?? 0),
        ]);
    }

    public function getChatList(Request $request)
    {
        $data = $request->validate(['status' => 'nullable|in:active,closed']);

        return response()->json([
            'success' => true,
            'chats' => $this->threads($data['status'] ?? 'active')->map(fn (Chat $chat) => [
                'id' => $chat->id,
                'user_name' => $chat->user->name,
                'last_message' => $chat->lastMessage?->message ?: ($chat->lastMessage?->product['name'] ?? ''),
                'unread_count' => $chat->unread_count,
                'last_message_at' => $chat->last_message_at?->diffForHumans(),
            ]),
        ]);
    }

    private function threads(string $status)
    {
        return Chat::with(['user:id,name', 'lastMessage'])
            ->withCount(['messages as unread_count' => fn ($query) => $query
                ->whereColumn('sender_id', 'chats.user_id')->where('is_read', false)])
            ->where('status', $status)
            ->latest('last_message_at')->latest('id')->get();
    }
}
