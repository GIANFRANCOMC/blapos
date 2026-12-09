<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Tracking;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use Illuminate\Support\Facades\{URL};

final class PublicAttendanceLinkService {

    public const DEFAULT_MINUTES = 1440;

    /** @return array{url: string, expires_at: string}|null */
    public static function create(User $actor, int $branchId, int $minutes = self::DEFAULT_MINUTES): ?array {

        $company = app(TenantCompanyContext::class)->get();
        $branch = $company->branches()->getQuery()->whereKey($branchId);
        if($company->status !== "active" || !AccessScopeService::applyToQuery($branch, $actor, AccessScopeService::BRANCH)->exists()) {
            return null;
        }

        $expiresAt = now()->addMinutes(max(5, min($minutes, 10080)));

        return [
            "url" => URL::temporarySignedRoute("guest.tracking_attendances.signed", $expiresAt, [
                "company_slug" => $company->slug,
                "branch" => $branchId,
            ]),
            "expires_at" => $expiresAt->toIso8601String(),
        ];
    }

}
