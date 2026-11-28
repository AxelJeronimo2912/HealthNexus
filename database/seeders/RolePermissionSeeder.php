<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RolePermissionSeeder extends Seeder
{
    /**
     * Permisos técnicos: gestión de cuentas, roles y dispositivos. Solo los tiene Soporte, así quien
     * opera el hospital no puede darse accesos a sí mismo (segregación de funciones / mínimo privilegio).
     */
    public const PERMISOS_TECNICOS = ['usuarios.ver', 'roles.ver', 'dispositivos.ver'];

    /**
     * Soporte: lo técnico, la bitácora, el asistente de IA y las alertas inteligentes.
     * El asistente solo le ofrece las herramientas de sus permisos (personal y estadísticas).
     */
    public const PERMISOS_SOPORTE = ['usuarios.ver', 'roles.ver', 'dispositivos.ver', 'auditoria.ver', 'asistente.ver', 'alertas.ver'];

    public function run(): void
    {
        // Administrador: toda la operación del hospital, sin los permisos técnicos.
        // Conserva la auditoría para supervisar también lo que hace Soporte.
        Role::findByName('administrador')->syncPermissions(
            Permission::whereNotIn('name', self::PERMISOS_TECNICOS)->get()
        );

        // Soporte: cuentas de usuario, roles, dispositivos y bitácora
        Role::findByName('soporte')->syncPermissions(self::PERMISOS_SOPORTE);

        // Médico: atención clínica
        Role::findByName('medico')->syncPermissions([
            'pacientes.ver',
            'citas.ver',
            'turnos.ver',
            'expediente.ver',
            'consultas.ver',
            'seguimiento.ver',
            'signos-vitales.ver',
            'camas.ver',
            'agenda.ver',
            'existencias.ver',
            'servicios.ver',
            'especialidades.ver',
             'enfermeria.ver',
              'asistente.ver',
              'alertas.ver'
             
            ,
        ]);

        // Enfermería: cuidados y monitoreo
        Role::findByName('enfermeria')->syncPermissions([
            'pacientes.ver',
            'turnos.ver',
            'enfermeria.ver',
            'seguimiento.ver',
            'signos-vitales.ver',
            'camas.ver',
            'agenda.ver',
            'expediente.ver',
            'existencias.ver',
            'movimientos.ver',
            'servicios.ver',
             'admision.ver',
            'especialidades.ver',
             'asistente.ver',
             'alertas.ver',
             'cuentas.ver'
        ]);

        // Farmacia: inventario y dispensación
        Role::findByName('farmacia')->syncPermissions([
            'medicamentos.ver',
            'existencias.ver',
            'movimientos.ver',
            'prediccion.ver',
            'dispensaciones.ver',
             'asistente.ver',
             'alertas.ver'
        ]);

     // Laboratorio Clínico e Imagenología

     Role::findByName('laboratorio')->syncPermissions([
     'pacientes.ver',      
     'servicios.ver',      
     'estudios.ver',       
     'estudios.editar',   
     'estudios.crear',
     'asistente.ver',
     'alertas.ver',
     ]);
     }
     }
