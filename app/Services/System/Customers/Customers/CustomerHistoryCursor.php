<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Customers;

use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Contracts\Encryption\{DecryptException};
use Illuminate\Support\Facades\{Crypt};
use Illuminate\Validation\{ValidationException};
use JsonException;

/** Opaque boundary tied to the customer, actor, tenant, period and operational scope. */
final class CustomerHistoryCursor {

    public static function context(int $customerId, int $actorId, int $sessionVersion, array $filters, ?array $branchIds): string {

        if($branchIds !== null) sort($branchIds, SORT_NUMERIC);

        return hash("sha256", json_encode([
            "tenant" => app(TenantContext::class)->cacheNamespace(), "customer" => $customerId, "actor" => $actorId,
            "session" => $sessionVersion, "filters" => $filters, "branches" => $branchIds, "size" => 10,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    }

    public static function decode(?string $token, string $context): array {

        if($token === null || $token === "") return ["boundary" => null, "previous" => false, "expires" => time() + 3600];
        try {
            if(strlen($token) > 4096) throw self::invalid();
            $payload = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
        }catch(DecryptException|JsonException $failure) {
            throw self::invalid();
        }
        if(!is_array($payload) || ($payload["v"] ?? null) !== 1 || !is_string($payload["context"] ?? null)
            || !hash_equals($context, $payload["context"]) || !is_int($payload["expires"] ?? null) || $payload["expires"] < time()
            || !is_string($payload["date"] ?? null) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D', $payload["date"])
            || !is_int($payload["rank"] ?? null) || !in_array($payload["rank"], [1, 2, 3], true)
            || !is_string($payload["id"] ?? null) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $payload["id"])
            || (strlen($payload["id"]) === 20 && strcmp($payload["id"], "18446744073709551615") > 0)
            || !is_bool($payload["previous"] ?? null)) throw self::invalid();

        return ["boundary" => ["created_at" => $payload["date"], "source_rank" => $payload["rank"], "id" => $payload["id"]], "previous" => $payload["previous"], "expires" => $payload["expires"]];

    }

    public static function encode(object $record, string $context, int $expires, bool $previous): string {

        return Crypt::encryptString(json_encode([
            "v" => 1, "context" => $context, "expires" => $expires, "date" => (string) $record->created_at,
            "rank" => (int) $record->source_rank, "id" => (string) $record->id, "previous" => $previous,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    }

    private static function invalid(): ValidationException {

        return ValidationException::withMessages(["cursor" => ["El historial cambió o venció. Vuelve a consultar."]]);

    }

}
