<?php

namespace App\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
  public function authenticate(): void
{
    $this->ensureIsNotRateLimited();

    $user = \App\Models\User::where('email', $this->input('email'))->first();

    // HAL-226: si el correo no existe se verifica contra un hash de relleno, para que la
    // respuesta tarde lo mismo y no delate qué correos están registrados.
    $hashAComparar = $user?->password ?? self::hashDeRelleno();

    if (!\Hash::check($this->input('password'), $hashAComparar) || !$user) {
        $this->registrarIntentoFallido();
        throw ValidationException::withMessages([
            'email' => trans('auth.failed'),
        ]);
    }

    if (!$user->activo) {
        $this->registrarIntentoFallido();
        throw ValidationException::withMessages([
            'email' => 'Tu cuenta está desactivada.',
        ]);
    }

    // 👇 Aquí se usa el helper, que ya cubre "medico a", "medicina", etc.
    if (\App\Support\RoleHelper::esMedico($user)) {
        session()->put('pin_pending_user_id', $user->id);
        session()->put('pin_pending_remember', $this->boolean('remember'));
        throw new \App\Exceptions\NecesitaPinException();
    }

    Auth::login($user, $this->boolean('remember'));
    RateLimiter::clear($this->throttleKey());
}

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $bloqueadaLaCuenta = RateLimiter::tooManyAttempts($this->throttleKey(), 5);
        $bloqueadaLaIp = RateLimiter::tooManyAttempts($this->claveIp(), (int) config('limites.login_fallidos_por_ip', 50));

        if (! $bloqueadaLaCuenta && ! $bloqueadaLaIp) {
            return;
        }

        event(new Lockout($this));

        $seconds = max(
            $bloqueadaLaCuenta ? RateLimiter::availableIn($this->throttleKey()) : 0,
            $bloqueadaLaIp ? RateLimiter::availableIn($this->claveIp()) : 0,
        );

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Cuenta el intento fallido para la cuenta (5 por minuto) y para la IP
     * (HAL-224: frena a quien prueba muchas cuentas distintas desde un mismo equipo).
     */
    private function registrarIntentoFallido(): void
    {
        RateLimiter::hit($this->throttleKey());
        RateLimiter::hit($this->claveIp(), 15 * 60);
    }

    private static function hashDeRelleno(): string
    {
        static $hash = null;

        return $hash ??= \Hash::make('relleno-para-igualar-tiempos');
    }

    private function claveIp(): string
    {
        return 'login-ip|'.$this->ip();
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
