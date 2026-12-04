<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Contracts\Encryption\{DecryptException};
use Illuminate\Support\Facades\{Crypt};
use Illuminate\Validation\{ValidationException};
use JsonException;

final class CustomerRelatedCursor {
    public static function context(string $resource, int $customer, int $actor, int $session, array $filters, ?array $branches): string {
        if($branches !== null) sort($branches, SORT_NUMERIC);

        return hash("sha256", json_encode(["kind" => "customer_".$resource, "tenant" => app(TenantContext::class)->cacheNamespace(),
            "customer" => $customer, "actor" => $actor, "session" => $session, "filters" => $filters, "branches" => $branches, "size" => 10], JSON_THROW_ON_ERROR));
    }

    public static function decode(?string $token, string $context): array {
        if($token === null || $token === "") return ["id" => null, "previous" => false, "expires" => time() + 3600];
        try {
            if(strlen($token) > 4096) throw self::invalid();
            $value = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
        }catch(DecryptException|JsonException) {
            throw self::invalid();
        }
        if(!is_array($value) || ($value["v"] ?? null) !== 1 || !is_string($value["context"] ?? null) || !hash_equals($context, $value["context"])
            || !is_bool($value["previous"] ?? null) || !is_int($value["expires"] ?? null) || $value["expires"] < time()
            || !is_string($value["id"] ?? null) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $value["id"])
            || (strlen($value["id"]) === 20 && strcmp($value["id"], "18446744073709551615") > 0)) throw self::invalid();

        return ["id" => $value["id"], "previous" => $value["previous"], "expires" => $value["expires"]];
    }

    public static function encode(object $record, string $context, int $expires, bool $previous): string {
        return Crypt::encryptString(json_encode(["v" => 1, "context" => $context, "id" => (string) $record->id,
            "expires" => $expires, "previous" => $previous], JSON_THROW_ON_ERROR));
    }

    private static function invalid(): ValidationException {
        return ValidationException::withMessages(["cursor" => ["La consulta cambió o venció. Vuelve a consultar."]]);
    }
}
