<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Customers\{Customer};
use App\Models\System\Organizations\{Role, User};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CustomerHistoryDirectoryAccessTest extends TestCase {
    use ProvisionsSystemDatabase;
    use RefreshDatabase;

    private User $actor;
    private int $module;
    private int $roleId;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('blapos_testing', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $this->module = (int) DB::table('sub_sections')->where('dom_route', 'customers.index')->value('id');
        $this->actingAs($this->actor);
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class]);
        $role = Role::query()->findOrFail($this->actor->role_id)->replicate();
        $role->name = 'History directory access';
        $role->is_full_access = false;
        $role->save();
        $this->roleId = (int) $role->id;
        DB::table('users')->where('id', $this->actor->id)->update(['role_id' => $this->roleId]);
        $this->actor->refresh();
        $this->actingAs($this->actor);
        $this->grant(['history']);
    }

    public function test_history_only_opens_the_minimal_cursor_directory_without_customer_crud_or_contacts(): void {
        $type = (int) DB::table('identity_document_types')->where('code', 'dni')->value('id');
        for($number = 0; $number < 21; $number++) Customer::query()->create([
            'identity_document_type_id' => $type, 'document_number' => str_pad((string) (7800000 + $number), 8, '0', STR_PAD_LEFT),
            'name' => 'Directory History '.str_pad((string) $number, 2, '0', STR_PAD_LEFT),
            'email' => 'private-history-'.$number.'@example.test', 'phone_number' => '900001111',
            'medical_notes' => 'Never transport in the directory', 'status' => 'active', 'created_by' => $this->actor->id,
        ]);
        $this->get('/customers')->assertOk();
        $params = $this->getJson('/customers/init-params')->assertOk();
        $params->assertJsonPath('config.actions.history', true)->assertJsonPath('config.actions.view', false);
        foreach(['create', 'update', 'import', 'export', 'registerBiometricFingerprint'] as $action) $params->assertJsonPath('config.actions.'.$action, false);
        $first = $this->getJson('/customers/list?pagination=cursor&filter_by=name&word=Directory%20History')->assertOk()->assertJsonCount(10, 'data');
        foreach(['email', 'phone_number', 'medical_notes', 'emergency_contact_name', 'gender', 'birthdate', 'created_by'] as $field) $first->assertJsonMissingPath('data.0.'.$field);
        $this->assertSame(['id', 'code', 'name'], array_keys($first->json('data.0.identity_document_type')));
        $second = $this->getJson($first->json('next_page_url'))->assertOk();
        $this->assertSame($first->json('data'), $this->getJson($second->json('prev_page_url'))->assertOk()->json('data'));
        $id = $first->json('data.0.id');
        $this->getJson('/customers/'.$id.'/history')->assertOk();
        $this->getJson('/customers/'.$id)->assertForbidden();
        $this->postJson('/customers', [])->assertForbidden();
        $this->patchJson('/customers/'.$id, [])->assertForbidden();
        $this->postJson('/customers/import', [])->assertForbidden();
        $this->postJson('/customers/exports', [])->assertForbidden();
        $this->getJson('/customers/list?filter_by=email&word=private')->assertUnprocessable();
        $this->getJson('/customers/list?pagination=page')->assertUnprocessable();
        $this->getJson('/customers/list?per_page=50')->assertUnprocessable();
        $this->getJson('/customers/list?pagination=cursor&filter_by=all&word=private-history-0%40example.test')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/customers/list?pagination=cursor&filter_by=all&word=Directory%20History')->assertOk()->assertJsonCount(10, 'data');
    }

    public function test_a_directory_cursor_is_rejected_when_contact_visibility_changes(): void {
        $type = (int) DB::table('identity_document_types')->where('code', 'dni')->value('id');
        for($number = 0; $number < 12; $number++) Customer::query()->create(['identity_document_type_id' => $type, 'document_number' => (string) (79000000 + $number), 'name' => 'Visibility '.$number, 'email' => 'visibility@example.test', 'status' => 'active']);
        $this->grant(['view', 'history']);
        $full = $this->getJson('/customers/list?pagination=cursor&filter_by=name&word=Visibility')->assertOk();
        $full->assertJsonPath('data.0.email', 'visibility@example.test');
        $this->grant(['history']);
        $this->getJson($full->json('next_page_url'))->assertUnprocessable();
        $minimal = $this->getJson('/customers/list?pagination=cursor&filter_by=name&word=Visibility')->assertOk();
        $minimal->assertJsonMissingPath('data.0.email');
        $this->grant(['view']);
        $this->getJson($minimal->json('next_page_url'))->assertUnprocessable();
        $this->getJson('/customers/'.$full->json('data.0.id').'/history')->assertForbidden();
    }

    public function test_sales_history_access_is_refreshed_outside_the_cached_sales_configuration(): void {
        $salesModule = (int) DB::table('sub_sections')->where('dom_route', 'sales.create')->value('id');
        $this->assertGreaterThan(0, $salesModule);
        DB::table('role_sub_sections')->insert(['role_id' => $this->roleId, 'sub_section_id' => $salesModule, 'actions' => '["view","create"]', 'status' => 'active', 'created_at' => now()]);
        $this->grant(['view']);
        $this->getJson('/sales/init-params?page=main')->assertOk()->assertJsonPath('config.customerHistory.allowed', false);
        $this->grant(['view', 'history']);
        $this->getJson('/sales/init-params?page=main')->assertOk()->assertJsonPath('config.customerHistory.allowed', true);
        $this->grant(['view']);
        $this->getJson('/sales/init-params?page=main')->assertOk()->assertJsonPath('config.customerHistory.allowed', false);
    }

    private function grant(array $actions): void {
        DB::table('role_sub_sections')->updateOrInsert(['role_id' => $this->roleId, 'sub_section_id' => $this->module], ['actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active', 'created_at' => now()]);
        RolePermissionService::clearRoleCache($this->roleId);
        CompanySectionService::clearTenantCache();
    }
}
