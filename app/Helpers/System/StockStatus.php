<?php

declare(strict_types=1);

namespace App\Helpers\System;

enum StockStatus: string {

    case Empty = "empty";
    case Low = "low";
    case Healthy = "healthy";

    public static function fromLevels(mixed $quantity, mixed $minimum): self {

        return match (true) {
            Numbers::compare($quantity, 0) <= 0 => self::Empty,
            Numbers::compare($quantity, $minimum) <= 0 => self::Low,
            default => self::Healthy,
        };

    }

    public static function forProduct(mixed $total, bool $hasWarehouseAlerts): self {

        return self::fromLevels($total, 0) === self::Empty
            ? self::Empty
            : ($hasWarehouseAlerts ? self::Low : self::Healthy);

    }

    public function label(): string {

        return TranslationHelper::get("System.Warehouses.stock_management", "stock_statuses.{$this->value}", locale: "es");
    }

    /** @return array<string, string> */
    public static function labels(): array {
        $labels = [];
        foreach(self::cases() as $status) {
            $labels[$status->value] = $status->label();
        }

        return $labels;

    }

}
