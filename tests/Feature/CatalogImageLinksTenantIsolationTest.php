<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Catalogs\Item;
use App\Models\System\Organizations\User;
use App\Services\System\General\MasterDataService;
use Illuminate\Support\Facades\DB;
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\TestCase;

final class CatalogImageLinksTenantIsolationTest extends TestCase {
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

    public function test_gallery_and_config_remain_in_the_authenticated_tenant_for_both_pos_catalogs(): void {
        $ids = [];
        foreach(['a' => 2, 'b' => 3] as $source => $limit) {
            $this->fixture->connect($source);
            $actor = User::query()->where('email', 'admin@example.test')->firstOrFail();
            $setting = DB::table('company_settings')->where('group', 'catalog')->where('key', 'max_images_per_item')->first();
            MasterDataService::save($actor->id, 'company-settings', ['group' => 'catalog', 'key' => 'max_images_per_item', 'value' => (string) $limit, 'value_type' => 'integer', 'status' => 'active'], $setting->id);
            $item = Item::create(['internal_code' => 'PHOTO-TENANT', 'name' => 'Foto tenant '.$source, 'type' => 'product', 'price' => 10,
                'currency_id' => DB::table('currencies')->value('id'), 'status' => 'active', 'image_urls' => ["https://images.example.test/{$source}.webp"]]);
            $ids[$source] = $item->id;
        }
        $this->assertSame($ids['a'], $ids['b']);
        foreach([['a', 2], ['b', 3], ['a', 2]] as [$source, $limit]) {
            $this->login($source);
            $this->read($source, '/products/initParams')->assertOk()->assertJsonPath('config.catalog_image_limit', $limit);
            $this->read($source, '/products/list')->assertOk()->assertJsonPath('data.0.image_urls', ["https://images.example.test/{$source}.webp"]);
            foreach(['sales-pos', 'restaurant', 'recipes'] as $origin) {
                $this->read($source, "/options/{$origin}/items?search=PHOTO-TENANT")->assertOk()->assertJsonPath('data.records.0.image_urls', ["https://images.example.test/{$source}.webp"]);
            }
        }
        $this->login('a');
        auth('web')->forgetUser();
        $this->patchJson($this->fixture->url('b', '/products/'.$ids['b']), ['image_urls' => []])->assertUnauthorized();
        $this->fixture->connect('b');
        $this->assertSame(['https://images.example.test/b.webp'], Item::findOrFail($ids['b'])->image_urls);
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
