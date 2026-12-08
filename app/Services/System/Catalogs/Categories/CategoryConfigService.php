<?php

declare(strict_types=1);

namespace App\Services\System\Catalogs\Categories;

use App\Http\Requests\System\Catalogs\{ImportCatalogReferencesRequest};
use App\Http\Requests\System\Catalogs\References\{CatalogReferenceValidation};
use App\Http\Requests\System\Concerns\{CatalogImageValidation};
use App\Models\System\Catalogs\{Category};
use App\Services\System\Base\{BaseConfigService};
use stdClass;

final class CategoryConfigService extends BaseConfigService {

    public static function getInitParams(string $page, int $userId): stdClass {
        $params = clone parent::getInitParams($page, $userId);
        $params->config = clone $params->config;
        $params->config->catalog_image_validation = CatalogImageValidation::forClient();
        $params->config->import_validation = ImportCatalogReferencesRequest::forClient();
        $params->config->validation = CatalogReferenceValidation::forClient("category");
        return $params;
    }

    protected static function getCachePrefix(): string {

        return "category:catalog-images:v1";

    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        return self::data([
            "catalog_image_limit" => \App\Services\System\Organizations\Companies\CompanySettingService::catalogImageLimit(),
            "internal_code_prefixes" => self::internalCodePrefixes(),
            "statuses" => Category::getStatuses(),
        ]);

    }

}
