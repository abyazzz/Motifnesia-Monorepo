<dl class="my-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
    @foreach($metrics as $label => $value)
        <div class="rounded-xl border border-white/10 p-3">
            <dt class="text-xs text-slate-400">{{ $label }}</dt>
            <dd class="text-xl font-bold text-white">{{ number_format($value, 0, ',', '.') }}</dd>
        </div>
    @endforeach
</dl>
