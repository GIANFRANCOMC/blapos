<?php

declare(strict_types=1);

/** Explicit, read-only probe against an already owned scale fixture. No DDL/DML is issued. */
if(PHP_SAPI !== 'cli' || getenv('BLAPOS_RUN_SCALE') !== '1') throw new RuntimeException('Set BLAPOS_RUN_SCALE=1 explicitly.');
$projectRoot = dirname(__DIR__, 2);
foreach(['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'blapos_testing', 'CACHE_DRIVER' => 'array', 'HTTP_ERROR_PERSISTENCE_ENABLED' => 'false'] as $key => $value) {
    $_ENV[$key] = $_SERVER[$key] = $value;
    putenv($key.'='.$value);
}
require $projectRoot.'/vendor/autoload.php';
$app = require $projectRoot.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function(Throwable $failure): void {
    fwrite(STDERR, get_class($failure).': '.$failure->getMessage().PHP_EOL);
    exit(1);
});
if(!app()->environment('testing') || config('database.connections.mysql.database') !== 'blapos_testing') throw new RuntimeException('Unsafe probe environment.');
$fixture = Tests\Support\CustomerTransferTenantFixture::reopen(trim(file_get_contents(storage_path('app/customers-scale-qa/lease.path'))));
$fixture->connect('a');
$connection = Illuminate\Support\Facades\DB::connection();
if($connection->getDatabaseName() !== $fixture->databases()['a']) throw new RuntimeException('Unsafe probe database.');
$connection->disableQueryLog();
$word = $argv[1] ?? '李';
$direction = ($argv[2] ?? '') === 'desc' ? 'desc' : 'asc';
$limit = 11;
$term = App\Helpers\System\Utilities::getWordSearch($word);
$makeBranch = static function(string $index, array $fields) use ($term, $direction, $limit) {
    return Illuminate\Support\Facades\DB::table('customers')->forceIndex($index)->select(['customers.id', 'customers.name'])
        ->where(function($where) use ($fields, $term): void {
            foreach($fields as $position => $field) {
                if($position === 0) $where->where('customers.'.$field, 'like', $term);
                else $where->orWhere('customers.'.$field, 'like', $term);
            }
        })
        ->orderBy('customers.name', $direction)->orderBy('customers.id', $direction)->limit($limit);
};
$contacts = $makeBranch('customers_contact_search_idx', ['name', 'email', 'phone_number']);
$documents = $makeBranch('customers_document_search_idx', ['document_number']);
$operator = $direction === 'asc' ? '<' : '>';
$bounded = (clone $documents)->whereRaw('EXISTS (SELECT 1 FROM contact_cap)')->whereRaw('(customers.name '.$operator.' (SELECT name FROM contact_cap) OR (customers.name = (SELECT name FROM contact_cap) AND customers.id '.$operator.'= (SELECT id FROM contact_cap)))');
$fallback = (clone $documents)->whereRaw('NOT EXISTS (SELECT 1 FROM contact_cap)');
$cte = 'WITH contact_matches AS ('.$contacts->toSql().'), contact_ranked AS (SELECT id,name,ROW_NUMBER() OVER (ORDER BY name '.$direction.',id '.$direction.') AS rank_number FROM contact_matches), contact_cap AS (SELECT id,name FROM contact_ranked WHERE rank_number = ?)
SELECT /*+ MAX_EXECUTION_TIME(30000) */ customers.id,customers.name FROM customers INNER JOIN (
 SELECT id,name FROM ((SELECT id,name FROM contact_matches) UNION ('.$bounded->toSql().') UNION ('.$fallback->toSql().')) AS combined_matches
 ORDER BY name '.$direction.',id '.$direction.' LIMIT '.$limit.'
) AS customer_window ON customers.id=customer_window.id ORDER BY customers.name '.$direction.',customers.id '.$direction.' LIMIT '.$limit;
$bindings = array_merge($contacts->getBindings(), [$limit], $bounded->getBindings(), $fallback->getBindings());
$union = Illuminate\Support\Facades\DB::query()->fromSub($contacts, 'contact_matches')->select(['id', 'name'])->union(Illuminate\Support\Facades\DB::query()->fromSub($documents, 'document_matches')->select(['id', 'name']));
$window = Illuminate\Support\Facades\DB::query()->fromSub($union, 'customer_matches')->select(['id', 'name'])->orderBy('name', $direction)->orderBy('id', $direction)->limit($limit);
$baseline = Illuminate\Support\Facades\DB::table('customers')->joinSub($window, 'customer_window', 'customers.id', '=', 'customer_window.id')->select(['customers.id', 'customers.name'])->orderBy('customers.name', $direction)->orderBy('customers.id', $direction)->limit($limit);
$queries = ['before' => [$baseline->toSql(), $baseline->getBindings()], 'pruned' => [$cte, $bindings]];
if(($argv[3] ?? '') === 'production') {
    $production = null;
    Illuminate\Support\Facades\DB::listen(static function($event) use (&$production): void {
        if($production === null && str_contains($event->sql, 'contact_ranked')) $production = [$event->sql, $event->bindings];
    });
    App\Services\System\Customers\Customers\CustomerDirectorySearch::fetch(['filter_by' => 'all', 'word' => $word], ['id', 'name'], $limit, $direction);
    if($production === null) throw new RuntimeException('Production search query was not captured.');
    $queries = ['production' => $production];
}
$report = ['word' => $word, 'direction' => $direction, 'note' => 'Read-only POC; not the final 30-sample latency campaign.'];
foreach($queries as $label => [$sql, $values]) {
    $times = [];
    for($sample = 0; $sample < 3; $sample++) {
        $started = hrtime(true);
        $rows = $connection->select($sql, $values);
        $times[] = (hrtime(true) - $started) / 1e6;
    }
    $report[$label] = ['ms' => $times, 'ids' => array_column($rows, 'id'), 'sql' => $sql, 'bindings' => $values, 'explain' => $connection->select('EXPLAIN ANALYZE '.$sql, $values)];
}
if(isset($report['before']) && $report['before']['ids'] !== $report['pruned']['ids']) throw new RuntimeException('Pruning changed the matching IDs/order.');
$path = storage_path('app/customers-scale-qa/pruning-'.(isset($report['production']) ? 'production-' : '').hash('sha256', $word.'|'.$direction).'.json');
file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
echo json_encode(['word' => $word, 'direction' => $direction, 'same_ids' => isset($report['before']) ? true : null, 'before_ms' => $report['before']['ms'] ?? null, 'pruned_ms' => $report['pruned']['ms'] ?? $report['production']['ms'], 'evidence' => $path, 'pruned_explain' => $report['pruned']['explain'] ?? $report['production']['explain']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
