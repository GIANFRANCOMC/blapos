<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Requests\Guest\{StoreBookComplaintRequest};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use Illuminate\Http\{UploadedFile};
use Illuminate\Support\Facades\{Schema, Validator};
use Tests\{TestCase};

final class GuestBookComplaintValidationTest extends TestCase {

    public function test_public_limits_match_the_text_and_attachment_rules(): void {

        CompanySettingService::clearCache();
        Schema::shouldReceive("hasTable")->with("company_settings")->andReturn(false);

        try {
            $request = new StoreBookComplaintRequest;
            $rules = $request->rules();
            $limits = StoreBookComplaintRequest::publicFormLimits();

            foreach($limits["text"] as $field => $maxLength) {
                $this->assertContains("max:{$maxLength}", $rules[$field]);
            }
            $maxName = str_repeat("ñ", $limits["text"]["name"]);
            $nameRule = ["name" => $rules["name"]];
            $this->assertTrue(Validator::make(["name" => $maxName], $nameRule)->passes());
            $this->assertTrue(Validator::make(["name" => $maxName."ñ"], $nameRule)->errors()->has("name"));
            $contactRules = array_intersect_key($rules, ["email" => true, "phone_number" => true]);
            $missingContact = Validator::make([], $contactRules, $request->messages())->errors();
            $this->assertSame("Ingresa un correo electrónico o un número de celular.", $missingContact->first("email"));
            $this->assertSame($missingContact->first("email"), $missingContact->first("phone_number"));
            $this->assertTrue(Validator::make(["phone_number" => "900000000"], $contactRules, $request->messages())->passes());

            $attachments = $limits["attachments"];
            $attachmentRules = array_intersect_key($rules, array_flip(["attachments", "attachments.*"]));
            $this->assertContains("mimes:".implode(",", $attachments["extensions"]), $attachmentRules["attachments.*"]);
            $pdf = UploadedFile::fake()->create("prueba.pdf", $attachments["sizeKb"], "application/pdf");
            $maxCount = array_fill(0, $attachments["count"], $pdf);

            $this->assertTrue(Validator::make(["attachments" => $maxCount], $attachmentRules)->passes());
            $this->assertTrue(Validator::make(["attachments" => [...$maxCount, $pdf]], $attachmentRules)->errors()->has("attachments"));
            $tooLarge = UploadedFile::fake()->create("prueba.pdf", $attachments["sizeKb"] + 1, "application/pdf");
            $this->assertTrue(Validator::make(["attachments" => [$tooLarge]], $attachmentRules)->errors()->has("attachments.0"));
        } finally {
            CompanySettingService::clearCache();
        }

    }

}
