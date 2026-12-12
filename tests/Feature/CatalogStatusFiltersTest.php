<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureOperationalScope, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Catalogs\{Brand, Category, Item, RecipeDish};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{Crypt, DB};
use Illuminate\Testing\{TestResponse};
use Maatwebsite\Excel\Facades\{Excel};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CatalogStatusFiltersTest extends TestCase {
    use ProvisionsSystemDatabase, RefreshDatabase;

    private const RESOURCES = ['products', 'services', 'subscriptions', 'recipes', 'categories', 'brands'];
    private User $actor;
    private array $fixtures = [];

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('blapos_testing', DB::connection()->getDatabaseName());
        $this->assertSame('blapos_testing', DB::selectOne('select database() as current_database')->current_database);
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $this->actingAs($this->actor)->withoutVite();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class, EnsureOperationalScope::class]);
        foreach(self::RESOURCES as $resource) {
            foreach([['Zeta', 'active'], ['Alfa', 'inactive'], ['Medio', 'active'], ['Beta', 'inactive'], ['Otro', 'active']] as $index => [$suffix, $status]) {
                $attributes = ['internal_code' => 'STATUS-'.strtoupper($resource).'-'.$index,
                    'name' => ($suffix === 'Otro' ? 'Fuera ' : 'Filtro ').$resource.' '.$suffix,
                    'description' => $index < 2 ? 'OR-STATUS-'.$resource : null, 'status' => $status];
                $record = $this->createCatalogRecord($resource, $attributes);
                if($suffix !== 'Otro') $this->fixtures[$resource][] = ['id' => $record->id, 'name' => $attributes['name'], 'status' => $status];
            }
        }
    }

    private function createCatalogRecord(string $resource, array $attributes): Brand|Category|Item|RecipeDish {
        if($resource === 'brands') return Brand::create($attributes);
        if($resource === 'categories') return Category::create($attributes);

        $status = $attributes['status'];
        $item = Item::create([...$attributes, 'currency_id' => DB::table('currencies')->value('id'), 'price' => 10,
            'type' => match($resource) {'services' => 'service', 'subscriptions' => 'subscription', default => 'product'},
            ...($resource === 'recipes' ? ['status' => $status === 'active' ? 'inactive' : 'active'] : [])]);

        return $resource === 'recipes'
            ? RecipeDish::create(['item_id' => $item->id, 'status' => $status, 'yield_quantity' => 1, 'preparation_notes' => $attributes['description']])
            : $item;
    }

    private function createCursorFixtures(string $resource): array {
        $records = [];
        foreach(['Zeta', 'Empate', 'Alfa', ...array_fill(0, 19, 'Empate')] as $index => $suffix) {
            $name = "Cursor {$resource} {$suffix}";
            $record = $this->createCatalogRecord($resource, ['internal_code' => "CURSOR-{$resource}-{$index}",
                'name' => $name, 'description' => null, 'status' => 'inactive']);
            $records[] = ['id' => (int) $record->id, 'name' => $name];
        }

        $this->createCatalogRecord($resource, ['internal_code' => "CURSOR-{$resource}-ACTIVE",
            'name' => "Cursor {$resource} Activo", 'description' => null, 'status' => 'active']);
        $this->createCatalogRecord($resource, ['internal_code' => "CURSOR-{$resource}-OTHER",
            'name' => "Registro ajeno {$resource}", 'description' => null, 'status' => 'inactive']);

        if($resource !== 'recipes') {
            usort($records, fn($left, $right) => [$left['name'], $left['id']] <=> [$right['name'], $right['id']]);
        }

        return array_column($records, 'id');
    }

    private function assertCursorLink(TestResponse $page, string $direction, string $resource, array $filters): string {
        $url = $page->json($direction.'_page_url');
        $this->assertIsString($url);
        $this->assertSame(parse_url(route("{$resource}.list"), PHP_URL_PATH), parse_url($url, PHP_URL_PATH));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        foreach($filters as $key => $value) $this->assertSame($value, $query[$key]);
        $this->assertSame('10', $query['per_page']);
        $this->assertArrayNotHasKey('page', $query);
        $this->assertIsString($query['cursor'] ?? null);
        $this->assertNotSame('', $query['cursor']);
        $this->assertSame($page->json($direction.'_cursor'), $query['cursor']);

        return $url;
    }

    public function test_cursor_lists_walk_both_directions_across_ties_without_global_counts_or_offsets(): void {
        $ordered = [];
        foreach(self::RESOURCES as $resource) $ordered[$resource] = $this->createCursorFixtures($resource);

        DB::enableQueryLog();
        try {
            foreach(self::RESOURCES as $resource) foreach(['asc', 'desc'] as $direction) {
                $filters = ['pagination' => 'cursor', 'filter_by' => 'name', 'word' => "Cursor {$resource}",
                    'status' => 'inactive', 'sort_direction' => $direction];
                $expected = $direction === 'asc' ? $ordered[$resource] : array_reverse($ordered[$resource]);

                $first = $this->getJson(route("{$resource}.list", $filters + ['page' => 2]))->assertOk()
                    ->assertJsonPath('pagination_type', 'cursor')->assertJsonPath('per_page', 10)
                    ->assertJsonPath('count', 10)->assertJsonPath('has_next_page', true)
                    ->assertJsonPath('has_previous_page', false)->assertJsonPath('prev_cursor', null)->assertJsonPath('prev_page_url', null);
                foreach(['total', 'last_page', 'current_page', 'links'] as $key) $first->assertJsonMissingPath($key);
                $second = $this->getJson($this->assertCursorLink($first, 'next', $resource, $filters))->assertOk()
                    ->assertJsonPath('count', 10)->assertJsonPath('has_next_page', true)->assertJsonPath('has_previous_page', true);
                $third = $this->getJson($this->assertCursorLink($second, 'next', $resource, $filters))->assertOk()
                    ->assertJsonPath('count', 2)->assertJsonPath('has_next_page', false)->assertJsonPath('has_previous_page', true)
                    ->assertJsonPath('next_cursor', null)->assertJsonPath('next_page_url', null);

                foreach([$first, $second, $third] as $index => $page) {
                    $this->assertSame(array_slice($expected, $index * 10, 10), array_column($page->json('data'), 'id'), "{$resource} {$direction} page ".$index);
                    $this->assertSame(['inactive'], array_values(array_unique(array_column($page->json('data'), 'status'))));
                }

                $previous = $this->getJson($this->assertCursorLink($third, 'prev', $resource, $filters))->assertOk();
                $this->assertSame($second->json('data'), $previous->json('data'));
                $previous = $this->getJson($this->assertCursorLink($previous, 'prev', $resource, $filters))->assertOk()
                    ->assertJsonPath('has_previous_page', false);
                $this->assertSame($first->json('data'), $previous->json('data'));
            }
            $queries = array_column(DB::getQueryLog(), 'query');
        }finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $catalogQueries = array_filter($queries, fn($sql) => preg_match('/\bfrom\s+`(?:items|recipe_dishes|brands|categories)`/i', $sql));
        $this->assertNotEmpty($catalogQueries);
        foreach($catalogQueries as $sql) {
            $this->assertDoesNotMatchRegularExpression('/^\s*select\s+count\s*\(/i', $sql);
            $this->assertDoesNotMatchRegularExpression('/\boffset\s+\d+/i', $sql);
        }
    }

    public function test_cursor_preserves_empty_and_status_semantics_and_keeps_numbered_pages_available(): void {
        foreach(self::RESOURCES as $resource) {
            $filters = $this->filters($resource) + ['sort_direction' => 'asc'];
            foreach([[], ['status' => ''], ['status' => null]] as $status) {
                $this->getJson(route("{$resource}.list", $filters + $status + ['pagination' => 'cursor']))
                    ->assertOk()->assertJsonPath('count', 4)->assertJsonPath('has_next_page', false)
                    ->assertJsonPath('next_page_url', null)->assertJsonPath('prev_page_url', null);
            }
            $this->getJson(route("{$resource}.list", array_replace($filters, ['pagination' => 'cursor', 'word' => 'No existe'])))
                ->assertOk()->assertJsonPath('count', 0)->assertJsonPath('data', [])->assertJsonPath('has_next_page', false)
                ->assertJsonPath('has_previous_page', false)->assertJsonPath('next_cursor', null)->assertJsonPath('prev_cursor', null);
            foreach([[], ['pagination' => 'page']] as $mode) {
                $legacy = $this->getJson(route("{$resource}.list", $filters + $mode + ['status' => 'inactive', 'per_page' => 1, 'page' => 2]))
                    ->assertOk()->assertJsonPath('total', 2)->assertJsonPath('current_page', 2)->assertJsonCount(1, 'data')
                    ->assertJsonPath('data.0.id', $this->expected($resource, 'inactive', 'asc')[1]);
                $legacy->assertJsonMissingPath('pagination_type')->assertJsonMissingPath('next_cursor');
            }
        }
    }

    public function test_cursor_rejects_changed_resource_actor_session_filters_and_invalid_navigation_parameters(): void {
        $this->createCursorFixtures('products');
        $filters = ['pagination' => 'cursor', 'filter_by' => 'name', 'word' => 'Cursor products', 'status' => 'inactive', 'sort_direction' => 'asc'];
        $first = $this->getJson(route('products.list', $filters))->assertOk();
        $cursor = $first->json('next_cursor');
        $this->assertIsString($cursor);
        $query = $filters + ['cursor' => $cursor];

        foreach([
            ['filter_by' => 'all'], ['word' => 'Cursor product'], ['status' => 'active'], ['sort_direction' => 'desc'],
            ['cursor' => 'tampered-'.$cursor], ['pagination' => 'page'],
        ] as $change) {
            $this->getJson(route('products.list', array_replace($query, $change)))->assertUnprocessable()->assertJsonValidationErrors('cursor');
        }
        $this->getJson(route('services.list', $query))->assertUnprocessable()->assertJsonValidationErrors('cursor');
        foreach([
            'pagination' => 'other', 'page' => 0, 'per_page' => 9, 'filter_by' => 'other', 'word' => str_repeat('a', 256),
            'status' => 'draft', 'sort_by' => 'id', 'sort_direction' => 'recent',
        ] as $key => $value) {
            $this->getJson(route('products.list', array_replace($filters, [$key => $value])))
                ->assertUnprocessable()->assertJsonValidationErrors($key);
        }

        $expired = json_decode(Crypt::decryptString($cursor), true, 32, JSON_THROW_ON_ERROR);
        $expired['expires'] = time() - 1;
        $this->getJson(route('products.list', array_replace($query, [
            'cursor' => Crypt::encryptString(json_encode($expired, JSON_THROW_ON_ERROR)),
        ])))->assertUnprocessable()->assertJsonValidationErrors('cursor');

        $other = $this->actor->replicate();
        $other->forceFill(['name' => 'Another catalog administrator', 'email' => 'another-catalog-admin@example.test',
            'document_number' => '90000002', 'remember_token' => null])->save();
        $this->actingAs($other);
        $this->getJson(route('products.list', $query))->assertUnprocessable()->assertJsonValidationErrors('cursor');

        $this->actor->increment('session_version');
        $this->actingAs($this->actor->refresh());
        $this->getJson(route('products.list', $query))->assertUnprocessable()->assertJsonValidationErrors('cursor');
        $this->getJson(route('products.list', $filters))->assertOk()->assertJsonCount(10, 'data');
    }

    private function filters(string $resource): array {
        return ['filter_by' => 'name', 'word' => 'Filtro '.$resource];
    }

    private function expected(string $resource, ?string $status, string $direction): array {
        $records = array_values(array_filter($this->fixtures[$resource], fn($record) => $status === null || $record['status'] === $status));
        usort($records, fn($left, $right) => ($resource === 'recipes' ? $left['id'] <=> $right['id'] : [$left['name'], $left['id']] <=> [$right['name'], $right['id']]) * ($direction === 'asc' ? 1 : -1));
        return array_column($records, 'id');
    }

    public function test_status_intersects_search_before_order_and_pagination_for_all_six_lists(): void {
        foreach(self::RESOURCES as $resource) foreach([null, 'active', 'inactive'] as $status) foreach(['asc', 'desc'] as $direction) {
            $filters = [...$this->filters($resource), 'status' => $status, 'sort_direction' => $direction, 'per_page' => 1];
            $expected = $this->expected($resource, $status, $direction);
            $page = $this->getJson(route("{$resource}.list", $filters))->assertOk()
                ->assertJsonPath('total', count($expected))->assertJsonCount(1, 'data');
            $this->assertSame($expected[0], $page->json('data.0.id'), $resource);
            $next = $page->json('next_page_url');
            parse_str((string) parse_url($next, PHP_URL_QUERY), $query);
            $this->assertSame($direction, $query['sort_direction']);
            $this->assertSame($filters['word'], $query['word']);
            if($status !== null) $this->assertSame($status, $query['status']);
            $this->getJson($next)->assertOk()->assertJsonPath('data.0.id', $expected[1])->assertJsonPath('total', count($expected));
        }
        foreach(self::RESOURCES as $resource) {
            $activeId = $this->fixtures[$resource][0]['id'];
            $inactiveId = $this->fixtures[$resource][1]['id'];
            foreach(['active' => $activeId, 'inactive' => $inactiveId] as $status => $id) {
                $this->getJson(route("{$resource}.list", ['filter_by' => 'all', 'word' => 'OR-STATUS-'.$resource, 'status' => $status]))
                    ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $id);
            }
        }
    }

    public function test_exports_select_every_matching_record_with_the_same_status_search_and_order_as_the_list(): void {
        $prefixes = ['products' => 'productos', 'services' => 'servicios', 'subscriptions' => 'membresias', 'categories' => 'categorias', 'brands' => 'marcas'];
        $this->freezeTime();
        foreach($prefixes as $resource => $prefix) foreach(['active', 'inactive'] as $status) foreach(['asc', 'desc'] as $direction) {
            Excel::fake();
            $filters = [...$this->filters($resource), 'status' => $status, 'sort_direction' => $direction, 'per_page' => 1, 'page' => 2];
            $expected = $this->expected($resource, $status, $direction);
            $listFilters = array_diff_key($filters, array_flip(['per_page', 'page'])) + ['pagination' => 'cursor'];
            $list = $this->getJson(route("{$resource}.list", $listFilters))->assertOk();
            $this->assertSame($expected, array_column($list->json('data'), 'id'));
            $this->getJson(route("{$resource}.export", $filters))->assertOk();
            Excel::assertDownloaded($prefix.'_'.now()->format('Y-m-d_His').'.xlsx', function($export) use ($expected): bool {
                $this->assertSame($expected, $export->query()->pluck('id')->all());
                return true;
            });
        }
    }

    public function test_status_validation_and_empty_status_keep_current_contracts_for_lists_and_exports(): void {
        foreach(self::RESOURCES as $resource) {
            $routes = ["{$resource}.list", ...($resource === 'recipes' ? [] : ["{$resource}.export"])];
            foreach($routes as $route) foreach(['all', 'draft', 'ACTIVE', ['active']] as $invalid) {
                $this->getJson(route($route, ['status' => $invalid]))->assertUnprocessable()->assertJsonValidationErrors('status');
            }
            foreach([[], ['status' => ''], ['status' => null]] as $status) {
                $this->getJson(route("{$resource}.list", [...$this->filters($resource), ...$status]))->assertOk()->assertJsonPath('total', 4);
            }
            $this->getJson(route("{$resource}.list", [...$this->filters($resource), 'status' => 'active', 'word' => 'No existe']))
                ->assertOk()->assertJsonPath('total', 0)->assertJsonPath('data', []);
        }
    }

    public function test_filters_pagination_and_exports_require_access_to_the_catalog_module(): void {
        $this->createCursorFixtures('products');
        $roleId = DB::table('roles')->insertGetId(['slug' => 'catalog-filter-reader', 'name' => 'Lectura catálogo', 'is_full_access' => false, 'status' => 'active']);
        foreach(self::RESOURCES as $resource) {
            DB::table('role_sub_sections')->insert(['role_id' => $roleId,
                'sub_section_id' => DB::table('sub_sections')->where('dom_route', "{$resource}.index")->value('id'),
                'status' => 'active']);
        }
        $this->actor->update(['role_id' => $roleId]);
        RolePermissionService::clearRoleCache($roleId);
        foreach(self::RESOURCES as $resource) {
            $this->getJson(route("{$resource}.list", ['status' => 'inactive']))->assertOk();
            $this->getJson(route("{$resource}.list", ['pagination' => 'cursor', 'status' => 'inactive']))
                ->assertOk()->assertJsonPath('pagination_type', 'cursor');
            if($resource !== 'recipes') $this->get(route("{$resource}.export", ['status' => 'inactive']))->assertOk();
        }
        $filters = ['pagination' => 'cursor', 'filter_by' => 'name', 'word' => 'Cursor products', 'status' => 'inactive'];
        $next = $this->getJson(route('products.list', $filters))->assertOk()->json('next_page_url');
        $this->assertIsString($next);
        $this->getJson($next)->assertOk()->assertJsonCount(10, 'data');

        DB::table('role_sub_sections')->where('role_id', $roleId)->delete();
        RolePermissionService::clearRoleCache($roleId);
        foreach(self::RESOURCES as $resource) {
            $this->getJson(route("{$resource}.list", ['status' => 'active']))->assertForbidden();
            $this->getJson(route("{$resource}.list", ['pagination' => 'cursor', 'status' => 'active']))->assertForbidden();
            if($resource !== 'recipes') $this->getJson(route("{$resource}.export"))->assertForbidden();
        }
        $this->getJson($next)->assertForbidden();
    }
}
