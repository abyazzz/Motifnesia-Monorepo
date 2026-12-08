@props(['chat', 'messages', 'draft' => null, 'admin' => false, 'archive' => false])

@php
    $sendUrl = $admin ? route('admin.chat.send') : route('customer.chat.send');
    $messagesUrl = $admin
        ? route('admin.chat.messages', 'CHAT_ID')
        : route('customer.chat.messages', 'CHAT_ID');
    $chatState = [
        'id' => $chat?->id,
        'status' => $chat?->status,
        'admin' => $admin,
        'archive' => $archive,
        'messages' => $messages->values(),
    ];
@endphp

<section class="live-chat flex min-h-0 flex-col overflow-hidden rounded-3xl border border-current/10"
         data-live-chat data-messages-url="{{ $messagesUrl }}" data-send-url="{{ $sendUrl }}"
         data-current-url="{{ $admin ? '' : route('customer.chat.currentMessages') }}"
         data-close-url="{{ $admin ? '' : route('customer.chat.close', 'CHAT_ID') }}"
         data-placeholder="{{ asset('placeholder_image.jpg') }}">
    <script type="application/json" data-chat-state>@json($chatState)</script>

    <div class="flex items-center justify-between gap-3 border-b border-current/10 px-4 py-3 sm:px-6">
        <div class="min-w-0">
            <h2 class="truncate text-lg font-bold">{{ $slot }}</h2>
            <p data-chat-status class="text-xs opacity-65">{{ $chat?->status === 'closed' ? 'Percakapan selesai' : 'Live chat' }}</p>
        </div>
        @unless($admin)
            <button data-close-chat type="button" class="shrink-0 rounded-lg border border-current/15 px-3 py-2 text-xs font-semibold"
                    @if($chat?->status !== 'active') hidden @endif>
                Akhiri chat
            </button>
        @endunless
    </div>

    <div class="relative flex min-h-64 flex-1 flex-col gap-3 overflow-y-auto overscroll-contain px-4 py-4 sm:px-6"
         role="log" aria-label="Pesan chat" data-chat-log>
        <p class="m-auto text-center text-sm opacity-65" data-chat-empty>
            {{ $admin && ! $chat ? 'Pilih percakapan dari daftar pelanggan.' : 'Belum ada pesan di percakapan ini.' }}
        </p>
    </div>

    <form class="border-t border-current/10 p-4 sm:px-6" data-chat-form
          @if($archive || ($admin && $chat?->status !== 'active')) hidden @endif>
        @csrf
        <div class="rounded-2xl border border-current/15 p-3 focus-within:border-amber-500/70">
            @if($draft)
                <div class="live-chat-draft mb-3 rounded-xl p-3" data-chat-draft="{{ $draft['id'] }}">
                    <p class="mb-2 text-xs font-semibold">Lampiran produk · Belum terkirim</p>
                    <a href="{{ $draft['path'] }}" class="flex min-w-0 items-center gap-3">
                        <img src="{{ $draft['image_url'] }}" alt="" width="56" height="56" class="h-14 w-14 shrink-0 rounded-lg object-cover">
                        <span class="min-w-0">
                            <span class="block break-words text-sm font-semibold">{{ $draft['name'] }}</span>
                            <span class="block text-xs opacity-70">{{ $draft['sku'] }} · Rp{{ number_format($draft['price'], 0, ',', '.') }}</span>
                        </span>
                    </a>
                </div>
            @endif
            <div class="flex items-end gap-2">
                <label class="sr-only" for="chat-message">Tulis pesan</label>
                <textarea id="chat-message" maxlength="1000" rows="2" class="min-w-0 flex-1 resize-y bg-transparent p-2 text-sm outline-none"
                          placeholder="{{ $draft ? 'Tambahkan pertanyaan (opsional)' : 'Tulis pesan…' }}" data-chat-input></textarea>
                <button type="submit" class="shrink-0 rounded-xl bg-amber-400 px-4 py-3 text-sm font-bold text-slate-950 disabled:opacity-55">Kirim</button>
            </div>
        </div>
    </form>
    <p class="px-4 pb-3 text-sm text-red-400 sm:px-6" role="status" data-chat-error hidden></p>
</section>

@pushOnce('scripts')
    <style>
        .live-chat { background: #211e1a; color: #f8f1e3; }
        .live-chat-draft, .live-chat [data-incoming] { background: #302b24; }
        html.customer-light .live-chat { background: #fffaf2; color: #302719; }
        html.customer-light .live-chat-draft, html.customer-light .live-chat [data-incoming] { background: #f2ebde; }
        .live-chat [hidden] { display: none !important; }
    </style>
    @vite('resources/js/live-chat.js')
@endPushOnce
