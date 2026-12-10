<?php

declare(strict_types=1);

namespace Tests\Feature;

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
}
