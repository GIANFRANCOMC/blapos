<?php

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use App\Http\Controllers\System\Essentials\WorkspaceController;
use App\Support\System\ModuleRoutes;
use Database\Seeders\SystemNavigationSeeder;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

final class SystemPageArchitectureTest extends TestCase {

    public function test_system_routes_resolve_to_modules_in_the_navigation_catalog(): void {

        $moduleRoutes = array_column(SystemNavigationSeeder::layout()["items"], "dom_route");
        $routes = collect(app("router")->getRoutes())->filter(
            fn($route) => in_array("module.permission", $route->gatherMiddleware(), true)
        );
        $this->assertNotEmpty($routes);

        foreach($routes as $route) {
            $name = $route->getName();
            $this->assertNotNull($name, $route->uri());
            if(ModuleRoutes::isAuthenticatedRoute($name)) continue;

            $candidates = ModuleRoutes::candidates($name);
            $this->assertNotEmpty($candidates, $name);
            $this->assertSame([], array_diff($candidates, $moduleRoutes), $name);
        }

        foreach(config("permissions.route_contexts") as $context) {
            $this->assertSame([], array_diff(array_values($context["modules"]), $moduleRoutes));
        }

    }

    public function test_controller_entries_cover_the_system_pages_registered_with_vite(): void {

        preg_match_all("~'((?:resources/js/System/Pages/)[^']+\.js)'~", File::get(base_path("vite.config.js")), $vite);
        $entries = [];

        foreach(File::allFiles(app_path("Http/Controllers/System")) as $controller) {
            preg_match_all('~view\("system\.page",\s*\[\s*"entry"\s*=>\s*"([^"]+)"~', $controller->getContents(), $views);
            $entries = array_merge($entries, $views[1]);
        }

        $this->assertNotEmpty($entries);
        $this->assertEqualsCanonicalizing($vite[1], array_unique($entries));
        foreach($entries as $entry) {
            $this->assertFileExists(base_path($entry));
        }

    }

    public function test_workspace_mounts_its_entry_with_the_named_data_endpoint(): void {

        $entry = "resources/js/System/Pages/Essentials/workspace/main.js";
        $this->isolatePageLayout($entry);

        $page = app(WorkspaceController::class)->index();
        $this->assertSame("system.page", $page->name());
        $html = $page->render();

        $this->assertStringContainsString('<div id="app" data-endpoint="'.route("home.data").'"></div>', $html);
        $this->assertStringContainsString('<script type="module" src="/'.$entry.'"></script>', $html);
        $this->assertStringNotContainsString("window[", $html);

    }

    public function test_the_mount_preserves_its_element_and_escapes_initial_data(): void {

        $entry = "resources/js/System/Pages/Organizations/roles/main.js";
        $this->isolatePageLayout($entry);

        $html = view("system.page", [
            "entry" => $entry,
            "mountElement" => "main",
            "mountData" => ["endpoint" => '/data?name="test"&other=1'],
            "pageGlobals" => ["mountPayload" => "</script><p>prueba</p>"],
        ])->render();

        $this->assertStringContainsString('<main id="app" data-endpoint="/data?name=&quot;test&quot;&amp;other=1"></main>', $html);
        $this->assertStringContainsString("window['mountPayload'] = '\\u003C\\/script\\u003E", $html);
        $this->assertStringNotContainsString("</script><p>prueba</p>", $html);
        $this->assertStringContainsString('<script type="module" src="/'.$entry.'"></script>', $html);

    }

    private function isolatePageLayout(string $entry): void {

        view()->getFinder()->prependLocation(base_path("tests/Fixtures/Views"));
        $this->mock(Vite::class)
            ->shouldReceive("__invoke")
            ->once()
            ->with($entry)
            ->andReturn(new HtmlString('<script type="module" src="/'.$entry.'"></script>'));

    }

}
