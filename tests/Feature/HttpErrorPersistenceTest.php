<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\{ErrorReference};
use App\Http\Middleware\{CorrelateHttpErrors, ResolveTenant, TrustHosts};
use App\Models\System\Tenancy\{TenantDatabase};
use App\Services\Security\HttpErrors\{HttpErrorDatabaseWriter, HttpErrorDestination, HttpErrorPersistenceService, HttpErrorSpool};
use App\Services\Security\{ErrorReferenceService};
use App\Services\System\Tenancy\{PlatformSupportService, TenantContext, TenantResolver};
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Http\{Request};
use Illuminate\Log\{LogManager, Logger};
use Illuminate\Routing\{Route as RoutingRoute};
use Illuminate\Support\Facades\{Cache, DB, Log, Route};
use Illuminate\Support\{Str};
use Mockery;
use Monolog\Handler\{TestHandler};
use Monolog\{Logger as MonologLogger};
use PDO;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpFoundation\{Response};
use Tests\{TestCase};

final class HttpErrorPersistenceTest extends TestCase {

    use RefreshDatabase;

    private string $directory;
    private HttpErrorSpool $spool;
    private HttpErrorPersistenceService $persistence;
    private TestHandler $logs;
    private array $sqlUuids = [];
    private ?PDO $inspection = null;

    protected function setUp(): void {

        parent::setUp();
        $this->assertSame("blapos_testing", DB::connection()->selectOne("SELECT DATABASE() AS db")->db);
        $this->directory = storage_path("framework/testing/http-error-persistence-".bin2hex(random_bytes(8)));
        mkdir($this->directory, 0700, true);
        config([
            "app.debug" => false,
            "error-persistence.enabled" => true,
            "error-persistence.spool_path" => $this->directory,
            "error-persistence.shards" => 1,
            "error-persistence.segments_per_shard" => 2,
            "error-persistence.segment_bytes" => 1048576,
            "error-persistence.batch_size" => 25,
            "error-persistence.drain_seconds" => 5,
            "error-persistence.cooldown_seconds" => 1,
            "database.connections.landlord" => array_replace(config("database.connections.mysql"), ["database" => "blapos_testing", "url" => null]),
            "tenancy.landlord_connection" => "landlord",
        ]);

        $this->withoutMiddleware([TrustHosts::class, ResolveTenant::class]);
        $this->app->instance(PlatformSupportService::class, new class {

            public function contact(): array {

                return ["email" => "support@example.test", "phone" => "+51 900 000 000", "phone_href" => "+51900000000"];

            }

        });
        app(TenantContext::class)->set(null);
        $this->logs = new TestHandler;
        Log::swap(new Logger(new MonologLogger("http-error-persistence-test", [$this->logs])));
        $this->spool = new class extends HttpErrorSpool {

            public array $checkpoints = [];
            public function checkpoint(string $name, string $value): void {

                try {

                    parent::checkpoint($name, $value);
                    $this->checkpoints[] = ["name" => $name, "value" => $value, "success" => true];

                }catch(\Throwable $failure) {

                    $this->checkpoints[] = ["name" => $name, "value" => $value, "failure" => get_class($failure).": ".$failure->getMessage()];
                    throw $failure;

                }

            }

        };

        $this->persistence = app(HttpErrorPersistenceService::class);

    }

    protected function tearDown(): void {

        try {

            if($this->inspection !== null && $this->sqlUuids !== []) {

                $statement = $this->inspection->prepare("DELETE FROM http_exceptions WHERE error_uuid=?");

                foreach($this->sqlUuids as $uuid) $statement->execute([hex2bin(str_replace("-", "", $uuid))]);

            }

            if(isset($this->directory)) {

                $root = realpath(storage_path("framework/testing"));
                $directory = realpath($this->directory);

                if($root === false || $directory === false || dirname($directory) !== $root || !str_starts_with(basename($directory), "http-error-persistence-")) throw new RuntimeException("Unsafe test spool cleanup.");

                foreach(scandir($directory) as $name) {

                    if(in_array($name, [".", ".."], true)) continue;
                    $file = $directory.DIRECTORY_SEPARATOR.$name;

                    if(!is_file($file) || is_link($file)) throw new RuntimeException("Unexpected test spool entry.");
                    unlink($file);

                }

                foreach(get_resources("stream") as $stream) {

                    $uri = str_replace("\\", "/", (string) (stream_get_meta_data($stream)["uri"] ?? ""));
                    $this->assertFalse(str_starts_with(strtolower($uri), strtolower(str_replace("\\", "/", $directory))."/"), "An application spool stream remains open: ".basename($uri));

                }
                $removed = false;

                foreach(range(1, 10) as $_) {

                    if(@rmdir($directory)) {

                        $removed = true;
                        break;

                    }
                    usleep(20000);

                }
                $this->assertTrue($removed, "Windows did not release the already-unlinked test directory.");

            }
            app(TenantContext::class)->set(null);

        }finally {

            $this->inspection = null;
            parent::tearDown();

        }

    }

    public function test_all_http_error_statuses_are_captured_once_without_sql_in_the_request(): void {

        Route::get("/_tests/http-persistence/status/{status}", fn(int $status) => response()->json(["message" => "Expected response"], $status))->name("tests.http-persistence.status");
        $queries = [];
        DB::listen(function($query) use (&$queries): void {

            $queries[] = $query->sql;

        });

        $references = [];

        foreach(range(400, 599) as $status) {

            $response = $this->getJson("/_tests/http-persistence/status/".$status);
            $response->assertStatus($status);
            $uuid = $response->headers->get("X-Error-ID");
            $this->assertTrue(Str::isUuid($uuid));
            $this->assertSame($uuid, $response->json("error_id"));
            $references[$uuid] = $status;

        }
        $this->assertSame([], $queries);

        $events = $this->events();
        $this->assertCount(200, $events);

        foreach($events as $event) {

            $this->assertSame($references[$event["record"]["uuid"]], $event["record"]["status"]);
            $this->assertSame("tests.http-persistence.status", $event["record"]["route_name"]);
            $this->assertSame(HttpErrorDestination::central()->toArray(), $event["destination"]);

        }

    }

    public function test_request_handled_uses_the_final_status_and_keeps_one_reference_and_log(): void {

        Route::get("/_tests/http-persistence/final", function(Request $request) {

            $response = response()->json(["message" => "Expected response"], 500);

            foreach(range(1, 3) as $_) app(ErrorReferenceService::class)->attach($request, $response);
            $response->setStatusCode(422);

            return $response;

        })->name("tests.http-persistence.final");

        $response = $this->getJson("/_tests/http-persistence/final")->assertStatus(422);
        $events = $this->events();
        $this->assertCount(1, $events);
        $this->assertSame(422, $events[0]["record"]["status"]);
        $this->assertSame($response->headers->get("X-Error-ID"), $events[0]["record"]["uuid"]);
        $this->assertCount(1, $this->logs->getRecords());
        $this->assertSame(422, $this->logs->getRecords()[0]->context["status"]);

    }

    public function test_successes_and_disabled_capture_do_not_enter_the_spool(): void {

        foreach([200, 204, 302, 399] as $status) $this->persistence->capture($this->request(), new Response("", $status));
        config(["error-persistence.enabled" => false]);
        $this->persistence->capture($this->request(), new Response("", 503));
        $this->assertSame([], $this->events());

    }

    public function test_disabled_scheduled_callbacks_do_not_connect_or_consume_pending_events(): void {

        $this->assertTrue($this->spool->append($this->event()));
        $writer = new class extends HttpErrorDatabaseWriter {

            public int $calls = 0;
            public function write(array $destination, array $records): void {

                $this->calls++;

            }
            public function prune(array $destination, int $days, int $limit): int {

                $this->calls++;

                return 0;

            }
            public function destinations(int $afterId = -1): iterable {

                $this->calls++;
                yield HttpErrorDestination::central()->toArray();

            }

        };

        $service = new HttpErrorPersistenceService($this->spool, $writer);
        config(["error-persistence.enabled" => false]);
        $this->assertSame(0, $service->drain()["delivered"]);
        $this->assertSame(0, $service->prune()["destinations"]);
        $this->assertSame(0, $writer->calls);
        config(["error-persistence.enabled" => true]);
        $this->assertCount(1, $this->events());

    }

    public function test_request_owned_destinations_and_safe_metadata_do_not_inherit_another_tenant(): void {

        $tenantA = new TenantDatabase(["public_id" => (string) Str::uuid(), "database_name" => "blapos_tenant_error_a"]);
        $tenantB = new TenantDatabase(["public_id" => (string) Str::uuid(), "database_name" => "blapos_tenant_error_b"]);
        $tenantA->syncOriginal();
        $tenantB->syncOriginal();
        $invalidUuid = (string) Str::uuid();
        $invalid = (new TenantDatabase(["public_id" => $invalidUuid, "database_name" => "../invalid"]))->syncOriginal();
        app(TenantContext::class)->set($tenantA);
        Log::withContext(["tenant_id" => $tenantA->public_id, "password" => "PRIVATE_SHARED_CONTEXT"]);
        $destinations = [HttpErrorDestination::tenant($tenantA), null, HttpErrorDestination::tenant($tenantB), HttpErrorDestination::central(), HttpErrorDestination::tenant($invalid)];
        $literalDestinations = [
            ["type" => "tenant", "tenant_uuid" => $tenantA->public_id],
            ["type" => "central", "tenant_uuid" => null],
            ["type" => "tenant", "tenant_uuid" => $tenantB->public_id],
            ["type" => "central", "tenant_uuid" => null],
            ["type" => "unresolved", "tenant_uuid" => $invalidUuid],
        ];

        $expected = [];

        foreach($destinations as $index => $destination) {

            $request = $this->request();

            if($destination !== null) $request->attributes->set(HttpErrorDestination::ATTRIBUTE, $destination);
            app(ErrorReferenceService::class)->remember($request, new RuntimeException("SQLSTATE PRIVATE_SQL password=PRIVATE_PASSWORD"));
            $response = new Response("PRIVATE_RESPONSE_BODY", 503);
            $this->persistence->capture($request, $response);
            $expected[$response->headers->get("X-Error-ID")] = $literalDestinations[$index];

        }
        $events = $this->events();

        $this->assertCount(5, $events);

        foreach($events as $event) $this->assertSame($expected[$event["record"]["uuid"]], $event["destination"]);
        $serialized = json_encode($events, JSON_THROW_ON_ERROR);

        foreach(["PRIVATE_PATH", "PRIVATE_QUERY", "PRIVATE_BODY", "PRIVATE_RESPONSE_BODY", "PRIVATE_SQL", "PRIVATE_PASSWORD", "PRIVATE_SHARED_CONTEXT", "127.0.0.77"] as $secret) $this->assertStringNotContainsString($secret, $serialized);

        foreach($this->logs->getRecords() as $log) {

            $this->assertArrayNotHasKey("password", $log->context);
            $destination = $expected[$log->context["error_id"]];
            $this->assertSame($destination["type"] === "tenant" ? $destination["tenant_uuid"] : null, $log->context["tenant_id"] ?? null);

        }

    }

    public function test_real_tenant_middleware_captures_before_connection_failure_and_resets_early_and_platform_requests(): void {

        $this->withMiddleware(ResolveTenant::class);
        config(["tenancy.base_domain" => "blapos.test", "tenancy.resolver_cache_seconds" => 60,
            "logging.default" => "http-persistence-test", "logging.channels.http-persistence-test" => ["driver" => "monolog", "handler" => TestHandler::class]]);

        $logger = new LogManager($this->app);
        Log::swap($logger);
        $this->logs = $logger->driver()->getLogger()->getHandlers()[0];
        $tenantA = (new TenantDatabase(["public_id" => (string) Str::uuid(), "slug" => "error-a", "database_name" => "blapos_tenant_error_a", "status" => "active"]))->syncOriginal();
        $tenantB = (new TenantDatabase(["public_id" => (string) Str::uuid(), "slug" => "error-b", "database_name" => "blapos_tenant_error_b", "status" => "active"]))->syncOriginal();
        Cache::put(TenantResolver::cacheKey("error-b.blapos.test"), $tenantB, 60);
        app(TenantContext::class)->set($tenantA);
        Log::shareContext(["tenant_id" => $tenantA->public_id, "password" => "PRIVATE_SHARED_CONTEXT"]);
        $database = DB::getFacadeRoot();
        $settings = config("database.connections.tenant");
        $request = Request::create("http://error-b.blapos.test/_tests/http-persistence/failing-connect");
        $databaseMock = Mockery::mock($database)->makePartial();
        $databaseMock->shouldReceive("reconnect")->once()->with("tenant")->andThrow(new RuntimeException("Simulated reconnect outage"));
        DB::swap($databaseMock);

        try {

            try {

                app(ResolveTenant::class)->handle($request, static fn() => new Response("", 503));
                $this->fail("The injected reconnect failure must be observed.");

            }catch(RuntimeException $failure) {

                $this->assertSame("Simulated reconnect outage", $failure->getMessage());

            }
            $this->assertSame(["type" => "tenant", "tenant_uuid" => $tenantB->public_id], $request->attributes->get(HttpErrorDestination::ATTRIBUTE)->toArray());

            $this->persistence->capture($request, new Response("", 503));

        }finally {

            DB::swap($database);
            config(["database.connections.tenant" => $settings, "database.default" => "mysql"]);
            DB::setDefaultConnection("mysql");

        }
        $early = Request::create("http://unresolved.blapos.test/_tests/http-persistence/early");

        $response = app(CorrelateHttpErrors::class)->handle($early, static fn() => new Response("", 403));
        $this->persistence->capture($early, $response);
        $platform = Request::create("http://app.blapos.test/_tests/http-persistence/platform");

        try {

            $response = app(ResolveTenant::class)->handle($platform, static fn() => new Response("", 503));
            $this->persistence->capture($platform, $response);

        }finally {

            config(["database.default" => "mysql"]);
            DB::setDefaultConnection("mysql");

        }
        $expected = [
            $request->attributes->get(ErrorReference::ATTRIBUTE)->id => ["type" => "tenant", "tenant_uuid" => $tenantB->public_id],
            $early->attributes->get(ErrorReference::ATTRIBUTE)->id => ["type" => "central", "tenant_uuid" => null],
            $platform->attributes->get(ErrorReference::ATTRIBUTE)->id => ["type" => "central", "tenant_uuid" => null],
        ];

        $events = $this->events();
        $this->assertCount(3, $events);

        foreach($events as $event) $this->assertSame($expected[$event["record"]["uuid"]], $event["destination"]);

        foreach($this->logs->getRecords() as $log) {

            $this->assertArrayNotHasKey("password", $log->context);
            $this->assertSame($expected[$log->context["error_id"]]["tenant_uuid"], $log->context["tenant_id"] ?? null);

        }

    }

    public function test_spool_capacity_locks_and_record_limits_are_bounded_without_throwing(): void {

        config(["error-persistence.segments_per_shard" => 1, "error-persistence.segment_bytes" => 1024]);
        $accepted = 0;

        while($accepted < 100 && $this->spool->append($this->event())) $accepted++;
        $this->assertGreaterThan(0, $accepted);
        $this->assertLessThan(100, $accepted);
        $this->assertLessThanOrEqual(1024, filesize($this->directory."/shard-00-slot-00.open"));
        $this->events();
        $this->assertFalse($this->spool->append($this->event(["route_template" => str_repeat("x", 5000)])));
        $lock = fopen($this->directory."/shard-00-slot-00.lock", "c+b");

        try {

            $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));
            $this->assertFalse($this->spool->append($this->event()));

        }finally {

            flock($lock, LOCK_UN);
            fclose($lock);

        }
        $this->assertTrue($this->spool->append($this->event()));

    }

    public function test_failed_delivery_is_retried_with_the_original_uuids(): void {

        $records = [$this->event(), $this->event()];

        foreach($records as $event) $this->assertTrue($this->spool->append($event));
        $failed = $this->spool->consume(static function(): void {

            throw new RuntimeException("Simulated database outage");

        });

        $this->assertGreaterThan(0, $failed["failed"]);
        $actual = array_column(array_column($this->events(), "record"), "uuid");
        $expected = array_column(array_column($records, "record"), "uuid");
        sort($actual);
        sort($expected);
        $this->assertSame($expected, $actual);
        $this->assertSame([], $this->events());

    }

    public function test_an_unavailable_spool_does_not_change_the_error_response_or_recurse(): void {

        $path = $this->directory."/not-a-directory";
        file_put_contents($path, "occupied");
        config(["error-persistence.spool_path" => $path]);
        $request = $this->request();
        $response = new Response("Expected error", 503, ["Retry-After" => "60"]);
        $this->persistence->capture($request, $response);
        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame("Expected error", $response->getContent());
        $this->assertSame("60", $response->headers->get("Retry-After"));
        $this->assertTrue(Str::isUuid($response->headers->get("X-Error-ID")));
        $this->assertCount(1, $this->logs->getRecords());

    }

    public function test_corrupt_frames_are_reported_without_blocking_complete_records(): void {

        config(["error-persistence.segments_per_shard" => 1]);
        $path = $this->directory."/shard-00-slot-00.open";
        $corrupt = pack("N", 0xFFFFFFFF)."ABCD"."private-invalid-frame";
        file_put_contents($path, $corrupt);
        $event = $this->event();
        $this->assertTrue($this->spool->append($event));
        $received = [];
        $summary = $this->spool->consume(function(array $destination, array $records) use (&$received): void {

            $received = [...$received, ...$records];

        });

        $this->assertGreaterThan(0, $summary["invalid"]);
        $this->assertSame(0, $summary["io_failed"]);
        $this->assertSame([$event["record"]["uuid"]], array_column($received, "uuid"));
        $this->assertTrue($this->spool->append($this->event()), "Reported damaged bytes must not permanently occupy the slot.");

    }

    public function test_a_torn_append_recovers_complete_frames_before_and_after_every_partial_tail(): void {

        config(["error-persistence.segments_per_shard" => 1]);
        $path = $this->directory."/shard-00-slot-00.open";

        foreach([1, 8, 15, "payload", "last-byte"] as $cut) {

            $first = $this->event();
            $torn = $this->event();
            $third = $this->event();
            $fourth = $this->event();
            $this->assertTrue($this->spool->append($first));
            clearstatcache(true, $path);
            $start = filesize($path);
            $this->assertTrue($this->spool->append($torn));
            clearstatcache(true, $path);
            $frameLength = filesize($path) - $start;
            $partial = $cut === "payload" ? (int) floor($frameLength / 2) : ($cut === "last-byte" ? $frameLength - 1 : $cut);
            $stream = fopen($path, "c+b");

            try {

                $this->assertTrue(ftruncate($stream, $start + $partial));
                $this->assertTrue(fsync($stream));

            }finally {

                fclose($stream);

            }
            $this->assertTrue($this->spool->append($third));

            $this->assertTrue($this->spool->append($fourth));
            $received = [];
            $summary = $this->spool->consume(function(array $destination, array $records) use (&$received): void {

                $received = [...$received, ...$records];

            });

            $this->assertSame(0, $summary["io_failed"], json_encode($summary));
            $this->assertGreaterThan(0, $summary["invalid"], "The simulated torn write must be reported.");
            $this->assertSame([$first["record"]["uuid"], $third["record"]["uuid"], $fourth["record"]["uuid"]], array_column($received, "uuid"));
            $this->assertSame([], $this->events());

        }

    }

    public function test_resynchronization_rejects_bad_crc_json_and_false_magic_and_handles_chunk_boundaries(): void {

        config(["error-persistence.segments_per_shard" => 1]);
        $path = $this->directory."/shard-00-slot-00.open";

        foreach(["crc", "json", "false-marker", "chunk-boundary"] as $damage) {

            $first = $this->event();
            $later = $this->event();
            $this->assertTrue($this->spool->append($first));
            $frame = file_get_contents($path);
            $magic = substr($frame, 0, 8);
            $expected = [$later["record"]["uuid"]];

            if($damage === "crc") $bytes = substr($frame, 0, -1)."!";
            elseif($damage === "json") {

                $payload = str_repeat("{", strlen($frame) - 16);
                $bytes = $magic.pack("N", strlen($payload)).hash("crc32b", $payload, true).$payload;

            }elseif($damage === "false-marker") {

                $bytes = $magic.pack("N", 0xFFFFFFFF)."ABCD".$frame;
                array_unshift($expected, $first["record"]["uuid"]);

            }else {

                $bytes = str_repeat("x", 65533).$frame;
                array_unshift($expected, $first["record"]["uuid"]);

            }
            file_put_contents($path, $bytes);

            $this->assertTrue($this->spool->append($later));
            $received = [];
            $summary = $this->spool->consume(function(array $destination, array $records) use (&$received): void {

                $received = [...$received, ...$records];

            });

            $this->assertGreaterThan(0, $summary["invalid"]);
            $this->assertSame(0, $summary["io_failed"], json_encode($summary));
            $this->assertSame($expected, array_column($received, "uuid"), $damage);
            $this->assertSame([], $this->events());

        }

    }

    public function test_atomic_checkpoint_replacement_retries_without_removing_the_previous_checkpoint(): void {

        $this->spool->checkpoint("drain.cursor", "7");
        $spool = new class extends HttpErrorSpool {

            public int $calls = 0;
            public array $preserved = [];
            protected function renameFile(string $source, string $destination): bool {

                $this->calls++;

                if($this->calls <= 2) {

                    $this->preserved[] = is_file($destination) && file_get_contents($destination) === "7";

                    return false;

                }

                return parent::renameFile($source, $destination);

            }

        };

        $spool->checkpoint("drain.cursor", "8");
        $this->assertSame(3, $spool->calls);
        $this->assertSame([true, true], $spool->preserved);
        $this->assertSame("8", file_get_contents($this->directory."/drain.cursor"));
        $this->assertFileDoesNotExist($this->directory."/drain.cursor.tmp");

    }

    public function test_exhausted_atomic_replacement_keeps_original_frames_and_the_previous_cursor(): void {

        config(["error-persistence.segments_per_shard" => 1]);
        $this->spool->checkpoint("drain.cursor", "0");
        $this->assertTrue($this->spool->append($this->event()));
        $path = $this->directory."/shard-00-slot-00.open";
        $original = file_get_contents($path);
        $spool = new class extends HttpErrorSpool {

            public int $calls = 0;
            protected function renameFile(string $source, string $destination): bool {

                $this->calls++;

                return false;

            }

        };

        $summary = $spool->consume(static function(): void {

            throw new RuntimeException("A failed claim must never deliver");

        });

        $this->assertSame(1, $summary["io_failed"]);
        $this->assertSame(0, $summary["delivered"]);
        $this->assertSame(5, $spool->calls);

        try {

            $spool->checkpoint("drain.cursor", "1");
            $this->fail("Exhausted replacement must report failure.");

        }catch(RuntimeException $failure) {

            $this->assertSame("checkpoint_replace_failed", $failure->getMessage());

        }
        $this->assertSame(10, $spool->calls);

        $this->assertSame($original, file_get_contents($path));
        $this->assertSame("0", file_get_contents($this->directory."/drain.cursor"));

    }

    public function test_every_slot_can_keep_failed_tenant_events_and_continue_delivering_healthy_events(): void {

        config(["error-persistence.batch_size" => 25]);
        $failedUuid = (string) Str::uuid();
        $healthyUuid = (string) Str::uuid();
        $failed = ["type" => "tenant", "tenant_uuid" => $failedUuid];
        $healthy = ["type" => "tenant", "tenant_uuid" => $healthyUuid];
        $expectedHealthy = [];
        $expectedFailed = [];

        foreach([0, 1] as $slot) {

            $blocked = fopen($this->directory.sprintf("/shard-00-slot-%02d.lock", 1 - $slot), "c+b");
            flock($blocked, LOCK_EX);

            try {

                foreach(range(1, 50) as $index) {

                    $event = $this->event([], $index % 2 === 1 ? $failed : $healthy);

                    if($index % 2 === 1) $expectedFailed[] = $event["record"]["uuid"];
                    else $expectedHealthy[] = $event["record"]["uuid"];
                    $this->assertTrue($this->spool->append($event));

                }

            }finally {

                flock($blocked, LOCK_UN);
                fclose($blocked);

            }

        }
        $writer = new class($failedUuid) extends HttpErrorDatabaseWriter {

            public bool $fail = true;
            public array $stored = [];
            public function __construct(private readonly string $failedUuid) {
            }
            public function write(array $destination, array $records): void {

                if($this->fail && $destination["tenant_uuid"] === $this->failedUuid) throw new RuntimeException("Simulated unavailable tenant");

                foreach($records as $record) $this->stored[$record["uuid"]] = $destination["tenant_uuid"];

            }

        };

        $service = new HttpErrorPersistenceService($this->spool, $writer);
        $passes = [$service->drain()];

        foreach($expectedHealthy as $uuid) $this->assertSame($healthyUuid, $writer->stored[$uuid] ?? null);

        foreach(range(1, 50) as $_) {

            $event = $this->event([], $healthy);
            $expectedHealthy[] = $event["record"]["uuid"];
            $this->assertTrue($this->spool->append($event));

        }
        $passes[] = $service->drain();

        foreach($expectedHealthy as $uuid) $this->assertSame($healthyUuid, $writer->stored[$uuid] ?? null);

        foreach($expectedFailed as $uuid) $this->assertArrayNotHasKey($uuid, $writer->stored);
        $writer->fail = false;
        $passes[] = $service->drain();

        foreach($expectedFailed as $uuid) $this->assertSame($failedUuid, $writer->stored[$uuid] ?? null);
        $this->assertCount(150, $writer->stored);
        $pending = $this->events();
        $this->assertCount(0, $pending, json_encode(["passes" => $passes, "checkpoints" => $this->spool->checkpoints]));

    }

    public function test_independent_pdo_survives_business_rollback_and_deduplicates_commit_before_ack_replay(): void {

        $writer = $this->realWriter();
        $event = $this->event();
        $businessCode = "ERROR-ROLLBACK-".bin2hex(random_bytes(8));
        $this->sqlUuids = [$event["record"]["uuid"]];
        $this->assertNotSame(DB::connection()->getPdo(), $this->inspection);
        DB::beginTransaction();

        try {

            DB::table("currencies")->insert(["code" => $businessCode, "sign" => "T", "singular_name" => "Test", "plural_name" => "Tests", "status" => "active"]);
            $this->assertTrue($this->spool->append($event));
            $summary = $this->spool->consume(function(array $destination, array $records) use ($writer): void {

                $writer->write($destination, $records);
                throw new RuntimeException("Simulated crash after commit before journal acknowledgement");

            });

            $this->assertGreaterThan(0, $summary["failed"]);
            $this->assertSame(0, $summary["io_failed"], json_encode($summary));
            $committed = $this->inspection->prepare("SELECT COUNT(*) FROM http_exceptions WHERE error_uuid=?");
            $committed->execute([hex2bin(str_replace("-", "", $event["record"]["uuid"]))]);
            $this->assertSame(1, (int) $committed->fetchColumn(), "The simulated worker failure occurs after a real independent commit.");

        }finally {

            DB::rollBack();

        }
        $this->assertSame(0, DB::table("currencies")->where("code", $businessCode)->count());

        $service = new HttpErrorPersistenceService($this->spool, $writer);
        $again = $service->drain();
        $this->assertSame(0, $again["io_failed"], json_encode($again));
        $this->assertGreaterThan(0, $again["delivered"], json_encode($again));
        $statement = $this->inspection->prepare("SELECT COUNT(*) FROM http_exceptions WHERE error_uuid=?");
        $statement->execute([hex2bin(str_replace("-", "", $event["record"]["uuid"]))]);
        $this->assertSame(1, (int) $statement->fetchColumn());
        $this->assertSame([], $this->events());

    }

    public function test_drain_budget_stops_between_groups_and_rotates_to_unvisited_slots(): void {

        config(["error-persistence.drain_seconds" => 1, "error-persistence.batch_size" => 3]);
        $healthy = ["type" => "tenant", "tenant_uuid" => (string) Str::uuid()];
        $bad = [];
        $lock = fopen($this->directory."/shard-00-slot-01.lock", "c+b");
        flock($lock, LOCK_EX);

        try {

            foreach(range(1, 3) as $_) {

                $event = $this->event([], ["type" => "tenant", "tenant_uuid" => (string) Str::uuid()]);
                $bad[] = $event["record"]["uuid"];
                $this->assertTrue($this->spool->append($event));

            }

        }finally {

            flock($lock, LOCK_UN);
            fclose($lock);

        }
        $lock = fopen($this->directory."/shard-00-slot-00.lock", "c+b");
        flock($lock, LOCK_EX);

        try {

            $this->assertTrue($this->spool->append($this->event([], $healthy)));

        }finally {

            flock($lock, LOCK_UN);
            fclose($lock);

        }
        $slowCalls = 0;

        $delivered = [];
        $deliver = function(array $destination, array $records) use (&$slowCalls, &$delivered, $healthy): void {

            if($destination !== $healthy) {

                $slowCalls++;
                usleep(1050000);
                throw new RuntimeException("Simulated slow failed destination");

            }

            foreach($records as $record) $delivered[] = $record["uuid"];

        };

        $this->spool->consume($deliver);
        $this->assertSame(1, $slowCalls);
        $this->assertSame("1", file_get_contents($this->directory."/drain.cursor"));
        $this->spool->consume($deliver);
        $this->assertCount(1, $delivered);
        $this->assertSame(2, $slowCalls);
        $remaining = array_column(array_column($this->events(), "record"), "uuid");
        sort($remaining);
        sort($bad);
        $this->assertSame($bad, $remaining);

    }

    public function test_retention_cursor_advances_after_slow_failures_and_reports_possible_backlog(): void {

        config(["error-persistence.drain_seconds" => 1, "error-persistence.retention_batch_size" => 2, "error-persistence.retention_batches_per_destination" => 1]);
        $writer = new class extends HttpErrorDatabaseWriter {

            public array $visited = [];
            public function destinations(int $afterId = -1): iterable {

                foreach(range(0, 2) as $id) if($id > $afterId) yield ["type" => "central", "tenant_uuid" => null, "registry_id" => $id];

            }
            public function prune(array $destination, int $days, int $limit): int {

                $id = $destination["registry_id"];
                $this->visited[] = $id;

                if($id < 2) usleep(1050000);

                if($id === 1) throw new RuntimeException("Simulated unavailable retention destination");

                return $id === 0 ? $limit : 0;

            }

        };

        $service = new HttpErrorPersistenceService($this->spool, $writer);
        $this->assertSame(1, $service->prune()["backlog_possible"]);
        $this->assertSame("0", file_get_contents($this->directory."/retention.cursor"));
        $this->assertSame(1, $service->prune()["failed"]);
        $this->assertSame("1", file_get_contents($this->directory."/retention.cursor"));
        $last = $service->prune();
        $this->assertSame(0, $last["failed"], json_encode(["summary" => $last, "checkpoints" => $this->spool->checkpoints]));
        $this->assertSame(1, $last["destinations"]);
        $this->assertSame("-1", file_get_contents($this->directory."/retention.cursor"));
        $this->assertSame([0, 1, 2], $writer->visited);

    }

    public function test_retention_deletes_only_expired_rows_despite_out_of_order_arrival(): void {

        $writer = $this->realWriter();
        $recentFirst = $this->event()["record"];
        $old = $this->event(["occurred_at" => gmdate("Y-m-d H:i:s", time() - 40 * 86400).".000000"])["record"];
        $recentLast = $this->event()["record"];
        $this->sqlUuids = array_column([$recentFirst, $old, $recentLast], "uuid");
        $writer->write(HttpErrorDestination::central()->toArray(), [$recentFirst, $old, $recentLast]);
        $this->assertSame(1, $writer->prune(HttpErrorDestination::central()->toArray(), 30, 1));
        $statement = $this->inspection->prepare("SELECT COUNT(*) FROM http_exceptions WHERE error_uuid=?");

        foreach([$recentFirst, $recentLast] as $record) {

            $statement->execute([hex2bin(str_replace("-", "", $record["uuid"]))]);
            $this->assertSame(1, (int) $statement->fetchColumn());

        }
        $statement->execute([hex2bin(str_replace("-", "", $old["uuid"]))]);

        $this->assertSame(0, (int) $statement->fetchColumn());

    }

    public function test_independent_mysqlnd_read_timeout_is_effective_and_restores_process_configuration(): void {

        config(["error-persistence.read_timeout_seconds" => 2]);
        $previous = ini_get("mysqlnd.net_read_timeout");
        $this->realWriter();
        $this->assertSame($previous, ini_get("mysqlnd.net_read_timeout"));
        $timedOut = false;
        $start = hrtime(true);

        try {

            $this->inspection->query("SELECT SLEEP(3)");

        }catch(PDOException $failure) {

            $timedOut = true;
            $this->assertContains((int) ($failure->errorInfo[1] ?? 0), [2006, 2013]);

        }
        $this->assertTrue($timedOut, "The dedicated MySQL read must time out rather than complete the three-second sleep.");

        $this->assertLessThan(4.5, (hrtime(true) - $start) / 1000000000);
        $this->assertSame($previous, ini_get("mysqlnd.net_read_timeout"));

    }

    private function request(): Request {

        $request = Request::create("http://localhost/_tests/http-persistence/item/PRIVATE_PATH?query=PRIVATE_QUERY", "POST", ["password" => "PRIVATE_BODY"], server: ["REMOTE_ADDR" => "127.0.0.77"]);
        $route = new RoutingRoute(["POST"], "_tests/http-persistence/item/{item}", static fn() => null);
        $route->name("tests.http-persistence.item");
        $route->bind($request);
        $request->setRouteResolver(static fn() => $route);

        return $request;

    }

    private function event(array $overrides = [], ?array $destination = null): array {

        return ["destination" => $destination ?? HttpErrorDestination::central()->toArray(), "record" => array_replace([
            "uuid" => (string) Str::uuid(), "occurred_at" => (new DateTimeImmutable("now", new DateTimeZone("UTC")))->format("Y-m-d H:i:s.u"),
            "status" => 503, "method" => "POST", "route_name" => "tests.http-persistence.item", "route_template" => "_tests/http-persistence/item/{item}",
            "exception_class" => RuntimeException::class, "source_file" => "tests/Feature/HttpErrorPersistenceTest.php", "source_line" => 1,
        ], $overrides)];

    }

    private function events(): array {

        $events = [];
        $summary = $this->spool->consume(function(array $destination, array $records) use (&$events): void {

            foreach($records as $record) $events[] = ["destination" => $destination, "record" => $record];

        });

        $this->assertSame(0, $summary["io_failed"], json_encode($summary));
        $this->assertSame(0, $summary["invalid"], json_encode(["summary" => $summary, "checkpoints" => $this->spool->checkpoints]));

        return $events;

    }

    private function realWriter(): HttpErrorDatabaseWriter {

        $writer = new class extends HttpErrorDatabaseWriter {

            public function inspection(): PDO {

                return $this->connection(HttpErrorDestination::central()->toArray());

            }

        };

        $this->inspection = $writer->inspection();
        $this->assertSame("blapos_testing", $this->inspection->query("SELECT DATABASE()")->fetchColumn());

        return $writer;

    }

}
