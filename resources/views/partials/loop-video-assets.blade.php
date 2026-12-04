{{-- Estilos y script de <x-loop-video>. La pantalla que muestra la animación solo tras una actualización de Livewire los incluye desde el inicio. --}}
<style>
    .loop-video-box { display: grid; place-items: center; }
    .loop-video { height: 120px; width: 120px; object-fit: contain; mix-blend-mode: multiply; pointer-events: none; opacity: 0; transition: opacity 350ms ease-out; }
    .loop-video.is-ready { opacity: 1; }
    html.module-dark-theme .loop-video { filter: invert(1); mix-blend-mode: screen; }
    @media (prefers-reduced-motion: reduce) { .loop-video { transition: none; } }
</style>
<script>
    window.loopVideo = window.loopVideo || function () {
        return {
            init() {
                const video = this.$el;
                const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                video.addEventListener('loadeddata', () => video.classList.add('is-ready'), { once: true });
                video.src = video.dataset.src;
                // Solo se mueve mientras se ve (no gasta procesador fuera de pantalla)
                this.observer = new IntersectionObserver(([entry]) => {
                    if (entry.isIntersecting && ! calm) video.play().catch(() => {});
                    else video.pause();
                }, { rootMargin: '100px' });
                this.observer.observe(video);
            },
            destroy() { this.observer?.disconnect(); },
        };
    };
</script>
