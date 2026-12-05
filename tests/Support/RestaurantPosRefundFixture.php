<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\System\Sales\{SaleHeader};
use App\Services\System\Finance\{CashSessionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Sales\{SaleService};
use Illuminate\Support\Facades\{DB};
use RuntimeException;

/** Refund UI setup only; all mutations precede the sealed campaign baseline. */
final class RestaurantPosRefundFixture {
    public function seed(CustomerTransferTenantFixture $fixture): array {
        if(!app()->environment('testing')) throw new RuntimeException('Private testing only.');
        $tenants = (new RestaurantPosReversalFixture)->seed($fixture);
        foreach(['a', 'b'] as $source) {
            $fixture->connect($source);
            $refs = &$tenants[$source];
            $actor = $refs['users']['operator']['id'];
            $role = $refs['users']['operator']['role_id'];
            $grants = [$refs['sales_module_id'] => ['view', 'operate', 'refund'], 102 => ['view', 'create']];
            foreach($grants as $module => $actions) {
                DB::table('role_sub_sections')->updateOrInsert(['role_id' => $role, 'sub_section_id' => $module], ['actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active']);
                $refs['users']['operator']['grants'][$module] = $actions;
            }
            RolePermissionService::clearRoleCache($role);
            SaleService::cancel(SaleHeader::findOrFail($refs['sale_id']), $actor);
            $targetId = $refs['cash_session_id'];
            if($source === 'b') {
                $cash = app(CashSessionService::class);
                $close = $cash->prepareClose($actor, $refs['cash_session_id']);
                $cash->closeSession($actor, [
                    'cash_session_id' => $refs['cash_session_id'],
                    'payments' => $close['payments']->map(fn($payment) => ['payment_method_id' => $payment['payment_method_id'], 'counted_amount' => $payment['expected_amount']])->all(),
                    'inventory_counts' => $close['inventory_counts']->map(fn($position) => ['warehouse_id' => $position->warehouse_id, 'item_id' => $position->item_id, 'counted_quantity' => $position->system_quantity])->all(),
                    'observation' => 'Cierre previo al reembolso de prueba B',
                ]);
                $targetId = (int) $cash->openSession($actor, ['cash_register_id' => $refs['register_id'], 'opening_amount' => '100.000', 'observation' => 'Turno de reembolso de prueba B'])->id;
            }
            $refs['refund_target_session_id'] = $targetId;
            $refs['refund_reason'] = 'Devolución de venta anulada de prueba '.strtoupper($source);
            $refs['refund_external_reference'] = 'QA-REFUND-CARD-'.strtoupper($source);
            $refs['expected_refund_stock'] = $source === 'a' ? '18.000' : '20.000';
            $refs['expected_target_balance'] = $source === 'a' ? '100.000' : '62.500';
            $refs['original_closed'] = $source === 'b';
            unset($refs);
        }

        return $tenants;
    }
}
