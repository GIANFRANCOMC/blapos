<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\System\Organizations\{UserController};
use Illuminate\Http\{Request};
use Illuminate\Support\Facades\{Route};
use Tests\{TestCase};

final class HttpRouteConventionTest extends TestCase {

    public function test_application_urls_use_lowercase_dash_separated_static_segments(): void {

        foreach(Route::getRoutes() as $route) {
            if(str_starts_with($route->getName() ?? "", "ignition.")) continue;

            foreach(explode("/", $route->uri()) as $segment) {
                if($segment === "" || str_starts_with($segment, "{")) continue;

                $this->assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $segment, $route->uri());
            }
        }

    }

    public function test_user_authentication_events_route_and_controller_action_generate_the_same_protected_url(): void {
        $parameters = ["id" => 73];
        $url = route("users.authentication-events", $parameters, false);
        $this->assertSame("/users/73/authentication-events", $url);
        $this->assertSame($url, action([UserController::class, "authenticationEvents"], $parameters, false));

        $matched = Route::getRoutes()->match(Request::create($url, "GET"));
        $this->assertSame("users.authentication-events", $matched->getName());
        $this->assertContains("module.permission", $matched->gatherMiddleware());
        $this->assertSame("73", $matched->parameter("id"));

    }

}
