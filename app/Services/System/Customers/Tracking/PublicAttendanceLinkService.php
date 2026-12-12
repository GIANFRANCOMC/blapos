<?php

declare(strict_types=1);

namespace App\Services\System\Customers\Tracking;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use Illuminate\Support\Facades\{URL};

final class PublicAttendanceLinkService {

    public const MIN_MINUTES = 5;
    public const DEFAULT_MINUTES = 1440;
    public const MAX_MINUTES = 10080;

    /** @return array{defaultMinutes: int, options: list<array{minutes: int, label: string}>} */
    public static function validityConfig(): array {

        return [
            "defaultMinutes" => self::DEFAULT_MINUTES,
            "options" => [
                ["minutes" => self::MIN_MINUTES, "label" => "5 minutos"],
                ["minutes" => 15, "label" => "15 minutos"],
                ["minutes" => 60, "label" => "1 hora"],
                ["minutes" => 240, "label" => "4 horas"],
                ["minutes" => 720, "label" => "12 horas"],
                ["minutes" => self::DEFAULT_MINUTES, "label" => "24 horas"],
                ["minutes" => 2880, "label" => "2 días"],
                ["minutes" => self::MAX_MINUTES, "label" => "7 días"],
            ],
        ];

    }

    /** @return array{url: string, expires_at: string}|null */
    public static function create(User $actor, int $branchId, int $minutes = self::DEFAULT_MINUTES): ?array {

        $company = app(TenantCompanyContext::class)->get();
        $branch = $company->branches()->getQuery()->whereKey($branchId);
        if($company->status !== "active" || !AccessScopeService::applyToQuery($branch, $actor, AccessScopeService::BRANCH)->exists()) {
            return null;
        }

        $expiresAt = now()->addMinutes(max(self::MIN_MINUTES, min($minutes, self::MAX_MINUTES)));

        return [
            "url" => URL::temporarySignedRoute("guest.tracking_attendances.signed", $expiresAt, [
                "company_slug" => $company->slug,
                "branch" => $branchId,
            ]),
            "expires_at" => $expiresAt->toIso8601String(),
        ];
    }

}
