<?php

declare(strict_types=1);

/** Read-only plan inspection of an already owned, opt-in scale fixture. */
if(PHP_SAPI !== 'cli' || getenv('BLAPOS_RUN_SCALE') !== '1') throw new RuntimeException('Set BLAPOS_RUN_SCALE=1 explicitly.');
$root = dirname(__DIR__, 2);
foreach(['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'blapos_testing', 'CACHE_DRIVER' => 'array', 'HTTP_ERROR_PERSISTENCE_ENABLED' => 'false'] as $key => $value) { $_ENV[$key] = $_SERVER[$key] = $value; putenv($key.'='.$value); }
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function(Throwable $failure): void { fwrite(STDERR, get_class($failure).': '.$failure->getMessage().PHP_EOL); exit(1); });
if(!app()->environment('testing') || config('database.connections.mysql.database') !== 'blapos_testing') throw new RuntimeException('Unsafe probe environment.');
$fixture = Tests\Support\CustomerTransferTenantFixture::reopen(trim(file_get_contents(storage_path('app/customers-scale-qa/lease.path'))));
$fixture->connect('a');
$connection = Illuminate\Support\Facades\DB::connection();
if($connection->getDatabaseName() !== $fixture->databases()['a']) throw new RuntimeException('Unsafe probe database.');
$connection->disableQueryLog();
$filters = ['filter_by' => 'document_number', 'word' => '41999999'];
$columns = ['id', 'identity_document_type_id', 'document_number', 'name', 'email', 'phone_number', 'status'];
$captured = null;
Illuminate\Support\Facades\DB::listen(static function($event) use (&$captured): void { if($captured === null && str_contains($event->sql, 'customer_window')) $captured = [$event->sql, $event->bindings]; });
$connection->pretend(static fn() => App\Services\System\Customers\Customers\CustomerDirectorySearch::fetch($filters, $columns, 11, 'asc'));
if($captured === null) throw new RuntimeException('Production query not captured.');
$window = Illuminate\Support\Facades\DB::table('customers')->forceIndex('customers_document_search_idx')->select(['customers.id', 'customers.name'])->where('customers.document_number', 'like', '%41999999%')->orderBy('customers.name')->orderBy('customers.id')->limit(11);
$qualified = array_map(static fn($column) => 'customers.'.$column, $columns);
$after = Illuminate\Support\Facades\DB::query()->fromSub($window, 'customer_window')->join('customers', 'customers.id', '=', 'customer_window.id')->selectRaw('STRAIGHT_JOIN '.$connection->getQueryGrammar()->columnize($qualified))->orderBy('customers.name')->orderBy('customers.id')->limit(11);
$report = ['before' => ['sql' => $captured[0], 'bindings' => $captured[1], 'plan' => $connection->select('EXPLAIN FORMAT=TREE '.$captured[0], $captured[1])], 'after' => ['sql' => $after->toSql(), 'bindings' => $after->getBindings(), 'plan' => $connection->select('EXPLAIN FORMAT=TREE '.$after->toSql(), $after->getBindings())], 'active_owned_queries' => $connection->select('SELECT ID,TIME,STATE,INFO FROM information_schema.PROCESSLIST WHERE DB=? AND ID<>CONNECTION_ID() AND COMMAND=?', [$fixture->databases()['a'], 'Query'])];
if(($argv[1] ?? '') === 'plan') {
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    exit;
}
$times = [];
for($sample = 0; $sample < 3; $sample++) { $start = hrtime(true); $rows = $connection->select($after->toSql(), $after->getBindings()); $times[] = (hrtime(true) - $start) / 1e6; }
$report['after']['ms'] = $times;
$report['after']['ids'] = array_column($rows, 'id');
$report['after']['analyze'] = $connection->select('EXPLAIN ANALYZE '.$after->toSql(), $after->getBindings());
$path = storage_path('app/customers-scale-qa/search-join-order-probe.json');
file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
echo json_encode(['before_plan' => $report['before']['plan'], 'after_plan' => $report['after']['plan'], 'after_ms' => $times, 'after_analyze' => $report['after']['analyze'], 'active_query_seconds' => array_column($report['active_owned_queries'], 'TIME'), 'evidence' => $path], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
