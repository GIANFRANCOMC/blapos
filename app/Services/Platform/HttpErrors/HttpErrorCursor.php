<?php

declare(strict_types=1);

namespace App\Services\Platform\HttpErrors;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\{Crypt};
use Illuminate\Validation\{ValidationException};
use Throwable;

/** Authenticated cursor values are data, never SQL identifiers or a database destination. */
final class HttpErrorCursor {

    public const MAX_LENGTH = 4096;

    public function fingerprint(array $scope): string {

        return hash("sha256", json_encode($scope, JSON_THROW_ON_ERROR));

    }

    public function encode(string $fingerprint, string $purpose, string $snapshot, array $position, string $direction, ?int $expires = null): string {

        return Crypt::encryptString(json_encode([
            "v" => 1, "fingerprint" => $fingerprint, "purpose" => $purpose, "snapshot" => $snapshot,
            "position" => $position, "direction" => $direction, "expires" => $expires ?? time() + 3600,
        ], JSON_THROW_ON_ERROR));

    }

    public function decode(?string $token, string $fingerprint, string $purpose): ?array {

        if($token === null || $token === "") return null;

        try {

            if(strlen($token) > self::MAX_LENGTH) throw new \RuntimeException("invalid_cursor");

            $payload = json_decode(Crypt::decryptString($token), true, 8, JSON_THROW_ON_ERROR);

            if(!is_array($payload) || ($payload["v"] ?? null) !== 1 || ($payload["purpose"] ?? null) !== $purpose
                || !is_string($payload["fingerprint"] ?? null) || !hash_equals($fingerprint, $payload["fingerprint"])
                || !is_int($payload["expires"] ?? null) || $payload["expires"] < time()
                || !in_array($payload["direction"] ?? null, ["next", "previous"], true)
                || !$this->validId($payload["snapshot"] ?? null) || !is_array($payload["position"] ?? null)
                || !$this->validId($payload["position"]["id"] ?? null)
                || $this->greater($payload["position"]["id"], $payload["snapshot"])) throw new \RuntimeException("invalid_cursor");

            if($purpose === "records" && !$this->validTimestamp($payload["position"]["occurred_at"] ?? null)) throw new \RuntimeException("invalid_cursor");
            if($purpose === "tenantOptions" && (!is_string($payload["position"]["slug"] ?? null) || $payload["position"]["slug"] === "" || strlen($payload["position"]["slug"]) > 100
                || $payload["direction"] !== "next")) throw new \RuntimeException("invalid_cursor");

            return $payload;

        }catch(Throwable $failure) {

            throw ValidationException::withMessages(["cursor" => "La página no es válida o venció. Vuelve a buscar."]);

        }

    }

    private function validId(mixed $value): bool {

        return is_string($value) && preg_match("/^[1-9][0-9]{0,19}\$/D", $value) === 1
            && !$this->greater($value, "18446744073709551615");

    }

    private function greater(string $left, string $right): bool {

        return strlen($left) > strlen($right) || (strlen($left) === strlen($right) && strcmp($left, $right) > 0);

    }

    private function validTimestamp(mixed $value): bool {

        if(!is_string($value) || preg_match("/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\.[0-9]{6}\$/D", $value) !== 1) return false;

        $date = DateTimeImmutable::createFromFormat("!Y-m-d H:i:s.u", $value, new DateTimeZone("UTC"));

        return $date !== false && $date->format("Y-m-d H:i:s.u") === $value;

    }

}
