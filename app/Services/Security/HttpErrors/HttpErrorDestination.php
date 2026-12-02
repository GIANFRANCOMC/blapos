<?php

declare(strict_types=1);

namespace App\Services\Security\HttpErrors;

use App\Models\System\Tenancy\{TenantDatabase};
use Illuminate\Support\{Str};

/** Immutable, request-owned destination; never inferred from the mutable default connection. */
final class HttpErrorDestination {

    public const ATTRIBUTE = "blapos.http_error_destination";

    private function __construct(public readonly string $type, public readonly ?string $tenantUuid = null) {

    }

    public static function central(): self {

        return new self("central");

    }

    public static function tenant(TenantDatabase $tenant): self {

        $uuid = (string) $tenant->getRawOriginal("public_id");
        $database = (string) $tenant->getRawOriginal("database_name");
        $validDatabase = preg_match("/^[a-zA-Z0-9_]+\$/D", $database) === 1
            && (!config("tenancy.enforce_database_prefix", true) || str_starts_with($database, (string) config("tenancy.database_prefix", "blapos_tenant_")));

        // Invalid tenant metadata must never turn a tenant event into a central/previous-tenant write.
        return new self(Str::isUuid($uuid) && $validDatabase ? "tenant" : "unresolved", Str::isUuid($uuid) ? strtolower($uuid) : null);

    }

    public function toArray(): array {

        return ["type" => $this->type, "tenant_uuid" => $this->tenantUuid];

    }

}
