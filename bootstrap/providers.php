<?php

return array_values(array_filter([
    App\Providers\AppServiceProvider::class,
    // Telescope es dependencia de desarrollo (require-dev): en producción se instala con
    // composer install --no-dev y la clase no existe. Solo se registra si está instalada.
    class_exists(\Laravel\Telescope\TelescopeApplicationServiceProvider::class)
        ? App\Providers\TelescopeServiceProvider::class
        : null,
]));
