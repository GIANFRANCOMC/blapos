<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\{HttpExceptionRecord};
use Carbon\{CarbonImmutable};
use Illuminate\Support\Facades\{DB};
use PHPUnit\Framework\Attributes\{DataProvider};
use RuntimeException;
use Tests\{TestCase};

final class HttpExceptionRecordTest extends TestCase {

    public static function storedUtcDates(): array {

        return [
            "microseconds" => ["2026-12-01 17:00:00.123456", "2026-12-01T17:00:00.123456Z"],
            "zero microseconds" => ["2026-12-01 17:00:00.000000", "2026-12-01T17:00:00.000000Z"],
            "seconds" => ["2026-12-01 17:00:00", "2026-12-01T17:00:00.000000Z"],
            "missing" => [null, null],
            "empty projection" => ["", null],
        ];

    }

    #[DataProvider("storedUtcDates")]
    public function test_hydration_and_serialization_keep_utc_without_database_access(?string $raw, ?string $expected): void {

        DB::shouldReceive("connection")->andThrow(new RuntimeException("Hydration must not access any database."));
        $previousTimezone = date_default_timezone_get();
        config(["app.timezone" => "America/Lima"]);
        date_default_timezone_set("America/Lima");

        try {

            $record = (new HttpExceptionRecord)->setRawAttributes(["occurred_at" => $raw, "status" => 500], true);
            $this->assertSame($raw, $record->getRawOriginal("occurred_at"));

            if($expected === null) {

                $this->assertNull($record->occurred_at);

            }else {

                $this->assertInstanceOf(CarbonImmutable::class, $record->occurred_at);
                $this->assertSame(0, $record->occurred_at->getOffset());
                $this->assertSame($expected, $record->occurred_at->toJSON());

            }

            $this->assertSame($expected, $record->toArray()["occurred_at"]);
            $this->assertSame($expected, json_decode($record->toJson(), true, flags: JSON_THROW_ON_ERROR)["occurred_at"]);

        }finally {

            date_default_timezone_set($previousTimezone);

        }

    }

}
