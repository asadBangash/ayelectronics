<?php

namespace App\Services\Copilot;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class CopilotPermissionGate
{
    public function userCanAccessCopilot(?User $user): bool
    {
        if (! $user || ! config('copilot.enabled')) {
            return false;
        }

        if (in_array((int) $user->role_id, config('copilot.blocked_role_ids', []), true)) {
            return false;
        }

        return true;
    }

    public function hasPermission(User $user, string $permission): bool
    {
        $role = Role::find($user->role_id);
        if (! $role) {
            return false;
        }

        return $role->hasPermissionTo($permission);
    }

    /**
     * @return list<string>
     */
    public function permissionNames(User $user): array
    {
        return Cache::remember(
            'copilot_permissions_'.$user->role_id,
            3600,
            function () use ($user) {
                return DB::table('permissions')
                    ->join('role_has_permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
                    ->where('role_id', $user->role_id)
                    ->pluck('permissions.name')
                    ->all();
            }
        );
    }
}