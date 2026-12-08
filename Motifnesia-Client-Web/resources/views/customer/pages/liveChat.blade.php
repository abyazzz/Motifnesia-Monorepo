@extends('customer.layouts.mainLayout')

@section('container')
<div class="mx-auto max-w-4xl px-3 pb-8 pt-24 sm:px-6">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3 text-sm">
        <a href="{{ $archive ? route('customer.chat.index') : route('customer.home') }}" class="font-semibold text-amber-500">
            {{ $archive ? '← Chat aktif' : '← Kembali ke koleksi' }}
        </a>
        @if($pastChats->isNotEmpty())
            <details class="relative z-10">
                <summary class="cursor-pointer font-semibold text-amber-500">Riwayat chat</summary>
                <div class="absolute right-0 mt-2 grid max-h-60 w-56 gap-2 overflow-y-auto rounded-xl border border-white/10 bg-stone-900 p-3 text-stone-100 shadow-lg">
                    @foreach($pastChats as $past)
                        <a class="rounded-lg px-2 py-1 hover:bg-white/10" href="{{ route('customer.chat.index', ['chat_id' => $past->id]) }}">
                            {{ $past->subject ?: 'Percakapan' }} · {{ ($past->last_message_at ?? $past->created_at)->format('d M Y') }}
                        </a>
                    @endforeach
                </div>
            </details>
        @endif
    </div>
    <div class="grid min-h-[28rem] grid-rows-1" style="height: min(680px, 76dvh)">
        <x-live-chat :chat="$chat" :messages="$messages" :draft="$draftProduct" :archive="$archive">Chat Motifnesia</x-live-chat>
    </div>
</div>
@endsection
