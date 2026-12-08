<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureOperationalScope, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Catalogs\{Item, RecipeDish};
use App\Models\System\Organizations\{User};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class RecipeSubscriptionValidationContractTest extends TestCase {
    use ProvisionsSystemDatabase, RefreshDatabase;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame("testing", app()->environment());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $actor = User::query()->where("email", "admin@example.test")->firstOrFail();
        $this->actingAs($actor)->withoutVite();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class, EnsureOperationalScope::class]);
    }

    public function test_recipe_contract_exposes_exact_unicode_limits_and_repeats_them_in_indexed_errors(): void {
        $fields = $this->getJson(route("recipes.initParams", ["page" => "main"]))->assertOk()
            ->assertJsonPath("config.validation.version", 1)
            ->assertJsonPath("config.catalog_image_validation.maxLength", 2048)->json("config.validation.fields");
        $this->assertSame(1000, $fields["preparation_notes"]["maxLength"]);
        $this->assertSame("codePoint", $fields["preparation_notes"]["lengthUnit"]);
        $this->assertSame(100, $fields["toppings.*.name"]["maxLength"]);
        $this->assertSame(255, $fields["options.*.description"]["maxLength"]);
        $currencyId = (int) DB::table("currencies")->value("id");
        $item = Item::create(["internal_code" => "QA-RECIPE-VALIDATION", "name" => "Platillo de prueba", "type" => "product",
            "status" => "active", "price" => 10, "currency_id" => $currencyId]);
        $draft = ["item_id" => $item->id, "status" => "active", "yield_quantity" => 1,
            "preparation_notes" => str_repeat("🌱", 1000),
            "toppings" => [["name" => str_repeat("🌱", 100), "currency_id" => $currencyId]],
            "options" => [["name" => "Variante", "description" => str_repeat("🌱", 255)]]];
        $this->postJson(route("recipes.store"), $draft)->assertCreated();
        $recipe = RecipeDish::query()->where("item_id", $item->id)->firstOrFail();
        $draft["preparation_notes"] .= "🌱";
        $draft["toppings"][0]["name"] .= "🌱";
        $draft["options"][0]["description"] .= "🌱";
        $draft["components"] = [["item_id" => $item->id, "quantity" => 0]];
        $response = $this->patchJson(route("recipes.update", $recipe->id), $draft)
            ->assertUnprocessable()->assertJsonValidationErrors(["preparation_notes", "toppings.0.name", "options.0.description", "components.0.quantity"]);
        foreach(["preparation_notes" => "preparation_notes", "toppings.0.name" => "toppings.*.name", "options.0.description" => "options.*.description"] as $actual => $definition) {
            $field = $fields[$definition];
            $this->assertSame(str_replace(":max", (string) $field["maxLength"], $field["messages"]["maxLength"]), $response->json("errors")[$actual][0]);
        }
        $this->assertSame(1000, mb_strlen($recipe->fresh()->preparation_notes));
    }

    public function test_membership_contract_reports_length_and_limits_from_the_create_and_update_requests(): void {
        $fields = $this->getJson(route("subscriptions.initParams", ["page" => "main"]))->assertOk()
            ->assertJsonPath("config.validation.version", 1)->json("config.validation.fields");
        $this->assertSame(100, $fields["name"]["maxLength"]);
        $this->assertSame(100, $fields["benefits"]["maxLength"]);
        $this->assertSame(1000, $fields["attendance_limit_per_day"]["max"]);
        $draft = ["internal_code" => "MEMB-QA-VALIDATION", "name" => str_repeat("🌱", 100), "status" => "active",
            "price" => 25, "currency_id" => (int) DB::table("currencies")->value("id"), "duration_value" => 1, "duration_type" => "month",
            "benefits" => [str_repeat("🌱", 50), str_repeat("🌱", 48)], "attendance_limit_per_day" => 1000];
        $this->postJson(route("subscriptions.store"), $draft)->assertOk()->assertJsonPath("bool", true);
        $membership = Item::query()->where("internal_code", $draft["internal_code"])->firstOrFail();
        $draft["name"] .= "🌱";
        $draft["benefits"][1] .= "🌱";
        $draft["attendance_limit_per_day"] = 1001;
        $draft["capacity_control_enabled"] = true;
        $response = $this->patchJson(route("subscriptions.update", $membership->id), $draft)->assertUnprocessable()
            ->assertJsonValidationErrors(["name", "benefits", "attendance_limit_per_day", "capacity_limit"]);
        foreach(["name" => ["maxLength", "maxLength"], "benefits" => ["maxLength", "maxLength"], "attendance_limit_per_day" => ["max", "max"]] as $key => [$bound, $copy]) {
            $field = $fields[$key];
            $this->assertSame(str_replace(":max", (string) $field[$bound], $field["messages"][$copy]), $response->json("errors")[$key][0]);
        }
        $this->assertSame($fields["capacity_limit"]["messages"]["required"], $response->json("errors.capacity_limit.0"));
        $this->assertSame(100, mb_strlen($membership->fresh()->name));
    }
}
