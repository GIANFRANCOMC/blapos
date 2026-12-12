<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureOperationalScope, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Http\Requests\System\Validation\{SystemFormLimits};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\{AccessScopeService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Route, Schema};
use PhpOffice\PhpSpreadsheet\{IOFactory};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class SystemOrganizationDeviceCursorTest extends TestCase {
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
        $identity = DB::table('identity_document_types')->value('id');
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
            $fixtures['biometric_devices'][] = DB::table('biometric_devices')->insertGetId([
                'branch_id' => $branch->id, 'biometric_device_model_id' => $model, 'name' => $name, 'ip_address' => "192.0.2.{$index}",
            ]);
            $fixtures['book_complaints'][] = DB::table('book_complaints')->insertGetId([
                'branch_id' => $branch->id, 'identity_document_type_id' => $identity, 'document_number' => '97000001',
                'name' => $name, 'type' => 'claim', 'description' => 'Consulta aislada', 'tracking_code' => "CURSOR-C-{$index}",
                'created_at' => $index <= 12 ? null : '2026-12-01 08:00:00',
            ]);
            $fixtures['authentication'][] = DB::table('authentication_events')->insertGetId([
                'user_id' => $this->actor->id, 'event_type' => 'login', 'result' => 'success', 'occurred_at' => '2026-12-01 08:00:00',
            ]);
            $fixtures['device_events'][] = DB::table('biometric_device_events')->insertGetId([
                'biometric_device_id' => $fixtures['biometric_devices'][0], 'event_uuid' => "cursor-event-{$index}",
                'event_type' => 'attendance', 'processing_status' => 'failed', 'occurred_at' => '2026-12-01 08:00:00',
            ]);
        }
        foreach(['users', 'branches', 'roles', 'biometric_devices', 'book_complaints'] as $resource) {
            $this->directories[$resource] = ['route' => "{$resource}.list", 'params' => [], 'filters' => ['filter_by' => 'name', 'word' => 'Cursor alcance'], 'prefix' => '', 'ids' => $fixtures[$resource]];
        }
        $this->directories['authentication'] = ['route' => 'users.authentication-events', 'params' => ['id' => $this->actor->id], 'filters' => ['event_type' => 'login', 'result' => 'success'], 'prefix' => 'data.', 'ids' => $fixtures['authentication']];
        $this->directories['device_events'] = ['route' => 'biometric_devices.events', 'params' => ['id' => $fixtures['biometric_devices'][0]], 'filters' => ['event_type' => 'attendance', 'processing_status' => 'failed'], 'prefix' => 'data.', 'ids' => $fixtures['device_events']];
    }

    public function test_active_directories_walk_forward_and_back_with_ties_and_preserve_legacy_pages(): void {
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
                }
                $previous = $this->getJson($third->json($prefix.'prev_page_url'))->assertOk();
                $this->assertSame($second->json($prefix.'data'), $previous->json($prefix.'data'));
                $previous = $this->getJson($previous->json($prefix.'prev_page_url'))->assertOk();
                $this->assertSame($first->json($prefix.'data'), $previous->json($prefix.'data'));
            }
            $queries = DB::getQueryLog();
        }finally { DB::disableQueryLog(); }
        foreach($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*select\s+count\s*\(/i', $query['query']);
            $this->assertDoesNotMatchRegularExpression('/\boffset\s+\d+/i', $query['query']);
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

    public function test_directory_status_filters_bind_pagination_sort_and_the_user_export(): void {
        foreach(['users', 'branches', 'roles', 'biometric_devices'] as $resource) {
            ['route' => $route, 'ids' => $ids, 'filters' => $search] = $this->directories[$resource];
            $inactive = array_slice($ids, 0, 12);
            DB::table($resource)->whereIn('id', $ids)->update(['status' => 'active']);
            DB::table($resource)->whereIn('id', $inactive)->update(['status' => 'inactive']);
            if($resource === 'users') DB::table('users')->where('id', $ids[21])->update(['status' => 'blocked']);

            $filters = $search + ['pagination' => 'cursor', 'status' => 'inactive', 'sort_direction' => 'desc'];
            $first = $this->getJson(route($route, $filters))->assertOk()->assertJsonPath('count', 10);
            $second = $this->getJson($first->json('next_page_url'))->assertOk()->assertJsonPath('count', 2);
            $records = [...$first->json('data'), ...$second->json('data')];
            $this->assertSame(array_reverse($inactive), array_column($records, 'id'), $resource);
            $this->assertSame(['inactive'], array_values(array_unique(array_column($records, 'status'))));
            $this->getJson($second->json('prev_page_url'))->assertOk()->assertJsonPath('data.0.id', $inactive[11]);
            $this->getJson(route($route, array_replace($filters, [
                'status' => 'active', 'cursor' => $first->json('next_cursor'),
            ])))->assertUnprocessable()->assertJsonValidationErrors('cursor');
            $this->getJson(route($route, $search + ['status' => 'active']))->assertOk()
                ->assertJsonPath('total', $resource === 'users' ? 9 : 10);
            $this->getJson(route($route, $search + ['status' => 'inactive', 'sort_direction' => 'asc']))
                ->assertOk()->assertJsonPath('total', 12)->assertJsonPath('data.0.id', $inactive[0]);
            $this->getJson(route($route, $search + ['status' => 'unknown']))->assertUnprocessable()->assertJsonValidationErrors('status');
        }

        $searchLimit = (int) SystemFormLimits::bound('branchDirectoryFilters', 'word');
        $branchSearch = ['filter_by' => 'name', 'pagination' => 'cursor'];
        $this->getJson(route('branches.list', $branchSearch + ['word' => str_repeat('á', $searchLimit)]))->assertOk()->assertJsonPath('count', 0);
        $this->getJson(route('branches.list', $branchSearch + ['word' => str_repeat('á', $searchLimit + 1)]))
            ->assertUnprocessable()->assertJsonValidationErrors('word')->assertJsonPath('errors.word.0', "Usa $searchLimit caracteres o menos.");

        $this->assertFalse(Route::has('branches.series.audit'));
        $this->assertFalse(Route::has('branches.series.audit.export'));
        $this->getJson('/branches/series/audit')->assertNotFound();
        $this->getJson('/branches/series/audit/export')->assertNotFound();

        $users = $this->directories['users'];
        $this->getJson(route('users.list', $users['filters'] + ['status' => 'blocked']))->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $users['ids'][21]);

        $response = $this->get(route('users.export', $users['filters'] + ['status' => 'inactive', 'sort_direction' => 'desc', 'page' => 2]))
            ->assertOk()->assertDownload();
        $file = $response->baseResponse->getFile()->getPathname();
        $workbook = IOFactory::load($file);
        try {
            $sheet = $workbook->getActiveSheet();
            $this->assertSame('Estado', $sheet->getCell('I1')->getValue());
            $this->assertSame(13, $sheet->getHighestDataRow());
            $this->assertSame(array_map(fn($index) => [sprintf('97000%03d', $index)], range(12, 1)), $sheet->rangeToArray('C2:C13'));
            $this->assertSame(array_fill(0, 12, ['Inactivo']), $sheet->rangeToArray('I2:I13'));
        }finally {
            $workbook->disconnectWorksheets();
        }
    }

    public function test_roles_validate_scopes_and_serialize_module_access(): void {
        $this->assertFalse(Schema::hasTable('role_cash_registers'));
        $this->assertFalse(Schema::hasTable('role_warehouses'));
        $this->assertFalse(Schema::hasColumn('roles', 'cash_register_scope_mode'));
        $this->assertFalse(Schema::hasColumn('roles', 'warehouse_scope_mode'));
        $this->getJson(route('roles.initParams'))->assertOk()
            ->assertJsonMissingPath('config.actions')->assertJsonPath('config.canGrantFullAccess', true)
            ->assertJsonMissingPath('config.cashRegisters')->assertJsonMissingPath('config.warehouses')
            ->assertJsonPath('config.duplicateRoute', '/roles/__profile__/duplicate');

        $branch = DB::table('branches')->where('status', 'active')->value('id');
        $otherBranch = $this->directories['branches']['ids'][0];
        DB::table('branches')->where('id', $otherBranch)->update(['status' => 'active']);
        $cashModule = DB::table('sub_sections')->where('dom_route', 'cash_registers.index')->value('id');
        $payload = [
            'name' => '  Alcance operativo de prueba  ', 'is_full_access' => false, 'status' => 'active',
            'branch_scope_mode' => 'restricted', 'branch_ids' => [$branch], 'sub_section_ids' => [$cashModule],
        ];
        $this->postJson(route('roles.store'), array_replace($payload, ['branch_ids' => []]))
            ->assertUnprocessable()->assertJsonValidationErrors('branch_ids');
        $roleId = $this->postJson(route('roles.store'), $payload)->assertCreated()
            ->assertJsonPath('data.name', 'Alcance operativo de prueba')
            ->assertJsonPath('data.branches.0.id', $branch)
            ->assertJsonMissingPath('data.cash_registers')->assertJsonMissingPath('data.warehouses')
            ->assertJsonPath('data.sub_section_ids', [$cashModule])->json('data.id');

        $this->patchJson(route('roles.update', $roleId), array_replace($payload, [
            'branch_ids' => [$otherBranch, $otherBranch],
        ]))->assertUnprocessable()->assertJsonValidationErrors('branch_ids.1');
        $this->getJson(route('roles.show', $roleId))->assertOk()
            ->assertJsonPath('branch_scope_mode', 'restricted')->assertJsonPath('branches.0.id', $branch);

        $this->patchJson(route('roles.update', $roleId), array_replace($payload, ['branch_ids' => [$otherBranch]]))->assertOk()
            ->assertJsonPath('data.branches.0.id', $otherBranch);
        $this->postJson(route('roles.duplicate', $roleId), ['name' => 'Copia de alcance operativo'])->assertCreated()
            ->assertJsonPath('data.branch_scope_mode', 'restricted')->assertJsonPath('data.branches.0.id', $otherBranch)
            ->assertJsonPath('data.sub_section_ids', [$cashModule]);
        $this->patchJson(route('roles.update', $roleId), array_replace($payload, ['branch_scope_mode' => 'all']))->assertOk()
            ->assertJsonPath('data.branch_scope_mode', 'all')->assertJsonCount(0, 'data.branches');
        $this->getJson(route('roles.list', ['word' => str_repeat('x', 81), 'sort_direction' => 'none']))
            ->assertUnprocessable()->assertJsonValidationErrors(['word', 'sort_direction']);

        $delegate = DB::table('roles')->insertGetId([
            'slug' => 'roles-delegate', 'name' => 'Delegación de perfiles', 'status' => 'active', 'branch_scope_mode' => 'restricted',
        ]);
        DB::table('role_branches')->insert(['role_id' => $delegate, 'branch_id' => $branch]);
        foreach([$cashModule, DB::table('sub_sections')->where('dom_route', 'roles.index')->value('id')] as $module) {
            DB::table('role_sub_sections')->insert(['role_id' => $delegate, 'sub_section_id' => $module, 'status' => 'active']);
        }
        $this->actor->update(['role_id' => $delegate]);
        AccessScopeService::clearUserCache((int) $this->actor->id);
        $this->actingAs($this->actor->fresh());
        $delegated = array_replace($payload, ['name' => 'Perfil delegado']);
        $this->postJson(route('roles.store'), array_replace($delegated, ['branch_scope_mode' => 'all']))->assertForbidden();
        $this->postJson(route('roles.store'), array_replace($delegated, ['branch_ids' => [$otherBranch]]))->assertForbidden();
        $this->postJson(route('roles.store'), $delegated)->assertCreated()->assertJsonPath('data.branches.0.id', $branch);

        $viewer = DB::table('roles')->insertGetId(['slug' => 'roles-viewer', 'name' => 'Vista de perfiles', 'status' => 'active']);
        DB::table('role_sub_sections')->insert([
            'role_id' => $viewer,
            'sub_section_id' => DB::table('sub_sections')->where('dom_route', 'customers.index')->value('id'),
            'status' => 'active',
        ]);
        $this->actor->update(['role_id' => $viewer]);
        $this->actingAs($this->actor->fresh());
        $this->getJson(route('roles.initParams'))->assertForbidden();
        $this->postJson(route('roles.store'), $payload)->assertForbidden();
        $this->patchJson(route('roles.update', $roleId), $payload)->assertForbidden();
        $this->postJson(route('roles.duplicate', $roleId), ['name' => 'Copia no autorizada'])->assertForbidden();
    }

    public function test_biometric_device_aliases_validate_and_brand_or_model_filters_keep_the_status(): void {
        $branchId = DB::table('branches')->where('status', 'active')->value('id');
        $originalModelId = DB::table('biometric_device_models')->where('slug', 'cursor-model')->value('id');
        $brandId = DB::table('biometric_device_brands')->insertGetId(['slug' => 'qa-brand', 'name' => 'Fabricante Alpaca']);
        $modelId = DB::table('biometric_device_models')->insertGetId([
            'biometric_device_brand_id' => $brandId, 'slug' => 'qa-model', 'name' => 'Modelo Lince',
        ]);

        $payload = [
            'branch_id' => $branchId, 'name' => 'Terminal de validación', 'ip_address' => '198.51.100.77',
            'brand' => 'Fabricante Alpaca', 'model' => 'Modelo Lince', 'port' => null, 'status' => 'inactive',
        ];

        $this->postJson(route('biometric_devices.store'), array_replace($payload, ['brand' => 'Otra marca']))
            ->assertUnprocessable()->assertJsonValidationErrors('model');
        $this->postJson(route('biometric_devices.store'), array_replace($payload, ['name' => str_repeat('a', 51), 'ip_address' => 'ip inválida', 'port' => 65536]))
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'ip_address', 'port']);
        $this->assertDatabaseMissing('biometric_devices', ['name' => $payload['name']]);

        $created = $this->postJson(route('biometric_devices.store'), $payload)->assertOk()->assertJsonPath('bool', true);
        $deviceId = $created->json('biometric_device.id');
        $this->assertDatabaseHas('biometric_devices', ['id' => $deviceId, 'biometric_device_model_id' => $modelId, 'port' => 4370, 'status' => 'inactive']);

        $update = route('biometric_devices.update', ['id' => $deviceId]);
        $this->patchJson($update, array_replace($payload, ['model' => 'Inexistente', 'status' => 'active']))
            ->assertUnprocessable()->assertJsonValidationErrors('model');
        $this->assertDatabaseHas('biometric_devices', ['id' => $deviceId, 'biometric_device_model_id' => $modelId, 'status' => 'inactive']);

        foreach(['brand' => 'Alpaca', 'model' => 'Lince', 'all' => 'Alpaca'] as $filter => $word) {
            $query = ['pagination' => 'cursor', 'filter_by' => $filter, 'word' => $word, 'status' => 'inactive'];
            $this->getJson(route('biometric_devices.list', $query))->assertOk()
                ->assertJsonPath('count', 1)->assertJsonPath('data.0.id', $deviceId);
            $this->getJson(route('biometric_devices.list', array_replace($query, ['status' => 'active'])))
                ->assertOk()->assertJsonPath('count', 0);
        }

        $this->patchJson($update, $payload + ['biometric_device_model_id' => $originalModelId])->assertOk();
        $this->assertDatabaseHas('biometric_devices', ['id' => $deviceId, 'biometric_device_model_id' => $originalModelId]);
    }

    public function test_customer_fingerprint_registration_reserves_ids_and_rejects_duplicates(): void {
        $customerId = DB::table('customers')->insertGetId([
            'identity_document_type_id' => DB::table('identity_document_types')->value('id'),
            'document_number' => '97000100',
            'name' => 'Cliente de prueba biométrica',
        ]);
        $deviceId = $this->directories['biometric_devices']['ids'][0];
        $route = route('customers.registerBiometricFingerprint', ['id' => $customerId]);
        $payload = ['biometric_device_id' => $deviceId];

        $this->postJson($route, $payload)->assertOk()
            ->assertJsonPath('bool', true)->assertJsonPath('biometric_fingerprint.device_user_id', 1);
        $this->postJson($route, $payload + ['device_user_id' => 1])->assertUnprocessable()->assertJsonPath('bool', false);
        $this->postJson($route, $payload)->assertOk()
            ->assertJsonPath('bool', true)->assertJsonPath('biometric_fingerprint.device_user_id', 2);
        $this->assertSame([1, 2], DB::table('customer_biometric_fingerprints')
            ->where('customer_id', $customerId)->where('biometric_device_id', $deviceId)
            ->orderBy('device_user_id')->pluck('device_user_id')->all());
    }
}
