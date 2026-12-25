<?php

namespace App\Services\Copilot;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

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
        $vueRoute = isset($client['vue_route']) ? (string) $client['vue_route'] : null;
        if ($vueRoute) {
            foreach (config('copilot.vue_page_hints', []) as $prefix => $hint) {
                if (Str::startsWith($vueRoute, $prefix)) {
                    $pageHint = $hint;
                    break;
                }
            }
        }

        $displayName = trim(($user->firstname ?? '').' '.($user->lastname ?? '')) ?: ($user->username ?? '');

        return [
            'app_name' => config('app.name'),
            'admin_shell' => 'stocky-next-vue',
            'user' => [
                'id' => $user->id,
                'name' => $displayName,
                'username' => $user->username,
            ],
            'permissions_count' => count($this->gate->permissionNames($user)),
            'route' => $routeName,
            'vue_route' => $vueRoute,
            'url' => $client['url'] ?? $request->header('Referer'),
            'page_title' => $client['title'] ?? null,
            'page_hint' => $pageHint,
            'server_time' => now()->toIso8601String(),
        ];
    }
}