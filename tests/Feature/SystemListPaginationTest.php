<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\System\Pagination\SystemListPagination;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDO;
use Tests\Support\HttpTrustState;
use Tests\TestCase;

final class SystemListPaginationTest extends TestCase {

    private const HOST = "system.test";

    private Connection $cursorDatabase;
    private ?HttpTrustState $httpTrust = null;

    protected function setUp(): void {
        parent::setUp();
        if(!in_array("sqlite", PDO::getAvailableDrivers(), true)) self::markTestSkipped("The isolated cursor fixture requires PDO SQLite.");
        $this->httpTrust = new HttpTrustState;
        Request::setTrustedHosts(['^'.preg_quote(self::HOST, '/').'$']);
        config(["database.connections.system_cursor_fixture" => ["driver" => "sqlite", "database" => ":memory:", "prefix" => ""]]);
        $this->cursorDatabase = DB::connection("system_cursor_fixture");
        $this->cursorDatabase->getSchemaBuilder()->create("directory_rows", function(Blueprint $table) {
            $table->id();
            $table->string("name");
            $table->date("due_date")->nullable();
            $table->boolean("settled");
        });
        for($id = 1; $id <= 28; $id++) {
            $this->cursorDatabase->table("directory_rows")->insert([
                "id" => $id, "name" => $id < 26 ? "Mismo nombre" : "Otro nombre",
                "due_date" => $id <= 14 ? null : "2026-12-09", "settled" => $id > 25,
            ]);
        }
    }

    protected function tearDown(): void {
        try {
            DB::purge("system_cursor_fixture");
        } finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_mixed_directions_null_keys_and_transformed_rows_navigate_without_count_or_offset(): void {
        $orders = [
            ["column" => $this->cursorDatabase->raw("CASE WHEN settled = 1 THEN 1 ELSE 0 END"), "key" => "__cursor_priority", "direction" => "asc"],
            ["column" => "due_date", "direction" => "asc"],
            ["column" => "id", "direction" => "desc"],
        ];
        $query = fn() => $this->cursorDatabase->table("directory_rows")->where("name", "Mismo nombre");
        $ids = fn($page) => array_column($page->toArray()["data"], "id");

        $this->useRequest(["name" => "Mismo nombre", "page" => 2], 7);
        $legacy = SystemListPagination::paginate($query()->orderBy("id"), 5);
        self::assertSame(25, $legacy->total());
        self::assertSame(range(6, 10), $ids($legacy));

        $this->cursorDatabase->enableQueryLog();
        $filters = ["pagination" => "cursor", "name" => "Mismo nombre"];
        $this->useRequest($filters, 7);
        $first = SystemListPagination::paginate($query(), 20, ["*"], "page", null, $orders);
        $payload = $first->toArray();
        self::assertSame(range(14, 5), $ids($first));
        self::assertNull($payload["prev_cursor"]);
        self::assertArrayNotHasKey("total", $payload);
        self::assertArrayNotHasKey("__cursor_priority", (array) $payload["data"][0]);

        $first->through(fn($row) => ["id" => $row->id]);
        self::assertSame($payload["next_cursor"], $first->toArray()["next_cursor"]);
        $this->useRequest($filters + ["cursor" => $payload["next_cursor"]], 7);
        $second = SystemListPagination::paginate($query(), 20, ["*"], "page", null, $orders);
        self::assertSame([...range(4, 1), ...range(25, 20)], $ids($second));

        $this->useRequest($filters + ["cursor" => $second->toArray()["next_cursor"]], 7);
        $last = SystemListPagination::paginate($query(), 20, ["*"], "page", null, $orders);
        self::assertSame(range(19, 15), $ids($last));
        self::assertNull($last->toArray()["next_cursor"]);

        $this->useRequest($filters + ["cursor" => $last->toArray()["prev_cursor"]], 7);
        $back = SystemListPagination::paginate($query(), 20, ["*"], "page", null, $orders);
        self::assertSame($ids($second), $ids($back));
        $this->useRequest($filters + ["cursor" => $back->toArray()["prev_cursor"]], 7);
        self::assertSame($ids($first), $ids(SystemListPagination::paginate($query(), 20, ["*"], "page", null, $orders)));

        foreach($this->cursorDatabase->getQueryLog() as $entry) {
            self::assertDoesNotMatchRegularExpression('/\bcount\s*\(|\boffset\b/i', $entry["query"]);
        }
    }

    public function test_tokens_are_bound_to_filters_route_and_actor_before_the_directory_query(): void {
        $query = fn() => $this->cursorDatabase->table("directory_rows")->orderBy("name");
        $filters = ["pagination" => "cursor", "status" => "active"];
        $this->useRequest($filters, 7);
        $token = SystemListPagination::paginate($query(), 10)->toArray()["next_cursor"];
        self::assertNotNull($token);
        foreach([
            [$filters + ["cursor" => "invalid"], 7, "/system/records/1"],
            [array_replace($filters, ["status" => "inactive", "cursor" => $token]), 7, "/system/records/1"],
            [$filters + ["cursor" => $token], 8, "/system/records/1"],
            [$filters + ["cursor" => $token], 7, "/system/records/2"],
        ] as $index => [$params, $actor, $path]) {
            $this->useRequest($params, $actor, $path);
            try {
                SystemListPagination::paginate($query(), 10);
                self::fail("Expected a cursor validation error in case {$index}.");
            } catch(ValidationException $failure) {
                self::assertArrayHasKey("cursor", $failure->errors());
            }
        }
    }

    private function useRequest(array $query, int $actor, string $path = "/system/records/1"): void {
        $request = Request::create("https://".self::HOST.$path, "GET", $query);
        $this->app->instance("request", $request);
        $request->setUserResolver(fn() => new GenericUser(["id" => $actor, "session_version" => 2]));
    }
}
