<?php

declare(strict_types=1);

namespace App\Services\System\Essentials;

use App\Models\System\Finance\{CashRegister};
use App\Models\System\Organizations\{Branch, User};
use App\Models\System\Warehouses\{Warehouse};
use App\Services\System\Finance\{AccountsReceivableService};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Purchases\{PurchaseService};
use App\Services\System\Sales\{SaleDeliveryService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use Illuminate\Database\{QueryException};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{Route};

final class WorkspaceOverviewService {

    private const QUEUE_ROUTES = [
        "deliveries" => "sales.deliveries.index",
        "purchase_receipts" => "purchases.receipts.index",
        "overdue_receivables" => "accounts_receivable.index",
    ];

    private const RESOURCE_ROUTES = [
        "branches.index",
        "stocks_management.stock.index",
        "cash_registers.index",
        "cash_sessions.index",
    ];

    public function __construct(
        private readonly AccountsReceivableService $receivables,
        private readonly TenantCompanyContext $companyContext
    ) {
    }

    public function forUser(User $user): array {

        if(!$user->role_id) {

            return ["pending" => [], "resources" => []];

        }

        $routes = CompanySectionService::getSections((int) $user->role_id)
            ->flatMap(fn($section) => $section->subSections)
            ->where("status", "active")
            ->whereIn("dom_route", [...array_values(self::QUEUE_ROUTES), ...self::RESOURCE_ROUTES])
            ->pluck("dom_route")
            ->filter(fn(string $route) => Route::has($route) && RolePermissionService::canAccessRoute($user, $route))
            ->flip();

        return [
            "pending" => $this->pending($user, $routes->all()),
            "resources" => $this->resources($user, $routes->all()),
        ];

    }

    private function pending(User $user, array $routes): array {

        $userId = (int) $user->id;
        $queues = [
            "deliveries" => [
                "label" => "Entregas por completar",
                "description" => "Revisa las ventas que tienen productos por entregar.",
                "icon" => "fa-solid fa-truck-fast",
                "action" => "Ver entregas",
                "check" => fn() => SaleDeliveryService::hasPendingForUser($user),
            ],
            "purchase_receipts" => [
                "label" => "Compras por recibir",
                "description" => "Consulta la mercadería que aún debe ingresar.",
                "icon" => "fa-solid fa-box-open",
                "action" => "Ver ingresos",
                "check" => fn() => PurchaseService::getFilteredQuery(["status" => "pending_receipt"], $userId)->exists(),
            ],
            "overdue_receivables" => [
                "label" => "Cuotas vencidas",
                "description" => "Consulta las cuentas con cuotas pendientes fuera de fecha.",
                "icon" => "fa-solid fa-wallet",
                "action" => "Ver cuentas",
                "parameters" => ["status" => "overdue"],
                "check" => fn() => $this->receivables->hasOverdueForUser($userId),
            ],
        ];

        $rows = [];

        foreach($queues as $key => $queue) {

            $route = self::QUEUE_ROUTES[$key];

            if(!isset($routes[$route])) {

                continue;

            }

            try {

                $state = ($queue["check"])() ? "pending" : "clear";

            }catch(QueryException $exception) {

                report($exception);
                $state = "unavailable";

            }

            $rows[] = [
                "key" => $key,
                "label" => $queue["label"],
                "description" => $queue["description"],
                "icon" => $queue["icon"],
                "url" => route($route, $queue["parameters"] ?? []),
                "action" => $queue["action"],
                "state" => $state,
            ];

        }

        usort($rows, fn(array $left, array $right) => ($right["state"] === "pending") <=> ($left["state"] === "pending"));

        return $rows;

    }

    private function resources(User $user, array $routes): array {

        $cashRoute = isset($routes["cash_registers.index"]) ? "cash_registers.index" : "cash_sessions.index";
        $resources = [
            "branches" => [
                "label" => "Sucursales",
                "icon" => "fa-solid fa-building",
                "route" => "branches.index",
                "action" => "Ver sucursales",
                "scope" => AccessScopeService::BRANCH,
                "model" => Branch::class,
            ],
            "warehouses" => [
                "label" => "Almacenes",
                "icon" => "fa-solid fa-warehouse",
                "route" => "stocks_management.stock.index",
                "action" => "Ver stock",
                "scope" => AccessScopeService::WAREHOUSE,
                "model" => Warehouse::class,
            ],
            "cash_registers" => [
                "label" => "Cajas",
                "icon" => "fa-solid fa-cash-register",
                "route" => $cashRoute,
                "action" => $cashRoute === "cash_registers.index" ? "Ver cajas" : "Ver aperturas",
                "scope" => AccessScopeService::CASH_REGISTER,
                "model" => CashRegister::class,
            ],
        ];

        $groups = [];

        foreach($resources as $key => $resource) {

            $route = $resource["route"];

            if(!isset($routes[$route])) {

                continue;

            }

            try {

                $items = $this->resourceItems($user, $resource["scope"], $resource["model"]::query());

            }catch(QueryException $exception) {

                report($exception);

                continue;

            }

            if($items !== []) {

                $groups[] = [
                    "key" => $key,
                    "label" => $resource["label"],
                    "icon" => $resource["icon"],
                    "items" => $items,
                    "url" => route($route),
                    "action" => $resource["action"],
                ];

            }

        }

        return $groups;

    }

    private function resourceItems(User $user, string $scope, Builder $query): array {

        $company = $this->companyContext->get();
        $withBranch = $scope !== AccessScopeService::BRANCH;

        if($withBranch) {

            $query->with("branch:id,name")
                ->whereHas("branch", fn(Builder $branch) => $branch->where("status", "active")
                    ->whereBelongsTo($company, "company"));

        }else {

            $query->whereBelongsTo($company, "company");

        }

        return AccessScopeService::applyToQuery($query, $user, $scope)
            ->where("status", "active")
            ->orderBy("name")
            ->orderBy("id")
            ->limit(2)
            ->get($withBranch ? ["id", "name", "branch_id"] : ["id", "name"])
            ->map(function($record) use ($withBranch) {

                $item = ["id" => (int) $record->id, "name" => $record->name];

                if($withBranch && $record->branch?->name) {

                    $item["context"] = $record->branch->name;

                }

                return $item;

            })
            ->all();

    }

}

