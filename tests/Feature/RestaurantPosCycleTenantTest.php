<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\{DB};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState, RestaurantPosCycleFixture};
use Tests\{TestCase};

/** Real HTTP, disposable tenant databases and exact cash/stock rollback oracles. */
final class RestaurantPosCycleTenantTest extends TestCase {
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
        $this->refs = (new RestaurantPosCycleFixture)->seed($this->fixture);
        foreach(['a', 'b'] as $source) {
            $this->fixture->connect($source);
            $refs = &$this->refs[$source];
            $refs['closed_cash_session_id'] = (int) DB::table('cash_sessions')->insertGetId([
                'branch_id' => $refs['branch_id'], 'cash_register_id' => $refs['register_id'],
                'opened_by' => $refs['users']['operator']['id'], 'closed_by' => $refs['users']['operator']['id'],
                'opened_at' => now()->subDays(2), 'closed_at' => now()->subDay(),
                'opening_amount' => 0, 'expected_amount' => 0, 'counted_amount' => 0, 'difference_amount' => 0, 'status' => 'closed',
            ]);
            $refs['outside_attention_id'] = (int) DB::table('service_sessions')->insertGetId([
                'branch_id' => $refs['outside_branch_id'], 'service_station_id' => $refs['outside_table_id'],
                'opened_by' => $refs['admin']['id'], 'reference' => 'OUT-CYCLE-'.strtoupper($source),
                'session_type' => 'restaurant', 'status' => 'pending', 'created_by' => $refs['admin']['id'],
            ]);
            unset($refs);
        }
    }

    protected function tearDown(): void {
        try {
            $this->fixture?->destroy();
        } finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_full_restaurant_cycle_preserves_cash_stock_permissions_tenant_and_failed_checkout_atomicity(): void {
        foreach(['a', 'b'] as $source) {
            $refs = $this->refs[$source];
            $other = $source === 'a' ? 'b' : 'a';
            $otherBefore = $this->snapshot($other);
            $this->login($source, 'branchesOnly');
            $before = $this->snapshot();
            $this->postJson($this->url($source, '/service-operations/sessions'), $this->openPayload($refs))->assertForbidden();
            $this->postJson($this->url($source, '/sales'), $this->salePayload($refs, 999999))->assertForbidden();
            $this->assertSame($before, $this->snapshot());
            $this->login($source, 'cashierOnly');
            $this->get($this->url($source, '/sales/pos'))->assertOk();
            $this->getJson($this->url($source, '/service-operations/sessions/'.$refs['outside_attention_id']))->assertForbidden();
            $this->postJson($this->url($source, '/service-operations/sessions'), $this->openPayload($refs))->assertForbidden();
            $this->login($source, 'restaurantOnly');
            $this->postJson($this->url($source, '/sales'), $this->salePayload($refs, 999999))->assertForbidden();

            $this->login($source, 'operator');
            $this->getJson($this->url($source, '/service-operations/board?branch_id='.$refs['outside_branch_id']))->assertForbidden();
            $this->postJson($this->url($source, '/service-operations/sessions'), array_replace($this->openPayload($refs), ['service_station_id' => $this->refs[$other]['table_id']]))->assertUnprocessable();
            $this->assertSame($before, $this->snapshot());
            $opened = $this->postJson($this->url($source, '/service-operations/sessions'), $this->openPayload($refs))->assertOk()->assertJsonPath('bool', true)->assertJsonPath('data.status', 'in_progress');
            $session = (int) $opened->json('data.id');
            $this->assertGreaterThan(0, $session);
            $this->assertSame($refs['table_id'], (int) $opened->json('data.service_station_id'));
            $this->assertFundsAndStock($refs, 100, 20);
            $afterOpen = $this->snapshot();
            $this->postJson($this->url($source, '/service-operations/sessions'), $this->openPayload($refs))->assertUnprocessable();
            $this->postJson($this->url($source, '/service-operations/sessions/'.$session.'/items'), ['item_id' => $this->refs[$other]['item_id'], 'quantity' => 1])->assertUnprocessable();
            $this->assertSame($afterOpen, $this->snapshot());

            $added = $this->postJson($this->url($source, '/service-operations/sessions/'.$session.'/items'), ['item_id' => $refs['item_id'], 'quantity' => $refs['expected_quantity']])->assertOk()->assertJsonPath('bool', true);
            $detail = (int) $added->json('data.id');
            $this->assertSame((float) $refs['expected_quantity'], (float) $added->json('data.quantity'));
            $this->assertSame(12.5, (float) $added->json('data.unit_price'));
            $this->assertFundsAndStock($refs, 100, 20);
            $beforeKitchen = $this->snapshot();
            $kitchen = '/service-operations/items/'.$detail.'/preparation-status';
            $this->patchJson($this->url($source, $kitchen), ['status' => 'ready'])->assertUnprocessable();
            $this->assertSame($beforeKitchen, $this->snapshot());
            foreach(['preparing', 'ready', 'delivered'] as $status) {
                $this->patchJson($this->url($source, $kitchen), ['status' => $status])->assertOk()->assertJsonPath('data.preparation_status', $status);
                $afterTransition = $this->snapshot();
                $this->patchJson($this->url($source, $kitchen), ['status' => $status])->assertOk();
                $this->assertSame($afterTransition, $this->snapshot(), 'Repeating the same kitchen state must not duplicate its event.');
            }
            $item = DB::table('service_session_items')->where('id', $detail)->sole();
            foreach(['preparation_started_at', 'ready_at', 'delivered_at'] as $date) $this->assertNotNull($item->$date);
            $this->assertSame(3, DB::table('service_session_events')->where('service_session_id', $session)->where('event_type', 'preparation_status_changed')->count());
            $this->assertFundsAndStock($refs, 100, 20);

            $payload = $this->salePayload($refs, $session);
            $stable = $this->snapshot();
            $this->postJson($this->url($source, '/sales'), array_replace($payload, ['source_channel' => 'sale']))->assertForbidden();
            $this->postJson($this->url($source, '/sales'), array_replace($payload, ['cash_session_id' => $refs['outside_session_id']]))->assertForbidden();
            $this->postJson($this->url($source, '/sales'), array_replace($payload, ['cash_session_id' => $refs['closed_cash_session_id']]))->assertUnprocessable()->assertJsonPath('bool', false);
            $this->postJson($this->url($source, '/sales'), $this->salePayload($refs, $session, 21))->assertUnprocessable()->assertJsonPath('msg', 'La salida supera el stock disponible en el almacén.');
            $this->assertSame($stable, $this->snapshot(), 'Rejected sales must roll back sequence, payments, cash, stock and attention.');

            $this->login($source, 'admin');
            $this->postJson($this->url($source, '/sales'), array_replace($payload, ['service_session_id' => $refs['outside_attention_id']]))->assertUnprocessable()->assertJsonPath('msg', 'La venta y la atención deben pertenecer a la misma sucursal.');
            $this->assertSame($stable, $this->snapshot(), 'An authorized multi-branch actor cannot attach an unrelated branch attention.');
            $this->login($source, 'operator');
            $this->postJson($this->url($source, '/service-operations/sessions/'.$session.'/pause'), ['reason' => 'Prueba de cobro pausado'])->assertOk();
            $paused = $this->snapshot();
            $this->postJson($this->url($source, '/sales'), $payload)->assertUnprocessable()->assertJsonPath('msg', 'Reanuda la atención antes de finalizarla.');
            $this->assertSame($paused, $this->snapshot(), 'A late attention rejection rolls back the entire sale.');
            $this->patchJson($this->url($source, '/service-operations/sessions/'.$session.'/resume'))->assertOk();

            // Beta exercises the independent cashier permission; it does not receive restaurant operation grants.
            $paymentActor = $refs['users']['operator']['id'];
            if($source === 'b') {
                $this->login($source, 'cashierOnly');
                $paymentActor = $refs['users']['cashierOnly']['id'];
            }
            $sale = $this->postJson($this->url($source, '/sales'), $payload)->assertOk()->assertJsonPath('bool', true)->assertJsonPath('sale.payment_status', 'paid');
            $saleId = (int) $sale->json('sale.id');
            $this->assertGreaterThan(0, $saleId);
            $this->assertSame((float) $refs['expected_total'], (float) $sale->json('sale.total'));
            $this->assertSame((float) $refs['expected_total'], (float) $sale->json('sale.paid_amount'));
            $this->assertSame(0.0, (float) $sale->json('sale.balance_due'));
            $this->assertSame($refs['cash_session_id'], (int) $sale->json('sale.cash_session_id'));
            $this->assertFundsAndStock($refs, 100 + (float) $refs['expected_total'], 20 - $refs['expected_quantity']);
            $header = DB::table('sales_header')->where('id', $saleId)->sole();
            $this->assertSame($paymentActor, (int) $header->created_by);
            $body = DB::table('sales_body')->where('sale_header_id', $saleId)->sole();
            $this->assertSame($refs['item_id'], (int) $body->item_id);
            $this->assertSame((float) $refs['expected_quantity'], (float) $body->quantity);
            $movement = DB::table('inventory_movements')->where('origin_type', 'sale')->where('origin_id', $body->id)->sole();
            $this->assertSame(20.0, (float) $movement->quantity_before);
            $this->assertSame(-(float) $refs['expected_quantity'], (float) $movement->quantity_change);
            $this->assertSame(20.0 - $refs['expected_quantity'], (float) $movement->quantity_after);
            $this->assertSame(5.0, (float) DB::table('warehouse_items')->where('id', $refs['stock_id'])->value('average_cost'));
            $this->assertSame(100.0 - 5 * $refs['expected_quantity'], (float) DB::table('warehouse_items')->where('id', $refs['stock_id'])->value('inventory_value'));
            $payments = DB::table('sale_payments')->where('sale_header_id', $saleId)->orderBy('payment_method_id')->get();
            $ledger = DB::table('cash_movements')->where('origin_type', 'sale')->where('origin_id', $saleId)->orderBy('payment_method_id')->get();
            $this->assertCount($source === 'b' ? 2 : 1, $payments);
            $this->assertCount($payments->count(), $ledger);
            $this->assertSame((float) $refs['expected_total'], (float) $payments->sum('amount'));
            foreach($payments as $position => $payment) {
                $this->assertSame((int) $payment->payment_method_id, (int) $ledger[$position]->payment_method_id);
                $this->assertSame((float) $payment->amount, (float) $ledger[$position]->amount);
                $this->assertSame($paymentActor, (int) $ledger[$position]->user_id);
            }
            if($source === 'b') {
                $this->assertSame(10.0, (float) $payments->firstWhere('payment_method_id', $refs['payment_method_id'])->amount);
                $this->assertSame(27.5, (float) $payments->firstWhere('payment_method_id', $refs['card_method_id'])->amount);
            }
            $attention = DB::table('service_sessions')->where('id', $session)->sole();
            $this->assertSame('completed', $attention->status);
            $this->assertSame($saleId, (int) $attention->sale_header_id);
            $this->assertSame($paymentActor, (int) $attention->closed_by);
            $this->assertSame('completed', DB::table('service_session_items')->where('id', $detail)->value('status'));
            $this->assertSame(1, DB::table('service_session_events')->where('service_session_id', $session)->where('event_type', 'completed')->count());
            $afterSale = $this->snapshot();
            $this->postJson($this->url($source, '/sales'), $payload)->assertUnprocessable()->assertJsonPath('msg', 'La sesión ya terminó o no está disponible.');
            $this->assertSame($afterSale, $this->snapshot(), 'Replaying checkout must not issue a second sale, payment, ledger or inventory exit.');
            $this->login($source, 'operator');
            $this->patchJson($this->url($source, $kitchen), ['status' => 'preparing'])->assertUnprocessable();
            $board = $this->getJson($this->url($source, '/service-operations/board?branch_id='.$refs['branch_id'].'&service_floor_id='.$refs['floor_id']))->assertOk();
            $this->assertNull(collect($board->json('data.stations'))->firstWhere('id', $refs['table_id'])['active_session']);
            $this->assertSame($afterSale, $this->snapshot());
            $this->assertSame($otherBefore, $this->snapshot($other), 'The other tenant must be unchanged.');
        }
    }

    private function openPayload(array $refs): array {
        return ['branch_id' => $refs['branch_id'], 'service_station_id' => $refs['table_id'], 'customer_id' => $refs['customer_id'], 'assigned_user_id' => $refs['users']['operator']['id'], 'session_type' => 'restaurant', 'start_immediately' => true];
    }

    private function salePayload(array $refs, int $session, ?int $quantity = null): array {
        $quantity ??= $refs['expected_quantity'];
        $total = $quantity * 12.5;
        $payments = [['payment_method_id' => $refs['payment_method_id'], 'amount' => $total]];
        if($refs['slug'] === 'beta' && $quantity === $refs['expected_quantity']) $payments = [['payment_method_id' => $refs['payment_method_id'], 'amount' => 10], ['payment_method_id' => $refs['card_method_id'], 'amount' => 27.5, 'reference' => 'SYNTHETIC-CARD-B']];

        return ['branch_id' => $refs['branch_id'], 'serie_id' => $refs['serie_id'], 'warehouse_id' => $refs['warehouse_id'], 'cash_session_id' => $refs['cash_session_id'], 'service_session_id' => $session, 'holder_id' => $refs['customer_id'], 'currency_id' => $refs['currency_id'], 'issue_date' => now()->toDateString(), 'source_channel' => 'pos', 'delivery_status' => 'delivered', 'payment_modality' => 'paid_now', 'taxes' => [], 'payments' => $payments, 'details' => [['item_id' => $refs['item_id'], 'currency_id' => $refs['currency_id'], 'type' => 'product', 'name' => $refs['ui']['item_name'], 'quantity' => $quantity, 'price' => 12.5, 'price_includes_tax' => true, 'igv_exempt' => true]]];
    }

    private function assertFundsAndStock(array $refs, float $funds, float $stock): void {
        $this->assertSame($funds, (float) DB::table('cash_movements')->where('cash_session_id', $refs['cash_session_id'])->where('status', 'active')->sum('amount'));
        $this->assertSame($stock, (float) DB::table('warehouse_items')->where('id', $refs['stock_id'])->value('quantity'));
    }

    private function snapshot(?string $source = null): array {
        if($source !== null) $this->fixture->connect($source);
        $state = [];
        foreach(['service_sessions', 'service_session_items', 'service_session_events', 'service_session_pauses', 'sales_header', 'sales_body', 'sale_payments', 'sale_taxes', 'series', 'series_correlative_movements', 'cash_sessions', 'cash_movements', 'warehouse_items', 'inventory_movements', 'inventory_stock_alerts', 'sale_accounts_receivable', 'sale_receivable_installments', 'sale_receivable_payments', 'customer_point_balances', 'customer_point_movements', 'business_audit_logs', 'roles', 'role_sub_sections', 'role_branches', 'user_cash_registers'] as $table) $state[$table] = DB::table($table)->orderBy('id')->get()->toJson();

        return $state;
    }

    private function login(string $source, string $actor): void {
        if($this->loggedSource !== null) {
            auth('web')->forgetUser();
            $this->post($this->fixture->url($this->loggedSource, '/logout'))->assertRedirect();
        }
        auth('web')->forgetUser();
        $this->post($this->fixture->url($source, '/login'), ['email' => $actor === 'admin' ? 'admin@example.test' : $actor.'@example.test', 'password' => 'password'])->assertRedirect();
        $this->loggedSource = $source;
    }

    private function url(string $source, string $path): string {
        auth('web')->forgetUser();

        return $this->fixture->url($source, $path);
    }
}
