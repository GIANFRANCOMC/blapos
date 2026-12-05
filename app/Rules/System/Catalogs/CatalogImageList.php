<?php

declare(strict_types=1);

namespace App\Rules\System\Catalogs;

use Illuminate\Contracts\Validation\Rule;

final class CatalogImageList implements Rule {
    public function passes($attribute, $value): bool {
        return is_array($value) && array_is_list($value);
    }

    public function message(): string {
        return "Ingresa las imágenes como una lista de enlaces.";
    }
}
