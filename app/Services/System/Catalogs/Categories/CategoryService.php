<?php

declare(strict_types=1);

namespace App\Services\System\Catalogs\Categories;

use App\Services\System\Catalogs\{CatalogCursorPagination, CatalogCursorPaginator};

use App\Helpers\System\{TranslationHelper, Utilities};
use App\Models\System\Catalogs\{Category};
use Illuminate\Contracts\Pagination\{LengthAwarePaginator};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};

/**
 * Service class for managing module operations
 * Handles business logic for creating and updating records
 */
class CategoryService {

    /**
     * Translation namespace for module
     */
    private const TRANSLATION_NAMESPACE = "System.Catalogs.category";

    /**
     * Allowed fields for record creation and update
     */
    private const ALLOWED_FIELDS = [
        "internal_code",
        "name",
        "description",
        "image_urls",
        "status",
    ];

    /**
     * Searchable fields for filtering
     */
    private const SEARCHABLE_FIELDS = [
        "internal_code",
        "name",
        "description",
    ];

    /**
     * Get translation with fallback
     *
     * @param  string  $key Translation key
     * @param  array  $replace Replacements
     */
    private static function trans(string $key, array $replace = []): string {

        return TranslationHelper::getWithFallback(self::TRANSLATION_NAMESPACE, $key, $replace);

    }

    /**
     * Prepare data for creation
     *
     * @param  array  $data Input data
     * @param  int  $userId User
     */
    private static function prepareCategoryDataForCreate(array $data, int $userId): array {

        $categoryData = [
            "status" => $data["status"] ?? "active",
            "created_at" => now(),
            "created_by" => $userId,
        ];

        foreach(self::ALLOWED_FIELDS as $field) {

            if(isset($data[$field])) {

                $categoryData[$field] = $data[$field];

            }

        }

        return $categoryData;

    }

    /**
     * Prepare data for update (only changed fields)
     *
     * @param  Category  $category Record instance
     * @param  array  $data Input data
     */
    private static function prepareCategoryDataForUpdate(Category $category, array $data): array {

        $updateData = [];

        foreach(self::ALLOWED_FIELDS as $field) {

            if(isset($data[$field])) {

                if($data[$field] !== $category->$field) {

                    $updateData[$field] = $data[$field];

                }

            }

        }

        return $updateData;

    }

    /**
     * Create a new record
     *
     * @param  array  $data Input data
     * @param  int|null  $userId User creating the record
     * @return Category|null Created record instance or null on failure
     *
     * @throws Exception
     */
    public static function create(array $data, int $userId): ?Category {

        $category = null;

        DB::transaction(function() use ($data, $userId, &$category) {

            // Prepare data with only allowed fields
            $categoryData = self::prepareCategoryDataForCreate($data, $userId);

            // Create the record

            $category = Category::create($categoryData);

        });

        return $category;

    }

    /**
     * Update an existing record
     *
     * @param  Category  $category Record instance to update
     * @param  array  $data Input data
     * @param  int|null  $userId User updating the record
     * @return Category Updated record instance
     */
    public static function update(Category $category, array $data, int $userId): Category {

        DB::transaction(function() use ($category, $data, $userId) {

            if(($data["status"] ?? null) === "inactive" && $category->status !== "inactive") {

                self::assertCategoryHasNoActiveItems(
                    (int) $category->id,
                    "No puedes inactivar una categoría asociada a ítems activos."
                );

            }

            // Prepare update data with only changed fields
            $updateData = self::prepareCategoryDataForUpdate($category, $data);

            // Only update if there are changes

            if(!empty($updateData)) {

                $updateData["updated_at"] = now();
                $updateData["updated_by"] = $userId;
                $category->update($updateData);

            }

        });

        return $category->fresh();

    }

    /**
     * Find record by ID in the current tenant
     *
     * @param  int  $id Record
     * @param  array|null  $statuses Filter by statuses (e.g. ["active"], ["active", "inactive"])
     * @param  array  $relations Relations to eager load
     */
    public static function findByIdInTenant(int $id, ?array $statuses = ["active"], array $relations = []): ?Category {

        $query = Category::where("id", $id);

        if($statuses !== null && !empty($statuses)) {

            $query->whereIn("status", $statuses);

        }

        if($relations !== null && !empty($relations)) {

            $query->with($relations);

        }

        return $query->first();

    }

    public static function getCursorList(array $filters, int $perPage, int $actorId, int $sessionVersion, ?string $cursor = null): CatalogCursorPaginator {

        return CatalogCursorPagination::paginate(fn() => self::getFilteredListQuery($filters), "categories", $filters, $perPage, $actorId, $sessionVersion, $cursor);

    }

    /**
     * Get paginated list of records with filters
     *
     * @param  array  $filters Filter parameters (filter_by, word)
     * @param  int  $perPage Items per page
     */
    public static function getPaginatedList(array $filters = [], int $perPage = 15): LengthAwarePaginator {

        return self::getFilteredListQuery($filters)->paginate($perPage)->appends([...$filters, "per_page" => $perPage]);

    }

    public static function getFilteredListQuery(array $filters = []): Builder {

        $query = Category::query()
            ->withCount([
                "items as active_products_count" => fn($builder) => $builder->whereHas("item", fn($itemQuery) => $itemQuery->where("status", "active")->where("type", "product")),
                "items as active_services_count" => fn($builder) => $builder->whereHas("item", fn($itemQuery) => $itemQuery->where("status", "active")->where("type", "service")),
                "items as active_subscriptions_count" => fn($builder) => $builder->whereHas("item", fn($itemQuery) => $itemQuery->where("status", "active")->where("type", "subscription")),
                "items as active_items_count" => function($builder) {

                    $builder->whereHas("item", function($itemQuery) {

                        $itemQuery->where("status", "active");

                    });

                },
            ]);

        // Apply filters

        if(in_array($filters["status"] ?? null, ["active", "inactive"], true)) {
            $query->where("status", $filters["status"]);
        }

        $filterBy = $filters["filter_by"] ?? null;

        $word = $filters["word"] ?? null;

        if(Utilities::isDefined($word) && Utilities::isDefined($filterBy)) {

            $searchTerm = Utilities::getWordSearch($word);

            if($filterBy === "all") {

                // Search across all searchable fields
                $query->where(function(Builder $q) use ($searchTerm) {

                    $searchableFields = self::SEARCHABLE_FIELDS;
                    $firstField = array_shift($searchableFields);

                    if($firstField) {

                        $q->where($firstField, "like", $searchTerm);

                    }

                    foreach($searchableFields as $field) {

                        $q->orWhere($field, "like", $searchTerm);

                    }

                });

            }elseif(in_array($filterBy, self::SEARCHABLE_FIELDS, true)) {

                // Search in specific field
                $query->where($filterBy, "like", $searchTerm);

            }

        }

        $direction = ($filters["sort_direction"] ?? null) === "desc" ? "desc" : "asc";
        return $query->orderBy("name", $direction)->orderBy("id", $direction);

    }

    public static function delete(int $categoryId): void {

        DB::transaction(function() use ($categoryId) {

            $category = Category::query()
                ->lockForUpdate()
                ->findOrFail($categoryId);
            self::assertCategoryHasNoActiveItems($categoryId, "No puedes eliminar una categoría asociada a ítems activos.");

            $category->delete();

        });

    }

    private static function assertCategoryHasNoActiveItems(int $categoryId, string $message): void {

        $hasActiveItems = DB::table("category_items")
            ->join("items", "items.id", "=", "category_items.item_id")
            ->where("category_items.category_id", $categoryId)
            ->where("category_items.status", "active")
            ->where("items.status", "active")
            ->exists();

        if($hasActiveItems) {

            throw new \DomainException($message);

        }

    }

}
