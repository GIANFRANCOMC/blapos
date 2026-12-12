<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\{ResolveTenant, TrustHosts};
use App\Http\Requests\Guest\{StoreBookComplaintRequest};
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Schema\{Blueprint};
use Illuminate\Support\Facades\{Crypt, DB, Schema, URL};
use PDO;
use Tests\{TestCase};

/** Exercise the public routes against an isolated replica of the selected tenant. */
final class GuestPublicContractsTest extends TestCase {
    private const CONNECTION = "guest_public_contract_fixture";

    private ?string $previousConnection = null;

    protected function setUp(): void {
        parent::setUp();
        if(!in_array("sqlite", PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped("The isolated Guest fixture requires PDO SQLite.");
        }

        $this->previousConnection = DB::getDefaultConnection();
        config(["database.connections.".self::CONNECTION => ["driver" => "sqlite", "database" => ":memory:", "prefix" => ""]]);
        DB::setDefaultConnection(self::CONNECTION);
        self::assertSame(":memory:", DB::connection()->getDatabaseName());
        $this->withoutMiddleware([ResolveTenant::class, TrustHosts::class]);
        $this->withoutVite();

        Schema::create("companies", function(Blueprint $table): void {
            $table->id();
            $table->string("slug");
            $table->string("commercial_name");
            $table->string("status");
            $table->string("combinationmark")->nullable();
            $table->string("logotype")->nullable();
            $table->string("logomark")->nullable();
        });
        DB::table("companies")->insert([
            ["id" => 1, "slug" => "empresa-publica", "commercial_name" => "Empresa pública", "status" => "active"],
            ["id" => 2, "slug" => "empresa-inactiva", "commercial_name" => "Empresa inactiva", "status" => "inactive"],
        ]);
    }

    protected function tearDown(): void {
        if($this->previousConnection !== null) {
            DB::purge(self::CONNECTION);
            DB::setDefaultConnection($this->previousConnection);
        }
        parent::tearDown();
    }

    public function test_public_links_share_stable_svg_icons_and_mark_only_the_current_page(): void {
        $routes = [
            "/empresa-publica/home" => ["catalog", "Catálogo público"],
            "/empresa-publica/book-complaints" => ["complaints", "Libro de reclamaciones"],
        ];
        $nav = "//nav[contains(concat(' ', normalize-space(@class), ' '), ' fg-guest-nav ')]";
        $signatures = [];

        foreach(array_keys($routes) as $current) {
            $html = $this->get($current)->assertOk()->getContent();
            $markup = $this->guestMarkup($html);
            self::assertSame(1.0, $markup->evaluate("count($nav//a[@aria-current='page'])"));
            self::assertSame($current, $markup->evaluate("string($nav//a[@aria-current='page']/@href)"));
            self::assertSame(0.0, $markup->evaluate("count($nav//a[contains(@href, 'tracking-attendances')])"));

            foreach($routes as $href => [$name, $label]) {
                $link = "$nav//a[@href='$href']";
                $icon = "fg-guest-icon-$name";
                self::assertSame($label, $markup->evaluate("normalize-space($link)"));
                self::assertSame("#$icon", $markup->evaluate("string($link//svg[@aria-hidden='true' and @focusable='false']/use/@href)"));
                $signature = $this->navigationIconPaths($markup, $name);
                self::assertNotEmpty($signature);
                $signatures[$name] ??= $signature;
                self::assertSame($signatures[$name], $signature);
            }
        }

        self::assertNotSame($signatures["catalog"], $signatures["complaints"]);
    }

    private function guestMarkup(string $html): DOMXPath {
        $document = new DOMDocument("1.0", "UTF-8");
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        return new DOMXPath($document);
    }

    private function navigationIconPaths(DOMXPath $markup, string $name): array {
        $paths = $markup->query("//*[@id='fg-guest-icon-sprite']/symbol[@id='fg-guest-icon-$name']/path/@d");
        return array_map(fn($path) => $path->nodeValue, iterator_to_array($paths));
    }

    public function test_public_catalog_only_produces_published_items_and_authorized_prices(): void {
        $this->createPublicCatalogSchema();

        DB::table("categories")->insert([
            ["id" => 1, "name" => "Disponible", "status" => "active"],
            ["id" => 2, "name" => "Retirada", "status" => "inactive"],
        ]);
        DB::table("category_items")->insert([
            ["item_id" => 1, "category_id" => 1, "status" => "active"],
            ["item_id" => 1, "category_id" => 2, "status" => "active"],
            ["item_id" => 2, "category_id" => 1, "status" => "inactive"],
        ]);
        $item = ["type" => "product", "price" => 30, "min_price" => 10, "max_price" => 40, "currency_id" => 1];
        DB::table("items")->insert([
            ["id" => 1, "name" => "A. Precio visible", "see_my_web" => true, "see_my_web_price" => true, "status" => "active"] + $item,
            ["id" => 2, "name" => "B. Precio a consultar", "see_my_web" => true, "see_my_web_price" => false, "status" => "active"] + $item,
            ["id" => 3, "name" => "Sin publicar", "see_my_web" => false, "see_my_web_price" => true, "status" => "active"] + $item,
            ["id" => 4, "name" => "Inactivo", "see_my_web" => true, "see_my_web_price" => true, "status" => "inactive"] + $item,
        ]);

        $this->get("/empresa-publica/home")->assertOk()
            ->assertViewIs("guest.page")
            ->assertViewHas("entry", "resources/js/Guest/Pages/home/main.js")
            ->assertSee('<title>Empresa pública | Catálogo y atención</title>', false)
            ->assertSee('href="/empresa-publica/book-complaints"', false)
            ->assertSee(json_encode("/empresa-publica/home/init-params"), false);
        $response = $this->getJson("/empresa-publica/home/init-params?page=main")->assertOk()->assertJsonPath("bool", true);
        [$visible, $hidden] = $response->assertJsonCount(2, "config.items.records")->json("config.items.records");
        self::assertSame(1, $visible["id"]);
        self::assertSame("PEN", $visible["currency"]["code"]);
        self::assertEquals(30, $visible["price"]);
        self::assertSame([1], array_column($visible["categories"], "id"));
        self::assertSame([1], array_column($response->json("config.categories.records"), "id"));
        self::assertSame(2, $hidden["id"]);
        self::assertSame([], $hidden["categories"]);
        foreach(["price", "min_price", "max_price", "currency"] as $field) {
            self::assertArrayNotHasKey($field, $hidden);
        }
        $this->getJson("/empresa-inactiva/home/init-params?page=main")->assertNotFound();
    }

    public function test_public_catalog_pages_in_both_directions_and_filters_active_category_memberships(): void {
        $this->createPublicCatalogSchema();
        DB::table("categories")->insert([
            ["id" => 1, "name" => "Comercial", "status" => "active"],
            ["id" => 2, "name" => "Sin publicaciones", "status" => "active"],
            ["id" => 3, "name" => "Retirada", "status" => "inactive"],
        ]);
        $items = [];
        $memberships = [];
        foreach(range(1, 54) as $id) {
            $items[] = [
                "id" => $id,
                "name" => "Nombre compartido",
                "type" => $id <= 26 ? "subscription" : ($id <= 49 ? "service" : "product"),
                "price" => 30, "min_price" => 10, "max_price" => 40, "currency_id" => 1,
                "see_my_web" => $id !== 53, "see_my_web_price" => $id !== 25, "status" => $id === 54 ? "inactive" : "active",
            ];
            if($id % 2 === 1 || $id === 54) {
                $memberships[] = ["item_id" => $id, "category_id" => 1, "status" => "active"];
            }
        }
        $memberships[] = ["item_id" => 2, "category_id" => 1, "status" => "inactive"];
        $memberships[] = ["item_id" => 1, "category_id" => 3, "status" => "active"];
        DB::table("items")->insert($items);
        DB::table("category_items")->insert($memberships);

        $path = "/empresa-publica/home/init-params?page=main";
        $firstPage = $this->getJson($path)->assertOk()
            ->assertJsonPath("config.items.total", 52)
            ->assertJsonPath("config.items.previous_cursor", null)
            ->assertJsonMissingPath("config.items.records.0.public_type_order");
        self::assertSame(range(1, 24), array_column($firstPage->json("config.items.records"), "id"));
        self::assertSame([26, 0], array_column($firstPage->json("config.categories.records"), "public_items_count"));
        $secondPage = $this->getJson($path."&cursor=".rawurlencode($firstPage->json("config.items.next_cursor")))
            ->assertOk()->assertJsonMissingPath("config.items.records.0.price");
        self::assertSame(range(25, 48), array_column($secondPage->json("config.items.records"), "id"));
        $lastPage = $this->getJson($path."&cursor=".rawurlencode($secondPage->json("config.items.next_cursor")))
            ->assertOk()->assertJsonPath("config.items.next_cursor", null);
        self::assertSame(range(49, 52), array_column($lastPage->json("config.items.records"), "id"));
        $back = $this->getJson($path."&cursor=".rawurlencode($lastPage->json("config.items.previous_cursor")))->assertOk();
        self::assertSame(range(25, 48), array_column($back->json("config.items.records"), "id"));

        $category = $this->getJson($path."&category_id=1")->assertOk()
            ->assertJsonPath("config.items.total", 52);
        self::assertSame(range(1, 47, 2), array_column($category->json("config.items.records"), "id"));
        $categoryNext = $this->getJson($path."&category_id=1&cursor=".rawurlencode($category->json("config.items.next_cursor")))
            ->assertOk()->assertJsonPath("config.items.next_cursor", null);
        self::assertSame([49, 51], array_column($categoryNext->json("config.items.records"), "id"));
        $this->getJson($path."&category_id=3")->assertOk()->assertJsonCount(0, "config.items.records");
        $this->getJson($path."&category_id=-1&cursor=e30")->assertUnprocessable()->assertJsonValidationErrors(["category_id", "cursor"]);
    }

    private function createPublicCatalogSchema(): void {
        Schema::create("company_socials_media", function(Blueprint $table): void {
            $table->id();
            $table->unsignedInteger("company_id");
            $table->string("status");
        });
        Schema::create("items", function(Blueprint $table): void {
            $table->id();
            $table->string("name");
            $table->string("description")->nullable();
            $table->decimal("price");
            $table->decimal("min_price");
            $table->decimal("max_price");
            $table->unsignedInteger("currency_id");
            $table->string("type");
            $table->string("duration_type")->nullable();
            $table->unsignedInteger("duration_value")->nullable();
            $table->boolean("see_my_web");
            $table->boolean("see_my_web_price");
            $table->string("status");
        });
        Schema::create("currencies", function(Blueprint $table): void {
            $table->id();
            $table->string("code");
        });
        Schema::create("categories", function(Blueprint $table): void {
            $table->id();
            $table->string("name");
            $table->string("status");
        });
        Schema::create("category_items", function(Blueprint $table): void {
            $table->unsignedInteger("item_id");
            $table->unsignedInteger("category_id");
            $table->string("status");
        });

        DB::table("currencies")->insert(["id" => 1, "code" => "PEN"]);
    }

    public function test_public_attendance_preserves_the_signed_branch_and_validates_its_active_status(): void {
        Schema::create("branches", function(Blueprint $table): void {
            $table->id();
            $table->string("name");
            $table->string("address")->nullable();
            $table->string("status");
        });
        DB::table("branches")->insert([
            ["id" => 1, "name" => "Sucursal activa", "status" => "active"],
            ["id" => 2, "name" => "Sucursal retirada", "status" => "inactive"],
        ]);

        $path = "/empresa-publica/tracking-attendances";
        $expiry = now()->addMinutes(5);
        $signed = fn(int $branch): string => URL::temporarySignedRoute(
            "guest.tracking_attendances.signed", $expiry, ["company_slug" => "empresa-publica", "branch" => $branch]
        );

        $this->getJson($path)->assertNotFound();
        $this->getJson($path."/access/1")->assertForbidden();
        $this->postJson($path."/qr-camera", ["branch_id" => 1, "customers" => []])->assertForbidden();
        $this->getJson($signed(2))->assertNotFound();
        self::assertSame($path."/access/1", parse_url($signed(1), PHP_URL_PATH));
        $scanner = $this->get($signed(1))->assertOk()
            ->assertViewIs("guest.page")
            ->assertViewHas("entry", "resources/js/Guest/Pages/tracking_attendances/main.js")
            ->assertViewHas("mountData.company-logo", asset(config("app.owner_app")->assets->img->logomark))
            ->assertDontSee('class="fg-guest-nav"', false)
            ->assertSee(json_encode($path."/qr-camera"), false)
            ->assertSessionHas("_public_attendance_access", ["branch_id" => 1, "expires_at" => $expiry->timestamp])
            ->assertViewHas("publicAttendanceAccess", [
                "branch_id" => 1, "branch_name" => "Sucursal activa", "branch_address" => null, "expires_at" => $expiry->timestamp,
            ]);
        $markup = $this->guestMarkup($scanner->getContent());
        self::assertSame(0.0, $markup->evaluate("count(//a[contains(@href, 'tracking-attendances')])"));

        $this->postJson($path."/qr-camera", ["branch_id" => 2, "customers" => []])->assertForbidden();
        $this->postJson($path."/qr-camera", ["branch_id" => 1, "customers" => []])->assertUnprocessable()
            ->assertJsonValidationErrors("customers")
            ->assertJsonMissingValidationErrors("branch_id");

        DB::table("branches")->where("id", 1)->update(["status" => "inactive"]);
        $this->postJson($path."/qr-camera", ["branch_id" => 1, "customers" => []])->assertUnprocessable()
            ->assertJsonValidationErrors("branch_id");
    }

    public function test_public_complaint_page_mounts_with_the_form_limits(): void {
        $limits = json_encode(StoreBookComplaintRequest::publicFormLimits(), JSON_THROW_ON_ERROR);

        $this->get("/empresa-publica/book-complaints")->assertOk()
            ->assertViewIs("guest.page")
            ->assertViewHas("entry", "resources/js/Guest/Pages/book_complaints/main.js")
            ->assertSee('<title>Libro de reclamaciones | Empresa pública</title>', false)
            ->assertSee('<html lang="es"', false)
            ->assertSee('turnstile/v0/api.js?render=explicit', false)
            ->assertSee('data-form-limits="'.e($limits).'"', false);
    }

    public function test_public_complaint_status_uses_the_tracking_code_and_only_exposes_public_fields(): void {
        Schema::create("book_complaints", function(Blueprint $table): void {
            $table->id();
            $table->string("tracking_code");
            $table->string("type");
            $table->string("status");
            $table->string("public_response");
            $table->string("admin_response");
            $table->string("email");
            $table->timestamp("responded_at");
            $table->timestamps();
        });

        DB::table("book_complaints")->insert([
            "tracking_code" => "DEMO12345ABC",
            "type" => "claim",
            "status" => "resolved",
            "public_response" => "La solicitud fue atendida.",
            "admin_response" => "Nota interna de la solicitud",
            "email" => "privado@example.test",
            "created_at" => "2026-12-08 09:00:00",
            "responded_at" => "2026-12-08 10:00:00",
        ]);

        $path = "/empresa-publica/book-complaints/status/";
        $response = $this->getJson($path."demo12345abc")->assertOk()
            ->assertJsonPath("bool", true)
            ->assertJsonPath("data.tracking_code", "DEMO12345ABC")
            ->assertJsonPath("data.type", "Reclamo")
            ->assertJsonPath("data.public_response", "La solicitud fue atendida.");
        self::assertSame(
            ["tracking_code", "type", "status", "public_response", "responded_at", "created_at"],
            array_keys($response->json("data"))
        );
        $this->getJson($path."otro-codigo")->assertNotFound()->assertJsonPath("bool", false)->assertJsonMissingPath("data");
    }

    public function test_public_biometric_route_keeps_payload_and_signature_checks(): void {
        Schema::create("biometric_devices", function(Blueprint $table): void {
            $table->id();
            $table->string("access_key");
            $table->text("secret_encrypted");
            $table->string("status");
        });
        DB::table("biometric_devices")->insert([
            "access_key" => "fixture-device",
            "secret_encrypted" => Crypt::encryptString("isolated-fixture-secret"),
            "status" => "active",
        ]);

        $path = "/api/empresa-publica/biometric/events";
        $this->postJson($path, ["event_type" => "unsupported"])->assertUnprocessable()
            ->assertJsonValidationErrors(["event_type", "event_uuid", "subject_type", "device_user_id", "occurred_at"]);
        $payload = [
            "event_uuid" => "fixture-event",
            "event_type" => "check_in",
            "subject_type" => "customer",
            "device_user_id" => 1,
            "occurred_at" => "2026-12-08T10:00:00-05:00",
        ];

        $this->postJson($path, array_replace($payload, ["subject_type" => "user"]), [
            "X-Device-Key" => "fixture-device",
        ])->assertUnprocessable()->assertJsonValidationErrors("subject_type");
        $this->postJson($path, $payload, ["X-Device-Key" => "fixture-device", "X-Device-Signature" => "invalid"])
            ->assertUnprocessable()
            ->assertJsonPath("bool", false)
            ->assertJsonPath("msg", "La firma del evento biométrico no es válida.");
    }
}
