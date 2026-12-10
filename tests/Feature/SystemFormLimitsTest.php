<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\System\Auth\LoginRequest;
use App\Http\Requests\System\Essentials\{CommercialPerformanceRequest, SettlementReportRequest};
use App\Http\Requests\System\Operations\OpenServiceSessionRequest;
use App\Http\Requests\System\Validation\SystemFormLimits;
use Illuminate\Support\Facades\{Schema, Validator};
use Tests\TestCase;

final class SystemFormLimitsTest extends TestCase {

    public function test_analytics_uses_an_inclusive_calendar_span_and_the_published_message(): void {

        $contract = SystemFormLimits::forClient("analyticsPeriod")["fields"];
        $request = new CommercialPerformanceRequest;
        $input = ["from" => "2024-02-29", "to" => "2025-02-28"];
        $request->replace($input);
        $validator = Validator::make($input, $request->rules(), $request->messages());
        $request->withValidator($validator);
        $this->assertTrue($validator->passes());

        $input["to"] = "2025-03-01";
        $request->replace($input);
        $validator = Validator::make($input, $request->rules(), $request->messages());
        $request->withValidator($validator);
        $expected = str_replace(":max", (string) $contract["to"]["maxSpanDays"], $contract["to"]["messages"]["maxDate"]);
        $this->assertSame($expected, $validator->errors()->first("to"));

    }

    public function test_service_session_rejects_equal_times_with_the_published_message(): void {

        Schema::shouldReceive('hasTable')->with('company_settings')->andReturn(false);
        $request = new OpenServiceSessionRequest;
        $fields = SystemFormLimits::forClient("serviceOpen")["fields"];
        $this->assertTrue($fields["scheduled_at"]["dateTime"]);
        $this->assertTrue($fields["expected_end_at"]["dateTime"]);
        $this->assertSame("scheduled_at", $fields["expected_end_at"]["after"]);

        $input = [
            "branch_id" => 1,
            "session_type" => "catalog_service",
            "scheduled_at" => "2026-12-08T11:30",
            "expected_end_at" => "2026-12-08T11:30",
        ];
        $rules = $request->rules();
        $messages = $request->messages();
        $publishedMessage = $fields["expected_end_at"]["messages"]["after"];
        $this->assertSame("El fin esperado debe ser posterior a la fecha programada.", $publishedMessage);
        $errors = Validator::make($input, $rules, $messages)->errors();
        $this->assertSame(["expected_end_at" => [$publishedMessage]], $errors->toArray());

        $input["expected_end_at"] = "2026-12-08T11:31";
        $this->assertTrue(Validator::make($input, $rules, $messages)->passes());

    }

    public function test_login_and_settlement_selection_keep_backend_rules_and_safe_public_fields(): void {

        $login = new LoginRequest;
        $loginFields = SystemFormLimits::forClient("systemLogin")["fields"];
        $this->assertSame(["email", "password"], array_keys($loginFields));
        foreach($loginFields as $name => $field) {
            $this->assertSame(in_array("required", $login->rules()[$name], true), $field["required"]);
        }
        $this->assertArrayNotHasKey("maxLength", $loginFields["password"]);

        $report = new SettlementReportRequest;
        $fields = SystemFormLimits::forClient("settlementReport")["fields"];
        $data = ["type" => "taxes", "date_from" => "2026-12-08", "date_to" => "2026-12-07"];
        $errors = Validator::make($data, $report->rules(), $report->messages())->errors();
        $this->assertSame($fields["date_to"]["messages"]["afterOrEqual"], $errors->first("date_to"));
        $data["date_to"] = $data["date_from"];
        $this->assertTrue(Validator::make($data, $report->rules(), $report->messages())->passes());

    }

}
