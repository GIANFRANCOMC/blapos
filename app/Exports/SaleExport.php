<?php

namespace App\Exports;

use App\Helpers\System\{Numbers};
use Maatwebsite\Excel\Concerns\{FromCollection, WithColumnFormatting, WithColumnWidths, WithHeadings, WithStrictNullComparison, WithTitle};

class SaleExport implements FromCollection, WithColumnFormatting, WithColumnWidths, WithHeadings, WithStrictNullComparison, WithTitle {

    protected $data;

    public function __construct($data) {

        $this->data = $data;

    }

    public function title(): string {

        return "Ventas";

    }

    public function collection() {

        return $this->data;

    }

    public function columnWidths(): array {

        return [
            "A" => 25,
            "B" => 50,
            "C" => 20,
            "D" => 15,
            "E" => 20,
            "F" => 25,
        ];

    }

    public function columnFormats(): array {

        return ["D" => Numbers::spreadsheetDecimalFormat()];

    }

    public function headings(): array {

        return [
            "DOCUMENTO",
            "CLIENTE",
            "FECHA DE EMISIÓN",
            "TOTAL",
            "MONEDA",
            "ESTADO",
        ];

    }

}
