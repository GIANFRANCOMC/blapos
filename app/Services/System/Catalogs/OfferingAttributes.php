<?php

declare(strict_types=1);

namespace App\Services\System\Catalogs;

use App\Helpers\System\{Numbers};
use App\Models\System\Catalogs\{Item};
use InvalidArgumentException;

final class OfferingAttributes {

    public static function forCreate(string $type, array $data, int $userId, array $allowedFields): array {
        $attributes = [
            "type" => $type,
            "brand_id" => null,
            "barcode" => null,
            "capacity_used" => 0,
            "status" => $data["status"] ?? "active",
            "created_at" => now(),
            "created_by" => $userId,
        ];

        foreach($allowedFields as $field) {
            if(array_key_exists($field, $data)) {
                $attributes[$field] = self::normalizeField($field, $data[$field], (bool) ($data["see_my_web"] ?? false));
            }
        }
        if((bool) ($attributes["igv_exempt"] ?? false)) {
            $attributes["price_includes_tax"] = false;
        }

        return self::normalizeCapacity($attributes);
    }

    public static function forUpdate(Item $item, array $data, array $allowedFields): array {
        $attributes = [];
        $published = (bool) ($data["see_my_web"] ?? $item->see_my_web);
        foreach($allowedFields as $field) {
            if(!array_key_exists($field, $data)) continue;
            $value = self::normalizeField($field, $data[$field], $published);
            if($value !== $item->$field) $attributes[$field] = $value;
        }
        foreach(["brand_id", "barcode"] as $field) {
            if($item->$field !== null) $attributes[$field] = null;
        }
        if((bool) ($attributes["igv_exempt"] ?? $item->igv_exempt ?? false)) {
            $attributes["price_includes_tax"] = false;
        }

        $attributes = self::normalizeCapacity($attributes);
        $capacityEnabled = (bool) ($attributes["capacity_control_enabled"] ?? $item->capacity_control_enabled);
        $capacityLimit = array_key_exists("capacity_limit", $attributes) ? (int) $attributes["capacity_limit"] : (int) $item->capacity_limit;
        if($capacityEnabled && $capacityLimit < (int) $item->capacity_used) {
            throw new InvalidArgumentException("El límite de cupos no puede ser menor que los cupos ya vendidos.");
        }

        return $attributes;
    }

    private static function normalizeField(string $field, mixed $value, bool $published): mixed {
        return match($field) {
            "min_price", "max_price" => Numbers::compare($value, 0) <= 0 ? null : $value,
            "see_my_web_price" => $published ? ($value ?? false) : false,
            default => $value,
        };
    }

    private static function normalizeCapacity(array $attributes): array {
        if(!array_key_exists("capacity_control_enabled", $attributes)) return $attributes;
        $enabled = (bool) $attributes["capacity_control_enabled"];
        $attributes["capacity_control_enabled"] = $enabled;
        if($enabled) {
            $attributes["capacity_limit"] = max(1, (int) ($attributes["capacity_limit"] ?? 1));
        }else {
            $attributes["capacity_limit"] = null;
            $attributes["capacity_used"] = 0;
        }

        return $attributes;
    }
}
