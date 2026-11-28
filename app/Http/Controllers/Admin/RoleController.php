<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /** Roles que usa el sistema por nombre: no se eliminan ni se renombran. */
    private const ROLES_BASE = ['administrador', 'medico', 'enfermeria', 'farmacia', 'laboratorio', 'soporte'];

    public function index(): View
    {
        $roles = Role::withCount('users')
            ->with('permissions')
            ->orderBy('name')
            ->paginate(10);

        return view('admin.roles.index', compact('roles'));
    }

    public function create(): View
    {
        return view('admin.roles.create', [
            'permisos' => Permission::orderBy('name')->get(),
            'menus' => config('menus.secciones'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:roles,name'],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,name'],
        ], [
            'name.unique' => 'Ya existe un rol con ese nombre.',
        ]);

        $rol = Role::create(['name' => strtolower($data['name'])]);

        if (!empty($data['permissions'])) {
            $rol->syncPermissions($data['permissions']);
        }

        return redirect()->route('admin.roles.index')
            ->with('success', 'Rol creado correctamente.');
    }

    public function show(Role $role): View
    {
        $role->load('permissions', 'users');

        return view('admin.roles.show', compact('role'));
    }

    public function edit(Role $role): View
    {
        return view('admin.roles.edit', [
            'role' => $role,
            'permisos' => Permission::orderBy('name')->get(),
            'menus' => config('menus.secciones'),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('roles', 'name')->ignore($role->id)],
            'permissions' => ['array'],
            'permissions.*' => ['exists:permissions,name'],
        ], [
            'name.unique' => 'Ya existe un rol con ese nombre.',
        ]);

        // Mínimo privilegio: nadie modifica el rol que él mismo tiene (no puede ampliarse sus permisos)
        if ($request->user()->hasRole($role->name)) {
            return back()->withInput()->with('error', 'No puedes modificar tu propio rol. Pídeselo a otra persona de Soporte.');
        }

        // Los roles base conservan su nombre: el sistema los busca por nombre
        if (in_array($role->name, self::ROLES_BASE, true) && strtolower($data['name']) !== $role->name) {
            return back()->withInput()->with('error', 'No puedes renombrar un rol base del sistema.');
        }

        $role->update(['name' => strtolower($data['name'])]);
        $role->syncPermissions($data['permissions'] ?? []);

        return redirect()->route('admin.roles.index')
            ->with('success', 'Rol actualizado correctamente.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        // Evita eliminar roles base del sistema
        if (in_array($role->name, self::ROLES_BASE, true)) {
            return back()->with('error', 'No puedes eliminar un rol base del sistema.');
        }

        if ($role->users()->count() > 0) {
            return back()->with('error', 'No puedes eliminar un rol que tiene usuarios asignados.');
        }

        $role->delete();

        return redirect()->route('admin.roles.index')
            ->with('success', 'Rol eliminado correctamente.');
    }
}