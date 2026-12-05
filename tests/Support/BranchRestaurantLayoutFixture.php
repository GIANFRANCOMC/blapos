<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\System\Organizations\{User};
use Illuminate\Support\Facades\{DB};
use RuntimeException;

/** Small, tenant-isolated layout without sales, payments or UI service sessions. */
final class BranchRestaurantLayoutFixture {
    public function seed(CustomerTransferTenantFixture $fixture, bool $withBusyTable = false): array {
        if(!app()->environment('testing')) throw new RuntimeException('Layout fixtures require testing.');
        $tenants = [];
        foreach(['a', 'b'] as $source) {
            $fixture->connect($source);
            $db = DB::connection();
            if($db->table('service_floors')->exists() || $db->table('service_stations')->exists() || $db->table('service_sessions')->exists()) throw new RuntimeException('A new empty layout lease is required.');
            $label = strtoupper($source);
            $admin = User::where('email', 'admin@example.test')->firstOrFail();
            $branch = (int) $db->table('branches')->value('id');
            $db->table('branches')->where('id', $branch)->update(['name' => 'Restaurante QA '.$label]);
            $outsideRow = (array) $db->table('branches')->where('id', $branch)->sole();
            unset($outsideRow['id']);
            $outsideRow['internal_code'] = 'LAYOUT-OUT-'.$label;
            $outsideRow['name'] = 'Sucursal ajena '.$label;
            $outside = (int) $db->table('branches')->insertGetId($outsideRow);
            $branchModule = (int) $db->table('sub_sections')->where('dom_route', 'branches.index')->value('id');
            $posModule = (int) $db->table('sub_sections')->where('dom_route', 'restaurant_pos.index')->value('id');
            if(!$branchModule || !$posModule) throw new RuntimeException('Missing module identities.');
            $users = [];
            foreach([
                'configManager' => [$branchModule => ['view'], $posModule => ['create', 'update']],
                'operator' => [$posModule => ['view', 'create', 'operate']],
                'reader' => [$branchModule => ['view'], $posModule => ['view']],
                'creatorOnly' => [$branchModule => ['view'], $posModule => ['create']],
                'editorOnly' => [$branchModule => ['view'], $posModule => ['update']],
                'branchesOnly' => [$branchModule => ['view']],
            ] as $kind => $grants) {
                $role = (int) $db->table('roles')->insertGetId(['slug' => 'layout-'.$kind, 'name' => 'QA '.$kind, 'is_full_access' => false, 'branch_scope_mode' => 'restricted', 'cash_register_scope_mode' => 'all', 'status' => 'active']);
                foreach($grants as $module => $actions) $db->table('role_sub_sections')->insert(['role_id' => $role, 'sub_section_id' => $module, 'actions' => json_encode($actions, JSON_THROW_ON_ERROR), 'status' => 'active']);
                $db->table('role_branches')->insert(['role_id' => $role, 'branch_id' => $branch, 'status' => 'active']);
                $actor = $admin->replicate();
                $actor->role_id = $role;
                $actor->email = $kind.'@example.test';
                $actor->name = 'QA '.$kind.' '.$label;
                $actor->document_number = '970010'.str_pad((string) (count($users) + 1), 2, '0', STR_PAD_LEFT);
                $actor->password = 'password';
                $actor->save();
                $users[$kind] = ['id' => (int) $actor->id, 'email' => $actor->email, 'role_id' => $role, 'grants' => $grants];
            }
            [$floor, $secondFloor, $outsideFloor, $table, $outsideTable] = $source === 'a' ? [1, 2, 3, 1, 3] : [10, 11, 30, 10, 30];
            foreach([[$floor, $branch, 'Salón '.$label], [$secondFloor, $branch, 'Terraza existente '.$label], [$outsideFloor, $outside, 'Piso ajeno '.$label]] as [$id, $branchId, $name]) $db->table('service_floors')->insert(['id' => $id, 'branch_id' => $branchId, 'code' => 'SEED-'.$id.'-'.$label, 'name' => $name, 'level_number' => 1, 'sort_order' => $id, 'background_color' => '#f7f8fa', 'status' => 'active', 'created_by' => $admin->id, 'created_at' => now()->subDay()]);
            foreach([[$table, $branch, $floor, 'Mesa existente '.$label], [$secondFloor, $branch, $secondFloor, 'Mesa secundaria '.$label], [$outsideTable, $outside, $outsideFloor, 'Mesa ajena '.$label]] as [$id, $branchId, $floorId, $name]) $db->table('service_stations')->insert(['id' => $id, 'branch_id' => $branchId, 'service_floor_id' => $floorId, 'code' => 'SEED-T-'.$id.'-'.$label, 'name' => $name, 'station_type' => 'table', 'capacity' => 4, 'position_x' => '15.000', 'position_y' => '20.000', 'color' => '#2899e5', 'shape' => 'round', 'status' => 'active', 'created_by' => $admin->id, 'created_at' => now()->subDay()]);
            $session = null;
            if($withBusyTable) $session = (int) $db->table('service_sessions')->insertGetId(['branch_id' => $branch, 'service_station_id' => $table, 'opened_by' => $users['operator']['id'], 'reference' => 'BUSY-LAYOUT-'.$label, 'session_type' => 'restaurant', 'status' => 'pending', 'created_by' => $users['operator']['id']]);
            $tenants[$source] = ['slug' => $fixture->tenant($source)['slug'], 'branches_url' => $fixture->url($source, '/branches'), 'pos_url' => $fixture->url($source, '/service_operations/restaurant'), 'branch_id' => $branch, 'branch_name' => 'Restaurante QA '.$label, 'outside_branch_id' => $outside, 'floor_id' => $floor, 'second_floor_id' => $secondFloor, 'outside_floor_id' => $outsideFloor, 'table_id' => $table, 'second_table_id' => $secondFloor, 'outside_table_id' => $outsideTable, 'busy_session_id' => $session, 'admin' => ['id' => (int) $admin->id, 'email' => $admin->email], 'users' => $users,
                'ui' => ['floor_code' => 'QA-NEW-FLOOR', 'floor_name' => 'Terraza QA A', 'floor_updated_code' => 'QA-EDIT-FLOOR', 'floor_updated_name' => 'Terraza editada A', 'table_code' => 'QA-NEW-TABLE', 'table_name' => 'Mesa QA A', 'table_updated_code' => 'QA-EDIT-TABLE', 'table_updated_name' => 'Mesa editada A']];
        }

        return $tenants;
    }
}
