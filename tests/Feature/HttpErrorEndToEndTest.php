<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{InitializeTenantExecutionContext};
use App\Models\System\Organizations\{User};
use App\Models\System\Tenancy\{PlatformUser, TenantDatabase};
use App\Services\Security\HttpErrors\{HttpErrorConnectionFactory, HttpErrorPersistenceService, HttpErrorSpool};
use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Support\Facades\{Artisan, DB, Log, Route};
use Illuminate\Support\{Str};
use Illuminate\Testing\{TestResponse};
use Monolog\Handler\{TestHandler};
use PDO;
use RuntimeException;
use Tests\{TestCase};
use Throwable;

/** Real HTTP capture, private spool, independent SQL delivery and authenticated detail lookup. */
final class HttpErrorEndToEndTest extends TestCase {

    private const DATABASE_PATTERN = '/\Ablapos_testing_error_flow_[0-9]{14}_[a-f0-9]{8}_[cab]\z/D';

    private array $settings;
    private array $databases = [];
    private array $created = [];
    private string $nonce;
    private string $manifest;
    private string $directory;
    private ?PDO $administration = null;
    private PlatformUser $actor;
    private TenantDatabase $tenantA;
    private TenantDatabase $tenantB;
    private HttpErrorEndToEndSpool $spool;
    private HttpErrorEndToEndConnections $connections;
    private TestHandler $logs;

    protected function setUp(): void {

        parent::setUp();
        $this->settings = array_replace(config('database.connections.mysql'), ['url' => null]);
        $this->assertSame('blapos_testing', $this->settings['database']);
        $this->assertContains(strtolower((string) $this->settings['host']), ['127.0.0.1', 'localhost', '::1']);
        $base = 'blapos_testing_error_flow_'.gmdate('YmdHis').'_'.bin2hex(random_bytes(4));
        $this->databases = ['central' => $base.'_c', 'a' => $base.'_a', 'b' => $base.'_b'];
        $this->nonce = bin2hex(random_bytes(24));
        $this->manifest = storage_path('app/'.$base.'-manifest.json');
        $this->directory = storage_path('framework/testing/'.$base);
        $this->assertFileDoesNotExist($this->manifest);
        $this->assertDirectoryDoesNotExist($this->directory);
        mkdir($this->directory, 0700, true);
        $this->administration = $this->pdo();
        $this->writeManifest(false);

        try {

            foreach($this->databases as $database) {

                $this->assertMatchesRegularExpression(self::DATABASE_PATTERN, $database);
                $this->administration->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $this->created[] = $database;
                $pdo = $this->pdo($database);
                $pdo->exec('CREATE TABLE http_error_flow_test_guard (nonce CHAR(48) NOT NULL)');
                $pdo->prepare('INSERT INTO http_error_flow_test_guard(nonce) VALUES(?)')->execute([$this->nonce]);
                $this->writeManifest(false);

            }

            config([
                'app.debug' => false,
                'app.timezone' => 'America/Lima',
                'app.url' => 'http://app.blapos.test',
                'tenancy.base_domain' => 'blapos.test',
                'tenancy.platform_subdomain' => 'app',
                'tenancy.resolver_cache_seconds' => 0,
                'tenancy.landlord_connection' => 'landlord',
                'tenancy.tenant_connection' => 'tenant',
                'tenancy.database_prefix' => 'blapos_testing_error_flow_',
                'tenancy.enforce_database_prefix' => true,
                'database.connections.landlord' => array_replace($this->settings, ['database' => $this->databases['central']]),
                'database.connections.tenant' => array_replace($this->settings, ['database' => $this->databases['a']]),
                'database.connections.error_flow_test_a' => array_replace($this->settings, ['database' => $this->databases['a']]),
                'database.connections.error_flow_test_b' => array_replace($this->settings, ['database' => $this->databases['b']]),
                'error-persistence.enabled' => true,
                'error-persistence.spool_path' => $this->directory,
                'error-persistence.shards' => 1,
                'error-persistence.segments_per_shard' => 2,
                'error-persistence.segment_bytes' => 1048576,
                'error-persistence.batch_size' => 25,
                'error-persistence.drain_seconds' => 5,
                'logging.default' => 'http_error_flow_test',
                'logging.channels.http_error_flow_test' => ['driver' => 'monolog', 'handler' => TestHandler::class],
            ]);
            DB::purge('landlord');
            DB::purge('tenant');
            DB::setDefaultConnection('landlord');
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => 'landlord', '--path' => [
                    'database/migrations/landlord/2026_06_25_000001_create_tenant_registry_tables.php',
                    'database/migrations/landlord/2026_12_01_000001_create_http_exceptions_table.php',
                ], '--force' => true, '--no-interaction' => true,
            ]));

            foreach(['a', 'b'] as $source) {

                $this->assertSame(0, Artisan::call('migrate', [
                    '--database' => 'error_flow_test_'.$source,
                    '--path' => 'database/migrations/2026_12_01_000001_create_http_exceptions_table.php',
                    '--force' => true, '--no-interaction' => true,
                ]));

            }

            DB::setDefaultConnection('landlord');
            $this->actor = PlatformUser::query()->create(['name' => 'Error flow administrator', 'email' => 'flow@example.test', 'password' => 'not-used-by-session-fixture', 'status' => 'active', 'session_version' => 1]);
            $this->tenantA = $this->tenant('alpha', 'a');
            $this->tenantB = $this->tenant('beta', 'b');
            $this->spool = new HttpErrorEndToEndSpool;
            $this->connections = new HttpErrorEndToEndConnections(array_values($this->databases));
            $this->app->instance(HttpErrorSpool::class, $this->spool);
            $this->app->instance(HttpErrorConnectionFactory::class, $this->connections);
            Log::forgetChannel('http_error_flow_test');
            $this->logs = Log::driver()->getLogger()->getHandlers()[0];

            // These isolated triggers exercise the production HTTP pipeline, not an alternate renderer.
            Route::domain('alpha.blapos.test')->middleware('web')->get('/_tests/error-flow/system/{status}', static fn(int $status) => abort($status, 'PRIVATE_EXCEPTION_SENTINEL'))->name('tests.error-flow.system');
            Route::domain('beta.blapos.test')->middleware('web')->get('/_tests/error-flow/guest/{status}', static fn(int $status) => abort($status, 'PRIVATE_EXCEPTION_SENTINEL'))->name('tests.error-flow.guest');
            Route::domain('app.blapos.test')->middleware(['web', 'platform.auth'])->get('/_tests/error-flow/platform/{status}', static fn(int $status) => abort($status, 'PRIVATE_EXCEPTION_SENTINEL'))->name('tests.error-flow.platform');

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

    public function test_all_three_areas_keep_the_same_reference_from_page_to_sql_and_detail(): void {

        $incidents = [];

        foreach([
            'system' => ['host' => 'alpha', 'source' => 'a', 'tenant' => $this->tenantA],
            'guest' => ['host' => 'beta', 'source' => 'b', 'tenant' => $this->tenantB],
            'platform' => ['host' => 'app', 'source' => 'central', 'tenant' => null],
        ] as $area => $context) {

            foreach([404, 419, 500, 599] as $status) {

                if($area === 'platform') $this->platformSession();
                $response = $this->get('http://'.$context['host'].'.blapos.test/_tests/error-flow/'.$area.'/'.$status, ['Accept' => 'text/html', 'X-Error-ID' => '00000000-0000-4000-8000-000000000000']);
                $uuid = $this->assertPage($response, $status);
                $event = $this->spool->accepted[array_key_last($this->spool->accepted)];
                $this->assertSame($uuid, $event['record']['uuid']);
                $this->assertSame($status, $event['record']['status']);
                $this->assertSame('tests.error-flow.'.$area, $event['record']['route_name']);
                $this->assertSame($context['tenant'] === null ? 'central' : 'tenant', $event['destination']['type']);
                $this->assertSame($context['tenant']?->public_id, $event['destination']['tenant_uuid']);
                $this->assertSame($context['tenant']?->public_id, app(TenantContext::class)->get()?->public_id);
                $this->assertNotContains($uuid, array_column($incidents, 'uuid'));
                $incidents[] = $context + ['uuid' => $uuid, 'status' => $status, 'area' => $area];

            }

        }

        // No writer/reader PDO is opened until the scheduled delivery runs.
        $this->assertSame([], $this->connections->databases);
        foreach($this->databases as $database) $this->assertSame(0, (int) $this->pdo($database)->query('SELECT COUNT(*) FROM http_exceptions')->fetchColumn());
        $summary = app(HttpErrorPersistenceService::class)->drain();
        $this->assertSame(12, $summary['delivered'], json_encode($summary));
        foreach(['failed', 'invalid', 'io_failed'] as $counter) $this->assertSame(0, $summary[$counter], json_encode($summary));

        foreach($incidents as $incident) {

            $uuid = $incident['uuid'];
            $statement = $this->pdo($this->databases[$incident['source']])->prepare('SELECT tenant_uuid,status,route_name FROM http_exceptions WHERE error_uuid=?');
            $statement->execute([hex2bin(str_replace('-', '', $uuid))]);
            $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
            $this->assertCount(1, $rows);
            $this->assertSame($incident['status'], (int) $rows[0]['status']);
            $this->assertSame($incident['tenant'] === null ? null : hex2bin(str_replace('-', '', $incident['tenant']->public_id)), $rows[0]['tenant_uuid']);
            $this->platformSession();
            $before = $this->contextSnapshot();
            $detail = $this->getJson('http://app.blapos.test'.$this->detailUrl($uuid, $incident['tenant']))->assertOk();
            $detail->assertJsonPath('data.uuid', $uuid)->assertJsonPath('data.status', $incident['status'])->assertJsonPath('data.route_name', 'tests.error-flow.'.$incident['area']);
            $detail->assertJsonPath('context.type', $incident['tenant'] === null ? 'central' : 'tenant')->assertJsonPath('context.id', $incident['tenant']?->public_id);
            $this->assertSame($before, $this->contextSnapshot());
            $this->assertStringNotContainsString('PRIVATE_EXCEPTION_SENTINEL', $detail->getContent());

        }

        foreach($this->databases as $database) $this->assertSame(4, (int) $this->pdo($database)->query('SELECT COUNT(*) FROM http_exceptions')->fetchColumn());
        $this->assertSame(0, app(HttpErrorPersistenceService::class)->drain()['delivered']);

    }

    public function test_detail_never_crosses_tenants_or_uses_system_or_revoked_sessions(): void {

        $uuid = $this->assertPage($this->get('http://alpha.blapos.test/_tests/error-flow/system/500', ['Accept' => 'text/html']), 500);
        $this->assertSame(1, app(HttpErrorPersistenceService::class)->drain()['delivered']);
        $this->connections->databases = [];

        $this->platformSession(false);
        $this->getJson('http://app.blapos.test'.$this->detailUrl($uuid, $this->tenantA))->assertRedirect('http://app.blapos.test/login');
        $this->assertSame([], $this->connections->databases);

        // A System principal is not a Platform principal. Its business branch schema is unrelated.
        $this->withoutMiddleware(InitializeTenantExecutionContext::class);
        $systemUser = (new User)->setRawAttributes(['id' => $this->actor->id, 'status' => 'active', 'session_version' => 1], true);
        $this->actingAs($systemUser, 'web');
        $this->platformSession(false);
        $this->getJson('http://app.blapos.test'.$this->detailUrl($uuid, $this->tenantA))->assertRedirect('http://app.blapos.test/login');
        $this->assertSame([], $this->connections->databases);
        auth('web')->forgetUser();
        $this->withSession(['login_web_'.sha1(\Illuminate\Auth\SessionGuard::class) => null]);
        $this->actor->forceFill(['session_version' => 2])->save();
        $this->platformSession(true, 1);
        $this->getJson('http://app.blapos.test'.$this->detailUrl($uuid, $this->tenantA))->assertRedirect('http://app.blapos.test/login');
        $this->assertSame([], $this->connections->databases);

        $this->platformSession();
        $this->getJson('http://app.blapos.test'.$this->detailUrl($uuid, $this->tenantB))->assertNotFound();
        $newIncident = $this->spool->accepted[array_key_last($this->spool->accepted)];
        $this->assertNotSame($uuid, $newIncident['record']['uuid']);
        $this->assertSame(['type' => 'central', 'tenant_uuid' => null], $newIncident['destination']);
        $this->assertSame([$this->databases['b']], $this->connections->databases);
        $this->getJson('http://app.blapos.test'.$this->detailUrl($uuid))->assertNotFound();
        $this->getJson('http://app.blapos.test'.$this->detailUrl($uuid, $this->tenantA))->assertOk()->assertJsonPath('data.uuid', $uuid)->assertJsonPath('context.id', $this->tenantA->public_id);
        $this->assertNull(app(TenantContext::class)->get());
        $this->assertSame('landlord', DB::getDefaultConnection());

    }

    private function assertPage(TestResponse $response, int $status): string {

        $response->assertStatus($status)->assertHeader('Cache-Control', 'no-store, private');
        $uuid = $response->headers->get('X-Error-ID');
        $this->assertTrue(Str::isUuid($uuid));
        $this->assertNotSame('00000000-0000-4000-8000-000000000000', $uuid);
        $html = $response->getContent();
        $this->assertSame(1, preg_match('/<title>([^<]*)<\/title>/', $html, $title));
        $this->assertSame('Error '.$status, $title[1]);
        $this->assertMatchesRegularExpression('/<code[^>]+data-error-reference>'.preg_quote($uuid, '/').'<\/code>/', $html);
        $this->assertStringNotContainsString('PRIVATE_EXCEPTION_SENTINEL', $html);
        $matching = array_values(array_filter($this->logs->getRecords(), static fn($record) => $record->message === 'http_error' && ($record->context['error_id'] ?? null) === $uuid));
        $this->assertCount(1, $matching);
        $this->assertSame($status, $matching[0]->context['status']);

        return $uuid;

    }

    private function platformSession(bool $authenticated = true, ?int $version = null): void {

        $this->withSession(['_tenant_database_id' => null, 'platform_user_id' => $authenticated ? $this->actor->id : null, 'platform_session_version' => $authenticated ? ($version ?? $this->actor->session_version) : null]);

    }

    private function detailUrl(string $uuid, ?TenantDatabase $tenant = null): string {

        return $tenant === null ? '/api/http-errors/'.$uuid : '/api/tenants/'.$tenant->public_id.'/http-errors/'.$uuid;

    }

    private function contextSnapshot(): array {

        return ['default' => DB::getDefaultConnection(), 'tenant' => app(TenantContext::class)->get()?->public_id,
            'configuration' => hash('sha256', json_encode(config('database'), JSON_THROW_ON_ERROR)), 'timeout' => ini_get('mysqlnd.net_read_timeout')];

    }

    private function tenant(string $slug, string $source): TenantDatabase {

        $tenant = TenantDatabase::query()->create(['public_id' => (string) Str::uuid(), 'slug' => $slug, 'database_name' => $this->databases[$source], 'status' => 'active']);
        DB::connection('landlord')->table('tenant_domains')->insert(['tenant_database_id' => $tenant->id, 'domain' => $slug.'.blapos.test', 'type' => 'subdomain', 'is_primary' => true, 'status' => 'active']);

        return $tenant;

    }

    private function pdo(?string $database = null): PDO {

        if($database !== null && !in_array($database, $this->databases, true)) throw new RuntimeException('The error flow fixture cannot connect to an unowned database.');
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

        file_put_contents($this->manifest, json_encode(['owner' => self::class, 'nonce' => $this->nonce, 'databases' => $this->databases, 'created' => $this->created, 'cleaned' => $cleaned], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);

    }

    private function cleanup(): void {

        app(TenantContext::class)->set(null);
        if($this->administration === null) return;
        foreach(['landlord', 'tenant', 'error_flow_test_a', 'error_flow_test_b'] as $name) DB::purge($name);

        foreach(array_reverse($this->created) as $database) {

            if(preg_match(self::DATABASE_PATTERN, $database) !== 1 || !in_array($database, $this->databases, true)) throw new RuntimeException('Unsafe owned error flow fixture cleanup.');
            $pdo = $this->pdo($database);
            $nonce = $pdo->query('SELECT nonce FROM http_error_flow_test_guard')->fetchColumn();
            if(!is_string($nonce) || !hash_equals($this->nonce, $nonce)) throw new RuntimeException('Error flow fixture ownership guard mismatch.');
            $pdo = null;
            $this->administration->exec('DROP DATABASE `'.$database.'`');
            $this->assertSame(0, (int) $this->administration->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='".$database."'")->fetchColumn());

        }

        $root = realpath(storage_path('framework/testing'));
        $directory = realpath($this->directory);
        if($root === false || $directory === false || dirname($directory) !== $root || !str_starts_with(basename($directory), 'blapos_testing_error_flow_')) throw new RuntimeException('Unsafe test spool cleanup.');
        foreach(scandir($directory) as $name) {

            if(in_array($name, ['.', '..'], true)) continue;
            $file = $directory.DIRECTORY_SEPARATOR.$name;
            if(!is_file($file) || is_link($file)) throw new RuntimeException('Unexpected test spool entry.');
            unlink($file);

        }
        $this->assertTrue(rmdir($directory));
        $this->created = [];
        $this->writeManifest(true);
        $this->administration = null;

    }

}

final class HttpErrorEndToEndSpool extends HttpErrorSpool {

    public array $accepted = [];

    public function append(array $event): bool {

        $accepted = parent::append($event);
        if($accepted) $this->accepted[] = $event;

        return $accepted;

    }

}

final class HttpErrorEndToEndConnections extends HttpErrorConnectionFactory {

    public array $databases = [];

    public function __construct(private readonly array $ownedDatabases) {

    }

    public function connect(array $settings): PDO {

        $database = (string) ($settings['database'] ?? '');
        if(!in_array($database, $this->ownedDatabases, true)) throw new RuntimeException('An error flow service attempted an unowned database.');
        $this->databases[] = $database;

        return parent::connect($settings);

    }

}
