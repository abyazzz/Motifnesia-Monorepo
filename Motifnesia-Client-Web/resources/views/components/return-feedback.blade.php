@if(session('success'))
    <p role="status" class="mb-4 rounded-xl border border-emerald-500/60 px-4 py-3">{{ session('success') }}</p>
@endif
@if($errors->any() || session('error'))
    <div role="alert" class="mb-4 rounded-xl border border-red-500/60 px-4 py-3">
        @forelse($errors->all() as $message)
            <p>{{ $message }}</p>
        @empty
            <p>{{ session('error') }}</p>
        @endforelse
    </div>
@endif
