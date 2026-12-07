/**
 * Normaliza texto para búsquedas sin distinguir mayúsculas ni acentos.
 */
export function normalizarTexto(valor) {
    return String(valor ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}
