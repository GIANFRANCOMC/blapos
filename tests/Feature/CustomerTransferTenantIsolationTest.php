<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\System\Customers\{Customer};
use App\Models\System\Organizations\{User};
use App\Services\System\Organizations\Companies\{CompanySectionService, CompanySettingService};
use App\Services\System\Organizations\Roles\{RolePermissionService};
use App\Services\System\Tenancy\{TenantContext};
use Carbon\{Carbon, CarbonImmutable};
use Illuminate\Http\{UploadedFile};
use Illuminate\Support\Facades\{DB};
use Illuminate\Testing\{TestResponse};
use PhpOffice\PhpSpreadsheet\{IOFactory};
use Symfony\Component\HttpFoundation\{BinaryFileResponse};
use Tests\Support\{CustomerTransferTenantFixture, HttpTrustState};
use Tests\{TestCase};

/** Real resolver, auth/session, permissions, independent schemas and XLSX/CSV bytes. */
final class CustomerTransferTenantIsolationTest extends TestCase {

    private ?CustomerTransferTenantFixture $fixture = null;
    private ?HttpTrustState $httpTrust = null;

    protected function setUp(): void {

        parent::setUp();
        $this->httpTrust = new HttpTrustState;
        $this->fixture = (new CustomerTransferTenantFixture)->create();

    }

    protected function tearDown(): void {

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        CompanySettingService::clearCache();

        try {

            $this->fixture?->destroy();

        }finally {

            try {

                $this->httpTrust?->restore();

            }finally {

                parent::tearDown();

            }

        }

    }

    public function test_real_files_and_permissions_remain_in_the_resolved_tenant(): void {

        $instant = CarbonImmutable::parse('2026-12-02 10:30:00', 'UTC');
        Carbon::setTestNow($instant);
        CarbonImmutable::setTestNow($instant);
        foreach(['a' => 'Pacific/Kiritimati', 'b' => 'America/Lima'] as $source => $timezone) {
            $this->fixture->connect($source);
            DB::table('company_settings')->updateOrInsert([
                'company_id' => DB::table('companies')->value('id'), 'group' => 'localization', 'key' => 'timezone',
            ], ['value' => $timezone, 'value_type' => 'string', 'status' => 'active']);
        }
        CompanySettingService::clearCache();

        $this->login('a');
        $roleA = (int) User::query()->where('email', 'admin@example.test')->value('role_id');
        $this->assertSame($this->fixture->tenant('a')['admin_id'], $this->fixture->tenant('b')['admin_id']);
        $template = $this->xlsx($this->read('a', '/customers/import')->assertOk(), 'template-a.xlsx');
        $this->assertCount(11, $template[0]);
        $fileA = $this->csv('customers-a.csv', $template[0], [
            ['dni', '00000141', 'Tenant A Ágata 李', 'a@example.test', '999000141', '', '', '', '', '', 'active'],
            ['dni', '00000142', 'Tenant A Zoe', '', '', 'female', '1990-04-15', '', '', '', 'inactive'],
        ]);
        $this->upload('a', $fileA)->assertOk()->assertJsonPath('bool', true)->assertJsonPath('data.imported', 2);
        $this->assertTenant('a');
        $this->assertSame('Tenant A Ágata 李', Customer::query()->where('document_number', '00000141')->value('name'));
        $this->assertNull(Customer::query()->where('document_number', '00000141')->value('gender'));
        $this->assertSame(0, DB::connection('customer_transfer_b')->table('customers')->whereIn('document_number', ['00000141', '00000142'])->count());
        $listA = $this->read('a', '/customers/list?pagination=cursor&filter_by=name&word=Tenant%20A&status=active&sort_by=name&sort_direction=desc')->assertOk();
        $this->assertSame(['Tenant A Ágata 李'], array_column($listA->json('data'), 'name'));
        $exportA = $this->export('a', ['filter_by' => 'name', 'word' => 'Tenant A', 'status' => 'active', 'sort_direction' => 'desc'], 'export-a-filtered.xlsx');
        $this->assertCount(2, $exportA);
        $this->assertSame('00000141', $exportA[1][1]);
        $this->assertSame('Tenant A Ágata 李', $exportA[1][2]);
        $this->read('a', '/customers/init-params')->assertOk()->assertJsonPath('config.customerBirthdatePolicy.today', '2026-12-03');
        $birthdayFile = $this->csv('birthday-company-timezone.csv', $template[0], [
            ['dni', '00000143', 'Fecha local A', '', '', '', '2026-12-03', '', '', '', 'active'],
        ]);
        $this->upload('a', $birthdayFile)->assertOk()->assertJsonPath('data.imported', 1);

        $this->login('b');
        $this->assertTenant('b');
        $templateB = $this->xlsx($this->read('b', '/customers/import')->assertOk(), 'template-b.xlsx');
        $this->assertSame($template[0], $templateB[0]);
        $this->read('b', '/customers/init-params')->assertOk()->assertJsonPath('config.customerBirthdatePolicy.today', '2026-12-02');
        $this->upload('b', $birthdayFile)->assertUnprocessable()->assertJsonPath('errors.file.0', 'Fila 2, birthdate: La fecha no puede ser futura.');
        $this->assertSame(0, Customer::query()->where('document_number', '00000143')->count());
        $this->assertSame('2026-12-03', DB::connection('customer_transfer_a')->table('customers')->where('document_number', '00000143')->value('birthdate'));
        $fileB = $this->csv('customers-b.csv', $templateB[0], [
            ['dni', '00000141', 'Tenant B Ñandú', 'b@example.test', '999000241', 'other', '', '', '', '', 'active'],
        ]);
        $this->upload('b', $fileB)->assertOk()->assertJsonPath('data.imported', 1);
        $this->assertSame('Tenant B Ñandú', Customer::query()->where('document_number', '00000141')->value('name'));
        $this->assertSame('Tenant A Ágata 李', DB::connection('customer_transfer_a')->table('customers')->where('document_number', '00000141')->value('name'));
        $this->assertSame(0, Customer::query()->where('document_number', '00000142')->count());
        $exportB = $this->export('b', ['filter_by' => 'name', 'word' => 'Tenant', 'sort_direction' => 'asc'], 'export-b.xlsx');
        $this->assertCount(2, $exportB);
        $this->assertSame(['00000141', 'Tenant B Ñandú'], [$exportB[1][1], $exportB[1][2]]);
        $this->assertStringNotContainsString('Tenant A', json_encode($exportB, JSON_THROW_ON_ERROR));

        // Change the B role using the same local role ID that remains full access in A.
        $actor = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $role = (int) $actor->role_id;
        $this->assertSame($roleA, $role);
        $module = (int) DB::table('sub_sections')->where('dom_route', 'customers.index')->value('id');
        DB::table('roles')->where('id', $role)->update(['is_full_access' => false]);
        DB::table('role_sub_sections')->where('role_id', $role)->where('sub_section_id', $module)->update(['actions' => '["view"]']);
        RolePermissionService::clearRoleCache($role);
        CompanySectionService::clearTenantCache();
        $countB = Customer::query()->count();
        $this->read('b', '/customers/import')->assertForbidden();
        $this->postExport('b')->assertForbidden();
        $this->upload('b', $fileA)->assertForbidden();
        $this->assertSame($countB, Customer::query()->count());
        $this->read('b', '/customers/list?pagination=cursor')->assertOk();

        // A session cannot be carried into B merely because both users have the same local ID.
        $this->login('a');
        $this->assertTenant('a');
        $this->read('a', '/customers/import')->assertOk();
        $this->postExport('a', ['filter_by' => 'name', 'word' => 'Tenant A'])->assertAccepted();
        $this->postExport('b')->assertUnauthorized();
        $this->assertTenant('b');
        $this->assertSame(2, DB::connection('customer_transfer_a')->table('customers')->where('name', 'like', 'Tenant A%')->count());
        $this->assertSame(1, DB::connection('customer_transfer_b')->table('customers')->where('name', 'like', 'Tenant B%')->count());

        file_put_contents($this->fixture->directory().'/tenant-proof.json', json_encode([
            'real_resolver' => true, 'real_authentication' => true, 'real_permissions' => true,
            'same_document_in_independent_databases' => true, 'cross_tenant_session_rejected' => true,
            'filtered_export_a' => $exportA, 'export_b' => $exportB,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    }

    private function login(string $source): void {

        auth('web')->forgetUser();
        $this->post($this->fixture->url($source, '/login'), ['email' => 'admin@example.test', 'password' => 'password'])->assertRedirect();
        $this->assertTenant($source);
        $this->assertSame($this->fixture->tenant($source)['id'], session('_tenant_database_id'));

    }

    private function read(string $source, string $path): TestResponse {

        auth('web')->forgetUser();

        return $this->getJson($this->fixture->url($source, $path));

    }

    private function upload(string $source, string $path): TestResponse {

        auth('web')->forgetUser();

        return $this->post($this->fixture->url($source, '/customers/import'), ['file' => new UploadedFile($path, basename($path), 'text/csv', null, true)], ['Accept' => 'application/json']);

    }

    private function postExport(string $source, array $filters = []): TestResponse {

        auth('web')->forgetUser();
        return $this->postJson($this->fixture->url($source, '/customers/exports'), $filters);

    }

    private function export(string $source, array $filters, string $name): array {

        $uuid = $this->postExport($source, $filters)->assertAccepted()->json('data.id');
        $advance = $this->fixture->url($source, "/customers/exports/{$uuid}/advance");
        foreach(['finalizing', 'ready'] as $status) {
            auth('web')->forgetUser();
            $this->postJson($advance)->assertOk()->assertJsonPath('data.status', $status);
        }
        return $this->xlsx($this->read($source, "/customers/exports/{$uuid}/download")->assertOk(), $name);

    }

    private function assertTenant(string $source): void {

        $this->assertSame('tenant', DB::getDefaultConnection());
        $this->assertSame($this->fixture->databases()[$source], DB::connection()->getDatabaseName());
        $this->assertSame($this->fixture->tenant($source)['public_id'], app(TenantContext::class)->get()?->public_id);

    }

    private function csv(string $name, array $headings, array $rows): string {

        $path = $this->fixture->directory().'/'.$name;
        $stream = fopen($path, 'wb');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $headings);
        foreach($rows as $row) fputcsv($stream, $row);
        fclose($stream);

        return $path;

    }

    private function xlsx(TestResponse $response, string $name): array {

        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('content-type'));
        $path = $this->fixture->directory().'/'.$name;
        copy($response->baseResponse->getFile()->getPathname(), $path);
        $sheet = IOFactory::load($path);
        $values = $sheet->getActiveSheet()->toArray(null, true, false, false);
        $sheet->disconnectWorksheets();

        return $values;

    }

}
