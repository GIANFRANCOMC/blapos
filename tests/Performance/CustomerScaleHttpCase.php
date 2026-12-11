<?php

declare(strict_types=1);

namespace Tests\Performance;

use App\Services\System\Tenancy\{TenantContext};
use Illuminate\Foundation\{Application};
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{DB};
use Illuminate\Testing\{TestResponse};
use Tests\Support\{CustomerTransferTenantFixture};
use Tests\{TestCase};

/** Real kernel/auth/permission requests, with bounded observations rather than full query logs. */
final class CustomerScaleHttpCase extends TestCase {
    private array $telemetry = ['active' => false, 'count' => 0, 'sql_ms' => 0.0];

    public function scenario(): void {
    }

    public function attach(Application $application): void {
        $this->app = $application;
        $application['events']->listen(\Illuminate\Database\Events\QueryExecuted::class, function($event): void {
            if($this->telemetry['active']) {
                $this->telemetry['count']++;
                $this->telemetry['sql_ms'] += $event->time;
            }
        });
    }

    public function login(CustomerTransferTenantFixture $fixture, string $source = 'a'): void {
        auth('web')->forgetUser();
        $this->post($fixture->url($source, '/login'), ['email' => 'admin@example.test', 'password' => 'password'])->assertRedirect();
        $this->assertSame($fixture->tenant($source)['public_id'], app(TenantContext::class)->get()?->public_id);
    }

    public function read(string $url): TestResponse {
        auth('web')->forgetUser();

        return $this->getJson($url);
    }
    public function write(string $method, string $url, array $data): TestResponse {
        auth('web')->forgetUser();

        return $this->json($method, $url, $data);
    }

    private function measure(string $name, callable $operation, int $samples = 30, ?callable $cleanup = null): array {
        $times = [];
        $queries = [];
        $sql = [];
        $bytes = [];
        $fingerprints = [];
        $statuses = [];
        for($sample = 0; $sample < $samples; $sample++) {
            $this->telemetry = ['active' => true, 'count' => 0, 'sql_ms' => 0.0];
            $start = hrtime(true);
            $response = $operation($sample);
            $times[] = (hrtime(true) - $start) / 1e6;
            $this->telemetry['active'] = false;
            $queries[] = $this->telemetry['count'];
            $sql[] = $this->telemetry['sql_ms'];
            $response->assertSuccessful();
            $statuses[] = $response->getStatusCode();
            $bytes[] = strlen($response->getContent());
            $data = str_contains($response->headers->get('Content-Type', ''), 'json') ? $response->json('data') : null;
            if(is_array($data) && array_is_list($data)) $fingerprints[] = hash('sha256', json_encode(array_column($data, 'id'), JSON_THROW_ON_ERROR));
            if($cleanup !== null)$cleanup($response, $sample);
        }
        $ordered = $times;
        sort($ordered);
        $row = ['name' => $name, 'samples' => $samples, 'ms' => $times, 'min_ms' => min($times), 'max_ms' => max($times), 'p50_ms' => $ordered[(int) floor((count($ordered) - 1) * .5)], 'p95_ms' => $ordered[(int) ceil((count($ordered) - 1) * .95)], 'queries' => $queries, 'sql_ms' => $sql, 'response_bytes' => $bytes, 'statuses' => $statuses, 'fingerprints' => array_values(array_unique($fingerprints)), 'process_peak_bytes' => memory_get_peak_usage(true)];
        fwrite(STDERR, json_encode(['case' => $name, 'samples' => $samples, 'p50_ms' => $row['p50_ms'], 'p95_ms' => $row['p95_ms']], JSON_THROW_ON_ERROR).PHP_EOL);

        return $row;
    }

    public function runMatrix(CustomerTransferTenantFixture $fixture, string $directory, string $label): array {
        $this->login($fixture);
        $url = fn(string $path) => $fixture->url('a', $path);
        $query = fn(array $filters) => http_build_query(array_merge(['pagination' => 'cursor', 'per_page' => 10, 'filter_by' => 'all', 'word' => '', 'sort_by' => 'name', 'sort_direction' => 'asc'], $filters), '', '&', PHP_QUERY_RFC3986);
        $result = [];
        $result[] = $this->measure('index_html', fn() => $this->read($url('/customers')));
        $result[] = $this->measure('init_parameters', fn() => $this->read($url(route('customers.initParams', [], false))));
        $first = $this->read($url('/customers/list?'.$query([])))->assertOk();
        $next = $first->json('next_page_url');
        $this->assertNotNull($next);
        $second = $this->read($next)->assertOk();
        $previous = $second->json('prev_page_url');
        $this->assertNotNull($previous);
        $result[] = $this->measure('cursor_first', fn() => $this->read($url('/customers/list?'.$query([]))));
        $result[] = $this->measure('cursor_next', fn() => $this->read($next));
        $result[] = $this->measure('cursor_previous', fn() => $this->read($previous));
        if($label !== 'baseline') {
            $payload = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($first->json('next_cursor')), true, 16, JSON_THROW_ON_ERROR);
            $anchors = [
                'middle' => DB::table('customers')->select(['name', 'id'])->where('name', '>=', 'Cliente 01000000')->orderBy('name')->orderBy('id')->first(),
                'near_end' => DB::table('customers')->select(['name', 'id'])->orderByDesc('name')->orderByDesc('id')->limit(21)->get()->last(),
            ];
            foreach($anchors as $depth => $anchor) {
                $boundary = array_merge($payload, ['name' => $anchor->name, 'id' => (string) $anchor->id, 'next' => true]);
                $token = \Illuminate\Support\Facades\Crypt::encryptString(json_encode($boundary, JSON_THROW_ON_ERROR));
                $deepUrl = $url('/customers/list?'.$query(['cursor' => $token]));
                $deep = $this->read($deepUrl)->assertOk();
                $nextDeep = $deep->json('next_page_url');
                $this->assertNotNull($nextDeep);
                $returnUrl = $this->read($nextDeep)->assertOk()->json('prev_page_url');
                $this->assertSame(array_column($deep->json('data'), 'id'), array_column($this->read($returnUrl)->assertOk()->json('data'), 'id'));
                $result[] = $this->measure('cursor_'.$depth, fn() => $this->read($deepUrl));
                $result[] = $this->measure('cursor_'.$depth.'_previous', fn() => $this->read($returnUrl));
            }
        }
        $cases = [
            'cursor_desc' => [['sort_direction' => 'desc'], 30],
            'status_active' => [['status' => 'active'], 30],
            'unicode_name' => [['filter_by' => 'name', 'word' => '李'], 30],
            'unicode_all' => [['filter_by' => 'all', 'word' => '李'], 30],
            'document_rare' => [['filter_by' => 'document_number', 'word' => '41999999'], 30],
            'email_rare' => [['filter_by' => 'email', 'word' => 'cliente1999999@example.test'], 30],
            'text_no_matches' => [['filter_by' => 'all', 'word' => '不存在客户测试'], 30],
            'wildcard_contains' => [['filter_by' => 'name', 'word' => 'Café %_'], 30],
        ];
        if($label === 'baseline') {
            // The unbounded baseline campaign was interrupted during rare text scans.
            // Those cases have separate real timeout evidence; do not invent percentiles.
            foreach(['document_rare', 'email_rare', 'text_no_matches', 'wildcard_contains'] as $slow) unset($cases[$slow]);
        }
        foreach($cases as $name => [$filters,$samples]) {
            $caseUrl = $url('/customers/list?'.$query($filters));
            $proof = $this->read($caseUrl)->assertOk();
            if(in_array($name, ['document_rare', 'email_rare'], true)) $this->assertSame([2000000], array_column($proof->json('data'), 'id'));
            if($name === 'text_no_matches') $this->assertSame([], $proof->json('data'));
            if($name === 'wildcard_contains') $this->assertSame(array_map(static fn($number) => $number * 999 + 1, range(1, 10)), array_column($proof->json('data'), 'id'));
            $result[] = $this->measure($name, fn() => $this->read($caseUrl), $samples);
        }
        $result[] = $this->measure('detail', fn() => $this->read($url('/customers/1500000')));
        $fixture->connect('a');
        $type = (int) DB::table('identity_document_types')->where('code', 'dni')->value('id');
        $create = ['identity_document_type_id' => $type, 'name' => 'Scale customer', 'gender' => null, 'status' => 'active'];
        $result[] = $this->measure('create', fn($sample) => $this->write('POST', $url('/customers'), $create + ['document_number' => str_pad((string) (6000000 + $sample), 8, '0', STR_PAD_LEFT)]), 30, function($response): void {
            $id = $response->json('customer.id') ?? $response->json('data.customer.id');
            $this->assertNotNull($id);
            DB::table('customers')->where('id', $id)->delete();
        });
        $temporary = $this->write('POST', $url('/customers'), $create + ['document_number' => '06000100'])->assertSuccessful();
        $id = $temporary->json('customer.id') ?? $temporary->json('data.customer.id');
        $this->assertNotNull($id);
        try {
            $result[] = $this->measure('update', fn($sample) => $this->write('PATCH', $url('/customers/'.$id), array_merge($create, ['document_number' => '06000100', 'name' => 'Scale edit '.$sample])));
        } finally {
            DB::table('customers')->where('id', $id)->delete();
        }
        $headings = (new \App\Exports\System\Customers\CustomerImportTemplateExport)->headings();
        $csv = $directory.'/import-500-'.$label.'.csv';
        $handle = fopen($csv, 'wb');
        fputcsv($handle, $headings);
        for($number = 0; $number < 500; $number++)fputcsv($handle, ['dni', str_pad((string) (7000000 + $number), 8, '0', STR_PAD_LEFT), 'Scale import '.$number, '', '', '', '', '', '', '', 'active']);
        fclose($handle);
        $result[] = $this->measure('import_500', function()use($url, $csv): TestResponse {
            auth('web')->forgetUser();

            return $this->post($url('/customers/import'), ['file' => new UploadedFile($csv, basename($csv), 'text/csv', null, true)], ['Accept' => 'application/json']);
        }, 3, function($response)use($type): void {
            $response->assertJsonPath('data.imported', 500);
            DB::table('customers')->where('identity_document_type_id', $type)->whereBetween('document_number', ['07000000', '07000499'])->delete();
        });
        $routing = [];
        foreach(['GET /customers', 'GET /customers/list', 'GET /customers/1500000', 'POST /customers', 'PATCH /customers/1500000', 'POST /customers/import', 'POST /customers/exports'] as $target) {
            [$method,$path] = explode(' ', $target, 2);
            $times = [];
            for($sample = 0; $sample < 30; $sample++) {
                $start = hrtime(true);
                $route = app('router')->getRoutes()->match(Request::create($url($path), $method));
                $times[] = (hrtime(true) - $start) / 1e6;
            }
            sort($times);
            $routing[] = ['target' => $target, 'route' => $route->getName(), 'samples' => 30, 'min_ms' => $times[0], 'max_ms' => $times[29], 'p50_ms' => $times[14], 'p95_ms' => $times[28]];
        }
        $this->assertSame(2000000, (int) DB::table('customers')->count());
        $data = ['label' => $label, 'customers' => 2000000, 'operations' => $result, 'routing' => $routing, 'php' => PHP_VERSION, 'process_peak_bytes' => memory_get_peak_usage(true)];
        file_put_contents($directory.'/matrix-'.$label.'.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $data;
    }

    public function runExport(CustomerTransferTenantFixture $fixture, string $directory): array {
        $this->login($fixture);
        $started = hrtime(true);
        $timings = [];
        $statuses = [];
        $filters = ['filter_by' => 'all', 'word' => '', 'sort_by' => 'name', 'sort_direction' => 'asc'];
        $start = hrtime(true);
        $created = $this->write('POST', $fixture->url('a', '/customers/exports'), $filters)->assertStatus(202);
        $createMs = (hrtime(true) - $start) / 1e6;
        $task = $created->json('data');
        $this->assertNotNull($task['id'] ?? null);
        for($batch = 0; $batch < 110 && in_array($task['status'], ['queued', 'processing', 'finalizing'], true); $batch++) {
            $start = hrtime(true);
            $response = $this->write('POST', $fixture->url('a', $task['advance_url']), [])->assertOk();
            $elapsed = (hrtime(true) - $start) / 1e6;
            $timings[] = ['batch' => $batch, 'from' => $task['status'], 'ms' => $elapsed];
            $task = $response->json('data');
            $statuses[] = $task['status'];
            file_put_contents($directory.'/export-progress.json', json_encode(['task' => $task, 'timings' => $timings, 'elapsed_s' => (hrtime(true) - $started) / 1e9, 'peak_bytes' => memory_get_peak_usage(true)], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            if($batch % 10 === 0 || $task['status'] !== 'processing') fwrite(STDERR, json_encode(['batch' => $batch, 'rows' => $task['rows'], 'status' => $task['status'], 'ms' => $elapsed], JSON_THROW_ON_ERROR).PHP_EOL);
        }
        $this->assertSame('ready', $task['status']);
        $this->assertSame(2000000, $task['rows']);
        $start = hrtime(true);
        $download = $this->read($fixture->url('a', $task['download_url']))->assertOk();
        $native = $download->baseResponse;
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\BinaryFileResponse::class, $native);
        $path = $native->getFile()->getPathname();
        $this->assertSame($task['bytes'], filesize($path));
        $downloadSetupMs = (hrtime(true) - $start) / 1e6;
        $bytes = 0;
        $hash = hash_init('sha256');
        $transfer = hrtime(true);
        $stream = fopen($path, 'rb');
        while(!feof($stream)) {
            $chunk = fread($stream, 1024 * 1024);
            $bytes += strlen($chunk);
            hash_update($hash, $chunk);
        }
        fclose($stream);
        $result = ['rows' => $task['rows'], 'bytes' => $bytes, 'sha256' => hash_final($hash), 'path' => $path, 'task_id' => $task['id'], 'create_ms' => $createMs, 'advances' => $timings, 'download_response_ms' => $downloadSetupMs, 'local_stream_read_ms' => (hrtime(true) - $transfer) / 1e6, 'total_seconds' => (hrtime(true) - $started) / 1e9, 'process_peak_bytes' => memory_get_peak_usage(true), 'memory_limit' => ini_get('memory_limit'), 'statuses' => array_values(array_unique($statuses))];
        file_put_contents($directory.'/export-result.json', json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $result;
    }

    public function runIsolation(CustomerTransferTenantFixture $fixture, string $directory, string $jobA): void {
        $this->login($fixture, 'a');
        $first = $this->read($fixture->url('a', '/customers/list?pagination=cursor&per_page=10&filter_by=all'))->assertOk();
        $cursor = $first->json('next_cursor');
        $this->assertNotNull($cursor);
        $this->read($fixture->url('a', '/customers/exports/'.$jobA))->assertOk()->assertJsonPath('data.rows', 2000000);
        $this->login($fixture, 'b');
        foreach(['GET' => '', 'POST' => '/advance', 'DELETE' => ''] as $method => $suffix) $this->write($method, $fixture->url('b', '/customers/exports/'.$jobA.$suffix), [])->assertNotFound();
        $this->read($fixture->url('b', '/customers/exports/'.$jobA.'/download'))->assertNotFound();
        $this->read($fixture->url('b', '/customers/list?pagination=cursor&per_page=10&filter_by=all&cursor='.urlencode($cursor)))->assertUnprocessable();
        $this->read($fixture->url('a', '/customers/exports/'.$jobA))->assertUnauthorized();
        $this->login($fixture, 'b');
        $task = $this->write('POST', $fixture->url('b', '/customers/exports'), [])->assertStatus(202)->json('data');
        for($step = 0; $step < 4 && $task['status'] !== 'ready'; $step++)$task = $this->write('POST', $fixture->url('b', $task['advance_url']), [])->assertOk()->json('data');
        $this->assertSame('ready', $task['status']);
        $this->assertSame(1, $task['rows']);
        $download = $this->read($fixture->url('b', $task['download_url']))->assertOk();
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($download->baseResponse->getFile()->getPathname());
        $this->assertSame(2, $book->getActiveSheet()->getHighestDataRow());
        $book->disconnectWorksheets();
        unset($download);
        $actor = \App\Models\System\Organizations\User::query()->where('email', 'admin@example.test')->firstOrFail();
        $role = (int) $actor->role_id;
        $module = (int) DB::table('sub_sections')->where('dom_route', 'customers.index')->value('id');
        $priorRole = DB::table('roles')->where('id', $role)->value('is_full_access');
        $priorActions = DB::table('role_sub_sections')->where('role_id', $role)->where('sub_section_id', $module)->value('actions');
        try {
            DB::table('roles')->where('id', $role)->update(['is_full_access' => false]);
            DB::table('role_sub_sections')->where('role_id', $role)->where('sub_section_id', $module)->update(['actions' => '["view"]']);
            \App\Services\System\Organizations\Roles\RolePermissionService::clearRoleCache($role);
            \App\Services\System\Organizations\Companies\CompanySectionService::clearTenantCache();
            foreach(['GET' => '', 'POST' => '/advance', 'DELETE' => ''] as $method => $suffix)$this->write($method, $fixture->url('b', '/customers/exports/'.$task['id'].$suffix), [])->assertForbidden();
            $this->read($fixture->url('b', $task['download_url']))->assertForbidden();
            $this->write('POST', $fixture->url('b', '/customers/exports'), [])->assertForbidden();
            $this->write('POST', $fixture->url('b', '/customers/import'), [])->assertForbidden();
            $this->read($fixture->url('b', '/customers/list?pagination=cursor'))->assertOk();
            $this->login($fixture, 'a');
            $this->read($fixture->url('a', '/customers/exports/'.$jobA))->assertOk()->assertJsonPath('data.rows', 2000000);
            $this->assertSame(2000000, (int) DB::table('customers')->count());
        } finally {
            $fixture->connect('b');
            DB::table('roles')->where('id', $role)->update(['is_full_access' => $priorRole]);
            DB::table('role_sub_sections')->where('role_id', $role)->where('sub_section_id', $module)->update(['actions' => $priorActions]);
            \App\Services\System\Organizations\Roles\RolePermissionService::clearRoleCache($role);
            \App\Services\System\Organizations\Companies\CompanySectionService::clearTenantCache();
        }
        file_put_contents($directory.'/isolation-result.json', json_encode(['real_hosts' => true, 'real_sessions' => true, 'real_tenant_resolver' => true, 'tenant_a_customers' => 2000000, 'tenant_b_customers' => (int) DB::table('customers')->count(), 'cross_tenant_job_endpoints' => 404, 'cross_tenant_cursor' => 422, 'cross_tenant_session' => 401, 'revoked_transfer_endpoints' => 403, 'tenant_a_permission_unchanged' => true, 'b_export_rows' => $task['rows']], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    public function runFilteredExports(CustomerTransferTenantFixture $fixture, string $directory): void {
        $this->login($fixture);
        $proof = [];
        foreach(['unicode_filtered' => ['word' => '李', 'rows' => 20], 'empty_filtered' => ['word' => '不存在客户测试', 'rows' => 0]] as $name => $expected) {
            $filters = ['filter_by' => 'all', 'word' => $expected['word'], 'status' => 'inactive', 'sort_by' => 'name', 'sort_direction' => 'desc'];
            $start = hrtime(true);
            $task = $this->write('POST', $fixture->url('a', '/customers/exports'), $filters)->assertStatus(202)->json('data');
            for($batch = 0; $batch < 5 && $task['status'] !== 'ready'; $batch++) $task = $this->write('POST', $fixture->url('a', $task['advance_url']), [])->assertOk()->json('data');
            $this->assertSame('ready', $task['status']);
            $this->assertSame($expected['rows'], $task['rows']);
            $response = $this->read($fixture->url('a', $task['download_url']))->assertOk();
            $path = $response->baseResponse->getFile()->getPathname();
            $elapsed = (hrtime(true) - $start) / 1e6;
            $term = '%'.$expected['word'].'%';
            $rows = CustomerScaleWorkbookVerifier::unbuffered(DB::connection()->getPdo(),
                'SELECT t.name AS type,c.document_number,c.name,c.email,c.phone_number,c.gender,c.birthdate,c.status FROM customers c LEFT JOIN identity_document_types t ON t.id=c.identity_document_type_id WHERE c.status=? AND (c.document_number LIKE ? OR c.name LIKE ? OR c.email LIKE ? OR c.phone_number LIKE ?) ORDER BY c.name DESC,c.id DESC',
                ['inactive', $term, $term, $term, $term],
                static fn(array $row) => [$row['type'], $row['document_number'], $row['name'], $row['email'], $row['phone_number'], ['male' => 'Masculino', 'female' => 'Femenino', 'other' => 'Otro'][$row['gender']] ?? '', $row['birthdate'], 'Inactivo']);
            $verification = CustomerScaleWorkbookVerifier::verify($path, $rows, (new \App\Exports\System\Customers\CustomerListExport)->headings(), $expected['rows']);
            $proof[] = ['case' => $name, 'filters' => $filters, 'request_preparation_download_response_ms' => $elapsed, 'samples' => 1, 'verification' => $verification];
            unset($response);
        }
        file_put_contents($directory.'/filtered-exports.json', json_encode($proof, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function runTieCursorProof(CustomerTransferTenantFixture $fixture, string $directory): void {
        $this->login($fixture);
        $originals = DB::table('customers')->whereBetween('id', [1100000, 1100024])->get(['id', 'name']);
        $this->assertCount(25, $originals);
        $ids = $originals->pluck('id')->all();
        $proof = [];
        try {
            DB::table('customers')->whereIn('id', $ids)->update(['name' => 'Cliente QA Empate Σ']);
            foreach(['asc', 'desc'] as $direction) {
                $filters = ['pagination' => 'cursor', 'per_page' => 10, 'filter_by' => 'name', 'word' => 'Cliente QA Empate Σ', 'sort_by' => 'name', 'sort_direction' => $direction];
                $url = $fixture->url('a', '/customers/list?'.http_build_query($filters));
                $pages = [];
                $nextToken = null;
                do {
                    $response = $this->read($url)->assertOk();
                    $pages[] = array_column($response->json('data'), 'id');
                    $nextToken ??= $response->json('next_cursor');
                    $url = $response->json('next_page_url');
                } while($url !== null && count($pages) < 4);
                $ordered = $direction === 'asc' ? $ids : array_reverse($ids);
                $this->assertSame([10, 10, 5], array_map('count', $pages));
                $this->assertSame($ordered, array_merge(...$pages));
                $back = $this->read($response->json('prev_page_url'))->assertOk();
                $this->assertSame($pages[1], array_column($back->json('data'), 'id'));
                $this->assertSame($pages[0], array_column($this->read($back->json('prev_page_url'))->assertOk()->json('data'), 'id'));
                $changed = $filters + ['cursor' => $nextToken, 'status' => 'active'];
                $this->read($fixture->url('a', '/customers/list?'.http_build_query($changed)))->assertUnprocessable();
                $proof[] = ['direction' => $direction, 'pages' => [10, 10, 5], 'unique_ids' => count(array_unique(array_merge(...$pages))), 'round_trip' => true, 'changed_filter_cursor_status' => 422];
            }
        } finally {
            foreach($originals as $original) DB::table('customers')->where('id', $original->id)->update(['name' => $original->name]);
        }
        $this->assertSame(2000000, (int) DB::table('customers')->count());
        file_put_contents($directory.'/cursor-ties.json', json_encode(['source_customers' => 2000000, 'temporary_equal_names' => 25, 'restored' => true, 'results' => $proof], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    public function runImportRejections(CustomerTransferTenantFixture $fixture, string $directory): void {
        $this->login($fixture);
        $type = (int) DB::table('identity_document_types')->where('code', 'dni')->value('id');
        $headings = (new \App\Exports\System\Customers\CustomerImportTemplateExport)->headings();
        $row = static fn(string $document, string $name = 'Scale rejection') => ['dni', $document, $name, '', '', '', '', '', '', '', 'active'];
        $cases = [
            'duplicate_existing' => [$row('41999999')],
            'duplicate_in_file' => [$row('08000111'), $row('08000111')],
            'empty' => [],
            'invalid_document' => [$row('08ABC111')],
            'limit_501' => array_map(static fn($number) => $row(str_pad((string) (8000000 + $number), 8, '0', STR_PAD_LEFT)), range(0, 500)),
        ];
        $proof = [];
        foreach($cases as $name => $rows) {
            $path = $directory.'/rejection-'.$name.'.csv';
            $file = fopen($path, 'wb');
            fputcsv($file, $headings);
            foreach($rows as $values) fputcsv($file, $values);
            fclose($file);
            $start = hrtime(true);
            try {
                auth('web')->forgetUser();
                $response = $this->post($fixture->url('a', '/customers/import'), ['file' => new UploadedFile($path, basename($path), 'text/csv', null, true)], ['Accept' => 'application/json']);
                $elapsed = (hrtime(true) - $start) / 1e6;
                $response->assertUnprocessable();
                $this->assertSame(2000000, (int) DB::table('customers')->count());
                $proof[] = ['case' => $name, 'status' => 422, 'rows_in_file' => count($rows), 'request_ms' => $elapsed, 'customers_after' => 2000000, 'samples' => 1];
            } finally {
                DB::table('customers')->where('identity_document_type_id', $type)->whereBetween('document_number', ['08000000', '08000500'])->delete();
            }
        }
        file_put_contents($directory.'/import-rejections.json', json_encode($proof, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    public function runConcurrentWorker(CustomerTransferTenantFixture $fixture, string $directory, string $kind, string $worker, float $startAt): void {
        if(!preg_match('/\A[0-9]{1,2}\z/D', $worker))throw new \RuntimeException('Invalid worker.');
        $this->login($fixture);
        $url = $fixture->url('a', '/customers/list?pagination=cursor&per_page=10&filter_by=all&sort_by=name&sort_direction=asc');
        $first = $this->read($url)->assertOk();
        $next = $first->json('next_page_url');
        $this->assertNotNull($next);
        $previous = $this->read($next)->assertOk()->json('prev_page_url');
        $this->assertNotNull($previous);
        while(microtime(true) < $startAt)usleep(10000);
        $started = hrtime(true);
        if($kind === 'concurrency-reader') {
            $results = [];
            $results[] = $this->measure('concurrent_first', fn() => $this->read($url));
            $results[] = $this->measure('concurrent_next', fn() => $this->read($next));
            $results[] = $this->measure('concurrent_previous', fn() => $this->read($previous));
        } else {
            $task = $this->write('POST', $fixture->url('a', '/customers/exports'), [])->assertStatus(202)->json('data');
            $results = [];
            try {
                for($batch = 0; $batch < 5; $batch++) {
                    $this->telemetry = ['active' => true, 'count' => 0, 'sql_ms' => 0.0];
                    $start = hrtime(true);
                    $task = $this->write('POST', $fixture->url('a', $task['advance_url']), [])->assertOk()->json('data');
                    $results[] = ['batch' => $batch, 'ms' => (hrtime(true) - $start) / 1e6, 'queries' => $this->telemetry['count'], 'sql_ms' => $this->telemetry['sql_ms'], 'rows' => $task['rows']];
                    $this->telemetry['active'] = false;
                }
                $this->assertSame(100000, $task['rows']);
            } finally {
                $this->write('DELETE', $fixture->url('a', $task['cancel_url']), [])->assertOk()->assertJsonPath('data.status', 'cancelled');
            }
        }
        file_put_contents($directory.'/'.$kind.'-'.$worker.'.json', json_encode(['kind' => $kind, 'worker' => $worker, 'started_at' => date(DATE_ATOM), 'duration_s' => (hrtime(true) - $started) / 1e9, 'results' => $results, 'process_peak_bytes' => memory_get_peak_usage(true)], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
}
