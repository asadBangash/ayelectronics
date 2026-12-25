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

        return $user->roles()->exists();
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