@extends('admin.layouts.mainLayout')

@section('title', 'Riwayat Poin Member')

@section('content')
<section class="glass-card space-y-4 rounded-2xl p-5">
    <a href="{{ route('admin.memberships.index') }}" class="text-amber-400 underline">Kembali ke Daftar Member</a>
    <h2 class="text-xl font-semibold text-white">{{ $member->full_name ?: $member->name }}</h2>
    <p>Saldo {{ number_format($member->reward_points, 0, ',', '.') }} poin</p>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead><tr><th class="p-2">Waktu</th><th class="p-2">Perubahan</th><th class="p-2">Keterangan</th></tr></thead>
            <tbody class="divide-y divide-white/10">
                @forelse($transactions as $entry)
                    <tr>
                        <td class="p-2">{{ $entry->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</td>
                        <td class="p-2">{{ sprintf('%+d', $entry->type === 'redeem' ? -abs($entry->points) : $entry->points) }}</td>
                        <td class="p-2">{{ $entry->description }}</td>
                    </tr>
                @empty
                    <tr><td class="p-2" colspan="3">Belum ada perubahan poin.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $transactions->links() }}
</section>
@endsection
