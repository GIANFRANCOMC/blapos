<?php

declare(strict_types=1);

namespace App\Services\System\Catalogs\Services;

use App\Models\System\Catalogs\{Item};
use App\Services\System\Base\{BaseConfigService, CompanyReferenceDataService, MasterReferenceDataService};
use stdClass;

final class ServiceConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    protected static function getCachePrefix(): string {

        return "service";

    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        $references = CompanyReferenceDataService::forUser($userId);

        return self::data([
            "catalog_image_limit" => \App\Services\System\Organizations\Companies\CompanySettingService::catalogImageLimit(),
            "categories" => self::data([
                "records" => $references->categories(),
            ]),
            "currencies" => self::data([
                "records" => MasterReferenceDataService::currencies(),
            ]),
            "internal_code_prefixes" => self::internalCodePrefixes(),
            "statuses" => Item::getStatuses(),
        ]);

    }

}
