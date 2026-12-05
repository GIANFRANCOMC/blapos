<?php

declare(strict_types=1);

use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Tenancy\{TenantCompanyContext};
use App\Support\System\{NavigationOrder};
use Illuminate\Database\Migrations\{Migration};
use Illuminate\Support\Facades\{DB};

return new class extends Migration {
    public function up(): void {
        DB::transaction(function(): void {
            if(!DB::table("companies")->exists()) return;

            $companyId = app(TenantCompanyContext::class)->id();
            DB::table("companies")->where("id", $companyId)->lockForUpdate()->value("id");

            $items = DB::table("sub_sections")
                ->join("sections", "sections.id", "=", "sub_sections.section_id")
                ->join("menu_categories", "menu_categories.id", "=", "sections.menu_category_id")
                ->leftJoin("menu_groups", "menu_groups.id", "=", "sub_sections.menu_group_id")
                ->where("sub_sections.status", "active")
                ->where("sections.status", "active")
                ->where("menu_categories.status", "active")
                ->orderBy("sub_sections.id")
                ->get([
                    "sub_sections.id", "sub_sections.is_enabled_by_default", "sub_sections.order as item_order",
                    "sections.order as section_order", "menu_categories.order as category_order",
                    "menu_groups.order as group_order",
                ]);
            if($items->isEmpty()) return;

            $timestamp = now();
            $defaults = $items->reject(fn($item) => (bool) $item->is_enabled_by_default)->pluck("id");
            if($defaults->isNotEmpty()) {
                DB::table("sub_sections")->whereIn("id", $defaults)
                    ->update(["is_enabled_by_default" => true, "updated_at" => $timestamp]);
            }

            $statuses = DB::table("companies_sub_sections")->where("company_id", $companyId)
                ->whereIn("sub_section_id", $items->pluck("id"))->pluck("status", "sub_section_id");
            $changed = $items->reject(fn($item) => $statuses->get($item->id) === "active")->map(fn($item) => [
                "company_id" => $companyId,
                "sub_section_id" => (int) $item->id,
                "section_order" => NavigationOrder::section((int) $item->category_order, (int) $item->section_order),
                "sub_section_order" => NavigationOrder::item((int) $item->group_order, (int) $item->item_order),
                "status" => "active",
                "created_at" => $timestamp,
                "updated_at" => $timestamp,
            ]);
            if($changed->isNotEmpty()) {
                DB::table("companies_sub_sections")->upsert($changed->values()->all(),
                    ["company_id", "sub_section_id"], ["status", "updated_at"]);
            }

            if($defaults->isNotEmpty() || $changed->isNotEmpty()) {
                DB::afterCommit(static fn() => CompanySectionService::clearTenantCache());
            }
        });
    }

    public function down(): void {
        // Prior and subsequent module selections are tenant-specific.
    }
};
