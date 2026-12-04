@props(['name'])

{{-- Animación en video como las tarjetas de Inicio (dibujo en blanco y negro de public/img/home). Se descarga al cargar
     la página, aparece suave con su primer cuadro y solo se reproduce mientras está en pantalla; con «reducir movimiento»
     se queda quieta. Va dentro de wire:ignore para que Livewire no le quite el src al actualizar el componente. --}}
<span wire:ignore {{ $attributes->merge(['class' => 'loop-video-box']) }}>
    <video data-src="{{ asset('img/home/'.$name.'.mp4') }}" loop muted playsinline preload="auto" disablepictureinpicture disableremoteplayback tabindex="-1" aria-hidden="true" x-data="loopVideo()" class="loop-video"></video>
</span>

@once
    @push('styles')
        @include('partials.loop-video-assets')
    @endpush
@endonce
