<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\{QueryException};
use Illuminate\Foundation\Testing\{DatabaseMigrations};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerHistoryIndexMigrationTest extends TestCase {

    use DatabaseMigrations;
    use ProvisionsSystemDatabase;

    private const INDEXES = [
        "sales_header" => ["sales_customer_history_idx", "sales_customer_serie_history_idx"],
        "subscriptions" => ["subscriptions_customer_history_idx", "subscriptions_customer_branch_history_idx", "subscriptions_customer_validity_idx"],
        "attendances" => ["attendances_customer_history_idx", "attendances_customer_branch_history_idx"],
    ];

    protected function beforeRefreshingDatabase(): void {

        $this->assertSame("testing", app()->environment());
        $this->assertSame("mysql", DB::connection()->getDriverName());
        $this->assertSame("blapos_testing", DB::connection()->getDatabaseName());
        $this->assertSame("blapos_testing", DB::selectOne("SELECT DATABASE() AS name")->name);

    }

    public function test_index_rollback_cycles_preserve_data_and_active_customer_foreign_keys(): void {

        $this->provisionSystemDatabase();
        $customer = (int) DB::table("customers")->value("id");
        $branch = (int) DB::table("branches")->value("id");
        $records = [];
        foreach(["subscriptions", "attendances"] as $table) {
            $data = ["customer_id" => $customer, "branch_id" => $branch,
                "start_date" => now()->subHour(), "end_date" => now()->addHour()];
            if($table === "subscriptions") $data["attendance_limit_per_day"] = 1;
            $records[$table] = (int) DB::table($table)->insertGetId($data);
        }
        $foreignKeys = $this->customerForeignKeys();
        $this->assertCount(3, $foreignKeys);
        $migration = require database_path("migrations/2026_12_02_000004_customer_history_indexes.php");
        $applied = true;
        $this->assertHistoryIndexes(true);

        try {
            for($cycle = 0; $cycle < 2; $cycle++) {
                $migration->down();
                $applied = false;
                $this->assertHistoryIndexes(false);
                $this->assertSame($foreignKeys, $this->customerForeignKeys());
                $this->assertSame(1, (int) DB::selectOne("SELECT @@FOREIGN_KEY_CHECKS AS enabled")->enabled);
                foreach($records as $table => $id) {
                    $this->assertSame($customer, (int) DB::table($table)->where("id", $id)->value("customer_id"));
                    $this->assertContains($table."_customer_id_foreign", $this->indexNames($table));
                    try {
                        DB::table($table)->where("id", $id)->update(["customer_id" => PHP_INT_MAX]);
                        $this->fail("Rollback must retain the customer foreign key on ".$table);
                    }catch(QueryException $failure) {
                        $this->assertSame(1452, (int) $failure->errorInfo[1]);
                        $this->assertStringContainsString($table."_customer_id_foreign", $failure->getMessage());
                    }
                }
                if($cycle === 0) {
                    $migration->up();
                    $applied = true;
                    $this->assertHistoryIndexes(true);
                }
            }
        }finally {
            // DatabaseMigrations will perform the final normal batch rollback at teardown.
            if(!$applied) $migration->up();
        }

    }

    private function assertHistoryIndexes(bool $present): void {

        foreach(self::INDEXES as $table => $expected) {
            $actual = $this->indexNames($table);
            foreach($expected as $index) {
                if($present) $this->assertContains($index, $actual);
                else $this->assertNotContains($index, $actual);
            }
        }

    }

    private function indexNames(string $table): array {

        return DB::table("information_schema.statistics")->where("table_schema", DB::connection()->getDatabaseName())
            ->where("table_name", $table)->select("INDEX_NAME AS name")->distinct()->pluck("name")->all();

    }

    private function customerForeignKeys(): array {

        return DB::table("information_schema.key_column_usage")->where("table_schema", DB::connection()->getDatabaseName())
            ->whereIn("table_name", array_keys(self::INDEXES))->where("referenced_table_name", "customers")
            ->select(["TABLE_NAME AS source", "CONSTRAINT_NAME AS name", "COLUMN_NAME AS column", "REFERENCED_COLUMN_NAME AS target"])
            ->orderBy("table_name")->get()->map(static fn($row) => (array) $row)->all();

    }

}
