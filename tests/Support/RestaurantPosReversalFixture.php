<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\System\Organizations\{User};
use App\Services\System\Operations\{ServiceOperationService};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Sales\{SaleService};
use Illuminate\Support\Facades\{DB};
use RuntimeException;

/** Sales and live attentions are setup only; UI mutations begin after its baseline. */
final class RestaurantPosReversalFixture {
    public function seed(CustomerTransferTenantFixture $fixture): array {
        if(!app()->environment('testing')) throw new RuntimeException('Private testing only.');
        $tenants = (new RestaurantPosCycleFixture)->seed($fixture);
        foreach(['a', 'b'] as $source) {
            $fixture->connect($source);
            $db = DB::connection();
            $refs = &$tenants[$source];
            $actor = $refs['users']['operator']['id'];
            $label = strtoupper($source);
            $module = (int) $db->table('sub_sections')->where('dom_route', 'sales.index')->value('id');
            if($module <= 0) throw new RuntimeException('Missing sales list module.');
            foreach(['operator' => ['view', 'operate'], 'reader' => ['view']] as $kind => $actions) {
                $db->table('role_sub_sections')->updateOrInsert(['role_id' => $refs['users'][$kind]['role_id'], 'sub_section_id' => $module], ['actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active']);
                RolePermissionService::clearRoleCache($refs['users'][$kind]['role_id']);
                $refs['users'][$kind]['grants'][$module] = $actions;
            }
            $policy = $source === 'b';
            $db->table('company_settings')->updateOrInsert(['company_id' => $db->table('companies')->value('id'), 'group' => 'inventory', 'key' => 'restore_stock_on_sale_cancellation'], ['value' => $policy ? 'true' : 'false', 'value_type' => 'boolean', 'status' => 'active']);
            CompanySettingService::clearCache();
            $tableName = 'Mesa reutilizada '.$label;
            $db->table('service_stations')->where('id', $refs['table_id'])->update(['name' => $tableName]);
            $open = ['branch_id' => $refs['branch_id'], 'service_station_id' => $refs['table_id'], 'customer_id' => $refs['customer_id'], 'assigned_user_id' => $actor, 'item_id' => $refs['item_id'], 'quantity' => $refs['expected_quantity'], 'session_type' => 'restaurant', 'start_immediately' => true];
            $paid = ServiceOperationService::open($actor, $open);
            $paidItem = $paid->items->sole();
            foreach(['preparing', 'ready', 'delivered'] as $status) ServiceOperationService::updatePreparationStatus($actor, (int) $paidItem->id, $status);
            $payments = [['payment_method_id' => $refs['payment_method_id'], 'amount' => (float) $refs['expected_total'], 'reference' => 'QA-REVERSAL-CASH-'.$label]];
            if($source === 'b') $payments = [['payment_method_id' => $refs['payment_method_id'], 'amount' => 10, 'reference' => 'QA-REVERSAL-CASH-B'], ['payment_method_id' => $refs['card_method_id'], 'payment_method_variant_id' => $refs['card_variant_id'], 'amount' => 27.5, 'reference' => 'QA-REVERSAL-CARD-B']];
            $sale = SaleService::create(['branch_id' => $refs['branch_id'], 'serie_id' => $refs['serie_id'], 'warehouse_id' => $refs['warehouse_id'], 'cash_session_id' => $refs['cash_session_id'], 'service_session_id' => $paid->id, 'holder_id' => $refs['customer_id'], 'currency_id' => $refs['currency_id'], 'issue_date' => now()->toDateString(), 'source_channel' => 'pos', 'delivery_status' => 'delivered', 'payment_modality' => 'paid_now', 'taxes' => [], 'payments' => $payments, 'details' => [['item_id' => $refs['item_id'], 'currency_id' => $refs['currency_id'], 'type' => 'product', 'name' => $refs['ui']['item_name'], 'quantity' => $refs['expected_quantity'], 'price' => 12.5, 'price_includes_tax' => true, 'igv_exempt' => true]]], $actor);
            if($sale === null) throw new RuntimeException('Pre-baseline sale failed.');
            $cancel = ServiceOperationService::open($actor, array_replace($open, ['quantity' => 1, 'started_at' => now()->subMinutes(8)->toDateTimeString()]));
            $cancelItem = $cancel->items->sole();
            $db->table('service_session_items')->where('id', $cancelItem->id)->update(['started_at' => now()->subMinutes(5)]);
            ServiceOperationService::updatePreparationStatus($actor, (int) $cancelItem->id, 'preparing');
            $db->table('service_session_items')->where('id', $cancelItem->id)->update(['preparation_started_at' => now()->subMinutes(3)]);
            $pause = null;
            if($source === 'a') {
                $pause = ServiceOperationService::pause($actor, (int) $cancel->id, null, 'Esperando confirmación de prueba');
                $db->table('service_session_pauses')->where('id', $pause['id'])->update(['paused_at' => now()->subMinutes(2)]);
            }
            $operator = User::findOrFail($actor);
            $reader = User::findOrFail($refs['users']['reader']['id']);
            if(!RolePermissionService::canAccessRoute($operator, 'sales.cancel', 'PATCH') || RolePermissionService::canAccessRoute($reader, 'sales.cancel', 'PATCH')) throw new RuntimeException('Unexpected cancellation grants.');
            $refs += ['sales_module_id' => $module, 'void_action' => RolePermissionService::actionForRoute('sales.cancel', 'PATCH'), 'paid_session_id' => (int) $paid->id, 'paid_item_id' => (int) $paidItem->id, 'sale_id' => (int) $sale->id, 'sale_body_id' => (int) $db->table('sales_body')->where('sale_header_id', $sale->id)->value('id'), 'sale_sequential' => (int) $sale->sequential, 'cancel_session_id' => (int) $cancel->id, 'cancel_item_id' => (int) $cancelItem->id, 'cancel_pause_id' => $pause === null ? null : (int) $pause['id'], 'restore_stock_policy' => $policy, 'baseline_stock' => $source === 'a' ? '18.000' : '17.000', 'baseline_ledger' => $source === 'a' ? '125.000' : '137.500', 'expected_void_stock' => $source === 'a' ? '18.000' : '20.000'];
            $refs['ui'] += ['cancel_table_name' => $tableName, 'cancel_reason' => 'Cancelación de atención de prueba '.$label, 'void_reason' => 'Anulación de venta de prueba '.$label, 'sale_reference' => 'BV1-'.str_pad((string) $sale->sequential, 8, '0', STR_PAD_LEFT)];
            $refs['ui']['cancel_reference'] = $cancel->reference;
            $refs['ui']['paid_reference'] = $paid->reference;
            unset($refs);
        }

        return $tenants;
    }
}
