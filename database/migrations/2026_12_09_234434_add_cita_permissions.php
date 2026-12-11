<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const ACCIONES = ['view_any', 'view', 'create', 'update', 'delete', 'delete_any'];

    /** Crea los permisos de Citas y se los da a los roles que ya gestionan Recordatorios. */
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();

        foreach (self::ACCIONES as $accion) {
            $nombre = "{$accion}_cita";
            $guard = 'web';

            if (! DB::table('permissions')->where('name', $nombre)->where('guard_name', $guard)->exists()) {
                DB::table('permissions')->insert(['name' => $nombre, 'guard_name' => $guard, 'created_at' => $now, 'updated_at' => $now]);
            }

            $permisoId = DB::table('permissions')->where('name', $nombre)->where('guard_name', $guard)->value('id');
            $origenId = DB::table('permissions')->where('name', "{$accion}_recordatorio")->where('guard_name', $guard)->value('id');

            if ($origenId === null) {
                continue;
            }

            $roles = DB::table('role_has_permissions')->where('permission_id', $origenId)->pluck('role_id');

            foreach ($roles as $rolId) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permisoId, 'role_id' => $rolId]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('name', array_map(fn (string $a): string => "{$a}_cita", self::ACCIONES))->pluck('id');

        DB::table('role_has_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
