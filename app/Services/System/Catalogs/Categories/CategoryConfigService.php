<?php

declare(strict_types=1);

namespace App\Services\System\Catalogs\Categories;

use App\Models\System\Catalogs\{Category};
use App\Services\System\Base\{BaseConfigService};
use stdClass;

final class CategoryConfigService extends BaseConfigService {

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
