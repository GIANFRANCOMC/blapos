<?php

declare(strict_types=1);

namespace App\Rules\System\Catalogs;

use Closure;
use Illuminate\Contracts\Validation\{ValidationRule};

class ValidEan13 implements ValidationRule {

    public const LENGTH = 13;
    public const FORMAT_MESSAGE = "El código de barras debe contener exactamente ".self::LENGTH." dígitos.";
    public const CHECK_MESSAGE = "El código de barras no tiene un dígito de control válido.";

    public function validate(string $attribute, mixed $value, Closure $fail): void {

        $barcode = (string) $value;

        if(!preg_match('/\A[0-9]{'.self::LENGTH.'}\z/', $barcode)) {

            $fail(self::FORMAT_MESSAGE);

            return;

        }

        $sum = 0;

        for($index = 0; $index < self::LENGTH - 1; $index++) {

            $digit = (int) $barcode[$index];
            $sum += $index % 2 === 0 ? $digit : $digit * 3;

        }

        $checkDigit = (10 - ($sum % 10)) % 10;

        if($checkDigit !== (int) $barcode[self::LENGTH - 1]) {

            $fail(self::CHECK_MESSAGE);

        }

    }

}
