@props(['sources', 'label' => 'Lihat Foto'])

@if(count($sources))
    <button type="button" class="rounded-lg border border-current px-3 py-2 text-sm font-semibold hover:bg-amber-500/10"
            data-return-gallery data-photos="{{ json_encode(array_values($sources), JSON_THROW_ON_ERROR) }}">
        {{ $label }}{{ count($sources) > 1 ? ' ('.count($sources).')' : '' }}
    </button>
@endif

@once
    <dialog id="return-proof-gallery" aria-labelledby="return-gallery-title"
            class="glass-card rounded-xl bg-slate-900 p-0 text-white backdrop:bg-black/75"
            style="width:min(95vw,1050px);max-width:95vw">
        <div class="flex items-center justify-between gap-3 p-3 sm:px-5">
            <h2 id="return-gallery-title" class="text-lg font-semibold">Foto bukti</h2>
            <form method="dialog">
                <button class="rounded-lg px-3 py-2 hover:bg-white/10" autofocus>Tutup</button>
            </form>
        </div>
        <div data-gallery-viewport class="overflow-auto bg-black" style="height:min(65vh,680px)">
            <img data-gallery-image class="max-w-none object-contain" alt="">
        </div>
        <div class="flex flex-wrap items-center justify-center gap-3 p-3">
            <button type="button" data-gallery-back aria-label="Foto sebelumnya"
                    class="rounded-lg border border-current px-3 py-2 hover:bg-white/10 disabled:opacity-30">←</button>
            <span data-gallery-position aria-live="polite" class="text-sm"></span>
            <button type="button" data-gallery-next aria-label="Foto berikutnya"
                    class="rounded-lg border border-current px-3 py-2 hover:bg-white/10 disabled:opacity-30">→</button>
            <label class="flex items-center gap-2 text-sm">
                Zoom <input data-gallery-zoom aria-label="Pembesaran foto" type="range" min="100" max="300" step="25" value="100">
            </label>
        </div>
    </dialog>
    <script>
        (() => {
            const dialog = document.getElementById('return-proof-gallery');
            const image = dialog.querySelector('[data-gallery-image]');
            const viewport = dialog.querySelector('[data-gallery-viewport]');
            const zoom = dialog.querySelector('[data-gallery-zoom]');
            const previous = dialog.querySelector('[data-gallery-back]');
            const next = dialog.querySelector('[data-gallery-next]');
            let photos = [];
            let index = 0;

            function resize() {
                const scale = Number(zoom.value) / 100;
                const centerX = (viewport.scrollLeft + viewport.clientWidth / 2) / (image.clientWidth || viewport.clientWidth);
                const centerY = (viewport.scrollTop + viewport.clientHeight / 2) / (image.clientHeight || viewport.clientHeight);
                image.style.width = viewport.clientWidth * scale + 'px';
                image.style.height = viewport.clientHeight * scale + 'px';
                viewport.scrollTo(
                    image.clientWidth * centerX - viewport.clientWidth / 2,
                    image.clientHeight * centerY - viewport.clientHeight / 2,
                );
            }

            function showPhoto() {
                zoom.value = 100;
                resize();
                viewport.scrollTo(0, 0);
                image.src = photos[index];
                image.alt = 'Foto bukti ' + (index + 1);
                dialog.querySelector('[data-gallery-position]').textContent = (index + 1) + ' / ' + photos.length;
                previous.disabled = index === 0;
                next.disabled = index === photos.length - 1;
            }

            function step(direction) {
                const target = index + direction;
                if (target >= 0 && target < photos.length) {
                    index = target;
                    showPhoto();
                }
            }

            document.addEventListener('click', event => {
                const trigger = event.target.closest('[data-return-gallery]');
                if (!trigger) return;
                photos = JSON.parse(trigger.dataset.photos);
                index = 0;
                dialog.showModal();
                showPhoto();
            });
            next.addEventListener('click', () => step(1));
            previous.addEventListener('click', () => step(-1));
            zoom.addEventListener('input', resize);
            dialog.addEventListener('keydown', event => {
                if (event.target === zoom) return;
                if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                    event.preventDefault();
                    step(event.key === 'ArrowLeft' ? -1 : 1);
                }
            });
            dialog.addEventListener('close', () => image.removeAttribute('src'));
            window.addEventListener('resize', () => { if (dialog.open) resize(); });
        })();
    </script>
@endonce
