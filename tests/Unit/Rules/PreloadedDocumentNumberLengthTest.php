<?php

declare(strict_types=1);

namespace Tests\Unit\Rules;

use App\Models\System\General\{IdentityDocumentType};
use App\Rules\System\Defaults\{DocumentNumberLength};
use PHPUnit\Framework\{TestCase};

final class PreloadedDocumentNumberLengthTest extends TestCase {

    public function test_preloaded_constraints_preserve_document_rules_without_a_database_connection(): void {

        $type = new IdentityDocumentType;
        $type->setRawAttributes(["id" => 7, "min_length" => 8, "max_length" => 8]);
        $rule = DocumentNumberLength::forPreloadedType($type);
        foreach([
            "00000001" => [],
            "1234567" => ["El campo document_number debe tener al menos 8 caracteres."],
            "123456789" => ["El campo document_number no debe exceder 8 caracteres."],
            "1234567A" => ["El campo document_number debe contener solo números."],
            "١٢٣٤٥٦٧٨" => ["El campo document_number debe contener solo números."],
        ] as $value => $expected) {

            $errors = [];
            $rule->validate("document_number", (string) $value, function($message) use (&$errors): void { $errors[] = $message; });
            $this->assertSame($expected, $errors);

        }
        $type->min_length = 1;
        $type->max_length = 100;
        $errors = [];
        $rule->validate("document_number", "1", function($message) use (&$errors): void { $errors[] = $message; });
        $this->assertSame(["El campo document_number debe tener al menos 8 caracteres."], $errors, "La regla conserva la copia de restricciones con la que se preparó el lote.");

    }

}
