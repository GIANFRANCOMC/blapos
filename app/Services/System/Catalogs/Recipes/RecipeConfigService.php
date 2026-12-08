<?php

declare(strict_types=1);

namespace App\Services\System\Catalogs\Recipes;

use App\Http\Requests\System\Catalogs\Recipes\{RecipeValidationDefinition};
use App\Http\Requests\System\Concerns\{CatalogImageValidation};
use App\Models\System\Catalogs\{RecipeDish};
use App\Services\System\Base\{BaseConfigService, MasterReferenceDataService};
use stdClass;

final class RecipeConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    public static function getInitParams(string $page, int $userId): stdClass {
        $params = clone parent::getInitParams($page, $userId);
        $params->config = clone $params->config;
        $params->config->validation = RecipeValidationDefinition::forClient();
        $params->config->catalog_image_validation = CatalogImageValidation::forClient();
        return $params;
    }

    protected static function getCachePrefix(): string {

        return "recipe:remote-options:v1";

    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        return self::data([
            "catalog_image_limit" => \App\Services\System\Organizations\Companies\CompanySettingService::catalogImageLimit(),
            "items" => self::data([
                "records" => [],
            ]),
            "ingredients" => self::data([
                "records" => [],
            ]),
            "currencies" => self::data([
                "records" => MasterReferenceDataService::currencies(),
            ]),
            "internal_code_prefixes" => self::internalCodePrefixes(),
            "statuses" => RecipeDish::getStatuses(),
        ]);

    }

}
