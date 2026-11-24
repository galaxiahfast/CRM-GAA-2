@props(['name'])

{{-- Animación en video como las tarjetas de Inicio (dibujo en blanco y negro de public/img/home). Se descarga al cargar
     la página, aparece suave con su primer cuadro y solo se reproduce mientras está en pantalla; con «reducir movimiento»
     se queda quieta. Va dentro de wire:ignore para que Livewire no le quite el src al actualizar el componente. --}}
<span wire:ignore {{ $attributes->merge(['class' => 'loop-video-box']) }}>
    <video data-src="{{ asset('img/home/'.$name.'.mp4') }}" loop muted playsinline preload="auto" disablepictureinpicture disableremoteplayback tabindex="-1" aria-hidden="true" x-data="loopVideo()" class="loop-video"></video>
</span>

@once
    @push('styles')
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
    @endpush
@endonce
