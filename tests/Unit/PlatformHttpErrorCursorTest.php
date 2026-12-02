<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Platform\HttpErrors\{HttpErrorCursor};
use Illuminate\Support\Facades\{Crypt};
use Illuminate\Validation\{ValidationException};
use PHPUnit\Framework\Attributes\{DataProvider};
use Tests\{TestCase};

final class PlatformHttpErrorCursorTest extends TestCase {

    public function test_cursor_keeps_unsigned_bigint_and_microseconds_without_numeric_rounding(): void {

        $cursor = new HttpErrorCursor;
        $fingerprint = $cursor->fingerprint(["tenant" => "a", "actor" => "7", "filters" => ["code" => 500]]);
        $position = ["id" => "18446744073709551615", "occurred_at" => "2026-12-01 17:00:00.123456"];
        $token = $cursor->encode($fingerprint, "records", $position["id"], $position, "previous");
        $decoded = $cursor->decode($token, $fingerprint, "records");
        $this->assertSame($position, $decoded["position"]);
        $this->assertSame($position["id"], $decoded["snapshot"]);
        $this->assertSame("previous", $decoded["direction"]);
        $this->assertLessThanOrEqual(4096, strlen($token));
        $this->assertNull($cursor->decode(null, $fingerprint, "records"));

    }

    public static function invalidPayloads(): array {

        return [
            "zero snapshot" => [["snapshot" => "0"]],
            "numeric snapshot" => [["snapshot" => 20]],
            "unsigned overflow" => [["snapshot" => "18446744073709551616"]],
            "negative position" => [["position" => ["id" => "-1", "occurred_at" => "2026-12-01 17:00:00.000000"]]],
            "position after snapshot" => [["position" => ["id" => "21", "occurred_at" => "2026-12-01 17:00:00.000000"]]],
            "impossible calendar date" => [["position" => ["id" => "1", "occurred_at" => "2026-02-30 17:00:00.000000"]]],
            "lost microseconds" => [["position" => ["id" => "1", "occurred_at" => "2026-12-01 17:00:00"]]],
            "sql-looking date" => [["position" => ["id" => "1", "occurred_at" => "2026-12-01 17:00:00.000000' OR 1=1"]]],
            "unknown direction" => [["direction" => "oldest"]],
            "expired" => [["expires" => 1]],
            "wrong fingerprint" => [["fingerprint" => "other-scope"]],
            "wrong purpose" => [["purpose" => "tenantOptions"]],
            "wrong version" => [["v" => 2]],
        ];

    }

    #[DataProvider("invalidPayloads")]
    public function test_even_an_authenticated_cursor_must_have_valid_values(array $overrides): void {

        $payload = array_replace([
            "v" => 1, "fingerprint" => "source-and-actor", "purpose" => "records", "snapshot" => "20",
            "position" => ["id" => "1", "occurred_at" => "2026-12-01 17:00:00.000000"],
            "direction" => "next", "expires" => time() + 3600,
        ], $overrides);
        $token = Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR));
        $this->expectException(ValidationException::class);
        (new HttpErrorCursor)->decode($token, "source-and-actor", "records");

    }

    public function test_tampering_and_an_oversized_token_are_validation_errors(): void {

        $cursor = new HttpErrorCursor;
        $token = $cursor->encode("scope", "records", "20", ["id" => "1", "occurred_at" => "2026-12-01 17:00:00.000000"], "next");

        foreach([substr($token, 0, -5)."ABCDE", str_repeat("a", 4097)] as $invalid) {

            try {

                $cursor->decode($invalid, "scope", "records");
                $this->fail("An invalid token must not reach a database query.");

            }catch(ValidationException $failure) {

                $this->assertSame(["cursor"], array_keys($failure->errors()));

            }

        }

    }

}
