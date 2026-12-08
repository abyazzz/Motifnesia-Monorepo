<form method="POST" class="space-y-3 rounded-xl border border-white/10 p-3"
      action="{{ $plan ? route('admin.membership-program.plans.update', $plan->id) : route('admin.membership-program.plans.store') }}">
    @csrf
    @if($plan)
        @method('PUT')
    @endif
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <label>Nama paket
            <input class="mt-1 block w-full rounded-lg bg-slate-900 p-2" name="name" maxlength="80" value="{{ $plan?->name }}" required>
        </label>
        <label>Harga (Rp)
            <input class="mt-1 block w-full rounded-lg bg-slate-900 p-2" name="price" type="number" min="1" value="{{ $plan?->price }}" required>
        </label>
        <label>Durasi (hari)
            <input class="mt-1 block w-full rounded-lg bg-slate-900 p-2" name="duration_days" type="number" min="1" max="3650" value="{{ $plan?->duration_days ?? 30 }}" required>
        </label>
        <label>Tambahan diskon (%)
            <input class="mt-1 block w-full rounded-lg bg-slate-900 p-2" name="discount_percent" type="number" min="0" max="95" value="{{ $plan?->discount_percent ?? 0 }}" required>
        </label>
    </div>
    <div class="flex flex-wrap items-center gap-4">
        <input name="is_active" type="hidden" value="0">
        <label><input name="is_active" type="checkbox" value="1" @checked($plan?->is_active ?? true)> Tersedia untuk dibeli</label>
        <button class="rounded-lg bg-amber-400 px-4 py-2 font-semibold text-slate-900">{{ $plan ? 'Simpan Paket' : 'Buat Paket' }}</button>
    </div>
</form>
