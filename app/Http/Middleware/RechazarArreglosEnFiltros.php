<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HAL-226: ninguna pantalla de consulta (GET) de la plataforma recibe arreglos en la URL;
 * todos sus filtros son texto. Un `buscar[]=…` o `paciente_id[]=…` llegaba a los
 * controladores y a las vistas como arreglo y terminaba en un error 500.
 * Se responde 400 antes de llegar al controlador.
 */
class RechazarArreglosEnFiltros
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            foreach ($request->query() as $valor) {
                if (is_array($valor)) {
                    abort(Response::HTTP_BAD_REQUEST, 'Los filtros de la URL deben ser texto.');
                }
            }
        }

        return $next($request);
    }
}
