<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configurarLimitesDePeticiones();
    }

    /**
     * HAL-224: límites de peticiones (valores en config/limites.php).
     */
    private function configurarLimitesDePeticiones(): void
    {
        RateLimiter::for('web', function (Request $request): Limit {
            return $request->user()
                ? Limit::perMinute((int) config('limites.web_por_usuario', 300))->by('usuario:'.$request->user()->id)
                : Limit::perMinute((int) config('limites.web_por_ip', 600))->by('ip:'.$request->ip());
        });

        RateLimiter::for('reportes', fn (Request $request): Limit => Limit::perMinute((int) config('limites.reportes_por_usuario', 10))
            ->by('reportes:'.($request->user()?->id ?? $request->ip())));

        RateLimiter::for('recuperacion', fn (Request $request): Limit => Limit::perMinute((int) config('limites.recuperacion_por_ip', 5))
            ->by('recuperacion:'.$request->ip()));
    }
}
