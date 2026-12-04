<?php

declare(strict_types=1);

namespace App\Services\System\Finance;

use App\Helpers\System\{Numbers};
use Symfony\Component\HttpFoundation\{StreamedResponse};

/** One bounded, streamed CSV contract for global and per-register movement exports. */
final class CashMovementCsv {
    public static function download(iterable $rows): StreamedResponse {
        return response()->streamDownload(function() use ($rows) {
            $handle = fopen("php://output", "w");
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ["Fecha", "Caja", "Sucursal", "Tipo", "Método de pago", "Referencia", "Responsable", "Importe"], ";");
            foreach($rows as $row) {
                $text = fn($value) => preg_match("/^[=+@\\t\\r-]/u", (string) $value) ? "'".$value : $value;
                fputcsv($handle, [$row->occurred_at, $text($row->cashSession?->register?->name), $text($row->branch?->name),
                    $row->movement_type, $text($row->paymentMethod?->name ?? "Efectivo / caja"), $text($row->reference),
                    $text($row->user?->name), Numbers::formatDecimal($row->amount, thousandsSeparator: "")], ";");
            }
            fclose($handle);
        }, "blapos-caja-movimientos-".now()->format("Ymd-His").".csv", ["Content-Type" => "text/csv; charset=UTF-8"]);
    }
}
