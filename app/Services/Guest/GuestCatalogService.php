<?php

declare(strict_types=1);

namespace App\Services\Guest;

use App\Models\Guest\{Category, Item};
use Illuminate\Database\Eloquent\{Builder, Collection};
use Illuminate\Pagination\{Cursor};

/**
 * Provides the public catalog exposed to a company's visitors.
 */
final class GuestCatalogService {

    private const PAGE_SIZE = 24;

    public static function catalogPage(?int $categoryId, ?Cursor $cursor): array {

        $items = Item::query()->published();
        $total = (clone $items)->count();

        if($categoryId !== null) {
            $items->whereHas("categories", fn(Builder $categories) => $categories->whereKey($categoryId));
        }

        // Explicit rank preserves the ENUM order when comparing cursor boundaries.
        $page = $items
            ->select([
                "id",
                "name",
                "description",
                "price",
                "min_price",
                "max_price",
                "currency_id",
                "type",
                "duration_type",
                "duration_value",
                "see_my_web_price",
                "status",
            ])
            ->selectRaw("(CASE items.type WHEN 'product' THEN 1 WHEN 'service' THEN 2 WHEN 'subscription' THEN 3 ELSE 0 END) as public_type_order")
            ->with(["currency", "categories"])
            ->orderByDesc("public_type_order")
            ->orderBy("name")
            ->orderBy("id")
            ->cursorPaginate(self::PAGE_SIZE, cursor: $cursor);

        foreach($page->items() as $item) {
            if(!$item->see_my_web_price) {
                unset($item->price, $item->min_price, $item->max_price, $item->currency);
            }
        }

        return [
            "records" => $page->items(),
            "total" => $total,
            "next_cursor" => $page->nextCursor()?->encode(),
            "previous_cursor" => $page->previousCursor()?->encode(),
        ];

    }

    public static function publicCategories(): Collection {

        return Category::query()
            ->active()
            ->withCount("publicItems as public_items_count")
            ->orderBy("name")
            ->get();

    }

}
