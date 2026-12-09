<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\System\Organizations\{UserAttendanceController};
use App\Support\Routing\{LegacyRouteAliases};
use Illuminate\Http\{Request};
use Illuminate\Routing\Events\{RouteMatched};
use Illuminate\Support\Facades\{Event, Route};
use Tests\{TestCase};

final class HttpRouteConventionTest extends TestCase {

    public function test_application_urls_use_lowercase_dash_separated_static_segments(): void {

        foreach(Route::getRoutes() as $route) {
            if($route->getAction(LegacyRouteAliases::CANONICAL_NAME) || str_starts_with($route->getName() ?? "", "ignition.")) continue;

            foreach(explode("/", $route->uri()) as $segment) {
                if($segment === "" || str_starts_with($segment, "{")) continue;

                $this->assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $segment, $route->uri());
            }
        }

    }

    public function test_legacy_paths_keep_the_controller_constraints_and_canonical_permission_identity(): void {

        $routes = Route::getRoutes();
        foreach($routes as $alias) {
            $name = $alias->getAction(LegacyRouteAliases::CANONICAL_NAME);
            if($name === null) continue;

            $canonical = $routes->getByName($name);
            $this->assertNotNull($canonical, $name);
            $this->assertSame($canonical->getActionName(), $alias->getActionName(), $name);
            $this->assertSame($canonical->methods(), $alias->methods(), $name);
            $this->assertSame($canonical->getDomain(), $alias->getDomain(), $name);
            $this->assertSame($canonical->gatherMiddleware(), $alias->gatherMiddleware(), $name);
            $this->assertSame($canonical->wheres, $alias->wheres, $name);
            $this->assertSame($canonical->defaults, $alias->defaults, $name);
            $this->assertSame($canonical->bindingFields(), $alias->bindingFields(), $name);
        }

        $request = Request::create('/user_attendances/73/breaks?mode=original', 'POST');
        $matched = $routes->match($request);
        $request->setRouteResolver(static fn() => $matched);
        Event::dispatch(new RouteMatched($matched, $request));

        $this->assertSame('user_attendances.breaks.start', $request->route()->getName());
        $this->assertContains('module.permission', $matched->gatherMiddleware());
        $this->assertSame('73', $request->route('attendanceId'));
        $this->assertSame('original', $request->query('mode'));
        $this->assertSame('/user_attendances/73/breaks?mode=original', $request->getRequestUri());
        $this->assertSame('user-attendances/73/breaks', LegacyRouteAliases::canonicalPath($request));
        $routes->refreshNameLookups();
        $this->assertSame('/user-attendances/73/breaks', route('user_attendances.breaks.start', ['attendanceId' => 73], false));
        $this->assertSame('/user_attendances/73/breaks', route('legacy.user_attendances.breaks.start', ['attendanceId' => 73], false));
        $this->assertSame('/user-attendances/73/breaks', action([UserAttendanceController::class, 'startBreak'], ['attendanceId' => 73], false));

    }

}
