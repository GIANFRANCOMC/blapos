<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\System\Organizations\{User};
use Illuminate\Support\Facades\{DB};
use RuntimeException;

/** Synthetic operational ledger and expense permissions, confined to a new owned lease. */
final class CashExpenseIntegrationFixture {
    public function seed(CustomerTransferTenantFixture $fixture, bool $seedOpenTurn = false): array {
        if(!app()->environment('testing')) throw new RuntimeException('Expense integration data require testing.');
        $tenants = (new CashRegisterDetailFixture)->seed($fixture);
        foreach(['a', 'b'] as $source) {
            $fixture->connect($source);
            $db = DB::connection();
            $refs = &$tenants[$source];
            $admin = User::findOrFail($refs['admin']['id']);
            foreach(['expenseManager' => [109 => ['view', 'create', 'operate']], 'movementManager' => [102 => ['view', 'create', 'export']]] as $kind => $grants) {
                $role = (int) $db->table('roles')->insertGetId(['slug' => 'expense-integration-'.$kind, 'name' => 'QA '.$kind, 'is_full_access' => false, 'branch_scope_mode' => 'restricted', 'cash_register_scope_mode' => 'restricted', 'status' => 'active']);
                foreach($grants as $module => $actions) $db->table('role_sub_sections')->insert(['role_id' => $role, 'sub_section_id' => $module, 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active']);
                $db->table('role_branches')->insert(['role_id' => $role, 'branch_id' => $refs['branch_id'], 'status' => 'active']);
                foreach([$refs['history_register_id'], $refs['cycle_register_id']] as $register) $db->table('role_cash_registers')->insert(['role_id' => $role, 'cash_register_id' => $register, 'status' => 'active']);
                $actor = $admin->replicate();
                $actor->role_id = $role;
                $actor->email = $kind.'@example.test';
                $actor->document_number = $kind === 'expenseManager' ? '99000801' : '99000802';
                $actor->name = 'QA '.$kind.' '.strtoupper($source);
                $actor->password = 'password';
                $actor->save();
                $refs['users'][$kind] = ['id' => (int) $actor->id, 'email' => $actor->email, 'role_id' => $role, 'grants' => $grants, 'branch_ids' => [$refs['branch_id']], 'cash_register_ids' => [$refs['history_register_id'], $refs['cycle_register_id']]];
            }
            $outside = (int) $db->table('misc_expenses')->insertGetId(['branch_id' => $refs['restricted_branch_id'], 'cash_session_id' => null, 'payment_method_id' => $refs['payment_method_id'], 'currency_id' => $refs['currency_id'], 'expense_date' => now()->subDays(2)->toDateString(), 'reference' => 'HIST-QA OUTSIDE '.strtoupper($source), 'concept' => 'HIST-QA gasto sin caja de sucursal ajena '.strtoupper($source), 'amount' => '13.00', 'status' => 'active', 'created_by' => $admin->id, 'created_at' => now()->subDays(2)]);
            $canceled = (int) $db->table('misc_expenses')->insertGetId(['branch_id' => $refs['branch_id'], 'cash_session_id' => null, 'payment_method_id' => $refs['payment_method_id'], 'currency_id' => $refs['currency_id'], 'expense_date' => now()->subDays(2)->toDateString(), 'reference' => 'VOID-QA GLOBAL '.strtoupper($source), 'concept' => 'VOID-QA gasto sin caja anulado '.strtoupper($source), 'amount' => '3.00', 'status' => 'canceled', 'created_by' => $admin->id, 'created_at' => now()->subDays(2), 'canceled_by' => $admin->id, 'canceled_at' => now()->subDay()]);
            $refs['outside_global_expense_id'] = $outside;
            $refs['canceled_global_expense_id'] = $canceled;
            $refs['global_active_matching_expense_ids'] = [...$refs['expense_ids'], $refs['global_expense_id']];
            rsort($refs['global_active_matching_expense_ids']);
            $refs['filter_day'] = now()->subDays(2)->toDateString();
            $refs['cycle_day'] = now()->toDateString();
            $refs['expected_cycle'] = ['opening' => '100.00', 'income' => '25.75', 'manual_expense' => '10.25', 'linked_expense' => '12.50', 'outside_cash_expense' => '9.00', 'before_cancel' => '103.00', 'after_cancel' => '115.50', 'counted' => '115.50', 'difference' => '0.00'];
            if($seedOpenTurn) {
                // Browser QA only inspects editors; this opening belongs to its sealed baseline.
                $session = (int) $db->table('cash_sessions')->insertGetId(['branch_id' => $refs['branch_id'], 'cash_register_id' => $refs['cycle_register_id'], 'opened_by' => $refs['users']['operator']['id'], 'opened_at' => now(), 'opening_amount' => '100.00', 'status' => 'open', 'observation' => 'Read-only browser fixture opening']);
                $db->table('cash_movements')->insert(['branch_id' => $refs['branch_id'], 'cash_session_id' => $session, 'user_id' => $refs['users']['operator']['id'], 'movement_type' => 'opening', 'origin_type' => 'cash_session', 'origin_id' => $session, 'amount' => '100.00', 'occurred_at' => now(), 'status' => 'active']);
                $refs['browser_open_session_id'] = $session;
            }
            unset($refs);
        }

        return $tenants;
    }
}
