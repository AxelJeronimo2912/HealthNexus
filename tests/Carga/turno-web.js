/**
 * HAL-223 · Prueba de carga de la plataforma web (k6). SOLO EN LOCAL: nunca contra producción.
 *
 * Simula un turno: personal de enfermería, médicos, farmacia y administración navegando
 * a la vez por sus pantallas más usadas,
 * con pausas de 1 a 4 segundos entre pantallas, como una persona.
 *
 * Preparación (una vez):
 *   php artisan migrate
 *   php artisan db:seed --class=VolumenRendimientoSeeder     (cuentas carga.<rol>N@healthnexus.test)
 *   php artisan optimize
 *   PHP_CLI_SERVER_WORKERS=8 php artisan serve               (en Windows: $env:PHP_CLI_SERVER_WORKERS=8)
 *
 * Correrla:
 *   k6 run tests/Carga/turno-web.js
 *   k6 run -e BASE_URL=http://127.0.0.1:8000 -e USUARIOS=30 -e DURACION=3m tests/Carga/turno-web.js
 *
 * Si algún umbral no se cumple, k6 termina con código 99.
 */
import http from 'k6/http';
import { check, fail, sleep } from 'k6';
import exec from 'k6/execution';
import { Trend } from 'k6/metrics';

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8000';
const PASSWORD = __ENV.PASSWORD || 'Carga1234';
const PIN = __ENV.PIN || '1234';

if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE) && __ENV.PERMITIR_REMOTO !== 'si') {
    throw new Error(`BASE_URL=${BASE} no es local. Esta prueba no se corre contra producción.`);
}

const USUARIOS = Number(__ENV.USUARIOS || 20);
const DURACION = __ENV.DURACION || '2m';

export const options = {
    scenarios: {
        turno: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
                { duration: '30s', target: USUARIOS },
                { duration: DURACION, target: USUARIOS },
                { duration: '15s', target: 0 },
            ],
            gracefulRampDown: '10s',
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        checks: ['rate>0.99'],
        'pantalla{tipo:lista}': ['p(95)<1500'],
        'pantalla{tipo:tablero}': ['p(95)<1000'],
        'pantalla{tipo:formulario}': ['p(95)<2000'],
    },
};

const pantalla = new Trend('pantalla', true);

// Reparto aproximado del personal en un turno; cada usuario virtual toma un rol fijo.
const ROLES = [
    { rol: 'enfermeria', cuentas: 12, peso: 5, rutas: [
        ['/enfermeria/dashboard', 'tablero'], ['/signos-vitales', 'lista'], ['/enfermeria/notas', 'lista'],
        ['/seguimientos', 'lista'], ['/enfermeria/administraciones', 'lista'], ['/camas', 'lista'],
        ['/signos-vitales/create', 'formulario'],
    ] },
    { rol: 'medico', cuentas: 8, peso: 3, rutas: [
        ['/medico/dashboard', 'tablero'], ['/agenda', 'lista'], ['/citas', 'lista'], ['/expedientes', 'lista'],
        ['/pacientes', 'lista'], ['/alertas', 'lista'],
    ] },
    { rol: 'farmacia', cuentas: 3, peso: 1, rutas: [
        ['/farmacia/dashboard', 'tablero'], ['/existencias', 'lista'], ['/dispensaciones', 'lista'],
        ['/movimientos', 'lista'], ['/medicamentos', 'lista'],
    ] },
    { rol: 'administrador', cuentas: 1, peso: 1, correo: 'admin@healthnexus.com', password: __ENV.PASSWORD_ADMIN || 'Admin1234', rutas: [
        ['/admin/dashboard', 'tablero'], ['/admisiones', 'lista'], ['/cuentas', 'lista'], ['/auditoria', 'lista'],
        ['/agenda/crear', 'formulario'],
    ] },
];

function rolDelUsuarioVirtual(numero) {
    const total = ROLES.reduce((suma, r) => suma + r.peso, 0);
    let posicion = numero % total;
    for (const r of ROLES) {
        if (posicion < r.peso) return r;
        posicion -= r.peso;
    }
    return ROLES[0];
}

function token(html) {
    const encontrado = /name="_token" value="([^"]+)"/.exec(html || '');
    if (!encontrado) fail('No se encontró el token CSRF');
    return encontrado[1];
}

function entrar(r, numero) {
    const correo = r.correo || `carga.${r.rol}${(numero % r.cuentas) + 1}@healthnexus.test`;
    const login = http.get(`${BASE}/login`, { tags: { name: 'login' } });
    let res = http.post(`${BASE}/login`, { _token: token(login.body), email: correo, password: r.password || PASSWORD }, { tags: { name: 'login' } });

    if (res.url.includes('/login/pin')) {
        res = http.post(`${BASE}/login/pin`, { _token: token(res.body), pin: PIN }, { tags: { name: 'login' } });
    }

    if (!check(res, { 'sesión iniciada': (x) => x.status === 200 && !x.url.includes('/login') })) {
        fail(`No se pudo entrar como ${correo}`);
    }
}

export default function () {
    const numero = exec.vu.idInTest - 1;
    const r = rolDelUsuarioVirtual(numero);

    if (exec.vu.iterationInScenario === 0) {
        entrar(r, numero);
    }

    for (const [ruta, tipo] of r.rutas) {
        const res = http.get(`${BASE}${ruta}`, { tags: { name: ruta, rol: r.rol } });
        pantalla.add(res.timings.duration, { tipo, rol: r.rol });
        check(res, { 'pantalla 200': (x) => x.status === 200 });
        sleep(1 + Math.random() * 3);
    }
}
