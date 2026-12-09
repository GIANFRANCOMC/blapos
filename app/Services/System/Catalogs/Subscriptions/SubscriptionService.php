<?php

declare(strict_types=1);

namespace App\Services\System\Catalogs\Subscriptions;

use App\Services\System\Catalogs\{CatalogCursorPagination, CatalogCursorPaginator, OfferingAttributes};

use App\Helpers\System\{TranslationHelper, Utilities};
use App\Models\System\Catalogs\{Item};
use App\Services\System\Catalogs\Categories\{CategoryItemService};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use Illuminate\Contracts\Pagination\{LengthAwarePaginator};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};

/**
 * Service class for managing module operations
 * Handles business logic for creating and updating records
 */
class SubscriptionService {

    /**
     * Translation namespace for module
     */
    private const TRANSLATION_NAMESPACE = "System.Catalogs.subscription";

    /**
     * Allowed fields for record creation and update
     */
    private const ALLOWED_FIELDS = [
        "image_urls",
        "internal_code",
        "name",
        "description",
        "price",
        "price_includes_tax",
        "igv_exempt",
        "min_price",
        "max_price",
        "commission_type",
        "commission_value",
        "currency_id",
        "duration_type",
        "duration_value",
        "capacity_control_enabled",
        "capacity_limit",
        "attendance_limit_per_day",
        "expires_at",
        "benefits",
        "restrictions",
        "see_my_web",
        "see_my_web_price",
        "status",
    ];

    /**
     * Searchable fields for filtering
     */
    private const SEARCHABLE_FIELDS = [
        "internal_code",
        "name",
        "description",
        "price",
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
     * Create a new record
     *
     * @param  array  $data Input data
     * @param  int|null  $userId User creating the record
     * @return Item|null Created record instance or null on failure
     *
     * @throws Exception
     */
    public static function create(array $data, int $userId): ?Item {

        $data["attendance_limit_per_day"] ??= self::defaultAttendanceLimitPerDay();
        $item = null;

        DB::transaction(function() use ($data, $userId, &$item) {

            // Prepare data with only allowed fields
            $itemData = OfferingAttributes::forCreate("subscription", $data, $userId, self::ALLOWED_FIELDS);

            // Create the record

            $item = Item::create($itemData);

            // Sync categories

            if(isset($data["categories"]) && is_array($data["categories"])) {

                CategoryItemService::sync($item->id, $data["categories"], $userId);

            }

        });

        return $item;

    }

    /**
     * Update an existing record
     *
     * @param  Item  $item Record instance to update
     * @param  array  $data Input data
     * @param  int|null  $userId User updating the record
     * @return Item Updated record instance
     */
    public static function update(Item $item, array $data, int $userId): Item {

        if(array_key_exists("attendance_limit_per_day", $data)) {

            $data["attendance_limit_per_day"] ??= self::defaultAttendanceLimitPerDay();

        }

        DB::transaction(function() use ($item, $data, $userId) {

            // Prepare update data with only changed fields
            $updateData = OfferingAttributes::forUpdate($item, $data, self::ALLOWED_FIELDS);

            // Only update if there are changes

            if(!empty($updateData)) {

                $updateData["updated_at"] = now();
                $updateData["updated_by"] = $userId;
                $item->update($updateData);

            }

            // Sync categories

            if(isset($data["categories"]) && is_array($data["categories"])) {

                CategoryItemService::sync($item->id, $data["categories"], $userId);

            }

        });

        return $item->fresh(["currency", "categoryItems"]);

    }

    private static function defaultAttendanceLimitPerDay(): ?int {

        return CompanySettingService::value(
            CompanySettingService::SUBSCRIPTIONS,
            CompanySettingService::DEFAULT_ATTENDANCE_LIMIT_PER_DAY_KEY
        );

    }

    /**
     * Find record by ID and company ID
     *
     * @param  int  $id Record
     * @param  array|null  $statuses Filter by statuses (e.g. ["active"], ["active", "inactive"])
     * @param  array  $relations Relations to eager load
     */
    public static function findByIdInTenant(int $id, ?array $statuses = ["active"], array $relations = ["currency", "categoryItems"]): ?Item {

        $query = Item::where("id", $id)
            ->where("type", "subscription");

        if($statuses !== null && !empty($statuses)) {

            $query->whereIn("status", $statuses);

        }

        if($relations !== null && !empty($relations)) {

            $query->with($relations);

        }

        return $query->first();

    }

    public static function getCursorList(array $filters, int $perPage, int $actorId, int $sessionVersion, ?string $cursor = null): CatalogCursorPaginator {

        return CatalogCursorPagination::paginate(fn() => self::getFilteredListQuery($filters), "subscriptions", $filters, $perPage, $actorId, $sessionVersion, $cursor);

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

    public static function getFilteredListQuery(array $filters = [], bool $withCategoryNames = false): Builder {

        Item::expireActiveItems();

        $relations = $withCategoryNames
            ? ["currency", "categoryItems.category"]
            : ["currency", "categoryItems"];

        $query = Item::query()
            ->where("type", "subscription")
            ->with($relations);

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

}
