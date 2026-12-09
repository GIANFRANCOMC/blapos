<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\System\Finance\{CashRegister};
use App\Models\System\Organizations\{User};
use Illuminate\Support\Facades\{DB};
use RuntimeException;

/** Small deterministic synthetic data for real-kernel and browser register-detail checks. */
final class CashRegisterDetailFixture {
    public function seed(CustomerTransferTenantFixture $fixture): array {
        if(!app()->environment('testing'))throw new RuntimeException('Synthetic cash detail data require testing.');
        $tenants = [];
        foreach(['a', 'b']as$source) {
            $fixture->connect($source);
            $db = DB::connection();
            $label = strtoupper($source);
            if($db->table('cash_sessions')->exists() || $db->table('misc_expenses')->exists())throw new RuntimeException('Only a new empty leased tenant may be seeded.');
            $admin = User::where('email', 'admin@example.test')->firstOrFail();
            $admin->update(['name' => 'Detail admin '.$label]);
            $branch = (int) $db->table('branches')->value('id');
            $history = (int) $db->table('cash_registers')->where('is_main', true)->value('id');
            $db->table('cash_registers')->where('id', $history)->update(['name' => 'Historial '.$label, 'code' => 'HIST-'.$label]);
            $cycle = CashRegister::create(['branch_id' => $branch, 'code' => 'CYCLE-'.$label, 'name' => 'Ciclo financiero '.$label, 'is_main' => false, 'status' => 'active']);
            $outsider = CashRegister::create(['branch_id' => $branch, 'code' => 'OTHER-'.$label, 'name' => 'Otra caja '.$label, 'is_main' => false, 'status' => 'active']);
            $branchRow = (array) $db->table('branches')->where('id', $branch)->sole();
            unset($branchRow['id']);
            $branchRow['name'] = 'Sucursal restringida '.$label;
            $branchRow['internal_code'] = 'RESTRICT-'.$label;
            $outsideBranch = (int) $db->table('branches')->insertGetId($branchRow);
            $restricted = CashRegister::create(['branch_id' => $outsideBranch, 'code' => 'RESTRICT-'.$label, 'name' => 'Caja restringida '.$label, 'is_main' => false, 'status' => 'active']);
            $currency = (int) $db->table('currencies')->where('code', 'PEN')->value('id');
            $method = (int) $db->table('payment_methods')->where('code', 'CASH')->value('id');
            if(!$currency || !$method || !$history)throw new RuntimeException('Missing provisioned cash catalogs.');
            $actors = [];
            foreach(['operator' => [100 => ['view', 'history', 'operate'], 102 => ['view', 'create', 'export'], 103 => ['view'], 109 => ['view', 'create', 'operate']], 'historyOnly' => [100 => ['history']], 'movementOnly' => [102 => ['view']], 'expenseOnly' => [109 => ['view']], 'viewer' => [100 => ['view']], 'summaryOnly' => [103 => ['view']]]as$kind => $grants) {
                $role = (int) $db->table('roles')->insertGetId(['slug' => 'detail-'.$kind, 'name' => 'QA '.$kind, 'is_full_access' => false, 'branch_scope_mode' => 'restricted', 'cash_register_scope_mode' => 'restricted', 'status' => 'active']);
                foreach($grants as$module => $actions)$db->table('role_sub_sections')->insert(['role_id' => $role, 'sub_section_id' => $module, 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active']);
                $db->table('role_branches')->insert(['role_id' => $role, 'branch_id' => $branch, 'status' => 'active']);
                foreach([$history, (int) $cycle->id]as$register)$db->table('role_cash_registers')->insert(['role_id' => $role, 'cash_register_id' => $register, 'status' => 'active']);
                $actor = $admin->replicate();
                $actor->role_id = $role;
                $actor->email = $kind.'@example.test';
                $actor->document_number = '900008'.str_pad((string) (count($actors) + 1), 2, '0', STR_PAD_LEFT);
                $actor->name = 'QA '.$kind.' '.$label;
                $actor->password = 'password';
                $actor->save();
                $actors[$kind] = ['id' => (int) $actor->id, 'email' => $actor->email, 'role_id' => $role, 'grants' => $grants, 'branch_ids' => [$branch], 'cash_register_ids' => [$history, (int) $cycle->id]];
            }
            // Deliberately preserve saved references to the now-internal modules: navigation must hide them, not revive their links.
            foreach($actors as $actor) $db->table('user_preferences')->updateOrInsert(['user_id' => $actor['id'], 'slug' => 'config_companies_sub_sections'], ['value' => json_encode(['show_actions' => true, 'show_only_favorites' => false, 'show_descriptions' => true, 'sub_sections' => array_map(static fn($id) => ['sub_section_id' => $id, 'visible_in_menu' => true, 'is_favorite' => true], [100, 102, 103, 109])], JSON_THROW_ON_ERROR)]);
            foreach([100 => 3, 102 => 1000, 103 => 2000, 109 => 4] as $module => $visits) $db->table('user_navigation_metrics')->insert(['user_id' => $actors['operator']['id'], 'sub_section_id' => $module, 'visit_count' => $visits]);
            $historyIds = $expenseIds = $incomeIds = [];
            foreach([[$history, $branch, 26], [(int) $outsider->id, $branch, 2], [(int) $restricted->id, $outsideBranch, 1]]as[$register,$sessionBranch,$count]) {
                for($i = 0; $i < $count; $i++) {
                    $target = $register === $history;
                    $matches = $target && $i < 23;
                    $canceled = $target && $i >= 23;
                    $when = now()->subDays($matches || !$target ? 2 : 3)->startOfDay()->addMinutes($i * 3);
                    $income = $source === 'b' && $matches && $i === 22 ? '21.00' : '20.00';
                    $expected = $canceled ? '115.00' : ($income === '21.00' ? '110.00' : '109.00');
                    $cashCounted = $canceled ? '15.00' : ($income === '21.00' ? '10.00' : '9.00');
                    $note = ($matches ? 'HIST-QA' : 'OTRA-QA').' '.$label.' '.($i + 1);
                    $session = (int) $db->table('cash_sessions')->insertGetId(['branch_id' => $sessionBranch, 'cash_register_id' => $register, 'opened_by' => $admin->id, 'closed_by' => $admin->id, 'opened_at' => $when, 'closed_at' => $when->copy()->addMinutes(2), 'opening_amount' => '100.00', 'expected_amount' => $expected, 'counted_amount' => $expected, 'difference_amount' => '0.00', 'status' => 'closed', 'observation' => $note]);
                    $expense = (int) $db->table('misc_expenses')->insertGetId(['branch_id' => $sessionBranch, 'cash_session_id' => $session, 'payment_method_id' => $method, 'currency_id' => $currency, 'responsible_user_id' => $admin->id, 'expense_date' => $when->toDateString(), 'reference' => $note, 'concept' => $note.' gasto operativo', 'amount' => '6.00', 'status' => $canceled ? 'canceled' : 'active', 'created_by' => $admin->id, 'created_at' => $when, 'canceled_by' => $canceled ? $admin->id : null, 'canceled_at' => $canceled ? $when->copy()->addMinute() : null]);
                    foreach([['opening', 'cash_session', $session, null, '100.00', 'active'], ['income', 'cash_manual', null, $method, $income, 'active'], ['expense', 'cash_manual', null, $method, '-5.00', 'active'], ['expense', 'misc_expense', $expense, $method, '-6.00', $canceled ? 'canceled' : 'active'], ['closing', 'cash_session', $session, null, '0.00', 'active']]as[$type,$origin,$originId,$payment,$amount,$status]) {
                        $movement = (int) $db->table('cash_movements')->insertGetId(['branch_id' => $sessionBranch, 'cash_session_id' => $session, 'user_id' => $admin->id, 'payment_method_id' => $payment, 'movement_type' => $type, 'origin_type' => $origin, 'origin_id' => $originId, 'amount' => $amount, 'reference' => $note, 'note' => $note, 'occurred_at' => $when, 'status' => $status]);
                        if($matches && $type === 'income')$incomeIds[] = $movement;
                    }
                    foreach([[null, 'Sin método', '100.00'], [$method, 'Efectivo', $cashCounted]]as[$payment,$name,$amount])$db->table('cash_session_payments')->insert(['cash_session_id' => $session, 'payment_method_id' => $payment, 'payment_method_name' => $name, 'expected_amount' => $amount, 'counted_amount' => $amount, 'difference_amount' => '0.00', 'status' => 'active', 'created_by' => $admin->id, 'created_at' => $when]);
                    if($matches) {
                        $historyIds[] = $session;
                        $expenseIds[] = $expense;
                    }
                }
            }
            $global = (int) $db->table('misc_expenses')->insertGetId(['branch_id' => $branch, 'cash_session_id' => null, 'payment_method_id' => $method, 'currency_id' => $currency, 'expense_date' => now()->subDays(2)->toDateString(), 'reference' => 'HIST-QA GLOBAL '.$label, 'concept' => 'HIST-QA gasto sin sesión '.$label, 'amount' => '7.00', 'status' => 'active', 'created_by' => $admin->id, 'created_at' => now()->subDays(2)]);
            $tenants[$source] = ['url' => $fixture->url($source, '/cash-registers'), 'slug' => $fixture->tenant($source)['slug'], 'admin' => ['id' => (int) $admin->id, 'email' => 'admin@example.test'], 'users' => $actors, 'branch_id' => $branch, 'restricted_branch_id' => $outsideBranch, 'history_register_id' => $history, 'cycle_register_id' => (int) $cycle->id, 'cycle_register_name' => $cycle->name, 'outsider_register_id' => (int) $outsider->id, 'restricted_register_id' => (int) $restricted->id, 'currency_id' => $currency, 'payment_method_id' => $method, 'history_ids' => $historyIds, 'expense_ids' => $expenseIds, 'income_ids' => $incomeIds, 'global_expense_id' => $global,
                'summary_expected' => ['filtered_sessions' => 23, 'filtered_opening' => '2300.00', 'filtered_expected' => $source === 'b' ? '2508.00' : '2507.00', 'filtered_cash' => $source === 'b' ? '208.00' : '207.00', 'all_sessions' => 26, 'all_opening' => '2600.00', 'all_expected' => $source === 'b' ? '2853.00' : '2852.00', 'all_cash' => $source === 'b' ? '253.00' : '252.00', 'difference' => '0.00'], 'saved_favorite_module_ids' => [100, 102, 103, 109], 'operator_initial_navigation_metrics' => [100 => 3, 102 => 1000, 103 => 2000, 109 => 4], 'artifact_paths' => []];
        }

        return $tenants;
    }
}
