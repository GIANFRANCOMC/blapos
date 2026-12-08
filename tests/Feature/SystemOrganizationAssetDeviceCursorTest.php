<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureOperationalScope, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class SystemOrganizationAssetDeviceCursorTest extends TestCase {
    use ProvisionsSystemDatabase, RefreshDatabase;

    private User $actor;
    private array $directories = [];

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('blapos_testing', DB::connection()->getDatabaseName());
        $this->assertSame('blapos_testing', DB::selectOne('select database() as current_database')->current_database);
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::where('email', 'admin@example.test')->firstOrFail();
        $this->actingAs($this->actor)->withoutVite();
        $this->withSession([])->withCookie(config('session.cookie'), session()->getId())->withCredentials();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class, EnsureOperationalScope::class]);
        $this->createDirectories();
    }

    private function createDirectories(): void {
        $branch = DB::table('branches')->first();
        $currency = DB::table('currencies')->value('id');
        $identity = DB::table('identity_document_types')->value('id');
        $serie = DB::table('series')->first();
        $customer = DB::table('customers')->value('id');
        $brand = DB::table('biometric_device_brands')->insertGetId(['slug' => 'cursor-brand', 'name' => 'Cursor brand']);
        $model = DB::table('biometric_device_models')->insertGetId(['biometric_device_brand_id' => $brand, 'slug' => 'cursor-model', 'name' => 'Cursor model']);
        $fixtures = [];
        foreach(range(1, 22) as $index) {
            $name = 'Cursor alcance Empate';
            $fixtures['users'][] = DB::table('users')->insertGetId([
                'role_id' => $this->actor->role_id, 'identity_document_type_id' => $identity,
                'document_number' => sprintf('97000%03d', $index), 'name' => $name,
                'email' => "cursor-{$index}@example.test", 'password' => $this->actor->getRawOriginal('password'),
                'status' => 'inactive',
            ]);
            $fixtures['branches'][] = DB::table('branches')->insertGetId([
                'company_id' => $branch->company_id, 'internal_code' => "CURSOR-B-{$index}", 'name' => $name, 'status' => 'inactive',
            ]);
            $fixtures['roles'][] = DB::table('roles')->insertGetId([
                'slug' => "cursor-role-{$index}", 'name' => $name, 'is_full_access' => $index % 2 === 0, 'status' => 'inactive',
            ]);
            $fixtures['assets'][] = DB::table('assets')->insertGetId(['internal_code' => "CURSOR-A-{$index}", 'name' => $name]);
            $fixtures['assets_management'][] = DB::table('branch_assets')->insertGetId([
                'branch_id' => $branch->id, 'asset_id' => end($fixtures['assets']), 'currency_id' => $currency, 'quantity' => 1,
            ]);
            $fixtures['biometric_devices'][] = DB::table('biometric_devices')->insertGetId([
                'branch_id' => $branch->id, 'biometric_device_model_id' => $model, 'name' => $name, 'ip_address' => "192.0.2.{$index}",
            ]);
            $fixtures['book_complaints'][] = DB::table('book_complaints')->insertGetId([
                'branch_id' => $branch->id, 'identity_document_type_id' => $identity, 'document_number' => '97000001',
                'name' => $name, 'type' => 'claim', 'description' => 'Consulta aislada', 'tracking_code' => "CURSOR-C-{$index}",
                'created_at' => $index <= 12 ? null : '2026-12-01 08:00:00',
            ]);
            $fixtures['user_attendances'][] = DB::table('user_attendances')->insertGetId([
                'branch_id' => $branch->id, 'user_id' => $this->actor->id, 'work_date' => '2026-12-01',
                'checked_in_at' => '2026-12-01 08:00:00', 'checked_out_at' => '2026-12-01 09:00:00', 'status' => 'finalized',
            ]);
            $fixtures['authentication'][] = DB::table('authentication_events')->insertGetId([
                'user_id' => $this->actor->id, 'event_type' => 'login', 'result' => 'success', 'occurred_at' => '2026-12-01 08:00:00',
            ]);
            $fixtures['device_events'][] = DB::table('biometric_device_events')->insertGetId([
                'biometric_device_id' => $fixtures['biometric_devices'][0], 'event_uuid' => "cursor-event-{$index}",
                'event_type' => 'attendance', 'processing_status' => 'failed', 'occurred_at' => '2026-12-01 08:00:00',
            ]);
            $sale = DB::table('sales_header')->insertGetId([
                'serie_id' => $serie->id, 'sequential' => $index, 'holder_id' => $customer, 'seller_id' => $this->actor->id,
                'currency_id' => $currency, 'issue_date' => '2026-12-01', 'total' => 1,
            ]);
            $fixtures['series_audit'][] = DB::table('series_correlative_movements')->insertGetId([
                'serie_id' => $serie->id, 'sale_header_id' => $sale, 'user_id' => $this->actor->id,
                'sequential' => $index, 'action' => 'issued', 'source' => 'sale', 'occurred_at' => '2026-12-01 08:00:00',
            ]);
        }
        foreach(['users', 'branches', 'roles', 'assets', 'biometric_devices', 'book_complaints'] as $resource) {
            $this->directories[$resource] = ['route' => "{$resource}.list", 'params' => [], 'filters' => ['filter_by' => 'name', 'word' => 'Cursor alcance'], 'prefix' => '', 'ids' => $fixtures[$resource]];
        }
        $this->directories['assets_management'] = ['route' => 'assets_management.list', 'params' => [], 'filters' => ['branch_id' => $branch->id], 'prefix' => '', 'ids' => $fixtures['assets_management']];
        $this->directories['user_attendances'] = ['route' => 'user_attendances.list', 'params' => [], 'filters' => ['branch_id' => $branch->id, 'user_id' => $this->actor->id, 'date_from' => '2026-12-01', 'status' => 'finalized'], 'prefix' => 'data.', 'ids' => $fixtures['user_attendances']];
        $this->directories['authentication'] = ['route' => 'users.authentication-events', 'params' => ['id' => $this->actor->id], 'filters' => ['event_type' => 'login', 'result' => 'success'], 'prefix' => 'data.', 'ids' => $fixtures['authentication']];
        $this->directories['device_events'] = ['route' => 'biometric_devices.events', 'params' => ['id' => $fixtures['biometric_devices'][0]], 'filters' => ['event_type' => 'attendance', 'processing_status' => 'failed'], 'prefix' => 'data.', 'ids' => $fixtures['device_events']];
        $this->directories['series_audit'] = ['route' => 'branches.series.audit', 'params' => [], 'filters' => ['branch_id' => $branch->id, 'serie_id' => $serie->id, 'source' => 'sale', 'action' => 'issued'], 'prefix' => 'data.', 'ids' => $fixtures['series_audit']];
    }

    public function test_all_eleven_routes_walk_forward_and_back_with_ties_and_preserve_legacy_pages(): void {
        DB::enableQueryLog();
        try {
            foreach($this->directories as $resource => $directory) foreach(['asc', 'desc'] as $direction) {
                ['route' => $route, 'params' => $params, 'filters' => $filters, 'prefix' => $prefix, 'ids' => $ids] = $directory;
                $expected = $direction === 'asc' ? $ids : array_reverse($ids);
                $first = $this->getJson(route($route, $params + $filters + ['pagination' => 'cursor', 'sort_direction' => $direction, 'per_page' => 1, 'page' => 9]))->assertOk();
                $first->assertJsonPath($prefix.'pagination_type', 'cursor')->assertJsonPath($prefix.'per_page', 10)->assertJsonPath($prefix.'count', 10);
                $second = $this->getJson($first->json($prefix.'next_page_url'))->assertOk();
                $third = $this->getJson($second->json($prefix.'next_page_url'))->assertOk()->assertJsonPath($prefix.'count', 2)->assertJsonPath($prefix.'next_cursor', null);
                foreach([$first, $second, $third] as $pageIndex => $page) {
                    $this->assertSame(array_slice($expected, $pageIndex * 10, 10), array_column($page->json($prefix.'data'), 'id'), "{$resource} {$direction} page {$pageIndex}");
                    $page->assertJsonMissingPath($prefix.'total')->assertJsonMissingPath($prefix.'last_page');
                    foreach($page->json($prefix.'data') as $record) $this->assertArrayNotHasKey('__cursor_asset_name', $record);
                }
                $previous = $this->getJson($third->json($prefix.'prev_page_url'))->assertOk();
                $this->assertSame($second->json($prefix.'data'), $previous->json($prefix.'data'));
                $previous = $this->getJson($previous->json($prefix.'prev_page_url'))->assertOk();
                $this->assertSame($first->json($prefix.'data'), $previous->json($prefix.'data'));
                if($resource === 'assets_management') $this->assertCount(22, $second->json('assigned_asset_ids'));
            }
            $queries = DB::getQueryLog();
        }finally { DB::disableQueryLog(); }
        foreach($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*select\s+count\s*\(/i', $query['query']);
            $this->assertDoesNotMatchRegularExpression('/\boffset\s+\d+/i', $query['query']);
            if(str_contains($query['query'], 'from `branch_assets`') && str_contains($query['query'], '__cursor_asset_name')) {
                $this->assertSame(1, substr_count($query['query'], 'as `__cursor_asset_name`'));
            }
        }
        foreach($this->directories as $directory) {
            ['route' => $route, 'params' => $params, 'filters' => $filters, 'prefix' => $prefix, 'ids' => $ids] = $directory;
            $this->getJson(route($route, $params + $filters + ['sort_direction' => 'asc', 'per_page' => 1, 'page' => 2]))
                ->assertOk()->assertJsonPath($prefix.'total', 22)->assertJsonPath($prefix.'current_page', 2)->assertJsonPath($prefix.'data.0.id', $ids[1]);
        }
        $roleIds = $this->directories['roles']['ids'];
        $fullFirst = [...array_values(array_filter($roleIds, fn($id, $index) => ($index + 1) % 2 === 0, ARRAY_FILTER_USE_BOTH)), ...array_values(array_filter($roleIds, fn($id, $index) => ($index + 1) % 2 !== 0, ARRAY_FILTER_USE_BOTH))];
        $first = $this->getJson(route('roles.list', ['pagination' => 'cursor', 'word' => 'Cursor alcance']))->assertOk();
        $second = $this->getJson($first->json('next_page_url'))->assertOk();
        $third = $this->getJson($second->json('next_page_url'))->assertOk();
        $this->assertSame($fullFirst, array_column([...$first->json('data'), ...$second->json('data'), ...$third->json('data')], 'id'));
    }

    public function test_cursors_remain_bound_to_filters_target_and_actor_and_do_not_grant_permissions(): void {
        foreach($this->directories as $directory) {
            ['route' => $route, 'params' => $params, 'filters' => $filters, 'prefix' => $prefix] = $directory;
            $first = $this->getJson(route($route, $params + $filters + ['pagination' => 'cursor', 'sort_direction' => 'asc']))->assertOk();
            $cursor = $first->json($prefix.'next_cursor');
            $this->assertIsString($cursor);
            $this->getJson(route($route, $params + $filters + ['pagination' => 'cursor', 'sort_direction' => 'desc', 'cursor' => $cursor]))->assertUnprocessable()->assertJsonValidationErrors('cursor');
            if($params) {
                $other = $route === 'users.authentication-events' ? $this->directories['users']['ids'][0] : $this->directories['biometric_devices']['ids'][1];
                $this->getJson(route($route, ['id' => $other] + $filters + ['pagination' => 'cursor', 'sort_direction' => 'asc', 'cursor' => $cursor]))->assertUnprocessable()->assertJsonValidationErrors('cursor');
            }
        }
        $role = DB::table('roles')->insertGetId(['slug' => 'cursor-no-permissions', 'name' => 'Sin permisos', 'is_full_access' => false, 'status' => 'active']);
        $this->actor->update(['role_id' => $role]);
        RolePermissionService::clearRoleCache($role);
        foreach($this->directories as $directory) {
            $this->getJson(route($directory['route'], $directory['params'] + $directory['filters'] + ['pagination' => 'cursor']))->assertForbidden();
        }
    }
}
