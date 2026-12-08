<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Assets\AssetManagements;

use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Http\Requests\System\Base\{CompanyFormRequest};

final class UpdateAssetInBranchRequest extends CompanyFormRequest {

    public function rules(): array {

        $decimalRule = $this->decimalRule();
        $maxValue = $this->numericMaxValue();

        return [
            "branch_id" => ["required", "integer"],
            "id" => ["required", "integer"],
            "asset_id" => ["required", "integer"],
            "quantity" => ["required", "numeric", SystemFormLimits::rule("assetAssignment", "quantity", "min"), "max:{$maxValue}", $decimalRule],
            "acquisition_value" => ["nullable", "numeric", SystemFormLimits::rule("assetAssignment", "acquisition_value", "min"), "max:{$maxValue}", $decimalRule],
            "acquisition_date" => ["nullable", "date"],
            "note" => ["nullable", "string", SystemFormLimits::rule("assetAssignment", "note")],
        ];

    }

    protected function normalizedStringFields(): array {

        return ["note"];

    }

    public function messages(): array {

        return SystemFormLimits::messages("assetAssignment") + parent::messages();

    }

}
