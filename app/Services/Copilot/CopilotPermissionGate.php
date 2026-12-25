<?php

namespace App\Services\Copilot;

use App\Models\Role;
use App\Models\User;

class CopilotPermissionGate
{
    public function userCanAccessCopilot(?User $user): bool
    {
        if (! $user || ! config('copilot.enabled')) {
            return false;
        }

        if (! $user->statut) {
            return false;
        }

        if ($user->roles()->exists()) {
            return true;
        }

        // Many Stocky installs only set role_id (legacy) without a pivot row.
        return (int) ($user->role_id ?? 0) > 0;
    }

    public function hasPermission(User $user, string $permission): bool
    {
        $role = $user->roles()->with('permissions')->first();
        if (! $role) {
            return false;
        }

        return $role->inRole($permission);
    }

    /**
     * @return list<string>
     */
    public function permissionNames(User $user): array
    {
        $role = $user->roles()->with('permissions')->first();
        if (! $role) {
            return [];
        }

        return $role->permissions->pluck('name')->all();
    }
}