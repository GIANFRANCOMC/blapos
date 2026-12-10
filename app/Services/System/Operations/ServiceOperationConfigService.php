<?php

declare(strict_types=1);

namespace App\Services\System\Operations;

use App\Services\System\Base\{BaseConfigService, CompanyReferenceDataService};
use stdClass;

final class ServiceOperationConfigService extends BaseConfigService {

    protected const USER_SCOPED_CACHE = true;

    /** The reference cache must never retain the actor's mutable action capabilities. */
    public static function getInitParams(string $page, int $userId): stdClass {
        $params = clone parent::getInitParams($page, $userId);
        $params->config = clone $params->config;
        $params->config->actions = ServiceOperationActions::forActor($userId);

        return $params;
    }

    protected static function getCachePrefix(): string {

        return "service_operations:v2";

    }

    protected static function cachePages(): array {

        return ["restaurant", "services"];

    }

    protected static function buildConfig(string $page, ?int $userId = null): stdClass {

        $references = CompanyReferenceDataService::forUser($userId);

        return self::data([
            "page" => $page,
            "branches" => $references->activeBranches(),
            "users" => $references->userOptions(),
            "customers" => [],
            "items" => [],
            "stationTypes" => ServiceOperationService::stationTypes(),
            "stationColors" => ServiceOperationService::stationColors(),
            "stationColorOptions" => ServiceOperationService::stationColorOptions(),
            "stationMaterials" => ServiceOperationService::stationMaterials(),
            "stationShapes" => ServiceOperationService::stationShapes(),
            "sessionTypes" => ServiceOperationService::sessionTypes(),
            "sessionStatuses" => ServiceOperationService::sessionStatuses(),
        ]);

    }

}
