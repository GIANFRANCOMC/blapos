<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\{CarbonImmutable};
use Illuminate\Database\Eloquent\Casts\{Attribute};
use Illuminate\Database\Eloquent\{Model};

/** Read-only infrastructure record. Always select an explicit authorized connection at the boundary. */
final class HttpExceptionRecord extends Model {

    protected $table = "http_exceptions";

    public $timestamps = false;

    protected $guarded = ["*"];

    protected $hidden = ["error_uuid", "tenant_uuid"];

    protected $casts = ["status" => "integer", "source_line" => "integer"];

    protected function occurredAt(): Attribute {

        return Attribute::make(
            get: static fn(?string $value): ?CarbonImmutable => $value === null || $value === "" ? null : CarbonImmutable::parse($value, "UTC")
        );

    }

}
