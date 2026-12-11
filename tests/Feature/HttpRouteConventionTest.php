<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\System\Organizations\{UserAttendanceController};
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

    public function test_attendance_route_name_and_controller_action_generate_the_same_protected_url(): void {
        $parameters = ["attendanceId" => 73];
        $url = route("user_attendances.breaks.start", $parameters, false);
        $this->assertSame("/user-attendances/73/breaks", $url);
        $this->assertSame($url, action([UserAttendanceController::class, "startBreak"], $parameters, false));

        $matched = Route::getRoutes()->match(Request::create($url, "POST"));
        $this->assertSame("user_attendances.breaks.start", $matched->getName());
        $this->assertContains("module.permission", $matched->gatherMiddleware());
        $this->assertSame("73", $matched->parameter("attendanceId"));

    }

}
