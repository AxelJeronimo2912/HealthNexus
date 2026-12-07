import { describe, expect, test } from '@jest/globals';
import { normalizarTexto } from '../../resources/js/utils/normalizarTexto.js';

describe('normalizarTexto', () => {
    test('elimina acentos', () => {
        expect(normalizarTexto('Médico')).toBe('medico');
    });

    test('convierte mayúsculas a minúsculas', () => {
        expect(normalizarTexto('ESPECIALIDAD')).toBe('especialidad');
    });

    test('elimina acentos y normaliza mayúsculas al mismo tiempo', () => {
        expect(normalizarTexto('ASIGNACIÓN')).toBe('asignacion');
    });

    test('elimina espacios al inicio y al final', () => {
        expect(normalizarTexto('  Pacientes  ')).toBe('pacientes');
    });

    test('devuelve una cadena vacía para valores nulos', () => {
        expect(normalizarTexto(null)).toBe('');
    });

    test('conserva los espacios internos y signos de puntuación', () => {
        expect(normalizarTexto('Área médica, general')).toBe('area medica, general');
    });
});
