const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const crypto = require('node:crypto');

if (process.env.BLAPOS_RUN_SCALE !== '1') throw new Error('Set BLAPOS_RUN_SCALE=1 explicitly.');
const root = path.resolve(__dirname, '../..');
const output = path.join(root, 'storage/app/customers-scale-qa');
const files = [
    'app/Services/System/Customers/Customers/CustomerService.php',
    'app/Services/System/Customers/Customers/CustomerCursorPagination.php',
    'app/Services/System/Customers/Customers/CustomerDirectorySearch.php',
    'app/Services/System/Customers/Customers/CustomerExportService.php',
    'app/Services/System/Exports/StreamingXlsxWriter.php',
    'app/Services/System/Exports/LockedExportDownloadResponse.php',
    'app/Models/System/Customers/CustomerExport.php',
    'app/Http/Controllers/System/Customers/CustomerController.php',
    'app/Http/Controllers/System/Customers/CustomerExportController.php',
    'app/Http/Requests/System/Customers/Customers/CustomerExportActionRequest.php',
    'app/Http/Requests/System/Customers/Customers/StoreCustomerExportRequest.php',
    'app/Http/Requests/System/Customers/Customers/ImportCustomersRequest.php',
    'app/Imports/System/Customers/CustomerImport.php',
    'app/Imports/System/Customers/CustomerImportDocumentSet.php',
    'app/Exports/System/Customers/CustomerListExport.php',
    'app/Http/Requests/System/Customers/Customers/CustomerValidationRules.php',
    'app/Rules/System/Defaults/DocumentNumberLength.php',
    'app/Services/System/Tenancy/TenantExcelTransactionHandler.php',
    'app/Providers/AppServiceProvider.php',
    'routes/System/Customers/Customer.php',
    'config/customer-exports.php',
    'database/migrations/2026_12_02_000001_create_customer_exports_table.php',
    'database/migrations/2026_12_02_000002_customer_directory_search_indexes.php',
    'resources/js/System/Pages/Customers/customers/main.vue',
    'resources/js/System/Components/Catalogs/downloadCatalogList.js',
    'resources/js/System/Helpers/FileExportTask.js',
    'resources/js/System/Helpers/Alerts.js',
    'resources/js/System/Components/Generics/FileImportModal.vue',
    'resources/js/System/Components/Generics/FileExportStatus.vue',
    'tests/Performance/customer_scale.php',
    'tests/Performance/CustomerScaleHttpCase.php',
    'tests/Performance/CustomerScaleWorkbookVerifier.php',
    'tests/Performance/customer_concurrency.ps1',
    'tests/Performance/download_customer_export.ps1',
    'tests/Performance/collect_customer_environment.cjs',
    'tests/Performance/publish_customer_evidence.cjs',
    'tests/Support/CustomerTransferTenantFixture.php',
    'tests/Support/HttpTrustState.php',
    'tests/Feature/CustomerDirectoryTest.php',
    'tests/Feature/CustomerDirectorySearchTest.php',
    'tests/Feature/CustomerExportTest.php',
    'tests/Feature/CustomerImportBatchValidationTest.php',
    'tests/Feature/CustomerTransferTest.php',
    'tests/Feature/CustomerTransferTenantIsolationTest.php',
];
const lock = JSON.parse(fs.readFileSync(path.join(root, 'composer.lock')));
const dependencies = lock.packages.filter(item => ['laravel/framework', 'maatwebsite/excel', 'phpoffice/phpspreadsheet'].includes(item.name));
const result = {
    captured_at: new Date().toISOString(),
    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    platform: os.platform(), release: os.release(), architecture: os.arch(),
    cpu: os.cpus()[0].model, logical_cpus: os.cpus().length,
    total_memory_bytes: os.totalmem(), available_memory_bytes: os.freemem(),
    node: process.version,
    dependencies: Object.fromEntries(dependencies.map(item => [item.name, item.version])),
    hashes: Object.fromEntries(files.map(file => [file, crypto.createHash('sha256').update(fs.readFileSync(path.join(root, file))).digest('hex')])),
};
fs.writeFileSync(path.join(output, 'environment-sources.json'), JSON.stringify(result, null, 2));
process.stdout.write(JSON.stringify({...result, hashes: Object.keys(result.hashes).length}, null, 2));
