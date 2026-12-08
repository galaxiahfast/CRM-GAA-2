<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Comprime con gzip las páginas y las respuestas de Livewire. La ficha de usuario pesa cientos de KB de HTML (la mitad
 * son espacios), así que comprimida viaja unas diez veces más ligera y las consultas se sienten más rápidas.
 */
class CompressResponse
{
    private const MIN_BYTES = 2048;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldCompress($request, $response)) {
            return $response;
        }

        $content = (string) $response->getContent();
        $compressed = gzencode($content, 5);
        if ($compressed === false) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Content-Length', (string) strlen($compressed));
        $response->setVary(array_unique(array_merge($response->getVary(), ['Accept-Encoding'])));

        return $response;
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
