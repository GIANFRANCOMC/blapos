<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Support\System\{NavigationOrder};
use Database\Seeders\{SystemNavigationSeeder};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Route};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerNotificationNavigationTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());

    }

    public function test_fresh_navigation_integrates_notifications_and_keeps_the_complaints_identifier(): void {

        $layout = SystemNavigationSeeder::layout();
        $this->assertSame("sc_customers-notifications", $layout["removed_items"][44]);
        $this->assertSame("communications", $layout["retired_groups"][10]);
        $this->assertDatabaseMissing("sub_sections", ["id" => 44]);
        $this->assertDatabaseMissing("menu_groups", ["id" => 10]);
        $this->assertDatabaseHas("sub_sections", ["id" => 45, "section_id" => 2, "menu_group_id" => 11, "order" => 2, "dom_route" => "book_complaints.index"]);
        $this->assertDatabaseHas("menu_groups", ["id" => 11, "section_id" => 2, "order" => 4]);
        $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => 45, "sub_section_order" => NavigationOrder::item(4, 2)]);
        $this->assertStringContainsString("notificaciones", DB::table("sub_sections")->where("id", 40)->value("description"));
        $this->assertFalse(Route::has("tracking_notifications.index"));
        foreach(["customers.notifications", "customers.notifications.show", "customers.retryNotification"] as $route) $this->assertTrue(Route::has($route));

    }

    public function test_merge_translates_only_effective_view_and_operate_and_preserves_explicit_history(): void {

        $this->legacyNotifications();
        $cases = [
            "View only" => ['["view"]', null, "active", ["notifications"]],
            "Retry only" => ['["operate"]', null, "active", ["retryNotification"]],
            "Legacy null" => [null, null, "active", ["notifications", "retryNotification"]],
            "Legacy empty" => ['[]', null, "active", ["notifications", "retryNotification"]],
            "Explicit history" => ['["view","operate"]', '["view","history"]', "active", ["view", "history", "notifications", "retryNotification"]],
            "Dormant customer" => ['["view"]', '["view","create","history"]', "inactive", ["notifications"]],
            "No transferable action" => ['["update"]', null, "active", null],
            "Inactive source" => ['["view","operate"]', null, "inactive", null],
        ];
        $roles = [];
        foreach($cases as $name => [$source, $target, $status, $expected]) {
            $roles[$name] = $this->role($name);
            DB::table("role_sub_sections")->insert(["role_id" => $roles[$name], "sub_section_id" => 44, "actions" => $source, "status" => $name === "Inactive source" ? "inactive" : "active"]);
            if($target !== null) DB::table("role_sub_sections")->insert(["role_id" => $roles[$name], "sub_section_id" => 40, "actions" => $target, "status" => $status]);
        }
        $nullTarget = $this->role("Existing null customer");
        $emptyTarget = $this->role("Existing empty customer");
        foreach([$nullTarget => null, $emptyTarget => "[]"] as $role => $actions) DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => 40, "actions" => $actions, "status" => "active"]);
        $this->migration()->up();
        CompanySectionService::clearTenantCache();

        foreach($cases as $name => [, , , $expected]) {
            $this->assertSame($expected, $this->actions($roles[$name]), $name);
        }
        foreach([$nullTarget, $emptyTarget] as $role) $this->assertSame(RolePermissionService::legacyActionCodes(), $this->actions($role));
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $roles["View only"];
        foreach(["customers.index", "customers.list", "customers.notifications", "customers.notifications.show"] as $route) $this->assertTrue(RolePermissionService::canAccessRoute($actor, $route), $route);
        foreach([["customers.show", "GET"], ["customers.history", "GET"], ["customers.store", "POST"], ["customers.retryNotification", "PATCH"]] as [$route, $method]) $this->assertFalse(RolePermissionService::canAccessRoute($actor, $route, $method), $route);
        $actor->role_id = $roles["Retry only"];
        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "customers.retryNotification", "PATCH"));
        $this->assertFalse(RolePermissionService::canAccessRoute($actor, "customers.show"));
        foreach(["sub_sections", "role_sub_sections", "companies_sub_sections", "user_navigation_metrics"] as $table) {
            $this->assertDatabaseMissing($table, [$table === "sub_sections" ? "id" : "sub_section_id" => 44]);
        }

    }

    /** @dataProvider disabledCustomerScopes */
    public function test_enabling_a_disabled_customer_scope_does_not_revive_old_crud_or_history(string $scope): void {

        $this->legacyNotifications();
        if($scope === "catalog") DB::table("sub_sections")->where("id", 40)->update(["status" => "inactive"]);
        elseif($scope === "company") DB::table("companies_sub_sections")->where("sub_section_id", 40)->update(["status" => "inactive"]);
        else DB::table("companies_sub_sections")->where("sub_section_id", 40)->delete();
        $role = $this->role("Disabled {$scope}");
        $unrelated = $this->role("Inactive {$scope} customer only");
        DB::table("role_sub_sections")->insert([
            ["role_id" => $role, "sub_section_id" => 40, "actions" => '["view","create","update","delete","history"]', "status" => "active"],
            ["role_id" => $unrelated, "sub_section_id" => 40, "actions" => '["view","create","history"]', "status" => "active"],
            ["role_id" => $role, "sub_section_id" => 44, "actions" => '["view","operate"]', "status" => "active"],
        ]);
        $this->migration()->up();
        CompanySectionService::clearTenantCache();

        $this->assertSame(["notifications", "retryNotification"], $this->actions($role));
        $this->assertDatabaseHas("role_sub_sections", ["role_id" => $unrelated, "sub_section_id" => 40, "status" => "inactive"]);
        $this->assertDatabaseHas("sub_sections", ["id" => 40, "status" => "active"]);
        $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => 40, "status" => "active"]);
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $actor->role_id = $role;
        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "customers.index"));
        $this->assertTrue(RolePermissionService::canAccessRoute($actor, "customers.notifications"));
        foreach([["customers.show", "GET"], ["customers.history", "GET"], ["customers.store", "POST"], ["customers.update", "PATCH"], ["customers.delete", "DELETE"]] as [$route, $method]) $this->assertFalse(RolePermissionService::canAccessRoute($actor, $route, $method), "{$scope}: {$route}");

    }

    public static function disabledCustomerScopes(): array {

        return ["disabled catalog" => ["catalog"], "disabled company projection" => ["company"], "missing company projection" => ["missing"]];

    }

    /** @dataProvider disabledNotificationScopes */
    public function test_disabled_notification_scopes_do_not_grant_capabilities(string $scope): void {

        $this->legacyNotifications();
        $table = $scope === "catalog" ? "sub_sections" : "companies_sub_sections";
        DB::table($table)->where($scope === "catalog" ? "id" : "sub_section_id", 44)->update(["status" => "inactive"]);
        $role = $this->role("Inactive source {$scope}");
        DB::table("role_sub_sections")->insert([
            ["role_id" => $role, "sub_section_id" => 40, "actions" => '["view","history"]', "status" => "active"],
            ["role_id" => $role, "sub_section_id" => 44, "actions" => '["view","operate"]', "status" => "active"],
        ]);
        $this->migration()->up();
        $this->assertSame(["view", "history"], $this->actions($role));
        $this->assertDatabaseMissing("sub_sections", ["id" => 44]);

    }

    public static function disabledNotificationScopes(): array {

        return ["disabled notification catalog" => ["catalog"], "disabled notification company" => ["company"]];

    }

    public function test_merge_keeps_preferences_exact_bigint_metrics_and_complaints_permissions(): void {

        $this->legacyNotifications();
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $role = $this->role("Complaints remains disabled");
        DB::table("role_sub_sections")->insert(["role_id" => $role, "sub_section_id" => 45, "actions" => '["view","operate"]', "status" => "inactive"]);
        DB::table("companies_sub_sections")->where("sub_section_id", 45)->update(["status" => "inactive", "sub_section_order" => 3002]);
        $permissionBefore = DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 45)->first();
        DB::table("user_preferences")->insert(["user_id" => $actor->id, "slug" => "config_companies_sub_sections", "value" => json_encode(["show_descriptions" => false, "sub_sections" => [
            ["sub_section_id" => 44, "is_favorite" => true, "visible_in_menu" => true],
            ["sub_section_id" => 40, "is_favorite" => false, "visible_in_menu" => false, "metadata" => "keep"],
            ["sub_section_id" => 45, "is_favorite" => true, "visible_in_menu" => false],
        ]]), "status" => "active"]);
        DB::table("user_navigation_metrics")->insert([
            ["user_id" => $actor->id, "sub_section_id" => 40, "visit_count" => "9007199254740993"],
            ["user_id" => $actor->id, "sub_section_id" => 44, "visit_count" => 7],
            ["user_id" => $actor->id, "sub_section_id" => 45, "visit_count" => 13],
        ]);
        $migration = $this->migration();
        $migration->up();

        $this->assertSame("9007199254741000", (string) DB::table("user_navigation_metrics")->where("user_id", $actor->id)->where("sub_section_id", 40)->value("visit_count"));
        $this->assertSame("13", (string) DB::table("user_navigation_metrics")->where("user_id", $actor->id)->where("sub_section_id", 45)->value("visit_count"));
        $preferences = json_decode(DB::table("user_preferences")->where("user_id", $actor->id)->where("slug", "config_companies_sub_sections")->value("value"), true);
        $this->assertSame(["show_descriptions" => false, "sub_sections" => [
            ["sub_section_id" => 40, "is_favorite" => true, "visible_in_menu" => true, "metadata" => "keep"],
            ["sub_section_id" => 45, "is_favorite" => true, "visible_in_menu" => false],
        ]], $preferences);
        $this->assertEquals($permissionBefore, DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 45)->first());
        $this->assertDatabaseHas("companies_sub_sections", ["sub_section_id" => 45, "status" => "inactive", "section_order" => NavigationOrder::section(2, 1), "sub_section_order" => NavigationOrder::item(4, 3)]);
        $this->assertDatabaseHas("menu_groups", ["id" => 10, "status" => "inactive"]);
        $metricsBefore = DB::table("user_navigation_metrics")->orderBy("id")->get()->toJson();
        $permissionsBefore = DB::table("role_sub_sections")->orderBy("id")->get()->toJson();
        $migration->up();
        $migration->down();
        $this->assertSame($metricsBefore, DB::table("user_navigation_metrics")->orderBy("id")->get()->toJson());
        $this->assertSame($permissionsBefore, DB::table("role_sub_sections")->orderBy("id")->get()->toJson());
        $this->assertDatabaseMissing("sub_sections", ["id" => 44]);

    }

    public function test_a_group_with_another_local_entry_is_preserved_and_catalog_conflicts_roll_back(): void {

        $this->legacyNotifications();
        DB::table("sub_sections")->insert(["id" => 199, "section_id" => 2, "menu_group_id" => 10, "slug" => "sc_local-customer-tool", "name" => "local-customer-tool", "dom_route" => "local.customerTool", "dom_label" => "Local", "dom_id" => "menu-local-customer-tool", "dom_icon" => "fa-solid fa-bell", "order" => 3, "status" => "inactive"]);
        $this->migration()->up();
        $this->assertDatabaseHas("menu_groups", ["id" => 10, "status" => "active"]);
        $this->assertDatabaseHas("sub_sections", ["id" => 199, "menu_group_id" => 10]);

        DB::table("sub_sections")->where("id", 45)->update(["slug" => "sc_conflicting-catalog"]);
        DB::table("sub_sections")->where("id", 40)->update(["description" => "Unchanged after failure"]);
        try {
            $this->migration()->up();
            $this->fail("A conflicting reserved identifier must abort the catalog transaction.");
        }catch(\RuntimeException $exception) {
            $this->assertStringContainsString("45 y 11", $exception->getMessage());
        }
        $this->assertDatabaseHas("sub_sections", ["id" => 40, "description" => "Unchanged after failure"]);

    }

    public function test_source_only_preferences_move_in_place_without_revealing_explicitly_hidden_entries(): void {

        $this->legacyNotifications();
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        DB::table("user_preferences")->insert(["user_id" => $actor->id, "slug" => "config_companies_sub_sections", "value" => json_encode([
            "show_actions" => false, "sub_sections" => [
                ["sub_section_id" => 45, "is_favorite" => false, "visible_in_menu" => true],
                ["sub_section_id" => 44, "is_favorite" => true, "visible_in_menu" => false],
            ],
        ]), "status" => "active"]);
        $this->migration()->up();
        $preferences = json_decode(DB::table("user_preferences")->where("user_id", $actor->id)->where("slug", "config_companies_sub_sections")->value("value"), true);
        $this->assertSame(["show_actions" => false, "sub_sections" => [
            ["sub_section_id" => 45, "is_favorite" => false, "visible_in_menu" => true],
            ["sub_section_id" => 40, "visible_in_menu" => false, "is_favorite" => true],
        ]], $preferences);

    }

    private function legacyNotifications(): void {

        DB::table("menu_groups")->insert(["id" => 10, "section_id" => 2, "slug" => "communications", "name" => "Atención al cliente", "dom_icon" => "fa-regular fa-comments", "order" => 3, "status" => "active"]);
        DB::table("sub_sections")->insert(["id" => 44, "section_id" => 2, "menu_group_id" => 10, "slug" => "sc_customers-notifications", "name" => "customers-notifications", "dom_route" => "tracking_notifications.index", "dom_label" => "Notificaciones", "dom_id" => "menu-customers-notifications", "dom_icon" => "fa-solid fa-bell", "order" => 1, "status" => "active"]);
        DB::table("sub_sections")->where("id", 45)->update(["menu_group_id" => 10, "order" => 2]);
        DB::table("companies_sub_sections")->insert(["company_id" => 1, "sub_section_id" => 44, "section_order" => NavigationOrder::section(2, 1), "sub_section_order" => NavigationOrder::item(3, 1), "status" => "active"]);

    }

    private function role(string $name): int {

        return (int) DB::table("roles")->insertGetId(["name" => $name, "slug" => strtolower(str_replace(" ", "-", $name)), "is_full_access" => false, "status" => "active"]);

    }

    private function actions(int $role): ?array {

        $record = DB::table("role_sub_sections")->where("role_id", $role)->where("sub_section_id", 40)->first();

        return $record === null ? null : json_decode($record->actions, true);

    }

    private function migration(): \Illuminate\Database\Migrations\Migration {

        return require database_path("migrations/2026_12_03_000002_merge_customer_notifications_navigation.php");

    }

}
