<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureOperationalScope, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Http\Requests\System\Catalogs\Brands\{StoreBrandRequest, UpdateBrandRequest};
use App\Http\Requests\System\Catalogs\Categories\{StoreCategoryRequest, UpdateCategoryRequest};
use App\Http\Requests\System\Catalogs\Products\{StoreProductRequest, UpdateProductRequest};
use App\Http\Requests\System\Catalogs\Services\{StoreServiceRequest, UpdateServiceRequest};
use App\Http\Requests\System\Catalogs\Subscriptions\{StoreSubscriptionRequest, UpdateSubscriptionRequest};
use App\Http\Requests\System\Catalogs\Recipes\{StoreRecipeRequest, UpdateRecipeRequest};
use App\Models\System\Catalogs\{Item, RecipeDish};
use App\Models\System\Organizations\{User};
use App\Services\System\Catalogs\Products\ProductConfigService;
use App\Services\System\Catalogs\Services\ServiceConfigService;
use App\Services\System\Catalogs\Subscriptions\SubscriptionConfigService;
use App\Services\System\Catalogs\Recipes\{RecipeConfigService, RecipeService};
use App\Services\System\General\MasterDataService;
use App\Services\System\Organizations\Companies\{CompanyProvisioningService, CompanySettingService};
use App\Services\System\Sales\CommercialSelectionService;
use App\Services\System\Organizations\Roles\RolePermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Storage, Validator};
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\ProvisionsSystemDatabase;
use Tests\TestCase;

final class CatalogImageLinksTest extends TestCase {
    use ProvisionsSystemDatabase, RefreshDatabase;

    private User $actor;

    protected function beforeRefreshingDatabase(): void {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('blapos_testing', DB::connection()->getDatabaseName());
    }

    protected function setUp(): void {
        parent::setUp();
        $this->provisionSystemDatabase();
        $this->actor = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $this->actingAs($this->actor)->withoutVite();
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class, EnsureTenantSession::class, EnsureAuthenticatedSession::class, EnsureOperationalScope::class]);
        Http::preventStrayRequests();
        Storage::fake('public');
    }

    private function urls(int $number = 10): array {
        return array_map(fn($i) => "https://images.example.test/catalog/{$i}.webp?version=2", range(1, $number));
    }

    private function payload(string $resource): array {
        $common = ['internal_code' => 'IMAGE-TEST', 'name' => 'Catálogo con imágenes', 'price' => 10,
            'currency_id' => (int) DB::table('currencies')->value('id'), 'commission_type' => 'none',
            'see_my_web' => false, 'see_my_web_price' => false, 'status' => 'active'];
        return match($resource) {
            'products' => [...$common, 'internal_code' => 'PROD-IMAGE-TEST', 'barcode' => '5901234123457',
                'inventory' => [['warehouse_id' => (int) DB::table('warehouses')->value('id'), 'initial_stock' => 0, 'minimum_stock' => 0]]],
            'services' => [...$common, 'internal_code' => 'SERV-IMAGE-TEST'],
            'subscriptions' => [...$common, 'internal_code' => 'MEMB-IMAGE-TEST', 'duration_type' => 'month', 'duration_value' => 1],
        };
    }

    public function test_gallery_persists_reorders_survives_omission_and_clears_for_all_catalog_editors(): void {
        foreach(['products', 'services', 'subscriptions'] as $resource) {
            $payload = $this->payload($resource);
            $this->postJson(route("{$resource}.store"), [...$payload, 'image_urls' => $this->urls()])->assertSuccessful()->assertJsonPath('bool', true);
            $item = Item::query()->where('internal_code', $payload['internal_code'])->firstOrFail();
            $this->assertSame($this->urls(), $item->image_urls);
            $this->assertSame($this->urls(), collect($this->getJson(route("{$resource}.list"))->assertOk()->json('data'))->firstWhere('id', $item->id)['image_urls']);
            $this->patchJson(route("{$resource}.update", $item->id), $payload)->assertSuccessful()->assertJsonPath('bool', true);
            $this->assertSame($this->urls(), $item->fresh()->image_urls);
            $references = RecipeService::searchOptions('items', $item->internal_code)['records'];
            $this->assertSame($this->urls(), collect($references)->firstWhere('id', $item->id)->image_urls);
            $reordered = array_reverse($this->urls(2));
            $this->patchJson(route("{$resource}.update", $item->id), [...$payload, 'image_urls' => $reordered])->assertSuccessful();
            $this->assertSame($reordered, $item->fresh()->image_urls);
            $references = RecipeService::searchOptions('items', $item->internal_code)['records'];
            $this->assertSame($reordered, collect($references)->firstWhere('id', $item->id)->image_urls);
            $this->patchJson(route("{$resource}.update", $item->id), [...$payload, 'image_urls' => []])->assertSuccessful();
            $this->assertSame([], $item->fresh()->image_urls);
        }
        $product = Item::query()->where('type', 'product')->firstOrFail();
        $payload = ['item_id' => $product->id, 'yield_quantity' => 1, 'status' => 'active'];
        $this->postJson(route('recipes.store'), [...$payload, 'image_urls' => $this->urls()])->assertCreated();
        $recipe = RecipeDish::query()->where('item_id', $product->id)->firstOrFail();
        $this->assertSame($this->urls(), $product->fresh()->image_urls);
        $this->getJson(route('recipes.show', $recipe->id))->assertOk()->assertJsonPath('item.image_urls', $this->urls());
        $this->patchJson(route('recipes.update', $recipe->id), $payload)->assertOk();
        $this->assertSame($this->urls(), $product->fresh()->image_urls);
        $references = RecipeService::searchOptions('items', $product->internal_code)['records'];
        $this->assertSame($this->urls(), collect($references)->firstWhere('id', $product->id)->image_urls);
        $this->patchJson(route('recipes.update', $recipe->id), [...$payload, 'image_urls' => [$this->urls()[2], $this->urls()[0]]])->assertOk();
        $references = RecipeService::searchOptions('items', $product->internal_code)['records'];
        $this->assertSame([$this->urls()[2], $this->urls()[0]], collect($references)->firstWhere('id', $product->id)->image_urls);
        $this->assertSame([$this->urls()[2], $this->urls()[0]], $product->fresh()->image_urls);
        foreach(['sales-pos', 'restaurant'] as $origin) {
            $records = $this->getJson(route("options.{$origin}", ['entity' => 'items', 'search' => $product->internal_code]))->assertOk()->json('data.records');
            $this->assertSame($product->fresh()->image_urls, collect($records)->firstWhere('id', $product->id)['image_urls']);
            $this->assertTrue(collect($records)->firstWhere('id', $product->id)['is_dish']);
        }
        $recipe->update(['status' => 'inactive']);
        foreach(['sales-pos', 'restaurant'] as $origin) {
            $records = $this->getJson(route("options.{$origin}", ['entity' => 'items', 'search' => $product->internal_code]))->assertOk()->json('data.records');
            $this->assertFalse(collect($records)->firstWhere('id', $product->id)['is_dish']);
        }
        $this->patchJson(route('recipes.update', $recipe->id), [...$payload, 'image_urls' => []])->assertOk();
        $this->assertSame([], $product->fresh()->image_urls);
        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_all_create_and_update_requests_reject_invalid_protocols_duplicates_files_and_non_lists(): void {
        $requests = [StoreBrandRequest::class, UpdateBrandRequest::class, StoreCategoryRequest::class, UpdateCategoryRequest::class, StoreProductRequest::class, UpdateProductRequest::class, StoreServiceRequest::class, UpdateServiceRequest::class,
            StoreSubscriptionRequest::class, UpdateSubscriptionRequest::class, StoreRecipeRequest::class, UpdateRecipeRequest::class];
        $invalid = [null, 'https://images.example.test/1.png', ['data:image/png;base64,AAAA'], ['javascript:alert(1)'],
            ['file:///C:/image.png'], ['ftp://example.test/1.png'], ['//example.test/1.png'], ['https://user:secret@example.test/1.png'],
            ['https://example.test/a b.png'], ['https://example.test/a\\b.png'], ['not-a-url'], [''], [['url' => 'https://example.test/1.png']],
            ['https://example.test/1.png', 'https://example.test/1.png'], ['x' => 'https://example.test/1.png'], $this->urls(11), [UploadedFile::fake()->create('photo.png', 1, 'image/png')]];
        foreach($requests as $class) {
            $request = new $class();
            $rules = array_intersect_key($request->rules(), array_flip(['image_urls', 'image_urls.*']));
            foreach($invalid as $value) $this->assertTrue(Validator::make(['image_urls' => $value], $rules)->fails(), $class.' accepted '.get_debug_type($value));
            foreach([[], $this->urls(), ['https://example.test/image?id=2&format=webp'], ['http://images.example.test/1.png']] as $value) {
                $this->assertFalse(Validator::make(['image_urls' => $value], $rules)->fails(), $class.' rejected valid links');
            }
            $this->assertFalse(Validator::make([], $rules)->fails());
        }
    }

    public function test_maximum_is_configurable_with_warm_configs_and_existing_gallery_is_never_truncated(): void {
        $services = [ProductConfigService::class, ServiceConfigService::class, SubscriptionConfigService::class, RecipeConfigService::class];
        foreach($services as $service) $this->assertSame(10, $service::getInitParams('main', $this->actor->id)->config->catalog_image_limit);
        $setting = DB::table('company_settings')->where('group', 'catalog')->where('key', 'max_images_per_item')->first();
        $this->assertNotNull($setting);
        $payload = $this->payload('services');
        $this->postJson(route('services.store'), [...$payload, 'image_urls' => $this->urls()])->assertSuccessful();
        $item = Item::query()->where('internal_code', $payload['internal_code'])->firstOrFail();
        $save = fn($value, $type = 'integer') => MasterDataService::save($this->actor->id, 'company-settings', ['group' => 'catalog', 'key' => 'max_images_per_item', 'value' => $value, 'value_type' => $type, 'status' => 'active'], $setting->id);
        $save('2');
        $this->assertSame(2, CompanySettingService::catalogImageLimit());
        foreach($services as $service) $this->assertSame(2, $service::getInitParams('main', $this->actor->id)->config->catalog_image_limit);
        $this->assertSame($this->urls(), $item->fresh()->image_urls);
        // Existing clients that omit the gallery must not erase data after the setting changes.
        $this->patchJson(route('services.update', $item->id), $payload)->assertSuccessful();
        $this->assertSame($this->urls(), $item->fresh()->image_urls);
        $this->patchJson(route('services.update', $item->id), [...$payload, 'image_urls' => $this->urls(3)])->assertUnprocessable()->assertJsonValidationErrors('image_urls');
        $this->patchJson(route('services.update', $item->id), [...$payload, 'image_urls' => $this->urls(2)])->assertSuccessful();
        foreach([null, '', '0', '-1', '11', '1.5', true, []] as $value) {
            try { $save($value); $this->fail('Invalid image limit was accepted.'); }
            catch(ValidationException $exception) { $this->assertArrayHasKey('value', $exception->errors()); }
        }
        try { $save('2', 'string'); $this->fail('Image limit type was accepted.'); }
        catch(ValidationException $exception) { $this->assertArrayHasKey('value_type', $exception->errors()); }
        $this->assertSame(2, CompanySettingService::catalogImageLimit());
        // Provisioning must preserve settings and fill only missing defaults for older tenants.
        app(CompanyProvisioningService::class)->enable(false);
        $this->assertSame('2', DB::table('company_settings')->where('id', $setting->id)->value('value'));
        DB::table('company_settings')->where('id', $setting->id)->delete();
        CompanySettingService::clearCache();
        $this->assertSame(10, CompanySettingService::catalogImageLimit());
        $this->postJson(route('master_data.store', ['resource' => 'company-settings']), ['group' => 'catalog', 'key' => 'max_images_per_item', 'value' => '3', 'value_type' => 'integer', 'status' => 'active'])->assertOk()->assertJsonPath('bool', true);
        $this->assertSame(3, CompanySettingService::catalogImageLimit());
        DB::table('company_settings')->where('group', 'catalog')->where('key', 'max_images_per_item')->delete();
        app(CompanyProvisioningService::class)->enable(false);
        $this->assertSame(1, DB::table('company_settings')->where('group', 'catalog')->where('key', 'max_images_per_item')->count());
    }

    public function test_read_only_roles_cannot_change_images_in_any_catalog_editor(): void {
        $item = Item::create(['type' => 'product', 'internal_code' => 'PHOTO-PERM', 'name' => 'Foto protegida', 'price' => 10, 'currency_id' => DB::table('currencies')->value('id'), 'status' => 'active', 'image_urls' => $this->urls(1)]);
        $role = DB::table('roles')->insertGetId(['slug' => 'image-reader', 'name' => 'Image reader', 'is_full_access' => false, 'status' => 'active']);
        foreach([50,51,52,59] as $module) DB::table('role_sub_sections')->insert(['role_id' => $role, 'sub_section_id' => $module, 'actions' => '["view"]', 'status' => 'active']);
        $reader = $this->actor->replicate();$reader->email = 'image-reader@example.test';$reader->document_number = '90000991';$reader->role_id = $role;$reader->save();
        RolePermissionService::clearRoleCache($role);$this->actingAs($reader);
        foreach(['products','services','subscriptions','recipes'] as $resource) {
            $this->postJson(route("{$resource}.store"), ['image_urls' => $this->urls(2)])->assertForbidden();
            $this->patchJson(route("{$resource}.update", $item->id), ['image_urls' => []])->assertForbidden();
        }
        $this->assertSame($this->urls(1), $item->fresh()->image_urls);
    }
}
