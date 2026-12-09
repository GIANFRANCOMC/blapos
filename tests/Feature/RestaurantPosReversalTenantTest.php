<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Sales\{SaleHeader};
use App\Services\System\Operations\{ServiceOperationService};
use App\Services\System\Sales\{SaleService};
use Carbon\{Carbon};
use DomainException;
use Illuminate\Auth\Access\{AuthorizationException};
use Illuminate\Support\Facades\{DB};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState, RestaurantPosReversalFixture};
use Tests\{TestCase};

/** Exact reversal invariants in two nonce-guarded private tenant databases. */
final class RestaurantPosReversalTenantTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private ?string $loggedSource = null;
    private array $refs = [];

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        $this->refs = (new RestaurantPosReversalFixture)->seed($this->fixture);
    }

    protected function tearDown(): void {
        try {
            $this->fixture?->destroy();
        } finally {
            $this->httpTrust?->restore();
            parent::tearDown();
        }
    }

    public function test_cancellation_and_void_preserve_finances_stock_policy_permissions_tenant_and_new_attention(): void {
        foreach(['a', 'b'] as $source) {
            $refs = $this->refs[$source];
            $other = $source === 'a' ? 'b' : 'a';
            $otherBefore = $this->snapshot($other);
            $this->fixture->connect($source);
            $voidPath = '/sales/cancel/'.$refs['sale_id'];
            $cancelPath = '/service-operations/sessions/'.$refs['cancel_session_id'].'/cancel';
            $baseline = $this->snapshot();

            $this->login($source, 'reader');
            $this->getJson($this->url($source, '/sales/init-params?page=list'))->assertOk()
                ->assertJsonPath('config.actions.cancel', false)
                ->assertJsonPath('config.cancellationPolicy.restoreStock', $refs['restore_stock_policy'])
                ->assertJsonPath('config.cancellationPolicy.automaticRefund', false);
            $this->patchJson($this->url($source, $voidPath), [])->assertForbidden();
            $this->patchJson($this->url($source, $cancelPath), ['reason' => 'Sin permiso'])->assertForbidden();
            $this->assertSame($baseline, $this->snapshot());
            $this->login($source, 'cashierOnly');
            $this->patchJson($this->url($source, $voidPath), [])->assertForbidden();
            $this->patchJson($this->url($source, $cancelPath), ['reason' => 'Sin permiso'])->assertForbidden();
            $this->assertSame($baseline, $this->snapshot());

            $this->login($source, 'operator');
            $this->getJson($this->url($source, '/sales/init-params?page=list'))->assertOk()
                ->assertJsonPath('config.actions.cancel', true);
            $this->patchJson($this->url($source, '/sales/cancel/99999999'), [])->assertForbidden();
            $this->patchJson($this->url($source, '/service-operations/sessions/99999999/cancel'), ['reason' => 'ID no disponible'])->assertUnprocessable();
            $this->patchJson($this->url($source, $cancelPath), ['reason' => ' '])->assertUnprocessable();
            $this->patchJson($this->url($source, '/service-operations/sessions/'.$refs['paid_session_id'].'/cancel'), ['reason' => 'Ya cobrada'])->assertUnprocessable();
            $this->assertSame($baseline, $this->snapshot());

            $this->login($source, 'outsideScope');
            $this->patchJson($this->url($source, $cancelPath), ['reason' => 'Fuera de alcance'])->assertUnprocessable()->assertJsonPath('msg', 'No tienes acceso operativo a esta sucursal.');
            $this->assertSame($baseline, $this->snapshot());
            $this->login($source, 'operator');

            // Service callers cannot bypass branch scope with a previously loaded model.
            $stale = SaleHeader::findOrFail($refs['sale_id']);
            try {
                SaleService::cancel($stale, $refs['users']['outsideScope']['id']);
                $this->fail('An out-of-scope service cancellation must be rejected.');
            } catch(AuthorizationException $error) {
                $this->assertStringContainsString('sucursales autorizadas', $error->getMessage());
            }
            $this->assertSame($baseline, $this->snapshot());

            // Void an old sale while a new attention occupies the same physical table.
            $liveBefore = $this->attentionState($refs['cancel_session_id']);
            $paidBefore = $this->attentionState($refs['paid_session_id']);
            $voided = $this->patchJson($this->url($source, $voidPath), [])->assertOk()
                ->assertJsonPath('bool', true)->assertJsonPath('sale.status', 'canceled')
                ->assertJsonPath('sale.restore_stock_policy_enabled', $refs['restore_stock_policy'])
                ->assertJsonPath('sale.stock_restored_on_cancellation', $refs['restore_stock_policy']);
            $this->assertStringContainsString('no registra una devolución de dinero en caja', $voided->json('msg'));
            $this->assertSame($liveBefore, $this->attentionState($refs['cancel_session_id']));
            $this->assertSame($paidBefore, $this->attentionState($refs['paid_session_id']));
            foreach(['cash_sessions', 'cash_movements', 'sale_payments', 'sale_taxes', 'series'] as $table) $this->assertSame($baseline[$table], $this->snapshot()[$table], $table.' must not be refunded or rewritten.');
            $this->assertSame((float) $refs['baseline_ledger'], (float) DB::table('cash_movements')->where('cash_session_id', $refs['cash_session_id'])->where('status', 'active')->sum('amount'));
            $this->assertSame((float) $refs['expected_void_stock'], (float) DB::table('warehouse_items')->where('id', $refs['stock_id'])->value('quantity'));
            $this->assertSame((float) $refs['expected_void_stock'] * 5, (float) DB::table('warehouse_items')->where('id', $refs['stock_id'])->value('inventory_value'));
            $this->assertSame(5.0, (float) DB::table('warehouse_items')->where('id', $refs['stock_id'])->value('average_cost'));
            $returns = DB::table('inventory_movements')->where('origin_type', 'sale_cancellation')->get();
            $this->assertCount($refs['restore_stock_policy'] ? 1 : 0, $returns);
            if($refs['restore_stock_policy']) {
                $this->assertSame($refs['sale_body_id'], (int) $returns[0]->origin_id);
                $this->assertSame((float) $refs['expected_quantity'], (float) $returns[0]->quantity_change);
                $this->assertSame($refs['warehouse_id'], (int) $returns[0]->warehouse_id);
            }
            $this->assertSame(1, DB::table('series_correlative_movements')->where('sale_header_id', $refs['sale_id'])->where('action', 'canceled')->count());
            $this->assertSame($refs['sale_sequential'], (int) DB::table('sales_header')->where('id', $refs['sale_id'])->value('sequential'));
            $afterVoid = $this->snapshot();
            $this->patchJson($this->url($source, $voidPath), [])->assertUnprocessable();
            try {
                SaleService::cancel($stale, $refs['users']['operator']['id']);
                $this->fail('A stale active object must not repeat the void.');
            } catch(DomainException $error) {
                $this->assertStringContainsString('ya fue anulada', $error->getMessage());
            }
            $this->assertSame($afterVoid, $this->snapshot());
            $this->assertBoardActive($source, $refs, $refs['cancel_session_id']);

            // Preserve completed history, but close every pending/in-progress detail and active pause.
            $completed = (array) DB::table('service_session_items')->where('id', $refs['cancel_item_id'])->sole();
            unset($completed['id']);
            $completed = array_replace($completed, ['name' => 'Detalle ya terminado', 'status' => 'completed', 'ended_at' => now()->subMinutes(1), 'duration_minutes' => 4]);
            $completedId = DB::table('service_session_items')->insertGetId($completed);
            $pending = array_replace($completed, ['name' => 'Detalle aún pendiente', 'status' => 'pending', 'started_at' => null, 'ended_at' => null, 'duration_minutes' => 0, 'preparation_status' => 'pending', 'preparation_started_at' => null]);
            $pendingId = DB::table('service_session_items')->insertGetId($pending);
            $completedBefore = (array) DB::table('service_session_items')->where('id', $completedId)->sole();
            $mainBefore = (array) DB::table('service_session_items')->where('id', $refs['cancel_item_id'])->sole();
            if($source === 'b') {
                $pause = ServiceOperationService::pause($refs['users']['operator']['id'], $refs['cancel_session_id'], $refs['cancel_item_id'], 'Pausa del detalle');
                DB::table('service_session_pauses')->where('id', $pause['id'])->update(['paused_at' => now()->subMinutes(1)]);
            }
            $beforeCancelFinancials = $this->financialState();
            $reason = 'Cancelación trazada '.strtoupper($source);
            $canceled = $this->patchJson($this->url($source, $cancelPath), ['reason' => $reason])->assertOk()
                ->assertJsonPath('data.status', 'canceled')->assertJsonPath('data.cancellation_reason', $reason);
            $session = (array) DB::table('service_sessions')->where('id', $refs['cancel_session_id'])->sole();
            $this->assertSame($session['canceled_at'], $session['ended_at']);
            $this->assertSame($refs['users']['operator']['id'], (int) $session['canceled_by']);
            $this->assertSame(Carbon::parse($session['started_at'])->diffInMinutes(Carbon::parse($session['ended_at'])), (int) $session['duration_minutes']);
            $this->assertNull($session['sale_header_id']);
            $this->assertSame($completedBefore, (array) DB::table('service_session_items')->where('id', $completedId)->sole());
            foreach([$refs['cancel_item_id'], $pendingId] as $detailId) {
                $detail = (array) DB::table('service_session_items')->where('id', $detailId)->sole();
                $this->assertSame('canceled', $detail['status']);
                $this->assertSame($session['canceled_at'], $detail['canceled_at']);
                $this->assertSame($session['ended_at'], $detail['ended_at']);
                $this->assertSame($refs['users']['operator']['id'], (int) $detail['canceled_by']);
            }
            $this->assertNull(DB::table('service_session_items')->where('id', $pendingId)->value('started_at'));
            $this->assertSame(0, (int) DB::table('service_session_items')->where('id', $pendingId)->value('duration_minutes'));
            $main = (array) DB::table('service_session_items')->where('id', $refs['cancel_item_id'])->sole();
            foreach(['quantity', 'unit_price', 'started_at', 'preparation_status', 'preparation_started_at', 'ready_at', 'delivered_at'] as $field) $this->assertSame($mainBefore[$field], $main[$field]);
            if($source === 'b') $this->assertGreaterThanOrEqual(1, (int) $main['paused_minutes']);
            $this->assertSame(0, DB::table('service_session_pauses')->where('service_session_id', $refs['cancel_session_id'])->where('status', 'active')->count());
            $this->assertSame(0, DB::table('service_session_events')->where('service_session_id', $refs['cancel_session_id'])->where('event_type', 'resumed')->count());
            $this->assertSame(1, DB::table('service_session_events')->where('service_session_id', $refs['cancel_session_id'])->where('event_type', 'canceled')->count());
            $this->assertSame($beforeCancelFinancials, $this->financialState());
            $this->assertBoardActive($source, $refs, null);
            $afterCancel = $this->snapshot();
            $this->patchJson($this->url($source, $cancelPath), ['reason' => $reason])->assertUnprocessable();
            $this->patchJson($this->url($source, '/service-operations/items/'.$refs['cancel_item_id'].'/preparation-status'), ['status' => 'ready'])->assertUnprocessable();
            $this->patchJson($this->url($source, '/service-operations/items/'.$refs['cancel_item_id'].'/start'), [])->assertUnprocessable();
            $this->patchJson($this->url($source, '/service-operations/items/'.$refs['cancel_item_id'].'/complete'), [])->assertUnprocessable();
            $this->assertSame($afterCancel, $this->snapshot());

            $pendingOpen = $this->postJson($this->url($source, '/service-operations/sessions'), ['branch_id' => $refs['branch_id'], 'service_station_id' => $refs['table_id'], 'item_id' => $refs['item_id'], 'quantity' => 1, 'session_type' => 'restaurant', 'start_immediately' => false])->assertOk();
            $pendingSessionId = (int) $pendingOpen->json('data.id');
            $pendingItemId = (int) $pendingOpen->json('data.items.0.id');
            $this->assertNull($pendingOpen->json('data.started_at'));
            $this->patchJson($this->url($source, '/service-operations/sessions/'.$pendingSessionId.'/cancel'), ['reason' => 'Cancelada antes de empezar'])->assertOk()->assertJsonPath('data.status', 'canceled')->assertJsonPath('data.duration_minutes', 0)->assertJsonPath('data.started_at', null);
            $this->assertSame(0, (int) DB::table('service_session_items')->where('id', $pendingItemId)->value('duration_minutes'));
            $this->assertSame('canceled', DB::table('service_session_items')->where('id', $pendingItemId)->value('status'));
            $this->assertSame($beforeCancelFinancials, $this->financialState());

            $itemSession = $this->postJson($this->url($source, '/service-operations/sessions'), ['branch_id' => $refs['branch_id'], 'service_station_id' => $refs['table_id'], 'item_id' => $refs['item_id'], 'quantity' => 1, 'session_type' => 'restaurant', 'start_immediately' => false])->assertOk();
            $itemSessionId = (int) $itemSession->json('data.id');
            $itemId = (int) $itemSession->json('data.items.0.id');
            $this->patchJson($this->url($source, '/service-operations/items/'.$itemId.'/start'), [])->assertOk()->assertJsonPath('data.status', 'in_progress');
            $this->getJson($this->url($source, '/service-operations/sessions/'.$itemSessionId))->assertOk()->assertJsonPath('data.status', 'in_progress');
            $this->patchJson($this->url($source, '/service-operations/items/'.$itemId.'/complete'), [])->assertOk()->assertJsonPath('data.status', 'completed');
            $completedApiBefore = (array) DB::table('service_session_items')->where('id', $itemId)->sole();
            $this->patchJson($this->url($source, '/service-operations/sessions/'.$itemSessionId.'/cancel'), ['reason' => 'Preservar un detalle completado'])->assertOk();
            $this->assertSame($completedApiBefore, (array) DB::table('service_session_items')->where('id', $itemId)->sole());
            $this->assertSame($beforeCancelFinancials, $this->financialState());
            $this->assertSame($otherBefore, $this->snapshot($other), 'The other tenant must remain unchanged.');
        }
    }

    private function attentionState(int $id): array {
        return ['session' => (array) DB::table('service_sessions')->where('id', $id)->first(), 'items' => DB::table('service_session_items')->where('service_session_id', $id)->orderBy('id')->get()->toJson(), 'events' => DB::table('service_session_events')->where('service_session_id', $id)->orderBy('id')->get()->toJson(), 'pauses' => DB::table('service_session_pauses')->where('service_session_id', $id)->orderBy('id')->get()->toJson()];
    }

    private function financialState(): array {
        $result = [];
        foreach(['sales_header', 'sales_body', 'sale_payments', 'sale_taxes', 'series', 'series_correlative_movements', 'cash_sessions', 'cash_movements', 'warehouse_items', 'inventory_movements'] as $table) $result[$table] = DB::table($table)->orderBy('id')->get()->toJson();

        return $result;
    }

    private function snapshot(?string $source = null): array {
        if($source !== null) $this->fixture->connect($source);
        $state = $this->financialState();
        foreach(['service_sessions', 'service_session_items', 'service_session_events', 'service_session_pauses', 'business_audit_logs', 'roles', 'role_sub_sections', 'role_branches', 'role_cash_registers'] as $table) $state[$table] = DB::table($table)->orderBy('id')->get()->toJson();

        return $state;
    }

    private function assertBoardActive(string $source, array $refs, ?int $id): void {
        $board = $this->getJson($this->url($source, '/service-operations/board?branch_id='.$refs['branch_id'].'&service_floor_id='.$refs['floor_id']))->assertOk();
        $station = collect($board->json('data.stations'))->firstWhere('id', $refs['table_id']);
        $this->assertSame($id, $station['active_session']['id'] ?? null);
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
