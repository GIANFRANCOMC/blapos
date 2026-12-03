<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\System\Organizations\{User};
use App\Models\System\Tenancy\{TenantDatabase};
use App\Services\System\Tenancy\{TenantConnectionManager, TenantContext};
use Illuminate\Support\Facades\{Artisan, DB};
use Illuminate\Support\{Str};
use PDO;
use RuntimeException;
use Tests\Concerns\{ProvisionsSystemDatabase};
use Throwable;

/** Owned, local test databases for real HTTP/file and optional browser verification. */
final class CustomerTransferTenantFixture {

    use ProvisionsSystemDatabase;

    private const PATTERN = '/\Ablapos_testing_customer_flow_[0-9]{14}_[a-f0-9]{8}_[cab]\z/D';
    private array $settings;
    private array $databases = [];
    private array $created = [];
    private array $tenants = [];
    private string $nonce = '';
    private string $manifest = '';
    private string $directory = '';
    private string $baseDomain = 'blapos.test';
    private ?int $port = null;
    private string $sessionDriver = 'array';
    private ?PDO $administration = null;

    public function __construct() {

        $this->settings = array_replace(config('database.connections.mysql'), ['url' => null]);
        if(!app()->environment('testing') || $this->settings['database'] !== 'blapos_testing') throw new RuntimeException('Customer transfer fixtures require the isolated testing environment.');
        if(!in_array(strtolower((string) $this->settings['host']), ['127.0.0.1', 'localhost', '::1'], true)) throw new RuntimeException('Customer transfer fixtures require local MySQL.');

    }

    public function create(string $baseDomain = 'blapos.test', ?int $port = null, string $sessionDriver = 'array'): self {

        if($this->created || $this->manifest !== '') throw new RuntimeException('A customer transfer fixture may only be created once.');
        if(!in_array($baseDomain, ['blapos.test', 'localhost'], true) || !in_array($sessionDriver, ['array', 'file'], true) || ($port !== null && ($port < 1024 || $port > 65535))) throw new RuntimeException('Invalid private transfer fixture options.');
        $this->baseDomain = $baseDomain;
        $this->port = $port;
        $this->sessionDriver = $sessionDriver;
        $base = 'blapos_testing_customer_flow_'.gmdate('YmdHis').'_'.bin2hex(random_bytes(4));
        $this->databases = ['central' => $base.'_c', 'a' => $base.'_a', 'b' => $base.'_b'];
        $this->nonce = bin2hex(random_bytes(24));
        $this->directory = storage_path('app/customers-transfer-qa/'.$base);
        if(is_dir($this->directory)) throw new RuntimeException('The private fixture directory already exists.');
        if(!mkdir($this->directory.'/sessions', 0700, true)) throw new RuntimeException('Could not create the private fixture directory.');
        $this->manifest = $this->directory.'/manifest.json';
        $this->administration = $this->pdo();
        $this->writeManifest(false);

        try {

            foreach($this->databases as $database) {

                $this->assertDatabaseName($database);
                $this->administration->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $this->created[] = $database;
                $pdo = $this->pdo($database);
                $pdo->exec('CREATE TABLE customer_transfer_test_guard (nonce CHAR(48) NOT NULL)');
                $pdo->prepare('INSERT INTO customer_transfer_test_guard(nonce) VALUES(?)')->execute([$this->nonce]);
                $this->writeManifest(false);

            }

            $this->configure();
            $this->migrate('landlord', ['database/migrations/landlord/2026_06_25_000001_create_tenant_registry_tables.php']);

            foreach(['a' => 'alpha', 'b' => 'beta'] as $source => $slug) {

                $tenant = TenantDatabase::query()->create(['public_id' => (string) Str::uuid(), 'slug' => $slug, 'database_name' => $this->databases[$source], 'status' => 'active']);
                DB::connection('landlord')->table('tenant_domains')->insert(['tenant_database_id' => $tenant->id, 'domain' => $slug.'.'.$this->baseDomain, 'type' => 'subdomain', 'is_primary' => true, 'status' => 'active']);
                $this->tenants[$source] = ['id' => $tenant->id, 'public_id' => $tenant->public_id, 'slug' => $slug];
                $this->migrate('customer_transfer_'.$source, ['database/migrations']);
                $this->connect($source);
                $this->provisionSystemDatabase();
                $this->tenants[$source]['admin_id'] = (int) User::query()->where('email', 'admin@example.test')->value('id');

            }

            app(TenantConnectionManager::class)->disconnect();
            $this->writeManifest(false);
            return $this;

        }catch(Throwable $failure) {

            $this->destroy();
            throw $failure;

        }

    }

    public static function reopen(string $manifest): self {

        $fixture = new self;
        $root = realpath(storage_path('app/customers-transfer-qa'));
        $resolved = realpath($manifest);
        if($root === false || $resolved === false || !str_starts_with($resolved, $root.DIRECTORY_SEPARATOR) || basename($resolved) !== 'manifest.json') throw new RuntimeException('Invalid transfer fixture manifest path.');
        $state = json_decode(file_get_contents($resolved), true, 512, JSON_THROW_ON_ERROR);
        if(($state['owner'] ?? '') !== self::class || ($state['cleaned'] ?? true) !== false || !preg_match('/\A[a-f0-9]{48}\z/D', $state['nonce'] ?? '')) throw new RuntimeException('Invalid or closed transfer fixture manifest.');
        $fixture->databases = $state['databases'];
        $fixture->created = $state['created'];
        $fixture->tenants = $state['tenants'];
        $fixture->nonce = $state['nonce'];
        $fixture->manifest = $resolved;
        $fixture->directory = dirname($resolved);
        $fixture->baseDomain = $state['base_domain'];
        $fixture->port = $state['port'];
        $fixture->sessionDriver = $state['session_driver'];
        $fixture->administration = $fixture->pdo();
        foreach($fixture->created as $database) $fixture->assertOwnership($database);
        $fixture->configure();
        return $fixture;

    }

    public function configure(): void {

        foreach($this->databases as $database) $this->assertDatabaseName($database);
        config([
            'app.debug' => false,
            'app.url' => 'http://app.'.$this->baseDomain.($this->port ? ':'.$this->port : ''),
            'tenancy.base_domain' => $this->baseDomain,
            'tenancy.platform_subdomain' => 'app',
            'tenancy.resolver_cache_seconds' => 0,
            'tenancy.landlord_connection' => 'landlord',
            'tenancy.tenant_connection' => 'tenant',
            'tenancy.database_prefix' => 'blapos_testing_customer_flow_',
            'tenancy.enforce_database_prefix' => true,
            'database.connections.landlord' => array_replace($this->settings, ['database' => $this->databases['central']]),
            'database.connections.tenant' => array_replace($this->settings, ['database' => $this->databases['a']]),
            'database.connections.customer_transfer_a' => array_replace($this->settings, ['database' => $this->databases['a']]),
            'database.connections.customer_transfer_b' => array_replace($this->settings, ['database' => $this->databases['b']]),
            'session.driver' => $this->sessionDriver,
            'session.files' => $this->directory.'/sessions',
            'session.domain' => null,
            'session.secure' => false,
            'cache.default' => 'array',
            'mail.default' => 'array',
            'error-persistence.enabled' => false,
        ]);
        foreach(['landlord', 'tenant', 'customer_transfer_a', 'customer_transfer_b'] as $connection) DB::purge($connection);
        DB::setDefaultConnection('landlord');

    }

    public function connect(string $source): TenantDatabase {

        if(!isset($this->tenants[$source])) throw new RuntimeException('Unknown customer transfer fixture tenant.');
        $tenant = TenantDatabase::query()->where('public_id', $this->tenants[$source]['public_id'])->firstOrFail();
        app(TenantConnectionManager::class)->connect($tenant);
        return $tenant;

    }

    public function tenant(string $source): array { return $this->tenants[$source] ?? throw new RuntimeException('Unknown transfer tenant.'); }
    public function databases(): array { return $this->databases; }
    public function manifestPath(): string { return $this->manifest; }
    public function directory(): string { return $this->directory; }
    public function url(string $source, string $path): string { return 'http://'.$this->tenant($source)['slug'].'.'.$this->baseDomain.($this->port ? ':'.$this->port : '').'/'.ltrim($path, '/'); }

    public function destroy(): void {

        app(TenantContext::class)->set(null);
        if($this->administration === null) return;
        foreach(['landlord', 'tenant', 'customer_transfer_a', 'customer_transfer_b'] as $connection) DB::purge($connection);
        DB::setDefaultConnection('mysql');
        foreach(array_reverse($this->created) as $database) {

            $this->assertOwnership($database);
            $this->administration->exec('DROP DATABASE `'.$database.'`');
            $statement = $this->administration->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name=?');
            $statement->execute([$database]);
            if((int) $statement->fetchColumn() !== 0) throw new RuntimeException('Could not remove the owned transfer fixture database.');

        }
        $this->created = [];
        $this->writeManifest(true);
        $this->administration = null;

    }

    private function migrate(string $connection, array $paths): void {

        if(Artisan::call('migrate', ['--database' => $connection, '--path' => $paths, '--force' => true, '--no-interaction' => true]) !== 0) throw new RuntimeException('Could not migrate a private customer transfer database.');

    }

    private function assertDatabaseName(string $database): void {

        if(preg_match(self::PATTERN, $database) !== 1 || !in_array($database, $this->databases, true)) throw new RuntimeException('An unowned database was requested by the transfer fixture.');

    }

    private function assertOwnership(string $database): void {

        $this->assertDatabaseName($database);
        $pdo = $this->pdo($database);
        $nonce = $pdo->query('SELECT nonce FROM customer_transfer_test_guard')->fetchColumn();
        if(!is_string($nonce) || !hash_equals($this->nonce, $nonce)) throw new RuntimeException('Customer transfer fixture ownership guard mismatch.');

    }

    private function pdo(?string $database = null): PDO {

        if($database !== null) $this->assertDatabaseName($database);
        $socket = (string) ($this->settings['unix_socket'] ?? '');
        $dsn = ($socket !== '' ? 'mysql:unix_socket='.$socket : 'mysql:host='.$this->settings['host'].';port='.$this->settings['port']).($database === null ? '' : ';dbname='.$database).';charset=utf8mb4';
        $options = $this->settings['options'] ?? [];
        $options[PDO::ATTR_ERRMODE] = PDO::ERRMODE_EXCEPTION;
        $options[PDO::ATTR_EMULATE_PREPARES] = false;
        $options[PDO::ATTR_TIMEOUT] = 2;
        return new PDO($dsn, (string) $this->settings['username'], (string) $this->settings['password'], $options);

    }

    private function writeManifest(bool $cleaned): void {

        file_put_contents($this->manifest, json_encode(['owner' => self::class, 'nonce' => $this->nonce, 'databases' => $this->databases, 'created' => $this->created, 'tenants' => $this->tenants, 'base_domain' => $this->baseDomain, 'port' => $this->port, 'session_driver' => $this->sessionDriver, 'cleaned' => $cleaned], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), LOCK_EX);

    }

}
