<?php

namespace App\Services\Copilot;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CopilotToolRunner
{
    public function __construct(
        protected CopilotPermissionGate $gate,
        protected CopilotKnowledgeService $knowledge
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'search_system_knowledge',
                    'description' => 'Search curated Stocky Next documentation and workflows (RAG).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => ['type' => 'string'],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'investigate_product_stock',
                    'description' => 'Read-only product stock by name/code with warehouse breakdown (qte).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'search' => ['type' => 'string'],
                            'limit' => ['type' => 'integer'],
                        ],
                        'required' => ['search'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_dashboard_metrics',
                    'description' => 'Sales and purchase totals for a date range (sale date field).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'start_date' => ['type' => 'string'],
                            'end_date' => ['type' => 'string'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'list_warehouses',
                    'description' => 'List warehouses visible to the user.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => (object) [],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_user_access_summary',
                    'description' => 'Permission areas for current user.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => (object) [],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function run(User $user, string $name, array $arguments, ?array $pageContext = null): array
    {
        return match ($name) {
            'search_system_knowledge' => $this->searchKnowledge($arguments, $pageContext),
            'investigate_product_stock' => $this->investigateProductStock($user, $arguments),
            'get_dashboard_metrics' => $this->getDashboardMetrics($user, $arguments),
            'list_warehouses' => $this->listWarehouses($user),
            'get_user_access_summary' => $this->userAccessSummary($user),
            default => ['error' => 'Unknown tool'],
        };
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function searchKnowledge(array $arguments, ?array $pageContext): array
    {
        $query = (string) ($arguments['query'] ?? '');
        $hits = $this->knowledge->search($query, $pageContext, 6);

        return [
            'results' => $hits,
            'note' => $hits === [] ? 'No matching documentation. Do not invent UI paths.' : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function investigateProductStock(User $user, array $arguments): array
    {
        if (! $this->gate->hasPermission($user, 'products_view')) {
            return ['error' => 'You do not have permission to view products.'];
        }

        $search = trim((string) ($arguments['search'] ?? ''));
        $limit = min(10, max(1, (int) ($arguments['limit'] ?? 5)));

        if ($search === '') {
            return ['error' => 'Provide a product name or code.'];
        }

        $products = Product::query()
            ->whereNull('deleted_at')
            ->where('is_active', 1)
            ->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('code', 'like', '%'.$search.'%');
            })
            ->limit($limit)
            ->get(['id', 'name', 'code', 'is_variant', 'type']);

        $warehouseIds = $this->allowedWarehouseIds($user);

        $items = [];
        foreach ($products as $product) {
            $pw = DB::table('product_warehouse')
                ->join('warehouses', 'warehouses.id', '=', 'product_warehouse.warehouse_id')
                ->where('product_warehouse.product_id', $product->id)
                ->whereNull('product_warehouse.deleted_at')
                ->whereNull('warehouses.deleted_at')
                ->when($warehouseIds !== null, fn ($q) => $q->whereIn('product_warehouse.warehouse_id', $warehouseIds))
                ->select('warehouses.name as warehouse', DB::raw('SUM(product_warehouse.qte) as qty'))
                ->groupBy('warehouses.id', 'warehouses.name')
                ->get();

            $total = (float) $pw->sum('qty');

            $items[] = [
                'id' => $product->id,
                'name' => $product->name,
                'code' => $product->code,
                'warehouse_total_qty' => $total,
                'warehouses' => $pw->map(fn ($r) => ['name' => $r->warehouse, 'qty' => (float) $r->qty])->values()->all(),
                'likely_reasons_if_zero' => $this->zeroStockReasons($total),
                'suggested_next_steps' => $this->stockNextSteps($total),
            ];
        }

        return ['search' => $search, 'count' => count($items), 'products' => $items];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function getDashboardMetrics(User $user, array $arguments): array
    {
        if (! $this->gate->hasPermission($user, 'Sales_view')) {
            return ['error' => 'You do not have permission to view sales.'];
        }

        $start = isset($arguments['start_date'])
            ? Carbon::parse($arguments['start_date'])->startOfDay()
            : now()->startOfMonth();
        $end = isset($arguments['end_date'])
            ? Carbon::parse($arguments['end_date'])->endOfDay()
            : now()->endOfMonth();

        $saleQuery = Sale::query()
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()]);

        $purchaseQuery = Purchase::query()
            ->whereNull('deleted_at')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()]);

        if ($this->scopedToOwnRecords($user)) {
            $saleQuery->where('user_id', $user->id);
            $purchaseQuery->where('user_id', $user->id);
        }

        $warehouseIds = $this->allowedWarehouseIds($user);
        if ($warehouseIds !== null) {
            $saleQuery->whereIn('warehouse_id', $warehouseIds);
            $purchaseQuery->whereIn('warehouse_id', $warehouseIds);
        }

        $saleCount = (clone $saleQuery)->count();
        $salesTotal = (clone $saleQuery)->sum(DB::raw('GrandTotal / COALESCE(NULLIF(exchange_rate, 0), 1)'));
        $purchaseCount = (clone $purchaseQuery)->count();
        $purchaseTotal = (clone $purchaseQuery)->sum(DB::raw('GrandTotal / COALESCE(NULLIF(exchange_rate, 0), 1)'));

        $hints = [];
        if ($saleCount === 0) {
            $hints[] = 'No sales in this date range. Check the dashboard date filter and warehouse filter.';
        }

        return [
            'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'scoped_to_own_records' => $this->scopedToOwnRecords($user),
            'sales' => ['count' => $saleCount, 'total_grand' => (float) $salesTotal],
            'purchases' => ['count' => $purchaseCount, 'total_grand' => (float) $purchaseTotal],
            'interpretation_hints' => $hints,
        ];
    }

    protected function listWarehouses(User $user): array
    {
        if (! $this->gate->hasPermission($user, 'products_view') && ! $this->gate->hasPermission($user, 'warehouse')) {
            return ['error' => 'You do not have permission to list warehouses.'];
        }

        $q = Warehouse::query()->whereNull('deleted_at');
        $ids = $this->allowedWarehouseIds($user);
        if ($ids !== null) {
            $q->whereIn('id', $ids);
        }

        return [
            'warehouses' => $q->get(['id', 'name'])->map(fn ($w) => ['id' => $w->id, 'name' => $w->name])->values()->all(),
        ];
    }

    protected function userAccessSummary(User $user): array
    {
        $perms = $this->gate->permissionNames($user);
        $areas = [];
        foreach (['products_', 'Sales_', 'Purchases_', 'warehouse', 'Reports_'] as $prefix) {
            $areas[$prefix] = count(array_filter($perms, fn ($p) => str_starts_with($p, $prefix))) > 0;
        }

        return [
            'role' => $user->roles()->first()?->name,
            'total_permissions' => count($perms),
            'permission_areas' => $areas,
        ];
    }

    /** @return list<int>|null null = all warehouses */
    protected function allowedWarehouseIds(User $user): ?array
    {
        if ($user->is_all_warehouses) {
            return null;
        }

        return $user->assignedWarehouses()->pluck('warehouse_id')->all();
    }

    protected function scopedToOwnRecords(User $user): bool
    {
        return ! $user->is_all_warehouses && (bool) $user->record_view;
    }

    /**
     * @return list<string>
     */
    protected function zeroStockReasons(float $qty): array
    {
        if ($qty > 0) {
            return ['Stock is recorded in product_warehouse (qte).'];
        }

        return [
            'No opening stock was imported (Products → Opening Stock import).',
            'No purchase has been received for this product.',
            'Stock adjustment may not have been posted yet.',
        ];
    }

    /**
     * @return list<string>
     */
    protected function stockNextSteps(float $qty): array
    {
        if ($qty > 0) {
            return ['If the list still shows 0, check warehouse filter on the product list.'];
        }

        return [
            'Products → Add Product (when creating, set initial quantity if prompted).',
            'Products → Opening Stock import for bulk opening quantities.',
            'Purchases → Add Purchase to receive stock from a supplier.',
            'Inventory → Stock adjustment (if you have permission).',
        ];
    }
}