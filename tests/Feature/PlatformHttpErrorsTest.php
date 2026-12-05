<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{InitializeTenantExecutionContext, ResolveTenant};
use App\Models\System\Organizations\{User};
use App\Models\System\Tenancy\{PlatformUser, TenantDatabase};
use App\Services\Security\HttpErrors\{HttpErrorConnectionFactory};
use App\Services\System\Tenancy\{TenantContext};
use Closure;
use Illuminate\Http\{Request};
use Illuminate\Support\Facades\{Artisan, DB, Log};
use Illuminate\Support\{Str};
use Illuminate\Testing\{TestResponse};
use Monolog\Handler\{TestHandler};
use PDO;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpFoundation\{Response};
use Tests\{TestCase};
use Throwable;

/** Committed, guarded local fixtures let the independent reader see real tenant boundaries. */
final class PlatformHttpErrorsTest extends TestCase {

    private const DATABASE_PATTERN = '/\Ablapos_testing_http_error_ui_[0-9]{14}_[a-f0-9]{8}_[cab]\z/D';

    private array $settings;
    private array $databases = [];
    private array $created = [];
    private string $nonce;
    private string $manifest;
    private ?PDO $administration = null;
    private array $rows = [];
    private array $queries = [];
    private bool $collectQueries = false;
    private PlatformUser $actor;
    private PlatformUser $otherActor;
    private TenantDatabase $tenantA;
    private TenantDatabase $tenantB;
    private PlatformHttpErrorTestFactory $factory;
    private TestHandler $logs;

    protected function setUp(): void {

        parent::setUp();
        $this->settings = array_replace(config('database.connections.mysql'), ['url' => null]);
        $this->assertSame('blapos_testing', $this->settings['database']);
        $this->assertContains(strtolower((string) $this->settings['host']), ['127.0.0.1', 'localhost', '::1']);
        $base = 'blapos_testing_http_error_ui_'.gmdate('YmdHis').'_'.bin2hex(random_bytes(4));
        $this->databases = ['central' => $base.'_c', 'a' => $base.'_a', 'b' => $base.'_b'];
        $this->nonce = bin2hex(random_bytes(24));
        $this->manifest = storage_path('app/'.$base.'-manifest.json');
        $this->assertFileDoesNotExist($this->manifest);
        $this->administration = $this->pdo();
        $this->writeManifest(false);

        try {

            foreach($this->databases as $database) {

                $this->assertMatchesRegularExpression(self::DATABASE_PATTERN, $database);
                $this->administration->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $this->created[] = $database;
                $connection = $this->pdo($database);
                $connection->exec('CREATE TABLE platform_http_error_test_guard (nonce CHAR(48) NOT NULL)');
                $connection->prepare('INSERT INTO platform_http_error_test_guard(nonce) VALUES(?)')->execute([$this->nonce]);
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
                'tenancy.database_prefix' => 'blapos_testing_http_error_ui_',
                'tenancy.enforce_database_prefix' => true,
                'database.connections.landlord' => array_replace($this->settings, ['database' => $this->databases['central']]),
                'database.connections.platform_error_test_a' => array_replace($this->settings, ['database' => $this->databases['a']]),
                'database.connections.platform_error_test_b' => array_replace($this->settings, ['database' => $this->databases['b']]),
                'error-persistence.enabled' => false,
                'logging.default' => 'platform_http_error_test',
                'logging.channels.platform_http_error_test' => ['driver' => 'monolog', 'handler' => TestHandler::class],
            ]);
            // A tenant URL pointing elsewhere must not overrule the trusted registry's selected database.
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
                ], '--force' => true, '--no-interaction' => true,
            ]));

            foreach(['a', 'b'] as $source) {

                $this->assertSame(0, Artisan::call('migrate', [
                    '--database' => 'platform_error_test_'.$source,
                    '--path' => 'database/migrations/2026_12_01_000001_create_http_exceptions_table.php',
                    '--force' => true, '--no-interaction' => true,
                ]));

            }

            DB::setDefaultConnection('landlord');
            $this->actor = PlatformUser::query()->create(['name' => 'Platform A', 'email' => 'platform-a@example.test', 'password' => 'not-used-by-session-fixture', 'status' => 'active', 'session_version' => 1]);
            $this->otherActor = PlatformUser::query()->create(['name' => 'Platform B', 'email' => 'platform-b@example.test', 'password' => 'not-used-by-session-fixture', 'status' => 'active', 'session_version' => 1]);
            $this->tenantA = TenantDatabase::query()->create(['public_id' => (string) Str::uuid(), 'slug' => 'alpha', 'database_name' => $this->databases['a'], 'status' => 'active']);
            $this->tenantB = TenantDatabase::query()->create(['public_id' => (string) Str::uuid(), 'slug' => 'beta', 'database_name' => $this->databases['b'], 'status' => 'suspended']);
            DB::connection('landlord')->table('tenant_domains')->insert(['tenant_database_id' => $this->tenantA->id, 'domain' => 'alpha.blapos.test', 'is_primary' => true, 'status' => 'active']);
            $this->factory = new PlatformHttpErrorTestFactory;
            $this->app->instance(HttpErrorConnectionFactory::class, $this->factory);
            Log::forgetChannel('platform_http_error_test');
            $this->logs = Log::driver()->getLogger()->getHandlers()[0];
            DB::listen(function($query): void {

                if($this->collectQueries) $this->queries[] = strtolower($query->sql);

            });

        }catch(Throwable $failure) {

            $this->cleanup();
            throw $failure;

        }

    }

    protected function tearDown(): void {

        try {

            $this->cleanup();

        }finally {

            parent::tearDown();

        }

    }

    public function test_only_an_active_unrevoked_platform_session_can_consult_errors(): void {

        $this->record('central');
        $url = '/api/httpErrors?'.http_build_query(['code' => 100, 'date_from' => 'invalid']);
        $this->request($url, null)->assertRedirect('http://app.blapos.test/login');
        $this->assertSame([], $this->factory->databases);
        $this->assertSame([], array_values(array_filter($this->queries, static fn($sql) => str_contains($sql, 'tenant_databases') || str_contains($sql, 'http_exceptions'))));
        // A tenant-style session with the same numerical ID grants no platform authority.
        $this->withSession(['user_id' => $this->actor->id, '_user_session_version' => 1]);
        $this->request('/api/httpErrors', null)->assertRedirect('http://app.blapos.test/login');
        $this->assertSame([], $this->factory->databases);
        $this->actor->forceFill(['status' => 'inactive'])->save();
        $this->request('/api/httpErrors')->assertRedirect('http://app.blapos.test/login');
        $this->assertSame([], $this->factory->databases);
        $this->actor->forceFill(['status' => 'active', 'session_version' => 2])->save();
        $this->request('/api/httpErrors', $this->actor, 1)->assertRedirect('http://app.blapos.test/login');
        $this->assertSame([], $this->factory->databases);
        $this->request('/api/httpErrors', $this->actor, 2)->assertOk()->assertJsonCount(1, 'data');

    }

    public function test_central_and_each_tenant_remain_separate_even_when_uuids_overlap(): void {

        $uuid = (string) Str::uuid();
        $this->record('central', ['uuid' => $uuid, 'status' => 400]);
        $this->record('a', ['uuid' => $uuid, 'status' => 500]);
        $this->record('b', ['uuid' => $uuid, 'status' => 403]);
        $this->request('/api/httpErrors')->assertOk()->assertJsonPath('context.type', 'central')->assertJsonPath('data.0.status', 400)->assertJsonCount(1, 'data');
        $this->request($this->tenantUrl($this->tenantA))->assertOk()->assertJsonPath('context.id', $this->tenantA->public_id)->assertJsonPath('data.0.status', 500)->assertJsonCount(1, 'data');
        $this->request($this->tenantUrl($this->tenantB))->assertOk()->assertJsonPath('context.id', $this->tenantB->public_id)->assertJsonPath('data.0.status', 403)->assertJsonCount(1, 'data');
        $this->assertSame([$this->databases['central'], $this->databases['a'], $this->databases['b']], $this->factory->databases);

    }

    public function test_an_authenticated_system_principal_is_not_a_platform_administrator(): void {

        // The branch middleware belongs to the tenant business schema, not this landlord fixture.
        $this->withoutMiddleware(InitializeTenantExecutionContext::class);
        $systemUser = (new User)->setRawAttributes(['id' => $this->actor->id, 'status' => 'active', 'session_version' => 1], true);
        $this->actingAs($systemUser, 'web');
        $this->request('/api/httpErrors', null)->assertRedirect('http://app.blapos.test/login');
        $this->assertSame([], $this->factory->databases);

    }

    public function test_a_tenant_host_cannot_reach_the_platform_error_api_even_with_platform_session_keys(): void {

        // Domain routing is exercised independently of provisioning the tenant's unrelated business schema.
        $this->withoutMiddleware(ResolveTenant::class);
        $this->withSession(['platform_user_id' => $this->actor->id, 'platform_session_version' => $this->actor->session_version]);
        $this->getJson('http://alpha.blapos.test/api/httpErrors')->assertNotFound();
        $this->assertSame([], $this->factory->databases);

    }

    public function test_tenant_options_are_small_paginated_metadata_and_escape_search_wildcards(): void {

        $first = $this->request('/api/httpErrors/tenantOptions?per_page=1')->assertOk()->assertJsonCount(1, 'data');
        $first->assertJsonPath('data.0.id', $this->tenantA->public_id)->assertJsonPath('data.0.label', 'alpha');
        $second = $this->request('/api/httpErrors/tenantOptions?'.http_build_query(['per_page' => 1, 'cursor' => $first->json('meta.next_cursor')]))->assertOk()->assertJsonCount(1, 'data');
        $second->assertJsonPath('data.0.id', $this->tenantB->public_id)->assertJsonPath('data.0.status', 'suspended');
        $this->assertNull($second->json('meta.next_cursor'));
        $keys = array_keys($first->json('data.0'));
        sort($keys);
        $this->assertSame(['id', 'label', 'status'], $keys);
        $first->assertJsonMissingPath('meta.total');
        $this->request('/api/httpErrors/tenantOptions?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->request('/api/httpErrors/tenantOptions?q='.$this->tenantB->public_id)->assertOk()->assertJsonPath('data.0.id', $this->tenantB->public_id)->assertJsonCount(1, 'data');
        $this->request('/api/httpErrors/tenantOptions?'.http_build_query(['per_page' => 1, 'q' => 'b', 'cursor' => $first->json('meta.next_cursor')]))->assertUnprocessable()->assertJsonValidationErrors('cursor');
        $this->assertSame([], $this->factory->databases);

    }

    public function test_uuid_is_exact_and_list_and_detail_have_deliberate_projections(): void {

        $row = $this->record('a', ['status' => 418]);
        $this->record('a', ['status' => 500]);
        $response = $this->request($this->tenantUrl($this->tenantA).'?'.http_build_query(['uuid' => strtoupper($row['uuid']), 'code' => 418]));
        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $row['uuid']);
        $keys = array_keys($response->json('data.0'));
        sort($keys);
        $expected = ['uuid', 'status', 'occurred_at', 'method', 'route_name', 'route_template'];
        sort($expected);
        $this->assertSame($expected, $keys);
        $response->assertJsonMissingPath('meta.total')->assertJsonMissingPath('meta.last_page');
        $this->request($this->tenantUrl($this->tenantA).'?uuid='.substr($row['uuid'], 0, 12))->assertUnprocessable()->assertJsonValidationErrors('uuid');
        $this->request($this->tenantUrl($this->tenantA).'?'.http_build_query(['uuid' => $row['uuid'], 'code' => 500]))->assertOk()->assertJsonCount(0, 'data');
        $detail = $this->request($this->tenantUrl($this->tenantA).'/'.$row['uuid']);
        $detail->assertOk()->assertJsonPath('data.uuid', $row['uuid'])->assertJsonPath('data.exception_class', 'RuntimeException')->assertJsonPath('data.source_file', 'app/Example.php')->assertJsonPath('data.source_line', 42);
        foreach(['error_uuid', 'tenant_uuid', 'database_name', 'message', 'trace', 'created_at', 'created_by'] as $private) $detail->assertJsonMissingPath('data.'.$private);
        $this->request($this->tenantUrl($this->tenantB).'/'.$row['uuid'])->assertNotFound();

    }

    public function test_date_filters_use_the_lima_day_with_utc_microsecond_boundaries(): void {

        $before = $this->record('a', ['occurred_at' => '2026-12-01 04:59:59.999999']);
        $start = $this->record('a', ['occurred_at' => '2026-12-01 05:00:00.000000']);
        $afterStart = $this->record('a', ['occurred_at' => '2026-12-01 05:00:00.000001']);
        $end = $this->record('a', ['occurred_at' => '2026-12-02 04:59:59.999999']);
        $after = $this->record('a', ['occurred_at' => '2026-12-02 05:00:00.000000']);
        $response = $this->request($this->tenantUrl($this->tenantA).'?date_from=2026-12-01&date_to=2026-12-01');
        $response->assertOk()->assertJsonPath('meta.timezone', 'America/Lima');
        $this->assertSame([$end['uuid'], $afterStart['uuid'], $start['uuid']], array_column($response->json('data'), 'uuid'));
        $this->assertSame('2026-12-02T04:59:59.999999Z', $response->json('data.0.occurred_at'));
        $this->assertNotContains($before['uuid'], array_column($response->json('data'), 'uuid'));
        $this->assertNotContains($after['uuid'], array_column($response->json('data'), 'uuid'));

    }

    public function test_cursor_walks_both_directions_and_holds_a_snapshot_during_new_and_late_events(): void {

        $expected = [];

        foreach(range(1, 12) as $index) {

            $expected[] = $this->record('a', ['occurred_at' => '2026-12-01 12:00:00.'.sprintf('%06d', intdiv($index, 3))]);

        }

        usort($expected, static fn($left, $right) => strcmp($right['occurred_at'], $left['occurred_at']) ?: ($right['id'] <=> $left['id']));
        $url = $this->tenantUrl($this->tenantA);
        $filter = ['code' => 500, 'date_from' => '2026-12-01', 'date_to' => '2026-12-01', 'per_page' => 3];
        $first = $this->request($url.'?'.http_build_query($filter))->assertOk();
        $firstUuids = array_column($first->json('data'), 'uuid');
        $this->assertSame(array_column(array_slice($expected, 0, 3), 'uuid'), $firstUuids);
        $this->assertNull($first->json('meta.previous_cursor'));
        $newer = $this->record('a', ['occurred_at' => '2026-12-01 23:59:59.000000']);
        $late = $this->record('a', ['occurred_at' => '2026-12-01 06:00:00.000000']);
        $second = $this->request($url.'?'.http_build_query($filter + ['cursor' => $first->json('meta.next_cursor')]))->assertOk();
        $this->assertSame(array_column(array_slice($expected, 3, 3), 'uuid'), array_column($second->json('data'), 'uuid'));
        $previous = $this->request($url.'?'.http_build_query($filter + ['cursor' => $second->json('meta.previous_cursor')]))->assertOk();
        $this->assertSame($firstUuids, array_column($previous->json('data'), 'uuid'));
        $collected = [...$firstUuids, ...array_column($second->json('data'), 'uuid')];
        $page = $second;

        for($iteration = 0; $page->json('meta.has_more') && $iteration < 10; $iteration++) {

            $page = $this->request($url.'?'.http_build_query($filter + ['cursor' => $page->json('meta.next_cursor')]))->assertOk();
            $collected = [...$collected, ...array_column($page->json('data'), 'uuid')];

        }

        $this->assertSame(array_column($expected, 'uuid'), $collected);
        $this->assertCount(count($collected), array_unique($collected));
        $this->assertNull($page->json('meta.next_cursor'));
        $fresh = $this->request($url.'?'.http_build_query(array_replace($filter, ['per_page' => 50])))->assertOk();
        $this->assertContains($newer['uuid'], array_column($fresh->json('data'), 'uuid'));
        $this->assertContains($late['uuid'], array_column($fresh->json('data'), 'uuid'));

    }

    public function test_cursor_cannot_cross_filters_page_size_tenant_actor_or_revoked_session_version(): void {

        foreach(range(1, 5) as $index) $this->record('a', ['occurred_at' => '2026-12-01 12:00:0'.$index.'.000000']);
        $url = $this->tenantUrl($this->tenantA);
        $filter = ['code' => 500, 'date_from' => '2026-12-01', 'date_to' => '2026-12-01', 'per_page' => 2];
        $token = $this->request($url.'?'.http_build_query($filter))->assertOk()->json('meta.next_cursor');
        $this->assertIsString($token);
        $mutations = [
            ['code' => 404], ['uuid' => (string) Str::uuid()], ['date_from' => '2026-11-30'],
            ['date_to' => '2026-12-02'], ['per_page' => 3], ['sort_direction' => 'asc'], ['cursor' => substr($token, 0, -3).'xxx'],
        ];

        foreach($mutations as $mutation) $this->request($url.'?'.http_build_query(array_replace($filter, ['cursor' => $token], $mutation)))->assertUnprocessable()->assertJsonValidationErrors('cursor');
        $this->request($this->tenantUrl($this->tenantB).'?'.http_build_query($filter + ['cursor' => $token]))->assertUnprocessable()->assertJsonValidationErrors('cursor');
        $this->request('/api/httpErrors?'.http_build_query($filter + ['cursor' => $token]))->assertUnprocessable()->assertJsonValidationErrors('cursor');
        $this->request($url.'?'.http_build_query($filter + ['cursor' => $token]), $this->otherActor)->assertUnprocessable()->assertJsonValidationErrors('cursor');
        $this->actor->forceFill(['session_version' => 3])->save();
        $this->request($url.'?'.http_build_query($filter + ['cursor' => $token]), $this->actor, 3)->assertUnprocessable()->assertJsonValidationErrors('cursor');

    }

    public function test_invalid_filters_are_rejected_and_unknown_tenants_never_select_a_database(): void {

        foreach([
            ['uuid' => 'not-a-uuid'], ['code' => 399], ['code' => 600], ['code' => '500 OR 1=1'],
            ['date_from' => '2026-02-30'], ['date_from' => '2026-12-02', 'date_to' => '2026-12-01'],
            ['per_page' => 0], ['per_page' => 51], ['sort_direction' => 'unknown'], ['cursor' => str_repeat('a', 4097)],
        ] as $filter) $this->request('/api/httpErrors?'.http_build_query($filter))->assertUnprocessable();
        $this->request('/api/tenants/'.Str::uuid().'/httpErrors')->assertNotFound();
        $this->request('/api/tenants/not-a-uuid/httpErrors')->assertNotFound();
        $this->assertSame([], $this->factory->databases);

    }

    public function test_ascending_errors_preserve_filters_and_cursor_order_across_tied_dates(): void {
        $newest = $this->record('a', ['occurred_at' => '2026-12-01 12:00:09.000000']);
        $tieFirst = $this->record('a', ['occurred_at' => '2026-12-01 12:00:06.000000']);
        $oldest = $this->record('a', ['occurred_at' => '2026-12-01 12:00:03.000000']);
        $tieSecond = $this->record('a', ['occurred_at' => $tieFirst['occurred_at']]);
        $this->record('a', ['status' => 403, 'occurred_at' => $oldest['occurred_at']]);
        $base = $this->tenantUrl($this->tenantA);
        $filters = ['sort_direction' => 'asc', 'code' => 500, 'per_page' => 2];
        $first = $this->request($base.'?'.http_build_query($filters))->assertOk();
        $this->assertSame([$oldest['uuid'], $tieFirst['uuid']], array_column($first->json('data'), 'uuid'));
        $second = $this->request($base.'?'.http_build_query($filters + ['cursor' => $first->json('meta.next_cursor')]))->assertOk();
        $this->assertSame([$tieSecond['uuid'], $newest['uuid']], array_column($second->json('data'), 'uuid'));
        $previous = $this->request($base.'?'.http_build_query($filters + ['cursor' => $second->json('meta.previous_cursor')]))->assertOk();
        $this->assertSame($first->json('data'), $previous->json('data'));
        $descending = array_replace($filters, ['sort_direction' => 'desc']);
        $this->request($base.'?'.http_build_query($descending + ['cursor' => $first->json('meta.next_cursor')]))
            ->assertUnprocessable()->assertJsonValidationErrors('cursor');
    }

    public function test_platform_clients_sort_by_name_before_pagination_and_keep_status_filters(): void {
        foreach(range(1, 12) as $index) {
            TenantDatabase::query()->create([
                'public_id' => (string) Str::uuid(),
                'slug' => sprintf('listed-%02d', $index),
                'database_name' => sprintf('blapos_testing_platform_list_%02d', $index),
                'status' => $index === 12 ? 'suspended' : 'active',
            ]);
        }

        $base = '/api/tenants?search=listed&status=active&per_page=10';
        $asc = $this->request($base)->assertOk()->assertJsonPath('meta.total', 11);
        $this->assertSame('listed-01', $asc->json('data.0.slug'));
        $this->assertSame('listed-10', $asc->json('data.9.slug'));
        $desc = $this->request($base.'&sort_direction=desc')->assertOk();
        $this->assertSame('listed-11', $desc->json('data.0.slug'));
        $this->assertSame('listed-02', $desc->json('data.9.slug'));
        $this->request($base.'&sort_direction=desc&page=2')->assertOk()->assertJsonPath('data.0.slug', 'listed-01')->assertJsonCount(1, 'data');
        $this->request($base.'&sort_direction=unknown')->assertUnprocessable()->assertJsonValidationErrors('sort_direction');
        $this->request($base.'&sort_direction=desc', null)->assertRedirect('http://app.blapos.test/login');
    }

    public function test_query_parameters_cannot_choose_a_database_company_or_different_tenant(): void {

        $forged = ['database_name' => $this->databases['b'], 'company_id' => 99, 'tenant' => $this->tenantB->public_id];

        foreach($forged as $field => $value) {

            $query = http_build_query([$field => $value]);
            $this->request('/api/httpErrors?'.$query, null)->assertRedirect('http://app.blapos.test/login');
            $this->request('/api/httpErrors?'.$query)->assertUnprocessable();
            $this->request($this->tenantUrl($this->tenantA).'?'.$query)->assertUnprocessable();

            if($field !== 'tenant') $this->request('/api/httpErrors/tenantOptions?'.$query)->assertUnprocessable();

        }

        $this->assertSame([], $this->factory->databases);

    }

    public function test_a_failed_or_missing_tenant_store_returns_503_without_falling_back_or_exposing_secrets(): void {

        $this->record('central', ['status' => 418]);
        $this->record('a', ['status' => 419]);
        $this->factory->failures = [$this->databases['b']];
        $response = $this->request($this->tenantUrl($this->tenantB));
        $response->assertServiceUnavailable();
        $this->assertStringNotContainsString('NEVER_LOG_THIS', $response->getContent());
        $this->assertSame([$this->databases['b']], $this->factory->databases);
        $this->assertStringNotContainsString('NEVER_LOG_THIS', json_encode($this->logs->getRecords(), JSON_THROW_ON_ERROR));
        $this->factory->failures = [];
        $this->pdo($this->databases['b'])->exec('DROP TABLE http_exceptions');
        $this->request($this->tenantUrl($this->tenantB))->assertServiceUnavailable();
        $this->assertNotContains($this->databases['central'], $this->factory->databases);
        $this->assertNotContains($this->databases['a'], $this->factory->databases);
        $this->request($this->tenantUrl($this->tenantA))->assertOk()->assertJsonPath('data.0.status', 419);

    }

    public function test_reader_preserves_default_connection_context_configuration_and_business_log_context(): void {

        $this->record('b');
        $probe = new PlatformHttpErrorContextProbe($this->tenantA);
        $this->app->instance(PlatformHttpErrorContextProbe::class, $probe);

        foreach(app('router')->getRoutes() as $route) {

            if(str_contains($route->uri(), 'httpErrors')) $route->middleware(PlatformHttpErrorContextProbe::class);

        }

        $this->request($this->tenantUrl($this->tenantB))->assertOk()->assertJsonCount(1, 'data');
        $this->assertNotEmpty($probe->before);
        $this->assertSame($probe->before, $probe->after);
        $this->factory->failures = [$this->databases['b']];
        $probe->before = $probe->after = [];
        $this->request($this->tenantUrl($this->tenantB))->assertServiceUnavailable();
        $this->assertNotEmpty($probe->before);
        $this->assertSame($probe->before, $probe->after);

    }

    private function request(string $path, PlatformUser|false|null $actor = false, ?int $version = null): TestResponse {

        $actor = $actor === false ? $this->actor : $actor;
        $this->withSession(['platform_user_id' => $actor?->id, 'platform_session_version' => $actor === null ? null : ($version ?? $actor->session_version)]);
        $this->collectQueries = true;

        try {

            return $this->getJson('http://app.blapos.test'.$path);

        }finally {

            $this->collectQueries = false;

        }

    }

    private function tenantUrl(TenantDatabase $tenant): string {

        return '/api/tenants/'.$tenant->public_id.'/httpErrors';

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

        if($database !== null && !in_array($database, $this->databases, true)) throw new RuntimeException('The fixture cannot connect to an unowned database.');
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
            'created' => $this->created, 'cleaned' => $cleaned,
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);

    }

    private function cleanup(): void {

        if($this->administration === null) return;

        foreach(['landlord', 'tenant', 'platform_error_test_a', 'platform_error_test_b'] as $name) DB::purge($name);

        foreach(array_reverse($this->created) as $database) {

            if(preg_match(self::DATABASE_PATTERN, $database) !== 1 || !in_array($database, $this->databases, true)) throw new RuntimeException('Unsafe owned fixture cleanup.');
            $pdo = $this->pdo($database);
            $nonce = $pdo->query('SELECT nonce FROM platform_http_error_test_guard')->fetchColumn();

            if(!is_string($nonce) || !hash_equals($this->nonce, $nonce)) throw new RuntimeException('Fixture ownership guard mismatch.');
            $pdo = null;
            $this->administration->exec('DROP DATABASE `'.$database.'`');
            $this->assertSame(0, (int) $this->administration->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='".$database."'")->fetchColumn());

        }

        $this->created = [];
        $this->writeManifest(true);
        $this->administration = null;

    }

}

final class PlatformHttpErrorTestFactory extends HttpErrorConnectionFactory {

    public array $databases = [];
    public array $failures = [];

    public function connect(array $settings): PDO {

        $database = (string) ($settings['database'] ?? '');
        $this->databases[] = $database;

        if(in_array($database, $this->failures, true)) throw new PDOException('NEVER_LOG_THIS secret database failure.');

        return parent::connect($settings);

    }

}

/** Captures inside the actual authenticated route, before the surrounding web middleware unwinds. */
final class PlatformHttpErrorContextProbe {

    public array $before = [];
    public array $after = [];

    public function __construct(private readonly TenantDatabase $tenant) {

    }

    public function handle(Request $request, Closure $next): Response {

        $originalDefault = DB::getDefaultConnection();
        $originalTenant = app(TenantContext::class)->get();
        $originalLog = Log::sharedContext();
        DB::setDefaultConnection('platform_error_test_a');
        app(TenantContext::class)->set($this->tenant);
        Log::shareContext(['business_probe' => 'keep-this-context', 'tenant_id' => $this->tenant->public_id]);
        $this->before = $this->snapshot();

        try {

            return $next($request);

        }finally {

            $this->after = $this->snapshot();
            DB::setDefaultConnection($originalDefault);
            app(TenantContext::class)->set($originalTenant);
            Log::flushSharedContext();
            Log::shareContext($originalLog);

        }

    }

    private function snapshot(): array {

        return [
            'default' => DB::getDefaultConnection(), 'tenant' => app(TenantContext::class)->get()?->public_id,
            'configuration_digest' => hash('sha256', json_encode(config('database'), JSON_THROW_ON_ERROR)),
            'read_timeout' => ini_get('mysqlnd.net_read_timeout'),
            'log' => Log::sharedContext(),
        ];

    }

}
