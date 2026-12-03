<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad en todas las respuestas web.
 * Si Nginx ya las agrega, no pasa nada: el valor es el mismo.
 *
 * Content-Security-Policy (HAL-224): solo las directivas que no dependen de los scripts,
 * porque las vistas usan scripts en línea y CDN (FullCalendar). Aun así bloquea que otro
 * sitio meta la página en un iframe, que una etiqueta <base> inyectada cambie las rutas,
 * que un formulario inyectado mande datos a otro dominio y los plugins (<object>/<embed>).
 * Una política de scripts con nonce queda pendiente: requiere revisar cada vista.
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)');
        $response->headers->set('Content-Security-Policy', self::politicaDeContenido($request));
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        $response->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By'); // la agrega PHP (expose_php); en el servidor conviene también expose_php = Off
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private static function politicaDeContenido(Request $request): string
    {
        $directivas = [
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "object-src 'none'",
        ];

        if ($request->isSecure()) {
            $directivas[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directivas);
    }
}
