<?php

declare(strict_types=1);

namespace App\Services\System\Sales;

use App\Http\Requests\System\Customers\Customers\{CustomerValidationDefinition};

use App\Models\System\Catalogs\{Category, Item};
use App\Models\System\Customers\{Customer};
use App\Models\System\Finance\{CashSession};
use App\Models\System\Sales\{QuotationHeader, SaleHeader};
use App\Services\System\Base\{BaseConfigService, CompanyReferenceDataService, MasterReferenceDataService};
use App\Services\System\Customers\Customers\{CustomerBirthdatePolicy};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use stdClass;

final class SaleConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    /** Refresh the quick customer's calendar policy outside the catalog cache. */
    public static function getInitParams(string $page, int $userId): stdClass {

        $params = clone parent::getInitParams($page, $userId);
        if(isset($params->config->customers)) {

            $params->config = clone $params->config;
            $params->config->customers = clone $params->config->customers;
            $params->config->customers->customerBirthdatePolicy = CustomerBirthdatePolicy::current();
            $params->config->customers->validation = CustomerValidationDefinition::forClient($params->config->customers->customerBirthdatePolicy);

        }

        return $params;

    }

    protected static function getCachePrefix(): string {

        return "sale";

    }

    protected static function cachePages(): array {

        return ["main", "pos", "list", "deliveries"];

    }

    public static function cacheKey(string $page = "main", ?int $userId = null): string {
        $key = parent::cacheKey($page, $userId);

        return strtolower(trim($page)) === "pos" ? $key.":paged-catalog:v2" : $key;
    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        $references = CompanyReferenceDataService::forUser($userId);

        if($page === "list" || $page === "deliveries") {

            return self::data([
                "branches" => self::data([
                    "records" => $references->branchesWithSeries(),
                ]),
                "warehouses" => self::data([
                    "records" => $references->stockWarehouses(),
                ]),
                "salesHeader" => self::data([
                    "statuses" => SaleHeader::getStatuses(),
                ]),
                "saleDeliveries" => self::data([
                    "statuses" => \App\Models\System\Sales\SaleDelivery::getStatuses(),
                ]),
            ]);

        }

        $cashSessions = CashSession::query()
            ->with(["register", "branch"])
            ->where("status", "open");

        $cashRegisterIds = $references->allowedCashRegisterIds();

        if($cashRegisterIds !== null) {

            $cashSessions->whereIn("cash_register_id", $cashRegisterIds);

        }

        $isPos = $page === "pos";

        return self::data([
            "branches" => self::data([
                "records" => $references->branchesWithSeries(),
            ]),
            "warehouses" => self::data([
                "records" => $references->stockWarehouses(),
            ]),
            "currencies" => self::data([
                "records" => MasterReferenceDataService::currencies(),
            ]),
            "customers" => self::data([
                "records" => Customer::query()
                    ->where("status", "active")
                    ->where("document_number", "999999999")
                    ->with("identityDocumentType")
                    ->limit(1)
                    ->get(),
                "identityDocumentTypes" => MasterReferenceDataService::customerIdentityDocuments(),
                "genders" => Customer::getGenders(),
                "statuses" => Customer::getStatuses(),
            ]),
            "items" => self::data([
                "durationTypes" => Item::getDurationTypes(),
                "records" => [],
                "total" => $isPos ? Item::query()->availableForSale()->count() : 0,
            ]),
            "categories" => self::data([
                "records" => $isPos
                    ? Category::query()->active()
                        ->withCount(["items as sale_items_count" => fn($categories) => $categories->whereHas(
                            "item",
                            fn($items) => $items->availableForSale()
                        )])
                        ->orderBy("name")
                        ->get()
                    : $references->categories(),
            ]),
            "taxes" => self::data([
                "records" => $references->taxesFor("sale"),
            ]),
            "paymentMethods" => self::data([
                "records" => $references->paymentMethodsFor("sale"),
            ]),
            "saleDeliveryMethods" => self::data([
                "records" => $references->saleDeliveryMethods(),
            ]),
            "users" => self::data([
                "records" => $references->users(),
                "current_id" => $userId,
            ]),
            "cashSessions" => self::data([
                "records" => $cashSessions->latest("opened_at")->get(),
            ]),
            "quotations" => self::data([
                "records" => $isPos ? [] : QuotationHeader::query()
                    ->whereIn("status", ["draft", "sent", "accepted"])
                    ->with("holder:id,name,document_number")
                    ->latest("id")
                    ->limit(100)
                    ->get(["id", "reference", "holder_id", "issue_date", "valid_until", "total", "status"]),
            ]),
            "salesHeader" => self::data([
                "statuses" => SaleHeader::getStatuses(),
                "deliveryStatuses" => collect(SaleHeader::getDeliveryStatuses())
                    ->whereIn("code", ["pending", "delivered"])
                    ->values(),
                "paymentModalities" => SaleHeader::getPaymentModalities(),
                "defaultPaymentModality" => CompanySettingService::value(
                    CompanySettingService::SALES,
                    "default_payment_modality",
                    "paid_now"
                ),
                "installmentExtraPercentage" => (float) CompanySettingService::value(
                    CompanySettingService::SALES,
                    "installment_extra_percentage",
                    0
                ),
            ]),
        ]);

    }

}
