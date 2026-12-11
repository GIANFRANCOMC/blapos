<?php

declare(strict_types=1);

namespace App\Http\Requests\System\General;

use App\Http\Requests\System\Base\{CompanyFormRequest};

final class ListMasterDataRequest extends CompanyFormRequest {

    public const WORD_LIMIT = 255;

    public function rules(): array {
        return [
            "sort_direction" => ["nullable", "in:asc,desc"],
            "word" => ["nullable", "string", "max:".self::WORD_LIMIT],
            "status" => ["nullable", "in:active,inactive"],
        ];
    }

    protected function normalizedStringFields(): array {
        return ["word"];
    }

}
