<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exports\{BranchExport, CustomerExport, ItemExport, SaleExport, UserExport};
use App\Exports\System\Catalogs\Offerings\{OfferingImportTemplateExport, OfferingListExport};
use App\Exports\System\Catalogs\Products\{ProductImportTemplateExport, ProductListExport};
use App\Exports\System\Catalogs\References\{CatalogReferenceListExport, CatalogReferenceTemplateExport};
use App\Exports\System\Customers\{CustomerImportTemplateExport, CustomerListExport};
use App\Exports\System\Organizations\{UserImportTemplateExport, UserListExport};
use App\Exports\System\Purchases\{PurchaseListExport};
use App\Exports\System\Warehouses\{InventoryOperationTemplateExport, InventoryReportExport, StockAlertsExport};
use App\Models\System\Catalogs\{Item};
use Illuminate\Support\Facades\{DB};
use Maatwebsite\Excel\{Excel as ExcelFormat};
use Maatwebsite\Excel\Facades\{Excel};
use PhpOffice\PhpSpreadsheet\Reader\{Xlsx};
use PHPUnit\Framework\Attributes\{DataProvider};
use Tests\{TestCase};

final class ExcelWorksheetTitlesTest extends TestCase {

    #[DataProvider("workbooks")]
    public function test_generated_workbook_uses_the_spanish_sheet_title(object $export, string $title): void {

        $path = tempnam(sys_get_temp_dir(), "blapos-xlsx-");

        try {

            DB::connection()->pretend(static function() use ($path, $export): void {

                file_put_contents($path, Excel::raw($export, ExcelFormat::XLSX));

            });

            $this->assertSame([$title], (new Xlsx())->listWorksheetNames($path));

        }finally {

            unlink($path);

        }

    }

    public static function workbooks(): iterable {

        yield "reporte de sucursales" => [new BranchExport(collect()), "Sucursales"];
        yield "reporte de clientes" => [new CustomerExport(collect()), "Clientes"];
        yield "reporte comercial" => [new ItemExport(collect()), "Catálogo comercial"];
        yield "reporte de ventas" => [new SaleExport(collect()), "Ventas"];
        yield "reporte de colaboradores" => [new UserExport(collect()), "Colaboradores"];
        yield "listado de clientes" => [new CustomerListExport(), "Clientes"];
        yield "plantilla de clientes" => [new CustomerImportTemplateExport(), "Plantilla de clientes"];
        yield "listado de colaboradores" => [new UserListExport(), "Colaboradores"];
        yield "plantilla de colaboradores" => [new UserImportTemplateExport(), "Plantilla de colaboradores"];
        yield "listado de compras" => [new PurchaseListExport(), "Compras"];
        yield "listado de productos" => [new ProductListExport(), "Productos"];
        yield "plantilla de productos" => [new ProductImportTemplateExport(), "Plantilla de productos"];
        yield "listado de servicios" => [new OfferingListExport(Item::TYPE_SERVICE), "Servicios"];
        yield "plantilla de servicios" => [new OfferingImportTemplateExport(Item::TYPE_SERVICE), "Plantilla de servicios"];
        yield "listado de planes" => [new OfferingListExport(Item::TYPE_SUBSCRIPTION), "Planes de membresía"];
        yield "plantilla de planes" => [new OfferingImportTemplateExport(Item::TYPE_SUBSCRIPTION), "Plantilla de membresías"];
        yield "listado de marcas" => [new CatalogReferenceListExport("brands"), "Marcas"];
        yield "plantilla de marcas" => [new CatalogReferenceTemplateExport("brands"), "Plantilla de marcas"];
        yield "listado de categorías" => [new CatalogReferenceListExport("categories"), "Categorías"];
        yield "plantilla de categorías" => [new CatalogReferenceTemplateExport("categories"), "Plantilla de categorías"];
        yield "alertas de stock" => [new StockAlertsExport(1), "Alertas de stock"];
        yield "control de stock" => [new InventoryReportExport("stock", []), "Control de stock"];
        yield "guías de almacén" => [new InventoryReportExport("guides", []), "Guías de almacén"];
        yield "traslados" => [new InventoryReportExport("transfers", []), "Traslados"];
        yield "kardex" => [new InventoryReportExport("kardex", []), "Kardex"];
        yield "kardex valorizado" => [new InventoryReportExport("valued", []), "Kardex valorizado"];
        yield "toma física" => [new InventoryOperationTemplateExport(1, "physical_count"), "Toma física"];
        yield "entrada manual" => [new InventoryOperationTemplateExport(1, "manual_entry"), "Entrada manual"];
        yield "devolución de cliente" => [new InventoryOperationTemplateExport(1, "customer_return"), "Devolución de cliente"];
        yield "salida manual" => [new InventoryOperationTemplateExport(1, "manual_exit"), "Salida manual"];
        yield "devolución a proveedor" => [new InventoryOperationTemplateExport(1, "supplier_return"), "Devolución a proveedor"];

    }

}
