<?php

declare(strict_types=1);

namespace App\Imports\System\Customers;

use Closure;
use Illuminate\Database\Query\{Builder};
use Illuminate\Support\Facades\{DB};

/** At most 500 requested identities. Never retained across sheets, files or tenants. */
final class CustomerImportDocumentSet {

    private array $known = [];

    public function __construct(array $rows) {

        $documents = [];
        foreach($rows as $row) {

            $typeId = (int) ($row["identity_document_type_id"] ?? 0);
            $number = (string) $row["document_number"];
            if($typeId > 0 && ctype_digit($number)) $documents[$typeId][$number] = $number;

        }
        if($documents === []) return;

        $existing = DB::table("customers")
            ->select(["identity_document_type_id", "document_number"])
            ->where(function(Builder $query) use ($documents): void {

                foreach($documents as $typeId => $numbers) $query->orWhere(function(Builder $query) use ($typeId, $numbers): void {

                    $query->where("identity_document_type_id", $typeId)->whereIn("document_number", array_values($numbers));

                });

            })->get();
        foreach($existing as $row) $this->remember((int) $row->identity_document_type_id, (string) $row->document_number);

    }

    public function rule(int $typeId): Closure {

        return function(string $attribute, mixed $value, Closure $fail) use ($typeId): void {

            if(isset($this->known[$this->key($typeId, (string) $value)])) $fail("El campo número de documento ya está en uso.");

        };

    }

    public function remember(int $typeId, string $number): void {

        $this->known[$this->key($typeId, $number)] = true;

    }

    private function key(int $typeId, string $number): string {

        return $typeId."\0".$number;

    }

}
