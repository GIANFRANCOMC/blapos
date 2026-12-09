<?php

declare(strict_types=1);

namespace App\Http\Requests\System\Assets\Assets;

final class StoreAssetRequest extends AssetRequest {

    public function rules(): array {

        return $this->assetRules();

    }

}
