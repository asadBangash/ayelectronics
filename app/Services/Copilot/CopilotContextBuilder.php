<?php

namespace App\Services\Copilot;

use App\Models\User;
use Illuminate\Http\Request;

class CopilotContextBuilder
{
    public function __construct(
        protected CopilotPermissionGate $gate
    ) {}

  /**
   * @param  array<string, mixed>|null  $clientPage
   * @return array<string, mixed>
   */
    public function build(User $user, Request $request, ?array $clientPage = null): array
    {
        $routeName = $request->route()?->getName();
        $hints = config('copilot.page_hints', []);
        $pageHint = $routeName && isset($hints[$routeName]) ? $hints[$routeName] : null;

        $client = $clientPage ?? [];

        return [
            'app_name' => config('app.name'),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'role_id' => $user->role_id,
                'warehouse_id' => $user->warehouse_id,
            ],
            'permissions_count' => count($this->gate->permissionNames($user)),
            'route' => $routeName,
            'url' => $client['url'] ?? $request->header('Referer'),
            'page_title' => $client['title'] ?? null,
            'page_hint' => $pageHint,
            'server_time' => now()->toIso8601String(),
        ];
    }
}