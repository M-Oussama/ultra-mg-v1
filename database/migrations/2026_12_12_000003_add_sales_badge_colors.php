<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('sales_badge_color')->nullable()->after('sales_unpaid_reminder_last_sent_at');
        });

        $permissionId = DB::table('permissions')
            ->where('action', 'manage_badge_colors')
            ->where('subject', 'sales')
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'action' => 'manage_badge_colors',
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
            ->where('action', 'manage_badge_colors')
            ->where('subject', 'sales')
            ->pluck('id');

        DB::table('role_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('user_has_permissions')->whereIn('permission_id', $permissionIds)->delete();
        DB::table('permissions')->whereIn('id', $permissionIds)->delete();

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('sales_badge_color');
        });
    }
};
