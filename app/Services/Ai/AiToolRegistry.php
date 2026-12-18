<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\CmsPage;
use App\Models\Collection;
use App\Models\Customer;
use App\Models\CustomerSegment;
use App\Models\Discount;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShippingRate;
use App\Models\User;
use App\Services\Ai\Tools\AiTool;
use App\Services\Ai\Tools\GetAnalyticsOverviewTool;
use App\Services\Ai\Tools\GetAnalyticsReportTool;
use App\Services\Ai\Tools\GetCurrentDateTimeTool;
use App\Services\Ai\Tools\GetDashboardTool;
use App\Services\Ai\Tools\GetInventoryStockTool;
use App\Services\Ai\Tools\GetOrderAssignmentStatsTool;
use App\Services\Ai\Tools\GetOrderTool;
use App\Services\Ai\Tools\GetProductStockTool;
use App\Services\Ai\Tools\ListAnalyticsReportsTool;
use App\Services\Ai\Tools\ListAvailableToolsTool;
use App\Services\Ai\Tools\SearchAbandonedCheckoutsTool;
use App\Services\Ai\Tools\SearchCmsPagesTool;
use App\Services\Ai\Tools\SearchCollectionsTool;
use App\Services\Ai\Tools\SearchCustomersTool;
use App\Services\Ai\Tools\SearchDiscountsTool;
use App\Services\Ai\Tools\SearchInventoriesTool;
use App\Services\Ai\Tools\SearchOrdersTool;
use App\Services\Ai\Tools\SearchProductsTool;
use App\Services\Ai\Tools\SearchSegmentsTool;
use App\Services\Ai\Tools\SearchShippingRatesTool;
use Illuminate\Support\Facades\Gate;
use Throwable;

class AiToolRegistry
{
    /** @var array<string, AiTool> */
    private array $tools = [];

    public function __construct(
        ListAvailableToolsTool $listAvailableTools,
        GetCurrentDateTimeTool $getCurrentDateTime,
        SearchOrdersTool $searchOrders,
        GetOrderTool $getOrder,
        GetOrderAssignmentStatsTool $assignmentStats,
        SearchProductsTool $searchProducts,
        GetProductStockTool $getProductStock,
        SearchCollectionsTool $searchCollections,
        SearchCustomersTool $searchCustomers,
        SearchSegmentsTool $searchSegments,
        SearchDiscountsTool $searchDiscounts,
        SearchShippingRatesTool $searchShippingRates,
        SearchInventoriesTool $searchInventories,
        GetInventoryStockTool $getInventoryStock,
        SearchAbandonedCheckoutsTool $searchAbandonedCheckouts,
        SearchCmsPagesTool $searchCmsPages,
        GetDashboardTool $getDashboard,
        GetAnalyticsOverviewTool $getAnalyticsOverview,
        ListAnalyticsReportsTool $listAnalyticsReports,
        GetAnalyticsReportTool $getAnalyticsReport,
    ) {
        foreach ([
            $listAvailableTools,
            $getCurrentDateTime,
            $searchOrders,
            $getOrder,
            $assignmentStats,
            $searchProducts,
            $getProductStock,
            $searchCollections,
            $searchCustomers,
            $searchSegments,
            $searchDiscounts,
            $searchShippingRates,
            $searchInventories,
            $getInventoryStock,
            $searchAbandonedCheckouts,
            $searchCmsPages,
            $getDashboard,
            $getAnalyticsOverview,
            $listAnalyticsReports,
            $getAnalyticsReport,
        ] as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    public function isAllowed(string $name, User $actor): bool
    {
        if (! isset($this->tools[$name]) || ! $actor->canAccessStaffApp()) {
            return false;
        }

        return match ($name) {
            'list_available_tools', 'get_current_datetime' => true,

            'search_orders',
            'get_order',
            'get_order_assignment_stats',
            'get_dashboard',
            'get_analytics_overview',
            'list_analytics_reports',
            'get_analytics_report',
            'search_abandoned_checkouts' => Gate::forUser($actor)->allows('viewAny', Order::class),

            'search_products',
            'get_product_stock' => Gate::forUser($actor)->allows('viewAny', Product::class),

            'search_collections' => Gate::forUser($actor)->allows('viewAny', Collection::class),

            'search_customers' => Gate::forUser($actor)->allows('viewAny', Customer::class),

            'search_customer_segments' => Gate::forUser($actor)->allows('viewAny', CustomerSegment::class),

            'search_discounts' => Gate::forUser($actor)->allows('viewAny', Discount::class),
            'search_shipping_rates' => Gate::forUser($actor)->allows('viewAny', ShippingRate::class),

            'search_inventories',
            'get_inventory_stock' => Gate::forUser($actor)->allows('viewAny', Inventory::class),

            'search_cms_pages' => Gate::forUser($actor)->allows('viewAny', CmsPage::class),

            default => false,
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function openAiDefinitionsFor(User $actor): array
    {
        $definitions = [];

        foreach ($this->tools as $name => $tool) {
            if (! $this->isAllowed($name, $actor)) {
                continue;
            }

            $definitions[] = [
                'type' => 'function',
                'function' => [
                    'name' => $tool->name(),
                    'description' => $tool->description(),
                    'parameters' => $tool->parametersSchema(),
                ],
            ];
        }

        return $definitions;
    }

    /**
     * @return list<array{name: string, description: string}>
     */
    public function catalogFor(User $actor): array
    {
        $catalog = [];

        foreach ($this->tools as $name => $tool) {
            if ($name === 'list_available_tools' || ! $this->isAllowed($name, $actor)) {
                continue;
            }

            $catalog[] = [
                'name' => $tool->name(),
                'description' => $tool->description(),
            ];
        }

        return $catalog;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{ok: bool, tool: string, result: array<string, mixed>, denied?: bool}
     */
    public function execute(string $name, array $arguments, User $actor): array
    {
        $tool = $this->tools[$name] ?? null;

        if ($tool === null) {
            return [
                'ok' => false,
                'tool' => $name,
                'result' => ['error' => "Unknown tool: {$name}"],
            ];
        }

        if (! $this->isAllowed($name, $actor)) {
            return [
                'ok' => false,
                'tool' => $name,
                'denied' => true,
                'result' => ['error' => 'Forbidden: your role cannot use this tool.'],
            ];
        }

        try {
            if ($name === 'list_available_tools') {
                return [
                    'ok' => true,
                    'tool' => $name,
                    'result' => [
                        'tools' => $this->catalogFor($actor),
                        'role' => $actor->role?->value ?? (string) $actor->role,
                        'note' => 'Only tools allowed for your staff role are listed. Chat cannot mutate data.',
                    ],
                ];
            }

            return [
                'ok' => true,
                'tool' => $name,
                'result' => $tool->execute($actor, $arguments),
            ];
        } catch (Throwable $e) {
            report($e);

            return [
                'ok' => false,
                'tool' => $name,
                'result' => ['error' => 'Tool execution failed.'],
            ];
        }
    }
}
