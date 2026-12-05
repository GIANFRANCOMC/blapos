<?php

declare(strict_types=1);

namespace App\Services\System\Organizations\Companies;

use App\Helpers\System\{Numbers};
use App\Models\System\Organizations\{CompanySetting};
use App\Services\System\Tenancy\{TenantCompanyContext, TenantContext};
use Illuminate\Support\Facades\{Schema};

final class CompanySettingService {

    public const INTERNAL_CODE_PREFIXES = "internal_code_prefixes";

    public const TRANSFER_REFERENCE_PREFIX_KEY = "inventory_transfer";

    public const DEFAULT_TRANSFER_REFERENCE_PREFIX = "TRAS";

    public const INVENTORY_POLICIES = "inventory";

    public const CUSTOMER_ATTENDANCE = "customer_attendance";

    public const SUBSCRIPTIONS = "subscriptions";

    public const DEFAULT_ATTENDANCE_LIMIT_PER_DAY_KEY = "default_attendance_limit_per_day";

    public const DEFAULT_ATTENDANCE_LIMIT_PER_DAY = 1;

    public const CASH = "cash";

    public const SALES = "sales";

    public const PURCHASES = "purchases";

    public const EXTERNAL_API = "external_api";

    public const LOYALTY = "loyalty";

    public const REPORTS = "reports";

    public const CATALOG = "catalog";
    public const MAX_IMAGES_PER_ITEM = "max_images_per_item";
    public const CATALOG_IMAGE_HARD_LIMIT = 10;

    private const DEFAULT_INTERNAL_CODE_PREFIXES = [
        self::TRANSFER_REFERENCE_PREFIX_KEY => self::DEFAULT_TRANSFER_REFERENCE_PREFIX,
        "product" => "PROD",
        "service" => "SERV",
        "subscription" => "MEMB",
        "brand" => "MAR",
        "category" => "CAT",
        "branch" => "SUC",
        "asset" => "ACT",
    ];

    private const DEFAULT_INVENTORY_POLICIES = [
        "allow_negative_stock_on_sale" => false,
        "restore_stock_on_sale_cancellation" => false,
        "restore_stock_on_purchase_cancellation" => false,
        "valuation_method" => "weighted_average",
        "stock_alert_email_enabled" => false,
        "stock_alert_email_to" => null,
    ];

    private const DEFAULT_CUSTOMER_ATTENDANCE = [
        "daily_limit_scope" => "branch",
        "biometric_duplicate_tolerance_seconds" => 10,
        "allow_automatic_checkout" => false,
        "max_active_hours" => 20,
        "auto_close_stale_enabled" => true,
        "auto_close_after_time" => "01:00",
        "auto_close_end_time" => "23:50",
        "retention_months" => 5,
    ];

    private const DEFAULT_SUBSCRIPTIONS = [
        "overlap_policy" => "block",
        "send_welcome_email_on_sale" => true,
        self::DEFAULT_ATTENDANCE_LIMIT_PER_DAY_KEY => self::DEFAULT_ATTENDANCE_LIMIT_PER_DAY,
    ];

    private const DEFAULT_CASH = [
        "require_open_session_on_sale" => false,
    ];

    private const DEFAULT_SALES = [
        "default_payment_modality" => "paid_now",
        "installment_extra_percentage" => 0,
    ];

    private const DEFAULT_PURCHASES = [
        "default_payment_modality" => "paid_now",
        "installment_extra_percentage" => 0,
    ];

    private const DEFAULT_EXTERNAL_API = [
        "document_lookup_monthly_warning_threshold" => 80,
    ];

    private const DEFAULT_LOYALTY = [
        "enabled" => false,
        "reverse_points_on_sale_cancellation" => true,
    ];

    private const DEFAULT_REPORTS = [
        "sale_share_ttl_minutes" => 4320,
    ];

    private static array $groupCache = [];

    public static function group(string $group): array {

        $cacheKey = self::cachePrefix().$group;

        if(array_key_exists($cacheKey, self::$groupCache)) {

            return self::$groupCache[$cacheKey];

        }

        $values = match ($group) {
            self::INTERNAL_CODE_PREFIXES => self::DEFAULT_INTERNAL_CODE_PREFIXES,
            self::INVENTORY_POLICIES => self::DEFAULT_INVENTORY_POLICIES,
            self::CUSTOMER_ATTENDANCE => self::DEFAULT_CUSTOMER_ATTENDANCE,
            self::SUBSCRIPTIONS => self::DEFAULT_SUBSCRIPTIONS,
            self::CASH => self::DEFAULT_CASH,
            self::SALES => self::DEFAULT_SALES,
            self::PURCHASES => self::DEFAULT_PURCHASES,
            self::EXTERNAL_API => self::DEFAULT_EXTERNAL_API,
            self::LOYALTY => self::DEFAULT_LOYALTY,
            self::REPORTS => self::DEFAULT_REPORTS,
            self::CATALOG => [self::MAX_IMAGES_PER_ITEM => self::CATALOG_IMAGE_HARD_LIMIT],
            Numbers::SETTINGS_GROUP => Numbers::DEFAULTS,
            default => []
        };

        if(!Schema::hasTable("company_settings")) {

            return self::$groupCache[$cacheKey] = $values;

        }

        $companyId = app(TenantCompanyContext::class)->idOrNull();

        if($companyId === null) {

            return self::$groupCache[$cacheKey] = $values;

        }

        $settings = CompanySetting::query()
            ->where("company_id", $companyId)
            ->where("group", $group)
            ->where("status", "active")
            ->orderBy("id")
            ->get(["key", "value", "value_type"]);

        foreach($settings as $setting) {

            if(Numbers::isPrecisionSetting($group, $setting->key)) {

                $values[Numbers::PRECISION_KEY] = Numbers::normalizePrecision($setting->value);

            }elseif($group === Numbers::SETTINGS_GROUP && in_array($setting->key, ["default_min_value", "default_max_value"], true)) {

                $values[$setting->key] = $setting->value;

            }else {

                $values[$setting->key] = self::castValue($setting->value, $setting->value_type);

            }

        }

        return self::$groupCache[$cacheKey] = $values;

    }

    public static function value(string $group, string $key, mixed $default = null): mixed {

        $values = self::group($group);

        return array_key_exists($key, $values) ? $values[$key] : $default;

    }

    public static function catalogImageLimit(): int {
        $value = self::value(self::CATALOG, self::MAX_IMAGES_PER_ITEM, self::CATALOG_IMAGE_HARD_LIMIT);
        if(!is_int($value) && !is_string($value)) return self::CATALOG_IMAGE_HARD_LIMIT;
        $limit = filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => self::CATALOG_IMAGE_HARD_LIMIT]]);
        return $limit === false ? self::CATALOG_IMAGE_HARD_LIMIT : $limit;
    }

    public static function clearCache(): void {

        self::$groupCache = [];

    }

    private static function cachePrefix(): string {

        return app(TenantContext::class)->cacheNamespace().":company_settings:";

    }

    private static function castValue(?string $value, string $type): mixed {

        return match ($type) {
            "boolean" => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            "integer" => $value === null ? null : (int) $value,
            "decimal" => $value === null ? null : (float) $value,
            "json" => $value === null ? null : json_decode($value, true),
            default => $value
        };

    }

}
