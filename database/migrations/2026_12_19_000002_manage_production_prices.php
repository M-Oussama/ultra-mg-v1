<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissionId = DB::table('permissions')
            ->where('action', 'manage_production_prices')
            ->where('subject', 'sales')
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'action' => 'manage_production_prices',
                'subject' => 'sales',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $adminRoleIds = DB::table('roles')
            ->where(function ($query) {
                $query->where('id', 1)
                    ->orWhereRaw('LOWER(role) IN (?, ?, ?, ?)', ['admin', 'super-admin', 'super admin', 'director']);
            })
            ->pluck('id');

        foreach ($adminRoleIds as $roleId) {
            DB::table('role_has_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => now(), 'updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->where('action', 'manage_production_prices')
            ->where('subject', 'sales')
            ->pluck('id');

        DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('user_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
