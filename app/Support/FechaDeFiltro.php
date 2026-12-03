<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Carbon;

/**
 * HAL-226: lee una fecha que llega en la URL (filtros de listas y tableros).
 *
 * Antes se pasaba directo a Carbon::parse(): un valor como «2026-13-45», un texto
 * cualquiera o un arreglo (`fecha[]=1`) provocaba un error 500. Ahora un valor
 * inválido se ignora y se usa la fecha por defecto de la pantalla.
 */
class FechaDeFiltro
{
    public static function leer(mixed $valor, CarbonInterface $porDefecto): CarbonInterface
    {
        if (! is_string($valor) || ! preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', trim($valor))) {
            return $porDefecto;
        }

        try {
            $fecha = Carbon::parse(trim($valor));
        } catch (InvalidFormatException) {
            return $porDefecto;
        }

        // Carbon acepta «2026-02-31» y lo corre a marzo: se rechaza si el día no existe.
        return $fecha->format('Y-m-d') === substr(trim($valor), 0, 10) ? $fecha : $porDefecto;
    }
}
