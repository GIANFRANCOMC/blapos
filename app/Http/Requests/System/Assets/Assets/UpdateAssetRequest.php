<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Assets\Assets;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};
use App\Http\Requests\System\Concerns\{ValidatesInternalCodePrefix};
use App\Rules\System\Defaults\{ExistsInTenant, UniqueInTenant};

final class UpdateAssetRequest extends CompanyFormRequest {

    use ValidatesInternalCodePrefix;


    protected function internalCodeEntity(): string {

        return "asset";

    }

    protected function normalizedStringFields(): array {

        return ["patrimonial_code", "serial_number", "name", "description"];

    }

    public function rules(): array {

        $assetId = (int) $this->route("id");

        return [
            "internal_code" => ["bail", "required", "string", SystemFormLimits::rule("assets", "internal_code"), $this->internalCodeWhitespaceRule(), $this->internalCodePrefixRule(), new UniqueInTenant("assets", "internal_code", $assetId, [], "código interno")],
            "asset_category_id" => ["nullable", "integer", new ExistsInTenant("asset_categories", ["status" => "active"])],
            "patrimonial_code" => ["nullable", "string", SystemFormLimits::rule("assets", "patrimonial_code"), new UniqueInTenant("assets", "patrimonial_code", $assetId)],
            "serial_number" => ["nullable", "string", SystemFormLimits::rule("assets", "serial_number"), new UniqueInTenant("assets", "serial_number", $assetId)],
            "name" => ["required", "string", SystemFormLimits::rule("assets", "name")],
            "description" => ["nullable", "string", SystemFormLimits::rule("assets", "description")],
            "status" => ["required", "in:active,inactive"],
        ];

    }

    public function messages(): array {

        return SystemFormLimits::messages("assets") + parent::messages();

    }

}
