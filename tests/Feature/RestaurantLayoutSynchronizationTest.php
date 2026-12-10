<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\System\Operations\{ServiceOperationActions, ServiceOperationConfigService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Support\Facades\{Cache, DB};
use Tests\Support\{BranchRestaurantLayoutFixture, CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

/** All reads and writes use nonce-guarded private databases, never Demo. */
final class RestaurantLayoutSynchronizationTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private ?string $loggedSource = null;
    private array $refs = [];

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        $this->refs = (new BranchRestaurantLayoutFixture)->seed($this->fixture, true);
        foreach(['a', 'b'] as $source) {
            $this->fixture->connect($source);
            $refs = $this->refs[$source];
            $actor = $refs['users']['operator']['id'];
            DB::table('service_sessions')->where('id', $refs['busy_session_id'])->update(['status' => 'in_progress', 'started_at' => now()->subMinutes(12), 'observation' => 'No perder la atención '.strtoupper($source)]);
            $item = DB::table('items')->insertGetId(['internal_code' => 'SYNC-'.strtoupper($source), 'name' => 'Pedido '.strtoupper($source), 'price' => 12.5, 'currency_id' => DB::table('currencies')->value('id'), 'type' => 'product', 'status' => 'active']);
            $detail = DB::table('service_session_items')->insertGetId(['service_session_id' => $refs['busy_session_id'], 'item_id' => $item, 'assigned_user_id' => $actor, 'name' => 'Pedido '.strtoupper($source), 'item_type' => 'product', 'quantity' => 2, 'unit_price' => 12.5, 'status' => 'pending', 'preparation_status' => 'preparing', 'preparation_started_at' => now()->subMinutes(3), 'observation' => 'Sin modificar el pedido', 'created_by' => $actor]);
            DB::table('service_session_events')->insert(['service_session_id' => $refs['busy_session_id'], 'service_session_item_id' => $detail, 'user_id' => $actor, 'event_type' => 'preparation_status_changed', 'previous_status' => 'pending', 'new_status' => 'preparing', 'note' => 'Pedido en preparación', 'metadata' => json_encode(['fixture' => 'layout-sync'], JSON_THROW_ON_ERROR)]);
            $this->refs[$source]['detail_id'] = $detail;
        }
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

    public function test_configuration_refreshes_board_and_open_attention_without_changing_orders_permissions_or_tenant(): void {
        foreach(['a', 'b'] as $source) {
            $refs = $this->refs[$source];
            $label = strtoupper($source);
            $boardPath = '/service-operations/board?'.http_build_query(['branch_id' => $refs['branch_id'], 'service_floor_id' => $refs['floor_id']]);
            $detailPath = '/service-operations/sessions/'.$refs['busy_session_id'];
            $configPath = '/branches/'.$refs['branch_id'].'/restaurant-layout';
            $this->login($source, 'operator');
            $before = $this->operationalSnapshot();
            $this->getJson($this->url($source, $boardPath))->assertOk()->assertJsonPath('data.stations.0.name', 'Mesa existente '.$label)->assertJsonPath('data.stations.0.active_session.id', $refs['busy_session_id']);
            $this->getJson($this->url($source, $detailPath))->assertOk()->assertJsonPath('data.station.name', 'Mesa existente '.$label)->assertJsonPath('data.items.0.preparation_status', 'preparing');

            $this->login($source, 'configManager');
            $floor = ['code' => 'RENAMED-F-'.$label, 'name' => 'Salón renovado '.$label, 'level_number' => 2, 'sort_order' => 1, 'background_color' => '#e8f7f2', 'status' => 'active'];
            $material = $source === 'a' ? 'glass' : 'plastic';
            $table = ['code' => 'RENAMED-T-'.$label, 'name' => 'Mesa renovada '.$label, 'service_floor_id' => $refs['floor_id'], 'station_type' => 'table', 'capacity' => 8, 'position_x' => 33.25, 'position_y' => 64.5, 'color' => '#10b981', 'material' => $material, 'shape' => 'square', 'status' => 'active'];
            $this->patchJson($this->url($source, $configPath.'/floors/'.$refs['floor_id']), $floor)->assertOk();
            $this->patchJson($this->url($source, $configPath.'/tables/'.$refs['table_id']), $table)->assertOk()->assertJsonPath('data.material', $material);
            $this->patchJson($this->url($source, $configPath.'/tables/'.$refs['table_id'].'/layout'), ['position_x' => 41.5, 'position_y' => 72.25, 'color' => '#8b5cf6', 'shape' => 'rectangle'])->assertOk()->assertJsonPath('data.material', $material);
            $this->getJson($this->url($source, $boardPath))->assertForbidden();
            $this->assertSame($before, $this->operationalSnapshot());

            $this->login($source, 'operator');
            // Identical URLs after an earlier read must resolve current configuration, not a cached layout.
            foreach(range(1, 2) as $_) {
                $board = $this->getJson($this->url($source, $boardPath))->assertOk()->assertJsonPath('data.selected_floor_id', $refs['floor_id']);
                $this->assertSame('Salón renovado '.$label, collect($board->json('data.floors'))->firstWhere('id', $refs['floor_id'])['name']);
                $board->assertJsonPath('data.stations.0.name', 'Mesa renovada '.$label)->assertJsonPath('data.stations.0.code', 'RENAMED-T-'.$label)->assertJsonPath('data.stations.0.capacity', 8)->assertJsonPath('data.stations.0.color', '#8b5cf6')->assertJsonPath('data.stations.0.shape', 'rectangle')->assertJsonPath('data.stations.0.floor.background_color', '#e8f7f2')->assertJsonPath('data.stations.0.active_session.id', $refs['busy_session_id'])->assertJsonPath('data.stations.0.active_session.status', 'in_progress')->assertJsonPath('data.stations.0.active_session.items.0.id', $refs['detail_id'])->assertJsonPath('data.stations.0.active_session.items.0.preparation_status', 'preparing');
                $board->assertJsonPath('data.stations.0.material', $material);
                $this->assertSame(41.5, (float) $board->json('data.stations.0.position_x'));
                $this->assertSame(72.25, (float) $board->json('data.stations.0.position_y'));
                $this->getJson($this->url($source, $detailPath))->assertOk()->assertJsonPath('data.station.name', 'Mesa renovada '.$label)->assertJsonPath('data.station.capacity', 8)->assertJsonPath('data.station.material', $material)->assertJsonPath('data.status', 'in_progress')->assertJsonPath('data.reference', 'BUSY-LAYOUT-'.$label)->assertJsonPath('data.items.0.name', 'Pedido '.$label)->assertJsonPath('data.items.0.preparation_status', 'preparing')->assertJsonPath('data.events.0.note', 'Pedido en preparación');
            }
            $this->getJson($this->url($source, $configPath))->assertForbidden();
            $this->getJson($this->url($source, '/service-operations/board?branch_id='.$refs['outside_branch_id']))->assertForbidden();
            $this->assertSame($before, $this->operationalSnapshot());

            $this->login($source, 'reader');
            $this->getJson($this->url($source, $detailPath))->assertOk()->assertJsonPath('data.station.name', 'Mesa renovada '.$label);
            $this->patchJson($this->url($source, $configPath.'/tables/'.$refs['table_id']), $table)->assertForbidden();
            $this->patchJson($this->url($source, '/service-operations/sessions/'.$refs['busy_session_id'].'/cancel'), ['reason' => 'No permitido'])->assertForbidden();

            $this->login($source, 'configManager');
            foreach([['status' => 'inactive'], ['service_floor_id' => $refs['second_floor_id']], ['station_type' => 'booth']] as $change) $this->patchJson($this->url($source, $configPath.'/tables/'.$refs['table_id']), array_replace($table, $change))->assertUnprocessable();
            $this->patchJson($this->url($source, $configPath.'/floors/'.$refs['floor_id']), array_replace($floor, ['status' => 'inactive']))->assertUnprocessable();
            $this->assertSame($before, $this->operationalSnapshot());
        }
    }

    public function test_board_recovers_a_retired_selected_floor_only_within_authorized_branch(): void {
        foreach(['a', 'b'] as $source) {
            $refs = $this->refs[$source];
            $path = '/service-operations/board?branch_id='.$refs['branch_id'].'&service_floor_id=';
            $this->login($source, 'operator');
            $before = $this->operationalSnapshot();
            $this->getJson($this->url($source, $path.$refs['second_floor_id']))->assertOk()->assertJsonPath('data.selected_floor_id', $refs['second_floor_id'])->assertJsonPath('data.stations.0.id', $refs['second_table_id']);
            $this->login($source, 'configManager');
            $this->patchJson($this->url($source, '/branches/'.$refs['branch_id'].'/restaurant-layout/floors/'.$refs['second_floor_id']), ['code' => 'SEED-'.$refs['second_floor_id'].'-'.strtoupper($source), 'name' => 'Terraza existente '.strtoupper($source), 'level_number' => 1, 'sort_order' => 2, 'status' => 'inactive'])->assertOk();
            $this->login($source, 'operator');
            foreach([$refs['second_floor_id'], $refs['outside_floor_id'], 9999999] as $unavailable) {
                $board = $this->getJson($this->url($source, $path.$unavailable))->assertOk()->assertJsonPath('data.selected_floor_id', $refs['floor_id'])->assertJsonPath('data.stations.0.id', $refs['table_id'])->assertJsonPath('data.stations.0.active_session.id', $refs['busy_session_id']);
                $this->assertCount(1, $board->json('data.floors'));
                $this->assertSame([$refs['floor_id']], array_column($board->json('data.floors'), 'id'));
            }
            $this->assertSame($before, $this->operationalSnapshot());
        }
    }

    public function test_actions_follow_actual_routes_and_refresh_after_revocation_without_caching_or_tenant_leakage(): void {
        $none = ['openSession' => false, 'operate' => false, 'preparation' => false, 'checkout' => false];
        $operation = array_replace($none, ['openSession' => true, 'operate' => true, 'preparation' => true]);
        foreach(['a', 'b'] as $source) {
            $refs = $this->refs[$source];
            $board = '/service-operations/board?branch_id='.$refs['branch_id'].'&service_floor_id='.$refs['floor_id'];
            $this->login($source, 'reader');
            $before = $this->operationalSnapshot();
            $this->getJson($this->url($source, '/service-operations/init-params?page=restaurant'))->assertOk()->assertJsonPath('config.actions', $none);
            $this->getJson($this->url($source, $board))->assertOk()->assertJsonPath('data.actions', $none);
            $this->postJson($this->url($source, '/service-operations/sessions'), ['branch_id' => $refs['branch_id'], 'session_type' => 'restaurant'])->assertForbidden();
            $this->patchJson($this->url($source, '/service-operations/sessions/'.$refs['busy_session_id'].'/start'))->assertForbidden();
            $this->patchJson($this->url($source, '/service-operations/items/'.$refs['detail_id'].'/preparation-status'), ['status' => 'ready'])->assertForbidden();
            $this->get($this->url($source, '/sales/pos'))->assertForbidden();

            $this->login($source, 'configManager');
            $this->getJson($this->url($source, '/service-operations/init-params?page=restaurant'))->assertForbidden();
            $this->assertSame($none, ServiceOperationConfigService::getInitParams('restaurant', $refs['users']['configManager']['id'])->config->actions);
            $this->assertSame($none, ServiceOperationActions::forActor(99999999));
            $this->assertSame(array_fill_keys(array_keys($none), true), ServiceOperationActions::forActor($refs['admin']['id']));

            $this->login($source, 'operator');
            $actor = $refs['users']['operator']['id'];
            $role = $refs['users']['operator']['role_id'];
            $this->getJson($this->url($source, '/service-operations/init-params?page=restaurant'))->assertOk()->assertJsonPath('config.actions', $operation);
            $this->getJson($this->url($source, $board))->assertOk()->assertJsonPath('data.actions', $operation);
            $cacheKey = ServiceOperationConfigService::cacheKey('restaurant', $actor);
            $this->assertNotNull(Cache::get($cacheKey));
            $this->assertObjectNotHasProperty('actions', Cache::get($cacheKey)->config);
            $cached = json_encode(Cache::get($cacheKey), JSON_THROW_ON_ERROR);

            // Only this test's private role changes; the reference config deliberately stays warm.
            $salesModule = (int) DB::table('sub_sections')->where('dom_route', 'sales.pos')->value('id');
            $posModule = (int) DB::table('sub_sections')->where('dom_route', 'restaurant_pos.index')->value('id');
            DB::table('role_sub_sections')->insert(['role_id' => $role, 'sub_section_id' => $salesModule, 'actions' => json_encode(['operate'], JSON_THROW_ON_ERROR), 'status' => 'active']);
            RolePermissionService::clearRoleCache($role);
            $checkout = array_replace($operation, ['checkout' => true]);
            $this->getJson($this->url($source, '/service-operations/init-params?page=restaurant'))->assertOk()->assertJsonPath('config.actions', $checkout);
            $this->getJson($this->url($source, $board))->assertOk()->assertJsonPath('data.actions', $checkout);
            $this->get($this->url($source, '/sales/pos'))->assertOk();

            DB::table('role_sub_sections')->where('role_id', $role)->where('sub_section_id', $salesModule)->delete();
            DB::table('role_sub_sections')->where('role_id', $role)->where('sub_section_id', $posModule)->update(['actions' => json_encode(['view', 'create'], JSON_THROW_ON_ERROR)]);
            RolePermissionService::clearRoleCache($role);
            $this->getJson($this->url($source, '/service-operations/init-params?page=restaurant'))->assertOk()->assertJsonPath('config.actions', $none);
            $this->getJson($this->url($source, $board))->assertOk()->assertJsonPath('data.actions', $none);
            $this->postJson($this->url($source, '/service-operations/sessions'), ['branch_id' => $refs['branch_id'], 'session_type' => 'restaurant'])->assertForbidden();
            $this->patchJson($this->url($source, '/service-operations/sessions/'.$refs['busy_session_id'].'/start'))->assertForbidden();
            $this->patchJson($this->url($source, '/service-operations/items/'.$refs['detail_id'].'/preparation-status'), ['status' => 'ready'])->assertForbidden();
            $this->get($this->url($source, '/sales/pos'))->assertForbidden();
            $this->assertSame($cached, json_encode(Cache::get($cacheKey), JSON_THROW_ON_ERROR));

            DB::table('role_sub_sections')->where('role_id', $role)->where('sub_section_id', $posModule)->update(['actions' => json_encode(['view', 'create', 'operate'], JSON_THROW_ON_ERROR)]);
            RolePermissionService::clearRoleCache($role);
            $this->assertSame($before, $this->operationalSnapshot());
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

    private function operationalSnapshot(): array {
        $result = [];
        foreach(['service_sessions', 'service_session_items', 'service_session_events', 'service_session_pauses', 'cash_registers', 'cash_sessions', 'cash_movements', 'cash_session_payments', 'cash_session_inventory_counts', 'misc_expenses', 'sales_header', 'warehouse_items', 'business_audit_logs', 'roles', 'role_sub_sections', 'role_branches'] as $table) $result[$table] = DB::table($table)->orderBy('id')->get()->toJson();

        return $result;
    }
}
