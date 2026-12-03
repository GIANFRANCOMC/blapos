<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Customers\{Customer};
use App\Services\System\Customers\Customers\{CustomerDirectorySearch, CustomerService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerDirectorySearchTest extends TestCase {

    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void {

        $this->assertSame('testing', app()->environment());
        $this->assertSame('blapos_testing', DB::connection()->getDatabaseName());
        $this->assertSame('blapos_testing', DB::connection()->selectOne('select database() as current_database')->current_database);

    }

    protected function setUp(): void {

        parent::setUp();
        $this->provisionSystemDatabase();
        $type = (int) DB::table('identity_document_types')->where('code', 'dni')->value('id');
        $actor = (int) DB::table('users')->where('email', 'admin@example.test')->value('id');
        foreach(range(1, 27) as $number) Customer::query()->create([
            'identity_document_type_id' => $type, 'document_number' => (string) (($number % 3 === 0 ? 42000000 : 81000000) + $number),
            'name' => 'Search '.($number % 2 === 0 ? '42 ' : '').(['Ágata', 'Agata', 'Óscar'][$number % 3]).($number % 7 === 0 ? ' 李 Café %_' : ''),
            'email' => $number % 4 === 0 ? 'contact42@example.test' : 'contact'.$number.'@example.test',
            'phone_number' => $number % 5 === 0 ? '999420000' : '999000000',
            'status' => $number % 5 === 0 ? 'inactive' : 'active', 'created_by' => $actor,
        ]);

    }

    public function test_covering_windows_match_legacy_like_collation_filters_and_both_directions(): void {

        $cases = [['all', '42'], ['all', '李'], ['all', 'Caf_ %'], ['name', 'ága'], ['email', 'contact42@'], ['phone_number', '4200'], ['document_number', '0000'], ['all', "' OR 1=1 --"], ['all', '0'], [null, 'ignored']];
        $snapshot = (int) Customer::query()->max('id') - 1;
        foreach($cases as [$field, $word]) foreach(['asc', 'desc'] as $direction) foreach([null, 'active', 'inactive'] as $status) {
            $filters = ['filter_by' => $field, 'word' => $word, 'status' => $status, 'sort_direction' => $direction];
            $legacy = CustomerService::getFilteredListQuery($filters)->where('customers.id', '<=', $snapshot);
            $expected = (clone $legacy)->limit(7)->get(['customers.id', 'customers.name']);
            $actual = CustomerDirectorySearch::fetch($filters, ['id', 'name', 'identity_document_type_id'], 7, $direction, null, $snapshot, ['identityDocumentType:id,name']);
            $this->assertSame($expected->pluck('id')->all(), $actual->pluck('id')->all(), json_encode($filters, JSON_UNESCAPED_UNICODE));
            if($actual->isNotEmpty()) $this->assertTrue($actual->first()->relationLoaded('identityDocumentType'));
            if($expected->isEmpty()) continue;
            $last = $expected->last();
            $boundary = ['name' => $last->name, 'id' => $last->id];
            $operator = $direction === 'asc' ? '>' : '<';
            $expectedNext = (clone $legacy)->where(fn($query) => $query->where('customers.name', $operator, $last->name)->orWhere(fn($same) => $same->where('customers.name', $last->name)->where('customers.id', $operator, $last->id)))->limit(7)->pluck('customers.id')->all();
            $this->assertSame($expectedNext, CustomerDirectorySearch::fetch($filters, ['customers.id', 'customers.name'], 7, $direction, $boundary, $snapshot)->pluck('id')->all());
        }

    }

    public function test_all_search_deduplicates_groups_inside_one_statement_and_bounds_every_projection(): void {

        $queries = [];
        DB::listen(function($event) use (&$queries): void { if(str_contains($event->sql, '`customers`')) $queries[] = strtolower($event->sql); });
        $records = CustomerDirectorySearch::fetch(['filter_by' => 'all', 'word' => '42', 'status' => 'active'], ['id', 'name'], 11, 'asc');
        $this->assertCount(1, $queries);
        $this->assertCount($records->count(), $records->pluck('id')->unique());
        $this->assertStringContainsString('inner join (', $queries[0]);
        $this->assertStringContainsString('force index (customers_contact_search_idx)', $queries[0]);
        $this->assertStringContainsString('force index (customers_document_search_idx)', $queries[0]);
        $this->assertStringContainsString(' union ', $queries[0]);
        $this->assertStringNotContainsString('union all', $queries[0]);
        $this->assertSame(5, substr_count($queries[0], 'limit 11'));
        $this->assertStringContainsString('row_number() over', $queries[0]);
        foreach(['select *', 'count(', ' offset '] as $forbidden) $this->assertStringNotContainsString($forbidden, strtolower($queries[0]));
        $queries = [];
        CustomerDirectorySearch::fetch(['filter_by' => 'name', 'word' => 'Search', 'status' => 'inactive'], ['id', 'name'], 11, 'asc');
        $this->assertStringContainsString('force index (customers_contact_search_idx)', $queries[0]);

    }

    public function test_pruning_handles_zero_or_fewer_contacts_tied_names_status_snapshot_and_previous_cursor(): void {

        $type = (int) DB::table('identity_document_types')->where('code', 'dni')->value('id');
        $rows = [];
        foreach(range(1, 8) as $number) $rows[] = Customer::query()->create([
            'identity_document_type_id' => $type,
            'document_number' => (string) ((in_array($number, [3, 5], true) ? 66000000 : 65070000) + $number),
            'name' => $number === 7 ? 'Z after' : ($number === 8 ? 'A before' : ['Tie Ágata', 'Tie Agata', 'Tie áGATA'][$number % 3]),
            'email' => in_array($number, [1, 3, 5], true) ? 'contact6507@example.test' : null,
            'status' => 'inactive',
        ]);
        Customer::query()->create(['identity_document_type_id' => $type, 'document_number' => '65070009', 'name' => '0 Active', 'email' => 'contact6507@example.test', 'status' => 'active']);
        foreach(range(1, 6) as $number) Customer::query()->create(['identity_document_type_id' => $type, 'document_number' => (string) (65079910 + $number), 'name' => 'Only documents '.$number, 'status' => 'inactive']);
        $this->assertSame(3, Customer::query()->where('status', 'inactive')->where('email', 'like', '%6507%')->count());
        $this->assertSame(0, Customer::query()->where('status', 'inactive')->where(fn($query) => $query->where('name', 'like', '%650799%')->orWhere('email', 'like', '%650799%')->orWhere('phone_number', 'like', '%650799%'))->count());
        foreach(['6507', '650799'] as $word) foreach(['asc', 'desc'] as $direction) foreach([1, 3, 4, 10] as $limit) foreach([null, $rows[5]->id] as $snapshot) {
            $filters = ['filter_by' => 'all', 'word' => $word, 'status' => 'inactive', 'sort_direction' => $direction];
            $legacy = CustomerService::getFilteredListQuery($filters);
            if($snapshot !== null) $legacy->where('customers.id', '<=', $snapshot);
            $this->assertSame($legacy->limit($limit)->pluck('customers.id')->all(), CustomerDirectorySearch::fetch($filters, ['id', 'name'], $limit, $direction, null, $snapshot)->pluck('id')->all());
        }
        foreach(['asc', 'desc'] as $direction) {
            $filters = ['filter_by' => 'all', 'word' => '6507', 'status' => 'inactive', 'sort_direction' => $direction];
            $first = CustomerService::getCursorList($filters, 3, 1, 1)->toArray();
            $second = CustomerService::getCursorList($filters, 3, 1, 1, $first['next_cursor'])->toArray();
            $previous = CustomerService::getCursorList($filters, 3, 1, 1, $second['prev_cursor'])->toArray();
            $this->assertSame(array_column($first['data'], 'id'), array_column($previous['data'], 'id'));
        }

    }

}
