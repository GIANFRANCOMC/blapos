<?php

declare(strict_types=1);

namespace App\Rules\System\Catalogs;

use Illuminate\Contracts\Validation\Rule;

/** Validate the address only. Blapos never downloads or proxies remote catalog images. */
final class CatalogImageUrl implements Rule {
    public const MAX_LENGTH = 2048;
    public const INVALID_ADDRESS = "Ingresa un enlace directo de imagen con http:// o https://, sin credenciales ni espacios.";

    public function passes($attribute, $value): bool {
        if(!is_string($value) || strlen($value) > self::MAX_LENGTH || preg_match('/[\x00-\x20\x7f\\\\]/', $value)) return false;
        if(filter_var($value, FILTER_VALIDATE_URL) === false) return false;
        $parts = parse_url($value);
        return is_array($parts) && in_array(strtolower($parts["scheme"] ?? ""), ["http", "https"], true)
            && !empty($parts["host"]) && !isset($parts["user"]) && !isset($parts["pass"]);
    }

    public function message(): string {
        return self::INVALID_ADDRESS;
    }
}
