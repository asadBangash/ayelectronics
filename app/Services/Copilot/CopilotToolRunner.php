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
                    'description' => 'Search curated application documentation and workflows (RAG). Use before answering how-to questions.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'query' => ['type' => 'string', 'description' => 'Search terms, e.g. initial stock, purchase, dashboard sales'],
                        ],
                        'required' => ['query'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'investigate_product_stock',
                    'description' => 'Read-only check of product quantity by name or code, with per-warehouse breakdown and likely reasons for zero stock.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'search' => ['type' => 'string', 'description' => 'Product name or code fragment'],
                            'limit' => ['type' => 'integer', 'description' => 'Max products to return', 'default' => 5],
                        ],
                        'required' => ['search'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_dashboard_metrics',
                    'description' => 'Read-only summary of sales, purchases, and returns for a date range (respects staff access scope).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'start_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                            'end_date' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'list_warehouses',
                    'description' => 'List active warehouses the user is allowed to know about.',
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
                    'description' => 'Summarize role and permission areas for the current user (no sensitive data).',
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
            'note' => $hits === [] ? 'No matching documentation found. Do not invent features—tell the user what you could not verify.' : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function investigateProductStock(User $user, array $arguments): array
    {
        if (! $this->gate->hasPermission($user, 'products-index')) {
            return ['error' => 'You do not have permission to view product stock.'];
        }

        $search = trim((string) ($arguments['search'] ?? ''));
        $limit = min(10, max(1, (int) ($arguments['limit'] ?? 5)));

        if ($search === '') {
            return ['error' => 'Provide a product name or code to search.'];
        }

        $query = Product::query()
            ->where('is_active', true)
            ->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('code', 'like', '%'.$search.'%');
            })
            ->limit($limit);

        $products = $query->get(['id', 'name', 'code', 'qty', 'is_variant', 'is_batch', 'type']);

        $warehouseScope = $this->warehouseScope($user);

        $items = [];
        foreach ($products as $product) {
            $pw = DB::table('product_warehouse')
                ->join('warehouses', 'warehouses.id', '=', 'product_warehouse.warehouse_id')
                ->where('product_warehouse.product_id', $product->id)
                ->when($warehouseScope, fn ($q) => $q->where('product_warehouse.warehouse_id', $warehouseScope))
                ->select('warehouses.name as warehouse', DB::raw('SUM(product_warehouse.qty) as qty'))
                ->groupBy('warehouses.id', 'warehouses.name')
                ->get();

            $totalPw = (float) $pw->sum('qty');
            $reasons = $this->zeroStockReasons($product, $totalPw);

            $items[] = [
                'id' => $product->id,
                'name' => $product->name,
                'code' => $product->code,
                'product_qty_field' => (float) $product->qty,
                'warehouse_total_qty' => $totalPw,
                'warehouses' => $pw->map(fn ($r) => ['name' => $r->warehouse, 'qty' => (float) $r->qty])->values()->all(),
                'flags' => [
                    'is_variant' => (bool) $product->is_variant,
                    'is_batch' => (bool) $product->is_batch,
                ],
                'likely_reasons_if_zero' => $reasons,
                'suggested_next_steps' => $this->stockNextSteps($product, $totalPw),
            ];
        }

        return [
            'search' => $search,
            'count' => count($items),
            'products' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    protected function getDashboardMetrics(User $user, array $arguments): array
    {
        if (! $this->gate->hasPermission($user, 'sales-index')) {
            return ['error' => 'You do not have permission to view sales metrics.'];
        }

        $start = isset($arguments['start_date'])
            ? Carbon::parse($arguments['start_date'])->startOfDay()
            : now()->startOfMonth();
        $end = isset($arguments['end_date'])
            ? Carbon::parse($arguments['end_date'])->endOfDay()
            : now()->endOfMonth();

        $saleQuery = Sale::query()
            ->whereNull('deleted_at')
            ->where('sale_type', '!=', 'opening balance')
            ->whereBetween('created_at', [$start, $end]);

        $purchaseQuery = Purchase::query()
            ->whereBetween('created_at', [$start, $end]);

        if ($this->scopedToOwnRecords($user)) {
            $saleQuery->where('user_id', $user->id);
            $purchaseQuery->where('user_id', $user->id);
        }

        $saleCount = (clone $saleQuery)->count();
        $salesTotal = (clone $saleQuery)->sum(DB::raw('(grand_total - shipping_cost) / exchange_rate'));
        $purchaseCount = (clone $purchaseQuery)->count();
        $purchaseTotal = (clone $purchaseQuery)->sum(DB::raw('grand_total / exchange_rate'));

        $hints = [];
        if ($saleCount === 0) {
            $hints[] = 'No sales records in this date range. Check dashboard date filter, warehouse filter, or create sales via POS / Sale module.';
        }

        return [
            'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'scoped_to_own_records' => $this->scopedToOwnRecords($user),
            'sales' => [
                'count' => $saleCount,
                'total_grand_minus_shipping' => (float) $salesTotal,
            ],
            'purchases' => [
                'count' => $purchaseCount,
                'total_grand' => (float) $purchaseTotal,
            ],
            'interpretation_hints' => $hints,
        ];
    }

    protected function listWarehouses(User $user): array
    {
        if (! $this->gate->hasPermission($user, 'products-index') && ! $this->gate->hasPermission($user, 'warehouses-index')) {
            return ['error' => 'You do not have permission to list warehouses.'];
        }

        $q = Warehouse::query()->where('is_active', true);
        $scope = $this->warehouseScope($user);
        if ($scope) {
            $q->where('id', $scope);
        }

        return [
            'warehouses' => $q->get(['id', 'name'])->map(fn ($w) => ['id' => $w->id, 'name' => $w->name])->values()->all(),
        ];
    }

    protected function userAccessSummary(User $user): array
    {
        $perms = $this->gate->permissionNames($user);
        $areas = [];
        foreach (['products', 'purchases', 'sales', 'warehouse', 'qty_adjustment', 'report'] as $prefix) {
            $areas[$prefix] = count(array_filter($perms, fn ($p) => str_starts_with($p, $prefix))) > 0;
        }

        return [
            'role_id' => $user->role_id,
            'warehouse_id' => $user->warehouse_id,
            'permission_areas' => $areas,
            'total_permissions' => count($perms),
        ];
    }

    protected function scopedToOwnRecords(User $user): bool
    {
        if ((int) $user->role_id <= 2) {
            return false;
        }

        $setting = cache()->get('general_setting');

        return $setting && $setting->staff_access === 'own';
    }

    protected function warehouseScope(User $user): ?int
    {
        if ($user->warehouse_id) {
            return (int) $user->warehouse_id;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    protected function zeroStockReasons(Product $product, float $warehouseQty): array
    {
        if ($warehouseQty > 0) {
            return ['Stock is recorded in warehouse; list quantity should reflect this total.'];
        }

        $reasons = [
            'No stock was added when the product was created (Initial Stock was not checked).',
            'Product was imported via CSV without a stock column—import sets qty to zero until a purchase or adjustment is recorded.',
            'No purchase / stock receipt has been posted for this item.',
        ];

        if ($product->is_variant) {
            $reasons[] = 'Variant products do not use Initial Stock on create; add stock via Purchase or Adjustment per variant.';
        }
        if ($product->is_batch) {
            $reasons[] = 'Batch products require batch purchases; Initial Stock is disabled on the product form.';
        }

        return $reasons;
    }

    /**
     * @return list<string>
     */
    protected function stockNextSteps(Product $product, float $qty): array
    {
        if ($qty > 0) {
            return ['If the product list still shows 0, refresh the page or check the warehouse filter on the product list.'];
        }

        if ($product->is_variant || $product->is_batch) {
            return [
                'Go to Purchase → Add Purchase, select the product (and variant/batch if prompted), enter quantity, warehouse, and save.',
            ];
        }

        return [
            'For new products: Products → Create product → check Initial Stock → enter qty per warehouse.',
            'For existing products: Purchase → Add Purchase, or Products → Add Adjustment (if you have permission).',
        ];
    }
}