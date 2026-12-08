<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Catalogs\{Brand, Category, Item, RecipeDish};
use App\Models\System\Organizations\{User};
use Illuminate\Support\Facades\{DB};
use Maatwebsite\Excel\Facades\{Excel};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

final class CatalogStatusFiltersTenantIsolationTest extends TestCase {
    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;
    private ?string $loggedSource = null;

    protected function setUp(): void {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('blapos_testing', config('database.connections.mysql.database'));
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();
        $this->withoutVite();
    }

    protected function tearDown(): void {
        try { $this->fixture?->destroy(); }
        finally { $this->httpTrust?->restore(); parent::tearDown(); }
    }

    public function test_status_filters_and_export_selection_stay_in_the_authenticated_tenant_for_identical_local_ids(): void {
        $identifiers = [];
        foreach(['a' => 'active', 'b' => 'inactive'] as $source => $status) {
            $this->fixture->connect($source);
            foreach(['products' => 'product', 'services' => 'service', 'subscriptions' => 'subscription'] as $resource => $type) {
                $item = Item::create(['internal_code' => 'TENANT-STATUS-'.$type, 'name' => 'Estado tenant '.$source,
                    'currency_id' => DB::table('currencies')->value('id'), 'price' => 10, 'type' => $type, 'status' => $status]);
                $identifiers[$resource][$source] = $item->id;
                if($resource === 'products') {
                    $recipe = RecipeDish::create(['item_id' => $item->id, 'yield_quantity' => 1, 'status' => $status]);
                    $identifiers['recipes'][$source] = $recipe->id;
                }
            }
            foreach(['brands' => Brand::class, 'categories' => Category::class] as $resource => $model) {
                $record = $model::create(['internal_code' => 'TENANT-STATUS', 'name' => 'Estado tenant '.$source, 'status' => $status]);
                $identifiers[$resource][$source] = $record->id;
            }
        }
        foreach($identifiers as $ids) $this->assertSame($ids['a'], $ids['b']);
        $prefixes = ['products' => 'productos', 'services' => 'servicios', 'subscriptions' => 'membresias', 'brands' => 'marcas', 'categories' => 'categorias'];
        $this->freezeTime();
        foreach(['a' => 'active', 'b' => 'inactive'] as $source => $status) {
            $this->login($source);
            $otherStatus = $status === 'active' ? 'inactive' : 'active';
            foreach($identifiers as $resource => $ids) {
                $filters = ['filter_by' => 'name', 'word' => 'Estado tenant', 'status' => $status, 'sort_direction' => 'desc', 'per_page' => 1];
                $this->read($source, "/{$resource}/list?".http_build_query($filters))->assertOk()
                    ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $ids[$source]);
                $this->read($source, "/{$resource}/list?status={$otherStatus}")->assertOk()->assertJsonPath('total', 0);
                if($resource === 'recipes') continue;
                Excel::fake();
                $this->read($source, "/{$resource}/export?".http_build_query($filters))->assertOk();
                Excel::assertDownloaded($prefixes[$resource].'_'.now()->format('Y-m-d_His').'.xlsx', function($export) use ($ids, $source): bool {
                    $this->assertSame([$ids[$source]], $export->query()->pluck('id')->all());
                    $this->assertSame(['Estado tenant '.$source], $export->query()->pluck('name')->all());
                    return true;
                });
            }
            $otherSource = $source === 'a' ? 'b' : 'a';
            auth('web')->forgetUser();
            $this->getJson($this->fixture->url($otherSource, '/products/list?status='.$otherStatus))->assertUnauthorized();
        }

        $this->assertCursorCannotCrossTenantsWithMatchingLocalIdsAndFilters();
    }

    private function assertCursorCannotCrossTenantsWithMatchingLocalIdsAndFilters(): void {
        $identities = [];
        $ids = [];
        foreach(['a', 'b'] as $source) {
            $this->fixture->connect($source);
            $actor = User::query()->where('email', 'admin@example.test')->firstOrFail();
            $identities[$source] = [(int) $actor->id, (int) $actor->session_version];
            $currencyId = DB::table('currencies')->value('id');
            foreach(range(1, 11) as $number) {
                $item = Item::create(['internal_code' => "CURSOR-TENANT-{$number}", 'name' => "Cursor tenant {$source} empate",
                    'currency_id' => $currencyId, 'price' => 10, 'type' => 'product', 'status' => 'inactive']);
                $ids[$source][] = $item->id;
            }
        }
        $this->assertSame($identities['a'], $identities['b']);
        $this->assertSame($ids['a'], $ids['b']);

        $filters = ['pagination' => 'cursor', 'filter_by' => 'name', 'word' => 'Cursor tenant', 'status' => 'inactive', 'sort_direction' => 'asc'];
        $path = '/products/list?'.http_build_query($filters);
        $this->login('a');
        $first = $this->read('a', $path)->assertOk()->assertJsonPath('pagination_type', 'cursor')->assertJsonCount(10, 'data')
            ->assertJsonPath('data.0.name', 'Cursor tenant a empate');
        $token = $first->json('next_cursor');
        $this->assertIsString($token);
        $tokenPath = $path.'&cursor='.rawurlencode($token);
        $this->read('a', $tokenPath)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $ids['a'][10]);

        $this->login('b');
        $this->read('b', $path)->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.name', 'Cursor tenant b empate');
        $this->read('b', $tokenPath)->assertUnprocessable()->assertJsonValidationErrors('cursor');
    }

    private function login(string $source): void {
        if($this->loggedSource !== null) {
            auth('web')->forgetUser();
            $this->post($this->fixture->url($this->loggedSource, '/logout'))->assertRedirect();
        }
        auth('web')->forgetUser();
        $this->post($this->fixture->url($source, '/login'), ['email' => 'admin@example.test', 'password' => 'password'])->assertRedirect();
        $this->loggedSource = $source;
    }

    private function read(string $source, string $path) {
        auth('web')->forgetUser();
        return $this->getJson($this->fixture->url($source, $path));
    }
}
