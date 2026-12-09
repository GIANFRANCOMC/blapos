<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{InitializeTenantExecutionContext, ResolveTenant};
use App\Models\System\Organizations\{User};
use App\Models\System\Tenancy\{PlatformUser, TenantDatabase};
use App\Services\Platform\HttpErrors\{HttpErrorCsvFile, HttpErrorExportService};
use App\Services\Security\HttpErrors\{HttpErrorConnectionFactory};
use Closure;
use Illuminate\Http\{Request};
use Illuminate\Support\Facades\{Artisan, DB, Log};
use Illuminate\Support\{Str};
use Illuminate\Testing\{TestResponse};
use Monolog\Handler\{TestHandler};
use PDO;
use PDOException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\HttpFoundation\{BinaryFileResponse};
use Symfony\Component\HttpKernel\Exception\{HttpExceptionInterface};
use Tests\{TestCase};
use Throwable;
use WeakReference;

/** Each case owns committed databases and a nonce-guarded private directory. */
final class PlatformHttpErrorExportTest extends TestCase {

    private const DATABASE_PATTERN = '/\Ablapos_testing_http_error_export_[0-9]{14}_[a-f0-9]{8}_[cab]\z/D';

    private array $settings;
    private array $databases = [];
    private array $created = [];
    private string $nonce;
    private string $manifest;
    private string $directory;
    private ?PDO $administration = null;
    private PlatformUser $actor;
    private PlatformUser $otherActor;
    private TenantDatabase $tenantA;
    private TenantDatabase $tenantB;
    private PlatformHttpErrorExportFactory $factory;
    private TestHandler $logs;
    private array $downloads = [];

    protected function setUp(): void {

        parent::setUp();
        $this->settings = array_replace(config('database.connections.mysql'), ['url' => null]);
        $this->assertSame('blapos_testing', $this->settings['database']);
        $this->assertContains(strtolower((string) $this->settings['host']), ['127.0.0.1', 'localhost', '::1']);
        $base = 'blapos_testing_http_error_export_'.gmdate('YmdHis').'_'.bin2hex(random_bytes(4));
        $this->databases = ['central' => $base.'_c', 'a' => $base.'_a', 'b' => $base.'_b'];
        $this->nonce = bin2hex(random_bytes(24));
        $this->manifest = storage_path('app/'.$base.'-manifest.json');
        $this->directory = storage_path('app/'.$base.'-files');
        $this->assertFileDoesNotExist($this->manifest);
        $this->assertDirectoryDoesNotExist($this->directory);
        $this->assertTrue(mkdir($this->directory, 0700));
        $this->assertNotFalse(file_put_contents($this->directory.'/.owner', $this->nonce, LOCK_EX));
        $this->administration = $this->pdo();
        $this->writeManifest(false);

        try {

            foreach($this->databases as $database) {

                $this->assertMatchesRegularExpression(self::DATABASE_PATTERN, $database);
                $this->administration->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $this->created[] = $database;
                $connection = $this->pdo($database);
                $connection->exec('CREATE TABLE platform_http_error_export_guard (nonce CHAR(48) NOT NULL)');
                $connection->prepare('INSERT INTO platform_http_error_export_guard(nonce) VALUES(?)')->execute([$this->nonce]);
                $this->writeManifest(false);

            }

            config([
                'app.debug' => false,
                'app.timezone' => 'America/Lima',
                'app.url' => 'http://app.blapos.test',
                'tenancy.base_domain' => 'blapos.test',
                'tenancy.platform_subdomain' => 'app',
                'tenancy.landlord_connection' => 'landlord',
                'tenancy.tenant_connection' => 'tenant',
                'tenancy.database_prefix' => 'blapos_testing_http_error_export_',
                'tenancy.enforce_database_prefix' => true,
                'database.connections.landlord' => array_replace($this->settings, ['database' => $this->databases['central']]),
                'database.connections.platform_export_test_a' => array_replace($this->settings, ['database' => $this->databases['a']]),
                'database.connections.platform_export_test_b' => array_replace($this->settings, ['database' => $this->databases['b']]),
                'error-persistence.enabled' => false,
                'http-error-exports.path' => $this->directory,
                'http-error-exports.chunk_size' => 2,
                'http-error-exports.advance_milliseconds' => 1,
                'http-error-exports.max_active' => 8,
                'http-error-exports.max_bytes' => 1024 * 1024,
                'http-error-exports.lifetime_hours' => 24,
                'logging.default' => 'platform_http_error_export_test',
                'logging.channels.platform_http_error_export_test' => ['driver' => 'monolog', 'handler' => TestHandler::class],
            ]);
            // URL configuration must never override the physical source selected by the registry.
            $host = (string) $this->settings['host'];
            $urlHost = str_contains($host, ':') ? '['.$host.']' : $host;
            $tenantUrl = 'mysql://'.rawurlencode((string) $this->settings['username']).':'.rawurlencode((string) $this->settings['password']).'@'.$urlHost.':'.$this->settings['port'].'/'.$this->databases['central'];
            config(['database.connections.tenant' => array_replace($this->settings, ['database' => $this->databases['central'], 'url' => $tenantUrl])]);
            DB::purge('landlord');
            DB::setDefaultConnection('landlord');
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => 'landlord', '--path' => [
                    'database/migrations/landlord/2026_06_25_000001_create_tenant_registry_tables.php',
                    'database/migrations/landlord/2026_12_01_000001_create_http_exceptions_table.php',
                    'database/migrations/landlord/2026_12_01_000002_create_http_error_exports_table.php',
                ], '--force' => true, '--no-interaction' => true,
            ]));

            foreach(['a', 'b'] as $source) {

                $this->assertSame(0, Artisan::call('migrate', [
                    '--database' => 'platform_export_test_'.$source,
                    '--path' => 'database/migrations/2026_12_01_000001_create_http_exceptions_table.php',
                    '--force' => true, '--no-interaction' => true,
                ]));

            }

            $this->actor = PlatformUser::query()->create(['name' => 'Platform A', 'email' => 'export-a@example.test', 'password' => 'not-used-by-session-fixture', 'status' => 'active', 'session_version' => 1]);
            $this->otherActor = PlatformUser::query()->create(['name' => 'Platform B', 'email' => 'export-b@example.test', 'password' => 'not-used-by-session-fixture', 'status' => 'active', 'session_version' => 1]);
            $this->tenantA = TenantDatabase::query()->create(['public_id' => (string) Str::uuid(), 'slug' => 'alpha-export', 'database_name' => $this->databases['a'], 'status' => 'active']);
            $this->tenantB = TenantDatabase::query()->create(['public_id' => (string) Str::uuid(), 'slug' => 'beta-export', 'database_name' => $this->databases['b'], 'status' => 'suspended']);
            $this->factory = new PlatformHttpErrorExportFactory;
            $this->app->instance(HttpErrorConnectionFactory::class, $this->factory);
            Log::forgetChannel('platform_http_error_export_test');
            $this->logs = Log::driver()->getLogger()->getHandlers()[0];

        }catch(Throwable $failure) {

            $this->cleanup();
            throw $failure;

        }

    }

    protected function tearDown(): void {

        try {

            // PHPUnit may retain response objects after their test body; these references do not prolong them.
            foreach($this->downloads as $reference) {

                $download = $reference->get();
                if($download instanceof BinaryFileResponse && is_file($download->getFile()->getPathname())) $this->finishNativeDownload($download);

            }

            unset($download);
            $this->downloads = [];
            $this->cleanup();

        }finally {

            parent::tearDown();

        }

    }

    public function test_export_requires_a_current_platform_session_before_validation_or_source_access(): void {

        $payload = ['code' => 100, 'date_from' => 'invalid'];
        $this->request('POST', $this->createUrl(), $payload, null)->assertRedirect('http://app.blapos.test/login');
        $this->withoutMiddleware(InitializeTenantExecutionContext::class);
        $systemUser = (new User)->setRawAttributes(['id' => $this->actor->id, 'status' => 'active', 'session_version' => 1], true);
        $this->actingAs($systemUser, 'web');
        $this->request('POST', $this->createUrl(), [], null)->assertRedirect('http://app.blapos.test/login');
        $this->actor->forceFill(['status' => 'inactive'])->save();
        $this->request('POST', $this->createUrl())->assertRedirect('http://app.blapos.test/login');
        $this->actor->forceFill(['status' => 'active', 'session_version' => 2])->save();
        $this->request('POST', $this->createUrl(), [], $this->actor, 1)->assertRedirect('http://app.blapos.test/login');
        $this->assertSame([], $this->factory->databases);
        $this->assertSame(0, DB::connection('landlord')->table('http_error_exports')->count());

    }

    public function test_tenant_host_cannot_use_the_platform_export_api(): void {

        $this->withoutMiddleware(ResolveTenant::class);
        $this->withSession(['platform_user_id' => $this->actor->id, 'platform_session_version' => 1]);
        $this->postJson('http://alpha.blapos.test'.$this->createUrl())->assertNotFound();
        $this->assertSame([], $this->factory->databases);

    }

    public function test_export_contains_all_applied_matches_beyond_the_visible_page_and_keeps_the_original_source(): void {

        $expected = [];

        foreach(range(1, 7) as $index) $expected[] = $this->record('a', ['occurred_at' => '2026-12-01 12:00:0'.$index.'.000000']);
        $this->record('a', ['status' => 404]);
        $this->record('central', ['route_name' => 'central.must.not.leak']);
        $this->record('b', ['route_name' => 'other.tenant.must.not.leak']);
        $this->request('GET', $this->sourceUrl($this->tenantA).'?code=500&per_page=2')->assertOk()->assertJsonCount(2, 'data');
        $job = $this->create(['code' => 500], $this->tenantA);
        $this->assertSame($this->tenantA->public_id, $job['context']['id']);
        // Browsing another source/filter must not change the already captured export.
        $this->request('GET', $this->sourceUrl($this->tenantB).'?code=404')->assertOk();
        $completed = $this->finish($job['id']);
        $this->assertSame(7, $completed['rows']);
        $this->assertSame($this->tenantA->public_id, $completed['context']['id']);
        $csv = $this->csv($job['id']);
        $this->assertSame(array_reverse(array_column($expected, 'uuid')), array_column($csv['rows'], $this->uuidColumn($csv['header'])));
        $this->assertStringNotContainsString('must.not.leak', $csv['raw']);

    }

    public function test_exact_uuid_code_and_lima_dates_are_intersected_with_microsecond_boundaries(): void {

        $before = $this->record('a', ['occurred_at' => '2026-12-01 04:59:59.999999']);
        $start = $this->record('a', ['occurred_at' => '2026-12-01 05:00:00.000000']);
        $end = $this->record('a', ['occurred_at' => '2026-12-02 04:59:59.999999']);
        $after = $this->record('a', ['occurred_at' => '2026-12-02 05:00:00.000000']);
        $this->record('a', ['status' => 404]);
        $job = $this->create(['code' => 500, 'date_from' => '2026-12-01', 'date_to' => '2026-12-01'], $this->tenantA);
        $this->finish($job['id']);
        $csv = $this->csv($job['id']);
        $this->assertSame([$end['uuid'], $start['uuid']], array_column($csv['rows'], $this->uuidColumn($csv['header'])));
        $this->assertStringNotContainsString($before['uuid'], $csv['raw']);
        $this->assertStringNotContainsString($after['uuid'], $csv['raw']);
        $exact = $this->create(['uuid' => strtoupper($start['uuid']), 'code' => 500, 'date_from' => '2026-12-01', 'date_to' => '2026-12-01'], $this->tenantA);
        $this->finish($exact['id']);
        $exactCsv = $this->csv($exact['id']);
        $this->assertCount(1, $exactCsv['rows']);
        $this->assertStringContainsString($start['uuid'], $exactCsv['raw']);
        $mismatch = $this->create(['uuid' => $start['uuid'], 'code' => 404], $this->tenantA);
        $this->assertSame(0, $this->finish($mismatch['id'])['rows']);
        $this->assertSame([], $this->csv($mismatch['id'])['rows']);

    }

    public function test_export_snapshot_excludes_new_and_late_inserts_and_orders_tied_timestamps_without_duplicates(): void {

        $expected = [];

        foreach(range(1, 9) as $index) $expected[] = $this->record('a', ['occurred_at' => '2026-12-01 12:00:00.'.sprintf('%06d', intdiv($index, 3))]);
        usort($expected, static fn($left, $right) => strcmp($right['occurred_at'], $left['occurred_at']) ?: ($right['id'] <=> $left['id']));
        $job = $this->create([], $this->tenantA);
        $new = $this->record('a', ['occurred_at' => '2026-12-01 23:59:59.999999']);
        $late = $this->record('a', ['occurred_at' => '2026-12-01 06:00:00.000000']);
        $this->finish($job['id']);
        $csv = $this->csv($job['id']);
        $uuids = array_column($csv['rows'], $this->uuidColumn($csv['header']));
        $this->assertSame(array_column($expected, 'uuid'), $uuids);
        $this->assertCount(count($uuids), array_unique($uuids));
        $this->assertNotContains($new['uuid'], $uuids);
        $this->assertNotContains($late['uuid'], $uuids);

    }

    public function test_central_and_tenants_with_overlapping_uuids_export_only_their_selected_store(): void {

        $uuid = (string) Str::uuid();
        $this->record('central', ['uuid' => $uuid, 'status' => 400]);
        $this->record('a', ['uuid' => $uuid, 'status' => 500]);
        $this->record('b', ['uuid' => $uuid, 'status' => 403]);

        foreach([[null, 400], [$this->tenantA, 500], [$this->tenantB, 403]] as [$tenant, $code]) {

            $job = $this->create(['uuid' => $uuid, 'code' => $code], $tenant);
            $this->assertSame(1, $this->finish($job['id'])['rows']);
            $csv = $this->csv($job['id']);
            $this->assertCount(1, $csv['rows']);
            $this->assertStringContainsString($uuid, $csv['raw']);
            $this->assertContains((string) $code, $csv['rows'][0]);

        }

    }

    public function test_export_keeps_the_applied_ascending_order_across_batches(): void {
        $newest = $this->record('a', ['occurred_at' => '2026-12-01 12:00:10.000000']);
        $firstTie = $this->record('a', ['occurred_at' => '2026-12-01 12:00:05.000000']);
        $oldest = $this->record('a', ['occurred_at' => '2026-12-01 12:00:00.000000']);
        $lastTie = $this->record('a', ['occurred_at' => $firstTie['occurred_at']]);
        $job = $this->create(['sort_direction' => 'asc'], $this->tenantA);
        $this->assertSame('asc', $job['filters']['sort_direction']);
        $this->finish($job['id']);
        $csv = $this->csv($job['id']);
        $this->assertSame(
            [$oldest['uuid'], $firstTie['uuid'], $lastTie['uuid'], $newest['uuid']],
            array_column($csv['rows'], $this->uuidColumn($csv['header']))
        );
    }

    public function test_creation_rejects_page_tokens_unknown_parameters_and_invalid_filters(): void {

        foreach([
            ['cursor' => 'list-token'], ['per_page' => 2], ['tenant' => $this->tenantA->public_id], ['database' => $this->databases['a']],
            ['uuid' => 'partial-reference'], ['code' => 399], ['code' => 600], ['date_from' => 'not-a-day'],
            ['date_from' => '2026-12-02', 'date_to' => '2026-12-01'], ['sort_direction' => 'unknown'],
        ] as $filters) $this->request('POST', $this->createUrl($this->tenantA), $filters)->assertUnprocessable();
        $this->assertSame([], $this->factory->databases);
        $this->assertSame(0, DB::connection('landlord')->table('http_error_exports')->count());

    }

    public function test_only_the_original_actor_and_session_version_can_inspect_advance_cancel_or_download(): void {

        $this->record('a');
        $job = $this->create([], $this->tenantA);

        foreach([['GET', ''], ['POST', '/advance'], ['POST', '/cancel'], ['GET', '/download']] as [$method, $suffix]) {

            $this->request($method, $this->jobUrl($job['id']).$suffix, [], $this->otherActor)->assertNotFound();

        }

        $this->actor->forceFill(['session_version' => 2])->save();

        foreach([['GET', ''], ['POST', '/advance'], ['POST', '/cancel'], ['GET', '/download']] as [$method, $suffix]) {

            $this->request($method, $this->jobUrl($job['id']).$suffix, [], $this->actor, 1)->assertRedirect('http://app.blapos.test/login');
            $this->request($method, $this->jobUrl($job['id']).$suffix, [], $this->actor, 2)->assertNotFound();

        }

        $this->assertNotSame('ready', $this->job($job['id'])->status);

    }

    public function test_status_is_read_only_and_duplicate_creation_does_not_spawn_another_active_export(): void {

        foreach(range(1, 5) as $index) $this->record('a');
        $job = $this->create([], $this->tenantA);
        $before = $this->job($job['id']);
        $this->request('GET', $this->jobUrl($job['id']))->assertOk()->assertJsonPath('data.rows', 0);
        $after = $this->job($job['id']);
        $this->assertSame($before->byte_offset, $after->byte_offset);
        $this->assertSame($before->last_id, $after->last_id);
        $this->request('POST', $this->createUrl($this->tenantB), ['code' => 404])->assertConflict()->assertJsonPath('data.id', $job['id']);
        $this->assertSame(1, DB::connection('landlord')->table('http_error_exports')->count());

    }

    public function test_unfinished_cancelled_expired_and_failed_exports_never_download_partial_csv(): void {

        foreach(range(1, 5) as $index) $this->record('a');
        $job = $this->create([], $this->tenantA);
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertConflict();
        $this->request('POST', $this->jobUrl($job['id']).'/cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->request('POST', $this->jobUrl($job['id']).'/advance')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertConflict();
        $expired = $this->create([], $this->tenantA);
        DB::connection('landlord')->table('http_error_exports')->where('id', $expired['id'])->update(['expires_at' => '2000-01-01 00:00:00.000000']);
        $this->request('POST', $this->jobUrl($expired['id']).'/advance')->assertOk()->assertJsonPath('data.status', 'expired');
        $this->request('GET', $this->jobUrl($expired['id']).'/download')->assertStatus(410);
        $failed = $this->create([], $this->tenantA);
        $this->factory->failures = [$this->databases['a']];
        $this->request('POST', $this->jobUrl($failed['id']).'/advance')->assertOk()->assertJsonPath('data.status', 'failed');
        $this->request('GET', $this->jobUrl($failed['id']).'/download')->assertConflict();
        $this->assertStringNotContainsString('NEVER_LOG_THIS', json_encode($this->logs->getRecords(), JSON_THROW_ON_ERROR));

    }

    public function test_ready_csv_is_complete_private_non_cached_and_round_trips_unicode_delimiters_and_escaped_formulas(): void {

        $values = ['=1+1', '+SUM(A1:A2)', '-2+1', '@SUM(1)', "\t=1+1", "\r=1+1", "\n=1+1", '  =1+1', 'Ruta Ñandú; "東京", café', "primera línea\nsegunda línea"];
        $expected = [];

        foreach($values as $value) $expected[] = $this->record('a', ['route_name' => $value, 'route_template' => $value]);
        $job = $this->create([], $this->tenantA);
        $completed = $this->finish($job['id']);
        $this->assertSame(count($values), $completed['rows']);
        $this->assertSame($this->jobUrl($job['id']).'/download', $completed['download_url']);
        $legacyJobUrl = '/api/httpErrors/exports/'.$job['id'];
        $this->request('GET', $legacyJobUrl)->assertOk()->assertJsonPath('data.download_url', $legacyJobUrl.'/download');
        $response = $this->request('GET', $this->jobUrl($job['id']).'/download')->assertOk();

        try {

            $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
            $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('public', (string) $response->headers->get('Cache-Control'));
            $this->assertNull($response->headers->get('ETag'));
            $this->assertStringContainsString('attachment;', (string) $response->headers->get('Content-Disposition'));

        }finally {

            $this->finishSyntheticDownload($response);

        }

        $csv = $this->csv($job['id']);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv['raw']);
        $this->assertSame((int) $this->job($job['id'])->byte_offset, strlen($csv['raw']));
        $this->assertCount(count($values), $csv['rows']);
        $uuidColumn = $this->uuidColumn($csv['header']);

        foreach($csv['rows'] as $row) {

            $index = array_search($row[$uuidColumn], array_column($expected, 'uuid'), true);
            $this->assertNotFalse($index);
            $original = $values[$index];
            $dangerous = preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/u', $original) === 1;
            $this->assertContains($dangerous ? "'".$original : $original, $row);
            $this->assertCount(count($csv['header']), $row);

        }

        foreach(['database_name', 'tenant_uuid', 'error_uuid', 'source_file', 'password', 'trace', 'message', 'id'] as $private) $this->assertNotContains($private, $csv['header']);

    }

    public function test_an_unacknowledged_tail_is_truncated_before_resuming_without_duplicates(): void {

        $expected = [];

        foreach(range(1, 5) as $index) $expected[] = $this->record('a');
        $job = $this->create([], $this->tenantA);
        $partial = $this->partial($job['id']);
        $path = $this->artifact($job['id']);
        $this->assertSame((int) $partial->byte_offset, filesize($path));
        $this->assertNotFalse(file_put_contents($path, "\r\nUNCONFIRMED_CRASH_TAIL;=1+1\r\n", FILE_APPEND));
        clearstatcache(true, $path);
        $this->assertGreaterThan((int) $partial->byte_offset, filesize($path));
        $this->assertSame(5, $this->finish($job['id'])['rows']);
        $csv = $this->csv($job['id']);
        $this->assertStringNotContainsString('UNCONFIRMED_CRASH_TAIL', $csv['raw']);
        $this->assertSame(array_reverse(array_column($expected, 'uuid')), array_column($csv['rows'], $this->uuidColumn($csv['header'])));

    }

    public function test_recovery_after_publishing_before_ready_commit_and_repeated_advances_are_idempotent(): void {

        // An exact number of chunks also requires the empty EOF read to preserve the last tuple.
        foreach(range(1, 4) as $index) $this->record('a');
        $job = $this->create([], $this->tenantA);
        $this->finish($job['id']);
        $original = $this->csv($job['id']);
        DB::connection('landlord')->table('http_error_exports')->where('id', $job['id'])->update([
            'status' => 'processing', 'lease_id' => null, 'lease_until' => null,
        ]);
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertConflict();
        $this->assertSame(4, $this->finish($job['id'])['rows']);
        $this->assertSame($original['raw'], $this->csv($job['id'])['raw']);

        foreach(range(1, 3) as $attempt) $this->request('POST', $this->jobUrl($job['id']).'/advance')->assertOk()->assertJsonPath('data.rows', 4)->assertJsonPath('data.status', 'ready');
        $this->assertSame($original['raw'], $this->csv($job['id'])['raw']);

    }

    public function test_a_live_file_lock_or_lease_defers_another_worker_without_modifying_the_checkpoint(): void {

        foreach(range(1, 5) as $index) $this->record('a');
        $job = $this->create([], $this->tenantA);
        $lock = fopen(app(HttpErrorCsvFile::class)->lockPath($job['id']), 'c+b');
        $this->assertNotFalse($lock);
        $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB));

        try {

            $this->request('POST', $this->jobUrl($job['id']).'/advance')->assertOk()->assertJsonPath('data.rows', 0);
            $this->assertSame(0, (int) $this->job($job['id'])->byte_offset);
            $this->assertNull($this->job($job['id'])->lease_id);

        }finally {

            flock($lock, LOCK_UN);
            fclose($lock);

        }

        $lease = (string) Str::uuid();
        DB::connection('landlord')->table('http_error_exports')->where('id', $job['id'])->update([
            'status' => 'processing', 'lease_id' => $lease, 'lease_until' => '2099-01-01 00:00:00.000000',
        ]);
        $this->request('POST', $this->jobUrl($job['id']).'/advance')->assertOk()->assertJsonPath('data.rows', 0);
        $this->assertSame($lease, $this->job($job['id'])->lease_id);
        $this->assertSame(0, (int) $this->job($job['id'])->byte_offset);
        DB::connection('landlord')->table('http_error_exports')->where('id', $job['id'])->update(['lease_until' => '2000-01-01 00:00:00.000000']);
        $this->assertSame(5, $this->finish($job['id'])['rows']);

    }

    public function test_mid_batch_cancellation_fences_the_in_flight_checkpoint_and_never_marks_ready(): void {

        foreach(range(1, 5) as $index) $this->record('a');
        $job = $this->create([], $this->tenantA);
        $this->factory->onConnect = function() use ($job): void {

            $this->factory->onConnect = null;
            $result = app(HttpErrorExportService::class)->cancel($this->actor, $job['id']);
            $this->assertSame('cancelled', $result['data']['status']);

        };
        $this->request('POST', $this->jobUrl($job['id']).'/advance')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $stored = $this->job($job['id']);
        $this->assertSame('cancelled', $stored->status);
        $this->assertSame(0, (int) $stored->rows);
        $this->assertNull($stored->lease_id);
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertConflict();
        $this->request('POST', $this->jobUrl($job['id']).'/advance')->assertOk()->assertJsonPath('data.status', 'cancelled');

    }

    public function test_revocation_during_preparation_stops_output_and_the_download_remains_unauthorized(): void {

        foreach(range(1, 5) as $index) $this->record('a');
        $job = $this->create([], $this->tenantA);
        $this->factory->onConnect = function(): void {

            $this->factory->onConnect = null;
            PlatformUser::query()->whereKey($this->actor->id)->update(['status' => 'inactive']);

        };
        $this->request('POST', $this->jobUrl($job['id']).'/advance')->assertForbidden();
        $stored = $this->job($job['id']);
        $this->assertSame('failed', $stored->status);
        $this->assertSame('permissions_changed', $stored->failure_code);
        $this->assertTrue(Str::isUuid($stored->error_id));
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertRedirect('http://app.blapos.test/login');

    }

    public function test_changing_the_registered_physical_source_fails_instead_of_exporting_another_database(): void {

        $this->record('a');
        $this->record('central', ['route_name' => 'CENTRAL_MUST_NOT_REPLACE_TENANT']);
        $job = $this->create([], $this->tenantA);
        $this->tenantA->forceFill(['database_name' => $this->databases['central']])->save();
        $this->request('POST', $this->jobUrl($job['id']).'/advance')->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_code', 'source_changed');
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertConflict();
        $this->assertSame(0, (int) $this->job($job['id'])->rows);

    }

    public function test_storage_failure_size_quota_and_global_active_quota_have_safe_terminal_results(): void {

        foreach(range(1, 8) as $index) $this->record('a', ['route_template' => str_repeat('x', 250)]);
        $blocked = $this->directory.DIRECTORY_SEPARATOR.'blocked-directory';
        $this->assertNotFalse(file_put_contents($blocked, 'not a directory'));
        config(['http-error-exports.path' => $blocked]);
        $storage = $this->create([], $this->tenantA);
        $this->request('POST', $this->jobUrl($storage['id']).'/advance')->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_code', 'storage_unavailable');
        $this->request('GET', $this->jobUrl($storage['id']).'/download')->assertConflict();
        config(['http-error-exports.path' => $this->directory, 'http-error-exports.max_bytes' => 1024]);
        $oversized = $this->create([], $this->tenantA);
        $last = null;

        for($step = 0; $step < 20; $step++) {

            $last = $this->request('POST', $this->jobUrl($oversized['id']).'/advance')->assertOk()->json('data');
            if($last['status'] === 'failed') break;

        }

        $this->assertSame('failed', $last['status']);
        $this->assertSame('size_limit', $last['failure_code']);
        $this->request('GET', $this->jobUrl($oversized['id']).'/download')->assertConflict();
        config(['http-error-exports.max_bytes' => 1024 * 1024, 'http-error-exports.max_active' => 1]);
        $active = $this->create([], $this->tenantA);
        $this->request('POST', $this->createUrl($this->tenantB), [], $this->otherActor)->assertStatus(429);
        $this->request('POST', $this->jobUrl($active['id']).'/cancel')->assertOk();
        $this->request('POST', $this->createUrl($this->tenantB), [], $this->otherActor)->assertStatus(202);

    }

    public function test_ready_files_keep_the_global_byte_and_retained_quotas_until_pruned(): void {

        config(['http-error-exports.max_bytes' => 1024, 'http-error-exports.max_total_bytes' => 1024, 'http-error-exports.max_retained' => 64]);
        $this->record('a');
        $job = $this->create([], $this->tenantA);
        $this->assertSame(1024, (int) $this->job($job['id'])->reserved_bytes);
        $this->request('POST', $this->createUrl($this->tenantB), [], $this->otherActor)->assertStatus(429);
        $ready = $this->finish($job['id']);
        $this->assertSame($ready['bytes'], (int) $this->job($job['id'])->reserved_bytes);
        $this->assertLessThan(1024, $ready['bytes']);
        // A completed file still occupies disk: a new 1024-byte reservation would exceed the budget.
        $this->request('POST', $this->createUrl($this->tenantB), [], $this->otherActor)->assertStatus(429);
        config(['http-error-exports.max_total_bytes' => 2048, 'http-error-exports.max_retained' => 1]);
        $this->request('POST', $this->createUrl($this->tenantB), [], $this->otherActor)->assertStatus(429);
        $this->assertSame(1, DB::connection('landlord')->table('http_error_exports')->count());
        DB::connection('landlord')->table('http_error_exports')->where('id', $job['id'])->update(['expires_at' => '2000-01-01 00:00:00.000000']);
        $this->assertSame(1, app(HttpErrorExportService::class)->prune());
        $this->assertFileDoesNotExist($this->artifact($job['id'], true));
        $this->request('POST', $this->createUrl($this->tenantB), [], $this->otherActor)->assertStatus(202);

    }

    public function test_ready_download_rechecks_a_stale_actor_against_current_account_status_and_version(): void {

        $this->record('a');
        $job = $this->create([], $this->tenantA);
        $this->finish($job['id']);
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertOk();
        $this->request('GET', $this->jobUrl($job['id']).'/download', [], $this->otherActor)->assertNotFound();
        // Keep the in-memory actor active to exercise the service's fresh database authorization too.
        PlatformUser::query()->whereKey($this->actor->id)->update(['status' => 'inactive']);
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertRedirect('http://app.blapos.test/login');

        try {

            app(HttpErrorExportService::class)->download($this->actor, $job['id']);
            $this->fail('A previously loaded active actor must not download after account revocation.');

        }catch(HttpExceptionInterface $failure) {

            $this->assertSame(403, $failure->getStatusCode());

        }

        PlatformUser::query()->whereKey($this->actor->id)->update(['status' => 'active', 'session_version' => 2]);
        $this->request('GET', $this->jobUrl($job['id']).'/download', [], $this->actor, 1)->assertRedirect('http://app.blapos.test/login');
        $this->actor->refresh();
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertNotFound();

    }

    public function test_expiry_pruning_preserves_a_download_until_its_response_finishes_sending(): void {

        $row = $this->record('a');
        $job = $this->create([], $this->tenantA);
        $ready = $this->finish($job['id']);
        $download = $this->request('GET', $this->jobUrl($job['id']).'/download')->assertOk();
        $path = $this->artifact($job['id'], true);
        DB::connection('landlord')->table('http_error_exports')->where('id', $job['id'])->update(['expires_at' => '2000-01-01 00:00:00.000000']);

        try {

            $this->assertSame(0, app(HttpErrorExportService::class)->prune());
            $this->assertSame('expired', $this->job($job['id'])->status);
            $this->assertFileExists($path);

        }finally {

            ob_start();

            try {

                $download->baseResponse->sendContent();
                $content = ob_get_contents();

            }finally {

                ob_end_clean();

            }

        }

        $this->assertIsString($content);
        $this->assertSame($ready['bytes'], strlen($content));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $this->assertStringContainsString($row['uuid'], $content);
        $this->assertSame(1, app(HttpErrorExportService::class)->prune());
        $this->assertFileDoesNotExist($path);
        $this->assertNull(DB::connection('landlord')->table('http_error_exports')->where('id', $job['id'])->first());

    }

    public function test_shortened_checkpoint_and_missing_ready_artifact_are_never_served_as_complete(): void {

        foreach(range(1, 5) as $index) $this->record('a');
        $job = $this->create([], $this->tenantA);
        $partial = $this->partial($job['id']);
        $handle = fopen($this->artifact($job['id']), 'r+b');
        $this->assertNotFalse($handle);

        try {

            $this->assertTrue(ftruncate($handle, (int) $partial->byte_offset - 1));

        }finally {

            fclose($handle);

        }

        $this->request('POST', $this->jobUrl($job['id']).'/advance')->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.failure_code', 'artifact_incomplete');
        $this->request('GET', $this->jobUrl($job['id']).'/download')->assertConflict();
        $ready = $this->create([], $this->tenantA);
        $this->finish($ready['id']);
        $this->assertTrue(unlink($this->artifact($ready['id'], true)));
        $this->request('GET', $this->jobUrl($ready['id']).'/download')->assertStatus(410);

    }

    public function test_scheduler_finishes_an_abandoned_task_and_pruning_is_bounded_and_keeps_live_work(): void {

        config(['http-error-exports.scheduler_seconds' => 1, 'http-error-exports.prune_limit' => 1]);
        foreach(range(1, 5) as $index) $this->record('a');
        $first = $this->create([], $this->tenantA);
        $this->assertGreaterThan(0, app(HttpErrorExportService::class)->drain());
        $this->request('GET', $this->jobUrl($first['id']))->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.rows', 5);
        $second = $this->create([], $this->tenantA);
        $this->finish($second['id']);
        $live = $this->create([], $this->tenantA);
        DB::connection('landlord')->table('http_error_exports')->whereIn('id', [$first['id'], $second['id']])->update(['expires_at' => '2000-01-01 00:00:00.000000']);
        $this->assertSame(1, app(HttpErrorExportService::class)->prune());
        $this->assertSame(1, DB::connection('landlord')->table('http_error_exports')->whereIn('id', [$first['id'], $second['id']])->count());
        $this->assertSame('queued', $this->job($live['id'])->status);
        $this->assertSame(1, app(HttpErrorExportService::class)->prune());
        $this->assertSame(0, DB::connection('landlord')->table('http_error_exports')->whereIn('id', [$first['id'], $second['id']])->count());
        $this->assertSame('queued', $this->job($live['id'])->status);

    }

    private function create(array $filters = [], ?TenantDatabase $tenant = null): array {

        return $this->request('POST', $this->createUrl($tenant), $filters)->assertStatus(202)->json('data');

    }

    private function finish(string $id): array {

        for($step = 0; $step < 100; $step++) {

            $result = $this->request('POST', $this->jobUrl($id).'/advance')->assertOk()->json('data');
            $this->assertNotContains($result['status'], ['failed', 'cancelled', 'expired'], json_encode($result, JSON_THROW_ON_ERROR));

            if($result['status'] === 'ready') return $result;

        }

        $this->fail('The small fixture did not complete within bounded export steps.');

    }

    private function partial(string $id): object {

        $previous = $this->factory->onConnect;
        $this->factory->onConnect = static function() use ($previous): void {

            if($previous !== null) $previous();
            // Force the cooperative 1 ms budget to expire within the first bounded block.
            usleep(2000);

        };

        try {

            $this->request('POST', $this->jobUrl($id).'/advance')->assertOk()->assertJsonPath('data.status', 'processing');

        }finally {

            $this->factory->onConnect = $previous;

        }

        $job = $this->job($id);
        $this->assertSame(2, (int) $job->rows);

        return $job;

    }

    private function artifact(string $id, bool $ready = false): string {

        $this->assertTrue(Str::isUuid($id));

        return $this->directory.DIRECTORY_SEPARATOR.$id.($ready ? '.csv' : '.part');

    }

    private function csv(string $id): array {

        $response = $this->request('GET', $this->jobUrl($id).'/download')->assertOk();
        $handle = null;

        try {

            $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
            $path = $response->baseResponse->getFile()->getPathname();
            $this->assertStringStartsWith(realpath($this->directory).DIRECTORY_SEPARATOR, realpath($path));
            $raw = file_get_contents($path);
            $this->assertIsString($raw);
            $handle = fopen($path, 'rb');
            $this->assertNotFalse($handle);
            $this->assertSame("\xEF\xBB\xBF", fread($handle, 3));
            $header = fgetcsv($handle, 0, ';', '"', '');
            $this->assertIsArray($header);
            $rows = [];

            while(($row = fgetcsv($handle, 0, ';', '"', '')) !== false) $rows[] = $row;

            return ['header' => $header, 'rows' => $rows, 'raw' => $raw];

        }finally {

            if(is_resource($handle)) fclose($handle);
            $this->finishSyntheticDownload($response);

        }

    }

    /** Reading a prepared file in a test must still finish the native response's shared-lock lifecycle. */
    private function finishSyntheticDownload(TestResponse $response): void {

        if(!$response->baseResponse instanceof BinaryFileResponse) return;
        $this->finishNativeDownload($response->baseResponse);

    }

    private function finishNativeDownload(BinaryFileResponse $response): void {

        $response->prepare(Request::create('http://app.blapos.test', 'HEAD'));
        $response->sendContent();

    }

    private function uuidColumn(array $header): int {

        foreach($header as $index => $label) if(str_contains(strtolower((string) $label), 'uuid')) return $index;

        $this->fail('CSV must identify the error UUID explicitly.');

    }

    private function job(string $id): object {

        $job = DB::connection('landlord')->table('http_error_exports')->where('id', $id)->first();
        $this->assertNotNull($job);

        return $job;

    }

    private function request(string $method, string $path, array $payload = [], PlatformUser|false|null $actor = false, ?int $version = null): TestResponse {

        $actor = $actor === false ? $this->actor : $actor;
        $this->withSession(['platform_user_id' => $actor?->id, 'platform_session_version' => $actor === null ? null : ($version ?? $actor->session_version)]);

        $response = $this->json($method, 'http://app.blapos.test'.$path, $payload);
        if($response->baseResponse instanceof BinaryFileResponse) $this->downloads[] = WeakReference::create($response->baseResponse);

        return $response;

    }

    private function createUrl(?TenantDatabase $tenant = null): string {

        return $this->sourceUrl($tenant).'/exports';

    }

    private function sourceUrl(?TenantDatabase $tenant = null): string {

        return $tenant === null ? '/api/http-errors' : '/api/tenants/'.$tenant->public_id.'/http-errors';

    }

    private function jobUrl(string $id): string {

        return '/api/http-errors/exports/'.$id;

    }

    private function record(string $source, array $overrides = []): array {

        $row = array_replace([
            'uuid' => (string) Str::uuid(), 'occurred_at' => '2026-12-01 12:00:00.000000', 'status' => 500,
            'method' => 'GET', 'route_name' => 'test.errors', 'route_template' => 'test/errors/{record}',
            'exception_class' => 'RuntimeException', 'source_file' => 'app/Example.php', 'source_line' => 42,
        ], $overrides);
        $pdo = $this->pdo($this->databases[$source]);
        $statement = $pdo->prepare('INSERT INTO http_exceptions(error_uuid,tenant_uuid,occurred_at,status,method,route_name,route_template,exception_class,source_file,source_line) VALUES(?,?,?,?,?,?,?,?,?,?)');
        $tenantUuid = $source === 'a' ? $this->tenantA->public_id : ($source === 'b' ? $this->tenantB->public_id : null);
        $statement->execute([
            hex2bin(str_replace('-', '', $row['uuid'])), $tenantUuid === null ? null : hex2bin(str_replace('-', '', $tenantUuid)),
            $row['occurred_at'], $row['status'], $row['method'], $row['route_name'], $row['route_template'],
            $row['exception_class'], $row['source_file'], $row['source_line'],
        ]);
        $row['id'] = (int) $pdo->lastInsertId();

        return $row;

    }

    private function pdo(?string $database = null): PDO {

        if($database !== null && !in_array($database, $this->databases, true)) throw new RuntimeException('The export fixture cannot connect to an unowned database.');
        $socket = (string) ($this->settings['unix_socket'] ?? '');
        $dsn = $socket !== '' ? 'mysql:unix_socket='.$socket : 'mysql:host='.$this->settings['host'].';port='.$this->settings['port'];
        $dsn .= ($database === null ? '' : ';dbname='.$database).';charset=utf8mb4';
        $options = $this->settings['options'] ?? [];
        $options[PDO::ATTR_ERRMODE] = PDO::ERRMODE_EXCEPTION;
        $options[PDO::ATTR_EMULATE_PREPARES] = false;
        $options[PDO::ATTR_TIMEOUT] = 1;

        return new PDO($dsn, (string) $this->settings['username'], (string) $this->settings['password'], $options);

    }

    private function writeManifest(bool $cleaned): void {

        file_put_contents($this->manifest, json_encode([
            'owner' => self::class, 'nonce' => $this->nonce, 'databases' => $this->databases,
            'created' => $this->created, 'directory' => $this->directory, 'cleaned' => $cleaned,
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);

    }

    private function cleanup(): void {

        if($this->administration !== null) {

            foreach(['landlord', 'tenant', 'platform_export_test_a', 'platform_export_test_b'] as $name) DB::purge($name);

            foreach(array_reverse($this->created) as $database) {

                if(preg_match(self::DATABASE_PATTERN, $database) !== 1 || !in_array($database, $this->databases, true)) throw new RuntimeException('Unsafe owned export fixture cleanup.');
                $pdo = $this->pdo($database);
                $nonce = $pdo->query('SELECT nonce FROM platform_http_error_export_guard')->fetchColumn();

                if(!is_string($nonce) || !hash_equals($this->nonce, $nonce)) throw new RuntimeException('Export fixture ownership guard mismatch.');
                $pdo = null;
                $this->administration->exec('DROP DATABASE `'.$database.'`');
                $this->assertSame(0, (int) $this->administration->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='".$database."'")->fetchColumn());

            }

            $this->created = [];
            $this->administration = null;

        }

        if(isset($this->directory) && is_dir($this->directory)) {

            $root = realpath(storage_path('app'));
            $target = realpath($this->directory);

            if($root === false || $target === false || !str_starts_with($target, $root.DIRECTORY_SEPARATOR)
                || preg_match('/\Ablapos_testing_http_error_export_[0-9]{14}_[a-f0-9]{8}-files\z/D', basename($target)) !== 1
                || !hash_equals($this->nonce, (string) file_get_contents($target.'/.owner'))) throw new RuntimeException('Unsafe private export fixture cleanup.');

            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            $entries = [];

            foreach($files as $file) {

                if($file->isLink() || !str_starts_with((string) $file->getRealPath(), $target.DIRECTORY_SEPARATOR)) throw new RuntimeException('Unexpected path in owned export fixture.');
                if($file->getPathname() === $target.DIRECTORY_SEPARATOR.'.owner') continue;
                $entries[] = ['path' => $file->getPathname(), 'directory' => $file->isDir()];

            }

            // Windows can retain a pending deletion while either SPL iterator/current entry is alive.
            unset($file, $files);

            foreach($entries as $entry) {

                if($entry['directory']) rmdir($entry['path']);
                else unlink($entry['path']);

            }

            try {

                unlink($target.DIRECTORY_SEPARATOR.'.owner');
                $removed = false;

                for($attempt = 0; $attempt < 6; $attempt++) {

                    clearstatcache(true, $target);

                    if(@rmdir($target) || !is_dir($target)) {

                        $removed = true;
                        break;

                    }

                    if($attempt < 5) usleep(25_000 * (1 << $attempt));

                }

                if(!$removed) throw new RuntimeException('The owned export directory remains after bounded Windows deletion retries.');
                $this->assertDirectoryDoesNotExist($target);

            }catch(Throwable $failure) {

                // Preserve ownership evidence if the OS still holds an artifact or directory handle.
                if(is_dir($target)) file_put_contents($target.DIRECTORY_SEPARATOR.'.owner', $this->nonce, LOCK_EX);
                throw $failure;

            }

        }

        if(isset($this->manifest)) $this->writeManifest(true);

    }

}

final class PlatformHttpErrorExportFactory extends HttpErrorConnectionFactory {

    public array $databases = [];
    public array $failures = [];
    public ?Closure $onConnect = null;

    public function connect(array $settings): PDO {

        $database = (string) ($settings['database'] ?? '');
        $this->databases[] = $database;

        if(in_array($database, $this->failures, true)) throw new PDOException('NEVER_LOG_THIS secret database failure.');
        if($this->onConnect !== null)($this->onConnect)($settings);

        return parent::connect($settings);

    }

}
