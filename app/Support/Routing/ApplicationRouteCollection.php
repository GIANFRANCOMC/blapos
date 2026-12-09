<?php

declare(strict_types=1);

namespace App\Support\Routing;

use Illuminate\Routing\{RouteCollection};

final class ApplicationRouteCollection extends RouteCollection {

    protected function addToActionList($action, $route) {

        if(!isset($action[LegacyRouteAliases::CANONICAL_NAME])) parent::addToActionList($action, $route);

    }

    public function refreshNameLookups() {

        $this->nameList = [];
        foreach($this->getRoutes() as $route) {
            $canonicalName = $route->getAction(LegacyRouteAliases::CANONICAL_NAME);
            $name = $canonicalName === null ? $route->getName() : "legacy.".$canonicalName;
            if($name !== null) $this->nameList[$name] = $route;
        }

    }

}
