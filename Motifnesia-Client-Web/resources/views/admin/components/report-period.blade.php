
<label class="grid gap-1 text-sm text-slate-300">
    Periode
    <select name="period" class="rounded-xl border border-white/10 bg-slate-900 p-2 text-white">
        @foreach(['today' => 'Hari ini', '7' => '7 hari terakhir', '30' => '30 hari terakhir', 'month' => 'Bulan ini', 'custom' => 'Rentang tanggal'] as $value => $label)
            <option value="{{ $value }}" @selected((string) old('period', $filters['period']) === (string) $value)>{{ $label }}</option>
        @endforeach
    </select>
</label>
<label class="grid gap-1 text-sm text-slate-300">
    Dari (WIB)
    <input name="from" type="date" value="{{ old('from', $filters['from']) }}" class="rounded-xl border border-white/10 bg-slate-900 p-2 text-white">
</label>
<label class="grid gap-1 text-sm text-slate-300">
    Sampai (WIB)
    <input name="to" type="date" value="{{ old('to', $filters['to']) }}" class="rounded-xl border border-white/10 bg-slate-900 p-2 text-white">
</label>
