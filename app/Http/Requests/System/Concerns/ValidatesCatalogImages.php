<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Concerns;

use App\Rules\System\Catalogs\{CatalogImageList, CatalogImageUrl};
use Illuminate\Validation\Validator;

trait ValidatesCatalogImages {
    public function withValidator(Validator $validator): void {
        parent::withValidator($validator);
        $copy = CatalogImageValidation::MESSAGES;
        $validator->setCustomMessages([
            "image_urls.array" => $copy["listType"],
            "image_urls.max" => $copy["maxItems"],
            "image_urls.*.required" => $copy["required"],
            "image_urls.*.string" => $copy["type"],
            "image_urls.*.distinct" => $copy["distinct"],
            "image_urls.*.max" => $copy["maxLength"],
        ]);
    }

    protected function catalogImageRules(): array {
        ["maxItems" => $maximum, "maxLength" => $maxLength] = CatalogImageValidation::forClient();
        return [
            "image_urls" => ["bail", "sometimes", "array", "max:{$maximum}", new CatalogImageList()],
            "image_urls.*" => ["bail", "required", "string", "max:{$maxLength}", "distinct:strict", new CatalogImageUrl()],
        ];
    }
}
