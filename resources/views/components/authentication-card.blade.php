@props(['compact' => false])

{{-- Marco compartido de las pantallas de acceso: logo, contenido, pie legal y botones flotantes (tema / asistente). --}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
{{-- La tipografía se pide sin bloquear: la página se dibuja al instante con la fuente del sistema y cambia a Geist al llegar. --}}
<link href="https://fonts.googleapis.com/css2?family=Geist:wght@300;400;500;600&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
<noscript><link href="https://fonts.googleapis.com/css2?family=Geist:wght@300;400;500;600&display=swap" rel="stylesheet"></noscript>

<div class="auth-shell relative isolate w-full" data-auth-particle-network data-auth-theme="blue">
    <script>
        (function (root) {
            // Siempre inicia en azul; el botón de tema solo cambia la vista actual.
            root.dataset.authTheme = 'blue';

            document.addEventListener('click', function (event) {
                if (!event.target.closest('[data-auth-theme-toggle]')) return;
                var next = root.dataset.authTheme === 'dark' ? 'blue' : 'dark';
                root.dataset.authTheme = next;
            });
        })(document.currentScript.parentElement);
    </script>

    {{-- Temporada de Año Nuevo: confeti dorado y plateado que cae despacio girando, y fuegos artificiales que se abren arriba
         (solo CSS; todo se detiene con «reducir movimiento»). --}}
    <div class="auth-confetti pointer-events-none" aria-hidden="true">
        <i style="--x: 4%; --w: 4px; --h: 9px; --c: #facc15; --r: 360deg; --d: 0s; --t: 14s; --o: 0.7;"></i>
        <i style="--x: 11%; --w: 5px; --h: 7px; --c: #e5e7eb; --r: -380deg; --d: 3s; --t: 18s; --o: 0.85;"></i>
        <i style="--x: 18%; --w: 3px; --h: 8px; --c: #f59e0b; --r: 400deg; --d: 7s; --t: 12s; --o: 0.85;"></i>
        <i style="--x: 26%; --w: 6px; --h: 10px; --c: #ffffff; --r: -420deg; --d: 1.5s; --t: 16s; --o: 0.7;"></i>
        <i style="--x: 33%; --w: 4px; --h: 9px; --c: #fde68a; --r: 440deg; --d: 9s; --t: 15s; --o: 0.85;"></i>
        <i style="--x: 41%; --w: 5px; --h: 7px; --c: #cbd5e1; --r: -460deg; --d: 4s; --t: 19s; --o: 0.85;"></i>
        <i style="--x: 48%; --w: 3px; --h: 8px; --c: #facc15; --r: 480deg; --d: 11s; --t: 13s; --o: 0.7;"></i>
        <i style="--x: 56%; --w: 6px; --h: 10px; --c: #e5e7eb; --r: -500deg; --d: 2.5s; --t: 17s; --o: 0.85;"></i>
        <i style="--x: 63%; --w: 4px; --h: 9px; --c: #f59e0b; --r: 520deg; --d: 6s; --t: 14s; --o: 0.85;"></i>
        <i style="--x: 70%; --w: 5px; --h: 7px; --c: #ffffff; --r: -540deg; --d: 8.5s; --t: 20s; --o: 0.7;"></i>
        <i style="--x: 77%; --w: 3px; --h: 8px; --c: #fde68a; --r: 560deg; --d: 0.5s; --t: 12s; --o: 0.85;"></i>
        <i style="--x: 84%; --w: 6px; --h: 10px; --c: #cbd5e1; --r: -580deg; --d: 5.5s; --t: 16s; --o: 0.85;"></i>
        <i style="--x: 91%; --w: 4px; --h: 9px; --c: #facc15; --r: 600deg; --d: 10s; --t: 15s; --o: 0.7;"></i>
        <i style="--x: 97%; --w: 5px; --h: 7px; --c: #e5e7eb; --r: -620deg; --d: 12.5s; --t: 18s; --o: 0.85;"></i>
        <i style="--x: 7%; --w: 3px; --h: 8px; --c: #f59e0b; --r: 640deg; --d: 13s; --t: 13s; --o: 0.85;"></i>
        <i style="--x: 37%; --w: 6px; --h: 10px; --c: #ffffff; --r: -660deg; --d: 14.5s; --t: 14s; --o: 0.7;"></i>
        <i style="--x: 59%; --w: 4px; --h: 9px; --c: #fde68a; --r: 680deg; --d: 15.5s; --t: 13s; --o: 0.85;"></i>
        <i style="--x: 88%; --w: 5px; --h: 7px; --c: #cbd5e1; --r: -700deg; --d: 16.5s; --t: 14s; --o: 0.85;"></i>
    </div>
    <div class="auth-fireworks pointer-events-none" aria-hidden="true">
        @foreach ([['x' => '14%', 'y' => '18%', 'c' => '#facc15', 'd' => '0s'], ['x' => '84%', 'y' => '14%', 'c' => '#ffffff', 'd' => '1.6s'], ['x' => '72%', 'y' => '34%', 'c' => '#fbbf24', 'd' => '3.1s'], ['x' => '26%', 'y' => '38%', 'c' => '#e5e7eb', 'd' => '4.4s']] as $burst)
            <span class="auth-burst" style="--x: {{ $burst['x'] }}; --y: {{ $burst['y'] }}; --c: {{ $burst['c'] }}; --d: {{ $burst['d'] }};">
                @for ($ray = 0; $ray < 12; $ray++)
                    <i style="--a: {{ $ray * 30 }}deg;"></i>
                @endfor
            </span>
        @endforeach
    </div>

    {{-- Fondo: red de partículas tenue que reacciona al puntero. --}}
    <canvas class="auth-canvas pointer-events-none absolute inset-0 -z-10 h-full w-full" data-auth-network-canvas aria-hidden="true"></canvas>

    {{--
        Todo el contenido vive en un "mundo" que se escala con un zoom común (como el zoom de la página):
        formulario, detalle de temporada, derechos reservados, botones y chat. Las esquinas son las de la página, no las
        de la pantalla: si ni al zoom mínimo cabe, la página se desplaza y hay que bajar para verlas.
    --}}
    <div class="auth-world" data-auth-world>
        {{-- Bloque central: conserva su forma (412px de ancho). --}}
        <div class="auth-stage" data-auth-fit>
            <div class="auth-rise">
                <div class="auth-card">
                    <a href="/" class="auth-brand">
                        <img src="/img/static/logo-principal_.png" alt="González Alonzo y Asociados" class="auth-logo">
                        {{-- Temporada de Año Nuevo: gorro de fiesta puesto sobre la «g». El dibujo usa las mismas coordenadas que la imagen del
                             logo (228 × 350): la base abraza la parte de arriba de la panza de la g, ladeado 13°, con rayas, estrellas y un pompón. --}}
                        <svg class="auth-party-hat" viewBox="0 -80 300 160" fill="none" aria-hidden="true">
                            <defs>
                                <linearGradient id="auth-hat-gold" x1="0" y1="0" x2="1" y2="0">
                                    <stop offset="0" stop-color="#fde68a"/><stop offset=".55" stop-color="#facc15"/><stop offset="1" stop-color="#ca8a04"/>
                                </linearGradient>
                                <clipPath id="auth-hat-cone"><path d="M-46 0L8 -118L52 0Z"/></clipPath>
                            </defs>
                            <g transform="translate(166 39) rotate(13)">
                                <path d="M-46 0L8 -118L52 0Z" fill="url(#auth-hat-gold)"/>
                                <g clip-path="url(#auth-hat-cone)">
                                    <path d="M-60 -22L70 -50M-60 -58L70 -86M-60 -94L70 -122" stroke="#1A3A6B" stroke-width="11"/>
                                    <path d="M8 -118L52 0H70V-130Z" fill="#000" opacity=".12"/>
                                </g>
                                <path d="M-18 -30l2.4 5 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4-3.9-3.8 5.4-.8Z" fill="#ffffff"/>
                                <path d="M20 -66l1.8 3.7 4 .6-2.9 2.8.7 4-3.6-1.9-3.6 1.9.7-4-2.9-2.8 4-.6Z" fill="#ffffff"/>
                                <path d="M-52 0Q3 12 58 0" stroke="#ffffff" stroke-width="16" stroke-linecap="round"/>
                                <path d="M-44 3Q3 12 50 3" stroke="#e5e7eb" stroke-width="3" stroke-linecap="round"/>
                                <circle cx="8" cy="-124" r="13" fill="#ffffff"/>
                                <circle cx="4" cy="-128" r="4" fill="#f3f4f6"/>
                                <path d="M8 -137v-10M18 -133l7-7M-2 -133l-7-7" stroke="#facc15" stroke-width="4" stroke-linecap="round"/>
                            </g>
                        </svg>
                    </a>

                    {{ $slot }}

                    @isset($footer)
                        <div class="auth-card-footer">{{ $footer }}</div>
                    @endisset
                </div>
            </div>
        </div>

        {{-- Detalle de temporada (Año Nuevo): a la izquierda dos copas de champaña que brindan, a la derecha el año nuevo en dorado;
             las burbujas suben y las chispas brillan una tras otra. --}}
        @php $newYear = now()->month === 12 ? now()->year + 1 : now()->year; @endphp
        <div class="auth-oasis auth-oasis-left" aria-hidden="true">
            <i class="auth-shadow"></i>
            <div class="auth-toast">
                <svg viewBox="0 0 110 110" fill="none">
                    <g transform="rotate(8 34 100)">
                        <path d="M20 14h28l-3 34c-1 9-6 14-11 14s-10-5-11-14Z" fill="#fde68a" fill-opacity=".35" stroke="#ffffff" stroke-width="2.5" stroke-linejoin="round"/>
                        <path d="M22.6 30h22.8l-1.4 17c-.8 7-5 11-10 11s-9.2-4-10-11Z" fill="#facc15"/>
                        <path d="M34 62v30M22 96h24" stroke="#ffffff" stroke-width="3" stroke-linecap="round"/>
                    </g>
                    <g transform="rotate(-8 76 100)">
                        <path d="M62 14h28l-3 34c-1 9-6 14-11 14s-10-5-11-14Z" fill="#fde68a" fill-opacity=".35" stroke="#ffffff" stroke-width="2.5" stroke-linejoin="round"/>
                        <path d="M64.6 30h22.8l-1.4 17c-.8 7-5 11-10 11s-9.2-4-10-11Z" fill="#facc15"/>
                        <path d="M76 62v30M64 96h24" stroke="#ffffff" stroke-width="3" stroke-linecap="round"/>
                    </g>
                    <g class="auth-bubbles" fill="#ffffff">
                        <circle cx="32" cy="44" r="1.8"/><circle cx="38" cy="50" r="1.4"/><circle cx="74" cy="46" r="1.8"/><circle cx="80" cy="52" r="1.4"/>
                    </g>
                    <g class="auth-sparks" stroke="#facc15" stroke-width="3" stroke-linecap="round">
                        <path d="M55 2v9"/><path d="M42 6l4 7"/><path d="M68 6l-4 7"/>
                    </g>
                </svg>
            </div>
        </div>
        <div class="auth-oasis auth-oasis-right" aria-hidden="true">
            <i class="auth-shadow"></i>
            <div class="auth-year">
                <span class="auth-year-hi">Feliz</span>
                <span class="auth-year-num">{{ $newYear }}</span>
                <i class="auth-star auth-star-a"></i>
                <i class="auth-star auth-star-b"></i>
                <i class="auth-star auth-star-c"></i>
            </div>
        </div>

        <footer class="auth-legal" data-auth-fit-footer>
            <span class="auth-legal-bottom">&copy; {{ now()->year }} Todos los derechos reservados</span>
        </footer>

        <x-auth-assistant />
    </div>

</div>
