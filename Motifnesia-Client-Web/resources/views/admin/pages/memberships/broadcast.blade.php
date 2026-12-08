@extends('admin.layouts.mainLayout')

@section('title', 'Broadcast Promosi')

@section('content')
<div class="space-y-6">
    @if(session('success'))
        <p role="status" class="rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-4 text-emerald-400">{{ session('success') }}</p>
    @endif
    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-500/20 bg-red-500/10 p-4 text-red-300">
            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <form id="broadcast-form" action="{{ route('admin.membership-broadcast.store') }}" method="POST" class="glass-card max-w-3xl space-y-5 rounded-3xl p-5 sm:p-6">
        @csrf
        <input type="hidden" name="request_id" value="{{ old('request_id', $requestId) }}">
        <div>
            <h2 class="text-xl font-bold text-white">Kirim promo ke Live Chat</h2>
            <p class="mt-1 text-sm text-slate-400">{{ number_format($recipientCount, 0, ',', '.') }} pelanggan akan mendapat pesan di percakapan masing-masing.</p>
        </div>
        <label class="block text-sm font-semibold text-slate-200">
            Judul promo
            <input name="title" value="{{ old('title') }}" required maxlength="255" class="mt-2 w-full rounded-xl border border-white/10 bg-slate-900 px-4 py-3 text-white">
        </label>
        <label class="block text-sm font-semibold text-slate-200">
            Isi pesan
            <textarea name="message" rows="5" required maxlength="2000" class="mt-2 w-full rounded-xl border border-white/10 bg-slate-900 px-4 py-3 text-white">{{ old('message') }}</textarea>
        </label>
        <label class="block text-sm font-semibold text-slate-200">
            Keterangan tambahan (opsional)
            <textarea name="caption" rows="2" maxlength="1000" class="mt-2 w-full rounded-xl border border-white/10 bg-slate-900 px-4 py-3 text-white">{{ old('caption') }}</textarea>
        </label>
        <button id="broadcast-preview" type="button" class="rounded-xl bg-amber-400 px-5 py-3 font-bold text-slate-950 disabled:opacity-50" @disabled(! $recipientCount)>
            Pratinjau promo
        </button>

        <dialog id="broadcast-dialog" aria-labelledby="broadcast-title" class="m-auto w-[min(90vw,30rem)] rounded-2xl border border-white/15 bg-slate-900 p-5 text-slate-100 backdrop:bg-black/65">
            <h3 id="broadcast-title" class="text-lg font-bold">Pratinjau pesan di Live Chat</h3>
            <div class="my-4 space-y-1 rounded-xl bg-white/5 p-4">
                <p data-promo-title class="break-words font-bold text-amber-300"></p>
                <p data-promo-message class="whitespace-pre-wrap break-words text-sm"></p>
            </div>
            <div class="flex flex-wrap justify-end gap-2">
                <button id="broadcast-edit" type="button" class="rounded-xl px-4 py-2 font-semibold">Kembali</button>
                <button id="broadcast-send" type="button" class="rounded-xl bg-amber-400 px-4 py-2 font-bold text-slate-950">
                    Kirim ke {{ number_format($recipientCount, 0, ',', '.') }} pelanggan
                </button>
            </div>
        </dialog>
    </form>

    <div class="glass-card overflow-hidden rounded-3xl p-5">
        <h3 class="mb-3 font-bold text-white">Riwayat broadcast</h3>
        <ul class="divide-y divide-white/10">
            @forelse($broadcasts as $broadcast)
                <li class="flex flex-wrap justify-between gap-2 py-3 text-sm">
                    <span class="break-words font-semibold text-slate-100">{{ $broadcast->title }}</span>
                    <span class="text-slate-400">{{ $broadcast->created_at->format('d M Y H:i') }} · Tersimpan untuk {{ $broadcast->recipient_count }} pelanggan</span>
                </li>
            @empty
                <li class="py-3 text-sm text-slate-400">Belum ada broadcast Live Chat.</li>
            @endforelse
        </ul>
        {{ $broadcasts->links() }}
    </div>
</div>

@push('scripts')
<script>
    const promoForm = document.getElementById('broadcast-form');
    const promoDialog = document.getElementById('broadcast-dialog');
    const promoSend = document.getElementById('broadcast-send');
    let confirmed = false;

    document.getElementById('broadcast-preview').addEventListener('click', () => {
        if (!promoForm.reportValidity()) return;
        const fields = new FormData(promoForm);
        promoDialog.querySelector('[data-promo-title]').textContent = 'Promo · ' + fields.get('title').trim();
        promoDialog.querySelector('[data-promo-message]').textContent = [fields.get('message'), fields.get('caption')]
            .map((value) => value.trim()).filter(Boolean).join('\n\n');
        promoDialog.showModal();
    });
    document.getElementById('broadcast-edit').addEventListener('click', () => promoDialog.close());
    promoSend.addEventListener('click', () => {
        confirmed = true;
        promoForm.requestSubmit();
    });
    promoForm.addEventListener('submit', (event) => {
        if (!confirmed || promoSend.disabled) {
            event.preventDefault();
            return;
        }
        promoSend.disabled = true;
    });
</script>
@endpush
@endsection
