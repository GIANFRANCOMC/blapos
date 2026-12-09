<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\System\Finance\{CashSessionService};
use App\Services\System\Operations\{ServiceOperationService};
use App\Services\System\Organizations\Companies\{CompanySettingService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Sales\{SaleRefundService, SaleService};
use Carbon\{Carbon};
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Support\Facades\{DB};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState, RestaurantPosReversalFixture};
use Tests\{TestCase};

/** Monetary compensation uses owned tenant leases and leaves historical sales/inventory intact. */
final class RestaurantPosRefundTenantTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private ?string $loggedSource = null;
    private array $refs = [];

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        if(!is_dir(storage_path('app/restaurant-pos-refund-qa'))) mkdir(storage_path('app/restaurant-pos-refund-qa'), 0700, true);
        file_put_contents(storage_path('app/restaurant-pos-refund-qa/backend-refund-lease.json'), json_encode(['manifest' => $this->fixture->manifestPath(), 'databases' => $this->fixture->databases(), 'started_at' => now()->toIso8601String()], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $this->refs = (new RestaurantPosReversalFixture)->seed($this->fixture);
    }

    protected function tearDown(): void {
        try {
            Carbon::setTestNow();
            $this->fixture?->destroy();
            if($this->fixture !== null) {
                $present = DB::connection('mysql')->table('information_schema.SCHEMATA')->whereIn('SCHEMA_NAME', array_values($this->fixture->databases()))->pluck('SCHEMA_NAME')->all();
                $this->assertSame([], $present);
                file_put_contents(storage_path('app/restaurant-pos-refund-qa/backend-refund-test-cleanup.json'), json_encode(['closed' => true, 'manifest' => $this->fixture->manifestPath(), 'databases' => $this->fixture->databases(), 'absence_verified' => true, 'finished_at' => now()->toIso8601String()], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            }
        } finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_restaurant_refunds_preserve_payments_stock_closed_turns_permissions_and_tenant(): void {
        $alphaToken = null;
        foreach(['a', 'b'] as $source) {
            $refs = $this->refs[$source];
            $other = $source === 'a' ? 'b' : 'a';
            $otherBefore = $this->snapshot($other);
            $this->fixture->connect($source);
            $path = '/sales/'.$refs['sale_id'].'/refund';
            $before = $this->snapshot();

            $this->assertNotContains('refund', RolePermissionService::legacyActionCodes());
            $this->assertContains('refund', RolePermissionService::actionCodesForModule('sales.index'));
            $this->assertNotContains('refund', RolePermissionService::actionCodesForModule('restaurant_pos.index'));

            $this->login($source, 'reader');
            $this->getJson($this->url($source, '/sales/init-params?page=list'))->assertOk()->assertJsonPath('config.actions.refund', false);
            $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('data.canRefund', false)
                ->assertJsonPath('data.confirmationToken', null)->assertJsonPath('data.sessions', []);
            $this->postJson($this->url($source, $path), [])->assertForbidden();
            $this->login($source, 'cashierOnly');
            $this->postJson($this->url($source, $path), [])->assertForbidden();
            $this->login($source, 'operator');
            $this->postJson($this->url($source, $path), [])->assertForbidden();
            $this->assertSame($before, $this->snapshot());

            // Neither the old cancellation grant nor cash creation alone grants refunds.
            $this->grant($refs, 'operator', 102, ['create']);
            $this->getJson($this->url($source, '/sales/init-params?page=list'))->assertOk()->assertJsonPath('config.actions.refund', false);
            $this->postJson($this->url($source, $path), [])->assertForbidden();
            $this->grant($refs, 'operator', $refs['sales_module_id'], ['view', 'operate', 'refund']);
            $this->grant($refs, 'operator', 102, []);
            $this->getJson($this->url($source, '/sales/init-params?page=list'))->assertOk()->assertJsonPath('config.actions.refund', false);
            $this->postJson($this->url($source, $path), [])->assertForbidden();
            $this->grant($refs, 'operator', 102, ['create']);
            $this->getJson($this->url($source, '/sales/init-params?page=list'))->assertOk()->assertJsonPath('config.actions.refund', true);

            $this->grant($refs, 'outsideScope', $refs['sales_module_id'], ['view', 'refund']);
            $this->grant($refs, 'outsideScope', 102, ['create']);
            $outsideBefore = $this->snapshot();
            $this->login($source, 'outsideScope');
            $this->getJson($this->url($source, $path))->assertForbidden();
            $this->postJson($this->url($source, $path), [])->assertForbidden();
            try {
                app(SaleRefundService::class)->recordRefund($refs['sale_id'], $refs['users']['outsideScope']['id'], []);
                $this->fail('Direct service callers must respect the authorized branch.');
            } catch(AuthorizationException $exception) {
                $this->assertStringContainsString('contexto operativo', $exception->getMessage());
            }
            $this->assertSame($outsideBefore, $this->snapshot());
            $this->login($source, 'operator');

            $active = $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('data.eligible', false);
            $this->assertNotEmpty($active->json('data.reason'));
            $this->postJson($this->url($source, $path), $this->payload($refs, ['confirmationToken' => 'not-issued', 'payments' => []]))->assertUnprocessable();

            $this->patchJson($this->url($source, '/sales/cancel/'.$refs['sale_id']), [])->assertOk();
            $this->assertSame($refs['expected_void_stock'], $this->stock($refs));
            $this->assertSame($refs['baseline_ledger'], $this->ledger($refs['cash_session_id']));
            $preview = $this->preview($source, $refs['sale_id']);
            $this->assertTrue($preview['eligible']);
            $this->assertTrue($preview['canRefund']);
            $this->assertSame($refs['expected_total'], $preview['sale']['amount']);
            $this->assertCount($source === 'a' ? 1 : 2, $preview['payments']);
            $this->assertContains($refs['cash_session_id'], array_column($preview['sessions'], 'id'));
            $this->assertIsString($preview['confirmationToken']);
            $payload = $this->payload($refs, $preview);
            $beforeRejected = $this->snapshot();

            foreach([
                ['reason' => '   '],
                ['confirmed' => false],
                ['confirmation_token' => 'invalid-token'],
                ['amount' => '0.01'],
                ['branch_id' => $refs['branch_id']],
                ['tenant_id' => 1],
            ] as $override) {
                $this->postJson($this->url($source, $path), array_replace($payload, $override))->assertUnprocessable();
                $this->assertSame($beforeRejected, $this->snapshot(), 'A rejected refund must be atomic.');
            }
            $this->postJson($this->url($source, $path), array_replace($payload, ['cash_session_id' => $refs['outside_session_id']]))->assertForbidden();
            $this->postJson($this->url($source, '/sales/99999999/refund'), $payload)->assertForbidden();
            if($source === 'b') {
                $withoutReference = array_replace($payload, ['payment_references' => []]);
                $this->postJson($this->url($source, $path), $withoutReference)->assertUnprocessable();
                $this->postJson($this->url($source, $path), array_replace($payload, ['confirmation_token' => $alphaToken]))->assertUnprocessable();
            }
            $this->assertSame($beforeRejected, $this->snapshot());

            // A multi-branch administrator still cannot fund this sale from another branch.
            $this->login($source, 'admin');
            $adminPreview = $this->preview($source, $refs['sale_id']);
            $this->postJson($this->url($source, $path), array_replace($this->payload($refs, $adminPreview), ['cash_session_id' => $refs['outside_session_id']]))->assertUnprocessable();
            $this->assertSame($beforeRejected, $this->snapshot());
            $this->login($source, 'operator');

            Carbon::setTestNow(now()->addMinutes(16));
            try {
                $this->postJson($this->url($source, $path), $payload)->assertUnprocessable();
            } finally {
                Carbon::setTestNow();
            }
            $preview = $this->preview($source, $refs['sale_id']);
            $payload = $this->payload($refs, $preview);
            $paymentId = (int) $preview['payments'][0]['id'];
            $originalAmount = DB::table('sale_payments')->where('id', $paymentId)->value('amount');
            DB::table('sale_payments')->where('id', $paymentId)->update(['amount' => '1.000']);
            $changed = $this->snapshot();
            $this->postJson($this->url($source, $path), $payload)->assertUnprocessable();
            $this->assertSame($changed, $this->snapshot());
            DB::table('sale_payments')->where('id', $paymentId)->update(['amount' => $originalAmount]);
            $saleMovement = DB::table('cash_movements')->where('origin_type', 'sale')->where('origin_id', $refs['sale_id'])->orderBy('id')->first();
            DB::table('cash_movements')->where('id', $saleMovement->id)->update(['status' => 'canceled']);
            $brokenLedger = $this->snapshot();
            $this->postJson($this->url($source, $path), $payload)->assertUnprocessable();
            $this->assertSame($brokenLedger, $this->snapshot());
            DB::table('cash_movements')->where('id', $saleMovement->id)->update(['status' => 'active']);

            // Legacy NULL actions must not gain the new permission when cash creation exists.
            $this->grant($refs, 'reader', $refs['sales_module_id'], null);
            $this->grant($refs, 'reader', 102, ['create']);
            $this->login($source, 'reader');
            $this->getJson($this->url($source, '/sales/init-params?page=list'))->assertOk()->assertJsonPath('config.actions.refund', false);
            $this->postJson($this->url($source, $path), $payload)->assertForbidden();
            $this->grant($refs, 'reader', $refs['sales_module_id'], ['view', 'refund']);
            $wrongActorToken = $this->preview($source, $refs['sale_id'])['confirmationToken'];
            $this->login($source, 'operator');
            $this->postJson($this->url($source, $path), array_replace($payload, ['confirmation_token' => $wrongActorToken]))->assertUnprocessable();
            $this->grant($refs, 'reader', $refs['sales_module_id'], ['view']);
            $this->grant($refs, 'reader', 102, []);

            $preview = $this->preview($source, $refs['sale_id']);
            $payload = $this->payload($refs, $preview);
            if($source === 'a') $alphaToken = $preview['confirmationToken'];
            $preserved = $this->historicalState();
            $originalMovements = DB::table('cash_movements')->orderBy('id')->get()->toJson();
            $response = $this->postJson($this->url($source, $path), $payload)->assertOk()
                ->assertJsonPath('bool', true)->assertJsonPath('data.alreadyRecorded', false)
                ->assertJsonPath('data.saleId', $refs['sale_id']);
            $refund = $response->json('data.refund');
            $this->assertMatchesRegularExpression('/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/i', $refund['uuid']);
            $this->assertSame($refs['expected_total'], $refund['amount']);
            $this->assertSame('Devolución trazada '.strtoupper($source), $refund['reason']);
            $this->assertNotEmpty($refund['createdAt']);
            $this->assertNotEmpty($refund['createdBy']);
            $this->assertNotEmpty($refund['cashSessionLabel']);
            $this->assertCount(count($preview['payments']), $refund['payments']);
            $this->assertSame($preserved, $this->historicalState());
            $this->assertSame($originalMovements, DB::table('cash_movements')->where('origin_type', '!=', 'sale_refund')->orWhereNull('origin_type')->orderBy('id')->get()->toJson());
            $this->assertSame('100.000', $this->ledger($refs['cash_session_id']));
            $this->assertSame($refs['expected_void_stock'], $this->stock($refs));
            $this->assertSame(1, DB::table('sale_refunds')->where('sale_header_id', $refs['sale_id'])->count());
            $refundRow = DB::table('sale_refunds')->where('sale_header_id', $refs['sale_id'])->sole();
            $this->assertSame($refs['users']['operator']['id'], (int) $refundRow->created_by);
            $this->assertSame($refs['branch_id'], (int) $refundRow->branch_id);
            $this->assertSame($refs['cash_session_id'], (int) $refundRow->cash_session_id);
            $this->assertSame($refs['cash_session_id'], (int) $refundRow->original_cash_session_id);
            $this->assertSame($refs['paid_session_id'], (int) $refundRow->service_session_id);
            foreach($preview['payments'] as $payment) {
                $line = DB::table('sale_refund_payments')->where('sale_payment_id', $payment['id'])->sole();
                $original = DB::table('sale_payments')->where('id', $payment['id'])->sole();
                $movement = DB::table('cash_movements')->where('id', $line->cash_movement_id)->sole();
                $this->assertSame((int) $refundRow->id, (int) $line->sale_refund_id);
                $this->assertSame($payment['amount'], $line->amount);
                $this->assertSame('withdrawal', $movement->movement_type);
                $this->assertSame('sale_refund', $movement->origin_type);
                $this->assertSame((int) $refundRow->id, (int) $movement->origin_id);
                $this->assertSame('-'.$payment['amount'], $movement->amount);
                $this->assertSame('active', $movement->status);
                $this->assertSame($refs['cash_session_id'], (int) $movement->cash_session_id);
                $this->assertSame($refs['users']['operator']['id'], (int) $movement->created_by);
                $this->assertSame($original->payment_method_id, $line->payment_method_id);
                $this->assertSame($original->payment_method_variant_id, $line->payment_method_variant_id);
                $this->assertSame($original->reference, $line->original_reference);
                $this->assertSame($original->name, $line->name);
                $expectedReference = $payment['referenceRequired'] ? ($refs['slug'] === 'beta' ? '0' : 'DEV-'.strtoupper($refs['slug']).'-'.$payment['id']) : null;
                $this->assertSame($expectedReference, $line->reference);
                if($source === 'b' && $payment['referenceRequired']) {
                    $this->assertSame('0', $expectedReference);
                    $projected = collect($refund['payments'])->firstWhere('cashMovementId', (int) $movement->id);
                    $this->assertSame('0', $projected['reference']);
                    $this->assertStringContainsString('Referencia de devolución: 0', $movement->note);
                }
            }
            $after = $this->snapshot();
            $this->postJson($this->url($source, $path), $payload)->assertOk()
                ->assertJsonPath('data.alreadyRecorded', true)->assertJsonPath('data.refund.uuid', $refund['uuid']);
            $this->assertSame($after, $this->snapshot(), 'A retry cannot produce another refund or change its trace.');
            $this->login($source, 'reader');
            $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('data.refund.uuid', $refund['uuid'])
                ->assertJsonPath('data.canRefund', false)->assertJsonPath('data.confirmationToken', null)->assertJsonPath('data.sessions', []);
            $this->getJson($this->url($source, '/sales/list?status=canceled'))->assertOk()
                ->assertJsonPath('data.0.restaurant_session_exists', true)->assertJsonPath('data.0.refund.uuid', $refund['uuid'])
                ->assertJsonMissingPath('data.0.refund.reason')->assertJsonMissingPath('data.0.refund.payments');
            $this->postJson($this->url($source, $path), $payload)->assertForbidden();
            $this->assertSame($after, $this->snapshot());
            $this->assertSame($otherBefore, $this->snapshot($other), 'The other tenant must remain unchanged.');
        }

        $this->verifyClosedTurnAndUnlinkedCashSale();
    }

    private function verifyClosedTurnAndUnlinkedCashSale(): void {
        $beta = $this->snapshot('b');
        $this->fixture->connect('a');
        $refs = $this->refs['a'];
        $actor = $refs['users']['operator']['id'];
        $this->login('a', 'operator');
        ServiceOperationService::cancel($actor, $refs['cancel_session_id'], 'Preparar los casos de cierre y venta sin caja');
        $saleId = $this->createSale($refs, $refs['cash_session_id']);
        $this->patchJson($this->url('a', '/sales/cancel/'.$saleId), [])->assertOk();
        $preview = $this->preview('a', $saleId);
        $payload = $this->payload($refs, $preview);
        $cash = new CashSessionService;
        $quantity = $this->stock($refs);
        $ledgerBeforeClose = $this->ledger($refs['cash_session_id']);
        $cash->closeSession($actor, ['cash_session_id' => $refs['cash_session_id'], 'counted_amount' => $ledgerBeforeClose,
            'inventory_counts' => [['warehouse_id' => $refs['warehouse_id'], 'item_id' => $refs['item_id'], 'counted_quantity' => $quantity]],
        ]);
        $closedBefore = $this->snapshot();
        $this->postJson($this->url('a', '/sales/'.$saleId.'/refund'), $payload)->assertUnprocessable();
        $this->assertSame($closedBefore, $this->snapshot());
        $newTurn = $cash->openSession($actor, ['cash_register_id' => $refs['register_id'], 'opening_amount' => '50.000']);
        $oldTurn = $this->turnState($refs['cash_session_id']);
        $preview = $this->preview('a', $saleId);
        $this->assertNotContains($refs['cash_session_id'], array_column($preview['sessions'], 'id'));
        $this->assertContains((int) $newTurn->id, array_column($preview['sessions'], 'id'));
        $preserved = $this->historicalState();
        $this->postJson($this->url('a', '/sales/'.$saleId.'/refund'), array_replace($this->payload($refs, $preview), ['cash_session_id' => $newTurn->id]))->assertOk();
        $this->assertSame('37.500', $this->ledger((int) $newTurn->id));
        $this->assertSame($oldTurn, $this->turnState($refs['cash_session_id']), 'Refunds never rewrite a closed turn or its reconciliation.');
        $this->assertSame($preserved, $this->historicalState());

        // A normal POS sale does not become a restaurant refund merely by using the same cash register.
        $normalId = $this->createSale($refs, (int) $newTurn->id, false);
        $this->patchJson($this->url('a', '/sales/cancel/'.$normalId), [])->assertOk();
        $normalPreview = $this->preview('a', $normalId);
        $this->assertFalse($normalPreview['eligible']);
        $beforeNormal = $this->snapshot();
        $this->postJson($this->url('a', '/sales/'.$normalId.'/refund'), $this->payload($refs, $normalPreview))->assertUnprocessable();
        $this->assertSame($beforeNormal, $this->snapshot());

        // Payments outside cash can be returned from an explicitly chosen open turn.
        // A historical three-decimal payment remains exact even if presentation precision is now two.
        DB::table('company_settings')->where('group', 'cash')->where('key', 'require_open_session_on_sale')->update(['value' => 'false']);
        $precision = (array) DB::table('company_settings')->where('group', 'inventory')->first();
        unset($precision['id']);
        $precision = array_replace($precision, ['group' => 'numeric_validation', 'key' => 'decimal_precision', 'value' => '3', 'value_type' => 'integer', 'status' => 'active']);
        $setting = DB::table('company_settings')->where('group', 'numeric_validation')->where('key', 'decimal_precision');
        if($setting->exists()) $setting->update(['value' => '3', 'value_type' => 'integer']);
        else DB::table('company_settings')->insert($precision);
        CompanySettingService::clearCache();
        $unlinkedId = $this->createSale($refs, null, true, '12.345');
        $this->patchJson($this->url('a', '/sales/cancel/'.$unlinkedId), [])->assertOk();
        DB::table('company_settings')->where('group', 'numeric_validation')->where('key', 'decimal_precision')->update(['value' => '2']);
        CompanySettingService::clearCache();
        $preview = $this->preview('a', $unlinkedId);
        $this->assertTrue($preview['eligible']);
        $this->assertSame('12.345', $preview['sale']['amount']);
        $this->assertSame('12.345', $preview['payments'][0]['amount']);
        $this->assertNull(DB::table('sales_header')->where('id', $unlinkedId)->value('cash_session_id'));
        $this->assertSame(0, DB::table('cash_movements')->where('origin_type', 'sale')->where('origin_id', $unlinkedId)->count());
        $beforeUnlinked = $this->historicalState();
        $response = $this->postJson($this->url('a', '/sales/'.$unlinkedId.'/refund'), array_replace($this->payload($refs, $preview), ['cash_session_id' => $newTurn->id]))->assertOk()->assertJsonPath('data.refund.amount', '12.345');
        $this->assertNull(DB::table('sale_refunds')->where('sale_header_id', $unlinkedId)->value('original_cash_session_id'));
        $this->assertSame('-12.345', DB::table('cash_movements')->where('origin_type', 'sale_refund')->where('origin_id', DB::table('sale_refunds')->where('uuid', $response->json('data.refund.uuid'))->value('id'))->sole()->amount);
        $this->assertSame($beforeUnlinked, $this->historicalState());
        $this->assertSame('37.655', $this->ledger((int) $newTurn->id));
        $this->assertSame($oldTurn, $this->turnState($refs['cash_session_id']));
        $this->assertSame($beta, $this->snapshot('b'));
    }

    private function createSale(array $refs, ?int $cashSession, bool $restaurant = true, string $price = '12.500'): int {
        $actor = $refs['users']['operator']['id'];
        $session = null;
        if($restaurant) {
            $session = ServiceOperationService::open($actor, ['branch_id' => $refs['branch_id'], 'service_station_id' => $refs['table_id'], 'customer_id' => $refs['customer_id'], 'item_id' => $refs['item_id'], 'quantity' => 1, 'session_type' => 'restaurant', 'start_immediately' => true]);
            foreach(['preparing', 'ready', 'delivered'] as $status) ServiceOperationService::updatePreparationStatus($actor, (int) $session->items->sole()->id, $status);
        }
        $sale = SaleService::create(['branch_id' => $refs['branch_id'], 'serie_id' => $refs['serie_id'], 'warehouse_id' => $refs['warehouse_id'], 'cash_session_id' => $cashSession, 'service_session_id' => $session?->id, 'holder_id' => $refs['customer_id'], 'currency_id' => $refs['currency_id'], 'issue_date' => now()->toDateString(), 'source_channel' => 'pos', 'delivery_status' => 'delivered', 'payment_modality' => 'paid_now', 'taxes' => [], 'payments' => [['payment_method_id' => $refs['payment_method_id'], 'amount' => $price]], 'details' => [['item_id' => $refs['item_id'], 'currency_id' => $refs['currency_id'], 'type' => 'product', 'name' => 'Pedido para reembolso', 'quantity' => 1, 'price' => $price, 'price_includes_tax' => true, 'igv_exempt' => true]]], $actor);
        $this->assertNotNull($sale);

        return (int) $sale->id;
    }

    private function grant(array $refs, string $kind, int $module, ?array $actions): void {
        $role = $refs['users'][$kind]['role_id'];
        if($actions === []) DB::table('role_sub_sections')->where('role_id', $role)->where('sub_section_id', $module)->delete();
        else DB::table('role_sub_sections')->updateOrInsert(['role_id' => $role, 'sub_section_id' => $module], ['actions' => $actions === null ? null : json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active']);
        RolePermissionService::clearRoleCache($role);
    }

    private function payload(array $refs, array $preview): array {
        return ['cash_session_id' => $refs['cash_session_id'], 'reason' => '  Devolución trazada '.strtoupper($refs['slug'] === 'alpha' ? 'a' : 'b').'  ', 'confirmation_token' => $preview['confirmationToken'] ?? 'not-issued', 'confirmed' => true, 'payment_references' => array_map(fn($payment) => ['sale_payment_id' => $payment['id'], 'reference' => $payment['referenceRequired'] ? ($refs['slug'] === 'beta' ? ' 0 ' : 'DEV-'.strtoupper($refs['slug']).'-'.$payment['id']) : null], $preview['payments'] ?? [])];
    }

    private function preview(string $source, int $id): array {
        return $this->getJson($this->url($source, '/sales/'.$id.'/refund'))->assertOk()->json('data');
    }

    private function ledger(int $session): string {
        return number_format((float) DB::table('cash_movements')->where('cash_session_id', $session)->where('status', 'active')->sum('amount'), 3, '.', '');
    }

    private function stock(array $refs): string {
        return (string) DB::table('warehouse_items')->where('id', $refs['stock_id'])->value('quantity');
    }

    private function historicalState(): array {
        $state = [];
        foreach(['sales_header', 'sales_body', 'sale_payments', 'sale_taxes', 'series', 'series_correlative_movements', 'warehouse_items', 'inventory_movements', 'service_sessions', 'service_session_items', 'service_session_events', 'service_session_pauses'] as $table) $state[$table] = DB::table($table)->orderBy('id')->get()->toJson();

        return $state;
    }

    private function turnState(int $session): array {
        return ['session' => (array) DB::table('cash_sessions')->where('id', $session)->sole(), 'payments' => DB::table('cash_session_payments')->where('cash_session_id', $session)->orderBy('id')->get()->toJson(), 'inventory' => DB::table('cash_session_inventory_counts')->where('cash_session_id', $session)->orderBy('id')->get()->toJson(), 'movements' => DB::table('cash_movements')->where('cash_session_id', $session)->orderBy('id')->get()->toJson()];
    }

    private function snapshot(?string $source = null): array {
        if($source !== null) $this->fixture->connect($source);
        $state = $this->historicalState();
        foreach(['cash_sessions', 'cash_movements', 'cash_session_payments', 'cash_session_inventory_counts', 'sale_refunds', 'sale_refund_payments', 'roles', 'role_sub_sections', 'role_branches', 'role_cash_registers'] as $table) $state[$table] = DB::table($table)->orderBy('id')->get()->toJson();

        return $state;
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
}
