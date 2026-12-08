<?php

declare(strict_types=1);

namespace App\Services\System\Catalogs\Services;

use App\Http\Requests\System\Catalogs\{CatalogImportValidation, ProductServiceValidation};
use App\Http\Requests\System\Catalogs\References\{CatalogReferenceValidation};
use App\Http\Requests\System\Concerns\{CatalogImageValidation};
use App\Models\System\Catalogs\{Item};
use App\Services\System\Base\{BaseConfigService, CompanyReferenceDataService, MasterReferenceDataService};
use stdClass;

final class ServiceConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    public static function getInitParams(string $page, int $userId): stdClass {
        $params = clone parent::getInitParams($page, $userId);
        $params->config = clone $params->config;
        $params->config->validation = ProductServiceValidation::forClient(ProductServiceValidation::serviceFields());
        $params->config->reference_validation = CatalogReferenceValidation::forQuickCreate();
        $params->config->catalog_image_validation = CatalogImageValidation::forClient();
        $params->config->import_validation = CatalogImportValidation::forClient();
        return $params;
    }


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
