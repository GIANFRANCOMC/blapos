<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Branches;

use App\Helpers\System\{Utilities};
use App\Models\System\Assets\{AssetAssignment};
use App\Models\System\Organizations\{Branch};
use App\Services\System\Base\{CompanyReferenceDataService};
use App\Services\System\Pagination\{SystemListCursorPaginator, SystemListPagination};
use App\Services\System\Tenancy\{TenantCompanyContext};
use App\Services\System\Warehouses\Warehouses\{WarehouseService};
use Exception;
use Illuminate\Contracts\Pagination\{LengthAwarePaginator};
use Illuminate\Database\Eloquent\{Builder};
use Illuminate\Support\Facades\{DB};
use Illuminate\Validation\{ValidationException};

/**
 * Service class for managing module operations
 * Handles business logic for creating and updating records
 */
class BranchService {

    /**
     * Allowed fields for record creation and update
     */
    private const ALLOWED_FIELDS = [
        "internal_code",
        "name",
        "address",
        "reference",
        "telephone",
        "email",
        "capacity",
        "map_url",
        "status",
    ];

    /**
     * Searchable fields for filtering
     */
    private const SEARCHABLE_FIELDS = [
        "internal_code",
        "name",
        "address",
        "reference",
        "telephone",
        "email",
    ];

    /**
     * Prepare data for creation
     *
     * @param  array  $data Input data
     * @param  int  $userId User
     */
    private static function prepareBranchDataForCreate(array $data, int $userId): array {

        $branchData = [
            "company_id" => app(TenantCompanyContext::class)->id(),
            "status" => $data["status"] ?? Branch::STATUS_ACTIVE,
            "created_at" => now(),
            "created_by" => $userId,
        ];

        foreach(self::ALLOWED_FIELDS as $field) {

            if(isset($data[$field])) {

                $branchData[$field] = $data[$field];

            }

        }

        return $branchData;

    }

    /**
     * Create a new record
     *
     * @param  array  $data Input data
     * @param  int  $userId User creating the record
     * @return Branch|null Created record instance or null on failure
     *
     * @throws Exception
     */
    public static function create(array $data, int $userId): ?Branch {

        $branch = null;

        DB::transaction(function() use ($data, $userId, &$branch) {

            // Prepare data with only allowed fields
            $branchData = self::prepareBranchDataForCreate($data, $userId);

            // Create the record

            $branch = Branch::create($branchData);

            // Create related series for document types
            SerieService::createForBranch(
                $branch->id,
                $userId
            );

            // Create default warehouse
            WarehouseService::createDefaultForBranch($branch, $userId);

        });

        return $branch;

    }

    /**
     * Update an existing record
     *
     * @param  int  $branchId Record to update
     * @param  array  $data Input data
     * @param  int  $userId User updating the record
     * @return Branch|null Updated record, if accessible
     */
    public static function update(int $branchId, array $data, int $userId): ?Branch {

        return DB::transaction(function() use ($branchId, $data, $userId) {

            $branch = self::queryForActor($userId)->lockForUpdate()->find($branchId);
            if($branch === null) return null;

            $branch->fill(array_intersect_key($data, array_flip(self::ALLOWED_FIELDS)));
            if($branch->isDirty("status") && $branch->status === Branch::STATUS_INACTIVE
                && AssetAssignment::query()
                    ->where("branch_id", $branch->id)
                    ->whereIn("status", ["active", "maintenance"])
                    ->exists()) {

                throw ValidationException::withMessages([
                    "status" => ["Reasigna los activos de esta sucursal antes de inactivarla."],
                ]);

            }

            if($branch->isDirty()) {
                $nameChanged = $branch->isDirty("name");
                $branch->updated_by = $userId;
                $branch->save();
                if($nameChanged) {
                    WarehouseService::updateNamesForBranch($branch->fresh(["warehousesAll"]), $userId);
                }
            }

            return $branch->fresh();

        });

    }

    private static function queryForActor(?int $userId): Builder {
        $allowed = $userId === null ? null : CompanyReferenceDataService::forUser($userId)->allowedBranchIds();

        return Branch::query()->when($allowed !== null, fn(Builder $query) => $query->whereIn("id", $allowed));
    }

    public static function requireAccessibleBranch(int $branchId, int $userId): void {
        self::queryForActor($userId)->findOrFail($branchId, ["id"]);
    }

    /**
     * Get paginated list of records with filters
     *
     * @param  array  $filters Filter parameters (filter_by, word)
     * @param  int  $perPage Items per page
     */
    public static function getPaginatedList(array $filters = [], int $perPage = 15, ?int $userId = null): LengthAwarePaginator|SystemListCursorPaginator {

        $query = self::queryForActor($userId)
            ->with(["series.documentType", "warehouses"]);

        $status = $filters["status"] ?? null;
        if(in_array($status, Branch::STATUSES, true)) $query->where("status", $status);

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

        return SystemListPagination::paginate($query->orderBy("name", $direction)->orderBy("id", $direction), $perPage);

    }

}
