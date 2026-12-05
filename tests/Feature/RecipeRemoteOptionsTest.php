<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{EnsureAuthenticatedSession, EnsureOperationalScope, EnsureTenantSession, ResolveTenant, TrustHosts};
use App\Models\System\Catalogs\{Item};
use App\Models\System\Organizations\{User};
use App\Services\System\Catalogs\Recipes\{RecipeService};
use App\Services\System\Organizations\Companies\{CompanySectionService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use Illuminate\Foundation\Testing\{RefreshDatabase};
use Illuminate\Support\Facades\{DB};
use Tests\Concerns\{ProvisionsSystemDatabase};
use Tests\{TestCase};

final class RecipeRemoteOptionsTest extends TestCase {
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
    }

    private function item(string $name, array $attributes = []): Item {
        return Item::create([...[
            'internal_code' => 'RECIPE-'.str_replace(' ', '-', $name), 'name' => $name,
            'type' => 'product', 'status' => 'active', 'price' => 10,
            'currency_id' => DB::table('currencies')->value('id'), 'see_my_web' => false,
            'image_urls' => ['https://images.example.test/recipe.webp'],
        ], ...$attributes]);
    }

    public function test_initial_metadata_is_bounded_and_remote_choices_search_page_and_keep_live_galleries(): void {
        foreach(range(1, 27) as $number) $this->item(sprintf('Platillo %02d', $number));
        $service = $this->item('Servicio', ['type' => 'service', 'internal_code' => 'SERV-RECIPE-SEARCH', 'barcode' => '12345678']);
        $this->item('Inactivo', ['status' => 'inactive']);
        $expired = $this->item('Vencido', ['expires_at' => now()->subDay()]);
        $this->getJson(route('recipes.initParams', ['page' => 'main']))->assertOk()
            ->assertJsonPath('bool', true)->assertJsonPath('config.items.records', [])
            ->assertJsonPath('config.ingredients.records', [])->assertJsonPath('config.catalog_image_limit', 10)
            ->assertJsonCount(1, 'config.currencies.records');
        $first = $this->getJson(route('options.recipes', ['entity' => 'items']))->assertOk()
            ->assertJsonPath('bool', true)->assertJsonCount(25, 'data.records')
            ->assertJsonPath('data.page', 1)->assertJsonPath('data.has_more', true)->json('data.records');
        $second = $this->getJson(route('options.recipes', ['entity' => 'items', 'page' => 2]))->assertOk()
            ->assertJsonCount(3, 'data.records')->assertJsonPath('data.has_more', false)->json('data.records');
        $this->assertEmpty(array_intersect(array_column($first, 'id'), array_column($second, 'id')));
        foreach(['Servicio', 'SERV-RECIPE-SEARCH', '12345678'] as $search) {
            $this->getJson(route('options.recipes', ['entity' => 'items', 'search' => $search]))->assertOk()
                ->assertJsonCount(1, 'data.records')->assertJsonPath('data.records.0.id', $service->id)
                ->assertJsonPath('data.records.0.image_urls', $service->image_urls);
        }
        $service->update(['image_urls' => ['https://images.example.test/replaced.webp']]);
        $this->getJson(route('options.recipes', ['entity' => 'items', 'search' => 'SERV-RECIPE-SEARCH']))->assertOk()
            ->assertJsonPath('data.records.0.image_urls', $service->image_urls);
        $this->getJson(route('options.recipes', ['entity' => 'ingredients', 'search' => 'Servicio']))->assertOk()->assertJsonPath('data.records', []);
        $this->getJson(route('options.recipes', ['entity' => 'ingredients', 'search' => 'Vencido']))->assertOk()->assertJsonPath('data.records', []);
        $this->getJson(route('options.recipes', ['entity' => 'items', 'search' => 'Vencido']))->assertOk()->assertJsonPath('data.records', []);
        $this->assertSame('active', $expired->fresh()->status, 'Reading options does not expire or mutate catalog records.');
    }

    public function test_existing_recipe_hydrates_its_linked_item_and_all_ingredient_groups_outside_available_choices(): void {
        $dish = $this->item('Platillo vinculado');
        $ingredient = $this->item('Insumo vinculado');
        $component = ['item_id' => $ingredient->id, 'quantity' => 1];
        $recipe = RecipeService::create([
            'item_id' => $dish->id, 'components' => [$component],
            'toppings' => [['name' => 'Extra', 'components' => [$component]]],
            'options' => [['name' => 'Sabor', 'components' => [$component]]],
        ], $this->actor->id);
        $dish->update(['status' => 'inactive']);
        $ingredient->update(['status' => 'inactive']);
        $this->getJson(route('options.recipes', ['entity' => 'items']))->assertOk()->assertJsonPath('data.records', []);
        $this->getJson(route('recipes.show', $recipe->id))->assertOk()
            ->assertJsonPath('item.id', $dish->id)->assertJsonPath('item.image_urls', $dish->image_urls)
            ->assertJsonPath('components.0.item.id', $ingredient->id)
            ->assertJsonPath('dish_toppings.0.topping.components.0.item.id', $ingredient->id)
            ->assertJsonPath('options.0.components.0.item.id', $ingredient->id);
    }

    public function test_remote_choices_follow_recipe_permissions_module_status_and_query_validation(): void {
        $roleId = DB::table('roles')->insertGetId(['slug' => 'recipe-options', 'name' => 'Recetas', 'is_full_access' => false, 'status' => 'active']);
        $moduleId = (int) DB::table('sub_sections')->where('dom_route', 'recipes.index')->value('id');
        DB::table('role_sub_sections')->insert(['role_id' => $roleId, 'sub_section_id' => $moduleId, 'actions' => '["view"]', 'status' => 'active']);
        $this->actor->update(['role_id' => $roleId]);
        RolePermissionService::clearRoleCache($roleId);
        foreach(['items', 'ingredients'] as $entity) $this->getJson(route('options.recipes', ['entity' => $entity]))->assertOk()->assertJsonPath('bool', true);
        $this->getJson(route('products.list'))->assertForbidden();
        $this->getJson(route('options.recipes', ['entity' => 'customers']))->assertNotFound();
        foreach([['page' => 0], ['page' => 10001], ['search' => str_repeat('x', 101)], ['search' => ['invalid']]] as $parameters) {
            $this->getJson(route('options.recipes', ['entity' => 'items', ...$parameters]))->assertUnprocessable();
        }
        DB::table('role_sub_sections')->where('role_id', $roleId)->update(['status' => 'inactive']);
        RolePermissionService::clearRoleCache($roleId);
        $this->getJson(route('options.recipes', ['entity' => 'items']))->assertForbidden();
        DB::table('role_sub_sections')->where('role_id', $roleId)->update(['status' => 'active']);
        RolePermissionService::clearRoleCache($roleId);
        DB::table('companies_sub_sections')->where('sub_section_id', $moduleId)->update(['status' => 'inactive']);
        CompanySectionService::clearTenantCache();
        $this->getJson(route('options.recipes', ['entity' => 'ingredients']))->assertForbidden();
    }
}
