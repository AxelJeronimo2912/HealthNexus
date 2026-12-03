<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Límites de peticiones (HAL-224)
    |--------------------------------------------------------------------------
    |
    | En el hospital muchas personas salen a internet con la misma IP (NAT),
    | por eso las peticiones con sesión se limitan por usuario y no por IP.
    | Los valores dejan amplio margen al uso normal (la prueba de carga de un
    | turno usa unas 30 peticiones por minuto por persona) y cortan scripts
    | o abusos.
    |
    */

    // Peticiones por minuto de un usuario con sesión iniciada.
    'web_por_usuario' => (int) env('LIMITE_WEB_USUARIO', 300),

    // Peticiones por minuto sin sesión (login, recuperar contraseña) desde una misma IP.
    'web_por_ip' => (int) env('LIMITE_WEB_IP', 600),

    // Intentos fallidos de inicio de sesión desde una misma IP cada 15 minutos,
    // sumando todas las cuentas (además de los 5 por cuenta que ya existían).
    'login_fallidos_por_ip' => (int) env('LIMITE_LOGIN_FALLIDOS_IP', 50),

    // PDF y reportes por minuto por usuario: generarlos consume mucho CPU.
    'reportes_por_usuario' => (int) env('LIMITE_REPORTES_USUARIO', 10),

    // Solicitudes de recuperación o cambio de contraseña por minuto desde una IP.
    'recuperacion_por_ip' => (int) env('LIMITE_RECUPERACION_IP', 5),

];
