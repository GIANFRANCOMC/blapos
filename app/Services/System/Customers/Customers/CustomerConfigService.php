<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Http\Requests\System\Customers\Customers\{CustomerValidationDefinition};

use App\Models\System\Customers\{Customer};
use App\Services\System\Base\{BaseConfigService, CompanyReferenceDataService, MasterReferenceDataService};
use stdClass;

final class CustomerConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    /** Calendar limits are live; the cached catalogs must not freeze yesterday's cutoff. */
    public static function getInitParams(string $page, int $userId): stdClass {

        $params = clone parent::getInitParams($page, $userId);
        $params->config = clone $params->config;
        $params->config->customerBirthdatePolicy = CustomerBirthdatePolicy::current();
        $params->config->validation = CustomerValidationDefinition::forClient($params->config->customerBirthdatePolicy);

        return $params;

    }

    protected static function getCachePrefix(): string {

        return "customer";

    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        return self::data([
            "biometricDevices" => self::data([
                "records" => [],
            ]),
            "identityDocumentTypes" => self::data([
                "records" => MasterReferenceDataService::customerIdentityDocuments()
                    ->map(fn($document) => $document->only(["id", "code", "name", "min_length", "max_length", "is_searchable"]))->values()->all(),
            ]),
            "genders" => Customer::getGenders(),
            "statuses" => Customer::getStatuses(),
        ]);

    }

    /** Permission-dependent device options are resolved live, only while registration is available. */
    public static function biometricDeviceOptions(int $userId): array {

        return CompanyReferenceDataService::forUser($userId)->biometricDevices(["id", "name", "branch_id", "ip_address"], ["branch:id,name"])
            ->map(fn($device) => $device->only(["id", "name", "branch_id", "ip_address"]) + ["branch" => $device->branch?->only(["id", "name"])])->values()->all();

    }

}
