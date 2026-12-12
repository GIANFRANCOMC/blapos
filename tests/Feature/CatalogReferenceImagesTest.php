<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureOperationalScope, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Catalogs\{Brand, Category};
use App\Models\System\Organizations\{User};
use App\Services\Guest\{GuestCatalogService};
use App\Services\System\Catalogs\Brands\{BrandConfigService};
use App\Services\System\Catalogs\Categories\{CategoryConfigService};
use App\Services\System\Catalogs\Products\{ProductConfigService};
use App\Services\System\General\{MasterDataService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB, Http, Storage};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class CatalogReferenceImagesTest extends TestCase {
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

    private function urls(int $count = 10): array {
        return array_map(fn($index) => "https://images.example.test/reference/{$index}.webp?signature=AbC_{$index}", range(1, $count));
    }

    private function payload(string $resource, string $suffix = 'IMAGE'): array {
        return ['internal_code' => ($resource === 'brands' ? 'MAR-' : 'CAT-').$suffix,
            'name' => ucfirst($resource).' '.$suffix, 'description' => 'Referencia con galería', 'status' => 'active'];
    }

    public function test_reference_editor_metadata_matches_unicode_boundaries_and_errors_on_create_and_update(): void {
        foreach(['brands' => [100, 250], 'categories' => [50, 100]] as $resource => [$nameLimit, $descriptionLimit]) {
            $isBrand = $resource === 'brands';
            $entity = $isBrand ? 'brand' : 'category';
            $config = $this->getJson(route("{$resource}.initParams"))->assertOk()
                ->assertJsonPath('config.validation.version', 1)
                ->assertJsonPath('config.validation.fields.internal_code.maxLength', 50)
                ->assertJsonPath('config.validation.fields.name.maxLength', $nameLimit)
                ->assertJsonPath('config.validation.fields.name.lengthUnit', 'codePoint')
                ->assertJsonPath('config.validation.fields.description.maxLength', $descriptionLimit)
                ->assertJsonPath('config.validation.fields.description.required', false)
                ->assertJsonPath('config.validation.fields.status.allowedValues', ['active', 'inactive'])
                ->assertJsonPath('config.import_validation.maxRows', 500);
            $this->assertEqualsCanonicalizing(['xlsx', 'xls', 'csv'], $config->json('config.import_validation.extensions'));
            $fields = $config->json('config.validation.fields');

            $this->getJson(route('products.initParams'))->assertOk()
                ->assertJsonPath("config.reference_validation.{$entity}.fields.name.maxLength", $nameLimit);

            $prefix = $isBrand ? 'MAR-' : 'CAT-';
            $name = str_repeat('😀', $nameLimit);
            $description = str_repeat('ñ', $descriptionLimit);
            $payload = ['internal_code' => $prefix.str_repeat('A', 50 - strlen($prefix)), 'name' => $name, 'description' => $description, 'status' => 'active'];
            if($isBrand) {
                $site = 'https://marca.example.test/';
                $payload['website_url'] = $site.str_repeat('a', 500 - strlen($site));
                $config->assertJsonPath('config.validation.fields.website_url.maxLength', 500);
            }

            $record = $this->postJson(route("{$resource}.store"), $payload)->assertSuccessful()
                ->assertJsonPath("{$entity}.name", $name)->json($entity);
            $this->patchJson(route("{$resource}.update", $record['id']), $payload)->assertSuccessful();
            foreach(array_intersect_key($payload, array_flip(['internal_code', 'name', 'description', 'website_url'])) as $field => $value) {
                $maximum = $fields[$field]['maxLength'];
                $error = str_replace(':max', (string) $maximum, $fields[$field]['messages']['maxLength']);
                $invalid = [...$payload, $field => $value.'A'];
                $this->postJson(route("{$resource}.store"), $invalid)
                    ->assertUnprocessable()->assertJsonPath("errors.{$field}.0", $error);
                $this->patchJson(route("{$resource}.update", $record['id']), $invalid)
                    ->assertUnprocessable()->assertJsonPath("errors.{$field}.0", $error);
            }
        }
    }

    public function test_reference_galleries_persist_with_order_and_clear_explicitly_while_legacy_and_quick_create_remain_optional(): void {
        foreach(['brands' => Brand::class, 'categories' => Category::class] as $resource => $model) {
            $payload = $this->payload($resource);
            $resourceKey = $resource === 'brands' ? 'brand' : 'category';
            $this->postJson(route("{$resource}.store"), [...$payload, 'image_urls' => $this->urls()])
                ->assertSuccessful()->assertJsonPath('bool', true)->assertJsonPath("{$resourceKey}.image_urls", $this->urls());
            $record = $model::query()->where('internal_code', $payload['internal_code'])->firstOrFail();
            $this->assertSame($this->urls(), $record->image_urls);
            $this->assertSame($this->actor->id, $record->created_by);
            $this->getJson(route("{$resource}.list"))->assertOk()->assertJsonPath('data.0.image_urls', $this->urls());
            $warm = ProductConfigService::getInitParams('main', $this->actor->id);
            $this->assertSame($this->urls(), collect($warm->config->{$resource}->records)->firstWhere('id', $record->id)->image_urls);
            $reordered = array_reverse($this->urls(2));
            $this->patchJson(route("{$resource}.update", $record->id), [...$payload, 'image_urls' => $reordered])
                ->assertSuccessful()->assertJsonPath("{$resourceKey}.image_urls", $reordered);
            $this->assertSame($reordered, $record->fresh()->image_urls);
            $this->assertSame($this->actor->id, $record->fresh()->updated_by);
            $refreshed = ProductConfigService::getInitParams('main', $this->actor->id);
            $this->assertNotSame($warm, $refreshed);
            $this->assertSame($reordered, collect($refreshed->config->{$resource}->records)->firstWhere('id', $record->id)->image_urls);
            $this->patchJson(route("{$resource}.update", $record->id), [...$payload, 'description' => 'Edición sin imágenes'])->assertSuccessful();
            $this->assertSame($reordered, $record->fresh()->image_urls);
            if($resource === 'categories') $this->assertSame($reordered, GuestCatalogService::publicCategories()->firstWhere('id', $record->id)->image_urls);
            $this->patchJson(route("{$resource}.update", $record->id), [...$payload, 'image_urls' => []])->assertSuccessful();
            $this->assertSame([], $record->fresh()->image_urls);
            $legacy = $this->payload($resource, 'LEGACY');
            $this->postJson(route("{$resource}.store"), $legacy)->assertSuccessful()->assertJsonPath('bool', true);
            $existing = $model::query()->where('internal_code', $legacy['internal_code'])->firstOrFail();
            $this->assertNull($existing->image_urls);
            $this->patchJson(route("{$resource}.update", $existing->id), $legacy)->assertSuccessful();
            $this->assertNull($existing->fresh()->image_urls);
        }
        Http::assertNothingSent();
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_global_image_limit_refreshes_warm_reference_configs_without_truncating_saved_galleries(): void {
        $configs = ['brands' => BrandConfigService::class, 'categories' => CategoryConfigService::class];
        foreach($configs as $resource => $config) {
            $this->assertSame(10, $config::getInitParams('main', $this->actor->id)->config->catalog_image_limit);
            $this->postJson(route("{$resource}.store"), [...$this->payload($resource), 'image_urls' => $this->urls()])->assertSuccessful();
        }
        $settingId = (int) DB::table('company_settings')->where('group', 'catalog')->where('key', 'max_images_per_item')->value('id');
        MasterDataService::save($this->actor->id, 'company-settings', ['group' => 'catalog', 'key' => 'max_images_per_item', 'value' => '2', 'value_type' => 'integer', 'status' => 'active'], $settingId);
        foreach(['brands' => Brand::class, 'categories' => Category::class] as $resource => $model) {
            $this->getJson(route("{$resource}.initParams"))->assertOk()->assertJsonPath('config.catalog_image_limit', 2);
            $payload = $this->payload($resource);
            $record = $model::query()->where('internal_code', $payload['internal_code'])->firstOrFail();
            $this->patchJson(route("{$resource}.update", $record->id), $payload)->assertSuccessful();
            $this->assertSame($this->urls(), $record->fresh()->image_urls);
            $this->patchJson(route("{$resource}.update", $record->id), [...$payload, 'image_urls' => $this->urls(3)])
                ->assertUnprocessable()->assertJsonValidationErrors('image_urls');
            $this->assertSame($this->urls(), $record->fresh()->image_urls);
            $this->postJson(route("{$resource}.store"), [...$this->payload($resource, 'LIMIT'), 'image_urls' => $this->urls(3)])
                ->assertUnprocessable()->assertJsonValidationErrors('image_urls');
            $this->patchJson(route("{$resource}.update", $record->id), [...$payload, 'image_urls' => $this->urls(2)])->assertSuccessful();
            $this->assertSame($this->urls(2), $record->fresh()->image_urls);
        }
    }

    public function test_reference_images_reject_bad_links_and_preserve_permission_boundaries(): void {
        foreach(['brands' => Brand::class, 'categories' => Category::class] as $resource => $model) {
            $payload = $this->payload($resource);
            foreach([[null, 'image_urls'], [['data:image/png;base64,AA'], 'image_urls.0'], [['https://user:secret@example.test/a.webp'], 'image_urls.0'], [$this->urls(11), 'image_urls'], [['https://example.test/a.webp', 'https://example.test/a.webp'], 'image_urls.0']] as [$urls, $error]) {
                $this->postJson(route("{$resource}.store"), [...$payload, 'image_urls' => $urls])->assertUnprocessable()->assertJsonValidationErrors($error);
            }
            $this->assertFalse($model::query()->where('internal_code', $payload['internal_code'])->exists());
        }
        $roleId = DB::table('roles')->insertGetId(['slug' => 'reference-image-reader', 'name' => 'Referencias lectura', 'is_full_access' => false, 'status' => 'active']);
        foreach(['brands', 'categories'] as $resource) {
            $moduleId = (int) DB::table('sub_sections')->where('dom_route', "{$resource}.index")->value('id');
            DB::table('role_sub_sections')->insert(['role_id' => $roleId, 'sub_section_id' => $moduleId, 'status' => 'active']);
        }
        $this->actor->update(['role_id' => $roleId]);
        RolePermissionService::clearRoleCache($roleId);
        foreach(['brands' => Brand::class, 'categories' => Category::class] as $resource => $model) {
            $record = $model::create([...$this->payload($resource), 'image_urls' => $this->urls(1)]);
            $this->getJson(route("{$resource}.list"))->assertOk();
            DB::table("role_sub_sections")->where("role_id", $roleId)->where("sub_section_id", DB::table("sub_sections")->where("dom_route", "{$resource}.index")->value("id"))->update(["status" => "inactive"]);
            RolePermissionService::clearRoleCache($roleId);
            $this->getJson(route("{$resource}.list"))->assertForbidden();
            $this->postJson(route("{$resource}.store"), [...$this->payload($resource, 'DENIED'), 'image_urls' => $this->urls(1)])->assertForbidden();
            $this->patchJson(route("{$resource}.update", $record->id), [...$this->payload($resource), 'image_urls' => []])->assertForbidden();
            $this->assertSame($this->urls(1), $record->fresh()->image_urls);
        }
    }
}
