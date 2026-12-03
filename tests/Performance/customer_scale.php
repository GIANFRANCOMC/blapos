<?php

declare(strict_types=1);

/** Explicit opt-in scale runner. Never included in the ordinary PHPUnit suites. */
if(PHP_SAPI !== 'cli' || getenv('BLAPOS_RUN_SCALE') !== '1') throw new RuntimeException('Set BLAPOS_RUN_SCALE=1 explicitly for this isolated benchmark.');
$projectRoot = dirname(__DIR__, 2);
foreach(['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'blapos_testing', 'CACHE_DRIVER' => 'array', 'HTTP_ERROR_PERSISTENCE_ENABLED' => 'false', 'QUEUE_CONNECTION' => 'sync'] as $key => $value) {
    $_ENV[$key] = $_SERVER[$key] = $value;
    putenv($key.'='.$value);
}
require $projectRoot.'/vendor/autoload.php';
$app = require $projectRoot.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function(Throwable $failure): void {
    fwrite(STDERR, get_class($failure).': '.$failure->getMessage().PHP_EOL.$failure->getTraceAsString().PHP_EOL);
    exit(1);
});
if(!app()->environment('testing') || config('database.connections.mysql.database') !== 'blapos_testing') throw new RuntimeException('Unsafe benchmark environment.');
$directory = storage_path('app/customers-scale-qa');
if(!is_dir($directory)) mkdir($directory, 0700, true);
$pointer = $directory.'/lease.path';
$operation = $argv[1] ?? '';

if(in_array($operation, ['prepare', 'seed'], true)) {
    if($operation === 'prepare' && is_file($pointer)) {
        $prior = json_decode(file_get_contents(trim(file_get_contents($pointer))), true, 512, JSON_THROW_ON_ERROR);
        if(($prior['cleaned'] ?? false) !== true) throw new RuntimeException('Close the prior owned benchmark lease first.');
    }
    $fixture = $operation === 'prepare' ? (new Tests\Support\CustomerTransferTenantFixture)->create('localhost', 57752, 'file') : Tests\Support\CustomerTransferTenantFixture::reopen(trim(file_get_contents($pointer)));
    file_put_contents($pointer, $fixture->manifestPath(), LOCK_EX);
    $fixture->connect('a');
    $connection = Illuminate\Support\Facades\DB::connection();
    if($connection->getDatabaseName() !== $fixture->databases()['a']) throw new RuntimeException('Unsafe seed target.');
    $connection->disableQueryLog();
    $type = (int) $connection->table('identity_document_types')->where('code', 'dni')->value('id');
    $actor = $fixture->tenant('a')['admin_id'];
    $initial = (int) $connection->table('customers')->count();
    if($initial !== 1) throw new RuntimeException('The new fixture must contain only its default customer.');
    foreach(['a', 'b', 'c', 'd'] as $suffix) {
        $connection->statement('CREATE TEMPORARY TABLE scale_digits_'.$suffix.'(n TINYINT UNSIGNED PRIMARY KEY)');
        $connection->table('scale_digits_'.$suffix)->insert(array_map(static fn($number) => ['n' => $number], range(0, 9)));
    }
    $started = hrtime(true);
    for($offset = 1; $offset <= 1999999; $offset += 10000) {
        $connection->insert("INSERT INTO customers(id,identity_document_type_id,document_number,name,email,phone_number,gender,birthdate,status,created_at,created_by)
            SELECT n+1,?,LPAD(40000000+n,8,'0'),
                CASE WHEN MOD(n,9973)=0 THEN CONCAT('Ágata 李 ',LPAD(n,8,'0')) WHEN MOD(n,999)=0 THEN CONCAT('Cliente Café %_ ',LPAD(n,8,'0')) ELSE CONCAT('Cliente ',LPAD(n,8,'0')) END,
                CONCAT('cliente',n,'@example.test'),CONCAT('9',LPAD(n,8,'0')),NULL,NULL,
                CASE WHEN MOD(n,10)=0 THEN 'inactive' ELSE 'active' END,NOW(),?
            FROM (SELECT ?+a.n+10*b.n+100*c.n+1000*d.n AS n FROM scale_digits_a a CROSS JOIN scale_digits_b b CROSS JOIN scale_digits_c c CROSS JOIN scale_digits_d d) numbers
            WHERE n<=1999999", [$type, $actor, $offset]);
        if($offset === 1 || ($offset - 1) % 250000 === 0) echo json_encode(['seeded' => min(2000000, $offset + 10000), 'elapsed_s' => round((hrtime(true) - $started) / 1e9, 2)]).PHP_EOL;
    }
    $count = (int) $connection->table('customers')->count();
    if($count !== 2000000) throw new RuntimeException('The dataset must contain exactly two million customers.');
    $metadata = ['date' => date(DATE_ATOM), 'customers' => $count, 'tenant_a' => $fixture->url('a', '/customers'), 'tenant_b' => $fixture->url('b', '/customers'), 'manifest' => $fixture->manifestPath(), 'seed_seconds' => (hrtime(true) - $started) / 1e9, 'php' => PHP_VERSION, 'mysql' => $connection->selectOne('SELECT VERSION() AS version')->version, 'memory_limit' => ini_get('memory_limit'), 'peak_bytes' => memory_get_peak_usage(true)];
    file_put_contents($directory.'/dataset.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    echo json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}

$fixture = Tests\Support\CustomerTransferTenantFixture::reopen(trim(file_get_contents($pointer)));
if($operation === 'cleanup') {
    $started = hrtime(true);
    $fixture->destroy();
    file_put_contents($directory.'/cleanup-result.json', json_encode(['owned_databases_removed' => 3, 'nonce_verified' => true, 'absence_checked' => true, 'closed_at' => date(DATE_ATOM), 'seconds' => (hrtime(true) - $started) / 1e9], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo "Owned scale databases removed after nonce checks.\n";
    exit;
}
$fixture->connect('a');
if($operation === 'measure') {
    $case = new Tests\Performance\CustomerScaleHttpCase('scenario');
    $case->attach($app);
    $matrix = $case->runMatrix($fixture, $directory, $argv[2] ?? 'baseline');
    echo json_encode(array_map(static fn($row) => ['case' => $row['name'], 'p50_ms' => $row['p50_ms'], 'p95_ms' => $row['p95_ms']], $matrix['operations']), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
if($operation === 'inspect') {
    $connection = Illuminate\Support\Facades\DB::connection();
    $queries = array_values(array_filter($connection->select('SHOW FULL PROCESSLIST'), static fn($row) => in_array($row->db ?? null, $fixture->databases(), true)));
    echo json_encode(['queries' => $queries, 'settings' => $connection->select("SHOW VARIABLES WHERE Variable_name IN ('innodb_buffer_pool_size','innodb_page_size','max_connections','tmp_table_size','max_heap_table_size','transaction_isolation')")], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
if($operation === 'legacy-search') {
    $results = [];
    Illuminate\Support\Facades\DB::statement('SET SESSION MAX_EXECUTION_TIME=5000');
    foreach(['document_rare' => ['filter_by' => 'document_number', 'word' => '41999999'], 'email_rare' => ['filter_by' => 'email', 'word' => 'cliente1999999@example.test'], 'text_no_matches' => ['filter_by' => 'all', 'word' => '不存在客户测试'], 'wildcard_contains' => ['filter_by' => 'name', 'word' => 'Café %_']] as $name => $filters) {
        $started = hrtime(true);
        try {
            $query = App\Services\System\Customers\Customers\CustomerService::getFilteredListQuery($filters)->setEagerLoads([])->select(['id', 'identity_document_type_id', 'document_number', 'name', 'email', 'phone_number', 'status'])->limit(11);
            $plan = Illuminate\Support\Facades\DB::select('EXPLAIN '.$query->toSql(), $query->getBindings());
            $rows = $query->toBase()->get();
            $result = ['name' => $name, 'status' => 'completed', 'ms' => (hrtime(true) - $started) / 1e6, 'ids' => $rows->pluck('id')->all(), 'plan' => $plan];
        } catch(\Illuminate\Database\QueryException $error) {
            if(($error->errorInfo[1] ?? null) !== 3024) throw $error;
            $result = ['name' => $name, 'status' => 'timeout', 'limit_ms' => 5000, 'ms' => (hrtime(true) - $started) / 1e6, 'mysql_code' => 3024, 'plan' => $plan ?? null];
        }
        $results[] = $result;
        fwrite(STDERR, json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL);
    }
    file_put_contents($directory.'/legacy-search-attempts.json', json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    exit;
}
if($operation === 'upgrade-export') {
    foreach(['a', 'b'] as $source) {
        $fixture->connect($source);
        Illuminate\Support\Facades\Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/2026_12_02_000001_create_customer_exports_table.php', '--force' => true]);
        echo $source.': '.Illuminate\Support\Facades\Artisan::output();
    }
    exit;
}
if($operation === 'upgrade-search') {
    $started = hrtime(true);
    foreach(['a', 'b'] as $source) {
        $fixture->connect($source);
        if(Illuminate\Support\Facades\Artisan::call('migrate', ['--database' => 'tenant', '--path' => 'database/migrations/2026_12_02_000002_customer_directory_search_indexes.php', '--force' => true]) !== 0)throw new RuntimeException('Owned search migration failed.');
        Illuminate\Support\Facades\DB::statement('ANALYZE TABLE customers');
        fwrite(STDERR, $source.': '.Illuminate\Support\Facades\Artisan::output());
    }
    file_put_contents($directory.'/search-migration.json', json_encode(['seconds' => (hrtime(true) - $started) / 1e9, 'tenants' => 2, 'normal_migration' => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    exit;
}
if($operation === 'export') {
    config(['customer-exports.path' => $directory.'/artifacts']);
    $case = new Tests\Performance\CustomerScaleHttpCase('scenario');
    $case->attach($app);
    $case->runExport($fixture, $directory);
    exit;
}
if(in_array($operation, ['verify-export', 'verify-browser'], true)) {
    $browser = $operation === 'verify-browser';
    if($browser) $fixture->connect('b');
    $artifact = $browser ? ['path' => $directory.'/browser-tenant-b.xlsx', 'sha256' => hash_file('sha256', $directory.'/browser-tenant-b.xlsx')] : json_decode(file_get_contents($directory.'/export-result.json'), true, 512, JSON_THROW_ON_ERROR);
    $pdo = Illuminate\Support\Facades\DB::connection()->getPdo();
    $rows = Tests\Performance\CustomerScaleWorkbookVerifier::unbuffered($pdo,
        "SELECT t.name AS type,c.document_number,c.name,c.email,c.phone_number,c.gender,c.birthdate,c.status FROM customers c LEFT JOIN identity_document_types t ON t.id=c.identity_document_type_id ORDER BY c.name ASC,c.id ASC", [],
        static fn(array $row): array => [$row['type'], $row['document_number'], $row['name'], $row['email'], $row['phone_number'], ['male' => 'Masculino', 'female' => 'Femenino', 'other' => 'Otro'][$row['gender']] ?? '', $row['birthdate'], ['active' => 'Activo', 'inactive' => 'Inactivo'][$row['status']] ?? '']);
    $result = Tests\Performance\CustomerScaleWorkbookVerifier::verify($artifact['path'], $rows, (new App\Exports\System\Customers\CustomerListExport)->headings(), $browser ? 1 : 2000000);
    if(!hash_equals($artifact['sha256'], $result['xlsx_sha256'])) throw new RuntimeException('Export digest changed.');
    file_put_contents($directory.($browser ? '/browser-verification.json' : '/export-verification.json'), json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
if($operation === 'environment') {
    $connection = Illuminate\Support\Facades\DB::connection();
    $artifact = json_decode(file_get_contents($directory.'/export-result.json'), true, 512, JSON_THROW_ON_ERROR);
    $state = json_decode($connection->table('customer_exports')->where('id', $artifact['task_id'])->value('writer_state'), true, 512, JSON_THROW_ON_ERROR);
    $metadata = [
        'captured_at' => date(DATE_ATOM), 'php' => PHP_VERSION, 'memory_limit' => ini_get('memory_limit'), 'mysql' => $connection->selectOne('SELECT VERSION() AS version')->version,
        'mysql_settings' => $connection->select("SHOW VARIABLES WHERE Variable_name IN ('innodb_buffer_pool_size','innodb_page_size','max_connections','tmp_table_size','max_heap_table_size','transaction_isolation')"),
        'indexes' => $connection->select('SHOW INDEX FROM customers'),
        'table' => $connection->select('SELECT TABLE_ROWS,DATA_LENGTH,INDEX_LENGTH,TABLE_COLLATION FROM information_schema.tables WHERE TABLE_SCHEMA=? AND TABLE_NAME=?', [$connection->getDatabaseName(), 'customers']),
        'xml_checkpoint_bytes' => array_sum(array_column($state['sheets'], 'offset')), 'worksheet_rows' => array_column($state['sheets'], 'rows'),
        'free_disk_bytes' => disk_free_space($directory), 'cache' => config('cache.default'), 'session' => config('session.driver'), 'queue' => config('queue.default'),
    ];
    file_put_contents($directory.'/database-environment.json', json_encode($metadata, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    exit;
}
if($operation === 'isolation') {
    config(['customer-exports.path' => $directory.'/artifacts']);
    $artifact = json_decode(file_get_contents($directory.'/export-result.json'), true, 512, JSON_THROW_ON_ERROR);
    $case = new Tests\Performance\CustomerScaleHttpCase('scenario');
    $case->attach($app);
    $case->runIsolation($fixture, $directory, $artifact['task_id']);
    exit;
}
if($operation === 'import-rejections') {
    $case = new Tests\Performance\CustomerScaleHttpCase('scenario');
    $case->attach($app);
    $case->runImportRejections($fixture, $directory);
    exit;
}
if($operation === 'cursor-ties') {
    $case = new Tests\Performance\CustomerScaleHttpCase('scenario');
    $case->attach($app);
    $case->runTieCursorProof($fixture, $directory);
    exit;
}
if($operation === 'filtered-exports') {
    config(['customer-exports.path' => $directory.'/artifacts']);
    $case = new Tests\Performance\CustomerScaleHttpCase('scenario');
    $case->attach($app);
    $case->runFilteredExports($fixture, $directory);
    exit;
}
if(in_array($operation, ['concurrency-reader', 'concurrency-export'], true)) {
    config(['customer-exports.path' => $directory.'/artifacts']);
    $case = new Tests\Performance\CustomerScaleHttpCase('scenario');
    $case->attach($app);
    $case->runConcurrentWorker($fixture, $directory, $operation, $argv[2] ?? '0', (float) ($argv[3] ?? 0));
    exit;
}
if($operation === 'legacy-export') {
    set_time_limit(45);
    $started = hrtime(true);
    $reserve = str_repeat('x', 65536);
    register_shutdown_function(static function() use($directory, $started, &$reserve): void {
        $reserve = '';
        $failure = error_get_last();
        file_put_contents($directory.'/legacy-export-attempt.json', json_encode(['seconds' => (hrtime(true) - $started) / 1e9, 'peak_bytes' => memory_get_peak_usage(true), 'error' => $failure === null ? null : ['type' => $failure['type'], 'message' => $failure['message']]], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    });
    $bytes = Maatwebsite\Excel\Facades\Excel::raw(new App\Exports\System\Customers\CustomerListExport(['filter_by' => 'all', 'word' => '', 'sort_by' => 'name', 'sort_direction' => 'asc']), Maatwebsite\Excel\Excel::XLSX);
    file_put_contents($directory.'/legacy-export.xlsx', $bytes);
    echo json_encode(['bytes' => strlen($bytes), 'seconds' => (hrtime(true) - $started) / 1e9]).PHP_EOL;
    exit;
}
throw new RuntimeException('Expected prepare, seed, measure, inspect, upgrade-export, export, legacy-export or cleanup.');
