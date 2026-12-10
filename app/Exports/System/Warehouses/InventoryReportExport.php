<?php

declare(strict_types=1);

namespace App\Exports\System\Warehouses;

use App\Helpers\System\{Numbers, StockStatus};
use App\Models\System\Warehouses\{Warehouse};
use App\Services\System\Warehouses\Inventory\{InventoryGuideService, InventoryTransferService};
use App\Services\System\Warehouses\StockManagement\{StockManagementService};
use Illuminate\Support\{Collection};
use Maatwebsite\Excel\Concerns\{FromCollection, ShouldAutoSize, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithStyles, WithStrictNullComparison, WithTitle};
use Maatwebsite\Excel\Events\{AfterSheet};
use PhpOffice\PhpSpreadsheet\Cell\{Cell, DataType, DefaultValueBinder};
use PhpOffice\PhpSpreadsheet\Style\{Alignment, Fill};
use PhpOffice\PhpSpreadsheet\Worksheet\{Worksheet};

final class InventoryReportExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithStyles, WithStrictNullComparison, WithTitle {

    private int $currentRow = 1;

    private array $attentionRows = [];

    public function __construct(
        private readonly string $view,
        private readonly array $filters
    ) {
    }

    public function title(): string {

        return match ($this->view) {
            "stock" => "Control de stock",
            "guides" => "Guías de almacén",
            "transfers" => "Traslados",
            "valued" => "Kardex valorizado",
            default => "Kardex",
        };

    }

    public function collection(): Collection {

        if($this->view === "stock") {

            if(($this->filters["warehouse_id"] ?? null) === "all") {

                return StockManagementService::getConsolidatedStock(
                    (string) ($this->filters["product_search"] ?? ""),
                    $this->filters["allowed_warehouse_ids"] ?? null,
                    (string) ($this->filters["situation"] ?? ""),
                    $this->filters
                );

            }

            return StockManagementService::getStockReport(
                (int) ($this->filters["warehouse_id"] ?? 0),
                (string) ($this->filters["product_search"] ?? ""),
                (string) ($this->filters["situation"] ?? ""),
                $this->filters
            );

        }

        if($this->view === "guides") {

            $filters = $this->filters;

            if(($filters["warehouse_id"] ?? null) === "all") {

                unset($filters["warehouse_id"]);

            }

            return InventoryGuideService::query($filters)->get();

        }

        $filters = $this->filters;

        if(($filters["warehouse_id"] ?? null) === "all") {

            unset($filters["warehouse_id"]);

        }

        if($this->view === "transfers") {

            return InventoryTransferService::withItems(InventoryTransferService::query($filters))->get();

        }

        return StockManagementService::getKardexReport($filters);

    }

    public function headings(): array {

        if($this->view === "stock") {

            return [
                "Código interno",
                "Código de barras",
                "Producto",
                "Unidad de medida",
                "Stock actual",
                "Stock mínimo",
                "Almacenes",
                "Almacenes con alerta",
                "Estado del stock",
            ];

        }

        if($this->view === "valued") {

            return [
                "Fecha",
                "Almacén",
                "Código interno",
                "Código de barras",
                "Producto",
                "Unidad de medida",
                "Movimiento",
                "Origen",
                "Variación",
                "Costo unitario",
                "Valor anterior",
                "Valor del movimiento",
                "Valor resultante",
                "Motivo",
                "Referencia",
                "Responsable",
            ];

        }

        if($this->view === "guides") {

            return [
                "Número",
                "Fecha",
                "Almacén",
                "Sucursal",
                "Tipo",
                "Productos",
                "Referencia",
                "Motivo",
                "Estado",
                "Responsable",
            ];

        }

        if($this->view === "transfers") {
            return ["Referencia", "Fecha de registro", "Registrado por", "Almacén de origen", "Almacén de destino", "Productos", "Detalle de productos", "Motivo", "Estado", "Recepciones registradas por", "Historial de estados", "Valor en tránsito", "Recepciones y diferencias", "Enviado por"];
        }

        return [
            "Fecha",
            "Almacén",
            "Código interno",
            "Código de barras",
            "Producto",
            "Unidad de medida",
            "Movimiento",
            "Origen",
            "Saldo anterior",
            "Variación",
            "Saldo resultante",
            "Motivo",
            "Referencia",
            "Responsable",
        ];

    }

    public function map($record): array {

        $this->currentRow++;

        if($this->view === "stock") {

            $stock = $record->stock_quantity ?? 0;
            $minimum = $record->minimum_stock ?? 0;
            $status = StockStatus::fromLevels($stock, $minimum);

            if($status !== StockStatus::Healthy) {

                $this->attentionRows[] = $this->currentRow;

            }

            return [
                $record->internal_code,
                $record->barcode,
                $record->name,
                $record->measurementUnit?->abbreviation,
                Numbers::spreadsheetNumber($stock),
                Numbers::spreadsheetNumber($minimum),
                $this->warehouseBreakdownText($record->warehouse_breakdown ?? [], $record->measurementUnit),
                (int) ($record->alert_warehouses_count ?? 0),
                $status->label(),
            ];

        }

        if($this->view === "valued") {

            return [
                optional($record->created_at)->format("d/m/Y H:i"),
                $record->warehouse?->name,
                $record->item?->internal_code,
                $record->item?->barcode,
                $record->item?->name,
                $record->item?->measurementUnit?->abbreviation,
                $this->movementLabel((string) $record->movement_type),
                $this->originLabel((string) $record->origin_type),
                Numbers::spreadsheetNumber($record->quantity_change),
                Numbers::spreadsheetNumber($record->unit_cost),
                Numbers::spreadsheetNumber($record->value_before),
                Numbers::spreadsheetNumber($record->value_change),
                Numbers::spreadsheetNumber($record->value_after),
                $record->reason,
                $record->reference,
                $record->user?->name ?? "Proceso del sistema",
            ];

        }

        if($this->view === "guides") {

            return [
                $record->number,
                optional($record->issue_date)->format("d/m/Y"),
                $record->warehouse?->name,
                $record->warehouse?->branch?->name,
                $record->guide_type === "entry" ? "Entrada" : "Salida",
                $record->items->map(function($item): string {

                    $description = $item->item?->name." x ".Numbers::formatDecimal($item->quantity);
                    $abbreviation = $item->item?->measurementUnit?->abbreviation;

                    return $abbreviation ? $description." ".$abbreviation : $description;

                })->implode("; "),
                $record->reference,
                $record->reason,
                match ($record->status) {
                    "confirmed" => "Confirmada",
                    "canceled" => "Anulada",
                    default => null,
                },
                $record->confirmedBy?->name,
            ];

        }

        if($this->view === "transfers") {
            return [
                $record->reference,
                $record->created_at->format("d/m/Y H:i"),
                $record->user?->name ?? "Proceso del sistema",
                $this->transferWarehouseLabel($record->sourceWarehouse),
                $this->transferWarehouseLabel($record->destinationWarehouse),
                $record->items_count,
                $record->items->map(function($line): string {
                    $unit = $line->item->measurementUnit?->abbreviation;
                    return $line->item->name." · Registrada: ".Numbers::formatDecimal($line->quantity)
                        ." · Enviada: ".Numbers::formatDecimal($line->sent_quantity)
                        ." · Recibida: ".Numbers::formatDecimal($line->received_quantity)
                        ." · Pendiente: ".Numbers::formatDecimal($line->pending_quantity)
                        ." · Resuelta: ".Numbers::formatDecimal($line->resolved_quantity)." {$unit} · ".$line->status->label();
                })->implode("\n"),
                $record->reason,
                $record->status->label(),
                $record->receiver_name ?? "Sin recepción registrada",
                $record->statusHistory->map(fn($event) => $event->label." · ".$event->occurred_at->format("d/m/Y H:i")." · ".$event->user_name)->implode("\n"),
                Numbers::spreadsheetNumber(Numbers::sum($record->items->pluck("transit_value"))),
                $record->operations->map(fn($operation) => $operation->label." · ".$operation->occurred_at->format("d/m/Y H:i")." · ".$operation->user_name
                    ." · ".$operation->items->map(fn($line) => $line->transferItem->item->name." × ".Numbers::formatDecimal($line->quantity))->implode("; ")
                    .($operation->reason ? " · ".$operation->reason : ""))->implode("\n"),
                $record->sender_name ?? "Sin envío confirmado",
            ];
        }

        return [
            optional($record->created_at)->format("d/m/Y H:i"),
            $record->warehouse?->name,
            $record->item?->internal_code,
            $record->item?->barcode,
            $record->item?->name,
            $record->item?->measurementUnit?->abbreviation,
            $this->movementLabel((string) $record->movement_type),
            $this->originLabel((string) $record->origin_type),
            Numbers::spreadsheetNumber($record->quantity_before),
            Numbers::spreadsheetNumber($record->quantity_change),
            Numbers::spreadsheetNumber($record->quantity_after),
            $record->reason,
            $record->reference,
            $record->user?->name ?? "Proceso del sistema",
        ];

    }

    public function styles(Worksheet $sheet): array {

        $lastColumn = match ($this->view) {
            "stock" => "I",
            "valued" => "P",
            "guides" => "J",
            "transfers" => "N",
            default => "N"
        };
        $decimalColumns = match ($this->view) {
            "stock" => "E:F",
            "valued" => "I:M",
            "guides", "transfers" => null,
            default => "I:K"
        };

        if($decimalColumns !== null) {

            $sheet->getStyle($decimalColumns)->getNumberFormat()->setFormatCode(Numbers::spreadsheetDecimalFormat());

        }

        if($this->view === "transfers") {
            $sheet->getColumnDimension("G")->setAutoSize(false)->setWidth(48);
            $sheet->getColumnDimension("H")->setAutoSize(false)->setWidth(40);
            $sheet->getStyle("G2:H".max(2, $sheet->getHighestDataRow()))->getAlignment()->setWrapText(true);
            $sheet->getColumnDimension("K")->setAutoSize(false)->setWidth(55);
            $sheet->getStyle("K2:K".max(2, $sheet->getHighestDataRow()))->getAlignment()->setWrapText(true);
            $sheet->getColumnDimension("M")->setAutoSize(false)->setWidth(65);
            $sheet->getStyle("M2:M".max(2, $sheet->getHighestDataRow()))->getAlignment()->setWrapText(true);
            $sheet->getStyle("L")->getNumberFormat()->setFormatCode(Numbers::spreadsheetDecimalFormat());
        }

        $sheet->freezePane("A2");
        $sheet->setAutoFilter("A1:{$lastColumn}1");
        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            "font" => ["bold" => true, "color" => ["rgb" => "FFFFFF"]],
            "fill" => [
                "fillType" => Fill::FILL_SOLID,
                "startColor" => ["rgb" => "1A1A35"],
            ],
            "alignment" => ["horizontal" => Alignment::HORIZONTAL_CENTER],
        ]);

        return [];

    }

    public function bindValue(Cell $cell, $value): bool {

        $textColumns = match ($this->view) {
            "stock" => ["A", "B", "C", "D", "G", "I"],
            "valued" => ["A", "B", "C", "D", "E", "F", "G", "H", "N", "O", "P"],
            "guides" => ["A", "B", "C", "D", "E", "F", "G", "H", "I", "J"],
            "transfers" => ["A", "B", "C", "D", "E", "G", "H", "I"],
            default => ["A", "B", "C", "D", "E", "F", "G", "H", "L", "M", "N"]
        };

        $consolidatedAsText = $this->view === "stock"
            && in_array($cell->getColumn(), ["E", "F"], true) && is_string($value);

        if($cell->getRow() > 1 && (in_array($cell->getColumn(), $textColumns, true) || $consolidatedAsText)) {

            $cell->setValueExplicit((string) ($value ?? ""), DataType::TYPE_STRING);

            return true;

        }

        return parent::bindValue($cell, $value);

    }

    public function registerEvents(): array {

        return [
            AfterSheet::class => function(AfterSheet $event) {

                foreach($this->attentionRows as $row) {

                    $event->sheet->getStyle("E{$row}:I{$row}")->applyFromArray([
                        "font" => ["color" => ["rgb" => "92400E"]],
                        "fill" => [
                            "fillType" => Fill::FILL_SOLID,
                            "startColor" => ["rgb" => "FEF3C7"],
                        ],
                    ]);

                }

            },
        ];

    }

    private function movementLabel(string $type): string {

        return [
            "entry" => "Entrada",
            "exit" => "Salida",
            "correction" => "Corrección",
        ][$type] ?? "Movimiento de inventario";

    }

    private function transferWarehouseLabel(?Warehouse $warehouse): string {
        if(!$warehouse) return "Almacén no visible";

        return $warehouse->branch ? "{$warehouse->branch->name} - {$warehouse->name}" : $warehouse->name;
    }

    private function originLabel(string $origin): string {

        return [
            "product_opening" => "Creación de producto",
            "commercial_catalog_seeder" => "Stock inicial de demostración",
            "manual" => "Operación manual",
            "sale" => "Venta",
            "sale_delivery" => "Despacho de venta",
            "sale_cancellation" => "Devolución automática por anulación",
            "purchase" => "Compra",
            "purchase_cancellation" => "Anulación de compra",
            "transfer_out" => "Traslado enviado",
            "transfer_in" => "Traslado recibido",
            "transfer_cancellation" => "Cancelación de traslado",
            "transfer_return" => "Devolución de traslado al origen",
            "customer_return" => "Devolución de cliente",
            "supplier_return" => "Devolución a proveedor",
            "physical_count" => "Toma física",
            "inventory_guide" => "Guía de almacén",
            "recipe_sale" => "Venta de receta",
            "recipe_waste" => "Merma de receta",
        ][$origin] ?? "Origen sin identificar";

    }

    private function warehouseBreakdownText($breakdown, $unit): string {

        return collect($breakdown)
            ->map(function($warehouse) use ($unit) {

                $branchName = $warehouse["branch_name"] ?? "";
                $warehouseName = $warehouse["warehouse_name"] ?? "Almacén";
                $location = trim(($branchName !== "" ? $branchName." / " : "").$warehouseName);

                $quantity = Numbers::formatDecimal($warehouse["quantity"] ?? 0);
                $description = $location.": ".$quantity;
                $abbreviation = $unit?->abbreviation;

                return $abbreviation ? $description." ".$abbreviation : $description;

            })
            ->implode("; ");

    }

}
