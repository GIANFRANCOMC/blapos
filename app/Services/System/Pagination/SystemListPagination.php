<?php

declare(strict_types=1);

namespace App\Services\System\Pagination;

use App\Services\System\Tenancy\TenantContext;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\{Builder as EloquentBuilder, Model};
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\{Cursor, LengthAwarePaginator};
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use JsonException;

/** Opt-in keyset pagination for System directories with a deterministic SQL order. */
final class SystemListPagination {

    private const SIZE = 10;
    private const TTL = 3600;

    public static function requested(): bool {
        return request()->query("pagination") === "cursor";
    }

    public static function emptyPage(): array {
        return [
            "pagination_type" => "cursor", "data" => [], "path" => request()->url(), "per_page" => self::SIZE, "count" => 0,
            "next_cursor" => null, "prev_cursor" => null, "next_page_url" => null, "prev_page_url" => null,
            "has_next_page" => false, "has_previous_page" => false,
        ];
    }

    /** Explicit orders supply the underlying SQL expression and its selected cursor key. */
    public static function paginate(
        EloquentBuilder|Builder $query,
        int $perPage,
        array $columns = ["*"],
        string $pageName = "page",
        ?string $uniqueKey = null,
        array $cursorOrders = [],
        ?int $page = null,
        array $presentationParams = []
    ): LengthAwarePaginator|SystemListCursorPaginator {
        if(!self::requested()) return $query->paginate($perPage, $columns, $pageName, $page);

        $request = request();
        $input = $request->validate(["cursor" => ["nullable", "string", "max:4096"]]);
        $filters = self::canonicalFilters(Arr::except($request->query(), [$pageName, "page", "cursor", "pagination", "per_page"]));
        $actor = $request->user();
        $context = hash("sha256", serialize([
            "system-directory", $request->route()?->getName(), $request->url(),
            app(TenantContext::class)->cacheNamespace(), $actor?->getAuthIdentifier(), $actor?->session_version,
            $request->hasSession() ? $request->session()->getId() : null, self::SIZE, Arr::except($filters, $presentationParams),
        ]));

        $query = clone $query;
        $base = $query instanceof EloquentBuilder ? $query->getQuery() : $query;
        $uniqueKey ??= $query instanceof EloquentBuilder ? $query->getModel()->getQualifiedKeyName() : "id";
        $orders = self::orders($cursorOrders ?: ($base->orders ?? []), $uniqueKey);
        $keys = array_column($orders, "key");
        [$cursor, $expires] = self::decode($input["cursor"] ?? null, $context, $keys);

        foreach($orders as $order) {
            if(!$order["column"] instanceof Expression || !str_starts_with($order["key"], "__cursor_")) continue;
            if($base->columns === null) $query->select($columns);
            $grammar = $base->getGrammar();
            $query->selectRaw($order["column"]->getValue($grammar)." as ".$grammar->wrap($order["key"]));
        }
        $query->reorder();
        if($cursor?->pointsToPreviousItems()) {
            foreach($orders as &$order) $order["direction"] = $order["direction"] === "asc" ? "desc" : "asc";
            unset($order);
        }
        foreach($orders as $order) $query->orderBy($order["column"], $order["direction"]);
        if($cursor) self::restrict($query, $orders, $cursor);

        $items = $query->limit(self::SIZE + 1)->get($columns);
        $paginator = new SystemListCursorPaginator($items, self::SIZE, $cursor, [
            "path" => $request->url(), "parameters" => $keys, "cursorName" => "cursor",
            "query" => $filters + ["pagination" => "cursor", "per_page" => self::SIZE],
        ], static fn(Cursor $boundary) => self::encode($boundary, $context, $expires));

        $hidden = array_filter($keys, fn($key) => str_starts_with($key, "__cursor_"));
        foreach($paginator->getCollection() as $item) {
            if($item instanceof Model) $item->makeHidden($hidden);
            else foreach($hidden as $key) unset($item->{$key});
        }
        return $paginator;
    }

    private static function canonicalFilters(array $filters): array {
        if(!array_is_list($filters)) ksort($filters, SORT_STRING);
        return array_map(fn($value) => is_array($value) ? self::canonicalFilters($value) : $value, $filters);
    }

    private static function orders(array $orders, string $uniqueKey): array {
        foreach($orders as &$order) {
            $column = $order["column"] ?? null;
            if(!$column instanceof Expression && (!is_string($column) || !preg_match('/\A[A-Za-z_][A-Za-z0-9_.]*\z/D', $column))) {
                throw new InvalidArgumentException("A cursor requires an explicit SQL order column or expression.");
            }
            $order["key"] ??= is_string($column) ? $column : "";
            if($order["key"] === "" || !in_array($order["direction"] ?? null, ["asc", "desc"], true)) {
                throw new InvalidArgumentException("A cursor order requires a selected key and a direction.");
            }
        }
        unset($order);
        $columns = array_column($orders, "column");
        $unqualifiedKey = substr(strrchr(".".$uniqueKey, "."), 1);
        if(!in_array($uniqueKey, $columns, true) && !in_array($unqualifiedKey, $columns, true)) {
            $orders[] = ["column" => $uniqueKey, "key" => $uniqueKey, "direction" => end($orders)["direction"] ?? "asc"];
        }
        if(count(array_unique(array_column($orders, "key"))) !== count($orders)) {
            throw new InvalidArgumentException("Cursor order keys must be unique.");
        }
        return $orders;
    }

    private static function restrict(EloquentBuilder|Builder $query, array $orders, Cursor $cursor, int $index = 0): void {
        ["column" => $column, "key" => $key, "direction" => $direction] = $orders[$index];
        $value = $cursor->parameter($key);
        $query->where(function($edge) use ($column, $direction, $value, $orders, $cursor, $index) {
            // MariaDB and SQLite place NULL before values in ascending order.
            if($value === null) {
                if($direction === "asc") $edge->whereNotNull($column);
                else $edge->whereRaw("1 = 0");
            } elseif($direction === "asc") {
                $edge->where($column, ">", $value);
            } else {
                $edge->where($column, "<", $value)->orWhereNull($column);
            }

            if(isset($orders[$index + 1])) {
                $edge->orWhere(function($same) use ($column, $value, $orders, $cursor, $index) {
                    $same->where($column, "=", $value);
                    self::restrict($same, $orders, $cursor, $index + 1);
                });
            }
        });
    }

    private static function encode(Cursor $cursor, string $context, int $expires): string {
        $boundary = $cursor->toArray();
        unset($boundary["_pointsToNextItems"]);
        return Crypt::encryptString(json_encode([
            "v" => 1, "context" => $context, "expires" => $expires, "boundary" => $boundary, "next" => $cursor->pointsToNextItems(),
        ], JSON_THROW_ON_ERROR));
    }

    private static function decode(?string $token, string $context, array $keys): array {
        if($token === null) return [null, time() + self::TTL];
        try {
            $payload = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
        } catch(DecryptException|JsonException) {
            throw self::invalid();
        }
        $boundary = is_array($payload) ? ($payload["boundary"] ?? null) : null;
        if(($payload["v"] ?? null) !== 1 || !is_string($payload["context"] ?? null) || !hash_equals($context, $payload["context"])
            || !is_int($payload["expires"] ?? null) || $payload["expires"] < time() || !is_bool($payload["next"] ?? null)
            || !is_array($boundary) || array_diff(array_keys($boundary), $keys) || array_diff($keys, array_keys($boundary))
            || array_filter($boundary, fn($value) => $value !== null && !is_scalar($value))) {
            throw self::invalid();
        }
        return [new Cursor($boundary, $payload["next"]), $payload["expires"]];
    }

    private static function invalid(): ValidationException {
        return ValidationException::withMessages(["cursor" => ["La página cambió o venció. Vuelve al inicio para continuar."]]);
    }
}
