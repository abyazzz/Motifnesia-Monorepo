@extends('admin.layouts.mainLayout')

@section('title', 'Live Chat Support')

@section('content')
<div class="grid gap-4 lg:grid-cols-[minmax(220px,300px)_1fr]">
    <aside class="glass-card overflow-hidden rounded-3xl">
        <div class="border-b border-white/10 p-4">
            <h3 class="mb-2 font-bold text-white">Percakapan pelanggan</h3>
            <div class="flex gap-2 text-sm">
                @foreach(['active' => 'Aktif', 'closed' => 'Riwayat'] as $status => $label)
                    <a href="{{ route('admin.chat.index', ['status' => $status]) }}" @if($currentStatus === $status) aria-current="page" @endif
                       class="rounded-lg px-3 py-2 font-semibold {{ $currentStatus === $status ? 'bg-amber-400 text-slate-950' : 'text-slate-300 hover:bg-white/5' }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>
        <div class="max-h-56 overflow-y-auto lg:max-h-[580px]" data-chat-directory
             data-list-url="{{ route('admin.chat.list', ['status' => $currentStatus]) }}"
             data-thread-url="{{ route('admin.chat.index', ['status' => $currentStatus]) }}"
             data-selected="{{ $currentChat?->id }}">
            @forelse($chats as $thread)
                <a class="block border-b border-white/10 p-3 text-sm text-slate-200 hover:bg-white/5"
                   href="{{ route('admin.chat.index', ['status' => $currentStatus, 'chat_id' => $thread->id]) }}">
                    {{ $thread->user->name }}
                    @if($thread->unread_count && $thread->id !== $currentChat?->id)
                        <span class="ml-2 font-bold text-amber-400">{{ $thread->unread_count }} belum dibaca</span>
                    @endif
                </a>
            @empty
                <p class="p-4 text-sm text-slate-400">Belum ada percakapan di daftar ini.</p>
            @endforelse
        </div>
    </aside>
    <div class="grid min-h-[28rem] grid-rows-1" style="height: min(680px, 76dvh)">
        <x-live-chat :chat="$currentChat" :messages="$currentChatMessages" :admin="true">{{ $currentChatName ?: 'Live Chat' }}</x-live-chat>
    </div>
</div>
@endsection
