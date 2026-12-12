<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exports\System\Organizations\{UserListExport};
use App\Services\System\Organizations\Branches\{BranchService};
use App\Services\System\Organizations\Users\{UserService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Hash};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class SystemOrganizationListOrderTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
    }

    public function test_branch_sort_filters_the_dataset_before_selecting_a_page(): void {
        $companyId = DB::table("companies")->value("id");
        foreach(["Delta Orden", "Alfa Orden", "Zulu", "Beta Orden"] as $index => $name) {
            DB::table("branches")->insert([
                "company_id" => $companyId,
                "internal_code" => "SORT-SUC-{$index}",
                "name" => $name,
                "status" => "active",
            ]);
        }

        $filters = ["filter_by" => "name", "word" => "Orden"];
        $ascending = BranchService::getPaginatedList($filters + ["sort_direction" => "asc"], 1);
        $descending = BranchService::getPaginatedList($filters + ["sort_direction" => "desc"], 1);

        $this->assertSame(3, $ascending->total());
        $this->assertSame(3, $descending->total());
        $this->assertSame("Alfa Orden", $ascending->items()[0]->name);
        $this->assertSame("Delta Orden", $descending->items()[0]->name);
    }

    public function test_collaborators_export_preserves_the_applied_filter_and_global_order(): void {
        $user = DB::table("users")->where("email", "admin@example.test")->first();
        $password = Hash::make("password");
        foreach(["Beta Orden", "Alfa Orden", "Zulu", "Delta Orden"] as $index => $name) {
            DB::table("users")->insert([
                "role_id" => $user->role_id,
                "identity_document_type_id" => $user->identity_document_type_id,
                "document_number" => (string) (88000000 + $index),
                "name" => $name,
                "email" => "sort-{$index}@example.test",
                "password" => $password,
                "status" => "active",
            ]);
        }

        $filters = ["filter_by" => "name", "word" => "Orden", "sort_direction" => "desc"];
        $page = UserService::getPaginatedList($filters, 1);
        $export = new UserListExport($filters);

        $this->assertSame(3, $page->total());
        $this->assertSame("Delta Orden", $page->items()[0]->name);
        $this->assertSame(["Delta Orden", "Beta Orden", "Alfa Orden"], $export->query()->pluck("name")->all());
    }

}
