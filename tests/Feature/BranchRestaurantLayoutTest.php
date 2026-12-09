<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\System\Organizations\Companies\{CompanySectionService};
use Illuminate\Support\Facades\{DB};
use Tests\Support\{BranchRestaurantLayoutFixture, CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

/** Every database touched by this class belongs to its guarded private fixture. */
final class BranchRestaurantLayoutTest extends TestCase {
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

    public function test_branch_layout_crud_keeps_permissions_navigation_and_both_tenants_separate_without_operational_writes(): void {
        foreach(['a', 'b'] as $source) {
            $this->login($source, 'configManager');
            $refs = $this->refs[$source];
            $path = '/branches/'.$refs['branch_id'].'/restaurant-layout';
            $before = $this->operationalSnapshot();
            $layout = $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('bool', true)->assertJsonPath('data.branch.name', $refs['branch_name']);
            $layout->assertJsonPath('data.actions.create', true)->assertJsonPath('data.actions.update', true);
            $this->assertSame(['Salón '.strtoupper($source), 'Terraza existente '.strtoupper($source)], array_column($layout->json('data.floors'), 'name'));
            foreach($layout->json('data.tables') as $row) foreach(['active_session', 'sessions', 'customer', 'items', 'created_at', 'created_by', 'updated_at', 'updated_by'] as $key) $this->assertArrayNotHasKey($key, $row);
            $this->assertTrue((bool) collect($layout->json('data.tables'))->firstWhere('id', $refs['table_id'])['has_active_session']);
            $role = $refs['users']['configManager']['role_id'];
            $this->assertTrue(CompanySectionService::getSections($role)->flatMap->subSections->contains('id', 105));
            $this->assertFalse(CompanySectionService::getNavigationSections($role)->flatMap->subSections->contains('id', 105));
            $this->get($this->url($source, '/service-operations/restaurant'))->assertForbidden();
            $this->getJson($this->url($source, '/branches/'.$refs['outside_branch_id'].'/restaurant-layout'))->assertNotFound();

            $floorPayload = $this->floor('NEW-'.$source, 'Piso nuevo '.strtoupper($source)) + ['description' => 'Descripción inicial del piso'];
            $floor = (int) $this->postJson($this->url($source, $path.'/floors'), $floorPayload)->assertCreated()->assertJsonPath('bool', true)->json('data.id');
            $this->assertGreaterThan(0, $floor);
            $tablePayload = $this->table($floor, 'NEW-T-'.$source, 'Mesa nueva '.strtoupper($source)) + ['description' => 'Descripción inicial de la mesa'];
            $table = (int) $this->postJson($this->url($source, $path.'/tables'), $tablePayload)->assertCreated()->assertJsonPath('bool', true)->json('data.id');
            $this->assertGreaterThan(0, $table);
            $this->patchJson($this->url($source, $path.'/floors/'.$floor), array_replace($floorPayload, ['name' => 'Piso editado '.strtoupper($source), 'description' => null]))->assertOk();
            $this->patchJson($this->url($source, $path.'/tables/'.$table), array_replace($tablePayload, ['name' => 'Mesa editada '.strtoupper($source), 'capacity' => 6, 'description' => null]))->assertOk();
            $this->patchJson($this->url($source, $path.'/tables/'.$table.'/layout'), ['service_floor_id' => $floor, 'position_x' => 37.25, 'position_y' => 62.5, 'color' => '#10b981', 'shape' => 'square'])->assertOk();
            $this->assertNull(DB::table('service_floors')->where('id', $floor)->value('description'));
            $stored = DB::table('service_stations')->where('id', $table)->sole();
            $this->assertNull($stored->description);
            $this->assertSame($refs['branch_id'], (int) $stored->branch_id);
            $this->assertSame($floor, (int) $stored->service_floor_id);
            $this->assertSame('37.250', number_format((float) $stored->position_x, 3, '.', ''));
            $this->assertSame('62.500', number_format((float) $stored->position_y, 3, '.', ''));
            $this->assertSame($refs['users']['configManager']['id'], (int) $stored->created_by);
            $this->assertSame($refs['users']['configManager']['id'], (int) $stored->updated_by);
            $this->assertNotEmpty($stored->updated_at);
            $foreign = $this->refs[$source === 'a' ? 'b' : 'a'];
            $this->patchJson($this->url($source, $path.'/floors/'.$foreign['floor_id']), $floorPayload)->assertNotFound();
            $this->patchJson($this->url($source, $path.'/tables/'.$foreign['table_id']), $tablePayload)->assertNotFound();
            $this->patchJson($this->url($source, $path.'/tables/'.$refs['outside_table_id'].'/layout'), ['position_x' => 50])->assertNotFound();
            $this->assertSame($before, $this->operationalSnapshot());

            $this->login($source, 'reader');
            $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('data.actions.create', false)->assertJsonPath('data.actions.update', false);
            $this->postJson($this->url($source, $path.'/floors'), $floorPayload)->assertForbidden();
            $this->patchJson($this->url($source, $path.'/tables/'.$table.'/layout'), ['position_x' => 20])->assertForbidden();
            $this->login($source, 'creatorOnly');
            $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('data.actions.create', true)->assertJsonPath('data.actions.update', false);
            $this->patchJson($this->url($source, $path.'/floors/'.$floor), $floorPayload)->assertForbidden();
            $this->login($source, 'editorOnly');
            $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('data.actions.create', false)->assertJsonPath('data.actions.update', true);
            $this->postJson($this->url($source, $path.'/tables'), $tablePayload)->assertForbidden();
            $this->login($source, 'operator');
            $this->get($this->url($source, '/service-operations/restaurant'))->assertOk();
            $board = $this->getJson($this->url($source, '/service-operations/board').'?'.http_build_query(['branch_id' => $refs['branch_id'], 'service_floor_id' => $floor]))->assertOk();
            $this->assertSame('Piso editado '.strtoupper($source), collect($board->json('data.floors'))->firstWhere('id', $floor)['name']);
            $this->assertSame('Mesa editada '.strtoupper($source), $board->json('data.stations.0.name'));
            $this->getJson($this->url($source, $path))->assertForbidden();
            foreach(['/service-operations/floors', '/service-operations/stations'] as $legacy) $this->postJson($this->url($source, $legacy), [])->assertStatus(405);
            foreach(['/service-operations/floors/'.$floor, '/service-operations/stations/'.$table, '/service-operations/stations/'.$table.'/layout'] as $legacy) $this->patchJson($this->url($source, $legacy), [])->assertNotFound();
            $this->assertSame($before, $this->operationalSnapshot());
            $this->login($source, 'branchesOnly');
            $this->getJson($this->url($source, $path))->assertForbidden();
            $this->login($source, 'configManager');
            DB::table('branches')->where('id', $refs['branch_id'])->update(['status' => 'inactive']);
            $this->getJson($this->url($source, $path))->assertOk()->assertJsonPath('data.actions', ['view' => true, 'create' => false, 'update' => false]);
            $this->postJson($this->url($source, $path.'/floors'), $this->floor('INACTIVE-'.$source, 'Piso bloqueado'))->assertUnprocessable()->assertJsonPath('bool', false);
            DB::table('branches')->where('id', $refs['branch_id'])->update(['status' => 'active']);
            $this->assertSame($before, $this->operationalSnapshot());
        }
    }

    public function test_active_attention_guards_and_path_validation_keep_sessions_and_finances_unchanged(): void {
        foreach(['a', 'b'] as $source) {
            $this->login($source, 'configManager');
            $refs = $this->refs[$source];
            $path = '/branches/'.$refs['branch_id'].'/restaurant-layout';
            $before = $this->operationalSnapshot();
            $floor = $this->floor('SEED-'.$refs['floor_id'].'-'.strtoupper($source), 'Salón '.strtoupper($source));
            $table = $this->table($refs['floor_id'], 'SEED-T-'.$refs['table_id'].'-'.strtoupper($source), 'Mesa existente '.strtoupper($source));
            $this->postJson($this->url($source, $path.'/floors'), [])->assertUnprocessable()->assertJsonValidationErrors(['code', 'name', 'level_number']);
            foreach(['branch_id' => $refs['branch_id'], 'company_id' => 1, 'tenant_id' => 'foreign'] as $field => $value) $this->postJson($this->url($source, $path.'/floors'), $floor + [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->postJson($this->url($source, $path.'/floors'), $floor + ['branch_id' => $refs['outside_branch_id']])->assertForbidden();
            $this->patchJson($this->url($source, $path.'/floors/'.$refs['floor_id']), array_replace($floor, ['status' => 'inactive']))->assertUnprocessable();
            foreach([['status' => 'inactive'], ['service_floor_id' => $refs['second_floor_id']], ['station_type' => 'booth']] as $change) $this->patchJson($this->url($source, $path.'/tables/'.$refs['table_id']), array_replace($table, $change))->assertUnprocessable();
            $this->patchJson($this->url($source, $path.'/tables/'.$refs['table_id'].'/layout'), ['service_floor_id' => $refs['second_floor_id']])->assertUnprocessable();
            $this->postJson($this->url($source, $path.'/tables'), array_replace($table, ['code' => 'FOREIGN-FLOOR', 'service_floor_id' => $refs['outside_floor_id']]))->assertNotFound();
            $this->patchJson($this->url($source, $path.'/tables/'.$refs['table_id'].'/layout'), ['position_x' => 101])->assertUnprocessable()->assertJsonValidationErrors('position_x');
            $this->patchJson($this->url($source, $path.'/tables/'.$refs['table_id']), array_replace($table, ['name' => 'Mesa ocupada corregida '.strtoupper($source), 'capacity' => 6]))->assertOk();
            $this->patchJson($this->url($source, $path.'/tables/'.$refs['table_id'].'/layout'), ['position_x' => 45, 'position_y' => 55, 'color' => '#10b981', 'shape' => 'square'])->assertOk();
            $emptyFloor = $this->floor('SEED-'.$refs['second_floor_id'].'-'.strtoupper($source), 'Terraza existente '.strtoupper($source));
            $this->patchJson($this->url($source, $path.'/floors/'.$refs['second_floor_id']), array_replace($emptyFloor, ['status' => 'inactive']))->assertOk();
            $this->assertSame($before, $this->operationalSnapshot());
            $this->login($source, 'operator');
            $this->postJson($this->url($source, '/service-operations/sessions'), ['branch_id' => $refs['branch_id'], 'service_station_id' => $refs['second_table_id'], 'session_type' => 'restaurant'])->assertUnprocessable();
            $this->assertSame($before, $this->operationalSnapshot());
        }
    }

    private function floor(string $code, string $name): array {
        return ['code' => $code, 'name' => $name, 'level_number' => 2, 'sort_order' => 3, 'background_color' => '#f7f8fa', 'status' => 'active'];
    }

    private function table(int $floor, string $code, string $name): array {
        return ['code' => $code, 'name' => $name, 'service_floor_id' => $floor, 'station_type' => 'table', 'capacity' => 4, 'position_x' => 25, 'position_y' => 35, 'color' => '#2899e5', 'shape' => 'round', 'status' => 'active'];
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
