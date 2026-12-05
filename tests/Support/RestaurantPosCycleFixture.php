<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\System\Finance\{CashRegister};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use Illuminate\Support\Facades\{DB};
use RuntimeException;

/** Synthetic restaurant/stock/cash references inside a new nonce-guarded tenant lease. */
final class RestaurantPosCycleFixture {
    public function seed(CustomerTransferTenantFixture $fixture): array {
        if(!app()->environment('testing')) throw new RuntimeException('Restaurant cycle requires testing.');
        $tenants = (new BranchRestaurantLayoutFixture)->seed($fixture);
        foreach(['a', 'b'] as $source) {
            $fixture->connect($source);
            $db = DB::connection();
            if($db->table('cash_sessions')->exists() || $db->table('sales_header')->exists() || $db->table('items')->exists()) throw new RuntimeException('Fresh empty restaurant cycle lease required.');
            $refs = &$tenants[$source];
            $label = strtoupper($source);
            $admin = User::findOrFail($refs['admin']['id']);
            foreach([['cash', 'require_open_session_on_sale', true], ['inventory', 'allow_negative_stock_on_sale', false], ['subscriptions', 'send_welcome_email_on_sale', false], ['loyalty', 'enabled', false]] as [$group, $key, $value]) $db->table('company_settings')->updateOrInsert(['company_id' => $db->table('companies')->value('id'), 'group' => $group, 'key' => $key], ['value' => $value ? 'true' : 'false', 'value_type' => 'boolean', 'status' => 'active']);
            CompanySettingService::clearCache();
            $currency = (int) $db->table('currencies')->where('code', 'PEN')->value('id');
            $cash = (int) $db->table('payment_methods')->where('code', 'CASH')->value('id');
            $card = (int) $db->table('payment_methods')->where('category', 'card')->value('id');
            if(!$card) $card = (int) $db->table('payment_methods')->insertGetId(['code' => 'QA_CARD', 'name' => 'Tarjeta de prueba', 'category' => 'card', 'scope' => 'sale', 'requires_reference' => false, 'status' => 'active']);
            $cardVariant = $db->table('payment_method_variants')->where('payment_method_id', $card)->where('status', 'active')->first();
            $warehouse = (int) $db->table('warehouses')->where('branch_id', $refs['branch_id'])->value('id');
            $document = (int) $db->table('document_types')->where('code', 'BV')->value('id');
            $serie = (int) $db->table('series')->where('branch_id', $refs['branch_id'])->where('document_type_id', $document)->value('id');
            if(!$currency || !$cash || !$warehouse || !$serie) throw new RuntimeException('Missing provisioned sale references.');
            $db->table('warehouses')->where('id', $warehouse)->update(['name' => 'Almacén POS '.$label]);
            $register = CashRegister::where('branch_id', $refs['branch_id'])->where('is_main', true)->firstOrFail();
            $register->update(['name' => 'Caja POS '.$label]);
            $outsideRegister = CashRegister::create(['branch_id' => $refs['outside_branch_id'], 'code' => 'POS-OUT-'.$label, 'name' => 'Caja ajena '.$label, 'is_main' => false, 'status' => 'active']);
            $outsideWarehouse = (int) $db->table('warehouses')->insertGetId(['branch_id' => $refs['outside_branch_id'], 'name' => 'Almacén ajeno '.$label, 'status' => 'active']);

            // Scope and grants are fixture setup only, before sealing its baseline.
            $operatorRole = $refs['users']['operator']['role_id'];
            $db->table('roles')->where('id', $operatorRole)->update(['cash_register_scope_mode' => 'restricted']);
            $db->table('role_cash_registers')->insert(['role_id' => $operatorRole, 'cash_register_id' => $register->id, 'status' => 'active']);
            foreach([32 => ['operate'], 100 => ['view', 'history', 'operate'], 103 => ['view']] as $module => $actions) $db->table('role_sub_sections')->insert(['role_id' => $operatorRole, 'sub_section_id' => $module, 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active']);
            $refs['users']['operator']['grants'] += [32 => ['operate'], 100 => ['view', 'history', 'operate'], 103 => ['view']];
            foreach(['restaurantOnly' => [105 => ['view', 'operate']], 'cashierOnly' => [32 => ['operate']], 'outsideScope' => [105 => ['view', 'operate'], 32 => ['operate']]] as $kind => $grants) {
                $role = (int) $db->table('roles')->insertGetId(['slug' => 'restaurant-cycle-'.$kind, 'name' => 'QA '.$kind, 'is_full_access' => false, 'branch_scope_mode' => 'restricted', 'cash_register_scope_mode' => 'restricted', 'status' => 'active']);
                foreach($grants as $module => $actions) $db->table('role_sub_sections')->insert(['role_id' => $role, 'sub_section_id' => $module, 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active']);
                $db->table('role_branches')->insert(['role_id' => $role, 'branch_id' => $kind === 'outsideScope' ? $refs['outside_branch_id'] : $refs['branch_id'], 'status' => 'active']);
                $db->table('role_cash_registers')->insert(['role_id' => $role, 'cash_register_id' => $kind === 'outsideScope' ? $outsideRegister->id : $register->id, 'status' => 'active']);
                $actor = $admin->replicate();
                $actor->role_id = $role;
                $actor->email = $kind.'@example.test';
                $actor->name = 'QA '.$kind.' '.$label;
                $actor->document_number = '960020'.str_pad((string) (count($refs['users']) + 1), 2, '0', STR_PAD_LEFT);
                $actor->password = 'password';
                $actor->save();
                $refs['users'][$kind] = ['id' => (int) $actor->id, 'email' => $actor->email, 'role_id' => $role, 'grants' => $grants];
            }
            $session = (int) $db->table('cash_sessions')->insertGetId(['branch_id' => $refs['branch_id'], 'cash_register_id' => $register->id, 'opened_by' => $refs['users']['operator']['id'], 'opened_at' => now()->startOfMinute(), 'opening_amount' => '100.000', 'status' => 'open', 'observation' => 'Owned restaurant cycle opening '.$label]);
            $db->table('cash_movements')->insert(['branch_id' => $refs['branch_id'], 'cash_session_id' => $session, 'user_id' => $refs['users']['operator']['id'], 'movement_type' => 'opening', 'origin_type' => 'cash_session', 'origin_id' => $session, 'amount' => '100.000', 'occurred_at' => now()->startOfMinute(), 'status' => 'active', 'created_by' => $refs['users']['operator']['id']]);
            $outsideSession = (int) $db->table('cash_sessions')->insertGetId(['branch_id' => $refs['outside_branch_id'], 'cash_register_id' => $outsideRegister->id, 'opened_by' => $admin->id, 'opened_at' => now()->startOfMinute(), 'opening_amount' => '50.000', 'status' => 'open']);
            $db->table('cash_movements')->insert(['branch_id' => $refs['outside_branch_id'], 'cash_session_id' => $outsideSession, 'user_id' => $admin->id, 'movement_type' => 'opening', 'origin_type' => 'cash_session', 'origin_id' => $outsideSession, 'amount' => '50.000', 'occurred_at' => now()->startOfMinute(), 'status' => 'active', 'created_by' => $admin->id]);
            $item = $source === 'a' ? 1 : 10;
            $db->table('items')->insert(['id' => $item, 'internal_code' => 'POS-CYCLE-'.$label, 'name' => 'Plato de prueba '.$label, 'description' => 'Producto sintético para validar restaurante', 'price' => '12.500', 'price_includes_tax' => true, 'igv_exempt' => true, 'currency_id' => $currency, 'type' => 'product', 'status' => 'active', 'created_by' => $admin->id]);
            $stock = (int) $db->table('warehouse_items')->insertGetId(['warehouse_id' => $warehouse, 'item_id' => $item, 'quantity' => '20.000', 'minimum_stock' => '0.000', 'average_cost' => '5.000', 'inventory_value' => '100.000', 'status' => 'active', 'created_by' => $admin->id]);
            $identity = (int) $db->table('identity_document_types')->where('code', 'dni')->value('id');
            if(!$identity) $identity = (int) $db->table('identity_document_types')->value('id');
            $customer = (int) $db->table('customers')->insertGetId(['identity_document_type_id' => $identity, 'document_number' => $source === 'a' ? '75000001' : '75000002', 'name' => 'Cliente restaurante '.$label, 'status' => 'active', 'created_by' => $admin->id]);
            $refs += ['warehouse_id' => $warehouse, 'outside_warehouse_id' => $outsideWarehouse, 'serie_id' => $serie, 'document_type_id' => $document, 'currency_id' => $currency, 'payment_method_id' => $cash, 'card_method_id' => $card, 'card_variant_id' => $cardVariant?->id, 'register_id' => (int) $register->id, 'cash_session_id' => $session, 'outside_register_id' => (int) $outsideRegister->id, 'outside_session_id' => $outsideSession, 'item_id' => $item, 'stock_id' => $stock, 'customer_id' => $customer, 'unit_price' => '12.500', 'initial_stock' => '20.000', 'opening_amount' => '100.000', 'expected_quantity' => $source === 'a' ? 2 : 3, 'expected_total' => $source === 'a' ? '25.000' : '37.500'];
            $refs['ui'] += ['item_name' => 'Plato de prueba '.$label, 'customer_name' => 'Cliente restaurante '.$label, 'register_name' => $register->name, 'warehouse_name' => 'Almacén POS '.$label];
            $refs['ui'] += ['card_method_name' => $db->table('payment_methods')->where('id', $card)->value('name'), 'card_variant_name' => $cardVariant?->name, 'card_reference' => 'QA-REST-CARD-'.$label];
            unset($refs);
        }

        return $tenants;
    }
}
