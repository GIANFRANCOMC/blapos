<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\System\Base\{InitParamsCacheInvalidationService};
use App\Services\System\Catalogs\Brands\{BrandConfigService};
use App\Services\System\Catalogs\Categories\{CategoryConfigService};
use App\Services\System\Catalogs\Products\{ProductConfigService};
use App\Services\System\Catalogs\Services\{ServiceConfigService};
use App\Services\System\Catalogs\Subscriptions\{SubscriptionConfigService};
use App\Services\System\Customers\Tracking\{TrackingAttendanceConfigService, TrackingSubscriptionConfigService};
use App\Services\System\Devices\BiometricDevices\{BiometricDeviceConfigService};
use App\Services\System\Finance\{CashRegisterConfigService};
use App\Services\System\Organizations\Branches\{BranchConfigService};
use App\Services\System\Organizations\Roles\{RoleConfigService};
use App\Services\System\Organizations\Users\{UserConfigService};
use App\Services\System\Sales\{SaleConfigService};
use App\Services\System\Warehouses\StockManagement\{StockManagementConfigService};
use Illuminate\Support\Facades\{Cache};
use InvalidArgumentException;
use Tests\{TestCase};

class InitParamsCacheInvalidationServiceTest extends TestCase {

    public function test_category_changes_clear_all_dependent_config_caches(): void {

        $scopeSeed = 91;
        $keys = [
            CategoryConfigService::cacheKey(),
            ProductConfigService::cacheKey("main", $this->userId($scopeSeed)),
            ServiceConfigService::cacheKey("main", $this->userId($scopeSeed)),
            SubscriptionConfigService::cacheKey("main", $this->userId($scopeSeed)),
        ];

        $this->seedCache($keys, $scopeSeed);

        InitParamsCacheInvalidationService::invalidate(
            InitParamsCacheInvalidationService::CATEGORIES
        );

        $this->assertCacheKeysWereForgotten($keys);

    }

    public function test_brand_changes_clear_brand_and_product_config_caches(): void {

        $scopeSeed = 90;
        $keys = [
            BrandConfigService::cacheKey(),
            ProductConfigService::cacheKey("main", $this->userId($scopeSeed)),
        ];

        $this->seedCache($keys, $scopeSeed);

        InitParamsCacheInvalidationService::invalidate(
            InitParamsCacheInvalidationService::BRANDS
        );

        $this->assertCacheKeysWereForgotten($keys);

    }

    public function test_item_changes_clear_sale_pages_and_catalog_config_caches(): void {

        $scopeSeed = 92;
        $posKey = SaleConfigService::cacheKey("pos", $this->userId($scopeSeed));
        $this->assertStringEndsWith(":init_params:sale:page:pos:user:".$this->userId($scopeSeed), $posKey);
        $keys = [
            ProductConfigService::cacheKey("main", $this->userId($scopeSeed)),
            ServiceConfigService::cacheKey("main", $this->userId($scopeSeed)),
            SubscriptionConfigService::cacheKey("main", $this->userId($scopeSeed)),
            SaleConfigService::cacheKey("list", $this->userId($scopeSeed)),
            SaleConfigService::cacheKey("main", $this->userId($scopeSeed)),
            $posKey,
            SaleConfigService::cacheKey("deliveries", $this->userId($scopeSeed)),
        ];

        $this->seedCache($keys, $scopeSeed);

        InitParamsCacheInvalidationService::invalidate(
            InitParamsCacheInvalidationService::ITEMS
        );

        $this->assertCacheKeysWereForgotten($keys);

    }

    public function test_branch_changes_clear_product_warehouse_options_and_other_dependents(): void {

        $scopeSeed = 93;
        $keys = [
            BranchConfigService::cacheKey(),
            ProductConfigService::cacheKey("main", $this->userId($scopeSeed)),
            SaleConfigService::cacheKey("main", $this->userId($scopeSeed)),
            SaleConfigService::cacheKey("list", $this->userId($scopeSeed)),
            TrackingAttendanceConfigService::cacheKey("main", $this->userId($scopeSeed)),
            TrackingSubscriptionConfigService::cacheKey("main", $this->userId($scopeSeed)),
            BiometricDeviceConfigService::cacheKey("main", $this->userId($scopeSeed)),
            StockManagementConfigService::cacheKey("main", $this->userId($scopeSeed)),
            RoleConfigService::cacheKey("main", $this->userId($scopeSeed)),
        ];

        $this->seedCache($keys, $scopeSeed);

        InitParamsCacheInvalidationService::invalidate(
            InitParamsCacheInvalidationService::BRANCHES
        );

        $this->assertCacheKeysWereForgotten($keys);

    }

    public function test_unknown_resource_is_rejected(): void {

        $this->expectException(InvalidArgumentException::class);

        InitParamsCacheInvalidationService::invalidate("unknown");

    }

    public function test_cash_register_changes_refresh_operational_catalogs_without_invalidating_branch_or_profile_configuration(): void {
        $keys = [];
        $unrelatedKeys = [BranchConfigService::cacheKey()];
        foreach([95, 96] as $scopeSeed) {
            $actorKeys = [];
            foreach([CashRegisterConfigService::class, SaleConfigService::class, UserConfigService::class] as $service) $actorKeys[] = $service::cacheKey("main", $this->userId($scopeSeed));
            $this->seedCache($actorKeys, $scopeSeed);
            array_push($keys, ...$actorKeys);
            $unrelatedKeys[] = RoleConfigService::cacheKey("main", $this->userId($scopeSeed));
        }
        foreach($unrelatedKeys as $key) Cache::put($key, "cached-reference", 3600);
        InitParamsCacheInvalidationService::invalidate(InitParamsCacheInvalidationService::CASH_REGISTERS);
        $this->assertCacheKeysWereForgotten($keys);
        foreach($unrelatedKeys as $key) {
            $this->assertSame("cached-reference", Cache::get($key));
            Cache::forget($key);
        }
    }

    public function test_all_registered_resources_can_be_invalidated(): void {

        ProductConfigService::registerUserCacheScope($this->userId(94));

        $resources = [
            InitParamsCacheInvalidationService::BIOMETRIC_DEVICES,
            InitParamsCacheInvalidationService::BRANCHES,
            InitParamsCacheInvalidationService::BRANDS,
            InitParamsCacheInvalidationService::CATEGORIES,
            InitParamsCacheInvalidationService::CUSTOMERS,
            InitParamsCacheInvalidationService::ITEMS,
            InitParamsCacheInvalidationService::USERS,
        ];

        foreach($resources as $resource) {

            InitParamsCacheInvalidationService::invalidate($resource);

        }

        $this->addToAssertionCount(count($resources));

    }

    private function seedCache(array $keys, int $scopeSeed): void {

        ProductConfigService::registerUserCacheScope($this->userId($scopeSeed));

        foreach($keys as $key) {

            Cache::put($key, "cached", 3600);

        }

    }

    private function userId(int $scopeSeed): int {

        return $scopeSeed * 10;

    }

    private function assertCacheKeysWereForgotten(array $keys): void {

        foreach($keys as $key) {

            $this->assertFalse(Cache::has($key), "Cache key {$key} was not invalidated.");

        }

    }

}
