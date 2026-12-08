<?php

declare(strict_types=1);

namespace App\Services\System\Catalogs;

use App\Services\System\Tenancy\{TenantContext};
use Closure;
use Illuminate\Contracts\Encryption\{DecryptException};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Pagination\{Cursor, Paginator};
use Illuminate\Support\Facades\{Crypt};
use Illuminate\Validation\{Rule, ValidationException};
use InvalidArgumentException;
use JsonException;

/** Signed keyset navigation confined to one catalog, tenant, actor, session and applied query. */
final class CatalogCursorPagination {

    private const FILTERS = [
        "products" => ["all", "internal_code", "barcode", "name", "description", "price", "brand"],
        "services" => ["all", "internal_code", "name", "description", "price"],
        "subscriptions" => ["all", "internal_code", "name", "description", "price"],
        "recipes" => ["all", "name", "internal_code", "barcode", "preparation_notes"],
        "categories" => ["all", "internal_code", "name", "description"],
        "brands" => ["all", "internal_code", "name", "description", "website_url"],
    ];

    public static function requestRules(string $resource): array {
        return [
            "filter_by" => ["nullable", Rule::in(self::filterFields($resource))],
            "word" => ["nullable", "string", "max:255"],
            "sort_by" => ["nullable", Rule::in([$resource === "recipes" ? "id" : "name"])],
            "per_page" => ["nullable", "integer", Rule::in([10])],
            "page" => ["nullable", "integer", "min:1", "max:1000000"],
        ];
    }

    public static function paginate(
        Builder|Closure $source,
        string $resource,
        array $filters,
        int $perPage,
        int $actorId,
        int $sessionVersion,
        ?string $token = null
    ): CatalogCursorPaginator {
        self::filterFields($resource);
        $perPage = max(1, min(50, $perPage));
        $filters = self::normalizedFilters($resource, $filters);
        $parameters = $resource === "recipes" ? ["id"] : ["name", "id"];
        $context = hash("sha256", json_encode([
            "domain" => "catalog-list", "resource" => $resource,
            "tenant" => app(TenantContext::class)->cacheNamespace(), "actor" => $actorId, "session" => $sessionVersion,
            "filters" => $filters, "sort_by" => $resource === "recipes" ? "id" : "name", "per_page" => $perPage,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $decoded = self::decode($token, $context, $parameters);
        $cursor = $decoded["cursor"];
        $direction = $filters["sort_direction"];
        if($cursor?->pointsToPreviousItems()) $direction = $direction === "asc" ? "desc" : "asc";
        $operator = $direction === "asc" ? ">" : "<";

        // Decode before invoking a query factory: invalid navigation must not trigger catalog expiration.
        $query = clone ($source instanceof Closure ? $source() : $source);
        $id = $query->getModel()->qualifyColumn("id");
        $query->reorder();
        if($resource === "recipes") {
            $query->orderBy($id, $direction);
            if($cursor !== null) $query->where($id, $operator, $cursor->parameter("id"));
        }else {
            $name = $query->getModel()->qualifyColumn("name");
            $query->orderBy($name, $direction)->orderBy($id, $direction);
            if($cursor !== null) {
                $query->where(fn($boundary) => $boundary
                    ->where($name, $operator, $cursor->parameter("name"))
                    ->orWhere(fn($sameName) => $sameName->where($name, $cursor->parameter("name"))->where($id, $operator, $cursor->parameter("id"))));
            }
        }

        return new CatalogCursorPaginator($query->limit($perPage + 1)->get(), $perPage, $cursor, [
            "path" => Paginator::resolveCurrentPath(), "parameters" => $parameters, "cursorName" => "cursor",
            "query" => array_filter($filters, fn($value) => $value !== null && $value !== "") + ["pagination" => "cursor", "per_page" => $perPage],
        ], $context, $decoded["expires"]);
    }

    public static function encode(Cursor $cursor, string $context, int $expires): string {
        $boundary = ["id" => (string) $cursor->parameter("id")];
        if(array_key_exists("name", $cursor->toArray())) $boundary["name"] = (string) $cursor->parameter("name");
        return Crypt::encryptString(json_encode([
            "v" => 1, "context" => $context, "expires" => $expires, "boundary" => $boundary, "next" => $cursor->pointsToNextItems(),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private static function normalizedFilters(string $resource, array $filters): array {
        return [
            "filter_by" => ($filters["filter_by"] ?? null) === "" ? null : ($filters["filter_by"] ?? null),
            "word" => (string) ($filters["word"] ?? ""),
            "status" => ($filters["status"] ?? null) === "" ? null : ($filters["status"] ?? null),
            "sort_direction" => $resource === "recipes"
                ? (($filters["sort_direction"] ?? null) === "asc" ? "asc" : "desc")
                : (($filters["sort_direction"] ?? null) === "desc" ? "desc" : "asc"),
        ];
    }

    private static function filterFields(string $resource): array {
        return self::FILTERS[$resource] ?? throw new InvalidArgumentException("Unknown commercial catalog.");
    }

    private static function decode(?string $token, string $context, array $parameters): array {
        if($token === null || $token === "") return ["cursor" => null, "expires" => time() + 3600];
        try {
            if(strlen($token) > 4096) throw self::invalid();
            $payload = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
        }catch(DecryptException|JsonException $failure) {
            throw self::invalid();
        }
        $boundary = is_array($payload) ? ($payload["boundary"] ?? null) : null;
        if(!is_array($payload) || ($payload["v"] ?? null) !== 1 || !is_string($payload["context"] ?? null)
            || !hash_equals($context, $payload["context"]) || !is_int($payload["expires"] ?? null) || $payload["expires"] < time()
            || !is_bool($payload["next"] ?? null) || !is_array($boundary)
            || !is_string($boundary["id"] ?? null) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $boundary["id"])
            || (strlen($boundary["id"]) === 20 && strcmp($boundary["id"], "18446744073709551615") > 0)
            || (in_array("name", $parameters, true) && (!is_string($boundary["name"] ?? null) || mb_strlen($boundary["name"]) > 255))
            || array_diff(array_keys($boundary), $parameters) !== []) throw self::invalid();

        return ["cursor" => new Cursor($boundary, $payload["next"]), "expires" => $payload["expires"]];
    }

    private static function invalid(): ValidationException {
        return ValidationException::withMessages(["cursor" => ["La página del catálogo cambió o venció. Vuelve a buscar."]]);
    }
}
