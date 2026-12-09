<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Roles\{RoleConfigService};
use App\Services\System\Organizations\Users\{UserConfigService};
use App\Services\System\Organizations\{AccessScopeService};
use Illuminate\Support\Facades\{DB};
use ReflectionMethod;
use Tests\Support\{CashTransactionModalFixture, CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

final class CashTransactionModalTenantTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private ?string $loggedSource = null;
    private array $refs = [];

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('blapos_testing', config('database.connections.mysql.database'));
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        $this->refs = (new CashTransactionModalFixture)->seed($this->fixture, true);
    }

    protected function tearDown(): void {
        try {
            $this->fixture?->destroy();
        }
        finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_branch_register_management_keeps_path_authority_permissions_and_tenant_boundaries_without_financial_effects(): void {
        foreach(['a', 'b'] as $source) {
            $this->login($source, 'branchManager');
            $refs = $this->refs[$source];
            $path = '/branches/'.$refs['branch_id'].'/cash-registers';
            $before = $this->financialSnapshot();
            $list = $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('bool', true)->assertJsonPath('data.actions', ['create' => true, 'update' => true]);
            $this->assertSame('Sede QA '.strtoupper($source), $list->json('data.branch.name'));
            foreach($list->json('data.records') as $row) foreach(['current_amount', 'expected_amount', 'open_session', 'created_at', 'created_by'] as $key) $this->assertArrayNotHasKey($key, $row);
            $this->assertContains($refs['register_id'], array_map('intval', array_column($list->json('data.records'), 'id')));
            $this->getJson($this->url($source, '/branches/'.$refs['outside_branch_id'].'/cash-registers'))->assertNotFound();
            $payload = ['name' => 'Sucursal caja '.strtoupper($source), 'code' => 'QA-BRANCH-'.$source, 'is_main' => false, 'status' => 'active'];
            $legacy = $this->postJson($this->url($source, '/cash-registers'), $payload + ['branch_id' => $refs['branch_id']]);
            $this->assertContains($legacy->status(), [404, 405], 'Cash register creation belongs only to Branches.');
            $beforeRegisters = DB::table('cash_registers')->count();
            foreach(['branch_id' => $refs['branch_id'], 'register_id' => $refs['outside_register_id'], 'tenant_id' => 'another-tenant', 'company_id' => 1] as $field => $value) $this->postJson($this->url($source, $path), $payload + [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->postJson($this->url($source, $path), $payload + ['branch_id' => $refs['outside_branch_id']])->assertForbidden();
            $this->assertSame($beforeRegisters, DB::table('cash_registers')->count());
            $this->configurationRegisters($source);
            $otherSource = $source === 'a' ? 'b' : 'a';
            $otherScope = $this->scopeState($otherSource);
            $warmScope = $this->scopeState($source);
            $created = $this->postJson($this->url($source, $path), $payload)->assertCreated()->assertJsonPath('bool', true)->assertJsonPath('data.visible_in_scope', true);
            $register = (int) $created->json('data.id');
            $this->assertGreaterThan(0, $register);
            $fresh = $this->getJson($this->url($source, $path))->assertOk();
            $this->assertContains($register, array_map('intval', array_column($fresh->json('data.records'), 'id')));
            $freshScope = $this->scopeState($source);
            $this->assertNotSame($warmScope['key'], $freshScope['key']);
            $this->assertContains($register, $freshScope['ids']);
            $this->assertSame($otherScope, $this->scopeState($otherSource), 'Creating a box must not invalidate another tenant scope or revision.');
            $this->fixture->connect($source);
            $stored = DB::table('cash_registers')->where('id', $register)->sole();
            $this->assertSame($refs['branch_id'], (int) $stored->branch_id);
            $this->assertSame($refs['users']['branchManager']['id'], (int) $stored->created_by);
            $this->assertFalse((bool) $stored->is_main);
            $this->assertConfigurationRegister($source, $register, $payload['name']);
            $updated = ['name' => 'Caja editada '.strtoupper($source), 'code' => 'QA-UPDATED-'.$source, 'is_main' => false, 'status' => 'active'];
            $this->patchJson($this->url($source, $path.'/'.$register), $updated)->assertOk()->assertJsonPath('bool', true);
            $stored = DB::table('cash_registers')->where('id', $register)->sole();
            $this->assertSame($updated['name'], $stored->name);
            $this->assertSame($updated['code'], $stored->code);
            $this->assertConfigurationRegister($source, $register, $updated['name']);
            $this->assertSame($refs['branch_id'], (int) $stored->branch_id);
            $this->assertSame($refs['users']['branchManager']['id'], (int) $stored->updated_by);
            $this->patchJson($this->url($source, $path.'/'.$refs['outside_register_id']), $updated)->assertNotFound();
            $foreign = $this->refs[$source === 'a' ? 'b' : 'a']['register_id'];
            $this->patchJson($this->url($source, $path.'/'.$foreign), $updated)->assertNotFound();
            $this->postJson($this->url($source, $path), $updated)->assertUnprocessable()->assertJsonValidationErrors('code');
            $this->patchJson($this->url($source, $path.'/'.$register), array_replace($updated, ['status' => 'inactive']))->assertOk();
            $this->assertConfigurationRegister($source, $register, null);
            $this->assertSame($before, $this->financialSnapshot());

            $this->login($source, 'branchReader');
            $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('data.actions', ['create' => false, 'update' => false]);
            $this->postJson($this->url($source, $path), $payload)->assertForbidden();
            $this->patchJson($this->url($source, $path.'/'.$register), $updated)->assertForbidden();
            $this->login($source, 'cashManagerWithoutBranches');
            $this->getJson($this->url($source, $path))->assertForbidden();
            $this->postJson($this->url($source, $path), $payload)->assertForbidden();
            $this->patchJson($this->url($source, $path.'/'.$register), $updated)->assertForbidden();
            $this->assertSame($before, $this->financialSnapshot());
        }
    }

    public function test_global_and_scoped_transaction_validation_rejects_closed_foreign_and_read_only_submissions_without_writes(): void {
        foreach(['a', 'b'] as $source) {
            $this->login($source, 'operator');
            $refs = $this->refs[$source];
            $global = '/cash-registers/movements/expenses';
            $scoped = '/cash-registers/'.$refs['register_id'].'/movements/expenses';
            $before = $this->financialSnapshot();
            $params = $this->getJson($this->url($source, $global.'/init-params'))->assertOk();
            $this->assertSame([$refs['cash_session_id']], array_map('intval', array_column($params->json('data.cashSessions'), 'id')));
            $this->assertSame($refs['register_name'], $params->json('data.cashSessions.0.register.name'));
            $this->getJson($this->url($source, $scoped.'/init-params'))->assertOk()->assertJsonPath('data.openSession.id', $refs['cash_session_id']);
            $expense = ['concept' => 'VALIDATION-ONLY', 'expense_date' => now()->toDateString(), 'amount' => '12.50', 'currency_id' => $refs['currency_id'], 'payment_method_id' => $refs['payment_method_id']];
            $this->postJson($this->url($source, $global), [])->assertUnprocessable()->assertJsonValidationErrors(['cash_source', 'concept', 'amount', 'currency_id', 'expense_date']);
            $this->postJson($this->url($source, $global), $expense + ['cash_source' => 'unlinked', 'cash_session_id' => $refs['cash_session_id']])->assertUnprocessable()->assertJsonValidationErrors('cash_session_id');
            $this->postJson($this->url($source, $scoped), $expense + ['cash_session_id' => $refs['cash_session_id'], 'cash_source' => 'unlinked'])->assertUnprocessable()->assertJsonValidationErrors('cash_source');
            $this->postJson($this->url($source, $global), $expense + ['cash_source' => 'register', 'cash_session_id' => $refs['outside_session_id']])->assertForbidden();
            $this->postJson($this->url($source, $global), $expense + ['cash_source' => 'register', 'cash_session_id' => $refs['closed_session_id']])->assertUnprocessable();
            $this->postJson($this->url($source, $scoped), $expense + ['cash_session_id' => $refs['closed_session_id']])->assertUnprocessable();
            $this->postJson($this->url($source, $scoped), $expense + ['cash_session_id' => $refs['outside_session_id']])->assertForbidden();
            $foreign = $this->refs[$source === 'a' ? 'b' : 'a']['cash_session_id'];
            $this->postJson($this->url($source, $global), $expense + ['cash_source' => 'register', 'cash_session_id' => $foreign])->assertForbidden();
            $movement = ['cash_session_id' => $refs['cash_session_id'], 'movement_type' => 'income', 'amount' => '12.5011'];
            $this->postJson($this->url($source, '/cash-registers/movements'), $movement)->assertUnprocessable()->assertJsonValidationErrors('amount');
            $this->postJson($this->url($source, '/cash-registers/'.$refs['register_id'].'/movements'), $movement)->assertUnprocessable()->assertJsonValidationErrors('amount');
            $this->getJson($this->url($source, '/branches/'.$refs['branch_id'].'/cash-registers'))->assertForbidden();
            $this->assertSame($before, $this->financialSnapshot());
            $this->login($source, 'reader');
            foreach([$global, $scoped, '/cash-registers/movements', '/cash-registers/'.$refs['register_id'].'/movements'] as $path) $this->postJson($this->url($source, $path), [])->assertForbidden();
            $this->patchJson($this->url($source, $global.'/999/cancel'), [])->assertForbidden();
            $this->assertSame($before, $this->financialSnapshot());
        }
    }

    private function login(string $source, string $actor): void {
        if($this->loggedSource !== null) {
            auth('web')->forgetUser();
            $this->post($this->fixture->url($this->loggedSource, '/logout'))->assertRedirect();
        }
        auth('web')->forgetUser();
        $this->post($this->fixture->url($source, '/login'), ['email' => $actor.'@example.test', 'password' => 'password'])->assertRedirect();
        $this->loggedSource = $source;
    }

    private function url(string $source, string $path): string {
        auth('web')->forgetUser();

        return $this->fixture->url($source, $path);
    }

    private function configurationRegisters(string $source): array {
        $this->fixture->connect($source);
        $id = $this->refs[$source]['admin']['id'];
        $role = RoleConfigService::getInitParams('main', $id)->config->cashRegisters;
        $user = UserConfigService::getInitParams('main', $id)->config->cashRegisters->records;

        return ['roles' => json_decode(json_encode($role, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR), 'users' => json_decode(json_encode($user, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR)];
    }

    private function assertConfigurationRegister(string $source, int $id, ?string $name): void {
        foreach($this->configurationRegisters($source) as $catalog => $rows) {
            $record = collect($rows)->firstWhere('id', $id);
            if($name === null) $this->assertNull($record, $catalog.' must remove an inactive register from fresh references.');
            else {
                $this->assertIsArray($record);
                $this->assertSame($name, $record['name'], $catalog.' must invalidate a warm register catalog after commit.');
            }
        }
    }

    private function scopeState(string $source): array {
        $this->fixture->connect($source);
        $id = $this->refs[$source]['users']['branchManager']['id'];
        $actor = User::findOrFail($id);
        $ids = AccessScopeService::allowedIds($actor, AccessScopeService::CASH_REGISTER);
        $key = (new ReflectionMethod(AccessScopeService::class, 'cacheKey'))->invoke(null, $id);

        return ['ids' => $ids, 'key' => $key];
    }

    private function financialSnapshot(): array {
        $snapshot = [];
        foreach(['cash_sessions', 'cash_movements', 'misc_expenses', 'cash_session_payments', 'cash_session_inventory_counts'] as $table) $snapshot[$table] = DB::table($table)->orderBy('id')->get()->toJson();

        return $snapshot;
    }
}
