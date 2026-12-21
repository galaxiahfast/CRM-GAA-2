<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Comprime con gzip las páginas y las respuestas de Livewire. La ficha de usuario pesa cientos de KB de HTML (la mitad
 * son espacios), así que comprimida viaja unas diez veces más ligera y las consultas se sienten más rápidas.
 *
 * Se comprime al final, en el evento RequestHandled (después de todos los middleware): ahí es donde Livewire mete en el
 * <head> los <script> de @assets. Si la página ya iba comprimida, Livewire no encontraba el </html> y los perdía sin
 * avisar (Gráficos Generales se quedaba sin Chart.js y sus gráficas salían en blanco).
 */
class CompressResponse
{
    private const MIN_BYTES = 2048;

    private const FLAG = 'compress-response';

    /** Despachador de eventos en el que ya se escucha RequestHandled (uno por aplicación). */
    private static ?int $listeningOn = null;

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::FLAG, true);

        // Se escucha aquí y no al arrancar la aplicación para quedar después del oyente de Livewire
        $events = app('events');
        if (self::$listeningOn !== spl_object_id($events)) {
            self::$listeningOn = spl_object_id($events);
            Event::listen(RequestHandled::class, function (RequestHandled $handled): void {
                if ($handled->request->attributes->get(self::FLAG) === true) {
                    $this->compress($handled->request, $handled->response);
                }
            });
        }

        return $next($request);
    }

    private function compress(Request $request, Response $response): void
    {
        if (! $this->shouldCompress($request, $response)) {
            return;
        }

        $content = (string) $response->getContent();
        $compressed = gzencode($content, 5);
        if ($compressed === false) {
            return;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Content-Length', (string) strlen($compressed));
        $response->setVary(array_unique(array_merge($response->getVary(), ['Accept-Encoding'])));
    }

    private function shouldCompress(Request $request, Response $response): bool
    {
        if (! function_exists('gzencode')
            || $request->isMethod('HEAD')
            || $response instanceof BinaryFileResponse
            || $response instanceof StreamedResponse
            || $response->headers->has('Content-Encoding')
            || $response->getStatusCode() < 200
            || in_array($response->getStatusCode(), [204, 304], true)
            || ! str_contains(strtolower((string) $request->headers->get('Accept-Encoding')), 'gzip')
            || filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOL)) {
            return false;
        }

        $type = strtolower((string) $response->headers->get('Content-Type'));
        if (! str_contains($type, 'text/html') && ! str_contains($type, 'application/json')) {
            return false;
        }

        $content = $response->getContent();

        return is_string($content) && strlen($content) >= self::MIN_BYTES;
    }
}
