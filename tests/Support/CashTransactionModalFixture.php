<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\System\Finance\{CashRegister};
use App\Models\System\Organizations\{User};
use Illuminate\Support\Facades\{DB};
use RuntimeException;

/** Minimal owned tenants: open funds, no expenses, independent branch and financial grants. */
final class CashTransactionModalFixture {
    public function seed(CustomerTransferTenantFixture $fixture, bool $withClosedSession = false): array {
        if(!app()->environment('testing')) throw new RuntimeException('Transaction modal fixtures require testing.');
        $tenants = [];
        foreach(['a', 'b'] as $source) {
            $fixture->connect($source);
            $db = DB::connection();
            if($db->table('cash_sessions')->exists() || $db->table('misc_expenses')->exists()) throw new RuntimeException('A fresh empty financial lease is required.');
            $label = strtoupper($source);
            $admin = User::where('email', 'admin@example.test')->firstOrFail();
            $branch = (int) $db->table('branches')->value('id');
            $branchModule = (int) $db->table('sub_sections')->where('dom_route', 'branches.index')->value('id');
            if(!$branchModule) throw new RuntimeException('Missing branch module identity.');
            $db->table('branches')->where('id', $branch)->update(['name' => 'Sede QA '.$label]);
            $outsideBranch = (array) $db->table('branches')->where('id', $branch)->sole();
            unset($outsideBranch['id']);
            $outsideBranch['internal_code'] = 'MODAL-OUT-'.$label;
            $outsideBranch['name'] = 'Sede restringida '.$label;
            $outside = (int) $db->table('branches')->insertGetId($outsideBranch);
            $cycle = new CashRegister(['branch_id' => $branch, 'code' => 'CYCLE-'.$label, 'name' => 'Ciclo '.$label, 'is_main' => false, 'status' => 'active']);
            $cycle->id = $source === 'a' ? 2 : 20;
            $cycle->save();
            $restricted = new CashRegister(['branch_id' => $outside, 'code' => 'OUT-'.$label, 'name' => 'Caja restringida '.$label, 'is_main' => false, 'status' => 'active']);
            $restricted->id = $source === 'a' ? 3 : 30;
            $restricted->save();
            $currency = (int) $db->table('currencies')->where('code', 'PEN')->value('id');
            $method = (int) $db->table('payment_methods')->where('code', 'CASH')->value('id');
            if(!$currency || !$method) throw new RuntimeException('Missing provisioned financial references.');
            $users = [];
            $roles = [
                'operator' => [100 => ['view', 'history', 'operate'], 102 => ['view', 'create', 'export'], 103 => ['view'], 109 => ['view', 'create', 'operate']],
                'reader' => [100 => ['view', 'history'], 102 => ['view'], 109 => ['view']],
                'expenseOnly' => [109 => ['view']],
                'movementOnly' => [102 => ['view', 'create']],
                'branchManager' => [$branchModule => ['view'], 100 => ['create', 'update']],
                'branchReader' => [$branchModule => ['view'], 100 => ['view']],
                'cashManagerWithoutBranches' => [100 => ['view', 'create', 'update']],
            ];
            foreach($roles as $kind => $grants) {
                $role = (int) $db->table('roles')->insertGetId(['slug' => 'modal-'.$kind, 'name' => 'QA '.$kind, 'is_full_access' => false, 'branch_scope_mode' => 'restricted', 'cash_register_scope_mode' => $kind === 'branchManager' || $kind === 'branchReader' ? 'all' : 'restricted', 'status' => 'active']);
                foreach($grants as $module => $actions) $db->table('role_sub_sections')->insert(['role_id' => $role, 'sub_section_id' => $module, 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active']);
                $db->table('role_branches')->insert(['role_id' => $role, 'branch_id' => $branch, 'status' => 'active']);
                if(!in_array($kind, ['branchManager', 'branchReader'], true)) $db->table('role_cash_registers')->insert(['role_id' => $role, 'cash_register_id' => $cycle->id, 'status' => 'active']);
                $actor = $admin->replicate();
                $actor->role_id = $role;
                $actor->email = $kind.'@example.test';
                $actor->name = 'QA '.$kind.' '.$label;
                $actor->document_number = '980009'.str_pad((string) (count($users) + 1), 2, '0', STR_PAD_LEFT);
                $actor->password = 'password';
                $actor->save();
                $users[$kind] = ['id' => (int) $actor->id, 'email' => $actor->email, 'role_id' => $role, 'grants' => $grants];
            }
            $session = $source === 'a' ? 1 : 20;
            $db->table('cash_sessions')->insert(['id' => $session, 'branch_id' => $branch, 'cash_register_id' => $cycle->id, 'opened_by' => $users['operator']['id'], 'opened_at' => now()->startOfMinute(), 'opening_amount' => '100.00', 'status' => 'open', 'observation' => 'Owned modal QA opening '.$label]);
            $db->table('cash_movements')->insert(['branch_id' => $branch, 'cash_session_id' => $session, 'user_id' => $users['operator']['id'], 'movement_type' => 'opening', 'origin_type' => 'cash_session', 'origin_id' => $session, 'amount' => '100.00', 'occurred_at' => now()->startOfMinute(), 'status' => 'active', 'created_by' => $users['operator']['id']]);
            $restrictedSession = $source === 'a' ? 2 : 30;
            $db->table('cash_sessions')->insert(['id' => $restrictedSession, 'branch_id' => $outside, 'cash_register_id' => $restricted->id, 'opened_by' => $admin->id, 'opened_at' => now()->startOfMinute(), 'opening_amount' => '50.00', 'status' => 'open', 'observation' => 'Restricted modal QA opening '.$label]);
            $db->table('cash_movements')->insert(['branch_id' => $outside, 'cash_session_id' => $restrictedSession, 'user_id' => $admin->id, 'movement_type' => 'opening', 'origin_type' => 'cash_session', 'origin_id' => $restrictedSession, 'amount' => '50.00', 'occurred_at' => now()->startOfMinute(), 'status' => 'active', 'created_by' => $admin->id]);
            $closedSession = null;
            if($withClosedSession) {
                $closedSession = $source === 'a' ? 4 : 40;
                $db->table('cash_sessions')->insert(['id' => $closedSession, 'branch_id' => $branch, 'cash_register_id' => $cycle->id, 'opened_by' => $users['operator']['id'], 'closed_by' => $users['operator']['id'], 'opened_at' => now()->subDays(2), 'closed_at' => now()->subDay(), 'opening_amount' => '100.00', 'expected_amount' => '100.00', 'counted_amount' => '100.00', 'difference_amount' => '0.00', 'status' => 'closed']);
                foreach([['opening', '100.00'], ['closing', '0.00']] as [$type, $amount]) $db->table('cash_movements')->insert(['branch_id' => $branch, 'cash_session_id' => $closedSession, 'user_id' => $users['operator']['id'], 'movement_type' => $type, 'origin_type' => 'cash_session', 'origin_id' => $closedSession, 'amount' => $amount, 'occurred_at' => now()->subDay(), 'status' => 'active', 'created_by' => $users['operator']['id']]);
            }
            $tenants[$source] = ['slug' => $fixture->tenant($source)['slug'], 'url' => $fixture->url($source, '/cash-registers'), 'branches_url' => $fixture->url($source, '/branches'), 'admin' => ['id' => (int) $admin->id, 'email' => $admin->email], 'users' => $users, 'branch_id' => $branch, 'branch_module_id' => $branchModule, 'outside_branch_id' => $outside, 'register_id' => (int) $cycle->id, 'register_name' => $cycle->name, 'cash_session_id' => $session, 'outside_register_id' => (int) $restricted->id, 'outside_session_id' => $restrictedSession, 'closed_session_id' => $closedSession, 'currency_id' => $currency, 'payment_method_id' => $method, 'ui' => ['linked_concept' => 'MODAL-LINKED-'.$label, 'linked_amount' => '12.50', 'unlinked_concept' => 'MODAL-UNLINKED-'.$label, 'unlinked_amount' => '7.50', 'register_code' => 'MODAL-NEW-A', 'register_name' => 'Caja adicional A', 'register_updated_code' => 'MODAL-EDIT-A', 'register_updated_name' => 'Caja adicional editada A']];
        }

        return $tenants;
    }
}
