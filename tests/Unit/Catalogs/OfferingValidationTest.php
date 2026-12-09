<?php

declare(strict_types=1);

namespace Tests\Unit\Catalogs;

use App\Http\Requests\System\Catalogs\{ProductServiceValidation};
use App\Http\Requests\System\Catalogs\Services\{StoreServiceRequest, UpdateServiceRequest};
use App\Http\Requests\System\Catalogs\Subscriptions\{StoreSubscriptionRequest, SubscriptionValidationDefinition, UpdateSubscriptionRequest};
use App\Models\System\Catalogs\{Item};
use App\Services\System\Catalogs\{OfferingAttributes};
use Illuminate\Support\Facades\{Schema, Validator};
use InvalidArgumentException;
use ReflectionMethod;
use Tests\{TestCase};

final class OfferingValidationTest extends TestCase {

    public function test_service_and_membership_requests_keep_their_price_and_capacity_contracts(): void {
        Schema::shouldReceive("hasTable")->with("company_settings")->andReturn(false);
        $data = ["price" => "10.20", "min_price" => "9.50", "max_price" => "12.00", "capacity_control_enabled" => "1"];
        $fields = array_fill_keys([...array_keys($data), "capacity_limit"], true);
        $types = [
            StoreServiceRequest::class => ProductServiceValidation::serviceFields(),
            UpdateServiceRequest::class => ProductServiceValidation::serviceFields(),
            StoreSubscriptionRequest::class => SubscriptionValidationDefinition::forClient()["fields"],
            UpdateSubscriptionRequest::class => SubscriptionValidationDefinition::forClient()["fields"],
        ];

        foreach($types as $class => $contract) {
            $request = $class::create("/", "POST", $data);
            (new ReflectionMethod($request, "prepareForValidation"))->invoke($request);
            $rules = array_intersect_key($request->rules(), $fields);
            $validator = Validator::make($request->all(), $rules, $request->messages());
            foreach($request->after() as $callback) $validator->after($callback);

            $this->assertSame(["capacity_limit" => [$contract["capacity_limit"]["messages"]["required"]]], $validator->errors()->toArray(), $class);

            $validator = Validator::make([...$request->all(), "price" => "12.01", "capacity_limit" => $contract["capacity_limit"]["max"] + 1], $rules, $request->messages());
            $this->assertEqualsCanonicalizing(["price", "capacity_limit"], $validator->errors()->keys(), $class);
            $this->assertTrue(Validator::make([...$request->all(), "price" => "12.00", "capacity_limit" => $contract["capacity_limit"]["max"]], $rules)->passes(), $class);
        }
    }

    public function test_offer_attributes_guard_sold_capacity_and_keep_the_whitelist(): void {
        Schema::shouldReceive("hasTable")->with("company_settings")->andReturn(false);
        $fields = ["capacity_control_enabled", "capacity_limit", "igv_exempt", "price_includes_tax", "see_my_web", "see_my_web_price"];
        $data = ["capacity_control_enabled" => true, "capacity_limit" => 2, "igv_exempt" => true, "price_includes_tax" => true,
            "see_my_web" => false, "see_my_web_price" => true, "attendance_limit_per_day" => 3, "brand_id" => 99];
        $attributes = OfferingAttributes::forCreate("service", $data, 10, $fields);
        $this->assertFalse($attributes["price_includes_tax"]);
        $this->assertFalse($attributes["see_my_web_price"]);
        $this->assertNull($attributes["brand_id"]);
        $this->assertArrayNotHasKey("attendance_limit_per_day", $attributes);

        $item = (new Item)->forceFill(["capacity_control_enabled" => true, "capacity_limit" => 5, "capacity_used" => 3]);
        $this->assertSame(["capacity_control_enabled" => false, "capacity_limit" => null, "capacity_used" => 0],
            OfferingAttributes::forUpdate($item, ["capacity_control_enabled" => false], $fields));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("El límite de cupos no puede ser menor que los cupos ya vendidos.");
        OfferingAttributes::forUpdate($item, ["capacity_limit" => 2], $fields);
    }
}
